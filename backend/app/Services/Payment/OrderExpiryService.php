<?php

namespace App\Services\Payment;

use App\Domain\Orders\OrderStateMachine;
use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * 5.3 Wygaszanie zamówień – uruchamiane co minutę przez harmonogram (ExpireOrdersJob), PSPEC 5.3; FR-PAY-05, FR-TCK-02.
 */
class OrderExpiryService
{
    public function __construct(private readonly OrderStateMachine $machine) {}

    /**
     * Oczekujące na płatność z expires_at ≤ teraz → Wygasłe; rezerwacje Anulowane (miejsca wracają do sprzedaży);
     * płatności Rozpoczęta → Porzucona (Z1). Blokada wiersza i ponowne sprawdzenie statusu rozstrzygają wyścig z 5.2.
     *
     * @return int liczba wygaszonych zamówień
     */
    public function expirePending(): int
    {
        $ids = Order::where('status', OrderStatus::PendingPayment->value)
            ->where('expires_at', '<=', CarbonImmutable::now())
            ->orderBy('id')
            ->pluck('id');

        $expired = 0;
        foreach ($ids as $id) {
            $expired += DB::transaction(function () use ($id) {
                $order = Order::whereKey($id)->lockForUpdate()->first();
                if ($order === null || $order->status !== OrderStatus::PendingPayment) {
                    return 0; // webhook zablokował zamówienie pierwszy
                }

                $this->machine->transition($order, OrderStatus::Expired, ChangeSource::System);
                Reservation::where('order_id', $order->id)->update(['status' => ReservationStatus::Cancelled->value]);
                Payment::where('order_id', $order->id)
                    ->where('status', PaymentStatus::Started->value)
                    ->update(['status' => PaymentStatus::Abandoned->value]);

                return 1;
            });
        }

        return $expired;
    }

    /**
     * Opłacone, których seans się zakończył (ends_at ≤ teraz) → Zrealizowane (FR-TCK-02).
     *
     * @return int liczba zamkniętych zamówień
     */
    public function completeFinished(): int
    {
        $ids = Order::query()
            ->where('status', OrderStatus::Paid->value)
            ->whereHas('screening', fn ($q) => $q->where('ends_at', '<=', CarbonImmutable::now()))
            ->orderBy('id')
            ->pluck('id');

        $completed = 0;
        foreach ($ids as $id) {
            $completed += DB::transaction(function () use ($id) {
                $order = Order::whereKey($id)->lockForUpdate()->first();
                if ($order === null || $order->status !== OrderStatus::Paid) {
                    return 0;
                }

                $this->machine->transition($order, OrderStatus::Completed, ChangeSource::System);

                return 1;
            });
        }

        return $completed;
    }
}
