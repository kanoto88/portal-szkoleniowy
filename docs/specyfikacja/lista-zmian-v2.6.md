# Lista zmian do wersji 2.6

**Data:** 28 listopada 2026 r.
**Podstawa:** `recenzja-v2.4.md` oraz decyzje użytkownika z 28 listopada 2026 r. (N1–N4)
**Dokumenty do zmiany:** Punkt 1 → v2.6, Punkt 2 → v2.6, Punkt 3 → następna wersja po tej, którą wydał Codex, rejestr zmian → 2.6
**Odwołania:** numery sekcji dotyczą wersji 2.4 (Punkt 3: v1.2). Codex przygotował w międzyczasie wersję 2.5, której nie recenzowałem. Przed wprowadzaniem zmian należy sprawdzić, które pozycje v2.5 już realizuje, i zmapować numery sekcji. Pozycje już wprowadzone w v2.5 w zgodnej postaci można odhaczyć bez zmian.

Podział: część A to decyzje użytkownika, do wpisania wprost. Część B to uzupełnienia wynikające z tych decyzji: B1 wybrał użytkownik (wariant 1), B2–B4 przyjęto w wersji zaproponowanej w recenzji, na polecenie użytkownika „sam wybierz” (28 listopada 2026 r.). Część C to pozostałe uwagi z recenzji (N5–N11), również przyjęte w zaproponowanej wersji z tego samego polecenia. Pozycje oznaczone „do zatwierdzenia” wymagają jeszcze prawnika albo księgowego.

---

## A. Decyzje podjęte

### A1. N1 — wniosek ratalny poza checkoutem i Store API

**Decyzja:** wniosek ratalny jest osobnym formularzem wtyczki, całkowicie poza checkoutem i Store API WooCommerce.

**Punkt 1**
- [ ] §4.3 pkt 2: zastąpić „wybiera Płatność w ratach” opisem osobnego formularza wniosku, dostępnego ze strony terminu, nie z checkoutu.
- [ ] §4.3, nowy akapit: wniosek ratalny nie jest metodą płatności, bramką ani zamówieniem WooCommerce w żadnym statusie.
- [ ] §7: zdanie o niekorzystaniu z held stock i `on-hold` uzupełnić o „ani z żadnego innego statusu zamówienia”.
- [ ] §21: dodać kryterium prototypu: po złożeniu wniosku nie istnieje żaden rekord zamówienia, a stan produktu zmniejszył się dokładnie o 1.

**Punkt 2**
- [ ] §15: akapit o ścieżce ratalnej uzupełnić o wskazanie, że wniosek nie przechodzi przez Store API.
- [ ] §16.2: zakaz implementacji rat jako bramki płatności lub zamówienia przed pierwszą wpłatą.
- [ ] §30 (diagnostyka): dodać „zamówienie powiązane z planem ratalnym, który nie ma jeszcze potwierdzonej pierwszej wpłaty”.
- [ ] §33: nowy test blokujący: wniosek ratalny nie tworzy zamówienia ani nie zmienia stanu poza jednym zajęciem miejsca `domain`.

**Punkt 3**
- [ ] §10.1 (sekcja decyzyjna terminu długiego programu): dwa przyciski równorzędne: „Kup miejsce” (→ checkout) i „Płatność w ratach” (→ formularz wniosku).
- [ ] §12.1 pkt 5: usunąć „albo wniosek o raty” z wyboru metody płatności. Checkout zawsze oznacza pełną płatność.
- [ ] §12.1, ostatni akapit („Dla wniosku ratalnego przycisk brzmi…”): przenieść do nowej sekcji opisującej widok formularza wniosku.
- [ ] §4: dodać adres formularza, propozycja `/terminy/{szkolenie}-{miejsce-lub-online}-{data}/raty/` (do potwierdzenia, sprawdzić kolizje z routingiem terminów).
- [ ] §13: wynik wniosku ratalnego ma własny adres i szablon, osobny od `/zamowienie/potwierdzenie/`.
- [ ] §12.3: stany formularza wniosku wyodrębnić ze stanów checkoutu (wygasła rezerwacja, brak miejsca w puli ratalnej, zamknięte przyjmowanie wniosków).
- [ ] §28 pkt 12–13: dopisać, że formularz wniosku jest poza checkoutem.
- [ ] §29: pkt 2 i 4 makiet zmienić na „wybór sposobu płatności na stronie terminu” i „formularz wniosku ratalnego”.

