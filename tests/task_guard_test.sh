#!/bin/sh
#
# Test QR-C — STALE-BASE + COLLISION GUARD (scripts/registry/task_guard.sh).
#
# Uruchomienie:  sh tests/task_guard_test.sh
#                POWLOKA=dash sh tests/task_guard_test.sh
#
# ZERO dostepu do bazy, ZERO API, ZERO sieci, ZERO commitow w prawdziwym repo.
# Caly test zyje w TYMCZASOWYM repozytorium Git z trzema worktree:
#
#   <tmp>/repo   worktree glowny, galaz bazowa       — tu zyje "canonical"
#   <tmp>/wt2    worktree podlaczony, galaz `worker` — tu zyje "worker"
#   <tmp>/wt3    worktree DETACHED HEAD              — odpowiednik
#                                                      SolarLi-readonly
#
# PRAWDZIWY rejestr stacji NIE JEST DOTYKANY. Guard wyznacza katalog rejestru
# z `git rev-parse --git-common-dir` w katalogu biezacym, wiec uruchomienie
# z tymczasowego repo trafia wylacznie w tymczasowe repo. Kontrolujemy to
# asercja NA POCZATKU i osobna asercja NA KONCU przebiegu.
#
# SPRZEZENIE PARSEROW JEST CELEM TESTU, NIE SKUTKIEM UBOCZNYM. Wpisy `format: 2`
# rejestrujemy PRAWDZIWYM `task_registry.sh`, a nie `printf`-em. `task_guard.sh`
# ma wlasna, druga kopie logiki odczytu wpisu (uzasadnienie w jego naglowku),
# wiec gdyby oba pliki rozjechaly sie co do ksztaltu wpisu albo co do gramatyki
# sciezek, ten test sie wywroci — zamiast rozjazdu, ktorego nikt nie zauwazy.
#
# `printf` uzywamy WYLACZNIE tam, gdzie wpisu NIE DA SIE wytworzyc narzedziem:
# wpisy `format: 1` (biezaca wersja zapisuje `2`) oraz wpisy celowo uszkodzone.
#
# UWAGA na przyszlosc: petle MUSZA byc "for" / "while ... done < plik", nie
# "echo ... | while". Potok tworzy podpowloke, w ktorej liczniki asercji
# przepadaja, a test konczy sie falszywym PASS niezaleznie od wyniku.
#
# `./` w `cd "./$(dirname "$0")/.."` NIE JEST ozdobne: POSIX pomija CDPATH
# tylko dla operandow zaczynajacych sie od "/", "./" albo "../".

set -u

ZRODLO=$(cd "./$(dirname "$0")/.." && pwd) || exit 2
GUARD="$ZRODLO/scripts/registry/task_guard.sh"
REJ="$ZRODLO/scripts/registry/task_registry.sh"

[ -f "$GUARD" ] || { echo "BRAK: $GUARD" >&2; exit 2; }
[ -f "$REJ" ]   || { echo "BRAK: $REJ" >&2; exit 2; }

# Rejestr PRAWDZIWEJ stacji — zapamietany, zeby na koncu udowodnic, ze test
# go nie zmienil. `|| true`: poza repozytorium Gita to po prostu nie zadziala.
REJESTR_STACJI=$( (cd "$ZRODLO" && sh "$REJ" path) 2>/dev/null || echo "" )
if [ -n "$REJESTR_STACJI" ] && [ -d "$REJESTR_STACJI/tasks" ]; then
    STACJA_PRZED=$(ls -1 "$REJESTR_STACJI/tasks" 2>/dev/null | sort | tr '\n' ' ')
else
    STACJA_PRZED="BRAK"
fi

BAZA=$(mktemp -d 2>/dev/null || echo "${TMPDIR:-/tmp}/tgt.$$")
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
# dziala harness. Twarde `sh` ukrylo w QR-B rozjazd zalezny od powloki.
POWLOKA=${POWLOKA:-sh}

# $1 = katalog roboczy, reszta = argumenty guarda.
guard() {
    _kat=$1; shift
    ( cd "$_kat" && "$POWLOKA" "$GUARD" "$@" ) > "$OUT" 2> "$ERR"
    KOD=$?
}

rejestr() {
    _kat=$1; shift
    ( cd "$_kat" && "$POWLOKA" "$REJ" "$@" ) > "$OUT" 2> "$ERR"
    KOD=$?
}

# Pelen zestaw pol dla `register`.
zarejestruj() {
    _kat=$1; _id=$2; _base=$3; _wt=$4; _br=$5; _scope=$6; _shared=$7; _status=$8
    rejestr "$_kat" register --task-id "$_id" --owner test-owner \
        --approved-base "$_base" --worktree "$_wt" --branch "$_br" \
        --mode READ-ONLY --scope "$_scope" --shared-files "$_shared" \
        --status "$_status" --dependencies none
}

# Wpis `format: 1` — biezacy `task_registry.sh` zapisuje `2`, wiec legacy
# trzeba wytworzyc wprost. To jedyne miejsce, w ktorym omijamy narzedzie,
# i robimy to swiadomie.
legacy1() {
    _id=$1; _base=$2; _wt=$3; _br=$4; _scope=$5; _status=$6
    printf 'format: 1\ntask_id: %s\nowner: o\napproved_base: %s\nworktree: %s\nbranch: %s\nmode: WRITE\nscope: %s\nshared_files: none\nstatus: %s\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
        "$_id" "$_base" "$_wt" "$_br" "$_scope" "$_status" \
        > "$KAT_TASKI/$_id.task"
}

usun_wpis() {
    rm -f "$KAT_TASKI/$1.task"
}

ustaw_canonical() {
    printf '# test\n%s\n' "$1" > "$PLIK_CANON"
}

ma_wzorzec() {
    if grep -qF -- "$2" "$1" 2>/dev/null; then echo TAK; else echo NIE; fi
}

# Podmiana JEDNEGO pola we wpisie, z pominieciem narzedzia.
#
# POWOD, ZEBY OMINAC NARZEDZIE — i jest to istota QR-D, nie wygoda testu:
# od QR-D `register` ORAZ `update` ODMAWIAJA utworzenia kolidujacej pary
# WRITE <-> WRITE. Kolidujacego ukladu NIE DA SIE zbudowac narzedziem, a bez
# niego regula K guarda jest nietestowalna. Guard pozostaje potrzebny jako
# BACKSTOP dla wpisow, ktore powstaly poza narzedziem: przed QR-D, recznie
# albo starszym skryptem z innej galezi.
#
# To ta sama swiadoma furtka co `legacy1` — omijamy warstwe, ktora wlasnie
# testujemy od spodu.
ustaw_pole() {
    _up_f="$KAT_TASKI/$1.task"
    _up_tmp="$_up_f.tmp"
    sed "s|^$2: .*|$2: $3|" "$_up_f" > "$_up_tmp" && mv "$_up_tmp" "$_up_f"
    # Kontrola SKUTKU, nie samego wywolania. Literowka w nazwie pola dalaby
    # cichy no-op, a scena zawiodlaby dopiero pozniej i z mylacym powodem —
    # ta sama klasa bledu, przez ktora podmiana w `legacy1` przeszla
    # niezauwazona az do ponownego przebiegu harnessu.
    grep -q "^$2: $3\$" "$_up_f" || {
        printf 'ustaw_pole: pole "%s" NIE zostalo podmienione w %s\n' "$2" "$_up_f" >&2
        exit 2
    }
}

# Drop-in zamiennik dla `rejestr ... update` w scenach reguly K. Przyjmuje te
# same flagi, ale zapisuje pola wprost. Powod jak przy `ustaw_pole`: narzedzie
# od QR-D odmawia utworzenia ukladu, ktory te sceny maja badac.
zmien() {
    _z_id=$1; shift
    while [ "$#" -gt 0 ]; do
        case $1 in
            --scope)        ustaw_pole "$_z_id" scope "$2";        shift 2 ;;
            --shared-files) ustaw_pole "$_z_id" shared_files "$2"; shift 2 ;;
            --status)       ustaw_pole "$_z_id" status "$2";       shift 2 ;;
            --worktree)     ustaw_pole "$_z_id" worktree "$2";     shift 2 ;;
            --branch)       ustaw_pole "$_z_id" branch "$2";       shift 2 ;;
            --mode)         ustaw_pole "$_z_id" mode "$2";         shift 2 ;;
            --approved-base) ustaw_pole "$_z_id" approved_base "$2"; shift 2 ;;
            *) printf 'zmien: nieznana flaga %s\n' "$1" >&2; return 2 ;;
        esac
    done
    KOD=0
}

# =========================================================================
echo ""
echo "== PRZYGOTOWANIE TYMCZASOWEGO REPOZYTORIUM =="

mkdir -p "$REPO" || exit 2
git -C "$REPO" init -q                        >/dev/null 2>&1 || exit 2
git -C "$REPO" config user.email t@example.invalid || exit 2
git -C "$REPO" config user.name  "Test QR-C"       || exit 2
git -C "$REPO" config commit.gpgsign false         >/dev/null 2>&1

echo "A" > "$REPO/a.txt"
git -C "$REPO" add a.txt              >/dev/null 2>&1 || exit 2
git -C "$REPO" commit -q -m "A"       >/dev/null 2>&1 || exit 2

# Nazwy galezi domyslnej NIE ZAKLADAMY — `init.defaultBranch` bywa rozne.
GAL_BAZ=$(git -C "$REPO" symbolic-ref --short HEAD) || exit 2
SHA_A=$(git -C "$REPO" rev-parse HEAD) || exit 2

git -C "$REPO" worktree add -q -b worker "$WT2" "$SHA_A" >/dev/null 2>&1 || exit 2
echo "W" > "$WT2/w.txt"
git -C "$WT2" add w.txt         >/dev/null 2>&1 || exit 2
git -C "$WT2" commit -q -m "W"  >/dev/null 2>&1 || exit 2
SHA_W=$(git -C "$WT2" rev-parse HEAD) || exit 2

git -C "$REPO" worktree add -q --detach "$WT3" "$SHA_A" >/dev/null 2>&1 || exit 2

KAT_REJ="$REPO/.git/solarli-task-registry"
KAT_TASKI="$KAT_REJ/tasks"
PLIK_CANON="$KAT_REJ/canonical_ref"

# Katalog rejestru powstaje przy pierwszym zapisie narzedziem.
# BOOTSTRAP powstaje jako CLAIMED i jest zwalniany OSOBNYM `update`.
# Od QR-D `register` wymaga statusu AKTYWNEGO (nowy claim nie moze powstac
# jako oddany), wiec rejestracja wprost na RELEASED odmawia — zamierzenie.
zarejestruj "$WT2" BOOTSTRAP "$SHA_A" wt2 worker "b.txt" none CLAIMED
sprawdz "przygotowanie: register dziala w tmp repo" "0" "$KOD"
rejestr "$WT2" update --task-id BOOTSTRAP --status RELEASED
sprawdz "przygotowanie: BOOTSTRAP zwolniony przez update" "0" "$KOD"

