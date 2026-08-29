#!/bin/sh
#
# Solarli — QR-B: GLOBAL TASK REGISTRY (wersja minimalna).
#
#   sciezka:      sh scripts/registry/task_registry.sh path
#   lista:        sh scripts/registry/task_registry.sh list
#   podglad:      sh scripts/registry/task_registry.sh show --task-id QR-B
#   rejestracja:  sh scripts/registry/task_registry.sh register --task-id ... (patrz nizej)
#   zmiana:       sh scripts/registry/task_registry.sh update --task-id QR-B --status RELEASED
#
# PO CO TO JEST: `CLAUDE.md` punkt 3 mowi "sesja nie widzi innych sesji" i punkt
# 9a wymaga rejestru widocznego ze WSZYSTKICH worktree. Ten plik daje miejsce,
# w ktorym sesja DEKLARUJE swoj task, i miejsce, z ktorego kazda inna sesja moze
# ten stan ODCZYTAC bez historii rozmowy.
#
# ================= GDZIE MIESZKAJA DANE — I DLACZEGO ======================
# $GIT_COMMON_DIR/solarli-task-registry/
#
# Ten katalog jest WSPOLNY dla wszystkich worktree tego repozytorium i NIE jest
# zawartoscia zadnej galezi. Wybor jest ten sam co w QR-A i z tego samego
# powodu: katalog w drzewie roboczym powtorzylby los commita e643023 (istnieje
# na jednej galezi, nie istnieje na drugiej), a worktree w detached HEAD nigdy
# nie dostalby niczego przez merge.
#
# Warunek: musi to byc worktree TEGO SAMEGO repozytorium, a nie osobny klon.
# Osobny klon ma wlasny katalog Gita, wiec i wlasny, ODDZIELNY rejestr.
#
# UTRATA KATALOGU GITA = UTRATA CALEGO STANU KOORDYNACJI, po cichu i bez sladu
# w historii. Swiezy klon, przeniesienie repo albo odtworzenie `.git` zaczynaja
# od pustego rejestru i nic o tym nie powie. Dane nie sa wersjonowane celowo —
# to stan stacji, nie tresc repo — ale trzeba o tej cenie wiedziec.
#
# ================= CZEGO TA WARSTWA NIE ROBI ==============================
# NIE EGZEKWUJE NICZEGO. Nie ma hooka, ktory by wymusil rejestracje. Sesja,
# ktora sie nie zarejestruje, jest dla rejestru niewidzialna. To jest rejestr
# DEKLARACJI, nie detektor faktow.
#
# CO WIECEJ: `CLAUDE.md` punkt 2 (pre-flight) WYMAGA dzis od sesji `list` oraz
# rejestracji wlasnego taska — ten obowiazek ISTNIEJE i jest zrodlem kanonicznym.
# NIE POWTARZA GO natomiast `.claude/skills/solarli-task/SKILL.md` — zero
# trafien na `rejestr|registry|register` w CALYM pliku, nie tylko w sekcji 3,
# wiec sesja prowadzona samym skillem rejestru nie dotknie. TA POLOWA POZOSTAJE
# OTWARTA; dopisanie obowiazku do SKILL.md to zmiana pliku sterujacego AI —
# osobny HUMAN_GATE i obaj reviewerzy.
#
# Obowiazek zapisany w pliku sterujacym to NADAL NIE jest egzekwowanie: nic nie
# sprawdza, czy sesja go wykonala. To ta sama klasa co w QR-A — "SOURCE
# VERSIONED = YES" nie znaczylo "CHRONIONE", a tutaj "REGISTRY EXISTS" plus
# "CLAUDE.md WYMAGA" nadal nie znaczy "SESJE SIE REJESTRUJA".
#
# NIE WYKRYWA KOLIZJI zakresow ani nieaktualnej bazy — to jest QR-C.
# NIE SERIALIZUJE writerow do bazy ani API — to jest QR-D.
# NIE KONTROLUJE, czy review sie odbylo — to jest QR-E.
#
# UWAGA DO QR-D, zeby nie powstal przez inercje ("skoro juz mamy katalog"):
# ta lokalizacja jest STRUKTURALNIE NIEPRZYDATNA na writer-lock. Nocny writer
# na hostingu (03:00 -> koniec buildera) nie ma ani sesji, ani repozytorium,
# wiec z definicji nigdy sie tu nie pojawi. Pusta kolumna `mode` NIE JEST
# dowodem, ze nikt nie pisze. `CLAUDE.md` punkt 3 nadal wymaga DWOCH osobnych
# pytan do operatora i ten rejestr zadnego z nich nie zastepuje.
#
# NIE JEST DLP: zapisuje doslownie to, co dostanie. Redakcja z `CLAUDE.md` 1b
# obowiazuje TAK SAMO tutaj — pola `scope` i `shared_files` sa zwyklym tekstem
# i nie wolno wkladac do nich poswiadczen, sciezek absolutnych ani danych
# osobowych.
#
# NIE ZGADUJE. `--approved-base`, `--worktree` i `--branch` sa WYMAGANE i nie
# maja wartosci domyslnych. Wypelnienie ich automatycznie z `git rev-parse HEAD`
# pozwoliloby zapisac NIEZATWIERDZONA baze jako "approved" — czyli rejestr
# potwierdzalby sam siebie. Sesja musi je podac jawnie.
#
# NIE PISZE DO BAZY, nie wola API, nie siega do sieci i nie czyta zadnego pliku
# konfiguracyjnego. Jedyny zapis to pliki tekstowe w katalogu wyzej.
#
# NIE MA polecenia usuwania wpisu. Wpisy `RELEASED` kasuje RECZNIE koordynator,
# zwyklym `rm` na pliku — dane sa celowo zwyklymi plikami. Bez tego `list` po
# kwartale bedzie sciana tekstu, a sciany tekstu nikt nie czyta.
#
# NIE JEST NARZEDZIEM DO REDAKCJI SAM ZE SIEBIE: `list`, `register` i komunikaty
# bledow DRUKUJA SCIEZKI ABSOLUTNE. Sciezki absolutne sa w `CLAUDE.md` 1b klasa
# do redakcji, a wyjscie `list` jest naturalnym kandydatem do wklejenia do
# `.claude/reports/`. Redakcja przy wklejaniu obowiazuje tak samo jak wszedzie.
#
# ================= POLITYKA FORMATU — ZAPISANA PRZED PIERWSZYM COMMITEM ====
# `format: 1` jest pierwszym formatem opublikowanym. Od chwili pierwszego
# commita obowiazuje regula: KAZDE dodanie, usuniecie albo zmiana znaczenia
# pola wymaga PODBICIA `FORMAT`. Inaczej negocjacja wersji opisana nizej jest
# fikcja: starszy skrypt z innej galezi dostalby wpis z polem, ktorego nie zna,
# albo bez pola, ktorego wymaga, i zglosilby to jako blad wartosci zamiast jako
# roznice wersji. Ta regula musi byc zapisana TERAZ, bo po pierwszym commicie
# starsza wersja zaczyna istniec na galeziach i jest za pozno.
#
# ================= ZNACZENIE POL =========================================
# `status` opisuje STAN ROSZCZENIA SESJI, a NIE stan dostarczenia z `docs/00`.
# Tokeny sa celowo INNE niz w slownikach `docs/00` i `docs/06` (`DONE`,
# `BLOCKED`, `PLANNED`, `PARTIAL`), zeby nie dalo sie ich pomylic ani skopiowac
# miedzy osiami. `docs/06` ma juz otwarta pozycje o dokladnie tym ryzyku.
# NIE WOLNO przenosic `RELEASED` do `docs/00` jako `DONE`.
#
#   CLAIMED    task zgloszony, praca jeszcze nie ruszyla
#   RUNNING    sesja pracuje
#   PAUSED     wstrzymane, roszczenie do zakresu TRWA
#   RELEASED   sesja oddala zakres; wpis mozna skasowac recznie
#
# `mode` to `tryb` z pre-flight (`CLAUDE.md` punkt 2): READ-ONLY albo WRITE.
# Jest DEKLARACJA, nie serializacja — patrz uwaga do QR-D wyzej.
#
# `scope` a `shared_files` — to sa pola wejsciowe QR-C i musza znaczyc cos
# rozlacznego, inaczej QR-C dostanie niejednoznaczne wejscie:
#   scope         zakres WLASNY taska: pliki albo modul, ktore ta sesja zmienia
#   shared_files  WYLACZNIE pliki z listy `CLAUDE.md` 1a (pliki sterujace AI,
#                 docs/00, docs/06), do ktorych ta sesja rosci sobie prawo
# Plik nalezacy do 1a idzie do `shared_files`, NIE do obu.
#
# `worktree` to KROTKA NAZWA worktree (np. `allegro-v2`), NIE sciezka absolutna.
# Sciezki absolutne sa w `CLAUDE.md` 1b jawnie klasa do redakcji.
#
# `dependencies` NIE pochodzi z pre-flight `CLAUDE.md` punkt 2 i dzis nie ma
# konsumenta — to jedyne pole bez umocowania w pliku sterujacym. Zostaje
# swiadomie, bo kolejka `QR-A`..`QR-J` jest lancuchem zaleznosci i zapis
# "ten task czeka na QR-B" ma tresc operacyjna. Decyzja jest tu zapisana,
# zeby nie zostala odziedziczona w milczeniu jako "tak bylo zawsze".
#
# ================= WSPOLBIEZNOSC ==========================================
# Jeden plik na task. `register` zajmuje nazwe atomowo (noclobber), wiec dwie
# sesje nie zarejestruja tego samego `task_id`. Zapis tresci idzie przez plik
# tymczasowy i `mv`, wiec czytelnik nigdy nie widzi polowy wpisu.
#
# Przerwanie sygnalem miedzy zajeciem nazwy a zapisem tresci zostawialoby plik
# zerowej dlugosci, ktorego `register` juz by nie przyjal — dlatego zajeta nazwa
# jest pod `trap`em i znika przy kazdym wyjsciu innym niz udany zapis.
#
# NIE chronimy przed dwiema sesjami robiacymi `update` TEGO SAMEGO taska
# jednoczesnie — wpis ma jednego wlasciciela, a szersza serializacja nalezy
# do QR-D.
#
# ================= KODY WYJSCIA ===========================================
#   0 = OK
#   1 = odmowa (takze: wpis nieczytelny albo w nieobslugiwanym formacie)
#   2 = blad techniczny
# Fail-closed: brak wyniku traktujemy jak wynik negatywny.
#
# UWAGA o `set -e`: swiadomie go NIE uzywamy, tak jak w scripts/githooks/*.
# Kazda operacja zapisu ma jawne `|| awaria`.
#
# PULAPKA, KTORA JUZ RAZ TU BYLA — nie wolno jej wprowadzic ponownie:
# `awaria` wywolana WEWNATRZ podstawienia polecen `$( )` konczy TYLKO podpowloke.
# Skrypt idzie dalej z pusta wartoscia i wychodzi kodem 0, czyli fail-OPEN.
# Zadna funkcja wolana przez `$( )` nie moze polegac na `awaria` jako oslonie —
# kontrola musi stac po przypisaniu, w powloce glownej.
#

