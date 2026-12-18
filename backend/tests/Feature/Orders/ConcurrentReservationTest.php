<?php

namespace Tests\Feature\Orders;

use App\Enums\ReservationStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\BuildsOrders;
use Tests\Support\RunsParallelProcesses;
use Tests\TestCase;

/**
 * NFR-NIE-01 / CB-02: przy równoległych żądaniach rezerwacji tego samego fotela dokładnie jedno kończy się sukcesem,
 * pozostałe dostają 409. Test uruchamia osobne procesy PHP na prawdziwej bazie (bez transakcji testowej,
 * bo dane muszą być zatwierdzone). Liczba procesów: CONCURRENCY_PROCESSES (domyślnie 20; wymaganie mówi o 50).
 */
#[Group('concurrency')]
class ConcurrentReservationTest extends TestCase
{
    use BuildsOrders, RunsParallelProcesses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareCommittedDatabase();
    }

    protected function tearDown(): void
    {
        $this->cleanCommittedDatabase();
        parent::tearDown();
    }

    public function test_exactly_one_of_many_simultaneous_requests_gets_the_seat(): void
    {
        $count = (int) env('CONCURRENCY_PROCESSES', 20);
        $screening = $this->screeningWithSeats(1, 3);
        $seatId = $this->seatIds($screening, 1)[0];
        $users = User::factory()->count($count)->create();

        $results = $this->runInParallel(
            'concurrent_order.php',
            $users->map(fn (User $u) => [(string) $u->id, (string) $screening->id, (string) $seatId])->all(),
        );

        $winners = array_filter($results, fn ($r) => $r['ok']);
        $losers = array_filter($results, fn ($r) => ! $r['ok']);

        $this->assertCount($count, $results);
        $this->assertCount(1, $winners, 'Dokładnie jedno żądanie powinno dostać miejsce. Wyniki: '.json_encode($results));
        foreach ($losers as $loser) {
            $this->assertSame(409, $loser['status'], 'Przegrani dostają 409: '.json_encode($loser));
            $this->assertSame('Jedno lub więcej wybranych miejsc jest już zajętych!', $loser['message']);
        }

        // Atomowość: przegrani nie zostawili po sobie zamówień, rezerwacji ani płatności (FR-RES-08).
        $this->assertSame(1, Order::count());
        $this->assertSame(1, Reservation::where('status', ReservationStatus::Reserved)->count());
        $this->assertSame(1, Reservation::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, OrderStatusHistory::count());
    }
}
