<?php

namespace Tests\Feature\Admin;

use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\RefundReason;
use App\Enums\ScreeningStatus;
use App\Enums\TicketStatus;
use App\Jobs\ExecuteRefundJob;
use App\Mail\ScreeningCancelledMail;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Refund;
use App\Models\Screening;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 2.0 (zapis i odwołanie seansu); FR-ADM-04, Z13, FR-PAY-08. */
class ScreeningAdminTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    private const OVERLAP = 'W tej sali w wybranym czasie jest już inny seans (między seansami wymagana jest przerwa techniczna co najmniej 15 minut).';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Mail::fake();
        $this->actingAsAdmin();
    }

    private function movie(int $duration = 120, array $attributes = []): Movie
    {
        return Movie::factory()->create(['duration_min' => $duration] + $attributes);
    }

    private function hall(): Hall
    {
        return Hall::factory()->withSeats(2, 5)->create();
    }

    private function screening(Hall $hall, string $startUtc, int $minutes = 120, ?Movie $movie = null): Screening
    {
        return Screening::factory()->for($movie ?? $this->movie($minutes))->for($hall)->startingAt(CarbonImmutable::parse($startUtc, 'UTC'), $minutes)->create();
    }

    private function create(array $body)
    {
        return $this->postJson('/api/admin/screenings', $body);
    }

    // ---- tworzenie --------------------------------------------------------------------

    public function test_creates_a_screening_with_default_end_from_the_movie_duration(): void
    {
        $movie = $this->movie(135);
        $hall = $this->hall();

        $this->create(['movieId' => $movie->id, 'hallId' => $hall->id, 'startsAt' => '2027-03-12T18:00:00Z'])->assertCreated()
            ->assertJsonPath('data.startsAt', '2027-03-12T18:00:00Z')
            ->assertJsonPath('data.endsAt', '2027-03-12T20:15:00Z')
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.statusLabel', 'Zaplanowany')
            ->assertJsonPath('data.movie.id', $movie->id)
            ->assertJsonPath('data.hall.id', $hall->id)
            ->assertJsonPath('data.reservedSeatCount', 0)
            ->assertJsonPath('data.activeOrderCount', 0)
            ->assertJsonPath('data.canChangeSchedule', true);

        $this->create(['movieId' => $movie->id, 'hallId' => $hall->id, 'startsAt' => '2027-03-13T18:00:00+01:00', 'endsAt' => '2027-03-13T19:00:00+01:00'])
            ->assertCreated()->assertJsonPath('data.startsAt', '2027-03-13T17:00:00Z')->assertJsonPath('data.endsAt', '2027-03-13T18:00:00Z');   // strefa w żądaniu → UTC
        $this->assertSame(2, Screening::count());
    }

    public function test_create_validation(): void
    {
        $archived = $this->movie(120, ['is_active' => false]);
        $movie = $this->movie();
        $hall = $this->hall();

        $this->create([])->assertUnprocessable()->assertJsonValidationErrors(['movieId', 'hallId', 'startsAt']);
        $this->create(['movieId' => 999999, 'hallId' => 999999, 'startsAt' => '2027-03-12T18:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors(['movieId', 'hallId']);
        $this->create(['movieId' => $movie->id, 'hallId' => $hall->id, 'startsAt' => 'jutro wieczorem'])->assertUnprocessable()->assertJsonValidationErrors(['startsAt']);

        $this->create(['movieId' => $archived->id, 'hallId' => $hall->id, 'startsAt' => '2027-03-12T18:00:00Z'])
            ->assertUnprocessable()->assertJsonPath('message', 'Film jest zarchiwizowany.')->assertJsonValidationErrors(['movieId']);
        foreach (['2027-03-10T12:00:00Z', '2027-03-09T10:00:00Z'] as $past) {
            $this->create(['movieId' => $movie->id, 'hallId' => $hall->id, 'startsAt' => $past])->assertUnprocessable()
                ->assertJsonPath('message', 'Seans musi zaczynać się w przyszłości.');
        }
        foreach (['2027-03-12T18:00:00Z', '2027-03-12T17:00:00Z'] as $end) {   // koniec = początek i przed początkiem
            $this->create(['movieId' => $movie->id, 'hallId' => $hall->id, 'startsAt' => '2027-03-12T18:00:00Z', 'endsAt' => $end])
                ->assertUnprocessable()->assertJsonPath('message', 'Koniec seansu musi być późniejszy niż początek.')->assertJsonValidationErrors(['endsAt']);
        }
        $this->assertSame(0, Screening::count());
    }

    /** @return array<string, array{string, bool}> początek nowego seansu (120 min) → czy dozwolony; istniejący seans 18:00–20:00 */
    public static function overlapCases(): array
    {
        return [
            'w trakcie istniejącego' => ['2027-03-12T19:00:00Z', false],
            'zaczyna się 14 min po końcu' => ['2027-03-12T20:14:00Z', false],
            'zaczyna się dokładnie 15 min po końcu' => ['2027-03-12T20:15:00Z', true],
            'kończy się 14 min przed początkiem' => ['2027-03-12T15:46:00Z', false],     // koniec 17:46 + 15 min > 18:00
            'kończy się dokładnie 15 min przed' => ['2027-03-12T15:45:00Z', true],       // koniec 17:45 + 15 min = 18:00
            'ten sam czas' => ['2027-03-12T18:00:00Z', false],
            'obejmuje istniejący' => ['2027-03-12T17:00:00Z', false],
        ];
    }

    /** @dataProvider overlapCases */
    #[DataProvider('overlapCases')]
    public function test_overlap_rule_with_15_minute_technical_break(string $start, bool $allowed): void
    {
        $hall = $this->hall();
        $this->screening($hall, '2027-03-12 18:00:00');

        $response = $this->create(['movieId' => $this->movie(120)->id, 'hallId' => $hall->id, 'startsAt' => $start]);

        if ($allowed) {
            $response->assertCreated();
        } else {
            $response->assertUnprocessable()->assertJsonPath('message', self::OVERLAP)->assertJsonValidationErrors(['startsAt']);
            $this->assertSame(1, Screening::count());
        }
    }

    public function test_other_halls_and_cancelled_screenings_do_not_block(): void
    {
        $hall = $this->hall();
        $this->screening($hall, '2027-03-12 18:00:00');
        $this->screening($hall, '2027-03-13 18:00:00')->update(['status' => ScreeningStatus::Cancelled]);

        $this->create(['movieId' => $this->movie()->id, 'hallId' => $this->hall()->id, 'startsAt' => '2027-03-12T18:00:00Z'])->assertCreated();   // inna sala
        $this->create(['movieId' => $this->movie()->id, 'hallId' => $hall->id, 'startsAt' => '2027-03-13T18:00:00Z'])->assertCreated();            // odwołany nie blokuje (Z13)
    }

    // ---- edycja -----------------------------------------------------------------------

    public function test_update_without_reservations_changes_time_hall_and_movie(): void
    {
        $hall = $this->hall();
        $other = $this->hall();
        $screening = $this->screening($hall, '2027-03-12 18:00:00');
        $movie = $this->movie(90);

        $this->putJson("/api/admin/screenings/{$screening->id}", ['startsAt' => '2027-03-12T19:30:00Z'])->assertOk()
            ->assertJsonPath('data.startsAt', '2027-03-12T19:30:00Z')
            ->assertJsonPath('data.endsAt', '2027-03-12T21:30:00Z');   // przesunięcie początku zachowuje czas trwania (120 min)
        $this->putJson("/api/admin/screenings/{$screening->id}", ['endsAt' => '2027-03-12T21:00:00Z'])->assertOk()->assertJsonPath('data.endsAt', '2027-03-12T21:00:00Z');
        $this->putJson("/api/admin/screenings/{$screening->id}", ['hallId' => $other->id, 'movieId' => $movie->id])->assertOk()
            ->assertJsonPath('data.hall.id', $other->id)->assertJsonPath('data.movie.id', $movie->id);
    }

    public function test_update_checks_overlap_but_ignores_the_screening_itself(): void
    {
        $hall = $this->hall();
        $screening = $this->screening($hall, '2027-03-12 18:00:00');
        $this->screening($hall, '2027-03-12 21:00:00');

        $this->putJson("/api/admin/screenings/{$screening->id}", ['startsAt' => '2027-03-12T18:30:00Z', 'endsAt' => '2027-03-12T20:30:00Z'])->assertOk();   // własny slot
        $this->putJson("/api/admin/screenings/{$screening->id}", ['startsAt' => '2027-03-12T19:30:00Z'])->assertUnprocessable()->assertJsonPath('message', self::OVERLAP);
        $this->putJson("/api/admin/screenings/{$screening->id}", ['hallId' => $this->hall()->id, 'startsAt' => '2027-03-12T19:30:00Z'])->assertOk();         // wolna sala
    }

    public function test_update_is_blocked_when_the_screening_has_reservations(): void
    {
        $hall = $this->hall();
        $screening = $this->screening($hall, '2027-03-12 18:00:00');
        $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $startsAt = $screening->starts_at->utc()->format('Y-m-d\TH:i:s\Z');

        $blocked = [
            'sala' => ['hallId' => $this->hall()->id],
            'film' => ['movieId' => $this->movie()->id],
            'początek' => ['startsAt' => '2027-03-12T19:00:00Z'],
            'koniec' => ['endsAt' => '2027-03-12T21:00:00Z'],
        ];
        foreach ($blocked as $name => $body) {
            $this->putJson("/api/admin/screenings/{$screening->id}", $body)->assertStatus(409)
                ->assertJsonPath('message', 'Zmiana sali, filmu lub godziny seansu, na który są rezerwacje, jest zablokowana.');
        }
        $this->putJson("/api/admin/screenings/{$screening->id}", ['hallId' => $hall->id, 'startsAt' => $startsAt])->assertOk();   // te same wartości: brak zmiany
        $this->assertSame('2027-03-12T18:00:00Z', $screening->fresh()->starts_at->utc()->format('Y-m-d\TH:i:s\Z'));
    }

    public function test_cancelled_reservations_do_not_block_an_update(): void
    {
        $hall = $this->hall();
        $screening = $this->screening($hall, '2027-03-12 18:00:00');
        $this->makeOrder(OrderStatus::Expired, User::factory()->create(), $screening, $this->seatIds($screening, 1));

        $this->putJson("/api/admin/screenings/{$screening->id}", ['startsAt' => '2027-03-12T19:00:00Z'])->assertOk();
    }

    public function test_update_rules_for_cancelled_unknown_archived_and_past(): void
    {
        $hall = $this->hall();
        $screening = $this->screening($hall, '2027-03-12 18:00:00');
        $archived = $this->movie(120, ['is_active' => false]);

        $this->putJson("/api/admin/screenings/{$screening->id}", ['movieId' => $archived->id])->assertUnprocessable()->assertJsonValidationErrors(['movieId']);
        $this->putJson("/api/admin/screenings/{$screening->id}", ['startsAt' => '2027-03-09T18:00:00Z'])->assertUnprocessable()->assertJsonPath('message', 'Seans musi zaczynać się w przyszłości.');
        $this->putJson("/api/admin/screenings/{$screening->id}", ['hallId' => 999999])->assertUnprocessable()->assertJsonValidationErrors(['hallId']);
        $this->putJson('/api/admin/screenings/999999', ['startsAt' => '2027-03-12T19:00:00Z'])->assertNotFound()->assertJsonPath('message', 'Seans nie został znaleziony');

        $screening->update(['status' => ScreeningStatus::Cancelled]);
        $this->putJson("/api/admin/screenings/{$screening->id}", ['startsAt' => '2027-03-12T19:00:00Z'])->assertStatus(409)->assertJsonPath('message', 'Seans jest odwołany. Nie można go edytować.');
    }

    // ---- lista i szczegóły ------------------------------------------------------------

    public function test_list_and_show_with_counts_and_filters(): void
    {
        $hall = $this->hall();
        $second = $this->hall();
        $movie = $this->movie();
        $early = $this->screening($hall, '2027-03-12 10:00:00', 120, $movie);
        $late = $this->screening($second, '2027-03-14 10:00:00');
        $cancelled = $this->screening($hall, '2027-03-13 10:00:00');
        $cancelled->update(['status' => ScreeningStatus::Cancelled]);
        $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $early, $this->seatIds($early, 2));
        $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $early, $this->seatIds($early, 1, 2));
        $this->makeOrder(OrderStatus::Expired, User::factory()->create(), $early, $this->seatIds($early, 1, 3));

        $all = $this->getJson('/api/admin/screenings')->assertOk();
        $this->assertSame([$early->id, $cancelled->id, $late->id], array_column($all->json('data'), 'id'));   // od najwcześniejszego
        $this->assertSame([3, 0, 0], array_column($all->json('data'), 'reservedSeatCount'));               // Zarezerwowane: 2 (opłacone) + 1 (oczekujące)
        $this->assertSame([2, 0, 0], array_column($all->json('data'), 'activeOrderCount'));                // opłacone + oczekujące
        $this->assertSame([false, false, true], array_column($all->json('data'), 'canChangeSchedule'));    // rezerwacje / odwołany / wolny

        $ids = fn (string $query) => array_column($this->getJson("/api/admin/screenings?{$query}")->assertOk()->json('data'), 'id');
        $this->assertSame([$late->id], $ids("hallId={$second->id}"));
        $this->assertSame([$early->id], $ids("movieId={$movie->id}"));
        $this->assertSame([$cancelled->id], $ids('status=cancelled'));
        $this->assertSame([$cancelled->id, $late->id], $ids('from=2027-03-13T00:00:00Z'));
        $this->assertSame([$early->id, $cancelled->id], $ids('to=2027-03-14T00:00:00Z'));
        $this->getJson('/api/admin/screenings?status=bogus')->assertUnprocessable();

        $this->getJson("/api/admin/screenings/{$early->id}")->assertOk()->assertJsonPath('data.reservedSeatCount', 3)->assertJsonPath('data.movie.title', $movie->title);
        $this->getJson('/api/admin/screenings/999999')->assertNotFound();
    }

    // ---- odwołanie --------------------------------------------------------------------

    public function test_cancelling_without_active_orders_needs_no_confirmation(): void
    {
        $screening = $this->screening($this->hall(), '2027-03-12 18:00:00');

        $this->postJson("/api/admin/screenings/{$screening->id}/cancel")->assertOk()
            ->assertJsonPath('data.screening.status', 'cancelled')->assertJsonPath('data.screening.statusLabel', 'Odwołany')
            ->assertJsonPath('data.screening.canChangeSchedule', false)
            ->assertJsonPath('data.ordersCancelled', 0)->assertJsonPath('data.refundsOrdered', 0);

        Mail::assertNothingQueued();
        $this->postJson("/api/admin/screenings/{$screening->id}/cancel")->assertStatus(409)->assertJsonPath('message', 'Seans jest już odwołany.');
        $this->postJson('/api/admin/screenings/999999/cancel')->assertNotFound();
    }

    public function test_cancelling_with_active_orders_requires_confirmation_and_changes_nothing_without_it(): void
    {
        $screening = $this->screening($this->hall(), '2027-03-12 18:00:00');
        $paid = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1, 1));

        foreach ([[], ['confirm' => false]] as $body) {
            $this->postJson("/api/admin/screenings/{$screening->id}/cancel", $body)->assertUnprocessable()
                ->assertJsonPath('message', 'Odwołanie seansu z aktywnymi zamówieniami (2) wymaga potwierdzenia.')->assertJsonValidationErrors(['confirm']);
        }
        $this->assertSame(ScreeningStatus::Scheduled, $screening->fresh()->status);
        $this->assertSame(OrderStatus::Paid, $paid->fresh()->status);
    }

    public function test_confirmed_cancellation_cancels_orders_orders_refunds_cancels_tickets_and_notifies_clients(): void
    {
        Bus::fake([ExecuteRefundJob::class]);
        $screening = $this->screeningWithSeats(2, 5, CarbonImmutable::parse('2027-03-12 18:00:00', 'UTC'));
        $other = $this->screeningWithSeats();
        $paidUser = User::factory()->create();
        $pendingUser = User::factory()->create();
        $paid = $this->paidOrderWithTickets($paidUser, $screening, $this->seatIds($screening, 2));
        $pending = $this->makeOrder(OrderStatus::PendingPayment, $pendingUser, $screening, $this->seatIds($screening, 1, 2));
        $untouched = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $other, $this->seatIds($other, 1));

        $this->postJson("/api/admin/screenings/{$screening->id}/cancel", ['confirm' => true])->assertOk()
            ->assertJsonPath('data.screening.status', 'cancelled')
            ->assertJsonPath('data.ordersCancelled', 2)
            ->assertJsonPath('data.refundsOrdered', 1)
            ->assertJsonPath('data.screening.activeOrderCount', 0);

        $this->assertSame(OrderStatus::CancelledBeforePayment, $pending->fresh()->status);
        $this->assertSame(OrderStatus::CancelledRefundOrdered, $paid->fresh()->status);
        $this->assertSame(OrderStatus::Paid, $untouched->fresh()->status);
        $refund = Refund::firstOrFail();
        $this->assertSame(RefundReason::ScreeningCancelled, $refund->reason);
        Bus::assertDispatchedTimes(ExecuteRefundJob::class, 1);
        $this->assertSame([TicketStatus::Cancelled], Ticket::pluck('status')->unique()->values()->all());
        $this->assertSame(ChangeSource::Admin, OrderStatusHistory::where('order_id', $paid->id)->latest('id')->first()->changed_by);
        Mail::assertQueued(ScreeningCancelledMail::class, 2);
        Mail::assertQueued(ScreeningCancelledMail::class, fn ($m) => $m->hasTo($paidUser->email) && $m->refundOrdered);
        Mail::assertQueued(ScreeningCancelledMail::class, fn ($m) => $m->hasTo($pendingUser->email) && ! $m->refundOrdered);
    }

    public function test_cancelled_screening_cannot_be_booked_and_leaves_the_public_schedule(): void
    {
        $screening = $this->screeningWithSeats(1, 3, CarbonImmutable::now()->addDays(2));
        $this->postJson("/api/admin/screenings/{$screening->id}/cancel")->assertOk();

        $this->getJson("/api/screenings/{$screening->id}/seats")->assertJsonPath('data.bookable', false);
        $this->getJson("/api/movies/{$screening->movie_id}/screenings")->assertJsonPath('data', []);
        $this->actingAsClient();
        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 1)])
            ->assertUnprocessable()->assertJsonPath('message', 'Rezerwacja na ten seans jest niemożliwa.');
    }

    public function test_interrupted_cancellation_is_completed_by_the_scheduled_job(): void
    {
        Bus::fake([ExecuteRefundJob::class]);
        $screening = $this->screeningWithSeats();
        $paid = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $screening->update(['status' => ScreeningStatus::Cancelled]);   // status ustawiony, ale zamówienia nieprzetworzone (np. awaria)

        $this->artisan('orders:expire')->assertSuccessful();

        $this->assertSame(OrderStatus::CancelledRefundOrdered, $paid->fresh()->status);
        $this->assertSame(RefundReason::ScreeningCancelled, Refund::firstOrFail()->reason);
        $this->artisan('orders:expire')->assertSuccessful();   // ponowne uruchomienie nic nie dubluje
        $this->assertSame(1, Refund::count());
        Mail::assertQueued(ScreeningCancelledMail::class, 1);
    }

    public function test_client_sees_the_refund_after_an_admin_cancels_the_screening(): void
    {
        $client = User::factory()->create();
        $screening = $this->screeningWithSeats(1, 3, CarbonImmutable::now()->addDays(2));
        $order = $this->makeOrder(OrderStatus::Paid, $client, $screening, $this->seatIds($screening, 1));
        $this->postJson("/api/admin/screenings/{$screening->id}/cancel", ['confirm' => true])->assertOk();

        $this->actingAsClient($client);
        $this->getJson("/api/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.status', 'cancelled_refund_ordered')
            ->assertJsonPath('data.refundStatus', 'ordered')
            ->assertJsonPath('data.screening.status', 'cancelled');
        $this->assertSame(0, Order::where('status', OrderStatus::Paid)->count());
    }
}
