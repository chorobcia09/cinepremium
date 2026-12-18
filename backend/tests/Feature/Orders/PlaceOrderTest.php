<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use App\Enums\ReservationStatus;
use App\Events\PurchaseStarted;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PricingZone;
use App\Models\Reservation;
use App\Models\Seat;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Services\Reservation\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 4.1 (tablica decyzyjna R1–R6), 4.2, 5.1; FR-RES-01…11, NFR-NIE-01/02, NFR-BEZ-05. */
class PlaceOrderTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
    }

    public function test_places_order_with_reservations_payment_and_history(): void
    {
        Event::fake([PurchaseStarted::class]);
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $ids = $this->seatIds($screening, 2);
        Seat::whereKey($ids[1])->update(['zone_code' => PricingZoneCode::Premium->value]);

        $response = $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $ids])
            ->assertCreated()
            ->assertJsonPath('data.order.status', 'pending_payment')
            ->assertJsonPath('data.order.statusLabel', 'Oczekujące na płatność')
            ->assertJsonPath('data.order.amountPln', '60.00')
            ->assertJsonPath('data.order.expiresAt', '2027-03-10T12:17:00Z')
            ->assertJsonPath('data.order.paymentDeadline', '2027-03-10T12:15:00Z')
            ->assertJsonPath('data.paymentError', null)
            ->assertJsonCount(2, 'data.order.seats');
        $this->assertStringContainsString('/api/dev/p24/pay/', $response->json('data.paymentUrl'));

        $order = Order::firstOrFail();
        $this->assertSame($user->id, $order->user_id);
        $this->assertSame(OrderStatus::PendingPayment, $order->status);
        $this->assertTrue($order->expires_at->equalTo($order->created_at->addMinutes(17)));
        $this->assertMatchesRegularExpression('/^CP-\d{6}-[A-Z0-9]{6}$/', $order->order_number);

        $prices = Reservation::orderBy('seat_id')->pluck('unit_price_pln')->all();
        $this->assertSame(['25.00', '35.00'], $prices);
        $this->assertSame([ReservationStatus::Reserved], Reservation::pluck('status')->unique()->values()->all());

        $payment = Payment::firstOrFail();
        $this->assertSame('60.00', $payment->amount_pln);
        $this->assertSame(PaymentStatus::Started, $payment->status);

        $history = OrderStatusHistory::where('order_id', $order->id)->get();
        $this->assertCount(1, $history);
        $this->assertNull($history[0]->from_status);

        Event::assertDispatched(PurchaseStarted::class);
        $registration = $this->gateway()->registrations[0];
        $this->assertSame(6000, $registration->amountGrosze);
        $this->assertSame('PLN', $registration->currency);
        $this->assertSame($user->email, $registration->email);
        $this->assertStringEndsWith("/orders/{$order->id}/payment-result", $registration->returnUrl);
        $this->assertStringEndsWith('/api/payments/p24/notification', $registration->statusUrl);
    }

    public function test_amount_is_computed_on_server_and_zone_price_change_does_not_alter_existing_order(): void
    {
        $this->actingAsClient();
        $screening = $this->screeningWithSeats();

        $this->postJson('/api/orders', [
            'screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 2),
            'pricePln' => '0.01', 'amountPln' => '0.01',   // NFR-BEZ-05: ceny z żądania są ignorowane
        ])->assertCreated()->assertJsonPath('data.order.amountPln', '50.00');

        PricingZone::whereKey(PricingZoneCode::Normal->value)->update(['current_price_pln' => '40.00']);

        $this->getJson('/api/orders')->assertJsonPath('data.0.amountPln', '50.00');   // NFR-ROZ-03
    }

    public function test_guest_gets_401_and_other_roles_get_403(): void
    {
        $screening = $this->screeningWithSeats();
        $body = ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 1)];

        $this->postJson('/api/orders', $body)->assertUnauthorized();

        foreach ([User::factory()->admin()->create(), User::factory()->entryStaff()->create()] as $staff) {
            $this->actingAsClient($staff);
            $this->postJson('/api/orders', $body)->assertForbidden();
        }
        $this->assertSame(0, Order::count());
    }

    // ---- 4.1: tablica decyzyjna R1–R5 -------------------------------------------------

    public function test_r1_missing_screening_returns_404(): void
    {
        $this->actingAsClient();

        $this->postJson('/api/orders', ['screeningId' => 999999, 'seatIds' => [1]])
            ->assertNotFound()->assertExactJson(['message' => 'Seans nie został znaleziony']);
    }

    public function test_r2_cancelled_or_started_screening_returns_422(): void
    {
        $this->actingAsClient();
        $cancelled = $this->screeningWithSeats();
        $cancelled->update(['status' => 'cancelled']);
        $started = $this->screeningWithSeats(start: CarbonImmutable::now()->subMinute());

        foreach ([$cancelled, $started] as $screening) {
            $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 1)])
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Rezerwacja na ten seans jest niemożliwa.')
                ->assertJsonValidationErrors(['screeningId']);
        }
        $this->assertSame(0, Order::count());
    }

    public function test_r3_seat_count_must_be_between_one_and_ten_and_distinct(): void
    {
        $this->actingAsClient();
        $screening = $this->screeningWithSeats(3, 5);   // 15 miejsc

        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['seatIds']);
        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 11)])
            ->assertUnprocessable()->assertJsonPath('message', 'Wybierz od 1 do 10 miejsc.');
        $ids = $this->seatIds($screening, 2);
        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => [$ids[0], $ids[1], $ids[0]]])
            ->assertUnprocessable()->assertJsonPath('message', 'To samo miejsce nie może wystąpić w zamówieniu więcej niż raz.');

        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 10)])->assertCreated();   // dokładnie 10
        $this->assertSame(1, Order::count());
    }

    public function test_r4_seats_must_belong_to_the_hall_and_be_in_the_online_pool(): void
    {
        $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $other = $this->screeningWithSeats();
        $ids = $this->seatIds($screening, 3);
        Seat::whereKey($ids[1])->update(['pool_status' => PoolStatus::BoxOffice->value]);
        Seat::whereKey($ids[2])->update(['pool_status' => PoolStatus::Disabled->value]);

        $cases = [
            'seat from another hall' => $this->seatIds($other, 1),
            'box office pool' => [$ids[1]],
            'disabled seat' => [$ids[2]],
            'unknown seat' => [999999],
        ];
        foreach ($cases as $name => $seatIds) {
            $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $seatIds])
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Wybrano miejsca niedostępne w sprzedaży online dla tego seansu.');
        }
        $this->assertSame(0, Order::count());
    }

    public function test_r5_taken_seat_returns_409_with_documented_message_and_creates_nothing(): void
    {
        $screening = $this->screeningWithSeats();
        $ids = $this->seatIds($screening, 3);
        $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, [$ids[1]]);
        $this->actingAsClient();

        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => [$ids[0], $ids[1]]])
            ->assertStatus(409)->assertExactJson(['message' => 'Jedno lub więcej wybranych miejsc jest już zajętych!']);

        $this->assertSame(1, Order::count());   // tylko cudze zamówienie
        $this->assertSame(1, Reservation::count());
    }

    public function test_cancelled_reservations_release_seats_for_new_orders(): void
    {
        $screening = $this->screeningWithSeats();
        $ids = $this->seatIds($screening, 1);
        $this->makeOrder(OrderStatus::Expired, User::factory()->create(), $screening, $ids);   // rezerwacje Anulowane
        $this->actingAsClient();

        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $ids])->assertCreated();
    }

    // ---- 4.2: współbieżność i atomowość -----------------------------------------------

    public function test_stale_selection_loses_the_race_on_the_partial_unique_index(): void
    {
        $screening = $this->screeningWithSeats();
        $ids = $this->seatIds($screening, 2);
        $service = app(ReservationService::class);
        $loser = User::factory()->create();

        $selection = $service->verifySelection($screening->id, $ids);   // 4.1 widzi miejsca jako wolne…
        $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, [$ids[1]]);   // …ale ktoś je ubiegł

        try {
            $service->persistOrder($loser, $selection);
            $this->fail('Oczekiwano konfliktu miejsc.');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->status);
            $this->assertSame('Jedno lub więcej wybranych miejsc jest już zajętych!', $e->getMessage());
        }

        $this->assertSame(1, Order::count());          // transakcja wycofana w całości (FR-RES-08)
        $this->assertSame(1, Reservation::count());
        $this->assertSame(1, Payment::count());
    }

    public function test_unexpected_failure_rolls_back_everything_and_returns_500(): void
    {
        $this->mock(PaymentService::class, fn ($mock) => $mock->shouldReceive('createPayment')->andThrow(new RuntimeException('boom')));
        $this->actingAsClient();
        $screening = $this->screeningWithSeats();

        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 2)])
            ->assertStatus(500)->assertExactJson(['message' => 'Wystąpił błąd podczas składania rezerwacji']);

        $this->assertSame(0, Order::count());
        $this->assertSame(0, Reservation::count());
        $this->assertSame(0, OrderStatusHistory::count());
    }

    // ---- 5.1 część B: błąd rejestracji w bramce ---------------------------------------

    public function test_gateway_failure_keeps_pending_order_and_allows_retry(): void
    {
        $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $this->gateway()->failRegistrations();

        $response = $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 1)])
            ->assertCreated()
            ->assertJsonPath('data.paymentUrl', null)
            ->assertJsonPath('data.order.status', 'pending_payment')
            ->assertJsonPath('data.order.actions.0.code', 'retry_payment');
        $this->assertNotNull($response->json('data.paymentError'));
        $orderId = $response->json('data.order.id');
        $this->assertSame(PaymentStatus::Failed, Payment::firstOrFail()->status);

        $this->gateway()->failRegistrations(false);
        $this->postJson("/api/orders/{$orderId}/payments")
            ->assertCreated()
            ->assertJsonPath('data.paymentError', null)
            ->assertJsonStructure(['data' => ['paymentUrl']]);
        $this->assertSame(2, Payment::count());
        $this->assertSame(1, Payment::where('status', PaymentStatus::Started)->count());
    }

    public function test_validation_of_structure(): void
    {
        $this->actingAsClient();

        $this->postJson('/api/orders', [])->assertUnprocessable()->assertJsonValidationErrors(['screeningId', 'seatIds']);
        $this->postJson('/api/orders', ['screeningId' => 'x', 'seatIds' => ['a']])->assertUnprocessable()
            ->assertJsonValidationErrors(['screeningId', 'seatIds.0']);
    }
}
