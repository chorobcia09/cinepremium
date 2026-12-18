<?php

namespace App\Jobs;

use App\Services\Payment\RefundService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Tylko sterownik fake (tryb auto): symuluje powiadomienie operatora o wykonanym zwrocie (F23.4). */
class SettleFakeRefundJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $refundId) {}

    public function handle(RefundService $refunds): void
    {
        $refunds->applyNotification([
            'refundId' => $this->refundId,
            'p24RefundId' => 'fake-refund-'.$this->refundId,
            'status' => 'success',
        ]);
    }
}