set -u

FORMAT=1
STATUSY_DOZWOLONE="CLAIMED RUNNING PAUSED RELEASED"
TRYBY_DOZWOLONE="READ-ONLY WRITE"
POLA="task_id owner approved_base worktree branch mode scope shared_files status dependencies"
MAKS_DLUGOSC=500

# Nazwa zajeta przez `register`, ale jeszcze niezapisana. Trap ja sprzata.
SPRZATAJ_PLIK=""

awaria() {
    printf '\n[task_registry] BLAD TECHNICZNY — %s\n' "$1" >&2
    exit 2
}

odmowa() {
    printf '\n[task_registry] ODMOWA — %s\n' "$1" >&2
    exit 1
}

sprzataj() {
    [ -z "$SPRZATAJ_PLIK" ] || rm -f "$SPRZATAJ_PLIK"
    SPRZATAJ_PLIK=""
}
trap sprzataj EXIT
trap 'sprzataj; exit 2' INT TERM HUP

uzycie() {
    cat >&2 <<'POMOC'

  sh scripts/registry/task_registry.sh <polecenie> [opcje]

  path                      wypisz sciezke katalogu rejestru
  list                      wypisz wszystkie zarejestrowane taski
  show   --task-id <ID>     wypisz jeden wpis
  register --task-id <ID> --owner <O> --approved-base <SHA> --worktree <W>
           --branch <B> --mode <M> --scope <S> --shared-files <F>
           --status <ST> --dependencies <D>
  update --task-id <ID> [--owner|--approved-base|--worktree|--branch|--mode
           |--scope|--shared-files|--status|--dependencies <wartosc>] ...

  status:   CLAIMED | RUNNING | PAUSED | RELEASED   (stan roszczenia SESJI,
            NIE stan dostarczenia z docs/00 — nie kopiowac miedzy osiami)
  mode:     READ-ONLY | WRITE                       (tryb z pre-flight;
            DEKLARACJA, nie serializacja — one-writer to QR-D)
  worktree: KROTKA NAZWA worktree, np. `allegro-v2`. NIE sciezka absolutna.
  scope:    wlasny zakres taska (pliki albo modul, ktore ta sesja zmienia)
  shared-files: WYLACZNIE pliki z listy CLAUDE.md 1a, do ktorych ta sesja
            rosci sobie prawo. Plik z 1a idzie tutaj, NIE do --scope.

  brak wspoldzielonych plikow albo zaleznosci zapisz doslownie jako: none
  usuniecie wpisu: recznie, `rm` na pliku (patrz `path`)

POMOC
}

