<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** zdarzenie_AI "otwarcie_ai" (F17, 3.0 → 7.0). Zapis zanonimizowanego zdarzenia analitycznego dochodzi w fazie 8. */
class AdvisorChatOpened
{
    use Dispatchable;

    public function __construct(public readonly string $sessionId) {}
}
