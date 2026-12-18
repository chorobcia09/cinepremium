# Dziennik prac – backend CinePremium

Plan faz: [`plan.md`](plan.md). Specyfikacja: [`../spec`](../spec/00-index.md). Kontrakt API: [`../api/frontend-contract.md`](../api/frontend-contract.md).
Gałąź robocza: `feature/backend-rebuild`. Każda faza ma osobny commit.

| Faza | Zakres | Status | Commit |
|---|---|---|---|
| 0 | Dokumentacja dla agentów (`docs/spec`, kontrakt, `backend/CLAUDE.md`) | ✅ | `5e9b9ac` |
| 1 | Fundament: schemat PostgreSQL, enumy, modele, maszyna stanów, infrastruktura HTTP, seedery | ✅ | `8eb3d7b`, `e93ff42` |
| 2 | 2.0 Repertuar, sale i pula (publiczne) | ✅ | `8106083` |
| 3 | 1.0 Konta i prawa RODO | ✅ | `6723261` |
| 4 | 4.0 Rezerwacje i 5.0 Płatności | ✅ | `1cbfc63` |
| 5 | 6.0 Bilety PDF i kontrola QR | ✅ | `8f2589b` |
| 6 | Panel administratora | ✅ | `b87bc18` |
| 7 | 3.0 Doradca AI | ✅ | `4021721` |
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

## Faza 4 – rezerwacje i płatności
**Zrobione:** `ReservationService` (4.1–4.4), `PaymentService` (5.1, 5.2), `OrderExpiryService` + `ExpireOrdersJob` (5.3, co minutę), `RefundService` (5.4), adapter `PaymentGateway` ze sterownikiem fake i symulatorem strony płatności, 12 endpointów (klient, webhooki, admin), maile (spóźniona wpłata, zwrot, odwołanie seansu), zdarzenia `OrderPaid`, `OrderCancelled`, `PurchaseStarted`.

**Decyzje i odstępstwa (poza tym, co wprost mówi dokumentacja):**
- **Kolejność blokad:** zawsze najpierw wiersz `Order`, potem `Payment`/`Refund`. Dzięki temu webhook, wygaszanie, anulowanie i zwroty nie powodują zakleszczeń. Seans przy składaniu zamówienia jest blokowany współdzielnie (`FOR SHARE`), więc nie da się go odwołać w trakcie zapisu.
- **Tablica 5.2, Reg3:** przywrócenie rezerwacji wygasłego zamówienia nie następuje dla **odwołanego seansu** (zamiast tego zwrot jak w Reg4). Dokumentacja tego nie rozstrzyga, ale płatne zamówienie na odwołany seans byłoby błędem.
- **Status płatności:** odrzucenie lub brak odpowiedzi przy rejestracji w bramce oznacza płatność jako `failed` (Nieudana). Powiadomienie ze statusem innym niż `success` też ustawia `failed` i nie zmienia zamówienia. PSPEC tego nie określa. Wpłata przez starą (porzuconą) próbę nadal opłaca zamówienie, bo pieniądze wpłynęły.
- **Podpis webhooków** liczy adapter (NFR-ROZ-01). Sterownik fake: SHA-384 z JSON `{sessionId, orderId, amount, currency, approvedAt, status, crc}` dla wpłaty i `{refundId, p24RefundId, status, crc}` dla zwrotu. Pola powiadomień: `sessionId, orderId, amount (grosze), approvedAt (ISO 8601), status ("success"), sign` oraz `refundId, p24RefundId, status, sign`. Prawdziwy sterownik P24 zaimplementuje własny schemat bez zmian w serwisach.
- **Adres IP operatora:** przy sterowniku fake pusta lista `P24_ALLOWED_IPS` oznacza tylko pętlę zwrotną. Webhooki są wyłączone z limitu 60 żądań/min (ruch operatora z kilku adresów).
- **Ponawianie zwrotu** planuje serwis (`attempt_count` < 3 → ponowne zadanie z opóźnieniem 5 min), a nie mechanizm prób kolejki. Wywołanie bramki odbywa się poza transakcją. Wyjątek bramki liczy się jak brak odpowiedzi.
- **Którą płatność zwracamy** przy anulowaniu: najwcześniej zatwierdzoną bez własnego zwrotu (druga wpłata ma zwrot `Podwójna_wpłata`, Z4). `refundStatus` zamówienia pokazuje zwrot inny niż podwójna wpłata, jeśli taki jest.
- **Odwołanie seansu** (`RefundService::handleScreeningCancelled`) jest gotowe i przetestowane. Wywoła je endpoint admina w fazie 6, po ustawieniu statusu seansu na Odwołany.
- **Endpointy admina z tabeli 5.3** (rejestr, ręczny zwrot, rozliczenie) zrobiono już tu, bo należą do procesu 5.4. W fazie 6 zostają wysyłki biletów (`/admin/ticket-deliveries`, ponowna wysyłka).
- Maile nie idą do kont dezaktywowanych ani zanonimizowanych. Wszystkie są w kolejce i wysyłane po zatwierdzeniu transakcji (`afterCommit`).
- Zdarzenia `OrderPaid` (F27.1) i `OrderCancelled` (F27.2) nie mają jeszcze słuchaczy: bilety i PDF dojdą w fazie 5, a `PurchaseStarted` (F22) i zdarzenie opłacenia (F42) w fazie 8.
- Tryby fake bramki dla zwrotów (`P24_FAKE_REFUND`): `auto` (domyślnie lokalnie, zwrot potwierdza się sam przez kolejkę), `manual` (testy, potwierdzenie z zewnątrz), `reject` (bramka odrzuca).
- Numer zamówienia: `CP-{rrmmdd}-{6 znaków}` (czas kina). Kwoty w API jako string z 2 miejscami.

