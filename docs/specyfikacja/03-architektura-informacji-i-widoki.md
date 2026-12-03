# Punkt 3. Architektura informacji, widoki i nawigacja — wersja 1.4

**Status:** przyjęta baza do projektowania makiet i warstwy wizualnej  
**Data utworzenia:** 23 listopada 2026 r.  
**Ostatnia aktualizacja:** 28 listopada 2026 r.  
**Dokumenty nadrzędne:** [Zakres MVP v2.6](01-zakres-mvp-i-sciezki-uzytkownika.md) i [Model danych v2.6](02-model-danych-i-relacji.md)

## 1. Cel

Architektura prowadzi użytkownika od rozpoznania potrzeby przez wybór szkolenia i terminu do zakupu, udziału oraz odbioru certyfikatu. Rozdziela treści stałe od danych konkretnego terminu i wyznacza granicę między motywem blokowym, dynamicznymi blokami wtyczki oraz widokami WooCommerce.

Najważniejsza zasada:

- **szkolenie terminowe** ma stałą stronę programu, a jego konkretny termin jest stroną sprzedażową z datą, lokalizacją, ceną i dostępnością;
- **kurs do samodzielnej pracy** nie ma terminu — jego stała strona jest jednocześnie stroną sprzedażową i opisuje materiały oraz czas dostępu.

## 2. Główne grupy użytkowników

### 2.1. Osoba szukająca szkolenia

Potrzebuje szybko ocenić temat, prowadzących, format, datę, miejsce, cenę i dostępność. Może rozpocząć od katalogu, kalendarza, wyszukiwarki albo zewnętrznego linku.

### 2.2. Kupujący

Potrzebuje jednoznacznej informacji, co kupuje, dla kogo, za ile i na jakich zasadach. Może być uczestnikiem albo innym płatnikiem.

### 2.3. Uczestnik po zakupie

Potrzebuje harmonogramu, lokalizacji, materiałów, certyfikatu i informacji o zmianach. Konto jest opcjonalne podczas zakupu, ale wygodne w późniejszej obsłudze.

### 2.4. Koordynator i administrator

Potrzebują prostych widoków operacyjnych do terminów, zapisów, obecności, spraw wyjątkowych i certyfikatów. Te ekrany są częścią wtyczki, nie publicznego motywu.

## 3. Mapa portalu

```text
Strona główna
├── Szkolenia
│   ├── Katalog szkoleń
│   ├── Wyniki filtrowania i wyszukiwania
│   └── Strona szkolenia
│       ├── Szkolenie terminowe → dostępne terminy → strona terminu
│       │   ├── Zapłać teraz → checkout WooCommerce
│       │   └── Wybierz raty → osobny formularz wtyczki
│       └── Kurs do samodzielnej pracy → zakup kursu → checkout
├── Terminy
│   ├── Lista terminów
│   └── Kalendarz
├── Prowadzący
│   ├── Lista prowadzących
│   └── Profil prowadzącego
├── O nas
├── FAQ
├── Kontakt
├── Dokumenty prawne
└── Konto uczestnika
    ├── Moje szkolenia
    ├── Szczegóły zapisu
    ├── Materiały
    ├── Moje kursy
    ├── Moje raty
    ├── Certyfikaty
    └── Dane i bezpieczeństwo
```

WooCommerce obsługuje dodatkowo techniczne widoki płatności, potwierdzenia, ponowienia płatności i zwrotnego wejścia z bramki. Nie są one eksponowane jako główne pozycje nawigacji.

## 4. Adresy i odpowiedzialność stron

| Widok | Zatwierdzony adres | Główne zadanie |
|---|---|---|
| Strona główna | `/` | wejście do oferty i najbliższych terminów |
| Katalog szkoleń | `/szkolenia/` | wybór tematu i szkolenia |
| Szkolenie lub kurs | `/szkolenia/{slug}/` | wybór terminu albo zakup dostępu do kursu |
| Lista terminów | `/terminy/` | chronologiczne porównanie wydarzeń |
| Kalendarz | `/terminy/kalendarz/` | wybór terminu według daty |
| Termin | `/terminy/{szkolenie}-{miejsce-lub-online}-{data}/` | decyzja zakupowa i zakup konkretnego miejsca |
| Wniosek ratalny | `/raty/{identyfikator-terminu}/` | osobny formularz wtyczki, bez checkoutu WooCommerce |
| Wynik wniosku ratalnego | `/raty/{identyfikator-terminu}/potwierdzenie/` | rezerwacja, harmonogram i dalsze kroki bez statusów WooCommerce |
| Prowadzący | `/prowadzacy/` | przegląd ekspertów |
| Profil prowadzącego | `/prowadzacy/{slug}/` | wiarygodność i powiązane szkolenia |
| FAQ | `/faq/` | odpowiedzi przed zakupem |
| Kontakt | `/kontakt/` | kontakt organizacyjny |
| Checkout | `/zamowienie/` | dane uczestnika, płatnika i płatność |
| Potwierdzenie | `/zamowienie/potwierdzenie/` | wynik zakupu i dalsze kroki |
| Konto | `/konto/` | wejście do panelu uczestnika |
| Aktywacja | `/aktywuj-dostep/` | świadome potwierdzenie tokenu |

