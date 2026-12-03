# Punkt 2. Model danych i relacji — wersja 2.6

**Status:** baza techniczna do prototypu checkoutu i implementacji MVP  
**Data:** 28 listopada 2026 r.  
**Poprzednia wersja:** [Punkt 2. Wersja 2.5](../v2.5/02-model-danych-i-relacji.md)  
**Zakres funkcjonalny:** [Punkt 1. Wersja 2.6](01-zakres-mvp-i-sciezki-uzytkownika.md)

## 1. Architektura przechowywania

Model rozdziela:

1. WordPress — treści, publikację, konta i role;
2. WooCommerce — produkty terminów i kursów, zamówienia, płatności, held stock i sprzedażowy stan miejsc;
3. własne tabele — zapisy, sesje, obecność, uprawnienia kursowe, plany ratalne, sprawy, tokeny, certyfikaty i zdarzenia;
4. `psz_event_index` — odbudowywalny model odczytu katalogu i kalendarza.

Logika domenowa znajduje się we wtyczce. Zamówienia są obsługiwane przez WooCommerce CRUD i mechanizmy zgodne z HPOS. Checkout blokowy i klasyczny mogą mieć różne punkty integracji, dlatego prototyp potwierdza oba używane przepływy.

## 2. Źródła prawdy

| Obszar | Źródło prawdy |
|---|---|
| publikacja | `post_status` WordPressa |
| treść oferty | typy treści WordPressa |
| sesje i czas | `psz_sessions` |
| cena i waluta | produkt WooCommerce |
| stan sprzedażowy | stan magazynowy produktu WooCommerce |
| blokady checkoutu | held stock WooCommerce |
| płatność online i płatnik | zamówienie WooCommerce |
| uczestnik i udział | `psz_registrations` |
| dostęp do kursu | `psz_course_entitlements` |
| plan i rozliczenie rat | `psz_payment_plans`, `psz_payment_installments`, `psz_payment_receipts`, `psz_payment_allocations` |
| płatnik wniosku ratalnego | `psz_installment_payers` |
| cykle miejsca domenowego | `psz_seat_cycles` |
| dowód zgód kursu | wersjonowane metadane zamówienia i `psz_digital_consents` |
| sprawy operacyjne | `psz_cases` |
| obecność | `psz_attendance` |
| dostęp linkiem | `psz_access_tokens` |
| certyfikat | `psz_certificates` |
| historia zdarzeń | `psz_events` |

## 3. Typy treści i taksonomie

Typy treści:

- `psz_training` — powtarzalna oferta;
- `psz_event` — konkretny termin;
- `psz_trainer` — profil prowadzącego;
- `psz_location` — lokalizacja stała lub jednorazowa;
- `psz_material` — metadane chronionego materiału, jeśli wymagany jest osobny typ.

Taksonomie obejmują temat, format, grupę docelową i poziom. Nie przechowują reguł finansowych ani dostępowych.

## 4. Szkolenie `psz_training`

Szkolenie przechowuje tytuł, opis, program, cele, grupę docelową, wymagania, domyślnych prowadzących, materiały i regułę ukończenia. Treści strony terminu to pola tekstowe szkolenia: `about` (O szkoleniu), `goals`, `program`, `check_before` (Sprawdź przed szkoleniem, wiersze „Tytuł: opis”), `for_whom`, `requirements`, `materials`, `method` (metoda pracy), `recording` (zasady nagrania), `faq` (pytanie w pierwszym wierszu bloku, odpowiedź w kolejnych, bloki oddzielone pustym wierszem) oraz `buy_note` (krótka notka pod przyciskiem zakupu, do 500 znaków). Każde pole jest opcjonalne; puste pole nie tworzy sekcji. Prowadzący ma dodatkowo krótki opis (zajawkę) pokazywany na stronie terminu.

Pola modelu realizacji:

- `delivery_model`: `scheduled` albo `self_paced`;
- `schedule_kind`: dla `scheduled` jedna z wartości `single_session`, `short_program`, `long_program`; dla `self_paced` wartość `NULL`;
- `course_product_id`: ukryty produkt WooCommerce wymagany wyłącznie dla `self_paced`;
- `access_duration_mode`: `fixed` albo `indefinite`;
- `access_duration_value` i `access_duration_unit`: dodatnia liczba oraz `day|month|year` dla trybu `fixed`; `NULL` dla `indefinite`;
- `access_starts_on`: w MVP zawsze `payment_confirmed`;
- `course_invoice_label`: opcjonalna nazwa dokumentowa kursu.

`schedule_kind` opisuje sposób prezentacji i uprawnienie do rat, ale nie zastępuje harmonogramu. `single_session` wymaga jednej sesji, której długość nie jest sztywno ograniczona do 60 minut. `short_program` opisuje szkolenie zasadniczo dwudniowe, lecz godziny i liczba sesji w tych dniach pozostają konfigurowalne. `long_program` obejmuje wiele sesji rozłożonych na tygodnie lub miesiące. Rzeczywiste daty i godziny szkolenia terminowego zawsze wynikają z `psz_sessions`. Interfejs redakcyjny udostępnia skróty 1 miesiąc, 6 miesięcy i bezterminowo oraz wartość własną.

Macierz płatności jest regułą domenową, a nie tylko ustawieniem interfejsu:

| `delivery_model` / `schedule_kind` | pełna płatność online | `installments_enabled` |
|---|---:|---:|
| `scheduled / single_session` | dozwolona | zawsze `false` |
| `scheduled / short_program` | dozwolona | zawsze `false` |
| `scheduled / long_program` | dozwolona | opcjonalnie `true` |
| `self_paced / NULL` | dozwolona | zawsze `false` |

Walidacja przy zapisie, publikacji i obsłudze formularza odrzuca konfigurację rat niezgodną z tą macierzą. Pełna płatność online zawsze dotyczy całej ceny.

Warunki dostępu są kopiowane do uprawnienia przy zakupie. Wszystkie jednostki kończą się o `23:59:59` ostatniego dnia w strefie IANA sklepu. Dla `day` dzień aktywacji jest dniem pierwszym; dla `month` i `year` wybiera się odpowiadającą datę kalendarzową, a przy braku dnia — ostatni dzień miesiąca. 29 lutego plus rok kończy się 28 lutego. Wynik jest utrwalany jako UTC i nie zmienia się po późniejszej edycji kursu. Stałe przesunięcie UTC w ustawieniach WordPressa jest błędem kontroli zdrowia.

Pola ukończenia:

- `completion_rule`: `all_required` albo `percentage`;
- `completion_threshold`: 0–100 dla `percentage`;
- `min_attended_sessions`: minimalna liczba sesji ze statusem `present`;
- `excused_policy`: `count_as_absent`, `count_as_present`, a dla `percentage` również `exclude`;
- `certificate_label`: opcjonalny tytuł dokumentu; domyślnie tytuł szkolenia.

Domyślna `excused_policy` to `count_as_absent`.

## 5. Prowadzący

Relacje wielu-do-wielu przechowują:

### `psz_training_trainers`

- `training_id`;
- `trainer_id`;
- `sort_order`;
- `role_label`.

### `psz_event_trainers`

- `event_id`;
- `trainer_id`;
- `sort_order`;
- `role_label`.

