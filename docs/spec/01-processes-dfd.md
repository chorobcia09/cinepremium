# 2.1–2.2 Proces główny i diagramy przepływu danych (DFD)

## 2.1 Rezerwacja → Płatność → Bilet → Wejście (6 etapów)
1. **Wybór filmu i seansu** (Gość/Klient): repertuar albo doradca AI (FR-AI-02), wybór filmu, dnia, godziny i sali, potem przejście do planu sali.
2. **Wybór miejsc i inicjacja zamówienia** (Klient): 1–10 wolnych miejsc (FR-RES-01). **W jednej transakcji bazy** system sprawdza dostępność, tworzy Zamówienie (Oczekujące na płatność), Rezerwacje (Zarezerwowane) i rekord Płatności. **Po zatwierdzeniu transakcji** rejestruje płatność w P24 (FR-PAY-02, Z1).
3. **Płatność** (Klient → P24): przekierowanie na bramkę, zapłata. P24 wysyła asynchroniczny webhook.
4. **Finalizacja** (System): po weryfikacji podpisu (NFR-BEZ-06) zamówienie przechodzi w Opłacone. Dla każdego miejsca powstaje Bilet (Aktywny, unikalny QR), a do kolejki trafia generowanie PDF i wysyłka e-mail (FR-TCK-06). Wpłata zatwierdzona po 15 min jest zwracana (FR-PAY-06).
5. **Dostarczenie**: e-mail z PDF. Bilety są dostępne w „Moje bilety”, szczegóły w „Moje zamówienia”.
6. **Weryfikacja przy wejściu**: bileter wybiera seans (FR-TCK-09), skanuje QR, a bilet przechodzi w Wykorzystany. Po zakończeniu seansu zamówienie ma status Zrealizowane.

## DFD poziom 0 (kontekst): proces „0. System CinePremium”
| Nr | Kierunek | Nazwa | Dane |
|---|---|---|---|
| K1 | Gość → System | żądanie_gościa | rejestracja, reset hasła, potwierdzenie e-mail, zapytania o ofertę i plan sali, wiadomości AI |
| K2 | System → Gość | odpowiedź_dla_gościa | token sesji, repertuar i plan sali, rekomendacje AI |
| K3 | Klient → System | żądanie_klienta | logowanie, edycja konta, reset hasła, potwierdzenie e-mail, oferta, plan sali, wybór 1–10 miejsc, anulowanie, ponowienie płatności, żądania RODO, pobranie i ponowna wysyłka biletów, wiadomości AI |
| K4 | System → Klient | odpowiedź_dla_klienta | token, oferta, plan, link P24, wynik płatności, statusy i lista zamówień, bilety PDF, kopia danych RODO, rekomendacje AI |
| K5 | Obsługa wejścia → System | żądanie_obsługi_wejścia | logowanie, wybór seansu, kod QR lub kod biletu |
| K6 | System → Obsługa wejścia | odpowiedź_dla_obsługi_wejścia | token, lista dzisiejszych seansów, wynik weryfikacji (ważny / wykorzystany / nieważny) |
| K7 | Administrator → System | polecenie_administratora | logowanie, konfiguracja sal, puli, cennika, filmów i seansów, konta personelu, raporty kasowe, zlecenia zwrotów, ponowna wysyłka biletów |
| K8 | System → Administrator | informacja_dla_administratora | token, wynik konfiguracji, pulpit KPI, rejestr zamówień, statusy płatności, zwrotów i wysyłek |
| K9 | System → Dostawca AI | zapytanie_do_AI | kontekst repertuaru i historia czatu (bez danych osobowych) |
| K10 | Dostawca AI → System | odpowiedź_AI | strumieniowana rekomendacja |
| K11 | System → P24 | zlecenie_do_P24 | rejestracja transakcji (kwota, sesja), zlecenie zwrotu |
| K12 | P24 → System | powiadomienie_P24 | powiadomienie o wpłacie lub zwrocie (podpis CRC/SHA-384), odpowiedź na rejestrację i zwrot |
| K13 | System → Serwer pocztowy | zlecenie_wysyłki_wiadomości | bilety PDF, informacja o zwrocie i spóźnionej wpłacie, link resetu hasła i potwierdzenia e-mail |
| K14 | Serwer pocztowy → System | potwierdzenie_przyjęcia_wiadomości | przyjęcie albo kod błędu |

