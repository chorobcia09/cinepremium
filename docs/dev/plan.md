# Plan: backend CinePremium zgodny 1:1 z dokumentacją systemową

## Context
Repo `cinepremium` ma `CinePremium_dokumentacja_systemowa-2.pdf` (67 stron: DFD, maszyna stanów, ERD z 15 encjami, FR/NFR, PSPEC 1.0–7.0, endpointy 5.3). Backend (Laravel 12 + Sanctum) to wczesny prototyp, który mocno rozjeżdża się z dokumentacją:
- MySQL zamiast PostgreSQL, kolumny w camelCase (`releaseDate`, `showId`), tabela `shows` zamiast `screenings`, brak sal, stref cenowych, puli miejsc, płatności, zwrotów, biletów, historii statusów.
- Zamówienie od razu dostaje status „Opłacone”, ceny są zaszyte w kodzie, plan sali zwraca wszystkie miejsca w systemie, hero nie sprawdza seansów, „upcoming” liczy do końca roku zamiast 90 dni.
- Dwie migracje `personal_access_tokens` (druga wywali `migrate`), brak kolumn `poster_url` i podobnych, choć model i seeder ich używają, a `UserFactory` ma pole `name`.

Frontend (Angular 21) woła: `/api/movies/hero|now-playing|upcoming|{id}|{id}/shows`, `/api/shows/{id}/seats`, `/api/login|logout`, `/api/reservations`, `/api/user/tickets/active`.

**Cel sesji:** pracujemy tylko nad backendem. Przebudowujemy go zgodnie z dokumentacją 1:1. Każdy istniejący element niezgodny z dokumentacją przerabiamy, nie łatamy. Frontend dostaje stabilny, opisany kontrakt API. Kolejność prac jest ustawiona tak, żeby schemat i konwencje zamknąć na początku i nie wracać do nich później.

## Decyzje (uzgodnione z użytkownikiem)
1. **PostgreSQL** z rozszerzeniem `btree_gist`. Lokalnie trzeba zainstalować PostgreSQL i włączyć `extension=pdo_pgsql` oraz `pgsql` w php.ini (PHP 8.2 z XAMPP). To wymóg wstępny: robi go użytkownik, ja przygotowuję instrukcję.
2. **Baza w snake_case**, z nazwami tabel i kolumn dokładnie z rozdz. 2.4.4, w tym `password_hash`. **API JSON w camelCase** przez Laravel API Resources, które są jedynym miejscem mapowania.
3. **Statusy:** backed enumy PHP z angielskimi kodami (np. `pending_payment`, `box_office_blocked`). API zwraca `status` (kod) i `statusLabel` (polska etykieta dosłownie z rozdz. 6.5). Mapowanie kod→etykieta jest 1:1 i trzymane w jednym miejscu (`app/Enums`).
4. **Integracje zewnętrzne na start jako fake:** P24, poczta, PDF i LLM mają interfejsy (adaptery, NFR-ROZ-01) i sterowniki fake/log wybierane w `config/services.php` przez `.env`. Prawdziwe sterowniki podłączamy na końcu, bez zmian w serwisach.
5. Uwaga: kody statusów i camelCase w API zmieniają tylko reprezentację. Dziedziny wartości, reguły i przejścia są dokładnie takie, jak w dokumentacji.

## Faza 0 – Dokumentacja dla agentów i pamięć (pierwszy krok po akceptacji)
Dzielimy PDF na pliki `.md` w `docs/spec/` (repo root), z identyfikatorami wymagań, żeby agenci czytali tylko potrzebny fragment:
- `00-index.md`: mapa plików, słownik pojęć 1.4, założenia 1.5, decyzje z sekcji „Decyzje” powyżej.
- `01-processes-dfd.md`: proces główny 2.1, przepływy K/F/P (2.2) w tabelach.
- `02-order-state-machine.md`: 9 statusów, 14 przejść, statusy rezerwacji i biletów (2.3).
- `03-data-model.md`: encje, relacje R1–R15, kolumny, typy i ograniczenia (2.4.4), reguły Z1–Z14, normalizacja.
- `04-functional-requirements.md`: FR-AUTH/MOV/SHW/SEAT/RES/PAY/AI/TCK/ADM z priorytetami MoSCoW.
- `05-nonfunctional-requirements.md`: NFR-* z kryteriami akceptacji.
- `06-architecture-api.md`: komponenty, moduły serwisowe (5.2), endpointy (5.3), wdrożenie.
- `07-data-dictionary.md`: rozdz. 6 (przepływy, elementy, dziedziny wartości).
- `08-pspec.md`: PSPEC 1.0–7.0 z pseudokodem i tablicami decyzyjnymi 4.1, 4.3, 5.2, 6.0 przepisanymi czytelnie.
- `docs/api/frontend-contract.md`: katalog endpointów z przykładami request/response, aktualizowany w każdej fazie, oraz lista zmian łamiących kontrakt względem obecnego frontu.
- `backend/CLAUDE.md`: konwencje (warstwy, enumy, Resources, format błędów, transakcje, testy) i odnośniki do `docs/spec`.
- Pamięć: feedback „zgodność 1:1 z dokumentacją, niezgodne przerabiamy” oraz decyzje projektowe.