Termin bez własnych relacji dziedziczy pełną listę szkolenia. Prowadzący powiązany z historią może być dezaktywowany, ale nie usunięty trwale.

## 6. Termin `psz_event`

Pola i relacje:

- `training_id`;
- `product_id` — dokładnie jeden produkt prosty;
- `location_id`;
- `domain_status`: `normal`, `postponed`, `cancelled`;
- `sale_start_utc`, `sale_end_utc`;
- `capacity_total`;
- `invoice_label`;
- `installments_enabled` — tylko dla szkolenia z `schedule_kind = long_program`;
- `installment_reservation_business_days` i `installment_grace_business_days`;
- `installment_business_calendar_id` — wersjonowany kalendarz dni roboczych i świąt liczony w strefie sklepu;
- `installment_request_closes_at` — najpóźniejszy moment złożenia wniosku przed pierwszą sesją;
- `installment_reservation_cap_count` — maksymalna liczba równoczesnych rezerwacji ratalnych;
- `installment_schedule_template` — wersjonowany zestaw kwot i terminów kopiowany do planu;
- opcjonalne nadpisanie reguły ukończenia;
- ustawienia materiałów i certyfikatu.

Publikacja wynika z `post_status`, nie ze statusu domenowego.

Walidacja:

- zwykły termin w sprzedaży ma co najmniej jedną sesję `scheduled`;
- `postponed` i `cancelled` mają zamkniętą sprzedaż;
- jeden produkt należy do jednego terminu;
- `invoice_label` jest kopiowane do nowych danych handlowych, ale nie zmienia historii;
- termin z produktem, zapisem, zamówieniem lub obecnością może być tylko zarchiwizowany.

Opcja rat znika po `installment_request_closes_at`. `grace_expires_at` każdej rezerwacji musi przypadać przed pierwszą sesją; w przeciwnym razie formularz jest zamknięty wcześniej. Aktywna rezerwacja jest unikalna dla pary `event_id + participant_email`; dodatkowy limit obejmuje znormalizowany e-mail lub identyfikator płatnika i IP. Limit puli liczy wyłącznie zapisy `installment_requested`, nie już potwierdzonych uczestników. Limity są egzekwowane pod blokadą terminu, a diagnostyka pokazuje ich wykorzystanie. Aliasów e-mail nie traktuje się jako pełnej ochrony — kluczowe są limit puli, IP i zabezpieczenia przed automatami.

## 7. Lokalizacje

`psz_location` przechowuje nazwę, adres, miasto, kraj, wskazówki, dostępność architektoniczną, dane mapy i `is_active`.

Lokalizacja jednorazowa jest normalnym rekordem z `is_active = 0`, a nie JSON-em ani dowolnym polem tekstowym. Termin wskazuje `location_id`. Sesja może wskazać inne `location_id` jako wyjątek. Rekordu użytego historycznie nie usuwa się.

## 8. Sesje `psz_sessions`

| Pole | Znaczenie |
|---|---|
| `id` | klucz główny |
| `event_id` | termin |
| `starts_local` | lokalny początek zgodny z intencją organizatora |
| `ends_local` | lokalny koniec |
| `timezone` | strefa IANA |
| `starts_at_utc` | wyliczony początek UTC |
| `ends_at_utc` | wyliczony koniec UTC |
| `session_status` | `scheduled`, `cancelled` |
| `is_required` | udział w regule ukończenia |
| `location_id` | opcjonalny wyjątek lokalizacji |
| `sort_order` | kolejność |

Lokalne daty są źródłem intencji redakcyjnej, a UTC służy wyszukiwaniu i zadaniom. Zmiana strefy przelicza UTC po jawnym potwierdzeniu. Sesji z obecnością nie usuwa się.

## 9. Produkt WooCommerce

Każdy termin szkolenia `scheduled` ma jeden ukryty produkt prosty:

- `manage_stock = yes`;
- stan początkowy równy `capacity_total`;
- sprzedaż pojedyncza;
- ilość dokładnie 1;
- cena i waluta terminu;
- nazwa dla nowych zakupów z `invoice_label`;
- brak samodzielnej sprzedaży poza interfejsem portalu.

Kurs `self_paced` ma jeden ukryty produkt prosty przypisany bezpośrednio do `psz_training`. Nie zarządza stanem magazynowym, nie ma held stock i ma włączoną sprzedaż pojedynczą. Produkt kursu nie może być jednocześnie produktem terminu.

Ukrycie przez katalog i Store API jest testowane. Nie zakłada się, że sama widoczność produktu zamyka wszystkie ścieżki API.

## 10. Model własności miejsca

Każdy trwały zapis, który zajmuje miejsce, ma:

- `seat_owner`: `wc_order` albo `domain`;
- `seat_acquired_at`;
- `seat_released_at`;
- `stock_operation_key` dla operacji domenowej;
- `stock_release_key` dla zwolnienia domenowego.

Pola zapisu są bieżącym skrótem. Pełną historię domenowych zajęć przechowuje `psz_seat_cycles`: `registration_id`, numer cyklu, `event_id`, właściciel, klucze zajęcia i zwolnienia, czasy oraz powód. Unikalny warunkowy klucz dopuszcza tylko jeden aktywny cykl na zapis. Obsługa `late_payment` tworzy nowy zapis i nowy cykl; wygasłego zapisu nie otwiera ponownie.

### 10.1. Miejsce `wc_order`

Dotyczy zapisu z zakupu. WooCommerce wykonuje redukcję i przywrócenie stanu. Domena obserwuje potwierdzone zdarzenia i aktualizuje znaczniki miejsca, ale nie wykonuje równoległej zmiany.

Jeżeli miejsce ma być zwolnione bez zwrotu pieniędzy, `SeatLifecycleService` wywołuje wersjonowany `WooStockAdapter`, który korzysta z publicznie wspieranych operacji WooCommerce i zapisuje wynik. Późniejszy refund musi mieć wyłączone ponowne przywrócenie stanu. Adapter nie manipuluje bezpośrednio `_reduced_stock` poza zachowaniem wykonywanym przez API WooCommerce; dokładny kontrakt jest bramką prototypu.

### 10.2. Miejsce `domain`

Dotyczy zapisu ręcznego, miejsca docelowego transferu i rezerwacji ratalnej. `DomainStockService` zmniejsza lub zwiększa stan dokładnie raz pod blokadą terminu. Dokument WooCommerce utworzony dla rat ma `psz_no_stock_mutation = yes`, nie może zmieniać stanu i nie staje się właścicielem miejsca.

### 10.3. Reguła wyłączności

Jedna zmiana miejsca ma dokładnie jednego wykonawcę. `seat_released_at` jest ustawiane dopiero po potwierdzonym przywróceniu stanu. Ponowienie z tym samym kluczem zwraca wcześniejszy wynik.

## 11. Bieżąca dostępność

```text
saleable_now = max(0, product_stock - active_woocommerce_holds)
```

Nie odejmuje się ponownie rekordów zapisów. Held stock nie jest zapisywany do stanu produktu.

Dokładna wartość jest odczytywana w ścieżce zakupu i przy zapisie ręcznym. Katalog może prezentować orientacyjny wynik z krótkim cache'em.

## 12. Atomowa operacja domenowa

