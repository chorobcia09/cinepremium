<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API zawsze odpowiada w JSON (NFR-NIE-07), także przy braku nagłówka Accept. */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! str_contains((string) $request->header('Accept'), 'text/event-stream')) {
            $request->headers->set('Accept', 'application/json');
        }

        return $next($request);
    }
}
