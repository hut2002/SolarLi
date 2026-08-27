#!/bin/sh
#
# Test czterech wrapperow reconcilerow ze scripts/cron/.
#
# Uruchomienie:  sh tests/reconcile_wrappers_test.sh
#
# ZERO dostepu do bazy, ZERO API, ZERO uruchomienia prawdziwego reconcilera.
# Kazdy scenariusz dostaje wlasne tymczasowe drzewo aplikacji:
#
#   <tmp>/<scen>/scripts/cron/<wrapper>.sh   <- KOPIA testowanego skryptu
#   <tmp>/<scen>/cron/<reconciler>.php       <- PUSTY plik, nigdy nie wykonywany
#   <tmp>/<scen>/php_stub                    <- ATRAPA interpretera
#
# Atrapa interpretera zapisuje otrzymane argumenty do pliku i konczy sie kodem
# ze zmiennej STUB_EXIT. Dzieki temu sprawdzamy DWIE rzeczy naraz: co wrapper
# przekazal do PHP i czy propaguje kod wyjscia bez zmiany.
#
# UWAGA na przyszlosc: petle MUSZA byc "for", nie "echo ... | while".
# Potok tworzy podpowloke, w ktorej liczniki asercji przepadaja, a test konczy sie
# falszywym PASS niezaleznie od wyniku.

set -u

ZRODLO=$(cd "$(dirname "$0")/.." && pwd)
BAZA=$(mktemp -d 2>/dev/null || echo "${TMPDIR:-/tmp}/rwt.$$")

zaliczone=0
bledy=0

ZESTAW="reconcile_products_apply.sh|shoper_reconcile_products.php|products
reconcile_stocks_apply.sh|shoper_reconcile_product_stocks.php|stocks
reconcile_images_apply.sh|shoper_reconcile_product_images.php|images
reconcile_orphan_apply.sh|shoper_reconcile_orphan_products.php|orphan"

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

# $1 = nazwa scenariusza, $2 = wrapper, $3 = nazwa pliku php reconcilera
przygotuj() {
    scen="$1"; wrapper="$2"; php_plik="$3"
    kat="$BAZA/$scen"
    rm -rf "$kat"
    mkdir -p "$kat/scripts/cron" "$kat/cron"
    cp "$ZRODLO/scripts/cron/$wrapper" "$kat/scripts/cron/$wrapper"
    : > "$kat/cron/$php_plik"

    cat > "$kat/php_stub" <<'STUB'
#!/bin/sh
# Atrapa /usr/bin/php82. Zapisuje argumenty, nie wykonuje niczego.
printf '%s\n' "$@" > "$(dirname "$0")/args.txt"
exit "${STUB_EXIT:-0}"
STUB
    chmod 755 "$kat/php_stub"
}

uruchom() {
    scen="$1"; wrapper="$2"; kod_atrapy="$3"
    STUB_EXIT="$kod_atrapy" PHP_BIN="$BAZA/$scen/php_stub" \
        sh "$BAZA/$scen/scripts/cron/$wrapper" > "$BAZA/$scen/out.txt" 2>&1
    echo $?
}

