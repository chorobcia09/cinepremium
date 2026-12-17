<?php

namespace App\Services\Payment;

use App\Contracts\Payment\GatewayResult;
use App\Contracts\Payment\TransactionRegistration;
use App\Contracts\PaymentGateway;
use App\Domain\Orders\OrderStateMachine;
use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\ReservationStatus;
use App\Enums\ScreeningStatus;
use App\Events\OrderPaid;
use App\Exceptions\ApiException;
use App\Mail\LatePaymentMail;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Support\CinemaClock;
use App\Support\Database;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Proces 5.0 – płatności: 5.1 rejestracja transakcji w Przelewy24 i 5.2 obsługa powiadomienia o wpłacie
 * (PSPEC 5.1, 5.2; FR-PAY-01…07, Z1–Z3).
 */
class PaymentService
{
    public const NOTIFICATION_REJECTED = 'Nieprawidłowe powiadomienie o płatności.';

    public const REGISTRATION_ERROR = 'Nie udało się połączyć z operatorem płatności. Spróbuj ponownie za chwilę.';

    private const STATUS_SUCCESS = 'success';

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OrderStateMachine $machine,
        private readonly RefundService $refunds,
    ) {}

    /**
     * 5.1 CZĘŚĆ A – w transakcji bazy (razem z 4.2 albo osobno przy ponowieniu z 4.4):
     * wcześniejsze płatności Rozpoczęta → Porzucona (Z1) i nowa Płatność z kwotą liczoną na serwerze (NFR-BEZ-05).
     */
    public function createPayment(Order $order): Payment
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Utworzenie płatności wymaga otwartej transakcji (5.1 część A).');
        }

        Payment::where('order_id', $order->id)
            ->where('status', PaymentStatus::Started->value)
            ->update(['status' => PaymentStatus::Abandoned->value]);

        $sum = (string) Reservation::where('order_id', $order->id)->sum('unit_price_pln');

        return Payment::create([
            'order_id' => $order->id,
            'p24_session_id' => Str::lower($order->order_number).'-'.Str::lower(Str::random(10)),
            'amount_pln' => number_format((float) $sum, 2, '.', ''),
            'status' => PaymentStatus::Started,
            'created_at' => CarbonImmutable::now(),
            'notification_count' => 0,
        ]);
    }

    /**
     * 5.1 CZĘŚĆ B – po zatwierdzeniu transakcji bazy: rejestracja w Przelewy24.
     * Odrzucenie lub brak odpowiedzi nie zmienia statusu zamówienia (FR-RES-09, FR-PAY-04).
     *
     * @return array{paymentUrl: ?string, paymentError: ?string}
     */
    public function register(Payment $payment, Order $order, string $email): array
    {
        $registration = new TransactionRegistration(
            sessionId: $payment->p24_session_id,
            amountGrosze: $payment->amountInGrosze(),
            currency: 'PLN',
            email: $email,
            description: 'Zamówienie '.$order->order_number,
            returnUrl: self::returnUrl($order),
            statusUrl: rtrim((string) config('app.url'), '/').'/api/payments/p24/notification',
        );

        try {
            $result = $this->gateway->registerTransaction($registration);
        } catch (Throwable $e) {
            report($e);
            $result = GatewayResult::rejected('no_response');
        }

        if ($result->accepted) {
            return ['paymentUrl' => $result->paymentUrl, 'paymentError' => null];
        }

        // Próba nie dotarła do operatora – oznaczamy ją jako nieudaną; zamówienie zostaje Oczekujące.
        Payment::whereKey($payment->id)
            ->where('status', PaymentStatus::Started->value)
            ->update(['status' => PaymentStatus::Failed->value]);

        return ['paymentUrl' => null, 'paymentError' => self::REGISTRATION_ERROR];
    }

    /** Adres powrotu klienta ze strony płatności (FR-PAY-07): frontend pobiera wynik z GET /api/orders/{id}. */
    public static function returnUrl(Order $order): string
    {
        return rtrim((string) config('services.frontend_url'), '/').'/orders/'.$order->id.'/payment-result';
    }

    /**
     * 5.2 POWIADOMIENIE: podpis i adres IP (NFR-BEZ-06) → 400.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleNotification(array $payload, string $ip): void
    {
        if (! $this->gateway->isTrustedIp($ip) || ! $this->gateway->verifyPaymentNotification($payload)) {
            throw new ApiException(400, self::NOTIFICATION_REJECTED);
        }

        $this->applyNotification($payload);
    }

    /**
     * Przetwarzanie powiadomienia po weryfikacji podpisu (także dla symulatora bramki):
     * znajdź Payment, sprawdź kwotę, w jednej transakcji zablokuj Order i Payment i wykonaj tablicę decyzyjną 5.2.
     *
     * @param  array<string, mixed>  $payload
     */
    public function applyNotification(array $payload): void
    {
        $payment = Payment::where('p24_session_id', (string) ($payload['sessionId'] ?? ''))->first();
        if ($payment === null || (int) ($payload['amount'] ?? -1) !== $payment->amountInGrosze()) {
            throw new ApiException(400, self::NOTIFICATION_REJECTED);
        }

        try {
            $approvedAt = CinemaClock::parseUtc((string) ($payload['approvedAt'] ?? ''));
        } catch (Throwable) {
            throw new ApiException(400, self::NOTIFICATION_REJECTED);
        }

        DB::transaction(function () use ($payment, $payload, $approvedAt) {
            // Stała kolejność blokad: Order, potem Payment (wspólnie z 4.3, 5.3, 5.4).
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::Approved) {
                $locked->notification_count++;   // powtórzone powiadomienie (Z2, NFR-ROZ-02)
                $locked->save();

                return;
            }

            if (($payload['status'] ?? '') !== self::STATUS_SUCCESS) {
                $locked->status = PaymentStatus::Failed;
                $locked->notification_count++;
                $locked->save();

                return;
            }

            $locked->fill([
                'status' => PaymentStatus::Approved,
                'p24_order_id' => (int) $payload['orderId'],
                'approved_at' => $approvedAt,
                'notification_count' => $locked->notification_count + 1,
            ])->save();

            $order->load(['reservations', 'screening', 'user']);
            // Z3: o ważności wpłaty decyduje czas zatwierdzenia po stronie operatora.
            $this->decide($order, $locked, $approvedAt->lessThanOrEqualTo($order->paymentDeadline()));
        });
    }

    /** Tablica decyzyjna 5.2 (reguły Reg1–Reg8). */
    private function decide(Order $order, Payment $payment, bool $inTime): void
    {
        switch ($order->status) {
            case OrderStatus::PendingPayment:                          // Reg1 / Reg2
                $inTime ? $this->markPaid($order, $payment) : $this->refundLatePayment($order, $payment);
                break;

            case OrderStatus::Expired:                                 // Reg3 / Reg4 / Reg5
                if ($inTime && $this->restoreReservations($order)) {
                    $this->markPaid($order, $payment);
                } else {
                    $this->refundLatePayment($order, $payment);
                }
                break;

            case OrderStatus::CancelledBeforePayment:                  // Reg7: A4
                $this->refunds->createRefund($payment, RefundReason::ClientCancellation);
                break;

            default:                                                   // Reg6 / Reg8: A3 (Z4), status bez zmian
                $this->refunds->createRefund($payment, RefundReason::DoublePayment);
        }
    }

    /** A1: Opłacone; rezerwacje Zarezerwowane; inne płatności Rozpoczęta → Porzucona; sygnał_opłacenia do 6.0. */
    private function markPaid(Order $order, Payment $payment): void
    {
        $this->machine->transition($order, OrderStatus::Paid, ChangeSource::P24);

        Payment::where('order_id', $order->id)
            ->where('status', PaymentStatus::Started->value)
            ->whereKeyNot($payment->id)
            ->update(['status' => PaymentStatus::Abandoned->value]);

        OrderPaid::dispatch($order);
    }

    /** A2: Spóźniona wpłata – do zwrotu; rezerwacje Anulowane; zwrot (Spóźniona_wpłata); e-mail do klienta (FR-PAY-06). */
    private function refundLatePayment(Order $order, Payment $payment): void
    {
        $this->machine->transition($order, OrderStatus::LatePaymentRefund, ChangeSource::P24);

        Reservation::where('order_id', $order->id)
            ->update(['status' => ReservationStatus::Cancelled->value]);

        $this->refunds->createRefund($payment, RefundReason::LatePayment);

        if ($this->refunds->canEmail($order->user)) {
            Mail::to($order->user->email)->send(new LatePaymentMail(
                $order->user->first_name,
                $order->order_number,
                number_format((float) $payment->amount_pln, 2, '.', ''),
            ));
        }
    }

    /**
     * Reg3: przywrócenie rezerwacji wygasłego zamówienia. Podlega unikalnemu indeksowi częściowemu:
     * jeśli któreś miejsce zajął już ktoś inny, zapis jest wycofywany i stosuje się Reg4.
     * Dla odwołanego seansu rezerwacji nie przywracamy (miejsca nie są już w sprzedaży).
     */
    private function restoreReservations(Order $order): bool
    {
        if ($order->screening->status === ScreeningStatus::Cancelled) {
            return false;
        }

        try {
            DB::transaction(fn () => Reservation::where('order_id', $order->id)
                ->update(['status' => ReservationStatus::Reserved->value]));

            return true;
        } catch (Throwable $e) {
            if (Database::isUniqueViolation($e, 'reservations_active_seat_unique')) {
                return false;
            }
            throw $e;
        }
    }
}
