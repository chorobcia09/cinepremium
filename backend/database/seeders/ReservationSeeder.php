<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReservationSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('reservations')->insert([
            [
                'id' => 1,
                'showId' => 1,      // Seans Gladiatora
                'seatId' => 3,      // Rząd 1, Miejsce 3
                'orderId' => 1,     // Zamówienie Jana Kowalskiego
                'status' => 'Confirmed',
            ],
            [
                'id' => 2,
                'showId' => 1,      // Ten sam seans Gladiatora
                'seatId' => 4,      // Rząd 1, Miejsce 4 (obok)
                'orderId' => 1,
                'status' => 'Confirmed',
            ],
        ]);
    }
}
