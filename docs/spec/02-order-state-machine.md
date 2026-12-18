# 2.3 Cykl życia zamówienia, rezerwacji i biletu

Zamówienie ma 9 statusów. Status rezerwacji i biletów **wynika** ze statusu zamówienia. Zmiana statusu pojedynczego biletu (np. skan pierwszego z grupy) **nie zamyka** zamówienia. Każda zmiana statusu zamówienia jest zapisywana w `order_status_history` w tej samej transakcji (Z14).
Stany końcowe: **Anulowane przed płatnością, Zrealizowane, Zwrot zrealizowany**. Wygasłe kończy cykl, jeśli nie dotrze potwierdzenie wpłaty. Jeśli dotrze, zamówienie przechodzi w Opłacone albo Spóźniona wpłata – do zwrotu (przejścia 6 i 7).

## Statusy
| Zamówienie (kod) | Rezerwacje | Bilety | Znaczenie |
|---|---|---|---|
| Oczekujące na płatność (`pending_payment`) | Zarezerwowane (blokada 15 min + 2 min) | brak | stan początkowy; ponowienie płatności możliwe do 15. minuty (FR-PAY-04) |
| Anulowane przed płatnością (`cancelled_before_payment`) | Anulowane | brak | **końcowy**; klient anulował nieopłacone (FR-RES-13) albo admin odwołał seans (FR-ADM-04) |
| Wygasłe (`expired`) | Anulowane | brak | brak zatwierdzonej wpłaty po 17 min (FR-PAY-05) |
| Opłacone (`paid`) | Zarezerwowane | Aktywny | wpłata zatwierdzona w ciągu 15 min; bilety PDF wysłane (FR-PAY-03) |
| Spóźniona wpłata – do zwrotu (`late_payment_refund`) | Anulowane | brak | zwrot zlecony automatycznie, e-mail do klienta (FR-PAY-06) |
| Anulowane (Zwrot zlecony) (`cancelled_refund_ordered`) | Anulowane | Anulowany | opłacone anulowane przez klienta, admina albo przez odwołanie seansu (FR-PAY-08) |
| Zwrot zrealizowany (`refund_completed`) | Anulowane | Anulowany albo brak | **końcowy**; P24 potwierdziło zwrot albo admin potwierdził ręczne rozliczenie |
| Zwrot nieudany (`refund_failed`) | Anulowane | Anulowany albo brak | P24 odrzuciło zwrot albo 3 próby się nie powiodły (Z5); admin dostaje alert |
| Zrealizowane (`completed`) | Zarezerwowane | Wykorzystany lub Wygasły | **końcowy** po zakończeniu seansu opłaconego zamówienia |

## Przejścia (jedyne dozwolone)
| Nr | Z | Do | Zdarzenie i warunek | Źródło |
|---|---|---|---|---|
| 1 | (początek) | pending_payment | klient zatwierdza 1–10 wolnych miejsc | FR-RES-06 |
| 2 | pending_payment | cancelled_before_payment | klient anuluje albo admin odwołuje seans | FR-RES-13, FR-ADM-04 |
| 3 | pending_payment | paid | wpłata zatwierdzona ≤ 15 min po utworzeniu | FR-PAY-03 |
| 4 | pending_payment | late_payment_refund | wpłata zatwierdzona > 15 min po utworzeniu, przed wygaśnięciem | FR-PAY-06 |
| 5 | pending_payment | expired | minęło 17 min bez zatwierdzonej wpłaty | FR-PAY-05 |
| 6 | expired | paid | dotarło potwierdzenie wpłaty zatwierdzonej ≤ 15 min, a wszystkie miejsca są nadal wolne; rezerwacje wracają do Zarezerwowane | FR-PAY-03 |
| 7 | expired | late_payment_refund | potwierdzenie wpłaty zatwierdzonej > 15 min albo któreś miejsce jest już zarezerwowane | FR-PAY-06 |
| 8 | paid | cancelled_refund_ordered | anulowanie przez klienta ≥ 60 min przed seansem bez wykorzystanych biletów, przez admina albo przez odwołanie seansu | FR-RES-13, FR-PAY-08, FR-ADM-04 |
| 9 | paid | completed | upłynęła godzina zakończenia seansu | FR-TCK-02 |
| 10 | cancelled_refund_ordered | refund_completed | P24 potwierdza zwrot | FR-PAY-08 |
| 11 | cancelled_refund_ordered | refund_failed | P24 odrzuca zwrot albo 3 próby nieudane | Z5 |
| 12 | late_payment_refund | refund_completed | P24 potwierdza zwrot | FR-PAY-06 |
| 13 | late_payment_refund | refund_failed | P24 odrzuca albo 3 próby nieudane | Z5 |
| 14 | refund_failed | refund_completed | admin potwierdza ręczne rozliczenie | FR-ADM-05 |

Zwrot podwójnej wpłaty (Z4) ani zwrot wpłaty za zamówienie anulowane przed płatnością **nie zmienia** statusu zamówienia (PSPEC 5.2).

## Bilet
Aktywny → **Wykorzystany** po zeskanowaniu (FR-TCK-09) · → **Wygasły** po zakończeniu seansu (FR-TCK-02) · → **Anulowany** przy anulowaniu zamówienia (FR-RES-13).
Bilet jest Aktywny tylko wtedy, gdy zamówienie jest Opłacone, bilet nie był skanowany, a seans się nie zakończył (FR-TCK-02).

## Rezerwacja
Zarezerwowane ↔ Anulowane. Powrót do Zarezerwowane jest możliwy tylko w przejściu 6 i podlega częściowemu unikalnemu indeksowi.