# --- kontrola srodowiska -------------------------------------------------
#
# Bez tej kontroli brak `tr` w PATH wylaczylby po cichu WALIDACJE identyfikatora,
# a identyfikator staje sie nazwa pliku w katalogu Gita. To jest ta sama klasa
# osloniecia co `[ -n "$_n" ] || awaria` w pre-commit.sh, tylko o wieksza stawke.
# `awaria` stoi tu PO przypisaniu, nie w podpowloce — patrz pulapka w naglowku.
_kontrola=$(printf 'aZ9._-/' | tr -d 'A-Za-z0-9._-')
[ "$_kontrola" = "/" ] \
    || awaria "tr nie dziala zgodnie z oczekiwaniem (wynik kontrolny: '$_kontrola')"

# --- walidacja -----------------------------------------------------------

# SENTINEL `X` JEST CZESCIA KONTRAKTU TEJ FUNKCJI, NIE OZDOBA.
# Podstawienie polecen `$( )` obcina KONCOWE znaki nowej linii. Bez sentinela
# identyfikator konczacy sie LF przechodzilby walidacje: po `tr -d` zostawalby
# sam LF, a `$( )` u WOLAJACEGO by go zdjelo, dajac pusta "reszte".
#
# Dlatego sentinel dokleja TA funkcja, a zdejmuje go WOLAJACY przez ${...%X}.
# Zdjecie go tutaj nic by nie dalo — `$( )` wolajacego obcialoby LF tak samo.
# Ta pulapka ma dwa poziomy i pierwsza poprawka po review zamknela tylko jeden.
odfiltruj() {
    printf '%s' "$1" | tr -d "$2"
    printf X
}

# Identyfikator staje sie NAZWA PLIKU w katalogu Gita, obok katalogu `hooks/`.
# Dlatego kontrola jest allowlista znakow, a nie blokada `..` — blokada
# wyliczajaca zle przypadki zawsze cos przepusci.
sprawdz_id() {
    _id=$1
    [ -n "$_id" ] || return 1
    [ "${#_id}" -le 64 ] || return 1
    case "$_id" in
        .*|-*) return 1 ;;
    esac
    _reszta=$(odfiltruj "$_id" 'A-Za-z0-9._-')
    _reszta=${_reszta%X}
    [ -z "$_reszta" ] || return 1

    # Nazwy zarezerwowane Win32. Stacja operatora to Windows, a semantyka
    # `NUL.task` rozni sie miedzy MSYS a narzedziami natywnymi: pomiar pod
    # Git Bash utworzyl zwykly plik, ale narzedzie natywne moze trafic
    # w urzadzenie i dac fail-OPEN w raportowaniu (skrypt mowi ZAREJESTROWANO,
    # rejestr zostaje pusty). Semantyka NIEZMIERZONA w calosci -> fail-closed.
    # `CLOCK$` jest galezia MARTWA — `$` nie nalezy do allowlisty wyzej, wiec
    # taki identyfikator odpada kilka linii wczesniej. Zostaje jako dokumentacja
    # listy Win32; NIE jest dowodem, ze allowlista przepuszcza `$`.
    # `COM0` i `LPT0` blokuja WIECEJ, niz Win32 rezerwuje (1-9) — swiadomie,
    # w kierunku fail-closed.
    _wielkie=$(printf '%s' "$_id" | tr 'a-z' 'A-Z')
    case "$_wielkie" in
        CON|PRN|AUX|NUL|CLOCK\$) return 1 ;;
        COM[0-9]|LPT[0-9])       return 1 ;;
        CON.*|PRN.*|AUX.*|NUL.*) return 1 ;;
        COM[0-9].*|LPT[0-9].*)   return 1 ;;
    esac
    return 0
}

# Wartosc pola: jedna linia, bez znakow sterujacych. Nowa linia rozbilaby
# format `klucz: wartosc` i pozwolilaby wstrzyknac obce pole do cudzego wpisu.
# Sentinel jak wyzej — bez niego walidowana bylaby KOPIA pozbawiona koncowego
# LF, a zapisywana wartosc SUROWA, czyli "zwalidowano co innego niz zapisano".
sprawdz_wartosc() {
    _w=$1
    [ -n "$_w" ] || return 1
    [ "${#_w}" -le "$MAKS_DLUGOSC" ] || return 1
    _oczyszczona=$(odfiltruj "$_w" '\001-\037\177')
    _oczyszczona=${_oczyszczona%X}
    [ "$_oczyszczona" = "$_w" ] || return 1
    return 0
}

# Wartosc BEZPIECZNA do wydrukowania na terminal. Nazwy nieznanych kluczy
# i nazwy plikow ida z DYSKU, nie z argv — czyli omijaja `sprawdz_wartosc`.
# Bez tego filtra klucz z tabulatorem rozbija kolumny TSV, a sekwencja ESC
# trafia wprost na terminal sesji, ktora czyta stan koordynacji.
bezpieczny() {
    _b=$(odfiltruj "$1" '\001-\037\177')
    _b=${_b%X}
    printf '%.80s' "$_b"
}

