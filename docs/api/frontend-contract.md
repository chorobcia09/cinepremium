# Kontrakt API CinePremium dla frontendu

Bazowy URL: `http://localhost:8000/api` (konfigurowalny). Ten plik jest aktualizowany po każdej fazie backendu. Status endpointu: ✅ gotowy · 🚧 planowany.

## Konwencje
- **JSON w camelCase.** Daty i czasy w ISO 8601 UTC (`2026-12-17T18:30:00Z`), daty bez czasu jako `YYYY-MM-DD`. Frontend wyświetla czas w strefie Europe/Warsaw.
- Kwoty jako **string z dwoma miejscami** (`"35.00"`), żeby uniknąć błędów float. Waluta zawsze PLN.
- Odpowiedź sukcesu jest zawsze opakowana: `{ "data": ... }`. Listy stronicowane mają dodatkowo `meta` i `links`.
- Statusy: pole `status` zawiera kod (np. `pending_payment`), a `statusLabel` polską etykietę z dokumentacji. Lista kodów jest w `docs/spec/00-index.md`.
- Autoryzacja: nagłówek `Authorization: Bearer <token>`. Token wygasa po 24 h.
- **Format błędu (jednolity, NFR-NIE-07):**
  ```json
  { "message": "Jedno lub więcej wybranych miejsc jest już zajętych!", "errors": { "seatIds": ["…"] } }
  ```
  `errors` występuje tylko przy 422 (błędy przy polach, klucze w camelCase). Kody: 400, 401, 403, 404, 409, 422, 429, 500.

## Endpointy

### Repertuar (publiczne) – Faza 2 ✅
Bez logowania (FR-MOV-06, FR-SHW-05, FR-SEAT-06).

#### `GET /home` – strona główna (FR-MOV-01…03)
```json
{ "data": {
  "featured": { "id": 1, "title": "Echo nad Wisłą", "description": "…", "genre": "Dramat", "durationMin": 128,
                "rating": 8.1, "releaseDate": "2026-12-15", "posterUrl": "…", "bannerUrl": "…",
                "featuredImageUrl": "…", "trailerUrl": "…" },
  "nowPlaying": [ /* ≤ 12 filmów (Movie), bez wyróżnionego, od najnowszej premiery */ ],
  "upcoming":   [ /* ≤ 3 premiery w ciągu 90 dni, od najbliższej */ ]
} }
```
- `featured` = `null`, gdy żaden film nie jest grany. Wtedy sekcja jest ukryta.
- „Grany” film: aktywny, premiera ≤ dziś (czas kina) i ma przyszły seans o statusie `scheduled`.

#### `GET /movies?search=&genre=` – wyszukiwanie (FR-MOV-07)
`search` przeszukuje tytuł (bez rozróżniania wielkości liter, fragment), `genre` to dokładny gatunek (bez rozróżniania wielkości liter). Zwraca `{ "data": [Movie] }` z aktywnych filmów.

#### `GET /movies/{id}` – karta filmu (FR-MOV-04/05)
`{ "data": Movie }` · 404 `{ "message": "Film nie został znaleziony" }`

#### `GET /movies/{id}/screenings` – nadchodzące seanse (FR-SHW-02…04)
```json
{ "data": [ { "id": 7, "movieId": 1, "startsAt": "2026-12-17T19:00:00Z", "endsAt": "2026-12-17T21:08:00Z",
              "status": "scheduled", "statusLabel": "Zaplanowany", "bookable": true,
              "hall": { "id": 2, "name": "Sala 2 – Kameralna" } } ],
  "meta": { "message": null } }
```
- Tylko seanse ze startem ≥ teraz i statusem różnym od `cancelled`, chronologicznie.
- Pusta lista ma `meta.message = "Brak zaplanowanych seansów tego filmu."` (FR-SHW-03).
- 404 `Film nie został znaleziony`.

#### `GET /screenings/{id}` – szczegóły seansu
`{ "data": Screening }`, a w nim dodatkowo `movie` (Movie). 404 `{ "message": "Seans nie został znaleziony" }`.