**Bezpieczeństwo formularza (Punkt 1 §4.3 i Punkt 2 §16.2):**
- [ ] własny nonce i klucz idempotencji wysłania;
- [ ] limity IP, e-maila i płatnika oraz ochrona przed automatami przeniesione z opisu checkoutu na formularz;
- [ ] wszystkie sprawdzenia dostępności i limitów po stronie serwera pod blokadą terminu.

### A2. N2 — dokument ratalny wyłącznie na własnych statusach

**Decyzja:** dokument WooCommerce planu ratalnego używa wyłącznie własnych statusów, także `wc-installment-paid` zamiast `completed`.

**Punkt 2**
- [ ] §16.2, tabela mapowania: zastąpić wszystkie wartości własnymi statusami. Propozycja:

| Stan planu | Status dokumentu |
|---|---|
| `active` | `wc-installment-active` |
| `overdue` | `wc-installment-overdue` |
| `paid` | `wc-installment-paid` |
| `cancelled` bez pełnego zwrotu | `wc-installment-cancelled` |
| pełny zwrot zaksięgowanych wpłat | `wc-installment-refunded` |

- [ ] §16.2: dopisać, że żaden z tych statusów nie jest zarejestrowany jako status „opłacony” ani „w realizacji” dla WooCommerce. Raporty finansowe nadal czytają plan i wpływy.
- [ ] §16.2 lub §10.2: nazwać mechanizm blokady zamiast „adapter blokuje”: zakaz redukcji stanu, zakaz przywrócenia stanu i zakaz przywracania pozycji przy refundzie dla dokumentów z flagą `psz_no_stock_mutation`. Dokładne nazwy filtrów potwierdza prototyp na zamrożonej wersji WooCommerce.
- [ ] §16.2: wyłączyć standardowe wiadomości WooCommerce dla tych statusów. Komunikację prowadzą wiadomości z Punktu 1 §18.
- [ ] §16.2 (propozycja do prototypu): rozważyć dokument bez pozycji powiązanej z produktem terminu (pozycja opisowa), co dodatkowo wyłącza mechanizmy stanu.
- [ ] §30: zmienić diagnostykę na „dokument planu ratalnego w statusie innym niż własne statusy planu albo z ustawioną redukcją stanu”.
- [ ] §33 test 27: rozszerzyć o dodanie i edycję pozycji dokumentu w panelu administratora oraz o zmianę każdego statusu.

**Punkt 1**
- [ ] §4.3 pkt 5: „dokument handlowy oznaczony jako niewpływający na stan miejsc” uzupełnić o „we własnym statusie ratalnym”.

**Rejestr zmian**
- [ ] §9 pkt 3: bramka prototypu uzupełniona o edycję pozycji.

### A3. N3 — okres ochronny i spóźniona wpłata

**Decyzje:**
1. Wpłata między `reservation_expires_at` a `grace_expires_at` jest przyjmowana normalnie. Faktyczne wygaśnięcie następuje dopiero po okresie ochronnym.
2. Obie daty muszą wypadać przed pierwszą sesją.
3. Spóźniona wpłata po pełnym wygaśnięciu tworzy nowy zapis i nowy cykl miejsca. Stary zapis nie jest ponownie otwierany.

