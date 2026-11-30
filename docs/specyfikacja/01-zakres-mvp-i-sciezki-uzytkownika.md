# Punkt 1. Zakres MVP i ścieżki użytkownika — wersja 2.6

**Status:** baza funkcjonalna do prototypu checkoutu i implementacji MVP  
**Data:** 28 listopada 2026 r.  
**Poprzednia wersja:** [Punkt 1. Wersja 2.5](../v2.5/01-zakres-mvp-i-sciezki-uzytkownika.md)  
**Dokument powiązany:** [Punkt 2. Model danych i relacji — wersja 2.6](02-model-danych-i-relacji.md)

## 1. Cel MVP

Portal umożliwia znalezienie szkolenia psychologicznego, zakup miejsca na szkoleniu terminowym albo zakup kursu do samodzielnej pracy oraz dostęp uczestnika do harmonogramu, materiałów i certyfikatu, jeśli dany produkt go przewiduje. Rozwiązanie powstaje na WordPressie, wykorzystuje Gutenberg do treści i WooCommerce do zamówień oraz płatności.

Jedno zamówienie obejmuje jeden termin i jednego uczestnika. Zakupy grupowe i firmowe dla wielu osób pozostają poza MVP.

## 2. Zakres funkcjonalny

MVP obejmuje:

- katalog szkoleń z wyszukiwaniem, filtrami i kalendarzem;
- profile prowadzących;
- powtarzalne i jednorazowe lokalizacje;
- cztery warianty oferty: szkolenie jednorazowe, szkolenie dwudniowe, szkolenie kilkumiesięczne i kurs do samodzielnej pracy;
- terminy jedno- i wielosesyjne, w tym cykle spotkań rozłożone na wiele miesięcy;
- wielu prowadzących dla szkolenia lub terminu;
- osobną cenę, pojemność i dostępność każdego terminu;
- zakup jednego miejsca jako gość albo użytkownik zalogowany;
- pełną płatność internetową;
- ręcznie obsługiwane raty dla wskazanych szkoleń kilkumiesięcznych;
- oddzielne dane uczestnika i płatnika;
- fakturę na osobę albo firmę;
- dobrowolną aktywację konta po zakupie;
- panel uczestnika;
- opcjonalne materiały;
- obecność per sesja;
- certyfikaty;
- administracyjne zapisy, anulowania i transfery o tej samej cenie;
- kolejkę spraw wyjątkowych i wniosków o zwrot;
- wiadomości transakcyjne;
- eksport, anonimizację i retencję danych.

### 2.1. Warianty oferty i dozwolone płatności

| Wariant oferty | Organizacja harmonogramu | Pełna płatność online | Raty ręczne przelewem |
|---|---|---:|---:|
| szkolenie jednorazowe | jedna sesja; jej czas trwania wynika z harmonogramu i nie jest sztywno ograniczony do 60 minut | tak | nie |
| szkolenie dwudniowe | sesje planowane zasadniczo w dwóch dniach szkoleniowych; godziny i liczba sesji pozostają konfigurowalne | tak | nie |
| szkolenie kilkumiesięczne | wiele sesji rozłożonych na tygodnie lub miesiące | tak | tak, wyłącznie gdy raty zostały jawnie włączone dla terminu |
| kurs do samodzielnej pracy | bez terminu i sesji; dostęp do materiałów przez określony czas albo bezterminowo | tak | nie |

Pełna płatność online zawsze obejmuje całą cenę. Raty nie są ogólną metodą płatności i nie mogą zostać włączone dla szkolenia jednorazowego, dwudniowego ani kursu. Nazwy wariantów pomagają redakcji i użytkownikowi, lecz rzeczywiste daty i godziny szkoleń terminowych zawsze wynikają z zapisanych sesji.

Poza MVP pozostają:

- wiele pozycji lub uczestników w jednym zamówieniu;
- zakup grupowy i panel pracodawcy;
- zwykły przelew jako ogólna metoda płatności, pobranie i odroczona płatność poza zatwierdzonym planem ratalnym;
- automatyczne obciążanie karty, subskrypcje i automatyczna windykacja rat;
- transfer między terminami o różnej cenie lub walucie;
- marketplace, prowizje i panel prowadzącego;
- zaawansowany LMS, testy, zadania i automatyczne śledzenie postępu kursu;
- publiczna weryfikacja certyfikatów;
- lista rezerwowa;
- wielojęzyczność, wielowalutowość i aplikacja mobilna.

