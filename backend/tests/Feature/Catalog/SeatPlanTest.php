<?php

namespace Tests\Feature\Catalog;

use App\Enums\OrderStatus;
use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use App\Enums\ReservationStatus;
use App\Models\Hall;
use App\Models\Order;
use App\Models\PricingZone;
use App\Models\Reservation;
use App\Models\Screening;
use App\Models\Seat;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PSPEC 2.0 PLAN SALI; FR-SEAT-01…06, 5.3 GET /api/screenings/{id}/seats. */
class SeatPlanTest extends TestCase
{
    use RefreshDatabase;

    private Screening $screening;

    /** @var array<string, Seat> */
    private array $seats;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));

        $hall = Hall::factory()->create(['name' => 'Sala 1']);
        $this->seats = [
            'free' => $this->seat($hall, 1, PricingZoneCode::Normal, PoolStatus::Online),
            'premium' => $this->seat($hall, 2, PricingZoneCode::Premium, PoolStatus::Online),
            'taken' => $this->seat($hall, 3, PricingZoneCode::Vip, PoolStatus::Online),
            'boxOffice' => $this->seat($hall, 4, PricingZoneCode::Normal, PoolStatus::BoxOffice),
            'disabled' => $this->seat($hall, 5, PricingZoneCode::Normal, PoolStatus::Disabled),
        ];
        $this->screening = Screening::factory()->for($hall)->startingAt(now()->addDay())->create();
        $this->reserve($this->screening, $this->seats['taken']);
    }

    public function test_plan_reports_availability_and_zone_price_for_each_seat(): void
    {
        $seats = collect($this->getJson("/api/screenings/{$this->screening->id}/seats")->assertOk()->json('data.seats'))->keyBy('id');

        $this->assertSame('free', $seats[$this->seats['free']->id]['availability']);
        $this->assertSame('25.00', $seats[$this->seats['free']->id]['pricePln']);
        $this->assertSame('35.00', $seats[$this->seats['premium']->id]['pricePln']);
        $this->assertSame('taken', $seats[$this->seats['taken']->id]['availability']);
        $this->assertSame('zajęte', $seats[$this->seats['taken']->id]['availabilityLabel']);
        $this->assertSame('unavailable', $seats[$this->seats['boxOffice']->id]['availability']);
        $this->assertSame('unavailable', $seats[$this->seats['disabled']->id]['availability']);
    }

    public function test_plan_contains_documented_fields_and_hall(): void
    {
        $this->getJson("/api/screenings/{$this->screening->id}/seats")->assertOk()
            ->assertJsonPath('data.hall.name', 'Sala 1')
            ->assertJsonPath('data.bookable', true)
            ->assertJsonPath('data.gridRows', 1)
            ->assertJsonPath('data.gridColumns', 5)
            ->assertJsonStructure(['data' => [
                'screening' => ['id', 'startsAt', 'endsAt', 'status'],
                'zones' => [['code', 'label', 'pricePln']],
                'seats' => [['id', 'rowLabel', 'seatNumber', 'gridRow', 'gridColumn', 'zoneCode', 'zoneLabel', 'pricePln', 'availability', 'availabilityLabel']],
            ]]);
    }

    public function test_availability_is_independent_per_screening(): void
    {
        $other = Screening::factory()->for($this->screening->hall)->startingAt(now()->addDays(3))->create();

        $seats = collect($this->getJson("/api/screenings/{$other->id}/seats")->json('data.seats'))->keyBy('id');

        $this->assertSame('free', $seats[$this->seats['taken']->id]['availability']); // FR-SEAT-04
    }

    public function test_cancelled_reservation_frees_the_seat(): void
    {
        Reservation::query()->update(['status' => ReservationStatus::Cancelled]);

        $seats = collect($this->getJson("/api/screenings/{$this->screening->id}/seats")->json('data.seats'))->keyBy('id');

        $this->assertSame('free', $seats[$this->seats['taken']->id]['availability']);
    }

    public function test_price_follows_current_zone_price(): void
    {
        PricingZone::whereKey(PricingZoneCode::Normal->value)->update(['current_price_pln' => '27.50']);

        $seats = collect($this->getJson("/api/screenings/{$this->screening->id}/seats")->json('data.seats'))->keyBy('id');

        $this->assertSame('27.50', $seats[$this->seats['free']->id]['pricePln']);
    }

    public function test_only_seats_of_the_screening_hall_are_listed(): void
    {
        Hall::factory()->withSeats(2, 2)->create();

        $this->assertCount(5, $this->getJson("/api/screenings/{$this->screening->id}/seats")->json('data.seats'));
    }

    public function test_started_screening_is_not_bookable(): void
    {
        $this->travel(2)->days();

        $this->getJson("/api/screenings/{$this->screening->id}/seats")->assertOk()->assertJsonPath('data.bookable', false);
    }

    public function test_missing_screening_returns_documented_message(): void
    {
        $this->getJson('/api/screenings/999999/seats')->assertNotFound()
            ->assertExactJson(['message' => 'Seans nie został znaleziony']);
        $this->getJson('/api/screenings/999999')->assertNotFound()
            ->assertExactJson(['message' => 'Seans nie został znaleziony']);
    }

    private function seat(Hall $hall, int $n, PricingZoneCode $zone, PoolStatus $pool): Seat
    {
        return Seat::create([
            'hall_id' => $hall->id, 'row_label' => 'A', 'seat_number' => $n,
            'grid_row' => 1, 'grid_column' => $n, 'zone_code' => $zone, 'pool_status' => $pool,
        ]);
    }

    private function reserve(Screening $screening, Seat $seat): void
    {
        $order = Order::factory()->for($screening)->create(['status' => OrderStatus::PendingPayment]);
        Reservation::create([
            'order_id' => $order->id, 'screening_id' => $screening->id, 'seat_id' => $seat->id,
            'unit_price_pln' => '50.00', 'status' => ReservationStatus::Reserved,
        ]);
    }
}