**Weryfikacja:** 168 testów (m.in. cała tablica 4.1, 4.3, 5.2 po przypadku, granice 15:00 i 60 min, idempotencja webhooków, 3 próby zwrotu, brak N+1), losowa kolejność testów, **test współbieżności NFR-NIE-01 na 50 osobnych procesach PHP: dokładnie 1 sukces, 49 × 409, zero osieroconych rekordów**, oraz przejście całego procesu na żywo z prawdziwą kolejką (zamówienie → płatność → anulowanie → zwrot → mail).

## Faza 5 – bilety PDF i kontrola QR
**Zrobione:** `TicketService` (wystawianie, wysyłka z ponowieniami, anulowanie, wygaszanie, lista, PDF, ponowna wysyłka, statusy wysyłek) i `EntryControlService` (lista seansów, weryfikacja i wejście), słuchacze `OrderPaid` i `OrderCancelled`, `SendTicketsJob`, `TicketMaintenanceJob` (co minutę), mail `TicketsMail` z załącznikiem PDF i podsumowaniem, 7 endpointów (bilety klienta, PDF, ponowna wysyłka, skaner, wysyłki admina).

**Decyzje i odstępstwa (poza tym, co wprost mówi dokumentacja):**
- **Kody:** `ticket_code` = `TK-XXXXX-XXXXX` (alfabet bez 0/O/1/I, ok. 50 bitów entropii), treść QR = `CPTK1.` + kod, w bazie tylko `qr_code_hash` = SHA-256 treści (jak w słowniku). Treść jest wyliczana z kodu, więc PDF da się odtworzyć w każdej chwili, a ważność QR nie zależy od klucza aplikacji. Kod wpisany ręcznie jest normalizowany (wielkość liter, spacje, myślniki).
- **Wystawianie biletów jest odporne na awarie:** słuchacz `OrderPaid` jest kolejkowany z ponowieniami (10 s, 1, 5, 15 min), blokuje wiersz `Order` (zasada kolejności blokad) i jest idempotentny. Dodatkowo `tickets:maintain` co minutę wystawia brakujące bilety opłaconym zamówieniom na seanse, które się nie skończyły. Dzięki temu ani zerwany webhook, ani padnięty worker nie zostawią opłaconego zamówienia bez biletów.
- **Weryfikacja dwuetapowa** (FR-TCK-09): `verify` nic nie zmienia, `admit` robi `UPDATE … WHERE status = 'active'`. Przy wyścigu przegrany dostaje wynik „Już wykorzystany” z czasem pierwszego skanu (A4). Czas skanu zwracamy z bazy (zaokrąglony do sekundy), więc wszystkie stanowiska widzą to samo.
- **Rozszerzenie tablicy 6.0 (defensywne):** bilet Aktywny jest nieważny, jeśli zamówienie nie jest Opłacone albo seans już się skończył, nawet gdy harmonogram jeszcze nie zapisał nowego statusu. To samo zasada na liście „Moje bilety” (zakończony seans trafia do historii od razu, nie po minucie).
- Dla biletu na **inny seans** i dla nieznanego kodu odpowiedź jest taka sama i nie ujawnia danych cudzego biletu.
- **Ponowienia wysyłki (NFR-NIE-08):** pierwsza próba plus 3 ponowienia po 1, 5 i 15 min, potem `Błąd`. Ponawianie planuje serwis (opóźnione zadanie plus `next_attempt_at`), a próby liczy `attempt_count`. Bilety zostają Aktywne. Wysyłka do konta nieaktywnego lub zanonimizowanego kończy się od razu błędem `no_recipient`, bez ponowień. Nie ma osobnego „strażnika” dla zadań zgubionych przez kolejkę, bo `TicketDelivery` nie ma daty utworzenia (zgodnie z 2.4.4).
- **PDF:** widok Blade `pdf.tickets` renderowany przez adapter. Czasy w PDF i mailu są w czasie kina (Europe/Warsaw), API zwraca UTC. Sterownik fake wypisuje treść kodu QR tekstem. **Obraz QR ≥ 35 mm (NFR-UZY-07) dojdzie z prawdziwym generatorem PDF w fazie 9** (widok jest już przygotowany). PDF zawiera wszystkie bilety zamówienia, a nieaktywne są oznaczone „BILET NIEWAŻNY”.
- **Role:** PDF i ponowną wysyłkę obsługuje ten sam endpoint dla Klienta (tylko własne) i Administratora (dowolne), zgodnie z „ŻĄDANIE BILETÓW” w PSPEC. Skaner jest wyłącznie dla roli Obsługa wejścia (NFR-BEZ-07), Administrator go nie używa.
- **Z fazy 6 przeniesione tutaj:** `GET /admin/ticket-deliveries` i ponowna wysyłka (oba należą do procesu 6.0). W fazie 6 zostają sale, cennik, filmy, seanse i personel.
- Lista dzisiejszych seansów obejmuje wszystkie Zaplanowane seanse bieżącej doby kina (także już rozpoczęte), granice doby liczone w Europe/Warsaw.
- Zdarzenia `PurchaseStarted` i zdarzenie opłacenia nadal czekają na fazę 8 (analityka).

