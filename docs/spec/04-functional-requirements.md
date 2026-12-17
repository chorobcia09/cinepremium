# 3. Wymagania funkcjonalne
Priorytet MoSCoW: **M** obowiązkowe, **S** ważne, **C** opcjonalne. Cel = CB-xx z `00-index.md`.
Komunikaty w cudzysłowach są **dosłowne** i muszą być identyczne w API.

## 3.1 Konta, logowanie, RODO (FR-AUTH)
| ID | Wymaganie | P | Cel |
|---|---|---|---|
| FR-AUTH-01 | Rejestracja klienta: imię, nazwisko, e-mail, hasło oraz akceptacja Regulaminu i Polityki Prywatności. | M | CB-03, CB-06 |
| FR-AUTH-02 | Imię i nazwisko wymagane, tekst ≤ 255 znaków. | S | CB-03 |
| FR-AUTH-03 | E-mail wymagany, poprawny format, ≤ 255 znaków, unikalny w systemie. | M | CB-03 |
| FR-AUTH-04 | Hasło ≥ 8 znaków, wpisane dwukrotnie przy rejestracji. | M | CB-06 |
| FR-AUTH-05 | Hasło przechowywane wyłącznie jako jednokierunkowy skrót, nigdy nie wyświetlane. | M | CB-06 |
| FR-AUTH-06 | Po udanej rejestracji klient jest automatycznie zalogowany. | M | CB-03 |
| FR-AUTH-07 | Logowanie wszystkich ról (Klient, Obsługa wejścia, Administrator) e-mailem i hasłem. | M | CB-03, CB-06 |
| FR-AUTH-08 | Przy błędnym logowaniu ogólny komunikat „Niepoprawne dane logowania.” bez wskazania pola. | M | CB-06 |
| FR-AUTH-09 | Wylogowanie unieważnia sesję; komunikat „Pomyślnie wylogowano”. | M | CB-06 |
| FR-AUTH-10 | Błędy walidacji rejestracji i logowania przy konkretnych polach. | S | CB-03 |
| FR-AUTH-11 | Zalogowany klient może wyświetlić i edytować imię i nazwisko. | S | CB-03 |
| FR-AUTH-12 | Reset hasła przez e-mail. | S | CB-03 |
| FR-AUTH-13 | Klient może wygenerować i pobrać plik (JSON lub PDF) ze wszystkimi danymi osobowymi i historią zamówień. | M | CB-06 |
| FR-AUTH-14 | Klient może trwale usunąć konto po potwierdzeniu hasłem: natychmiastowa dezaktywacja i w ≤ 24 h nieodwracalna anonimizacja (imię, nazwisko, e-mail) z zachowaniem zanonimizowanej historii rozliczeniowej. | M | CB-06 |
| FR-AUTH-15 | Potwierdzenie adresu e-mail po rejestracji. | C | CB-06 |

## 3.2 Repertuar (FR-MOV)
| ID | Wymaganie | P |
|---|---|---|
| FR-MOV-01 | Strona główna: film wyróżniony = najnowszy film z premierą dziś lub wcześniej i ≥ 1 zaplanowanym przyszłym seansem. Brak filmu → sekcja ukryta. | M |
| FR-MOV-02 | Aktualnie grane: premiera ≤ dziś i ≥ 1 zaplanowany przyszły seans, od najnowszych premier, **bez filmu wyróżnionego**, maks. 12. | M |
| FR-MOV-03 | Nadchodzące premiery: premiera w ciągu najbliższych 90 dni, od najbliższej, maks. 3. | S |
| FR-MOV-04 | Karta szczegółowa filmu; dla nieistniejącego informacja, że film nie został znaleziony. | M |
| FR-MOV-05 | Dane filmu: tytuł, opis, ocena, gatunek, czas trwania (min), data premiery, plakat, baner, grafika wyróżniająca, zwiastun. | M |
| FR-MOV-06 | Repertuar i szczegóły dostępne dla gości bez logowania. | M |
| FR-MOV-07 | Wyszukiwanie i filtrowanie filmów po tytule i gatunku. | C |

## 3.3 Sale i harmonogram (FR-SHW)
| ID | Wymaganie | P |
|---|---|---|
| FR-SHW-01 | Wiele sal; każdy seans przypisany do sali, której nazwa jest wyświetlana przy godzinie. | M |
| FR-SHW-02 | Lista nadchodzących seansów filmu (start ≥ teraz, status ≠ Odwołany), chronologicznie. | M |
| FR-SHW-03 | Film bez nadchodzących seansów → informacja, że nie ma zaplanowanych seansów. | M |
| FR-SHW-04 | Seans: data i godzina rozpoczęcia, godzina zakończenia, sala. | M |
| FR-SHW-05 | Seanse z salami dostępne dla gości. | M |

