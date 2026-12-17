<?php

namespace App\Jobs;

use App\Services\Ticket\TicketService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Harmonogram co minutę (6.0): ZAKOŃCZENIE SEANSU (bilety Aktywny → Wygasły, FR-TCK-02)
 * oraz wystawienie brakujących biletów opłaconym zamówieniom (zabezpieczenie na wypadek utraty sygnału opłacenia).
 */
class TicketMaintenanceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(TicketService $tickets): void
    {
        $tickets->expireFinished();
        $tickets->issueMissing();
    }
}
