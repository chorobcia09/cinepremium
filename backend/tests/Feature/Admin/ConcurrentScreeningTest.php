<?php

namespace Tests\Feature\Admin;

use App\Models\Hall;
use App\Models\Movie;
use App\Models\Screening;
use App\Services\Catalog\ScreeningAdminService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\RunsParallelProcesses;
use Tests\TestCase;

/**
 * CB-02 (0 kolizji harmonogramu sal): równoczesne zapisy wzajemnie kolidujących seansów w jednej sali przechodzi dokładnie jeden;
 * resztę odrzuca kontrola aplikacji albo ograniczenie EXCLUDE w bazie. Osobne procesy PHP na prawdziwej bazie.
 */
#[Group('concurrency')]
class ConcurrentScreeningTest extends TestCase
{
    use RunsParallelProcesses;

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

    public function test_exactly_one_of_many_overlapping_screenings_is_saved(): void
    {
        $count = (int) env('CONCURRENCY_PROCESSES', 8);
        $movie = Movie::factory()->create(['duration_min' => 120]);
        $hall = Hall::factory()->create();
        $base = CarbonImmutable::now()->addDays(30)->startOfHour();

        // początki rozłożone w obrębie 100 minut (niezależnie od liczby procesów): seanse trwają 120 min + 15 min przerwy,
        // więc każde dwa wzajemnie się nakładają i przejść może tylko jeden
        $arguments = array_map(fn (int $i) => [(string) $movie->id, (string) $hall->id, $base->addSeconds(intdiv(6000 * $i, $count))->toIso8601String()], range(0, $count - 1));
        $results = $this->runInParallel('concurrent_screening.php', $arguments);

        $winners = array_filter($results, fn ($r) => $r['ok']);
        $this->assertCount(1, $winners, 'Dokładnie jeden seans powinien zostać zapisany. Wyniki: '.json_encode($results));
        foreach (array_filter($results, fn ($r) => ! $r['ok']) as $loser) {
            $this->assertSame(422, $loser['status'], json_encode($loser));
            $this->assertSame(ScreeningAdminService::OVERLAP, $loser['message']);
        }
        $this->assertSame(1, Screening::count());
    }
}
