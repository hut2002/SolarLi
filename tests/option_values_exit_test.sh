#!/bin/sh
#
# Test cron/shoper_fetch_option_values.php — kod wyjscia po bledzie (H9)
#
# Uruchomienie:  PHP_BIN=/sciezka/do/php sh tests/option_values_exit_test.sh
#
# ZERO dostepu do bazy, ZERO sieci. Scenariusz wymusza catch(Throwable) przez
# config.php, ktory rzuca wyjatek przy `require` — zanim skrypt dotknie Db/HTTP.
# Sprawdzamy, ze:
#   - proces konczy sie NIEZEROWYM kodem (przed poprawka H9 konczyl sie 0),
#   - komunikat "ERROR:" trafia na wyjscie (obserwowalnosc zachowana).
#
# Skrypt liczy katalog aplikacji z __DIR__, wiec kopiujemy go do atrapy drzewa
# i tam obok stawiamy throwing config.php oraz katalog logs/.

set -u

PHP_BIN="${PHP_BIN:-php}"
ZRODLO=$(cd "$(dirname "$0")/.." && pwd)
SKRYPT="$ZRODLO/cron/shoper_fetch_option_values.php"
BAZA=$(mktemp -d 2>/dev/null || echo "${TMPDIR:-/tmp}/ovt.$$")

zaliczone=0
bledy=0

sprawdz() {
    nazwa="$1"; oczekiwane="$2"; faktyczne="$3"
    if [ "$oczekiwane" = "$faktyczne" ]; then
        zaliczone=$((zaliczone + 1))
        echo "  PASS  $nazwa"
    else
        bledy=$((bledy + 1))
        echo "  FAIL  $nazwa  (oczekiwano: $oczekiwane, jest: $faktyczne)"
    fi
}

# --- Atrapa drzewa aplikacji: cron/ + config.php (rzuca) + logs/ ---
KAT="$BAZA/app"
mkdir -p "$KAT/cron" "$KAT/logs"
cp "$SKRYPT" "$KAT/cron/shoper_fetch_option_values.php"
cat > "$KAT/config.php" <<'PHPCFG'
<?php
throw new RuntimeException('TEST: wymuszony blad configu (H9)');
PHPCFG

echo "=== A. BLAD W CATCH -> NIEZEROWY KOD WYJSCIA (H9) ==="
out=$("$PHP_BIN" "$KAT/cron/shoper_fetch_option_values.php" 2>&1)
kod=$?

# A1: przed poprawka kod byl 0; po poprawce musi byc niezerowy.
if [ "$kod" -ne 0 ]; then
    zaliczone=$((zaliczone + 1)); echo "  PASS  A1 kod wyjscia niezerowy (jest: $kod)"
else
    bledy=$((bledy + 1)); echo "  FAIL  A1 kod wyjscia niezerowy (jest: 0)"
fi
sprawdz "A2 dokladny kod = 1"                 "1"    "$kod"

if printf '%s' "$out" | grep -qF "ERROR:"; then
    zaliczone=$((zaliczone + 1)); echo "  PASS  A3 komunikat ERROR na wyjsciu"
else
    bledy=$((bledy + 1)); echo "  FAIL  A3 komunikat ERROR na wyjsciu"
fi

echo ""
echo "=== B. NIEZMIENNIKI SAMEGO SKRYPTU ==="
# B1: exit($exitCode) na koncu (nie golo exit(0)/brak exit).
if grep -q 'exit($exitCode);' "$SKRYPT"; then
    zaliczone=$((zaliczone + 1)); echo "  PASS  B1 exit(\$exitCode) obecny"
else
    bledy=$((bledy + 1)); echo "  FAIL  B1 exit(\$exitCode) brak"
fi
# B2: catch ustawia niezerowy kod.
if awk '/catch \(Throwable \$e\)/{c=1} c&&/\$exitCode = 1;/{f=1} END{exit !f}' "$SKRYPT"; then
    zaliczone=$((zaliczone + 1)); echo "  PASS  B2 catch ustawia \$exitCode = 1"
else
    bledy=$((bledy + 1)); echo "  FAIL  B2 catch nie ustawia kodu"
fi
# B3: wczesna sciezka LOCKED nadal jest sukcesem (exit(0) zachowany).
if grep -q 'exit(0);' "$SKRYPT"; then
    zaliczone=$((zaliczone + 1)); echo "  PASS  B3 sciezka LOCKED exit(0) zachowana"
else
    bledy=$((bledy + 1)); echo "  FAIL  B3 sciezka LOCKED exit(0) usunieta"
fi

echo ""
echo "=================================================="
echo "ZALICZONE: $zaliczone"
echo "BLEDY:     $bledy"
echo "=================================================="
rm -rf "$BAZA"
[ "$bledy" -eq 0 ] || exit 1
exit 0
