<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SeatSeeder extends Seeder
{
    public function run(): void
    {
        $seats = [];
        $id = 1;

        for ($row = 1; $row <= 2; $row++) {
            for ($spot = 1; $spot <= 5; $spot++) {
                $seats[] = [
                    'id' => $id++,
                    'row' => $row,
                    'spot' => $spot,
                    'type' => $row == 2 ? 'VIP' : 'Standard',
                ];
            }
        }

        DB::table('seats')->insert($seats);
    }
}