**Weryfikacja:** 212 testów w obu kolejnościach (m.in. cała tablica 6.0, granice doby kina, ponowienia 1/5/15 min, idempotencja sygnału, PDF i maila, bilety anulowane przez sygnał), **test równoległego skanu: 10 procesów PHP skanuje ten sam bilet, dokładnie 1 wpuszczenie, reszta „Już wykorzystany”**, test rezerwacji z fazy 4 nadal przechodzi na wspólnym mechanizmie procesów równoległych, oraz przebieg na żywo z prawdziwą kolejką (płatność → worker wystawia bilety i wysyła mail z PDF → skaner → zablokowane anulowanie po wejściu).

## Faza 6 – panel administratora
**Zrobione:** `HallLayoutService`, `PricingService`, `MovieAdminService`, `ScreeningAdminService` oraz metody kont personelu w `AccountService`, 19 endpointów `/admin/*` (sale i miejsca, cennik, filmy, seanse, personel), migracja odraczalnej unikalności siatki, zadanie naprawcze dla przerwanego odwołania seansu. Razem z fazami 4 i 5 panel ma komplet funkcji FR-ADM-01…06 (KPI i raport kasowy to faza 8).

**Decyzje i odstępstwa (poza tym, co wprost mówi dokumentacja):**
- **Układ sali:** zbiorczy `PUT /halls/{id}/seats` (miejsca rozpoznawane po rzędzie i numerze, całość atomowa) oraz `PATCH` pojedynczego miejsca. Zmiana puli lub strefy przy rezerwacji Zarezerwowane na przyszły seans → 409 (FR-ADM-01). Dodatkowo, z powodu 2.4.4 (klucze obce RESTRICT, historia rozliczeń 5 lat): miejsce z jakąkolwiek historią rezerwacji nie może być usunięte ani przemianowane (wyłącza się je z użytku), a zmiana samej pozycji na siatce jest zawsze dozwolona. Sali nie można usunąć (dokumentacja mówi tylko o tworzeniu i edycji).
- **Zamiana miejsc pozycjami** wymagała odroczonej unikalności `(hall_id, grid_row, grid_column)`: nowa, odwracalna migracja `…000400` zamienia ją na `DEFERRABLE INITIALLY IMMEDIATE` (to samo ograniczenie z 2.4.4, poza edycją zbiorczą nadal działa natychmiast).
- **Wyścig z klientem zamknięty po obu stronach:** admin blokuje wiersze miejsc i seansu do zapisu, a składanie zamówienia (faza 4) blokuje je do odczytu i **sprawdza ponownie** pulę, salę i strefę oraz **liczy cenę z aktualnej strefy**. Dzięki temu nie powstanie rezerwacja na właśnie wyłączone miejsce ani po nieaktualnej cenie.
- **Edycja seansu:** zmiana sali, godziny **i filmu** jest blokowana przy rezerwacjach (PSPEC wymienia salę i godzinę, ale zmiana filmu pod kupionymi biletami byłaby błędem). Blokada dotyczy rezerwacji Zarezerwowane (PSPEC 2.0), nie „sprzedanych biletów” z FR-ADM-04, więc obejmuje też zamówienia oczekujące. Nowy lub przesunięty seans musi zaczynać się w przyszłości, a film musi być aktywny (rozszerzenia).
- **Kolizja godzin** to 422 (błąd danych), blokada przez rezerwacje to 409 (konflikt stanu). Kontrola aplikacji ma za sobą ograniczenie EXCLUDE w bazie, które rozstrzyga wyścig dwóch zapisów.
- **Odwołanie seansu:** potwierdzenie wymagane tylko przy aktywnych zamówieniach. Po zmianie statusu proces 5.4 (faza 4) anuluje zamówienia, zleca zwroty i wysyła maile. Jeśli odwołanie zostanie przerwane po zmianie statusu, `orders:expire` (co minutę) dokończy je idempotentnie.
- **Filmy:** `DELETE` archiwizuje lub usuwa (PSPEC 2.0). Dodałem odtwarzanie z archiwum przez `isActive: true` w `PUT` (rozszerzenie). **Archiwizacja filmu nie odwołuje jego przyszłych seansów**, więc takie seanse zostają w `GET /movies/{id}/screenings` i nadal są do kupienia. Dokumentacja tego nie rozstrzyga. Czy blokować archiwizację filmu z przyszłymi seansami albo odwoływać je automatycznie? Do Twojej decyzji.
- **Personel:** hasło początkowe bez powtórzenia (zgodnie z `konto_personelu`), bez wymuszonej zmiany hasła (brak kolumny w 2.4.4). Zabezpieczenia spoza dokumentacji: nie można dezaktywować własnego konta ani ostatniego aktywnego administratora. Brak ponownej aktywacji konta (dokumentacja mówi tylko o dezaktywacji). Personel nie jest anonimizowany.
- **Błąd znaleziony testami i naprawiony:** czas z żądania z przesunięciem strefy (`18:00+01:00`) zapisywał się jako 18:00 UTC, bo Eloquent zapisuje czas ścienny obiektu Carbon. Wszystkie czasy z zewnątrz przechodzą teraz przez `CinemaClock::parseUtc()` (panel seansów, filtry listy oraz czas zatwierdzenia wpłaty z webhooka Przelewy24, na wypadek czasu z przesunięciem).
- Parametry logiczne w query stringu (`?active=false`) przyjmują tekst `true/false/1/0`, bo reguła `boolean` Laravela akceptuje tylko `1/0`.
- Błędy 409 z blokad miejsc mają `errors.seats` (etykiety), co jest drobnym rozszerzeniem formatu błędu (poza 422).

