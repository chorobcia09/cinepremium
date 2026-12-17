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

### Zamówienia i płatności – Faza 4 🚧
`POST /orders`, `GET /orders`, `GET /orders/{id}`, `POST /orders/{id}/payments`, `POST /orders/{id}/cancel`

### Bilety i wejście – Faza 5 🚧
`GET /tickets?scope=active|history`, `GET /orders/{id}/tickets/pdf`, `POST /orders/{id}/tickets/resend`, `GET /entry/screenings`, `POST /entry/verify`, `POST /entry/admit`

### Panel administratora – Faza 6 🚧
`/admin/halls`, `/admin/pricing-zones`, `/admin/movies`, `/admin/screenings`, `/admin/staff`, `/admin/orders`, `/admin/refunds/{id}/settle`, `/admin/ticket-deliveries`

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
| `POST /reservations` | `POST /orders` | ścieżka z dokumentacji 5.3; zamówienie zaczyna jako `pending_payment` i zwraca `paymentUrl` |
| `GET /user/tickets/active` | `GET /tickets?scope=active` | |
| Movie: `rate`, `duration`, `heroUrl`, `posterUrl`… | `rating`, `durationMin`, `featuredImageUrl`, `posterUrl`, `bannerUrl`, `trailerUrl`, `releaseDate` | kolumny z 2.4.4 |
| Show: `startDate`, `endDate` | Screening: `startsAt`, `endsAt`, `hall { id, name }` | |
| Seat: `row`, `spot`, `type`, `is_available` | `rowLabel`, `seatNumber`, `gridRow`, `gridColumn`, `zoneCode`, `pricePln`, `availability` | układ siatki, strefy, pula |
| Ceny na froncie zaszyte (`PRICE_LIST`) | cena z `/screenings/{id}/seats` | NFR-BEZ-05, FR-ADM-02 |
| Odpowiedzi bez `data` | `{ "data": … }` | jednolity format |
