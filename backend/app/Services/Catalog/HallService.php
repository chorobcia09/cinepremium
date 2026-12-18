<?php

namespace App\Services\Catalog;

use App\Enums\PoolStatus;
use App\Enums\ReservationStatus;
use App\Enums\ScreeningStatus;
use App\Enums\SeatAvailability;
use App\Exceptions\ApiException;
use App\Models\PricingZone;
use App\Models\Reservation;
use App\Models\Screening;
use App\Models\Seat;
use App\Support\CinemaClock;
use Illuminate\Support\Collection;

/**
 * Proces 2.0 – sale i pula miejsc (PSPEC 2.0: PLAN SALI; FR-SEAT-01…06).
 */
class HallService
{
    public const SCREENING_NOT_FOUND = 'Seans nie został znaleziony';

    public function screening(int $screeningId): Screening
    {
        return Screening::with(['movie', 'hall'])->find($screeningId)
            ?? throw ApiException::notFound(self::SCREENING_NOT_FOUND);
    }

    /**
     * PLAN SALI: dla każdego miejsca sali seansu dostępność i cena strefy.
     * Dostępność liczona niezależnie dla seansu (FR-SEAT-04).
     *
     * @return array{screening: Screening, seats: Collection<int, array{seat: Seat, price: string, availability: SeatAvailability}>, zones: Collection<int, PricingZone>, bookable: bool}
     */
    public function seatPlan(int $screeningId): array
    {
        $screening = $this->screening($screeningId);

        // zajętość_miejsc (F11): miejsca z rezerwacją Zarezerwowane na ten seans.
        $taken = Reservation::query()
            ->where('screening_id', $screening->id)
            ->where('status', ReservationStatus::Reserved)
            ->pluck('seat_id')
            ->flip();

        $zones = PricingZone::query()->orderBy('current_price_pln')->get();
        $prices = $zones->mapWithKeys(fn (PricingZone $z) => [$z->zone_code->value => $z->current_price_pln]);

        $seats = Seat::query()
            ->where('hall_id', $screening->hall_id)
            ->orderBy('grid_row')
            ->orderBy('grid_column')
            ->get()
            ->map(fn (Seat $seat) => [
                'seat' => $seat,
                'price' => $prices[$seat->zone_code->value],
                'availability' => match (true) {
                    $seat->pool_status !== PoolStatus::Online => SeatAvailability::Unavailable,
                    $taken->has($seat->id) => SeatAvailability::Taken,
                    default => SeatAvailability::Free,
                },
            ]);

        return [
            'screening' => $screening,
            'seats' => $seats,
            'zones' => $zones,
            'bookable' => self::isBookable($screening),
        ];
    }

    /** Rezerwacja możliwa tylko na Zaplanowany seans, który się jeszcze nie rozpoczął (FR-RES-11). */
    public static function isBookable(Screening $screening): bool
    {
        return $screening->status === ScreeningStatus::Scheduled
            && $screening->starts_at->greaterThan(CinemaClock::now());
    }
}