## Faza 1 – Fundament (schemat kompletny od razu, bez późniejszych migracji naprawczych)
- `.env.example`: `DB_CONNECTION=pgsql`, `APP_TIMEZONE=UTC`, `APP_LOCALE=pl`, sterowniki adapterów (`PAYMENT_DRIVER=fake` itd.), `FRONTEND_URL`. Instrukcja uruchomienia w `backend/README.md` (≤ 15 min, NFR-UTR-03).
- Usunięcie obecnych migracji domenowych i duplikatu tokenów. Nowy zestaw odwracalnych migracji (NFR-UTR-05) dla 15 encji z 2.4.4:
  `users` (first_name, last_name, email, password_hash, role, is_active, gdpr_consent_at, email_verified_at, anonymized_at), `halls`, `pricing_zones` (PK zone_code, seed 25/35/50), `seats` (UNIQUE ×2, CHECK grid > 0), `movies`, `screenings` (CHECK starts_at < ends_at, `EXCLUDE USING gist` na `[starts_at, ends_at + 15 min)` WHERE scheduled, indeksy), `orders` (UNIQUE(id, screening_id), expires_at, indeksy), `order_status_history`, `payments`, `reservations` (FK złożony do orders, UNIQUE(order_id, seat_id), częściowy unikalny indeks (screening_id, seat_id) WHERE reserved), `tickets`, `ticket_deliveries`, `refunds`, `analytics_events`, `box_office_reports`. Wszystkie FK z `ON DELETE RESTRICT`, CHECK-i na dziedziny, timestamptz, bez `updated_at` (modele `$timestamps = false`, `created_at` tam, gdzie jest w dokumentacji).
- Tabele techniczne (Z10): `personal_access_tokens`, `password_reset_tokens`, cache, jobs.
- `app/Enums/*`: UserRole, PoolStatus, PricingZoneCode, ScreeningStatus, OrderStatus (z tabelą dozwolonych przejść), PaymentStatus, ReservationStatus, TicketStatus, DeliveryStatus, RefundStatus, RefundReason, ChangeSource, AnalyticsEventType. Każdy enum ma `label()` po polsku.
- Modele Eloquent z relacjami R1–R15. `User` ma `getAuthPasswordName()` zwracające `password_hash`.
- `OrderStateMachine` (`app/Domain/Orders`): jedyna droga zmiany `orders.status`. Sprawdza przejście z tabeli 2.3 i w tej samej transakcji zapisuje `OrderStatusHistory` (Z14).
- Infrastruktura HTTP: jednolity format błędów JSON (NFR-NIE-07) w `bootstrap/app.php`, middleware ról `role:admin|entry_staff|client`, rate limitery (login 5/min, API 60/min, AI 20/min; NFR-BEZ-09/10), Sanctum `expiration = 1440` (NFR-BEZ-03), CORS dla frontu, request-id w logach (NFR-NIE-09), health `/up`.
- Seedery: 3 sale z siatką (przejścia, strefy, pula kasowa i wyłączone miejsca), filmy z URL-ami grafik, seanse bez kolizji, konta Admin / Bileter / Klient.

## Faza 2 – 2.0 Repertuar, sale i pula (publiczne, FR-MOV, FR-SHW, FR-SEAT)
`CatalogService`, `HallService`. Endpointy (stare `/shows` zastępujemy `screenings`, bo tak nazywa je dokumentacja 5.3):
- `GET /api/movies/featured` (FR-MOV-01, przy braku filmu `null`), `GET /api/movies/now-playing` (≤ 12, bez wyróżnionego), `GET /api/movies/upcoming` (90 dni, ≤ 3)
- `GET /api/movies?search=&genre=` (FR-MOV-07), `GET /api/movies/{id}` (404 „Film nie został znaleziony”)
- `GET /api/movies/{id}/screenings` (z nazwą sali, bez odwołanych, chronologicznie)
- `GET /api/screenings/{id}` (szczegóły seansu dla planu sali), `GET /api/screenings/{id}/seats` (siatka, rząd, numer, strefa, cena, dostępność `free|taken|unavailable`; 404 „Seans nie został znaleziony”)
- Bez N+1 (eager loading, NFR-WYD-06).

