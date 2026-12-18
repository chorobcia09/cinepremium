<?php

namespace Tests\Feature\Database;

use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PricingZone;
use App\Models\Reservation;
use App\Models\Screening;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Ograniczenia integralności z docs/spec/03-data-model.md wymuszane przez PostgreSQL. */
class SchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pricing_zones_have_initial_prices(): void
    {
        $prices = PricingZone::orderBy('current_price_pln')->pluck('current_price_pln', 'zone_code')->all();

        $this->assertSame(['normal' => '25.00', 'premium' => '35.00', 'vip' => '50.00'], $prices);
    }

    public function test_overlapping_scheduled_screenings_in_one_hall_are_rejected(): void
    {
        $hall = Hall::factory()->create();
        $start = CarbonImmutable::parse('2027-01-10 18:00:00', 'UTC');
        Screening::factory()->for($hall)->startingAt($start, 120)->create();

        $this->expectException(QueryException::class); // EXCLUDE (FR-ADM-04)
        // Koniec poprzedniego 20:00 + 15 min przerwy → start 20:14 koliduje.
        Screening::factory()->for($hall)->startingAt($start->addMinutes(134), 60)->create();
    }

    public function test_fifteen_minute_break_is_enough(): void
    {
        $hall = Hall::factory()->create();
        $start = CarbonImmutable::parse('2027-01-10 18:00:00', 'UTC');
        Screening::factory()->for($hall)->startingAt($start, 120)->create();
        Screening::factory()->for($hall)->startingAt($start->addMinutes(135), 60)->create();

        $this->assertSame(2, Screening::count());
    }

    public function test_cancelled_screenings_do_not_block_schedule(): void
    {
        $hall = Hall::factory()->create();
        $start = CarbonImmutable::parse('2027-01-10 18:00:00', 'UTC');
        Screening::factory()->for($hall)->cancelled()->startingAt($start, 120)->create();
        Screening::factory()->for($hall)->startingAt($start, 120)->create();

        $this->assertSame(2, Screening::count()); // Z13
    }

    public function test_same_seat_cannot_have_two_active_reservations_on_a_screening(): void
    {
        [$screening, $seatId] = $this->screeningWithSeat();
        $this->reserve(Order::factory()->for($screening)->create(), $seatId);

        $this->expectException(QueryException::class); // indeks częściowy (NFR-NIE-01)
        $this->reserve(Order::factory()->for($screening)->create(), $seatId);
    }

    public function test_cancelled_reservation_releases_the_seat(): void
    {
        [$screening, $seatId] = $this->screeningWithSeat();
        $this->reserve(Order::factory()->for($screening)->create(), $seatId, ReservationStatus::Cancelled);
        $this->reserve(Order::factory()->for($screening)->create(), $seatId);

        $this->assertSame(2, Reservation::count());
    }

    public function test_reservation_screening_must_match_order_screening(): void
    {
        [$screening, $seatId] = $this->screeningWithSeat();
        $other = Screening::factory()->create();
        $order = Order::factory()->for($screening)->create();

        $this->expectException(QueryException::class); // FK1 złożony (Z7)
        Reservation::create([
            'order_id' => $order->id,
            'screening_id' => $other->id,
            'seat_id' => $seatId,
            'unit_price_pln' => '25.00',
            'status' => ReservationStatus::Reserved,
        ]);
    }

    public function test_order_expiry_must_be_seventeen_minutes_after_creation(): void
    {
        $this->expectException(QueryException::class);
        Order::factory()->create(['expires_at' => now()->addMinutes(30)]);
    }

    public function test_status_history_rejects_undocumented_transition(): void
    {
        $order = Order::factory()->create();

        $this->expectException(QueryException::class);
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => OrderStatus::Completed,
            'to_status' => OrderStatus::Paid,
            'changed_by' => ChangeSource::System,
            'changed_at' => now(),
        ]);
    }

    public function test_status_history_is_append_only(): void
    {
        $order = Order::factory()->create();
        $entry = OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => null,
            'to_status' => OrderStatus::PendingPayment,
            'changed_by' => ChangeSource::Client,
            'changed_at' => now(),
        ]);

        $this->expectException(QueryException::class); // Z14
        DB::table('order_status_history')->where('id', $entry->id)->delete();
    }

    public function test_payment_amount_is_immutable(): void
    {
        $payment = Payment::create([
            'order_id' => Order::factory()->create()->id,
            'p24_session_id' => 'sess-1',
            'amount_pln' => '60.00',
            'status' => PaymentStatus::Started,
            'created_at' => now(),
            'notification_count' => 0,
        ]);

        $this->expectException(QueryException::class); // NFR-BEZ-05
        DB::table('payments')->where('id', $payment->id)->update(['amount_pln' => '1.00']);
    }

    public function test_movie_rating_range_is_enforced(): void
    {
        $this->expectException(QueryException::class); // Z13
        Movie::factory()->create(['rating' => 10.5]);
    }

    /** @return array{Screening, int} */
    private function screeningWithSeat(): array
    {
        $hall = Hall::factory()->withSeats(1, 1)->create();
        $screening = Screening::factory()->for($hall)->create();

        return [$screening, $hall->seats()->value('id')];
    }

    private function reserve(Order $order, int $seatId, ReservationStatus $status = ReservationStatus::Reserved): void
    {
        Reservation::create([
            'order_id' => $order->id,
            'screening_id' => $order->screening_id,
            'seat_id' => $seatId,
            'unit_price_pln' => '25.00',
            'status' => $status,
        ]);
    }

    public function test_client_requires_gdpr_consent_but_staff_does_not(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('users_client_consent_check');
        User::factory()->create(['gdpr_consent_at' => null]);
    }

    public function test_staff_may_have_no_gdpr_consent(): void
    {
        $staff = User::factory()->entryStaff()->create();
        $this->assertNull($staff->gdpr_consent_at);
        $this->assertDatabaseHas('users', ['id' => $staff->id]);
    }
}