## 3.4 Plan sali (FR-SEAT)
| ID | Wymaganie | P |
|---|---|---|
| FR-SEAT-01 | Dla seansu plan sali z dostępnością i ceną każdego miejsca. | M |
| FR-SEAT-02 | Miejsce należy do sali, opisane rzędem, numerem, strefą (Normalny, Premium, VIP). | M |
| FR-SEAT-03 | Miejsce niedostępne online, jeśli: (a) ma rezerwację Zarezerwowane na ten seans albo (b) należy do Puli kasowej lub jest Wyłączone z użytku. | M |
| FR-SEAT-04 | Dostępność liczona niezależnie dla każdego seansu i jego sali. | M |
| FR-SEAT-05 | Nieistniejący seans → informacja, że seans nie został znaleziony. | M |
| FR-SEAT-06 | Plan i ceny dostępne dla gości. | M |

## 3.5 Rezerwacja, zamówienia, anulowanie (FR-RES), wszystkie M
| ID | Wymaganie |
|---|---|
| FR-RES-01 | Zalogowany klient rezerwuje 1–10 wolnych miejsc na seans w jednym zamówieniu. |
| FR-RES-02 | Wymagany istniejący, nadchodzący seans i niepusta lista (1–10) miejsc należących do sali seansu i dostępnych w Puli online. |
| FR-RES-03 | To samo miejsce nie może wystąpić w zamówieniu więcej niż raz. |
| FR-RES-04 | Jeśli którekolwiek miejsce jest zajęte, odrzucenie całej rezerwacji z komunikatem „Jedno lub więcej wybranych miejsc jest już zajętych!” i odświeżenie planu. |
| FR-RES-05 | Cena liczona na serwerze jako suma cen miejsc wg aktualnego cennika stref (25 / 35 / 50). |
| FR-RES-06 | Zamówienie przypisane do klienta, z łączną ceną, czasem wygaśnięcia (15 + 2 min) i statusem Oczekujące na płatność. |
| FR-RES-07 | Dla każdego miejsca rezerwacja Zarezerwowane. |
| FR-RES-08 | Zamówienie i rezerwacje powstają razem albo wcale; komunikat „Wystąpił błąd podczas składania rezerwacji”. |
| FR-RES-09 | Po utworzeniu zamówienia i rejestracji w P24 przekierowanie na stronę płatności. Przy chwilowym błędzie bramki: podsumowanie zamówienia z przyciskiem ponowienia płatności. |
| FR-RES-10 | Uniemożliwienie jednoczesnej rezerwacji tego samego miejsca na seans przez dwóch klientów. |
| FR-RES-11 | Blokada rezerwacji na seans rozpoczęty, zakończony albo odwołany. |
| FR-RES-12 | „Moje zamówienia”: numer, status, miejsca, kwota, status zwrotu, dostępne akcje (ponowienie płatności, anulowanie, pobranie PDF). |
| FR-RES-13 | Anulowanie: Oczekujące na płatność w dowolnym momencie (→ Anulowane przed płatnością). Opłacone najpóźniej 60 min przed seansem, jeśli żaden bilet nie był wykorzystany: rezerwacje i bilety Anulowane, miejsca zwolnione, zwrot przez P24. |

## 3.6 Płatności i zwroty (FR-PAY)
| ID | Wymaganie | P |
|---|---|---|
| FR-PAY-01 | Płatność przez Przelewy24 (BLIK, szybkie przelewy, karty). | M |
| FR-PAY-02 | Po zatwierdzeniu wyboru miejsc rejestracja transakcji w P24 i przekierowanie na stronę operatora. | M |
| FR-PAY-03 | Potwierdzenie wpłaty z czasem zatwierdzenia ≤ 15 min od utworzenia zamówienia → Opłacone, aktywne bilety, e-mail z PDF. Dotyczy też potwierdzenia po wygaśnięciu, jeśli wszystkie miejsca są wolne: przywrócenie rezerwacji, Wygasłe → Opłacone. | M |
| FR-PAY-04 | Rezygnacja lub błąd transakcji → zamówienie zostaje Oczekujące na płatność; ponowienie z „Moje zamówienia” do upływu 15 min od utworzenia. | M |
| FR-PAY-05 | Brak opłacenia w 15 min (+ 2 min bufora) → Wygasłe, rezerwacje Anulowane, miejsca zwolnione. | M |
| FR-PAY-06 | Wpłata zatwierdzona po 15 min (zamówienie Oczekujące albo Wygasłe) albo potwierdzenie po wygaśnięciu, gdy miejsce zajął ktoś inny → bilety nieaktywowane, miejsca zwolnione, status Spóźniona wpłata – do zwrotu, automatyczny zwrot przez API P24, e-mail do klienta. | M |
| FR-PAY-07 | Po płatności powrót na stronę kina z potwierdzeniem zakupu, informacją o wysłaniu PDF i przyciskiem do „Moje bilety”. | S |
| FR-PAY-08 | Anulowanie opłaconego (klient wg FR-RES-13, admin ręcznie, odwołanie seansu) oraz spóźniona lub podwójna wpłata → rekord Zwrotu, automatyczny zwrot pełnej kwoty przez API P24, aktualizacja statusu Zwrotu (Zrealizowany / Nieudany) i zamówienia (Zwrot zrealizowany / Zwrot nieudany), potwierdzenie e-mail. | M |

