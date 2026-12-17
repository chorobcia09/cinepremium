<?php

namespace Database\Factories;

use App\Models\Movie;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Movie>
 */
class MovieFactory extends Factory
{
    public function definition(): array
    {
        $slug = fake()->unique()->slug(2);

        return [
            'title' => fake()->unique()->sentence(3),
            'description' => fake()->paragraph(),
            'genre' => fake()->randomElement(['Dramat', 'Komedia', 'Sci-Fi', 'Thriller', 'Animacja']),
            'duration_min' => fake()->numberBetween(85, 160),
            'rating' => fake()->randomFloat(1, 5, 9.5),
            'release_date' => now()->subDays(10)->toDateString(),
            'poster_url' => "https://placehold.co/400x600?text={$slug}",
            'banner_url' => "https://placehold.co/1600x600?text={$slug}",
            'trailer_url' => "https://www.youtube.com/embed/{$slug}",
            'featured_image_url' => null,
            'is_active' => true,
        ];
    }

    public function releasedDaysAgo(int $days): static
    {
        return $this->state(fn () => ['release_date' => now()->subDays($days)->toDateString()]);
    }

    public function releasingInDays(int $days): static
    {
        return $this->state(fn () => ['release_date' => now()->addDays($days)->toDateString()]);
    }

    public function archived(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
