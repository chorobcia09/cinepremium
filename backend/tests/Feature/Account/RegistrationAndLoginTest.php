<?php

namespace Tests\Feature\Account;

use App\Enums\UserRole;
use App\Events\ClientRegistered;
use App\Mail\VerifyEmailMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** PSPEC 1.0 REJESTRACJA, LOGOWANIE, WYLOGOWANIE; FR-AUTH-01…10, NFR-BEZ-02/03/09. */
class RegistrationAndLoginTest extends TestCase
{
    use RefreshDatabase;

    private function validRegistration(array $overrides = []): array
    {
        return array_merge([
            'firstName' => 'Jan',
            'lastName' => 'Kowalski',
            'email' => 'Jan.Kowalski@Example.com',
            'password' => 'tajnehaslo1',
            'passwordConfirmation' => 'tajnehaslo1',
            'acceptTerms' => true,
        ], $overrides);
    }

    public function test_registration_creates_client_with_consent_and_logs_in(): void
    {
        Mail::fake();
        Event::fake([ClientRegistered::class]);

        $response = $this->postJson('/api/auth/register', $this->validRegistration())->assertCreated()
            ->assertJsonPath('data.tokenType', 'Bearer')
            ->assertJsonPath('data.user.email', 'jan.kowalski@example.com')
            ->assertJsonPath('data.user.role', 'client')
            ->assertJsonPath('data.user.emailVerified', false)
            ->assertJsonMissingPath('data.user.passwordHash');

        $user = User::firstOrFail();
        $this->assertSame(UserRole::Client, $user->role);
        $this->assertNotNull($user->gdpr_consent_at);
        $this->assertTrue(Hash::check('tajnehaslo1', $user->password_hash));
        $this->assertStringStartsWith('$2y$', $user->password_hash); // bcrypt (NFR-BEZ-02)
        Mail::assertQueued(VerifyEmailMail::class, fn ($m) => $m->hasTo('jan.kowalski@example.com'));
        Event::assertDispatched(ClientRegistered::class);

        // FR-AUTH-06: token działa od razu
        $this->withToken($response->json('data.accessToken'))->getJson('/api/me')->assertOk()->assertJsonPath('data.firstName', 'Jan');
    }

    public function test_registration_validation_errors_are_reported_per_field(): void
    {
        User::factory()->create(['email' => 'zajety@example.com']);

        $this->postJson('/api/auth/register', $this->validRegistration([
            'firstName' => '',
            'lastName' => str_repeat('x', 256),
            'email' => 'ZAJETY@example.com',
            'password' => 'krotkie',
            'passwordConfirmation' => 'inne',
            'acceptTerms' => false,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['firstName', 'lastName', 'email', 'password', 'passwordConfirmation', 'acceptTerms']);

        $this->assertSame(1, User::count());
    }

    public function test_invalid_email_format_is_rejected(): void
    {
        $this->postJson('/api/auth/register', $this->validRegistration(['email' => 'to-nie-email']))
            ->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_login_works_for_all_roles(): void
    {
        foreach ([User::factory()->create(), User::factory()->admin()->create(), User::factory()->entryStaff()->create()] as $user) {
            $this->postJson('/api/auth/login', ['email' => strtoupper($user->email), 'password' => 'password123'])
                ->assertOk()
                ->assertJsonPath('data.user.role', $user->role->value)
                ->assertJsonStructure(['data' => ['accessToken', 'tokenType', 'expiresAt', 'user']]);
        }
    }

    public function test_wrong_credentials_return_generic_message(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'zlehaslo'])
            ->assertUnauthorized()->assertExactJson(['message' => 'Niepoprawne dane logowania.']);
        $this->postJson('/api/auth/login', ['email' => 'nie.ma@example.com', 'password' => 'password123'])
            ->assertUnauthorized()->assertExactJson(['message' => 'Niepoprawne dane logowania.']);
    }

    public function test_inactive_account_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertUnauthorized()->assertJsonPath('message', 'Niepoprawne dane logowania.');
    }

    public function test_sixth_login_attempt_within_a_minute_is_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'x@example.com', 'password' => 'zle'])->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', ['email' => 'x@example.com', 'password' => 'zle'])->assertStatus(429);
    }

    public function test_logout_invalidates_token(): void
    {
        $user = User::factory()->create();
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password123'])->json('data.accessToken');

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk()->assertExactJson(['message' => 'Pomyślnie wylogowano']);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_token_expires_after_24_hours(): void
    {
        $user = User::factory()->create();
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password123'])->json('data.accessToken');

        $this->travel(23)->hours();
        $this->withToken($token)->getJson('/api/me')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->travel(2)->hours();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }
}
