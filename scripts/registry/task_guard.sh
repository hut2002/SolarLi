#!/bin/sh
#
# Solarli — QR-C: STALE-BASE + COLLISION GUARD.
#
#   sh scripts/registry/task_guard.sh check --task-id QR-C
#
# PO CO TO JEST: `CLAUDE.md` punkt 4 kaze zatrzymac sie, gdy zmienil sie commit
# bazowy albo gdy inna sesja ruszyla wspolny plik — i sam o sobie mowi, ze tego
# NIE WYKRYJE ("plik na dysku sie nie zmienia, `git status` jest czysty, base
# commit ten sam"). QR-B dal rejestr DEKLARACJI, ale zadnego konsumenta:
# pole `approved_base` bylo zapisywane i przez nikogo nieczytane. Ten plik jest
# tym konsumentem.
#
# ================= CZEGO TA WARSTWA NIE ROBI =============================
# NIE EGZEKWUJE NICZEGO. Nie ma hooka, ktory by wymusil wywolanie. `check`
# konczacy sie kodem 0 dowodzi WYLACZNIE tego, ze nikt NIE ZADEKLAROWAL
# kolidujacego zakresu — nie tego, ze nikt nie edytuje pliku. Rozroznienie
# jest to samo co przy QR-B: rejestr DEKLARACJI, nie detektor faktow.
#
# NIE SERIALIZUJE produkcyjnych jobow — one nie maja ani sesji, ani
# repozytorium, wiec nigdy sie tu nie pojawia. To jest `F-RJC`, nie QR-D.
# Ownership taska (kolizje WRITE <-> WRITE) egzekwuje od QR-D
# `task_registry.sh` przy `register` i `update`; ten guard te sama regule
# RAPORTUJE (K), przez wspolny blok WSPOLNE-C.
# NIE KONTROLUJE, czy review sie odbylo — to jest QR-E.
# NIE WYKONUJE `git fetch`. Skutek jest nazwany nizej przy `canonical_ref`.
# NIE PISZE NICZEGO. Czyta rejestr, czyta refy Gita i drukuje. Zero zapisu,
# zero sieci, zero bazy, zero plikow konfiguracyjnych.
#
# ================= DLACZEGO WLASNY PARSER WPISU ===========================
# To jest DRUGA kopia logiki odczytu wpisu, obok `task_registry.sh`. Kopie
# w tym projekcie juz raz sie rozjechaly (trzy reconcilery) i nie udaje, ze
# tak nie jest. Powod, dla ktorego jest tu mimo to:
#
#   `list` NIE EKSPONUJE pol `scope` ani `shared_files` — a to sa jedyne pola,
#   ktorych guard potrzebuje. Dodanie ich do `list` byloby zmiana zachowania
#   `list`, ktore kontrakt QR-C zamrozil, a nowe polecenie w rejestrze jest
#   przez ten sam kontrakt wykluczone.
#
# PRAWDZIWY POWOD jest jednak GLEBSZY niz zamrozenie `list` i trzeba go nazwac,
# bo inaczej wyglada na koszt podzialu plikow: format rejestru jest z QR-B
# CELOWO zwyklym tekstem, a jego README mowi wprost "plik czyta sie zwyklym
# `cat`, narzedzie NIE jest potrzebne do odczytu stanu" — po to, zeby worktree
# bez skryptu na swojej galezi tez widzial rejestr. Przy takim kontrakcie KAZDY
# drugi konsument bedzie mial wlasny czytnik, niezaleznie od tego, czy jest
# osobnym plikiem, czy podpoleceniem. To cena FORMATU, nie cena podzialu.
#
# CO Z TEGO WYNIKA DLA UTRZYMANIA: przy kazdej zmianie ksztaltu wpisu trzeba
# ruszyc OBA pliki. Sprzegniecie jest pilnowane DWIEMA roznymi rzeczami
# i zadna z nich nie wystarcza sama:
#
#   1. blokami WSPOLNE-A / WSPOLNE-B, porownywanymi BAJTOWO przez
#      `tests/task_guard_test.sh` — to lapie rozjazd funkcji czystych,
#   2. rejestrowaniem wpisow w tescie PRAWDZIWYM `task_registry.sh`,
#      a nie printf-em — to lapie rozjazd ksztaltu wpisu.
#
# Punkt 2 BYL PRZEZ CHWILE jedynym mechanizmem i okazal sie za waski: sprzegal
# wylacznie to, co lezy na drodze "zarejestruj wpis, przeczytaj wpis", wiec
# rozjazd `sprawdz_id` przeszedl caly harness bez jednego FAIL. Stad punkt 1.
# Poza oboma zostaja `sprawdz_z_listy` i `bezpieczny` — pozycja otwarta
# w `docs/06`.
#
# ================= KODY WYJSCIA ===========================================
#   0 = brak przeszkod dla tego taska
#   1 = ODMOWA: stale-base, kolizja albo wpis nierozstrzygalny
#   2 = blad techniczny
# Te same trzy znaczenia co w `task_registry.sh` — celowo, zeby nie powstal
# drugi slownik kodow dla tej samej warstwy.
#
# FAIL-CLOSED: kazdy wpis, ktorego NIE DA SIE rozstrzygnac, liczy sie jak
# kolidujacy. Brak wyniku traktujemy jak wynik negatywny.
#
# UWAGA o `set -e`: swiadomie go NIE uzywamy, tak jak w `task_registry.sh`
# i `scripts/githooks/*`.
#
# PULAPKA ODZIEDZICZONA PO QR-B, nie wprowadzac jej ponownie: `awaria`
# wywolana WEWNATRZ podstawienia polecen `$( )` konczy TYLKO podpowloke,
# a skrypt idzie dalej z pusta wartoscia i wychodzi kodem 0 — czyli fail-OPEN.
# Kazda kontrola stoi tu PO przypisaniu, w powloce glownej.
#

set -u

FORMATY_ODCZYT="1 2"
STATUSY_AKTYWNE="CLAIMED RUNNING PAUSED"
STATUSY_ZNANE="CLAIMED RUNNING PAUSED RELEASED"
# Tryby ROZPOZNAWANE przy odczycie cudzego wpisu. Ta sama lista co
# `TRYBY_DOZWOLONE` w `task_registry.sh` — nazwa jest inna, bo tam opisuje
# WEJSCIE, a tu ODCZYT. Wartosc spoza tej listy liczy sie jak kolizja.
TRYBY_ZNANE="READ-ONLY WRITE"
POLA="task_id owner approved_base worktree branch mode scope shared_files status dependencies"

# Liczniki wyniku. `BLOKADY` decyduje o kodzie wyjscia; `OSTRZEZENIA` nie.
BLOKADY=0
OSTRZEZENIA=0

awaria() {
    printf '\n[task_guard] BLAD TECHNICZNY — %s\n' "$1" >&2
    exit 2
}

blokada() {
    BLOKADY=$((BLOKADY + 1))
    printf 'BLOKADA  %s\n' "$1" >&2
}

ostrzezenie() {
    OSTRZEZENIA=$((OSTRZEZENIA + 1))
    printf 'UWAGA    %s\n' "$1" >&2
}

uzycie() {
    cat >&2 <<'POMOC'

  sh scripts/registry/task_guard.sh check --task-id <ID>

  Sprawdza, czy task <ID> moze rozpoczac albo kontynuowac prace:

    R1  approved_base jest ZAKOTWICZONYM commitem, a nie refem.
        Sama postac hex nie wystarcza: galaz albo tag o nazwie hex
        (`deadbeef`) ROZWIAZUJE SIE do commita i mimo to jest odrzucany,
        bo przesuwa sie razem z kazdym commitem
    R2  approved_base jest przodkiem HEAD        (base NIE zostal przepisany)
    R3  canonical_ref jest przodkiem HEAD        (base NIE jest nieaktualny)
    R4  faktyczna galaz zgadza sie z deklaracja  (albo DETACHED)
    K   zaden INNY AKTYWNY task nie rosci sobie prawa do tych samych sciezek
        ani do tego samego worktree

  canonical_ref: jedna linia z refem bazy kanonicznej, w katalogu rejestru
  (patrz `task_registry.sh path`). Ustawia go RECZNIE koordynator.
  Guard NIGDY nie zgaduje, ktora galaz jest kanoniczna — brak pliku to odmowa.

  kody wyjscia:  0 = brak przeszkod   1 = odmowa   2 = blad techniczny

POMOC
}

# --- kontrola srodowiska -------------------------------------------------
# Ta sama oslona co w `task_registry.sh` i z tego samego powodu: brak `tr`
# w PATH wylaczylby po cichu walidacje, a walidacja jest tu jedyna rzecza,
# ktora stoi miedzy free-form tekstem a decyzja "wolno pracowac".
# `awaria` stoi PO przypisaniu, nie w podpowloce.
_kontrola=$(printf 'aZ9._-/' | tr -d 'A-Za-z0-9._-')
[ "$_kontrola" = "/" ] \
    || awaria "tr -d nie dziala zgodnie z oczekiwaniem (wynik kontrolny: '$_kontrola')"

