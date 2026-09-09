#!/bin/sh
#
# build_until_no_work.sh — wrapper dla cron/shoper_build_products.php
#
# Builder przetwarza jedną partię produktów na uruchomienie (build_products_limit).
# Pełny pass wymaga wielu uruchomień. Ten wrapper wykonuje je w pętli i kończy
# NATYCHMIAST po NO_WORK, zamiast rozciągać cykl na dwadzieścia wpisów crona.
#
# CZEGO TEN SKRYPT NIE ROBI:
#   - nie ustawia pliku stanu buildera i nie wybiera trybu (build/refresh),
#   - nie przekazuje builderowi żadnych argumentów,
#   - nie dotyka bazy,
#   - nie zakłada własnej blokady — builder ma CronLock('shoper_build_products'),
#     więc druga instancja wrappera trafi na LOCKED przy pierwszej iteracji
#     i zakończy się bez pracy (decyzja W4).
#
# Kody wyjścia:
#   0  NO_WORK osiągnięty (pass domknięty) albo LOCKED (inna instancja pracuje)
#   2  błąd środowiska: brak interpretera albo brak pliku buildera
#   3  precheck mapy producentów nie przeszedł — patrz komentarz przy precheck()
#   4  wyczerpano MAX_ITER bez NO_WORK
#   *  kod wyjścia buildera, jeżeli zakończył się błędem (propagowany bez zmiany)

set -u

# --- Konfiguracja --------------------------------------------------------
#
# MAX_ITER = 40. Wyprowadzenie, nie liczba z sufitu:
#   produktów w products                855
#   build_products_limit                 50   (z config.php na hostingu)
#   minimalna liczba okien       ceil(855/50) = 18
#   zmierzone realnie                    20   (okna zachodzą na siebie, gdy partia
#                                              kończy się samymi skipami — znana
#                                              własność zapisu last_id, nie regresja)
#   zapas na wzrost katalogu            ~50%
#
# Twardy limit jest OBOWIĄZKOWY: bez niego błąd w logice postępu buildera
# ($totalUpserts > 0 jako jedyny warunek zapisu last_id) dałby w cronie
# pętlę nieskończoną. Przy zmianie build_products_limit ta liczba powinna
# zmaleć proporcjonalnie.
MAX_ITER=40

PHP_BIN="${PHP_BIN:-/usr/bin/php82}"

# Katalog aplikacji wyliczany z położenia skryptu: scripts/cron/ -> dwa poziomy w górę.
APP_DIR=$(cd "$(dirname "$0")/../.." && pwd) || exit 2

BUILDER="$APP_DIR/cron/shoper_build_products.php"
MAP_FILE="$APP_DIR/logs/shoper_producers_map.json"

# --- Bramki środowiska ---------------------------------------------------
if [ ! -x "$PHP_BIN" ] && ! command -v "$PHP_BIN" >/dev/null 2>&1; then
    echo "BUILD_WRAPPER: STOP — brak interpretera: $PHP_BIN"
    exit 2
fi
if [ ! -f "$BUILDER" ]; then
    echo "BUILD_WRAPPER: STOP — brak pliku buildera: $BUILDER"
    exit 2
fi

# --- Precheck mapy producentów -------------------------------------------
#
# WYKONYWANY PRZED KAŻDĄ ITERACJĄ, nie raz na starcie. Powód jest konkretny:
# plik może zniknąć albo zostać uszkodzony w trakcie pętli (równoległy
# shoper_fetch_producers.php nadpisuje go przez file_put_contents), a pojedyncza
# kontrola na wejściu tego nie wychwyci.
#
# Dlaczego to w ogóle jest bramką: cron/shoper_build_products.php przy braku mapy
# NIE zgłasza błędu. Ustawia $producersMap = [], przez co KAŻDY produkt dostaje
# brand_name = 'Solarli' przez fallback_solarli_no_producer. Zmienia to source_hash
# i wymusza przebudowę — czyli po cichu nadpisuje markę wszystkim produktom,
# które mają prawdziwego producenta. Zmierzone 2026-08-20: dotyczy 16 produktów
# przy 46-wpisowej mapie i sięgnęłoby 215 przy mapie pustej.
#
# Sprawdzamy cztery rzeczy, bo każda zawodzi inaczej: brak pliku, plik zerowy,
# niepoprawny JSON (przerwany zapis), poprawny JSON z pustą mapą.
precheck_mapy() {
    if [ ! -f "$MAP_FILE" ]; then
        echo "  brak pliku: $MAP_FILE"
        return 1
    fi
    if [ ! -s "$MAP_FILE" ]; then
        echo "  plik ma zerowy rozmiar: $MAP_FILE"
        return 1
    fi
    "$PHP_BIN" -r '
        $f = $argv[1];
        $tresc = @file_get_contents($f);
        if ($tresc === false) { fwrite(STDERR, "  nie udalo sie odczytac pliku"); exit(1); }
        $j = json_decode($tresc, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            fwrite(STDERR, "  niepoprawny JSON: " . json_last_error_msg());
            exit(1);
        }
        if (!isset($j["map"]) || !is_array($j["map"])) {
            fwrite(STDERR, "  brak klucza \"map\" albo nie jest tablica");
            exit(1);
        }
        if (count($j["map"]) === 0) {
            fwrite(STDERR, "  mapa producentow jest PUSTA");
            exit(1);
        }
        exit(0);
    ' "$MAP_FILE" 2>&1 || return 1

    return 0
}