# CAVEAT MUSI STAC W WYJSCIU `list`, NIE TYLKO W NAGLOWKU I W README.
# `list` jest JEDYNA powierzchnia, ktora sesja czyta w momencie decyzji
# "czy ktos inny pisze". Brak wiersza WRITE wyglada jak dowod, a nim nie jest —
# z trzech niezaleznych powodow, z ktorych zaden nie jest widoczny w tabeli.
# To ta sama zasada co w QR-A: swiadome biale plamy wypisuje sie
# w PODSUMOWANIU PRZEBIEGU, nie tylko w dokumentacji, ktorej nikt nie czyta
# przy dziesiatym wywolaniu.
caveat_mode() {
    printf '\n'
    printf 'UWAGA: `mode` to DEKLARACJA sesji, NIE serializacja.\n'
    printf 'Brak wiersza WRITE NIE dowodzi, ze nikt nie pisze:\n'
    printf '  1. nocny writer na hostingu nie ma sesji ani repozytorium\n'
    printf '     i NIGDY sie tu nie pojawi,\n'
    printf '  2. rejestracja nie jest przez nic wymuszona,\n'
    printf '  3. `mode` moze byc zadeklarowany blednie.\n'
    printf 'CLAUDE.md punkt 3 nadal wymaga DWOCH osobnych pytan do operatora.\n'
}

sprawdz_z_listy() {
    for _e in $2; do
        [ "$1" = "$_e" ] && return 0
    done
    return 1
}

# --- lokalizacja rejestru ------------------------------------------------

git rev-parse --git-dir >/dev/null 2>&1 \
    || awaria "to nie jest repozytorium Git"

# TEN SAM IDIOM CO `scripts/githooks/install_hooks.sh` — i to jest celowe.
# Wariant `cd "$(git rev-parse --git-common-dir)" && pwd` jest podatny na
# `CDPATH`: w glownym worktree sciezka jest wzgledna (".git"), a POSIX pomija
# CDPATH tylko dla operandow zaczynajacych sie od "/", "./" albo "../".
# Przy trafieniu w CDPATH rejestr przenosilby sie po cichu do katalogu Gita
# OBCEGO repozytorium, a `cd` dopisywalby jeszcze nazwe katalogu na stdout.
# --path-format wymaga Gita >= 2.31; powod jest w komunikacie, inaczej odmowa
# bylaby diagnostycznie slepa.
KAT_GIT=$(git rev-parse --path-format=absolute --git-common-dir) \
    || awaria "nie mozna ustalic git common-dir (--path-format wymaga Gita >= 2.31; masz: $(git --version 2>/dev/null))"
[ -n "$KAT_GIT" ] || awaria "pusty katalog Gita"

REJESTR="$KAT_GIT/solarli-task-registry"
KAT_TASKI="$REJESTR/tasks"

przygotuj_katalog() {
    mkdir -p "$KAT_TASKI" || awaria "nie mozna utworzyc katalogu rejestru"

    # README powstaje TYLKO gdy go nie ma. Przepisywanie przy kazdym zapisie
    # dawaloby ping-pong: starsza wersja skryptu z innej galezi cofalaby opis
    # formatu do swojej wersji, i tak w kolko.
    [ ! -e "$REJESTR/README.txt" ] || return 0

    _readme_tmp="$REJESTR/README.txt.tmp.$$"
    cat > "$_readme_tmp" <<'README' || awaria "nie mozna zapisac README rejestru"
Solarli — GLOBAL TASK REGISTRY (QR-B).

Ten katalog jest WSPOLNY dla wszystkich worktree jednego repozytorium i NIE
jest wersjonowany. Zrodlem kanonicznym opisu jest naglowek skryptu w repo:

    scripts/registry/task_registry.sh

Ten plik jest tylko skrotem i powstaje raz — moze pochodzic ze starszej wersji
skryptu niz wpisy obok. Przy roznicy wierz naglowkowi skryptu, nie temu plikowi.

Jeden task = jeden plik tasks/<task_id>.task. Format to zwykly tekst,
jedna linia na pole, rozdzielone pierwszym wystapieniem ": ":

    format: 1
    task_id: <id>
    owner: <kto prowadzi>
    approved_base: <zatwierdzony commit bazowy>
    worktree: <KROTKA NAZWA worktree, np. allegro-v2 — NIE sciezka absolutna>
    branch: <galaz>
    mode: READ-ONLY | WRITE
    scope: <wlasny zakres taska: pliki albo modul, ktore ta sesja zmienia>
    shared_files: <WYLACZNIE pliki z listy CLAUDE.md 1a, albo "none">
    status: CLAIMED | RUNNING | PAUSED | RELEASED
    dependencies: <zaleznosci albo "none">
    created_at: <UTC ISO-8601>
    updated_at: <UTC ISO-8601>

Plik czyta sie zwyklym `cat`. Narzedzie NIE jest potrzebne do odczytu stanu —
i to jest celowe: rejestr ma byc czytelny takze w worktree, ktore nie ma tego
skryptu na swojej galezi.

`status` opisuje STAN ROSZCZENIA SESJI, nie stan dostarczenia z docs/00.
Tokeny sa celowo inne niz `DONE` / `BLOCKED` / `PLANNED` i NIE WOLNO ich
przenosic miedzy osiami.

`mode` jest DEKLARACJA, nie serializacja. Pusta kolumna `mode` NIE JEST
dowodem, ze nikt nie pisze do bazy — nocny writer na hostingu nie ma sesji
ani repozytorium i nigdy sie tu nie pojawi.

TO JEST REJESTR DEKLARACJI, NIE DETEKTOR FAKTOW. Nic nie wymusza rejestracji
i nic nie sprawdza, czy wpis jest zgodny z rzeczywistoscia. Wpis ze starym
`updated_at` moze opisywac sesje, ktora dawno sie skonczyla.

`list` wyswietla WARTOSCI SUROWE z pliku. Walidowane sa wylacznie zapisy
wykonane tym narzedziem; wpis poprawiony recznie moze niesc dowolna tresc pola.
`list` sprawdza natomiast SPOJNOSC wpisu i oznacza `?NIESPOJNY`, gdy `task_id`
nie zgadza sie z nazwa pliku albo gdy brakuje wymaganego pola.

USUWANIE WPISU: narzedzie go nie ma. Wpisy RELEASED kasuje recznie koordynator,
zwyklym `rm` na pliku w tasks/. Tak samo odzyskuje sie wpis uszkodzony albo
w nieobslugiwanym formacie — `list` go pokaze i nazwie.

UTRATA TEGO KATALOGU = UTRATA CALEGO STANU KOORDYNACJI, bez sladu w historii
Gita. Swiezy klon zaczyna od pustego rejestru.

NIE WKLADAJ TU POSWIADCZEN, SCIEZEK ABSOLUTNYCH ANI DANYCH OSOBOWYCH.
Obowiazuje redakcja z CLAUDE.md punkt 1b.
README
    mv -f "$_readme_tmp" "$REJESTR/README.txt" \
        || { rm -f "$_readme_tmp"; awaria "nie mozna zainstalowac README rejestru"; }
}