sprawdz "izolacja: rejestr powstal w TYMCZASOWYM repo" "TAK" \
    "$(if [ -d "$KAT_TASKI" ]; then echo TAK; else echo NIE; fi)"

WSPOLNY_WT3=$(cd "$WT3" && git rev-parse --path-format=absolute --git-common-dir)
WSPOLNY_REPO=$(cd "$REPO" && git rev-parse --path-format=absolute --git-common-dir)
sprawdz "izolacja: detached worktree dzieli common-dir" "$WSPOLNY_REPO" "$WSPOLNY_WT3"

# =========================================================================
echo ""
echo "== 1. STALE BASE — canonical vs worker =="

ustaw_canonical "$GAL_BAZ"
zarejestruj "$WT2" T-BASE "$SHA_A" wt2 worker "w.txt" none RUNNING
# Od QR-D regula K czyta `mode`: kolizje tworzy WYLACZNIE para WRITE <-> WRITE.
# Wpis sprawdzany musi wiec byc writerem, inaczej ZADNA scena kolizji nie ma
# prawa strzelic. Ustawiamy pole wprost — `register` przyjmuje WRITE bez oporu,
# ale trzymamy jedna metode dla calego harnessu.
ustaw_pole T-BASE mode WRITE
sprawdz "rejestracja T-BASE" "0" "$KOD"

# T-C1: canonical nadal A, worker A->W. WLASNY commit workera NIE MOZE
# dac falszywego alarmu — to jest najwazniejsza asercja calego taska.
guard "$WT2" check --task-id T-BASE
sprawdz "T-C1 canonical A, worker A->W -> PASS" "0" "$KOD"
sprawdz "T-C1 R2 zaliczone" "TAK" "$(ma_wzorzec "$OUT" "R1/R2 OK")"
sprawdz "T-C1 R3 zaliczone" "TAK" "$(ma_wzorzec "$OUT" "R3    OK")"

# T-C4: kolejne wlasne commity workera nadal nie zrywaja relacji.
for _i in 1 2 3; do
    echo "w$_i" >> "$WT2/w.txt"
    git -C "$WT2" commit -q -am "W$_i" >/dev/null 2>&1 || exit 2
done
guard "$WT2" check --task-id T-BASE
sprawdz "T-C4 trzy dalsze wlasne commity -> nadal PASS" "0" "$KOD"

# T-C2: canonical przesuwa sie do B. approved_base A NADAL jest przodkiem
# HEAD workera, wiec sama relacja approved_base<->HEAD tego NIE wykryje.
echo "B" > "$REPO/b.txt"
git -C "$REPO" add b.txt        >/dev/null 2>&1 || exit 2
git -C "$REPO" commit -q -m "B" >/dev/null 2>&1 || exit 2
SHA_B=$(git -C "$REPO" rev-parse HEAD) || exit 2

guard "$WT2" check --task-id T-BASE
sprawdz "T-C2 canonical A->B, worker A->W -> BLOCK" "1" "$KOD"
sprawdz "T-C2 powod to BASE_STALE" "TAK" "$(ma_wzorzec "$ERR" "R3 BASE_STALE")"
sprawdz "T-C2 R2 nadal przechodzi (to NIE rewrite)" "TAK" "$(ma_wzorzec "$OUT" "R1/R2 OK")"

# T-C3: worker odswieza baze mergem canonical.
git -C "$WT2" merge -q --no-edit "$GAL_BAZ" >/dev/null 2>&1 || exit 2
guard "$WT2" check --task-id T-BASE
sprawdz "T-C3 worker merguje canonical -> PASS" "0" "$KOD"

# T-C5: brak canonical_ref -> odmowa, NIE domysl.
mv "$PLIK_CANON" "$PLIK_CANON.schowany" || exit 2
guard "$WT2" check --task-id T-BASE
sprawdz "T-C5 brak canonical_ref -> BLOCK" "1" "$KOD"
sprawdz "T-C5 guard mowi, ze NIE ZGADUJE" "TAK" "$(ma_wzorzec "$ERR" "NIE ZGADUJE")"
mv "$PLIK_CANON.schowany" "$PLIK_CANON" || exit 2

# Kontrola bazowa PRZED scenami negatywnymi. Bez niej kod 1 z kolejnych
# asercji moglby pochodzic z zupelnie innego powodu, a test i tak by przeszedl.
guard "$WT2" check --task-id T-BASE
sprawdz "T-C6 stan bazowy przed scenami negatywnymi -> PASS" "0" "$KOD"

# T-C6: canonical_ref wskazuje ref, ktorego nie ma.
ustaw_canonical "galaz/ktora/nie/istnieje"
guard "$WT2" check --task-id T-BASE
sprawdz "T-C6 canonical_ref nierozwiazywalny -> BLOCK" "1" "$KOD"
sprawdz "T-C6 powodem jest R3, nie cokolwiek innego" "TAK" \
    "$(ma_wzorzec "$ERR" "R3 canonical_ref")"

# canonical_ref o niedozwolonej postaci (skladnia zakresu).
ustaw_canonical "$GAL_BAZ..worker"
guard "$WT2" check --task-id T-BASE
sprawdz "T-C6b canonical_ref ze skladnia zakresu -> BLOCK" "1" "$KOD"
sprawdz "T-C6b powodem jest niedozwolona postac" "TAK" \
    "$(ma_wzorzec "$ERR" "niedozwolona postac")"
ustaw_canonical "$GAL_BAZ"

# T-C7: canonical wskazuje galaz, na ktorej stoi worker -> kontrola martwa.
ustaw_canonical "worker"
guard "$WT2" check --task-id T-BASE
sprawdz "T-C7 canonical == galaz workera -> PASS" "0" "$KOD"
sprawdz "T-C7 guard OSTRZEGA o martwej kontroli" "TAK" "$(ma_wzorzec "$ERR" "KONTROLA MARTWA")"

# T-C7b: TA SAMA sytuacja zapisana POSTACIA PELNA refa. `sprawdz_ref` dopuszcza
# `/`, wiec `refs/heads/worker` jest rownie legalna trescia pliku canonical_ref —
# a R3 jest wtedy martwe DOKLADNIE TAK SAMO. Bez tej sceny ostrzezenie cicho
# znikalo i operator dostawal gole `R3 OK` w ukladzie, w ktorym R3 nie moze
# zawiesc, czyli FALSZYWY DOWOD SWIEZOSCI BAZY.
#
# T-C7 tego nie zastapi: pokrywa wylacznie postac krotka, wiec usuniecie czlonu
# `refs/heads/` z warunku przechodzi harness bez ani jednego FAIL.
ustaw_canonical "refs/heads/worker"
guard "$WT2" check --task-id T-BASE
sprawdz "T-C7b canonical w postaci PELNEJ -> nadal PASS" "0" "$KOD"
sprawdz "T-C7b guard OSTRZEGA takze dla refs/heads/<galaz>" "TAK" \
    "$(ma_wzorzec "$ERR" "KONTROLA MARTWA")"
ustaw_canonical "worker"

# T-C8: ref remote-tracking. Tworzymy go plumbingiem — ZERO sieci.
git -C "$REPO" update-ref refs/remotes/origin/baza "$SHA_A" >/dev/null 2>&1 || exit 2
ustaw_canonical "origin/baza"
guard "$WT2" check --task-id T-BASE
sprawdz "T-C8 canonical remote-tracking -> PASS" "0" "$KOD"
sprawdz "T-C8 guard ostrzega o braku fetch" "TAK" "$(ma_wzorzec "$ERR" "remote-tracking")"
ustaw_canonical "$GAL_BAZ"

# T-C9: BASE_REWRITTEN to INNA klasa niz BASE_STALE. approved_base ustawiamy
# na biezacy HEAD workera, po czym cofamy galaz resetem.
SHA_WT2_TERAZ=$(git -C "$WT2" rev-parse HEAD) || exit 2
rejestr "$WT2" update --task-id T-BASE --approved-base "$SHA_WT2_TERAZ"
sprawdz "T-C9 przygotowanie: update approved_base" "0" "$KOD"
guard "$WT2" check --task-id T-BASE
sprawdz "T-C9 przed resetem -> PASS" "0" "$KOD"

git -C "$WT2" reset -q --hard "$SHA_W" >/dev/null 2>&1 || exit 2
guard "$WT2" check --task-id T-BASE
sprawdz "T-C9 po reset --hard wstecz -> BLOCK" "1" "$KOD"
sprawdz "T-C9 powod to BASE_REWRITTEN" "TAK" "$(ma_wzorzec "$ERR" "R2 BASE_REWRITTEN")"

# Przywracamy stan zdatny do dalszych scen.
git -C "$WT2" merge -q --no-edit "$GAL_BAZ" >/dev/null 2>&1 || exit 2
SHA_WT2_TERAZ=$(git -C "$WT2" rev-parse HEAD) || exit 2
zmien T-BASE --approved-base "$SHA_WT2_TERAZ"
guard "$WT2" check --task-id T-BASE
sprawdz "T-C9 po naprawie -> PASS" "0" "$KOD"

# T-C10: approved_base spoza repozytorium.
zmien T-BASE --approved-base 0123456789012345678901234567890123456789
guard "$WT2" check --task-id T-BASE
sprawdz "T-C10 approved_base nieistniejacy -> BLOCK" "1" "$KOD"
sprawdz "T-C10 powod to BASE_UNKNOWN" "TAK" "$(ma_wzorzec "$ERR" "R1 BASE_UNKNOWN")"
zmien T-BASE --approved-base "$SHA_WT2_TERAZ"

# --- B1: approved_base MUSI byc zakotwiczony ------------------------------
#
# Bez tego R2 jest tautologia: ruchomy ref rozwiazuje sie za kazdym razem
# na nowo, wiec "czy X jest przodkiem X" nie moze zawiesc. Zmierzone przed
# poprawka: `--approved-base master` dawalo `R1/R2 OK` po dwoch kolejnych
# commitach, a `--approved-base HEAD` po dowolnej liczbie.
# `worktree` MUSI byc inny niz w T-BASE, inaczej regula NOSNIKA (K WORKTREE)
# zablokowalaby scene niezaleznie od approved_base i asercja przechodzilaby
# z niewlasciwego powodu.
zarejestruj "$WT2" T-REF worker wt-ref worker "ref.txt" none RUNNING
sprawdz "T-B1 rejestr PRZYJMUJE nazwe galezi jako approved_base" "0" "$KOD"
guard "$WT2" check --task-id T-REF
sprawdz "T-B1 guard ODMAWIA na nazwie galezi" "1" "$KOD"
sprawdz "T-B1 powod to BASE_NIEZAKOTWICZONY" "TAK" \
    "$(ma_wzorzec "$ERR" "R1 BASE_NIEZAKOTWICZONY")"
sprawdz "T-B1 komunikat podaje polecenie naprawcze" "TAK" \
    "$(ma_wzorzec "$ERR" "task_registry.sh update --task-id")"
