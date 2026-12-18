# 6. Słownik danych (notacja DeMarco)
`+` sekwencja · `[a | b]` wybór · `n{x}m` iteracja · `(x)` opcjonalne · `@` identyfikator · `*komentarz*`. Kwoty w PLN, czas w UTC.

## Przepływy istotne dla API (6.2)
| Nazwa | Definicja |
|---|---|
| dane_rejestracji | first_name + last_name + email + hasło + powtórzenie_hasła + akceptacja_regulaminu |
| dane_logowania | email + hasło |
| token_sesji | ciąg_tokenu *ważny 24 h* |
| żądanie_RODO | ["eksport" + format_eksportu \| "usunięcie" + hasło] |
| kopia_danych | User + 0{pozycja_zamówienia} *w formacie format_eksportu* |
| konto_personelu | ["utworzenie" + first_name + last_name + email + hasło + role \| "dezaktywacja" + @user_id] *role ≠ Klient* |
| żądanie_konta | ["edycja" + first_name + last_name \| "reset_hasła" + email \| "nowe_hasło" + ciąg_tokenu + hasło + powtórzenie_hasła \| "potwierdzenie_e-mail" + ciąg_tokenu] |
| zapytanie_o_ofertę | ["strona_główna" \| "film" + @movie_id \| "seanse" + @movie_id \| "plan_sali" + @screening_id \| "wyszukiwanie" + (fraza) + (genre)] |
| oferta | [strona_główna \| karta_filmu \| lista_seansów_filmu \| plan_sali \| 0{karta_filmu} \| komunikat_błędu] |
| strona_główna | (karta_filmu) + 0{karta_filmu}12 + 0{karta_filmu}3 *wyróżniony, aktualnie grane, nadchodzące* |
| karta_filmu | @movie_id + title + description + genre + duration_min + rating + release_date + poster_url + banner_url + (featured_image_url) + trailer_url |
| lista_seansów_filmu | 0{@screening_id + starts_at + ends_at + Hall.name} |
| plan_sali | @screening_id + Hall.name + 1{miejsce_planu} |
| miejsce_planu | @seat_id + row_label + seat_number + grid_row + grid_column + zone_code + current_price_pln + dostępność |
| konfiguracja_oferty | [Hall + 1{Seat} \| PricingZone \| Movie \| Screening \| "odwołanie" + @screening_id] |
| wynik_konfiguracji | ["zapisano" \| "odmowa" + komunikat_błędu] |
| zajętość_miejsc | @screening_id + 0{@seat_id} *rezerwacje Zarezerwowane* |
| odwołanie_seansu | @screening_id |
| wiadomość_do_AI | 1{znak} *≤ 20 wiadomości/min na sesję* |
| rekomendacja_AI | tekst_odpowiedzi + 0{rekomendowany_seans} |
| rekomendowany_seans | @screening_id + title + Hall.name + starts_at + uzasadnienie |
| aktualny_repertuar | 0{title + genre + duration_min + 1{@screening_id + starts_at + Hall.name}} |
| zdarzenie_AI | session_hash + ["otwarcie_ai" \| "kliknięcie_ai"] |
| wybór_miejsc | @screening_id + 1{@seat_id}10 |
| żądanie_anulowania | @order_id |
| żądanie_zamówień | ["lista" \| "ponowienie_płatności" + @order_id] |
| odmowa_rezerwacji | kod_HTTP + komunikat_błędu *404 „Seans nie został znaleziony”; 409 „Jedno lub więcej wybranych miejsc jest już zajętych!”; 422 błędy przy polach; 500 „Wystąpił błąd podczas składania rezerwacji”* |
| potwierdzenie_zamówienia | order_number + order_status + kwota_zamówienia + expires_at + 1{miejsce_zamówienia}10 |
| wynik_anulowania | order_number + order_status |
| lista_zamówień | 0{pozycja_zamówienia} |
| pozycja_zamówienia | order_number + order_status + title + starts_at + 1{miejsce_zamówienia}10 + kwota_zamówienia + (refund_status) + 0{akcja_zamówienia}3 |
| miejsce_zamówienia | row_label + seat_number + zone_code + unit_price_pln |
| kwota_zamówienia | *suma unit_price_pln rezerwacji, liczona na serwerze* numeric(10,2) |
| termin_seansu | @screening_id + title + starts_at + ends_at |
| status_biletów_zamówień | 0{@order_id + 1{ticket_status}10} |
| zweryfikowany_wybór | @screening_id + 1{@seat_id + row_label + seat_number + zone_code + current_price_pln}10 |
| zlecenie_płatności | @order_id + kwota_zamówienia + email |
| zlecenie_zwrotu | @order_id + reason |
| zdarzenie_zakupu | session_hash + "start_zakupu" |
| rejestracja_transakcji | p24_session_id + kwota_w_groszach + "PLN" + email + opis_zamówienia + adres_powrotu + adres_powiadomień |
| powiadomienie_o_wpłacie | p24_session_id + p24_order_id + kwota_w_groszach + czas_zatwierdzenia + status_transakcji_P24 + podpis |
| zlecenie_zwrotu_P24 | @refund_id + p24_order_id + kwota_w_groszach |
| powiadomienie_o_zwrocie | @refund_id + p24_refund_id + status_zwrotu_P24 + podpis |
| odpowiedź_P24 | ["przyjęta" \| "odrzucona" + error_code] |
| link_płatności | adres_URL *strona płatności P24 dla p24_session_id* |
| wynik_płatności | order_number + order_status |
| rozliczenie_zwrotu | @refund_id |
| rejestr_zamówień | 0{pozycja_rejestru} + 0{alert_zwrotu} |
| pozycja_rejestru | Order + kwota_zamówienia + 1{Payment} + (Refund) |
| alert_zwrotu | @refund_id + order_number *zwrot Nieudany (Z5)* |
| zlecenie_zwrotu_wpłaty | @payment_id + reason |
| sygnał_opłacenia / sygnał_anulowania | @order_id |
| dane_seansu | title + poster_url + duration_min + Hall.name + starts_at + ends_at + 1{row_label + seat_number + zone_code}10 |
| żądanie_biletów | @order_id + ["pobranie" \| "ponowna_wysyłka"] |
| bilety_PDF | 1{bilet_PDF}10 |
| bilet_PDF | ticket_code + kod_QR + order_number + title + poster_url + duration_min + Hall.name + starts_at + ends_at + row_label + seat_number + zone_code |
| wybór_seansu | @screening_id |
| kod_biletu | [ticket_code \| treść_kodu_QR] |
| lista_seansów | 0{@screening_id + title + Hall.name + starts_at} *seanse dnia bieżącego* |
| wynik_weryfikacji | ["ważny" \| "wykorzystany" \| "nieważny"] + (row_label + seat_number) + (scanned_at) |
| raport_kasowy | report_date + ticket_count + revenue_pln |
| pulpit_KPI | 1{nazwa_wskaźnika + wartość_wskaźnika} + okres |
| żądanie_ponownej_wysyłki | @order_id |
| status_wysyłki_biletów | 0{order_number + TicketDelivery} |
| zdarzenie_rejestracji | session_hash + "rejestracja" |
| zdarzenie_wizyty | session_hash + "wizyta" + (duration_sec) |
| zdarzenie_opłacenia | session_hash + "opłacenie" + (duration_sec) |

