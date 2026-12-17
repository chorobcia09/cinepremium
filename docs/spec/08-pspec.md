# 7. Specyfikacje procesów (PSPEC)
Tablice decyzyjne: T = warunek spełniony, N = niespełniony, – = bez znaczenia, X = akcja wykonywana.
Tablice w PDF są łamane przez układ strony. Tu zostały przepisane wg semantyki tekstu i pseudokodu. **Pseudokod jest wiążący.**

## 7.1 PSPEC 1.0 Konta i prawa RODO
```
REJESTRACJA(dane_rejestracji)
  JEŻELI pole puste lub za długie, email zły lub istnieje w D1, hasło < 8, powtórzenie ≠ hasło lub brak akceptacji
    → 422 z błędami przy polach (FR-AUTH-10)
  zapisz User: role = Klient, is_active = true, password_hash = bcrypt(hasło), gdpr_consent_at = teraz
  zleć e-mail z linkiem potwierdzenia adresu (FR-AUTH-15)
  wyślij zdarzenie_rejestracji
  zwróć token_sesji (FR-AUTH-06)

LOGOWANIE(dane_logowania)
  JEŻELI z tego IP było już 5 prób w ostatniej minucie → 429 (NFR-BEZ-09)
  JEŻELI brak User z email, is_active = false lub hasło nie pasuje → 401 „Niepoprawne dane logowania.” (FR-AUTH-08)
  zwróć token_sesji ważny 24 h z rolą użytkownika (NFR-BEZ-03)

WYLOGOWANIE(token)   → unieważnij token; „Pomyślnie wylogowano” (FR-AUTH-09)

RESET HASŁA(email)
  JEŻELI istnieje aktywny User z tym email: zleć e-mail z linkiem resetu
  zwróć TĘ SAMĄ odpowiedź niezależnie od wyniku (FR-AUTH-12)

EKSPORT  → User zalogowanego klienta + 0{pozycja_zamówienia} w format_eksportu, ≤ 30 s (FR-AUTH-13)

USUNIĘCIE KONTA(hasło)
  JEŻELI hasło nie pasuje → 401
  is_active = false; unieważnij wszystkie tokeny użytkownika
  w ciągu 24 h harmonogram: first_name = last_name = "Anonim", email = "anon-{id}@anonim.invalid", anonymized_at = teraz

KONTO PERSONELU  *tylko Administrator*
  "utworzenie": walidacja jak przy rejestracji; role ∈ {Obsługa_wejścia, Administrator}, gdpr_consent_at = NULL
  "dezaktywacja": is_active = false; unieważnij tokeny użytkownika

EDYCJA KONTA  *tylko własne konto Klienta*
  JEŻELI first_name / last_name puste lub > 255 → 422; zapisz

POTWIERDZENIE E-MAILA(token)
  JEŻELI token nieznany lub już użyty → 422; email_verified_at = teraz

NOWE HASŁO(token, hasło, powtórzenie)
  JEŻELI token nieznany lub użyty, hasło < 8 lub powtórzenie ≠ hasło → 422
  password_hash = bcrypt(hasło); unieważnij token resetu i wszystkie tokeny sesji
```

