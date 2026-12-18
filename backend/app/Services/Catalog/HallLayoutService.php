<?php

namespace App\Services\Catalog;

use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use App\Enums\ReservationStatus;
use App\Exceptions\ApiException;
use App\Models\Hall;
use App\Models\Reservation;
use App\Models\Screening;
use App\Models\Seat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Proces 2.0 – konfiguracja sal i puli miejsc (Administrator; PSPEC 2.0 KONFIGURACJA; FR-ADM-01, Z12).
 * Układ sali wynika z położenia miejsc na siatce (seats.grid_row, seats.grid_column), pola bez miejsca to przejścia.
 * Wiersze są blokowane do zapisu, a składanie zamówień blokuje je do odczytu (ReservationService::persistOrder),
 * więc zmiana puli nie rozmija się z równoległą rezerwacją.
 */
class HallLayoutService
{
    public const HALL_NOT_FOUND = 'Sala nie została znaleziona.';

    public const SEAT_NOT_FOUND = 'Miejsce nie zostało znalezione.';

    /** Maksymalna liczba miejsc w sali (ochrona przed nadmiernym żądaniem). */
    public const MAX_SEATS = 2000;

    /** @return Collection<int, Hall> */
    public function list(): Collection
    {
        return Hall::query()->withCount('seats')->orderBy('name')->orderBy('id')->get();
    }

    public function find(int $hallId): Hall
    {
        return Hall::withCount('seats')->find($hallId) ?? throw ApiException::notFound(self::HALL_NOT_FOUND);
    }

    /**
     * Sala z miejscami (od góry do dołu, od lewej do prawej) i identyfikatorami miejsc zablokowanych przed zmianą puli lub strefy.
     *
     * @return array{hall: Hall, seats: Collection<int, Seat>, lockedSeatIds: array<int, int>}
     */
    public function detail(int $hallId): array
    {
        $hall = $this->find($hallId);

        return [
            'hall' => $hall,
            'seats' => Seat::where('hall_id', $hall->id)->orderBy('grid_row')->orderBy('grid_column')->get(),
            'lockedSeatIds' => $this->lockedSeatIds($hall->id),
        ];
    }

    /**
     * Nowa sala z układem miejsc.
     *
     * @param  list<array{rowLabel: string, seatNumber: int, gridRow: int, gridColumn: int, zoneCode: string, poolStatus: string}>  $seats
     */
    public function create(string $name, array $seats): Hall
    {
        return DB::transaction(function () use ($name, $seats) {
            $hall = Hall::create(['name' => $name]);
            Seat::insert(array_map(fn (array $row) => $this->seatRow($hall->id, $row), $seats));

            return $hall;
        });
    }

    public function rename(int $hallId, string $name): Hall
    {
        $hall = $this->find($hallId);
        $hall->update(['name' => $name]);

        return $hall;
    }

    /**
     * Zbiorczo ustawia układ sali. Miejsca są rozpoznawane po (rząd, numer):
     * nowe są dodawane, istniejące aktualizowane (siatka, strefa, pula), a pominięte usuwane.
     * Zmiana puli lub strefy jest blokowana, gdy na miejsce istnieje rezerwacja Zarezerwowane na przyszły seans (FR-ADM-01).
     * Usunąć można tylko miejsce bez jakiejkolwiek historii rezerwacji (dane rozliczeniowe, 2.4.4) – pozostałe wyłączamy z użytku.
     * Całość albo nic.
     *
     * @param  list<array{rowLabel: string, seatNumber: int, gridRow: int, gridColumn: int, zoneCode: string, poolStatus: string}>  $seats
     */
    public function syncSeats(int $hallId, array $seats): void
    {
        $this->find($hallId);

        DB::transaction(function () use ($hallId, $seats) {
            Hall::whereKey($hallId)->lockForUpdate()->firstOrFail();
            $existing = Seat::where('hall_id', $hallId)->lockForUpdate()->get()
                ->keyBy(fn (Seat $s) => $this->identity($s->row_label, $s->seat_number));
            $incoming = collect($seats)->keyBy(fn (array $r) => $this->identity($r['rowLabel'], $r['seatNumber']));

            $removed = $existing->diffKeys($incoming);
            $created = $incoming->diffKeys($existing);
            $kept = $existing->intersectByKeys($incoming);

            $this->assertNoPoolOrZoneChangeOnLockedSeats(
                $kept->filter(fn (Seat $seat, string $key) => $this->poolOrZoneChanges($seat, $incoming[$key])),
                $hallId,
            );
            $this->assertRemovedSeatsHaveNoHistory($removed);

            // Zamiana miejsc pozycjami w jednej operacji wymaga odroczonego sprawdzenia unikalności siatki.
            DB::statement('SET CONSTRAINTS seats_hall_grid_unique DEFERRED');
            foreach ($kept as $key => $seat) {
                $row = $incoming[$key];
                $seat->fill([
                    'grid_row' => $row['gridRow'],
                    'grid_column' => $row['gridColumn'],
                    'zone_code' => PricingZoneCode::from($row['zoneCode']),
                    'pool_status' => PoolStatus::from($row['poolStatus']),
                ])->save();
            }
            Seat::whereIn('id', $removed->pluck('id'))->delete();
            Seat::insert($created->map(fn (array $row) => $this->seatRow($hallId, $row))->values()->all());
            DB::statement('SET CONSTRAINTS seats_hall_grid_unique IMMEDIATE');   // sprawdza unikalność od razu
        });
    }