## DFD poziom 1: procesy i magazyny
Procesy: **1.0** Konta i prawa RODO · **2.0** Repertuar, sale i pula · **3.0** Doradca filmowy AI · **4.0** Rezerwacja i zamówienia · **5.0** Płatności i zwroty · **6.0** Bilety PDF i kontrola QR · **7.0** Analityka i raporty KPI.
Magazyny: **D1** Użytkownicy · **D2** Repertuar, sale, miejsca, cennik · **D3** Zamówienia, rezerwacje, zwroty · **D4** Bilety · **D5** Zdarzenia KPI i raporty kasowe.

| Nr | Źródło → cel | Nazwa | Dane |
|---|---|---|---|
| F1 | Gość ↔ 1.0 | dane_rejestracji, żądanie_konta / token_sesji | rejestracja, reset hasła, potwierdzenie e-mail / token |
| F2 | Klient ↔ 1.0 | dane_logowania, żądanie_RODO, żądanie_konta / token_sesji, kopia_danych | logowanie, edycja, reset, potwierdzenie, eksport, usunięcie |
| F3 | Obsługa wejścia ↔ 1.0 | dane_logowania / token_sesji | |
| F4 | Administrator ↔ 1.0 | dane_logowania, konto_personelu / token_sesji | zakładanie i dezaktywacja kont personelu |
| F5 | 1.0 ↔ D1 | rekord_użytkownika | zapis, odczyt, anonimizacja |
| F6 | 1.0 ↔ Poczta | zlecenie_wysyłki_wiadomości / potwierdzenie | link resetu i potwierdzenia e-mail |
| F7, F8 | Gość/Klient ↔ 2.0 | zapytanie_o_ofertę / oferta | repertuar, seanse, plan sali |
| F9 | Administrator ↔ 2.0 | konfiguracja_oferty / wynik_konfiguracji | sale, pula, cennik, filmy, seanse, odwołanie seansu / zapisano albo odmowa |
| F10 | 2.0 ↔ D2 | rekord_oferty | |
| F11 | D3 → 2.0 | zajętość_miejsc | miejsca z rezerwacją Zarezerwowane |
| F12 | 2.0 → 5.0 | odwołanie_seansu | odwołany seans do anulowania i zwrotu |
| F13, F14 | Gość/Klient ↔ 3.0 | wiadomość_do_AI / rekomendacja_AI | |
| F15 | D2 → 3.0 | aktualny_repertuar | filmy i nadchodzące seanse |
| F16 | 3.0 ↔ Dostawca AI | zapytanie_do_AI / odpowiedź_AI | |
| F17 | 3.0 → 7.0 | zdarzenie_AI | otwarcie czatu, kliknięcie rekomendacji |
| F18 | Klient ↔ 4.0 | wybór_miejsc, żądanie_anulowania, żądanie_zamówień / odmowa_rezerwacji, potwierdzenie_zamówienia, wynik_anulowania, lista_zamówień | |
| F19 | D2 → 4.0 | układ_i_cennik_sali, termin_seansu | |
| F20 | 4.0 ↔ D3 | rekord_zamówienia, zajętość_miejsc | |
| F21 | 4.0 → 5.0 | zlecenie_płatności, zlecenie_zwrotu | |
| F22 | 4.0 → 7.0 | zdarzenie_zakupu | start zakupu |
| F23 | 5.0 ↔ P24 | zlecenie_do_P24 / powiadomienie_P24 | |
| F24 | 5.0 ↔ D3 | rekord_płatności | płatności, zwroty, statusy, historia statusów (poziom 2: F24.1 5.1→D3, F24.2 5.2↔D3, F24.3 5.3↔D3, F24.4 5.4↔D3) |
| F25 | 5.0 → Klient | link_płatności, komunikat_błędu, wynik_płatności | |
| F26 | Administrator ↔ 5.0 | zlecenie_zwrotu, rozliczenie_zwrotu / rejestr_zamówień | ręczny zwrot, ręczne rozliczenie |
| F27 | 5.0 → 6.0 | sygnał_opłacenia, sygnał_anulowania | |
| F28 | 5.0 ↔ Poczta | zlecenie_wysyłki_wiadomości | spóźniona wpłata, odwołanie seansu, zwrot |
| F29 | D1 → 6.0 | adres_email_klienta | |
| F30 | D2 → 6.0 | dane_seansu | |
| F31 | D3 → 6.0 | dane_rezerwacji | |
| F32 | 6.0 ↔ D4 | rekord_biletu | bilety, statusy, wysyłki |
| F33 | Klient ↔ 6.0 | żądanie_biletów / bilety_PDF | pobranie lub ponowna wysyłka |
| F34 | Obsługa wejścia ↔ 6.0 | wybór_seansu, kod_biletu / lista_seansów, wynik_weryfikacji | |
| F35 | 6.0 ↔ Poczta | zlecenie_wysyłki_wiadomości | bilety PDF |
| F36 | D3 → 7.0 | dane_sprzedaży | opłacone zamówienia i ceny |
| F37 | Administrator ↔ 7.0 | raport_kasowy / pulpit_KPI | |
| F38 | 7.0 ↔ D5 | rekord_analityczny | |
| F39 | Administrator ↔ 6.0 | żądanie_ponownej_wysyłki / status_wysyłki_biletów | FR-ADM-05 |
| F40 | 1.0 → 7.0 | zdarzenie_rejestracji | |
| F41 | 2.0 → 7.0 | zdarzenie_wizyty | |
| F42 | 5.0 → 7.0 | zdarzenie_opłacenia | |
| F43 | D4 → 4.0 | status_biletów_zamówień | warunek anulowania (FR-RES-13) |
| F44 | D2 → 5.0 | termin_seansu | zamykanie zamówień po seansie (FR-TCK-02) |

