#!/bin/sh
#
# Test scripts/cron/build_until_no_work.sh
#
# Uruchomienie:  PHP_BIN=/sciezka/do/php sh tests/build_wrapper_test.sh
#
# ZERO dostępu do bazy, ZERO uruchomienia prawdziwego buildera.
# Każdy scenariusz dostaje własne, tymczasowe drzewo aplikacji:
#
#   <tmp>/<scenariusz>/scripts/cron/build_until_no_work.sh   <- KOPIA testowanego skryptu
#   <tmp>/<scenariusz>/cron/shoper_build_products.php        <- ATRAPA
#   <tmp>/<scenariusz>/logs/shoper_producers_map.json        <- per scenariusz
#
# Wrapper wylicza katalog aplikacji z własnego położenia, więc w atrapie drzewa
# działa dokładnie tak samo jak w produkcyjnym — bez żadnych przełączników
# testowych w kodzie produkcyjnym.

set -u

PHP_BIN="${PHP_BIN:-php}"
ZRODLO=$(cd "$(dirname "$0")/.." && pwd)
WRAPPER="$ZRODLO/scripts/cron/build_until_no_work.sh"
BAZA=$(mktemp -d 2>/dev/null || echo "${TMPDIR:-/tmp}/bwt.$$")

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

# Buduje drzewo atrapy. $1 = nazwa scenariusza, $2 = tryb atrapy, $3 = zawartosc mapy
#   zawartosc mapy:  ok | brak | pusty_plik | zly_json | pusta_mapa | bez_klucza
przygotuj() {
    scen="$1"; tryb="$2"; mapa="$3"
    kat="$BAZA/$scen"
    rm -rf "$kat"
    mkdir -p "$kat/scripts/cron" "$kat/cron" "$kat/logs"
    cp "$WRAPPER" "$kat/scripts/cron/build_until_no_work.sh"

    case "$mapa" in
        ok)          printf '%s' '{"map":{"36":"ABB","37":"Deye"}}' > "$kat/logs/shoper_producers_map.json" ;;
        brak)        : ;;
        pusty_plik)  : > "$kat/logs/shoper_producers_map.json" ;;
        zly_json)    printf '%s' '{"map":{"36":"ABB"' > "$kat/logs/shoper_producers_map.json" ;;
        pusta_mapa)  printf '%s' '{"map":{}}' > "$kat/logs/shoper_producers_map.json" ;;
        bez_klucza)  printf '%s' '{"generated_at":"2026-08-20"}' > "$kat/logs/shoper_producers_map.json" ;;
    esac

    # ATRAPA buildera: liczy wywolania w pliku i zachowuje sie wg STUB_MODE.
    cat > "$kat/cron/shoper_build_products.php" <<'PHPSTUB'
<?php
$licznik = __DIR__ . '/../logs/.stub_calls';
$n = is_file($licznik) ? (int) file_get_contents($licznik) : 0;
$n++;
file_put_contents($licznik, (string) $n);

$tryb = getenv('STUB_MODE') ?: 'never';

echo "MODE: refresh\nLAST_ID: 0\nPRODUCERS_MAP_FILE_EXISTS: 1\n";

// C5: zwykle wyjscie buildera zawierajace "LOCKED"/"NO_WORK" jako SUBSTRING
// (np. w nazwie/SKU produktu), NIE jako zakotwiczony marker. Iteracja przebiega
// normalnie (falls-through do DONE), wiec petla nie powinna sie falszywie zamknac.
if ($tryb === 'false_marker') { echo "PRODUKT 5116: opis ma slowo NO_WORK i LOCKED wewnatrz linii\n"; }
// Wariant tylko z substringiem NO_WORK (bez LOCKED): pod starym kodem case *NO_WORK*
// zapalilby sie, wiec ta sciezka niezaleznie dowodzi kotwicy NO_WORK.
if ($tryb === 'false_noword') { echo "PRODUKT 5116: opis ma slowo NO_WORK wewnatrz linii, bez markera\n"; }

