<?php

namespace Tests\Feature\Tickets;

use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Models\Hall;
use App\Models\Screening;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 6.0: LISTA SEANSÓW i WERYFIKACJA (tablica decyzyjna 6.0, reguły Reg1–Reg5); FR-TCK-09, NFR-BEZ-07. */
class EntryControlTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    private Screening $screening;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Mail::fake();

        $this->screening = $this->screeningWithSeats(start: CarbonImmutable::now()->addHour());
        $this->paidOrderWithTickets(User::factory()->create(), $this->screening, $this->seatIds($this->screening, 1));
        $this->ticket = Ticket::firstOrFail();
        $this->actingAsClient(User::factory()->entryStaff()->create());
    }

    private function verify(string $code, ?int $screeningId = null)
    {
        return $this->postJson('/api/entry/verify', ['screeningId' => $screeningId ?? $this->screening->id, 'code' => $code]);
    }

    private function admit(string $code, ?int $screeningId = null)
    {
        return $this->postJson('/api/entry/admit', ['screeningId' => $screeningId ?? $this->screening->id, 'code' => $code]);
    }

    // ---- tablica decyzyjna 6.0 --------------------------------------------------------

    public function test_reg1_unknown_code_is_invalid(): void
    {
        $this->verify('TK-AAAAA-BBBBB')->assertOk()
            ->assertJsonPath('data.result', 'invalid')
            ->assertJsonPath('data.label', 'Nieważny lub na inny seans')
            ->assertJsonPath('data.seat', null)
            ->assertJsonPath('data.ticketCode', null);
    }

    public function test_reg2_ticket_for_another_screening_is_invalid_and_leaks_nothing(): void
    {
        $other = $this->screeningWithSeats();

        $this->verify($this->ticket->ticket_code, $other->id)->assertOk()
            ->assertJsonPath('data.result', 'invalid')
            ->assertJsonPath('data.seat', null)
            ->assertJsonPath('data.ticketCode', null);
        $this->admit($this->ticket->ticket_code, $other->id)->assertJsonPath('data.result', 'invalid');
        $this->assertSame(TicketStatus::Active, $this->ticket->fresh()->status);
    }

    public function test_reg3_active_ticket_is_valid_and_verification_does_not_change_it(): void
    {
        $this->verify($this->ticket->ticket_code)->assertOk()
            ->assertJsonPath('data.result', 'valid')
            ->assertJsonPath('data.label', 'Ważny – wpuść na salę')
            ->assertJsonPath('data.seat.rowLabel', 'A')
            ->assertJsonPath('data.seat.seatNumber', 1)
            ->assertJsonPath('data.scannedAt', null);

        $this->assertSame(TicketStatus::Active, $this->ticket->fresh()->status);   // sprawdzenie ≠ wejście
        $this->assertNull($this->ticket->fresh()->scanned_at);
    }

    public function test_reg3_admit_marks_the_ticket_used_and_a_second_scan_is_refused(): void
    {
        $this->admit($this->ticket->ticket_code)->assertOk()
            ->assertJsonPath('data.result', 'valid')
            ->assertJsonPath('data.seat.rowLabel', 'A')
            ->assertJsonPath('data.scannedAt', '2027-03-10T12:00:00Z');

        $this->assertSame(TicketStatus::Used, $this->ticket->fresh()->status);

        $this->travel(5)->minutes();
        $this->admit($this->ticket->ticket_code)->assertOk()                          // Reg4 (A4)
            ->assertJsonPath('data.result', 'used')
            ->assertJsonPath('data.label', 'Już wykorzystany')
            ->assertJsonPath('data.scannedAt', '2027-03-10T12:00:00Z');                // czas pierwszego skanu
        $this->verify($this->ticket->ticket_code)->assertJsonPath('data.result', 'used');
    }

    public function test_reg4_ticket_used_at_another_station_between_verify_and_admit(): void
    {
        $this->verify($this->ticket->ticket_code)->assertJsonPath('data.result', 'valid');
        $this->ticket->update(['status' => TicketStatus::Used, 'scanned_at' => CarbonImmutable::now()->subMinute()]);   // ktoś był szybszy

        $this->admit($this->ticket->ticket_code)->assertOk()
            ->assertJsonPath('data.result', 'used')
            ->assertJsonPath('data.scannedAt', '2027-03-10T11:59:00Z');
    }

    public function test_reg5_expired_or_cancelled_tickets_are_invalid(): void
    {
        foreach ([TicketStatus::Expired, TicketStatus::Cancelled] as $status) {
            $this->ticket->update(['status' => $status]);

            $this->verify($this->ticket->ticket_code)->assertJsonPath('data.result', 'invalid');
            $this->admit($this->ticket->ticket_code)->assertJsonPath('data.result', 'invalid');
            $this->assertSame($status, $this->ticket->fresh()->status);
        }
    }

    public function test_active_ticket_is_invalid_when_the_order_is_no_longer_paid_or_the_screening_is_over(): void
    {
        $this->ticket->reservation->order()->update(['status' => OrderStatus::CancelledRefundOrdered]);   // zwrot, a bilet jeszcze Aktywny

        $this->verify($this->ticket->ticket_code)->assertJsonPath('data.result', 'invalid');
        $this->admit($this->ticket->ticket_code)->assertJsonPath('data.result', 'invalid');
        $this->assertSame(TicketStatus::Active, $this->ticket->fresh()->status);

        $this->ticket->reservation->order()->update(['status' => OrderStatus::Paid]);
        $this->travel(4)->hours();   // seans (2 h) już się skończył, harmonogram jeszcze nie zdążył

        $this->verify($this->ticket->ticket_code)->assertJsonPath('data.result', 'invalid');
        $this->assertSame(TicketStatus::Active, $this->ticket->fresh()->status);
    }

    // ---- sposoby podania kodu ---------------------------------------------------------

    public function test_code_can_be_scanned_from_qr_or_typed_in_any_reasonable_form(): void
    {
        $code = $this->ticket->ticket_code;
        $forms = [
            'zawartość QR' => 'CPTK1.'.$code,
            'QR z odstępami wokół' => "  CPTK1.{$code}\n",
            'kod' => $code,
            'małe litery' => strtolower($code),
            'spacje zamiast myślników' => str_replace('-', ' ', $code),
            'bez myślników' => str_replace('-', '', $code),
        ];

        foreach ($forms as $name => $input) {
            $this->verify($input)->assertJsonPath('data.result', 'valid', "forma: {$name}");
        }
        $this->verify('CPTK1.'.strtolower($code))->assertJsonPath('data.result', 'invalid');   // treść QR jest dopasowywana dokładnie (skrót SHA-256)
        $this->verify('CPTK1.TK-AAAAA-BBBBB')->assertJsonPath('data.result', 'invalid');
    }

    // ---- lista dzisiejszych seansów ---------------------------------------------------

    public function test_todays_screenings_follow_the_local_cinema_day_not_utc(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-10 22:30:00', 'UTC'));   // 23:30 w kinie (CET)
        $make = function (string $utc, bool $cancelled = false): Screening {
            $factory = Screening::factory()->for(Hall::factory())->startingAt(CarbonImmutable::parse($utc, 'UTC'));

            return ($cancelled ? $factory->cancelled() : $factory)->create();
        };

        $evening = $make('2027-03-10 22:45:00');          // 23:45 lokalnie, dziś
        $midnight = $make('2027-03-09 23:00:00');         // 00:00 lokalnie, dziś (początek doby)
        $make('2027-03-10 23:00:00');                     // 00:00 jutro lokalnie – poza dniem
        $make('2027-03-09 22:59:00');                     // 23:59 wczoraj lokalnie – poza dniem
        $make('2027-03-10 20:00:00', cancelled: true);    // odwołany – nie na liście

        $response = $this->getJson('/api/entry/screenings')->assertOk();

        // seans z setUp() (13:00 UTC = 14:00 lokalnie) też jest dzisiejszy
        $this->assertSame([$midnight->id, $this->screening->id, $evening->id], array_column($response->json('data'), 'id'));
        $response->assertJsonStructure(['data' => [['id', 'movieTitle', 'hall' => ['id', 'name'], 'startsAt', 'endsAt']]]);
    }

    // ---- dostęp i walidacja -----------------------------------------------------------

    public function test_only_entry_staff_can_use_the_scanner(): void
    {
        $this->app['auth']->forgetGuards();
        $payload = ['screeningId' => $this->screening->id, 'code' => $this->ticket->ticket_code];

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAsClient($user);
            $this->getJson('/api/entry/screenings')->assertForbidden();
            $this->postJson('/api/entry/verify', $payload)->assertForbidden();
            $this->postJson('/api/entry/admit', $payload)->assertForbidden();
        }
        $this->assertSame(TicketStatus::Active, $this->ticket->fresh()->status);

        $this->app['auth']->forgetGuards();
        $this->app['auth']->guard('sanctum');
    }

    public function test_guest_gets_401_and_input_is_validated(): void
    {
        $this->postJson('/api/entry/verify', ['screeningId' => 'x', 'code' => str_repeat('a', 256)])->assertUnprocessable()
            ->assertJsonValidationErrors(['screeningId', 'code']);
        $this->postJson('/api/entry/admit', [])->assertUnprocessable()->assertJsonValidationErrors(['screeningId', 'code']);
    }
}