## 3. Role

### 3.1. Gość

Może przeglądać ofertę, kupić miejsce bez konta, otrzymać wiadomości transakcyjne i korzystać z odwoływalnych linków do materiałów lub certyfikatu.

### 3.2. Uczestnik

Po potwierdzeniu adresu widzi własne zapisy, harmonogram, materiały i certyfikaty. Nie otrzymuje dostępu do panelu administracyjnego WordPressa.

### 3.3. Koordynator

Zarządza ofertą, terminami, sesjami, prowadzącymi, lokalizacjami, zapisami, obecnością i certyfikatami. Może zgłosić wniosek o zwrot lub sprawę wyjątkową, ale nie wykonuje operacji finansowej bez dodatkowego uprawnienia.

### 3.4. Finanse

Widzą dane płatnika i informacje potrzebne do rozliczenia. Rozpatrują wnioski finansowe, wykonują zwroty w WooCommerce i ręcznie potwierdzają wpłaty rat. Nie zarządzają treściami ani obecnością.

### 3.5. Administrator

Zarządza WooCommerce, płatnościami, integracjami, rolami, konfiguracją i sprawami technicznymi. Może rozstrzygać przypadki nadmiarowej sprzedaży i niespójności.

### 3.6. Prowadzący

W MVP nie otrzymuje konta. Profil jest publiczną treścią zarządzaną przez koordynatora.

## 4. Główna ścieżka zakupu

### 4.1. Pełna płatność online za szkolenie terminowe

1. Użytkownik wybiera termin w katalogu, kalendarzu albo na stronie szkolenia.
2. System pokazuje sesje, lokalizację, prowadzących, cenę i orientacyjną dostępność.
3. Użytkownik przechodzi do zakupu jednego miejsca.
4. Podaje dane uczestnika.
5. Domyślnie dane uczestnika są używane również jako dane płatnika.
6. Opcja „Inne dane płatnika” odsłania pola płatnika i faktury.
7. Użytkownik akceptuje regulamin i przechodzi do natychmiastowej płatności.
8. System sprawdza dostępność po stronie serwera.
9. Po przejściu checkoutu z wersji roboczej do właściwego zamówienia powstaje zapis `pending_payment`.
10. Po potwierdzeniu płatności i potwierdzonej redukcji miejsca zapis przechodzi do `confirmed`.
11. Uczestnik otrzymuje potwierdzenie i osobne zaproszenie do aktywacji konta.

Szkic zamówienia Store API nie tworzy zapisu uczestnika.

### 4.2. Kurs do samodzielnej pracy

1. Użytkownik wybiera kurs i przechodzi do zakupu bez wybierania terminu.
2. Podaje dane uczestnika oraz — opcjonalnie — inne dane płatnika.
3. Każdy kupujący kurs z natychmiastowym dostępem zaznacza dwa wymagane, domyślnie puste oświadczenia: zgodę na rozpoczęcie dostarczania treści przed upływem terminu odstąpienia oraz potwierdzenie przyjęcia do wiadomości skutku tej zgody. Reguła obowiązuje także przy płatniku firmowym do czasu odmiennej opinii prawnika.
4. Opłaca całość online. Brak wymaganych oświadczeń blokuje zakup kursu z natychmiastowym dostępem.
5. Po potwierdzeniu płatności system tworzy zapis i jedno aktywne uprawnienie oraz wysyła potwierdzenie umowy i oświadczeń na trwałym nośniku. Równoległa druga płatność tworzy sprawę i domyślny zwrot.
6. Dostęp rozpoczyna się po potwierdzeniu płatności i trwa przez ustawiony okres (np. miesiąc lub pół roku) albo bezterminowo. Redaktor może wybrać gotowy wariant lub podać własną liczbę dni, miesięcy bądź lat.