sprawdz "T-B1 recepta zada ZATWIERDZONEGO commita, nie echa wartosci" "TAK" \
    "$(ma_wzorzec "$ERR" "--approved-base '<ZATWIERDZONY_COMMIT_SHA>'")"

zmien T-REF --approved-base HEAD
guard "$WT2" check --task-id T-REF
sprawdz "T-B1b guard ODMAWIA na literale HEAD" "1" "$KOD"
sprawdz "T-B1b powod to BASE_NIEZAKOTWICZONY" "TAK" \
    "$(ma_wzorzec "$ERR" "R1 BASE_NIEZAKOTWICZONY")"

# --- T-B1s: recepta R1 NIE MOZE byc poleceniem samo-zatwierdzenia bazy -----
#
# `R1` odpala sie dokladnie wtedy, gdy `approved_base` NIE jest commitem —
# a najczestszym takim wpisem jest `HEAD`. Gdyby recepta brzmiala
# `--approved-base $(git rev-parse HEAD)`, operator wykonalby polecenie
# zakotwiczajace jako "zatwierdzona" te baze, na ktorej wlasnie stoi:
# R1 i R2 zamilklyby na zawsze, a zatwierdzenia koordynatora nadal by nie bylo.
# Naglowek `task_registry.sh` zakazuje tego wprost ("rejestr potwierdzalby
# sam siebie"), wiec guard nie moze takiego polecenia PODPOWIADAC.
#
# Wpis ma tu `approved_base: HEAD` (ustawione linie wyzej) — czyli dokladnie
# ten przypadek. Asercje sa NEGATYWNE, bo chodzi o to, czego w recepcie
# NIE MA BYC.
sprawdz "T-B1s recepta NIE podstawia git rev-parse" "NIE" \
    "$(ma_wzorzec "$ERR" "git rev-parse")"
sprawdz "T-B1s recepta NIE robi echa zadeklarowanej wartosci HEAD" "NIE" \
    "$(ma_wzorzec "$ERR" "rev-parse HEAD")"
sprawdz "T-B1s recepta OSTRZEGA przed podstawieniem HEAD" "TAK" \
    "$(ma_wzorzec "$ERR" "NIE podstawiaj tu HEAD")"

# Kontrola pozytywna: pelny i skrocony identyfikator maja przechodzic.
SHA_WT2_B1=$(git -C "$WT2" rev-parse HEAD) || exit 2
zmien T-REF --approved-base "$SHA_WT2_B1"
guard "$WT2" check --task-id T-REF
sprawdz "T-B1c pelny SHA -> PASS" "0" "$KOD"
sprawdz "T-B1c komunikat pokazuje ZADEKLAROWANA wartosc obok rozwiazanej" "TAK" \
    "$(ma_wzorzec "$OUT" "approved_base $SHA_WT2_B1 -> ")"

SHA_KROTKI=$(printf '%.8s' "$SHA_WT2_B1")
zmien T-REF --approved-base "$SHA_KROTKI"
guard "$WT2" check --task-id T-REF
sprawdz "T-B1d skrocony SHA (8 znakow) -> PASS" "0" "$KOD"

# Ciag hex krotszy niz 7 znakow nie jest identyfikatorem.
zmien T-REF --approved-base abc123
guard "$WT2" check --task-id T-REF
sprawdz "T-B1e 6 znakow hex -> BLOCK" "1" "$KOD"

# --- T-B1h: NAZWA REFA ZLOZONA Z SAMYCH ZNAKOW HEX -------------------------
#
# Sama POSTAC hex nie dowodzi zakotwiczenia. Galaz `deadbeef` przechodzi
# `sprawdz_object_id` (8 znakow, wszystkie hex), a `rev-parse` rozwiazuje
# wtedy REF, nie obiekt — wiec ref przesuwa sie razem z kazdym commitem
# i R2 znow jest tautologia.
#
# SKUTEK ZMIERZONY PRZED POPRAWKA byl szerszy niz sam R2: przy `canonical_ref`
# wskazujacym galaz robocza (czyli gdy R3 jest martwe) taki wpis zostawial
# R1, R2, R3 i R4 przechodzace BEZ KONCA — guard zwracal `BRAK PRZESZKOD`
# kodem 0 po kolejnych commitach, za kazdym razem rozwiazujac "zatwierdzona
# baze" na INNY commit.
#
# Galaz celowo wskazuje przodka HEAD workera, zeby scena zawodzila z wlasciwego
# powodu: gdyby nie byla przodkiem, blokowalby ja R2 i asercja przechodzilaby
# przypadkiem.
SHA_HEX_START=$(git -C "$WT2" rev-parse HEAD) || exit 2
git -C "$REPO" branch deadbeef "$SHA_HEX_START" >/dev/null 2>&1 || exit 2

rejestr "$WT2" update --task-id T-REF --approved-base deadbeef
sprawdz "T-B1h rejestr PRZYJMUJE hex-owa nazwe refa" "0" "$KOD"
guard "$WT2" check --task-id T-REF
sprawdz "T-B1h galaz o nazwie hex -> BLOCK" "1" "$KOD"
sprawdz "T-B1h powod to BASE_JEST_REFEM" "TAK" \
    "$(ma_wzorzec "$ERR" "R1 BASE_JEST_REFEM")"
sprawdz "T-B1h komunikat nazywa rozwiazana postac refa" "TAK" \
    "$(ma_wzorzec "$ERR" "refs/heads/deadbeef")"
sprawdz "T-B1h recepta zada ZATWIERDZONEGO commita" "TAK" \
    "$(ma_wzorzec "$ERR" "--approved-base '<ZATWIERDZONY_COMMIT_SHA>'")"
sprawdz "T-B1h recepta NIE podstawia git rev-parse" "NIE" \
    "$(ma_wzorzec "$ERR" "git rev-parse")"

# T-B1i: BRAK FAIL-OPEN. To jest wlasciwa asercja regresyjna — nie to, ze
# blokada pada raz, tylko ze NIE MILKNIE, gdy praca idzie dalej. Przed
# poprawka kazdy z tych przebiegow konczyl sie kodem 0.
for _i in 1 2 3; do
    echo "hex$_i" >> "$WT2/w.txt"
    git -C "$WT2" commit -q -am "HEX$_i" >/dev/null 2>&1 || exit 2
    guard "$WT2" check --task-id T-REF
    sprawdz "T-B1i po commicie $_i hex-ref NADAL blokuje" "1" "$KOD"
done

# T-B1j: TAG o nazwie hex nalezy do tej samej klasy. `--symbolic-full-name`
# zwraca `refs/tags/...`, wiec kontrola nie jest zawezona do galezi.
git -C "$REPO" tag beefcafe "$SHA_HEX_START" >/dev/null 2>&1 || exit 2
zmien T-REF --approved-base beefcafe
guard "$WT2" check --task-id T-REF
sprawdz "T-B1j tag o nazwie hex -> BLOCK" "1" "$KOD"
sprawdz "T-B1j powod to BASE_JEST_REFEM" "TAK" \
    "$(ma_wzorzec "$ERR" "R1 BASE_JEST_REFEM")"

# T-B1k: KONTROLA POZYTYWNA — poprawka nie moze zablokowac prawdziwego SHA.
# Bierzemy DOKLADNIE ten commit, na ktory wskazuje galaz `deadbeef`: ta sama
# wartosc docelowa, inna POSTAC deklaracji. Jesli ta scena przejdzie, a T-B1h
# zablokuje, to znaczy, ze rozroznienie idzie po REFIE, a nie po commicie.
zmien T-REF --approved-base "$SHA_HEX_START"
guard "$WT2" check --task-id T-REF
sprawdz "T-B1k ten sam commit podany SHA -> PASS" "0" "$KOD"
sprawdz "T-B1k R1/R2 zaliczone" "TAK" "$(ma_wzorzec "$OUT" "R1/R2 OK")"

SHA_HEX_KROTKI=$(printf '%.10s' "$SHA_HEX_START")
zmien T-REF --approved-base "$SHA_HEX_KROTKI"
guard "$WT2" check --task-id T-REF
sprawdz "T-B1k skrocony SHA nadal PASS" "0" "$KOD"

# Sprzatamy refy, zeby nie zmienialy warunkow kolejnych scen.
git -C "$REPO" tag -d beefcafe        >/dev/null 2>&1 || exit 2
git -C "$REPO" branch -D deadbeef     >/dev/null 2>&1 || exit 2

# T-B1l: po USUNIECIU refa ta sama wartosc `deadbeef` nie jest juz refem,
# wiec klasa odmowy zmienia sie na BASE_UNKNOWN. Scena pilnuje, ze kontrola
# refa nie przejela na siebie przypadku "hex spoza repozytorium".
zmien T-REF --approved-base deadbeef
guard "$WT2" check --task-id T-REF
sprawdz "T-B1l hex bez refa -> BLOCK" "1" "$KOD"
sprawdz "T-B1l powod to BASE_UNKNOWN, nie BASE_JEST_REFEM" "TAK" \
    "$(ma_wzorzec "$ERR" "R1 BASE_UNKNOWN")"

usun_wpis T-REF

# =========================================================================
echo ""
echo "== 2. R4 — DRYF GALEZI I DETACHED HEAD =="

zmien T-BASE --branch "$GAL_BAZ"
guard "$WT2" check --task-id T-BASE
sprawdz "T-W-R4 zla galaz w deklaracji -> BLOCK" "1" "$KOD"
sprawdz "T-W-R4 powod to BRANCH_DRIFT" "TAK" "$(ma_wzorzec "$ERR" "R4 BRANCH_DRIFT")"
zmien T-BASE --branch worker

# T-W2: detached HEAD. canonical wskazuje galaz bazowa, a WT3 stoi na A,
# wiec ustawiamy canonical na SHA_A, zeby oddzielic te scene od stale-base.
ustaw_canonical "$SHA_A"
zarejestruj "$WT3" T-DET "$SHA_A" wt3 DETACHED "det.txt" none RUNNING
sprawdz "T-W2 rejestracja z galezia DETACHED" "0" "$KOD"
guard "$WT3" check --task-id T-DET
sprawdz "T-W2 detached + branch DETACHED -> PASS" "0" "$KOD"

rejestr "$WT3" update --task-id T-DET --branch worker
guard "$WT3" check --task-id T-DET
sprawdz "T-W2b detached + nazwa galezi -> BLOCK" "1" "$KOD"
rejestr "$WT3" update --task-id T-DET --branch DETACHED

# T-W1: ten sam wpis widziany z INNEGO worktree daje ten sam werdykt
# co do kolizji. Rejestr jest wspolny przez git common-dir.
guard "$REPO" check --task-id T-DET
sprawdz "T-W1 ten sam wpis czytany z worktree glownego" "1" "$KOD"
sprawdz "T-W1 powodem jest galaz, nie brak wpisu" "TAK" "$(ma_wzorzec "$ERR" "R4 BRANCH_DRIFT")"