Przykład:

```text
/szkolenia/praca-z-trauma/
/terminy/praca-z-trauma-warszawa-2027-03-14/
/terminy/praca-z-trauma-online-2027-05-10/
```

Strona szkolenia jest trwałą stroną oferty. Dla modelu terminowego każdy termin ma osobny adres, ale nie jest ręcznie kopiowaną podstroną: powstaje z rekordu `psz_event` i wspólnego szablonu `single-psz_event.html`. Kurs do samodzielnej pracy nie tworzy fikcyjnego terminu; sprzedaż odbywa się bezpośrednio na `/szkolenia/{slug}/`.

Terminy nie są zagnieżdżane w adresie szkolenia. Dzięki temu zmiana sluga szkolenia nie musi zmieniać historycznych adresów wszystkich terminów. Zmiana opublikowanego sluga wymaga przekierowania 301. Końcowe slugi należy sprawdzić pod kątem kolizji z konfiguracją WooCommerce i istniejącymi treściami przed implementacją.

## 5. Nawigacja globalna

### 5.1. Nagłówek

Podstawowe pozycje:

- Szkolenia;
- Terminy;
- Prowadzący;
- O nas;
- FAQ;
- Kontakt.

Elementy użytkowe:

- wyszukiwarka;
- przycisk „Znajdź szkolenie” prowadzący do katalogu;
- „Moje konto” albo ikona konta;
- na telefonie jeden przycisk menu oraz widoczne wejście do konta.

Koszyk nie jest głównym elementem nawigacji, ponieważ MVP obsługuje jeden termin i jedno miejsce. Jeżeli użytkownik trafia do koszyka technicznego, system kieruje go do checkoutu albo pokazuje jednoznaczną zawartość jednej pozycji.

### 5.2. Stopka

Stopka zawiera:

- skróty do katalogu, terminów i prowadzących;
- dane organizatora i kontakt;
- regulamin, politykę prywatności i informacje o dostępności;
- ustawienia prywatności, jeśli są wymagane;
- opcjonalny newsletter jako osobny, dobrowolny proces;
- informacje formalne i płatnicze.

### 5.3. Nawigacja kontekstowa

- breadcrumbs na szkoleniu, terminie i profilu prowadzącego;
- link powrotny z terminu do szkolenia;
- linki z prowadzącego do jego szkoleń i terminów;
- w panelu uczestnika osobne menu sekcji konta;
- po checkoutcie brak rozpraszających wyjść poza działania potrzebne do dokończenia płatności.

## 6. Strona główna

Kolejność sekcji:

1. jasna propozycja wartości, wyszukiwarka lub szybkie filtry;
2. najbliższe terminy jako główna zawartość strony;
3. wyróżnione obszary tematyczne;
4. wejście do pełnego katalogu;
5. wybrane szkolenia;
6. prowadzący;
7. prosty opis procesu: wybierz, kup, uczestnicz, odbierz certyfikat;
8. sekcja zaufania i odpowiedzi na najważniejsze obawy;
9. końcowe wezwanie do przejrzenia oferty.

Strona główna nie powinna udawać pełnego katalogu. Ma kierować do właściwej ścieżki.

## 7. Katalog szkoleń

### 7.1. Zawartość

- tytuł i krótkie wyjaśnienie katalogu;
- wyszukiwarka;
- filtry;
- aktywne filtry z możliwością pojedynczego usunięcia;
- liczba wyników;
- lista kart szkoleniowych;
- sortowanie;
- paginacja lub kontrolowane „Pokaż więcej”;
- stan pusty.

### 7.2. Filtry MVP

- obszar tematyczny;
- format: stacjonarne, online, hybrydowe;
- model realizacji: jednorazowe, dwudniowe, kilkumiesięczne, kurs do samodzielnej pracy; nazwa nie zastępuje dokładnego harmonogramu sesji;
- miasto dla wydarzeń stacjonarnych;
- grupa docelowa;
- poziom;
- dostępność najbliższego terminu;
- przedział dat najbliższych terminów.

