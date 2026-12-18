<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SecureTransport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up', // NFR-NIE-09
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Za load balancerem TLS (Render): '*' i '**' muszą trafić do Laravela jako napis, lista adresów jako tablica.
        $proxies = trim((string) env('TRUSTED_PROXIES'));
        $middleware->trustProxies(at: in_array($proxies, ['*', '**'], true) ? $proxies : ($proxies !== '' ? array_map('trim', explode(',', $proxies)) : null));
        // NFR-BEZ-08: w grupach (nie globalnie), żeby TrustProxies zdążył ustawić schemat z X-Forwarded-Proto; /up zostaje bez przekierowania
        $middleware->api(prepend: [SecureTransport::class]);
        $middleware->web(prepend: [SecureTransport::class]);
        $middleware->prepend(AssignRequestId::class); // NFR-NIE-09: każda odpowiedź, także 404 spoza tras
        $middleware->api(prepend: [ForceJsonResponse::class]);
        $middleware->throttleApi(); // NFR-BEZ-09: 60 żądań/min (limiter „api” w AppServiceProvider)
        $middleware->alias(['role' => EnsureRole::class]);
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // NFR-NIE-07: jednolity format błędów JSON { message, errors? } dla całego API.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->dontReport(ApiException::class);

        $exceptions->render(function (ApiException $e) {
            return response()->json($e->toPayload(), $e->status);
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            return response()->json([
                'message' => 'Przesłane dane są niepoprawne.',
                'errors' => $e->errors(),
            ], $e->status);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return response()->json(['message' => 'Wymagane zalogowanie.'], 401); // NFR-BEZ-01
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            return response()->json(['message' => 'Brak uprawnień do tego zasobu.'], 403); // NFR-BEZ-07
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            return response()->json(
                ['message' => 'Zbyt wiele żądań. Spróbuj ponownie za chwilę.'],
                429,
                $e->getHeaders(),
            ); // NFR-BEZ-09
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['message' => 'Nie znaleziono zasobu.'], 404);
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            return response()->json(['message' => 'Metoda HTTP nie jest obsługiwana dla tego adresu.'], 405);
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') || config('app.debug')) {
                return null; // w trybie debug zostaje standardowa odpowiedź Laravela ze szczegółami
            }
            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            return response()->json(['message' => $status >= 500 ? 'Wystąpił błąd serwera.' : $e->getMessage()], $status);
        });
    })->create();
