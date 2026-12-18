<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kontrola ról (NFR-BEZ-07). Użycie: ->middleware('role:admin') lub 'role:admin,entry_staff'.
 * Brak uwierzytelnienia obsługuje wcześniej auth:sanctum (401).
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $allowed = array_map(fn (string $r) => UserRole::from($r), $roles);

        if ($user === null || ! $user->is_active || ! $user->hasRole(...$allowed)) {
            throw ApiException::forbidden();
        }

        return $next($request);
    }
}