Kurs nie ma pojemności, sesji ani obecności. Zakup może nastąpić jako gość, ale korzystanie z płatnej treści wymaga aktywacji zweryfikowanego konta. W MVP nie śledzi postępu i nie generuje certyfikatu; certyfikaty kursów pozostają poza zakresem pierwszej wersji.

### 4.3. Raty ręczne za szkolenie kilkumiesięczne

1. Na stronie uprawnionego terminu użytkownik wybiera „Zapłać teraz” albo „Wybierz raty”. „Zapłać teraz” prowadzi do checkoutu WooCommerce, a „Wybierz raty” do osobnego formularza wtyczki.
2. Użytkownik akceptuje pełną migawkę harmonogramu i wysyła wniosek przez osobny punkt końcowy domeny. Raty nie są bramką płatności, metodą Store API ani zamówieniem WooCommerce w żadnym statusie.
3. System tworzy plan ratalny i czasowo rezerwuje jedno miejsce jako `domain`. Rezerwacja wygasa po skonfigurowanej liczbie dni roboczych, nie później niż przed pierwszą sesją.
4. Uczestnik i płatnik otrzymują e-mail z kwotami, terminami, numerem rachunku i identyfikatorem wpłaty.
5. Finanse ręcznie rejestrują wpłatę z unikalną referencją bankową, kwotą i datą księgowania. Po prawidłowej pierwszej wpłacie zapis staje się `confirmed`, plan `active`, a WooCommerce otrzymuje dokument handlowy oznaczony jako niewpływający na stan miejsc.
6. Wpłata zaksięgowana do końca okresu ochronnego jest potwierdzana normalnie. Dopiero przekroczenie `grace_expires_at` wygasza rezerwację, anuluje plan i zwalnia miejsce.
7. Dane wygasłego wniosku są domyślnie przechowywane jeszcze 14 dni. Spóźniona wpłata w tym oknie może utworzyć nowy zapis i nowy plan, jeśli miejsce jest wolne, a termin się nie rozpoczął. Stary zapis pozostaje `expired`.
8. Po upływie okresu retencji spóźniona wpłata zawsze tworzy zadanie zwrotu dla Finansów.
9. Kolejne wpłaty są ręcznie oznaczane jako opłacone. Zaległość tworzy sprawę operacyjną i nie usuwa automatycznie uczestnika ze szkolenia.

Raty nie są subskrypcją ani cyklicznym obciążeniem karty. Każde potwierdzenie lub korekta jest niezmiennym zdarzeniem z operatorem, czasem, kwotą i referencją wpłaty. Wpłata niezgodna z harmonogramem tworzy sprawę i nie oznacza automatycznie raty jako opłaconej.

Jedna osoba nie może utrzymywać wielu aktywnych rezerwacji ratalnych tego samego terminu. Formularz ma limity dla e-maila, płatnika i IP, ochronę przed automatami oraz konfigurowalny limit miejsc dostępnych jednocześnie dla wniosków ratalnych. Limity e-maila są pomocnicze — główną ochronę stanowią limit puli, IP i zabezpieczenia przed automatami.

## 5. Uczestnik i płatnik

### 5.1. Dane uczestnika

- imię;
- nazwisko;
- e-mail;
- telefon tylko wtedy, gdy zostanie zatwierdzony jako potrzebny operacyjnie.

E-mail uczestnika służy do dostępu do szkolenia, materiałów i certyfikatu. Nie jest zastępowany e-mailem płatnika.

### 5.2. Dane płatnika

Po zaznaczeniu „Inne dane płatnika” formularz pokazuje:

- typ płatnika: osoba albo firma;
- imię i nazwisko albo nazwę firmy;
- e-mail płatnika;
- adres rozliczeniowy;
- NIP dla firmy;
- inne pola wymagane przez konfigurację fakturowania.

Jeżeli opcja nie jest zaznaczona, dane są kopiowane po stronie serwera. Ukryte pola klienta nie są źródłem prawdy.

### 5.3. Dane przejściowe

