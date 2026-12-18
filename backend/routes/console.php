<?php

use App\Jobs\ExpireOrdersJob;
use App\Jobs\TicketMaintenanceJob;
use Illuminate\Support\Facades\Schedule;

/*
| Harmonogram zadań (5.1 Komponenty: „Harmonogram zadań”) – uruchamiany przez `php artisan schedule:work`
| lub cron `* * * * * php artisan schedule:run`.
*/

// FR-AUTH-14: anonimizacja usuniętych kont w ciągu ≤ 24 h (sprawdzane co godzinę).
Schedule::command('accounts:anonymize')->hourly()->withoutOverlapping();

// 5.3: wygaszanie zamówień (nieopłacone po 17 min) i zamykanie opłaconych po zakończeniu seansu – co minutę (FR-PAY-05, FR-TCK-02).
Schedule::job(new ExpireOrdersJob)->name('orders:expire')->everyMinute()->withoutOverlapping();

// 6.0: bilety Aktywny → Wygasły po zakończeniu seansu (FR-TCK-02) i wystawienie brakujących biletów – co minutę.
Schedule::job(new TicketMaintenanceJob)->name('tickets:maintain')->everyMinute()->withoutOverlapping();
