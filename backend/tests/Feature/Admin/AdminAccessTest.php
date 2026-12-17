<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** NFR-BEZ-01/07: konfiguracja sal, cen, filmów, seansów i kont personelu tylko dla Administratora. */
class AdminAccessTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function adminEndpoints(): array
    {
        $routes = [
            ['GET', '/api/admin/halls'], ['POST', '/api/admin/halls'], ['GET', '/api/admin/halls/1'], ['PUT', '/api/admin/halls/1'],
            ['PUT', '/api/admin/halls/1/seats'], ['PATCH', '/api/admin/halls/1/seats/1'],
            ['GET', '/api/admin/pricing-zones'], ['PUT', '/api/admin/pricing-zones/normal'],
            ['GET', '/api/admin/movies'], ['POST', '/api/admin/movies'], ['GET', '/api/admin/movies/1'], ['PUT', '/api/admin/movies/1'], ['DELETE', '/api/admin/movies/1'],
            ['GET', '/api/admin/screenings'], ['POST', '/api/admin/screenings'], ['GET', '/api/admin/screenings/1'], ['PUT', '/api/admin/screenings/1'], ['POST', '/api/admin/screenings/1/cancel'],
            ['GET', '/api/admin/staff'], ['POST', '/api/admin/staff'], ['POST', '/api/admin/staff/1/deactivate'],
            ['GET', '/api/admin/orders'], ['POST', '/api/admin/orders/1/refund'], ['POST', '/api/admin/refunds/1/settle'], ['GET', '/api/admin/ticket-deliveries'],
        ];

        return array_combine(array_map(fn ($r) => $r[0].' '.$r[1], $routes), $routes);
    }

    #[DataProvider('adminEndpoints')]
    public function test_only_admins_can_use_admin_endpoints(string $method, string $uri): void
    {
        $this->json($method, $uri)->assertUnauthorized();   // gość: 401

        foreach ([User::factory()->create(), User::factory()->entryStaff()->create()] as $user) {
            $this->actingAsClient($user);
            $this->json($method, $uri)->assertForbidden();   // klient i bileter: 403
        }

        $this->actingAsClient(User::factory()->admin()->inactive()->create());
        $this->json($method, $uri)->assertForbidden();      // dezaktywowany administrator
    }
}
