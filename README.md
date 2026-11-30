# Portal szkoleniowy

Portal szkoleniowy „Pracownia Rozwoju”: WordPress (motyw blokowy Gutenberg) + wtyczka domenowa + WooCommerce (HPOS).

## Układ repozytorium

| Ścieżka | Zawartość |
|---|---|
| `wp-content/themes/pracownia-rozwoju/` | motyw blokowy, wariant 4 makiet |
| `wp-content/plugins/pracownia-portal/` | wtyczka domenowa: terminy, kursy, raty, statusy |
| `docs/specyfikacja/` | punkty 1–3 specyfikacji, rejestr zmian, listy zmian |
| `docs/makiety/` | makiety `.dc.html` (wariant 4) i specyfikacja strony głównej |

## Sprawdzenie lokalne

```
composer check
```

Uruchamia lint PHP i test dymny wtyczki. Testy z WordPressem dojdą wraz z modelem danych.

## Zasady pracy

Kod pisze Claude, przegląd robi Codex. Zasady i lista kontrolna przeglądu: [`AGENTS.md`](AGENTS.md).