#### `GET /screenings/{id}/seats` – plan sali (5.3; FR-SEAT-01…05)
```json
{ "data": {
  "screening": { /* Screening */ },
  "hall": { "id": 1, "name": "Sala 1 – Główna" },
  "bookable": true,
  "gridRows": 10, "gridColumns": 17,
  "zones": [ { "code": "normal", "label": "Normalny", "pricePln": "25.00" }, … ],
  "seats": [ { "id": 1, "rowLabel": "A", "seatNumber": 1, "gridRow": 1, "gridColumn": 1,
               "zoneCode": "normal", "zoneLabel": "Normalny", "pricePln": "25.00",
               "availability": "unavailable", "availabilityLabel": "niedostępne" } ]
} }
```
- `availability`: `free` (wolne), `taken` (zajęte: rezerwacja aktywna na ten seans), `unavailable` (niedostępne: pula kasowa lub wyłączone z użytku).
- Siatka: miejsce rysujemy w komórce (`gridRow`, `gridColumn`). Puste komórki do `gridRows × gridColumns` to przejścia.
- `pricePln` to aktualna cena strefy. Ostateczną kwotę liczy serwer przy zamówieniu (NFR-BEZ-05).
- `bookable = false`, gdy seans się rozpoczął lub jest odwołany (FR-RES-11). Wtedy frontend blokuje wybór miejsc.
- 404 `Seans nie został znaleziony`.

### Konto i RODO – Faza 3 ✅
Token z logowania lub rejestracji wysyłaj w nagłówku `Authorization: Bearer <accessToken>`. Ważność: 24 h (`expiresAt`). Wygasły lub unieważniony token daje 401.

**Odpowiedź z tokenem** (rejestracja, logowanie):
```json
{ "data": { "accessToken": "1|abc…", "tokenType": "Bearer", "expiresAt": "2026-12-18T17:00:00Z",
  "user": { "id": 3, "firstName": "Jan", "lastName": "Kowalski", "email": "jan@example.com",
            "role": "client", "roleLabel": "Klient", "emailVerified": false, "isActive": true } } }
```
Rola steruje widokami: `client`, `entry_staff` (tylko skaner), `admin`.

| Metoda i ścieżka | Dostęp | Body | Wynik |
|---|---|---|---|
| `POST /auth/register` | publiczny | `firstName`, `lastName`, `email`, `password`, `passwordConfirmation`, `acceptTerms: true` | 201 token (od razu zalogowany, FR-AUTH-06) · 422 błędy przy polach |
| `POST /auth/login` | publiczny | `email`, `password` | 200 token · 401 `"Niepoprawne dane logowania."` · 422 · 429 po 5 próbach/min z IP |
| `POST /auth/logout` | zalogowany | – | 200 `{"message": "Pomyślnie wylogowano"}` |
| `POST /auth/forgot-password` | publiczny | `email` | 200, zawsze ten sam komunikat |
| `POST /auth/reset-password` | publiczny | `token`, `password`, `passwordConfirmation` | 200; unieważnia wszystkie sesje · 422 `errors.token` (nieznany, użyty lub starszy niż 60 min) |
| `POST /auth/verify-email` | publiczny | `token` | 200 `{message, data: User}` · 422 `errors.token` |
| `GET /me` | zalogowany (każda rola) | – | 200 `{data: User}` |
| `PATCH /me` | Klient | `firstName`, `lastName` | 200 `{data: User}` · 422 |
| `GET /me/export?format=json\|pdf` | Klient | – | 200 plik (`Content-Disposition: attachment`) · 422 zły format |
| `DELETE /me` | Klient | `password` | 200 (konto natychmiast nieaktywne, sesje unieważnione, anonimizacja ≤ 24 h) · 401 złe hasło |

- Walidacja (FR-AUTH-01…04): imię i nazwisko 1–255 znaków, e-mail poprawny, ≤ 255 i unikalny (bez rozróżniania wielkości liter), hasło 8–72 znaki, `passwordConfirmation` = `password`, `acceptTerms` musi być `true`.
- Linki z e-maili prowadzą do frontendu: `{FRONTEND_URL}/verify-email?token=…` i `{FRONTEND_URL}/reset-password?token=…`. Frontend odczytuje `token` i wysyła go POST-em do odpowiedniego endpointu.
- Pobieranie pliku eksportu: `fetch` z tokenem → `blob()` → zapis. Nazwę pliku podaje nagłówek `Content-Disposition`.

