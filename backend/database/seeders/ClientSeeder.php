<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ClientSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('users')->insert([ // Celujemy w tabelę 'users'
            [
                'id' => 1,
                'firstName' => 'Jan',
                'lastName' => 'Kowalski',
                'email' => 'jan.kowalski@example.com',
                'password' => Hash::make('haslo123'), // <-- Dodane bezpieczne hasło
            ],
            [
                'id' => 2,
                'firstName' => 'Anna',
                'lastName' => 'Nowak',
                'email' => 'anna.nowak@example.com',
                'password' => Hash::make('haslo123'), // <-- Dodane bezpieczne hasło
            ],
        ]);
    }
}