Zapis ręczny, rezerwacja ratalna, potwierdzenie pierwszej raty, wygaśnięcie i transfer przebiegają pod tą samą blokadą per `event_id`. Dla operacji zajęcia miejsca:

1. próba utworzenia zdarzenia z unikalnym kluczem w stanie `started`;
2. uzyskanie blokady bazy dla terminu;
3. odczyt `product_stock - active_holds`;
4. odrzucenie, jeśli wynik jest mniejszy niż 1;
5. zmniejszenie stanu przez `wc_update_product_stock(..., 'decrease')`;
6. kontrola, czy stan nie jest ujemny;
7. utworzenie zapisu `domain` i oznaczenie `seat_acquired_at`;
8. oznaczenie zdarzenia `done`;
9. zwolnienie blokady.

Awaria po mutacji, lecz przed `done`, pozostawia zdarzenie `started` do ręcznego uzgodnienia. Nie wykonuje się ślepego ponowienia. Przełamanie braku dostępności wymaga osobnego uprawnienia administratora i tworzy sprawę.

## 13. Audyt pojemności

Audyt używa:

```text
capacity_total = product_stock
               + active_wc_owned_seats
               + active_domain_owned_seats
```

`active_wc_owned_seats` to suma ilości potwierdzonych przez zdarzenie redukcji WooCommerce dla powiązanych pozycji, których miejsce nie zostało zwolnione. `active_domain_owned_seats` to zapisy `domain` z `seat_acquired_at` i bez `seat_released_at`.

Held stock nie wchodzi do równania. Ujemny stan produktu jest osobnym błędem krytycznym. Audyt uwzględnia zamówienia anulowane, zrefundowane i opłacone po anulowaniu. Raport nie wykonuje automatycznej naprawy.

## 14. Model odczytu `psz_event_index`

Fizycznie jest to odbudowywalna tabela z jednym rekordem na termin. Przechowuje:

- `event_id`, `training_id`, `product_id`;
- pierwszą i ostatnią aktywną sesję UTC;
- `sale_start_utc`, `sale_end_utc`;
- cenę i walutę;
- format, miasto i identyfikatory taksonomii;
- czas ostatniej przebudowy.

Nie przechowuje trwałego `sale_state` ani liczby dostępnych miejsc. Indeks jest aktualizowany po zmianie treści, sesji, lokalizacji lub ceny i może zostać w całości przebudowany.

## 15. Powstanie zapisu i staging

W pełnej płatności online szkic `checkout-draft` nie tworzy zapisu. Zapis powstaje po pomyślnym przejściu checkoutu do właściwego zamówienia, w punkcie potwierdzonym osobno dla Store API i klasycznego checkoutu. W ścieżce ratalnej zapis powstaje z idempotentnego wniosku domenowego bez zamówienia WooCommerce i zajmuje miejsce pod blokadą terminu.

Dane uczestnika są przejściowo zapisane tylko w metadanych zamówienia. Po idempotentnym utworzeniu `psz_registrations` staging zostaje natychmiast usunięty. `order_id` zachowuje `registration_id` i nieosobowy znacznik zakończenia stagingu.

Jeżeli utworzenie zapisu nie powiedzie się, dane pozostają do kontrolowanego retry. Zadanie prywatności raportuje staging starszy od ustalonego progu.

Wniosek ratalny nie używa metadanych zamówienia. Po atomowym utworzeniu zapisu dane uczestnika znajdują się w `psz_registrations`, a dane płatnika w `psz_installment_payers`. Nieudany szkic formularza jest krótkotrwały, szyfrowany lub sesyjny i nie może zajmować miejsca.

## 16. Zapisy `psz_registrations`

| Pole | Znaczenie |
|---|---|
| `id` | klucz główny |
| `event_id` | termin |
| `training_id` | szkolenie; obowiązkowe dla każdego zapisu |
| `user_id` | opcjonalne konto |
| `order_id` | zamówienie; `NULL` do pierwszej wpłaty w ścieżce ratalnej |
| `order_item_id` | pozycja zakupu; `NULL` dla manual/transfer |
| `payment_root_registration_id` | korzeń pochodzenia płatności |
| `transferred_from_id` | bezpośredni poprzednik |
| `reopened_from_registration_id` | wygasły zapis źródłowy dla nowego zapisu po `late_payment` |
| `participant_first_name`, `participant_last_name` | uczestnik |
| `participant_email` | znormalizowany e-mail |
| `participant_phone` | opcjonalny telefon |
| `status` | stan udziału |
| `source` | `purchase`, `installment`, `installment_recovery`, `manual`, `transfer` |
| `seat_owner` | `wc_order`, `domain` |
| `seat_acquired_at`, `seat_released_at` | cykl miejsca |
| `active_seat_cycle_id` | bieżący cykl domenowy albo `NULL` |
| `review_due_at` | obowiązkowy termin decyzji dla `payment_review` |
| `price_snapshot`, `currency_snapshot` | cena przypisana do zapisu |
| `created_at`, `updated_at` | czasy UTC |

Ograniczenia i indeksy:

- unikalne niepuste `order_item_id`;
- indeks `event_id, status`;
- indeks `training_id, status`;
- indeks `user_id`;
- indeks `participant_email`;
- indeks `transferred_from_id`;
- indeks `payment_root_registration_id`;
- indeks `reopened_from_registration_id`;
- brak cyklu transferu;
- drugi aktywny zapis tego samego e-maila wymaga jawnego wyjątku.

`event_id` jest wymagany dla `scheduled` i ma wartość `NULL` dla `self_paced`. Pola miejsca są `NULL` dla kursu, który nie ma pojemności.

### 16.1. Uprawnienia kursowe `psz_course_entitlements`

| Pole | Znaczenie |
|---|---|
| `id` | klucz główny |
| `registration_id` | unikalny zapis kursowy |
| `training_id`, `user_id` | kurs i opcjonalne konto |
| `status` | `pending`, `active`, `suspended`, `expired`, `revoked` |
| `starts_at`, `expires_at` | okres dostępu w UTC; `expires_at = NULL` oznacza bezterminowo |
| `duration_mode_snapshot` | `fixed` albo `indefinite` w chwili zakupu |
| `duration_value_snapshot`, `duration_unit_snapshot` | obiecana wartość i jednostka |
| `timezone_snapshot` | strefa sklepu użyta do obliczenia końca |
| `active_identity_key` | skrót `training_id + participant_email` tylko dla stanów aktywnych |
| `revoked_at`, `revocation_reason` | odwołanie dostępu |
| `created_at`, `updated_at` | czasy UTC |

Aktywacja następuje pod blokadą tożsamości po potwierdzeniu pełnej płatności i wymaganych zgód. Unikalny niepusty `active_identity_key` nie pozwala nadać równolegle dwóch dostępów do tego samego kursu. Druga opłacona transakcja tworzy sprawę z domyślnym pełnym zwrotem.

Przejścia uprawnienia:

- `pending → active` po płatności, zgodach i weryfikacji tożsamości;
- `active → suspended` po wiarygodnym zdarzeniu chargebacku z webhooka operatora;
- `suspended → active` po rozstrzygnięciu na korzyść kupującego;
- `active|suspended → revoked` po skumulowanym zwrocie równym pełnej cenie albo decyzji administracyjnej;
- `active → expired` po `expires_at`.