# Wynik w $CZAS. Wywolanie MUSI byc w powloce glownej — `awaria` w podpowloce
# nie zatrzymalaby skryptu (patrz pulapka w naglowku).
CZAS=""
pobierz_czas() {
    CZAS=$(date -u '+%Y-%m-%dT%H:%M:%SZ' 2>/dev/null)
    case "$CZAS" in
        ????-??-??T??:??:??Z) ;;
        *) awaria "nie mozna odczytac czasu UTC (wynik: '$CZAS')" ;;
    esac
}

# --- stan pol ------------------------------------------------------------

P_task_id=""; P_owner=""; P_approved_base=""; P_worktree=""; P_branch=""
P_mode=""; P_scope=""; P_shared_files=""; P_status=""; P_dependencies=""
P_created_at=""; P_updated_at=""

# Ustawione flagi — potrzebne, zeby `update` odroznil "nie podano"
# od "podano pusta wartosc", i zeby wykryc duplikat flagi.
U_task_id=0; U_owner=0; U_approved_base=0; U_worktree=0; U_branch=0
U_mode=0; U_scope=0; U_shared_files=0; U_status=0; U_dependencies=0

# $1 = nazwa pola, $2 = wartosc. Bez `eval` — mapowanie jest jawnym `case`.
ustaw_pole() {
    case "$1" in
        task_id)       [ "$U_task_id" = 0 ]       || odmowa "duplikat --task-id"
                       P_task_id=$2;       U_task_id=1 ;;
        owner)         [ "$U_owner" = 0 ]         || odmowa "duplikat --owner"
                       P_owner=$2;         U_owner=1 ;;
        approved_base) [ "$U_approved_base" = 0 ] || odmowa "duplikat --approved-base"
                       P_approved_base=$2; U_approved_base=1 ;;
        worktree)      [ "$U_worktree" = 0 ]      || odmowa "duplikat --worktree"
                       P_worktree=$2;      U_worktree=1 ;;
        branch)        [ "$U_branch" = 0 ]        || odmowa "duplikat --branch"
                       P_branch=$2;        U_branch=1 ;;
        mode)          [ "$U_mode" = 0 ]          || odmowa "duplikat --mode"
                       P_mode=$2;          U_mode=1 ;;
        scope)         [ "$U_scope" = 0 ]         || odmowa "duplikat --scope"
                       P_scope=$2;         U_scope=1 ;;
        shared_files)  [ "$U_shared_files" = 0 ]  || odmowa "duplikat --shared-files"
                       P_shared_files=$2;  U_shared_files=1 ;;
        status)        [ "$U_status" = 0 ]        || odmowa "duplikat --status"
                       P_status=$2;        U_status=1 ;;
        dependencies)  [ "$U_dependencies" = 0 ]  || odmowa "duplikat --dependencies"
                       P_dependencies=$2;  U_dependencies=1 ;;
        *) awaria "nieznane pole w ustaw_pole: $1" ;;
    esac
}

# UWAGA: ta funkcja jest wolana przez `$( )`, wiec `awaria` w jej galezi
# domyslnej NIE zatrzymalaby skryptu. Galaz domyslna jest nieosiagalna przy
# obecnej liscie `$POLA`, a gdyby stala sie osiagalna, pusty wynik i tak
# przewroci `sprawdz_wartosc` — czyli degradacja jest fail-closed.
czytaj_pole() {
    case "$1" in
        task_id)       printf '%s' "$P_task_id" ;;
        owner)         printf '%s' "$P_owner" ;;
        approved_base) printf '%s' "$P_approved_base" ;;
        worktree)      printf '%s' "$P_worktree" ;;
        branch)        printf '%s' "$P_branch" ;;
        mode)          printf '%s' "$P_mode" ;;
        scope)         printf '%s' "$P_scope" ;;
        shared_files)  printf '%s' "$P_shared_files" ;;
        status)        printf '%s' "$P_status" ;;
        dependencies)  printf '%s' "$P_dependencies" ;;
        *)             printf '%s' "" ;;
    esac
}

# Wczytanie istniejacego wpisu do zmiennych P_*. Przekierowanie, NIE potok —
# potok tworzy podpowloke i wszystkie przypisania przepadaja.
#
# ZWRACA KOD, NIE WOLA `awaria`. To jest istota poprawki po review: `list`
# iteruje po wszystkich plikach i pojedynczy uszkodzony wpis nie moze ukrywac
# pozostalych. Wersja wywolujaca `awaria` wylaczala `list` w CALYM rejestrze,
# we wszystkich worktree — czyli dokladnie to, po co QR-B istnieje.
#
#   0 = OK
#   3 = nieobslugiwany format (takze plik pusty, urwany albo nieczytelny)
#   4 = nieznane pole
#
# KOLEJNOSC KONTROLI JEST ZNACZACA: format sprawdzamy PRZED nieznanymi polami.
# Odwrotna kolejnosc czynila negocjacje wersji martwa — wpis `format: 2`
# z nowym polem konczyl sie komunikatem "nieznane pole", a komunikat
# o niewspieranym formacie byl nieosiagalny. Rozjazd wersji skryptu miedzy
# galeziami jest tu stanem NORMALNYM, nie awaria: dane sa wspolne, skrypt jest
# per galaz, a `SolarLi-readonly` w detached HEAD nigdy nie dostanie nowszego.
ZNAK_CR=$(printf '\rX'); ZNAK_CR=${ZNAK_CR%X}
WCZYTAJ_NIEZNANE=""
wczytaj_wpis() {
    _plik=$1
    WCZYTAJ_NIEZNANE=""
    _widziany_format=""

    # `-f` OBOK `-r`, nie zamiast. Katalog o nazwie `<cos>.task` przechodzi
    # zarowno `[ -e ]` w petli `list`, jak i samo `[ -r ]` — a potem `read`
    # zawodzi, `_linia` nigdy nie zostaje przypisane i `set -u` KONCZY SKRYPT.
    # Skutkiem bylo ukrycie WSZYSTKICH zdrowych wpisow, czyli regresja dokladnie
    # tej klasy, ktora zamknelo przejscie `wczytaj_wpis` na kody zwrotne.
    # Zachowanie bylo zalezne od powloki: dash przechodzil, bash sie wywracal.
    # `_linia=""` domyka te sama klase dla KAZDEGO innego bledu odczytu.
    [ -f "$_plik" ] || return 3
    [ -r "$_plik" ] || return 3
    _linia=""

    while IFS= read -r _linia || [ -n "$_linia" ]; do
        # Tolerancja CRLF. README kaze naprawiac wpisy RECZNIE, a stacja jest
        # windowsowa — edytor domyslnie zapisze CRLF. Bez tego plik z widocznym
        # `format: 1` raportowalby sie jako NIEOBSLUGIWANY FORMAT, czyli
        # komunikat mylacy dokladnie tam, gdzie dokumentacja wysyla operatora.
        _linia=${_linia%"$ZNAK_CR"}
        _klucz=${_linia%%: *}
        _wart=${_linia#*: }
        [ "$_klucz" != "$_linia" ] || continue
        case "$_klucz" in
            format)        _widziany_format=$_wart ;;
            created_at)    P_created_at=$_wart ;;
            updated_at)    P_updated_at=$_wart ;;
            task_id)       P_task_id=$_wart ;;
            owner)         P_owner=$_wart ;;
            approved_base) P_approved_base=$_wart ;;
            worktree)      P_worktree=$_wart ;;
            branch)        P_branch=$_wart ;;
            mode)          P_mode=$_wart ;;
            scope)         P_scope=$_wart ;;
            shared_files)  P_shared_files=$_wart ;;
            status)        P_status=$_wart ;;
            dependencies)  P_dependencies=$_wart ;;
            *)             WCZYTAJ_NIEZNANE="$WCZYTAJ_NIEZNANE $_klucz" ;;
        esac
    done < "$_plik"

    [ "$_widziany_format" = "$FORMAT" ] || return 3
    [ -z "$WCZYTAJ_NIEZNANE" ] || return 4
    return 0
}

