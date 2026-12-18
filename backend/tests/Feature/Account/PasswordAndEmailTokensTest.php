<?php

namespace Tests\Feature\Account;

use App\Mail\ResetPasswordMail;
use App\Mail\VerifyEmailMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** PSPEC 1.0 RESET HASŁA, NOWE HASŁO, POTWIERDZENIE E-MAILA; FR-AUTH-12, FR-AUTH-15. */
class PasswordAndEmailTokensTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_gives_same_answer_for_known_and_unknown_email(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $known = $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk()->json();
        $unknown = $this->postJson('/api/auth/forgot-password', ['email' => 'nikt@example.com'])->assertOk()->json();

        $this->assertSame($known, $unknown);
        Mail::assertQueued(ResetPasswordMail::class, 1);
    }

    public function test_inactive_account_does_not_get_reset_link(): void
    {
        Mail::fake();
        $user = User::factory()->inactive()->create();

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();

        Mail::assertNothingQueued();
    }

    public function test_reset_sets_new_password_revokes_sessions_and_token_is_single_use(): void
    {
        $user = User::factory()->create();
        $session = $user->createToken('api')->plainTextToken;
        $token = $this->requestResetToken($user);

        $this->postJson('/api/auth/reset-password', ['token' => $token, 'password' => 'NoweHaslo99', 'passwordConfirmation' => 'NoweHaslo99'])
            ->assertOk();

        $this->assertTrue(Hash::check('NoweHaslo99', $user->fresh()->password_hash));
        $this->assertSame(0, $user->tokens()->count());
        $this->withToken($session)->getJson('/api/me')->assertUnauthorized();

        $this->postJson('/api/auth/reset-password', ['token' => $token, 'password' => 'Kolejne999', 'passwordConfirmation' => 'Kolejne999'])
            ->assertUnprocessable()->assertJsonValidationErrors(['token']);
    }

    public function test_reset_validates_password_and_confirmation(): void
    {
        $token = $this->requestResetToken(User::factory()->create());

        $this->postJson('/api/auth/reset-password', ['token' => $token, 'password' => 'krotkie', 'passwordConfirmation' => 'inne'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password', 'passwordConfirmation']);
    }

    public function test_reset_token_expires(): void
    {
        $token = $this->requestResetToken(User::factory()->create());
        $this->travel(61)->minutes();

        $this->postJson('/api/auth/reset-password', ['token' => $token, 'password' => 'NoweHaslo99', 'passwordConfirmation' => 'NoweHaslo99'])
            ->assertUnprocessable();
    }

    public function test_email_verification_is_single_use(): void
    {
        Mail::fake();
        $this->postJson('/api/auth/register', [
            'firstName' => 'Ala', 'lastName' => 'Nowak', 'email' => 'ala@example.com',
            'password' => 'tajnehaslo1', 'passwordConfirmation' => 'tajnehaslo1', 'acceptTerms' => true,
        ])->assertCreated();
        $token = $this->tokenFromUrl(Mail::queued(VerifyEmailMail::class)->first()->url);

        $this->postJson('/api/auth/verify-email', ['token' => $token])->assertOk()->assertJsonPath('data.emailVerified', true);
        $this->assertNotNull(User::firstOrFail()->email_verified_at);

        $this->postJson('/api/auth/verify-email', ['token' => $token])->assertUnprocessable();
        $this->postJson('/api/auth/verify-email', ['token' => 'nieznany'])->assertUnprocessable();
    }

    private function requestResetToken(User $user): string
    {
        Mail::fake();
        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();

        return $this->tokenFromUrl(Mail::queued(ResetPasswordMail::class)->first()->url);
    }

    private function tokenFromUrl(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['token'];
    }
}