## Elementy danych (6.4), wybrane z ograniczeniami
| Element | Definicja |
|---|---|
| first_name, last_name | 1–255 znaków; po anonimizacji „Anonim” |
| email | 3–255, poprawny, unikalny; po anonimizacji „anon-{id}@anonim.invalid” |
| hasło | 8–72 znaki (72 bajty = limit bcrypt), niezapisywane |
| powtórzenie_hasła | identyczne z hasłem |
| name (Hall) | 1–100, unikalna |
| row_label | 1–3 litery lub cyfry |
| seat_number | 1–999 |
| grid_row, grid_column | 1–999 |
| title | 1–255 · description: 0..n znaków · genre: 1–100 · duration_min 1–999 · rating 0,0–10,0 (jedno miejsce po przecinku) |
| poster_url, banner_url, trailer_url, featured_image_url | URL 1–500 |
| current_price_pln | 0,01–99 999,99 |
| order_number | 1–20 znaków, unikalny |
| p24_session_id | 1–100, unikalny, nadawany przez system |
| amount_pln | 0,01–99 999 999,99 |
| ticket_code | 1–20, unikalny |
| qr_code_hash | 64 hex, SHA-256 treści kodu QR |
| session_hash | 64 hex, skrót sesji z solą zmienianą codziennie |
| duration_sec | 0–86 400 |
| ticket_count | 0–2 147 483 647 · revenue_pln 0,00–9 999 999 999,99 |
| notification_count, attempt_count | 0–999 |
| kwota_w_groszach | amount_pln × 100 |
| akceptacja_regulaminu | true; czas zapisany w gdpr_consent_at |
| treść_kodu_QR | 1–255 znaków; w bazie tylko qr_code_hash |
| kod_QR | obraz ≥ 35×35 mm |
| komunikat_błędu | kod_HTTP + tekst *jednolity format JSON (NFR-NIE-07)* |
| nazwa_wskaźnika | ["udział online vs kasa" \| "konwersja" \| "średni czas zakupu" \| "średnia cena biletu" \| "skuteczność doradcy AI"] |
| wartość_wskaźnika | [liczba \| "brak danych"] |
| okres | data_od + data_do, data_od ≤ data_do |
| opis_zamówienia | 1–255, zawiera order_number |
| podpis | 96 hex, SHA-384 |
| uzasadnienie | dlaczego film pasuje do rozmowy (FR-AI-04) |
| wiadomość_czatu | ["użytkownik" \| "doradca"] + tekst |

## Dziedziny wartości (6.5)
Kody i etykiety są w `00-index.md` (sekcja „Kody enumów”). Dodatkowo: **kod_HTTP** ∈ {200, 201, 400, 401, 403, 404, 409, 422, 429, 500}.
