<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Dane demonstracyjne. Strefy cenowe (25 / 35 / 50 PLN) tworzy migracja startowa.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            HallSeeder::class,
            MovieSeeder::class,
            ScreeningSeeder::class,
        ]);
    }
}
