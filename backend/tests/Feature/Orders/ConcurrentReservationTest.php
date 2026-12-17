<?php

namespace Tests\Feature\Orders;

use App\Enums\ReservationStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/**
 * NFR-NIE-01 / CB-02: przy równoległych żądaniach rezerwacji tego samego fotela dokładnie jedno kończy się sukcesem,
 * pozostałe dostają 409. Test uruchamia osobne procesy PHP na prawdziwej bazie (bez transakcji testowej,
 * bo dane muszą być zatwierdzone). Liczba procesów: CONCURRENCY_PROCESSES (domyślnie 20; wymaganie mówi o 50).
 */
#[Group('concurrency')]
class ConcurrentReservationTest extends TestCase
{
    use BuildsOrders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->cleanDatabase();
    }

    protected function tearDown(): void
    {
        $this->cleanDatabase();   // nie zostawiamy danych, na których potknęłyby się testy z RefreshDatabase
        parent::tearDown();
    }

    public function test_exactly_one_of_many_simultaneous_requests_gets_the_seat(): void
    {
        $count = (int) env('CONCURRENCY_PROCESSES', 20);
        $screening = $this->screeningWithSeats(1, 3);
        $seatId = $this->seatIds($screening, 1)[0];
        $users = User::factory()->count($count)->create();

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cp_conc_'.uniqid();
        mkdir($dir);
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => config('database.connections.pgsql.database'),
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'SESSION_DRIVER' => 'array',
            'PAYMENT_DRIVER' => 'fake',
            'P24_FAKE_REFUND' => 'manual',
        ]);

        $processes = [];
        foreach ($users as $i => $user) {
            $command = [PHP_BINARY, base_path('tests/Support/concurrent_order.php'), (string) $user->id, (string) $screening->id, (string) $seatId, $dir, (string) $i];
            $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($process, 'Nie udało się uruchomić procesu potomnego.');
            $processes[] = [$process, $pipes];
        }

        // Czekamy aż wszystkie procesy wystartują, potem zwalniamy je jednocześnie.
        $deadline = microtime(true) + 120;
        while (count(glob($dir.DIRECTORY_SEPARATOR.'ready-*')) < $count) {
            foreach ($processes as [$process]) {
                if (! proc_get_status($process)['running'] && count(glob($dir.DIRECTORY_SEPARATOR.'ready-*')) < $count) {
                    $this->fail('Proces potomny zakończył się przed startem: '.$this->drain($processes));
                }
            }
            if (microtime(true) > $deadline) {
                $this->fail('Procesy potomne nie wystartowały w czasie.');
            }
            usleep(50_000);
        }
        touch($dir.DIRECTORY_SEPARATOR.'go');

        $results = [];
        foreach ($processes as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            $results[] = json_decode((string) $output, true) ?? ['ok' => false, 'status' => 0, 'error' => trim($errors.$output)];
        }
        array_map('unlink', glob($dir.DIRECTORY_SEPARATOR.'*'));
        rmdir($dir);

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

    /** @param list<array{0: resource, 1: array}> $processes */
    private function drain(array $processes): string
    {
        $text = '';
        foreach ($processes as [, $pipes]) {
            stream_set_blocking($pipes[2], false);
            $text .= (string) stream_get_contents($pipes[2]).(string) stream_get_contents($pipes[1]);
        }

        return substr($text, 0, 1500);
    }

    private function cleanDatabase(): void
    {
        // pricing_zones (dane startowe z migracji) zostają; reszta modelu domenowego jest czyszczona kaskadowo.
        DB::statement('TRUNCATE TABLE users, halls, movies, analytics_events, personal_access_tokens, jobs, failed_jobs, cache, cache_locks RESTART IDENTITY CASCADE');
    }
}