Cena może być sortowaniem lub filtrem dopiero po potwierdzeniu, że nie komplikuje komunikacji szkoleń mających terminy w różnych cenach.

### 7.3. Karta szkolenia

Pokazuje:

- nazwę;
- temat lub kategorię;
- krótkie streszczenie;
- formaty;
- prowadzących;
- najbliższy termin albo komunikat „Brak zaplanowanych terminów”;
- cenę „od”, tylko jeśli dostępne terminy mają różne ceny;
- przycisk „Zobacz szkolenie”.

Karta szkolenia nie pokazuje pozornie dokładnej liczby miejsc, jeśli odnosiłaby się do wielu terminów.

Dla kursu karta zamiast terminu pokazuje „Dostęp po zakupie” oraz czas dostępu, np. „6 miesięcy” lub „bezterminowo”. Cena jest ceną kursu, a przycisk może brzmieć „Zobacz kurs”. Kurs nie pojawia się w kalendarzu ani nie pokazuje dostępności miejsc.

## 8. Lista terminów i kalendarz

Lista terminów i kalendarz mają osobne adresy. Lista pod `/terminy/` jest domyślnym widokiem użytecznym na wszystkich urządzeniach, a kalendarz pod `/terminy/kalendarz/` jest alternatywną prezentacją tych samych danych, nie osobnym źródłem.

### 8.1. Karta terminu

- nazwa szkolenia;
- data pierwszej i ostatniej sesji;
- informacja „wiele sesji”, jeżeli dotyczy;
- format i miasto;
- prowadzący;
- cena;
- prosty stan: dostępne, ostatnie miejsca, brak miejsc, sprzedaż zakończona;
- przycisk „Zobacz termin”.

Dokładna liczba miejsc nie jest pokazywana publicznie. Interfejs używa komunikatów „dostępne”, „ostatnie miejsca”, „brak miejsc” i „sprzedaż zakończona”. Próg „ostatnich miejsc” jest konfigurowalny i zostanie ustalony przed implementacją.

### 8.2. Kalendarz

- widok miesiąca na szerokim ekranie;
- lista chronologiczna na telefonie;
- przejście do szczegółów terminu;
- filtry zgodne z listą;
- dostępna alternatywa tekstowa dla siatki kalendarza.

## 9. Strona szkolenia

Strona szkolenia odpowiada na pytanie „czy ta oferta jest dla mnie?”. Wariant terminowy zawiera:

1. tytuł, streszczenie i główną korzyść;
2. grupę docelową i wymagania;
3. cele;
4. program;
5. format i sposób pracy;
6. prowadzących;
7. informacje o materiałach i certyfikacie;
8. listę dostępnych terminów;
9. FAQ właściwe dla szkolenia;
10. końcowe wezwanie do wyboru terminu.

Jeżeli nie ma aktywnych terminów, użytkownik widzi komunikat, możliwość powrotu do katalogu oraz odsyłacz do zwykłego formularza kontaktowego. Osobny formularz zainteresowania przyszłym terminem, automatyczna lista zainteresowanych i lista rezerwowa nie należą do MVP.

Wariant `self_paced` zamiast listy terminów pokazuje zakres modułów i materiałów, cenę, czas dostępu liczony od potwierdzenia płatności oraz przycisk „Kup dostęp”. Dostęp może trwać określoną liczbę dni, miesięcy lub lat albo być bezterminowy. Strona jasno informuje, że MVP nie śledzi postępu i nie wystawia certyfikatu kursu.

Jeżeli uczestnik ma już aktywny dostęp, strona nie proponuje drugiego zakupu. Pokazuje „Masz dostęp” oraz przejście do aktywacji albo zweryfikowanego konta. Po wygaśnięciu lub odwołaniu dostępny jest nowy zakup z jasną informacją, że rozpoczyna nowy okres. Równoległa druga płatność jest obsługiwana jako sprawa z domyślnym zwrotem, a nie jako drugie uprawnienie.

## 10. Strona terminu

Strona terminu odpowiada na pytanie „czy kupuję właśnie ten termin?”.

### 10.1. Sekcja decyzyjna

- nazwa szkolenia;
- pełne daty i godziny;
- strefa czasowa dla wydarzenia online;
- format i lokalizacja;
- prowadzący;
- cena;
- stan sprzedaży;
- przycisk „Kup miejsce” prowadzący do checkoutu WooCommerce i opcjonalna krótka notka pod nim;
- dla uprawnionego długiego programu równorzędny przycisk „Płatność w ratach” prowadzący do osobnego formularza.

Na szerokim ekranie podsumowanie zakupu może pozostawać widoczne podczas przewijania. Na telefonie przycisk może być przyklejony do dolnej krawędzi, jeżeli nie zasłania treści i spełnia wymagania dostępności.