echo "=== A. PROPAGACJA KODU WYJSCIA I ARGUMENTOW ==="
IFS='
'
for wpis in $ZESTAW; do
    IFS=' '
    wrapper=${wpis%%|*}
    reszta=${wpis#*|}
    php_plik=${reszta%%|*}
    etykieta=${reszta##*|}

    echo "-- $etykieta ($wrapper)"

    # A1-A3: kod wyjscia PHP propagowany bez zmiany.
    # 5 jest tu istotny: to STOP na limicie D5, ktory MUSI dotrzec do crona.
    for kod in 0 1 5; do
        przygotuj "$etykieta$kod" "$wrapper" "$php_plik"
        wynik=$(uruchom "$etykieta$kod" "$wrapper" "$kod")
        sprawdz "$etykieta: kod PHP $kod propagowany" "$kod" "$wynik"
    done

    # A4: wrapper wola DOKLADNIE ten plik php i DOKLADNIE z flaga --apply
    przygotuj "${etykieta}args" "$wrapper" "$php_plik"
    uruchom "${etykieta}args" "$wrapper" 0 > /dev/null
    plik_arg="$BAZA/${etykieta}args/args.txt"
    sprawdz "$etykieta: dokladnie 2 argumenty" "2" "$(grep -c "" "$plik_arg" 2>/dev/null || echo 0)"
    if [ "$(sed -n 1p "$plik_arg" 2>/dev/null)" = "$BAZA/${etykieta}args/cron/$php_plik" ]; then
        sprawdz "$etykieta: cel to $php_plik" "tak" "tak"
    else
        sprawdz "$etykieta: cel to $php_plik" "tak" "nie"
    fi
    sprawdz "$etykieta: druga flaga to --apply" "--apply" "$(sed -n 2p "$plik_arg" 2>/dev/null)"

    IFS='
'
done
IFS=' '

echo ""
echo "=== B. BRAMKI SRODOWISKA ==="
IFS='
'
for wpis in $ZESTAW; do
    IFS=' '
    wrapper=${wpis%%|*}
    reszta=${wpis#*|}
    php_plik=${reszta%%|*}
    etykieta=${reszta##*|}

    # B1: brak interpretera -> kod 2, PHP nie wywolany
    przygotuj "${etykieta}nophp" "$wrapper" "$php_plik"
    STUB_EXIT=0 PHP_BIN="/nie/ma/takiego/php" \
        sh "$BAZA/${etykieta}nophp/scripts/cron/$wrapper" > "$BAZA/${etykieta}nophp/out.txt" 2>&1
    sprawdz "$etykieta: brak interpretera -> 2" "2" "$?"
    if grep -qF "brak interpretera" "$BAZA/${etykieta}nophp/out.txt"; then
        sprawdz "$etykieta: komunikat o interpreterze" "tak" "tak"
    else
        sprawdz "$etykieta: komunikat o interpreterze" "tak" "nie"
    fi

    # B2: brak pliku php -> kod 2, atrapa NIE uruchomiona
    przygotuj "${etykieta}nofile" "$wrapper" "$php_plik"
    rm -f "$BAZA/${etykieta}nofile/cron/$php_plik"
    wynik=$(uruchom "${etykieta}nofile" "$wrapper" 0)
    sprawdz "$etykieta: brak pliku php -> 2" "2" "$wynik"
    if [ -f "$BAZA/${etykieta}nofile/args.txt" ]; then
        sprawdz "$etykieta: atrapa NIE uruchomiona" "nie" "tak"
    else
        sprawdz "$etykieta: atrapa NIE uruchomiona" "nie" "nie"
    fi

    IFS='
'
done
IFS=' '

echo ""
echo "=== C. NIEZMIENNIKI SAMYCH PLIKOW ==="
IFS='
'
for wpis in $ZESTAW; do
    IFS=' '
    wrapper=${wpis%%|*}
    reszta=${wpis#*|}
    etykieta=${reszta##*|}
    plik="$ZRODLO/scripts/cron/$wrapper"

    # C1: LF, nie CRLF. Skrypt z CRLF nie uruchomi sie na Linuksie —
    # powloka szuka interpretera o nazwie "/bin/sh\r".
    if grep -q "$(printf '\r')" "$plik"; then
        sprawdz "$etykieta: konce linii LF" "tak" "nie"
    else
        sprawdz "$etykieta: konce linii LF" "tak" "tak"
    fi

    # C2: kod wyjscia propagowany przez exec, bez posrednika
    if grep -q "^exec \"\$PHP_BIN\" \"\$SKRYPT\" --apply$" "$plik"; then
        sprawdz "$etykieta: exec z --apply" "tak" "tak"
    else
        sprawdz "$etykieta: exec z --apply" "tak" "nie"
    fi

    # C3: zero logiki biznesowej — wrapper nie moze dotykac bazy ani obchodzic limitow
    if grep -qiE "mysql|SELECT |UPDATE |INSERT |SAFETY_LIMIT=|--force|--limit" "$plik"; then
        sprawdz "$etykieta: zero logiki biznesowej" "tak" "nie"
    else
        sprawdz "$etykieta: zero logiki biznesowej" "tak" "tak"
    fi

    IFS='
'
done
IFS=' '

echo ""
echo "=================================================="
echo "ZALICZONE: $zaliczone"
echo "BLEDY:     $bledy"
echo "=================================================="
rm -rf "$BAZA"
[ "$bledy" -eq 0 ] || exit 1
exit 0
