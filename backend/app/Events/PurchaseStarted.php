<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** zdarzenie_zakupu (F22, 4.2 → 7.0): rozpoczęcie zakupu. Zapis zdarzenia analitycznego dochodzi w fazie 8. */
class PurchaseStarted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
