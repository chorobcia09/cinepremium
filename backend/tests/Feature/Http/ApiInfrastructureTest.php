<?php

namespace Tests\Feature\Http;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Jednolity format błędów (NFR-NIE-07), 401/403 (NFR-BEZ-01/07), request-id (NFR-NIE-09). */
class ApiInfrastructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum', 'role:admin'])->get('/api/_test/admin', fn () => ['data' => 'ok']);
        Route::middleware('api')->post('/api/_test/validate', fn (Request $r) => $r->validate(['email' => 'required|email']));
    }

    public function test_unknown_endpoint_returns_json_404(): void
    {
        $this->get('/api/does-not-exist')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Nie znaleziono zasobu.']);
    }

    public function test_missing_token_returns_401_even_without_accept_header(): void
    {
        $this->get('/api/_test/admin')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Wymagane zalogowanie.']);
    }

    public function test_wrong_role_returns_403(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/_test/admin')->assertForbidden()->assertJsonStructure(['message']);
    }

    public function test_correct_role_passes(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/_test/admin')->assertOk();
    }

    public function test_validation_errors_are_reported_per_field_in_polish(): void
    {
        $this->postJson('/api/_test/validate', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Pole e-mail jest wymagane.');
    }

    public function test_request_id_header_is_returned(): void
    {
        $this->getJson('/api/does-not-exist')->assertHeader('X-Request-Id');
    }
}
