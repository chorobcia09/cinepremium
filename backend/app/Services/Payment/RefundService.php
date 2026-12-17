<?php

namespace App\Services\Payment;

use App\Contracts\Payment\GatewayResult;
use App\Contracts\Payment\RefundRequest;
use App\Contracts\PaymentGateway;
use App\Domain\Orders\OrderStateMachine;
use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Enums\ScreeningStatus;
use App\Events\OrderCancelled;
use App\Exceptions\ApiException;
use App\Jobs\ExecuteRefundJob;
use App\Mail\RefundCompletedMail;
use App\Mail\ScreeningCancelledMail;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Screening;
use App\Models\User;
use App\Support\CinemaClock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Throwable;

/**
 * Proces 5.4 – obsługa zwrotów (PSPEC 5.4; FR-PAY-06, FR-PAY-08, FR-ADM-04, FR-ADM-05, Z4, Z5).
 * Status zwrotu jest źródłem prawdy; status zamówienia zmienia się w tej samej transakcji (2.4.4).
 */
class RefundService
{
    /** Opóźnienie ponowienia zlecenia zwrotu po odrzuceniu przez bramkę (Z5). */
    public const RETRY_DELAY_MINUTES = 5;

    public const NOTIFICATION_REJECTED = 'Nieprawidłowe powiadomienie o zwrocie.';

    private const STATUS_SUCCESS = 'success';