**Weryfikacja zgodności `docs/spec` z PDF (na prośbę użytkownika):** identyfikatory FR/NFR/CB/Z/R/K/PSPEC pokryte w 100% (maszynowo). Diagramy ERD, stanów, architektury i DFD 5.0 oraz tablice decyzyjne 4.1/4.3/5.2/6.0 porównane wizualnie z renderami stron, zgodne. Pliki są skrócone względem PDF, co opisuje sekcja „Wierność względem PDF” w `00-index.md`. Niesprawdzone wizualnie: DFD poziomu 0 i 1 oraz 4.0.

**Weryfikacja:** 291 testów (w tym cały dostęp do 25 endpointów admina dla gościa, klienta, biletera i dezaktywowanego admina, granice kolizji 14/15 min, blokady przy rezerwacjach, zamiana miejsc, wyścig admin–klient, odwołanie seansu z mailami i zwrotami), losowa kolejność, test równoległego zapisu kolidujących seansów na 8 procesach (dokładnie 1 sukces), przebieg na żywo.

## Środowisko: zmiana bazy w `.env` (18.12.2026)
Przed fazą 7 użytkownik przełączył `backend/.env` na chmurową bazę Aiven PostgreSQL. Testy (`RefreshDatabase`, `TRUNCATE`) kasują tabele, więc nie mogą na niej działać. **Zabezpieczenia:** `phpunit.xml` wymusza `DB_HOST=127.0.0.1`, a `tests/TestCase.php` (hook `setUpTraits`, przed `RefreshDatabase`) odmawia startu na hoście spoza tego komputera albo na bazie, której nazwa nie kończy się na `_test`. Dane logowania do lokalnej bazy testowej są w `backend/.env.testing` (poza repozytorium; PHPUnit ustawia `APP_ENV=testing`, więc Laravel czyta ten plik zamiast `.env`). Komendy `migrate:fresh` i seedery nadal biorą bazę z `.env`, czyli z chmury.

## Faza 7 – doradca filmowy AI
**Zrobione:** `AdvisorService` (otwarcie, historia, reset, kliknięcie, odpowiedź), `RepertoireProvider`, `ConversationStore`, `AdvisorReply` (strumień zdarzeń), `PiiScrubber`, stała instrukcja `AdvisorPrompt`, adapter `LlmClient` z `FakeLlmClient`, 5 endpointów `/advisor/sessions/*`, limity (20 wiadomości/min na rozmowę, 10 otwarć/min z adresu), zdarzenia `AdvisorChatOpened` i `AdvisorRecommendationClicked`.

