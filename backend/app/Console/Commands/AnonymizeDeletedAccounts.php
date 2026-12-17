<?php

namespace App\Console\Commands;

use App\Services\Account\AccountService;
use Illuminate\Console\Command;

/** Harmonogram: anonimizacja usuniętych kont w ≤ 24 h (FR-AUTH-14, NFR-DAN-03). */
class AnonymizeDeletedAccounts extends Command
{
    protected $signature = 'accounts:anonymize';

    protected $description = 'Anonimizuje dane osobowe kont klientów usuniętych na ich życzenie (FR-AUTH-14).';

    public function handle(AccountService $accounts): int
    {
        $this->info('Zanonimizowano kont: '.$accounts->anonymizeDeletedAccounts());

        return self::SUCCESS;
    }
}
