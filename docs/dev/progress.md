# Dziennik prac – backend CinePremium

Plan faz: [`plan.md`](plan.md). Specyfikacja: [`../spec`](../spec/00-index.md). Kontrakt API: [`../api/frontend-contract.md`](../api/frontend-contract.md).
Gałąź robocza: `feature/backend-rebuild`. Każda faza ma osobny commit.

| Faza | Zakres | Status | Commit |
|---|---|---|---|
| 0 | Dokumentacja dla agentów (`docs/spec`, kontrakt, `backend/CLAUDE.md`) | ✅ | `c8fee9d` |
| 1 | Fundament: schemat PostgreSQL, enumy, modele, maszyna stanów, infrastruktura HTTP, seedery | ✅ | `afb6ead`, `50c122d` |
| 2 | 2.0 Repertuar, sale i pula (publiczne) | ✅ | `b472918` |
| 3 | 1.0 Konta i prawa RODO | ✅ | (ten commit) |
| 4 | 4.0 Rezerwacje i 5.0 Płatności | ⏳ | |
| 5 | 6.0 Bilety PDF i kontrola QR | ⏳ | |
| 6 | Panel administratora | ⏳ | |
| 7 | 3.0 Doradca AI | ⏳ | |
| 8 | 7.0 Analityka i KPI | ⏳ | |
| 9 | OpenAPI i domknięcie | ⏳ | |

## Środowisko lokalne
- PHP 8.4 (XAMPP). **PHP 8.6 nie działa z Laravelem 12**: E_WARNING o `create_sid()` w obsłudze sesji daje 500 przy pierwszym żądaniu, do tego dziesiątki deprecacji. Wymagane rozszerzenia: `pdo_pgsql`, `pgsql`, `intl`, `zip`, `mbstring`, `openssl`, `fileinfo`, `curl`.
- PostgreSQL 18 (bazy `cinepremium` i `cinepremium_test`); `btree_gist` tworzy migracja.
- Weryfikacja: `php artisan migrate:fresh --seed`, `php artisan test`, `vendor/bin/pint`.

## Faza 0 – dokumentacja
- PDF przeniesiony do `docs/spec/00–08`.
- Tablice decyzyjne z rozdz. 7 rozjechały się w PDF przez układ strony. Odtworzono je z treści i pseudokodu, który uznano za wiążący (`08-pspec.md`).

## Faza 1 – fundament
**Zrobione:** 15 encji z 2.4.4 w PostgreSQL (snake_case, FK RESTRICT, CHECK-i dziedzin, `EXCLUDE` seansów z 15 min przerwy, częściowy unikalny indeks rezerwacji, FK złożony order/screening, historia statusów tylko do dopisywania, niezmienna `payments.amount_pln`). Enumy z kodami i etykietami PL, modele z relacjami R1–R15, `OrderStateMachine` (Z14), jednolity format błędów, role, limity żądań, tokeny 24 h, CORS, `X-Request-Id`, seedery i fabryki. Usunięto stary kod MySQL/camelCase.

**Decyzje i obserwacje:**
- `EXCLUDE` liczy przedział na `starts_at AT TIME ZONE 'UTC'`, bo `timestamptz + interval` nie jest IMMUTABLE i nie może być w indeksie. Semantyka bez zmian.
- Przedział `[starts_at, ends_at + 15 min)` ma otwarty koniec, więc start dokładnie 15 min po końcu poprzedniego seansu jest dozwolony („minimalna 15-minutowa przerwa”, FR-ADM-04).
- Funkcje wyzwalaczy: `CREATE OR REPLACE`, bo `migrate:fresh` usuwa tabele, ale nie funkcje.
- Tabela techniczna `email_verification_tokens` (Z10) na jednorazowe tokeny potwierdzenia e-mail (FR-AUTH-15).
- `orders.expires_at = created_at + 17 min` wymuszone CHECK-iem.

**Weryfikacja:** 36 testów zielonych na PHP 8.4 + PostgreSQL 18, pełny rollback migracji działa.