## 7.2 PSPEC 2.0 Repertuar, sale i pula
```
grany(film) = film.is_active ORAZ film.release_date ≤ dziś
              ORAZ istnieje Screening filmu z status = Zaplanowany i starts_at > teraz
STRONA GŁÓWNA
  wyróżniony = grany film o najpóźniejszej release_date; brak → sekcja ukryta (FR-MOV-01)
  aktualnie grane = pozostałe grane wg release_date malejąco, ≤ 12 (FR-MOV-02)
  nadchodzące = filmy z release_date ∈ (dziś; dziś + 90 dni] wg release_date rosnąco, ≤ 3 (FR-MOV-03)
  wyślij zdarzenie_wizyty

SEANSE FILMU(movie_id)
  JEŻELI film nie istnieje → 404 „Film nie został znaleziony”
  lista = Screening filmu z starts_at ≥ teraz i status ≠ Odwołany, rosnąco wg starts_at
  JEŻELI lista pusta → informacja o braku zaplanowanych seansów

PLAN SALI(screening_id)
  JEŻELI seans nie istnieje → 404 „Seans nie został znaleziony”
  DLA KAŻDEGO Seat sali seansu:
    pool_status ≠ Online → "niedostępne"; seat_id ∈ zajętość_miejsc → "zajęte"; inaczej "wolne"
    cena = current_price_pln strefy zone_code

KONFIGURACJA  *tylko Administrator*  (odmowa → wynik "odmowa" + komunikat; sukces → "zapisano")
  zmiana pool_status / zone_code miejsca: JEŻELI istnieje Reservation Zarezerwowane tego miejsca na seans z starts_at > teraz → odmów
  zmiana ceny strefy: JEŻELI cena ≤ 0 → odmów; zapis nie zmienia unit_price_pln istniejących rezerwacji
  usunięcie filmu: JEŻELI film ma Screening → is_active = false; inaczej usuń (Z12)
  zapis seansu:
    JEŻELI starts_at ≥ ends_at → odmów
    JEŻELI [starts_at; ends_at + 15 min] nakłada się na inny Zaplanowany seans tej sali → odmów
    JEŻELI zmienia się sala lub godzina, a seans ma Reservation Zarezerwowane → odmów
  odwołanie seansu (po potwierdzeniu): status = Odwołany; wyślij odwołanie_seansu do 5.4
```

## 7.3 PSPEC 3.0 Doradca filmowy AI
```
OTWARCIE CZATU: informacja, że rozmówcą jest AI, i zasady przetwarzania (FR-AI-01); zdarzenie "otwarcie_ai"
WIADOMOŚĆ(tekst)
  JEŻELI sesja wysłała ≥ 20 wiadomości w ostatniej minucie → 429 (NFR-BEZ-10)
  dopisz do historii sesji w cache (24 h, Z9)
  zapytanie_do_AI = instrukcja_systemowa + aktualny_repertuar + historia sesji
     *instrukcja ogranicza tematy do filmu i oferty kina (FR-AI-05); bez danych osobowych*
  JEŻELI dostawca nie odpowiada lub zwraca błąd → komunikat o niedostępności i odesłanie do wyszukiwarki repertuaru (NFR-NIE-07)
  przekazuj odpowiedź strumieniowo
  DLA KAŻDEGO rekomendowany_seans: JEŻELI screening_id ∉ aktualny_repertuar → pomiń (FR-AI-03)
KLIKNIĘCIE REKOMENDACJI: zdarzenie "kliknięcie_ai"; przejście do planu sali seansu (FR-AI-04)
RESET ROZMOWY: usuń historię sesji (FR-AI-06)
```

## 7.4 PSPEC 4.1 Weryfikacja wyboru miejsc
Kontrola wstępna. Ostateczną gwarancją jest unikalny indeks częściowy w 4.2.
| Warunek / akcja | R1 | R2 | R3 | R4 | R5 | R6 |
|---|---|---|---|---|---|---|
| W1 seans o screening_id istnieje | N | T | T | T | T | T |
| W2 seans Zaplanowany i starts_at > teraz | – | N | T | T | T | T |
| W3 wybrano 1–10 **różnych** miejsc | – | – | N | T | T | T |
| W4 każde miejsce należy do sali seansu i ma pool_status = Online | – | – | – | N | T | T |
| W5 żadne miejsce nie ma rezerwacji Zarezerwowane na ten seans | – | – | – | – | N | T |
| A1 404 „Seans nie został znaleziony” | X | | | | | |
| A2 422 rezerwacja na ten seans niemożliwa (FR-RES-11) | | X | | | | |
| A3 422 z opisem błędnego wyboru (FR-RES-02/03) | | | X | X | | |
| A4 409 „Jedno lub więcej wybranych miejsc jest już zajętych!” + odśwież plan | | | | | X | |
| A5 dołącz zone_code i current_price_pln, przekaż do 4.2 | | | | | | X |

