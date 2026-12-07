#!/usr/bin/env bash
# Test dymny przez HTTP: motyw + szablony + adresy. Użycie: http-smoke.sh http://127.0.0.1:8080
set -u
BASE="${1:?podaj adres bazowy}"
fail=0

check() { # opis, url, oczekiwany kod, [wzorzec ...]
  local name="$1" url="$2" code="$3"; shift 3
  local body status
  body="$(curl -sS -o - -w '\n%{http_code}' "$url")"
  status="${body##*$'\n'}"; body="${body%$'\n'*}"
  if [ "$status" != "$code" ]; then echo "FAIL $name: HTTP $status (oczekiwano $code) $url"; fail=1; return; fi
  for pat in "$@"; do
    if ! grep -qiF -- "$pat" <<<"$body"; then echo "FAIL $name: brak „$pat”"; fail=1; return; fi
  done
  if grep -qiE 'Fatal error|Warning:|Notice:|Deprecated:|Uncaught' <<<"$body"; then echo "FAIL $name: błąd PHP w odpowiedzi"; fail=1; return; fi
  echo "OK   $name"
}

EVENT_URL="$(cat /tmp/psz-event-url.txt)"
DRAFT_URL="$(cat /tmp/psz-draft-url.txt)"

check "strona główna" "$BASE/" 200 "Najbliższe terminy" "psz-event-card" "psz-mega" "psz-mega__col" "szkolenia/?temat="
check "lista terminów" "$BASE/terminy/" 200 "psz-event-card" "psz-terms__month" "Praca z traumą"
check "strona terminu" "$EVENT_URL" 200 "psz-plaque" "Kup miejsce" "Zostało 12 z 12 miejsc" "add-to-cart="
# Szkic nie może być wyświetlony (WordPress może zgadywać podobny adres i przekierować — to nie wyciek).
dcode="$(curl -sS -o /dev/null -w '%{http_code}' "$DRAFT_URL")"
if [ "$dcode" = "200" ]; then echo "FAIL szkic terminu widoczny publicznie"; fail=1; else echo "OK   szkic terminu niewidoczny ($dcode)"; fi
check "katalog szkoleń" "$BASE/szkolenia/" 200 "psz-training-card" "Praca z traumą" "wynik"
check "strona szkolenia" "$(cat /tmp/psz-training-url.txt)" 200 "psz-training-summary" "Anna Smoke" "psz-offer-col" "psz-buy-panel"
check "lista prowadzących" "$BASE/prowadzacy/" 200 "Anna Smoke"
check "profil prowadzącego" "$(cat /tmp/psz-trainer-url.txt)" 200 "psz-trainer-profile" "Prowadzone szkolenia" "Najbliższe terminy"
check "wyszukiwanie w katalogu" "$BASE/szkolenia/?szukaj=trauma" 200 "Praca z traumą"
check "404" "$BASE/nie-ma-takiej-strony/" 404

hdr="$(curl -sSI "$EVENT_URL")"
if ! grep -qi '^cache-control:.*no-cache\|^cache-control:.*no-store' <<<"$hdr"; then echo "FAIL strona terminu bez nagłówków no-cache"; fail=1; else echo "OK   nagłówki no-cache"; fi

shdr="$(curl -sSI "$BASE/?post_type=product")"
if grep -qi '^HTTP/[0-9.]* 301' <<<"$shdr" && grep -qi '^location:.*/terminy/' <<<"$shdr"; then echo "OK   sklep przekierowuje na terminy"; else echo "FAIL sklep bez przekierowania na /terminy/: $shdr"; fail=1; fi

exit $fail