# DRUGI TRYB `tr` — osobna kontrola, bo od niego zalezy NIECZULOSC porownania
# sciezek na wielkosc liter (`przetnij`). Pierwsza wersja tej oslony sprawdzala
# wylacznie `tr -d`, wiec popsute `tr` w trybie zamiany dawaloby CICHY fail-OPEN
# dokladnie w tej regule, ktora powstala po to, zeby fail-open zamknac.
#
# LANCUCH KONTROLNY OBEJMUJE CALY ALFABET, nie probke. Wersja sprawdzajaca
# 'AbC' cwiczyla 2 litery z 26, wiec `tr` popsute dla pojedynczej litery
# (np. 'Q') przechodzilo kontrole i po cichu psulo normalizacje sciezek.
_kontrola2=$(printf 'ABCDEFGHIJKLMNOPQRSTUVWXYZ' | tr 'A-Z' 'a-z')
[ "$_kontrola2" = "abcdefghijklmnopqrstuvwxyz" ] \
    || awaria "tr A-Z a-z nie dziala zgodnie z oczekiwaniem (wynik kontrolny: '$_kontrola2')"

# TRZECI TRYB `tr` — kierunek ODWROTNY. Guard uzywa OBU kierunkow: `A-Z`->`a-z`
# w `przetnij`, ale `a-z`->`A-Z` w `sprawdz_id` (blok WSPOLNE-A, kontrola nazw
# zarezerwowanych Win32). Oslona jednego kierunku zostawialaby drugi bez
# kontroli, a komentarz wyzej obiecywalby pokrycie, ktorego nie ma.
_kontrola3=$(printf 'abcdefghijklmnopqrstuvwxyz' | tr 'a-z' 'A-Z')
[ "$_kontrola3" = "ABCDEFGHIJKLMNOPQRSTUVWXYZ" ] \
    || awaria "tr a-z A-Z nie dziala zgodnie z oczekiwaniem (wynik kontrolny: '$_kontrola3')"

# --- pomocnicze ----------------------------------------------------------

sprawdz_z_listy() {
    for _e in $2; do
        [ "$1" = "$_e" ] && return 0
    done
    return 1
}

# Wartosc bezpieczna do wydrukowania. Nazwy plikow i wartosci pol ida z DYSKU,
# nie z argv — sekwencja ESC z pliku rejestru trafilaby wprost na terminal
# sesji, ktora czyta stan koordynacji, a wartosc z CR pozwolilaby nadpisac
# poczatek wiersza i pokazac werdykt inny niz faktyczny.
#
# SZEROKOSC OBCIECIA jest tu WIEKSZA niz w `task_registry.sh` (120 vs 80),
# bo guard drukuje cale wartosci `scope` i komunikaty diagnostyczne, a nie
# kolumny tabeli. Dlatego ta funkcja swiadomie NIE nalezy do bloku wspolnego.
bezpieczny() {
    _b=$(odfiltruj "$1" '\001-\037\177')
    _b=${_b%X}
    printf '%.120s' "$_b"
}

# Wartosc wklejana do PROPONOWANEJ KOMENDY, a nie do zdania diagnostycznego.
#
# `bezpieczny` usuwa wylacznie znaki sterujace, wiec `;`, `$`, backtick albo
# apostrof z pliku rejestru trafialyby w srodek recepty, ktora operator ma
# WYKONAC — a `tests/task_guard_test.sh` (T-REC) wprost wymaga, zeby recepta
# byla wykonalna, bo inaczej operator siegnie po `rm`. Rejestr pisza rownolegle
# sesje AI, wiec wartosc nie musi pochodzic od operatora.
#
# Cudzyslowowanie NIE WYSTARCZY: apostrof w wartosci wychodzi z cytowania.
# Dlatego poza bezpiecznym zestawem znakow drukujemy PLACEHOLDER — recepta
# zostaje czytelna, ale przestaje byc nosnikiem ladunku. Wartosc faktyczna
# operator widzi obok, w czesci diagnostycznej.
#
# UWAGA na granice tej funkcji: apostrofy, w ktore recepta ujmuje wynik, NIE SA
# ochrona — sa czytelnoscia. Ochrona jest wylacznie allowlista znakow tutaj.
# Placeholdery TEZ ujmujemy w apostrofy, bo `<` i `>` to operatory
# przekierowania: recepta wklejona doslownie musi sie nie rozsypac.
#
# Ta funkcja NIE obcina dlugosci (inaczej niz `bezpieczny`). Jest to bezpieczne
# tylko dlatego, ze wartosc bez metaznakow nie moze zmienic struktury polecenia;
# moze najwyzej byc dluga.
w_recepcie() {
    case "$1" in
        ''|*[!A-Za-z0-9._/-]*) printf '%s' "$2" ;;
        *)                     printf '%s' "$1" ;;
    esac
}

# --- WSPOLNE-A START ------------------------------------------------------
# BLOK WSPOLNY: `task_registry.sh` <-> `task_guard.sh`. Musi byc IDENTYCZNY
# CO DO BAJTU — `tests/task_guard_test.sh` wycina go z obu plikow po tych
# markerach i porownuje. Markerow nie wolno usuwac, przenosic ani zmieniac
# ich brzmienia.
#
# Ten sam idiom co blok `PARSER START` / `PARSER END` w `pre-commit.sh`.
# Powod, dla ktorego powstal: kopia `sprawdz_id` w guardzie ROZJECHALA SIE
# z ta wersja juz w pierwszym commicie duplikacji (brakowalo bloku nazw Win32)
# i przeszla caly harness bez jednego FAIL. Zdanie "kopie sa pilnowane testem"
# bylo wezsze, niz brzmialo: sprzegalo wylacznie gramatyke sciezkowa, bo tylko
# ona lezy na drodze "zarejestruj wpis, przeczytaj wpis".
#
# POZA BLOKIEM swiadomie zostaja `sprawdz_z_listy` i `bezpieczny`: pierwsza to
# szesc trywialnych linii, druga ma w obu plikach INNA szerokosc obciecia
# i to jest uzasadnione. Rozjazd w nich nie jest pilnowany — pozycja otwarta
# w `docs/06`.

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
# --- WSPOLNE-A END --------------------------------------------------------

# --- WSPOLNE-B START ------------------------------------------------------
# BLOK WSPOLNY: `task_registry.sh` <-> `task_guard.sh` — identyczny co do
# bajtu, pilnowany asercja w `tests/task_guard_test.sh`. Patrz WSPOLNE-A.
sprawdz_segment() {
    case "$1" in
        ""|.|..) return 1 ;;
    esac
    _rs=$(odfiltruj "$1" 'A-Za-z0-9._-')
    _rs=${_rs%X}
    [ -z "$_rs" ] || return 1
    return 0
}

sprawdz_sciezke() {
    _sc=$1
    [ -n "$_sc" ] || return 1
    case "$_sc" in
        /*) return 1 ;;
    esac
    # Koncowy ukosnik zdejmujemy PRZED kontrola segmentow, bo jest dozwolony.
    # Samo "/" degeneruje sie wtedy do pustego lancucha i odpada linijke nizej.
    _sc=${_sc%/}
    [ -n "$_sc" ] || return 1
    while : ; do
        sprawdz_segment "${_sc%%/*}" || return 1
        case "$_sc" in
            */*) _sc=${_sc#*/} ;;
            *)   break ;;
        esac
    done
    return 0
}

# PODPOWLOKA JEST TU KONSTRUKCYJNA, NIE STYLISTYCZNA. `for _p in $1` bez
# cudzyslowow jest jedynym sposobem na podzial po spacji, ale powloka rozwija
# przy okazji wzorce: wartosc `cron/*` zamienilaby sie w liste plikow katalogu
# i walidowalibysmy CO INNEGO, niz zapisujemy. Dlatego `set -f`.
# `set -f` w powloce glownej zmienialoby stan globalny skryptu, wiec siedzi
# w podpowloce, z ktorej wychodzimy `exit`, a nie `return`.
#
# To NIE JEST pulapka opisana w naglowku (`awaria` w `$( )`): tutaj nie ma
# ani `awaria`, ani podstawienia polecen — kod wyjscia podpowloki JEST
# kodem funkcji i wolajacy sprawdza go wprost.
sprawdz_sciezki() {
    [ "$1" = "none" ] && return 0
    (
        set -f
        _ile=0
        for _p in $1; do
            # `none` jest ALTERNATYWA dla listy, nie jej ELEMENTEM — tak mowi
            # gramatyka wyzej. Bez tej linii `--scope "none docs/x.md"`
            # przechodzil, a guard traktowal `none` jak zwykla sciezke i dwa
            # niezwiazane taski blokowaly sie na slowie `none`. Rozjazd
            # implementacji z gramatyka zapisana obok niej jest w pliku,
            # ktorego cala wartosc polega na jednoznacznosci, sam w sobie bledem.
            #
            # ODRZUCAMY KAZDA PISOWNIE. Porownanie sciezek jest CELOWO nieczule
            # na wielkosc liter, a ta kontrola byla czula — wiec `NONE` i `None`
            # przechodzily JAKO SCIEZKA, a `przetnij` malowal je potem na `none`
            # i dwa taski o ROZLACZNYM zakresie dostawaly blokade na slowie
            # `none`. To dokladnie ten falszywy alarm, ktory dla pisowni malymi
            # literami usuwa linia wyzej. Odrzucamy przy ZAPISIE, zeby wpis
            # niejednoznaczny w ogole nie powstal; literalem alternatywy
            # pozostaje wylacznie `none` pisane malymi literami.
            case "$_p" in
                [Nn][Oo][Nn][Ee]) exit 1 ;;
            esac
            sprawdz_sciezke "$_p" || exit 1
            _ile=$((_ile + 1))
        done
        [ "$_ile" -gt 0 ] || exit 1
        exit 0
    )
}
# --- WSPOLNE-B END --------------------------------------------------------

