# Lista zmian: raty bez wygaszania rezerwacji (decyzja z 1 grudnia 2026 r.)

**Decyzja właściciela produktu:** rezerwacja miejsca w ratach nie wygasa. Szkolenie wielomiesięczne rozpoczęło się albo wkrótce się rozpocznie, a w jego trakcie nikt nowy nie dołączy, więc zwolnione miejsce nie miałoby nabywcy. Gdy klient nie wpłaci pierwszej raty w terminie (X dni roboczych od wniosku), system alarmuje Finanse; Finanse decydują ręcznie (anulowanie albo więcej czasu). Przypomnienia o kolejnych ratach: e-mail 7 dni przed terminem każdej raty od drugiej.

Zmiany do naniesienia w specyfikacji po zatwierdzeniu (kod tej gałęzi już je uwzględnia; AGENTS.md: specyfikacji nie poprawia się po cichu):

- [ ] Punkt 1 §4.3 pkt 3: usunąć „Rezerwacja wygasa po skonfigurowanej liczbie dni roboczych…”; zamiast tego „Termin pierwszej wpłaty wynosi X dni roboczych; po jego upływie Finanse dostają alert”.
- [ ] Punkt 1 §4.3 pkt 6–8: usunąć okres ochronny, wygaśnięcie, retencję wygasłych wniosków 14 dni oraz „spóźnioną wpłatę” z odtwarzaniem zapisu (`installment_recovery`) i zadaniem zwrotu po retencji.
- [ ] Punkt 2 §6: usunąć `installment_grace_business_days`; `installment_reservation_business_days` zmienić na „liczba dni roboczych na pierwszą wpłatę”; `installment_request_closes_at` zostaje (zamyka przyjmowanie wniosków).
- [ ] Punkt 2 §16.2: zastąpić `reservation_expires_at` i `grace_expires_at` jednym `first_payment_due_at`; `retention_until` ustawiane dopiero przy anulowaniu; usunąć regułę `reservation_expires_at ≤ grace_expires_at < first_session_start`.
- [ ] Punkt 2 §17: usunąć przejście `installment_requested → expired` oraz wyniki „po review_due_at: niepotwierdzony wniosek ratalny” (zostaje decyzja ręczna).
- [ ] Punkt 2 §18: usunąć zadanie Action Scheduler wygaszające rezerwacje i opis `late_payment`/odtwarzania; dodać zadanie alarmujące o niezapłaconej pierwszej racie oraz zadanie przypomnień.
- [ ] Punkt 2, diagnostyka: usunąć kontrolę „wygasła rezerwacja nadal zajmuje miejsce”.
- [ ] Punkt 3 §12.4: usunąć stan formularza „termin zbyt bliski, aby zmieścić rezerwację i okres ochronny”; wniosek jest możliwy do `installment_request_closes_at` i do startu pierwszej sesji.
- [ ] Punkt 2 §6 i §16.2: wersjonowany kalendarz dni roboczych (`installment_business_calendar_id`) zastąpiony jedną globalną listą świąt (Ustawienia → Raty). Uzasadnienie: kalendarz służył do liczenia terminów wygasania; po decyzji o braku wygaszania liczy tylko termin pierwszej wpłaty, który jest zapisywany w planie (`first_payment_due_at`) w chwili wniosku. Późniejsza zmiana listy świąt nie zmienia już zapisanych planów, więc historia nie wymaga wersji kalendarza.

## Statusy dokumentu WooCommerce: krótsze slugi

- [x] (wykonane 2 grudnia 2026 w AGENTS.md, rejestrze zmian i §16.2; `lista-zmian-v2.6.md` zostaje jako zapis historyczny) §16.2, rejestr zmian §7 i tabela mapowania: slug statusu WooCommerce wraz z prefiksem `wc-` ma maksymalnie 20 znaków (kolumna statusu zamówienia). `wc-installment-active` ma 21 znaków i jest obcinany, więc wdrożenie używa przedrostka `inst-`: `wc-inst-active`, `wc-inst-overdue`, `wc-inst-paid`, `wc-inst-cancelled`, `wc-inst-refunded`. Znaczenie i mapowanie planu bez zmian; do zmiany tylko nazwy w specyfikacji.