### Zamówienia i płatności – Faza 4 ✅
Wszystkie endpointy z tej sekcji wymagają tokenu i roli `client` (admin i bileter dostają 403). Czas płatności liczymy z `paymentDeadline`.

#### Przebieg zakupu (co ma zrobić frontend)
1. Klient wybiera 1–10 miejsc na planie (`GET /screenings/{id}/seats`, tylko `availability = "free"`). Cenę pokazujemy orientacyjnie z planu, ostateczną kwotę liczy serwer.
2. `POST /orders` → 201. Jeśli `paymentUrl` jest ustawiony, przekieruj przeglądarkę klienta na ten adres (`window.location.href`). Jeśli `paymentError` jest ustawiony (chwilowy błąd bramki), pokaż podsumowanie zamówienia z przyciskiem „Ponów płatność” (`POST /orders/{id}/payments`).
3. Po płatności bramka odsyła klienta na `{FRONTEND_URL}/orders/{id}/payment-result`. **Ta trasa musi istnieć we froncie.** Strona pobiera `GET /orders/{id}` i pokazuje wynik (FR-PAY-07). Potwierdzenie z bramki (webhook) może dojść kilka sekund po powrocie klienta, więc przy `status = "pending_payment"` odpytuj `GET /orders/{id}` co 2 s, najwyżej przez 30 s.
4. Przy `409` z `POST /orders` odśwież plan sali (`GET /screenings/{id}/seats`) i pokaż komunikat z odpowiedzi.
5. Odliczanie czasu na płatność: `paymentDeadline` (15 min od utworzenia). Pole `expiresAt` (17 min) jest techniczne, po nim zamówienie wygasa.

#### Zamówienie (`Order`) – kształt używany we wszystkich odpowiedziach
```json
{ "id": 12, "orderNumber": "CP-261217-QLRB0J", "status": "pending_payment", "statusLabel": "Oczekujące na płatność",
  "createdAt": "2026-12-17T17:36:19Z", "expiresAt": "2026-12-17T17:53:19Z", "paymentDeadline": "2026-12-17T17:51:19Z",
  "amountPln": "100.00",
  "screening": { /* Screening z hall i movie, jak w GET /screenings/{id} */ },
  "seats": [ { "reservationId": 31, "seatId": 221, "rowLabel": "H", "seatNumber": 3, "zoneCode": "premium",
               "zoneLabel": "Premium", "unitPricePln": "35.00", "reservationStatus": "reserved" } ],
  "refundStatus": null, "refundStatusLabel": null,
  "actions": [ { "code": "retry_payment", "label": "ponów płatność" }, { "code": "cancel", "label": "anuluj" } ] }
```
- `actions` to gotowa lista przycisków (`retry_payment`, `cancel`, `download_tickets`). Nie licz ich po stronie frontendu.
- `refundStatus`: `ordered` (Zlecony), `completed` (Zrealizowany), `failed` (Nieudany) lub `null`.
- Statusy zamówienia (`status` → `statusLabel`): `pending_payment` Oczekujące na płatność · `cancelled_before_payment` Anulowane przed płatnością · `expired` Wygasłe · `paid` Opłacone · `late_payment_refund` Spóźniona wpłata – do zwrotu · `cancelled_refund_ordered` Anulowane (Zwrot zlecony) · `refund_completed` Zwrot zrealizowany · `refund_failed` Zwrot nieudany · `completed` Zrealizowane.

