# 5. Architektura systemu

Trzy warstwy: aplikacja kliencka (Angular, CDN), API REST z logiką biznesową (Laravel 12, PHP 8.2+, ≥ 2 bezstanowe instancje) i PostgreSQL. **Każdy proces DFD poziomu 1 ma w API własny moduł serwisowy. Każdy magazyn D1–D5 to grupa tabel jednej bazy.** Usługi zewnętrzne są podłączone przez adaptery (NFR-ROZ-01). Operacje długie lub zależne od zewnętrznych systemów wykonuje kolejka (NFR-ROZ-02). Odpowiedź AI jest strumieniowana (NFR-WYD-07).

## 5.1 Komponenty
| Komponent | Technologia | Odpowiedzialność |
|---|---|---|
| Aplikacja kliencka | Angular 18+, statycznie z CDN | widoki 4 ról, plan sali i koszyk w przeglądarce, widżet AI, walidacja |
| API REST | Laravel 12, PHP 8.2+ | endpointy REST/JSON, token, kontrola ról, walidacja serwerowa, limity żądań |
| Moduły serwisowe | klasy serwisowe, po jednym na proces 1.0–7.0 | **cała logika z PSPEC**; kontrolery tylko przyjmują żądanie i zwracają odpowiedź |
| Adaptery | interfejsy + implementacje dla P24, poczty, PDF, AI | jedyne miejsce komunikacji z dostawcą |
| Proces roboczy kolejki | ten sam kod, osobny proces | PDF i e-maile z ponowieniami; zwroty z ponowieniami (Z5) |
| Harmonogram | ten sam kod, co minutę | wygaszanie zamówień (5.3), zamykanie zakończonych seansów (bilety Wygasły, zamówienia Zrealizowane), anonimizacja usuniętych kont ≤ 24 h, anonimizacja danych rozliczeniowych po 5 latach |
| Baza | PostgreSQL + btree_gist | D1–D5, ACID, blokady wierszy, indeks częściowy, EXCLUDE |
| Pamięć podręczna | współdzielona | historia czatu 24 h, unieważnione tokeny, liczniki limitów |

## 5.2 Moduły serwisowe
| Proces | Moduł | Widoki | Encje |
|---|---|---|---|
| 1.0 Konta i RODO | `AccountService` | rejestracja, logowanie, konto (edycja, reset, potwierdzenie e-mail, eksport, usunięcie); admin: personel | User (D1) |
| 2.0 Repertuar, sale, pula | `CatalogService`, `HallService` | strona główna, karta filmu, seanse, plan sali; admin: filmy, seanse, sale, cennik | Movie, Screening, Hall, Seat, PricingZone (D2); odczyt Reservation |
| 3.0 Doradca AI | `AdvisorService` | widżet czatu | odczyt Movie, Screening; adapter AI, cache |
| 4.0 Rezerwacje | `ReservationService` (4.1–4.4) | plan sali z koszykiem, „Moje zamówienia” | Order, Reservation, OrderStatusHistory; odczyt Seat, PricingZone, Screening, Ticket |
| 5.0 Płatności i zwroty | `PaymentService` (5.1, 5.2), `ExpireOrdersJob` (5.3), `RefundService` (5.4) | strona powrotu, „Moje zamówienia”; admin: zamówienia, płatności, zwroty | Payment, Refund, Order, Reservation, OrderStatusHistory; adapter P24 |
| 6.0 Bilety i QR | `TicketService`, `EntryControlService` | „Moje bilety”, skaner; admin: wysyłki | Ticket, TicketDelivery; adapter PDF i poczty |
| 7.0 Analityka | `AnalyticsService`, `BoxOfficeReportService` | pulpit KPI, raport kasowy | AnalyticsEvent, BoxOfficeReport; odczyt Order, Reservation |

## 5.3 Endpointy procesów 4.0 i 5.0 (z dokumentacji, obowiązujące)
| Metoda i ścieżka | Podproces | Dostęp | Wynik |
|---|---|---|---|
| `GET /api/screenings/{id}/seats` | 2.0 (dla 4.1) | publiczny (FR-SEAT-06) | 200 plan z dostępnością i cenami; 404 brak seansu |
| `POST /api/orders` | 4.1, 4.2, 5.1 | Klient | 201 potwierdzenie_zamówienia i link_płatności albo komunikat_błędu; 409 miejsca zajęte (NFR-NIE-02); 422 błędny wybór; 500 błąd zapisu |
| `GET /api/orders` | 4.4 | Klient | 200 lista_zamówień tylko własnych (NFR-BEZ-07) |
| `POST /api/orders/{id}/payments` | 4.4, 5.1 | Klient | 201 nowy link_płatności; 409 upłynęło 15 min albo zły status; 403 cudze zamówienie |
| `POST /api/orders/{id}/cancel` | 4.3, 5.4 | Klient | 200 wynik_anulowania; 409 anulowanie niedozwolone; 403 cudze |
| `POST /api/payments/p24/notification` | 5.2 | Przelewy24 (podpis i IP) | 200 przyjęcie, także powtórzonego (Z2); 400 błędny podpis |
| `POST /api/refunds/p24/notification` | 5.4 | Przelewy24 (podpis i IP) | 200 przyjęcie powiadomienia o zwrocie |
| `GET /api/admin/orders` | 5.4 (rejestr) | Administrator | 200 rejestr_zamówień (zamówienia, płatności, zwroty, alerty) |
| `POST /api/admin/orders/{id}/refund` | 5.4 | Administrator | 200 zwrot zlecony; 409 zamówienie nie jest Opłacone |
| `POST /api/admin/refunds/{id}/settle` | 5.4 | Administrator | 200 rozliczony ręcznie; 409 zwrot nie ma statusu Nieudany |

Pozostałe endpointy (procesy 1.0, 2.0, 3.0, 6.0, 7.0) nie mają w dokumentacji ścieżek. Projektujemy je w tej samej konwencji REST. Aktualna lista jest w `docs/api/frontend-contract.md`.

## 5.4 Wdrożenie
Aplikacja kliencka i API wdrażane niezależnie. API, worker kolejki i harmonogram: jedna wersja kodu, jedna baza, sekrety w zmiennych środowiskowych. Cała komunikacja po HTTPS. Każda instancja ma health check. Logi zawierają identyfikator żądania. Schemat zmieniają odwracalne migracje.
