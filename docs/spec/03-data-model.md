# 2.4–2.5 Model danych i interfejsy zewnętrzne

## Zasady ogólne (2.4.4)
- PostgreSQL. Tabele mają angielskie nazwy w liczbie mnogiej, kolumny są odpowiednikami atrybutów.
- PK `bigint` z autonumeracją, **wyjątek: `pricing_zones` z PK `zone_code`**.
- Czas `timestamptz` w UTC (NFR-NIE-04).
- **Wszystkie FK `ON DELETE RESTRICT`**: dane rozliczeniowe są przechowywane 5 lat (NFR-DAN-05), a ofertę się archiwizuje (FR-ADM-03).
- `EXCLUDE` dla seansów wymaga `btree_gist`.
- **Bez kolumn technicznych frameworka (np. `updated_at`)**. W tabelach są tylko kolumny wymienione poniżej.
- Schemat zmieniają odwracalne migracje (NFR-UTR-05).
- Koszyk nie jest encją (żyje w przeglądarce). Historia czatu AI jest w cache (Z9). Tabele techniczne (tokeny, reset hasła, kolejka, migracje) są poza modelem (Z10). E-maile o zwrocie, spóźnionej wpłacie i resecie hasła nie mają statusu w bazie (Z6).

## Encje (15) i magazyny
| Magazyn | Encje |
|---|---|
| D1 Użytkownicy | User |
| D2 Repertuar, sale, miejsca, cennik | Movie, Screening, PricingZone, agregat Hall (Hall, Seat) |
| D3 Zamówienia, rezerwacje, zwroty | agregat Order (Order, Reservation, Payment, Refund, OrderStatusHistory) |
| D4 Bilety | Ticket, TicketDelivery |
| D5 Zdarzenia KPI i raporty kasowe | AnalyticsEvent, BoxOfficeReport |

## Relacje
| Nr | Relacja | Kard. | FK | Reguła |
|---|---|---|---|---|
| R1 | User → Order | 1:0..N | orders.user_id | zamówienie składa zalogowany Klient; konta się nie usuwa, tylko anonimizuje |
| R2 | Screening → Order | 1:0..N | orders.screening_id | zamówienie dotyczy jednego seansu |
| R3 | Order → Reservation | 1:1..10 | reservations.order_id | 1–10 miejsc, zapisywanych razem z zamówieniem |
| R4 | Screening → Reservation | 1:0..N | reservations.screening_id; **FK1 złożony (order_id, screening_id) → orders(id, screening_id)** | kolumna potrzebna do indeksu częściowego |
| R5 | Seat → Reservation | 1:0..N | reservations.seat_id | najwyżej jedna rezerwacja Zarezerwowane na seans |
| R6 | Reservation → Ticket | 1:0..1 | tickets.reservation_id UNIQUE | bilet dla rezerwacji opłaconego zamówienia |
| R7 | Order → Payment | 1:1..N | payments.order_id | każda próba zapłaty to osobna transakcja P24 |
| R8 | Payment → Refund | 1:0..1 | refunds.payment_id UNIQUE | zwrot dotyczy zatwierdzonej płatności |
| R9 | Order → TicketDelivery | 1:0..N | ticket_deliveries.order_id | ponowna wysyłka tworzy nowy rekord |
| R10 | Movie → Screening | 1:0..N | screenings.movie_id | film z seansami tylko archiwizowany |
| R11 | Hall → Screening | 1:0..N | screenings.hall_id | seanse w sali nie nakładają się |
| R12 | Hall → Seat | 1:0..N | seats.hall_id | |
| R13 | PricingZone → Seat | 1:0..N | seats.zone_code | cena z strefy |
| R14 | User → BoxOfficeReport | 1:0..N | box_office_reports.entered_by_id | raport wprowadza Administrator |
| R15 | Order → OrderStatusHistory | 1:1..N | order_status_history.order_id | pierwszy wpis przy utworzeniu |

## Tabele, kolumny i ograniczenia
(`NULL` = kolumna opcjonalna; pozostałe kolumny są NOT NULL)