if (strpos($tryb, 'locked') === 0) { echo "LOCKED\n"; exit(0); }

if (strpos($tryb, 'fail_at:') === 0 && $n === (int) substr($tryb, 8)) {
    echo "FATAL_ERROR: operacja przerwana. Szczegoly w pliku logu\n";
    exit(1);
}

if (strpos($tryb, 'delete_map_at:') === 0 && $n === (int) substr($tryb, 14)) {
    @unlink(__DIR__ . '/../logs/shoper_producers_map.json');
}

if (strpos($tryb, 'no_work_at:') === 0 && $n >= (int) substr($tryb, 11)) {
    echo "NO_WORK_REFRESH (end reached)\nREFRESH_RESTARTED_FROM: 0\nDURATION_MS: 5\n";
    exit(0);
}

echo "DONE\nTOTAL_PRODUCTS: 50\nTOTAL_UPSERTS: 2\nTOTAL_SKIPS: 48\nTOTAL_STATUS_WRITES: 0\nDURATION_MS: 7\n";
exit(0);
PHPSTUB
}

uruchom() {
    scen="$1"; tryb="$2"
    STUB_MODE="$tryb" PHP_BIN="$PHP_BIN" sh "$BAZA/$scen/scripts/cron/build_until_no_work.sh" > "$BAZA/$scen/out.txt" 2>&1
    echo $?
}

wywolan() {
    f="$BAZA/$1/logs/.stub_calls"
    if [ -f "$f" ]; then cat "$f"; else echo 0; fi
}

zawiera() {
    if grep -qF "$2" "$BAZA/$1/out.txt"; then echo tak; else echo nie; fi
}

echo "=== A. SCIEZKA POPRAWNA ==="
przygotuj happy "no_work_at:3" ok
kod=$(uruchom happy "no_work_at:3")
sprawdz "A1 kod wyjscia 0"                  "0"    "$kod"
sprawdz "A2 builder wywolany 3 razy"        "3"    "$(wywolan happy)"
sprawdz "A3 podsumowanie o NO_WORK"         "tak"  "$(zawiera happy 'NO_WORK po 3 iteracjach')"
sprawdz "A4 zsumowane upserty (2 x 2)"      "tak"  "$(zawiera happy 'upsertow=4')"
sprawdz "A5 status_writes zsumowane"        "tak"  "$(zawiera happy 'status_writes=0')"
# W3: przy sukcesie NIE pokazujemy pelnego wyjscia buildera
sprawdz "A6 brak pelnego wyjscia buildera"  "nie"  "$(zawiera happy 'TOTAL_SKIPS')"