# --- WSPOLNE-C START ------------------------------------------------------
# Porownywanie zakresow. Od QR-D uzywa go TAKZE `task_registry.sh`, ktory
# odmawia rejestracji drugiego konfliktujacego MAIN OWNERA. Blok jest
# porownywany BAJTOWO przez tests/task_guard_test.sh — trzecia niezalezna
# kopia tej logiki byla jawnie odrzucona, bo kopie w tym projekcie juz raz
# rozjechaly sie w pierwszym commicie duplikacji.

# WIELKOSC LITER: porownanie jest CELOWO nieczule. Stacja operatora jest
# windowsowa, wiec `Docs/x.md` i `docs/x.md` to JEDEN plik — a bez tego dwa
# taski deklarujace go rozna pisownia dostawaly "zakres rozlaczny" i mogly
# pisac do niego rownolegle. To bylo jedyne miejsce w porownywaniu sciezek
# idace w strone fail-OPEN.
#
# CENA, NAZWANA WPROST: na systemie plikow rozrozniajacym wielkosc liter
# `Docs/x.md` i `docs/x.md` to DWA rozne pliki i guard zglosi tam kolizje,
# ktorej nie ma. Wybieramy ten kierunek swiadomie — blokada nadmiarowa jest
# odwracalna rozmowa z koordynatorem, przeoczona kolizja na wspolnym pliku
# nie jest. Rejestr jest zreszta wspolny dla wszystkich worktree JEDNEJ stacji,
# wiec o jego wielkosci liter decyduje ta stacja, a nie zdalne repo.
#
# GDZIE ta normalizacja jest wykonywana: RAZ NA CALA LISTE, w `przetnij`.
# Pierwsza wersja robila `| tr` wewnatrz `norm()` wolanego z `obejmuje()`,
# czyli DWA forki na kazde porownanie pary, w najglebszej petli. Zmierzone
# na stacji: `6 wpisow x 12 sciezek` bez kolizji szlo `2 m 47 s` wobec `36 s`
# bez `tr`. Narzedzie, ktorego NIC nie wymusza (`ACTIVE LOCAL = NO`), a ktore
# chodzi minuty, po prostu nie bedzie wolane — a wtedy QR-C zostaje odhaczone
# jako wykonane i martwe. To bylo ryzyko ADOPCYJNE, nie korektnosciowe,
# ale skutek ten sam.
#
# Dlatego `obejmuje()` jest dzis CZYSTE — zero podstawien polecen, zero forkow.

