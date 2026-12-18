<?php

namespace Database\Seeders;

use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use App\Models\Hall;
use App\Models\Seat;
use Illuminate\Database\Seeder;

/**
 * Trzy sale o różnych układach (FR-SHW-01, FR-ADM-01). Układ wynika z położenia miejsc na siatce:
 * puste pola siatki to przejścia i rzędy bez miejsc (2.4.4).
 */
class HallSeeder extends Seeder
{
    public function run(): void
    {
        // Sala Główna: rzędy A–J po 16 miejsc, przejście środkowe (kolumna 9), strefy od przodu: Normalny, Premium, VIP.
        $this->buildHall(
            name: 'Sala 1 – Główna',
            rows: range('A', 'J'),
            seatsPerRow: 16,
            gridColumn: fn (int $n) => $n <= 8 ? $n : $n + 1,
            gridRow: fn (int $r) => $r,
            zone: fn (string $row) => match (true) {
                $row <= 'D' => PricingZoneCode::Normal,
                $row <= 'H' => PricingZoneCode::Premium,
                default => PricingZoneCode::Vip,
            },
            pool: fn (string $row, int $n) => match (true) {
                $row === 'A' && in_array($n, [1, 2, 15, 16], true) => PoolStatus::BoxOffice, // pula kasowa
                $row === 'D' && $n === 8 => PoolStatus::Disabled,                              // fotel wyłączony z użytku
                default => PoolStatus::Online,
            },
        );

        // Sala Kameralna: rzędy A–F po 10 miejsc bez przejścia.
        $this->buildHall(
            name: 'Sala 2 – Kameralna',
            rows: range('A', 'F'),
            seatsPerRow: 10,
            gridColumn: fn (int $n) => $n,
            gridRow: fn (int $r) => $r,
            zone: fn (string $row) => match (true) {
                $row <= 'C' => PricingZoneCode::Normal,
                $row <= 'E' => PricingZoneCode::Premium,
                default => PricingZoneCode::Vip,
            },
            pool: fn (string $row, int $n) => $row === 'F' && $n >= 9 ? PoolStatus::BoxOffice : PoolStatus::Online,
        );

        // Sala VIP: rzędy A–D po 8 foteli, pusty rząd siatki (przejście) między B i C.
        $this->buildHall(
            name: 'Sala 3 – VIP',
            rows: range('A', 'D'),
            seatsPerRow: 8,
            gridColumn: fn (int $n) => $n,
            gridRow: fn (int $r) => $r <= 2 ? $r : $r + 1,
            zone: fn (string $row) => PricingZoneCode::Vip,
            pool: fn (string $row, int $n) => $row === 'D' && $n === 1 ? PoolStatus::Disabled : PoolStatus::Online,
        );
    }

    /**
     * @param  list<string>  $rows
     */
    private function buildHall(
        string $name,
        array $rows,
        int $seatsPerRow,
        \Closure $gridColumn,
        \Closure $gridRow,
        \Closure $zone,
        \Closure $pool,
    ): void {
        $hall = Hall::create(['name' => $name]);
        $seats = [];

        foreach ($rows as $i => $row) {
            for ($n = 1; $n <= $seatsPerRow; $n++) {
                $seats[] = [
                    'hall_id' => $hall->id,
                    'row_label' => $row,
                    'seat_number' => $n,
                    'grid_row' => $gridRow($i + 1),
                    'grid_column' => $gridColumn($n),
                    'zone_code' => $zone($row)->value,
                    'pool_status' => $pool($row, $n)->value,
                ];
            }
        }

        Seat::insert($seats);
    }
}
