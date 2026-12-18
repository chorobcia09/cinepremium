<?php

namespace App\Contracts;

use App\Contracts\Payment\GatewayResult;
use App\Contracts\Payment\RefundRequest;
use App\Contracts\Payment\TransactionRegistration;

/**
 * Adapter bramki płatniczej Przelewy24 (NFR-ROZ-01): jedyne miejsce komunikacji z dostawcą.
 * Weryfikacja podpisu powiadomień (CRC/SHA-384) i adresów IP operatora należy do adaptera (NFR-BEZ-06).
 */
interface PaymentGateway
{
    /** F23.1 – rejestracja transakcji; wynik zawiera link do strony płatności operatora. */
    public function registerTransaction(TransactionRegistration $registration): GatewayResult;

    /** F23.3 – zlecenie zwrotu pełnej kwoty wpłaty. */
    public function requestRefund(RefundRequest $refund): GatewayResult;

    /**
     * Powiadomienie o wpłacie (F23.2): pola sessionId, orderId, amount (w groszach),
     * approvedAt (czas zatwierdzenia po stronie operatora), status, sign.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyPaymentNotification(array $payload): bool;

    /**
     * Powiadomienie o zwrocie (F23.4): pola refundId, p24RefundId, status, sign.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyRefundNotification(array $payload): bool;

    /** Czy adres IP należy do operatora (NFR-BEZ-06). */
    public function isTrustedIp(string $ip): bool;
}
