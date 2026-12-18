<?php

namespace Tests\Feature\Docs;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** NFR-UTR-01: dokumentacja OpenAPI obejmuje 100% endpointów API. */
class ApiDocumentationTest extends TestCase
{
    public function test_openapi_document_covers_every_api_endpoint(): void
    {
        $document = $this->getJson('/docs/api.json')->assertOk()->json();
        $this->assertStringStartsWith('3.', $document['openapi']);

        $documented = [];
        foreach ($document['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = strtoupper($method).' /api'.preg_replace('/\{[^}]+\}/', '{}', $path);
            }
        }

        $missing = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }
                $key = $method.' '.preg_replace('/\{[^}]+\}/', '{}', '/'.$route->uri());
                if (! in_array($key, $documented, true)) {
                    $missing[] = $key;
                }
            }
        }

        $this->assertSame([], $missing, 'Endpointy bez dokumentacji OpenAPI');
        $this->assertContains('http', array_column($document['components']['securitySchemes'], 'type'));
    }

    public function test_docs_ui_is_available_locally(): void
    {
        $this->get('/docs/api')->assertOk();
    }
}
