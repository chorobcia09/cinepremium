<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\BuildsOrders;
use Tests\Support\RunsParallelProcesses;
use Tests\TestCase;

/**
 * FR-TCK-09 / NFR-WYD-09: ten sam bilet zeskanowany równocześnie na wielu stanowiskach wpuszcza dokładnie raz
 * (UPDATE … WHERE status = Aktywny). Osobne procesy PHP na prawdziwej bazie; liczba: CONCURRENCY_PROCESSES (domyślnie 10 skanerów, 4.1).
 */
#[Group('concurrency')]
class ConcurrentAdmitTest extends TestCase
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

    public function test_simultaneous_scans_of_one_ticket_admit_exactly_once(): void
    {
        $count = (int) env('CONCURRENCY_PROCESSES', 10);
        $screening = $this->screeningWithSeats(1, 3);
        $this->paidOrderWithTickets(User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $code = Ticket::firstOrFail()->ticket_code;

        $results = $this->runInParallel('concurrent_admit.php', array_fill(0, $count, [(string) $screening->id, $code]));

        $valid = array_filter($results, fn ($r) => $r['result'] === 'valid');
        $used = array_filter($results, fn ($r) => $r['result'] === 'used');
        $this->assertCount($count, $results);
        $this->assertCount(1, $valid, 'Dokładnie jedno stanowisko wpuszcza widza. Wyniki: '.json_encode($results));
        $this->assertCount($count - 1, $used, 'Pozostałe widzą „Już wykorzystany”. Wyniki: '.json_encode($results));

        // wszystkie stanowiska widzą ten sam czas pierwszego skanu
        $this->assertCount(1, array_unique(array_column($results, 'scannedAt')), json_encode($results));
        $ticket = Ticket::firstOrFail();
        $this->assertSame(TicketStatus::Used, $ticket->status);
        $this->assertNotNull($ticket->scanned_at);
    }
}