## 7.5 PSPEC 4.2 Utworzenie zamówienia i rezerwacji
```
ROZPOCZNIJ TRANSAKCJĘ
  Order: order_number = nowy unikalny, user_id, screening_id, status = Oczekujące na płatność,
         created_at = teraz, expires_at = created_at + 17 min
  OrderStatusHistory(from = NULL, to = Oczekujące na płatność, changed_by = Klient)
  DLA KAŻDEGO miejsca: Reservation(order_id, screening_id, seat_id, unit_price_pln = current_price_pln, status = Zarezerwowane)
  JEŻELI naruszony unikalny indeks (screening_id, seat_id) → WYCOFAJ; 409 komunikat FR-RES-04
  kwota_zamówienia = suma unit_price_pln
  5.1 część A (Payment w tej samej transakcji, Z1)
  JEŻELI inny błąd zapisu → WYCOFAJ; 500 „Wystąpił błąd podczas składania rezerwacji”
ZATWIERDŹ
wyślij zdarzenie_zakupu
5.1 część B (rejestracja w P24 po commit) → link_płatności albo komunikat_błędu
zwróć 201 potwierdzenie_zamówienia
```

## 7.6 PSPEC 4.3 Anulowanie zamówienia
Jedna transakcja z blokadą wiersza Order. Każda zmiana statusu zapisuje wpis historii (Z14).
| Warunek / akcja | R1 | R2 | R3 | R4 | R5 |
|---|---|---|---|---|---|
| W1 zamówienie należy do zalogowanego klienta | N | T | T | T | T |
| W2 order_status | – | Oczekujące na płatność | Opłacone | Opłacone | inny |
| W3 do starts_at zostało ≥ 60 min i żaden bilet nie jest Wykorzystany | – | – | T | N | – |
| A1 403 | X | | | | |
| A2 status = Anulowane przed płatnością; rezerwacje Anulowane; płatności Rozpoczęta → Porzucona | | X | | | |
| A3 status = Anulowane (Zwrot zlecony); rezerwacje Anulowane; zlecenie_zwrotu (Anulowanie_klienta) do 5.4 | | | X | | |
| A4 409 anulowanie niedozwolone (FR-RES-13) | | | | X | X |
| A5 zwróć wynik_anulowania | | X | X | | |

Ręczny zwrot admina (F26) i anulowanie przy odwołaniu seansu (F12) realizuje 5.4.

## 7.7 PSPEC 4.4 Udostępnienie zamówień i ponowienie płatności
```
LISTA: zamówienia z user_id = zalogowany, malejąco wg created_at
  akcje:
    "ponów płatność"  JEŻELI status = Oczekujące na płatność ORAZ teraz < created_at + 15 min
    "anuluj"          JEŻELI status = Oczekujące na płatność
                      LUB (status = Opłacone ORAZ starts_at − teraz ≥ 60 min ORAZ brak biletu Wykorzystany)
    "pobierz bilety"  JEŻELI status ∈ {Opłacone, Zrealizowane}
PONOWIENIE PŁATNOŚCI(order_id)
  JEŻELI cudze → 403
  JEŻELI status ≠ Oczekujące na płatność LUB teraz ≥ created_at + 15 min → 409 (FR-PAY-04)
  5.1 część A i B → link_płatności albo komunikat_błędu
```

