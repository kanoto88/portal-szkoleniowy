# Lista zmian do Punktu 3 — wersja 1.5

**Data:** 30 listopada 2026 r.
**Podstawa:** zatwierdzone makiety wariantu 4 (`docs/makiety/`, plansze 5–22) oraz decyzje użytkownika z 28–30 listopada 2026 r.
**Dokument do zmiany:** Punkt 3 v1.4 → v1.5. Punkty 1 i 2 oraz rejestr zmian bez zmian.
**Odwołania:** numery sekcji dotyczą Punktu 3 v1.4.

Wszystkie pozycje poniżej to decyzje wizualne i układowe, które użytkownik zatwierdził na makietach, a których v1.4 jeszcze nie opisuje. Pozycje oznaczone „do potwierdzenia” są propozycją autora makiet.

---

## A. Strona terminu (§10)

### A1. Plakieta daty zamiast kafelków faktów

**Decyzja:** sekcja faktów pod nagłówkiem strony terminu to plakieta daty bez ramek i bez tła. Plansze 8, 9, 11, 12 (wariant „Plakietka bez ramek”, plansza 19).

- [ ] §10.1: dopisać opis plakiety: czarny blok z dniem tygodnia, numerem dnia i miesiącem z rokiem, obok serifowa linia nagłówkowa i trzy pozycje w kolumnie, bez obramowań i bez tła.
- [ ] §10.1: trzy pozycje: godziny, miejsce (dla szkolenia stacjonarnego miasto i obiekt, dla online oznaczenie „online” z ikoną ekranu) oraz „Certyfikat uczestnictwa”.
- [ ] §10.1: dla terminu dwudniowego w plakiecie podany jest zakres dni, nie pojedynczy dzień.
- [ ] §22 (komponenty): dodać komponent „plakieta daty” z jednym opisem dla wszystkich czterech wariantów (1 dzień i 2 dni, stacjonarnie i online).

### A2. Cena w panelu zakupu

**Decyzja:** cena jest na górze panelu zakupu, czcionką 28 px (plansza 18). Nie jest osobnym wierszem listy faktów.

- [ ] §10.1: zapisać położenie ceny: nad przyciskiem „Kup miejsce”, na górze panelu zakupu.
- [ ] §22: rozmiar ceny 28 px na szerokim ekranie. Rozmiar na telefonie do potwierdzenia przy kolejnej wersji makiet.

### A3. Prowadzący poniżej programu

**Decyzja:** blok „Prowadzący/a” stoi bezpośrednio pod sekcją programu, nie na dole strony.

- [ ] §10.2: zmienić kolejność listy: wszystkie sesje, program lub skrót, prowadzący, materiały i certyfikat, adres i wskazówki, zasady anulowania i transferu, dane organizacyjne, FAQ, powrót do strony szkolenia. Dokładna kolejność pozostałych pozycji do potwierdzenia na makiecie.
- [ ] §10.1: pozycja „prowadzący” w sekcji decyzyjnej zostaje jako krótka linia z nazwiskiem; pełny blok jest w §10.2.

### A4. Pasek zakupu na telefonie

**Decyzja:** na telefonie (390 px) przycisk zakupu jest przyklejony do dolnej krawędzi (plansza 16).

- [ ] §10.1: zdanie „może być przyklejony” zamienić na „jest przyklejony”, z zachowaniem warunków: nie zasłania treści, wysokość celu dotykowego co najmniej 44 px, bezpieczny margines na dole ekranu.
- [ ] §20: dopisać pasek zakupu do listy zachowań responsywnych.
- [ ] §19 (dostępność): pasek nie może zasłaniać pól i komunikatów po zbliżeniu tekstu.

### A5. Liczba wolnych miejsc na stronie terminu

**Decyzja użytkownika (30 listopada 2026 r.):** makiety strony terminu pokazują „Zostało X z Y miejsc” (plansze 8, 9, 11, 12 i warianty). Decyzja jest świadomym odstępstwem od §8.1 v1.4, który mówi, że dokładna liczba miejsc nie jest pokazywana publicznie.

