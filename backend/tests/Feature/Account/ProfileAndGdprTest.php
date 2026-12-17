<?php

namespace Tests\Feature\Account;

use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Models\Hall;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Reservation;
use App\Models\Screening;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** PSPEC 1.0 EDYCJA KONTA, EKSPORT, USUNIĘCIE KONTA, anonimizacja; FR-AUTH-11/13/14, Z11. */
class ProfileAndGdprTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_view_and_edit_name(): void
    {
        Sanctum::actingAs($user = User::factory()->create());

        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.email', $user->email);
        $this->patchJson('/api/me', ['firstName' => 'Janusz', 'lastName' => 'Nowak'])->assertOk()
            ->assertJsonPath('data.firstName', 'Janusz');
        $this->patchJson('/api/me', ['firstName' => '', 'lastName' => str_repeat('x', 256)])
            ->assertUnprocessable()->assertJsonValidationErrors(['firstName', 'lastName']);
    }

    public function test_staff_can_read_account_but_gdpr_endpoints_are_client_only(): void
    {
        Sanctum::actingAs(User::factory()->entryStaff()->create());

        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.role', 'entry_staff');
        $this->patchJson('/api/me', ['firstName' => 'A', 'lastName' => 'B'])->assertForbidden();
        $this->getJson('/api/me/export?format=json')->assertForbidden();
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_json_export_contains_personal_data_and_order_history(): void
    {
        $user = User::factory()->create(['first_name' => 'Ewa']);
        $order = $this->orderFor($user);
        Sanctum::actingAs($user);

        $response = $this->get('/api/me/export?format=json')->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Content-Disposition');
        $data = json_decode($response->getContent(), true);

        $this->assertSame('Ewa', $data['user']['firstName']);
        $this->assertSame($order->order_number, $data['orders'][0]['orderNumber']);
        $this->assertSame('35.00', $data['orders'][0]['amountPln']);
        $this->assertCount(1, $data['orders'][0]['seats']);
    }

    public function test_pdf_export_returns_pdf_document(): void
    {
        $user = User::factory()->create();
        $this->orderFor($user);
        Sanctum::actingAs($user);

        $content = $this->get('/api/me/export?format=pdf')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->getContent();

        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertStringContainsString('Kopia danych osobowych', $content);
    }

    public function test_export_format_is_validated(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/me/export?format=xml')->assertUnprocessable()->assertJsonValidationErrors(['format']);
    }

    public function test_account_deletion_requires_password(): void
    {
        Sanctum::actingAs($user = User::factory()->create());

        $this->deleteJson('/api/me', ['password' => 'zle'])->assertUnauthorized();
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_account_deletion_deactivates_immediately_and_anonymizes_within_schedule(): void
    {
        $user = User::factory()->create(['email' => 'ewa@example.com']);
        $order = $this->orderFor($user);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->deleteJson('/api/me', ['password' => 'password123'])->assertOk();

        $user->refresh();
        $this->assertFalse($user->is_active);
        $this->assertSame(0, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/auth/login', ['email' => 'ewa@example.com', 'password' => 'password123'])->assertUnauthorized();

        $this->artisan('accounts:anonymize')->assertSuccessful();

        $user->refresh();
        $this->assertSame('Anonim', $user->first_name);
        $this->assertSame('Anonim', $user->last_name);
        $this->assertSame("anon-{$user->id}@anonim.invalid", $user->email);
        $this->assertNotNull($user->anonymized_at);
        // historia rozliczeniowa zachowana (Z11)
        $this->assertSame($user->id, $order->fresh()->user_id);
        $this->assertSame(1, $order->statusHistory()->count());
    }

    public function test_deactivated_staff_is_not_anonymized(): void
    {
        $staff = User::factory()->entryStaff()->inactive()->create(['first_name' => 'Bartek']);

        $this->artisan('accounts:anonymize')->assertSuccessful();

        $this->assertSame('Bartek', $staff->fresh()->first_name);
        $this->assertNull($staff->fresh()->anonymized_at);
    }

    private function orderFor(User $user): Order
    {
        $hall = Hall::factory()->withSeats(1, 1)->create();
        $screening = Screening::factory()->for($hall)->create();
        $order = Order::factory()->for($user)->for($screening)->create(['status' => OrderStatus::PendingPayment]);
        Reservation::create([
            'order_id' => $order->id, 'screening_id' => $screening->id, 'seat_id' => $hall->seats()->value('id'),
            'unit_price_pln' => '35.00', 'status' => ReservationStatus::Reserved,
        ]);
        OrderStatusHistory::create([
            'order_id' => $order->id, 'from_status' => null, 'to_status' => OrderStatus::PendingPayment,
            'changed_by' => ChangeSource::Client, 'changed_at' => now(),
        ]);

        return $order;
    }
}
