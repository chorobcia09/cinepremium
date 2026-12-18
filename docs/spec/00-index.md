# CinePremium – specyfikacja (indeks)

Źródło: `CinePremium_dokumentacja_systemowa-2.pdf` (Inżynieria systemów informatycznych, Rzeszów 2026).
Pliki w tym katalogu to wierne przeniesienie dokumentu do Markdown. Są podzielone tematycznie, żeby agent czytał tylko potrzebną część.
**Implementacja musi być zgodna z dokumentacją 1:1.** Kod niezgodny ze specyfikacją przerabiamy, nie łatamy.

## Wierność względem PDF (stan weryfikacji)
Pliki w `docs/spec` **nie są dosłownym przepisaniem** PDF. To uporządkowane i skrócone przeniesienie treści do Markdown, sprawdzone w następujący sposób:
- **Pokrycie identyfikatorów (maszynowo):** wszystkie FR (134), NFR (57), CB, Z1–Z14, R1–R15, K1–K14, PSPEC i przepływy F występują w plikach. Wyjątek zapisany tylko jako zakres: F24.1–F24.4.
- **Diagramy (sprawdzone wizualnie na renderach stron):** ERD (rys. 6: wszystkie tabele, kolumny, PK/FK/UK, relacje R1–R15), diagram stanów (rys. 5: 9 stanów i 14 przejść), architektura (rys. 7), DFD poziomu 2 procesu 5.0 (rys. 4).
- **Tablice decyzyjne 4.1, 4.3, 5.2 i 6.0:** po rozpadzie w ekstrakcji tekstu odtworzone ręcznie, następnie porównane komórka po komórce z renderami stron PDF. Zgodne.
- **Nie sprawdzone wizualnie:** diagramy DFD poziomu 0 i 1 oraz poziomu 2 procesu 4.0 (rys. 1–3). Ich przepływy są wymienione w legendach, które zostały przeniesione.

Co jest **skrócone lub zmienione względem PDF** (znaczenie zachowane, brzmienie nie):
- `04`, `05`: treść wymagań jest zwięźlejsza; pominięto kolumny „Cel” (większość wierszy) i „Sposób weryfikacji”. Dosłowne komunikaty dla użytkownika są zachowane.
- `07`: tylko przepływy 6.2 istotne dla API i wybrane elementy danych 6.4 (z ograniczeniami); pominięto definicje DeMarco przepływów kontekstowych (6.1) i magazynów (6.3). Kolumny encji są pełne w `03`.
- `01`: DFD poziomu 2 zapisane w skrócie (jedna linia na przepływ), bez rysunków.
- `08`: pseudokod przeniesiony do bloków kodu z drobnym przeformatowaniem.
- **Dodane przez nas (nie ma w PDF):** sekcja „Decyzje implementacyjne” i tabela kodów enumów poniżej.

## Mapa plików
| Plik | Zawartość (rozdział PDF) |
|---|---|
| `00-index.md` | cele, zakres, aktorzy, słownik pojęć, założenia (1.1–1.5), decyzje implementacyjne, kody enumów |
| `01-processes-dfd.md` | proces główny (2.1), DFD 0/1/2 i przepływy K/F/P (2.2) |
| `02-order-state-machine.md` | cykl życia zamówienia, rezerwacji i biletu (2.3) |
| `03-data-model.md` | encje, magazyny, relacje R1–R15, kolumny i ograniczenia, reguły Z1–Z14, normalizacja (2.4), interfejsy zewnętrzne (2.5) |
| `04-functional-requirements.md` | FR-* (rozdz. 3) |
| `05-nonfunctional-requirements.md` | NFR-* (rozdz. 4) |
| `06-architecture-api.md` | architektura, moduły, endpointy, wdrożenie (rozdz. 5) |
| `07-data-dictionary.md` | słownik danych DeMarco: przepływy, elementy, dziedziny (rozdz. 6) |
| `08-pspec.md` | specyfikacje procesów PSPEC 1.0–7.0 z tablicami decyzyjnymi (rozdz. 7) |
| `../api/frontend-contract.md` | kontrakt REST dla frontendu (aktualny stan implementacji) |

## 1.1 Cele biznesowe
| ID | Cel | Miernik |
|---|---|---|
| CB-01 | Przeniesienie sprzedaży do internetu, likwidacja kolejek | ≥ 60% biletów online w 6 mies. (porównanie z raportem kasowym w module analityki) |
| CB-02 | Rezerwacja bez podwójnej sprzedaży miejsc | 0 podwójnych sprzedaży i 0 kolizji harmonogramu sal miesięcznie |
| CB-03 | Prosty i szybki proces zakupu | ≥ 5% wizyt kończy się opłaconym zamówieniem; nowy użytkownik kupuje w ≤ 2 min (zdarzenia „start_zakupu” → „opłacenie”) |
| CB-04 | Wzrost przychodu przez strefy cenowe | średnia cena biletu online ≥ 28,00 PLN (cena bazowa 25,00) |
| CB-05 | Wsparcie decyzji przez czatbota AI | ≥ 15% otwierających czat przechodzi z polecenia do wyboru miejsc |
| CB-06 | Bezpieczeństwo, RODO, dostępność | 0 incydentów w 12 mies.; WCAG 2.2 AA |

