<?php

namespace App\Console\Commands;

use App\Services\Account\AccountService;
use Illuminate\Console\Command;

/** Harmonogram: anonimizacja usuniętych kont w ≤ 24 h (FR-AUTH-14, NFR-DAN-03) i danych rozliczeniowych po 5 latach (NFR-DAN-05). */
class AnonymizeDeletedAccounts extends Command
{
    protected $signature = 'accounts:anonymize';

    protected $description = 'Anonimizuje dane osobowe kont klientów usuniętych na ich życzenie (FR-AUTH-14).';

    public function handle(AccountService $accounts): int
    {
        $this->info('Zanonimizowano usuniętych kont: '.$accounts->anonymizeDeletedAccounts());
        $this->info('Zanonimizowano kont po okresie przechowywania danych rozliczeniowych: '.$accounts->anonymizeExpiredBillingData());

        return self::SUCCESS;
    }
}
