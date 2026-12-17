<?php

namespace App\Services\Reservation;

use App\Domain\Orders\OrderRules;
use App\Domain\Orders\OrderStateMachine;
use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\PoolStatus;
use App\Enums\RefundReason;
use App\Enums\ReservationStatus;
use App\Enums\TicketStatus;
use App\Events\PurchaseStarted;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PricingZone;
use App\Models\Reservation;
use App\Models\Screening;
use App\Models\Seat;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Catalog\HallService;
use App\Services\Payment\PaymentService;
use App\Services\Payment\RefundService;
use App\Support\CinemaClock;
use App\Support\Database;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Proces 4.0 – rezerwacja i zamówienia: 4.1 weryfikacja wyboru miejsc, 4.2 utworzenie zamówienia i rezerwacji,
 * 4.3 anulowanie, 4.4 udostępnienie zamówień i ponowienie płatności (PSPEC 4.1–4.4; FR-RES-01…13).
 */
class ReservationService
{
    public const SEATS_TAKEN = 'Jedno lub więcej wybranych miejsc jest już zajętych!';      // FR-RES-04

    public const ORDER_FAILED = 'Wystąpił błąd podczas składania rezerwacji';               // FR-RES-08

    public const SCREENING_UNAVAILABLE = 'Rezerwacja na ten seans jest niemożliwa.';        // FR-RES-11

    public const SEATS_UNAVAILABLE = 'Wybrano miejsca niedostępne w sprzedaży online dla tego seansu.';   // FR-RES-02, FR-SEAT-03

    public const ORDER_NOT_FOUND = 'Zamówienie nie zostało znalezione.';

    public function __construct(
        private readonly PaymentService $payments,
        private readonly RefundService $refunds,
        private readonly OrderStateMachine $machine,
    ) {}

    /**
     * 4.1 → 4.2 → 5.1: weryfikacja, zapis zamówienia z rezerwacjami i płatnością w jednej transakcji,
     * a po jej zatwierdzeniu rejestracja w Przelewy24 (FR-RES-09).
     *
     * @param  list<int>  $seatIds
     */
    public function placeOrder(User $user, int $screeningId, array $seatIds): OrderPlacement
    {
        $selection = $this->verifySelection($screeningId, $seatIds);
        [$order, $payment] = $this->persistOrder($user, $selection);

        PurchaseStarted::dispatch($order);   // zdarzenie_zakupu (F22)

        $registration = $this->payments->register($payment, $order, $user->email);

        return new OrderPlacement($this->loadForResource($order), $registration['paymentUrl'], $registration['paymentError']);
    }

    /**
     * 4.1 WERYFIKACJA WYBORU MIEJSC – tablica decyzyjna 4.1 (reguły R1–R6). Kontrola wstępna;
     * ostateczną gwarancją braku podwójnej sprzedaży jest unikalny indeks częściowy w 4.2.
     *
     * @param  list<int>  $seatIds
     */
    public function verifySelection(int $screeningId, array $seatIds): VerifiedSelection
    {
        // R1 (A1): seans nie istnieje → 404
        $screening = Screening::find($screeningId)
            ?? throw ApiException::notFound(HallService::SCREENING_NOT_FOUND);

        // R2 (A2): seans niezaplanowany lub rozpoczęty → 422
        if (! HallService::isBookable($screening)) {
            throw ApiException::unprocessable(self::SCREENING_UNAVAILABLE, ['screeningId' => [self::SCREENING_UNAVAILABLE]]);
        }

        // R3 (A3): od 1 do 10 różnych miejsc (FR-RES-02, FR-RES-03)
        if (count($seatIds) < 1 || count($seatIds) > Order::MAX_SEATS) {
            $message = 'Wybierz od 1 do '.Order::MAX_SEATS.' miejsc.';
            throw ApiException::unprocessable($message, ['seatIds' => [$message]]);
        }
        $unique = array_values(array_unique($seatIds));
        if (count($unique) !== count($seatIds)) {
            $message = 'To samo miejsce nie może wystąpić w zamówieniu więcej niż raz.';
            throw ApiException::unprocessable($message, ['seatIds' => [$message]]);
        }

        // R4 (A3): miejsca z sali seansu i z puli Online (FR-RES-02, FR-SEAT-03)
        $seats = Seat::whereIn('id', $unique)->get();
        $invalid = $seats->count() !== count($unique)
            || $seats->contains(fn (Seat $s) => $s->hall_id !== $screening->hall_id || $s->pool_status !== PoolStatus::Online);
        if ($invalid) {
            throw ApiException::unprocessable(self::SEATS_UNAVAILABLE, ['seatIds' => [self::SEATS_UNAVAILABLE]]);
        }

        // R5 (A4): rezerwacja Zarezerwowane na ten seans → 409 i odświeżenie planu (FR-RES-04)
        $taken = Reservation::where('screening_id', $screening->id)
            ->where('status', ReservationStatus::Reserved)
            ->whereIn('seat_id', $unique)
            ->exists();
        if ($taken) {
            throw ApiException::conflict(self::SEATS_TAKEN);
        }

        // R6 (A5): cena strefy z chwili zakupu (FR-RES-05)
        $zonePrices = PricingZone::query()->pluck('current_price_pln', 'zone_code');
        $prices = $seats->mapWithKeys(fn (Seat $s) => [$s->id => (string) $zonePrices[$s->zone_code->value]])->all();

        return new VerifiedSelection($screening, $seats, $prices);
    }