usun_wpis T-DET
ustaw_canonical "$GAL_BAZ"

# =========================================================================
echo ""
echo "== 3. KOLIZJE ZAKRESU =="

# T-K1: zakresy rozlaczne.
zarejestruj "$WT2" T-INNY "$SHA_A" repo "$GAL_BAZ" "lib/other.php" none RUNNING
ustaw_pole T-INNY mode WRITE
zmien T-BASE --scope "w.txt"
guard "$WT2" check --task-id T-BASE
sprawdz "T-K1 zakresy rozlaczne -> PASS" "0" "$KOD"

# T-K2: ten sam plik w dwoch `scope`.
zmien T-INNY --scope "w.txt"
guard "$WT2" check --task-id T-BASE
sprawdz "T-K2 ten sam plik w scope -> BLOCK" "1" "$KOD"
sprawdz "T-K2 etykieta pary scope:scope" "TAK" "$(ma_wzorzec "$ERR" "ZAKRES [scope:scope]")"

# T-K5: katalog vs plik w srodku.
zmien T-INNY --scope "cron/"
zmien T-BASE --scope "cron/shoper_build_products.php"
guard "$WT2" check --task-id T-BASE
sprawdz "T-K5 katalog vs plik w nim -> BLOCK" "1" "$KOD"

# T-K7: ta sama relacja BEZ koncowego ukosnika.
zmien T-INNY --scope "cron"
guard "$WT2" check --task-id T-BASE
sprawdz "T-K7 katalog bez ukosnika vs plik w nim -> BLOCK" "1" "$KOD"

# T-K6: prefiks TEKSTOWY, ktory NIE jest prefiksem sciezkowym.
zmien T-INNY --scope "cron/shoper_build_products.php.bak"
guard "$WT2" check --task-id T-BASE
sprawdz "T-K6 x.php vs x.php.bak -> PASS" "0" "$KOD"

# Sasiedni katalog o wspolnym prefiksie tekstowym.
zmien T-INNY --scope "cronjobs/y.php"
zmien T-BASE --scope "cron"
guard "$WT2" check --task-id T-BASE
sprawdz "T-K6b cron vs cronjobs/y.php -> PASS" "0" "$KOD"

# T-K3: kolizja shared_files x shared_files.
zmien T-BASE --scope "w.txt" --shared-files "docs/00_CURRENT_STATE.md"
zmien T-INNY --scope "lib/other.php" --shared-files "docs/00_CURRENT_STATE.md"
guard "$WT2" check --task-id T-BASE
sprawdz "T-K3 ten sam plik w shared_files -> BLOCK" "1" "$KOD"
sprawdz "T-K3 etykieta pary shared:shared" "TAK" "$(ma_wzorzec "$ERR" "ZAKRES [shared:shared]")"

# T-K4/T-K19: kolizja scope x shared_files — regula sumy. Lapie wpis
# NIEPOPRAWNY, ktory wlozyl plik z listy 1a do `scope`.
zmien T-INNY --scope "docs/00_CURRENT_STATE.md" --shared-files none
guard "$WT2" check --task-id T-BASE
sprawdz "T-K4 scope(B) x shared_files(A) -> BLOCK" "1" "$KOD"
sprawdz "T-K4 etykieta pary shared:scope" "TAK" "$(ma_wzorzec "$ERR" "ZAKRES [shared:scope]")"

# T-K8: RELEASED nie blokuje.
zmien T-INNY --scope "w.txt" --shared-files "docs/00_CURRENT_STATE.md" --status RELEASED
guard "$WT2" check --task-id T-BASE
sprawdz "T-K8 kolidujacy wpis RELEASED -> PASS" "0" "$KOD"
sprawdz "T-K8 guard mowi, ze pomija" "TAK" "$(ma_wzorzec "$OUT" "RELEASED, pomijam")"

# T-K9: PAUSED blokuje tak samo jak RUNNING — roszczenie TRWA.
zmien T-INNY --status PAUSED
guard "$WT2" check --task-id T-BASE
sprawdz "T-K9 kolidujacy wpis PAUSED -> BLOCK" "1" "$KOD"
zmien T-INNY --status CLAIMED
guard "$WT2" check --task-id T-BASE
sprawdz "T-K9b kolidujacy wpis CLAIMED -> BLOCK" "1" "$KOD"

# T-K10: ten sam worktree = wspolny indeks i HEAD, nawet przy rozlacznych
# zakresach.
zmien T-INNY --scope "lib/other.php" --shared-files none --worktree wt2 --branch worker
guard "$WT2" check --task-id T-BASE
sprawdz "T-K10 ten sam worktree, zakresy rozlaczne -> BLOCK" "1" "$KOD"
sprawdz "T-K10 powodem jest WORKTREE" "TAK" "$(ma_wzorzec "$ERR" "K WORKTREE")"

# T-K11: ta sama galaz w ROZNYCH worktree -> OSTRZEZENIE, nie blokada.
zmien T-INNY --worktree wt-inny
guard "$WT2" check --task-id T-BASE
sprawdz "T-K11 ta sama galaz, inny worktree -> PASS" "0" "$KOD"
sprawdz "T-K11 ale z ostrzezeniem" "TAK" "$(ma_wzorzec "$ERR" "K GALAZ")"

# --- T-K12/T-K13: READ-ONLY NIE TWORZY KOLIZJI (QR-D, DoD punkt 7) --------
#
# Te dwie sceny sa JEDYNYM dowodem, ze brama WRITE <-> WRITE w regule K
# cokolwiek robi. Bez nich mutacja neutralizujaca te brame przechodzi caly
# harness bez ani jednego FAIL — zmierzone (mutacja M9), i to jest powod,
# dla ktorego tu stoja. Wszystkie pozostale sceny kolizji uzywaja wpisow
# WRITE po obu stronach, wiec nie odrozniaja bramy od jej braku.
#
# Kierunek 1: CUDZY wpis jest READ-ONLY.
zmien T-BASE --scope "w.txt" --shared-files none
zarejestruj "$WT2" T-KRO "$SHA_A" wt-ro galro "w.txt" none RUNNING
ustaw_pole T-KRO mode READ-ONLY
guard "$WT2" check --task-id T-BASE
sprawdz "T-K12 cudzy wpis READ-ONLY na tym samym pliku -> PASS" "0" "$KOD"
sprawdz "T-K12 guard nazywa powod pominiecia" "TAK" \
    "$(ma_wzorzec "$OUT" "brak pary WRITE-WRITE")"

# Kierunek 2: to WLASNY wpis jest READ-ONLY, cudzy pozostaje WRITE.
ustaw_pole T-KRO mode WRITE
ustaw_pole T-BASE mode READ-ONLY
guard "$WT2" check --task-id T-BASE
sprawdz "T-K13 wlasny wpis READ-ONLY wobec cudzego WRITE -> PASS" "0" "$KOD"
ustaw_pole T-BASE mode WRITE

# --- T-K14: NIEROZPOZNANY tryb cudzego wpisu -> BLOCK ---------------------
# "READ-ONLY nie blokuje" dotyczy wartosci ROZPOZNANEJ. Wpis z `mode` pustym,
# z literowka albo z `write` malymi literami MUSI liczyc sie jak kolidujacy —
# przed QR-D guard taki wpis blokowal, wiec przepuszczenie go byloby REGRESJA,
# a nie luka nowej sciezki. Zgloszone i odtworzone przez code-review.
ustaw_pole T-KRO mode write
guard "$WT2" check --task-id T-BASE
sprawdz "T-K14 nierozpoznany tryb cudzego wpisu -> BLOCK" "1" "$KOD"
sprawdz "T-K14 powod nazywa nierozpoznany tryb" "TAK" \
    "$(ma_wzorzec "$ERR" "nierozpoznany tryb")"

# --- T-K15: NIEROZPOZNANY tryb WLASNEGO wpisu -> BLOCK --------------------
#
# LUSTRO T-K14, i to jest cala tresc tej sceny. T-K14 domknelo brame trybu
# po stronie CUDZEJ i zostawilo strone WLASNA bez kontroli — a `MOJ_MODE`
# wchodzi do tego samego porownania z literalem "WRITE". Skutek byl SZERSZY
# niz przy T-K14: jedna literowka we WLASNYM wpisie wylaczala porownanie
# zakresow dla WSZYSTKICH cudzych wpisow naraz, wiec guard drukowal
# BRAK PRZESZKOD kodem 0 przy realnej kolizji.
#
# Zmierzone wobec `HEAD` przed poprawka: `write`, `Write` i `wr` dawaly
# rc=0, podczas gdy guard z HEAD dawal rc=1 dla kazdego. Regresja, nie luka.
# Pusty `mode` lapal juz `kompletny` — dlatego sam pusty NIE wystarczyl
# jako dowod i sceny musza cwiczyc wartosc NIEPOPRAWNA, nie brakujaca.
ustaw_pole T-KRO mode WRITE
for _zly in write Write wr READ_ONLY; do
    ustaw_pole T-BASE mode "$_zly"
    guard "$WT2" check --task-id T-BASE
    sprawdz "T-K15 wlasny tryb '$_zly' -> BLOCK" "1" "$KOD"
    sprawdz "T-K15 '$_zly' powod nazywa WLASNY wpis" "TAK" \
        "$(ma_wzorzec "$ERR" "wlasny wpis ma nierozpoznany tryb")"
done
ustaw_pole T-BASE mode WRITE

# --- T-K16..T-K18: brama trybu NIE MOZE stac nad kontrolami od trybu -----
#     NIEZALEZNYMI
#
# Brama WRITE <-> WRITE trafila pierwotnie PONAD `kompletny`, `task_id`,
# `format` i `K WORKTREE`. Kazda z tych kontroli jest od trybu niezalezna,
# wiec brama cofala je wszystkie do stanu "przepusc", gdy ktorakolwiek
# strona byla READ-ONLY. Zmierzone wobec `HEAD`: cztery rozjazdy.
#
# Najpowazniejsze jest K WORKTREE: wspolny worktree to wspolny indeks
# i wspolny HEAD, wiec commit sesji WRITE zabiera zmiany sesji READ-ONLY
# DOKLADNIE TAK SAMO. Uzaleznienie tej blokady od trybu przeczylo komentarzowi
# stojacemu trzy linie nizej w samym guardzie.

# T-K16: ten sam worktree, zakresy ROZLACZNE, jedna strona READ-ONLY.
zmien T-KRO --scope "lib/inny.php" --shared-files none --worktree wt2
ustaw_pole T-BASE mode READ-ONLY
guard "$WT2" check --task-id T-BASE
sprawdz "T-K16 ten sam worktree, wlasny READ-ONLY -> BLOCK" "1" "$KOD"
sprawdz "T-K16 powodem jest WORKTREE, nie zakres" "TAK" \
    "$(ma_wzorzec "$ERR" "K WORKTREE")"