| Metoda i ścieżka | Body | Wynik |
|---|---|---|
| `POST /orders` | `{ "screeningId": 19, "seatIds": [221, 222] }` | **201** `{data: {order: Order, paymentUrl: string\|null, paymentError: string\|null}}` · 404 `Seans nie został znaleziony` · 409 `Jedno lub więcej wybranych miejsc jest już zajętych!` · 422 błędny wybór (`message` + `errors`) · 500 `Wystąpił błąd podczas składania rezerwacji` |
| `GET /orders` | – | 200 `{data: [Order]}` własne, od najnowszych (FR-RES-12) |
| `GET /orders/{id}` | – | 200 `{data: Order}` · 403 cudze · 404 |
| `POST /orders/{id}/payments` | – | **201** `{data: {order, paymentUrl, paymentError}}` (nowa próba płatności) · 409 minęło 15 min albo inny status · 403 · 404 |
| `POST /orders/{id}/cancel` | – | 200 `{data: {orderNumber, status, statusLabel}}` · 409 `Anulowanie tego zamówienia jest niedozwolone.` · 403 · 404 |

Komunikaty 422 z `POST /orders` (`message`): `Rezerwacja na ten seans jest niemożliwa.` (seans odwołany lub rozpoczęty) · `Wybierz od 1 do 10 miejsc.` · `To samo miejsce nie może wystąpić w zamówieniu więcej niż raz.` · `Wybrano miejsca niedostępne w sprzedaży online dla tego seansu.` (miejsce z innej sali, z puli kasowej, wyłączone lub nieistniejące). Błędy typu pól (`screeningId`, `seatIds.0`) mają `errors`.

Zasady anulowania: zamówienie `pending_payment` można anulować zawsze. Zamówienie `paid` najpóźniej 60 minut przed seansem, o ile żaden bilet nie został zeskanowany. Po anulowaniu opłaconego zwrot realizuje się automatycznie, a status przechodzi `cancelled_refund_ordered` → `refund_completed` (klient dostaje e-mail).

#### Administrator (rola `admin`)
| Metoda i ścieżka | Wynik |
|---|---|
| `GET /admin/orders?perPage=25&page=1` | 200 `{data: [RegistryOrder], links, meta, alerts: [{refundId, orderNumber, reason, attemptCount}]}` – rejestr od najnowszych, z płatnościami i zwrotami (bez danych osobowych klienta, tylko `userId`). `alerts` to zwroty `failed` |
| `POST /admin/orders/{id}/refund` | 200 `{data: {orderNumber, status, statusLabel}}` ręczny zwrot · 409 `Zamówienie nie jest opłacone.` · 404 |
| `POST /admin/refunds/{id}/settle` | 200 `{data: {refundId, status, statusLabel, completedAt}}` · 409 `Zwrot nie ma statusu Nieudany.` · 404 |

| `GET /admin/ticket-deliveries?status=pending\|sent\|error&perPage=` | 200 `{data: [{orderId, orderNumber, deliveries: [{id, status, statusLabel, attemptCount, nextAttemptAt, sentAt, errorCode}]}], links, meta}` – statusy wysyłki e-maili z biletami (FR-ADM-05); ponowną wysyłkę zleca `POST /orders/{id}/tickets/resend` |

`RegistryOrder`: `id, orderNumber, userId, screeningId, status, statusLabel, createdAt, expiresAt, amountPln, payments: [{id, p24SessionId, p24OrderId, amountPln, status, statusLabel, createdAt, approvedAt, notificationCount, refund: {id, reason, reasonLabel, status, statusLabel, p24RefundId, attemptCount, completedAt} | null}]`.

#### Webhooki Przelewy24 (nie dla frontendu)
`POST /payments/p24/notification` i `POST /refunds/p24/notification`: bez tokenu, tylko z podpisem SHA-384 i z adresów IP operatora; zawsze 200 dla poprawnych (także powtórzonych), 400 dla błędnych. Szczegóły w `docs/dev/progress.md` (faza 4).

