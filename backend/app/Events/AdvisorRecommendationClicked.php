<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** zdarzenie_AI "kliknięcie_ai" (F17, 3.0 → 7.0): klient kliknął rekomendację z tej rozmowy. */
class AdvisorRecommendationClicked
{
    use Dispatchable;

    public function __construct(public readonly string $sessionId, public readonly int $screeningId) {}
}
