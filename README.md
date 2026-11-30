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

Uruchamia lint PHP, test dymny i testy jednostkowe czystej logiki domenowej (bez WordPressa i bazy).

Testy integracyjne (WordPress, WooCommerce, MySQL, w tym współbieżność) działają w CI (job `integration`). Lokalnie: `wp eval-file wp-content/plugins/pracownia-portal/tests/integration/run.php` w instalacji WordPressa z aktywną wtyczką i WooCommerce.

## Zasady pracy

Kod pisze Claude, przegląd robi Codex. Zasady i lista kontrolna przeglądu: [`AGENTS.md`](AGENTS.md).