## DFD poziom 2
**Proces 4.0**: 4.1 Weryfikacja wyboru miejsc · 4.2 Utworzenie zamówienia i rezerwacji · 4.3 Anulowanie zamówienia · 4.4 Udostępnienie zamówień i ponowienie płatności.
F18.1 Klient→4.1 wybór_miejsc · F18.2 4.1→Klient odmowa_rezerwacji · F18.3 4.2→Klient potwierdzenie_zamówienia, odmowa_rezerwacji · F18.4 Klient→4.3 żądanie_anulowania · F18.5 4.3→Klient wynik_anulowania · F18.6 Klient↔4.4 żądanie_zamówień / lista_zamówień · F19.1 D2→4.1 układ_i_cennik_sali · F19.2 D2→4.3 termin_seansu · F19.3 D2→4.4 termin_seansu · F20.1 D3→4.1 zajętość_miejsc · F20.2 4.2→D3, F20.3 4.3→D3, F20.4 D3→4.4 rekord_zamówienia · F21.1 4.2→5.0, F21.2 4.4→5.0 zlecenie_płatności · F21.3 4.3→5.0 zlecenie_zwrotu · F22 4.2→7.0 zdarzenie_zakupu · F43.1 D4→4.3, F43.2 D4→4.4 status_biletów_zamówień · **P4.1** 4.1→4.2 zweryfikowany_wybór.

**Proces 5.0**: 5.1 Rejestracja transakcji w P24 · 5.2 Obsługa powiadomienia o wpłacie · 5.3 Wygaszanie zamówień (co minutę: nieopłacone po 17 min, opłacone po zakończeniu seansu) · 5.4 Obsługa zwrotów.
F21.1/F21.2 4.0→5.1 · F21.3 4.0→5.4 · F12 2.0→5.4 · F23.1 5.1↔P24 rejestracja_transakcji / odpowiedź_P24 · F23.2 P24→5.2 powiadomienie_o_wpłacie · F23.3 5.4↔P24 zlecenie_zwrotu_P24 / odpowiedź_P24 · F23.4 P24→5.4 powiadomienie_o_zwrocie · F24.1–F24.4 5.1–5.4↔D3 rekord_płatności · F25.1 5.1→Klient link_płatności, komunikat_błędu · F25.2 5.2→Klient wynik_płatności · F26 Administrator↔5.4 · F27.1 5.2→6.0 sygnał_opłacenia · F27.2 5.4→6.0 sygnał_anulowania · F28.1 5.2→Poczta · F28.2 5.4→Poczta · F42 5.2→7.0 · F44 D2→5.3 · **P5.1** 5.2→5.4 zlecenie_zwrotu_wpłaty.
