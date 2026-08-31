#!/bin/sh
#
# Test QR-B — GLOBAL TASK REGISTRY (scripts/registry/task_registry.sh).
#
# Uruchomienie:  sh tests/task_registry_test.sh
#
# ZERO dostepu do bazy, ZERO API, ZERO sieci, ZERO commitow w prawdziwym repo.
# Caly test zyje w TYMCZASOWYM repozytorium Git, ktore ma trzy worktree:
#
#   <tmp>/repo   worktree glowny        (galaz master/main)
#   <tmp>/wt2    worktree podlaczony    (galaz galaz2)
#   <tmp>/wt3    worktree DETACHED HEAD (nigdy nie dostanie niczego przez merge)
#
# Trzeci worktree jest w tescie nieprzypadkowo: to on jest odpowiednikiem
# `SolarLi-readonly` i to on rozstrzyga, czy rejestr faktycznie jest wspolny,
# czy tylko wspolny "na tej samej galezi".
#
# PRAWDZIWY rejestr stacji NIE JEST DOTYKANY. Skrypt wyznacza katalog rejestru
# z `git rev-parse --git-common-dir` w katalogu biezacym, wiec uruchomienie
# z tymczasowego repo trafia wylacznie w tymczasowe repo. Kontrolujemy to jawna
# asercja na sciezce NA POCZATKU i osobna asercja NA KONCU przebiegu.
#
# UWAGA na przyszlosc: petle MUSZA byc "for" / "while ... done < plik", nie
# "echo ... | while". Potok tworzy podpowloke, w ktorej liczniki asercji
# przepadaja, a test konczy sie falszywym PASS niezaleznie od wyniku.
#
# `./` w `cd "./$(dirname "$0")/.."` NIE JEST ozdobne: POSIX pomija CDPATH
# tylko dla operandow zaczynajacych sie od "/", "./" albo "../". Bez tego
# prefiksu `cd` moglby trafic w CDPATH i wypisac obcy katalog na stdout.

set -u

ZRODLO=$(cd "./$(dirname "$0")/.." && pwd) || exit 2
SKRYPT="$ZRODLO/scripts/registry/task_registry.sh"
HOOK="$ZRODLO/scripts/githooks/pre-commit.sh"

[ -f "$SKRYPT" ] || { echo "BRAK: $SKRYPT" >&2; exit 2; }
[ -f "$HOOK" ]   || { echo "BRAK: $HOOK" >&2; exit 2; }

# Rejestr PRAWDZIWEJ stacji — zapamietany, zeby na koncu udowodnic, ze test
# go nie utworzyl. `|| true`: poza repozytorium Gita to po prostu nie zadziala.
REJESTR_STACJI=$( (cd "$ZRODLO" && sh "$SKRYPT" path) 2>/dev/null || echo "" )
if [ -n "$REJESTR_STACJI" ] && [ -e "$REJESTR_STACJI" ]; then
    STACJA_PRZED=ISTNIAL
else
    STACJA_PRZED=BRAK
fi

BAZA=$(mktemp -d 2>/dev/null || echo "${TMPDIR:-/tmp}/trt.$$")
[ -d "$BAZA" ] || { echo "nie mozna utworzyc katalogu tymczasowego" >&2; exit 2; }

REPO="$BAZA/repo"
WT2="$BAZA/wt2"
WT3="$BAZA/wt3"
OUT="$BAZA/out.txt"
ERR="$BAZA/err.txt"

zaliczone=0
bledy=0
KOD=0

sprzatnij() {
    git -C "$REPO" worktree prune >/dev/null 2>&1
    rm -rf "$BAZA" >/dev/null 2>&1
}
trap sprzatnij EXIT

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

# Powloka, pod ktora uruchamiany jest TESTOWANY SKRYPT — nie ta, pod ktora
# dziala harness. Wczesniej bylo tu twarde `sh`, wiec przebieg pod `dash`
# zmienial wylacznie interpreter harnessu i NIE zwiekszal pokrycia skryptu
# ani o jedna sciezke. To ukrylo rozjazd zalezny od powloki (blocker B2).
#   sh tests/task_registry_test.sh
#   POWLOKA=dash sh tests/task_registry_test.sh
POWLOKA=${POWLOKA:-sh}

# $1 = katalog roboczy, reszta = argumenty skryptu. Wynik w $KOD, $OUT, $ERR.
uruchom() {
    _kat=$1; shift
    ( cd "$_kat" && "$POWLOKA" "$SKRYPT" "$@" ) > "$OUT" 2> "$ERR"
    KOD=$?
}

# Pelen zestaw pol dla `register`. Skraca scenariusze i sprawia, ze dodanie
# pola nie wymaga poprawki w kilkunastu miejscach.
zarejestruj() {
    _kat=$1; _id=$2; _owner=$3; _base=$4; _wt=$5; _br=$6
    _mode=$7; _scope=$8; _shared=$9; shift 9
    _status=$1; _dep=$2
    uruchom "$_kat" register --task-id "$_id" --owner "$_owner" \
        --approved-base "$_base" --worktree "$_wt" --branch "$_br" \
        --mode "$_mode" --scope "$_scope" --shared-files "$_shared" \
        --status "$_status" --dependencies "$_dep"
}

ma_linie() {
    if grep -qxF -- "$2" "$1" 2>/dev/null; then echo TAK; else echo NIE; fi
}

ma_wzorzec() {
    if grep -qF -- "$2" "$1" 2>/dev/null; then echo TAK; else echo NIE; fi
}

istnieje() {
    if [ -e "$1" ]; then echo TAK; else echo NIE; fi
}

wartosc_pola() {
    sed -n "s/^$2: //p" "$1" 2>/dev/null | head -1
}

# =========================================================================
echo ""
echo "== PRZYGOTOWANIE TYMCZASOWEGO REPOZYTORIUM =="

git init -q "$REPO" >/dev/null 2>&1 || { echo "git init nieudany" >&2; exit 2; }
git -C "$REPO" config user.email "test@example.invalid"
git -C "$REPO" config user.name  "Test QR-B"
git -C "$REPO" config commit.gpgsign false
echo "start" > "$REPO/a.txt"
git -C "$REPO" add a.txt >/dev/null 2>&1
git -C "$REPO" commit -qm "init" >/dev/null 2>&1 || { echo "commit nieudany" >&2; exit 2; }
git -C "$REPO" worktree add -q -b galaz2 "$WT2" >/dev/null 2>&1 \
    || { echo "worktree add nieudany" >&2; exit 2; }
git -C "$REPO" worktree add -q --detach "$WT3" >/dev/null 2>&1 \
    || { echo "worktree add --detach nieudany" >&2; exit 2; }

# Dowod, ze wt3 jest faktycznie w detached HEAD — bez tego caly punkt 2
# testowalby cos slabszego, niz deklaruje.
_glowa=$(git -C "$WT3" symbolic-ref -q HEAD 2>/dev/null; echo "kod=$?")
sprawdz "wt3 jest w detached HEAD" "kod=1" "$_glowa"

COMMON=$(git -C "$REPO" rev-parse --path-format=absolute --git-common-dir) \
    || { echo "nie mozna ustalic common-dir" >&2; exit 2; }
OCZEKIWANY_REJESTR="$COMMON/solarli-task-registry"

# =========================================================================
echo ""
echo "== 0. LIST NA PUSTYM REJESTRZE (przed jakimkolwiek zapisem) =="

uruchom "$REPO" list
sprawdz "list bez katalogu rejestru — kod 0" "0" "$KOD"
sprawdz "list bez katalogu rejestru — komunikat" "TAK" "$(ma_wzorzec "$OUT" "rejestr pusty")"

uruchom "$REPO" path
P_REPO=$(cat "$OUT")
mkdir -p "$P_REPO/tasks"
uruchom "$REPO" list
sprawdz "list z pustym katalogiem tasks — kod 0" "0" "$KOD"
sprawdz "list z pustym katalogiem tasks — komunikat" "TAK" "$(ma_wzorzec "$OUT" "rejestr pusty")"
rm -rf "$P_REPO"

# =========================================================================
echo ""
echo "== 2. REJESTR JEST WSPOLNY TAM, GDZIE MA BYC WSPOLNY =="