**Decyzje i odstępstwa (poza tym, co wprost mówi dokumentacja):**
- **Adapter** zwraca fragmenty (`LlmChunk`): tekst albo rekomendacja (`screeningId` + uzasadnienie). Interpretacja formatu dostawcy (np. wywołanie narzędzia) należy do adaptera. Serwis sprawdza rekomendacje z repertuarem użytym w zapytaniu (FR-AI-03): pomija nieistniejące, odwołane, powtórzone i ponad limit 3, a tytuł, salę i godzinę bierze z bazy, nie od modelu.
- **Awaria dostawcy (NFR-NIE-07):** serwis pobiera pierwszy fragment, zanim zacznie odpowiedź. Błąd lub pusta odpowiedź daje zwykłe `503` z `fallback` (wyszukiwarka repertuaru), a awaria w trakcie strumienia kończy go zdarzeniem `error`. Wiadomość i odpowiedź zapisujemy w historii dopiero po udanym zakończeniu, więc ponowienie nie dubluje wpisów (PSPEC mówi o dopisaniu wiadomości przed wywołaniem, ale przy awarii zostawiałoby to wiadomość bez odpowiedzi).
- **Historia (Z9, NFR-DAN-04):** w pamięci podręcznej (nie w bazie), bezwzględnie 24 h od otwarcia rozmowy (aktywność nie przedłuża), najwyżej 30 ostatnich wiadomości, modelowi trafia 20 ostatnich. Identyfikator rozmowy to 40 losowych znaków szesnastkowych.
- **Prywatność:** serwis nie zna użytkownika, więc dane konta nie mogą trafić do dostawcy. Z treści wiadomości maskujemy adresy e-mail i ciągi co najmniej 9 cyfr (telefon, PESEL, karta) przed zapisem i wysłaniem (rozszerzenie: dokumentacja mówi o danych konta, a tekst wolny to dodatkowa warstwa). Adaptery nie mogą logować treści zapytań i odpowiedzi.
- **Separacja instrukcji (NFR-BEZ-10):** instrukcja systemowa jest stałą, a tekst z czatu trafia wyłącznie jako wiadomości użytkownika. Test sprawdza, że próba „zignoruj instrukcje” nie zmienia instrukcji.
- **Repertuar dla modelu (F15):** aktywne, już wyświetlane filmy z Zaplanowanymi seansami w najbliższych 7 dniach i **z wolnymi miejscami w puli online** (doradca nie poleca wyprzedanych seansów). Najwyżej 25 filmów po 6 seansów, cache 60 s, stała liczba zapytań. Oprócz pól z słownika (tytuł, gatunek, czas, seanse z salą i godziną) przekazujemy ocenę, opis (200 znaków) i liczbę wolnych miejsc, bo poprawiają uzasadnienia. Jest to superset słownika, bez danych osobowych.
- **Blokada rozmowy:** jedna wiadomość naraz (`409` przy drugiej). Blokada zwalnia się po końcu strumienia, także przy awarii i rozłączeniu klienta.
- **Limit wiadomości** jest liczony na rozmowę (NFR-BEZ-10). Żeby nie dało się go ominąć zakładaniem sesji, otwieranie rozmów ma osobny limit 10/min z adresu, a obowiązuje też ogólny limit 60/min.
- **Zdarzenia analityczne:** otwarcie czatu i kliknięcie rekomendacji są emitowane teraz (F17), zapis do KPI dojdzie w fazie 8. Kliknięcie liczy się tylko dla rekomendacji z tej rozmowy, żeby nie zawyżać skuteczności doradcy.
- **Fake dostawcy:** reguły słów kluczowych (gatunek, towarzystwo, pora dnia, odmowa tematów spoza kina, pytania pomocnicze raz na rozmowę). Prawdziwy model (np. Claude przez narzędzie rekomendacji) dojdzie w fazie 9 bez zmian w serwisach.
- Obciążenie 40 równoległych rozmów (NFR-WYD-07) wymaga prawdziwego dostawcy, więc zostaje do testu obciążeniowego w fazie 9. Narzut samego backendu: pierwszy fragment w ok. 0,7 s na zimnym serwerze lokalnym.

**Błąd znaleziony testami (faza 6) i naprawiony:** przy równoległym zapisie kolidujących seansów jednej sali PostgreSQL potrafił wykryć zakleszczenie przy sprawdzaniu ograniczenia `EXCLUDE` (SQLSTATE 40P01), a admin dostawał 500 zamiast 422. Zapisy seansów jednej sali są teraz szeregowane blokadą wiersza sali (w stałej kolejności), a transakcja ponawia się przy zakleszczeniu. Test powtórzony 50 razy (do 16 procesów), bez porażek.

