# CinePremium backend – zasady pracy

**Źródło prawdy: `../docs/spec/` (dokumentacja systemowa podzielona na części). Implementacja ma być zgodna 1:1.** Kod niezgodny ze specyfikacją przerabiamy, nie łatamy. Przed zmianą przeczytaj odpowiedni plik:
- model danych i ograniczenia → `03-data-model.md`
- cykl życia zamówienia → `02-order-state-machine.md`
- logika procesów i tablice decyzyjne → `08-pspec.md`
- wymagania i dosłowne komunikaty → `04-functional-requirements.md`, `05-nonfunctional-requirements.md`
- kody enumów i etykiety PL → `00-index.md`
- kontrakt dla frontendu → `../docs/api/frontend-contract.md` (**aktualizuj przy każdej zmianie endpointu**)
- plan faz i dziennik prac → `../docs/dev/plan.md`, `../docs/dev/progress.md` (**dopisz decyzje i odstępstwa po każdej fazie**)

## Stos
Laravel 12, PHP 8.2–8.4 (nie 8.6), PostgreSQL (`btree_gist`), Sanctum (tokeny Bearer, 24 h), kolejka i cache w bazie, PHPUnit.

## Architektura i konwencje
- **Kontrolery są cienkie**: `FormRequest` waliduje, serwis wykonuje logikę, `JsonResource` buduje odpowiedź. Logika biznesowa jest wyłącznie w `app/Services/*` (NFR-UTR-01), po jednym module na proces DFD (AccountService, CatalogService, HallService, AdvisorService, ReservationService, PaymentService, RefundService, TicketService, EntryControlService, AnalyticsService, BoxOfficeReportService).
- **Baza w snake_case**, nazwy dosłownie ze specyfikacji. Bez `updated_at` i innych kolumn technicznych: modele mają `$timestamps = false`, a `created_at` jest ustawiany jawnie tam, gdzie istnieje.
- **API w camelCase**: mapowanie wyłącznie w `app/Http/Resources`. Odpowiedź opakowana w `data`. Kwoty jako string `"25.00"`. Czas jako ISO 8601 UTC.
- **Enumy** w `app/Enums` (backed string, angielskie kody, metoda `label()` z polską etykietą). W bazie kod. W API pola `status` i `statusLabel`.
- **Status zamówienia zmienia tylko `OrderStateMachine`**: sprawdza przejście z tabeli 2.3 i w tej samej transakcji dopisuje `order_status_history` (Z14).
- Operacje na zamówieniu w `DB::transaction` z `lockForUpdate()` na wierszu Order. Wywołania zewnętrzne (P24, poczta) **po commit**.
- **Kolejność blokad: zawsze najpierw wiersz `Order`**, potem `Payment`/`Refund` (webhook, wygaszanie, anulowanie, zwroty), inaczej grozi zakleszczenie. Seans przy składaniu zamówienia blokujemy `sharedLock()`.
- Zmiany statusu zamówienia tylko przez `OrderStateMachine`, w transakcji i na zablokowanym wierszu. Zdarzenia domenowe (`OrderPaid`, `OrderCancelled`, ...) implementują `ShouldDispatchAfterCommit`, a maile i zadania kolejki są wysyłane `afterCommit`.
- `Model::preventLazyLoading` jest włączone poza produkcją: relacje ładuj jawnie (`with`/`load`), a w testach do zliczania i odczytu używaj zapytań (`Model::where(...)`) zamiast właściwości relacji.
- Gwarancje integralności trzyma baza (indeks częściowy rezerwacji, EXCLUDE seansów, CHECK-i). Kod łapie naruszenia (`QueryException` SQLSTATE 23505 / 23P01) i zamienia je na 409 / 422.
- **Integracje za interfejsami** w `app/Contracts` (PaymentGateway, TicketPdfRenderer, LlmClient). Implementacje w `app/Integrations/<Dostawca>`, wybierane w `config/services.php` przez `.env`. Na razie sterowniki `fake`.
- Komunikaty dla użytkownika dosłownie z dokumentacji (np. „Jedno lub więcej wybranych miejsc jest już zajętych!”).
- Błędy w jednolitym formacie `{message, errors?}` (handler w `bootstrap/app.php`).
- Role: middleware `role:admin`, `role:entry_staff`, `role:client`.
- W logach nie ma PII ani tokenów (NFR-DAN-04).

## Testy
- `php artisan test` na **lokalnej** bazie PostgreSQL `cinepremium_test` (dane w `backend/.env.testing`, poza repozytorium). `tests/TestCase.php` odmawia startu na bazie spoza tego komputera i na bazie niekończącej się na `_test`, bo testy kasują tabele. `migrate:fresh` i seedery biorą bazę z `.env`, więc nie uruchamiaj ich bez sprawdzenia, dokąd wskazuje. Testy współbieżności (`--group=concurrency`, `CONCURRENCY_PROCESSES=50`) używają `Tests\Support\RunsParallelProcesses`: osobne procesy PHP na zatwierdzonych danych (klasa nie używa `RefreshDatabase`) i same sprzątają po sobie.
- Każdy PSPEC ma testy Feature. Tablice decyzyjne testujemy przez dataProvidery.
- Formatowanie PSR-12: `vendor/bin/pint`.

## Git
Każda faza planu to osobny commit na gałęzi roboczej (nie na `main`).
