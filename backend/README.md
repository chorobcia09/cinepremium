# CinePremium – backend (API REST)

Laravel 12 · PHP ≥ 8.2 · PostgreSQL · Sanctum (tokeny Bearer, 24 h).
Specyfikacja: [`../docs/spec`](../docs/spec/00-index.md) · kontrakt dla frontendu: [`../docs/api/frontend-contract.md`](../docs/api/frontend-contract.md) · zasady pracy: [`CLAUDE.md`](CLAUDE.md).

## Wymagania
- PHP 8.2–8.4 (Laravel 12 nie wspiera jeszcze PHP 8.6) z rozszerzeniami `pdo_pgsql` i `pgsql`. W XAMPP: w `C:\xampp\php\php.ini` odkomentuj `extension=pdo_pgsql` i `extension=pgsql`.
- PostgreSQL ≥ 14. Rozszerzenie `btree_gist` jest w standardowej instalacji i tworzy je migracja.
- Composer 2.

## Uruchomienie lokalne (≤ 15 min, NFR-KOM-04)
```bash
composer install
cp .env.example .env          # uzupełnij DB_PASSWORD
php artisan key:generate

# bazy: aplikacji i testowa
psql -U postgres -c "CREATE DATABASE cinepremium"
psql -U postgres -c "CREATE DATABASE cinepremium_test"

php artisan migrate --seed    # schemat + dane demonstracyjne
php artisan serve             # API: http://localhost:8000/api, health: /up
```
Pełny zakup bez frontendu i bez konta w Przelewy24: sterownik `fake` zwraca w `paymentUrl` adres symulatora strony płatności (`/api/dev/p24/pay/...`), na którym klikasz „Zapłać”. Przykładowy przebieg jest w `../docs/api/frontend-contract.md` (sekcja „Praca lokalna”).

Procesy w tle (potrzebne do maili, zwrotów i wygaszania zamówień):
```bash
php artisan queue:work        # PDF, e-maile, zwroty (NFR-ROZ-02)
php artisan schedule:work     # wygaszanie zamówień, wygasanie biletów, brakujące bilety, anonimizacja (co minutę)
```

## Konta demonstracyjne (hasło: `Haslo1234`)
| Rola | E-mail |
|---|---|
| Administrator | admin@cinepremium.test |
| Obsługa wejścia | bileter@cinepremium.test |
| Klient | klient@cinepremium.test, anna.nowak@cinepremium.test |

## Testy i jakość
Testy kasują i odtwarzają tabele, więc działają wyłącznie na lokalnym PostgreSQL. Utwórz plik `backend/.env.testing` (jest poza repozytorium; PHPUnit czyta go zamiast `.env`) z `APP_ENV=testing`, `APP_KEY`, `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE=cinepremium_test`, `DB_USERNAME`, `DB_PASSWORD`. Przy innym hoście lub nazwie bazy testy odmówią startu.

```bash
php artisan test              # PHPUnit na LOKALNEJ bazie cinepremium_test (dane w .env.testing)
vendor/bin/pint               # PSR-12
```

## Integracje zewnętrzne
Przelewy24, generator PDF i model AI działają za interfejsami (NFR-ROZ-01). Sterownik wybiera się w `.env` (`PAYMENT_DRIVER`, `PDF_DRIVER`, `LLM_DRIVER`). Domyślnie `fake`, bez zewnętrznych kont. Poczta domyślnie trafia do logu (`MAIL_MAILER=log`).

## Dokumentacja API (OpenAPI)
Po `php artisan serve`: UI pod `http://localhost:8000/docs/api`, dokument JSON pod `/docs/api.json` (eksport do pliku: `php artisan scramble:export`). Generuje ją `dedoc/scramble` z tras, FormRequestów i Resources. Poza produkcją jest otwarta, na produkcji zamknięta.

## Testy automatyczne na GitHubie (CI)
Workflow `.github/workflows/ci.yml` uruchamia się przy każdym pull requeście i pushu na `main`:
- **backend:** PostgreSQL 16 w kontenerze usługi, `composer install`, kontrola stylu (`pint --test`), cały zestaw testów z pomiarem pokrycia (`pcov`) i **bramka pokrycia 80%** instrukcji w `app/` (skrypt `.github/scripts/coverage-gate.php`). Raporty `junit.xml` i `coverage.xml` są w artefaktach przebiegu (zakładka *Actions*, 14 dni).
- **frontend:** `npm install` i `npm run build`.
CI nie ma dostępu do żadnych sekretów ani do bazy w chmurze (baza i klucz są jednorazowe). Lokalnie: `php artisan test`.

