<?php

namespace App\Contracts\Payment;

/** zlecenie_zwrotu_P24 (6.2): @refund_id + p24_order_id + kwota_w_groszach (zwrot pełnej kwoty, FR-PAY-08). */
final readonly class RefundRequest
{
    public function __construct(
        public int $refundId,
        public int $p24OrderId,
        public int $amountGrosze,
        public string $sessionId,
    ) {}
}