**Punkt 2**
- [ ] §16.2: zdefiniować „pełne wygaśnięcie” jako `grace_expires_at`. Wpłata zaksięgowana do tej chwili włącznie przechodzi zwykłą ścieżką `installment_requested → confirmed`.
- [ ] §6 (walidacja terminu): wymóg `reservation_expires_at ≤ grace_expires_at < początek pierwszej sesji`. Jeśli okno nie mieści się przed pierwszą sesją, opcja rat znika.
- [ ] §6: `installment_request_closes_at` wyliczać tak, aby po dodaniu czasu rezerwacji i okresu ochronnego wynik nie przekroczył początku pierwszej sesji.
- [ ] §17, tabela przejść: `expired` pozostaje stanem końcowym. Usunąć możliwość powrotu `expired → confirmed` dla ścieżki ratalnej.
- [ ] §17: dodać przejście `installment_requested → cancelled` (wycofanie wniosku przed wpłatą). Dotyczy też zwolnienia miejsca dokładnie raz.
- [ ] §16.2: dopisać stan planu po wygaśnięciu i po wycofaniu: `cancelled`. Zdecydować, czy `proposed` jest potrzebny (propozycja: usunąć, bo wniosek od razu tworzy rezerwację).
- [ ] §18, akapit o `late_payment`: zastąpić „ponowne zajęcie miejsca” opisem nowego zapisu: `source = installment`, nowy plan, nowy cykl `seat_acquired_at` i `seat_released_at`, nowe klucze operacji.
- [ ] §16: nowe pole wiążące nowy zapis z poprzednim, np. `reopened_from_registration_id` (nazwa do ustalenia). Stary zapis zostaje `expired`.
- [ ] §18: warunki nowego zapisu: miejsce wolne, termin się nie rozpoczął, dostępne dane uczestnika i płatnika (patrz B1), migawka harmonogramu skopiowana ze starego planu (nie z bieżącego szablonu). W przeciwnym razie sprawa `late_payment` z wynikiem „zwrot”.
- [ ] §18: wpływ przepisywany ze starego planu na nowy w jednej operacji pod blokadą terminu, z kluczem idempotencji.
- [ ] §33 test 24: zaktualizować (wpłata w okresie ochronnym, wpłata po okresie ochronnym przy wolnym miejscu, bez wolnego miejsca, po rozpoczęciu terminu).

**Punkt 1**
- [ ] §4.3 pkt 3 i 6 oraz §7 akapit o potwierdzeniu i wygasaniu: spójnie z powyższym, w tym definicja wygaśnięcia i nowy zapis po spóźnionej wpłacie.
- [ ] §7, definicja `expired`: rozszerzyć o wygaśnięcie rezerwacji ratalnej bez zamówienia.

**Punkt 3**
- [ ] §13 i §12.3: komunikat dla uczestnika po spóźnionej wpłacie: nowy zapis lub zwrot, bez wewnętrznych kodów.

### A4. N4 — `payment_review` z obowiązkowym terminem

**Decyzja:** `payment_review` otrzymuje obowiązkowy `review_due_at`. Brak decyzji w terminie powoduje zwrot i zwolnienie miejsca.

**Punkt 2**
- [ ] §19 (`psz_cases`): pole `review_due_at`, obowiązkowe dla spraw dotyczących zapisu w `payment_review`.
- [ ] §17: dopisać, że wejście do `payment_review` zawsze ustawia `review_due_at`, a zadanie harmonogramu obsługuje upływ terminu pod blokadą terminu.
- [ ] §17 lub §18: opis wyniku po terminie (patrz B2 i B3 poniżej, tam doprecyzowania).
- [ ] §30: diagnostyka „zapis w `payment_review` bez `review_due_at`” oraz „po upływie `review_due_at`”.
- [ ] §33: test: wejście do `payment_review`, upływ terminu, zwolnienie miejsca dokładnie raz, wpłata w trakcie rozstrzygania (wyścig z decyzją operatora).

**Punkt 1**
- [ ] §7, §8: reguła terminu i wyniku. Domyślny czas konfigurowalny (do ustalenia, np. liczba dni roboczych).

**Punkt 3**
- [ ] §13: komunikat „płatność w weryfikacji” zawiera przewidywany termin rozstrzygnięcia.
- [ ] §16: widok kolejki spraw pokazuje `review_due_at`, sortowanie po terminie i oznaczenie spraw po terminie.

---

## B. Uzupełnienia wynikające z decyzji

### B1. Dane po wygaśnięciu a nowy zapis (do A3) — **DECYZJA: wariant 1**

**Decyzja (28 listopada 2026 r.):** dane uczestnika i płatnika z wygasłego wniosku są przechowywane krótko po `grace_expires_at` na potrzeby spóźnionej wpłaty, a potem usuwane.

