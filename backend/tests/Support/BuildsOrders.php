<?php

namespace Tests\Support;

use App\Contracts\PaymentGateway;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Integrations\Fake\FakePrzelewy24Gateway;
use App\Models\Hall;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Screening;
use App\Models\Seat;
use App\Models\User;
use App\Services\Ticket\TicketService;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/** Budowanie zamówień w dowolnym stanie (zapis surowy, z pominięciem logiki biznesowej) i podpisanych powiadomień P24. */
trait BuildsOrders
{
    protected function actingAsClient(?User $user = null): User
    {
        $user ??= User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    protected function actingAsAdmin(): User
    {
        return $this->actingAsClient(User::factory()->admin()->create());
    }

    protected function screeningWithSeats(int $rows = 2, int $perRow = 5, ?CarbonImmutable $start = null): Screening
    {
        $hall = Hall::factory()->withSeats($rows, $perRow)->create();

        return Screening::factory()->for($hall)->startingAt($start ?? CarbonImmutable::now()->addDays(2))->create();
    }

    /** @return list<int> */
    protected function seatIds(Screening $screening, int $count = 2, int $offset = 0): array
    {
        return Seat::where('hall_id', $screening->hall_id)->orderBy('id')->pluck('id')->slice($offset, $count)->values()->all();
    }

    /**
     * @param  list<int>  $seatIds
     */
    protected function makeOrder(OrderStatus $status, User $user, Screening $screening, array $seatIds, ?CarbonImmutable $createdAt = null): Order
    {
        $createdAt ??= CarbonImmutable::now();
        $order = Order::create([
            'order_number' => 'T-'.strtoupper(bin2hex(random_bytes(5))),
            'user_id' => $user->id,
            'screening_id' => $screening->id,
            'status' => $status,
            'created_at' => $createdAt,
            'expires_at' => $createdAt->addMinutes(Order::EXPIRY_MINUTES),
        ]);

        $reserved = in_array($status, [OrderStatus::PendingPayment, OrderStatus::Paid, OrderStatus::Completed], true);
        foreach ($seatIds as $seatId) {
            Reservation::create([
                'order_id' => $order->id, 'screening_id' => $screening->id, 'seat_id' => $seatId,
                'unit_price_pln' => '25.00',
                'status' => $reserved ? ReservationStatus::Reserved : ReservationStatus::Cancelled,
            ]);
        }

        $paymentStatus = match ($status) {
            OrderStatus::PendingPayment => PaymentStatus::Started,
            OrderStatus::Expired, OrderStatus::CancelledBeforePayment => PaymentStatus::Abandoned,
            default => PaymentStatus::Approved,
        };
        Payment::create([
            'order_id' => $order->id,
            'p24_session_id' => 'sess-'.bin2hex(random_bytes(6)),
            'p24_order_id' => $paymentStatus === PaymentStatus::Approved ? random_int(100000000, 900000000) : null,
            'amount_pln' => number_format(25 * count($seatIds), 2, '.', ''),
            'status' => $paymentStatus,
            'created_at' => $createdAt,
            'approved_at' => $paymentStatus === PaymentStatus::Approved ? $createdAt->addMinutes(5) : null,
            'notification_count' => $paymentStatus === PaymentStatus::Approved ? 1 : 0,
        ]);

        return $order;
    }

    /**
     * Opłacone zamówienie z wystawionymi biletami (przez prawdziwy TicketService).
     *
     * @param  list<int>  $seatIds
     */
    protected function paidOrderWithTickets(User $user, Screening $screening, array $seatIds): Order
    {
        $order = $this->makeOrder(OrderStatus::Paid, $user, $screening, $seatIds);
        app(TicketService::class)->issueTickets($order->id);

        return $order;
    }

    protected function paymentOf(Order $order): Payment
    {
        return Payment::where('order_id', $order->id)->orderBy('id')->firstOrFail();
    }

    protected function gateway(): FakePrzelewy24Gateway
    {
        $gateway = app(PaymentGateway::class);
        assert($gateway instanceof FakePrzelewy24Gateway);

        return $gateway;
    }

    /**
     * Podpisane powiadomienie o wpłacie wysłane jako webhook P24.
     *
     * @param  array<string, mixed>  $override
     */
    protected function notifyPayment(Payment $payment, CarbonImmutable $approvedAt, string $status = 'success', array $override = [], string $ip = '127.0.0.1', ?int $amount = null): TestResponse
    {
        $payload = $this->gateway()->buildPaymentNotification(
            $payment->p24_session_id, 123456789, $amount ?? $payment->amountInGrosze(), $approvedAt, $status,
        );

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/payments/p24/notification', array_merge($payload, $override));
    }
}