### 10.2. Pozostała zawartość

- „O szkoleniu”, cele i program (z godzinami lub etykietami dni);
- „Sprawdź przed szkoleniem” (wymagania techniczne i organizacyjne);
- wszystkie sesje w kolejności;
- dokładny adres i wskazówki albo dane połączenia online dostępne po zakupie;
- prowadzący;
- program lub skrót z linkiem do szkolenia;
- karty praktyczne: dla kogo, wymagania wstępne, materiały, metoda pracy, certyfikat, nagranie;
- krótki opis prowadzących;
- zasady anulowania i transferu;
- dane organizacyjne;
- FAQ;
- powrót do strony szkolenia.

### 10.3. Stany terminu

- sprzedaż jeszcze się nie rozpoczęła;
- dostępne miejsca;
- ostatnie miejsca;
- chwilowa rezerwacja ostatnich miejsc przez innych kupujących;
- brak miejsc;
- sprzedaż zakończona;
- termin przełożony;
- termin odwołany;
- termin archiwalny.

Każdy stan ma komunikat i właściwe działanie. Niedostępny termin nie pokazuje aktywnego przycisku zakupu.

## 11. Profil prowadzącego

Profil zawiera:

- zdjęcie;
- imię i nazwisko;
- rolę lub specjalizację;
- krótkie wprowadzenie;
- pełną biografię;
- kwalifikacje przedstawione w sposób możliwy do zweryfikowania redakcyjnie;
- prowadzone szkolenia;
- najbliższe terminy;
- zewnętrzne linki zawodowe zatwierdzone redakcyjnie.

Profil nie zawiera danych prywatnych prowadzącego ani mechanizmu kontaktu bez zatwierdzonego celu.

## 12. Checkout

Checkout powinien być możliwie krótki i pozbawiony elementów katalogowych.

Telefon uczestnika jest polem opcjonalnym. Może stać się wymagany dopiero po wykazaniu konkretnej potrzeby operacyjnej i zatwierdzeniu jej pod kątem prawnym.

### 12.1. Układ

1. podsumowanie terminu albo kursu i czasu dostępu;
2. dane uczestnika;
3. opcja „Inne dane płatnika”;
4. warunkowe dane osoby albo firmy;
5. metoda płatności WooCommerce wyłącznie dla ścieżki „Zapłać teraz”;
6. wymagane akceptacje; przy kursie dwa osobne, domyślnie puste oświadczenia wymagane od każdego kupującego, również przy płatniku firmowym, do czasu odmiennej opinii prawnika;
7. podsumowanie ceny;
8. przycisk zapłaty.

Podsumowanie zawsze pokazuje nazwę, datę, format, lokalizację, cenę i liczbę miejsc równą 1.

Wybór „Zapłać teraz / Wybierz raty” znajduje się na stronie terminu albo w osobnym kroku przed checkoutem. „Zapłać teraz” otwiera checkout WooCommerce. „Wybierz raty” otwiera formularz wtyczki z własnym przyciskiem „Złóż wniosek o raty”; formularz nie jest częścią checkoutu, Store API ani listy metod płatności. Pokazuje pełną migawkę harmonogramu, termin ochronny, numer rachunku i informację, że zamówienie oraz potwierdzony udział powstaną dopiero po pierwszej zweryfikowanej wpłacie.

### 12.2. Walidacja

- komunikat znajduje się przy konkretnym polu i w podsumowaniu błędów;
- fokus przenosi się do pierwszego błędu;
- wartości użytkownika nie znikają po błędzie;
- brak miejsca jest komunikatem biznesowym, nie ogólnym błędem technicznym;
- błąd płatności pozwala bezpiecznie ponowić próbę.

### 12.3. Stany checkoutu

- ładowanie i ponowne sprawdzanie miejsca;
- poprawny formularz;
- błędy pól;
- miejsce właśnie wykupione;
- sesja checkoutu wygasła;
- operator płatności chwilowo niedostępny;
- przekierowanie i powrót z płatności;
- ochrona przed ponownym wysłaniem formularza;
- aktywny dostęp do kursu blokujący duplikat zakupu;
- brak wymaganej zgody kursowej z komunikatem przy konkretnym oświadczeniu;
- sprawa płatności oczekująca na decyzję z widocznym terminem rozstrzygnięcia;
- druga równoległa płatność za aktywny kurs z informacją o rozpoczęciu zwrotu.

### 12.4. Formularz wniosku ratalnego