- [ ] Punkt 2 §29 (prywatność): nowy okres retencji „dane wygasłego wniosku ratalnego”, konfigurowalny, domyślnie 14 dni po `grace_expires_at`. Dodać do wykazu okresów retencji.
- [ ] Punkt 2 §16.2: pole `retention_until` (lub równoważne) na planie albo w tabeli danych płatnika (por. N7 w części C). Po tym terminie zadanie harmonogramu usuwa dane osobowe płatnika i uczestnika z wygasłego wniosku, zostawiając nieosobowy ślad (identyfikatory, kwoty, daty, powód wygaśnięcia).
- [ ] Punkt 2 §18: nowy zapis po spóźnionej wpłacie jest możliwy tylko w oknie `retention_until`. Po jego upływie spóźniona wpłata kończy się zwrotem (sprawa `late_payment`, zadanie dla Finansów).
- [ ] Punkt 2 §29: eksporter i eraser obejmują dane wygasłych wniosków w okresie retencji. Żądanie usunięcia danych przez osobę skraca okres, o ile nie koliduje z obowiązkiem zachowania dokumentacji finansowej (jeśli wpłata już wpłynęła, obowiązują zasady dokumentów księgowych).
- [ ] Punkt 2 §30: diagnostyka „dane wygasłego wniosku po upływie `retention_until`” oraz „wpływ niedopasowany do aktywnego planu, którego dane już usunięto”.
- [ ] Punkt 2 §33: test: spóźniona wpłata w oknie retencji (nowy zapis z danymi ze starego wniosku), po oknie (zwrot), oraz usunięcie danych po terminie.
- [ ] Punkt 1 §19 (prywatność): dopisać nowy okres retencji. Punkt 1 §23: dodać okres retencji do decyzji przed produkcją (prawnik zatwierdza wartość).
- [ ] Punkt 1 §4.3 lub §7: komunikat dla uczestnika, że po wygaśnięciu rezerwacji dane są zachowane przez określony czas, a wpłata po tym czasie zostanie zwrócona. Wpisać też do treści e-maila z harmonogramem.
- [ ] Punkt 3 §13: komunikat w wyniku spóźnionej wpłaty zależny od okna (nowy zapis albo zwrot).
- [ ] Punkt 2 §16, nowy zapis: dane uczestnika i płatnika kopiowane ze starego wniosku w tej samej operacji, w której wpływ jest przepisywany na nowy plan. Stary zapis zachowuje powiązanie `reopened_from_registration_id`.
- [ ] Rejestr zmian 2.6: zapisać decyzję i domyślny okres do zatwierdzenia przez prawnika.

### B2. Co dokładnie oznacza „zwrot” po terminie (do A4) — **PRZYJĘTE**
Przy ratach wpłata jest ręcznym przelewem, więc system nie wykonuje zwrotu sam. Po `review_due_at` system:
- zwalnia miejsce dokładnie raz (klucz `stock_release_key`);
- ustawia zapis na `cancelled` i zamyka sprawę z wynikiem „zwrot należny”;
- tworzy zadanie `refund_request` przypisane do Finansów z własnym terminem wykonania.
Wpisać do Punktu 1 §8 i Punktu 2 §17, §19.

### B3. Wyjątki od automatycznego zwolnienia miejsca (do A4) — **PRZYJĘTE**
- Alert przed upływem `review_due_at` do Finansów i administratora (czas konfigurowalny, np. 2 dni robocze).
- `confirmed → payment_review` po chargebacku lub sporze: bez automatycznego zwolnienia miejsca. Po terminie sprawa trafia do administratora jako eskalacja. Uzasadnienie: pieniądze zabrał bank, a uczestnik mógł już uczestniczyć w sesjach.
- Zapisy w `payment_review` w ścieżce zakupowej (`pending_payment → payment_review`): ten sam termin, ale zwolnienie przez `WooStockAdapter` zgodnie z właścicielem miejsca `wc_order`. Przyjęto: reguła obejmuje także tę ścieżkę.

