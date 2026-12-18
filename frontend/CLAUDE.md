# CinePremium frontend – zasady pracy

Źródło prawdy: `../docs/spec/` (dokumentacja systemowa) i **kontrakt API `../docs/api/frontend-contract.md`**. Plan etapów frontu jest w dokumencie „CinePremium – plan dokończenia frontendu”.

## Stos
Angular 21 (komponenty standalone, sygnały, zoneless), Tailwind 4, spartan-ng (`libs/ui`), testy Vitest (`ng test`).

## Konwencje
- **Trasy leniwe** (`loadComponent` / `loadChildren`) w trzech obszarach: klient i gość, `/entry` (rola `entry_staff`), `/admin` (rola `admin`). Dostęp pilnują `authGuard`, `roleGuard(...)` i `guestGuard` z `src/app/guards`.
- **Sesja**: `AuthService` trzyma token i użytkownika (`user()`, `role()`, `homeUrl()`). Rejestracja wywołuje `startSession()`.
- **HTTP**: wszystkie wywołania przez `HttpClient` i `API_URL` (`core/api.config.ts`). `core/api.interceptor.ts` dodaje token i `X-Analytics-Session`, liczy żądania dla paska ładowania i obsługuje wspólne błędy: 401 → wylogowanie i `/login?returnUrl=…`; brak sieci, 5xx, 403, 429 → toast. Błędy 404/409/422 obsługuje ekran. Nagłówek `X-Silent-Errors` wyłącza toasty dla żądania.
- **Błędy API**: `{ message, errors? }`. Komunikat pokazuj z `apiErrorMessage(err, fallback)`, błędy pól 422 z `apiFieldErrors(err)` (`core/api-error.ts`), przy konkretnych polach (`aria-describedby`).
- **Teksty interfejsu** w `core/i18n/pl.json` (NFR-UZY-08): w szablonie `{{ 'klucz' | t }}`, w kodzie `I18nService.t()`. Komunikaty z API wyświetlamy tak, jak przychodzą.
- **Czas**: API zwraca UTC, wyświetlamy w Europe/Warsaw (`toCinemaLocal`). Kwoty to stringi `"25.00"` w PLN.
- **Statusy**: pokazuj `statusLabel`, logikę opieraj na `status`. Przyciski zamówienia bierz z `actions`, nie licz ich na froncie.
- **Dostępność (WCAG 2.2 AA)**: wszystko obsługiwalne klawiaturą z widocznym fokusem, `label for` przy polach, `role="alert"` przy błędach, cele dotykowe ≥ 44×44 px, układ 360–1920 px bez poziomego przewijania.
- Komunikaty krótkie: `NotificationService` (`success`, `error`). Pasek ładowania pojawia się sam po 300 ms.

## Testy
`npm ci`, `npx ng build`, `npx ng test --watch=false`. Wspólne providery testów: `src/app/testing/test-providers.ts`.
E2E: `npx ng build`, potem `npm run e2e` (Playwright na buildzie z atrapą API z `e2e/mock-api.ts`, bez backendu; na każdej odwiedzonej stronie axe sprawdza WCAG 2.2 AA). Nowy ekran = dopisz go do atrapy i scenariusza z `expectAccessible(page)`. CI (`.github/workflows/ci.yml`) uruchamia build, testy jednostkowe i E2E przy każdym PR.

## Git
Każdy etap na osobnej gałęzi `feature/frontend-etap-N`, PR do `main`. `main` to produkcja (Vercel), więc scalenie dopiero po testach użytkownika.
