#!/bin/sh
#
# reconcile_orphan_apply.sh — wrapper dla cron/shoper_reconcile_orphan_products.php --apply
#
# POWÓD ISTNIENIA: zadanie CRON w dPanel przyjmuje ścieżkę skryptu, ale nie
# przyjmuje argumentów wywołania. Flaga --apply musi więc mieszkać w pliku.
# Panel woła ten plik przez /bin/bash, dlatego bit wykonywalny nie jest wymagany.
#
# CZEGO TEN SKRYPT NIE ROBI: nie ma logiki biznesowej, nie dotyka bazy,
# nie interpretuje wyniku reconcilera, nie zmienia i nie obchodzi limitów
# bezpieczeństwa. Ten reconciler ma SAFETY_LIMIT = 1 (decyzja operatora
# z 2026-08-20) — wrapper go NIE podnosi i nie obchodzi.
# Kod wyjścia PHP propaguje BEZ ZMIANY, przez exec.
#
# Kody wyjścia:
#   2  błąd środowiska: brak interpretera albo brak pliku PHP
#   *  kod wyjścia skryptu PHP, propagowany bez zmiany
#      (w szczególności 5 = STOP na limicie — zachowanie POPRAWNE,
#       nie jest powodem do podnoszenia progu)

set -u

PHP_BIN="${PHP_BIN:-/usr/bin/php82}"

# Katalog aplikacji wyliczany z położenia skryptu: scripts/cron/ -> dwa poziomy w górę.
APP_DIR=$(cd "$(dirname "$0")/../.." && pwd) || exit 2

SKRYPT="$APP_DIR/cron/shoper_reconcile_orphan_products.php"

if [ ! -x "$PHP_BIN" ] && ! command -v "$PHP_BIN" >/dev/null 2>&1; then
    echo "RECONCILE_WRAPPER: STOP — brak interpretera: $PHP_BIN"
    exit 2
fi
if [ ! -f "$SKRYPT" ]; then
    echo "RECONCILE_WRAPPER: STOP — brak pliku: $SKRYPT"
    exit 2
fi

exec "$PHP_BIN" "$SKRYPT" --apply