    /**
     * 4.2 UTWORZENIE ZAMÓWIENIA I REZERWACJI – wszystko albo nic (FR-RES-08): zamówienie, wpis historii,
     * rezerwacje i płatność (5.1 część A, Z1). Konflikt z unikalnym indeksem częściowym → 409 (NFR-NIE-01/02).
     *
     * @return array{0: Order, 1: Payment}
     */
    public function persistOrder(User $user, VerifiedSelection $selection): array
    {
        try {
            return DB::transaction(function () use ($user, $selection) {
                // Seans nie może zostać odwołany ani rozpocząć się w trakcie zapisu (blokada współdzielona).
                $screening = Screening::whereKey($selection->screening->id)->sharedLock()->firstOrFail();
                if (! HallService::isBookable($screening)) {
                    throw ApiException::unprocessable(self::SCREENING_UNAVAILABLE, ['screeningId' => [self::SCREENING_UNAVAILABLE]]);
                }

                // Miejsca blokujemy współdzielnie i sprawdzamy ponownie: administrator mógł w międzyczasie zmienić pulę,
                // strefę lub salę seansu (FR-ADM-01, FR-ADM-04). Jego zmiana blokuje te same wiersze do zapisu, więc kolejność jest rozstrzygnięta.
                $seats = Seat::whereIn('id', $selection->seats->pluck('id'))->sharedLock()->get();
                if ($seats->count() !== $selection->seats->count()
                    || $seats->contains(fn (Seat $s) => $s->hall_id !== $screening->hall_id || $s->pool_status !== PoolStatus::Online)) {
                    throw ApiException::unprocessable(self::SEATS_UNAVAILABLE, ['seatIds' => [self::SEATS_UNAVAILABLE]]);
                }
                $zonePrices = PricingZone::query()->pluck('current_price_pln', 'zone_code');

                $now = CarbonImmutable::now();
                $order = Order::create([
                    'order_number' => $this->newOrderNumber($now),
                    'user_id' => $user->id,
                    'screening_id' => $screening->id,
                    'status' => OrderStatus::initial(),
                    'created_at' => $now,
                    'expires_at' => $now->addMinutes(Order::EXPIRY_MINUTES),   // FR-RES-06: 15 min + 2 min bufora
                ]);
                $this->machine->recordCreation($order, ChangeSource::Client);

                Reservation::insert($seats->map(fn (Seat $seat) => [
                    'order_id' => $order->id,
                    'screening_id' => $screening->id,
                    'seat_id' => $seat->id,
                    'unit_price_pln' => (string) $zonePrices[$seat->zone_code->value],   // cena strefy z chwili zakupu (FR-RES-05)
                    'status' => ReservationStatus::Reserved->value,
                ])->all());

                return [$order, $this->payments->createPayment($order)];
            });
        } catch (ApiException $e) {
            throw $e;
        } catch (Throwable $e) {
            if (Database::isUniqueViolation($e, 'reservations_active_seat_unique')) {
                throw ApiException::conflict(self::SEATS_TAKEN);
            }
            report($e);
            throw new ApiException(500, self::ORDER_FAILED);
        }
    }

