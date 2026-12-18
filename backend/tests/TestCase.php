<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Zabezpieczenie: testy z RefreshDatabase wykonują migrate:fresh (kasują wszystkie tabele), a testy współbieżności
     * TRUNCATE. Odmawiamy uruchomienia na bazie spoza tej maszyny i na bazie o nazwie innej niż testowa.
     * Hook uruchamia się przed RefreshDatabase, czyli zanim cokolwiek zostanie zapisane.
     */
    protected function setUpTraits(): array
    {
        $connection = config('database.connections.'.config('database.default'));
        $host = (string) ($connection['host'] ?? '');
        $database = (string) ($connection['database'] ?? '');

        if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true) || ! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "Odmowa uruchomienia testów: baza \"{$database}\" na hoście \"{$host}\" nie wygląda na lokalną bazę testową. "
                .'Testy kasują dane. Użyj lokalnego PostgreSQL i bazy cinepremium_test (plik backend/.env.testing).'
            );
        }

        return parent::setUpTraits();
    }
}