# Zapis wpisu: najpierw plik tymczasowy, potem `mv`. Czytelnik nigdy nie widzi
# polowy wpisu, a nieudany zapis nie zostawia uszkodzonego pliku.
#
# `mv` PODMIENIA cel, zamiast pisac przez niego. To jest jedna z trzech
# niezaleznych rzeczy, przez ktore podstawienie `<id>.task` dowiazaniem do
# `hooks/pre-commit` nic nie daje (pozostale dwie: `O_EXCL` w noclobber oraz
# testy `[ -f ]` / `[ ! -e ]`). Zamiana `mv` na `cat >` zniosla by ta wlasnosc
# PO CICHU — dlatego jest tu nazwana.
zapisz_wpis() {
    _cel=$1
    _tmp="$KAT_TASKI/.tmp.$$.$P_task_id"
    # `set -C` takze TUTAJ, nie tylko przy zajmowaniu nazwy celu. Nazwa pliku
    # tymczasowego jest przewidywalna (PID), wiec bez noclobber podstawienie jej
    # dowiazaniem dawaloby zapis tresci rejestru PRZEZ to dowiazanie. Komentarz
    # wyzej mowi o odpornosci `<id>.task` — bez tego sciezka tymczasowa mialaby
    # slabsza oslone niz cel, co jest asymetria latwa do przeoczenia.
    (
        set -C
        {
            printf 'format: %s\n'        "$FORMAT"          &&
            printf 'task_id: %s\n'       "$P_task_id"       &&
            printf 'owner: %s\n'         "$P_owner"         &&
            printf 'approved_base: %s\n' "$P_approved_base" &&
            printf 'worktree: %s\n'      "$P_worktree"      &&
            printf 'branch: %s\n'        "$P_branch"        &&
            printf 'mode: %s\n'          "$P_mode"          &&
            printf 'scope: %s\n'         "$P_scope"         &&
            printf 'shared_files: %s\n'  "$P_shared_files"  &&
            printf 'status: %s\n'        "$P_status"        &&
            printf 'dependencies: %s\n'  "$P_dependencies"  &&
            printf 'created_at: %s\n'    "$P_created_at"    &&
            printf 'updated_at: %s\n'    "$P_updated_at"
        } > "$_tmp"
    ) || awaria "nie mozna zapisac pliku tymczasowego (jesli $_tmp juz istnieje, usun go recznie)"
    mv -f "$_tmp" "$_cel" || { rm -f "$_tmp"; awaria "nie mozna zainstalowac wpisu"; }
}

# --- parser argumentow ---------------------------------------------------
#
# Fail-closed, wzorem parsera CLI generatora v2: nieznany argument, brakujaca
# wartosc i duplikat flagi zatrzymuja przebieg PRZED jakimkolwiek zapisem.
#
# Kontrola `--` w wartosci jest KONSTRUKCYJNA, nie kosmetyczna. Sama kontrola
# pozycyjna (`$# >= 2`) lapala tylko flage stojaca na KONCU argv; w srodku
# `--owner --status` zapisywalo doslownie `owner: --status` i konczylo kodem 0.
# Zaden z tych pol nie ma sensownej wartosci zaczynajacej sie od `--`.
parsuj_opcje() {
    while [ "$#" -gt 0 ]; do
        _flaga=$1
        case "$_flaga" in
            --task-id|--owner|--approved-base|--worktree|--branch|--mode|--scope|--shared-files|--status|--dependencies)
                [ "$#" -ge 2 ] || odmowa "brak wartosci dla $_flaga"
                case "$2" in
                    --*) odmowa "flaga $_flaga dostala inna flage jako wartosc: $2" ;;
                esac
                _nazwa=$(printf '%s' "${_flaga#--}" | tr '-' '_')
                [ -n "$_nazwa" ] || awaria "nie mozna znormalizowac nazwy flagi: $_flaga"
                ustaw_pole "$_nazwa" "$2"
                shift 2
                ;;
            *) odmowa "nieznany argument: $_flaga" ;;
        esac
    done
}