## 7.8 PSPEC 5.1 Rejestracja transakcji w Przelewy24
```
CZĘŚĆ A – w transakcji bazy (z 4.2 albo osobno przy ponowieniu z 4.4)
  każda Payment zamówienia ze statusem Rozpoczęta → Porzucona (Z1)
  nowa Payment: p24_session_id = nowy unikalny, amount_pln = kwota_zamówienia, status = Rozpoczęta,
                created_at = teraz, notification_count = 0
CZĘŚĆ B – po zatwierdzeniu transakcji
  rejestracja_transakcji: kwota_w_groszach = amount_pln × 100, "PLN", email klienta, returnUrl, statusUrl
  "przyjęta" → link_płatności; "odrzucona" lub brak odpowiedzi → komunikat_błędu, zamówienie pozostaje Oczekujące (FR-RES-09)
```

## 7.9 PSPEC 5.2 Obsługa powiadomienia o wpłacie
```
POWIADOMIENIE
  JEŻELI podpis niepoprawny LUB IP spoza P24 → 400 (NFR-BEZ-06)
  znajdź Payment po p24_session_id; brak → 400
  JEŻELI kwota_w_groszach ≠ amount_pln × 100 → 400
  ROZPOCZNIJ TRANSAKCJĘ; zablokuj wiersze Payment i Order
    JEŻELI payment.status = Zatwierdzona → notification_count += 1; ZATWIERDŹ; 200 (Z2)
    payment: status = Zatwierdzona, p24_order_id, approved_at = czas_zatwierdzenia, notification_count += 1
    w_terminie = approved_at ≤ order.created_at + 15 min (Z3)
    akcje z tablicy 5.2
  ZATWIERDŹ; 200
POWRÓT KLIENTA ZE STRONY PŁATNOŚCI(order_id)
  zwróć wynik_płatności (FR-PAY-07)
  JEŻELI status = Opłacone: zdarzenie_opłacenia z czasem od rozpoczęcia zakupu w tej sesji
```
| Warunek / akcja | R1 | R2 | R3 | R4 | R5 | R6 | R7 | R8 |
|---|---|---|---|---|---|---|---|---|
| W1 order_status | Oczekujące | Oczekujące | Wygasłe | Wygasłe | Wygasłe | Opłacone | Anulowane przed płatnością | inny |
| W2 w_terminie | T | N | T | T | N | – | – | – |
| W3 żadne miejsce zamówienia nie ma innej rezerwacji Zarezerwowane | – | – | T | N | – | – | – | – |
| A1 status = Opłacone; rezerwacje Zarezerwowane; inne płatności Rozpoczęta → Porzucona; sygnał_opłacenia do 6.0 | X | | X | | | | | |
| A2 status = Spóźniona wpłata – do zwrotu; rezerwacje Anulowane; zlecenie_zwrotu_wpłaty (Spóźniona_wpłata); e-mail do klienta (FR-PAY-06) | | X | | X | X | | | |
| A3 status bez zmian; zlecenie_zwrotu_wpłaty (Podwójna_wpłata) (Z4) | | | | | | X | | X |
| A4 status bez zmian; zlecenie_zwrotu_wpłaty (Anulowanie_klienta) | | | | | | | X | |
| A5 wpis OrderStatusHistory z changed_by = Przelewy24 | X | X | X | X | X | | | |

W R3 przywrócenie rezerwacji podlega indeksowi częściowemu. Jeśli w tej samej chwili miejsce zarezerwuje inny klient, zapis jest wycofywany i stosuje się R4. „Inny” w R8 to: Spóźniona wpłata – do zwrotu, Anulowane (Zwrot zlecony), Zwrot zrealizowany, Zwrot nieudany, Zrealizowane.

## 7.10 PSPEC 5.3 Wygaszanie zamówień (harmonogram co minutę)
```
DLA KAŻDEGO Order ze statusem Oczekujące na płatność i expires_at ≤ teraz
  TRANSAKCJA; zablokuj wiersz Order
    JEŻELI status nadal Oczekujące:
      status = Wygasłe; rezerwacje Anulowane; płatności Rozpoczęta → Porzucona; historia changed_by = System
DLA KAŻDEGO Order ze statusem Opłacone, którego seans ma ends_at ≤ teraz
  status = Zrealizowane; historia changed_by = System (FR-TCK-02)
```
Blokada wiersza i ponowne sprawdzenie statusu rozstrzygają wyścig z 5.2.

