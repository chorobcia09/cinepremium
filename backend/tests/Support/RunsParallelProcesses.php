<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Testy współbieżności na prawdziwej bazie: osobne procesy PHP i dane zatwierdzone (bez transakcji testowej).
 * Klasa testowa NIE używa RefreshDatabase; w setUp wywołuje prepareCommittedDatabase(), a w tearDown cleanCommittedDatabase(),
 * żeby nie zostawić danych, na których potknęłyby się pozostałe testy.
 */
trait RunsParallelProcesses
{
    protected function prepareCommittedDatabase(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->cleanCommittedDatabase();
    }

    protected function cleanCommittedDatabase(): void
    {
        // pricing_zones (dane startowe z migracji) zostają; reszta modelu domenowego jest czyszczona kaskadowo.
        DB::statement('TRUNCATE TABLE users, halls, movies, analytics_events, personal_access_tokens, jobs, failed_jobs, cache, cache_locks RESTART IDENTITY CASCADE');
    }

    /**
     * Uruchamia po jednym procesie na element $arguments, czeka aż wszystkie wystartują, zwalnia je naraz
     * i zwraca zdekodowane wyniki JSON (w kolejności uruchomienia).
     *
     * @param  list<list<string>>  $arguments  argumenty skryptu dla każdego procesu
     * @return list<array<string, mixed>>
     */
    protected function runInParallel(string $script, array $arguments): array
    {
        $count = count($arguments);
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cp_parallel_'.uniqid();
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
            'PDF_DRIVER' => 'fake',
            'P24_FAKE_REFUND' => 'manual',
        ]);

        $processes = [];
        foreach ($arguments as $i => $args) {
            $command = [PHP_BINARY, base_path('tests/Support/'.$script), $dir, (string) $i, ...$args];
            $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($process, 'Nie udało się uruchomić procesu potomnego.');
            $processes[] = [$process, $pipes];
        }

        $deadline = microtime(true) + 120;
        while (count(glob($dir.DIRECTORY_SEPARATOR.'ready-*')) < $count) {
            foreach ($processes as [$process]) {
                if (! proc_get_status($process)['running'] && count(glob($dir.DIRECTORY_SEPARATOR.'ready-*')) < $count) {
                    $this->fail('Proces potomny zakończył się przed startem: '.$this->drainProcesses($processes));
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
            $results[] = json_decode((string) $output, true) ?? ['ok' => false, 'result' => 'error', 'status' => 0, 'error' => trim($errors.$output)];
        }
        array_map('unlink', glob($dir.DIRECTORY_SEPARATOR.'*'));
        rmdir($dir);

        return $results;
    }

    /** @param list<array{0: resource, 1: array}> $processes */
    private function drainProcesses(array $processes): string
    {
        $text = '';
        foreach ($processes as [, $pipes]) {
            stream_set_blocking($pipes[2], false);
            $text .= (string) stream_get_contents($pipes[2]).(string) stream_get_contents($pipes[1]);
        }

        return substr($text, 0, 1500);
    }
}
