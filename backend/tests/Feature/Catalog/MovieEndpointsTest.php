<?php

namespace Tests\Feature\Catalog;

use App\Models\Hall;
use App\Models\Movie;
use App\Models\Screening;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** PSPEC 2.0 SEANSE FILMU; FR-MOV-04/05/07, FR-SHW-01…05. */
class MovieEndpointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
    }

    public function test_movie_card_and_not_found_message(): void
    {
        $movie = Movie::factory()->create(['title' => 'Orbita 9', 'duration_min' => 141, 'rating' => 8.4]);

        $this->getJson("/api/movies/{$movie->id}")->assertOk()
            ->assertJsonPath('data.title', 'Orbita 9')
            ->assertJsonPath('data.durationMin', 141)
            ->assertJsonPath('data.rating', 8.4);

        $this->getJson('/api/movies/999999')->assertNotFound()
            ->assertExactJson(['message' => 'Film nie został znaleziony']);
    }

    public function test_upcoming_screenings_exclude_past_and_cancelled_and_are_chronological(): void
    {
        $movie = Movie::factory()->create();
        $hall = Hall::factory()->create(['name' => 'Sala Kameralna']);
        $later = Screening::factory()->for($movie)->for($hall)->startingAt(now()->addDays(2))->create();
        $sooner = Screening::factory()->for($movie)->for(Hall::factory())->startingAt(now()->addHours(3))->create();
        Screening::factory()->for($movie)->for(Hall::factory())->startingAt(now()->subHour())->create();
        Screening::factory()->for($movie)->for(Hall::factory())->cancelled()->startingAt(now()->addDay())->create();

        $response = $this->getJson("/api/movies/{$movie->id}/screenings")->assertOk();

        $this->assertSame([$sooner->id, $later->id], array_column($response->json('data'), 'id'));
        $response->assertJsonPath('data.1.hall.name', 'Sala Kameralna')
            ->assertJsonPath('data.1.startsAt', $later->starts_at->utc()->format('Y-m-d\TH:i:s\Z'))
            ->assertJsonStructure(['data' => [['id', 'startsAt', 'endsAt', 'status', 'statusLabel', 'bookable', 'hall' => ['id', 'name']]]]);
    }

    public function test_movie_without_upcoming_screenings_gets_information(): void
    {
        $movie = Movie::factory()->create();

        $this->getJson("/api/movies/{$movie->id}/screenings")->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.message', 'Brak zaplanowanych seansów tego filmu.');
    }

    public function test_screenings_of_missing_movie_return_404(): void
    {
        $this->getJson('/api/movies/999999/screenings')->assertNotFound()
            ->assertJsonPath('message', 'Film nie został znaleziony');
    }

    public function test_screening_list_uses_constant_number_of_queries(): void
    {
        $movie = Movie::factory()->create();
        $count = function () use ($movie): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson("/api/movies/{$movie->id}/screenings")->assertOk();

            return count(DB::getQueryLog());
        };

        Screening::factory()->for($movie)->for(Hall::factory())->startingAt(now()->addDay())->create();
        $one = $count();
        Screening::factory()->count(5)->for($movie)->sequence(fn ($s) => ['starts_at' => now()->addDays(2 + $s->index), 'ends_at' => now()->addDays(2 + $s->index)->addHours(2)])->create();
        $six = $count();

        $this->assertSame($one, $six); // NFR-WYD-06: brak N+1
    }

    public function test_search_by_title_and_genre_among_active_movies(): void
    {
        $orbit = Movie::factory()->create(['title' => 'Orbita 9', 'genre' => 'Sci-Fi']);
        Movie::factory()->create(['title' => 'Orbita 10', 'genre' => 'Dramat']);
        Movie::factory()->archived()->create(['title' => 'Orbita stara', 'genre' => 'Sci-Fi']);

        $ids = array_column($this->getJson('/api/movies?search=orbita&genre=sci-fi')->assertOk()->json('data'), 'id');

        $this->assertSame([$orbit->id], $ids);
    }
}