ustaw_pole T-BASE mode WRITE
ustaw_pole T-KRO mode READ-ONLY
guard "$WT2" check --task-id T-BASE
sprawdz "T-K16 ten sam worktree, cudzy READ-ONLY -> BLOCK" "1" "$KOD"
sprawdz "T-K16 powodem jest WORKTREE takze w te strone" "TAK" \
    "$(ma_wzorzec "$ERR" "K WORKTREE")"

# KONTROLA POZYTYWNA — OBIE strony READ-ONLY w tym samym worktree PRZECHODZA.
# Bez niej obie asercje wyzej dalyby sie spelnic przez "blokuj zawsze".
# Blokada wymaga CO NAJMNIEJ JEDNEJ strony WRITE: zagrozeniem jest wspolny
# indeks i HEAD, a dwie sesje czytajace nie maja sobie czego zabrac.
# Canonical DoD punkt 7 nazywa blokowanie dwoch taskow READ-ONLY defektem.
ustaw_pole T-BASE mode READ-ONLY
guard "$WT2" check --task-id T-BASE
sprawdz "T-K16 OBIE strony READ-ONLY, ten sam worktree -> PASS" "0" "$KOD"
ustaw_pole T-BASE mode WRITE
usun_wpis T-KRO

# T-K17: cudzy AKTYWNY `format: 1` READ-ONLY. Tabela legacy z `docs/00` §G
# mowi `format 1 + CLAIMED/RUNNING/PAUSED -> BLOCK` BEZ warunku na tryb.
# Przepuszczenie go zmienialoby regule canonical po cichu, w diffie kodu.
legacy1 T-KLEG "$SHA_A" wt-leg gal-leg "opis proza (nieporownywalny)" RUNNING
ustaw_pole T-KLEG mode READ-ONLY
guard "$WT2" check --task-id T-BASE
sprawdz "T-K17 cudzy aktywny format:1 READ-ONLY -> BLOCK" "1" "$KOD"
sprawdz "T-K17 powodem jest FORMAT" "TAK" "$(ma_wzorzec "$ERR" "ma format")"
usun_wpis T-KLEG

# T-K18: cudzy AKTYWNY READ-ONLY, `task_id` niezgodny z nazwa pliku.
# Kontrola tozsamosci wpisu jest od trybu niezalezna — wpis, ktory klamie
# o wlasnym identyfikatorze, jest nierozstrzygalny niezaleznie od tego,
# co deklaruje w `mode`.
zarejestruj "$WT2" T-KID "$SHA_A" wt-kid gal-kid "lib/kid.php" none RUNNING
ustaw_pole T-KID mode READ-ONLY
ustaw_pole T-KID task_id T-CALKIEM-INNY
guard "$WT2" check --task-id T-BASE
sprawdz "T-K18 cudzy aktywny RO, task_id != nazwa pliku -> BLOCK" "1" "$KOD"
sprawdz "T-K18 powodem jest niezgodny task_id" "TAK" \
    "$(ma_wzorzec "$ERR" "niezgodny z nazwa pliku")"
usun_wpis T-KID

usun_wpis T-INNY

# =========================================================================
echo ""
echo "== 4. LEGACY format 1 — KOREKTA OPERATORA =="
#
# RELEASED nie rosci sobie zakresu, wiec stary wpis NIE MOZE wymuszac
# recznego sprzatania rejestru tylko po to, zeby guard ruszyl. Wpis AKTYWNY
# jest odwrotnie: jego opisowy `scope` nie daje sie porownac, wiec fail-closed.

legacy1 T-LEG "$SHA_A" wt-stary worker "opis (proza) bez sciezek" RELEASED
guard "$WT2" check --task-id T-BASE
sprawdz "T-L1 format 1 + RELEASED -> IGNORE, PASS" "0" "$KOD"

legacy1 T-LEG "$SHA_A" wt-stary worker "opis (proza) bez sciezek" RUNNING
guard "$WT2" check --task-id T-BASE
sprawdz "T-L2 format 1 + RUNNING -> BLOCK" "1" "$KOD"
sprawdz "T-L2 powod nazywa format" "TAK" "$(ma_wzorzec "$ERR" "ma format 1")"

legacy1 T-LEG "$SHA_A" wt-stary worker "opis (proza)" PAUSED
guard "$WT2" check --task-id T-BASE
sprawdz "T-L3 format 1 + PAUSED -> BLOCK" "1" "$KOD"

legacy1 T-LEG "$SHA_A" wt-stary worker "opis (proza)" CLAIMED
guard "$WT2" check --task-id T-BASE
sprawdz "T-L4 format 1 + CLAIMED -> BLOCK" "1" "$KOD"

# `list` MUSI nadal czytac wpis format 1 — inaczej podbicie formatu wylaczyloby
# rejestr dokladnie tam, gdzie ma sluzyc.
legacy1 T-LEG "$SHA_A" wt-stary worker "opis (proza)" RELEASED
rejestr "$WT2" list
sprawdz "T-L5 list czyta wpis format 1 (kod 0)" "0" "$KOD"
sprawdz "T-L5 wpis widoczny, nie oznaczony jako uszkodzony" "TAK" \
    "$(ma_wzorzec "$OUT" "T-LEG	RELEASED")"

# Wlasny wpis w formacie 1 jest wezszym przypadkiem: zignorowac go nie mozna.
guard "$WT2" check --task-id T-LEG
sprawdz "T-L6 WLASNY wpis format 1 -> BLOCK nawet gdy RELEASED" "1" "$KOD"
sprawdz "T-L6 komunikat podaje komende migracji" "TAK" "$(ma_wzorzec "$ERR" "update --task-id")"
# RECEPTA WLASNA MUSI NIESC WYJSCIE PRZEZ `RELEASED`. Od QR-D `update`
# odmawia, gdy migrowany wpis jest AKTYWNY, WRITE-owy i kolidujacy — czyli
# dokladnie wtedy, gdy recepta jest potrzebna. Recepta dla wpisu CUDZEGO
# ta parentetyke miala od QR-C; wlasna jej nie miala, wiec byla WYKONALNA
# tylko w przypadku, w ktorym i tak nic nie blokowalo. Zgloszone przez
# code-review jako asercja obiecujaca wiecej, niz mierzy.
sprawdz "T-L6 recepta wlasna niesie wyjscie przez RELEASED" "TAK" \
    "$(ma_wzorzec "$ERR" "status RELEASED")"

usun_wpis T-LEG

# =========================================================================
echo ""
echo "== 5. WPISY NIEROZSTRZYGALNE — FAIL CLOSED =="

# Kontrola bazowa, tak jak przed scenami R3. Bez niej kod 1 z ponizszych
# asercji moglby pochodzic z dowolnej wczesniejszej mutacji, a test i tak
# by przeszedl — status T-BASE bylby WYWNIOSKOWANY, nie potwierdzony.
guard "$WT2" check --task-id T-BASE
sprawdz "stan bazowy przed sekcja 5 -> PASS" "0" "$KOD"

printf 'format: 9\ntask_id: T-FMT\nstatus: RUNNING\n' > "$KAT_TASKI/T-FMT.task"
guard "$WT2" check --task-id T-BASE
sprawdz "T-N1 nieobslugiwany format -> BLOCK" "1" "$KOD"
usun_wpis T-FMT

printf 'format: 2\ntask_id: T-NF\nowner: o\napproved_base: b\nworktree: w\nbranch: br\nmode: WRITE\nscope: x.php\nshared_files: none\nstatus: RUNNING\ndependencies: none\nnowe_pole: cos\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    > "$KAT_TASKI/T-NF.task"
guard "$WT2" check --task-id T-BASE
sprawdz "T-N2 nieznane pole (nowsza wersja) -> BLOCK" "1" "$KOD"
usun_wpis T-NF

printf 'format: 2\ntask_id: T-BRAK\nowner: o\napproved_base: b\nworktree: w\nbranch: br\nmode: WRITE\nshared_files: none\nstatus: RUNNING\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    > "$KAT_TASKI/T-BRAK.task"
guard "$WT2" check --task-id T-BASE
sprawdz "T-N3 AKTYWNY wpis bez pola scope -> BLOCK" "1" "$KOD"
usun_wpis T-BRAK

printf 'format: 2\ntask_id: T-ST\nowner: o\napproved_base: b\nworktree: w\nbranch: br\nmode: WRITE\nscope: x.php\nshared_files: none\nstatus: DONE\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    > "$KAT_TASKI/T-ST.task"
guard "$WT2" check --task-id T-BASE
sprawdz "T-N4 status spoza slownika (DONE z docs/00) -> BLOCK" "1" "$KOD"
usun_wpis T-ST

printf 'format: 2\ntask_id: INNA-NAZWA\nowner: o\napproved_base: b\nworktree: w\nbranch: br\nmode: WRITE\nscope: x.php\nshared_files: none\nstatus: RUNNING\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    > "$KAT_TASKI/T-NAZWA.task"
guard "$WT2" check --task-id T-BASE
sprawdz "T-N5 task_id niezgodny z nazwa pliku -> BLOCK" "1" "$KOD"
usun_wpis T-NAZWA

# Wpis format 2 z proza w `scope` (wstawiony recznie, z pominieciem narzedzia).
printf 'format: 2\ntask_id: T-PROZA\nowner: o\napproved_base: b\nworktree: w\nbranch: br\nmode: WRITE\nscope: modul cron (glownie lib)\nshared_files: none\nstatus: RUNNING\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    > "$KAT_TASKI/T-PROZA.task"
guard "$WT2" check --task-id T-BASE
sprawdz "T-N6 format 2 z proza w scope -> BLOCK" "1" "$KOD"
# `list` musi nazwac ten sam wpis niespojnym — inaczej narzedzia rozjezdzaja sie
# co do tego, ktory wpis jest zdrowy.
rejestr "$WT2" list
sprawdz "T-N6b list oznacza go jako NIESPOJNY" "TAK" "$(ma_wzorzec "$OUT" "zla-sciezka:scope")"
usun_wpis T-PROZA

# Katalog udajacy wpis — `[ -f ]` obok `[ -r ]`.
mkdir -p "$KAT_TASKI/T-KAT.task" || exit 2
guard "$WT2" check --task-id T-BASE
sprawdz "T-N7 katalog o nazwie <id>.task -> BLOCK, nie wysypka" "1" "$KOD"
rmdir "$KAT_TASKI/T-KAT.task" || exit 2

guard "$WT2" check --task-id NIE-ISTNIEJE
sprawdz "T-N8 wlasny task niezarejestrowany -> BLOCK (nie PASS)" "1" "$KOD"

# --- WLASNY wpis nierozstrzygalny -----------------------------------------
#
# Scenariusze wyzej ustawiaja uszkodzenie na CUDZYM wpisie, a `--task-id`
# wskazuje zdrowy T-BASE. Galezie kontrolne dla WLASNEGO wpisu (linie tuz po
# `wczytaj "$MOJ_PLIK"`) sa osobnym kodem z osobnymi komunikatami i do tej
# pory nie mialy ani jednej asercji — regresja w rodzaju brakujacego `exit 1`
# przeszlaby niezauwazona.