#### Praca lokalna bez prawdziwej bramki
- Sterownik `fake`: `paymentUrl` wskazuje na **symulator** (`GET /api/dev/p24/pay/{sessionId}`) z przyciskami „Zapłać” i „Rezygnuję”. „Zapłać” wykonuje to samo, co webhook, i przekierowuje na `payment-result`. Symulator działa tylko ze sterownikiem fake poza produkcją.
- Czekanie ponad 15 minut przed „Zapłać” pokazuje ścieżkę spóźnionej wpłaty (automatyczny zwrot i status `refund_completed`).
- Maile (bilety w fazie 5, zwroty, reset hasła) i zwroty idą przez kolejkę, więc uruchom `php artisan queue:work`. Maile trafiają do `storage/logs/laravel.log`.
- Wygaszanie nieopłaconych zamówień (po 17 min) robi harmonogram: `php artisan schedule:work` albo ręcznie `php artisan orders:expire`.

### Bilety i wejście – Faza 5 ✅
Bilety powstają automatycznie po opłaceniu zamówienia (kilka sekund po webhooku, przez kolejkę). Do tego czasu `GET /tickets` jest puste, a `GET /orders/{id}/tickets/pdf` zwraca 409.

#### Bilet (`Ticket`)
```json
{ "id": 7, "ticketCode": "TK-CB6Y4-HVEM5", "qrContent": "CPTK1.TK-CB6Y4-HVEM5",
  "status": "active", "statusLabel": "Aktywny", "scannedAt": null,
  "orderId": 1, "orderNumber": "CP-261217-P1PBEF",
  "movie": { "id": 1, "title": "Echo nad Wisłą", "posterUrl": "…", "durationMin": 128 },
  "hall": { "id": 3, "name": "Sala 3 – VIP" }, "screeningId": 19,
  "startsAt": "2026-12-17T19:00:00Z", "endsAt": "2026-12-17T21:08:00Z",
  "seat": { "id": 221, "rowLabel": "A", "seatNumber": 1, "zoneCode": "vip", "zoneLabel": "VIP" } }
```
- **Kod QR rysuj po stronie frontendu z `qrContent`** (np. biblioteką `qrcode`), a obok pokaż `ticketCode` do wpisania ręcznie. Czasy w UTC, wyświetlaj w Europe/Warsaw.
- Statusy: `active` Aktywny · `used` Wykorzystany · `expired` Wygasły · `cancelled` Anulowany.

| Metoda i ścieżka | Dostęp | Wynik |
|---|---|---|
| `GET /tickets?scope=active&perPage=25&page=1` | Klient | 200 `{data: [Ticket], links, meta}`. `scope=active` (domyślnie): bilety Aktywne opłaconych zamówień na seanse, które się jeszcze nie skończyły, **rosnąco wg startu seansu**. `scope=history`: wykorzystane, wygasłe, anulowane i na zakończone seanse, od najnowszych · 422 zły `scope` |
| `GET /orders/{id}/tickets/pdf` | Klient (własne), Administrator (dowolne) | 200 plik PDF (`Content-Disposition: attachment`) · 403 cudze · 404 · 409 `Zamówienie nie ma jeszcze biletów.` |
| `POST /orders/{id}/tickets/resend` | Klient (własne), Administrator (dowolne) | **202** `{data: {deliveryId, status, statusLabel}}` ponowna wysyłka e-maila · 403 · 404 · 409 jak wyżej |

PDF pobierz przez `fetch` z nagłówkiem `Authorization`, potem `blob()` i zapis. Nazwa pliku jest w `Content-Disposition`. Plik zawiera wszystkie bilety zamówienia. Bilety nieaktywne mają dopisek „BILET NIEWAŻNY – {status}”. Godziny w PDF są w czasie kina.

#### Skaner obsługi wejścia (rola `entry_staff`, inne role dostają 403)
Dwa kroki, zgodnie z FR-TCK-09: **sprawdź**, pokaż komunikat, po potwierdzeniu bileterem **wpuść**.

| Metoda i ścieżka | Body | Wynik |
|---|---|---|
| `GET /entry/screenings` | – | 200 `{data: [{id, movieTitle, hall: {id, name}, startsAt, endsAt}]}` dzisiejsze seanse (doba w Europe/Warsaw), od najwcześniejszego |
| `POST /entry/verify` | `{ "screeningId": 19, "code": "…" }` | 200 wynik (poniżej), **nie zmienia** biletu |
| `POST /entry/admit` | to samo | 200 wynik; przy `valid` bilet staje się `used` |