**Weryfikacja:** 318 testów w obu kolejnościach (m.in. format SSE, repertuar z wszystkimi wykluczeniami, walidacja rekomendacji, awarie przed i w trakcie strumienia, blokada, limity, 24 h, maskowanie danych, brak danych konta w zapytaniu, pytania pomocnicze i odmowy), oraz przebieg na żywo przez prawdziwy serwer HTTP (fragmenty co ok. 60 ms, rekomendacje, 429 przy 21. wiadomości).

## Faza 8 – analityka i KPI (proces 7.0) · commit 58ed63c
**Zrobione:** `AnalyticsService`, `BoxOfficeReportService`, listener `RecordAnalyticsEvents` (rejestracja F40, start zakupu F22, opłacenie F42, otwarcie i kliknięcie AI F17), `POST /analytics/events` (wizyta F41), `GET|PUT /admin/box-office-reports`, `GET /admin/kpi`.

**Decyzje i odstępstwa:**
- **session_hash:** `SHA-256(HMAC(APP_KEY, data UTC) + '|' + identyfikator sesji)`. Identyfikator to losowy napis z nagłówka `X-Analytics-Session` (generuje front), serwer go nie zapisuje. Zdarzenia z doradcy używają identyfikatora rozmowy, a zdarzenia bez nagłówka dostają losowy hash (brak powiązania, ale zakup nie jest blokowany).
- **Opłacenie (F42):** PSPEC mówi o zdarzeniu przy powrocie klienta z czasem od startu zakupu. Webhook P24 nie zna sesji przeglądarki, więc przy starcie zakupu zapisujemy w pamięci podręcznej (3 h, bez PII) parę {hash sesji, czas startu} pod numerem zamówienia, a zdarzenie `paid` powstaje przy sygnale opłacenia z tym samym hashem i czasem zakupu. Bez wpisu w pamięci zdarzenie nie ma czasu i nie wchodzi do średniej. Konsekwencja soli dziennej: zakup dokończony po północy UTC nadal ma hash z dnia startu, ale wizyta z następnego dnia będzie innym hashem.
- **Front wysyła tylko `visit`**, pozostałe zdarzenia zapisuje serwer (inaczej AI i zakupy liczyłyby się podwójnie). Plan wspominał o `ai_open/ai_click` z frontu, to zmiana względem planu, zgodna z F17 (zdarzenia z procesu 3.0).
- **Błąd analityki nie przerywa procesu** (zapis w try/catch, ostrzeżenie w logu bez PII).
- **KPI wg PSPEC 7.0:** okres w dniach kina; bilety online = rezerwacje zamówień Opłacone/Zrealizowane utworzonych w okresie; udział online tylko z dni z raportem kasowym; konwersja = distinct sesje `paid` / distinct sesje `visit`; czas zakupu tylko ze zdarzeń z `duration_sec`; mianownik 0 → `brak danych`. Zwrócone ułamki 0–1.
- Raport kasowy: poprawa nie zmienia `entered_by_id`; wyścig dwóch pierwszych zapisów kończy się UNIQUE i jest ponawiany jako poprawka.

**Weryfikacja:** 330 testów, 2254 asercje (12 nowych: zdarzenia i hash z solą, walidacja, rejestracja→start→opłacenie z czasem 95 s, doradca, role, upsert, wartości ujemne, KPI z danymi liczonymi ręcznie i bez danych).

## Faza 9 – dokumentacja API (OpenAPI) · commit a448e73
**Zrobione:** `dedoc/scramble` (OpenAPI 3.1, UI pod `/docs/api`, JSON pod `/docs/api.json`), schemat bezpieczeństwa Bearer, opis API, gate `viewApiDocs` (otwarte poza produkcją), test `ApiDocumentationTest` sprawdzający, że **każda** trasa `api/*` ma operację w dokumencie (66 z 66), zamiana adnotacji testu na atrybut `#[DataProvider]`.

**Decyzje i uwagi:**
- Dokumentacja jest generowana z kodu, więc nie rozjeżdża się z implementacją. `frontend-contract.md` zostaje źródłem reguł biznesowych i przykładów.
- Trzy zasoby przyjmujące tablice (`SeatPlan`, `AuthToken`, `HallDetail`) mają w OpenAPI mniej szczegółowy schemat odpowiedzi (ostrzeżenie JR001); struktura odpowiedzi jest opisana w kontrakcie.
- **Nie zrobione, wymaga zgody i kluczy użytkownika:** prawdziwe sterowniki (Przelewy24 sandbox, SMTP, PDF z QR, model językowy) oraz test obciążeniowy 40 równoległych rozmów AI (NFR-WYD-07). Interfejsy i konfiguracja `config/services.php` są gotowe, więc dojdą bez zmian w serwisach.
- `composer audit` zgłasza 3 ostrzeżenia: `laravel/pint` (narzędzie deweloperskie) i dwa dla `symfony/yaml` (zależność pośrednia). Do przejrzenia przy aktualizacji zależności.

