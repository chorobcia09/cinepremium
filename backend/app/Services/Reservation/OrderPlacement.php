<?php

namespace App\Services\Reservation;

use App\Models\Order;

/** Wynik złożenia zamówienia lub ponowienia płatności: zamówienie oraz link_płatności albo komunikat_błędu (F25.1). */
final readonly class OrderPlacement
{
    public function __construct(
        public Order $order,
        public ?string $paymentUrl,
        public ?string $paymentError,
    ) {}
}