Dla płatności online dane uczestnika są przejściowo zapisane wyłącznie na poziomie zamówienia i usuwane po utworzeniu zapisu. Wniosek ratalny nie ma zamówienia: dane uczestnika i płatnika trafiają do chronionych rekordów planu, są kopiowane do dokumentu handlowego po pierwszej wpłacie, a po wygaśnięciu lub anulowaniu podlegają oddzielnej retencji i usunięciu, jeśli nie istnieje dalsza podstawa przetwarzania. Finanse widzą je przez kontrolowane uprawnienie.

Jeżeli utworzenie zapisu nie powiedzie się, staging pozostaje do kontrolowanego ponowienia i jest objęty raportem prywatności.

## 6. Dostępność i własność miejsca

Produkt WooCommerce jest sprzedażowym źródłem prawdy. Każde zajęte miejsce ma jednego właściciela mechanizmu stanu:

- `wc_order` — miejsce z zakupu; redukcję i przywrócenie wykonuje warstwa WooCommerce;
- `domain` — zapis ręczny, docelowy zapis transferowy albo rezerwacja ratalna; redukcję i przywrócenie wykonuje serwis domenowy.

Ta sama operacja nie może być wykonana przez obie warstwy. Każde miejsce ma znaczniki zajęcia i zwolnienia, a każda własna operacja ma klucz idempotencji.

Tymczasowa blokada checkoutu pozostaje mechanizmem WooCommerce i nie jest ponownie odejmowana od produktu. Dokładna dostępność jest sprawdzana podczas dodawania do koszyka i checkoutu; katalog pokazuje wartość orientacyjną.

## 7. Płatności i stany zapisu

Domyślną metodą jest pełna płatność z natychmiastowym potwierdzeniem albo jednoznacznym wynikiem asynchronicznym w krótkim czasie. Wyjątkiem jest jawnie włączony plan ratalny. Wniosek ratalny nie tworzy zamówienia WooCommerce i nie korzysta z jego held stock ani `on-hold`; jego rezerwacja jest własnością `domain` i ma własny, zapisany termin wygaśnięcia.

Stany zapisu:

- `pending_payment` — właściwe zamówienie istnieje, płatność nie jest potwierdzona;
- `installment_requested` — utworzono plan ratalny i czasową rezerwację do terminu pierwszej wpłaty;
- `payment_review` — płatność wymaga sprawdzenia operatora lub administratora i zawsze ma `review_due_at`;
- `confirmed` — płatność i zajęcie miejsca są potwierdzone;
- `expired` — płatność online albo rezerwacja ratalna wygasła bez skutecznego potwierdzenia;
- `cancelled` — udział zakończono bez transferu;
- `transferred` — udział przeniesiono na nowy zapis.

Plan ratalny ma stany `reserved`, `active`, `paid`, `overdue`, `cancelled`. Poszczególne raty mają stany `scheduled`, `partially_paid`, `paid`, `overdue`, `cancelled`. Zapis jest potwierdzony po pierwszej ręcznie zweryfikowanej wpłacie; całkowite rozliczenie następuje po oznaczeniu wszystkich rat jako `paid`.

Potwierdzenie pierwszej wpłaty i automatyczne wygaśnięcie rezerwacji używają tej samej blokady terminu i przejścia warunkowego wyłącznie z `installment_requested`. Wpłata zaksięgowana po wygaśnięciu tworzy `late_payment`. W okresie retencji może powstać nowy zapis i plan, jeżeli miejsce jest dostępne i termin się nie rozpoczął; w przeciwnym razie powstaje zadanie zwrotu dla Finansów. Starego zapisu `expired` nie otwiera się ponownie.

Stan `payment_review` nie może pozostawać bez terminu. Dla niepotwierdzonego wniosku ratalnego lub płatności online brak decyzji po `review_due_at` zwalnia miejsce zgodnie z jego właścicielem i tworzy zadanie `refund_request` dla Finansów. Dla potwierdzonego uczestnika po chargebacku lub sporze miejsce nie jest automatycznie zwalniane; sprawa jest eskalowana administratorowi. Każde przedłużenie wymaga uzasadnienia.

Ukończenie szkolenia jest osobnym wynikiem wyliczanym z obecności, a nie stanem zapisu.