# DRUGI POZIOM tej samej pulapki co w `odfiltruj`: `_w=$(czytaj_pole ...)` bez
# sentinela obcinalby koncowe LF, wiec walidowana bylaby KOPIA pozbawiona LF,
# a `zapisz_wpis` drukowalby wartosc SUROWA — czyli "zwalidowano co innego niz
# zapisano". Skutkiem byla dodatkowa pusta linia we wpisie.
waliduj_wszystkie_pola() {
    for _pole in $POLA; do
        _w=$(czytaj_pole "$_pole"; printf X); _w=${_w%X}
        sprawdz_wartosc "$_w" \
            || odmowa "niepoprawna wartosc pola $_pole (jedna linia, bez znakow sterujacych, do $MAKS_DLUGOSC znakow)"
    done
    sprawdz_id "$P_task_id" \
        || odmowa "niepoprawny task_id (dozwolone A-Z a-z 0-9 . _ -, do 64 znakow, bez wiodacej kropki i myslnika, bez nazw zarezerwowanych Win32): $P_task_id"
    sprawdz_z_listy "$P_status" "$STATUSY_DOZWOLONE" \
        || odmowa "niepoprawny status: $P_status (dozwolone: $STATUSY_DOZWOLONE)"
    sprawdz_z_listy "$P_mode" "$TRYBY_DOZWOLONE" \
        || odmowa "niepoprawny mode: $P_mode (dozwolone: $TRYBY_DOZWOLONE)"
}

# --- polecenia -----------------------------------------------------------

POLECENIE=${1-}
[ -n "$POLECENIE" ] || { uzycie; odmowa "brak polecenia"; }
shift