## 3.7 Czatbot AI (FR-AI)
| ID | Wymaganie | P |
|---|---|---|
| FR-AI-01 | Widżet czatu dla Gości i Klientów z informacją na starcie, że rozmówcą jest AI, i zasadami przetwarzania. | M |
| FR-AI-02 | Przy niezdecydowaniu czatbot zadaje pytania pomocnicze (gatunek, nastrój, towarzystwo – solo/randka/rodzina, pora dnia). | S |
| FR-AI-03 | Aktualny dostęp do filmów i nadchodzących seansów; poleca tylko faktycznie grane tytuły (z salą i godzinami). | M |
| FR-AI-04 | Każda propozycja ma uzasadnienie dopasowania i przycisk przejścia do wyboru miejsc na konkretny seans. | S |
| FR-AI-05 | Odpowiedzi ograniczone do tematyki filmowej i oferty kina. | S |
| FR-AI-06 | Reset rozmowy w dowolnym momencie. | C |

## 3.8 Bilety i kontrola wejścia (FR-TCK)
| ID | Wymaganie | P |
|---|---|---|
| FR-TCK-01 | Lista aktywnych biletów w „Moje bilety”. | M |
| FR-TCK-02 | Bilet Aktywny tylko gdy zamówienie Opłacone, bilet niezeskanowany i seans niezakończony. Po zakończeniu seansu niewykorzystane bilety → Wygasły. | M |
| FR-TCK-03 | Bilet: unikalny kod i QR, numer zamówienia, tytuł, plakat, czas trwania, nazwa sali, data i godzina rozpoczęcia oraz zakończenia, rząd, numer, strefa. | M |
| FR-TCK-04 | Bilety posortowane rosnąco wg startu seansu. | S |
| FR-TCK-05 | Historia biletów na zakończone seanse i anulowanych. | C |
| FR-TCK-06 | Po potwierdzeniu płatności automatyczny PDF ze wszystkimi biletami zamówienia (QR, seans, sala, miejsca) jako załącznik e-mail. | M |
| FR-TCK-07 | E-mail z podsumowaniem: tytuł, data i godzina, sala, miejsca, numer zamówienia. | S |
| FR-TCK-08 | Ponowne pobranie PDF z „Moje bilety” lub zlecenie ponownej wysyłki e-mail. | S |
| FR-TCK-09 | Obsługa wejścia wybiera z listy dzisiejszych projekcji seans i salę, skanuje QR lub wpisuje kod; komunikat: Ważny – wpuść na salę / Już wykorzystany / Nieważny lub na inny seans; po potwierdzeniu bilet → Wykorzystany. | M |

## 3.9 Panel administratora i analityka (FR-ADM)
| ID | Wymaganie | P |
|---|---|---|
| FR-ADM-01 | Tworzenie i edycja sal, układ miejsc (rzędy, numery, strefy), przypisanie do Puli online / kasowej / Wyłączone. Zmiana puli lub strefy (w tym wyłączenie) zablokowana przy aktywnej rezerwacji na przyszły seans. | M |
| FR-ADM-02 | Konfiguracja cen stref; zmiana nie wpływa na wcześniejsze zamówienia. | S |
| FR-ADM-03 | Dodawanie, edycja, archiwizacja filmów. Film z seansami tylko archiwizacja, trwałe usunięcie tylko bez seansów. | S |
| FR-ADM-04 | Dodawanie, edycja, odwoływanie seansów (blokada nakładania i ≥ 15 min przerwy w sali). Zmiana sali lub godziny seansu ze sprzedanymi biletami zablokowana. Odwołanie seansu z aktywnymi zamówieniami wymaga potwierdzenia i automatycznie anuluje zamówienia, zleca zwroty (FR-PAY-08) i wysyła e-maile. | M |
| FR-ADM-05 | Przegląd zamówień, statusów płatności P24, zwrotów i wysyłek PDF; ręczny zwrot dla zamówienia; potwierdzenie ręcznego rozliczenia zwrotu nieudanego. | S |
| FR-ADM-06 | Tworzenie kont personelu (Obsługa wejścia / Administrator: imię, nazwisko, e-mail, hasło początkowe) i dezaktywacja. | M |
| FR-ADM-07 | Zanonimizowane zdarzenia analityczne i pulpit KPI: udział online vs kasa, konwersja, średni czas zakupu, średnia cena biletu, skuteczność doradcy AI. | M |
| FR-ADM-08 | Dobowy raport kasowy (data, liczba biletów, przychód PLN) z możliwością poprawy; jeden raport na datę. | M |
