<?php

namespace App\Providers;

use App\Contracts\LlmClient;
use App\Contracts\PaymentGateway;
use App\Contracts\PdfRenderer;
use App\Integrations\Dompdf\DompdfRenderer;
use App\Integrations\Fake\FakeLlmClient;
use App\Integrations\Fake\FakePdfRenderer;
use App\Integrations\Fake\FakePrzelewy24Gateway;
use App\Models\User;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Adaptery usług zewnętrznych (NFR-ROZ-01) – sterownik z config/services.php.
        $this->app->singleton(LlmClient::class, fn () => match (config('services.llm.driver')) {
            'fake' => new FakeLlmClient((int) config('services.llm.fake_delay_ms')),
            default => throw new InvalidArgumentException('Nieobsługiwany sterownik AI: '.config('services.llm.driver')),
        });
        $this->app->singleton(PaymentGateway::class, fn () => match (config('services.przelewy24.driver')) {
            'fake' => new FakePrzelewy24Gateway(
                crc: (string) config('services.przelewy24.crc'),
                allowedIps: array_values(config('services.przelewy24.allowed_ips')),
                baseUrl: (string) config('app.url'),
                refundMode: (string) config('services.przelewy24.fake_refund'),
            ),
            default => throw new InvalidArgumentException('Nieobsługiwany sterownik płatności: '.config('services.przelewy24.driver')),
        });
        $this->app->singleton(PdfRenderer::class, fn () => match (config('services.pdf.driver')) {
            'fake' => new FakePdfRenderer,
            'dompdf' => new DompdfRenderer,
            default => throw new InvalidArgumentException('Nieobsługiwany sterownik PDF: '.config('services.pdf.driver')),
        });
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        // NFR-WYD-06: wykrywanie problemu N+1 poza produkcją.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Odpowiedzi zasobów opakowane w „data” (docs/api/frontend-contract.md).
        JsonResource::wrap('data');

        // Token nieaktywnego konta jest nieważny (FR-AUTH-14, FR-ADM-06).
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $isValid) => $isValid
                && $token->tokenable instanceof User
                && $token->tokenable->is_active,
        );

        $this->configureRateLimiting();
        $this->configureApiDocs();
    }

    /** NFR-UTR-01: dokumentacja OpenAPI generowana z kodu (`/docs/api`, `/docs/api.json`); logowanie tokenem Bearer. */
    private function configureApiDocs(): void
    {
        // Interfejs i JSON dokumentacji: poza produkcją otwarte (praca nad frontendem), na produkcji zamknięte.
        Gate::define('viewApiDocs', fn (?User $user = null) => ! $this->app->isProduction());

        Scramble::configure()
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->secure(SecurityScheme::http('bearer'));
            });
    }

    private function configureRateLimiting(): void
    {
        // NFR-BEZ-09: 60 żądań na minutę na użytkownika lub adres IP.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip()));

        // NFR-BEZ-09, PSPEC 1.0: 5 prób logowania na minutę z adresu IP.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by('login:'.$request->ip()));

        // NFR-BEZ-10: 20 wiadomości na minutę na rozmowę (klucz: identyfikator rozmowy z adresu).
        RateLimiter::for('advisor', fn (Request $request) => Limit::perMinute(20)
            ->by('advisor:'.($request->route('sessionId') ?: $request->ip())));

        // Otwieranie rozmów: ochrona przed zakładaniem tysięcy sesji, które omijałyby limit wiadomości na rozmowę.
        RateLimiter::for('advisor-session', fn (Request $request) => Limit::perMinute(10)->by('advisor-session:'.$request->ip()));
    }
}
