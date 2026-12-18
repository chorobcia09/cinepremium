<?php

namespace App\Console\Commands;

use App\Jobs\TicketMaintenanceJob;
use Illuminate\Console\Command;

/** Ręczne uruchomienie zadań biletów (6.0) – w produkcji robi to harmonogram co minutę. */
class MaintainTickets extends Command
{
    protected $signature = 'tickets:maintain';

    protected $description = 'Wygasza bilety po zakończeniu seansu i wystawia brakujące bilety opłaconym zamówieniom (6.0).';

    public function handle(): int
    {
        TicketMaintenanceJob::dispatchSync();
        $this->info('Zakończono obsługę biletów.');

        return self::SUCCESS;
    }
}