printf 'format: 9\ntask_id: T-WLASNY\nstatus: RUNNING\n' > "$KAT_TASKI/T-WLASNY.task"
guard "$WT2" check --task-id T-WLASNY
sprawdz "T-W-N1 WLASNY wpis w nieobslugiwanym formacie -> BLOCK" "1" "$KOD"
sprawdz "T-W-N1 komunikat dotyczy WLASNEGO wpisu" "TAK" \
    "$(ma_wzorzec "$ERR" "wlasny wpis")"

printf 'format: 2\ntask_id: T-WLASNY\nowner: o\napproved_base: %s\nworktree: w\nbranch: worker\nmode: WRITE\nscope: x.php\nshared_files: none\nstatus: RUNNING\ndependencies: none\nnowe_pole: cos\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    "$SHA_A" > "$KAT_TASKI/T-WLASNY.task"
guard "$WT2" check --task-id T-WLASNY
sprawdz "T-W-N2 WLASNY wpis z nieznanym polem -> BLOCK" "1" "$KOD"
sprawdz "T-W-N2 komunikat mowi o nowszej wersji" "TAK" \
    "$(ma_wzorzec "$ERR" "nowsza wersja")"

printf 'format: 2\ntask_id: T-WLASNY\nowner: o\napproved_base: %s\nworktree: w\nbranch: worker\nmode: WRITE\nshared_files: none\nstatus: RUNNING\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    "$SHA_A" > "$KAT_TASKI/T-WLASNY.task"
guard "$WT2" check --task-id T-WLASNY
sprawdz "T-W-N3 WLASNY wpis bez pola scope -> BLOCK" "1" "$KOD"
sprawdz "T-W-N3 komunikat nazywa brakujace pole" "TAK" \
    "$(ma_wzorzec "$ERR" "brak pola: scope")"

printf 'format: 2\ntask_id: INNE-ID\nowner: o\napproved_base: %s\nworktree: w\nbranch: worker\nmode: WRITE\nscope: x.php\nshared_files: none\nstatus: RUNNING\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    "$SHA_A" > "$KAT_TASKI/T-WLASNY.task"
guard "$WT2" check --task-id T-WLASNY
sprawdz "T-W-N4 WLASNY wpis z niezgodnym task_id -> BLOCK" "1" "$KOD"

printf 'format: 2\ntask_id: T-WLASNY\nowner: o\napproved_base: %s\nworktree: w\nbranch: worker\nmode: WRITE\nscope: x.php\nshared_files: none\nstatus: DONE\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    "$SHA_A" > "$KAT_TASKI/T-WLASNY.task"
guard "$WT2" check --task-id T-WLASNY
sprawdz "T-W-N6 WLASNY wpis ze statusem spoza slownika -> BLOCK" "1" "$KOD"
sprawdz "T-W-N6 komunikat nazywa nierozpoznany status" "TAK" \
    "$(ma_wzorzec "$ERR" "nierozpoznany status")"

printf 'format: 2\ntask_id: T-WLASNY\nowner: o\napproved_base: %s\nworktree: w\nbranch: worker\nmode: WRITE\nscope: modul cron (glownie lib)\nshared_files: none\nstatus: RUNNING\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    "$SHA_A" > "$KAT_TASKI/T-WLASNY.task"
guard "$WT2" check --task-id T-WLASNY
sprawdz "T-W-N7 WLASNY wpis format 2 z proza w scope -> BLOCK" "1" "$KOD"
sprawdz "T-W-N7 komunikat nazywa pole scope" "TAK" \
    "$(ma_wzorzec "$ERR" "niepoprawne pole scope")"

usun_wpis T-WLASNY
mkdir -p "$KAT_TASKI/T-WLASNY.task" || exit 2
guard "$WT2" check --task-id T-WLASNY
sprawdz "T-W-N5 WLASNY wpis jako KATALOG -> BLOCK, nie wysypka" "1" "$KOD"
rmdir "$KAT_TASKI/T-WLASNY.task" || exit 2

# --- W-C: recepta z komunikatu guarda MUSI dzialac ------------------------
#
# Guard blokuje aktywny wpis `format: 1` i podaje polecenie naprawcze.
# Wczesniejsze brzmienie ("zwolnij go --status RELEASED") KONCZYLO SIE ODMOWA,
# bo `update` migruje wpis i waliduje TAKZE pola nietkniete. Operator, ktory
# poszedlby za komunikatem, wpadalby w slepy zaulek — a narzedzie nie ma
# polecenia kasowania, wiec kolejnym krokiem bylby `rm`, czyli utrata danych.
legacy1 T-REC "$SHA_A" wt-stary worker "opis (proza) bez sciezek" RUNNING
guard "$WT2" check --task-id T-BASE
sprawdz "T-REC1 aktywny wpis format 1 blokuje" "1" "$KOD"
# Recepta dla wpisu CUDZEGO niesie kontr-ramke (to jest CUDZE roszczenie,
# nalezy do koordynatora, zwolnienie go po to, by przejsc wlasna odmowe,
# jest OBEJSCIEM enforcementu). Jest to kontrola WYLACZNIE tekstowa, wiec
# bez tej asercji jej skasowanie przechodzi harness bez FAIL.
sprawdz "T-REC1 recepta cudzego wpisu nazywa je CUDZYM roszczeniem" "TAK" \
    "$(ma_wzorzec "$ERR" "CUDZE roszczenie")"
sprawdz "T-REC1 recepta nazywa zwolnienie OBEJSCIEM enforcementu" "TAK" \
    "$(ma_wzorzec "$ERR" "OBEJSCIEM enforcementu")"
rejestr "$WT2" update --task-id T-REC --status RELEASED
sprawdz "T-REC2 samo --status RELEASED NADAL odmawia (to nie jest recepta)" "1" "$KOD"
rejestr "$WT2" update --task-id T-REC --scope none --shared-files none --status RELEASED
sprawdz "T-REC3 recepta z komunikatu (--scope + --shared-files) DZIALA" "0" "$KOD"
guard "$WT2" check --task-id T-BASE
sprawdz "T-REC4 po migracji wpis juz nie blokuje" "0" "$KOD"
usun_wpis T-REC

# --- W-D: wielkosc liter ---------------------------------------------------
#
# Stacja operatora jest windowsowa, wiec `Docs/x.md` i `docs/x.md` to JEDEN
# plik. Bez normalizacji dwa taski dostawaly "zakres rozlaczny" i mogly pisac
# do niego rownolegle — jedyne miejsce w porownywaniu sciezek idace w strone
# fail-OPEN.
# WLASNY zakres ma pisownie MIESZANA, a nie same male litery. Inaczej asercja
# na pisownie wlasnego wpisu nie miala sily: fallback `PARA_A=$_x` zwracalby
# wersje zmalowana IDENTYCZNA z oryginalem, wiec `element()` moglby zwracac
# pustke i nikt by tego nie zauwazyl.
zmien T-BASE --scope "Docs/x.MD" --shared-files none
zarejestruj "$WT2" T-CASE "$SHA_A" wt-inny inna "dOcS/X.md" none RUNNING
ustaw_pole T-CASE mode WRITE
guard "$WT2" check --task-id T-BASE
sprawdz "T-CASE rozna pisownia tej samej sciezki -> BLOCK" "1" "$KOD"

# Werdykt to za malo. `element()` istnieje WYLACZNIE po to, zeby komunikat
# pokazal pisownie ZADEKLAROWANA, a nie zmalowana — bez tych dwoch asercji
# funkcja mogla zwracac pusto albo nie ten element i harness nadal swiecil
# na zielono (zmierzone mutacja w review: `return 1` oraz off-by-one, obie
# NIEWYKRYTE). Werdykt zostaje wtedy poprawny, a diagnostyka klamie.
sprawdz "T-CASE komunikat pokazuje ORYGINALNA pisownie CUDZEGO wpisu" "TAK" \
    "$(ma_wzorzec "$ERR" "rosci sobie 'dOcS/X.md'")"
sprawdz "T-CASE komunikat pokazuje ORYGINALNA pisownie WLASNEGO wpisu" "TAK" \
    "$(ma_wzorzec "$ERR" "koliduje z twoim 'Docs/x.MD'")"

usun_wpis T-CASE
zmien T-BASE --scope "w.txt"

# --- W-D2: `none` w KAZDEJ pisowni jest odrzucane przy ZAPISIE -------------
#
# Porownanie sciezek jest nieczule na wielkosc liter, a kontrola literalu
# `none` byla czula. Skutek zmierzony w review: `NONE` i `None` przechodzily
# JAKO SCIEZKA, `przetnij` malowal je na `none` i dwa taski o ROZLACZNYM
# zakresie dostawaly blokade na slowie `none`. Odrzucamy wiec przy zapisie,
# zeby wpis niejednoznaczny w ogole nie powstal.
for _pis in NONE None nOnE; do
    zarejestruj "$WT2" T-NONE "$SHA_A" w b "$_pis" none CLAIMED
    sprawdz "T-NONE1 '$_pis' jako scope -> ODMOWA przy zapisie" "1" "$KOD"
    zarejestruj "$WT2" T-NONE "$SHA_A" w b "a.php" "$_pis" CLAIMED
    sprawdz "T-NONE1 '$_pis' jako shared-files -> ODMOWA przy zapisie" "1" "$KOD"
done
# Kontrola POZYTYWNA: literal malymi literami nadal dziala. Bez niej powyzsza
# petla przechodzilaby takze wtedy, gdyby `none` przestalo byc akceptowane
# w ogole — czyli gdyby regula zepsula sie w druga strone.
zarejestruj "$WT2" T-NONE "$SHA_A" w b "none" none CLAIMED
sprawdz "T-NONE2 literal 'none' malymi literami NADAL przechodzi" "0" "$KOD"
usun_wpis T-NONE
# `none` jako ELEMENT listy pozostaje odrzucone, w kazdej pisowni.
zarejestruj "$WT2" T-NONE3 "$SHA_A" w b "NONE a.php" none CLAIMED
sprawdz "T-NONE3 'NONE' jako element listy -> ODMOWA" "1" "$KOD"