### users
`id bigint` · `first_name varchar(255)` · `last_name varchar(255)` · `email varchar(255)` · `password_hash varchar(255)` · `role varchar(20)` · `is_active boolean` · `gdpr_consent_at timestamptz NULL` · `email_verified_at timestamptz NULL` · `anonymized_at timestamptz NULL`
- UNIQUE(email). role ∈ {Klient, Obsługa_wejścia, Administrator}.
- `gdpr_consent_at` NOT NULL dla roli Klient (zgoda przy rejestracji, FR-AUTH-01). Dla personelu (FR-ADM-06) może być pusty.
- Po anonimizacji: `email = "anon-{id}@anonim.invalid"`, `first_name = last_name = "Anonim"`, `is_active = false` (FR-AUTH-14).
- password_hash: bcrypt, koszt ≥ 12 (60 znaków).

### halls
`id bigint` · `name varchar(100)`
- UNIQUE(name). Układ sali wynika z położenia miejsc na siatce (`seats.grid_row`, `seats.grid_column`). Pola siatki bez miejsca to przejścia i rzędy bez miejsc. Dostępność wynika z rekordów Seat (NFR-ROZ-03).

### seats
`id bigint` · `hall_id bigint` · `row_label varchar(3)` · `seat_number smallint` · `grid_row smallint` · `grid_column smallint` · `zone_code varchar(10)` · `pool_status varchar(20)`
- UNIQUE(hall_id, row_label, seat_number), UNIQUE(hall_id, grid_row, grid_column). grid_row > 0, grid_column > 0 (1–999). seat_number 1–999. row_label: 1–3 litery lub cyfry.
- zone_code → pricing_zones. pool_status ∈ {Online, Zablokowane_kasa, Wyłączone}.
- **Zmiana puli lub strefy przy aktywnej rezerwacji na przyszły seans jest blokowana** (FR-ADM-01).

### movies
`id bigint` · `title varchar(255)` · `description text` · `genre varchar(100)` · `duration_min smallint` · `rating numeric(3,1)` · `release_date date` · `poster_url varchar(500)` · `banner_url varchar(500)` · `trailer_url varchar(500)` · `featured_image_url varchar(500) NULL` · `is_active boolean`
- duration_min > 0 (1–999). rating 0,0–10,0 (Z13).
- Fizycznie można usunąć tylko film bez seansów. Film z seansami jest archiwizowany (`is_active = false`) (Z12).

### screenings
`id bigint` · `movie_id bigint` · `hall_id bigint` · `starts_at timestamptz` · `ends_at timestamptz` · `status varchar(15)`
- starts_at < ends_at. status ∈ {Zaplanowany, Odwołany}.
- **`EXCLUDE USING gist`** zabrania nakładania się przedziałów `[starts_at, ends_at + 15 min]` seansów **Zaplanowanych** w jednej sali (FR-ADM-04; odwołane nie biorą udziału, Z13).
- Indeksy (hall_id, starts_at), (movie_id, starts_at) (NFR-WYD-06).

### pricing_zones
`zone_code varchar(10) PK` · `current_price_pln numeric(8,2)`
- zone_code ∈ {Normalny, Premium, VIP}. Cena > 0 (0,01–99 999,99). Wartości początkowe 25,00 / 35,00 / 50,00 z migracji startowej.

### orders
`id bigint` · `order_number varchar(20)` · `user_id bigint` · `screening_id bigint` · `status varchar(40)` · `created_at timestamptz` · `expires_at timestamptz`
- UNIQUE(order_number). **UNIQUE(id, screening_id)** jako cel FK1 z R4.
- **Kwota zamówienia nie jest przechowywana.** Serwer wylicza ją jako sumę `unit_price_pln` rezerwacji (NFR-BEZ-05).
- `expires_at = created_at + 17 min`. status ∈ 9 statusów z 2.3, zmieniany tylko przejściami z tabeli przejść i w tej samej transakcji co wpis OrderStatusHistory (Z14).
- Czas opłacenia to `approved_at` płatności, która opłaciła zamówienie.
- Indeksy (user_id), (status, expires_at).

### order_status_history
`id bigint` · `order_id bigint` · `from_status varchar(40) NULL` · `to_status varchar(40)` · `changed_by varchar(15)` · `changed_at timestamptz`
- from/to ∈ 9 statusów. Para (from, to) musi być przejściem z tabeli przejść. `from_status IS NULL` tylko dla pierwszego wpisu (to = Oczekujące na płatność).
- changed_by ∈ {Klient, Administrator, System, Przelewy24}, **bez FK do User**, żeby anonimizacja nie zmieniała historii.
- Wpisy tylko dopisywane (Z14). Indeks (order_id, changed_at).

