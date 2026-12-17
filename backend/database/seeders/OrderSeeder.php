<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrderSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('orders')->insert([
            [
                'id' => 1,
                'clientId' => 1, // Jan Kowalski
                'totalPrice' => 58.00,
                'status' => 'Paid',
            ],
        ]);
    }
}