case "$POLECENIE" in
    path)
        [ "$#" -eq 0 ] || odmowa "polecenie 'path' nie przyjmuje argumentow"
        printf '%s\n' "$REJESTR"
        exit 0
        ;;

    list)
        [ "$#" -eq 0 ] || odmowa "polecenie 'list' nie przyjmuje argumentow"
        if [ ! -d "$KAT_TASKI" ]; then
            printf 'rejestr pusty (katalog nie istnieje): %s\n' "$REJESTR"
            caveat_mode
            exit 0
        fi
        _znaleziono=0
        _uszkodzone=0
        for _p in "$KAT_TASKI"/*.task; do
            [ -e "$_p" ] || continue
            if [ "$_znaleziono" = 0 ]; then
                printf 'rejestr: %s\n\n' "$REJESTR"
                printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\n' \
                    TASK_ID STATUS MODE OWNER BRANCH WORKTREE UPDATED_AT
            fi
            _znaleziono=1
            P_task_id=""; P_owner=""; P_approved_base=""; P_worktree=""
            P_branch=""; P_mode=""; P_scope=""; P_shared_files=""; P_status=""
            P_dependencies=""; P_created_at=""; P_updated_at=""

            wczytaj_wpis "$_p"
            _st=$?
            _nazwa_pliku=$(basename -- "$_p")
            case $_st in
                0)
                   # `wczytaj_wpis` sprawdza STRUKTURE (format, znane klucze),
                   # a nie SPOJNOSC. Bez tej kontroli `list` drukowalby jako
                   # zdrowy wpis, ktorego zaden `show` ani `update` nie przyjmie:
                   # plik `A.task` niosacy `task_id: B` daje w tabeli `B`, a
                   # `show --task-id B` odpowiada "nie jest zarejestrowany".
                   # Tak samo wpis bez wymaganego pola — `list` mowilby "zdrowy",
                   # `update` na tym samym wpisie odmawia.
                   _niespojne=""
                   [ "$P_task_id" = "${_nazwa_pliku%.task}" ] \
                       || _niespojne="task_id!=nazwa-pliku"
                   # `sprawdz_wartosc` MUSI byc tu, nie tylko `[ -n ]`.
                   # Bez niej wiersz uznany za zdrowy drukowal wartosci SUROWE:
                   # wartosc z CR pozwalala nadpisac poczatek wiersza na
                   # terminalu i pokazac `RELEASED / READ-ONLY` dla taska, ktory
                   # jest `RUNNING / WRITE` — klamstwo na jedynej powierzchni,
                   # dla ktorej `list` istnieje. Rownoczesnie blok lamal wtedy
                   # wlasny kontrakt z komentarza wyzej: `list` mowil "zdrowy",
                   # a `update` na tym samym wpisie odmawial.
                   for _pole in $POLA; do
                       _w=$(czytaj_pole "$_pole"; printf X); _w=${_w%X}
                       if [ -z "$_w" ]; then
                           _niespojne="$_niespojne brak:$_pole"
                       elif ! sprawdz_wartosc "$_w"; then
                           _niespojne="$_niespojne zla-wartosc:$_pole"
                       fi
                   done
                   if [ -n "$_niespojne" ]; then
                       _uszkodzone=$((_uszkodzone + 1))
                       printf '%s\t?NIESPOJNY:%s\t-\t-\t-\t-\t-\n' \
                           "$(bezpieczny "$_nazwa_pliku")" "$(bezpieczny "$_niespojne")"
                   else
                       printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\n' \
                           "$P_task_id" "$P_status" "$P_mode" "$P_owner" \
                           "$P_branch" "$P_worktree" "$P_updated_at"
                   fi ;;
                3) _uszkodzone=$((_uszkodzone + 1))
                   printf '%s\t?NIEOBSLUGIWANY-FORMAT\t-\t-\t-\t-\t-\n' \
                       "$(bezpieczny "$_nazwa_pliku")" ;;
                4) _uszkodzone=$((_uszkodzone + 1))
                   printf '%s\t?NIEZNANE-POLA:%s\t-\t-\t-\t-\t-\n' \
                       "$(bezpieczny "$_nazwa_pliku")" "$(bezpieczny "$WCZYTAJ_NIEZNANE")" ;;
                *) awaria "nieznany kod wczytaj_wpis ($_st) dla: $_p" ;;
            esac
        done

        if [ "$_znaleziono" = 0 ]; then
            printf 'rejestr pusty: %s\n' "$REJESTR"
            caveat_mode
            exit 0
        fi
        caveat_mode
        if [ "$_uszkodzone" -gt 0 ]; then
            printf '\n%s wpis(ow) nieczytelnych dla tej wersji skryptu.\n' "$_uszkodzone" >&2
            printf 'Pozostale taski sa wypisane wyzej i sa poprawne.\n' >&2
            printf 'Odzysk: napraw albo usun plik recznie w %s\n' "$KAT_TASKI" >&2
            exit 1
        fi
        exit 0
        ;;

    show)
        parsuj_opcje "$@"
        [ "$U_task_id" = 1 ] || odmowa "polecenie 'show' wymaga --task-id"
        # `path` i `list` odrzucaja kazdy argument; bez tego `show` po cichu
        # przyjmowalby i ignorowal `--status`, wiec literowka wygladalaby jak
        # operacja, ktora cos zmienila.
        _inne=$((U_owner + U_approved_base + U_worktree + U_branch + U_mode \
               + U_scope + U_shared_files + U_status + U_dependencies))
        [ "$_inne" -eq 0 ] || odmowa "polecenie 'show' przyjmuje wylacznie --task-id"
        sprawdz_id "$P_task_id" || odmowa "niepoprawny task_id: $P_task_id"
        _plik="$KAT_TASKI/$P_task_id.task"
        [ -f "$_plik" ] || odmowa "task nie jest zarejestrowany: $P_task_id"
        # `cat`, nie parsowanie — odczyt pojedynczego wpisu musi dzialac takze
        # przy rozjezdzie formatu miedzy galeziami.
        cat "$_plik" || awaria "nie mozna odczytac wpisu"
        exit 0
        ;;

    register)
        parsuj_opcje "$@"
        for _pole in $POLA; do
            _w=$(czytaj_pole "$_pole"; printf X); _w=${_w%X}
            [ -n "$_w" ] || odmowa "polecenie 'register' wymaga --$(printf '%s' "$_pole" | tr '_' '-')"
        done
        waliduj_wszystkie_pola

        przygotuj_katalog
        _plik="$KAT_TASKI/$P_task_id.task"
        [ ! -e "$_plik" ] || odmowa "task juz zarejestrowany: $P_task_id"
        # Atomowe zajecie nazwy. Bez tego dwie sesje moglyby uznac, ze kazda
        # zarejestrowala ten sam task_id jako pierwsza.
        ( set -C; : > "$_plik" ) 2>/dev/null \
            || odmowa "task juz zarejestrowany albo nie mozna utworzyc wpisu: $P_task_id"
        # Od tej chwili nazwa jest zajeta, ale tresci jeszcze nie ma. Kazde
        # wyjscie inne niz udany zapis musi ja zwolnic — inaczej przerwanie
        # sygnalem zostawia plik zerowej dlugosci, ktorego `register` juz nie
        # przyjmie, a narzedzie nie ma polecenia usuwania.
        SPRZATAJ_PLIK="$_plik"

        pobierz_czas
        P_created_at=$CZAS
        P_updated_at=$CZAS
        zapisz_wpis "$_plik"
        # KOLEJNOSC JEST SWIADOMA. Sygnal miedzy udanym `mv` a ta linia skasuje
        # swiezo zapisany WLASNY wpis. Odwrotna kolejnosc zamienialaby to na
        # leftover zerowej dlugosci, ktorego `register` juz by nie przyjal,
        # a narzedzie nie ma polecenia usuwania. Utrata wpisu jest odwracalna
        # ponownym `register`; zakleszczenie nazwy nie jest.
        SPRZATAJ_PLIK=""
        printf 'ZAREJESTROWANO %s -> %s\n' "$P_task_id" "$_plik"
        exit 0
        ;;

    update)
        parsuj_opcje "$@"
        [ "$U_task_id" = 1 ] || odmowa "polecenie 'update' wymaga --task-id"
        sprawdz_id "$P_task_id" || odmowa "niepoprawny task_id: $P_task_id"

        _zmian=$((U_owner + U_approved_base + U_worktree + U_branch + U_mode \
                + U_scope + U_shared_files + U_status + U_dependencies))
        [ "$_zmian" -gt 0 ] || odmowa "polecenie 'update' wymaga co najmniej jednego pola do zmiany"

        _plik="$KAT_TASKI/$P_task_id.task"
        [ -f "$_plik" ] || odmowa "task nie jest zarejestrowany: $P_task_id"

        # Nowe wartosci sa juz w P_*; reszte dociagamy z pliku, nie nadpisujac ich.
        _n_owner=$P_owner; _n_approved_base=$P_approved_base
        _n_worktree=$P_worktree; _n_branch=$P_branch; _n_mode=$P_mode
        _n_scope=$P_scope; _n_shared_files=$P_shared_files
        _n_status=$P_status; _n_dependencies=$P_dependencies
        _n_task_id=$P_task_id

        # `update` jest SCISLE fail-closed, w odroznieniu od `list`. `list` ma
        # pokazac to, co da sie pokazac; zapis do wpisu, ktorego nie rozumiemy,
        # zgubilby pola nieznane tej wersji skryptu.
        wczytaj_wpis "$_plik"
        _st=$?
        case $_st in
            0) ;;
            3) odmowa "wpis $_plik jest pusty, urwany albo w nieobslugiwanym formacie (obslugiwany: $FORMAT) — napraw albo usun go recznie" ;;
            4) odmowa "wpis $_plik ma pola nieznane tej wersji skryptu:$WCZYTAJ_NIEZNANE — prawdopodobnie zapisala go nowsza wersja; nie nadpisuje, zeby ich nie zgubic" ;;
            *) awaria "nieznany kod wczytaj_wpis ($_st) dla: $_plik" ;;
        esac

        if [ "$P_task_id" != "$_n_task_id" ]; then
            odmowa "wpis $_plik niesie task_id '$P_task_id', a nazwa pliku mowi '$_n_task_id' — najczestsza przyczyna to roznica wielkosci liter na systemie plikow, ktory jej nie rozroznia; uzyj dokladnej pisowni z 'list'"
        fi

        [ "$U_owner" = 0 ]         || P_owner=$_n_owner
        [ "$U_approved_base" = 0 ] || P_approved_base=$_n_approved_base
        [ "$U_worktree" = 0 ]      || P_worktree=$_n_worktree
        [ "$U_branch" = 0 ]        || P_branch=$_n_branch
        [ "$U_mode" = 0 ]          || P_mode=$_n_mode
        [ "$U_scope" = 0 ]         || P_scope=$_n_scope
        [ "$U_shared_files" = 0 ]  || P_shared_files=$_n_shared_files
        [ "$U_status" = 0 ]        || P_status=$_n_status
        [ "$U_dependencies" = 0 ]  || P_dependencies=$_n_dependencies

        waliduj_wszystkie_pola
        [ -n "$P_created_at" ] || odmowa "wpis $_plik nie ma created_at — napraw albo usun go recznie"

        przygotuj_katalog
        pobierz_czas
        P_updated_at=$CZAS
        zapisz_wpis "$_plik"
        printf 'ZAKTUALIZOWANO %s -> %s\n' "$P_task_id" "$_plik"
        exit 0
        ;;

    -h|--help|help)
        uzycie
        exit 0
        ;;

    *)
        uzycie
        odmowa "nieznane polecenie: $POLECENIE"
        ;;
esac
