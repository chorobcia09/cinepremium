<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * NFR-BEZ-08: komunikacja wyłącznie po HTTPS (TLS 1.2+ kończy serwer lub load balancer), HSTS.
 * Aktywne, gdy FORCE_HTTPS=true (domyślnie w produkcji). Żądanie po HTTP dostaje 301 na adres HTTPS (metody bezpieczne)
 * albo 400, a odpowiedź HTTPS ma nagłówek Strict-Transport-Security. Webhooki Przelewy24 idą również po HTTPS.
 */
class SecureTransport
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.force_https')) {
            return $next($request);
        }

        if (! $request->isSecure()) {
            if ($request->isMethodSafe()) {
                return redirect()->secure($request->getRequestUri(), 301);
            }

            return response()->json(['message' => 'Wymagane połączenie HTTPS.'], 400);
        }

        $response = $next($request);
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        return $response;
    }
}