# --- W-E: guard NIE WYPUSZCZA bajtow sterujacych z pliku rejestru ----------
#
# `bezpieczny()` ma jawny model zagrozenia zapisany nad funkcja: ESC z pliku
# rejestru trafilby wprost na terminal, a CR pozwolilby nadpisac poczatek
# wiersza i pokazac werdykt INNY niz faktyczny. Rejestr pisza rownolegle
# sesje, wiec wartosc nie musi pochodzic od operatora.
#
# `tests/task_registry_test.sh` ma te scene dla rejestru; guard drukuje te same
# wartosci z tego samego dysku i do tej rundy nie mial jej wcale (mutacja
# usuwajaca caly filtr dawala w review 142/0). `bezpieczny` jest przy tym
# SWIADOMIE poza blokiem WSPOLNE (inna szerokosc obciecia), wiec porownanie
# bajtowe blokow tez go nie pilnuje — bez tej sceny kontrola nie jest
# pilnowana w ZADNYM wymiarze.
printf 'format: 2\ntask_id: T-ESC\nowner: o\napproved_base: %s\nworktree: w\nbranch: b\nmode: READ-ONLY\nscope: w.txt\nshared_files: none\nstatus: RUN\033[31mNING\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    "$SHA_A" > "$KAT_TASKI/T-ESC.task"
guard "$WT2" check --task-id T-BASE
sprawdz "T-ESC nierozpoznany status -> BLOCK" "1" "$KOD"
# `grep -c` przy zerze trafien DRUKUJE `0` i konczy kodem 1, wiec `|| echo 0`
# dokladalby DRUGIE zero i asercja porownywalaby "0\n0" z "0".
sprawdz "T-ESC bajt ESC NIE trafia na stderr" "0" \
    "$(LC_ALL=C grep -c "$(printf '\033')" "$ERR" 2>/dev/null)"
sprawdz "T-ESC bajt ESC NIE trafia na stdout" "0" \
    "$(LC_ALL=C grep -c "$(printf '\033')" "$OUT" 2>/dev/null)"
usun_wpis T-ESC

# --- W-E2: kanal STDOUT tez musi byc filtrowany ----------------------------
#
# Asercja stdout w T-ESC ma zerowa sile: tamten wpis ma NIEROZPOZNANY status,
# wiec jego wartosci ida wylacznie na stderr i asercja stdout nie moze zawiesc
# przy pojedynczej usterce. Zmierzone: usuniecie `bezpieczny` z linii stdout
# `K -- <id>: <status>, pomijam` przechodzilo caly harness.
#
# Model zagrozenia nad `bezpieczny` mowi o TERMINALU SESJI, nie o jednym
# strumieniu — a to jest jedyna linia, ktora drukuje wartosc z CUDZEGO wpisu
# na stdout. Status `RELEASED` jest rozstrzygany PRZED kontrola zgodnosci
# `task_id` z nazwa pliku, wiec taka wartosc faktycznie tam dociera.
printf 'format: 2\ntask_id: T-ESC2\033[31mX\nowner: o\napproved_base: %s\nworktree: w\nbranch: b\nmode: READ-ONLY\nscope: zupelnie/inny.txt\nshared_files: none\nstatus: RELEASED\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    "$SHA_A" > "$KAT_TASKI/T-ESC2.task"
guard "$WT2" check --task-id T-BASE
sprawdz "T-ESC2 wpis RELEASED nie blokuje" "0" "$KOD"
sprawdz "T-ESC2 guard PRZECZYTAL wpis (linia 'pomijam')" "TAK" \
    "$(ma_wzorzec "$OUT" ", pomijam")"
sprawdz "T-ESC2 bajt ESC NIE trafia na stdout" "0" \
    "$(LC_ALL=C grep -c "$(printf '\033')" "$OUT" 2>/dev/null)"
usun_wpis T-ESC2

# --- W-G: wartosc z rejestru NIE trafia do RECEPTY do wykonania ------------
#
# `w_recepcie` jest jedyna ochrona przed wklejeniem ladunku w srodek polecenia,
# ktore operator ma WYKONAC (T-REC podnosi wykonalnosc recepty do rangi
# wymagania). Bez tej sceny mozna bylo usunac cala sanityzacje — mutacja
# `w_recepcie() { printf '%s' "$1"; }` przechodzila harness bez jednego FAIL.
#
# Wektorem jest `task_id` CUDZEGO wpisu: nie przechodzi on `sprawdz_id`,
# a jedynie musi zgadzac sie z nazwa pliku. Recepta migracji legacy wkleja go
# do polecenia `task_registry.sh update --task-id ...`.
printf 'format: 1\ntask_id: T-INJ;id\nowner: o\napproved_base: %s\nworktree: wt-obcy\nbranch: inna\nmode: WRITE\nscope: opisowy zakres\nshared_files: none\nstatus: RUNNING\ndependencies: none\ncreated_at: 2026-01-01T00:00:00Z\nupdated_at: 2026-01-01T00:00:00Z\n' \
    "$SHA_A" > "$KAT_TASKI/T-INJ;id.task"
guard "$WT2" check --task-id T-BASE
sprawdz "T-INJ aktywny wpis legacy -> BLOCK" "1" "$KOD"
sprawdz "T-INJ recepta niesie PLACEHOLDER, nie wartosc z dysku" "TAK" \
    "$(ma_wzorzec "$ERR" "--task-id '<TASK_ID_Z_NAZWY_PLIKU>'")"
sprawdz "T-INJ ladunek NIE trafia do recepty" "NIE" \
    "$(ma_wzorzec "$ERR" "--task-id 'T-INJ;id'")"
rm -f "$KAT_TASKI/T-INJ;id.task"

# Kontrola POZYTYWNA: wartosc czysta MUSI byc wyechowana, inaczej recepta
# przestalaby byc wykonalna. Bez tej asercji mutacja "zawsze placeholder"
# przechodzilaby harness rownie cicho jak "nigdy placeholder".
legacy1 T-INJOK "$SHA_A" wt-obcy inna "opisowy zakres" RUNNING
guard "$WT2" check --task-id T-BASE
sprawdz "T-INJOK czysty task_id JEST echowany w recepcie" "TAK" \
    "$(ma_wzorzec "$ERR" "--task-id 'T-INJOK'")"
usun_wpis T-INJOK

# --- W-F: guard czyta wpis z koncami linii CRLF ----------------------------
#
# README rejestru kaze naprawiac wpisy RECZNIE, a stacja jest windowsowa —
# Notepad zapisze CRLF. `wczytaj()` guarda ma na to strip, ale wszystkie wpisy
# w tym harnessie powstaja z LF, wiec strip byl nietestowany (mutacja
# usuwajaca go dawala w review 142/0). Reakcja guarda na nierozpoznany wpis
# to BLOKADA, wiec operator z Notepadem po cichu zablokowalby sobie rejestr.
#
# Asercja jest na TRESC, nie na kod: chodzi o dowod, ze guard wpis PRZECZYTAL
# i sklasyfikowal jako RELEASED, a nie o to, ze sie nie wywrocil.
printf 'format: 2\r\ntask_id: T-CRLF\r\nowner: o\r\napproved_base: %s\r\nworktree: w\r\nbranch: b\r\nmode: READ-ONLY\r\nscope: zupelnie/inny.txt\r\nshared_files: none\r\nstatus: RELEASED\r\ndependencies: none\r\ncreated_at: 2026-01-01T00:00:00Z\r\nupdated_at: 2026-01-01T00:00:00Z\r\n' \
    "$SHA_A" > "$KAT_TASKI/T-CRLF.task"
guard "$WT2" check --task-id T-BASE
sprawdz "T-CRLF wpis z CRLF nie blokuje" "0" "$KOD"
sprawdz "T-CRLF guard PRZECZYTAL wpis i uznal go za RELEASED" "TAK" \
    "$(ma_wzorzec "$OUT" "T-CRLF: RELEASED, pomijam")"
usun_wpis T-CRLF

# --- W-A: bloki wspolne musza byc IDENTYCZNE CO DO BAJTU -------------------
#
# Ten sam idiom co wyciecie bloku `awk` po markerach w tests/githooks_layer1_test.sh.
# Powstal, bo kopia `sprawdz_id` w guardzie rozjechala sie z wersja w rejestrze
# JUZ W PIERWSZYM COMMICIE duplikacji i przeszla caly harness bez jednego FAIL.
for _blok in A B C; do
    _a=$(sed -n "/^# --- WSPOLNE-$_blok START/,/^# --- WSPOLNE-$_blok END/p" "$REJ")
    _b=$(sed -n "/^# --- WSPOLNE-$_blok START/,/^# --- WSPOLNE-$_blok END/p" "$GUARD")
    sprawdz "blok WSPOLNE-$_blok jest niepusty w rejestrze" "TAK" \
        "$(if [ -n "$_a" ]; then echo TAK; else echo NIE; fi)"
    sprawdz "blok WSPOLNE-$_blok jest niepusty w guardzie" "TAK" \
        "$(if [ -n "$_b" ]; then echo TAK; else echo NIE; fi)"
    sprawdz "blok WSPOLNE-$_blok identyczny w obu plikach" "$_a" "$_b"
done

# =========================================================================
echo ""
echo "== 6. GRAMATYKA SCIEZEK NA WEJSCIU (task_registry.sh) =="

# Proza z interpunkcja — tak wygladaly WSZYSTKIE trzy wpisy, ktore realnie
# zyly w rejestrze przed QR-C.
zarejestruj "$WT2" T-G1 "$SHA_A" w b "scripts/x.sh (komentarz naglowka)" none CLAIMED
sprawdz "T-G1 register z proza w nawiasie -> ODMOWA" "1" "$KOD"

zarejestruj "$WT2" T-G1b "$SHA_A" w b "review diffu QR-B; edycja: lib/x.php" none CLAIMED
sprawdz "T-G1b register z proza ze srednikiem -> ODMOWA" "1" "$KOD"

# GRANICA GRAMATYKI, UDOKUMENTOWANA ASERCJA — nie przeoczenie.
# Kontrola jest SKLADNIOWA, a `cron` i `lib` sa poprawnymi sciezkami
# jednosegmentowymi i MUSZA nimi byc. Dlatego proza ze samych golych slow
# przechodzi i jest interpretowana jako lista plikow w roocie.
# Kierunek bledu jest fail-closed: taki wpis roszczy sobie WIECEJ, niz autor
# napisal, wiec guard blokuje za duzo, a nie za malo. Uzasadnienie, dlaczego
# nie dokladamy tu heurystyki: naglowek `task_registry.sh`.
zarejestruj "$WT2" T-G1c "$SHA_A" w b "modul cron i lib" none CLAIMED
sprawdz "T-G1c GRANICA: proza z golych slow PRZECHODZI jako lista sciezek" "0" "$KOD"
rejestr "$WT2" show --task-id T-G1c
sprawdz "T-G1c zapisana doslownie, bez interpretacji" "TAK" \
    "$(ma_wzorzec "$OUT" "scope: modul cron i lib")"
# Skutek jest fail-closed: token `cron` roszczy sobie CALY katalog `cron/`.
zmien T-BASE --scope "cron/x.php" --shared-files none
zmien T-G1c --status RUNNING --worktree wt-obcy --branch inna --mode WRITE
guard "$WT2" check --task-id T-BASE
sprawdz "T-G1d skutek granicy jest fail-closed: 'cron' blokuje cron/x.php" "1" "$KOD"
# Trafienie pada na DRUGI token listy ("modul cron i lib"), wiec ta asercja
# jest jedyna, ktora lapie off-by-one w `element()` — przy indeksie liczonym
# od zera komunikat wskazalby `modul`, czyli slowo, ktore z niczym nie koliduje.
# T-CASE tego nie zlapie, bo tam lista jest jednoelementowa.
sprawdz "T-G1d komunikat wskazuje TRAFIONY token, nie pierwszy z listy" "TAK" \
    "$(ma_wzorzec "$ERR" "rosci sobie 'cron'")"
