# Zasady pracy i lista kontrolna przeglądu

Dla agentów (Codex jako recenzent, Claude jako autor kodu).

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
- Własne statusy zamówień mają prefiks `wc-installment-*`.
- Zgodność z HPOS: bez bezpośrednich zapytań do `wp_posts` o zamówienia.
- Bezpieczeństwo: nonce, sprawdzanie uprawnień, escapowanie wyjścia, przygotowane zapytania.
- Zmiany bez testu lub bez adnotacji „niesprawdzone” w opisie PR są uwagą blokującą.
