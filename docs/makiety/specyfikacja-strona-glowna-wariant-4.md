# Strona główna, wariant 4 „Na żywo i online”: specyfikacja makiety

Makieta: desktop, 1280 px szerokości. Wszystkie nazwy, ceny, daty i opinie są przykładowe.

## 1. Ramka i tokeny

| Element | Wartość |
|---|---|
| Szerokość strony | 1280 px, tło `#fff` |
| Marginesy boczne | 56 px |
| Tekst bazowy | Inter 16 px, interlinia 1,5 |
| Czerń | `#141414` |
| Czerwień akcentu | `#d6202c` |
| Beż (tła sekcji) | `#f3efe9` |
| Linie | `#d8d4cf` |
| Szarości tekstu | `#3a3733`, `#4a4642`, `#5a5651` |
| Nagłówki i ceny | Source Serif 4, waga 500 |
| Reszta | Inter 400–700 |
| H1 | 52 px, interlinia 1,08 |
| H2 sekcji | 28–32 px |
| Etykiety (`.tag`, `.lab`) | 11 px, wersaliki, waga 700, rozstrzelenie 0,12–0,14 em |

## 2. Komponenty

- **Przycisk czerwony / czarny / obrysowany:** min. wysokość 48 px, padding 0 24 px, Inter 14 px/600. Obrysowany ma ramkę 1 px `#141414`.
- **Status miejsc (pill):** padding 5×11 px, ramka 1 px `#141414`, tło `#fff`, tekst 13 px/500, bez zaokrągleń. Ikony: ✓ dostępne miejsca, ! ostatnie miejsca, × brak miejsc, ○ sprzedaż wkrótce.
- **Pill czasu dostępu (kursy online):** ten sam styl, treść „Dostęp 6 miesięcy”, „Dostęp 12 miesięcy”, „Dostęp bezterminowy”.
- **Nagłówek:** logo 122×80 px (czarne tło, białe litery), nawigacja (szkolenia, prowadzący, kalendarz, czytelnia, o nas) z odstępem 28 px, przycisk „Panel uczestnika” po prawej.

## 3. Sekcje

1. **Hero przewijane (decyzja z 30 listopada 2026 r., zastępuje dwa równorzędne kafle „Szkolenia na żywo” i „Kursy online”).** Etykieta „wiedza · relacja · praktyka”, H1 „Ucz się na żywo albo we własnym tempie” (maks. szerokość 760 px). Pod spodem przewijany blok z wybranymi szkoleniami i kursami (makiety: plansze 21 i 22). Układ slajdu: siatka 1,18fr / 1fr, min. wysokość 470 px, tło `#f3efe9`.
   - lewa kolumna: zdjęcie (miejsce 640×470 px; w makiecie ilustracja);
   - prawa kolumna: znacznik rodzaju („na żywo” czarny albo „online” z obrysem) i etykieta, tytuł 38 px, krótki opis 16 px, trzy fakty z ikonami 18 px (termin lub moduły, miejsce lub czas dostępu, status miejsc lub materiały w panelu; kursy nie mają certyfikatu w MVP), przycisk („Zobacz termin →” czerwony albo „Zobacz kurs →” czarny) i cena 24 px;
   - pod blokiem pasek pozycji 01–04 z nazwą skróconą; aktywna pozycja ma linię 3 px `#141414`. Pasek pełni rolę nawigacji, dlatego strzałki poprzedni/następny zostały usunięte;
   - 4 slajdy w makiecie: „Regulacja emocji” (na żywo, stacjonarnie), „Praca z traumą” (kurs), „Bliskość i dialog” (na żywo, online), „Regulacja w klasie” (kurs). Wybór pozycji do potwierdzenia przez użytkownika;
   - dostępność (propozycja): automatyczne przewijanie zatrzymuje się po najechaniu i po fokusie, jest wyłączone przy `prefers-reduced-motion`, ma widoczny przycisk wstrzymania.
