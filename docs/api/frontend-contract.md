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

### Repertuar (publiczne) – Faza 2 🚧
| Metoda | Ścieżka | Opis |
|---|---|---|
| GET | `/movies/featured` | film wyróżniony albo `{"data": null}` |
| GET | `/movies/now-playing` | ≤ 12 aktualnie granych, bez wyróżnionego |
| GET | `/movies/upcoming` | ≤ 3 premiery w ciągu 90 dni |
| GET | `/movies?search=&genre=` | wyszukiwanie |
| GET | `/movies/{id}` | karta filmu; 404 „Film nie został znaleziony” |
| GET | `/movies/{id}/screenings` | nadchodzące seanse z salą |
| GET | `/screenings/{id}` | szczegóły seansu (film, sala, czas) |
| GET | `/screenings/{id}/seats` | plan sali; 404 „Seans nie został znaleziony” |

### Konto – Faza 3 🚧
`POST /auth/register`, `POST /auth/login`, `POST /auth/logout`, `POST /auth/forgot-password`, `POST /auth/reset-password`, `POST /auth/verify-email`, `GET /me`, `PATCH /me`, `GET /me/export?format=json|pdf`, `DELETE /me`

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
| `GET /movies/hero` | `GET /movies/featured` | pojęcie „Film wyróżniony” (FR-MOV-01) |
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
