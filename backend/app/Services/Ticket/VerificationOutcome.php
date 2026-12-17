<?php

namespace App\Services\Ticket;

use App\Enums\VerificationResult;
use App\Models\Ticket;
use Carbon\CarbonImmutable;

/** wynik_weryfikacji (6.2): ["ważny" | "wykorzystany" | "nieważny"] + (row_label + seat_number) + (scanned_at). */
final readonly class VerificationOutcome
{
    public function __construct(
        public VerificationResult $result,
        public ?Ticket $ticket = null,
        public ?CarbonImmutable $scannedAt = null,
    ) {}
}
