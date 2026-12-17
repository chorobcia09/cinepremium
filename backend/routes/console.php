<?php

use Illuminate\Support\Facades\Schedule;

/*
| Harmonogram zadań (5.1 Komponenty: „Harmonogram zadań”) – uruchamiany przez `php artisan schedule:work`
| lub cron `* * * * * php artisan schedule:run`.
*/

// FR-AUTH-14: anonimizacja usuniętych kont w ciągu ≤ 24 h (sprawdzane co godzinę).
Schedule::command('accounts:anonymize')->hourly()->withoutOverlapping();