# --- Pętla ---------------------------------------------------------------
iteracja=0
suma_upsertow=0
suma_status_writes=0

while [ "$iteracja" -lt "$MAX_ITER" ]; do
    iteracja=$((iteracja + 1))

    if ! wynik_prechecku=$(precheck_mapy); then
        echo "BUILD_WRAPPER: STOP przed iteracja $iteracja — precheck mapy producentow nie przeszedl"
        echo "$wynik_prechecku"
        echo "BUILD_WRAPPER: builder NIE zostal uruchomiony. Uruchom shoper_fetch_producers.php."
        exit 3
    fi

    wyjscie=$("$PHP_BIN" "$BUILDER" 2>&1)
    kod=$?

    if [ "$kod" -ne 0 ]; then
        echo "BUILD_WRAPPER: STOP na iteracji $iteracja — builder zakonczyl sie kodem $kod"
        echo "--- pelne wyjscie iteracji $iteracja ---"
        echo "$wyjscie"
        exit "$kod"
    fi

    # Marker LOCKED buildera to CALA linia "LOCKED" (cron/shoper_build_products.php:68).
    # Dopasowanie kotwiczymy do poczatku i konca linii, zeby przypadkowy tekst
    # zawierajacy "LOCKED" w zwyklym wyjsciu (np. nazwa/SKU produktu) nie dawal
    # falszywego sukcesu. Wzorzec jak przy licznikach nizej (sed z kotwica ^).
    if printf '%s\n' "$wyjscie" | grep -q '^LOCKED$'; then
        echo "BUILD_WRAPPER: LOCKED na iteracji $iteracja — inna instancja buildera pracuje. Koniec bez pracy."
        exit 0
    fi

    # Akumulacja licznikow. Sciezka NO_WORK konczy sie PRZED ich wypisaniem,
    # wiec przy ostatniej iteracji tych linii po prostu nie ma — grep zwroci pusto.
    u=$(echo "$wyjscie" | sed -n 's/^TOTAL_UPSERTS: //p')
    s=$(echo "$wyjscie" | sed -n 's/^TOTAL_STATUS_WRITES: //p')
    [ -n "${u:-}" ] && suma_upsertow=$((suma_upsertow + u))
    [ -n "${s:-}" ] && suma_status_writes=$((suma_status_writes + s))

    # Markery NO_WORK to linie zaczynajace sie od "NO_WORK_BUILD"/"NO_WORK_REFRESH"
    # (cron/shoper_build_products.php:158,163). Kotwica na poczatek linii chroni
    # przed przypadkowym "NO_WORK" w zwyklym wyjsciu buildera.
    if printf '%s\n' "$wyjscie" | grep -qE '^NO_WORK_(BUILD|REFRESH)'; then
        echo "BUILD_WRAPPER: OK — NO_WORK po $iteracja iteracjach; upsertow=$suma_upsertow, status_writes=$suma_status_writes"
        exit 0
    fi
done

echo "BUILD_WRAPPER: STOP — wyczerpano MAX_ITER=$MAX_ITER bez NO_WORK; upsertow=$suma_upsertow, status_writes=$suma_status_writes"
echo "BUILD_WRAPPER: to sygnal problemu z postepem buildera, a NIE powod do podniesienia limitu."
exit 4
