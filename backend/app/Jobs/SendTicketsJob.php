<?php

namespace App\Jobs;

use App\Services\Ticket\TicketService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** WYSYŁKA (6.0): PDF z biletami i e-mail z ponowieniami po 1, 5 i 15 minutach (NFR-NIE-08). Ponawianie planuje serwis. */
class SendTicketsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(TicketService $tickets): void
    {
        $tickets->deliver($this->deliveryId);
    }
}