### payments
`id bigint` · `order_id bigint` · `p24_session_id varchar(100)` · `p24_order_id bigint NULL` · `amount_pln numeric(10,2)` · `status varchar(15)` · `created_at timestamptz` · `approved_at timestamptz NULL` · `notification_count smallint`
- UNIQUE(p24_session_id), UNIQUE(p24_order_id).
- `amount_pln` = suma `unit_price_pln` rezerwacji w chwili rejestracji transakcji, czyli kwota przekazana do P24. **Niezmienna po zapisie** (NFR-BEZ-05).
- status ∈ {Rozpoczęta, Zatwierdzona, Nieudana, Porzucona}.
- `approved_at` = czas zatwierdzenia po stronie P24 i **rozstrzyga o ważności wpłaty**.
- Powtórzone powiadomienie zwiększa tylko `notification_count` (Z2). Indeks (order_id).

### reservations
`id bigint` · `order_id bigint` · `screening_id bigint` · `seat_id bigint` · `unit_price_pln numeric(8,2)` · `status varchar(15)`
- **FK1 (order_id, screening_id) → orders(id, screening_id)**. UNIQUE(order_id, seat_id) (FR-RES-03).
- **Unikalny indeks częściowy (screening_id, seat_id) WHERE status = Zarezerwowane.**
- Przynależność miejsca do sali seansu jest kontrolowana w transakcji rezerwacji (FR-RES-02).
- unit_price_pln = cena strefy z chwili zakupu. status ∈ {Zarezerwowane, Anulowane}.

### tickets
`id bigint` · `reservation_id bigint` · `ticket_code varchar(20)` · `qr_code_hash char(64)` · `status varchar(15)` · `scanned_at timestamptz NULL`
- UNIQUE(reservation_id), UNIQUE(ticket_code), UNIQUE(qr_code_hash).
- status ∈ {Aktywny, Wykorzystany, Wygasły, Anulowany}.
- Zmiana na Wykorzystany przez `UPDATE … WHERE status = Aktywny`, co blokuje podwójne wejście przy równoległych skanach (FR-TCK-09).
- qr_code_hash = SHA-256 treści kodu QR (sama treść nie jest przechowywana).

### refunds
`id bigint` · `payment_id bigint` · `reason varchar(25)` · `status varchar(15)` · `p24_refund_id varchar(100) NULL` · `attempt_count smallint` · `completed_at timestamptz NULL`
- UNIQUE(payment_id), UNIQUE(p24_refund_id).
- **Kwota zwrotu nie jest przechowywana**: zawsze równa `payment.amount_pln`.
- reason ∈ {Anulowanie_klienta, Odwołanie_seansu, Spóźniona_wpłata, Podwójna_wpłata, Ręczny_admin}. status ∈ {Zlecony, Zrealizowany, Nieudany}. Najwyżej 3 próby (Z5).
- Status zwrotu jest źródłem prawdy. Status zamówienia (Zwrot zrealizowany / Zwrot nieudany) zmienia się w tej samej transakcji, **z wyjątkiem** zwrotów podwójnej wpłaty (Z4) i wpłaty za zamówienie anulowane przed płatnością (PSPEC 5.2).

### analytics_events
`id bigint` · `session_hash char(64)` · `event_type varchar(20)` · `duration_sec integer NULL` · `created_at timestamptz`
- event_type ∈ {wizyta, rejestracja, start_zakupu, opłacenie, otwarcie_ai, kliknięcie_ai}. duration_sec 0–86 400.
- **Brak FK i danych osobowych** (NFR-DAN-01). session_hash liczony z solą zmienianą codziennie. Indeks (event_type, created_at).

### box_office_reports
`id bigint` · `report_date date` · `ticket_count integer` · `revenue_pln numeric(12,2)` · `entered_by_id bigint`
- UNIQUE(report_date), jeden raport na dobę (Z8). Wartości ≥ 0. entered_by_id wskazuje Administratora (kontrola w aplikacji).

### ticket_deliveries
`id bigint` · `order_id bigint` · `status varchar(15)` · `attempt_count smallint` · `next_attempt_at timestamptz NULL` · `sent_at timestamptz NULL` · `error_code varchar(50) NULL`
- status ∈ {Oczekująca, Wysłana, Błąd}. Wysłana oznacza przyjęcie przez serwer pocztowy.
- attempt_count liczy wszystkie próby: pierwszą + najwyżej 3 ponowienia po 1, 5 i 15 min (NFR-NIE-08).
- Jedna wysyłka = plik PDF z biletami zamówienia. **Bez adresu i treści** wiadomości (NFR-DAN-01). Indeks (order_id, sent_at).

