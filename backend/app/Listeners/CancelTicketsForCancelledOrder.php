<?php

namespace App\Listeners;

use App\Events\OrderCancelled;
use App\Services\Ticket\TicketService;

/** SYGNAŁ ANULOWANIA (F27.2): bilety zamówienia o statusie Aktywny → Anulowany (FR-RES-13). Prosty UPDATE, wykonywany od razu. */
class CancelTicketsForCancelledOrder
{
    public function __construct(private readonly TicketService $tickets) {}

    public function handle(OrderCancelled $event): void
    {
        $this->tickets->cancelTickets($event->order->id);
    }
}
