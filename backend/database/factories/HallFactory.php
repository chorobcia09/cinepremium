<?php

namespace Database\Factories;

use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use App\Models\Hall;
use App\Models\Seat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hall>
 */
class HallFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => 'Sala '.fake()->unique()->numberBetween(100, 99999)];
    }

    /** Prostokątny układ $rows × $perRow miejsc w strefie Normalny i puli Online. */
    public function withSeats(int $rows = 3, int $perRow = 5): static
    {
        return $this->afterCreating(function (Hall $hall) use ($rows, $perRow) {
            for ($r = 1; $r <= $rows; $r++) {
                for ($n = 1; $n <= $perRow; $n++) {
                    Seat::create([
                        'hall_id' => $hall->id,
                        'row_label' => chr(64 + $r),
                        'seat_number' => $n,
                        'grid_row' => $r,
                        'grid_column' => $n,
                        'zone_code' => PricingZoneCode::Normal,
                        'pool_status' => PoolStatus::Online,
                    ]);
                }
            }
        });
    }
}