    /**
     * 4.3 ANULOWANIE ZAMÓWIENIA – tablica decyzyjna 4.3 (R1–R5): cudze → 403; Oczekujące → Anulowane przed płatnością;
     * Opłacone ≥ 60 min przed seansem bez wykorzystanych biletów → Anulowane (Zwrot zlecony); pozostałe → 409.
     */
    public function cancelOrder(User $user, int $orderId): Order
    {
        $this->findOwnedOrder($user, $orderId);

        DB::transaction(function () use ($orderId) {
            $order = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
            $order->load('screening');

            if ($order->status === OrderStatus::PendingPayment) {                           // R2: A2
                $this->refunds->cancelBeforePayment($order, ChangeSource::Client);

                return;
            }

            $hasUsedTicket = Ticket::whereHas('reservation', fn ($q) => $q->where('order_id', $order->id))
                ->where('status', TicketStatus::Used)
                ->exists();

            if ($order->status === OrderStatus::Paid
                && OrderRules::canCancelPaid($order->screening, CarbonImmutable::now(), $hasUsedTicket)) {   // R3: A3
                $this->refunds->cancelPaid($order, ChangeSource::Client, RefundReason::ClientCancellation);

                return;
            }

            throw ApiException::conflict('Anulowanie tego zamówienia jest niedozwolone.');  // R4, R5: A4
        });

        return Order::findOrFail($orderId);
    }

    /**
     * 4.4 LISTA: własne zamówienia malejąco wg created_at z akcjami (FR-RES-12, NFR-BEZ-07).
     *
     * @return Collection<int, Order>
     */
    public function listOrders(User $user): Collection
    {
        return Order::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with(self::RESOURCE_RELATIONS)
            ->get();
    }

    /** Zamówienie zalogowanego klienta: nieistniejące → 404, cudze → 403 (NFR-BEZ-07). */
    public function findOwnedOrder(User $user, int $orderId): Order
    {
        $order = Order::find($orderId) ?? throw ApiException::notFound(self::ORDER_NOT_FOUND);
        if ($order->user_id !== $user->id) {
            throw ApiException::forbidden();
        }

        return $order;
    }

    /** Zamówienie z relacjami potrzebnymi do prezentacji (bez N+1). */
    public function showOrder(User $user, int $orderId): Order
    {
        return $this->loadForResource($this->findOwnedOrder($user, $orderId));
    }

    /**
     * 4.4 PONOWIENIE PŁATNOŚCI: 403 dla cudzego; 409, gdy status ≠ Oczekujące lub minęło 15 min (FR-PAY-04);
     * inaczej 5.1 część A i B.
     */
    public function retryPayment(User $user, int $orderId): OrderPlacement
    {
        $this->findOwnedOrder($user, $orderId);

        [$order, $payment] = DB::transaction(function () use ($orderId) {
            $order = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
            if (! OrderRules::canRetryPayment($order, CarbonImmutable::now())) {
                throw ApiException::conflict('Nie można ponowić płatności: upłynęło 15 minut od utworzenia zamówienia albo zamówienie ma inny status.');
            }

            return [$order, $this->payments->createPayment($order)];
        });

        $registration = $this->payments->register($payment, $order, $user->email);

        return new OrderPlacement($this->loadForResource($order), $registration['paymentUrl'], $registration['paymentError']);
    }

    /** Relacje wymagane przez OrderResource i OrderRules (bez N+1, NFR-WYD-06). */
    public const RESOURCE_RELATIONS = ['screening.movie', 'screening.hall', 'reservations.seat', 'payments.refund', 'tickets'];

    public function loadForResource(Order $order): Order
    {
        return $order->load(self::RESOURCE_RELATIONS);
    }

    private function newOrderNumber(CarbonImmutable $now): string
    {
        return 'CP-'.$now->setTimezone(CinemaClock::timezone())->format('ymd').'-'.Str::upper(Str::random(6));
    }
}