- [ ] §8.1: zakres zakazu zawęzić do karty terminu na listach i w kalendarzu (tam zostają komunikaty „dostępne”, „ostatnie miejsca”, „brak miejsc”, „sprzedaż zakończona”).
- [ ] §10.1 lub §10.3: dopuścić na stronie terminu zapis „Zostało X z Y miejsc”, obok statusu tekstowego. Status tekstowy zostaje źródłem prawdy dla stanu sprzedaży.
- [ ] §10.3 i Punkt 2: zdefiniować, z czego liczy się X: pojemność minus miejsca zajęte (`active_wc_owned_seats` i `active_domain_owned_seats`) oraz miejsca chwilowo zarezerwowane. Bez tego liczba na stronie rozjedzie się z checkoutem.
- [ ] §10.3: przy stanie „chwilowa rezerwacja ostatnich miejsc przez innych kupujących” liczba nie może pokazywać miejsc, które są tylko zarezerwowane, jako wolnych.
- [ ] Zdecydować, czy Y (pojemność) jest pokazywana, czy tylko X. Makieta pokazuje oba.
- [ ] §24/§25: strona z liczbą miejsc nie może być cachowana dłużej niż stan sprzedaży albo liczba jest dociągana po załadowaniu strony.

---

## B. Strona główna (§6)

### B1. Przewijane hero z wybranymi szkoleniami

**Decyzja:** na górze strony głównej (wariant 4) jest przewijane hero z wybranymi szkoleniami: po lewej zdjęcie, po prawej krótki opis. Zastępuje dwie karty wariantów. Strzałki nawigacji zostały usunięte, bo pod hero są pozycje, które pełnią tę rolę (plansze 21, 22).

- [ ] §6: dopisać hero jako sekcję 1 lub jako część sekcji 1, przed „najbliższymi terminami”. Lista sekcji i ich kolejność do potwierdzenia przy zatwierdzeniu makiety strony głównej.
- [ ] §6: slajd zawiera zdjęcie, rodzaj (na żywo, online, kurs), tytuł, krótki opis i jedno działanie prowadzące do strony szkolenia lub terminu.
- [ ] §6: liczba slajdów w makiecie: 4. Wybór pozycji do hero: do potwierdzenia przez użytkownika.
- [ ] §6: zdanie „Strona główna nie powinna udawać pełnego katalogu” zostaje. Hero kieruje, nie zastępuje katalogu.
- [ ] §19 (dostępność), propozycja: automatyczne przewijanie zatrzymuje się po najechaniu i po przejściu fokusem do hero, jest wyłączone przy `prefers-reduced-motion` i ma widoczny przycisk wstrzymania. Zmiana slajdu bez strzałek odbywa się przez pozycje pod hero, które są też dostępne z klawiatury.
- [ ] §22: dodać komponent „hero przewijane”.
- [ ] §28: dopisać decyzję, że hero zastępuje karty wariantów.

---

## C. Kolejność projektowania i makiety (§26, §29)

- [ ] §26: dopisać status: strona terminu (plansze 8–12), formularz rat i jego wynik (6, 7), kurs (5), strona główna z hero (21, 22) mają zatwierdzone makiety.
- [ ] §29: zaktualizować listę „następny etap”: panel „Moje raty” i „Moje kursy”, strona terminu programu kilkumiesięcznego z dwoma przyciskami i listą sesji, checkout i wyniki płatności, strona szkolenia (nadrzędna), katalog i lista terminów, widoki dla Finansów.

---

## D. Zależności i ryzyka

- Zdjęcia: makiety używają ilustracji. Miejsce na zdjęcie w hero ma proporcję 640×470 px. Prawdziwe zdjęcia dostarcza użytkownik.
- Czcionki: Inter i Source Serif 4. Ładowanie lokalne, bez zewnętrznych CDN (zgodnie z §25 o prywatności, do sprawdzenia).
- Plakieta i pasek zakupu zależą od pól terminu z Punktu 2. Pole „strefa czasowa” dla online jest już opisane w §10.1.