echo ""
echo "=== B. PRECHECK MAPY — cztery tryby awarii ==="
for para in "brak:B1 brak pliku" "pusty_plik:B2 plik 0 B" "zly_json:B3 niepoprawny JSON" "pusta_mapa:B4 pusta mapa" "bez_klucza:B5 brak klucza map"; do
    mapa=${para%%:*}; opis=${para#*:}
    przygotuj "$mapa" "no_work_at:1" "$mapa"
    kod=$(uruchom "$mapa" "no_work_at:1")
    sprawdz "$opis -> kod 3"                        "3"    "$kod"
    sprawdz "$opis -> builder NIE uruchomiony"      "0"    "$(wywolan "$mapa")"
    sprawdz "$opis -> komunikat o nieuruchomieniu"  "tak"  "$(zawiera "$mapa" 'builder NIE zostal uruchomiony')"
done

echo ""
echo "=== C. MAPA ZNIKA W TRAKCIE PETLI (poprawka: precheck przed KAZDA iteracja) ==="
przygotuj znika "delete_map_at:2" ok
kod=$(uruchom znika "delete_map_at:2")
sprawdz "C1 kod wyjscia 3"                        "3"    "$kod"
# atrapa kasuje mape podczas 2. wywolania; 3. iteracja ma sie NIE odbyc
sprawdz "C2 builder wywolany dokladnie 2 razy"    "2"    "$(wywolan znika)"
sprawdz "C3 STOP przed iteracja 3"                "tak"  "$(zawiera znika 'STOP przed iteracja 3')"
sprawdz "C4 wskazano brak pliku"                  "tak"  "$(zawiera znika 'brak pliku')"

echo ""
echo "=== D. BLAD BUILDERA ==="
przygotuj blad "fail_at:2" ok
kod=$(uruchom blad "fail_at:2")
sprawdz "D1 kod wyjscia propagowany (1)"          "1"    "$kod"
sprawdz "D2 builder wywolany 2 razy"              "2"    "$(wywolan blad)"
# W3: pelne wyjscie POKAZUJEMY wylacznie przy bledzie
sprawdz "D3 pelne wyjscie pokazane"               "tak"  "$(zawiera blad 'pelne wyjscie iteracji 2')"
sprawdz "D4 tresc bledu buildera widoczna"        "tak"  "$(zawiera blad 'FATAL_ERROR')"

echo ""
echo "=== E. LOCKED ==="
przygotuj locked "locked" ok
kod=$(uruchom locked "locked")
sprawdz "E1 kod wyjscia 0"                        "0"    "$kod"
sprawdz "E2 builder wywolany raz"                 "1"    "$(wywolan locked)"
sprawdz "E3 komunikat o LOCKED"                   "tak"  "$(zawiera locked 'LOCKED na iteracji 1')"

echo ""
echo "=== F. WYCZERPANY MAX_ITER ==="
przygotuj maxiter "never" ok
kod=$(uruchom maxiter "never")
sprawdz "F1 kod wyjscia 4"                        "4"    "$kod"
sprawdz "F2 dokladnie MAX_ITER wywolan"           "40"   "$(wywolan maxiter)"
sprawdz "F3 komunikat o wyczerpaniu"              "tak"  "$(zawiera maxiter 'wyczerpano MAX_ITER=40')"
sprawdz "F4 ostrzezenie przed podniesieniem"      "tak"  "$(zawiera maxiter 'NIE powod do podniesienia limitu')"

echo ""
echo "=== G. BRAMKI SRODOWISKA ==="
przygotuj brakbuildera "never" ok
rm -f "$BAZA/brakbuildera/cron/shoper_build_products.php"
kod=$(uruchom brakbuildera "never")
sprawdz "G1 brak pliku buildera -> kod 2"         "2"    "$kod"
sprawdz "G2 komunikat o braku buildera"           "tak"  "$(zawiera brakbuildera 'brak pliku buildera')"

przygotuj zlyphp "never" ok
STUB_MODE=never PHP_BIN="/nie/ma/takiego/php" sh "$BAZA/zlyphp/scripts/cron/build_until_no_work.sh" > "$BAZA/zlyphp/out.txt" 2>&1
kod=$?
sprawdz "G3 brak interpretera -> kod 2"           "2"    "$kod"
sprawdz "G4 komunikat o interpreterze"            "tak"  "$(zawiera zlyphp 'brak interpretera')"

echo ""
echo "=== H. NIEZMIENNIKI SAMEGO SKRYPTU ==="
if grep -q "^MAX_ITER=40" "$WRAPPER"; then echo "  PASS  H1 MAX_ITER=40"; zaliczone=$((zaliczone+1)); else echo "  FAIL  H1 MAX_ITER"; bledy=$((bledy+1)); fi
if grep -q "precheck_mapy" "$WRAPPER"; then echo "  PASS  H2 precheck istnieje"; zaliczone=$((zaliczone+1)); else echo "  FAIL  H2"; bledy=$((bledy+1)); fi
# precheck MUSI byc wewnatrz petli, nie przed nia
if awk '/^while \[ "\$iteracja"/{w=1} w&&/precheck_mapy/{found=1} END{exit !found}' "$WRAPPER"; then
    echo "  PASS  H3 precheck WEWNATRZ petli"; zaliczone=$((zaliczone+1))
else
    echo "  FAIL  H3 precheck poza petla"; bledy=$((bledy+1))
fi
if grep -q "CronLock" "$WRAPPER" && ! grep -q "GET_LOCK" "$WRAPPER"; then echo "  PASS  H4 brak wlasnej blokady (W4)"; zaliczone=$((zaliczone+1)); else echo "  FAIL  H4"; bledy=$((bledy+1)); fi

echo ""
echo "=== I. FALSZYWE MARKERY W ZWYKLYM WYJSCIU (C5) ==="
# Builder zwraca zwykle wyjscie z substringiem LOCKED/NO_WORK (nie-marker) przez
# wszystkie iteracje. Poprawny wrapper NIE moze tego uznac za marker: ma dojsc
# do MAX_ITER (kod 4), a nie zakonczyc sie falszywym sukcesem po 1 iteracji.
# Wariant z LOCKED (poisoned output zawiera tez slowo LOCKED) dowodzi kotwicy LOCKED:
przygotuj falszywe "false_marker" ok
kod=$(uruchom falszywe "false_marker")
sprawdz "I1 substring LOCKED NIE konczy sukcesem -> MAX_ITER kod 4"          "4"    "$kod"
sprawdz "I2 builder wywolany MAX_ITER=40 razy (bez falszywego STOP)"         "40"   "$(wywolan falszywe)"
sprawdz "I3 brak falszywego komunikatu LOCKED"                               "nie"  "$(zawiera falszywe 'LOCKED na iteracji')"
# Wariant tylko z NO_WORK (bez LOCKED) dowodzi NIEZALEZNIE kotwicy NO_WORK
# (pod starym case *NO_WORK* ta sciezka dala by falszywy exit 0 po 1 iteracji):
przygotuj falszywenw "false_noword" ok
kod=$(uruchom falszywenw "false_noword")
sprawdz "I4 substring NO_WORK (bez LOCKED) NIE konczy sukcesem -> kod 4"     "4"    "$kod"
sprawdz "I5 builder wywolany 40 razy"                                        "40"   "$(wywolan falszywenw)"
sprawdz "I6 brak falszywego podsumowania NO_WORK"                            "nie"  "$(zawiera falszywenw 'NO_WORK po')"

echo ""
echo "=== J. KONTRAKT MARKEROW PO STRONIE BUILDERA (C5) ==="
# Po C5 wrapper wymaga DOKLADNYCH markerow. Jesli builder je przemianuje, rozjazd
# ma wyjsc TU, a nie po 40 przebiegach na hostingu. Test greppuje realny builder.
BUILDER_REAL="$ZRODLO/cron/shoper_build_products.php"
if [ -f "$BUILDER_REAL" ] && grep -q 'echo "LOCKED' "$BUILDER_REAL"; then echo "  PASS  J1 builder emituje marker LOCKED"; zaliczone=$((zaliczone+1)); else echo "  FAIL  J1 builder nie emituje LOCKED"; bledy=$((bledy+1)); fi
if [ -f "$BUILDER_REAL" ] && grep -q 'echo "NO_WORK_BUILD' "$BUILDER_REAL"; then echo "  PASS  J2 builder emituje NO_WORK_BUILD"; zaliczone=$((zaliczone+1)); else echo "  FAIL  J2 builder nie emituje NO_WORK_BUILD"; bledy=$((bledy+1)); fi
if [ -f "$BUILDER_REAL" ] && grep -q 'echo "NO_WORK_REFRESH' "$BUILDER_REAL"; then echo "  PASS  J3 builder emituje NO_WORK_REFRESH"; zaliczone=$((zaliczone+1)); else echo "  FAIL  J3 builder nie emituje NO_WORK_REFRESH"; bledy=$((bledy+1)); fi

echo ""
echo "=================================================="
echo "ZALICZONE: $zaliczone"
echo "BLEDY:     $bledy"
echo "=================================================="
rm -rf "$BAZA"
[ "$bledy" -eq 0 ] || exit 1
exit 0
