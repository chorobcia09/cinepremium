<?php

namespace Tests\Feature\Tickets;

use App\Support\PosterImage;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Plakat na bilecie PDF: pobierany z limitem, tylko PNG/JPEG, bez blokowania biletu przy błędzie. Wymaga rozszerzenia GD. */
class PosterImageTest extends TestCase
{
    private const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        PosterImage::forgetCache();
        Http::preventStrayRequests();
    }

    public function test_returns_a_data_uri_for_a_png_and_caches_the_download(): void
    {
        $this->requireGd();
        Http::fake(['posters.test/*' => Http::response(base64_decode(self::PNG_1X1), 200, ['Content-Type' => 'image/png'])]);

        $uri = PosterImage::dataUri('https://posters.test/echo.png');
        $this->assertSame('data:image/png;base64,'.self::PNG_1X1, $uri);

        PosterImage::dataUri('https://posters.test/echo.png');
        Http::assertSentCount(1);   // drugi odczyt z pamięci
    }

    public function test_skips_svg_error_oversized_and_non_http_posters_without_failing(): void
    {
        $this->requireGd();
        Http::fake([
            'posters.test/logo.svg' => Http::response('<svg/>', 200, ['Content-Type' => 'image/svg+xml']),
            'posters.test/missing.png' => Http::response('', 404, ['Content-Type' => 'image/png']),
            'posters.test/huge.png' => Http::response(str_repeat('x', 2_000_001), 200, ['Content-Type' => 'image/png']),
            'posters.test/broken.png' => fn () => throw new \RuntimeException('timeout'),
        ]);

        $this->assertNull(PosterImage::dataUri('https://posters.test/logo.svg'));
        $this->assertNull(PosterImage::dataUri('https://posters.test/missing.png'));
        $this->assertNull(PosterImage::dataUri('https://posters.test/huge.png'));
        $this->assertNull(PosterImage::dataUri('https://posters.test/broken.png'));
        $this->assertNull(PosterImage::dataUri('file:///etc/passwd'));
        $this->assertNull(PosterImage::dataUri(null));
        $this->assertNull(PosterImage::dataUri(''));
    }

    private function requireGd(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('Rozszerzenie GD nie jest dostępne (w CI jest).');
        }
    }
}
