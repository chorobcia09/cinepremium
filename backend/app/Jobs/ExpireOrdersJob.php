<?php

namespace App\Jobs;

use App\Services\Payment\OrderExpiryService;
use App\Services\Payment\RefundService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** 5.3: wygaszanie nieopłaconych zamówień, zamykanie opłaconych po zakończeniu seansu i dokończenie odwołań seansów (co minutę). */
class ExpireOrdersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(OrderExpiryService $expiry, RefundService $refunds): void
    {
        $expiry->expirePending();
        $expiry->completeFinished();
        $refunds->reconcileCancelledScreenings();   // przerwane odwołanie seansu (FR-ADM-04)
    }
}