**Weryfikacja:** 332 testy, 2259 asercji.

## Audyt zgodności z PDF (18.12.2026, po fazie 9)
**Metoda:** świeża ekstrakcja tekstu z PDF (`pdftotext -enc UTF-8`) i porównanie maszynowe oraz ręczne:
1. Wszystkie cytaty „…” z PDF (81) obecne w `docs/spec`; komunikaty i etykiety z PDF występują w kodzie (siedem „braków” to artefakty układu kolumn PDF albo napisy interfejsu, nie API).
2. Schemat bazy z działającego PostgreSQL (`information_schema`, `pg_constraint`, `pg_indexes`) porównany kolumna po kolumnie z tabelą 2.4.4: typy, NULL, UNIQUE, CHECK, FK `ON DELETE RESTRICT`, indeksy, EXCLUDE, indeks częściowy rezerwacji, FK złożony. **Zgodny.**
3. Każda liczba z jednostką (minuty, limity, SLA itd.) z PDF sprawdzona w spec (22 „braki” to odmiany gramatyczne albo wartości, które są w spec w innej formie).
4. PSPEC 1.0–7.0, tablice 4.1/4.3/5.2/6.0 i punkty końcowe 5.3 przeczytane z PDF i porównane z kodem.
5. DFD poziomu 0, 1 (część 1) i 4.0 poziomu 2 porównane wizualnie z renderem stron: wszystkie przepływy K1–K14, F1–F17, F36–F42, F18–F22, F43 zgodne (wcześniej niesprawdzone).

**Znalezione niezgodności i poprawki:**
- **NFR-DAN-05 / 5.1 Komponenty (Harmonogram):** brakowało anonimizacji danych rozliczeniowych po 5 latach. Dodane `AccountService::anonymizeExpiredBillingData()` w poleceniu `accounts:anonymize` (co godzinę): Klient, którego **ostatnie** zamówienie jest starsze niż `BILLING_RETENTION_YEARS` (5), zostaje zanonimizowany i dezaktywowany; zamówienia i płatności zostają (Z11). Interpretacja: PDF mówi tylko „po 5 latach automatyczna anonimizacja”, więc liczymy od ostatniego zamówienia, żeby nie anonimizować aktywnych klientów.
- **NFR-BEZ-08:** brakowało wymuszenia HTTPS i HSTS. Dodany `SecureTransport` (włączany `FORCE_HTTPS`, domyślnie w produkcji): HTTP → 301 (metody bezpieczne) lub 400, odpowiedź HTTPS ma `Strict-Transport-Security`; `TRUSTED_PROXIES` dla load balancera. TLS 1.2+ i SPF/DKIM/DMARC to konfiguracja serwera i DNS, poza kodem.
- **6.4 `ticket_count`:** limit w raporcie kasowym był 1 000 000 zamiast 2 147 483 647. Poprawione.

**Świadome odstępstwa i rozszerzenia (nie błędy, ale nie są 1:1 co do litery):**
- Zapowiedzi (FR-MOV-03) pomijają filmy zarchiwizowane (`is_active = false`); PSPEC 2.0 filtra `is_active` dla zapowiedzi nie podaje.
- Seans można dodać lub zmienić tylko na przyszłość oraz nie na zarchiwizowany film (PSPEC 2.0 wymaga tylko `starts_at < ends_at` i braku kolizji).
- Przerwa 15 min jest przedziałem półotwartym `[start, koniec + 15 min)`: następny seans może zacząć się dokładnie 15 min po końcu (FR-ADM-04: „minimalna 15-minutowa przerwa”). PDF zapisuje przedział nawiasem domkniętym, co wprost czytane wykluczałoby dokładnie 15 min.
- Zdarzenie „opłacenie” powstaje przy sygnale opłacenia (webhook), a nie przy powrocie klienta; czas zakupu bierzemy z pamięci podręcznej (faza 8).
- KPI zwraca `value: null` + `display: "brak danych"` zamiast samego napisu w polu liczbowym (typowanie JSON).
- Kody w API po angielsku z polskimi etykietami (`statusLabel`), zgodnie z decyzją użytkownika.

**Niezmierzone (wymagają środowiska, nie kodu):** wydajność NFR-WYD-01/02/07/09 i obciążenie NFR-SKA-03, pokrycie testami NFR-UTR-03 (brak pcov/xdebug), CI blokujące merge NFR-UTR-04, kopie zapasowe i alerty 5xx NFR-NIE-06/09, SPF/DKIM/DMARC. Prawdziwe sterowniki P24, poczty, PDF z kodem QR ≥ 35 mm i modelu AI są nadal fake.