`code` to **treść zeskanowanego QR** (`CPTK1.TK-…`) albo kod wpisany ręcznie (wielkość liter, spacje i myślniki nie mają znaczenia). Wynik:
```json
{ "data": { "result": "valid", "label": "Ważny – wpuść na salę", "ticketCode": "TK-CB6Y4-HVEM5",
            "seat": { "rowLabel": "A", "seatNumber": 1, "zoneCode": "vip", "zoneLabel": "VIP" }, "scannedAt": null } }
```
- `result`: `valid` „Ważny – wpuść na salę” · `used` „Już wykorzystany” (z `scannedAt`) · `invalid` „Nieważny lub na inny seans” (bez `seat` i `ticketCode`). To **zawsze HTTP 200**, komunikat pokaż z `label`.
- Gdy dwa stanowiska skanują ten sam bilet naraz, wpuszcza tylko jedno, a drugie dostaje `used` z czasem pierwszego skanu.
- Limit API to 60 żądań na minutę na konto. Jedna osoba to 2 żądania (sprawdź + wpuść).

### Panel administratora – Faza 6 🚧
`/admin/halls`, `/admin/pricing-zones`, `/admin/movies`, `/admin/screenings`, `/admin/staff` (rejestr zamówień, zwroty i wysyłki biletów są już gotowe, patrz wyżej)

### Doradca AI – Faza 7 🚧
`POST /advisor/messages` (SSE), `DELETE /advisor/session`

### Analityka – Faza 8 🚧
`POST /analytics/events`, `/admin/box-office-reports`, `GET /admin/kpi`

## Zmiany łamiące względem obecnego frontendu
| Obecnie (frontend) | Nowy kontrakt | Powód |
|---|---|---|
| `GET /movies/hero`, `/movies/now-playing`, `/movies/upcoming` | `GET /home` (`featured`, `nowPlaying`, `upcoming`) | jeden przepływ `strona_główna` (6.2); „Film wyróżniony” (FR-MOV-01) |
| `GET /movies/{id}/shows` | `GET /movies/{id}/screenings` | encja Screening (5.3) |
| `GET /shows/{id}/seats` | `GET /screenings/{id}/seats` | ścieżka z dokumentacji 5.3 |
| `POST /login`, `/logout` | `POST /auth/login`, `/auth/logout` | grupa auth |
| `POST /reservations` `{showId, seatIds}` | `POST /orders` `{screeningId, seatIds}` | ścieżka z dokumentacji 5.3. Zamówienie **nie jest już od razu opłacone**: zaczyna jako `pending_payment`, a frontend przekierowuje klienta na `paymentUrl` i obsługuje trasę `/orders/{id}/payment-result` |
| Cena z `PRICE_LIST` na froncie | `pricePln` z planu sali, kwota z `amountPln` zamówienia | NFR-BEZ-05, FR-ADM-02 |
| `GET /user/tickets/active` `{success, data: [{reservation_id, movie_title, seat_row, …}]}` | `GET /tickets?scope=active` `{data: [Ticket], links, meta}` | pola w camelCase, kod QR i kod biletu, paginacja; pełna lista pól w sekcji „Bilety i wejście” |
| Movie: `rate`, `duration`, `heroUrl`, `posterUrl`… | `rating`, `durationMin`, `featuredImageUrl`, `posterUrl`, `bannerUrl`, `trailerUrl`, `releaseDate` | kolumny z 2.4.4 |
| Show: `startDate`, `endDate` | Screening: `startsAt`, `endsAt`, `hall { id, name }` | |
| Seat: `row`, `spot`, `type`, `is_available` | `rowLabel`, `seatNumber`, `gridRow`, `gridColumn`, `zoneCode`, `pricePln`, `availability` | układ siatki, strefy, pula |
| Ceny na froncie zaszyte (`PRICE_LIST`) | cena z `/screenings/{id}/seats` | NFR-BEZ-05, FR-ADM-02 |
| Odpowiedzi bez `data` | `{ "data": … }` | jednolity format |