    /** Zmiana strefy i/lub puli jednego miejsca (te same blokady co w syncSeats). */
    public function updateSeat(int $hallId, int $seatId, ?PricingZoneCode $zone, ?PoolStatus $pool): Seat
    {
        $this->find($hallId);

        return DB::transaction(function () use ($hallId, $seatId, $zone, $pool) {
            $seat = Seat::where('hall_id', $hallId)->whereKey($seatId)->lockForUpdate()->first()
                ?? throw ApiException::notFound(self::SEAT_NOT_FOUND);

            $changes = ($zone !== null && $zone !== $seat->zone_code) || ($pool !== null && $pool !== $seat->pool_status);
            if ($changes) {
                $this->assertNoPoolOrZoneChangeOnLockedSeats(collect([$seat]), $hallId);
                $seat->fill(array_filter(['zone_code' => $zone, 'pool_status' => $pool]))->save();
            }

            return $seat;
        });
    }

    /**
     * Miejsca z rezerwacją Zarezerwowane na seans, który jeszcze się nie rozpoczął (FR-ADM-01).
     *
     * @return array<int, int> identyfikatory miejsc
     */
    public function lockedSeatIds(int $hallId): array
    {
        return Reservation::query()
            ->whereIn('seat_id', Seat::where('hall_id', $hallId)->select('id'))
            ->where('status', ReservationStatus::Reserved->value)
            ->whereIn('screening_id', Screening::where('starts_at', '>', CarbonImmutable::now())->select('id'))
            ->distinct()
            ->pluck('seat_id')
            ->all();
    }

    /** @param Collection<int|string, Seat> $changing */
    private function assertNoPoolOrZoneChangeOnLockedSeats(Collection $changing, int $hallId): void
    {
        if ($changing->isEmpty()) {
            return;
        }

        $locked = array_intersect($changing->pluck('id')->all(), $this->lockedSeatIds($hallId));
        if ($locked !== []) {
            $labels = $changing->filter(fn (Seat $s) => in_array($s->id, $locked, true))->map(fn (Seat $s) => $s->row_label.$s->seat_number)->values()->all();
            throw ApiException::conflict(
                'Zmiana puli lub strefy jest zablokowana: na miejsca istnieją rezerwacje na przyszłe seanse ('.implode(', ', $labels).').',
                ['seats' => $labels],
            );
        }
    }

    /** @param Collection<int|string, Seat> $removed */
    private function assertRemovedSeatsHaveNoHistory(Collection $removed): void
    {
        if ($removed->isEmpty()) {
            return;
        }

        $withHistory = Reservation::whereIn('seat_id', $removed->pluck('id'))->distinct()->pluck('seat_id')->all();
        if ($withHistory !== []) {
            $labels = $removed->filter(fn (Seat $s) => in_array($s->id, $withHistory, true))->map(fn (Seat $s) => $s->row_label.$s->seat_number)->values()->all();
            throw ApiException::conflict(
                'Miejsca z historią rezerwacji nie można usunąć – wyłącz je z użytku ('.implode(', ', $labels).').',
                ['seats' => $labels],
            );
        }
    }

    /** @param array{zoneCode: string, poolStatus: string} $row */
    private function poolOrZoneChanges(Seat $seat, array $row): bool
    {
        return $seat->zone_code->value !== $row['zoneCode'] || $seat->pool_status->value !== $row['poolStatus'];
    }

    private function identity(string $rowLabel, int|string $seatNumber): string
    {
        return $rowLabel.'|'.$seatNumber;
    }

    /** @param array{rowLabel: string, seatNumber: int, gridRow: int, gridColumn: int, zoneCode: string, poolStatus: string} $row */
    private function seatRow(int $hallId, array $row): array
    {
        return [
            'hall_id' => $hallId,
            'row_label' => $row['rowLabel'],
            'seat_number' => $row['seatNumber'],
            'grid_row' => $row['gridRow'],
            'grid_column' => $row['gridColumn'],
            'zone_code' => $row['zoneCode'],
            'pool_status' => $row['poolStatus'],
        ];
    }
}
