<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Mail\LatePaymentMail;
use App\Mail\RefundCompletedMail;
use App\Models\Order;
use App\Models\Refund;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/**
 * Cały proces zakupu bez frontendu: zamówienie → symulowana strona płatności → bilet/zwrot.
 * Tryb zwrotów „auto”: powiadomienie o zwrocie wraca z kolejki (sync) bez udziału testu.
 */
class FakeGatewayFlowTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.przelewy24.fake_refund' => 'auto']);   // bramka tworzona jest leniwie, więc zmiana działa przed pierwszym użyciem
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Mail::fake();
    }

    private function placeOrder(): array
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $response = $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 2)])->assertCreated();

        return [$user, $response->json('data.order.id'), $response->json('data.paymentUrl')];
    }

    public function test_pay_on_the_simulated_page_then_cancel_and_get_automatic_refund(): void
    {
        [$user, $orderId, $paymentUrl] = $this->placeOrder();

        $this->get($paymentUrl)->assertOk()->assertSee(Order::findOrFail($orderId)->order_number)->assertSee('50.00 PLN')->assertSee('Zapłać');
        $this->post($paymentUrl, ['action' => 'pay'])
            ->assertRedirect(config('services.frontend_url')."/orders/{$orderId}/payment-result");

        $this->getJson("/api/orders/{$orderId}")->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.actions.0.code', 'cancel');

        $this->postJson("/api/orders/{$orderId}/cancel")->assertOk();

        // zlecenie zwrotu → fake bramka przyjmuje → powiadomienie z kolejki → zwrot zrealizowany
        $this->getJson("/api/orders/{$orderId}")->assertJsonPath('data.status', 'refund_completed')->assertJsonPath('data.refundStatus', 'completed');
        $this->assertSame(RefundStatus::Completed, Refund::firstOrFail()->status);
        Mail::assertQueued(RefundCompletedMail::class, fn ($m) => $m->hasTo($user->email));
    }

    public function test_giving_up_on_the_payment_page_leaves_the_order_pending(): void
    {
        [, $orderId, $paymentUrl] = $this->placeOrder();

        $this->post($paymentUrl, ['action' => 'cancel'])->assertRedirect();

        $this->getJson("/api/orders/{$orderId}")->assertJsonPath('data.status', 'pending_payment')
            ->assertJsonPath('data.actions.0.code', 'retry_payment');
    }

    public function test_paying_after_the_15_minute_window_is_refunded_automatically(): void
    {
        [$user, $orderId, $paymentUrl] = $this->placeOrder();
        $this->travel(16)->minutes();   // po terminie płatności, ale przed wygaśnięciem (17 min)

        $this->post($paymentUrl, ['action' => 'pay'])->assertRedirect();

        $order = Order::findOrFail($orderId);
        $this->assertSame(OrderStatus::RefundCompleted, $order->status);   // Spóźniona wpłata → zwrot → zrealizowany
        $this->assertSame(RefundReason::LatePayment, Refund::firstOrFail()->reason);
        Mail::assertQueued(LatePaymentMail::class, fn ($m) => $m->hasTo($user->email));
        Mail::assertQueued(RefundCompletedMail::class, 1);
    }

    public function test_paying_twice_on_the_page_does_not_charge_again(): void
    {
        [, $orderId, $paymentUrl] = $this->placeOrder();

        $this->post($paymentUrl, ['action' => 'pay'])->assertRedirect();
        $this->post($paymentUrl, ['action' => 'pay'])->assertRedirect();

        $this->assertSame(OrderStatus::Paid, Order::findOrFail($orderId)->status);
        $this->assertSame(0, Refund::count());
    }

    public function test_unknown_session_returns_404(): void
    {
        $this->get('/api/dev/p24/pay/nie-ma')->assertNotFound();
    }
}
