<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Plakat do biletu PDF jako data URI. Generator PDF nie pobiera zasobów z sieci sam (bezpieczeństwo),
 * więc obraz pobieramy tutaj, z krótkim limitem czasu i rozmiaru. Brak obrazu nie blokuje biletu.
 */
final class PosterImage
{
    private const MAX_BYTES = 2_000_000;

    /** @var array<string, ?string> */
    private static array $cache = [];

    public static function dataUri(?string $url): ?string
    {
        // PNG/JPEG w dompdf wymagają rozszerzenia GD
        if ($url === null || $url === '' || ! extension_loaded('gd') || ! preg_match('#^https?://#i', $url)) {
            return null;
        }

        return self::$cache[$url] ??= self::fetch($url);
    }

    private static function fetch(string $url): ?string
    {
        try {
            $response = Http::timeout(4)->connectTimeout(3)->withHeaders(['Accept' => 'image/png,image/jpeg'])->get($url);
            $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
            $body = $response->body();

            if (! $response->ok() || ! in_array($type, ['image/png', 'image/jpeg'], true) || strlen($body) > self::MAX_BYTES) {
                return null;
            }

            return 'data:'.$type.';base64,'.base64_encode($body);
        } catch (Throwable) {
            return null;
        }
    }

    public static function forgetCache(): void
    {
        self::$cache = [];
    }
}
