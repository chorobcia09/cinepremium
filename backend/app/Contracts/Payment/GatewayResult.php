<?php

namespace App\Contracts\Payment;

/** odpowiedź_P24 (6.2): ["przyjęta" | "odrzucona" + error_code]; brak odpowiedzi traktujemy jak odrzucenie. */
final readonly class GatewayResult
{
    private function __construct(
        public bool $accepted,
        public ?string $paymentUrl,
        public ?string $errorCode,
    ) {}

    public static function accepted(?string $paymentUrl = null): self
    {
        return new self(true, $paymentUrl, null);
    }

    public static function rejected(string $errorCode): self
    {
        return new self(false, null, $errorCode);
    }
}