## Faza 3 – 1.0 Konta i prawa RODO (FR-AUTH, FR-ADM-06)
`AccountService`:
- `POST /api/auth/register` (firstName, lastName, email, password, passwordConfirmation, acceptTerms → 201 z tokenem, autologowanie)
- `POST /api/auth/login` (401 „Niepoprawne dane logowania.”, także dla nieaktywnego konta) i `POST /api/auth/logout` („Pomyślnie wylogowano”)
- `GET /api/me`, `PATCH /api/me`
- `POST /api/auth/forgot-password` (zawsze ta sama odpowiedź), `POST /api/auth/reset-password` (unieważnia tokeny), `POST /api/auth/verify-email`
- `GET /api/me/export?format=json|pdf`, `DELETE /api/me` (hasło → is_active = false i unieważnienie tokenów)
- Zadanie harmonogramu: anonimizacja w ≤ 24 h (Z11)

## Faza 4 – 4.0 Rezerwacje i 5.0 Płatności (rdzeń, PSPEC 4.1–5.4)
`ReservationService` (4.1–4.4), `PaymentService` (5.1, 5.2), `RefundService` (5.4), interfejs `PaymentGateway` + `FakePrzelewy24Gateway`. Fake liczy podpis algorytmem P24 (SHA-384), a dev-endpoint symuluje wpłatę lub zwrot, więc front może przejść całą ścieżkę.
- `POST /api/orders` z body {screeningId, seatIds[1..10]}. Odpowiedzi: 201 z zamówieniem i paymentUrl albo paymentError; 404, 422 (seans niedostępny lub błędny wybór), 409 „Jedno lub więcej wybranych miejsc jest już zajętych!”, 500 „Wystąpił błąd podczas składania rezerwacji”. Kolejność: tablica 4.1, transakcja 4.2, rejestracja w P24 po commit.
- `GET /api/orders` (własne, akcje `retryPayment|cancel|downloadTickets` wg PSPEC 4.4, refundStatus), `GET /api/orders/{id}` (wynik płatności dla strony powrotu, FR-PAY-07)
- `POST /api/orders/{id}/payments` (201 nowy link; 409 po 15 minutach albo przy złym statusie; 403), `POST /api/orders/{id}/cancel` (tablica 4.3)
- `POST /api/payments/p24/notification` i `POST /api/refunds/p24/notification` (podpis + IP, idempotencja Z2, tablica 5.2 Reg1–Reg8)
- Harmonogram co minutę: `ExpireOrdersJob` (17 min), zamykanie seansów (Opłacone → Zrealizowane, bilety → Wygasły). Kolejka: `ExecuteRefundJob` (3 próby co 5 min, Z5).
- Kwoty wyłącznie z bazy (NFR-BEZ-05). `amount_pln` nie zmienia się po zapisie.

## Faza 5 – 6.0 Bilety PDF i kontrola QR (FR-TCK)
`TicketService`, `EntryControlService`, interfejsy `TicketPdfRenderer` i poczta (fake/log). Sygnał opłacenia tworzy bilety idempotentnie, a `SendTicketsJob` ponawia po 1, 5 i 15 min (NFR-NIE-08).
- `GET /api/tickets?scope=active|history` (dane z FR-TCK-03, sortowanie FR-TCK-04)
- `GET /api/orders/{id}/tickets/pdf`, `POST /api/orders/{id}/tickets/resend` (409, gdy zamówienie nie ma biletów)
- Obsługa wejścia: `GET /api/entry/screenings` (dzisiejsze wg Europe/Warsaw), `POST /api/entry/verify` {screeningId, code: ticketCode albo treść QR} → `valid|used|invalid`, `POST /api/entry/admit` (UPDATE … WHERE status = active, przy wyścigu wynik „Już wykorzystany”; tablica 6.0)