### B4. Dni robocze (do A3) — **PRZYJĘTE**
Źródłem dni wolnych jest lista świąt w ustawieniach wtyczki (edytowalna, wstępnie wypełniona świętami państwowymi). Dni robocze liczy się w strefie sklepu w formacie IANA, od poniedziałku do piątku z pominięciem listy świąt.
- [ ] Punkt 2 §6 i §16.2: opis liczenia dni roboczych. Punkt 2 §30: kontrola zdrowia „lista świąt nie obejmuje bieżącego i następnego roku”.

**Domyślne wartości konfiguracji (do zatwierdzenia przed produkcją, Punkt 1 §23):**
| Parametr | Wartość domyślna |
|---|---|
| czas rezerwacji ratalnej | 5 dni roboczych |
| okres ochronny | 2 dni robocze |
| termin rozstrzygnięcia `review_due_at` | 5 dni roboczych |
| alert przed `review_due_at` | 2 dni robocze |
| retencja danych wygasłego wniosku | 14 dni po okresie ochronnym |

---

## C. Pozostałe uwagi z recenzji — **PRZYJĘTE** w zaproponowanej wersji

### C1. N5 — rejestr wpływów
- [ ] Punkt 2 §16.2: `psz_payment_receipts` ma dwa pola: `bank_operation_id` (identyfikator operacji z wyciągu, globalnie unikalny razem z `bank_account_id`) oraz `payment_reference` (tytuł lub identyfikator wpłaty z e-maila, nieunikalny, służy do dopasowania do planu).
- [ ] Punkt 2 §16.2: kwoty w jednostkach groszowych (liczby całkowite) z walutą. Wprowadzenie ręczne i import używają tego samego `bank_operation_id`, więc ta sama operacja nie utworzy dwóch wpływów.
- [ ] Punkt 2 §16.2 i §17: alokacje wykonywane pod blokadą planu. Diagnostyka (§30) pozostaje dodatkową kontrolą, nie jedynym zabezpieczeniem.
- [ ] Punkt 2 §33 test 25: dodać ponowne wpisanie tej samej operacji oraz drugą ratę z tym samym tytułem przelewu.

### C2. N6 — odwrócenie pierwszej wpłaty
- [ ] Punkt 2 §16.2 i §17: odwrócenie jedynej alokacji potwierdzającej tworzy sprawę `installment_mismatch`, przenosi zapis do `payment_review` z terminem `review_due_at` (A4).
- [ ] Punkt 2 §17, tabela przejść: `confirmed → payment_review` z warunkiem „odwrócenie wpływu, chargeback albo spór”.
- [ ] Punkt 2 §33: test odwrócenia pierwszej wpłaty.

### C3. N7 — dane płatnika przed zamówieniem
- [ ] Punkt 2 §16.2: pola płatnika w planie (typ, nazwa lub firma, adres rozliczeniowy, NIP, e-mail płatnika) albo osobna tabela powiązana z planem. Retencja zgodna z B1 (`retention_until`).
- [ ] Punkt 2 §2 (źródła prawdy): wiersz „dane płatnika w ścieżce ratalnej: plan ratalny”.
- [ ] Punkt 2 §15 i Punkt 1 §5.3: opisać, że w ścieżce ratalnej dane nie są stagingiem w metadanych zamówienia, tylko danymi planu. Dokument WooCommerce otrzymuje je przy tworzeniu po pierwszej wpłacie.
- [ ] Punkt 2 §29 (eksporter, eraser) i §30 (diagnostyka): uwzględnić te dane.
- [ ] Punkt 1 §4.3 pkt 4: wiadomość z harmonogramem wysyłana na e-mail uczestnika i płatnika (jeśli różne).

### C4. N8 — kurs
- [ ] Punkt 2 §16.1: ograniczenie unikalności albo blokada przy nadawaniu uprawnienia dla pary kurs + znormalizowany e-mail uczestnika, gdy istnieje aktywne lub zawieszone uprawnienie.
- [ ] Punkt 1 §8 i Punkt 2 §16.1: druga, już opłacona płatność za ten sam kurs tworzy sprawę z domyślnym wynikiem „zwrot”, bez drugiego uprawnienia.
- [ ] Punkt 1 §8 i Punkt 2 §16.1: „pełny zwrot” liczony skumulowanie z wszystkich zwrotów zamówienia.
- [ ] Punkt 2 §16.1: tabela przejść uprawnienia: `pending → active`, `active → suspended`, `suspended → active` (po rozstrzygnięciu sporu na korzyść sprzedawcy), `active → revoked`, `suspended → revoked`, `active → expired`. Powrót z `revoked` tylko przez operację administracyjną ze sprawą.
- [ ] Punkt 1 §23 i bramki prototypu: wykrywanie chargebacku zależy od webhooka wybranego operatora płatności.
- [ ] Punkt 2 §33 test 29: dodać zwroty częściowe sumujące się do pełnego oraz równoległy zakup z dwóch kart przeglądarki.

