# 4. Wymagania pozafunkcjonalne
**Obciążenie szczytowe (4.1):** 500 równoczesnych sesji (~150 odczytów API/s), 50 równoczesnych rezerwacji i płatności, 40 rozmów AI, 10 skanerów.

## Wydajność i skalowalność
| ID | Kryterium | P |
|---|---|---|
| NFR-WYD-01 | Publiczne odczyty (repertuar, film, seanse, plan) ≤ 300 ms p95 przy 150 rps | S |
| NFR-WYD-02 | Zapis zamówienia z rezerwacjami i płatnością (bez czasu P24) ≤ 800 ms p95 przy 50 równoległych | M |
| NFR-WYD-03 | LCP strony głównej ≤ 2,5 s, CLS ≤ 0,1 (frontend) | S |
| NFR-WYD-04 | CSS ≤ 30 KB, JS ≤ 300 KB, obrazy WebP/AVIF ≤ 200 KB z CDN (frontend) | S |
| NFR-WYD-05 | Klik fotela aktualizuje koszyk w ≤ 100 ms (frontend) | M |
| NFR-WYD-06 | Listy seansów i sal: stała liczba zapytań (brak N+1), indeksy na FK i datach | S |
| NFR-WYD-07 | AI: pierwsza część odpowiedzi ≤ 2,5 s (strumieniowanie), pełna ≤ 6 s przy 40 rozmowach | S |
| NFR-WYD-08 | Od potwierdzenia P24 do przekazania e-maila z PDF ≤ 15 s | M |
| NFR-WYD-09 | Weryfikacja biletu ≤ 500 ms przy 10 skanerach | M |
| NFR-SKA-01 | Bezstanowe instancje API (token; lista unieważnionych tokenów we wspólnej bazie lub cache); ≥ 2 instancje za LB | M |
| NFR-SKA-02 | Frontend (CDN) i backend wdrażane niezależnie | M |
| NFR-SKA-03 | Stabilność przy 500 sesjach, 50 rezerwacjach, 40 rozmowach AI | S |

## Niezawodność i spójność
| ID | Kryterium | P |
|---|---|---|
| NFR-NIE-01 | 50 równoległych rezerwacji tego samego fotela: dokładnie 1 sukces, 49 odmów | M |
| NFR-NIE-02 | Konflikt fotela → **HTTP 409** z komunikatem z FR-RES-04, odświeżenie planu; rozstrzygnięcie ≤ 5 s | M |
| NFR-NIE-03 | ACID i blokady wierszy (PostgreSQL) | M |
| NFR-NIE-04 | Czas w UTC (ISO 8601); ważność biletów liczona na serwerze wg końca seansu; UI i PDF w Europe/Warsaw | M |
| NFR-NIE-05 | Dostępność ≥ 99,5%; prace 02:00–05:00 | S |
| NFR-NIE-06 | Codzienne kopie, retencja 14 dni, RPO ≤ 24 h, RTO ≤ 4 h | S |
| NFR-NIE-07 | **Jednolity format błędów JSON**; przy awarii AI czytelny komunikat i odesłanie do repertuaru; zakup działa bez zakłóceń | M |
| NFR-NIE-08 | Wysyłka PDF ponawiana najwyżej 3 razy, po 1, 5 i 15 min (łącznie do 4 prób); błąd wysyłki nie anuluje biletu | M |
| NFR-NIE-09 | Logi z identyfikatorem żądania, health check, alert przy 5xx > 1% w 5 min | S |

## Bezpieczeństwo
| ID | Kryterium | P |
|---|---|---|
| NFR-BEZ-01 | Zasoby prywatne wymagają tokenu; brak lub nieważny token → **401** | M |
| NFR-BEZ-02 | bcrypt koszt ≥ 12; hasła poza logami i odpowiedziami | M |
| NFR-BEZ-03 | Tokeny wygasają po **24 h**; wylogowanie natychmiast unieważnia token we wspólnym magazynie | M |
| NFR-BEZ-04 | Walidacja każdego zapisu po stronie serwera | M |
| NFR-BEZ-05 | Kwota zamówienia i kwota do P24 liczone wyłącznie na serwerze z cennika w bazie | M |
| NFR-BEZ-06 | Webhooki P24 weryfikowane podpisem (CRC/SHA-384) i akceptowane tylko z adresów IP operatora | M |
| NFR-BEZ-07 | Klient widzi tylko własne zamówienia i PDF; obsługa wejścia tylko skaner; konfiguracja sal, cen i kont personelu tylko Administrator | M |
| NFR-BEZ-08 | HTTPS TLS 1.2+, HSTS, CORS; SPF/DKIM/DMARC | M |
| NFR-BEZ-09 | **5 prób logowania na minutę**; **60 żądań/min na użytkownika lub IP** → 429 | S |
| NFR-BEZ-10 | AI: **20 wiadomości/min na sesję**; separacja instrukcji systemowych od treści użytkownika | S |
| NFR-BEZ-11 | Sekrety tylko w zmiennych środowiskowych | M |

