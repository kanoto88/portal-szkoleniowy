#!/usr/bin/env bash
# Klonowanie instalacji WordPressa na nową domenę (ten sam serwer). Uruchamiane NA SERWERZE przez workflow
# „Klonowanie instalacji na nową domenę”: bash -s -- ŹRÓDŁO CEL STARY_ADRES NOWY_ADRES TRYB < tools/klon-instalacji.sh
# ŹRÓDŁO i CEL to katalogi z wp-config.php (w tym samym formacie co sekret WP_PATH). Źródło jest tylko czytane.
# TRYB: podglad (tylko odczyt i próbna podmiana) albo klonuj (nadpisuje bazę i wp-content instalacji CEL).
set -euo pipefail

SRC=${1:?brak źródła}
DST=${2:?brak celu}
STARA=${3:?brak starego adresu}
NOWA=${4:?brak nowego adresu}
TRYB=${5:?brak trybu}

fail() { echo "BŁĄD: $*" >&2; exit 1; }
wps() { wp --path="$SRC" "$@"; }
wpd() { wp --path="$DST" "$@"; }
esc() { printf '%s' "${1//\//\\/}"; }

echo "== Sprawdzenie narzędzi"
for c in wp mysql mysqldump rsync; do
	command -v "$c" >/dev/null 2>&1 || fail "na serwerze brak polecenia: $c"
done

echo "== Sprawdzenie katalogów"
for d in "$SRC" "$DST"; do
	[ -f "$d/wp-config.php" ] || fail "brak wp-config.php w: $d"
