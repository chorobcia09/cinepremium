<?php

namespace Tests\Feature\Tickets;

use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Jobs\TicketMaintenanceJob;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Payment\RefundService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** ZAKOŃCZENIE SEANSU, SYGNAŁ ANULOWANIA i cały przebieg: płatność → bilety → wejście (FR-TCK-02, FR-RES-13, FR-TCK-09). */
class TicketLifecycleTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Mail::fake();
    }

    // ---- ZAKOŃCZENIE SEANSU -----------------------------------------------------------

    public function test_active_tickets_expire_when_the_screening_ends(): void
    {
        $user = User::factory()->create();
        $endsNow = $this->screeningWithSeats(start: CarbonImmutable::now()->subHours(2));            // kończy się dokładnie teraz
        $endsLater = $this->screeningWithSeats(start: CarbonImmutable::now()->subHours(2)->addSecond());
        $this->paidOrderWithTickets($user, $endsNow, $this->seatIds($endsNow, 2));
        $this->paidOrderWithTickets($user, $endsLater, $this->seatIds($endsLater, 1));
        [$used, $active] = Ticket::orderBy('id')->take(2)->get();
        $used->update(['status' => TicketStatus::Used, 'scanned_at' => now()->subHours(2)]);
        $stillRunning = Ticket::orderBy('id')->get()[2];   // bilet z drugiego zamówienia (seans jeszcze trwa)

        dispatch_sync(new TicketMaintenanceJob);

        $this->assertSame(TicketStatus::Used, $used->fresh()->status);          // wykorzystany zostaje
        $this->assertSame(TicketStatus::Expired, $active->fresh()->status);     // niewykorzystany → Wygasły
        $this->assertSame(TicketStatus::Active, $stillRunning->fresh()->status);  // seans jeszcze trwa
    }

    public function test_maintenance_is_scheduled_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('tickets:maintain')->assertSuccessful();
    }

    // ---- SYGNAŁ ANULOWANIA ------------------------------------------------------------

    public function test_cancelling_a_paid_order_cancels_its_active_tickets(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(3, 5);
        $order = $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 2));
        $other = $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 1, 2));

        $this->postJson("/api/orders/{$order->id}/cancel")->assertOk();

        $statuses = Ticket::whereHas('reservation', fn ($q) => $q->where('order_id', $order->id))->pluck('status')->unique()->values()->all();
        $this->assertSame([TicketStatus::Cancelled], $statuses);
        $this->assertSame(TicketStatus::Active, Ticket::whereHas('reservation', fn ($q) => $q->where('order_id', $other->id))->firstOrFail()->status);
        $this->getJson('/api/tickets')->assertJsonCount(1, 'data');   // lista „Moje bilety” pokazuje tylko bilet drugiego zamówienia
    }

    public function test_cancelling_the_screening_cancels_tickets_of_paid_orders(): void
    {
        $screening = $this->screeningWithSeats();
        $order = $this->paidOrderWithTickets(User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $screening->update(['status' => 'cancelled']);

        app(RefundService::class)->handleScreeningCancelled($screening->fresh());

        $this->assertSame(OrderStatus::CancelledRefundOrdered, $order->fresh()->status);
        $this->assertSame(TicketStatus::Cancelled, Ticket::firstOrFail()->status);
    }

    // ---- cały przebieg ----------------------------------------------------------------

    public function test_full_journey_from_payment_to_entry(): void
    {
        $client = $this->actingAsClient();
        $screening = $this->screeningWithSeats(start: CarbonImmutable::now()->addHours(3));
        $orderId = $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 2)])
            ->assertCreated()->json('data.order.id');
        $this->getJson('/api/tickets')->assertJsonCount(0, 'data');                       // przed płatnością brak biletów

        $this->notifyPayment($this->paymentOf(Order::findOrFail($orderId)), CarbonImmutable::now())->assertOk();   // webhook Przelewy24

        $tickets = $this->getJson('/api/tickets')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertSame(['A', 'A'], array_column(array_column($tickets, 'seat'), 'rowLabel'));
        $this->get("/api/orders/{$orderId}/tickets/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // widz pokazuje kod QR z „Moich biletów”, bileter skanuje
        $this->actingAsClient(User::factory()->entryStaff()->create());
        $code = $tickets[0]['qrContent'];
        $this->postJson('/api/entry/verify', ['screeningId' => $screening->id, 'code' => $code])->assertJsonPath('data.result', 'valid');
        $this->postJson('/api/entry/admit', ['screeningId' => $screening->id, 'code' => $code])->assertJsonPath('data.result', 'valid');
        $this->postJson('/api/entry/admit', ['screeningId' => $screening->id, 'code' => $code])->assertJsonPath('data.result', 'used');

        // po wejściu klient nie może już anulować całego zamówienia (FR-RES-13)
        $this->actingAsClient($client);
        $this->postJson("/api/orders/{$orderId}/cancel")->assertStatus(409);
        $this->getJson('/api/tickets?scope=history')->assertJsonPath('data.0.status', 'used');   // wykorzystany bilet przechodzi do historii
        $this->getJson('/api/tickets')->assertJsonCount(1, 'data');                               // drugi bilet nadal aktywny

        // po seansie: niewykorzystany bilet wygasa, a zamówienie jest zrealizowane
        $this->travel(6)->hours();
        $this->artisan('orders:expire')->assertSuccessful();
        $this->artisan('tickets:maintain')->assertSuccessful();
        $this->assertSame(OrderStatus::Completed, Order::findOrFail($orderId)->status);
        $this->assertEqualsCanonicalizing([TicketStatus::Used, TicketStatus::Expired], Ticket::pluck('status')->all());
        $this->getJson('/api/tickets')->assertJsonCount(0, 'data');
        $this->getJson('/api/tickets?scope=history')->assertJsonCount(2, 'data');
    }

    public function test_cancelled_tickets_are_refused_at_the_gate(): void
    {
        $client = $this->actingAsClient();
        $screening = $this->screeningWithSeats(start: CarbonImmutable::now()->addHours(5));
        $order = $this->paidOrderWithTickets($client, $screening, $this->seatIds($screening, 1));
        $code = Ticket::firstOrFail()->ticket_code;
        $this->postJson("/api/orders/{$order->id}/cancel")->assertOk();

        $this->actingAsClient(User::factory()->entryStaff()->create());
        $this->postJson('/api/entry/admit', ['screeningId' => $screening->id, 'code' => $code])->assertJsonPath('data.result', 'invalid');
    }
}
