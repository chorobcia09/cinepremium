<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** sygnał_opłacenia (F27.1, 5.2 → 6.0): zamówienie Opłacone; proces 6.0 wystawia bilety (idempotentnie, NFR-ROZ-02). */
class OrderPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