Płatność nieudana nie powoduje automatycznego `expired`; można ją ponowić, dopóki zamówienie nie zostało anulowane. Płatność przyjęta bez możliwego potwierdzenia miejsca tworzy sprawę `oversold_on_payment`, a domyślnym rozstrzygnięciem jest zwrot, chyba że administrator uzgodni inne rozwiązanie.

## 8. Sprawy wyjątkowe i zwroty

System prowadzi widoczną kolejkę spraw:

- `late_payment`;
- `oversold_on_payment`;
- `refund_request`;
- `transfer_price_diff`;
- `inventory_mismatch`;
- `certificate_exception`;
- `installment_overdue`;
- `installment_mismatch`.

Sprawa ma status, zgłaszającego, przypisaną rolę, terminy i rozstrzygnięcie. Sam wpis w dzienniku technicznym nie zastępuje kolejki pracy.

Koordynator może utworzyć wniosek o zwrot. Finanse lub administrator zatwierdzają i wykonują refund. Przy przelewie ręcznym system nie wysyła pieniędzy samodzielnie: tworzy `refund_request` z terminem wykonania. Przywrócenie miejsca następuje dokładnie raz i zgodnie z właścicielem miejsca.

Dla kursu pełny zwrot natychmiast odwołuje dostęp. Zwrot częściowy pozostawia dostęp i tworzy sprawę do decyzji. Chargeback zawiesza dostęp do rozstrzygnięcia. Kontroler materiałów sprawdza status i datę wygaśnięcia przy każdym żądaniu, niezależnie od zadań harmonogramu.

Dla rat zwrot dotyczy faktycznie zaksięgowanej kwoty i jest rejestrowany w planie. Plan przechodzi do `cancelled`, pozostałe raty przestają być wymagalne, a miejsce jest zwalniane dokładnie raz, jeżeli udział zostaje anulowany. Sposób wyliczenia zwrotu częściowego oraz dokumenty księgowe zatwierdzają prawnik i księgowy.

## 9. Konto i weryfikacja e-maila

Zakup jako gość jest pełnoprawny. Konto powstaje dopiero po działaniu uczestnika.

System zapisuje zarówno zweryfikowany adres, jak i czas weryfikacji. Dostęp wymaga zgodności bieżącego e-maila konta, zweryfikowanego adresu i e-maila uczestnika. Normalizacja oznacza przycięcie białych znaków i zamianę liter na małe; system nie składa aliasów ani nie usuwa znaków z lokalnej części adresu.

Zmiana e-maila konta zawiesza dostęp do czasu ponownej weryfikacji. Powiązanie `user_id` może pozostać dla audytu, ale samo nie uprawnia do danych. Token aktywacyjny wiąże tylko zapis, dla którego został wydany; masowe przypisywanie historycznych zapisów pozostaje poza MVP.

Zmiana uczestnika odwołuje tokeny i wymaga nowej weryfikacji.

## 10. Bezpieczne linki

Link aktywacyjny nie zużywa tokenu przy samym żądaniu GET. Użytkownik widzi stronę potwierdzenia, a token jest zużywany dopiero przez świadome żądanie POST. Chroni to przed skanerami poczty.

Strony tokenów wysyłają co najmniej `Referrer-Policy: no-referrer` i `Cache-Control: no-store`. Serwer nie zapisuje jawnych tokenów w logach aplikacyjnych. Formularz „Wyślij link ponownie” zwraca neutralny komunikat, działa asynchronicznie i ma limity dla IP oraz znormalizowanego e-maila. Logowanie, reset hasła i odzyskiwanie dostępu również nie mogą ujawniać, czy adres istnieje.

## 11. Panel uczestnika

Panel nie jest wymagany do zakupu. Po weryfikacji pokazuje:

- aktywne i historyczne zapisy;
- harmonogram i lokalizację;
- prosty status organizacyjny udziału;
- materiały;
- certyfikaty;
- dostęp do zakupionych kursów;
- harmonogram i czytelne stany rat, jeśli zapis korzysta z planu ratalnego;
- możliwość ponowienia linku dostępu;
- podstawowe dane konta.

Surowy status bramki płatniczej nie jest eksponowany. Przy planie ratalnym panel pokazuje jednak kwoty, terminy i stany rat potrzebne uczestnikowi.

