<?php

namespace Tests\Feature\Catalog;

use App\Models\Hall;
use App\Models\Movie;
use App\Models\Screening;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PSPEC 2.0 STRONA GŁÓWNA; FR-MOV-01…03, FR-MOV-06. */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    private Hall $hall;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        $this->hall = Hall::factory()->create();
    }

    public function test_featured_is_newest_released_movie_with_future_scheduled_screening(): void
    {
        $older = $this->playingMovie(daysAgo: 20);
        $newest = $this->playingMovie(daysAgo: 1);
        $newerWithoutScreening = Movie::factory()->releasedDaysAgo(0)->create();
        $newerOnlyPastScreening = Movie::factory()->releasedDaysAgo(0)->create();
        $this->screening($newerOnlyPastScreening, now()->subHours(5));

        $response = $this->getJson('/api/home')->assertOk();

        $response->assertJsonPath('data.featured.id', $newest->id);
        $this->assertSame([$older->id], array_column($response->json('data.nowPlaying'), 'id'));
        $this->assertNotContains($newerWithoutScreening->id, array_column($response->json('data.nowPlaying'), 'id'));
    }

    public function test_cancelled_screenings_and_archived_movies_do_not_count_as_playing(): void
    {
        $cancelledOnly = Movie::factory()->releasedDaysAgo(1)->create();
        Screening::factory()->for($cancelledOnly)->for($this->hall)->cancelled()->startingAt(now()->addDay())->create();
        $archived = Movie::factory()->releasedDaysAgo(1)->archived()->create();
        $this->screening($archived, now()->addDays(2));

        $this->getJson('/api/home')->assertOk()
            ->assertJsonPath('data.featured', null)   // sekcja ukryta (FR-MOV-01)
            ->assertJsonPath('data.nowPlaying', []);
    }

    public function test_now_playing_is_limited_to_twelve_sorted_by_release_desc_without_featured(): void
    {
        $movies = collect(range(1, 14))->map(fn (int $i) => $this->playingMovie(daysAgo: $i, hourOffset: $i * 4));

        $ids = array_column($this->getJson('/api/home')->json('data.nowPlaying'), 'id');

        $this->assertCount(12, $ids);
        $this->assertSame($movies->slice(1, 12)->pluck('id')->all(), $ids);
    }

    public function test_upcoming_premieres_within_ninety_days_ascending_max_three(): void
    {
        $in5 = Movie::factory()->releasingInDays(5)->create();
        $in90 = Movie::factory()->releasingInDays(90)->create();
        $in30 = Movie::factory()->releasingInDays(30)->create();
        $in60 = Movie::factory()->releasingInDays(60)->create();
        Movie::factory()->releasingInDays(91)->create();
        Movie::factory()->releasedDaysAgo(0)->create(); // premiera dziś – nie jest „nadchodząca”

        $ids = array_column($this->getJson('/api/home')->json('data.upcoming'), 'id');

        $this->assertSame([$in5->id, $in30->id, $in60->id], $ids);
        $this->assertNotContains($in90->id, $ids); // limit 3
    }

    public function test_movie_card_contains_documented_fields(): void
    {
        $movie = $this->playingMovie(daysAgo: 1);

        $this->getJson('/api/home')->assertJsonStructure(['data' => ['featured' => [
            'id', 'title', 'description', 'genre', 'durationMin', 'rating', 'releaseDate',
            'posterUrl', 'bannerUrl', 'featuredImageUrl', 'trailerUrl',
        ]]])->assertJsonPath('data.featured.releaseDate', $movie->release_date->toDateString());
    }

    private function playingMovie(int $daysAgo, int $hourOffset = 0): Movie
    {
        $movie = Movie::factory()->releasedDaysAgo($daysAgo)->create();
        $this->screening($movie, now()->addDay()->addHours($hourOffset));

        return $movie;
    }

    private function screening(Movie $movie, CarbonImmutable $start): Screening
    {
        return Screening::factory()->for($movie)->for(Hall::factory())->startingAt($start)->create();
    }
}