Formularz ma własny nonce, klucz idempotencji wysłania, ochronę przed automatami oraz limity IP, e-maila i płatnika. Wszystkie sprawdzenia dostępności, limitu puli i duplikatu wykonuje serwer pod blokadą terminu.

Stany formularza:

- poprawny wniosek z migawką harmonogramu;
- brak miejsca w puli ratalnej;
- przyjmowanie wniosków jeszcze nieotwarte albo zamknięte;
- wykryty aktywny wniosek tej osoby;
- termin zbyt bliski, aby zmieścić rezerwację i okres ochronny;
- błąd pól, nonce albo zabezpieczenia przed automatami;
- ponowienie identycznego wysłania zwracające wcześniejszy wynik.

## 13. Potwierdzenie i wynik płatności

Widok wyniku rozróżnia:

- płatność potwierdzoną i zapis potwierdzony;
- płatność w weryfikacji;
- płatność nieudaną z możliwością ponowienia;
- płatność przyjętą, ale sprawę wymagającą kontaktu;
- anulowanie lub wygaśnięcie zamówienia.

Po sukcesie użytkownik otrzymuje:

- numer zamówienia;
- dane terminu;
- informację o wiadomości e-mail;
- wyjaśnienie, że konto jest opcjonalne;
- przycisk aktywacji lub wejścia do konta, jeśli jest dostępny;
- kontakt w razie problemu.

Komunikat nigdy nie potwierdza udziału wyłącznie dlatego, że użytkownik wrócił z bramki. Musi opierać się na stanie serwerowym.

Wynik wniosku ratalnego korzysta z osobnego adresu i szablonu. Nie udaje opłaconego zakupu: pokazuje czasową rezerwację miejsca, `grace_expires_at`, harmonogram, dane przelewu, 14-dniowe okno retencji danych oraz informację o ręcznej weryfikacji. Wpłata po wygaśnięciu może zakończyć się nowym zapisem albo zadaniem zwrotu; komunikat nie pokazuje wewnętrznych kodów. Dla kursu widok wyniku płatności pokazuje datę początku oraz „dostęp do końca dnia [data]” albo oznaczenie „bezterminowo”.

Potwierdzenie kursu zawiera wersję przyjętych oświadczeń i informację o wysłaniu potwierdzenia umowy na e-mail. Stan chargebacku lub pełnego zwrotu jasno komunikuje zawieszenie albo odwołanie dostępu bez ujawniania wewnętrznych kodów.

Zakup kursu jako gość kończy się wezwaniem do aktywacji zweryfikowanego konta. Płatnej treści nie otwiera stały link e-mailowy; krótkotrwały token może jedynie utworzyć sesję aktywacji i nigdy nie działa dłużej niż uprawnienie.

## 14. Aktywacja i odzyskiwanie dostępu

### 14.1. Aktywacja

- strona wyjaśniająca cel działania;
- jawny przycisk potwierdzający POST;
- brak zużycia tokenu przy samym otwarciu;
- sukces z przejściem do ustawienia hasła lub konta;
- komunikat tokenu nieważnego, wygasłego albo użytego;
- możliwość bezpiecznego ponownego wysłania.

### 14.2. Ponowne wysłanie

Formularz zawsze pokazuje neutralny rezultat. Ten sam wzorzec komunikacji stosuje logowanie i odzyskiwanie hasła, aby nie ujawniać istnienia konta.

## 15. Panel uczestnika

Panel działa w warstwie front-end i nie korzysta z wp-admin.

### 15.1. Pulpit

- najbliższe szkolenie;
- najbliższa sesja;
- ważne komunikaty;
- skróty do materiałów i certyfikatów;
- aktywne kursy z datą końca dostępu albo oznaczeniem „bezterminowo”;
- najbliższą ratę i stan planu, jeśli dotyczy;
- historia szkoleń.

### 15.2. Moje szkolenia

Lista kart podzielona na nadchodzące, trwające i zakończone. Stan finansowy jest tłumaczony na informację potrzebną uczestnikowi, bez eksponowania wewnętrznych statusów WooCommerce.

Sekcja „Moje raty” pokazuje zaakceptowaną migawkę harmonogramu, kwoty należne i zaksięgowane, terminy, saldo, zaległość i dane do przelewu. Korekty są widoczne jako historia, a nie znikająca zmiana statusu.

### 15.3. Szczegóły zapisu

- harmonogram;
- lokalizacja lub instrukcja online;
- prowadzący;
- materiały;
- certyfikat;
- kontakt i zasady zmian.

Obecność uczestnika nie jest pokazywana w panelu w MVP. Pozostaje widokiem operacyjnym dla uprawnionych pracowników.

### 15.4. Materiały

