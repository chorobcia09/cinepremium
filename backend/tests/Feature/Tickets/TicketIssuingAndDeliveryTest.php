<?php

namespace Tests\Feature\Tickets;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Events\OrderPaid;
use App\Jobs\SendTicketsJob;
use App\Mail\TicketsMail;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketDelivery;
use App\Models\User;
use App\Services\Ticket\TicketService;
use App\Support\TicketCodes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 6.0: SYGNAŁ OPŁACENIA, WYSYŁKA (ponowienia 1/5/15 min); FR-TCK-02/03/06/07, NFR-NIE-08, NFR-ROZ-02. */
class TicketIssuingAndDeliveryTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
    }

    // ---- SYGNAŁ OPŁACENIA -------------------------------------------------------------

    public function test_paid_signal_issues_tickets_and_emails_pdf_with_summary(): void
    {
        Mail::fake();
        $user = User::factory()->create(['first_name' => 'Ewa']);
        $screening = $this->screeningWithSeats(start: CarbonImmutable::parse('2027-03-12 18:30:00', 'UTC'));   // 19:30 czasu kina (CET)
        $order = $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 2));

        OrderPaid::dispatch($order);

        $tickets = Ticket::orderBy('id')->get();
        $this->assertCount(2, $tickets);
        foreach ($tickets as $ticket) {
            $this->assertSame(TicketStatus::Active, $ticket->status);
            $this->assertMatchesRegularExpression('/^TK-[A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5}$/', $ticket->ticket_code);
            $this->assertSame(hash('sha256', 'CPTK1.'.$ticket->ticket_code), $ticket->qr_code_hash);
            $this->assertNull($ticket->scanned_at);
        }
        $this->assertCount(2, $tickets->pluck('ticket_code')->unique());

        $delivery = TicketDelivery::firstOrFail();
        $this->assertSame(DeliveryStatus::Sent, $delivery->status);
        $this->assertSame(1, $delivery->attempt_count);
        $this->assertTrue($delivery->sent_at->equalTo(CarbonImmutable::now()));
        $this->assertNull($delivery->error_code);

        Mail::assertSent(TicketsMail::class, 1);
        Mail::assertSent(TicketsMail::class, function (TicketsMail $mail) use ($user, $tickets, $order, $screening) {
            $html = $mail->render();
            $screening->load('movie', 'hall');

            return $mail->hasTo($user->email)
                && str_starts_with($mail->pdf, '%PDF-')
                && str_contains($mail->pdf, $tickets[0]->ticket_code)
                && str_contains($mail->pdf, $tickets[1]->ticket_code)
                && str_contains($mail->pdf, '12.03.2027 19:30')                       // czas lokalny kina w PDF (NFR-NIE-04)
                && str_contains($html, 'Ewa')
                && str_contains($html, $screening->movie->title)
                && str_contains($html, '12.03.2027 19:30')
                && str_contains($html, $screening->hall->name)
                && str_contains($html, 'rząd A, miejsce 1')
                && str_contains($html, $order->order_number)
                && count($mail->attachments()) === 1;
        });
    }

    public function test_signal_is_idempotent(): void
    {
        Mail::fake();
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 2));

        OrderPaid::dispatch($order);
        OrderPaid::dispatch($order);
        $this->assertNull(app(TicketService::class)->issueTickets($order->id));

        $this->assertSame(2, Ticket::count());
        $this->assertSame(1, TicketDelivery::count());
        Mail::assertSent(TicketsMail::class, 1);   // NFR-ROZ-02: bez duplikatów biletów i e-maili
    }

    public function test_only_paid_orders_get_tickets(): void
    {
        $screening = $this->screeningWithSeats(3, 5);
        foreach ([OrderStatus::PendingPayment, OrderStatus::Expired, OrderStatus::CancelledBeforePayment, OrderStatus::LatePaymentRefund, OrderStatus::CancelledRefundOrdered] as $i => $status) {
            $order = $this->makeOrder($status, User::factory()->create(), $screening, $this->seatIds($screening, 1, $i));

            $this->assertNull(app(TicketService::class)->issueTickets($order->id));
        }

        $this->assertSame(0, Ticket::count());
        $this->assertSame(0, TicketDelivery::count());
    }

    public function test_reconciliation_issues_missing_tickets_only_for_screenings_that_are_not_over(): void
    {
        Mail::fake();
        $upcoming = $this->screeningWithSeats();
        $ended = $this->screeningWithSeats(start: CarbonImmutable::now()->subHours(3));
        $missing = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $upcoming, $this->seatIds($upcoming, 1));
        $stale = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $ended, $this->seatIds($ended, 1));
        $done = $this->paidOrderWithTickets(User::factory()->create(), $upcoming, $this->seatIds($upcoming, 1, 1));

        $this->artisan('tickets:maintain')->assertSuccessful();

        $this->assertSame(1, Ticket::whereHas('reservation', fn ($q) => $q->where('order_id', $missing->id))->count());
        $this->assertSame(0, Ticket::whereHas('reservation', fn ($q) => $q->where('order_id', $stale->id))->count());
        $this->assertSame(1, Ticket::whereHas('reservation', fn ($q) => $q->where('order_id', $done->id))->count());   // bez duplikatu
        $this->assertSame(2, TicketDelivery::count());
    }

    public function test_webhook_to_tickets_without_any_manual_step(): void
    {
        Mail::fake();
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 2)])->assertCreated();
        $payment = $this->paymentOf(Order::firstOrFail());

        $this->notifyPayment($payment, CarbonImmutable::now())->assertOk();

        $this->assertSame(2, Ticket::count());
        Mail::assertSent(TicketsMail::class, fn (TicketsMail $m) => $m->hasTo($user->email));
        // powtórzony webhook nie wystawia biletów drugi raz
        $this->notifyPayment($payment, CarbonImmutable::now())->assertOk();
        $this->assertSame(2, Ticket::count());
        Mail::assertSent(TicketsMail::class, 1);
    }

    public function test_ticket_codes_have_enough_entropy_and_normalize_manual_input(): void
    {
        $codes = array_map(fn () => TicketCodes::generate(), range(1, 200));

        $this->assertCount(200, array_unique($codes));
        $this->assertSame('TK-7H2KQ-9XM4P', TicketCodes::normalize(' tk7h2kq9xm4p '));
        $this->assertSame('TK-7H2KQ-9XM4P', TicketCodes::normalize('tk-7h2kq 9xm4p'));
        $this->assertSame(64, strlen(TicketCodes::hash(TicketCodes::qrContent($codes[0]))));
    }

    // ---- WYSYŁKA: ponowienia ----------------------------------------------------------

    private function failingMail(int $failures): void
    {
        $calls = 0;
        $pending = Mockery::mock(PendingMail::class);
        $pending->shouldReceive('send')->andReturnUsing(function () use (&$calls, $failures) {
            if (++$calls <= $failures) {
                throw new RuntimeException('smtp down');
            }
        });
        Mail::shouldReceive('to')->andReturn($pending);
    }

    private function pendingDelivery(): TicketDelivery
    {
        Bus::fake([SendTicketsJob::class]);   // zadanie nie uruchamia się samo, wywołujemy deliver() ręcznie
        $screening = $this->screeningWithSeats();
        $order = $this->paidOrderWithTickets(User::factory()->create(), $screening, $this->seatIds($screening, 1));

        return TicketDelivery::where('order_id', $order->id)->firstOrFail();
    }

    public function test_failed_deliveries_are_retried_after_1_5_and_15_minutes_then_fail_but_tickets_stay_active(): void
    {
        $delivery = $this->pendingDelivery();
        $this->failingMail(99);
        $service = app(TicketService::class);

        foreach ([[1, 1], [2, 5], [3, 15]] as [$attempt, $minutes]) {
            $service->deliver($delivery->id);

            $delivery->refresh();
            $this->assertSame(DeliveryStatus::Pending, $delivery->status);
            $this->assertSame($attempt, $delivery->attempt_count);
            $this->assertSame('RuntimeException', $delivery->error_code);
            $this->assertTrue($delivery->next_attempt_at->equalTo(CarbonImmutable::now()->addMinutes($minutes)), "próba {$attempt}");
            Bus::assertDispatched(SendTicketsJob::class, fn (SendTicketsJob $job) => $job->deliveryId === $delivery->id && $job->delay?->equalTo(CarbonImmutable::now()->addMinutes($minutes)));
        }

        $service->deliver($delivery->id);   // czwarta, ostatnia próba (pierwsza wysyłka + 3 ponowienia)

        $delivery->refresh();
        $this->assertSame(DeliveryStatus::Error, $delivery->status);
        $this->assertSame(4, $delivery->attempt_count);
        $this->assertSame('RuntimeException', $delivery->error_code);
        $this->assertNull($delivery->next_attempt_at);
        $this->assertNull($delivery->sent_at);
        $this->assertSame(TicketStatus::Active, Ticket::firstOrFail()->status);   // błąd wysyłki nie anuluje biletu

        $service->deliver($delivery->id);   // piąta próba nie istnieje
        $this->assertSame(4, $delivery->fresh()->attempt_count);
        Bus::assertDispatchedTimes(SendTicketsJob::class, 4);   // pierwotne zadanie + 3 ponowienia, bez piątego
    }

    public function test_delivery_succeeds_on_a_retry(): void
    {
        $delivery = $this->pendingDelivery();
        $this->failingMail(2);
        $service = app(TicketService::class);

        $service->deliver($delivery->id);
        $service->deliver($delivery->id);
        $service->deliver($delivery->id);   // trzecia próba przechodzi

        $delivery->refresh();
        $this->assertSame(DeliveryStatus::Sent, $delivery->status);
        $this->assertSame(3, $delivery->attempt_count);
        $this->assertNull($delivery->error_code);
        $this->assertNull($delivery->next_attempt_at);
        $this->assertTrue($delivery->sent_at->equalTo(CarbonImmutable::now()));

        $service->deliver($delivery->id);   // wysłana wysyłka nie jest powtarzana
        $this->assertSame(3, $delivery->fresh()->attempt_count);
    }

    public function test_deliveries_to_deactivated_or_anonymized_accounts_fail_immediately_without_retries(): void
    {
        $delivery = $this->pendingDelivery();
        User::query()->update(['is_active' => false]);

        app(TicketService::class)->deliver($delivery->id);

        $delivery->refresh();
        $this->assertSame(DeliveryStatus::Error, $delivery->status);
        $this->assertSame('no_recipient', $delivery->error_code);
        $this->assertSame(1, $delivery->attempt_count);
        Bus::assertDispatchedTimes(SendTicketsJob::class, 1);   // tylko pierwotne zadanie z wystawienia biletów
    }

    public function test_unknown_delivery_is_ignored(): void
    {
        app(TicketService::class)->deliver(999999);

        $this->assertSame(0, TicketDelivery::count());
    }
}