## 1.2 Zakres
W zakresie: konto widza (rejestracja, logowanie, profil, reset hasła, RODO: eksport i anonimizacja), repertuar wielu sal (film wyróżniony, aktualnie grane, zapowiedzi, karta filmu, harmonogram z salami), interaktywna rezerwacja z pulą online/kasową i blokadą czasową, płatności Przelewy24 (BLIK, przelewy, karty) ze zwrotami i obsługą spóźnionych wpłat, bilety PDF z QR na e-mail i skaner wejścia, czatbot AI, panel administratora (sale, filmy, seanse, strefy, personel, zamówienia, zwroty, raport kasowy, KPI).
Poza zakresem: program lojalnościowy, kody rabatowe, gastronomia, integracja z kasami fiskalnymi POS (pula kasowa jest oznaczana ręcznie przez Administratora, a sprzedaż kasowa wprowadzana zbiorczo), aplikacje mobilne natywne.

## 1.3 Aktorzy i systemy zewnętrzne
- **Gość**: przegląda repertuar, karty filmów, seanse, plan sali z cenami, rozmawia z czatbotem. Żeby złożyć zamówienie, musi się zalogować.
- **Klient** (rola `client`): składa i opłaca zamówienia, przegląda zamówienia i bilety, anuluje, zarządza danymi RODO.
- **Obsługa wejścia / Bileter** (rola `entry_staff`): loguje się, wybiera seans, skanuje QR.
- **Administrator** (rola `admin`): sale, filmy, seanse, cennik, personel, zamówienia, zwroty, raporty.
- **Systemy zewnętrzne**: Przelewy24 (płatności, webhooki, zwroty), serwer pocztowy SMTP/API, dostawca LLM.

## 1.4 Słownik pojęć
- **Sala kinowa**: sala z nazwą i układem rzędów i miejsc.
- **Strefa cenowa**: Normalny / Premium / VIP. Ceny początkowe: 25,00 / 35,00 / 50,00 PLN.
- **Miejsce**: fotel w sali (rząd, numer, strefa, status puli: Pula online / Pula kasowa / Wyłączone z użytku).
- **Pula online / pula kasowa**: miejsca puli kasowej („Zablokowane dla kasy”) są wyłączone ze sprzedaży internetowej.
- **Film**: tytuł, opis, gatunek, czas trwania, ocena, data premiery, grafiki, zwiastun.
- **Film wyróżniony**: najnowszy film po premierze z ≥ 1 zaplanowanym przyszłym seansem.
- **Seans**: projekcja filmu w sali, z początkiem i końcem.
- **Koszyk**: stan w przeglądarce, 1–10 foteli z sumą. **To nie jest encja w bazie.**
- **Zamówienie**: zakup 1–10 miejsc na jeden seans. Ma łączną kwotę, ≥ 1 płatność i status cyklu życia.
- **Płatność**: pojedyncza próba zapłaty w P24, z własnym identyfikatorem transakcji. Ponowienie tworzy nową Płatność.
- **Rezerwacja**: miejsce na seansie powiązane z zamówieniem. Status Zarezerwowane (blokuje miejsce) albo Anulowane.
- **Bilet**: wystawiany dla każdego miejsca opłaconego zamówienia. Ma unikalny QR i status Aktywny / Wykorzystany / Wygasły / Anulowany.
- **Zwrot**: zwrot pełnej kwoty przez API P24 przy anulowaniu opłaconego zamówienia, odwołaniu seansu, spóźnionej lub podwójnej wpłacie.
- **Spóźniona wpłata**: wpłata zatwierdzona po 15 min od utworzenia zamówienia albo której potwierdzenie dotarło po wygaśnięciu zamówienia, gdy miejsca zajął już ktoś inny. Bilety nie są aktywowane, a wpłata wraca w całości.
- **Doradca filmowy AI**: czatbot oparty na zewnętrznym LLM.
- **Agregat**: grupa encji zapisywanych razem: Order (z Reservation, Payment, Refund, OrderStatusHistory) i Hall (z Seat).

