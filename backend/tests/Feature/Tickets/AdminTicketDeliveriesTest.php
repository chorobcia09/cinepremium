<?php

namespace Tests\Feature\Tickets;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\TicketDelivery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 6.0 STATUS WYSYŁEK (tylko Administrator); FR-ADM-05. */
class AdminTicketDeliveriesTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Bus::fake();   // wysyłki zostają w stanie „Oczekująca”, statusy ustawiamy ręcznie
    }

    private function orderWithDelivery(DeliveryStatus $status, int $attempts, ?string $error = null, int $offset = 0): Order
    {
        $screening = $this->screeningWithSeats(3, 5);
        $order = $this->paidOrderWithTickets(User::factory()->create(), $screening, $this->seatIds($screening, 1, $offset));
        TicketDelivery::where('order_id', $order->id)->update([
            'status' => $status->value, 'attempt_count' => $attempts, 'error_code' => $error,
            'sent_at' => $status === DeliveryStatus::Sent ? CarbonImmutable::now() : null,
        ]);

        return $order;
    }

    public function test_admin_sees_deliveries_per_order_newest_first(): void
    {
        $sent = $this->orderWithDelivery(DeliveryStatus::Sent, 1);
        $failed = $this->orderWithDelivery(DeliveryStatus::Error, 4, 'TransportException');
        TicketDelivery::create(['order_id' => $failed->id, 'status' => DeliveryStatus::Pending, 'attempt_count' => 0]);   // ponowna wysyłka
        $screening = $this->screeningWithSeats();
        $noTickets = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $this->actingAsClient(User::factory()->admin()->create());

        $response = $this->getJson('/api/admin/ticket-deliveries')->assertOk();

        $this->assertSame([$failed->id, $sent->id], array_column($response->json('data'), 'orderId'));   // tylko zamówienia z biletami
        $response->assertJsonPath('data.0.orderNumber', $failed->order_number)
            ->assertJsonCount(2, 'data.0.deliveries')
            ->assertJsonPath('data.0.deliveries.0.status', 'error')
            ->assertJsonPath('data.0.deliveries.0.statusLabel', 'Błąd')
            ->assertJsonPath('data.0.deliveries.0.attemptCount', 4)
            ->assertJsonPath('data.0.deliveries.0.errorCode', 'TransportException')
            ->assertJsonPath('data.0.deliveries.1.status', 'pending')
            ->assertJsonPath('data.1.deliveries.0.status', 'sent')
            ->assertJsonPath('data.1.deliveries.0.sentAt', '2027-03-10T12:00:00Z')
            ->assertJsonStructure(['data' => [['orderId', 'orderNumber', 'deliveries' => [['id', 'status', 'statusLabel', 'attemptCount', 'nextAttemptAt', 'sentAt', 'errorCode']]]], 'meta', 'links']);
        $this->assertStringNotContainsString('@', $response->getContent());   // bez adresów e-mail (NFR-DAN-01)
        $this->assertNotContains($noTickets->id, array_column($response->json('data'), 'orderId'));
    }

    public function test_filter_by_delivery_status_and_validation(): void
    {
        $this->orderWithDelivery(DeliveryStatus::Sent, 1, null, 0);
        $failed = $this->orderWithDelivery(DeliveryStatus::Error, 4, 'X', 1);
        $this->actingAsClient(User::factory()->admin()->create());

        $ids = array_column($this->getJson('/api/admin/ticket-deliveries?status=error')->assertOk()->json('data'), 'orderId');

        $this->assertSame([$failed->id], $ids);
        $this->getJson('/api/admin/ticket-deliveries?status=bogus')->assertUnprocessable()->assertJsonValidationErrors(['status']);
    }

    public function test_only_admin_can_see_deliveries_and_query_count_is_constant(): void
    {
        $this->actingAsClient();
        $this->getJson('/api/admin/ticket-deliveries')->assertForbidden();
        $this->actingAsClient(User::factory()->entryStaff()->create());
        $this->getJson('/api/admin/ticket-deliveries')->assertForbidden();

        $this->actingAsClient(User::factory()->admin()->create());
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/admin/ticket-deliveries')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->orderWithDelivery(DeliveryStatus::Sent, 1, null, 0);
        $one = $count();
        $this->orderWithDelivery(DeliveryStatus::Sent, 1, null, 1);
        $this->orderWithDelivery(DeliveryStatus::Error, 4, 'X', 2);

        $this->assertSame($one, $count());
    }
}
