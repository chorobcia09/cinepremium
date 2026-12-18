<?php

namespace App\Jobs;

use App\Services\Payment\RefundService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** WYKONANIE ZWROTU (5.4): zlecenie zwrotu w bramce z ponowieniami (Z5). Ponawianie planuje serwis, nie kolejka. */
class ExecuteRefundJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $refundId) {}

    public function handle(RefundService $refunds): void
    {
        $refunds->executeRefund($this->refundId);
    }
}