Zwroty częściowe sumują się per zamówienie. Dostęp jest odwoływany, gdy ich suma osiągnie cenę zakupu. Błędne odwołanie może zostać naprawione wyłącznie audytowaną decyzją tworzącą nowe uprawnienie lub jawne zdarzenie przywrócenia. Kontroler każdego żądania sprawdza `status`, `starts_at` i `expires_at`; zadanie harmonogramu jedynie porządkuje stan. Samo istnienie konta nigdy nie nadaje dostępu.

### 16.2. Plany ratalne

`psz_payment_plans` przechowuje jeden plan dla zapisu: `registration_id`, opcjonalny `order_id`, kwotę całkowitą w najmniejszych jednostkach waluty, walutę, status `reserved|active|paid|overdue|cancelled`, `reservation_expires_at`, `grace_expires_at`, `retention_until`, datę akceptacji oraz pełną migawkę zaakceptowanego harmonogramu, numeru rachunku i wersji tekstu. `reserved` powstaje wraz z zajęciem miejsca; szkic formularza nie tworzy planu. `retention_until` domyślnie przypada 14 dni po `grace_expires_at`. `order_id` pozostaje `NULL` do pierwszej prawidłowej wpłaty.

`psz_payment_installments` przechowuje `plan_id`, numer raty, kwotę należną jako integer w najmniejszych jednostkach waluty, termin i status `scheduled|partially_paid|paid|overdue|cancelled`. Para `plan_id, installment_number` jest unikalna. Stan wynika z sumy aktywnych alokacji, a nie z ręcznego przełącznika.

`psz_payment_receipts` jest niezmiennym rejestrem wpływów: `bank_account_id`, unikalny identyfikator operacji bankowej `bank_operation_id`, nieunikalny `payment_reference` zawierający tytuł lub identyfikator podany płatnikowi, identyfikator importu, kwota w najmniejszych jednostkach waluty, waluta, data księgowania z wyciągu, czas wprowadzenia, operator i status `unmatched|partially_allocated|allocated|reversed`. Para `bank_account_id, bank_operation_id` jest globalnie unikalna i obowiązuje zarówno import, jak i ręczne wprowadzenie. `psz_payment_allocations` przypisuje kwotę integer do jednej raty. Jedna wpłata może pokrywać kilka rat, a rata może mieć kilka wpłat.

Klucz idempotencji tworzą `bank_account_id + bank_operation_id`; identyfikator importu wskazuje plik lub partię, ale nie zastępuje identyfikatora operacji. Alokacja odbywa się pod blokadą planu i transakcyjnie pilnuje, aby suma aktywnych alokacji nie przekroczyła wpływu ani należności bez jawnej nadpłaty. Ponowienie daje neutralny wynik. Wpłata częściowa ustawia `partially_paid`; nadpłata pozostawia nieprzypisane saldo; niezgodność kwoty lub waluty tworzy `installment_mismatch`. Korekta jest osobnym zdarzeniem odwracającym wpływ lub alokację z obowiązkowym uzasadnieniem — historii nie nadpisuje się.

Wniosek ratalny jest osobnym formularzem i punktem końcowym wtyczki. Nie może być bramką płatności, metodą Store API ani checkoutem WooCommerce i po jego złożeniu nie istnieje żadne zamówienie. Tworzy zapis `installment_requested`, plan `reserved` i miejsce `domain` pod blokadą `event_id`.

`reservation_expires_at` jest wcześniejszym z terminów: koniec skonfigurowanej liczby dni roboczych od wniosku albo granica wynikająca z `installment_request_closes_at`. `grace_expires_at` dodaje okres ochronny, ale zawsze przypada przed pierwszą sesją. Obowiązuje `reservation_expires_at ≤ grace_expires_at < first_session_start`. Dni robocze liczy się od poniedziałku do piątku z pominięciem edytowalnej, wersjonowanej listy świąt, w strefie IANA sklepu. Wpłata zaksięgowana do `grace_expires_at` włącznie jest zwykłą wpłatą terminową. Dopiero późniejsza wpłata jest `late_payment`.

Pierwsza prawidłowa wpłata przełącza zapis na `confirmed`, plan na `active` i dopiero wtedy tworzy dokument WooCommerce we własnym statusie ratalnym, oznaczony `psz_no_stock_mutation = yes`. Uczestnik lub Finanse mogą wcześniej wykonać `installment_requested → cancelled`, co anuluje plan i zwalnia miejsce pod tą samą blokadą.

Dokument planu ratalnego nie jest właścicielem miejsca. Adapter blokuje dla niego redukcję i przywrócenie stanu przy każdym statusie, anulowaniu i refundzie, a `_order_stock_reduced` pozostaje fałszywe. Źródłem prawdy o zapłaconej kwocie jest rejestr wpływów i alokacji; WooCommerce jest dokumentem handlowym odzwierciedlającym stan planu. Dokładne mapowanie faktur i VAT zatwierdza księgowy.

Mapowanie operacyjne dokumentu WooCommerce:

| Stan planu | Stan dokumentu |
|---|---|
| `active` | własny `wc-inst-active` |
| `overdue` | własny `wc-inst-overdue` |
| `paid` | własny `wc-inst-paid` |
| `cancelled` bez pełnego zwrotu | własny `wc-inst-cancelled` |
| pełny zwrot zaksięgowanych wpłat | własny `wc-inst-refunded` |

Przedrostek `inst-` jest celowo krótki: slug statusu WooCommerce razem z `wc-` ma najwyżej 20 znaków, a `wc-installment-active` (21) byłby obcinany. Żaden status `wc-inst-*` nie jest rejestrowany jako standardowy status opłacony ani „w realizacji” WooCommerce. Prototyp porównuje dokument z pozycją produktu terminu oraz dokument z pozycją opisową niepowiązaną z produktem; wybór zależy od zgodności z fakturowaniem i integracjami księgowymi.

`InstallmentOrderStockGuard` rozpoznaje flagę `psz_no_stock_mutation` i blokuje redukcję, przywrócenie oraz korektę stanu pozycji przez filtry WooCommerce dotyczące redukcji zamówienia, restocku i edycji pozycji. Konkretne filtry, w tym odpowiedniki `woocommerce_can_reduce_order_stock`, `woocommerce_can_restore_order_stock` i ochrony korekty pozycji, są zamrożone w adapterze i potwierdzane testem na wybranej wersji WooCommerce. Flaga musi utrzymywać `_order_stock_reduced = false`.

Zmiana dokumentu nie steruje planem; jest skutkiem zatwierdzonej operacji w `PaymentPlanService`. Standardowe wiadomości WooCommerce dla własnych statusów są wyłączone i zastąpione wiadomościami domenowymi. Raporty finansowe odczytują kwotę zapłaconą z planu i wpływów, nie z samego statusu zamówienia.

### 16.3. Płatnik wniosku ratalnego `psz_installment_payers`

Chroniony rekord przechowuje `plan_id`, typ płatnika, imię i nazwisko albo firmę, adres rozliczeniowy, NIP, e-mail oraz migawkę wymaganych pól. Uczestnik i inny płatnik otrzymują harmonogram; każdy odbiorca dostaje tylko dane potrzebne do swojej roli. Po pierwszej wpłacie dane są kopiowane do dokumentu handlowego. Po wygaśnięciu lub anulowaniu pozostają do `retention_until`, a następnie są usuwane lub anonimizowane, jeśli nie istnieje obowiązek finansowy albo inna podstawa.

