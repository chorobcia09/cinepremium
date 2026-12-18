<?php

namespace Database\Factories;

use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use App\Models\Hall;
use App\Models\Seat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Seat>
 */
class SeatFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 999);

        return [
            'hall_id' => Hall::factory(),
            'row_label' => 'A',
            'seat_number' => $n,
            'grid_row' => 1,
            'grid_column' => $n,
            'zone_code' => PricingZoneCode::Normal,
            'pool_status' => PoolStatus::Online,
        ];
    }
}
