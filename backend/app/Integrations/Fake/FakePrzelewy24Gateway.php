<?php

namespace App\Integrations\Fake;

use App\Contracts\Payment\GatewayResult;
use App\Contracts\Payment\RefundRequest;
use App\Contracts\Payment\TransactionRegistration;
use App\Contracts\PaymentGateway;
use App\Jobs\SettleFakeRefundJob;
use Carbon\CarbonInterface;

/**
 * Sterownik „fake” bramki Przelewy24 – bez konta operatora.
 * Rejestruje transakcje w pamięci, zwraca link do symulowanej strony płatności (/api/dev/p24/pay/...)
 * i weryfikuje podpisy SHA-384 w tym samym schemacie, jaki zastosuje sterownik produkcyjny.
 *
 * Tryb zwrotów (P24_FAKE_REFUND): auto – zwrot zostaje potwierdzony powiadomieniem z kolejki,
 * manual – potwierdzenie przychodzi wyłącznie z zewnątrz (testy), reject – bramka odrzuca zlecenia.
 */
class FakePrzelewy24Gateway implements PaymentGateway
{
    public const MODE_AUTO = 'auto';

    public const MODE_MANUAL = 'manual';

    public const MODE_REJECT = 'reject';

    /** @var list<TransactionRegistration> */
    public array $registrations = [];

    /** @var list<RefundRequest> */
    public array $refundRequests = [];

    private bool $registrationFails = false;

    private bool $refundsRejected = false;

    /** @param list<string> $allowedIps */
    public function __construct(
        private readonly string $crc,
        private readonly array $allowedIps,
        private readonly string $baseUrl,
        private string $refundMode = self::MODE_AUTO,
    ) {
        $this->refundsRejected = $refundMode === self::MODE_REJECT;
    }

    public function failRegistrations(bool $fail = true): void
    {
        $this->registrationFails = $fail;
    }

    public function rejectRefunds(bool $reject = true): void
    {
        $this->refundsRejected = $reject;
    }

    public function registerTransaction(TransactionRegistration $registration): GatewayResult
    {
        if ($this->registrationFails) {
            return GatewayResult::rejected('fake_unavailable');
        }

        $this->registrations[] = $registration;

        return GatewayResult::accepted($this->paymentUrl($registration->sessionId));
    }

    public function requestRefund(RefundRequest $refund): GatewayResult
    {
        $this->refundRequests[] = $refund;

        if ($this->refundsRejected) {
            return GatewayResult::rejected('fake_rejected');
        }

        if ($this->refundMode === self::MODE_AUTO) {
            SettleFakeRefundJob::dispatch($refund->refundId);
        }

        return GatewayResult::accepted();
    }

    public function verifyPaymentNotification(array $payload): bool
    {
        foreach (['sessionId', 'orderId', 'amount', 'approvedAt', 'status', 'sign'] as $key) {
            if (! isset($payload[$key]) || ! is_scalar($payload[$key])) {
                return false;
            }
        }

        return hash_equals($this->signPayment($payload), (string) $payload['sign']);
    }

    public function verifyRefundNotification(array $payload): bool
    {
        foreach (['refundId', 'p24RefundId', 'status', 'sign'] as $key) {
            if (! isset($payload[$key]) || ! is_scalar($payload[$key])) {
                return false;
            }
        }

        return hash_equals($this->signRefund($payload), (string) $payload['sign']);
    }

    /** Bez skonfigurowanej listy dopuszczamy tylko pętlę zwrotną (środowisko lokalne). */
    public function isTrustedIp(string $ip): bool
    {
        return in_array($ip, $this->allowedIps ?: ['127.0.0.1', '::1'], true);
    }

    /**
     * Podpisane powiadomienie o wpłacie – używane przez testy i symulator płatności.
     *
     * @return array<string, mixed>
     */
    public function buildPaymentNotification(string $sessionId, int $p24OrderId, int $amountGrosze, CarbonInterface $approvedAt, string $status = 'success'): array
    {
        $payload = [
            'sessionId' => $sessionId,
            'orderId' => $p24OrderId,
            'amount' => $amountGrosze,
            'approvedAt' => $approvedAt->utc()->format('Y-m-d\TH:i:s\Z'),
            'status' => $status,
        ];

        return $payload + ['sign' => $this->signPayment($payload)];
    }

    /**
     * Podpisane powiadomienie o zwrocie.
     *
     * @return array<string, mixed>
     */
    public function buildRefundNotification(int $refundId, string $p24RefundId, string $status = 'success'): array
    {
        $payload = ['refundId' => $refundId, 'p24RefundId' => $p24RefundId, 'status' => $status];

        return $payload + ['sign' => $this->signRefund($payload)];
    }

    public function paymentUrl(string $sessionId): string
    {
        return rtrim($this->baseUrl, '/').'/api/dev/p24/pay/'.$sessionId;
    }

    /** @param array<string, mixed> $p */
    private function signPayment(array $p): string
    {
        return hash('sha384', json_encode([
            'sessionId' => (string) $p['sessionId'],
            'orderId' => (int) $p['orderId'],
            'amount' => (int) $p['amount'],
            'currency' => 'PLN',
            'approvedAt' => (string) $p['approvedAt'],
            'status' => (string) $p['status'],
            'crc' => $this->crc,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** @param array<string, mixed> $p */
    private function signRefund(array $p): string
    {
        return hash('sha384', json_encode([
            'refundId' => (int) $p['refundId'],
            'p24RefundId' => (string) $p['p24RefundId'],
            'status' => (string) $p['status'],
            'crc' => $this->crc,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
