<?php

namespace App\Contracts\Payment;

/** rejestracja_transakcji (6.2): p24_session_id + kwota_w_groszach + "PLN" + email + opis + adres_powrotu + adres_powiadomień. */
final readonly class TransactionRegistration
{
    public function __construct(
        public string $sessionId,
        public int $amountGrosze,
        public string $currency,
        public string $email,
        public string $description,
        public string $returnUrl,
        public string $statusUrl,
    ) {}
}