## 12. Materiały

Materiały są opcjonalne i przechowywane poza publicznym dostępem. Materiały szkolenia terminowego mogą używać zweryfikowanego konta albo odwoływalnego tokenu. Płatna treść kursu wymaga zweryfikowanego konta; token kursowy może być wyłącznie krótkotrwały, związany z sesją i nie może wygasać później niż samo uprawnienie.

W kursie do samodzielnej pracy materiały są zasadniczą treścią produktu i są uporządkowane w moduły lub lekcje. MVP udostępnia treść i pliki, ale nie zapisuje postępu, wyników testów ani czasu oglądania.

Ponowny zakup aktywnego dostępu do tego samego kursu jest blokowany z komunikatem prowadzącym do odzyskania dostępu. Po wygaśnięciu lub odwołaniu nowy zakup tworzy nowy zapis i nowe uprawnienie; nie modyfikuje historii poprzedniego.

## 13. Obecność i ukończenie

Obecność jest oznaczana per sesja jako `present`, `absent` albo `excused`.

Reguły:

- `all_required` — wszystkie wymagane sesje muszą być zaliczone;
- `percentage` — wymagany jest określony procent i minimalna liczba faktycznych obecności.

Dla `all_required` obecność usprawiedliwiona domyślnie liczy się jak nieobecność. Organizator może jawnie dopuścić liczenie jej jako obecności. Dla `percentage` polityka może dodatkowo wyłączyć usprawiedliwioną sesję z mianownika. Mianownik równy zero nigdy nie oznacza automatycznego ukończenia i wymaga decyzji ręcznej.

Odwołane sesje nie wchodzą do obliczeń. Sesji z obecnością nie usuwa się. Certyfikat rozróżnia godziny zaplanowane od godzin faktycznej obecności.

## 14. Certyfikaty

Na jeden zapis może istnieć tylko jeden aktywny certyfikat. Wystawienie wymaga spełnienia reguły ukończenia albo zatwierdzonej sprawy wyjątkowej.

Przy planie ratalnym certyfikat można wystawić dopiero po statusie `paid` albo zaakceptowanym wyjątku. Zaległość nie odcina automatycznie materiałów organizacyjnych, dopóki plan lub zapis nie zostanie anulowany.

Korekta tworzy nowy rekord, nową wersję i nowy unikalny numer; poprzedni certyfikat otrzymuje status `superseded`. Unieważnienie nadaje status `revoked`. Numeracja jest transakcyjna i nie korzysta z `MAX + 1`.

Anulowanie zapisu nie unieważnia wcześniej wystawionego certyfikatu bez osobnej decyzji.

## 15. Nazwy dokumentowe

Termin ma osobne pola:

- `invoice_label` — nazwa produktu i nowych pozycji zamówienia, zatwierdzona księgowo;
- `certificate_label` — opcjonalny tytuł certyfikatu; domyślnie tytuł szkolenia.

Zmiana pól nie przepisuje dokumentów historycznych.

## 16. Transfer

W MVP transfer wykonuje administrator lub koordynator z odpowiednim uprawnieniem i tylko między terminami o tej samej cenie oraz walucie.

Proces:

1. blokuje operacje równoległe dla obu terminów;
2. sprawdza dostępność celu;
3. tworzy zapis docelowy z właścicielem miejsca `domain`;
4. zajmuje miejsce docelowe;
5. zwalnia miejsce źródłowe zgodnie z jego właścicielem;
6. oznacza źródło jako `transferred`;
7. zachowuje pierwotne zamówienie i korzeń płatności;
8. zapisuje zdarzenie.

Różnica ceny blokuje transfer i tworzy sprawę `transfer_price_diff`. Awaria po zajęciu celu, lecz przed zwolnieniem źródła, trafia do uzgodnienia; system preferuje czasowe zajęcie dwóch miejsc zamiast pozostawienia uczestnika bez miejsca.

## 17. Terminy przełożone, odwołane i archiwalne

Publikacja wynika z `post_status` WordPressa. Status domenowy to `normal`, `postponed` albo `cancelled`.