## 7.11 PSPEC 5.4 Obsługa zwrotów
```
UTWÓRZ ZWROT(payment, reason): Refund(payment_id, reason, status = Zlecony, attempt_count = 0); kolejka WYKONANIE ZWROTU
ZLECENIE Z 4.3(order, Anulowanie_klienta): UTWÓRZ ZWROT(zatwierdzona Payment zamówienia); sygnał_anulowania
ZLECENIE Z 5.2(payment, reason): UTWÓRZ ZWROT(payment, reason)
RĘCZNY ZWROT ADMINISTRATORA(order)
  JEŻELI status ≠ Opłacone → 409
  status = Anulowane (Zwrot zlecony); rezerwacje Anulowane; historia changed_by = Administrator
  UTWÓRZ ZWROT(zatwierdzona Payment, Ręczny_admin); sygnał_anulowania
ODWOŁANIE SEANSU(screening)
  DLA KAŻDEGO Order seansu:
    Oczekujące → Anulowane przed płatnością; rezerwacje Anulowane; płatności Rozpoczęta → Porzucona
    Opłacone → Anulowane (Zwrot zlecony); rezerwacje Anulowane; UTWÓRZ ZWROT(…, Odwołanie_seansu); sygnał_anulowania
    historia changed_by = Administrator; e-mail do klienta o odwołaniu (FR-ADM-04)
WYKONANIE ZWROTU(refund)  *kolejka*
  zlecenie_zwrotu_P24 z kwota_w_groszach = payment.amount_pln × 100; attempt_count += 1
  JEŻELI "odrzucona" lub brak odpowiedzi:
    attempt_count < 3 → ponów zadanie po 5 min (Z5); inaczej ZWROT NIEUDANY
POWIADOMIENIE O ZWROCIE
  podpis / IP niepoprawne → 400
  JEŻELI refund.status ≠ Zlecony → 200 bez zmian
  JEŻELI zwrot wykonany:
    refund: Zrealizowany, p24_refund_id, completed_at = teraz
    JEŻELI order ∈ {Anulowane (Zwrot zlecony), Spóźniona wpłata – do zwrotu} → Zwrot zrealizowany; historia changed_by = Przelewy24
    e-mail z potwierdzeniem zwrotu (FR-PAY-08)
  INACZEJ: ZWROT NIEUDANY
  200
ZWROT NIEUDANY(refund)
  refund.status = Nieudany; alert_zwrotu w rejestrze (Z5)
  JEŻELI order ∈ {Anulowane (Zwrot zlecony), Spóźniona wpłata – do zwrotu} → Zwrot nieudany; historia
ROZLICZENIE RĘCZNE(refund)  *Administrator*
  JEŻELI refund.status ≠ Nieudany → 409
  refund: Zrealizowany, completed_at = teraz
  JEŻELI order = Zwrot nieudany → Zwrot zrealizowany; historia changed_by = Administrator
REJESTR ZAMÓWIEŃ  *Administrator*
  pozycja_rejestru dla każdego Order malejąco wg created_at: Order, kwota, wszystkie Payment, (Refund)
  alert_zwrotu dla każdego Refund Nieudany
```
Zwrot Podwójna_wpłata albo wpłaty za zamówienie anulowane przed płatnością nie zmienia statusu zamówienia.

