<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PricingZoneCode;
use App\Exceptions\ApiException;
use App\Models\Hall;
use App\Models\Reservation;
use App\Models\Screening;
use App\Models\Seat;
use App\Models\User;
use App\Services\Reservation\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 2.0 KONFIGURACJA (sale i miejsca); FR-ADM-01, 2.4.4, 2.4.6. */
class HallLayoutTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        $this->actingAsAdmin();
    }

    private function seat(string $row, int $number, int $gridRow, int $gridColumn, string $zone = 'normal', string $pool = 'online'): array
    {
        return ['rowLabel' => $row, 'seatNumber' => $number, 'gridRow' => $gridRow, 'gridColumn' => $gridColumn, 'zoneCode' => $zone, 'poolStatus' => $pool];
    }

    /** Sala 1×3 (A1–A3) i przyszły seans. */
    private function hallWithScreening(): array
    {
        $screening = $this->screeningWithSeats(1, 3, CarbonImmutable::now()->addDays(2));

        return [$screening->hall, $screening, $this->seatIds($screening, 3)];
    }

    private function layout(Hall $hall): array
    {
        return Seat::where('hall_id', $hall->id)->orderBy('id')->get()
            ->mapWithKeys(fn (Seat $s) => [$s->row_label.$s->seat_number => [$s->grid_row, $s->grid_column, $s->zone_code->value, $s->pool_status->value]])->all();
    }

    // ---- tworzenie i odczyt -----------------------------------------------------------

    public function test_creates_a_hall_with_a_layout_including_aisles_and_uppercases_row_labels(): void
    {
        $response = $this->postJson('/api/admin/halls', [
            'name' => 'Sala 4 – Nowa',
            'seats' => [
                $this->seat('a', 1, 1, 1),
                $this->seat('a', 2, 1, 2, 'premium'),
                $this->seat('a', 3, 1, 4, 'vip', 'box_office'),   // pole 3 to przejście
                $this->seat('b', 1, 3, 1, 'normal', 'disabled'),  // wiersz 2 to przejście
            ],
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Sala 4 – Nowa')
            ->assertJsonPath('data.seatCount', 4)
            ->assertJsonPath('data.gridRows', 3)
            ->assertJsonPath('data.gridColumns', 4)
            ->assertJsonPath('data.seats.0.rowLabel', 'A')
            ->assertJsonPath('data.seats.2.poolStatusLabel', 'Zablokowane_kasa')
            ->assertJsonPath('data.seats.3.locked', false);

        $hall = Hall::where('name', 'Sala 4 – Nowa')->firstOrFail();
        $this->assertSame(['A1' => [1, 1, 'normal', 'online'], 'A2' => [1, 2, 'premium', 'online'], 'A3' => [1, 4, 'vip', 'box_office'], 'B1' => [3, 1, 'normal', 'disabled']], $this->layout($hall));
        $this->assertSame($hall->id, $response->json('data.id'));
    }

    public function test_hall_creation_validates_name_and_layout(): void
    {
        Hall::factory()->create(['name' => 'Zajęta']);
        $valid = [$this->seat('A', 1, 1, 1)];

        $this->postJson('/api/admin/halls', ['name' => 'Zajęta', 'seats' => $valid])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->postJson('/api/admin/halls', ['name' => str_repeat('x', 101), 'seats' => $valid])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->postJson('/api/admin/halls', ['name' => 'Bez miejsc', 'seats' => []])->assertUnprocessable()->assertJsonValidationErrors(['seats']);
        $this->postJson('/api/admin/halls', ['name' => 'Zły układ', 'seats' => [
            ['rowLabel' => 'ABCD', 'seatNumber' => 0, 'gridRow' => 1000, 'gridColumn' => 0, 'zoneCode' => 'gold', 'poolStatus' => 'x'],
        ]])->assertUnprocessable()->assertJsonValidationErrors([
            'seats.0.rowLabel', 'seats.0.seatNumber', 'seats.0.gridRow', 'seats.0.gridColumn', 'seats.0.zoneCode', 'seats.0.poolStatus',
        ]);
        $this->postJson('/api/admin/halls', ['name' => 'Duplikaty', 'seats' => [
            $this->seat('A', 1, 1, 1), $this->seat('a', 1, 1, 2), $this->seat('A', 2, 1, 1),
        ]])->assertUnprocessable()->assertJsonValidationErrors(['seats.1.seatNumber', 'seats.2.gridColumn']);   // ten sam rząd i numer, ta sama komórka siatki

        $this->assertSame(1, Hall::count());
    }

    public function test_list_and_detail_with_locked_seats(): void
    {
        [$hall, $screening, $ids] = $this->hallWithScreening();
        $past = Screening::factory()->for($hall)->startingAt(CarbonImmutable::now()->subDays(3))->create();
        $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, [$ids[0]]);   // przyszły seans: A1 zablokowane
        $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $past, [$ids[1]]);                   // przeszły seans: A2 wolne
        $this->makeOrder(OrderStatus::Expired, User::factory()->create(), $screening, [$ids[2]]);           // rezerwacja Anulowana: A3 wolne
        Hall::factory()->withSeats(2, 2)->create(['name' => 'Aaa']);

        $list = $this->getJson('/api/admin/halls')->assertOk();
        $this->assertSame(['Aaa', $hall->name], array_column($list->json('data'), 'name'));
        $this->assertSame([4, 3], array_column($list->json('data'), 'seatCount'));

        $detail = $this->getJson("/api/admin/halls/{$hall->id}")->assertOk();
        $this->assertSame([true, false, false], array_column($detail->json('data.seats'), 'locked'));
        $this->getJson('/api/admin/halls/999999')->assertNotFound()->assertJsonPath('message', 'Sala nie została znaleziona.');
    }

    public function test_rename_hall(): void
    {
        [$hall] = $this->hallWithScreening();
        Hall::factory()->create(['name' => 'Inna']);

        $this->putJson("/api/admin/halls/{$hall->id}", ['name' => 'Sala Złota'])->assertOk()->assertJsonPath('data.name', 'Sala Złota');
        $this->putJson("/api/admin/halls/{$hall->id}", ['name' => 'Sala Złota'])->assertOk();   // ta sama nazwa własnej sali jest dozwolona
        $this->putJson("/api/admin/halls/{$hall->id}", ['name' => 'Inna'])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->putJson('/api/admin/halls/999999', ['name' => 'X'])->assertNotFound();
    }

    // ---- zbiorcza edycja układu -------------------------------------------------------

    public function test_sync_adds_updates_and_removes_seats_in_one_request(): void
    {
        [$hall] = $this->hallWithScreening();

        $this->putJson("/api/admin/halls/{$hall->id}/seats", ['seats' => [
            $this->seat('A', 1, 1, 1, 'premium'),             // zmiana strefy (bez rezerwacji)
            $this->seat('A', 2, 1, 5, 'normal', 'box_office'), // przesunięcie i pula kasowa
            $this->seat('A', 4, 2, 1, 'vip'),                  // nowe miejsce; A3 pominięte → usunięte
        ]])->assertOk()->assertJsonPath('data.seatCount', 3);

        $this->assertSame(['A1' => [1, 1, 'premium', 'online'], 'A2' => [1, 5, 'normal', 'box_office'], 'A4' => [2, 1, 'vip', 'online']], $this->layout($hall));
    }

    public function test_sync_can_swap_two_seats_positions(): void
    {
        [$hall] = $this->hallWithScreening();

        $this->putJson("/api/admin/halls/{$hall->id}/seats", ['seats' => [
            $this->seat('A', 1, 1, 3), $this->seat('A', 2, 1, 2), $this->seat('A', 3, 1, 1),   // odwrócona kolejność
        ]])->assertOk();

        $this->assertSame(['A1' => [1, 3], 'A2' => [1, 2], 'A3' => [1, 1]], array_map(fn ($v) => array_slice($v, 0, 2), $this->layout($hall)));
        // poza edycją zbiorczą ograniczenie nadal działa natychmiast (UNIQUE z 2.4.4)
        $this->expectException(UniqueConstraintViolationException::class);
        Seat::where('hall_id', $hall->id)->where('row_label', 'A')->where('seat_number', 1)->update(['grid_column' => 2]);
    }

    public function test_pool_or_zone_change_is_blocked_by_a_reservation_on_a_future_screening_and_nothing_is_applied(): void
    {
        [$hall, $screening, $ids] = $this->hallWithScreening();
        $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, [$ids[0]]);
        $before = $this->layout($hall);

        $this->putJson("/api/admin/halls/{$hall->id}/seats", ['seats' => [
            $this->seat('A', 1, 1, 1, 'normal', 'disabled'),   // zablokowane: rezerwacja
            $this->seat('A', 2, 1, 2, 'vip'),                  // dozwolone, ale całość jest atomowa
            $this->seat('A', 3, 1, 3),
        ]])->assertStatus(409)
            ->assertJsonPath('errors.seats', ['A1'])
            ->assertJsonFragment(['message' => 'Zmiana puli lub strefy jest zablokowana: na miejsca istnieją rezerwacje na przyszłe seanse (A1).']);

        $this->assertSame($before, $this->layout($hall));
    }

    public function test_locked_seat_may_stay_unchanged_while_other_seats_change(): void
    {
        [$hall, $screening, $ids] = $this->hallWithScreening();
        $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, [$ids[0]]);

        $this->putJson("/api/admin/halls/{$hall->id}/seats", ['seats' => [
            $this->seat('A', 1, 2, 2),                          // tylko pozycja na siatce – dozwolone
            $this->seat('A', 2, 1, 2, 'premium', 'disabled'),
            $this->seat('A', 3, 1, 3),
        ]])->assertOk();

        $this->assertSame([2, 2, 'normal', 'online'], $this->layout($hall)['A1']);
        $this->assertSame([1, 2, 'premium', 'disabled'], $this->layout($hall)['A2']);
    }

    public function test_changes_are_allowed_when_reservations_are_cancelled_or_belong_to_past_screenings(): void
    {
        [$hall, $screening, $ids] = $this->hallWithScreening();
        $past = Screening::factory()->for($hall)->startingAt(CarbonImmutable::now()->subDays(3))->create();
        $this->makeOrder(OrderStatus::Expired, User::factory()->create(), $screening, [$ids[0]]);
        $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $past, [$ids[1]]);

        $this->putJson("/api/admin/halls/{$hall->id}/seats", ['seats' => [
            $this->seat('A', 1, 1, 1, 'vip', 'disabled'), $this->seat('A', 2, 1, 2, 'premium'), $this->seat('A', 3, 1, 3),
        ]])->assertOk();

        $this->assertSame(['vip', 'disabled'], array_slice($this->layout($hall)['A1'], 2));
    }

    public function test_seat_with_reservation_history_cannot_be_removed_or_relabelled_but_can_be_disabled(): void
    {
        [$hall, $screening, $ids] = $this->hallWithScreening();
        $this->makeOrder(OrderStatus::Expired, User::factory()->create(), $screening, [$ids[0]]);   // historia: rezerwacja Anulowana

        $this->putJson("/api/admin/halls/{$hall->id}/seats", ['seats' => [$this->seat('A', 2, 1, 2), $this->seat('A', 3, 1, 3)]])   // A1 pominięte
            ->assertStatus(409)->assertJsonPath('errors.seats', ['A1'])
            ->assertJsonFragment(['message' => 'Miejsca z historią rezerwacji nie można usunąć – wyłącz je z użytku (A1).']);
        $this->putJson("/api/admin/halls/{$hall->id}/seats", ['seats' => [$this->seat('B', 1, 1, 1), $this->seat('A', 2, 1, 2), $this->seat('A', 3, 1, 3)]])   // A1 → B1 = usunięcie + nowe
            ->assertStatus(409);
        $this->assertSame(3, Seat::where('hall_id', $hall->id)->count());

        $this->putJson("/api/admin/halls/{$hall->id}/seats", ['seats' => [$this->seat('A', 1, 1, 1, 'normal', 'disabled'), $this->seat('A', 2, 1, 2), $this->seat('A', 3, 1, 3)]])->assertOk();
    }

    public function test_sync_validates_the_layout_and_unknown_hall(): void
    {
        [$hall] = $this->hallWithScreening();

        $this->putJson("/api/admin/halls/{$hall->id}/seats", ['seats' => []])->assertUnprocessable()->assertJsonValidationErrors(['seats']);
        $this->putJson("/api/admin/halls/{$hall->id}/seats", ['seats' => [$this->seat('A', 1, 1, 1), $this->seat('A', 2, 1, 1)]])
            ->assertUnprocessable()->assertJsonValidationErrors(['seats.1.gridColumn']);
        $this->putJson('/api/admin/halls/999999/seats', ['seats' => [$this->seat('A', 1, 1, 1)]])->assertNotFound();
        $this->assertSame(3, Seat::where('hall_id', $hall->id)->count());
    }

    // ---- jedno miejsce ----------------------------------------------------------------

    public function test_single_seat_zone_and_pool_update_with_the_same_blocking_rule(): void
    {
        [$hall, $screening, $ids] = $this->hallWithScreening();
        $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, [$ids[0]]);

        $this->patchJson("/api/admin/halls/{$hall->id}/seats/{$ids[1]}", ['zoneCode' => 'vip'])->assertOk()
            ->assertJsonPath('data.seats.1.zoneCode', 'vip')->assertJsonPath('data.seats.0.locked', true);
        $this->patchJson("/api/admin/halls/{$hall->id}/seats/{$ids[1]}", ['poolStatus' => 'disabled'])->assertOk();
        $this->patchJson("/api/admin/halls/{$hall->id}/seats/{$ids[0]}", ['poolStatus' => 'box_office'])->assertStatus(409);
        $this->patchJson("/api/admin/halls/{$hall->id}/seats/{$ids[0]}", ['zoneCode' => 'normal'])->assertOk();   // bez zmiany wartości – brak blokady

        $this->patchJson("/api/admin/halls/{$hall->id}/seats/{$ids[1]}", [])->assertUnprocessable()->assertJsonValidationErrors(['zoneCode', 'poolStatus']);
        $this->patchJson("/api/admin/halls/{$hall->id}/seats/{$ids[1]}", ['zoneCode' => 'gold'])->assertUnprocessable();
        $other = Hall::factory()->withSeats(1, 1)->create();
        $this->patchJson("/api/admin/halls/{$hall->id}/seats/".$other->seats()->value('id'), ['zoneCode' => 'vip'])->assertNotFound();
        $this->assertSame(PricingZoneCode::Normal, Seat::find($ids[0])->zone_code);
    }

    // ---- zgodność ze składaniem zamówień (wyścig z klientem) --------------------------

    public function test_order_placement_rechecks_seats_after_an_admin_change(): void
    {
        [$hall, $screening, $ids] = $this->hallWithScreening();
        $service = app(ReservationService::class);
        $client = User::factory()->create();

        $selection = $service->verifySelection($screening->id, [$ids[0], $ids[1]]);   // 4.1: oba miejsca w puli Online
        $this->patchJson("/api/admin/halls/{$hall->id}/seats/{$ids[0]}", ['poolStatus' => 'disabled'])->assertOk();   // admin wyłącza A1 w międzyczasie
        $this->patchJson("/api/admin/halls/{$hall->id}/seats/{$ids[1]}", ['zoneCode' => 'premium'])->assertOk();

        try {
            $service->persistOrder($client, $selection);
            $this->fail('Zamówienie na wyłączone miejsce nie powinno powstać.');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame('Wybrano miejsca niedostępne w sprzedaży online dla tego seansu.', $e->getMessage());
        }
        $this->assertSame(0, Reservation::count());

        // bez wyłączonego miejsca cena pochodzi z aktualnej strefy, nie z nieaktualnego odczytu
        $fresh = $service->verifySelection($screening->id, [$ids[1]]);
        $this->patchJson("/api/admin/halls/{$hall->id}/seats/{$ids[1]}", ['zoneCode' => 'vip'])->assertOk();
        [$order] = $service->persistOrder($client, $fresh);
        $this->assertSame('50.00', Reservation::where('order_id', $order->id)->value('unit_price_pln'));
    }

    public function test_seat_grid_uniqueness_is_deferrable_yet_still_enforced(): void
    {
        $exists = fn (string $name) => (int) DB::scalar('SELECT count(*) FROM pg_constraint WHERE conname = ? AND condeferrable', [$name]);

        $this->assertSame(1, $exists('seats_hall_grid_unique'));   // odraczalne, ale domyślnie natychmiastowe (INITIALLY IMMEDIATE)
        $this->assertSame(0, (int) DB::scalar("SELECT count(*) FROM pg_constraint WHERE conname = 'seats_hall_id_grid_row_grid_column_unique'"));
    }
}