**Weryfikacja:** 337 testów, 2289 asercji (nowe: anonimizacja po 5 latach z przypadkami granicznymi i idempotencją, ograniczenie zgody RODO w bazie, HSTS i HTTPS).

## Prawdziwy generator PDF (18.12.2026)
**Zrobione:** sterownik `dompdf` (`App\Integrations\Dompdf\DompdfRenderer`) za interfejsem `PdfRenderer`, wybierany `PDF_DRIVER=dompdf`. Szablony `pdf/tickets` i `pdf/personal-data` mają pełny układ (czcionka DejaVu Sans z polskimi znakami). Bilet zawiera kod QR, plakat (jeśli się pobierze), dane seansu, miejsce, strefę i kod do wpisania ręcznie. Bilet nieaktywny ma czerwony pasek „BILET NIEWAŻNY”.

**Decyzje:**
- **Kod QR jako SVG** (`endroid/qr-code`, `SvgWriter`): wektorowy, ostry w druku, nie wymaga GD. Bok **38 mm** (wymóg dokumentacji: ≥ 35 mm, stała `QrImage::QR_SIZE_MM`). Treść: `CPTK1.<ticket_code>`, taka sama jak w `qrContent` w API. Sprawdzone: render strony do obrazu i odczyt kodu detektorem QR (OpenCV) zwraca dokładnie tę treść; zmierzony bok 38,0 mm.
- **Plakat** pobiera `PosterImage` z limitem 4 s i 2 MB, tylko PNG/JPEG i tylko gdy jest rozszerzenie GD. Brak plakatu nie blokuje biletu. Dompdf ma wyłączone zasoby zdalne i PHP w szablonach (bezpieczeństwo), obrazy idą jako data URI.
- Pamięć podręczna czcionek i pliki tymczasowe dompdf są w `storage/app/dompdf` (w kontenerze `vendor` jest tylko do odczytu).
- Sterownik `fake` zostaje (testy, szybkie środowiska); szablony działają z obydwoma.
- Dockerfile ma teraz rozszerzenie `gd`; na Render ustawione `PDF_DRIVER=dompdf` w `render.yaml`.

**Nie sprawdzone:** budowanie obrazu Dockera z `gd` (brak Dockera lokalnie), pobieranie plakatów na Render (lokalny PHP nie ma GD; plakaty w danych testowych to SVG z placehold.co, więc i tak byłyby pominięte), wygląd maila z załącznikiem.

## Testy na GitHubie, CI (18.12.2026)
**Zrobione:** `.github/workflows/ci.yml` (job `backend` i `frontend`), `.github/scripts/coverage-gate.php`. NFR-UTR-04 („każda zmiana uruchamia testy”) i NFR-UTR-02 (styl, 0 błędów w CI) są teraz realizowane automatycznie. Blokadę merge'a trzeba jeszcze włączyć w ustawieniach repozytorium (*Settings → Branches → Branch protection → Require status checks*).

**Pomiar pokrycia lokalnie (pcov, wszystkie testy):** linie 96,5%, metody 89,9%; rezerwacje 99,1%, płatności i zwroty 95,9% (cel NFR-UTR-03: ≥ 80% i całość ≥ 60%). Bramka w CI: **80%** instrukcji w `app/`, żeby wychwycić regres, ale nie blokować drobnych zmian.

**Decyzje:**
- Baza testowa to kontener `postgres:16` z jednorazowym hasłem; `tests/TestCase.php` nadal odmawia startu na hoście innym niż localhost, więc CI nigdy nie dotknie bazy w chmurze. `APP_KEY` jest losowany w każdym przebiegu.
- Testy PDF używają `Http::fake` i `preventStrayRequests`, żeby nie łączyć się z internetem (pobieranie plakatów). Testy `PosterImageTest` wymagają rozszerzenia GD, więc lokalnie (XAMPP bez GD) są pomijane, a w CI (GD włączone) się wykonują.
- Frontend sprawdza tylko build; testy jednostkowe frontendu są stare i nie są uruchamiane.

**Niezweryfikowane lokalnie:** sam przebieg na GitHub Actions (Linux, PHP 8.4 z pcov, wolniejsze maszyny) oraz testy `PosterImageTest`. Pierwszy przebieg może ujawnić różnice środowiska.

**Błąd znaleziony przez pierwszy przebieg CI:** domyślny język aplikacji w `config/app.php` był `en` i polski włączał dopiero `APP_LOCALE=pl` z pliku `.env`. Na środowisku bez tej zmiennej (CI, **Render**) komunikaty walidacji przy polach były po angielsku („The email field is required.”), mimo że dokumentacja wymaga komunikatów po polsku. Poprawka: `config('app.locale')` domyślnie `pl`, a `phpunit.xml` ustawia `APP_LOCALE=pl`. Sprawdzone bez jakiegokolwiek `APP_LOCALE` w środowisku i plikach `.env`.