## 1.5 Założenia i ograniczenia biznesowe
1. Kino ma wiele sal. Administrator przypisuje miejsca do Puli online albo Puli kasowej. Fotele z puli kasowej są na planie widoczne jako niedostępne online.
2. Ceny w PLN wynikają z aktualnego cennika strefy (25 / 35 / 50). Zmiana cennika nie zmienia złożonych zamówień. Jedno zamówienie to 1–10 miejsc.
3. Jedno miejsce na danym seansie ma najwyżej jedną rezerwację o statusie Zarezerwowane.
4. Klient ma 15 min od utworzenia zamówienia na płatność. Blokada trwa 15 min + 2 min bufora. **Rozstrzyga czas zatwierdzenia wpłaty po stronie P24.**
5. System działa 24/7, okno serwisowe 02:00–05:00, SLA 99,5%.
6. Technologie: PHP (Laravel), PostgreSQL, Angular, Przelewy24, zewnętrzny LLM.

---

## Decyzje implementacyjne (uzgodnione 2026-12-17)
Te decyzje zmieniają **tylko reprezentację**. Dziedziny wartości, reguły i przejścia są dokładnie takie jak w dokumentacji.
1. **PostgreSQL** + rozszerzenie `btree_gist`.
2. **Baza w snake_case**: nazwy tabel i kolumn dosłownie z `03-data-model.md`. **API JSON w camelCase**, mapowane wyłącznie w Laravel API Resources.
3. **Statusy jako backed enumy PHP** (`app/Enums`) z angielskimi kodami. W bazie zapisywany jest kod. API zwraca `xxx` (kod) i `xxxLabel` (polska etykieta dosłownie z dokumentacji).
4. **Integracje zewnętrzne** (P24, poczta, PDF, LLM) za interfejsami (NFR-ROZ-01). Na start działają sterowniki `fake`/`log`.
5. Czas: w bazie `timestamptz` w UTC, w API ISO 8601 UTC. Frontend prezentuje go w Europe/Warsaw.

### Kody enumów (jedyne źródło prawdy dla kodu)
| Dziedzina (6.5) | Kod → etykieta PL |
|---|---|
| rola (`UserRole`) | `client` → Klient · `entry_staff` → Obsługa_wejścia · `admin` → Administrator |
| strefa_cenowa (`PricingZoneCode`) | `normal` → Normalny · `premium` → Premium · `vip` → VIP |
| status_puli (`PoolStatus`) | `online` → Online · `box_office` → Zablokowane_kasa · `disabled` → Wyłączone |
| status_seansu (`ScreeningStatus`) | `scheduled` → Zaplanowany · `cancelled` → Odwołany |
| status_zamówienia (`OrderStatus`) | `pending_payment` → Oczekujące na płatność · `cancelled_before_payment` → Anulowane przed płatnością · `expired` → Wygasłe · `paid` → Opłacone · `late_payment_refund` → Spóźniona wpłata – do zwrotu · `cancelled_refund_ordered` → Anulowane (Zwrot zlecony) · `refund_completed` → Zwrot zrealizowany · `refund_failed` → Zwrot nieudany · `completed` → Zrealizowane |
| źródło_zmiany (`ChangeSource`) | `client` → Klient · `admin` → Administrator · `system` → System · `p24` → Przelewy24 |
| status_płatności (`PaymentStatus`) | `started` → Rozpoczęta · `approved` → Zatwierdzona · `failed` → Nieudana · `abandoned` → Porzucona |
| status_rezerwacji (`ReservationStatus`) | `reserved` → Zarezerwowane · `cancelled` → Anulowane |
| status_biletu (`TicketStatus`) | `active` → Aktywny · `used` → Wykorzystany · `expired` → Wygasły · `cancelled` → Anulowany |
| status_wysyłki (`DeliveryStatus`) | `pending` → Oczekująca · `sent` → Wysłana · `error` → Błąd |
| powód_zwrotu (`RefundReason`) | `client_cancellation` → Anulowanie_klienta · `screening_cancelled` → Odwołanie_seansu · `late_payment` → Spóźniona_wpłata · `double_payment` → Podwójna_wpłata · `admin_manual` → Ręczny_admin |
| status_zwrotu (`RefundStatus`) | `ordered` → Zlecony · `completed` → Zrealizowany · `failed` → Nieudany |
| typ_zdarzenia (`AnalyticsEventType`) | `visit` → wizyta · `registration` → rejestracja · `purchase_start` → start_zakupu · `paid` → opłacenie · `ai_open` → otwarcie_ai · `ai_click` → kliknięcie_ai |
| dostępność (`SeatAvailability`) | `free` → wolne · `taken` → zajęte · `unavailable` → niedostępne |
| format_eksportu | `json` → JSON · `pdf` → PDF |
| akcja_zamówienia (`OrderAction`) | `retry_payment` → ponów płatność · `cancel` → anuluj · `download_tickets` → pobierz bilety |
| wynik_weryfikacji (`VerificationResult`) | `valid` → Ważny – wpuść na salę · `used` → Już wykorzystany · `invalid` → Nieważny lub na inny seans |