### C5. N9 — dostęp do materiałów kursu
- [ ] Punkt 2 §22 i §25: materiały kursu dostępne wyłącznie przez zweryfikowane konto albo token krótkotrwały, nigdy ważny dłużej niż `expires_at` uprawnienia. Tokeny wielokrotne bez ograniczenia czasu nie są stosowane dla kursów.
- [ ] Punkt 1 §10 i §12: dostosować opis.
- [ ] Punkt 2 §33: test tokenu kursu po wygaśnięciu uprawnienia.

### C6. N10 — okres dostępu
- [ ] Punkt 2 §4: wszystkie jednostki (`day`, `month`, `year`) kończą się o 23:59:59 ostatniego dnia w strefie sklepu. Dla `day`: dzień zakupu jest dniem pierwszym, ostatni dzień to dzień zakupu plus N−1.
- [ ] Punkt 2 §4 i §32: strefa sklepu musi być strefą IANA. Kontrola zdrowia odrzuca stałe przesunięcie UTC.
- [ ] Punkt 2 §4: poprawić zdanie o kopiowaniu warunków, aby mówiło „do uprawnienia” (pola migawki istnieją tylko tam).
- [ ] Punkt 3 §9, §13, §15.1: komunikat „dostęp do końca dnia [data]”.
- [ ] Punkt 2 §33 test 22: dodać `day` na granicy północy i zmiany czasu.

### C7. N11 — oświadczenia dla kursu
- [ ] Punkt 1 §4.2 pkt 3: wymagane oświadczenia dla każdego zakupu kursu z natychmiastowym dostępem, niezależnie od typu płatnika. Usunąć sformułowanie „w checkoutcie konsumenckim”.
- [ ] Punkt 2 §16.3 i Punkt 3 §12.1: dopasować opis.
- [ ] Rejestr zmian 2.6 i lista dla prawnika: ostateczną regułę (czy oświadczenia można pominąć dla płatnika-przedsiębiorcy) rozstrzyga prawnik. Do tego czasu obowiązuje wersja zachowawcza.

## D. Redakcja

- [ ] Punkt 1 §7: definicja `expired` (patrz A3).
- [ ] Punkt 1 §18 i §21 oraz Punkt 3 §12.3 i §15.4: poprawić interpunkcję, listy rozbite w środku.
- [ ] Punkt 2 §34: dopisać kryteria dla rejestru wpływów, zgód kursowych, ochrony puli i dokumentu ratalnego bez mutacji stanu.
- [ ] Punkt 2 §6: wskazać, czy `installment_reservation_cap_count` liczy tylko `installment_requested`, czy także potwierdzone zapisy ratalne. Propozycja: tylko `installment_requested`.
- [ ] Punkt 2 §6 i §21: zapisać, że limit rezerwacji na e-mail można obejść aliasami, a rzeczywistą ochroną są limity puli i IP.
- [ ] Rejestr zmian 2.6: nowe sekcje „Zmiany po recenzji v2.4”, tabela decyzji N1–N4 i B1–B4, zaktualizowane otwarte bramki.
- [ ] Nagłówki dokumentów: wersje 2.6 i kolejna wersja Punktu 3, odnośniki do poprzednich wersji i do siebie.

## E. Kolejność wprowadzania

1. A1 i A2 (nie zależą od niczego).
2. B1 (rozstrzygnięte: wariant 1) i B4 → A3.
3. A4 razem z B2 i B3.
4. C1–C7 oraz D.
5. Aktualizacja listy makiet w Punkcie 3 §29.