    /** Statusy zamówienia, w których zwrot zmienia status zamówienia (pozostałe zwroty: Z4, PSPEC 5.2). */
    private const REFUND_TRACKING = [OrderStatus::CancelledRefundOrdered, OrderStatus::LatePaymentRefund];

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OrderStateMachine $machine,
    ) {}

    /**
     * UTWÓRZ ZWROT(payment, reason): jeden zwrot na płatność (R8); zlecenie trafia do kolejki po zatwierdzeniu transakcji.
     */
    public function createRefund(Payment $payment, RefundReason $reason): Refund
    {
        $existing = Refund::where('payment_id', $payment->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $refund = Refund::create([
            'payment_id' => $payment->id,
            'reason' => $reason,
            'status' => RefundStatus::Ordered,
            'attempt_count' => 0,
        ]);

        ExecuteRefundJob::dispatch($refund->id)->afterCommit();

        return $refund;
    }

    /**
     * Oczekujące na płatność → Anulowane przed płatnością; rezerwacje Anulowane; płatności Rozpoczęta → Porzucona
     * (tablica 4.3 A2, ODWOŁANIE SEANSU). Wymaga transakcji i blokady wiersza Order.
     */
    public function cancelBeforePayment(Order $order, ChangeSource $by): void
    {
        $this->machine->transition($order, OrderStatus::CancelledBeforePayment, $by);
        $this->cancelReservations($order);
        Payment::where('order_id', $order->id)
            ->where('status', PaymentStatus::Started->value)
            ->update(['status' => PaymentStatus::Abandoned->value]);
    }

    /**
     * Opłacone → Anulowane (Zwrot zlecony); rezerwacje Anulowane; zwrot zatwierdzonej płatności; sygnał_anulowania
     * (tablica 4.3 A3, RĘCZNY ZWROT ADMINISTRATORA, ODWOŁANIE SEANSU). Wymaga transakcji i blokady wiersza Order.
     */
    public function cancelPaid(Order $order, ChangeSource $by, RefundReason $reason): Refund
    {
        $payment = Payment::where('order_id', $order->id)
            ->where('status', PaymentStatus::Approved)
            ->whereDoesntHave('refund')   // druga zatwierdzona płatność ma własny zwrot (Z4)
            ->orderBy('approved_at')
            ->orderBy('id')
            ->first();

        if ($payment === null) {
            throw new LogicException("Opłacone zamówienie {$order->order_number} nie ma zatwierdzonej płatności bez zwrotu.");
        }

        $this->machine->transition($order, OrderStatus::CancelledRefundOrdered, $by);
        $this->cancelReservations($order);
        $refund = $this->createRefund($payment, $reason);
        OrderCancelled::dispatch($order);

        return $refund;
    }

    /** RĘCZNY ZWROT ADMINISTRATORA(order): 409, gdy zamówienie nie jest Opłacone (5.3). */
    public function manualRefund(int $orderId): Order
    {
        $exists = Order::whereKey($orderId)->exists();
        if (! $exists) {
            throw ApiException::notFound('Zamówienie nie zostało znalezione.');
        }

        DB::transaction(function () use ($orderId) {
            $order = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->status !== OrderStatus::Paid) {
                throw ApiException::conflict('Zamówienie nie jest opłacone.');
            }
            $this->cancelPaid($order, ChangeSource::Admin, RefundReason::AdminManual);
        });

        return Order::findOrFail($orderId);
    }

    /**
     * ODWOŁANIE SEANSU(screening): zamówienia Oczekujące → Anulowane przed płatnością, Opłacone → Anulowane (Zwrot zlecony)
     * ze zwrotem Odwołanie_seansu; wpis historii (Administrator) i e-mail do klienta (FR-ADM-04).
     * Wywoływane po ustawieniu statusu seansu na Odwołany (F12). Idempotentne: przetwarza tylko zamówienia Oczekujące i Opłacone.
     *
     * @return array{cancelled: int, refunded: int} liczba anulowanych zamówień i zleconych zwrotów
     */
    public function handleScreeningCancelled(Screening $screening): array
    {
        $screening->loadMissing('movie');
        $result = ['cancelled' => 0, 'refunded' => 0];

        $ids = Order::where('screening_id', $screening->id)
            ->whereIn('status', [OrderStatus::PendingPayment->value, OrderStatus::Paid->value])
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $orderId) {
            DB::transaction(function () use ($orderId, $screening, &$result) {
                $order = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
                $order->load('user');

                if ($order->status === OrderStatus::PendingPayment) {
                    $this->cancelBeforePayment($order, ChangeSource::Admin);
                    $refundOrdered = false;
                    $result['cancelled']++;
                } elseif ($order->status === OrderStatus::Paid) {
                    $this->cancelPaid($order, ChangeSource::Admin, RefundReason::ScreeningCancelled);
                    $refundOrdered = true;
                    $result['cancelled']++;
                    $result['refunded']++;
                } else {
                    return; // status zmienił się między odczytem a blokadą – nic do zrobienia
                }

                if ($this->canEmail($order->user)) {
                    Mail::to($order->user->email)->send(new ScreeningCancelledMail(
                        $order->user->first_name,
                        $order->order_number,
                        $screening->movie->title,
                        $screening->starts_at->setTimezone(CinemaClock::timezone())->format('d.m.Y H:i'),
                        $refundOrdered,
                    ));
                }
            });
        }

        return $result;
    }

    /**
     * Zabezpieczenie: odwołane seanse, które nadal mają zamówienia Oczekujące lub Opłacone (np. przerwane odwołanie).
     *
     * @return int liczba obsłużonych seansów
     */
    public function reconcileCancelledScreenings(): int
    {
        $ids = Screening::where('status', ScreeningStatus::Cancelled->value)
            ->whereHas('orders', fn ($q) => $q->whereIn('status', [OrderStatus::PendingPayment->value, OrderStatus::Paid->value]))
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            $this->handleScreeningCancelled(Screening::findOrFail($id));
        }

        return $ids->count();
    }

    /**
     * WYKONANIE ZWROTU(refund) – zadanie kolejki. Najwyżej 3 próby łącznie z pierwszą (Z5); ponowienie po 5 minutach.
     * Wywołanie bramki odbywa się poza transakcją bazy. Potwierdzenie zwrotu przychodzi powiadomieniem (F23.4).
     */
    public function executeRefund(int $refundId): void
    {
        $prepared = DB::transaction(function () use ($refundId) {
            $refund = Refund::whereKey($refundId)->lockForUpdate()->first();
            if ($refund === null || $refund->status !== RefundStatus::Ordered || $refund->attempt_count >= Refund::MAX_ATTEMPTS) {
                return null;
            }

            $refund->attempt_count++;
            $refund->save();
            $payment = Payment::findOrFail($refund->payment_id);

            return [
                new RefundRequest($refund->id, (int) $payment->p24_order_id, $payment->amountInGrosze(), $payment->p24_session_id),
                $refund->attempt_count,
            ];
        });

        if ($prepared === null) {
            return;
        }
        [$request, $attempt] = $prepared;

        try {
            $result = $this->gateway->requestRefund($request);
        } catch (Throwable $e) {
            report($e);
            $result = GatewayResult::rejected('no_response'); // brak odpowiedzi = odrzucenie
        }

        if ($result->accepted) {
            return; // czekamy na powiadomienie o zwrocie
        }

        if ($attempt < Refund::MAX_ATTEMPTS) {
            ExecuteRefundJob::dispatch($refundId)->delay(CarbonImmutable::now()->addMinutes(self::RETRY_DELAY_MINUTES));

            return;
        }

        $this->failRefund($refundId, ChangeSource::System);
    }

    /**
     * POWIADOMIENIE O ZWROCIE: podpis i adres IP (NFR-BEZ-06) → 400; powtórzone powiadomienie → 200 bez zmian (NFR-ROZ-02).
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleNotification(array $payload, string $ip): void
    {
        if (! $this->gateway->isTrustedIp($ip) || ! $this->gateway->verifyRefundNotification($payload)) {
            throw new ApiException(400, self::NOTIFICATION_REJECTED);
        }

        $this->applyNotification($payload);
    }

    /**
     * Przetwarzanie powiadomienia po weryfikacji podpisu (także dla symulatora bramki).
     *
     * @param  array<string, mixed>  $payload
     */
    public function applyNotification(array $payload): void
    {
        $refundId = (int) ($payload['refundId'] ?? 0);
        if (! Refund::whereKey($refundId)->exists()) {
            throw new ApiException(400, self::NOTIFICATION_REJECTED);
        }

        DB::transaction(function () use ($refundId, $payload) {
            [$order, $refund] = $this->lockOrderAndRefund($refundId);
            if ($refund->status !== RefundStatus::Ordered) {
                return; // powtórzone powiadomienie: 200 bez zmian
            }

            if (($payload['status'] ?? '') !== self::STATUS_SUCCESS) {
                $this->markFailed($order, $refund, ChangeSource::P24);

                return;
            }

            $refund->fill([
                'status' => RefundStatus::Completed,
                'p24_refund_id' => (string) $payload['p24RefundId'],
                'completed_at' => CarbonImmutable::now(),
            ])->save();

            if (in_array($order->status, self::REFUND_TRACKING, true)) {
                $this->machine->transition($order, OrderStatus::RefundCompleted, ChangeSource::P24);
            }

            $this->sendRefundCompletedMail($order, $refund);
        });
    }

    /**
     * ROZLICZENIE RĘCZNE(refund) – Administrator potwierdza zwrot nieudany (5.3): 409, gdy zwrot nie ma statusu Nieudany.
     */
    public function settle(int $refundId): Refund
    {
        if (! Refund::whereKey($refundId)->exists()) {
            throw ApiException::notFound('Zwrot nie został znaleziony.');
        }

        return DB::transaction(function () use ($refundId) {
            [$order, $refund] = $this->lockOrderAndRefund($refundId);
            if ($refund->status !== RefundStatus::Failed) {
                throw ApiException::conflict('Zwrot nie ma statusu Nieudany.');
            }

            $refund->fill(['status' => RefundStatus::Completed, 'completed_at' => CarbonImmutable::now()])->save();

            if ($order->status === OrderStatus::RefundFailed) {
                $this->machine->transition($order, OrderStatus::RefundCompleted, ChangeSource::Admin);
            }

            return $refund;
        });
    }

    /**
     * REJESTR ZAMÓWIEŃ (Administrator): pozycja_rejestru dla każdego zamówienia malejąco wg created_at
     * oraz alert_zwrotu dla każdego zwrotu Nieudany (Z5).
     *
     * @return array{orders: LengthAwarePaginator, alerts: Collection<int, Refund>}
     */
    public function registry(int $perPage = 25): array
    {
        return [
            'orders' => Order::query()
                ->with(['reservations', 'payments.refund'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate($perPage),
            'alerts' => Refund::query()
                ->with('payment.order')
                ->where('status', RefundStatus::Failed)
                ->orderBy('id')
                ->get(),
        ];
    }

    /** ZWROT NIEUDANY po wyczerpaniu prób (Z5). */
    private function failRefund(int $refundId, ChangeSource $by): void
    {
        DB::transaction(function () use ($refundId, $by) {
            [$order, $refund] = $this->lockOrderAndRefund($refundId);
            if ($refund->status === RefundStatus::Ordered) {
                $this->markFailed($order, $refund, $by);
            }
        });
    }

    /** ZWROT NIEUDANY(refund): status zwrotu, a przy zamówieniach śledzących zwrot także status zamówienia. */
    private function markFailed(Order $order, Refund $refund, ChangeSource $by): void
    {
        $refund->status = RefundStatus::Failed;
        $refund->save();

        if (in_array($order->status, self::REFUND_TRACKING, true)) {
            $this->machine->transition($order, OrderStatus::RefundFailed, $by);
        }
    }

    /**
     * Blokuje wiersze w stałej kolejności: najpierw Order, potem Refund (wspólnie z procesami 4.3, 5.2, 5.3).
     *
     * @return array{0: Order, 1: Refund}
     */
    private function lockOrderAndRefund(int $refundId): array
    {
        $paymentId = Refund::whereKey($refundId)->value('payment_id');
        $orderId = Payment::whereKey($paymentId)->value('order_id');

        $order = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
        $refund = Refund::whereKey($refundId)->lockForUpdate()->firstOrFail();

        return [$order, $refund];
    }

    private function cancelReservations(Order $order): void
    {
        Reservation::where('order_id', $order->id)
            ->update(['status' => ReservationStatus::Cancelled->value]);
    }

    private function sendRefundCompletedMail(Order $order, Refund $refund): void
    {
        $order->load('user');
        if (! $this->canEmail($order->user)) {
            return;
        }

        $amount = Payment::whereKey($refund->payment_id)->value('amount_pln');
        Mail::to($order->user->email)->send(new RefundCompletedMail(
            $order->user->first_name,
            $order->order_number,
            number_format((float) $amount, 2, '.', ''),
        ));
    }

    /** Konta zanonimizowane nie mają prawdziwego adresu (FR-AUTH-14). */
    public function canEmail(User $user): bool
    {
        return $user->anonymized_at === null && $user->is_active;
    }
}
