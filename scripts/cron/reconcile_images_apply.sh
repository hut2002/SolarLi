#!/bin/sh
#
# reconcile_images_apply.sh — wrapper dla cron/shoper_reconcile_product_images.php --apply
#
# POWÓD ISTNIENIA: zadanie CRON w dPanel przyjmuje ścieżkę skryptu, ale nie
# przyjmuje argumentów wywołania. Flaga --apply musi więc mieszkać w pliku.
# Panel woła ten plik przez /bin/bash, dlatego bit wykonywalny nie jest wymagany.
#
# CZEGO TEN SKRYPT NIE ROBI: nie ma logiki biznesowej, nie dotyka bazy,
# nie interpretuje wyniku reconcilera, nie zmienia i nie obchodzi limitów
# bezpieczeństwa (D5 / SAFETY_LIMIT). Podstawia interpreter i flagę,
# a kod wyjścia PHP propaguje BEZ ZMIANY — przez exec, więc powłoka
# nie stoi między cronem a skryptem.
#
# Kody wyjścia:
#   2  błąd środowiska: brak interpretera albo brak pliku PHP
#   *  kod wyjścia skryptu PHP, propagowany bez zmiany
#      (w szczególności 5 = STOP na limicie D5 — zachowanie POPRAWNE,
#       nie jest powodem do podnoszenia progu)

set -u

PHP_BIN="${PHP_BIN:-/usr/bin/php82}"

# Katalog aplikacji wyliczany z położenia skryptu: scripts/cron/ -> dwa poziomy w górę.
APP_DIR=$(cd "$(dirname "$0")/../.." && pwd) || exit 2

SKRYPT="$APP_DIR/cron/shoper_reconcile_product_images.php"

if [ ! -x "$PHP_BIN" ] && ! command -v "$PHP_BIN" >/dev/null 2>&1; then
    echo "RECONCILE_WRAPPER: STOP — brak interpretera: $PHP_BIN"
    exit 2
fi
if [ ! -f "$SKRYPT" ]; then
    echo "RECONCILE_WRAPPER: STOP — brak pliku: $SKRYPT"
    exit 2
fi

exec "$PHP_BIN" "$SKRYPT" --apply
