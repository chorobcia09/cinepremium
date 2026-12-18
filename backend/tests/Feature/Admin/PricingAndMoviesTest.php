<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PricingZoneCode;
use App\Models\Movie;
use App\Models\PricingZone;
use App\Models\Screening;
use App\Models\Seat;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 2.0 KONFIGURACJA (zmiana ceny strefy, usunięcie filmu); FR-ADM-02, FR-ADM-03, Z12, NFR-ROZ-03. */
class PricingAndMoviesTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        $this->actingAsAdmin();
    }

    // ---- cennik -----------------------------------------------------------------------

    public function test_lists_zones_in_fixed_order_with_initial_prices(): void
    {
        $this->getJson('/api/admin/pricing-zones')->assertOk()->assertExactJson(['data' => [
            ['code' => 'normal', 'label' => 'Normalny', 'pricePln' => '25.00'],
            ['code' => 'premium', 'label' => 'Premium', 'pricePln' => '35.00'],
            ['code' => 'vip', 'label' => 'VIP', 'pricePln' => '50.00'],
        ]]);
    }

    public function test_price_change_applies_to_new_orders_only(): void
    {
        $client = User::factory()->create();
        $screening = $this->screeningWithSeats(1, 3, CarbonImmutable::now()->addDays(2));
        $ids = $this->seatIds($screening, 2);

        $this->actingAsClient($client);
        $oldOrderId = $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => [$ids[0]]])->assertCreated()
            ->assertJsonPath('data.order.amountPln', '25.00')->json('data.order.id');

        $this->actingAsAdmin();
        $this->putJson('/api/admin/pricing-zones/normal', ['pricePln' => 27.5])->assertOk()
            ->assertExactJson(['data' => ['code' => 'normal', 'label' => 'Normalny', 'pricePln' => '27.50']]);

        $this->getJson("/api/screenings/{$screening->id}/seats")->assertJsonPath('data.zones.0.pricePln', '27.50')->assertJsonPath('data.seats.0.pricePln', '27.50');
        $this->actingAsClient($client);
        $this->getJson("/api/orders/{$oldOrderId}")->assertJsonPath('data.amountPln', '25.00');   // NFR-ROZ-03: stare zamówienie bez zmian
        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => [$ids[1]]])->assertCreated()->assertJsonPath('data.order.amountPln', '27.50');
        $this->assertSame(2750, $this->gateway()->registrations[1]->amountGrosze);
    }

    public function test_price_validation(): void
    {
        foreach ([0, -5, 'abc', 100000, 12.345, null, ''] as $bad) {
            $this->putJson('/api/admin/pricing-zones/vip', ['pricePln' => $bad])->assertUnprocessable()->assertJsonValidationErrors(['pricePln']);
        }
        $this->putJson('/api/admin/pricing-zones/vip', ['pricePln' => '99999.99'])->assertOk()->assertJsonPath('data.pricePln', '99999.99');
        $this->putJson('/api/admin/pricing-zones/vip', ['pricePln' => '0.01'])->assertOk()->assertJsonPath('data.pricePln', '0.01');
        $this->putJson('/api/admin/pricing-zones/gold', ['pricePln' => 10])->assertNotFound();
        $this->assertSame('0.01', PricingZone::find(PricingZoneCode::Vip->value)->current_price_pln);
    }

    // ---- filmy ------------------------------------------------------------------------

    private function movieBody(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Nowy film', 'description' => 'Opis filmu.', 'genre' => 'Dramat', 'durationMin' => 120, 'rating' => 7.5,
            'releaseDate' => '2027-04-01', 'posterUrl' => 'https://cdn.example.com/p.jpg', 'bannerUrl' => 'https://cdn.example.com/b.jpg',
            'trailerUrl' => 'https://www.youtube.com/embed/abc', 'featuredImageUrl' => null,
        ], $overrides);
    }

    public function test_creates_a_movie(): void
    {
        $this->postJson('/api/admin/movies', $this->movieBody(['description' => null, 'featuredImageUrl' => 'https://cdn.example.com/f.jpg']))
            ->assertCreated()
            ->assertJsonPath('data.title', 'Nowy film')
            ->assertJsonPath('data.durationMin', 120)
            ->assertJsonPath('data.rating', 7.5)
            ->assertJsonPath('data.releaseDate', '2027-04-01')
            ->assertJsonPath('data.featuredImageUrl', 'https://cdn.example.com/f.jpg')
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.screeningCount', 0);

        $this->assertSame('', Movie::firstOrFail()->description);   // opis może być pusty (6.4: 0{znak})
    }

    public function test_movie_validation(): void
    {
        $this->postJson('/api/admin/movies', [])->assertUnprocessable()->assertJsonValidationErrors(['title', 'genre', 'durationMin', 'rating', 'releaseDate', 'posterUrl', 'bannerUrl', 'trailerUrl']);
        $this->postJson('/api/admin/movies', $this->movieBody([
            'title' => str_repeat('x', 256), 'genre' => str_repeat('g', 101), 'durationMin' => 0, 'rating' => 10.5,
            'releaseDate' => '01.04.2027', 'posterUrl' => 'javascript:alert(1)', 'bannerUrl' => 'ftp://x.pl/b.jpg', 'trailerUrl' => 'nie-url',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['title', 'genre', 'durationMin', 'rating', 'releaseDate', 'posterUrl', 'bannerUrl', 'trailerUrl']);
        $this->postJson('/api/admin/movies', $this->movieBody(['rating' => 8.55]))->assertUnprocessable()->assertJsonValidationErrors(['rating']);
        $this->postJson('/api/admin/movies', $this->movieBody(['durationMin' => 1000]))->assertUnprocessable()->assertJsonValidationErrors(['durationMin']);
        $this->postJson('/api/admin/movies', $this->movieBody(['rating' => 0, 'durationMin' => 1]))->assertCreated();   // granice dozwolone

        $this->assertSame(1, Movie::count());
    }

    public function test_lists_all_movies_including_archived_with_filters(): void
    {
        $active = Movie::factory()->create(['title' => 'Orbita 9', 'release_date' => '2027-01-01']);
        $archived = Movie::factory()->archived()->create(['title' => 'Orbita stara', 'release_date' => '2026-01-01']);
        Movie::factory()->create(['title' => 'Inny', 'release_date' => '2027-02-01']);
        Screening::factory()->for($active)->count(2)->create();

        $all = $this->getJson('/api/admin/movies')->assertOk();
        $this->assertSame(['Inny', 'Orbita 9', 'Orbita stara'], array_column($all->json('data'), 'title'));   // od najnowszej premiery
        $this->assertSame([0, 2, 0], array_column($all->json('data'), 'screeningCount'));
        $this->assertSame([false], array_unique(array_column(array_filter($all->json('data'), fn ($m) => $m['id'] === $archived->id), 'isActive')));

        $this->assertSame(['Orbita stara'], array_column($this->getJson('/api/admin/movies?status=archived')->json('data'), 'title'));
        $this->assertSame(['Inny', 'Orbita 9'], array_column($this->getJson('/api/admin/movies?status=active')->json('data'), 'title'));
        $this->assertSame(['Orbita 9', 'Orbita stara'], array_column($this->getJson('/api/admin/movies?search=orbita')->json('data'), 'title'));
        $this->getJson('/api/admin/movies?perPage=2')->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 3);
        $this->getJson('/api/admin/movies?status=bogus')->assertUnprocessable();
    }

    public function test_updates_a_movie_and_restores_it_from_the_archive(): void
    {
        $movie = Movie::factory()->archived()->create();

        $this->putJson("/api/admin/movies/{$movie->id}", $this->movieBody(['title' => 'Zmieniony', 'isActive' => true]))
            ->assertOk()->assertJsonPath('data.title', 'Zmieniony')->assertJsonPath('data.isActive', true);
        $this->assertTrue($movie->fresh()->is_active);

        $this->putJson("/api/admin/movies/{$movie->id}", $this->movieBody(['title' => 'Bez zmiany archiwum']))->assertOk()->assertJsonPath('data.isActive', true);   // brak isActive = bez zmiany
        $this->putJson("/api/admin/movies/{$movie->id}", $this->movieBody(['durationMin' => 0]))->assertUnprocessable();
        $this->putJson('/api/admin/movies/999999', $this->movieBody())->assertNotFound()->assertJsonPath('message', 'Film nie został znaleziony');
        $this->getJson('/api/admin/movies/999999')->assertNotFound();
        $this->getJson("/api/admin/movies/{$movie->id}")->assertOk()->assertJsonPath('data.id', $movie->id);
    }

    public function test_movie_without_screenings_is_deleted_and_with_screenings_only_archived(): void
    {
        $plain = Movie::factory()->create();
        $withFuture = Movie::factory()->create();
        $withPast = Movie::factory()->create();
        $withCancelled = Movie::factory()->create();
        Screening::factory()->for($withFuture)->startingAt(CarbonImmutable::now()->addDay())->create();
        Screening::factory()->for($withPast)->startingAt(CarbonImmutable::now()->subDays(5))->create();
        Screening::factory()->for($withCancelled)->cancelled()->startingAt(CarbonImmutable::now()->addDay())->create();

        $this->deleteJson("/api/admin/movies/{$plain->id}")->assertOk()->assertExactJson(['data' => ['result' => 'deleted', 'movie' => null]]);
        $this->assertNull(Movie::find($plain->id));

        foreach ([$withFuture, $withPast, $withCancelled] as $movie) {
            $this->deleteJson("/api/admin/movies/{$movie->id}")->assertOk()
                ->assertJsonPath('data.result', 'archived')->assertJsonPath('data.movie.isActive', false)->assertJsonPath('data.movie.screeningCount', 1);
            $this->assertNotNull(Movie::find($movie->id));   // Z12: film z seansami zostaje
            $this->assertFalse(Movie::find($movie->id)->is_active);
        }
        $this->deleteJson("/api/admin/movies/{$withFuture->id}")->assertOk()->assertJsonPath('data.result', 'archived');   // ponowne archiwizowanie jest bezpieczne
        $this->deleteJson('/api/admin/movies/999999')->assertNotFound();
    }

    public function test_archived_movie_leaves_the_public_offer_but_keeps_its_card(): void
    {
        $movie = Movie::factory()->releasedDaysAgo(2)->create();
        Screening::factory()->for($movie)->startingAt(CarbonImmutable::now()->addDay())->create();
        $this->getJson('/api/home')->assertJsonPath('data.featured.id', $movie->id);

        $this->deleteJson("/api/admin/movies/{$movie->id}")->assertOk();

        $this->getJson('/api/home')->assertJsonPath('data.featured', null);
        $this->assertSame([], $this->getJson('/api/movies')->json('data'));
        $this->getJson("/api/movies/{$movie->id}")->assertOk()->assertJsonPath('data.title', $movie->title);   // karta nadal dostępna (zamówienia, bilety)
    }

    public function test_archiving_does_not_touch_existing_orders(): void
    {
        $movie = Movie::factory()->releasedDaysAgo(2)->create();
        $screening = Screening::factory()->for($movie)->startingAt(CarbonImmutable::now()->addDays(2))->create();
        $order = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $this->screeningWithSeats(), [Seat::query()->value('id')]);

        $this->deleteJson("/api/admin/movies/{$movie->id}")->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertNotNull(Screening::find($screening->id));
    }
}