### 16.4. Zgody na natychmiastowy dostęp `psz_digital_consents`

Rekord wiąże `order_id`, `registration_id`, typ oświadczenia, zaakceptowaną wersję tekstu, czas UTC, kanał i techniczne dane dowodowe ograniczone zgodnie z retencją. Checkout wymaga dwóch osobnych, domyślnie pustych oświadczeń od każdego kupującego kurs z natychmiastowym dostępem, również przy płatniku firmowym, dopóki prawnik nie zatwierdzi innej reguły. Potwierdzenie umowy i zgód jest wysyłane na trwałym nośniku.

## 17. Stany i przejścia zapisu

Stany trwałe:

- `pending_payment`;
- `installment_requested`;
- `payment_review`;
- `confirmed`;
- `expired`;
- `cancelled`;
- `transferred`.

`completed` jest wyliczanym wynikiem ukończenia, nie stanem zapisu.

Dozwolone podstawowe przejścia:

| Z | Do | Warunek |
|---|---|---|
| brak | `pending_payment` | właściwe zamówienie po checkoutcie |
| brak | `installment_requested` | zaakceptowany harmonogram rat i zajęte miejsce do terminu pierwszej wpłaty |
| `installment_requested` | `confirmed` | finanse potwierdziły pierwszą wpłatę |
| `installment_requested` | `expired` | minął termin pierwszej wpłaty; miejsce zwolniono |
| `installment_requested` | `cancelled` | uczestnik lub Finanse wycofali wniosek; plan anulowano i miejsce zwolniono |
| `installment_requested` | `payment_review` | niezgodna wpłata przed wygaśnięciem albo sprawa wymagająca kontroli |
| `pending_payment` | `confirmed` | płatność i redukcja miejsca potwierdzone |
| `pending_payment` | `payment_review` | wynik wymagający sprawdzenia |
| `pending_payment` | `expired` | zamówienie anulowane z powodu braku płatności |
| `payment_review` | `confirmed` | decyzja i dostępne miejsce |
| `payment_review` | `cancelled` | zwrot lub odrzucenie |
| `confirmed` | `cancelled` | anulowanie udziału |
| `confirmed` | `payment_review` | chargeback albo spór wymagający decyzji |
| `confirmed` | `transferred` | poprawny transfer |

Przejścia terminalne z powrotem do `confirmed` są zabronione. `late_payment` nigdy nie otwiera zapisu `expired`. Dla rat potwierdzenie pierwszej wpłaty i zadanie wygaszające używają tej samej blokady `event_id`, blokują zapis i wykonują warunkową zmianę. Zwolnienie miejsca ma unikalny klucz w obrębie cyklu ustawiany dopiero po potwierdzonym przywróceniu stanu.

Każde wejście do `payment_review` ustawia `review_due_at` i tworzy sprawę. System wysyła alert Finansów i administratora domyślnie dwa dni robocze przed terminem. Przedłużenie wymaga uprawnienia oraz audytowanego uzasadnienia. Odwrócenie jedynej alokacji, która potwierdziła zapis, tworzy `installment_mismatch` i przenosi zapis do `payment_review`.

Wynik po `review_due_at` zależy od etapu i właściciela miejsca:

- niepotwierdzony wniosek ratalny: plan `cancelled`, zapis `cancelled`, zwolnienie miejsca `domain` i zadanie `refund_request` dla Finansów;
- zakup online przed potwierdzeniem: anulowanie zapisu, zwolnienie przez `WooStockAdapter` zgodnie z `wc_order` i zadanie refundu, jeśli środki wpłynęły;
- potwierdzony uczestnik po chargebacku lub sporze: bez automatycznego zwolnienia miejsca; sprawa po terminie jest eskalowana administratorowi, ponieważ udział mógł się rozpocząć.

## 18. Cykl zamówienia

| Zdarzenie WooCommerce | Działanie |
|---|---|
| właściwe zamówienie utworzone | zapis `pending_payment` i usunięcie stagingu |
| płatność nieudana | brak stanu terminalnego; możliwość retry |
| stan wymagający kontroli | `payment_review` |
| redukcja stanu i płatność potwierdzone | `confirmed`, `seat_owner = wc_order` |
| anulowanie z powodu braku płatności | `expired` |
| refund/restock | zwolnienie miejsca raz i aktualizacja zapisu |
| płatność bez możliwego miejsca | sprawa `oversold_on_payment` |
| płatność po anulowaniu | sprawa `late_payment` |

Powyższa tabela dotyczy płatności online. Wniosek ratalny nie tworzy zamówienia i nie używa held stock ani `on-hold`. Dokument WooCommerce utworzony po pierwszej wpłacie ma trwałą flagę zakazującą mutacji stanu; refund finansowy rat jest rejestrowany w planie i nie wywołuje restocku WooCommerce.

Action Scheduler okresowo wybiera rezerwacje po `grace_expires_at`. Pod wspólną blokadą terminu ponownie sprawdza stan, wygasza tylko `installment_requested`, ustawia plan `cancelled` i zwalnia miejsce. Równoległe potwierdzenie i wygaszenie może zakończyć się tylko jednym przejściem.

Wpłata zaksięgowana po `grace_expires_at` tworzy `late_payment`, ale nie zmienia starego zapisu. Do `retention_until`, pod blokadą terminu, system może w jednej transakcji: sprawdzić wolne miejsce i brak rozpoczęcia pierwszej sesji, utworzyć nowy zapis `source = installment_recovery` z `reopened_from_registration_id`, skopiować dane uczestnika, płatnika i migawkę starego harmonogramu, utworzyć nowy plan i cykl miejsca oraz przypisać wpływ do nowego planu. Operacja ma wspólny klucz idempotencji. Gdy warunki nie są spełnione albo minął `retention_until`, stary zapis pozostaje `expired`, a system tworzy `refund_request` dla Finansów.

Osobne zadanie obsługuje `payment_review` po `review_due_at` pod blokadą terminu. Diagnostyka alarmuje wcześniej oraz wykrywa brak terminu, sprawę po terminie i niezgodne zachowanie właściciela miejsca.

Czas held stock, interwał anulowania i opóźnienie Action Schedulera są mierzone w prototypie. Konfiguracja wymaga `manage_stock = yes`, czasu rezerwacji co najmniej 1 oraz zapasu między oczekiwanym wygaśnięciem i najpóźniejszym anulowaniem. Kontrola zdrowia zgłasza niezgodną konfigurację.

## 19. Sprawy `psz_cases`

| Pole | Znaczenie |
|---|---|
| `id` | klucz główny |
| `case_type` | typ sprawy |
| `registration_id` | opcjonalny zapis |
| `order_id` | opcjonalne zamówienie |
| `status` | `open`, `assigned`, `resolved`, `rejected` |
| `reported_by` | zgłaszający |
| `assigned_role`, `assigned_user_id` | odpowiedzialność |
| `resolution_code`, `resolution_note` | wynik |
| `review_due_at` | obowiązkowy dla spraw związanych z `payment_review` |
| `created_at`, `due_at`, `resolved_at` | czasy |