- lista plików z nazwą, opisem, rozmiarem i datą publikacji;
- stan przed publikacją;
- stan braku materiałów;
- komunikat nieważnego dostępu.
- moduły i lekcje kursu bez wskaźnika postępu.

### 15.5. Certyfikaty

- aktywny certyfikat;
- możliwość pobrania;
- informacja o korekcie albo unieważnieniu;
- brak publicznego indeksowania adresu pliku.

### 15.6. Dane i bezpieczeństwo

- bieżący e-mail;
- stan weryfikacji;
- zmiana hasła;
- ponowna weryfikacja po zmianie adresu;
- informacje o prywatności i kontakt w sprawie danych.

## 16. Widoki operacyjne w panelu administracyjnym

Wtyczka dostarcza minimalne widoki:

- lista terminów z liczbą miejsc i ostrzeżeniami integralności;
- lista kursów i aktywnych uprawnień z datami wygaśnięcia;
- lista planów ratalnych, rat oczekujących, zaległości i audyt ręcznych potwierdzeń;
- rejestr wpływów i alokacji z obsługą częściowej wpłaty, nadpłaty i korekty;
- szczegóły terminu z sesjami, produktem i zapisami;
- lista zapisów z filtrami;
- formularz zapisu ręcznego;
- kontrolowany transfer;
- lista obecności per sesja;
- kolejka `psz_cases` sortowana po `review_due_at`, z alertami i oznaczeniem spraw po terminie;
- wystawienie, korekta i unieważnienie certyfikatu;
- raport diagnostyczny;
- ustawienia płatności, tokenów, retencji i zadań.

Ekrany respektują macierz capabilities z punktu 2. Finanse widzą sprawy i dane płatnika, ale nie otrzymują pełnego dostępu redakcyjnego.

## 17. Wyszukiwanie

Wyszukiwanie publiczne obejmuje szkolenia i prowadzących. Terminy mogą pojawiać się jako odpowiedzi powiązane ze szkoleniem, ale nie powinny powodować wielu prawie identycznych wyników.

Wynik zawiera typ treści, tytuł, krótki opis i najważniejszy kontekst. Wyszukiwanie nie indeksuje kont, zapisów, materiałów chronionych, certyfikatów ani danych płatników.

## 18. Stany wspólne

Każdy dynamiczny widok projektuje się co najmniej dla:

- danych poprawnych;
- ładowania;
- pustej listy;
- braku wyników po filtrach;
- błędu możliwego do ponowienia;
- błędu trwałego;
- braku uprawnień;
- wygasłej sesji;
- treści zarchiwizowanej;
- działania zakończonego sukcesem.

Komunikaty powinny mówić, co się stało i co użytkownik może zrobić dalej. Nie pokazują identyfikatorów technicznych ani surowych statusów.

## 19. Dostępność

Minimum projektowe:

- zgodność z WCAG 2.2 na poziomie AA jako cel wdrożenia;
- pełna obsługa klawiaturą;
- widoczny fokus;
- właściwa hierarchia nagłówków;
- etykiety pól niezależne od placeholderów;
- komunikaty błędów powiązane z polami;
- kontrast tekstu i elementów interaktywnych;
- brak informacji przekazywanej wyłącznie kolorem;
- alternatywa listowa dla kalendarza;
- tekstowe etykiety dla ikon;
- respektowanie ograniczenia animacji;
- obszary dotykowe odpowiedniej wielkości;
- statusy dynamiczne ogłaszane technologiom asystującym.

Ostateczna zgodność wymaga audytu gotowego interfejsu, nie tylko projektu.

## 20. Zachowanie responsywne

Projekt rozpoczyna się od telefonu, ale nie sprowadza widoku desktopowego do rozciągniętej kolumny.

- filtry na telefonie otwierają kontrolowany panel i pokazują liczbę aktywnych warunków;
- karty nie ukrywają daty, ceny ani podstawowego działania;
- kalendarz miesięczny przechodzi w listę;
- tabele administracyjne mają alternatywny układ kart lub priorytety kolumn;
- checkout zachowuje podsumowanie zakupu bez utraty miejsca na formularz;
- panel uczestnika używa prostej nawigacji sekcyjnej;
- długie nazwy, większy tekst i tłumaczenia nie mogą rozbijać układu.

## 21. Podział Gutenberg, motyw i wtyczka

### 21.1. Szablony motywu blokowego

Planowane szablony:

- `front-page.html`;
- `archive-psz_training.html`;
- `single-psz_training.html`;
- `archive-psz_event.html`;
- `single-psz_event.html`;
- `archive-psz_trainer.html`;
- `single-psz_trainer.html`;
- `page.html`, `search.html`, `404.html`;
- nagłówek, stopka i wariant uproszczony dla checkoutu.

