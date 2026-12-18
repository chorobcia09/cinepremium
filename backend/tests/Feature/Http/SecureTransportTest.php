<?php

namespace Tests\Feature\Http;

use Illuminate\Http\Middleware\TrustProxies;
use Tests\TestCase;

/** NFR-BEZ-08: HTTPS i HSTS, gdy włączone (produkcja). */
class SecureTransportTest extends TestCase
{
    public function test_disabled_by_default_outside_production(): void
    {
        $this->getJson('/api/home')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_enabled_adds_hsts_over_https_and_rejects_plain_http(): void
    {
        config(['app.force_https' => true]);

        $this->getJson('https://localhost/api/home')->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->get('http://localhost/api/home')->assertStatus(301)->assertRedirect('https://localhost/api/home');
        $this->postJson('http://localhost/api/auth/login', [])->assertStatus(400)->assertJsonPath('message', 'Wymagane połączenie HTTPS.');
    }

    public function test_trusts_forwarded_proto_from_the_load_balancer(): void
    {
        config(['app.force_https' => true]);
        TrustProxies::at('*');

        // Render/LB kończy TLS i przekazuje żądanie po HTTP z nagłówkiem X-Forwarded-Proto
        $this->withHeader('X-Forwarded-Proto', 'https')->getJson('http://localhost/api/home')->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->get('http://localhost/up')->assertOk();   // health check bez przekierowania
    }
}