uruchom "$REPO" path
sprawdz "path w worktree glownym — kod 0" "0" "$KOD"
P_REPO=$(cat "$OUT")
uruchom "$WT2" path
P_WT2=$(cat "$OUT")
uruchom "$WT3" path
P_WT3=$(cat "$OUT")

sprawdz "path identyczny: repo vs wt2" "$P_REPO" "$P_WT2"
sprawdz "path identyczny: repo vs wt3 (detached)" "$P_REPO" "$P_WT3"
sprawdz "path wskazuje katalog wspolny Gita" "$OCZEKIWANY_REJESTR" "$P_REPO"

# Uruchomienie z PODKATALOGU worktree. Lokalizacja rejestru jest tu cala stawka,
# a to jest jedyna galaz, w ktorej `--git-common-dir` moglby dac cos innego.
mkdir -p "$REPO/gleboko/glebiej"
uruchom "$REPO/gleboko/glebiej" path
sprawdz "path z podkatalogu worktree — kod 0" "0" "$KOD"
sprawdz "path z podkatalogu worktree — ta sama sciezka" "$P_REPO" "$(cat "$OUT")"
# Pusty katalog jest dla Gita niewidoczny, ale sprzatamy go i tak — sekcja 5
# opiera sie na czystym `git status`.
rm -rf "$REPO/gleboko"

# CDPATH: wariant `cd "$(git rev-parse --git-common-dir)"` przenosilby rejestr
# po cichu do katalogu Gita OBCEGO repozytorium i dopisywal nazwe katalogu
# na stdout. Domyslnie CDPATH jest puste, wiec bez tego scenariusza luka
# byla niewidoczna.
mkdir -p "$BAZA/pulapka/.git"
( cd "$REPO" && CDPATH="$BAZA/pulapka" sh "$SKRYPT" path ) > "$OUT" 2> "$ERR"
sprawdz "path przy ustawionym CDPATH — kod 0" "0" "$?"
sprawdz "path przy CDPATH — ta sama sciezka" "$P_REPO" "$(cat "$OUT")"
sprawdz "path przy CDPATH — DOKLADNIE jedna linia" "1" "$(wc -l < "$OUT" | tr -d ' ')"

# UWAGA NA FORME SCIEZEK. `git rev-parse --path-format=absolute` zwraca na tej
# stacji forme WINDOWS (`C:/...`), a `mktemp -d`, `pwd` i `find` — forme MSYS
# (`/tmp/...`). Porownanie prefiksem `"$BAZA"/*` dawaloby tu ZAWSZE wynik
# negatywny, czyli falszywy PASS w asercji o drzewie roboczym. Dlatego kazde
# porownanie sciezek trzyma sie JEDNEJ formy: albo obie z `git rev-parse`,
# albo obie z `pwd`.
sprawdz "rejestr testu NIE jest rejestrem prawdziwej stacji" "ROZNE" \
    "$(if [ "$P_REPO" = "$REJESTR_STACJI" ]; then echo TE_SAME; else echo ROZNE; fi)"