Nazwy techniczne należy potwierdzić po rejestracji typów treści i reguł routingu.

### 21.2. Wzorce blokowe

- hero strony głównej;
- sekcja najbliższych terminów;
- siatka obszarów tematycznych;
- sekcja prowadzących;
- program szkolenia;
- informacje organizacyjne;
- FAQ;
- sekcja zaufania;
- wezwanie do wyboru terminu;
- kontakt i dane organizatora.

Wzorce składają się głównie z bloków rdzenia i pozostają edytowalne.

### 21.3. Dynamiczne bloki wtyczki

- wyszukiwarka i filtry szkoleń;
- lista szkoleń;
- lista i kalendarz terminów;
- karta terminu;
- harmonogram sesji;
- cena i dostępność;
- przycisk zakupu;
- prowadzący powiązani;
- lokalizacja;
- komunikat statusu terminu;
- panel uczestnika;
- materiały i certyfikaty;
- aktywacja oraz resend.

Bloki krytyczne renderują dane po stronie serwera. Edytor pokazuje bezpieczny podgląd, ale nie pozwala redaktorowi zmienić ceny, stanu miejsc ani uprawnień przez treść bloku.

### 21.4. WooCommerce

WooCommerce odpowiada za checkout, płatność, wynik zamówienia i ewentualne ponowienie płatności. Warstwa wizualna dostosowuje je do systemu projektu, nie kopiuje logiki formularza do motywu.

## 22. Komponenty interfejsu

Minimalny katalog komponentów:

- przyciski i linki tekstowe;
- pola, checkboxy, radio, select i komunikaty walidacji;
- karta szkolenia, terminu i prowadzącego;
- etykieta statusu;
- cena;
- harmonogram;
- filtr i aktywny filtr;
- paginacja;
- breadcrumbs;
- komunikat systemowy;
- pusty stan;
- dialog potwierdzenia;
- panel podsumowania zakupu;
- lista plików;
- menu panelu uczestnika;
- loader i skeleton;
- tabela lub lista administracyjna.

Każdy komponent ma stany: domyślny, hover, focus, active, disabled, loading i error, jeśli mają zastosowanie.

## 23. Hierarchia treści i język

- Najważniejsza decyzja i działanie pojawiają się przed szczegółami.
- Daty zapisuje się pełnym, jednoznacznym formatem.
- Przy wydarzeniach online pokazuje się strefę czasową.
- „Szkolenie” oznacza ofertę, a „termin” konkretną edycję.
- „Zapis” oznacza udział konkretnej osoby.
- „Zamówienie” dotyczy płatnika i rozliczenia.
- Nie używa się wewnętrznych nazw statusów WooCommerce w komunikacji z użytkownikiem.
- Komunikaty nie obiecują potwierdzenia udziału przed serwerowym potwierdzeniem płatności i miejsca.

## 24. SEO i indeksowanie

- Strony szkoleń i prowadzących są indeksowane.
- Aktywne strony terminów mogą być indeksowane, jeżeli zawierają wystarczająco unikalne informacje.
- Terminy archiwalne pozostają publicznie dostępne informacyjnie, ale mają `noindex` i nie są prezentowane w aktywnych wynikach katalogu ani kalendarza.
- Filtry z wieloma parametrami nie tworzą niekontrolowanej liczby indeksowanych adresów.
- Checkout, konto, aktywacja, materiały i certyfikaty mają `noindex`.
- Dane strukturalne wydarzenia wynikają z terminu, a nie szkolenia ogólnego.

Szczegółowa polityka adresów kanonicznych i danych strukturalnych zostanie zatwierdzona przed wdrożeniem SEO.

## 25. Analityka bez naruszania prywatności

Zdarzenia analityczne mogą obejmować:

- użycie wyszukiwarki i filtrów;
- otwarcie szkolenia i terminu;
- rozpoczęcie checkoutu;
- błąd biznesowy checkoutu bez treści pól;
- potwierdzenie zakupu;
- aktywację konta;
- pobranie materiału lub certyfikatu jako zdarzenie zagregowane.

Nie wysyła się do narzędzi analitycznych nazwisk, e-maili, NIP, danych płatnika, tokenów ani opisów spraw. Ostateczny zakres zależy od podstawy prawnej i konfiguracji zgód.

## 26. Kolejność projektowania wizualnego

1. Strona terminu — najważniejsza decyzja zakupowa.
2. Checkout i wyniki płatności.
3. Katalog i filtry.
4. Strona szkolenia.
5. Lista terminów i kalendarz.
6. Strona główna.
7. Panel uczestnika.
8. Profil prowadzącego.
9. Aktywacja i odzyskiwanie dostępu.
10. Widoki operacyjne administratora.