done
SRC_ABS=$(cd "$SRC" && pwd -P)
DST_ABS=$(cd "$DST" && pwd -P)
[ "$SRC_ABS" != "$DST_ABS" ] || fail "źródło i cel to ten sam katalog"
case "$DST_ABS/" in "$SRC_ABS"/*) fail "cel leży wewnątrz źródła" ;; esac
case "$SRC_ABS/" in "$DST_ABS"/*) fail "źródło leży wewnątrz celu" ;; esac

echo "== Źródło (tylko odczyt)"
cur=$(wps option get home)
[ "$cur" = "$STARA" ] || fail "adres źródła w bazie to $cur, a podano $STARA"
SRC_PREFIX=$(wps config get table_prefix)
echo "adres: $cur"
echo "prefiks tabel: $SRC_PREFIX"
echo "wersja: $(wps core version)"
echo "rozmiar bazy: $(wps db size --size_format=mb 2>/dev/null || echo '?') MB"
echo "wp-content: $(du -sm "$SRC/wp-content" | cut -f1) MB"

echo "== Cel (nowa instalacja)"
wpd core is-installed || fail "cel nie jest zainstalowanym WordPressem"
echo "adres: $(wpd option get home)"
DST_PREFIX=$(wpd config get table_prefix)
echo "prefiks tabel: $DST_PREFIX"
echo "wersja: $(wpd core version)"
SRC_DB=$(wps config get DB_NAME)
DST_DB=$(wpd config get DB_NAME)
[ "$SRC_DB" != "$DST_DB" ] || fail "źródło i cel używają tej samej bazy danych ($SRC_DB); klonowanie zmieniłoby też źródło"
# Czyszczenie celu usuwa wszystkie tabele w jego bazie, więc baza celu musi zawierać wyłącznie tabele tej instalacji.
DST_TABLES=$(wpd db tables --all-tables --format=csv) || fail "nie można odczytać listy tabel bazy celu"
[ -n "$DST_TABLES" ] || fail "baza celu nie ma żadnych tabel"
FOREIGN=$(printf '%s' "$DST_TABLES" | tr ',' '\n' | awk -v p="$DST_PREFIX" 'index($0,p)!=1')
[ -z "$FOREIGN" ] || fail "baza celu ($DST_DB) ma tabele spoza tej instalacji (prefiks $DST_PREFIX): $(printf '%s' "$FOREIGN" | tr '\n' ' ')"
echo "baza źródła: $SRC_DB, baza celu: $DST_DB (różne), tabel w bazie celu do usunięcia: $(printf '%s' "$DST_TABLES" | tr ',' '\n' | wc -l)"
echo "aktywne wtyczki: $(wpd plugin list --status=active --field=name | tr '\n' ' ')"
echo "wolne miejsce w katalogu domowym: $(df -Pm "$HOME" | awk 'NR==2{print $4}') MB"
if grep -nE "WP_HOME|WP_SITEURL" "$DST/wp-config.php"; then
	echo "OSTRZEŻENIE: wp-config.php celu ma stałe WP_HOME lub WP_SITEURL; muszą wskazywać na $NOWA."
fi

echo "== Próbna podmiana adresów w bazie źródła (bez zmian)"
wps search-replace "$STARA" "$NOWA" --all-tables --precise --skip-columns=guid --dry-run --report-changed-only
wps search-replace "$(esc "$STARA")" "$(esc "$NOWA")" --all-tables --precise --skip-columns=guid --dry-run --report-changed-only
echo "ścieżka serwera ($SRC_ABS → $DST_ABS) w bazie źródła:"
wps search-replace "$SRC_ABS" "$DST_ABS" --all-tables --precise --skip-columns=guid --dry-run --report-changed-only

if [ "$TRYB" = "podglad" ]; then
	echo "To był tylko podgląd. Nic nie zostało zmienione."
	exit 0
fi
[ "$TRYB" = "klonuj" ] || fail "nieznany tryb: $TRYB"

echo "== KLONOWANIE"
TS=$(date +%Y%m%d-%H%M%S)
mkdir -p "$HOME/kopie"
BACKUP_DST="$HOME/kopie/cel-przed-klonem-$TS.sql"
DUMP_SRC="$HOME/kopie/zrodlo-$TS.sql"

echo "-- kopia bazy celu: $BACKUP_DST"
wpd db export "$BACKUP_DST"
echo "-- kopia bazy źródła: $DUMP_SRC"
wps db export "$DUMP_SRC"
[ -s "$BACKUP_DST" ] && [ -s "$DUMP_SRC" ] || fail "kopie bazy są puste"

echo "-- baza: czyszczenie celu (tylko tabele tej instalacji) i import ze źródła"
TABLES=$(wpd db tables --all-tables --format=csv --skip-plugins --skip-themes)
[ -n "$TABLES" ] || fail "nie można odczytać listy tabel bazy celu"
QUOTED=$(printf '%s' "$TABLES" | sed 's/[^,][^,]*/`&`/g')
wpd db query "SET FOREIGN_KEY_CHECKS=0; DROP TABLE IF EXISTS $QUOTED;" --skip-plugins --skip-themes
wpd db import "$DUMP_SRC" --skip-plugins --skip-themes
if [ "$DST_PREFIX" != "$SRC_PREFIX" ]; then
	echo "-- zmiana prefiksu tabel w wp-config.php celu: $DST_PREFIX → $SRC_PREFIX"
	wpd config set table_prefix "$SRC_PREFIX" --type=variable
fi

echo "-- podmiana adresów w bazie celu"
wpd search-replace "$STARA" "$NOWA" --all-tables --precise --skip-columns=guid --report-changed-only --skip-plugins --skip-themes
wpd search-replace "$(esc "$STARA")" "$(esc "$NOWA")" --all-tables --precise --skip-columns=guid --report-changed-only --skip-plugins --skip-themes
wpd search-replace "$SRC_ABS" "$DST_ABS" --all-tables --precise --skip-columns=guid --report-changed-only --skip-plugins --skip-themes

echo "-- pliki: wp-content źródła → celu (dopiero po udanej zmianie bazy)"
rsync -a --delete --exclude 'cache/' --exclude 'upgrade/' "$SRC/wp-content/" "$DST/wp-content/"

echo "-- odświeżenie odnośników i pamięci podręcznej"
wpd rewrite flush --hard
wpd cache flush
echo "home: $(wpd option get home)"
echo "siteurl: $(wpd option get siteurl)"
echo "aktywne wtyczki: $(wpd plugin list --status=active --field=name | tr '\n' ' ')"
echo "motyw: $(wpd theme list --status=active --field=name)"
echo
echo "GOTOWE. Stara instalacja nie została zmieniona. Kopie baz: $BACKUP_DST oraz $DUMP_SRC"
echo "Zostało: zmienić sekret WP_PATH na $DST, żeby wdrożenia szły na nową domenę."