# Czy sciezka A obejmuje sciezke B? Obie MUSZA byc juz znormalizowane.
#
#   rowne:    cron/x.php      vs cron/x.php       -> TAK
#   prefiks:  cron            vs cron/x.php       -> TAK  (doklejamy "/")
#   NIE:      cron/x.php      vs cron/x.php.bak   -> NIE
#   NIE:      cron            vs cronjobs/y.php   -> NIE
#
# Doklejenie "/" przed testem prefiksu jest istota: bez niego `cron` zlapaloby
# `cronjobs/`, czyli katalog, ktorego nikt nie deklarowal. Dzieki tej postaci
# NIE MUSIMY WIEDZIEC, czy `cron` jest plikiem czy katalogiem — obie
# interpretacje daja ten sam, bezpieczny werdykt.
obejmuje() {
    _a=${1%/}
    _b=${2%/}
    [ "$_a" = "$_b" ] && return 0
    case "$_b" in
        "$_a"/*) return 0 ;;
    esac
    return 1
}

# N-ty element listy (liczac od 1). Wolane WYLACZNIE po trafieniu, zeby
# odzyskac ORYGINALNA pisownie sciezki do komunikatu — porownanie idzie po
# wersji zmalowanej, ale operator ma zobaczyc to, co faktycznie zadeklarowano.
#
# NIEZMIENNIK, NA KTORYM TO STOI: `tr 'A-Z' 'a-z'` jest odwzorowaniem
# znak-w-znak i nie rusza bialych znakow, wiec lista zmalowana i oryginalna
# maja TE SAMA liczbe elementow w TEJ SAMEJ kolejnosci. Dlatego indeks
# policzony na liscie zmalowanej indeksuje poprawnie liste oryginalna.
# Gdyby normalizacja kiedykolwiek zaczela scalac albo dzielic tokeny,
# ta funkcja zaczelaby wskazywac NIE TEN element — i werdykt zostalby
# poprawny, a komunikat klamalby. Pokryte testem (T-CASE, T-G1d).
element() {
    _szukany=$2
    _i=0
    set -f
    for _e in $1; do
        _i=$((_i + 1))
        if [ "$_i" = "$_szukany" ]; then
            set +f
            printf '%s' "$_e"
            return 0
        fi
    done
    set +f
    return 1
}

# Pierwsza kolidujaca para z dwoch list. Wynik w $PARA_A / $PARA_B.
#
# NORMALIZACJA WIELKOSCI LITER IDZIE RAZ NA CALA LISTE, przed petlami —
# dwa forki `tr` na wywolanie zamiast dwoch na kazde porownanie pary.
# Uzasadnienie i zmierzony koszt poprzedniej wersji: komentarz przy `obejmuje`.
#
# `set -f` w podpowloce nie wystarczy — potrzebujemy wartosci NA ZEWNATRZ,
# a podpowloka by je zgubila. Dlatego `set -f` jest tu w powloce glownej
# i zdejmowany na KAZDEJ sciezce wyjscia. Skrypt nie wlacza `-f` nigdzie
# indziej, wiec przywrocenie do `+f` jest bezpieczne.
PARA_A=""
PARA_B=""
przetnij() {
    PARA_A=""
    PARA_B=""
    [ "$1" = "none" ] && return 1
    [ "$2" = "none" ] && return 1

    # `awaria` stoi PO przypisaniu, w powloce glownej — nie w `$( )`.
    _na=$(printf '%s' "$1" | tr 'A-Z' 'a-z')
    _nb=$(printf '%s' "$2" | tr 'A-Z' 'a-z')
    [ -n "$_na" ] || awaria "normalizacja listy scope zwrocila pusty wynik"
    [ -n "$_nb" ] || awaria "normalizacja listy scope zwrocila pusty wynik"

    set -f
    _ia=0
    for _x in $_na; do
        _ia=$((_ia + 1))
        _ib=0
        for _y in $_nb; do
            _ib=$((_ib + 1))
            if obejmuje "$_x" "$_y" || obejmuje "$_y" "$_x"; then
                set +f
                # Do komunikatu wracamy po ORYGINALNA pisownie — operator ma
                # zobaczyc to, co zadeklarowano, a nie wersje zmalowana.
                PARA_A=$(element "$1" "$_ia")
                PARA_B=$(element "$2" "$_ib")
                [ -n "$PARA_A" ] || PARA_A=$_x
                [ -n "$PARA_B" ] || PARA_B=$_y
                return 0
            fi
        done
    done
    set +f
    return 1
}
# --- WSPOLNE-C END --------------------------------------------------------

# --- lokalizacja rejestru ------------------------------------------------
#
# TEN SAM IDIOM CO `task_registry.sh` i `install_hooks.sh`, z tego samego
# powodu: wariant `cd "$(git rev-parse --git-common-dir)" && pwd` jest podatny
# na CDPATH i przy trafieniu przenosilby rejestr do katalogu Gita OBCEGO
# repozytorium.
git rev-parse --git-dir >/dev/null 2>&1 \
    || awaria "to nie jest repozytorium Git"

KAT_GIT=$(git rev-parse --path-format=absolute --git-common-dir) \
    || awaria "nie mozna ustalic git common-dir (--path-format wymaga Gita >= 2.31; masz: $(git --version 2>/dev/null))"
[ -n "$KAT_GIT" ] || awaria "pusty katalog Gita"

REJESTR="$KAT_GIT/solarli-task-registry"
KAT_TASKI="$REJESTR/tasks"
PLIK_CANONICAL="$REJESTR/canonical_ref"

# --- odczyt wpisu --------------------------------------------------------

W_format=""; W_task_id=""; W_owner=""; W_approved_base=""; W_worktree=""
W_branch=""; W_mode=""; W_scope=""; W_shared_files=""; W_status=""
W_dependencies=""; W_nieznane=""

ZNAK_CR=$(printf '\rX'); ZNAK_CR=${ZNAK_CR%X}

# Kody: 0 OK, 3 nieobslugiwany format / nieczytelny, 4 nieznane pole.
# Kolejnosc kontroli jest znaczaca — format PRZED nieznanymi polami, inaczej
# wpis z nowszej wersji raportuje sie jako "nieznane pole" zamiast jako
# roznica wersji. Ta sama decyzja co w `task_registry.sh`.
wczytaj() {
    _plik=$1
    W_format=""; W_task_id=""; W_owner=""; W_approved_base=""; W_worktree=""
    W_branch=""; W_mode=""; W_scope=""; W_shared_files=""; W_status=""
    W_dependencies=""; W_nieznane=""
    _wf=""

    # `-f` OBOK `-r`: katalog o nazwie `<cos>.task` przechodzi `[ -e ]` i `[ -r ]`,
    # a potem `read` zawodzi i `set -u` konczy CALY skrypt — czyli jeden
    # spreparowany katalog ukrylby wszystkie zdrowe wpisy.
    [ -f "$_plik" ] || return 3
    [ -r "$_plik" ] || return 3
    _linia=""

    while IFS= read -r _linia || [ -n "$_linia" ]; do
        _linia=${_linia%"$ZNAK_CR"}
        _klucz=${_linia%%: *}
        _wart=${_linia#*: }
        [ "$_klucz" != "$_linia" ] || continue
        case "$_klucz" in
            format)        _wf=$_wart ;;
            created_at|updated_at) ;;
            task_id)       W_task_id=$_wart ;;
            owner)         W_owner=$_wart ;;
            approved_base) W_approved_base=$_wart ;;
            worktree)      W_worktree=$_wart ;;
            branch)        W_branch=$_wart ;;
            mode)          W_mode=$_wart ;;
            scope)         W_scope=$_wart ;;
            shared_files)  W_shared_files=$_wart ;;
            status)        W_status=$_wart ;;
            dependencies)  W_dependencies=$_wart ;;
            *)             W_nieznane="$W_nieznane $_klucz" ;;
        esac
    done < "$_plik"

    sprawdz_z_listy "$_wf" "$FORMATY_ODCZYT" || return 3
    W_format=$_wf
    [ -z "$W_nieznane" ] || return 4
    return 0
}

# Czy wpis jest KOMPLETNY. `wczytaj` sprawdza strukture, nie spojnosc —
# bez tego guard porownywalby zakres wpisu, ktoremu brakuje polowy pol.
POWOD=""
kompletny() {
    POWOD=""
    for _pole in $POLA; do
        case "$_pole" in
            task_id)       _w=$W_task_id ;;
            owner)         _w=$W_owner ;;
            approved_base) _w=$W_approved_base ;;
            worktree)      _w=$W_worktree ;;
            branch)        _w=$W_branch ;;
            mode)          _w=$W_mode ;;
            scope)         _w=$W_scope ;;
            shared_files)  _w=$W_shared_files ;;
            status)        _w=$W_status ;;
            dependencies)  _w=$W_dependencies ;;
            # Galaz nieosiagalna przy obecnej liscie $POLA. Gdyby stala sie
            # osiagalna, pusta wartosc i tak zatrzyma wpis linijke nizej —
            # degradacja jest fail-closed.
            *)             _w="" ;;
        esac
        if [ -z "$_w" ]; then
            POWOD="brak pola: $_pole"
            return 1
        fi
    done
    return 0
}

# --- canonical ref -------------------------------------------------------
#
# Refa NIE ZGADUJEMY. Zmierzone przy projektowaniu QR-C: repo ma `main`,
# `origin/main` oraz kilkanascie galezi lokalnych, a `docs/06` (sekcja QR-I) wskazuje
# jako baze kanoniczna `feat/allegro-v2-322024` i w tym samym akapicie nazywa
# te nazwe mylaca. Kazdy wybor "po nazwie" bylby wiec zgadywaniem — i dlatego
# ref musi byc PODANY, a jego brak jest odmowa, nie wartoscia domyslna.
CANONICAL_REF=""
czytaj_canonical() {
    CANONICAL_REF=""
    [ -f "$PLIK_CANONICAL" ] || return 1
    [ -r "$PLIK_CANONICAL" ] || return 1
    _l=""
    while IFS= read -r _l || [ -n "$_l" ]; do
        _l=${_l%"$ZNAK_CR"}
        case "$_l" in
            ''|'#'*) continue ;;
        esac
        CANONICAL_REF=$_l
        break
    done < "$PLIK_CANONICAL"
    [ -n "$CANONICAL_REF" ] || return 1
    return 0
}

# Ref trafia do `git rev-parse`. Allowlista, nie blocklista — z tego samego
# powodu co przy `task_id`. `..` odpada osobno, bo w skladni refow oznacza
# ZAKRES, a nie sciezke, i `rev-parse` policzylby wtedy cos innego, niz
# koordynator zapisal.
sprawdz_ref() {
    _rf=$1
    [ -n "$_rf" ] || return 1
    [ "${#_rf}" -le 200 ] || return 1
    case "$_rf" in
        -*|/*) return 1 ;;
        *..*)  return 1 ;;
    esac
    _rr=$(odfiltruj "$_rf" 'A-Za-z0-9._/-')
    _rr=${_rr%X}
    [ -z "$_rr" ] || return 1
    return 0
}

# `approved_base` MUSI byc identyfikatorem obiektu, nie dowolnym refem.
#
# TA FUNKCJA TO POLOWA KONTROLI, NIE CALOSC. Sprawdza wylacznie POSTAC.
# Zakotwiczenie domyka dopiero druga kontrola, w MIEJSCU WYWOLANIA (`R1
# BASE_JEST_REFEM`): nazwa galezi albo tagu zlozona z samych znakow hex
# przechodzi tudy bez szemrania. Kto czyta te funkcje jako wystarczajaca,
# powtarza dokladnie ten blad, ktory `BASE_JEST_REFEM` naprawia.
#
# MA TO ZNACZENIE DLA OTWARTEJ POZYCJI W `docs/06` o sygnalizowaniu
# niezakotwiczonego `approved_base` PRZY ZAPISIE: sama ta funkcja przeniesiona
# do rejestru NIE wykrylaby hex-refa, bo "czy to jest ref" jest wlasnoscia
# STANU REPOZYTORIUM w chwili sprawdzenia, a nie wlasnoscia wartosci —
# ta sama wartosc zmienia klase, gdy ktos zalozy albo skasuje galaz.
#
# TO NIE JEST KOSMETYKA — bez tej kontroli R2 przestaje cokolwiek mierzyc.
# Zmierzone: `--approved-base master` oraz `--approved-base HEAD` daja
# `R1/R2 OK` po DOWOLNEJ liczbie kolejnych commitow, bo ruchomy ref rozwiazuje
# sie za kazdym razem na nowo i pytanie "czy X jest przodkiem X" jest
# tautologia. Detektor przepisania historii milknie wtedy na zawsze, a operator
# widzi w logu `R1/R2 OK` i czyta to jako dowod.
#
# `HEAD` jest przy tym najbardziej NATURALNA rzecza do wpisania w pre-flight,
# wiec nie chodzi o zlosliwosc, tylko o domyslna droge.
#
# Dopuszczamy skrocony identyfikator (>= 7 znakow), bo tak wlasnie wyglada
# wartosc kopiowana z `git log --oneline`. Gorna granica 40 to SHA-1;
# repozytoria na SHA-256 wymagalyby podniesienia jej do 64 — zapisane, zeby
# nie wygladalo na przeoczenie.
#
# GDZIE TEJ KONTROLI NIE MA, i dlaczego: `task_registry.sh` nadal PRZYJMIE
# `--approved-base master`.
#
# UWAGA — POWOD NIE JEST TAKI, JAK MOGLOBY SIE WYDAWAC. Nie chodzi o koszt
# podbicia FORMAT: `approved_base` od QR-B jest udokumentowany jako
# "<zatwierdzony commit bazowy>", wiec kontrola postaci EGZEKWOWALABY istniejacy
# kontrakt, a nie zmieniala go — `FORMAT` nie musialby drgnac. Ten argument
# przenosil sie bledem z pola `scope`, gdzie zmienilo sie ZNACZENIE.
#
# PRAWDZIWY POWOD: rejestr jest generycznym magazynem DEKLARACJI, a nie
# wlascicielem polityki konsumenta. "approved_base musi byc zakotwiczonym
# identyfikatorem obiektu" to wymog KONTROLI STALE-BASE, nie wlasnosc pola —
# inny przyszly konsument moze legalnie przyjmowac tag albo nazwe galezi.
# Wymuszanie hex przy zapisie zapieklo by regule tego pliku w warstwie, ktora
# ma byc wobec konsumentow neutralna. To ta sama zasada, dla ktorej
# `product_attributes` nie trzyma `value_id` Allegro.
# Wzorzec jest zreszta juz przyjety dla `format: 1`: rejestr zapisuje,
# KONSUMENT odmawia, gdy dane sa dla niego nierozstrzygalne.
#
# CENA TEJ DECYZJI, ktorej nie wolno przemilczec: `register` jest OBOWIAZKOWY
# (`CLAUDE.md` punkt 2), a `check` nie jest wymagany przez nic. Kontrola stoi
# wiec w punkcie, w ktorym sesja najprawdopodobniej NIGDY nie spojrzy, zamiast
# w tym jedynym, przez ktory przechodzi na pewno. Sesja wpisze
# `--approved-base HEAD`, dostanie `ZAREJESTROWANO` i nie dowie sie nigdy,
# ze jej `approved_base` jest bezwartosciowy — a `list` takiego wpisu NIE
# oznacza jako niespojnego. Pozycja otwarta w `docs/06`.
sprawdz_object_id() {
    _oi=$1
    [ -n "$_oi" ] || return 1
    [ "${#_oi}" -ge 7 ]  || return 1
    [ "${#_oi}" -le 40 ] || return 1
    _or=$(odfiltruj "$_oi" '0-9a-fA-F')
    _or=${_or%X}
    [ -z "$_or" ] || return 1
    return 0
}

# --- parser argumentow ---------------------------------------------------
# Fail-closed, wzorem `task_registry.sh`: nieznany argument, brakujaca wartosc
# i duplikat flagi zatrzymuja przebieg PRZED jakimkolwiek odczytem rejestru.
POLECENIE=${1-}
[ -n "$POLECENIE" ] || { uzycie; printf '\n[task_guard] ODMOWA — brak polecenia\n' >&2; exit 1; }
shift

case "$POLECENIE" in
    -h|--help|help) uzycie; exit 0 ;;
    check) ;;
    *) uzycie; printf '\n[task_guard] ODMOWA — nieznane polecenie: %s\n' "$POLECENIE" >&2; exit 1 ;;
esac

MOJ_ID=""
U_id=0
while [ "$#" -gt 0 ]; do
    case "$1" in
        --task-id)
            [ "$#" -ge 2 ] || { printf '\n[task_guard] ODMOWA — brak wartosci dla --task-id\n' >&2; exit 1; }
            case "$2" in
                --*) printf '\n[task_guard] ODMOWA — --task-id dostal inna flage jako wartosc: %s\n' "$2" >&2; exit 1 ;;
            esac
            [ "$U_id" = 0 ] || { printf '\n[task_guard] ODMOWA — duplikat --task-id\n' >&2; exit 1; }
            MOJ_ID=$2; U_id=1
            shift 2
            ;;
        *) printf '\n[task_guard] ODMOWA — nieznany argument: %s\n' "$1" >&2; exit 1 ;;
    esac
done

[ "$U_id" = 1 ] || { uzycie; printf '\n[task_guard] ODMOWA — polecenie check wymaga --task-id\n' >&2; exit 1; }
sprawdz_id "$MOJ_ID" || { printf '\n[task_guard] ODMOWA — niepoprawny task_id: %s\n' "$(bezpieczny "$MOJ_ID")" >&2; exit 1; }

# --- stan Gita -----------------------------------------------------------

HEAD_SHA=$(git rev-parse --verify --quiet HEAD 2>/dev/null)
[ -n "$HEAD_SHA" ] || awaria "repozytorium nie ma HEAD (brak commitow?)"

# Detached HEAD dostaje literal DETACHED. To NIE jest zgadywanie: `branch`
# jest zwykla wartoscia tekstowa, wiec konwencja nie wymagala zmiany formatu.
GALAZ_FAKT=$(git symbolic-ref -q --short HEAD 2>/dev/null) || GALAZ_FAKT=""
[ -n "$GALAZ_FAKT" ] || GALAZ_FAKT="DETACHED"

# --- wlasny wpis ---------------------------------------------------------

MOJ_PLIK="$KAT_TASKI/$MOJ_ID.task"
printf 'task_guard: %s\n' "$MOJ_ID"
printf 'rejestr:    %s\n' "$REJESTR"
printf 'HEAD:       %s  (%s)\n\n' "$HEAD_SHA" "$GALAZ_FAKT"

[ -f "$MOJ_PLIK" ] \
    || { printf 'BLOKADA  task nie jest zarejestrowany: %s\n' "$(bezpieczny "$MOJ_ID")" >&2
         printf '         Zarejestruj go: task_registry.sh register --task-id %s ...\n' "$(bezpieczny "$MOJ_ID")" >&2
         exit 1; }

wczytaj "$MOJ_PLIK"
_st=$?
case $_st in
    0) ;;
    3) blokada "wlasny wpis jest pusty, urwany albo w nieobslugiwanym formacie (obslugiwane: $FORMATY_ODCZYT)" ;;
    4) blokada "wlasny wpis ma pola nieznane tej wersji:$(bezpieczny "$W_nieznane") — prawdopodobnie zapisala go nowsza wersja" ;;
    *) awaria "nieznany kod wczytaj ($_st) dla wlasnego wpisu" ;;
esac
[ "$BLOKADY" -eq 0 ] || { printf '\nWYNIK: ODMOWA (%s blokad)\n' "$BLOKADY" >&2; exit 1; }

if ! kompletny; then
    blokada "wlasny wpis jest niekompletny — $POWOD"
fi
if [ "$W_task_id" != "$MOJ_ID" ]; then
    blokada "wlasny wpis niesie task_id '$(bezpieczny "$W_task_id")', a nazwa pliku mowi '$(bezpieczny "$MOJ_ID")'"
fi
if ! sprawdz_z_listy "$W_status" "$STATUSY_ZNANE"; then
    blokada "wlasny wpis ma nierozpoznany status: '$(bezpieczny "$W_status")' (znane: $STATUSY_ZNANE)"
fi
# TRYB WLASNEGO WPISU — ta sama brama fail-closed co dla wpisu CUDZEGO
# (regula K nizej). Symetria NIE JEST tu estetyka: `MOJ_MODE` wchodzi
# do bramy WRITE <-> WRITE, ktora porownuje z LITERALEM "WRITE". Bez tej
# kontroli `mode: write` malymi literami albo literowka `wr` cicho czynila
# z porownania "nie ma pary WRITE-WRITE" i WYLACZALA porownanie zakresow
# dla WSZYSTKICH cudzych wpisow — guard drukowal wtedy BRAK PRZESZKOD
# kodem 0 mimo realnej kolizji. Pusty `mode` lapal juz `kompletny`,
# ale WARTOSC NIEPOPRAWNA przechodzila.
if ! sprawdz_z_listy "$W_mode" "$TRYBY_ZNANE"; then
    blokada "wlasny wpis ma nierozpoznany tryb: '$(bezpieczny "$W_mode")' (znane: $TRYBY_ZNANE)"
fi

# Wlasny wpis MUSI byc `format: 2`. Wpis `format: 1` niesie free-form `scope`,
# ktorego nie da sie porownac — a bez porownania wlasnego zakresu cala reszta
# kontroli kolizji jest bezprzedmiotowa. To jest wezsze niz regula dla CUDZYCH
# wpisow (nizej): tam `format: 1` + RELEASED wolno zignorowac, bo taki wpis
# niczego nie rosci. Wlasnego wpisu zignorowac nie mozna.
if [ "$W_format" != 2 ]; then
    # PARENTETYKA O `--status RELEASED` JEST CZESCIA RECEPTY, NIE UPRZEJMOSCIA.
    # Od QR-D `update` odmawia, gdy migrowany wpis jest AKTYWNY i WRITE-owy,
    # a jego nowy `scope` koliduje z cudzym aktywnym WRITE. Wpis wlasny
    # spelnia te warunki dokladnie wtedy, gdy recepta jest potrzebna — bez
    # tego zdania operator dostawalby KOLIZJE OWNERSHIPU i, nie majac innego
    # wyjscia w komunikacie, moglby siegnac po `rm`. To ta sama poprawka,
    # ktora recepta dla wpisu CUDZEGO ma juz w regule K.
    blokada "wlasny wpis ma format $W_format — QR-C wymaga formatu 2 dla wpisu sprawdzanego. Zmigruj go: task_registry.sh update --task-id '$(w_recepcie "$MOJ_ID" '<TWOJ_TASK_ID>')' --scope '<lista sciezek>' --shared-files '<lista albo none>'   (dodaj --status RELEASED, jesli chcesz go przy okazji zwolnic — a MUSISZ, jesli twoj zakres koliduje z cudzym aktywnym WRITE)"
fi

if [ "$BLOKADY" -eq 0 ]; then
    sprawdz_sciezki "$W_scope" \
        || blokada "wlasny wpis ma niepoprawne pole scope: '$(bezpieczny "$W_scope")'"
    sprawdz_sciezki "$W_shared_files" \
        || blokada "wlasny wpis ma niepoprawne pole shared_files: '$(bezpieczny "$W_shared_files")'"
fi

[ "$BLOKADY" -eq 0 ] || { printf '\nWYNIK: ODMOWA (%s blokad)\n' "$BLOKADY" >&2; exit 1; }

MOJ_SCOPE=$W_scope
MOJ_SHARED=$W_shared_files
MOJ_BASE=$W_approved_base
MOJ_BRANCH=$W_branch
MOJ_WORKTREE=$W_worktree
# `mode` WLASNEGO wpisu JEST przenoszony — od QR-D regula K go czyta.
# Kolizje ownershipu tworzy WYLACZNIE para WRITE <-> WRITE; READ-ONLY nie
# blokuje, bo `CLAUDE.md` punkt 3 zezwala na odczyt diagnostyczny w trakcie
# cudzego WRITE. Do QR-D regula K `mode` NIE CZYTALA i blokowala takze dwa
# taski READ-ONLY — nadmiarowosc wobec kontraktu, odnotowana w docs/06.
MOJ_MODE=$W_mode
# `status` WLASNEGO wpisu swiadomie NIE jest przenoszony do zmiennej: regula K
# go nie czyta (blokuje niezaleznie od tego, czy sam jestes CLAIMED czy PAUSED),
# a zmienna bez konsumenta udawalaby, ze gdzies o nim decydujemy.

# =========================================================================
# R1..R4 — STALE BASE
# =========================================================================
#
# ZADNA z tych kontroli NIE POROWNUJE approved_base z HEAD NA ROWNOSC.
# Porownanie na rownosc jest jedynym zrodlem falszywego alarmu od WLASNYCH
# commitow workera: kazdy zwykly commit przesuwa HEAD, a nie uniewaznia bazy.
# Dlatego caly model stoi na relacji "jest przodkiem", ktora wlasna praca
# z definicji zachowuje.

if ! sprawdz_object_id "$MOJ_BASE"; then
    # Kontrola postaci PRZED rozwiazaniem. Ruchomy ref przeszedlby `rev-parse`
    # bez szemrania i uczynilby R2 tautologia — patrz `sprawdz_object_id`.
    # RECEPTA NIE ROBI ECHA ZADEKLAROWANEJ WARTOSCI — i to jest decyzja
    # o kontroli procesu, nie o cytowaniu.
    #
    # `R1` odpala sie DOKLADNIE wtedy, gdy `approved_base` nie jest commitem —
    # a najczestszym takim wpisem jest `HEAD`. Recepta w postaci
    # `--approved-base $(git rev-parse HEAD)` znaczylaby: "zakotwicz jako
    # zatwierdzona baze to, na czym akurat stoisz". Po jej wykonaniu `R1` i `R2`
    # milkna NA ZAWSZE, a zatwierdzenia koordynatora nadal nie bylo. Naglowek
    # `task_registry.sh` zakazuje tego wprost ("rejestr potwierdzalby sam
    # siebie") — guard nie moze wiec drukowac gotowego polecenia, ktore to robi.
    #
    # Skutek uboczny, zamierzony: znika tez caly wektor wstrzykniecia w tym
    # miejscu. Nie filtrujemy wartosci, tylko jej tu NIE UZYWAMY. Zadeklarowana
    # wartosc stoi obok, w czesci diagnostycznej, przepuszczona przez `bezpieczny`.
    blokada "R1 BASE_NIEZAKOTWICZONY — approved_base '$(bezpieczny "$MOJ_BASE")' nie jest identyfikatorem commita. Ruchomy ref (nazwa galezi, HEAD, tag) rozwiazuje sie za kazdym razem na nowo, wiec R2 nie moglby NIGDY zawiesc. Podaj ZATWIERDZONY commit — NIE podstawiaj tu HEAD ani nazwy galezi, bo baza zatwierdzalaby sama siebie: task_registry.sh update --task-id '$(w_recepcie "$MOJ_ID" '<TWOJ_TASK_ID>')' --approved-base '<ZATWIERDZONY_COMMIT_SHA>'"
else
    # DRUGA POLOWA kontroli zakotwiczenia. Sama POSTAC hex nie wystarcza:
    # wartosc wygladajaca jak identyfikator obiektu moze BYC NAZWA REFA.
    # Zmierzone: galaz `deadbeef` przechodzi `sprawdz_object_id`, a `rev-parse`
    # rozwiazuje wtedy REF, nie obiekt — wiec R2 znow jest tautologia. Skutek
    # jest szerszy niz sam R2: w ukladzie, w ktorym `canonical_ref` wskazuje
    # galaz robocza (czyli R3 jest martwe), hex-ref jako `approved_base`
    # zostawia R1, R2, R3 i R4 przechodzace BEZ KONCA — galaz przesunieta
    # o osiem commitow, a guard nadal `BRAK PRZESZKOD` kodem 0.
    #
    # DYSKRYMINATOR: `--symbolic-full-name` zwraca PUSTO dla wartosci
    # rozwiazujacej sie do obiektu (pelny SHA, skrocony SHA) i pelna sciezke
    # `refs/...` dla KAZDEJ nazwy refa — takze dla tagu.
    # Ta sama komenda jest juz uzywana nizej przy `canonical_ref`, wiec kontrola
    # NIE wnosi nowej zaleznosci ani nowego wymagania co do wersji Gita.
    #
    # `|| _base_ref=""` NIE JEST OZDOBA ANI REDUNDANCJA — nie usuwac.
    # Zmierzone (Git 2.48.1): dla wartosci hex, ktora NIE jest w repo ani refem,
    # ani obiektem, komenda konczy sie kodem 128 i ECHUJE ARGUMENT na stdout:
    #
    #   git rev-parse --symbolic-full-name abcdefabcdef 2>/dev/null
    #   rc=128   stdout=[abcdefabcdef]
    #
    # Bez `||` ten echo trafialby do `_base_ref`, wiec wartosc "hex spoza
    # repozytorium" zostalaby zaklasyfikowana jako BASE_JEST_REFEM zamiast
    # BASE_UNKNOWN. Kierunek pozostalby fail-closed (blokada tak czy tak),
    # ale KLASA i komunikat bylyby nieprawdziwe. Pilnuje tego scena `T-B1l`.
    #
    # UWAGA na wyjatek od powyzszego: wartosc o DOKLADNIE 40 znakach hex ma
    # ksztalt pelnego SHA-1, wiec komenda konczy sie kodem 0 z pustym wyjsciem
    # nawet wtedy, gdy takiego obiektu w repo nie ma. To NIE zmienia werdyktu —
    # `rev-parse --verify ...^{commit}` nizej i tak da BASE_UNKNOWN.
    #
    # Nazwa ambiwalentna (galaz nazwana dokladnie jak skrocony SHA) wychodzi
    # tu jako REF i zostaje ZABLOKOWANA. To jest kierunek zamierzony: taka
    # wartosc nie zakotwicza niczego jednoznacznie, a `rev-parse` i tak
    # przedklada nad nia ref.
    _base_ref=$(git rev-parse --symbolic-full-name "$MOJ_BASE" 2>/dev/null) || _base_ref=""
    BASE_SHA=$(git rev-parse --verify --quiet "$MOJ_BASE^{commit}" 2>/dev/null)
    if [ -n "$_base_ref" ]; then
        # Recepta trzyma sie tej samej zasady co `R1 BASE_NIEZAKOTWICZONY`
        # kilka linii wyzej: NIE robi echa zadeklarowanej wartosci i NIE
        # podpowiada polecenia, ktore zakotwiczyloby biezacy HEAD, bo wtedy
        # baza zatwierdzalaby sama siebie.
        blokada "R1 BASE_JEST_REFEM — approved_base '$(bezpieczny "$MOJ_BASE")' ma postac identyfikatora obiektu, ale w TYM repozytorium jest NAZWA REFA ('$(bezpieczny "$_base_ref")'). Ref przesuwa sie razem z kazdym commitem, wiec R2 nie moglby NIGDY zawiesc. Podaj ZATWIERDZONY commit — NIE podstawiaj tu HEAD ani nazwy galezi, bo baza zatwierdzalaby sama siebie: task_registry.sh update --task-id '$(w_recepcie "$MOJ_ID" '<TWOJ_TASK_ID>')' --approved-base '<ZATWIERDZONY_COMMIT_SHA>'"
    elif [ -z "$BASE_SHA" ]; then
        blokada "R1 BASE_UNKNOWN — approved_base '$(bezpieczny "$MOJ_BASE")' nie rozwiazuje sie do commita w tym repozytorium"
    elif git merge-base --is-ancestor "$BASE_SHA" "$HEAD_SHA" 2>/dev/null; then
        # Drukujemy ZADEKLAROWANA wartosc obok rozwiazanej. Sam rozwiazany SHA
        # czyta sie jak dowod, ze zatwierdzono konkretny commit — a przy
        # ruchomym refie bylby to SHA z chwili sprawdzenia, inny po kazdym
        # commicie, przy niezmienionej deklaracji.
        printf 'R1/R2 OK   approved_base %s -> %s jest przodkiem HEAD\n' \
            "$(bezpieczny "$MOJ_BASE")" "$(printf '%.12s' "$BASE_SHA")"
    else
        blokada "R2 BASE_REWRITTEN — approved_base '$(bezpieczny "$MOJ_BASE")' -> $(printf '%.12s' "$BASE_SHA") NIE jest przodkiem HEAD. Historia zostala przepisana (reset --hard wstecz, rebase, amend albo checkout innej linii). To NIE jest to samo co nieaktualna baza — twoja wlasna praca moze byc odlaczona."
    fi
fi

# R3 — nieaktualna baza. To jest kontrola, ktorej R2 z definicji nie zastapi:
# w ukladzie canonical A->B, worker A->W commit A NADAL jest przodkiem W,
# wiec R2 milczy, a worker pracuje na starej bazie.
if czytaj_canonical; then
    if ! sprawdz_ref "$CANONICAL_REF"; then
        blokada "R3 canonical_ref ma niedozwolona postac: '$(bezpieczny "$CANONICAL_REF")' (dozwolone A-Za-z0-9._/- , bez '..', bez wiodacego '/' i '-')"
    else
        CAN_SHA=$(git rev-parse --verify --quiet "$CANONICAL_REF^{commit}" 2>/dev/null)
        if [ -z "$CAN_SHA" ]; then
            blokada "R3 canonical_ref '$(bezpieczny "$CANONICAL_REF")' nie rozwiazuje sie do commita. Popraw plik: $PLIK_CANONICAL"
        elif git merge-base --is-ancestor "$CAN_SHA" "$HEAD_SHA" 2>/dev/null; then
            printf 'R3    OK   canonical %s (%s) jest przodkiem HEAD\n' \
                "$(printf '%.12s' "$CAN_SHA")" "$(bezpieczny "$CANONICAL_REF")"

            # Postac PELNA refa wyliczamy RAZ i uzywamy jej w obu ponizszych
            # kontrolach. Kolejnosc ma znaczenie: kontrola martwoty R3 musi
            # widziec `_pelna`, bo porownanie samych zadeklarowanych lancuchow
            # jej NIE WYSTARCZA (patrz nizej).
            _pelna=$(git rev-parse --symbolic-full-name "$CANONICAL_REF" 2>/dev/null) || _pelna=""

            # Kontrola martwa, gdy canonical wskazuje galaz, na ktorej stoi
            # worker: wtedy canonical przesuwa sie razem z kazdym jego commitem
            # i R3 nie moze NIGDY zawiesc. To nie jest blad guarda — to jest
            # wlasnosc ukladu pracy. `docs/06` ma zapisana regule
            # "w worktree bazy kanonicznej sie nie implementuje" jako pozycje
            # NIEROZSTRZYGNIETA, wiec guard tego NIE BLOKUJE. Ostrzega glosno,
            # zeby nikt nie czytal PASS jako dowodu swiezosci bazy.
            #
            # POROWNUJEMY TAKZE POSTAC PELNA. `sprawdz_ref` dopuszcza `/`, wiec
            # `refs/heads/<galaz>` jest rownie legalna i naturalna trescia pliku
            # `canonical_ref` — a przy samym porownaniu lancuchow ostrzezenie
            # CICHO ZNIKALO i operator dostawal gole `R3 OK` w ukladzie, w ktorym
            # R3 nie moze zawiesc. To jest dokladnie ten falszywy dowod swiezosci
            # bazy, przed ktorym broni akapit wyzej.
            if [ "$GALAZ_FAKT" != "DETACHED" ] \
               && { [ "$CANONICAL_REF" = "$GALAZ_FAKT" ] || [ "$_pelna" = "refs/heads/$GALAZ_FAKT" ]; }; then
                ostrzezenie "R3 JEST DZIS KONTROLA MARTWA — canonical_ref wskazuje galaz, na ktorej pracujesz ($(bezpieczny "$GALAZ_FAKT")). Kazdy twoj commit przesuwa canonical, wiec R3 nie moze zawiesc. Stale-base ma tresc dopiero w ukladzie canonical -> osobny worker."
            fi

            # Ref remote-tracking pokazuje stan z OSTATNIEGO fetchu. Guard
            # `fetch` NIE WYKONUJE — to operacja sieciowa zmieniajaca refy,
            # a narzedzie ma byc czysto czytajace.
            case "$_pelna" in
                refs/remotes/*)
                    ostrzezenie "canonical_ref jest refem remote-tracking ($(bezpieczny "$CANONICAL_REF")) — guard widzi stan z ostatniego 'git fetch' i NIE wykonuje go sam. Swiezosc tej odpowiedzi jest tak stara jak twoj ostatni fetch." ;;
            esac
        else
            blokada "R3 BASE_STALE — canonical '$(bezpieczny "$CANONICAL_REF")' = $(printf '%.12s' "$CAN_SHA") NIE jest przodkiem HEAD. Baza kanoniczna przesunela sie, a ta galaz jej nie ma. Odswiez baze (merge/rebase wg decyzji koordynatora) albo zaktualizuj approved_base po zatwierdzeniu."
        fi
    fi
else
    blokada "R3 brak albo pusty plik canonical_ref: $PLIK_CANONICAL — guard NIE ZGADUJE bazy kanonicznej. Koordynator musi go zainicjalizowac jedna linia z refem."
fi

# R4 — dryf galezi. Lapie `checkout` na inna galaz, ktory R2 moze przepuscic,
# gdy obie galezie dziela przodka.
if [ "$MOJ_BRANCH" = "$GALAZ_FAKT" ]; then
    printf 'R4    OK   galaz zgadza sie z deklaracja (%s)\n' "$(bezpieczny "$GALAZ_FAKT")"
else
    blokada "R4 BRANCH_DRIFT — wpis deklaruje galaz '$(bezpieczny "$MOJ_BRANCH")', a worktree stoi na '$(bezpieczny "$GALAZ_FAKT")'. Dla detached HEAD zadeklaruj doslownie: DETACHED"
fi

# =========================================================================
# K — KOLIZJE
# =========================================================================

printf '\n'
_innych=0
if [ -d "$KAT_TASKI" ]; then
    for _p in "$KAT_TASKI"/*.task; do
        [ -e "$_p" ] || continue
        _nazwa=$(basename -- "$_p")
        [ "$_nazwa" != "$MOJ_ID.task" ] || continue
        _innych=$((_innych + 1))

        wczytaj "$_p"
        _st=$?
        case $_st in
            0) ;;
            3) blokada "K wpis $(bezpieczny "$_nazwa") jest nieczytelny albo w nieobslugiwanym formacie — nie da sie ustalic jego zakresu, wiec liczy sie jak kolidujacy. Napraw albo usun go recznie."
               continue ;;
            4) blokada "K wpis $(bezpieczny "$_nazwa") ma pola nieznane tej wersji:$(bezpieczny "$W_nieznane") — nie da sie ustalic jego zakresu, wiec liczy sie jak kolidujacy."
               continue ;;
            *) awaria "nieznany kod wczytaj ($_st) dla: $_p" ;;
        esac

        # Status rozstrzygamy PRZED kompletnoscia i PRZED formatem.
        # Kolejnosc jest tresciowa, nie kosmetyczna: `RELEASED` nie rosci sobie
        # zadnego zakresu, wiec ocenianie jego pol byloby wymaganiem porzadku
        # w danych, ktore nikogo juz nie dotycza — i zmuszaloby koordynatora
        # do kasowania starych wpisow tylko po to, zeby guard ruszyl.
        if ! sprawdz_z_listy "$W_status" "$STATUSY_ZNANE"; then
            blokada "K wpis $(bezpieczny "$_nazwa") ma nierozpoznany status '$(bezpieczny "$W_status")' — nie da sie ustalic, czy rosci sobie zakres, wiec liczy sie jak kolidujacy."
            continue
        fi
        if ! sprawdz_z_listy "$W_status" "$STATUSY_AKTYWNE"; then
            printf 'K     --   %s: %s, pomijam\n' "$(bezpieczny "$W_task_id")" "$(bezpieczny "$W_status")"
            continue
        fi
        # TRYB ROZPOZNANY — kontrola fail-closed, PRZED pominieciem po
        # READ-ONLY. "READ-ONLY nie blokuje" dotyczy wartosci ROZPOZNANEJ;
        # "niepoprawne" to NIE "READ-ONLY". Bez tej bramy wpis z pustym
        # `mode:`, z literowka albo z `write` malymi literami byl traktowany
        # jak READ-ONLY i PRZECHODZIL — a przed QR-D ten sam wpis guard
        # BLOKOWAL. Byla to wiec REGRESJA wobec QR-C, nie luka nowej sciezki.
        if ! sprawdz_z_listy "$W_mode" "$TRYBY_ZNANE"; then
            blokada "K wpis $(bezpieczny "$_nazwa") jest AKTYWNY ($(bezpieczny "$W_status")) i ma nierozpoznany tryb '$(bezpieczny "$W_mode")' — nie da sie ustalic, czy rosci sobie zakres, wiec liczy sie jak kolidujacy."
            continue
        fi
        # BRAMA WRITE <-> WRITE STOI NIZEJ, PRZY POROWNANIU ZAKRESOW — i to
        # jest tresc, nie porzadek linii. Zawezenie "READ-ONLY nie blokuje"
        # dotyczy WYLACZNIE kolizji ZAKRESU, bo to zakres opisuje ownership.
        # Kontrole ponizej NIE ZALEZA od trybu zadnej ze stron:
        #   `kompletny`, `task_id`, `format`, gramatyka  — integralnosc wpisu,
        #   K WORKTREE                                   — kolizja NOSNIKA.
        # Postawienie bramy nad nimi cofalo je wszystkie do stanu "przepusc",
        # gdy ktorakolwiek strona byla READ-ONLY. Zmierzone wobec HEAD: cztery
        # rozjazdy, w tym wspolny worktree — czyli jedyna twarda blokada
        # chroniaca wspolny indeks i HEAD, ktora z definicji NIE MOZE zalezec
        # od trybu: commit sesji WRITE zabiera zmiany sesji READ-ONLY tak samo.

        # Od tego miejsca wpis JEST aktywny, wiec musi byc rozstrzygalny.
        if ! kompletny; then
            blokada "K wpis $(bezpieczny "$_nazwa") jest AKTYWNY ($(bezpieczny "$W_status")), ale niekompletny — $POWOD. Liczy sie jak kolidujacy."
            continue
        fi
        if [ "$W_task_id" != "${_nazwa%.task}" ]; then
            blokada "K wpis $(bezpieczny "$_nazwa") niesie task_id '$(bezpieczny "$W_task_id")' niezgodny z nazwa pliku — liczy sie jak kolidujacy."
            continue
        fi

        # AKTYWNY wpis `format: 1` — jego free-form `scope` nie daje sie
        # porownac. Fail-closed: blokuje. To jest dokladnie ta polowa reguly,
        # ktorej druga polowa (RELEASED -> pomijamy) stoi kilka linii wyzej.
        if [ "$W_format" != 2 ]; then
            # RECEPTA MUSI BYC WYKONALNA. Samo `--status RELEASED` NIE ZADZIALA:
            # `update` migruje wpis do formatu biezacego i waliduje WSZYSTKIE
            # pola, takze te nietkniete, wiec opisowy `scope` odrzuci zapis.
            # Operator, ktory poszedlby za takim komunikatem, dostalby odmowe
            # i — nie majac polecenia kasowania — moglby siegnac po `rm`,
            # czyli utracic dane koordynacyjne zamiast je zmigrowac.
            blokada "K wpis $(bezpieczny "$_nazwa") jest AKTYWNY ($(bezpieczny "$W_status")) i ma format $(bezpieczny "$W_format") — jego scope jest opisowy, wiec NIE DA SIE go bezpiecznie porownac. Zmigruj go podajac zakres na nowo: task_registry.sh update --task-id '$(w_recepcie "$W_task_id" '<TASK_ID_Z_NAZWY_PLIKU>')' --scope '<lista sciezek albo none>' --shared-files '<lista albo none>'   (dodaj --status RELEASED, jesli chcesz go przy okazji zwolnic).   UWAGA: to jest CUDZE roszczenie. Migracja i zwolnienie cudzego wpisu naleza do KOORDYNATORA — najpierw synchronizacja (CLAUDE.md punkt 4), dopiero potem to polecenie. Zwolnienie cudzego wpisu, zeby przejsc wlasna odmowe, jest OBEJSCIEM enforcementu, nie naprawa."
            continue
        fi
        if ! sprawdz_sciezki "$W_scope" || ! sprawdz_sciezki "$W_shared_files"; then
            blokada "K wpis $(bezpieczny "$_nazwa") jest AKTYWNY i ma niepoprawna gramatyke scope/shared_files — liczy sie jak kolidujacy."
            continue
        fi

        _kolizja=0

        # Ten sam worktree = wspolne drzewo robocze, wspolny indeks i wspolny
        # HEAD. Commit jednej sesji zabiera zmiany drugiej NIEZALEZNIE od tego,
        # czy zakresy sa rozlaczne. To kolizja NOSNIKA, nie zakresu.
        #
        # ASYMETRIA WOBEC R4, NAZWANA WPROST: `branch` jest KONFRONTOWANY
        # z rzeczywistoscia (`git symbolic-ref`), `worktree` NIE JEST z niczym.
        # To porownanie dwoch ZADEKLAROWANYCH lancuchow tekstu — bez slownika
        # nazw i bez pomiaru. Literowka (`wt2` vs `wt-2`) po cichu wylacza
        # jedyna twarda blokade chroniaca przed wspolnym indeksem i HEAD,
        # a guard wypisze wtedy "zakres rozlaczny".
        #
        # Automatycznego wyprowadzenia krotkiej nazwy z `git rev-parse
        # --show-toplevel` SWIADOMIE nie robimy: konwencja nazw jest ludzka
        # (`allegro-v2` dla katalogu `SolarLi`), wiec kod musialby ja zgadywac.
        # Zamiast tego ograniczenie jest zapisane tu i w `docs/00` §G.
        # Blokuje, gdy CO NAJMNIEJ JEDNA strona jest WRITE — nie bezwarunkowo
        # i nie wg reguly zakresu. Uzasadnienie i dwa odrzucone warianty:
        # `task_registry.sh`, ta sama kontrola. Skrocone tu celowo, zeby nie
        # utrzymywac dwoch kopii tego samego wywodu.
        if [ "$W_worktree" = "$MOJ_WORKTREE" ] \
           && { [ "$MOJ_MODE" = "WRITE" ] || [ "$W_mode" = "WRITE" ]; }; then
            blokada "K WORKTREE — $(bezpieczny "$W_task_id") ($(bezpieczny "$W_status"), $(bezpieczny "$W_mode")) deklaruje TEN SAM worktree '$(bezpieczny "$MOJ_WORKTREE")', a co najmniej jedna ze stron jest WRITE (twoj tryb: $(bezpieczny "$MOJ_MODE")). Dzielicie drzewo robocze, indeks i HEAD."
            _kolizja=1
        elif [ "$W_branch" = "$MOJ_BRANCH" ]; then
            # Ta sama galaz w ROZNYCH worktree: Git odmawia podwojnego
            # checkoutu, wiec taka para najpewniej znaczy WPIS NIEAKTUALNY,
            # a nie realna prace rownolegla. To NIE jest blokada — canonical
            # DoD mowi o kolizji ZAKRESU, a galaz zakresem nie jest.
            ostrzezenie "K GALAZ — $(bezpieczny "$W_task_id") ($(bezpieczny "$W_status")) deklaruje te sama galaz '$(bezpieczny "$MOJ_BRANCH")' w worktree '$(bezpieczny "$W_worktree")' (twoj: '$(bezpieczny "$MOJ_WORKTREE")'). Git nie pozwala na podwojny checkout, wiec sprawdz, czy tamten wpis nie jest po prostu nieaktualny."
        fi

        # Suma ZBIOROW, nie trzy osobne reguly. Jest nadzbiorem porownan
        # scope x scope, scope x shared_files i shared_files x shared_files,
        # a dodatkowo lapie wpis NIEPOPRAWNY, ktory wlozyl plik z listy 1a
        # do `scope` — trzy osobne reguly wlasnie taki przypadek by przepuscily.
        # Etykieta pary jest wylacznie diagnostyczna.
        # WRITE <-> WRITE. Jesli ktorakolwiek strona jest ROZPOZNANYM
        # READ-ONLY, kolizji OWNERSHIPU nie ma — patrz komentarz przy `MOJ_MODE`.
        # Brama zawęża TYLKO to porownanie; K WORKTREE wyzej obowiazuje
        # niezaleznie od trybu i mogla juz ustawic `_kolizja`.
        if [ "$MOJ_MODE" = "WRITE" ] && [ "$W_mode" = "WRITE" ]; then
            for _para in "scope:scope" "scope:shared" "shared:scope" "shared:shared"; do
                case $_para in
                    scope:scope)   _a=$MOJ_SCOPE;  _b=$W_scope ;;
                    scope:shared)  _a=$MOJ_SCOPE;  _b=$W_shared_files ;;
                    shared:scope)  _a=$MOJ_SHARED; _b=$W_scope ;;
                    shared:shared) _a=$MOJ_SHARED; _b=$W_shared_files ;;
                    *) awaria "nieznana para pol: $_para" ;;
                esac
                if przetnij "$_a" "$_b"; then
                    blokada "K ZAKRES [$_para] — $(bezpieczny "$W_task_id") ($(bezpieczny "$W_status")) rosci sobie '$(bezpieczny "$PARA_B")', co koliduje z twoim '$(bezpieczny "$PARA_A")'"
                    _kolizja=1
                fi
            done

            [ "$_kolizja" -eq 1 ] || printf 'K     OK   %s (%s): zakres rozlaczny\n' \
                "$(bezpieczny "$W_task_id")" "$(bezpieczny "$W_status")"
        else
            # KOMUNIKAT NAZYWA OBA TRYBY. Poprzednia wersja drukowala wylacznie
            # tryb CUDZY, wiec gdy powodem pominiecia byl tryb WLASNY, wskazywala
            # niewlasciwy wpis — i maskowala przed operatorem dokladnie te
            # asymetrie, ktora okazala sie fail-openem.
            printf 'K     --   %s: %s / %s (twoj tryb: %s) — brak pary WRITE-WRITE, ZAKRESU nie porownuje\n' \
                "$(bezpieczny "$W_task_id")" "$(bezpieczny "$W_status")" \
                "$(bezpieczny "$W_mode")" "$(bezpieczny "$MOJ_MODE")"
        fi
    done
fi

[ "$_innych" -gt 0 ] || printf 'K     --   brak innych wpisow w rejestrze\n'

# =========================================================================
# WYNIK
# =========================================================================
#
# CAVEAT MUSI STAC W WYJSCIU, NIE TYLKO W NAGLOWKU — ta sama zasada co
# `caveat_mode` w QR-B. To jest jedyna powierzchnia, ktora sesja czyta
# w momencie decyzji "czy wolno mi zaczac", a kod 0 bez tego zdania czyta sie
# jak dowod. Dowodem nie jest.
printf '\n'
if [ "$BLOKADY" -gt 0 ]; then
    printf 'WYNIK: ODMOWA — %s blokad, %s ostrzezen\n' "$BLOKADY" "$OSTRZEZENIA" >&2
    exit 1
fi

printf 'WYNIK: BRAK PRZESZKOD (%s ostrzezen)\n' "$OSTRZEZENIA"
printf '\n'
printf 'UWAGA: kod 0 NIE DOWODZI, ze nikt inny nie edytuje tych plikow.\n'
printf 'Dowodzi wylacznie, ze nikt tego NIE ZADEKLAROWAL:\n'
printf '  1. nic nie wymusza rejestracji — sesja niezarejestrowana\n'
printf '     jest dla tego narzedzia niewidzialna,\n'
printf '  2. `scope` jest DEKLARACJA, nie pomiarem tego, co sesja\n'
printf '     faktycznie zmienia,\n'
printf '  3. rejestr nie widzi zadnego pisarza spoza repozytorium —\n'
printf '     w tym nocnego cyklu na hostingu.\n'
printf 'CLAUDE.md punkt 4 nadal wymaga synchronizacji z koordynatorem.\n'
exit 0
