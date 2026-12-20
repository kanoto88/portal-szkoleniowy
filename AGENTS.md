# Zasady pracy i lista kontrolna przeglądu

Dla agentów. Od 2026-12-20 kod pisze Codex (wcześniej Claude jako autor, Codex jako recenzent).

## Źródło prawdy

Specyfikacja w `docs/specyfikacja/` (punkty 1–3 i rejestr zmian) wygrywa z kodem i z makietami. Makiety w `docs/makiety/` pokazują wygląd, nie logikę. Gdy kod odbiega od specyfikacji, zgłoś to jako niezgodność, nie poprawiaj specyfikacji po cichu.

## Przebieg

1. Jeden krok to jedna gałąź `claude/<temat>` i jeden PR.
2. PR wypełnia szablon: realizowane punkty specyfikacji, bramki z rejestru zmian, co niesprawdzone.
3. Recenzent zgłasza uwagi w PR. Autor poprawia w tej samej gałęzi. Recenzent sprawdza ponownie.
4. Merge dopiero po zielonym `composer check` i zamknięciu uwag.

## Lista kontrolna recenzenta

- Zgodność z punktami specyfikacji wskazanymi w opisie PR.
- Raty: wniosek to osobny formularz wtyczki poza checkoutem i Store API (`/raty/{id-terminu}/`, wynik `/raty/{id}/potwierdzenie/`); raty tylko dla długich programów.
- Kurs: dwa wymagane oświadczenia o treściach cyfrowych.
- Status `payment_review`: pole `review_due_at`; retencja 14 dni po `grace_expires_at`.
- Własne statusy zamówień mają prefiks `wc-inst-*`.
- Zgodność z HPOS: bez bezpośrednich zapytań do `wp_posts` o zamówienia.
- Bezpieczeństwo: nonce, sprawdzanie uprawnień, escapowanie wyjścia, przygotowane zapytania.
- Zmiany bez testu lub bez adnotacji „niesprawdzone” w opisie PR są uwagą blokującą.

## Przekazanie pracy (2026-12-20)

### Wdrożenia

- Wdrażaj tylko na formaotwarta.org: `gh workflow run deploy-test.yml --ref main -f tryb=wdroz -f aktywuj=true -f domena=formaotwarta.org`. `tryb=dane-przykladowe` uruchamia tylko dane przykładowe (`tools/seed-demo-sekcje.php`).
- prozwoju.pl zostaje w obecnym stanie: nie wdrażaj tam dalszych zmian i nie dodawaj przekierowania 301.
- Obie instalacje zostają w trybie „Wkrótce”.
- Sekrety SSH tylko w GitHub Secrets.
- Gdy wdrożenie padnie w kroku „Narzędzia i sekrety” (instalacja na runnerze), zwykle wystarczy je ponowić.

### Zasady domeny

- Pozycje z historią (szkolenia, terminy, prowadzący, lokalizacje) archiwizuj statusem `psz_archived`, nie przenoś do kosza (§28). Przywrócenie ustawia szkic.
- Nie zmieniaj logiki miejsc, stanów ani płatności bez osobnego projektu.
- Zwykły checkout WooCommerce nie tworzy wierszy w `psz_registrations`; robi to tylko ścieżka domenowa (miejsca, raty). Lista „Zapisani” pokazuje zamówienia bez zapisu jako wiersze „(płatnik)”.

### Pułapki WordPressa

- Zapisana w bazie kopia szablonu lub części szablonu przykrywa plik motywu. Poprawki układu, które muszą zadziałać na istniejących instalacjach, rób w PHP (bloki w `src/View/Blocks.php`) albo w CSS, a nie tylko w plikach `templates/` i `parts/`.
- Menu nagłówka to wpis `wp_navigation` „Menu główne” (opcja `psz_main_nav_id`, klasa `Admin/MainMenu`), edytowalny w Wygląd → Menu strony.

### Testy

- Testy integracyjne w `wp-content/plugins/pracownia-portal/tests/integration/` (`test()`, `assert_true`, `assert_same`; pomocniki `it_post`, `ct_training`, `vw_event`). Nowe testy dopisuj na końcu pliku.
- Szkolenie z polami do testu twórz przez `ct_training()` (zapis przez formularz), nie przez `it_post()` z polami meta.

### Otwarte sprawy

- Tworzenie zapisów z danymi uczestnika przy zwykłym zamówieniu WooCommerce: wymaga osobnego projektu (miejsca i płatności).
- Przed wyjściem z trybu „Wkrótce” na formaotwarta.org:
  - sprawdź bez logowania, czy otwiera się adres zarchiwizowanego terminu (filtr `posts_results` w `Content/LifecycleGuard`, wcześniej niesprawdzone anonimowo);
  - ustaw adresy bramki płatności dla nowej domeny;
  - skonfiguruj SPF i DKIM;
  - uzupełnij prawdziwe dane kontaktowe, treści i zdjęcia.
