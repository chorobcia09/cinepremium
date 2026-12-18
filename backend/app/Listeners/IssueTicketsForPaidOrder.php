<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Services\Ticket\TicketService;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * SYGNAŁ OPŁACENIA (F27.1) → bilety Aktywny, TicketDelivery i zadanie WYSYŁKA (PSPEC 6.0).
 * Zadanie w kolejce z ponowieniami; powtórzony sygnał nie duplikuje biletów (NFR-ROZ-02).
 */
class IssueTicketsForPaidOrder implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 5;

    public function __construct(private readonly TicketService $tickets) {}

    /** @return list<int> sekundy między ponowieniami */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(OrderPaid $event): void
    {
        $this->tickets->issueTickets($event->order->id);
    }
}