Typy MVP: `late_payment`, `oversold_on_payment`, `refund_request`, `transfer_price_diff`, `inventory_mismatch`, `certificate_exception`, `installment_overdue`, `installment_mismatch`.

Koordynator zgłasza refund, finanse go rozstrzygają i wykonują, administrator obsługuje overselling i niespójność, a wyjątek certyfikatu wymaga uprawnienia do certyfikatów. Automatyczne rozstrzygnięcie wymagające ręcznego przelewu zamyka sprawę kontrolną kodem `refund_due` i tworzy osobny `refund_request` przypisany Finansów z własnym `due_at`.

## 20. Transfer

Transfer w MVP wymaga identycznej ceny i waluty. Nowy zapis ma:

- `source = transfer`;
- `order_item_id = NULL`;
- `transferred_from_id` wskazujący źródło;
- `payment_root_registration_id` skopiowany z korzenia;
- `order_id` pierwotnego zakupu jako denormalizowaną referencję;
- `seat_owner = domain`;
- snapshot ceny równy źródłu i celowi.

Łańcuch pozostaje do audytu, ale odczyt płatności nie wymaga wędrówki dzięki `payment_root_registration_id`. Różna cena lub waluta tworzy sprawę i blokuje transfer.

Operacja blokuje oba terminy w stałej kolejności identyfikatorów, aby uniknąć zakleszczeń. Częściowe niepowodzenie tworzy sprawę; nie jest automatycznie ukrywane.

## 21. Weryfikacja e-maila

Meta użytkownika:

- `psz_verified_email` — znormalizowana wartość adresu;
- `psz_email_verified_at` — czas weryfikacji.

Normalizacja: `trim` i małe litery, bez usuwania kropek, plusów ani składania aliasów.

Dostęp wymaga:

```text
current_user_email_normalized
= psz_verified_email
= registration.participant_email
```

Porównanie jest wykonywane przy każdym dostępie, więc bezpośrednia zmiana e-maila poza hookami także zawiesza dostęp. `user_id` pozostaje jako ślad relacji, ale nie wystarcza do autoryzacji. Token `account_claim` wiąże tylko konkretny zapis.

Zmiana osoby lub e-maila uczestnika odwołuje tokeny i czyści powiązanie konta w kontrolowanej operacji.

## 22. Tokeny `psz_access_tokens`

| Pole | Znaczenie |
|---|---|
| `id` | klucz główny |
| `registration_id` | zapis |
| `purpose` | `account_claim`, `material_access`, `certificate_access` |
| `token_hash` | skrót sekretu |
| `expires_at`, `revoked_at` | ważność |
| `consumed_at` | zużycie tokenu jednorazowego |
| `last_used_at`, `use_count` | audyt tokenów wielokrotnych |
| `created_at` | utworzenie |

`account_claim` jest zużywany dopiero przez świadome POST. GET nie zmienia stanu. Preferowany link przenosi sekret we fragmencie URL i przekazuje go dopiero po potwierdzeniu, dzięki czemu nie trafia on do standardowego żądania strony; dostępna jest alternatywa ręcznego kodu. Strona używa `no-referrer` i `no-store`.

Tokeny materiałów szkolenia terminowego i certyfikatów mogą działać wielokrotnie do wygaśnięcia lub odwołania. Płatna treść kursu wymaga zweryfikowanego konta. Ewentualny token kursowy jest jednorazowym tokenem wymiany na krótką sesję, ma identyfikator sesji/urządzenia, limit użycia i datę nie późniejszą niż `expires_at` uprawnienia; sam nie otwiera pliku. Limity resend są przechowywane niezależnie dla IP i e-maila. Przy proxy używa się wyłącznie skonfigurowanych zaufanych nagłówków.

## 23. Obecność i ukończenie

`psz_attendance` ma unikalną parę `registration_id, session_id`, status `present`, `absent` lub `excused`, aktora, czas i ograniczoną notatkę.

Dla zbioru wymaganych, nieodwołanych sesji:

- `R` — liczba wszystkich wymaganych sesji;
- `P` — liczba `present`;
- `E` — liczba `excused`.

`all_required`:

- `count_as_absent`: ukończenie, gdy `P = R`;
- `count_as_present`: ukończenie, gdy `P + E = R`;
- `exclude` jest niedozwolone.

`percentage`:

- `count_as_absent`: `P / R`;
- `count_as_present`: `(P + E) / R`;
- `exclude`: `P / (R - E)`.

Próg procentowy oraz `P >= min_attended_sessions` muszą być spełnione łącznie. Mianownik 0 daje `manual_review`, nigdy automatyczne ukończenie.

Godziny planowane wynikają z harmonogramu, a faktyczne tylko z sesji `present`. Certyfikat wskazuje, którą wartość prezentuje.

## 24. Certyfikaty `psz_certificates`

| Pole | Znaczenie |
|---|---|
| `id` | klucz główny |
| `registration_id` | zapis |
| `active_registration_id` | równe zapisowi tylko dla aktywnego certyfikatu, inaczej `NULL` |
| `certificate_number` | unikalny numer |
| `version` | wersja w obrębie zapisu |
| `status` | `issued`, `superseded`, `revoked` |
| `file_reference` | chroniony plik |
| `snapshot_json` | dane użyte do wygenerowania |
| `issued_at`, `issued_by` | wystawienie |
| `revoked_at`, `revoked_by`, `revocation_reason` | unieważnienie |

Ograniczenia:

- `UNIQUE(certificate_number)`;
- `UNIQUE(registration_id, version)`;
- `UNIQUE(active_registration_id)`; nieaktywne wiersze mają `NULL`.

Numer pobiera transakcyjny licznik `psz_sequences`, nigdy `MAX + 1`. Korekta w jednej transakcji ustawia poprzedni rekord jako `superseded`, czyści jego `active_registration_id` i tworzy nowy aktywny rekord z nowym numerem. Równoległe wystawienie nie może utworzyć dwóch aktywnych certyfikatów.

Snapshot obejmuje uczestnika, `certificate_label`, planowane i faktyczne godziny, daty i prowadzących.

Dla zapisu ratalnego wystawienie certyfikatu wymaga planu `paid` albo rozstrzygniętej sprawy `certificate_exception`. Kursy `self_paced` nie otrzymują certyfikatów w MVP.

## 25. Materiały

Materiał wskazuje chroniony plik, szkolenie lub termin, czas publikacji i wymagany stan zapisu. Pobranie przechodzi przez kontroler sprawdzający zweryfikowane konto albo token `material_access`. Publiczny URL nie jest mechanizmem ochrony.

Dla kursu materiał może mieć `module_label`, `lesson_label` i `sort_order`. Dostęp wynika wyłącznie z uprawnienia o stanie `active`, którego `starts_at` już nastąpił, a `expires_at` nie minął. Warunek jest sprawdzany przy każdym żądaniu; token nie omija stanu uprawnienia. MVP nie zapisuje postępu, wyników ani czasu korzystania.

## 26. Zdarzenia `psz_events`

Tabela zawiera encję, typ zdarzenia, aktora, czas, bezpieczny payload, `idempotency_key`, `correlation_id` oraz status `started`, `done`, `failed`, `needs_reconciliation`.

Klucz idempotencji chroni webhooki, własne zmiany stanu, transfery i certyfikaty. Rekord `started` po przekroczeniu czasu trafia do uzgodnienia, nie do ślepego ponowienia.

