<?php

namespace Database\Factories;

use App\Enums\ScreeningStatus;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Screening;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Screening>
 */
class ScreeningFactory extends Factory
{
    public function definition(): array
    {
        $start = now()->addDays(fake()->numberBetween(1, 300))->startOfHour();

        return [
            'movie_id' => Movie::factory(),
            'hall_id' => Hall::factory(),
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(120),
            'status' => ScreeningStatus::Scheduled,
        ];
    }

    public function startingAt(\DateTimeInterface $start, int $minutes = 120): static
    {
        $start = CarbonImmutable::instance($start);

        return $this->state(fn () => ['starts_at' => $start, 'ends_at' => $start->addMinutes($minutes)]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => ['status' => ScreeningStatus::Cancelled]);
    }
}