## Faza 2 – repertuar
**Zrobione:** `CatalogService` (strona główna, wyszukiwanie, karta filmu, seanse filmu) i `HallService` (seans, plan sali, `isBookable`), zasoby API w camelCase, 6 publicznych endpointów (`docs/api/frontend-contract.md`).

**Decyzje i obserwacje:**
- Strona główna to jeden endpoint `GET /api/home`, zgodnie ze słownikiem danych: `strona_główna = (karta_filmu) + 0{karta_filmu}12 + 0{karta_filmu}3`. Zastępuje trzy osobne wywołania obecnego frontu.
- „Dziś” liczone w strefie kina Europe/Warsaw (`App\Support\CinemaClock`). Porównania czasu w UTC.
- Nadchodzące premiery pomijają filmy zarchiwizowane (`is_active = false`). PSPEC 2.0 nie wymienia tego warunku wprost, ale film zarchiwizowany nie jest już w ofercie (FR-ADM-03).
- Wyszukiwanie (FR-MOV-07) obejmuje aktywne filmy: `search` to fragment tytułu, `genre` to dokładny gatunek, obie wartości bez rozróżniania wielkości liter.
- Pusta lista seansów ma komunikat w `meta.message` (FR-SHW-03).
- Plan sali zwraca wymiary siatki i legendę stref (wielkości wyliczane z rekordów Seat) oraz flagę `bookable` (FR-RES-11).
- Zdarzenie `wizyta` (PSPEC 2.0) zostanie dodane w fazie 8 (analityka), bo wymaga `session_hash` i `duration_sec` od klienta.

**Weryfikacja:** 55 testów (w tym brak N+1 dla listy seansów), test dymny na danych z seedera.

## Faza 3 – konta i RODO
**Zrobione:** `AccountService` (rejestracja, logowanie, wylogowanie, reset hasła, potwierdzenie e-mail, edycja konta, eksport JSON/PDF, usunięcie konta, anonimizacja), 10 endpointów, polecenie `accounts:anonymize` w harmonogramie (co godzinę), maile kolejkowane bez zapisu statusu (Z6), adapter `PdfRenderer` ze sterownikiem fake.

**Decyzje i obserwacje:**
- Reset hasła wg słownika danych (`nowe_hasło = ciąg_tokenu + hasło + powtórzenie_hasła`, bez e-maila): własne jednorazowe tokeny zapisywane jako SHA-256 w tabeli technicznej `password_reset_tokens` (Z10). Ważność 60 min (dokumentacja nie podaje). Po zmianie hasła unieważniane są wszystkie sesje.
- Token potwierdzenia e-mail jest jednorazowy i bez terminu ważności (dokumentacja nie podaje). Tabela techniczna `email_verification_tokens`.
- Anonimizacja (FR-AUTH-14, Z11) obejmuje Klientów z `is_active = false` i `anonymized_at IS NULL`. Klient staje się nieaktywny wyłącznie przez usunięcie konta, a dezaktywacja z FR-ADM-06 dotyczy tylko personelu. Dzięki temu nie trzeba kolumny spoza 2.4.4.
- E-mail normalizowany do małych liter, więc unikalność i logowanie nie zależą od wielkości liter.
- Dezaktywowane konto: logowanie daje ten sam komunikat co złe dane (PSPEC 1.0), a istniejące tokeny są odrzucane (`Sanctum::authenticateAccessTokensUsing`).
- Edycja, eksport i usunięcie konta są tylko dla roli Klient (PSPEC 1.0). `GET /me` działa dla każdej roli, bo frontend potrzebuje roli.
- Zdarzenie `ClientRegistered` (F40) jest emitowane już teraz. Zapis do analityki dojdzie w fazie 8.
- `FakePdfRenderer` tworzy poprawny strukturalnie PDF z tekstu widoku Blade (polskie znaki transliterowane). Prawdziwy generator wyrenderuje ten sam widok.
- Konfiguracja PDF przemianowana na ogólną (`PDF_DRIVER`), bo obsługuje bilety i eksport RODO.

**Weryfikacja:** 79 testów (m.in. limit 6. logowania → 429, wygaśnięcie tokenu po 24 h, jednorazowość tokenów, anonimizacja z zachowaniem historii zamówień, poprawność struktury PDF).