_w_drzewie=NIE
for _wt in "$REPO" "$WT2" "$WT3"; do
    # Korzen worktree w TEJ SAMEJ formie co $P_REPO.
    _top=$(git -C "$_wt" rev-parse --path-format=absolute --show-toplevel) || _top=""
    [ -n "$_top" ] || { echo "  FAIL  nie mozna ustalic toplevel dla $_wt"; bledy=$((bledy + 1)); continue; }
    case "$P_REPO" in
        "$_top"/.git/*) ;;
        "$_top"/*)      _w_drzewie=TAK ;;
    esac
done
sprawdz "rejestr NIE lezy w drzewie roboczym zadnego worktree" "NIE" "$_w_drzewie"

# Kontrola NEGATYWNA dla asercji wyzej: gdyby porownanie form bylo zepsute,
# petla nigdy by nie trafila i "NIE" bylo by wynikiem pustym, nie dowodem.
# Ten test sprawdza, ze prefiks `$_top/.git/` FAKTYCZNIE pasuje do $P_REPO.
_top_repo=$(git -C "$REPO" rev-parse --path-format=absolute --show-toplevel)
case "$P_REPO" in
    "$_top_repo"/.git/*) _trafia=TAK ;;
    *)                   _trafia=NIE ;;
esac
sprawdz "rejestr lezy pod .git korzenia worktree (kontrola negatywna)" "TAK" "$_trafia"

# =========================================================================
echo ""
echo "== 1. DWA TASKI SA JEDNOZNACZNIE ROZROZNIALNE =="

zarejestruj "$REPO" QRB-T1 koordynator-alfa \
    1111111111111111111111111111111111111111 repo master \
    READ-ONLY "scripts/registry" none CLAIMED none
sprawdz "register T1 — kod 0" "0" "$KOD"

zarejestruj "$WT2" QRB-T2 sesja-beta \
    2222222222222222222222222222222222222222 wt2 galaz2 \
    WRITE "cron/allegro_generate_offer_v2.php" "docs/00_CURRENT_STATE.md" \
    RUNNING "QRB-T1"
sprawdz "register T2 z innego worktree — kod 0" "0" "$KOD"

sprawdz "T1 ma wlasny plik" "TAK" "$(istnieje "$P_REPO/tasks/QRB-T1.task")"
sprawdz "T2 ma wlasny plik" "TAK" "$(istnieje "$P_REPO/tasks/QRB-T2.task")"

uruchom "$REPO" show --task-id QRB-T1
sprawdz "show T1 — owner alfa" "TAK" "$(ma_linie "$OUT" "owner: koordynator-alfa")"
sprawdz "show T1 — status CLAIMED" "TAK" "$(ma_linie "$OUT" "status: CLAIMED")"
sprawdz "show T1 — mode READ-ONLY" "TAK" "$(ma_linie "$OUT" "mode: READ-ONLY")"
uruchom "$REPO" show --task-id QRB-T2
sprawdz "show T2 — owner beta" "TAK" "$(ma_linie "$OUT" "owner: sesja-beta")"
sprawdz "show T2 — status RUNNING" "TAK" "$(ma_linie "$OUT" "status: RUNNING")"
sprawdz "show T2 — mode WRITE" "TAK" "$(ma_linie "$OUT" "mode: WRITE")"

uruchom "$WT3" list
sprawdz "list — kod 0" "0" "$KOD"
_ile=$(grep -c '^QRB-T' "$OUT")
sprawdz "list wypisuje DOKLADNIE dwa taski" "2" "$_ile"

zarejestruj "$WT2" QRB-T1 intruz \
    3333333333333333333333333333333333333333 wt2 galaz2 \
    WRITE x none RUNNING none
sprawdz "duplikat register — kod 1 (odmowa)" "1" "$KOD"
sprawdz "duplikat NIE nadpisal wpisu" "TAK" \
    "$(ma_linie "$P_REPO/tasks/QRB-T1.task" "owner: koordynator-alfa")"

# =========================================================================
echo ""
echo "== 2b. WIDOCZNOSC KRZYZOWA MIEDZY WORKTREE =="

uruchom "$WT3" show --task-id QRB-T1
sprawdz "wpis z repo widoczny z wt3 (detached) — kod 0" "0" "$KOD"
sprawdz "wpis z repo widoczny z wt3 — tresc" "TAK" "$(ma_linie "$OUT" "owner: koordynator-alfa")"

uruchom "$WT2" show --task-id QRB-T1
sprawdz "wpis z repo widoczny z wt2" "TAK" "$(ma_linie "$OUT" "owner: koordynator-alfa")"

uruchom "$REPO" show --task-id QRB-T2
sprawdz "wpis z wt2 widoczny w repo" "TAK" "$(ma_linie "$OUT" "owner: sesja-beta")"

uruchom "$WT3" update --task-id QRB-T2 --status PAUSED
sprawdz "update z wt3 (detached) — kod 0" "0" "$KOD"
uruchom "$REPO" show --task-id QRB-T2
sprawdz "update z wt3 widoczny w repo" "TAK" "$(ma_linie "$OUT" "status: PAUSED")"
sprawdz "update NIE zgubil pozostalych pol" "TAK" "$(ma_linie "$OUT" "owner: sesja-beta")"
sprawdz "update NIE zgubil approved_base" "TAK" \
    "$(ma_linie "$OUT" "approved_base: 2222222222222222222222222222222222222222")"
sprawdz "update NIE zgubil mode" "TAK" "$(ma_linie "$OUT" "mode: WRITE")"

# =========================================================================
echo ""
echo "== 3. OWNER / BASE / WORKTREE / SCOPE DA SIE ODTWORZYC =="

uruchom "$REPO" show --task-id QRB-T2
for _para in \
    "task_id: QRB-T2" \
    "owner: sesja-beta" \
    "approved_base: 2222222222222222222222222222222222222222" \
    "worktree: wt2" \
    "branch: galaz2" \
    "mode: WRITE" \
    "scope: cron/allegro_generate_offer_v2.php" \
    "shared_files: docs/00_CURRENT_STATE.md" \
    "status: PAUSED" \
    "dependencies: QRB-T1"
do
    sprawdz "show odtwarza pole [$_para]" "TAK" "$(ma_linie "$OUT" "$_para")"
done

# =========================================================================
echo ""
echo "== 4. STAN DOSTEPNY BEZ HISTORII ROZMOWY I BEZ NARZEDZIA =="

SUROWY="$P_REPO/tasks/QRB-T2.task"
sprawdz "surowy plik ma owner" "TAK" "$(ma_linie "$SUROWY" "owner: sesja-beta")"
sprawdz "surowy plik ma approved_base" "TAK" \
    "$(ma_linie "$SUROWY" "approved_base: 2222222222222222222222222222222222222222")"
sprawdz "surowy plik ma scope" "TAK" \
    "$(ma_linie "$SUROWY" "scope: cron/allegro_generate_offer_v2.php")"
sprawdz "surowy plik ma znacznik formatu" "TAK" "$(ma_linie "$SUROWY" "format: 2")"
sprawdz "README rejestru istnieje" "TAK" "$(istnieje "$P_REPO/README.txt")"
sprawdz "README opisuje format wpisu" "TAK" "$(ma_wzorzec "$P_REPO/README.txt" "task_id")"
sprawdz "README ostrzega przed sciezka absolutna w worktree" "TAK" \
    "$(ma_wzorzec "$P_REPO/README.txt" "NIE sciezka absolutna")"

# README NIE MOZE byc przepisywany przy kazdym zapisie: starsza wersja skryptu
# z innej galezi cofalaby opis formatu do swojej wersji.
echo "ZNACZNIK-RECZNY" >> "$P_REPO/README.txt"
uruchom "$REPO" update --task-id QRB-T1 --status RUNNING
sprawdz "update nie przepisuje istniejacego README" "TAK" \
    "$(ma_wzorzec "$P_REPO/README.txt" "ZNACZNIK-RECZNY")"

# created_at: porownanie WARTOSCI przed i po update, nie samej obecnosci linii.
# Liczenie linii przechodzilo takze dla wartosci PUSTEJ.
CA_PRZED=$(wartosc_pola "$P_REPO/tasks/QRB-T1.task" created_at)
uruchom "$REPO" update --task-id QRB-T1 --status PAUSED
CA_PO=$(wartosc_pola "$P_REPO/tasks/QRB-T1.task" created_at)
UA_PO=$(wartosc_pola "$P_REPO/tasks/QRB-T1.task" updated_at)
sprawdz "created_at jest niepuste" "TAK" "$(if [ -n "$CA_PRZED" ]; then echo TAK; else echo NIE; fi)"
sprawdz "created_at NIE zmienia sie przy update" "$CA_PRZED" "$CA_PO"
sprawdz "updated_at ma ksztalt UTC ISO-8601" "TAK" \
    "$(case "$UA_PO" in ????-??-??T??:??:??Z) echo TAK ;; *) echo NIE ;; esac)"
# ISO-8601 sortuje sie leksykograficznie, wiec to jest realne porownanie czasu.
# `sort`, nie `[ a \< b ]` — operator `<` w `test` nie jest POSIX i nie ma go
# w dash, wiec asercja przechodzilaby tylko pod bashem.
_najwczesniejszy=$(printf '%s\n%s\n' "$CA_PO" "$UA_PO" | LC_ALL=C sort | head -1)
sprawdz "updated_at nie jest wczesniejsze niz created_at" "$CA_PO" "$_najwczesniejszy"

# =========================================================================
echo ""
echo "== 4b. WPIS USZKODZONY NIE UKRYWA POZOSTALYCH (list tolerancyjny) =="

# Nazwa sortuje sie PRZED zdrowymi wpisami — inaczej scenariusz nie dotknalby
# problemu, bo glob idzie alfabetycznie.
USZKODZONY="$P_REPO/tasks/AAA-URWANY.task"
: > "$USZKODZONY"
uruchom "$REPO" list
sprawdz "list z wpisem urwanym — kod 1 (sygnalizuje problem)" "1" "$KOD"
sprawdz "list nadal pokazuje zdrowy QRB-T1" "TAK" "$(ma_wzorzec "$OUT" "QRB-T1")"
sprawdz "list nadal pokazuje zdrowy QRB-T2" "TAK" "$(ma_wzorzec "$OUT" "QRB-T2")"
sprawdz "list nazywa wpis urwany" "TAK" "$(ma_wzorzec "$OUT" "?NIEOBSLUGIWANY-FORMAT")"
sprawdz "list podaje sciezke odzysku" "TAK" "$(ma_wzorzec "$ERR" "usun plik recznie")"

uruchom "$REPO" update --task-id AAA-URWANY --status RUNNING
sprawdz "update wpisu urwanego — kod 1 (odmowa, nie awaria)" "1" "$KOD"
sprawdz "update wpisu urwanego NIE nadpisal go" "0" "$(wc -c < "$USZKODZONY" | tr -d ' ')"
rm -f "$USZKODZONY"

# Wpis z NOWSZEGO formatu: komunikat ma mowic o FORMACIE, nie o nieznanym polu.
# Odwrotna kolejnosc kontroli czynila negocjacje wersji martwa.
#
# QR-C: numer musi byc WYZSZY NIZ NAJWYZSZY OBSLUGIWANY. Wczesniej stalo tu
# `2`, bo `2` bylo wtedy przyszloscia; od QR-C `2` jest formatem BIEZACYM,
# wiec scenariusz przestal opisywac przyszlosc i zaczal opisywac norme.
# Przy kazdym kolejnym podbiciu FORMAT ten numer trzeba podniesc razem z nim —
# inaczej test po cichu przestanie sprawdzac to, po co powstal.
PRZYSZLY="$P_REPO/tasks/AAB-PRZYSZLY.task"
printf 'format: 3\ntask_id: AAB-PRZYSZLY\nnowe_pole: x\n' > "$PRZYSZLY"
uruchom "$REPO" list
sprawdz "list z wpisem format:3 — kod 1" "1" "$KOD"
sprawdz "list mowi o FORMACIE, nie o nieznanym polu" "TAK" \
    "$(ma_wzorzec "$OUT" "?NIEOBSLUGIWANY-FORMAT")"
sprawdz "list z wpisem format:3 nadal pokazuje QRB-T1" "TAK" "$(ma_wzorzec "$OUT" "QRB-T1")"
uruchom "$REPO" update --task-id AAB-PRZYSZLY --status RUNNING
sprawdz "update wpisu format:3 — kod 1 (odmowa)" "1" "$KOD"
sprawdz "update wpisu format:3 — komunikat o formacie" "TAK" \
    "$(ma_wzorzec "$ERR" "nieobslugiwanym formacie")"
rm -f "$PRZYSZLY"

# Wpis w obslugiwanym formacie, ale z polem nieznanym TEJ wersji skryptu.
NIEZNANE="$P_REPO/tasks/AAC-NIEZNANE.task"
printf 'format: 1\ntask_id: AAC-NIEZNANE\nstatus: RUNNING\npole_z_przyszlosci: y\n' > "$NIEZNANE"
uruchom "$REPO" list
sprawdz "list z nieznanym polem — kod 1" "1" "$KOD"
sprawdz "list nazywa nieznane pole" "TAK" "$(ma_wzorzec "$OUT" "?NIEZNANE-POLA")"
sprawdz "list z nieznanym polem nadal pokazuje QRB-T2" "TAK" "$(ma_wzorzec "$OUT" "QRB-T2")"
uruchom "$REPO" update --task-id AAC-NIEZNANE --status PAUSED
sprawdz "update z nieznanym polem — kod 1 (nie nadpisuje, zeby nie zgubic)" "1" "$KOD"
# `show` to `cat`, wiec musi dzialac takze na wpisie, ktorego `list` nie rozumie.
uruchom "$REPO" show --task-id AAC-NIEZNANE
sprawdz "show wpisu z nieznanym polem — kod 0 (czysty cat)" "0" "$KOD"
sprawdz "show wpisu z nieznanym polem — pelna tresc" "TAK" \
    "$(ma_linie "$OUT" "pole_z_przyszlosci: y")"
rm -f "$NIEZNANE"

# =========================================================================
echo ""
echo "== 4d. SPOJNOSC, CAVEAT I ODPORNOSC WYJSCIA 'list' =="

# CAVEAT o `mode` musi stac w WYJSCIU, nie tylko w naglowku i README — `list`
# jest jedyna powierzchnia czytana w momencie decyzji "czy ktos inny pisze".
uruchom "$REPO" list
sprawdz "list drukuje caveat o mode" "TAK" "$(ma_wzorzec "$OUT" "DEKLARACJA sesji, NIE serializacja")"
sprawdz "list caveat wskazuje nocnego writera" "TAK" "$(ma_wzorzec "$OUT" "nocny writer")"
sprawdz "list caveat odsyla do dwoch pytan" "TAK" "$(ma_wzorzec "$OUT" "DWOCH osobnych pytan")"

# Uszkodzenie SEMANTYCZNE: struktura poprawna, ale `list` pokazywalby wpis jako
# zdrowy, mimo ze zaden `show` ani `update` by go nie przyjal.
printf 'format: 1\ntask_id: INNY\nowner: o\napproved_base: b\nworktree: w\nbranch: br\nmode: READ-ONLY\nscope: s\nshared_files: none\nstatus: CLAIMED\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    > "$P_REPO/tasks/AAD-NIESPOJNY.task"
uruchom "$REPO" list
sprawdz "list wykrywa task_id niezgodny z nazwa pliku — kod 1" "1" "$KOD"
sprawdz "list oznacza wpis jako NIESPOJNY" "TAK" "$(ma_wzorzec "$OUT" "?NIESPOJNY:task_id!=nazwa-pliku")"
sprawdz "list NIE drukuje mylacego task_id z niespojnego wpisu" "NIE" \
    "$(ma_wzorzec "$OUT" "INNY	CLAIMED")"
sprawdz "list nadal pokazuje zdrowy QRB-T1" "TAK" "$(ma_wzorzec "$OUT" "QRB-T1")"
rm -f "$P_REPO/tasks/AAD-NIESPOJNY.task"

# Brak wymaganego pola: `list` mowilby "zdrowy", `update` odmawia.
printf 'format: 1\ntask_id: AAE-BRAKPOLA\nowner: o\napproved_base: b\nworktree: w\nbranch: br\nscope: s\nshared_files: none\nstatus: CLAIMED\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    > "$P_REPO/tasks/AAE-BRAKPOLA.task"
uruchom "$REPO" list
sprawdz "list wykrywa brak wymaganego pola — kod 1" "1" "$KOD"
sprawdz "list nazywa brakujace pole" "TAK" "$(ma_wzorzec "$OUT" "brak:mode")"
rm -f "$P_REPO/tasks/AAE-BRAKPOLA.task"

# Nazwy nieznanych kluczy ida z DYSKU, wiec omijaja `sprawdz_wartosc`.
# Bez filtra tabulator rozbija kolumny TSV, a ESC trafia na terminal sesji.
printf 'format: 1\ntask_id: AAF-ESC\nzly\tklucz\033[31m: x\n' > "$P_REPO/tasks/AAF-ESC.task"
uruchom "$REPO" list
sprawdz "list z nieznanym kluczem ze znakami sterujacymi — kod 1" "1" "$KOD"
sprawdz "list usuwa tabulator z nazwy nieznanego klucza" "TAK" "$(ma_wzorzec "$OUT" "zlyklucz")"
sprawdz "list nie przepuszcza ESC na terminal" "0" \
    "$(grep -c "$(printf '\033')" "$OUT")"
rm -f "$P_REPO/tasks/AAF-ESC.task"

# CRLF: README kaze naprawiac wpisy RECZNIE, a stacja jest windowsowa.
# Bez tolerancji CR plik z widocznym `format: 1` raportowalby sie jako
# NIEOBSLUGIWANY FORMAT — komunikat mylacy dokladnie tam, gdzie dokumentacja
# wysyla operatora.
printf 'format: 1\r\ntask_id: AAG-CRLF\r\nowner: o\r\napproved_base: b\r\nworktree: w\r\nbranch: br\r\nmode: WRITE\r\nscope: s\r\nshared_files: none\r\nstatus: RUNNING\r\ndependencies: none\r\ncreated_at: 2026-01-01T00:00:00Z\r\nupdated_at: 2026-01-01T00:00:00Z\r\n' \
    > "$P_REPO/tasks/AAG-CRLF.task"
uruchom "$REPO" list
sprawdz "list akceptuje wpis z CRLF — kod 0" "0" "$KOD"
sprawdz "list pokazuje wpis CRLF jako zdrowy" "TAK" "$(ma_wzorzec "$OUT" "AAG-CRLF	RUNNING	WRITE")"
uruchom "$REPO" update --task-id AAG-CRLF --status PAUSED
sprawdz "update wpisu z CRLF — kod 0" "0" "$KOD"
rm -f "$P_REPO/tasks/AAG-CRLF.task"

# Wszystkie wpisy uszkodzone naraz — strukturalnie ta sama sciezka, ale
# bez tego scenariusza galaz "same uszkodzone" nie byla nigdy wykonana.
mkdir -p "$BAZA/hold"
for _p in "$P_REPO"/tasks/*.task; do [ -e "$_p" ] && mv "$_p" "$BAZA/hold/"; done
: > "$P_REPO/tasks/ZZZ-PUSTY.task"
uruchom "$REPO" list
sprawdz "list gdy WSZYSTKIE wpisy uszkodzone — kod 1" "1" "$KOD"
sprawdz "list gdy wszystkie uszkodzone — nadal drukuje naglowek" "TAK" "$(ma_wzorzec "$OUT" "TASK_ID")"
sprawdz "list gdy wszystkie uszkodzone — nadal drukuje caveat" "TAK" \
    "$(ma_wzorzec "$OUT" "DEKLARACJA sesji")"
rm -f "$P_REPO/tasks/ZZZ-PUSTY.task"
for _p in "$BAZA"/hold/*.task; do [ -e "$_p" ] && mv "$_p" "$P_REPO/tasks/"; done

# --- B2: pozycja, ktorej NIE DA SIE otworzyc jako strumien -----------------
# Katalog `<cos>.task` przechodzil `[ -e ]` w petli i `[ -r ]` w `wczytaj_wpis`,
# a potem `read` zawodzil, `_linia` zostawalo NIEPRZYPISANE i `set -u` konczylo
# skrypt. Pod bashem `list` gubil WSZYSTKIE zdrowe wpisy; pod dash przechodzil.
# Nazwa sortuje sie PRZED zdrowymi, inaczej scenariusz nie dotknalby problemu.
mkdir -p "$P_REPO/tasks/AAA-KATALOG.task"
uruchom "$REPO" list
sprawdz "list z katalogiem *.task — kod 1 (nie awaria)" "1" "$KOD"
sprawdz "list z katalogiem *.task NADAL pokazuje zdrowy QRB-T1" "TAK" \
    "$(ma_wzorzec "$OUT" "QRB-T1")"
sprawdz "list z katalogiem *.task NADAL drukuje caveat" "TAK" \
    "$(ma_wzorzec "$OUT" "DEKLARACJA sesji")"
sprawdz "list z katalogiem *.task oznacza go jako uszkodzony" "TAK" \
    "$(ma_wzorzec "$OUT" "?NIEOBSLUGIWANY-FORMAT")"
# Asercja PRZYCZYNY: bez niej poprawka `[ -f ]` przejdzie, a druga sciezka
# (`_linia` nieprzypisane przy innym bledzie odczytu) zostanie otwarta.
sprawdz "list z katalogiem *.task — brak 'unbound variable' w stderr" "NIE" \
    "$(ma_wzorzec "$ERR" "unbound variable")"
rmdir "$P_REPO/tasks/AAA-KATALOG.task"

# --- B1: wartosc ze znakiem sterujacym nie moze uchodzic za zdrowa ----------
# CR w wartosci pozwalal nadpisac poczatek wiersza na terminalu: `list` pokazywal
# `RELEASED / READ-ONLY` dla taska, ktory w pliku jest `RUNNING / WRITE`.
# UWAGA NA KONSTRUKCJE ASERCJI: token podmiany NIE MOZE wystepowac w nazwie
# pliku, bo wiersz `?NIESPOJNY` drukuje nazwe pliku i dawalby trafienie
# niezaleznie od tresci. Stad `AAH-CR.task` oraz osobny token `PODMIANA`.
_cr=$(printf 'x\rPODMIANA\tRELEASED\tREAD-ONLY\tniktX'); _cr=${_cr%X}
printf 'format: 1\ntask_id: AAH-CR\nowner: %s\napproved_base: b\nworktree: w\nbranch: br\nmode: WRITE\nscope: s\nshared_files: none\nstatus: RUNNING\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    "$_cr" > "$P_REPO/tasks/AAH-CR.task"
uruchom "$REPO" list
sprawdz "list wykrywa znak sterujacy w wartosci — kod 1" "1" "$KOD"
sprawdz "list oznacza wpis jako NIESPOJNY (zla wartosc)" "TAK" \
    "$(ma_wzorzec "$OUT" "zla-wartosc:owner")"
sprawdz "list NIE drukuje podmienionej tresci" "NIE" "$(ma_wzorzec "$OUT" "PODMIANA")"
# `READ-ONLY` wystepuje legalnie w innych wpisach, wiec asercja na sam token
# nie mialaby mocy — sprawdzamy, ze wpis AAH-CR nie ma wiersza danych.
sprawdz "AAH-CR nie ma wiersza z danymi (tylko marker)" "NIE" \
    "$(ma_wzorzec "$OUT" "AAH-CR	RUNNING")"
sprawdz "stdout list nie zawiera bajtu CR" "0" "$(grep -c "$(printf '\r')" "$OUT")"
sprawdz "stdout list nie zawiera bajtu ESC" "0" "$(grep -c "$(printf '\033')" "$OUT")"
# KONTRAKT: `list` i `update` musza sie zgadzac co do zdrowia wpisu.
uruchom "$REPO" update --task-id AAH-CR --status PAUSED
sprawdz "update tego samego wpisu tez odmawia — kod 1" "1" "$KOD"
rm -f "$P_REPO/tasks/AAH-CR.task"

# Kontrola NEGATYWNA dla B1: zaostrzenie nie moze odrzucac wartosci poprawnych.
zarejestruj "$REPO" QRB-UTF x dddd222222222222222222222222222222222222 repo master \
    READ-ONLY "zazolc gesla jaznlwiek 200 znakow" none CLAIMED none
sprawdz "wartosc z polskimi znakami — register kod 0" "0" "$KOD"
uruchom "$REPO" list
sprawdz "wpis z polskimi znakami NIE jest oznaczony jako niespojny" "NIE" \
    "$(ma_wzorzec "$OUT" "zla-wartosc")"

# Wartosc zawierajaca doslowny separator `": "` — parsowanie bierze PIERWSZE
# wystapienie, wiec musi przezyc round-trip bez obciecia.
#
# `update` MIEDZY `register` a koncowym `show` JEST KONIECZNY, nie ozdobny.
# Sam `register` zapisuje zwyklym `printf`, a `show` to `cat` — zadne z nich
# NIE WOLA `wczytaj_wpis`, czyli funkcji realizujacej regule "bierz PIERWSZE
# wystapienie `: `". Bez tego kroku mutacja parsera na `${_linia%: *}` /
# `${_linia##*: }` (ostatnie zamiast pierwszego) przechodzila caly zestaw bez
# ostrzezenia. `update` wymusza load + resave, wiec dopiero koncowy `show`
# dowodzi, ze wartosc przezyla ODCZYT, a nie tylko zapis.
# QR-C: nosnikiem tej sceny jest `owner`, nie `scope`. Od formatu 2 `scope`
# ma gramatyke sciezkowa, ktora odrzuca dwukropek — a scena bada PARSER
# formatu wpisu ("bierz PIERWSZE wystapienie `: `"), nie gramatyke pola.
# Utrzymanie jej na `scope` sprawdzaloby juz co innego, niz opisuje komentarz.
zarejestruj "$REPO" QRB-SEP "abc: def: ghi" eeee111111111111111111111111111111111111 repo master \
    READ-ONLY "cron/x.php" none CLAIMED none
sprawdz "register wartosci z separatorem — kod 0" "0" "$KOD"
uruchom "$REPO" update --task-id QRB-SEP --status RUNNING
sprawdz "update wpisu z separatorem (wymusza wczytaj_wpis) — kod 0" "0" "$KOD"
uruchom "$REPO" show --task-id QRB-SEP
sprawdz "wartosc z separatorem przezyla round-trip przez parser" "TAK" \
    "$(ma_linie "$OUT" "owner: abc: def: ghi")"

# --- QR-C: gramatyka sciezkowa `scope` / `shared_files` -------------------
#
# Te asercje zyja TUTAJ, a nie tylko w `tests/task_guard_test.sh`, bo opisuja
# zachowanie SAMEGO REJESTRU. Gdyby staly wylacznie w tescie guarda, zmiana
# kontraktu rejestru bylaby pilnowana przez test innego narzedzia.

zarejestruj "$REPO" QRC-G1 o eeee222222222222222222222222222222222222 repo master \
    READ-ONLY "cron/x.php lib/Logger.php" "docs/00_CURRENT_STATE.md" CLAIMED none
sprawdz "gramatyka: lista dwoch sciezek — kod 0" "0" "$KOD"

zarejestruj "$REPO" QRC-G2 o eeee222222222222222222222222222222222222 repo master \
    READ-ONLY "none" none CLAIMED none
sprawdz "gramatyka: literal none — kod 0" "0" "$KOD"

# Literal `none` jest przyjmowany WYLACZNIE malymi literami. Kazda inna
# pisownia jest odrzucana JAKO NIEJEDNOZNACZNA, a nie przyjmowana jako sciezka:
# porownanie sciezek w `task_guard.sh` jest nieczule na wielkosc liter, wiec
# `NONE` przyjete jako sciezka malowaloby sie na `none` i dwa taski
# o ROZLACZNYM zakresie blokowalyby sie nawzajem na slowie `none`.
# Asercja zyje TUTAJ, bo `sprawdz_sciezki` jest w bloku WSPOLNE-B, ktorego
# zrodlem kanonicznym jest ten plik — nie test guarda.
zarejestruj "$REPO" QRC-G2b o eeee222222222222222222222222222222222222 repo master \
    READ-ONLY "NONE" none CLAIMED none
sprawdz "gramatyka: literal 'NONE' wielkimi literami — kod 1" "1" "$KOD"

zarejestruj "$REPO" QRC-G2c o eeee222222222222222222222222222222222222 repo master \
    READ-ONLY "a.php" "None" CLAIMED none
sprawdz "gramatyka: 'None' w shared-files — kod 1" "1" "$KOD"

zarejestruj "$REPO" QRC-G3 o eeee222222222222222222222222222222222222 repo master \
    READ-ONLY "scripts/x.sh (komentarz)" none CLAIMED none
sprawdz "gramatyka: proza z nawiasem — kod 1" "1" "$KOD"

zarejestruj "$REPO" QRC-G4 o eeee222222222222222222222222222222222222 repo master \
    READ-ONLY "../poza.php" none CLAIMED none
sprawdz "gramatyka: segment '..' — kod 1" "1" "$KOD"

zarejestruj "$REPO" QRC-G5 o eeee222222222222222222222222222222222222 repo master \
    READ-ONLY "/etc/passwd" none CLAIMED none
sprawdz "gramatyka: sciezka absolutna — kod 1" "1" "$KOD"

zarejestruj "$REPO" QRC-G6 o eeee222222222222222222222222222222222222 repo master \
    READ-ONLY "cron/x.php" "docs/06 (tylko sekcja QR-C)" CLAIMED none
sprawdz "gramatyka obowiazuje TAKZE shared_files — kod 1" "1" "$KOD"

# ZGODNOSC WSTECZNA. Podbicie FORMAT nie moze uczynic starych wpisow
# nieczytelnymi — inaczej rejestr wylaczylby sie w chwili, w ktorej mial
# zaczac sluzyc do wiecej niz do listowania.
STARY="$P_REPO/tasks/QRC-LEGACY.task"
printf 'format: 1\ntask_id: QRC-LEGACY\nowner: o\napproved_base: b\nworktree: w\nbranch: br\nmode: WRITE\nscope: modul cron, glownie lib\nshared_files: none\nstatus: RELEASED\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    > "$STARY"
uruchom "$REPO" list
sprawdz "wpis format:1 jest nadal CZYTELNY dla list — kod 0" "0" "$KOD"
sprawdz "wpis format:1 pokazany normalnie, nie jako uszkodzony" "TAK" \
    "$(ma_wzorzec "$OUT" "QRC-LEGACY	RELEASED")"
sprawdz "wpis format:1 NIE jest oceniany gramatyka wstecz" "NIE" \
    "$(ma_wzorzec "$OUT" "zla-sciezka")"

# `update` MIGRUJE wpis do formatu biezacego, wiec musi wymusic gramatyke.
# Cicha migracja zapisalaby jako "porownywalne" cos, czego porownac nie umiemy.
uruchom "$REPO" update --task-id QRC-LEGACY --status CLAIMED
sprawdz "update wpisu format:1 z proza w scope — kod 1 (odmowa)" "1" "$KOD"
sprawdz "komunikat kieruje do podania scope na nowo" "TAK" \
    "$(ma_wzorzec "$ERR" "format 1")"
uruchom "$REPO" update --task-id QRC-LEGACY --status CLAIMED --scope "cron/x.php"
sprawdz "update z podanym scope migruje wpis — kod 0" "0" "$KOD"
uruchom "$REPO" show --task-id QRC-LEGACY
sprawdz "po migracji wpis ma format 2" "TAK" "$(ma_linie "$OUT" "format: 2")"
rm -f "$STARY"

# Wartosc, ktora dla powloki jest WZORCEM. Walidator dziala pod `set -f`,
# wiec nie moze jej rozwinac do listy plikow katalogu.
zarejestruj "$REPO" QRC-G7 o eeee222222222222222222222222222222222222 repo master \
    READ-ONLY "cron/*" none CLAIMED none
sprawdz "gramatyka: wzorzec globa nie jest sciezka — kod 1" "1" "$KOD"

# `show` musi odrzucac flagi, ktorych nie uzywa — `path` i `list` juz odrzucaja.
uruchom "$REPO" show --task-id QRB-T1 --status RUNNING
sprawdz "show z nieuzywana flaga — kod 1 (odmowa)" "1" "$KOD"

# Duplikat roznicacy sie tylko wielkoscia liter. Wynik ZALEZY od systemu plikow,
# wiec najpierw go mierzymy, zamiast zakladac.
: > "$BAZA/ProbaWielkosci"
if [ -e "$BAZA/probawielkosci" ]; then FS_NIEWRAZLIWY=TAK; else FS_NIEWRAZLIWY=NIE; fi
rm -f "$BAZA/ProbaWielkosci"
zarejestruj "$REPO" qrb-t1 intruz ffff111111111111111111111111111111111111 repo master \
    READ-ONLY x none CLAIMED none
if [ "$FS_NIEWRAZLIWY" = TAK ]; then
    sprawdz "duplikat roznicacy sie wielkoscia liter (FS niewrazliwy) — kod 1" "1" "$KOD"
    sprawdz "duplikat wielkoscia liter NIE nadpisal wpisu" "TAK" \
        "$(ma_linie "$P_REPO/tasks/QRB-T1.task" "owner: koordynator-alfa")"
else
    sprawdz "osobny wpis przy FS wrazliwym na wielkosc liter — kod 0" "0" "$KOD"
    rm -f "$P_REPO/tasks/qrb-t1.task"
fi

# =========================================================================
echo ""
echo "== 4c. NIEDZIALAJACY 'date' MUSI ZATRZYMAC ZAPIS (fail-closed) =="

# `awaria` wywolana wewnatrz `$( )` konczy tylko podpowloke. Bez oslony
# w powloce glownej skrypt drukowal BLAD TECHNICZNY, po czym ZAREJESTROWANO
# i wychodzil kodem 0, zostawiajac wpis z pustymi znacznikami czasu.
mkdir -p "$BAZA/stub"
printf '#!/bin/sh\nexit 7\n' > "$BAZA/stub/date"
chmod +x "$BAZA/stub/date"

( cd "$REPO" && PATH="$BAZA/stub:$PATH" sh "$SKRYPT" register \
    --task-id QRB-DATE --owner o --approved-base b --worktree w --branch br \
    --mode READ-ONLY --scope s --shared-files none --status CLAIMED \
    --dependencies none ) > "$OUT" 2> "$ERR"
sprawdz "register z zepsutym date — kod 2 (blad techniczny)" "2" "$?"
sprawdz "register z zepsutym date NIE zostawil wpisu" "NIE" \
    "$(istnieje "$P_REPO/tasks/QRB-DATE.task")"
sprawdz "register z zepsutym date NIE drukuje ZAREJESTROWANO" "NIE" \
    "$(ma_wzorzec "$OUT" "ZAREJESTROWANO")"
# Asercja PRZYCZYNY, nie tylko skutku: bez niej dowolna inna `awaria` odpalajaca
# wczesniej (np. kontrola Gita) zostawilaby scenariusz zielony, mimo ze
# przestalby testowac `date`.
sprawdz "register z zepsutym date — komunikat wskazuje czas UTC" "TAK" \
    "$(ma_wzorzec "$ERR" "czasu UTC")"

( cd "$REPO" && PATH="$BAZA/stub:$PATH" sh "$SKRYPT" update \
    --task-id QRB-T1 --status RUNNING ) > "$OUT" 2> "$ERR"
sprawdz "update z zepsutym date — kod 2" "2" "$?"
sprawdz "update z zepsutym date NIE zmienil wpisu" "TAK" \
    "$(ma_linie "$P_REPO/tasks/QRB-T1.task" "status: PAUSED")"
sprawdz "update z zepsutym date — komunikat wskazuje czas UTC" "TAK" \
    "$(ma_wzorzec "$ERR" "czasu UTC")"

# =========================================================================
echo ""
echo "== 5. BRAK KONFLIKTU Z QR-A LAYER 1 =="

for _wt in "$REPO" "$WT2" "$WT3"; do
    # Bez `2>/dev/null`: stlumiony blad `git` dawalby "0" niezaleznie od przyczyny.
    _brud=$(git -C "$_wt" status --porcelain | wc -l | tr -d ' ')
    sprawdz "git status czysty po zapisach rejestru ($(basename "$_wt"))" "0" "$_brud"
    _sledzone=$(git -C "$_wt" ls-files | grep -c 'solarli-task-registry')
    sprawdz "rejestr nie jest sledzony przez Git ($(basename "$_wt"))" "0" "$_sledzone"
done

mkdir -p "$REPO/scripts/registry" "$REPO/tests"
cp "$SKRYPT" "$REPO/scripts/registry/task_registry.sh"
cp "$0" "$REPO/tests/task_registry_test.sh"
git -C "$REPO" add scripts/registry/task_registry.sh tests/task_registry_test.sh >/dev/null 2>&1
# Bez tej asercji nieudany `git add` dawalby hookowi pusty diff, hook konczylby
# sie kodem 0, a kontrola "Layer 1 przepuszcza" przechodzilaby nie sprawdziwszy
# NICZEGO.
_zestage=$(git -C "$REPO" diff --cached --name-only | grep -c 'task_registry')
sprawdz "oba pliki QR-B sa faktycznie zestage'owane" "2" "$_zestage"
( cd "$REPO" && sh "$HOOK" ) > "$OUT" 2> "$ERR"
sprawdz "Layer 1 przepuszcza scripts/registry + tests QR-B" "0" "$?"

# Kontrola POZYTYWNA: ten sam hook w tym samym repo nadal BLOKUJE artefakt.
# Bez niej wynik wyzej nie dowodzilby niczego — hook moglby byc martwy.
echo "tresc" > "$REPO/HANDOFF_TEST.md"
git -C "$REPO" add HANDOFF_TEST.md >/dev/null 2>&1
( cd "$REPO" && sh "$HOOK" ) > "$OUT" 2> "$ERR"
sprawdz "Layer 1 nadal blokuje artefakt HANDOFF_ (kontrola pozytywna)" "1" "$?"
git -C "$REPO" reset -q >/dev/null 2>&1
rm -f "$REPO/HANDOFF_TEST.md"

# =========================================================================
echo ""
echo "== 6. BRAK SEKRETOW I ZEWNETRZNYCH ZAPISOW =="

# Skan obejmuje KOD, nie komentarze. Grep po calym pliku zabranialby naglowkowi
# nazwac rzeczy, ktorych skrypt celowo NIE robi — ta sama klasa sprzezenia
# testu z proza, ktora projekt swiadomie odrzucil w QR-A.
KOD_ZRODLA="$BAZA/zrodlo_bez_komentarzy.txt"
grep -v '^[[:space:]]*#' "$SKRYPT" > "$KOD_ZRODLA"

for _wzorzec in curl wget mysqlsh mysql ssh scp sftp rsync nslookup openssl \
                '/dev/tcp' 'config\.php' 'config\.env' 'client_secret' \
                'refresh_token' 'access_token' 'api_key' 'password' 'Authorization'
do
    _trafien=$(grep -c -- "$_wzorzec" "$KOD_ZRODLA")
    sprawdz "kod nie zawiera [$_wzorzec]" "0" "$_trafien"
done

find "$BAZA" -type f 2>/dev/null | LC_ALL=C sort > "$BAZA/przed.lst"
zarejestruj "$REPO" QRB-T3 kontrola \
    4444444444444444444444444444444444444444 repo master \
    READ-ONLY kontrola none CLAIMED none
sprawdz "register T3 — kod 0" "0" "$KOD"
sprawdz "register T3 faktycznie utworzyl wpis" "TAK" "$(istnieje "$P_REPO/tasks/QRB-T3.task")"
find "$BAZA" -type f 2>/dev/null | LC_ALL=C sort > "$BAZA/po.lst"

# `find` drukuje forme MSYS, a $P_REPO pochodzi z `git rev-parse`, czyli forme
# Windows — bez sprowadzenia do jednej formy filtr nie trafilby w nic i test
# raportowalby pliki rejestru jako "poza rejestrem".
P_REPO_MSYS=$(cd "$P_REPO" && pwd) || P_REPO_MSYS="$P_REPO"
_nowe=$(comm -13 "$BAZA/przed.lst" "$BAZA/po.lst" \
        | grep -v '^'"$BAZA"'/po\.lst$' \
        | grep -v '^'"$BAZA"'/out\.txt$' \
        | grep -v '^'"$BAZA"'/err\.txt$')
_poza_rejestrem=$(printf '%s\n' "$_nowe" | grep -v '^$' | grep -vc "^$P_REPO_MSYS/")
sprawdz "register nie utworzyl ZADNEGO pliku poza rejestrem" "0" "$_poza_rejestrem"

# =========================================================================
echo ""
echo "== 7. WALIDACJA FAIL-CLOSED =="

# Payload musi uciec z DWOCH poziomow (tasks/ oraz solarli-task-registry/),
# zeby w ogole celowac w katalog hookow. Wariant z jednym `../` ladowalby
# WEWNATRZ rejestru i przechodzilby nawet przy calkowicie usunietej walidacji —
# czyli byl asercja bez mocy dowodowej.
for _tr in "../../hooks/pre-commit" "../hooks/pre-commit" "../../../poza-repo"; do
    zarejestruj "$REPO" "$_tr" x \
        5555555555555555555555555555555555555555 repo master \
        READ-ONLY x none CLAIMED none
    sprawdz "traversal [$_tr] — kod 1 (odmowa)" "1" "$KOD"
done
# ASERCJE SKUTKU MUSZA CELOWAC W `<id>.task`, NIE W `<id>`.
# Skrypt ZAWSZE dokleja `.task`, wiec sprawdzanie `hooks/pre-commit` nigdy nie
# dalo by TAK — takze przy calkowicie usunietej walidacji. Taka asercja czyta
# sie mocniej, niz jest, i nie ma mocy dowodowej.
sprawdz "traversal NIE nadpisal kopii wykonawczej Layer 1" "NIE" \
    "$(istnieje "$COMMON/hooks/pre-commit.task")"
sprawdz "traversal NIE tknal samej kopii wykonawczej Layer 1" "NIE" \
    "$(istnieje "$COMMON/hooks/pre-commit")"
sprawdz "traversal NIE utworzyl katalogu hooks w rejestrze" "NIE" \
    "$(istnieje "$P_REPO/hooks")"
# `../../../` z tasks/ wychodzi na poziom korzenia worktree, nie do $BAZA:
# tasks -> solarli-task-registry -> .git -> repo.
sprawdz "traversal NIE utworzyl pliku w korzeniu worktree" "NIE" \
    "$(istnieje "$REPO/poza-repo.task")"

for _zly in ".." "." "a/b" "a\\b" "-start" ".ukryty" "$(printf 'ab\tc')" \
            "NUL" "con" "COM1" "lpt9.task" "AUX"; do
    zarejestruj "$REPO" "$_zly" x \
        6666666666666666666666666666666666666666 repo master \
        READ-ONLY x none CLAIMED none
    sprawdz "niepoprawny task_id [$_zly] — kod 1" "1" "$KOD"
done

# Ta sama walidacja MUSI dzialac w `show` i `update`, nie tylko w `register`.
uruchom "$REPO" show --task-id "../../hooks/pre-commit"
sprawdz "show z traversal — kod 1 (odmowa)" "1" "$KOD"
uruchom "$REPO" update --task-id "../../hooks/pre-commit" --status RUNNING
sprawdz "update z traversal — kod 1 (odmowa)" "1" "$KOD"

# Granice dlugosci — dotad testowane byly wylacznie znaki niedozwolone.
ID64=$(printf 'a%.0s' 1 2 3 4 5 6 7 8)$(printf 'b%.0s' 1 2 3 4 5 6 7 8)
ID64="$ID64$ID64$ID64$ID64"
sprawdz "przygotowany ID ma 64 znaki" "64" "${#ID64}"
zarejestruj "$REPO" "$ID64" x 7777777777777777777777777777777777777777 repo master \
    READ-ONLY x none CLAIMED none
sprawdz "task_id o dlugosci 64 — kod 0 (granica wlacznie)" "0" "$KOD"
zarejestruj "$REPO" "${ID64}c" x 7777777777777777777777777777777777777777 repo master \
    READ-ONLY x none CLAIMED none
sprawdz "task_id o dlugosci 65 — kod 1 (odmowa)" "1" "$KOD"

W500=$(awk 'BEGIN{while(i++<500) printf "w"}')
sprawdz "przygotowana wartosc ma 500 znakow" "500" "${#W500}"
zarejestruj "$REPO" QRB-LEN1 x 8888888888888888888888888888888888888888 repo master \
    READ-ONLY "$W500" none CLAIMED none
sprawdz "wartosc o dlugosci 500 — kod 0 (granica wlacznie)" "0" "$KOD"
zarejestruj "$REPO" QRB-LEN2 x 8888888888888888888888888888888888888888 repo master \
    READ-ONLY "${W500}w" none CLAIMED none
sprawdz "wartosc o dlugosci 501 — kod 1 (odmowa)" "1" "$KOD"

# Nowa linia w wartosci rozbilaby format `klucz: wartosc`.
zarejestruj "$REPO" QRB-NL x 9999999999999999999999999999999999999999 repo master \
    READ-ONLY "$(printf 'linia1\nstatus: RELEASED')" none CLAIMED none
sprawdz "nowa linia w wartosci — kod 1 (odmowa)" "1" "$KOD"
sprawdz "wstrzykniecie NIE utworzylo wpisu" "NIE" "$(istnieje "$P_REPO/tasks/QRB-NL.task")"

# Koncowy LF: podstawienie polecen go obcina, wiec bez sentinela walidowana
# bylaby KOPIA bez LF, a zapisywana wartosc SUROWA.
#
# UWAGA: samo `$(printf 'abc\n')` NIE nadaje sie na ten scenariusz — `$( )`
# obcina koncowe LF, wiec test dostalby czysta wartosc i przechodzilby zawsze.
# Trailing LF trzeba zbudowac tym samym sentinelem, ktorego uzywa skrypt.
_lf=$(printf 'abc\nX'); W_LF=${_lf%X}
zarejestruj "$REPO" QRB-LF x aaaa111111111111111111111111111111111111 repo master \
    READ-ONLY "$W_LF" none CLAIMED none
sprawdz "koncowy LF w wartosci — kod 1 (odmowa)" "1" "$KOD"
sprawdz "koncowy LF NIE utworzyl wpisu" "NIE" "$(istnieje "$P_REPO/tasks/QRB-LF.task")"

_lf=$(printf 'QRB-ID\nX'); ID_LF=${_lf%X}
uruchom "$REPO" show --task-id "$ID_LF"
sprawdz "koncowy LF w task_id (show) — kod 1 (odmowa)" "1" "$KOD"
zarejestruj "$REPO" "$ID_LF" x aaaa111111111111111111111111111111111111 repo master \
    READ-ONLY x none CLAIMED none
sprawdz "koncowy LF w task_id (register) — kod 1 (odmowa)" "1" "$KOD"

zarejestruj "$REPO" QRB-ST x bbbb111111111111111111111111111111111111 repo master \
    READ-ONLY x none RUNNIN none
sprawdz "nieznany status — kod 1 (odmowa)" "1" "$KOD"
zarejestruj "$REPO" QRB-MD x bbbb111111111111111111111111111111111111 repo master \
    READONLY x none CLAIMED none
sprawdz "nieznany mode — kod 1 (odmowa)" "1" "$KOD"
# Tokeny z osi docs/00 MUSZA byc odrzucone — inaczej rejestr zaprasza do
# mieszania osi statusow, przed czym docs/06 ma otwarta pozycje.
for _obcy in DONE BLOCKED PLANNED PARTIAL; do
    zarejestruj "$REPO" "QRB-OS-$_obcy" x cccc111111111111111111111111111111111111 \
        repo master READ-ONLY x none "$_obcy" none
    sprawdz "token z osi docs/00 [$_obcy] odrzucony jako status" "1" "$KOD"
done

uruchom "$REPO" register --task-id QRB-BRAK --owner x --status CLAIMED
sprawdz "brak wymaganego pola — kod 1 (odmowa)" "1" "$KOD"

uruchom "$REPO" register --task-id QRB-D --task-id QRB-D2 --owner x \
    --approved-base dddd111111111111111111111111111111111111 \
    --worktree repo --branch master --mode READ-ONLY --scope x \
    --shared-files none --status CLAIMED --dependencies none
sprawdz "duplikat flagi --task-id — kod 1 (odmowa)" "1" "$KOD"

uruchom "$REPO" register --task-id
sprawdz "brak wartosci dla flagi na koncu argv — kod 1 (odmowa)" "1" "$KOD"

# Flaga w SRODKU argv: kontrola pozycyjna tego nie lapala i zapisywala
# doslownie `owner: --status`, konczac kodem 0.
uruchom "$REPO" update --task-id QRB-T1 --owner --status
sprawdz "flaga jako wartosc innej flagi (update) — kod 1 (odmowa)" "1" "$KOD"
sprawdz "flaga jako wartosc NIE zmienila wpisu" "TAK" \
    "$(ma_linie "$P_REPO/tasks/QRB-T1.task" "owner: koordynator-alfa")"
uruchom "$REPO" register --task-id QRB-FV --owner --approved-base b \
    --worktree repo --branch master --mode READ-ONLY --scope x \
    --shared-files none --status CLAIMED --dependencies none
sprawdz "flaga jako wartosc innej flagi (register) — kod 1 (odmowa)" "1" "$KOD"

uruchom "$REPO" register --task-id QRB-X --nieznana wartosc
sprawdz "nieznany argument — kod 1 (odmowa)" "1" "$KOD"

uruchom "$REPO" show --task-id QRB-NIEMA
sprawdz "show nieistniejacego taska — kod 1 (odmowa)" "1" "$KOD"

uruchom "$REPO" update --task-id QRB-NIEMA --status RELEASED
sprawdz "update nieistniejacego taska — kod 1 (odmowa)" "1" "$KOD"

uruchom "$REPO" update --task-id QRB-T1
sprawdz "update bez zadnego pola — kod 1 (odmowa)" "1" "$KOD"

uruchom "$REPO" update --task-id QRB-T1 --status ZLY
sprawdz "update z nieznanym statusem — kod 1 (odmowa)" "1" "$KOD"
sprawdz "odrzucony update NIE zmienil wpisu" "TAK" \
    "$(ma_linie "$P_REPO/tasks/QRB-T1.task" "status: PAUSED")"

uruchom "$REPO" nieznane-polecenie
sprawdz "nieznane polecenie — kod 1 (odmowa)" "1" "$KOD"

uruchom "$REPO"
sprawdz "brak polecenia — kod 1 (odmowa)" "1" "$KOD"

uruchom "$REPO" path --cos
sprawdz "path z argumentem — kod 1 (odmowa)" "1" "$KOD"

uruchom "$REPO" list --cos
sprawdz "list z argumentem — kod 1 (odmowa)" "1" "$KOD"

for _h in -h --help help; do
    uruchom "$REPO" "$_h"
    sprawdz "pomoc [$_h] — kod 0" "0" "$KOD"
    sprawdz "pomoc [$_h] wymienia polecenia" "TAK" "$(ma_wzorzec "$ERR" "register --task-id")"
done

# =========================================================================
echo ""
echo "== 8. SCIEZKA SZCZESLIWA UPDATE =="

uruchom "$REPO" update --task-id QRB-T1 --status RELEASED --owner koordynator-alfa2
sprawdz "update dwoch pol — kod 0" "0" "$KOD"
uruchom "$WT2" show --task-id QRB-T1
sprawdz "update: nowy status" "TAK" "$(ma_linie "$OUT" "status: RELEASED")"
sprawdz "update: nowy owner" "TAK" "$(ma_linie "$OUT" "owner: koordynator-alfa2")"
sprawdz "update: scope nietkniety" "TAK" "$(ma_linie "$OUT" "scope: scripts/registry")"
sprawdz "update: mode nietkniety" "TAK" "$(ma_linie "$OUT" "mode: READ-ONLY")"

# =========================================================================
echo ""
echo "== 9. IZOLACJA OD PRAWDZIWEJ STACJI (asercja koncowa) =="

if [ -n "$REJESTR_STACJI" ] && [ -e "$REJESTR_STACJI" ]; then
    STACJA_PO=ISTNIAL
else
    STACJA_PO=BRAK
fi
sprawdz "przebieg testu NIE zmienil stanu rejestru stacji" "$STACJA_PRZED" "$STACJA_PO"

# =========================================================================
echo ""
echo "========================================================"
echo "  ZALICZONE $zaliczone   BLEDY $bledy"
echo ""
echo "  NIEPOKRYTE SWIADOMIE (pokryte wylacznie przez review):"
echo "   - wyscig dwoch rownoczesnych 'register' na tym samym task_id"
echo "     (noclobber jest atomowy, ale testu wyscigu nie da sie uczynic"
echo "      deterministycznym bez zewnetrznej synchronizacji)"
echo "   - przerwanie SYGNALEM miedzy zajeciem nazwy a zapisem tresci:"
echo "     skutek (plik zerowej dlugosci) JEST pokryty w 4b, ale sama"
echo "     sciezka trapu nie — wymagalaby wyslania sygnalu w oknie"
echo "     kilku milisekund, czyli testu niedeterministycznego"
echo "   - awaria 'mv' albo 'mkdir' w polowie zapisu (wymaga uszkodzenia"
echo "     systemu plikow; 'date' jest pokryte atrapa w 4c)"
echo "   - brak 'tr' w PATH (kontrola srodowiskowa na starcie skryptu)"
echo "   - ROZNICA 'updated_at' przed i po update: 'date' ma rozdzielczosc"
echo "     1 s, wiec asercja nierownosci bylaby niedeterministyczna."
echo "     Testujemy ksztalt i to, ze nie jest wczesniejsze niz created_at"
echo "   - semantyka nazw zarezerwowanych Win32 w narzedziach NATYWNYCH:"
echo "     walidacja je ODRZUCA (pokryte), ale zachowania samego systemu"
echo "     plikow nie mierzymy"
echo "========================================================"
echo ""

[ "$bledy" -eq 0 ] || exit 1
exit 0