## 27. Uprawnienia

| Operacja | Koordynator | Finanse | Administrator |
|---|---:|---:|---:|
| oferta, terminy, sesje | tak | nie | tak |
| dane organizacyjne uczestnika | tak | ograniczone | tak |
| pełne dane płatnika | nie | tak | tak |
| zapis ręczny | tak | nie | tak |
| złożenie wniosku o ręczny plan ratalny | tak | tak | tak |
| utworzenie albo aktywacja ręcznego planu ratalnego | nie | tak | tak |
| transfer równej ceny | z capability | nie | tak |
| zgłoszenie refundu | tak | tak | tak |
| zatwierdzenie i wykonanie refundu | nie | tak | tak |
| potwierdzenie albo korekta raty | nie | tak | tak |
| wyjątek oversellingu | nie | nie | tak |
| obecność | tak | nie | tak |
| wystawienie certyfikatu | z capability | nie | tak |
| unieważnienie certyfikatu | z capability | nie | tak |
| trwałe usunięcie nieużytego obiektu | nie | nie | tak |

Role są implementowane przez capabilities. Uczestnik nie wchodzi do wp-admin.

## 28. Usuwanie i archiwizacja

- Termin z produktem lub historią jest archiwizowany.
- Produkt terminu z zamówieniem nie jest usuwany.
- Sesja z obecnością jest anulowana, nie usuwana.
- Prowadzący i lokalizacja użyte historycznie są dezaktywowane.
- Zapis, zdarzenie finansowe i certyfikat podlegają retencji lub anonimizacji zgodnie z podstawą prawną.
- Twarde usunięcie jest dostępne tylko administratorowi i tylko dla obiektu bez relacji.

## 29. Prywatność

Eksporter i eraser WordPressa obsługują staging, zapisy, płatników wniosków ratalnych, obecność, tokeny, sprawy, uprawnienia kursowe, zgody i certyfikaty. Dane księgowe planów, wpływów i zamówień podlegają retencji właściwej dla dokumentacji finansowej. Dane płatnika wygasłego wniosku są usuwane albo anonimizowane po okresie zatwierdzonym przez prawnika, jeżeli nie powstał dokument handlowy i nie istnieje inna podstawa.

Okresy retencji są określone oddzielnie dla zamówień, planów i wpływów, dowodów zgód, uczestnictwa, obecności, certyfikatów, tokenów, spraw, zdarzeń i marketingu. Dane wygasłego wniosku ratalnego pozostają domyślnie do `retention_until = grace_expires_at + 14 dni`; potem zadanie usuwa lub anonimizuje dane uczestnika i płatnika, pozostawiając nieosobowy ślad kwot, dat i przyczyny. Wpływ finansowy wstrzymuje usunięcie w zakresie wymaganym prawem. Eksporter i eraser obejmują dane w okresie retencji, a żądanie usunięcia może go skrócić, jeśli nie istnieje inna podstawa. Ostateczne okresy zatwierdzają prawnik i księgowy.

## 30. Spójność i diagnostyka

System wykrywa:

- termin bez produktu lub produkt przypisany wielokrotnie;
- ujemny stan produktu;
- rozbieżność audytu pojemności;
- miejsce bez właściciela albo z dwoma wykonawcami;
- zdarzenie `started` wymagające uzgodnienia;
- zapis zakupowy bez pozycji zamówienia;
- cykl albo przerwę transferu;
- transfer bez korzenia płatności;
- konto bez zgodnej zweryfikowanej wartości e-maila;
- token aktywny po zmianie uczestnika;
- staging pozostawiony po utworzeniu zapisu;
- więcej niż jeden aktywny certyfikat;
- certyfikat bez ukończenia lub sprawy wyjątkowej;
- aktywne uprawnienie kursowe bez potwierdzonej pełnej płatności;
- wygasłe uprawnienie nadal umożliwiające pobranie materiału;
- plan ratalny bez rat albo z sumą rat różną od kwoty planu;
- wygasłą rezerwację pierwszej raty, która nadal zajmuje miejsce;
- wielokrotne użycie identyfikatora operacji bankowej albo alokacje przekraczające wpływ;
- dokument planu ratalnego w statusie innym niż `wc-inst-*` albo z ustawioną redukcją stanu;
- zamówienie powiązane z planem bez potwierdzonej pierwszej wpłaty;
- więcej aktywnych rezerwacji ratalnych niż limit terminu;
- aktywny drugi zakup tego samego kursu dla tego samego uczestnika;
- zapis `payment_review` z miejscem `domain` po `review_due_at`;
- zapis `payment_review` albo powiązana sprawa bez `review_due_at`;
- wygasły albo anulowany plan z pozostawionymi danymi płatnika po okresie retencji;
- strefę sklepu ustawioną jako stałe przesunięcie UTC zamiast nazwy IANA;
- listę świąt nieobejmującą bieżącego i następnego roku;
- dane wygasłego wniosku pozostawione po `retention_until`;
- niedopasowany wpływ dotyczący planu, którego dane osobowe zostały już usunięte;
- otwartą sprawę po terminie realizacji;
- niedziałający Action Scheduler lub błędną konfigurację held stock.

Diagnostyka raportuje; nie naprawia automatycznie finansów, stanów ani certyfikatów.

## 31. Serwisy domenowe

- `EventService` — termin, sesje, lokalizacje i archiwizacja;
- `EventIndexService` — `psz_event_index`;
- `AvailabilityService` — dostępność i held stock;
- `WooStockAdapter` — wersjonowana integracja miejsc `wc_order`;
- `InstallmentOrderStockGuard` — blokada wszystkich mutacji stanu dla dokumentów ratalnych;
- `DomainStockService` — blokowane operacje miejsc `domain`;
- `SeatLifecycleService` — własność i zwalnianie miejsca;
- `RegistrationService` — zapisy i przejścia stanów;
- `OrderLifecycleService` — checkout, zamówienia i webhooki;
- `CourseAccessService` — nadawanie, wygaszanie i odwoływanie dostępu do kursu;
- `PaymentPlanService` — harmonogram rat, rezerwacja pierwszej wpłaty i audyt potwierdzeń;
- `PaymentReceiptService` — import, ręczne wpływy, alokacje i odwrócenia;
- `ParticipantStagingService` — dane przejściowe;
- `CaseService` — kolejka spraw;
- `TransferService` — transfer równej ceny;
- `AccountClaimService` — weryfikacja e-maila;
- `AccessTokenService` — tokeny i resend;
- `AttendanceService` i `CompletionService`;
- `CertificateService` i `SequenceService`;
- `PrivacyService`;
- `IntegrityService`.

## 32. Zgodność i minimalne środowisko

- WooCommerce co najmniej 9.9 ze względu na przyjęty model warunkowych pól blokowego checkoutu;
- WordPress co najmniej 6.7, jeżeli szablony blokowe rejestruje wtyczka;
- HPOS włączone w testach;
- blokowy koszyk i checkout włączone w testach;
- konkretne wersje WordPressa, WooCommerce, PHP, bramki i rozszerzeń zostają zamrożone po prototypie;
- wszystkie integracje używają publicznych API albo jawnie wersjonowanego adaptera z testami regresji.