## 7.12 PSPEC 6.0 Bilety PDF i kontrola QR
```
SYGNAŁ OPŁACENIA(order)
  JEŻELI zamówienie ma już bilety → KONIEC (idempotencja, NFR-ROZ-02)
  DLA KAŻDEJ rezerwacji: Ticket(ticket_code = nowy unikalny, qr_code_hash = SHA-256(treść_kodu_QR), status = Aktywny)
  TicketDelivery(status = Oczekująca, attempt_count = 0); kolejka WYSYŁKA
WYSYŁKA(delivery)  *kolejka*
  wygeneruj bilety_PDF; wyślij e-mail z podsumowaniem (FR-TCK-06/07); attempt_count += 1
  przyjęta → Wysłana, sent_at = teraz
  INACZEJ JEŻELI attempt_count < 4 → next_attempt_at = teraz + [1 | 5 | 15] min dla attempt_count [1 | 2 | 3]; ponów
  INACZEJ → Błąd, error_code; bilety pozostają Aktywne
SYGNAŁ ANULOWANIA(order): bilety Aktywny → Anulowany
ŻĄDANIE BILETÓW(order)  *Klient – tylko własne; Administrator – dowolne*
  JEŻELI brak biletów → 409
  "pobranie" → bilety_PDF; "ponowna_wysyłka" → nowa TicketDelivery + kolejka
STATUS WYSYŁEK  *Administrator*: order_number + wszystkie TicketDelivery (status, attempt_count, sent_at, error_code)
PONOWNA WYSYŁKA  *Administrator*: brak biletów → 409; nowa TicketDelivery(Oczekująca, 0) + kolejka
LISTA SEANSÓW  *Obsługa wejścia*: seanse Zaplanowane z starts_at w bieżącym dniu Europe/Warsaw
WERYFIKACJA(screening_id, kod_biletu): tablica 6.0
ZAKOŃCZENIE SEANSU  *co minutę*: bilety Aktywny seansów z ends_at ≤ teraz → Wygasły
```
| Warunek / akcja | R1 | R2 | R3 | R4 | R5 |
|---|---|---|---|---|---|
| W1 kod wskazuje istniejący Ticket | N | T | T | T | T |
| W2 bilet dotyczy wybranego seansu | – | N | T | T | T |
| W3 ticket_status | – | – | Aktywny | Wykorzystany | Wygasły lub Anulowany |
| A1 „Nieważny lub na inny seans” | X | X | | | X |
| A2 „Ważny – wpuść na salę” z rzędem i miejscem | | | X | | |
| A3 po potwierdzeniu: UPDATE status = Wykorzystany, scanned_at = teraz WHERE status = Aktywny | | | X | | |
| A4 „Już wykorzystany” z scanned_at | | | | X | |

Jeśli UPDATE w A3 nie zmieni wiersza (skan na innym stanowisku), wykonaj A4.

## 7.13 PSPEC 7.0 Analityka i raporty KPI
```
ZDARZENIE(session_hash, event_type, duration_sec): zapisz AnalyticsEvent bez identyfikatora użytkownika i PII
RAPORT KASOWY  *Administrator*
  ticket_count < 0 LUB revenue_pln < 0 → 422
  istnieje raport z report_date → popraw; inaczej utwórz z entered_by_id = Administrator (Z8)
PULPIT KPI(okres)
  bilety_online = liczba rezerwacji zamówień Opłacone lub Zrealizowane utworzonych w okresie
  bilety_online_w_dniach_z_raportem = część bilety_online z dni okresu, w których jest raport kasowy
  udział_online = bilety_online_w_dniach_z_raportem / (bilety_online_w_dniach_z_raportem + Σ ticket_count) dla dni z raportem
  konwersja = |distinct session_hash z "opłacenie"| / |distinct session_hash z "wizyta"|
  średni_czas_zakupu = avg(duration_sec) zdarzeń "opłacenie"
  średnia_cena_biletu = avg(unit_price_pln) rezerwacji z bilety_online
  skuteczność_AI = count("kliknięcie_ai") / count("otwarcie_ai")
  mianownik = 0 → "brak danych"
```
