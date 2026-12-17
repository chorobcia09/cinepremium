<?php

namespace Tests\Feature\Tickets;

use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Jobs\SendTicketsJob;
use App\Mail\TicketsMail;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketDelivery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** FR-TCK-01…05 (lista „Moje bilety”), FR-TCK-08 (PDF i ponowna wysyłka), NFR-BEZ-07. */
class TicketListAndPdfTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Mail::fake();
    }

    private function codes($response): array
    {
        return array_column($response->json('data'), 'ticketCode');
    }

    // ---- lista ------------------------------------------------------------------------

    public function test_active_tickets_are_sorted_by_screening_start_and_exclude_finished_screenings(): void
    {
        $user = $this->actingAsClient();
        $later = $this->screeningWithSeats(start: CarbonImmutable::now()->addDays(3));
        $sooner = $this->screeningWithSeats(start: CarbonImmutable::now()->addDay());
        $running = $this->screeningWithSeats(start: CarbonImmutable::now()->subHour());      // trwa do 13:00 – bilet nadal ważny
        $ended = $this->screeningWithSeats(start: CarbonImmutable::now()->subHours(3));      // skończył się o 11:00
        $other = $this->screeningWithSeats();

        $this->paidOrderWithTickets($user, $later, $this->seatIds($later, 1));
        $this->paidOrderWithTickets($user, $sooner, $this->seatIds($sooner, 2));
        $this->paidOrderWithTickets($user, $running, $this->seatIds($running, 1));
        $this->paidOrderWithTickets($user, $ended, $this->seatIds($ended, 1));   // status Aktywny, ale harmonogram jeszcze nie zadziałał
        $this->paidOrderWithTickets(User::factory()->create(), $other, $this->seatIds($other, 1));

        $response = $this->getJson('/api/tickets')->assertOk();

        $startsAt = array_column($response->json('data'), 'startsAt');
        $sorted = $startsAt;
        sort($sorted);
        $this->assertSame($sorted, $startsAt);                    // FR-TCK-04
        $this->assertCount(4, $response->json('data'));           // 1 + 2 + 1 (trwający), bez zakończonego i cudzego
        $this->assertNotContains($ended->id, array_column($response->json('data'), 'screeningId'));
        $this->assertSame($running->id, $response->json('data.0.screeningId'));
    }

    public function test_ticket_contains_documented_fields(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(start: CarbonImmutable::now()->addDay());
        $order = $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 1));
        $ticket = Ticket::firstOrFail();
        $screening->load('movie', 'hall');

        $this->getJson('/api/tickets?scope=active')->assertOk()
            ->assertJsonPath('data.0.ticketCode', $ticket->ticket_code)
            ->assertJsonPath('data.0.qrContent', 'CPTK1.'.$ticket->ticket_code)
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.statusLabel', 'Aktywny')
            ->assertJsonPath('data.0.orderNumber', $order->order_number)
            ->assertJsonPath('data.0.movie.title', $screening->movie->title)
            ->assertJsonPath('data.0.movie.durationMin', $screening->movie->duration_min)
            ->assertJsonPath('data.0.hall.name', $screening->hall->name)
            ->assertJsonPath('data.0.startsAt', '2027-03-11T12:00:00Z')
            ->assertJsonPath('data.0.seat.rowLabel', 'A')
            ->assertJsonPath('data.0.seat.zoneLabel', 'Normalny')
            ->assertJsonStructure(['data' => [['id', 'ticketCode', 'qrContent', 'status', 'statusLabel', 'scannedAt', 'orderId', 'orderNumber',
                'movie' => ['id', 'title', 'posterUrl', 'durationMin'], 'hall' => ['id', 'name'], 'screeningId', 'startsAt', 'endsAt',
                'seat' => ['id', 'rowLabel', 'seatNumber', 'zoneCode', 'zoneLabel']]], 'meta', 'links']);
    }

    public function test_history_contains_used_expired_cancelled_and_finished_tickets_newest_first(): void
    {
        $user = $this->actingAsClient();
        $future = $this->screeningWithSeats(start: CarbonImmutable::now()->addDays(2));
        $past = $this->screeningWithSeats(start: CarbonImmutable::now()->subDays(2));
        $ended = $this->screeningWithSeats(start: CarbonImmutable::now()->subHours(3));
        $active = $this->screeningWithSeats(start: CarbonImmutable::now()->addDay());

        $this->paidOrderWithTickets($user, $future, $this->seatIds($future, 2));
        [$used, $cancelled] = Ticket::orderBy('id')->get();
        $used->update(['status' => TicketStatus::Used, 'scanned_at' => now()]);
        $cancelled->update(['status' => TicketStatus::Cancelled]);
        $this->paidOrderWithTickets($user, $past, $this->seatIds($past, 1));
        Ticket::latest('id')->first()->update(['status' => TicketStatus::Expired]);
        $this->paidOrderWithTickets($user, $ended, $this->seatIds($ended, 1));
        $this->paidOrderWithTickets($user, $active, $this->seatIds($active, 1));

        $history = $this->getJson('/api/tickets?scope=history')->assertOk();
        $statuses = array_column($history->json('data'), 'status');

        $this->assertCount(4, $history->json('data'));                       // bez aktywnego na przyszły seans
        $this->assertEqualsCanonicalizing(['used', 'cancelled', 'expired', 'active'], $statuses);   // „active” = seans już się zakończył
        $starts = array_column($history->json('data'), 'startsAt');
        $desc = $starts;
        rsort($desc);
        $this->assertSame($desc, $starts);                                   // od najnowszych
        $this->assertCount(1, $this->getJson('/api/tickets')->json('data')); // tylko aktywny na przyszły seans
    }

    public function test_active_scope_requires_a_paid_order(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $order = $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 1));
        $order->update(['status' => OrderStatus::CancelledRefundOrdered]);   // zamówienie zwrócone, a bilet jeszcze Aktywny (np. utracony sygnał)

        $this->assertCount(0, $this->getJson('/api/tickets')->json('data'));
        $this->assertCount(1, $this->getJson('/api/tickets?scope=history')->json('data'));
    }

    public function test_list_validation_pagination_and_access(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(3, 5);
        $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 4));

        $this->getJson('/api/tickets?scope=bogus')->assertUnprocessable()->assertJsonValidationErrors(['scope']);
        $this->getJson('/api/tickets?perPage=3')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.total', 4)->assertJsonPath('meta.last_page', 2);

        $this->actingAsClient(User::factory()->admin()->create());
        $this->getJson('/api/tickets')->assertForbidden();
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/tickets')->assertUnauthorized();
        $this->getJson('/api/orders/1/tickets/pdf')->assertUnauthorized();
    }

    public function test_list_uses_constant_number_of_queries(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(4, 5);
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/tickets')->assertOk();

            return count(DB::getQueryLog());
        };

        $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 1));
        $one = $count();
        $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 6, 1));

        $this->assertSame($one, $count());   // NFR-WYD-06
    }

    // ---- PDF --------------------------------------------------------------------------

    public function test_client_downloads_pdf_of_own_order(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(start: CarbonImmutable::parse('2027-03-12 18:30:00', 'UTC'));
        $order = $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 2));
        $codes = Ticket::pluck('ticket_code');

        $response = $this->get("/api/orders/{$order->id}/tickets/pdf")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="bilety-'.$order->order_number.'.pdf"');
        $pdf = $response->getContent();

        $this->assertStringStartsWith('%PDF-', $pdf);
        foreach ($codes as $code) {
            $this->assertStringContainsString($code, $pdf);
            $this->assertStringContainsString('CPTK1.'.$code, $pdf);   // treść kodu QR
        }
        $this->assertStringContainsString($order->order_number, $pdf);
        $this->assertStringContainsString('12.03.2027 19:30', $pdf);
        $this->assertStringNotContainsString('NIEWAZNY', $pdf);
    }

    public function test_pdf_marks_tickets_that_are_no_longer_valid(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $order = $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 1));
        Ticket::query()->update(['status' => TicketStatus::Cancelled]);

        $pdf = $this->get("/api/orders/{$order->id}/tickets/pdf")->assertOk()->getContent();

        $this->assertStringContainsString('BILET NIEWAZNY - Anulowany', $pdf);
    }

    public function test_pdf_access_rules(): void
    {
        $owner = User::factory()->create();
        $screening = $this->screeningWithSeats(3, 5);
        $foreign = $this->paidOrderWithTickets($owner, $screening, $this->seatIds($screening, 1));
        $pending = $this->makeOrder(OrderStatus::PendingPayment, $this->actingAsClient(), $screening, $this->seatIds($screening, 1, 1));

        $this->getJson("/api/orders/{$foreign->id}/tickets/pdf")->assertForbidden();                  // NFR-BEZ-07
        $this->getJson("/api/orders/{$pending->id}/tickets/pdf")->assertStatus(409)->assertJsonPath('message', 'Zamówienie nie ma jeszcze biletów.');
        $this->getJson('/api/orders/999999/tickets/pdf')->assertNotFound();

        $this->actingAsClient(User::factory()->admin()->create());
        $this->get("/api/orders/{$foreign->id}/tickets/pdf")->assertOk();                             // Administrator: dowolne

        $this->actingAsClient(User::factory()->entryStaff()->create());
        $this->getJson("/api/orders/{$foreign->id}/tickets/pdf")->assertForbidden();
    }

    // ---- ponowna wysyłka --------------------------------------------------------------

    public function test_client_can_resend_the_email_and_it_creates_a_new_delivery(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $order = $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 1));
        Bus::fake([SendTicketsJob::class]);

        $response = $this->postJson("/api/orders/{$order->id}/tickets/resend")->assertStatus(202)
            ->assertJsonPath('data.status', 'pending');

        $this->assertSame(2, TicketDelivery::where('order_id', $order->id)->count());   // R9: nowy rekord, stary zostaje
        Bus::assertDispatched(SendTicketsJob::class, fn ($job) => $job->deliveryId === $response->json('data.deliveryId'));
    }

    public function test_resend_actually_sends_another_email(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $order = $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 1));

        $this->postJson("/api/orders/{$order->id}/tickets/resend")->assertStatus(202);

        Mail::assertSent(TicketsMail::class, 2);   // wystawienie + ponowna wysyłka (kolejka sync)
        $this->assertSame(['sent', 'sent'], TicketDelivery::orderBy('id')->get()->map(fn ($d) => $d->status->value)->all());
    }

    public function test_resend_rules(): void
    {
        $owner = User::factory()->create();
        $screening = $this->screeningWithSeats(3, 5);
        $foreign = $this->paidOrderWithTickets($owner, $screening, $this->seatIds($screening, 1));
        $me = $this->actingAsClient();
        $pending = $this->makeOrder(OrderStatus::PendingPayment, $me, $screening, $this->seatIds($screening, 1, 1));

        $this->postJson("/api/orders/{$foreign->id}/tickets/resend")->assertForbidden();
        $this->postJson("/api/orders/{$pending->id}/tickets/resend")->assertStatus(409);
        $this->postJson('/api/orders/999999/tickets/resend')->assertNotFound();

        $this->actingAsClient(User::factory()->admin()->create());
        $this->postJson("/api/orders/{$foreign->id}/tickets/resend")->assertStatus(202);   // FR-ADM-05
        $this->assertSame(0, Order::where('id', $pending->id)->first()->ticketDeliveries()->count());
    }
}