## Faza 6 – Panel administratora (FR-ADM-01…08, 5.4)
- Sale i miejsca: `GET/POST/PUT /api/admin/halls`, `PUT /api/admin/halls/{id}/seats` (zbiorczo; blokada zmiany puli lub strefy przy aktywnej rezerwacji na przyszły seans)
- Cennik: `GET /api/admin/pricing-zones`, `PUT /api/admin/pricing-zones/{code}`
- Filmy: CRUD na `/api/admin/movies`, przy czym `DELETE` archiwizuje film z seansami (Z12)
- Seanse: CRUD na `/api/admin/screenings` (kolizje i 15 min przerwy wyłapywane z EXCLUDE i zamieniane na 422; zmiana sali lub godziny przy sprzedanych biletach daje 409), `POST /api/admin/screenings/{id}/cancel` z `confirm: true`
- Personel: `GET/POST /api/admin/staff`, `POST /api/admin/staff/{id}/deactivate`
- Zamówienia: ~~`GET /api/admin/orders`, `POST /api/admin/orders/{id}/refund`, `POST /api/admin/refunds/{id}/settle`~~ (zrobione w fazie 4, bo należą do procesu 5.4), ~~`GET /api/admin/ticket-deliveries`, `POST /api/admin/orders/{id}/tickets/resend`~~ (zrobione w fazie 5; ponowna wysyłka to wspólny `POST /api/orders/{id}/tickets/resend` dla Klienta i Administratora); odwołanie seansu wywołuje `RefundService::handleScreeningCancelled`

## Faza 7 – 3.0 Doradca AI (FR-AI)
`AdvisorService`, interfejs `LlmClient` + `FakeLlmClient`, który rekomenduje wyłącznie seanse z aktualnego repertuaru. Historia czatu w cache 24 h (Z9), klucz sesji z nagłówka `X-Chat-Session`.
- ~~`POST /api/advisor/messages`~~ zrobione jako `POST /api/advisor/sessions/{id}/messages` (strumień SSE `text/event-stream`: fragmenty tekstu + `recommendations[{screeningId, title, hallName, startsAt, reason}]`; rekomendacje spoza repertuaru odrzucane; przy awarii dostawcy komunikat i odesłanie do repertuaru)
- `DELETE /api/advisor/session` (reset rozmowy, FR-AI-06)
- Prompt systemowy oddzielony od treści użytkownika, bez danych osobowych (NFR-DAN-04)

## Faza 8 – 7.0 Analityka i KPI (FR-ADM-07/08)
`AnalyticsService` (session_hash = SHA-256(sesja + sól dzienna), bez danych osobowych), `BoxOfficeReportService`.
- `POST /api/analytics/events` dla zdarzeń z frontu (`visit` z durationSec, `ai_open`, `ai_click`). Zdarzenia `registration`, `purchase_start` i `paid` emituje serwer.
- `GET /api/admin/box-office-reports`, `PUT /api/admin/box-office-reports/{date}` (upsert, Z8)
- `GET /api/admin/kpi?from=&to=` (5 wskaźników z PSPEC 7.0, przy mianowniku 0 wynik „brak danych”)

## Faza 9 – Dokumentacja API i domknięcie
- OpenAPI dla 100% endpointów (NFR-UTR-01) przez `dedoc/scramble`, generowane z kodu, z UI pod `/docs/api`.
- Sterowniki produkcyjne (P24 sandbox, SMTP, PDF z QR ≥ 35 mm, LLM) podłączamy później, w osobnym kroku i za zgodą użytkownika.

## Zasady wykonania (każda faza)
- Kontrolery są cienkie: FormRequest do walidacji, Resource do odpowiedzi, cała logika w serwisach (NFR-UTR-01).
- Czas w UTC i ISO 8601 w API (NFR-NIE-04).
- Każda faza kończy się testami Feature (PHPUnit na PostgreSQL), aktualizacją `docs/api/frontend-contract.md` i commitem na gałęzi roboczej. Commit tylko na prośbę lub po akceptacji użytkownika.
- Wiadomości dla użytkownika końcowego są dosłownie z dokumentacji.

## Weryfikacja
- `php artisan migrate:fresh --seed` na czystym PostgreSQL. `migrate:rollback` musi przejść (odwracalność).
- `php artisan test`: testy per PSPEC (tablice decyzyjne 4.1, 4.3, 5.2 i 6.0 jako dataProvidery), test współbieżności rezerwacji tego samego miejsca (dokładnie 1 sukces, reszta 409; NFR-NIE-01), test idempotencji webhooka, test 401/403 między rolami, test zmiany cennika po zakupie.
- Ręcznie: `php artisan serve` + `schedule:work` + `queue:work`, potem przejście ścieżki curl-em: rejestracja → plan sali → zamówienie → fake wpłata → bilety → weryfikacja wejścia.
- `vendor/bin/pint --test` (PSR-12).