- `postponed` zamyka sprzedaż i może czasowo nie mieć aktywnej sesji;
- `cancelled` zamyka sprzedaż i uruchamia proces obsługi uczestników;
- termin, produkt, sesja lub prowadzący powiązany z historią nie jest trwale usuwany — zostaje zarchiwizowany lub dezaktywowany.

Trwałe usunięcie jest możliwe tylko dla obiektu nieużytego i bez relacji historycznych.

## 18. Powiadomienia

MVP obejmuje:

- przyjęcie zamówienia;
- potwierdzenie płatności i zapisu;
- nieudaną płatność z możliwością ponowienia;
- zaproszenie do aktywacji konta;
- ponowne wysłanie linku;
- przypomnienie przed pierwszą sesją szkolenia jednorazowego lub dwudniowego;
- przypomnienie przed każdą kolejną sesją szkolenia kilkumiesięcznego;
- zmianę, przełożenie lub odwołanie terminu;
- udostępnienie materiałów;
- wystawienie, korektę albo unieważnienie certyfikatu;
- decyzję w sprawie zwrotu lub wyjątku;
- instrukcję i harmonogram rat po złożeniu wniosku;
- potwierdzenie ręcznie zaksięgowanej raty;
- przypomnienie o zbliżającym się terminie płatności raty oraz informację o zaległości;
- informację o wygaśnięciu rezerwacji, okresie retencji danych i zasadzie zwrotu spóźnionej wpłaty.

Marketing jest osobny, dobrowolny i domyślnie niezaznaczony.

## 19. Prywatność i bezpieczeństwo

- Konto nie powstaje automatycznie po zakupie.
- Dane uczestnika i płatnika są rozdzielone uprawnieniami.
- Staging jest usuwany zaraz po utworzeniu zapisu.
- Tokeny są haszowane, celowe, wygasające i odwoływalne.
- Dostęp zależy od zweryfikowanego adresu, nie tylko `user_id`.
- Własne tabele uczestniczą w eksporcie, anonimizacji i retencji WordPressa.
- Logi nie zawierają pełnych formularzy ani tokenów.
- Okresy retencji zatwierdza administrator danych przed produkcją.
- Dane wygasłego wniosku ratalnego mają osobny okres retencji, domyślnie 14 dni po `grace_expires_at`; po nim dane osobowe są usuwane, jeżeli nie istnieje obowiązek finansowy lub inna podstawa.

## 20. Podział techniczny

Motyw blokowy odpowiada za prezentację, szablony, style i wzorce. Wtyczka domenowa odpowiada za dane, checkout, dostępność, zapisy, sprawy, tokeny, obecność, certyfikaty, prywatność i integrację WooCommerce.

Projekt deklaruje zgodność z HPOS oraz blokowym koszykiem i checkoutem. Szczegóły hooków i cyklu stanu muszą zostać potwierdzone w prototypie na zamrożonych wersjach WordPressa i WooCommerce.

## 21. Kryteria prototypu checkoutu

Prototyp musi potwierdzić:

- checkout blokowy gościa i użytkownika zalogowanego;
- brak zapisu dla `checkout-draft`;
- utworzenie jednego zapisu po właściwym checkoutcie;
- warunkowe pola w świeżej sesji;
- serwerowe kopiowanie danych płatnika;
- walidację e-maila i NIP;
- natychmiastowe usunięcie stagingu po zapisie;
- zgodność z HPOS;
- faktyczny czas held stock i interwał anulowania nieopłaconych zamówień;
- ustawienie zarządzania stanem i czasu rezerwacji podczas aktywacji;
- powtórzony webhook i zdarzenia w odwrotnej kolejności;
- ponowienie nieudanej płatności;
- płatność po zwolnieniu blokady;
- wykrycie `oversold_on_payment`;
- przywrócenie miejsca po anulowaniu i zwrocie bez podwójnego zwiększenia;
- ponowną płatność po wcześniejszym przywróceniu stanu;
- ukrycie produktu w Store API;
- zachowanie Action Schedulera po błędzie;
- limity przy zaufanym proxy lub CDN;
- ochronę tokenu przed skanerem poczty;
- jednolite komunikaty zapobiegające enumeracji;
- zakup kursu bez terminu i nadanie dostępu dopiero po pełnej płatności;
- wygaśnięcie lub odwołanie dostępu do kursu zgodnie z konfiguracją i wynikiem zwrotu;
- utworzenie planu ratalnego, czasową rezerwację miejsca i jej wygaśnięcie;
- ręczne, audytowalne potwierdzenie raty oraz brak podwójnego zaksięgowania;
- utworzenie sprawy dla zaległej albo niezgodnej wpłaty;
- równoległe potwierdzenie pierwszej wpłaty i wygaszenie rezerwacji;
- brak mutacji stanu produktu przez dokument WooCommerce planu ratalnego przy utworzeniu, zmianie statusu, anulowaniu i refundzie;
- częściową wpłatę, nadpłatę, jedną wpłatę na kilka rat oraz próbę ponownego użycia tej samej referencji;
- dwie wymagane zgody kursu, ich wersjonowanie i potwierdzenie na trwałym nośniku;
- kontrolę dostępu do kursu po pełnym zwrocie, częściowym zwrocie, chargebacku i wygaśnięciu;
- blokadę ponownego zakupu kursu przy aktywnym dostępie;
- brak jakiegokolwiek zamówienia WooCommerce po złożeniu wniosku ratalnego oraz dokładnie jedno zajęte miejsce;
- automatyczne zwolnienie miejsca po `review_due_at`;
- odwrócenie pierwszej wpłaty i przejście do kontroli;
- równoległe płatności za ten sam kurs i domyślny zwrot drugiej;
- sesyjny token kursu oraz odrzucenie przekazanego lub wygasłego linku;

## 22. Kryteria akceptacji punktu 1

Punkt 1 jest gotowy do implementacji, jeżeli:

- zakup działa bez konta i dotyczy jednego uczestnika;
- role i dostęp do danych są jednoznaczne;
- każde miejsce ma jednego właściciela mechanizmu stanu;
- pełna płatność online jest domyślna, a raty działają wyłącznie dla jawnie uprawnionych długich programów;
- cztery warianty oferty mają jednoznaczne reguły sesji, dostępu i sprzedaży;
- wyjątki mają kolejkę, właściciela i rozstrzygnięcie;
- staging jest krótkotrwały;
- konto korzysta ze zweryfikowanej wartości e-maila;
- transfer o różnej cenie jest zablokowany;
- reguły ukończenia nie pozwalają na przypadkowe zaliczenie;
- certyfikat ma jednoznaczne wersjonowanie i numerację;
- archiwizacja chroni historię;
- testy krytycznych stanów WooCommerce zakończyły się pozytywnie.

## 23. Decyzje przed produkcją

Konfiguracja startowa do zatwierdzenia:

| Parametr | Domyślna wartość |
|---|---|
| rezerwacja ratalna | 5 dni roboczych |
| okres ochronny | 2 dni robocze |
| `review_due_at` | 5 dni roboczych |
| alert przed `review_due_at` | 2 dni robocze |
| retencja wygasłego wniosku | 14 dni po `grace_expires_at` |

Prawnik lub administrator danych może zmienić te wartości przed produkcją.

- operator płatności i konkretne metody;
- integracja fakturowa i `invoice_label`;
- regulamin, polityka prywatności i retencja;
- polityka zwrotów i transferów;
- minimalne wersje środowiska po prototypie;
- wzór certyfikatu i `certificate_label`;
- domyślny czas rezerwacji, okres ochronny i limit puli miejsc dla wniosków ratalnych;
- domyślny czas dostępu do kursu, sposób komunikowania daty końcowej i zasady odwołania po zwrocie;
- zasady księgowe i treść umowy/harmonogramu dla rat;
- zatwierdzone przez prawnika brzmienie oświadczeń dotyczących natychmiastowego dostępu do kursu;
- moment i sposób wystawiania faktur lub faktur zaliczkowych przy ratach oraz zasady VAT;
- wymaganie telefonu;
- konfiguracja zaufanych proxy, logów i monitoringu;
- procedura operacyjna spraw wyjątkowych.
