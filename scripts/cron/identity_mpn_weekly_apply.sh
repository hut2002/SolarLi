#!/bin/sh
#
# identity_mpn_weekly_apply.sh — wrapper dla cron/identity_mpn_run.php --apply (weekly, RAZ W TYGODNIU)
#
# POWÓD ISTNIENIA: zadanie CRON w dPanel przyjmuje ścieżkę skryptu, ale nie
# przyjmuje argumentów wywołania. Flagi muszą więc mieszkać w pliku.
# Panel woła ten plik przez /bin/bash, dlatego bit wykonywalny nie jest wymagany.
#
# CO URUCHAMIA: WYŁĄCZNIE produkty NEW (brak product_identity albo PENDING bez oceny)
# z zakresu profilu jelonek_pv (Allegro 322024), najwyżej LIMIT na przebieg.
# NIGDY tryb maintenance (REVERIFY / CHANGED) — ten jest wyłącznie ręczny i jawny.
# Dzień i godzina w dPanel: decyzja operatora (HUMAN_GATE przy deployu), poza oknem
# nocnego cyklu Shopera (plik logs/shoper_producers_map.json jest wtedy nadpisywany).
#
# CZEGO TEN SKRYPT NIE ROBI: nie ma logiki biznesowej, nie dotyka bazy, nie
# interpretuje wyniku. Podstawia interpreter i flagi, a kod wyjścia PHP propaguje
# BEZ ZMIANY — przez exec, więc powłoka nie stoi między cronem a skryptem.
#
# Kody wyjścia:
#   2  błąd środowiska: brak interpretera albo brak pliku PHP (albo konfiguracja PHP)
#   *  kod wyjścia skryptu PHP bez zmiany (0 OK / LOCKED, 1 błąd, 3 przebieg niepełny — retry za tydzień)

set -u

PHP_BIN="${PHP_BIN:-/usr/bin/php82}"

# Safety cap NOWYCH produktów na jeden przebieg (nie liczba produktów przeliczanych od nowa).
LIMIT=100
PROFILE=jelonek_pv

# Katalog aplikacji wyliczany z położenia skryptu: scripts/cron/ -> dwa poziomy w górę.
APP_DIR=$(cd "$(dirname "$0")/../.." && pwd) || exit 2

SKRYPT="$APP_DIR/cron/identity_mpn_run.php"

if [ ! -x "$PHP_BIN" ] && ! command -v "$PHP_BIN" >/dev/null 2>&1; then
    echo "IDENTITY_WRAPPER: STOP — brak interpretera: $PHP_BIN"
    exit 2
fi
if [ ! -f "$SKRYPT" ]; then
    echo "IDENTITY_WRAPPER: STOP — brak pliku: $SKRYPT"
    exit 2
fi

exec "$PHP_BIN" "$SKRYPT" --apply --limit="$LIMIT" --profile="$PROFILE"
