<?php

namespace App\Console\Commands;

use App\Jobs\ExpireOrdersJob;
use Illuminate\Console\Command;

/** Ręczne uruchomienie wygaszania zamówień (5.3) – w produkcji robi to harmonogram co minutę. */
class ExpireOrders extends Command
{
    protected $signature = 'orders:expire';

    protected $description = 'Wygasza nieopłacone zamówienia (17 min) i zamyka opłacone po zakończeniu seansu (5.3).';

    public function handle(): int
    {
        ExpireOrdersJob::dispatchSync();
        $this->info('Zakończono wygaszanie zamówień.');

        return self::SUCCESS;
    }
}