## Reguły Z1–Z14
- **Z1** Każda próba zapłaty to osobna Payment z własną transakcją P24. Payment powstaje **w transakcji bazy razem z zamówieniem**, rejestracja w P24 następuje **po jej zatwierdzeniu**. Po rozpoczęciu nowej próby lub wygaśnięciu zamówienia wcześniejsze niezatwierdzone próby dostają status Porzucona.
- **Z2** Zmiana statusu płatności po powiadomieniu P24 jest warunkowa. Kolejne powiadomienia o tej samej transakcji zwiększają tylko `notification_count`.
- **Z3** O ważności wpłaty decyduje `payment.approved_at` porównany z `order.created_at + 15 min`. `order.expires_at` (+2 min bufora) służy tylko do wygaszania.
- **Z4** Zwrot dotyczy jednej zatwierdzonej płatności. Druga zatwierdzona płatność opłaconego zamówienia jest zwracana z powodem Podwójna_wpłata, bez zmiany statusu zamówienia.
- **Z5** Zwrot zlecany w P24 najwyżej 3 razy (łącznie z pierwszą próbą). Po wyczerpaniu prób: zwrot Nieudany i alert dla Administratora.
- **Z6** Status wysyłki zapisywany tylko dla e-maili z biletami (TicketDelivery). E-maile o zwrocie, spóźnionej wpłacie i resecie hasła wysyła kolejka bez zapisu statusu.
- **Z7** `reservations.screening_id` powtarza seans zamówienia. Zgodność wymusza FK złożony (order_id, screening_id).
- **Z8** Raport kasowy obejmuje jedną dobę. Korekta zmienia istniejący wpis.
- **Z9** Historia czatu AI w pamięci podręcznej przez 24 h, nie w bazie.
- **Z10** Tabele techniczne frameworka (tokeny dostępu i lista unieważnionych, tokeny resetu hasła i potwierdzenia e-mail, kolejka, migracje) nie należą do modelu domenowego.
- **Z11** Anonimizacja zachowuje rekord User. E-mail jest zastępowany wartością unikalną.
- **Z12** Film z seansami nie jest usuwany fizycznie, tylko archiwizowany. Fizycznie usuwa się tylko film bez seansów.
- **Z13** Ocena 0,0–10,0. Seanse Odwołane nie biorą udziału w kontroli nakładania się.
- **Z14** Każda zmiana `orders.status` zapisuje w tej samej transakcji wpis OrderStatusHistory (poprzedni status, nowy status, źródło, czas). Wpisów nie zmienia się ani nie usuwa.

## Wielkości wyliczane (nie są kolumnami)
Układ sali (z seats.grid_*), liczba rzędów (z rekordów Seat), **kwota zamówienia (suma reservations.unit_price_pln)**, czas opłacenia (payment.approved_at), **kwota zwrotu (payment.amount_pln)**.

## Świadome odstępstwa od 3NF
`reservations.screening_id` (indeks częściowy, Z7), `reservations.unit_price_pln` (cena historyczna, NFR-ROZ-03), `payments.amount_pln` (kwota zarejestrowana w P24, porównywana z powiadomieniem), `orders.status` (równy to_status ostatniego wpisu historii, potrzebny do indeksu), `orders.expires_at` (= created_at + 17 min, indeks wygaszania).

## 2.5 Interfejsy zewnętrzne
- **CinePremium → P24**: rejestracja transakcji (sessionId zamówienia, kwota w groszach, waluta PLN, e-mail płatnika, opis zamówienia, returnUrl, statusUrl). Zlecenie zwrotu przy anulowaniu, spóźnionej lub podwójnej wpłacie.
- **P24 → CinePremium**: asynchroniczne powiadomienie o wyniku płatności lub zwrotu (webhook): sessionId, numer transakcji P24, czas zatwierdzenia, kwota, status, suma kontrolna (podpis).
- **CinePremium → poczta**: adres odbiorcy, temat, treść HTML z podsumowaniem, załącznik PDF z biletami i QR (albo link resetu hasła / informacja o zwrocie / spóźnionej wpłacie).
- **CinePremium → LLM**: instrukcja systemowa doradcy, bieżąca lista filmów i godzin seansów, historia rozmowy (**bez imienia, nazwiska i e-maila**).
- **LLM → CinePremium**: strumieniowana odpowiedź z pytaniami pomocniczymi albo rekomendacją tytułów i identyfikatorów seansów.