## Użyteczność i dostępność (głównie frontend)
NFR-UZY-01 WCAG 2.2 AA (axe 0 krytycznych, Lighthouse ≥ 95) · NFR-UZY-02 pełna obsługa klawiaturą · NFR-UZY-03 status fotela tekstem dla czytnika („Sala 1, rząd C, miejsce 7, Premium, zajęte”), kontrast ≥ 4,5:1 · NFR-UZY-04 360–1920 px, fotel ≥ 44×44 px · NFR-UZY-05 walidacja ≤ 200 ms, loader > 300 ms · NFR-UZY-06 ≤ 4 kroki od karty filmu do płatności · **NFR-UZY-07 QR na PDF ≥ 35×35 mm, skan ≤ 2 s** · NFR-UZY-08 formaty pl-PL, PLN, teksty w plikach tłumaczeń.

## Kompatybilność i utrzymywalność
| ID | Kryterium | P |
|---|---|---|
| NFR-KOM-01 | 2 ostatnie wersje Chrome, Edge, Firefox, Safari; iOS Safari, Android Chrome | M |
| NFR-KOM-02 | PHP ≥ 8.2, Laravel 12, Angular 18+, Node LTS | M |
| NFR-KOM-03 | REST/JSON UTF-8, daty ISO 8601, **aktualna specyfikacja OpenAPI dla 100% endpointów** | S |
| NFR-KOM-04 | Konfiguracja przez zmienne środowiskowe; środowisko lokalne ≤ 15 min | S |
| NFR-UTR-01 | **100% logiki biznesowej (rezerwacje, płatności, PDF, AI) w klasach serwisowych poza kontrolerami** | M |
| NFR-UTR-02 | PSR-12, TS strict; 0 błędów i ostrzeżeń w CI | S |
| NFR-UTR-03 | Pokrycie testami: rezerwacje, P24, zwroty ≥ 80%; całość ≥ 60%; ≥ 1 test E2E ścieżki zakupu | S |
| NFR-UTR-04 | Każda zmiana uruchamia testy; merge zablokowany bez 100% zaliczonych | S |
| NFR-UTR-05 | 100% zmian schematu przez odwracalne migracje; lock files | M |

## RODO
| ID | Kryterium | P |
|---|---|---|
| NFR-DAN-01 | PII: tylko imię, nazwisko, e-mail, skrót hasła. Dane kart po stronie P24. Zdarzenia analityczne zanonimizowane. | M |
| NFR-DAN-02 | Akceptacja Regulaminu i Polityki; info o przekazywaniu pytań do AI bez danych identyfikujących | M |
| NFR-DAN-03 | Eksport ≤ 30 s; anonimizacja ≤ 24 h przy zachowaniu spójności statystyk | M |
| NFR-DAN-04 | E-mail, nazwisko, tokeny nie trafiają do logów; zapytania do AI bez PII; historia czatu usuwana (maks. 24 h) | M |
| NFR-DAN-05 | Dane rozliczeniowe 5 lat, potem automatyczna anonimizacja | S |

## Rozszerzalność
| ID | Kryterium | P |
|---|---|---|
| NFR-ROZ-01 | P24, generator PDF, dostawca AI za interfejsami (adaptery), wymienialne bez zmian logiki rezerwacji | S |
| NFR-ROZ-02 | PDF i e-maile w kolejce; obsługa powiadomień P24 idempotentna (bez duplikatów biletów i e-maili) | M |
| NFR-ROZ-03 | Układy sal, strefy i cennik w bazie; zmiana cen nie modyfikuje złożonych zamówień | S |