Minimalne wymagania samego WooCommerce i bramki są weryfikowane przed wdrożeniem; nie wynikają wyłącznie z powyższych założeń projektowych.

## 33. Testy blokujące

1. Dwa checkouty na ostatnie miejsce.
2. Wygaśnięcie held stock przed anulowaniem zamówienia.
3. Płatność po zniknięciu blokady i wykrycie oversellingu.
4. `on-hold` — potwierdzenie wyłączenia niedozwolonej metody; ścieżka ratalna nie tworzy takiego zamówienia.
5. Powtórzony i odwrócony webhook.
6. Brak zapisu dla `checkout-draft`.
7. Zapis ręczny przy aktywnym held stock.
8. Awaria po redukcji, przed oznaczeniem zdarzenia `done`.
9. Refund po wcześniejszym zwolnieniu miejsca.
10. Ponowna płatność po przywróceniu stanu.
11. Audyt zakupów, zapisów ręcznych, anulowań i refundów.
12. Transfer równej ceny i blokada różnej ceny.
13. Ochrona tokenu przed skanerem oraz wyciekami w Referrer i cache.
14. Enumeracja przez resend, logowanie i reset hasła.
15. Natychmiastowe czyszczenie stagingu i retry błędu.
16. Równoległe wystawienie i korekta certyfikatu.
17. Reguły ukończenia dla wszystkich polityk oraz mianownika 0.
18. Ukryty produkt przez Store API.
19. Action Scheduler po błędzie.
20. Eksport i anonimizacja danych własnych tabel.
21. Zakup kursu bez terminu, nadanie dostępu po płatności i odwołanie po zwrocie.
22. Dostęp na miesiąc, sześć miesięcy, wartość własną i bezterminowo: strefa sklepu, DST, 29 lutego, koniec miesiąca i migawka warunków.
23. Równoległe potwierdzenie pierwszej wpłaty i wygaśnięcie rezerwacji pod wspólną blokadą.
24. Wpłata w okresie ochronnym oraz po pełnym wygaśnięciu: nowy zapis przy wolnym miejscu i przed pierwszą sesją albo zadanie zwrotu.
25. Wpłata częściowa, nadpłata, jedna wpłata na kilka rat oraz próba ponownego użycia referencji.
26. Korekta przez zdarzenie odwracające bez nadpisania historii.
27. Dokument WooCommerce rat: brak redukcji i restocku przy utworzeniu, każdym własnym statusie, wymuszonym `failed`, refundzie oraz dodaniu, edycji i usunięciu pozycji.
28. Limity rezerwacji na uczestnika, płatnika, IP i pulę terminu.
29. Pełny i częściowy zwrot kursu, chargeback oraz kontrola dostępu przy każdym żądaniu.
30. Dwie zgody kursu, wersje tekstów, dowód i potwierdzenie na trwałym nośniku.
31. Ponowny zakup kursu przy dostępie aktywnym, wygasłym i odwołanym.
32. Wniosek ratalny poza Store API: zero zamówień WooCommerce i dokładnie jedno zajęte miejsce.
33. Wpłata między `reservation_expires_at` i `grace_expires_at` oraz twarde zamknięcie przed pierwszą sesją.
34. Ręczne anulowanie wniosku, plan `cancelled` i jednokrotne zwolnienie miejsca.
35. `payment_review`: alert, równoległa wpłata i decyzja operatora, wynik po terminie dla `domain`, `wc_order` oraz potwierdzonego uczestnika po chargebacku.
36. Odwrócenie pierwszej wpłaty i przejście do kontroli.
37. Import i ręczny wpis tej samej operacji bankowej, tytuły powtarzalne i alokacje pod blokadą.
38. Edycja i usunięcie pozycji dokumentu ratalnego bez redukcji ani restocku.
39. Równoległe pełne płatności za ten sam kurs i zwrot drugiej transakcji.
40. Skumulowane zwroty częściowe, chargeback i powrót `suspended → active`.
41. Konto wymagane do kursu oraz odrzucenie przekazanego, ponowionego lub zbyt długiego tokenu.
42. Spóźniona wpłata w 14-dniowym oknie retencji, po retencji oraz atomowe skopiowanie danych i wpływu do nowego planu.
43. Usunięcie danych płatnika i uczestnika po `retention_until` z zachowaniem nieosobowego śladu.
44. Kalendarz dni roboczych, święta na granicy roku i kontrola braku danych dla następnego roku.

## 34. Kryteria akceptacji modelu

Model jest gotowy do implementacji krytycznych modułów, gdy prototyp potwierdzi:

- wyłączność właściciela miejsca i poprawny restock;
- brak okna prowadzącego do cichego podwójnego potwierdzenia;
- atomowość zapisów domenowych;
- działający audyt pojemności;
- kolejkę spraw i macierz uprawnień;
- jednoznaczny cykl zapisu;
- odrębny cykl kursu bez terminu i kontrolowany czas dostępu;
- audytowalny plan ratalny bez bezterminowej rezerwacji miejsca;
- rejestr wpływów i alokacji odporny na duplikaty, częściowe wpłaty i korekty;
- dokument ratalny niewpływający na stan przy statusach i edycji pozycji;
- ochronę puli rezerwacji i terminowe zamykanie `payment_review`;
- dowody zgód kursowych i jedno aktywne uprawnienie na tożsamość;
- bezpieczny staging i weryfikację e-maila;
- ochronę tokenów;
- transfer równej ceny;
- bezpieczną numerację i aktywność certyfikatów;
- zgodność z HPOS, blokowym checkoutem i Store API.

## 35. Źródła techniczne

- [WooCommerce — Additional checkout fields](https://developer.woocommerce.com/docs/block-development/tutorials/how-to-additional-checkout-fields-guide/)
- [WooCommerce — Conditional checkout fields](https://developer.woocommerce.com/docs/block-development/extensible-blocks/cart-and-checkout-blocks/additional-checkout-fields/conditional-checkout-fields/)
- [WooCommerce code reference — `wc_update_product_stock`](https://woocommerce.github.io/code-reference/namespaces/default.html)
- [WooCommerce code reference — `ReserveStock`](https://woocommerce.github.io/code-reference/classes/Automattic-WooCommerce-Checkout-Helpers-ReserveStock.html)
- [WooCommerce code reference — redukcja i przywracanie stanu](https://woocommerce.github.io/code-reference/files/woocommerce-includes-wc-stock-functions.html)
- [WooCommerce 11.0 — przywracanie stanu po `failed`](https://developer.woocommerce.com/2026/07/17/failed-order-stock-update/)
- [WooCommerce — HPOS extension recipe book](https://developer.woocommerce.com/docs/features/high-performance-order-storage/recipe-book/)
- [WordPress — Personal Data Exporter](https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-exporter-to-your-plugin/)
- [WordPress — Personal Data Eraser](https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-eraser-to-your-plugin/)
- [Ustawa o prawach konsumenta — tekst ujednolicony 2026](https://isap.sejm.gov.pl/isap.nsf/download.xsp/WDU20260001244/U/D20261244Lj.pdf)

Wymagania dotyczące oświadczeń, odstąpienia, zwrotów i retencji są założeniem projektowym do zatwierdzenia przez prawnika; dokumentacja techniczna nie zastępuje opinii prawnej ani księgowej.