Projekt rozpoczyna się od kluczowych przepływów i stanów, a nie od strony głównej.

## 27. Kryteria akceptacji punktu 3

Punkt jest gotowy, gdy:

- szkolenie terminowe, jego termin i kurs do samodzielnej pracy mają jednoznacznie różne zadania;
- każda główna ścieżka ma początek, koniec i obsługę błędu;
- zakup nie wymaga konta;
- katalog, lista i kalendarz korzystają z tych samych danych;
- checkout pokazuje jednego uczestnika i opcjonalnego innego płatnika;
- panel uczestnika działa poza wp-admin;
- uwzględniono wszystkie stany terminu i płatności;
- kurs komunikuje czas dostępu, a plan ratalny nie jest przedstawiany jako opłacony zakup;
- określono szablony, wzorce i bloki dynamiczne;
- architektura mobilna i dostępność są częścią wymagań;
- zakres pozostaje zgodny z MVP z punktu 1;
- nie przeniesiono reguł biznesowych do motywu ani treści Gutenberga.

## 28. Przyjęte decyzje przed makietami

1. Lista terminów i kalendarz mają osobne adresy.
2. Strona główna eksponuje najbliższe terminy; obszary tematyczne znajdują się niżej.
3. Publicznie pokazujemy wyłącznie komunikaty o dostępności. Próg „ostatnich miejsc” pozostaje do ustalenia przed implementacją.
4. Cena „od” pojawia się tylko wtedy, gdy dostępne terminy różnią się ceną.
5. Obecność uczestnika w panelu pozostaje poza MVP.
6. Profil prowadzącego może zawierać zewnętrzne linki zawodowe po zatwierdzeniu redakcyjnym.
7. Archiwalne terminy pozostają dostępne informacyjnie z `noindex`.
8. Telefon uczestnika jest opcjonalny, dopóki analiza prawna i operacyjna nie uzasadni jego wymagania.
9. Osobny formularz zainteresowania pozostaje poza MVP; użytkownik korzysta ze zwykłego formularza kontaktowego.
10. Strona szkolenia ma adres `/szkolenia/{slug}/`, a każdy termin osobny adres `/terminy/{szkolenie}-{miejsce-lub-online}-{data}/`. Strony terminów generuje wspólny szablon i nie powielają pełnej treści szkolenia.
11. Kurs do samodzielnej pracy korzysta z adresu `/szkolenia/{slug}/`, nie tworzy sztucznego terminu i może mieć dostęp czasowy albo bezterminowy.
12. Raty są dostępne tylko dla jawnie wskazanych szkoleń kilkumiesięcznych; osobny formularz poza checkoutem tworzy wniosek i czasową rezerwację, nie potwierdzony zakup.
13. Wniosek ratalny nie tworzy zamówienia WooCommerce; dokument handlowy powstaje po pierwszej zweryfikowanej wpłacie i nie zmienia stanu miejsc.
14. Kurs wymaga dwóch osobnych oświadczeń w checkoutcie, a certyfikaty kursów pozostają poza MVP.
15. Zakup kursu może być gościnny, lecz płatna treść wymaga zweryfikowanego konta; stały token e-mailowy nie daje dostępu.
16. Szkolenie jednorazowe, dwudniowe i kurs przyjmują wyłącznie pełną płatność online. Szkolenie kilkumiesięczne przyjmuje pełną płatność online oraz — po jawnym włączeniu — raty ręczne przelewem.
17. Program kilkumiesięczny wysyła przypomnienie przed każdą sesją oraz niezależne przypomnienia o terminach płatności rat; komunikaty nie łączą tych dwóch rodzajów terminów.

## 29. Następny etap

Przed zamknięciem systemu wizualnego należy przygotować:

1. stronę kursu z modułami, ceną i czasem dostępu;
2. wybór „Zapłać teraz / Płatność w ratach” na stronie terminu oraz osobny formularz wniosku;
3. checkout kursu z dwoma wymaganymi oświadczeniami;
4. wynik „Wniosek ratalny przyjęty” bez wrażenia opłaconego zakupu;
5. panel „Moje raty” z harmonogramem, saldem i zaległością;
6. „Moje kursy” dla dostępu aktywnego, wygasłego, bezterminowego i odwołanego;
7. stany błędów: wygasła rezerwacja, wpłata po terminie i blokada ponownego zakupu.

Następnie powstają:

- system wizualny i tokeny projektu;
- biblioteka komponentów;
- prototyp responsywny głównej ścieżki;
- specyfikacja motywu blokowego i dynamicznych bloków.
