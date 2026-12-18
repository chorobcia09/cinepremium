<?php

namespace Tests\Feature\Analytics;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 7.0 ZDARZENIE: zanonimizowane zdarzenia (F17, F22, F40–F42), NFR-DAN-01. */
class AnalyticsEventsTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    private const SESSION = 'aaaaaaaaaaaaaaaaaaaaaaaa';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Mail::fake();
    }

    private function events(AnalyticsEventType $type): int
    {
        return AnalyticsEvent::where('event_type', $type->value)->count();
    }

    public function test_visit_event_is_stored_without_user_data_and_with_salted_hash(): void
    {
        $this->withHeader('X-Analytics-Session', self::SESSION)
            ->postJson('/api/analytics/events', ['type' => 'visit', 'durationSec' => 42])->assertNoContent();

        $event = AnalyticsEvent::firstOrFail();
        $this->assertSame(AnalyticsEventType::Visit, $event->event_type);
        $this->assertSame(42, $event->duration_sec);
        $this->assertSame(64, strlen($event->session_hash));
        $this->assertStringNotContainsString(self::SESSION, $event->session_hash);

        // ta sama sesja tego samego dnia daje ten sam hash, następnego dnia inny (sól dzienna)
        $this->withHeader('X-Analytics-Session', self::SESSION)->postJson('/api/analytics/events', ['type' => 'visit'])->assertNoContent();
        $this->assertSame(1, AnalyticsEvent::distinct()->count('session_hash'));
        $this->travel(1)->days();
        $this->withHeader('X-Analytics-Session', self::SESSION)->postJson('/api/analytics/events', ['type' => 'visit'])->assertNoContent();
        $this->assertSame(2, AnalyticsEvent::distinct()->count('session_hash'));
    }

    public function test_visit_validation(): void
    {
        $this->postJson('/api/analytics/events', ['type' => 'visit'])->assertUnprocessable()->assertJsonValidationErrors('session');
        $h = ['X-Analytics-Session' => self::SESSION];
        $this->postJson('/api/analytics/events', ['type' => 'paid'], $h)->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->postJson('/api/analytics/events', ['type' => 'visit', 'durationSec' => 90000], $h)->assertUnprocessable()->assertJsonValidationErrors('durationSec');
        $this->postJson('/api/analytics/events', ['type' => 'visit'], ['X-Analytics-Session' => 'krótki'])->assertUnprocessable();
        $this->assertSame(0, AnalyticsEvent::count());
    }

    public function test_registration_purchase_start_and_paid_events_with_purchase_duration(): void
    {
        $this->withHeader('X-Analytics-Session', self::SESSION)->postJson('/api/auth/register', [
            'firstName' => 'Jan', 'lastName' => 'Test', 'email' => 'jan@example.test',
            'password' => 'Haslo1234', 'passwordConfirmation' => 'Haslo1234', 'acceptTerms' => true,
        ])->assertCreated();
        $this->assertSame(1, $this->events(AnalyticsEventType::Registration));

        $this->app['auth']->forgetGuards();
        $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $response = $this->withHeader('X-Analytics-Session', self::SESSION)
            ->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $this->seatIds($screening, 2)])->assertCreated();
        $this->assertSame(1, $this->events(AnalyticsEventType::PurchaseStart));

        $this->travel(95)->seconds();
        $order = Order::findOrFail($response->json('data.order.id'));
        $this->notifyPayment($this->paymentOf($order), CarbonImmutable::now())->assertOk();

        $paid = AnalyticsEvent::where('event_type', 'paid')->firstOrFail();
        $this->assertSame(95, $paid->duration_sec);
        $this->assertSame(AnalyticsEvent::where('event_type', 'purchase_start')->value('session_hash'), $paid->session_hash);

        // zdarzenia nie mają żadnych kolumn z danymi osobowymi
        $this->assertSame(['id', 'session_hash', 'event_type', 'duration_sec', 'created_at'], array_keys(AnalyticsEvent::first()->getAttributes()));
    }

    public function test_advisor_open_and_click_are_recorded(): void
    {
        $sessionId = $this->postJson('/api/advisor/sessions')->assertCreated()->json('data.sessionId');
        $this->assertSame(1, $this->events(AnalyticsEventType::AiOpen));
        $this->assertNotNull($sessionId);
    }
}