usun_wpis T-G1c
zmien T-BASE --scope "w.txt"

zarejestruj "$WT2" T-G2 "$SHA_A" w b "../poza/repo.php" none CLAIMED
sprawdz "T-G2 register ze sciezka '..' -> ODMOWA" "1" "$KOD"

zarejestruj "$WT2" T-G3 "$SHA_A" w b "/etc/passwd" none CLAIMED
sprawdz "T-G3 register ze sciezka absolutna -> ODMOWA" "1" "$KOD"

zarejestruj "$WT2" T-G4 "$SHA_A" w b "cron//x.php" none CLAIMED
sprawdz "T-G4 register z podwojnym ukosnikiem -> ODMOWA" "1" "$KOD"

zarejestruj "$WT2" T-G5 "$SHA_A" w b "./cron/x.php" none CLAIMED
sprawdz "T-G5 register ze sciezka './' -> ODMOWA" "1" "$KOD"

zarejestruj "$WT2" T-G6 "$SHA_A" w b "cron/x.php" "docs/00_CURRENT_STATE.md" CLAIMED
sprawdz "T-G6 register z poprawna lista -> OK" "0" "$KOD"
rejestr "$WT2" show --task-id T-G6
sprawdz "T-G6 nowy wpis ma format 2" "TAK" "$(ma_wzorzec "$OUT" "format: 2")"
usun_wpis T-G6

zarejestruj "$WT2" T-G7 "$SHA_A" w b "none" "none" CLAIMED
sprawdz "T-G7 literal 'none' w scope -> OK" "0" "$KOD"
guard "$WT2" check --task-id T-BASE
sprawdz "T-G7b wpis o scope 'none' z niczym nie koliduje" "0" "$KOD"
usun_wpis T-G7

# Wartosc wygladajaca jak wzorzec NIE MOZE byc rozwinieta przez powloke.
zarejestruj "$WT2" T-G8 "$SHA_A" w b "cron/*" none CLAIMED
sprawdz "T-G8 gwiazdka nie jest legalna sciezka -> ODMOWA" "1" "$KOD"

# T-G8 SAM W SOBIE NIE DOWODZI, ze `set -f` dziala — w repo bez katalogu
# `cron/` glob nie ma czego rozwinac i wartosc odpada na samym znaku `*`.
# Ta scena tworzy REALNY katalog, wiec bez `set -f` walidowana bylaby lista
# rozwinietych plikow (same legalne sciezki!), a zapisana wartosc surowa —
# czyli "zwalidowano co innego niz zapisano". Usuniecie `set -f` przechodzilo
# caly harness; ta scena to zamyka.
mkdir -p "$WT2/cron" || exit 2
: > "$WT2/cron/x.php" || exit 2
zarejestruj "$WT2" T-G8B "$SHA_A" w b "cron/*" none CLAIMED
sprawdz "T-G8b gwiazdka przy ISTNIEJACYM katalogu -> nadal ODMOWA" "1" "$KOD"
rm -rf "$WT2/cron" || exit 2

# `none` jest ALTERNATYWA dla listy, nie jej ELEMENTEM — tak mowi gramatyka
# w naglowku. Wczesniej implementacja przyjmowala je jako element, wiec dwa
# niezwiazane taski blokowaly sie nawzajem na slowie `none`.
zarejestruj "$WT2" T-G9 "$SHA_A" w b "none docs/x.md" none CLAIMED
sprawdz "T-G9 'none' wsrod sciezek -> ODMOWA" "1" "$KOD"
zarejestruj "$WT2" T-G10 "$SHA_A" w b "docs/x.md none" none CLAIMED
sprawdz "T-G10 'none' na koncu listy -> ODMOWA" "1" "$KOD"
zarejestruj "$WT2" T-G11 "$SHA_A" w b "docs/x.md" "none docs/y.md" CLAIMED
sprawdz "T-G11 'none' w shared_files wsrod sciezek -> ODMOWA" "1" "$KOD"

# =========================================================================
echo ""
echo "== 7. INTERFEJS GUARDA — FAIL CLOSED =="

guard "$WT2" check
sprawdz "check bez --task-id -> odmowa" "1" "$KOD"
guard "$WT2" check --task-id T-BASE --task-id T-BASE
sprawdz "duplikat --task-id -> odmowa" "1" "$KOD"
guard "$WT2" check --task-id --owner
sprawdz "flaga jako wartosc -> odmowa" "1" "$KOD"
guard "$WT2" check --nieznany x
sprawdz "nieznany argument -> odmowa" "1" "$KOD"
guard "$WT2" nieznane-polecenie
sprawdz "nieznane polecenie -> odmowa" "1" "$KOD"
guard "$WT2" check --task-id "../ucieczka"
sprawdz "task_id ze sciezka -> odmowa" "1" "$KOD"
for _h in -h --help help; do
    guard "$WT2" "$_h"
    sprawdz "pomoc [$_h] -> kod 0" "0" "$KOD"
done

# =========================================================================
echo ""
echo "== 8. CAVEAT I BRAK ZAPISU =="

ustaw_canonical "$GAL_BAZ"
guard "$WT2" check --task-id T-BASE
sprawdz "sciezka szczesliwa -> PASS" "0" "$KOD"
sprawdz "caveat: kod 0 NIE DOWODZI" "TAK" "$(ma_wzorzec "$OUT" "kod 0 NIE DOWODZI")"
sprawdz "caveat: odsyla do CLAUDE.md punkt 4" "TAK" "$(ma_wzorzec "$OUT" "CLAUDE.md punkt 4")"

ODCISK_PRZED=$(ls -1 "$KAT_TASKI" | sort | tr '\n' ' ')
SUMA_PRZED=$(cat "$KAT_TASKI"/*.task | wc -c)
guard "$WT2" check --task-id T-BASE
ODCISK_PO=$(ls -1 "$KAT_TASKI" | sort | tr '\n' ' ')
SUMA_PO=$(cat "$KAT_TASKI"/*.task | wc -c)
sprawdz "guard nie tworzy ani nie kasuje wpisow" "$ODCISK_PRZED" "$ODCISK_PO"
sprawdz "guard nie zmienia tresci wpisow" "$SUMA_PRZED" "$SUMA_PO"

STAN_GIT=$(git -C "$WT2" status --porcelain | tr '\n' ' ')
sprawdz "guard nie rusza drzewa roboczego" "" "$STAN_GIT"

# =========================================================================
echo ""
echo "== 9. IZOLACJA OD PRAWDZIWEJ STACJI (asercja koncowa) =="

if [ -n "$REJESTR_STACJI" ] && [ -d "$REJESTR_STACJI/tasks" ]; then
    STACJA_PO=$(ls -1 "$REJESTR_STACJI/tasks" 2>/dev/null | sort | tr '\n' ' ')
else
    STACJA_PO="BRAK"
fi
sprawdz "przebieg testu NIE zmienil listy taskow stacji" "$STACJA_PRZED" "$STACJA_PO"

# =========================================================================
echo ""
echo "========================================================"
echo "  ZALICZONE $zaliczone   BLEDY $bledy"
echo ""
echo "  NIEPOKRYTE SWIADOMIE (pokryte wylacznie przez review):"
echo "   - wyscig dwoch rownoczesnych 'check' na tym samym rejestrze"
echo "     (guard nie pisze, wiec wyscig nie moze uszkodzic danych;"
echo "      moze dac wynik z polowy cudzego 'update' — testu nie da sie"
echo "      uczynic deterministycznym bez zewnetrznej synchronizacji)"
echo "   - awaria 'git' w polowie przebiegu (wymagalaby uszkodzenia repo)"
echo "   - system plikow NIEROZROZNIAJACY wielkosci liter: 'A.task' i"
echo "     'a.task' to tam jeden plik. Stacja operatora jest windowsowa,"
echo "     wiec przypadek jest realny, ale zachowania samego systemu"
echo "     plikow nie mierzymy"
echo "   - odmowa 'git worktree add' przy podwojnym checkoucie tej samej"
echo "     galezi: guard OPIERA na tym swoja klasyfikacje 'K GALAZ' jako"
echo "     ostrzezenia zamiast blokady, a test tego zalozenia NIE mierzy"
echo "   - pole 'worktree' NIE JEST konfrontowane z rzeczywistoscia, inaczej"
echo "     niz 'branch' w R4. Regula 'K WORKTREE' porownuje dwa ZADEKLAROWANE"
echo "     lancuchy, wiec literowka w nazwie po cichu ja wylacza. Testujemy"
echo "     zachowanie reguly, NIE zgodnosc deklaracji z faktycznym worktree —"
echo "     tego drugiego nie da sie sprawdzic bez zgadywania konwencji nazw"
echo "   - funkcje 'sprawdz_z_listy' i 'bezpieczny' sa w obu skryptach"
echo "     zduplikowane POZA blokami WSPOLNE-A / WSPOLNE-B / WSPOLNE-C, wiec ich rozjazd"
echo "     nie jest pilnowany. TO SAMO dotyczy pary kompletny (guard, W_*)"
echo "     i wpis_kompletny (rejestr, P_*) oraz stalej POLA, od ktorej obie"
echo "     zaleza: rozne przestrzenie nazw uniemozliwiaja bajtowa identycznosc"
echo "     nie jest pilnowany (pozycja otwarta w docs/06). Od tej rundy"
echo "     ZACHOWANIE 'bezpieczny' jest pokryte w guardzie (T-ESC), ale"
echo "     ZGODNOSC obu kopii nadal nie jest — to dwie rozne rzeczy"
echo "   - oslony srodowiskowe '_kontrola' / '_kontrola2' / '_kontrola3'"
echo "     (kontrola, czy 'tr' dziala w trybie -d i w OBU kierunkach zamiany)."
echo "     Sciezka fail-closed 'exit 2' NIE jest testowana — wymagalaby stuba"
echo "     'tr' psujacego jeden tryb i zachowujacego pozostale. ZACHOWANIE,"
echo "     ktorego te oslony strzega, jest pokryte posrednio: case-folding"
echo "     przez T-CASE, nazwy Win32 przez petle w tescie rejestru."
echo "     UWAGA: '_kontrola2' w obu plikach ma ODWROTNY kierunek 'tr',"
echo "     wiec z zalozenia NIE moze trafic do bloku WSPOLNE"
echo "   - galaz 'awaria' po normalizacji listy w 'przetnij' jest"
echo "     NIEOSIAGALNA: 'kompletny' odrzuca puste pole, a 'sprawdz_sciezki'"
echo "     odrzuca wartosc z samych bialych znakow. Zostaje jako oslona"
echo "     na wypadek zmiany tamtych dwoch, nie da sie jej wywolac legalnie"
echo "========================================================"
echo ""

[ "$bledy" -eq 0 ] || exit 1
exit 0
