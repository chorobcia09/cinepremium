<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\Account\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 1.0 KONTO PERSONELU („utworzenie”, „dezaktywacja”); FR-ADM-06, NFR-BEZ-07. */
class StaffAdminTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->actingAsAdmin();
    }

    private function body(array $overrides = []): array
    {
        return array_merge(['firstName' => 'Bartek', 'lastName' => 'Bileter', 'email' => 'Bartek@Cinepremium.test', 'password' => 'Poczatkowe1', 'role' => 'entry_staff'], $overrides);
    }

    public function test_creates_entry_staff_and_admin_accounts_that_can_log_in(): void
    {
        $this->postJson('/api/admin/staff', $this->body())->assertCreated()
            ->assertJsonPath('data.email', 'bartek@cinepremium.test')
            ->assertJsonPath('data.role', 'entry_staff')
            ->assertJsonPath('data.roleLabel', 'Obsługa_wejścia')
            ->assertJsonPath('data.isActive', true);
        $this->postJson('/api/admin/staff', $this->body(['email' => 'ola@cinepremium.test', 'role' => 'admin']))->assertCreated()->assertJsonPath('data.role', 'admin');

        $staff = User::where('email', 'bartek@cinepremium.test')->firstOrFail();
        $this->assertSame(UserRole::EntryStaff, $staff->role);
        $this->assertNull($staff->gdpr_consent_at);                              // PSPEC 1.0: gdpr_consent_at = NULL
        $this->assertTrue(Hash::check('Poczatkowe1', $staff->password_hash));
        $this->assertStringStartsWith('$2y$', $staff->password_hash);            // bcrypt

        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/auth/login', ['email' => 'bartek@cinepremium.test', 'password' => 'Poczatkowe1'])
            ->assertOk()->assertJsonPath('data.user.role', 'entry_staff')->json('data.accessToken');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/entry/screenings')->assertOk();   // nowy bileter od razu korzysta ze skanera
    }

    public function test_validation_is_the_same_as_for_registration_and_clients_cannot_be_created_here(): void
    {
        User::factory()->create(['email' => 'zajety@example.com']);

        $this->postJson('/api/admin/staff', [])->assertUnprocessable()->assertJsonValidationErrors(['firstName', 'lastName', 'email', 'password', 'role']);
        $this->postJson('/api/admin/staff', $this->body(['email' => 'ZAJETY@example.com']))->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->postJson('/api/admin/staff', $this->body(['email' => 'zly']))->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->postJson('/api/admin/staff', $this->body(['password' => 'krotkie']))->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->postJson('/api/admin/staff', $this->body(['password' => str_repeat('a', 73)]))->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->postJson('/api/admin/staff', $this->body(['firstName' => str_repeat('x', 256)]))->assertUnprocessable()->assertJsonValidationErrors(['firstName']);
        foreach (['client', 'superadmin'] as $role) {
            $this->postJson('/api/admin/staff', $this->body(['role' => $role]))->assertUnprocessable()->assertJsonValidationErrors(['role']);
        }
        $this->assertSame(2, User::count());   // administrator z setUp i zajęty adres
    }

    public function test_lists_only_staff_with_filters(): void
    {
        $staff = User::factory()->entryStaff()->create(['last_name' => 'Anowski']);
        $inactive = User::factory()->entryStaff()->inactive()->create(['last_name' => 'Zawadzki']);
        User::factory()->count(2)->create();   // klienci nie są personelem

        $all = $this->getJson('/api/admin/staff')->assertOk();
        $this->assertSame(3, count($all->json('data')));                                    // administrator + 2 bileterów, bez klientów
        $this->assertNotContains('client', array_column($all->json('data'), 'role'));
        $ids = fn (string $q) => array_column($this->getJson("/api/admin/staff?{$q}")->json('data'), 'id');
        $this->assertSame([$staff->id, $inactive->id], $ids('role=entry_staff'));            // wg nazwiska
        $this->assertSame([$inactive->id], $ids('active=false'));
        $this->assertSame([$this->admin->id], $ids('role=admin&active=true'));
        $this->getJson('/api/admin/staff?role=client')->assertUnprocessable();
    }

    public function test_deactivation_revokes_tokens_and_blocks_login(): void
    {
        $staff = User::factory()->entryStaff()->create(['email' => 'byly@cinepremium.test']);
        $token = $staff->createToken('api')->plainTextToken;

        $this->postJson("/api/admin/staff/{$staff->id}/deactivate")->assertOk()->assertJsonPath('data.isActive', false);

        $this->assertFalse($staff->fresh()->is_active);
        $this->assertSame(0, $staff->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/auth/login', ['email' => 'byly@cinepremium.test', 'password' => 'password123'])->assertUnauthorized();

        $this->actingAsClient($this->admin);
        $this->postJson("/api/admin/staff/{$staff->id}/deactivate")->assertOk();   // ponowna dezaktywacja jest bezpieczna
        $this->assertSame('Anonim', User::factory()->entryStaff()->inactive()->create(['first_name' => 'Anonim'])->first_name);
        $this->assertSame($staff->first_name, $staff->fresh()->first_name);        // personel nie jest anonimizowany
    }

    public function test_deactivation_guards(): void
    {
        $client = User::factory()->create();
        $otherAdmin = User::factory()->admin()->create();

        $this->postJson("/api/admin/staff/{$this->admin->id}/deactivate")->assertStatus(409)->assertJsonPath('message', 'Nie możesz dezaktywować własnego konta.');
        $this->postJson("/api/admin/staff/{$client->id}/deactivate")->assertStatus(409)->assertJsonPath('message', 'To nie jest konto personelu.');
        $this->postJson('/api/admin/staff/999999/deactivate')->assertNotFound();
        $this->postJson("/api/admin/staff/{$otherAdmin->id}/deactivate")->assertOk();   // inny administrator można dezaktywować, bo zostaje własne konto
        $this->assertTrue($client->fresh()->is_active);
        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_the_last_active_administrator_cannot_be_deactivated(): void
    {
        // Wyścig dwóch administratorów dezaktywujących się nawzajem: drugi wykonawca jest już nieaktywny, a cel to jedyny aktywny administrator.
        $lastAdmin = $this->admin;
        $staleActor = User::factory()->admin()->inactive()->create();

        try {
            app(AccountService::class)->deactivateStaff($staleActor, $lastAdmin->id);
            $this->fail('Ostatni administrator nie może zostać dezaktywowany.');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->status);
            $this->assertSame('Nie można dezaktywować ostatniego aktywnego administratora.', $e->getMessage());
        }
        $this->assertTrue($lastAdmin->fresh()->is_active);
    }
}