2. **Dwie kolumny (odstęp 56 px).**
   - „Najbliższe terminy”: kolumna daty 78 px, tag (grupa · forma), tytuł 21 px, miejsce i cena, pill statusu.
   - „Kursy online”: miniatura 120×96 px, tag „kurs online”, tytuł, liczba modułów i lekcji, pill dostępu, cena po prawej.
   - Każda kolumna zaczyna się linią 3 px `#141414`, wiersze oddzielone liniami 1 px `#d8d4cf`.
3. **Poznaj prowadzących.** Beżowe tło, padding 48×56 px, 4 kolumny z odstępem 16 px. Portret 190 px wysokości, pod nim imię (14 px, pogrubione) i zawód (12 px) na białym tle.
4. **Opinie.** 3 kolumny, odstęp 36 px, czerwona kreska 4 px po lewej, cytat w Source Serif 20 px, podpis „zawód, miasto (opinia przykładowa)”.
5. **Stopka.** Czarne tło, 4 kolumny: logo, opis, kontakt, newsletter. Pasek prawny: © i linki Polityka prywatności, Regulamin, Pliki cookies.

## 4. Miejsca na zdjęcia (do wdrożenia)

W makiecie w tych miejscach są abstrakcyjne ilustracje i inicjały.

| Miejsce | Wymiar w makiecie (px) | Uwagi |
|---|---|---|
| Hero, zdjęcie slajdu (po 1 na slajd, 4 slajdy) | 640 × 470 | `object-fit: cover`; ważny obiekt w środku kadru, bo na węższych ekranach kolumna się zwęża |
| Miniatura kursu online | 120 × 96 | Proporcja 5:4 |
| Portret prowadzącego | ok. 280 × 190 | Proporcja ok. 3:2; twarz w górnej połowie kadru, bo kadrowanie `cover` obcina dół |

Zalecenia: eksport 2× (retina), format WebP/AVIF z JPEG jako zapasowym, tekst alternatywny z imieniem i zawodem prowadzącego, zdjęcia prowadzących własne (nie stockowe).

## 5. Dane przykładowe

- Terminy: 13–14 marca 2027, Kraków, 890 zł; 10–11 kwietnia 2027, Online, 790 zł; 5–6 czerwca 2027, Warszawa, 990 zł.
- Kursy online: „Wprowadzenie do pracy z traumą” (8 modułów, 24 lekcje, dostęp 6 miesięcy, 390 zł); „Techniki regulacji emocji w klasie” (5 modułów, 15 lekcji, 12 miesięcy, 290 zł); „Podstawy superwizji” (6 modułów, 18 lekcji, bezterminowo, 450 zł).
- Prowadzący: Anna Kowalska (psychoterapeutka), Piotr Nowak (psycholog), Marta Zielińska (psychoterapeutka), Julia Lewicka (superwizorka).

## Rewizja strony szkolenia (listopad 2026)

Zatwierdzone zmiany na stronach szkoleń (1- i 2-dniowe, stacjonarne i online) oraz w wersji mobilnej:

- **Fakty o terminie: plakietka daty bez tła.** Czarna plakietka 136×124 px (dzień tygodnia, dzień w dużym kroju szeryfowym, miesiąc i rok), obok nagłówek z datą (Source Serif 4, 26 px) i trzy pozycje w kolumnie, każda z czerwoną ikoną 18 px: czas trwania, miejsce (stacjonarne) lub forma (online), certyfikat. Pozycje bez ramek i bez tła. Przy szkoleniu 2-dniowym w plakietce zakres dni (np. „13–14”, 40 px) i podpis „sob.–niedz.”.
- **Cena w panelu zakupu:** na górze panelu, Source Serif 4, 28 px (wcześniej 44 px), pod spodem „brutto · cena za jedno miejsce”.
- **Kolejność sekcji:** sekcja główna (nagłówek, plakietka, ilustracja, panel zakupu), O szkoleniu, Czego się nauczysz, Program, **Prowadzący/a** (bezpośrednio pod programem, pełna szerokość, nagłówek z grubą linią), Praktyczne informacje, FAQ. Ta sama kolejność na mobile.
- **Wersja mobilna (390 px):** plakietka z danymi obok, panel zakupu na pełną szerokość, „Praktyczne informacje” w jednej kolumnie, przyklejony do dołu ekranu pasek z ceną i przyciskiem „Kup miejsce”.
