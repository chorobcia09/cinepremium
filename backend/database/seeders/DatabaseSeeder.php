<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            MovieSeeder::class,
            ClientSeeder::class,
            ShowSeeder::class,
            SeatSeeder::class,
            OrderSeeder::class,
            ReservationSeeder::class,
        ]);
    }
}
