<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Konta demonstracyjne wszystkich ról. Hasło: Haslo1234 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $hash = Hash::make('Haslo1234');

        $accounts = [
            ['Adam', 'Administrator', 'admin@cinepremium.test', UserRole::Admin, null],
            ['Bartek', 'Bileter', 'bileter@cinepremium.test', UserRole::EntryStaff, null],
            ['Jan', 'Kowalski', 'klient@cinepremium.test', UserRole::Client, now()],
            ['Anna', 'Nowak', 'anna.nowak@cinepremium.test', UserRole::Client, now()],
        ];

        foreach ($accounts as [$first, $last, $email, $role, $consent]) {
            User::create([
                'first_name' => $first,
                'last_name' => $last,
                'email' => $email,
                'password_hash' => $hash,
                'role' => $role,
                'is_active' => true,
                'gdpr_consent_at' => $consent,
                'email_verified_at' => now(),
            ]);
        }
    }
}
