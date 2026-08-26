#!/bin/sh
#
# Solarli — QR-A: instalator i weryfikator canonical source Layer 1.
#
#   instalacja:   sh scripts/githooks/install_hooks.sh
#   weryfikacja:  sh scripts/githooks/install_hooks.sh --verify
#   nadpisanie:   sh scripts/githooks/install_hooks.sh --force
#
# CO ROBI: kopiuje pliki z tego katalogu do $GIT_COMMON_DIR/hooks/ i potrafi
# sprawdzic, czy kopia wykonawcza jest bajt w bajt zgodna ze zrodlem.
#
# CZEGO NIE ROBI — I TO JEST CELOWE: nie zna ANI JEDNEJ reguly bezpieczenstwa.
# Nie wie, czym jest HANDOFF_*, config.php ani katalog logow. Cala polityka
# mieszka w pre-commit.sh. Jesli ten plik kiedykolwiek zacznie cokolwiek
# wiedziec o tresci regul, znaczy to, ze polityka wyciekla ze zrodla do
# instalatora — i trzeba to cofnac, a nie rozwijac.
#
# KOLEJNOSC INSTALACJI JEST ZNACZACA. pre-commit idzie PIERWSZY, bo
# pre-merge-commit robi `exec .../pre-commit`. Odwrotna kolejnosc dalaby okno,
# w ktorym kazdy merge commit lamie sie na brakujacym pliku.
# Instalacja przerwana po pierwszym pliku zostawia bramke merge NIEOBECNA,
# a nie zablokowana — swiadomy wybor dostepnosci w oknie instalacji. Wykrywa
# to --verify i dlatego kolejnosc `install -> --verify` nie jest kosmetyczna.
#
# PROMIEN RAZENIA: katalog hookow jest WSPOLNY dla wszystkich worktree tego
# repozytorium. Instalacja z jednego worktree zmienia egzekwowanie we
# wszystkich pozostalych, takze w tych na innych galeziach i w detached HEAD.
# Dlatego przed nadpisaniem wypisujemy rozwiazana sciezke celu.
#
# BACKUPY: przed nadpisaniem roznaicej sie kopii powstaje
# <cel>.przed-instalacja.<epoch>[.<n>]. Pliki te zostaja w katalogu hookow na
# stale i nikt ich nie sprzata; Git uruchamia wylacznie dokladne nazwy hookow,
# wiec sa nieszkodliwe. Sufiks <n> istnieje, bo epoch ma rozdzielczosc 1 s.
#
# KODY WYJSCIA:  0 = OK,  1 = odmowa albo rozjazd,  2 = blad techniczny.
# Fail-closed: brak wyniku traktujemy jak wynik negatywny.
#
# UWAGA o `set -e`: swiadomie go NIE uzywamy. `set -e` jest wyciszane
# w warunkach `if`, a tam wlasnie stoi `cmp`. Zamiast tego kazda operacja
# zapisu ma jawne `|| awaria`, tak jak w pre-commit.sh.
# Dwa miejsca, gdzie idiom `|| awaria` NIE zadziala i dlatego ich unikamy:
#   - polecenie w `if` / `case` / `&&`     — `||` sie nie odpali,
#   - VAR=$(a | b)                          — status tylko z ostatniego czlonu.
#

set -u

TRYB=install
WYMUS=0
STATUS=0

awaria() {
    printf '\n[install_hooks] BLAD TECHNICZNY — %s\n' "$1" >&2
    exit 2
}

odmowa() {
    printf '\n[install_hooks] ODMOWA — %s\n' "$1" >&2
    exit 1
}

# Suma kontrolna przez `git hash-object`: sha256sum nie jest POSIX i nie musi
# istniec, a git z definicji jest, skoro instalujemy jego hooki.
suma() {
    git hash-object -- "$1" 2>/dev/null || printf '%s' "nieznana"
}

for _arg in "$@"; do
    case "$_arg" in
        --verify) TRYB=verify ;;
        --force)  WYMUS=1 ;;
        *) odmowa "nieznany argument: $_arg (dozwolone: --verify, --force)" ;;
    esac
done

ZRODLO=$(cd "$(dirname -- "$0")" && pwd) \
    || awaria "nie mozna ustalic katalogu zrodlowego"

git rev-parse --git-dir >/dev/null 2>&1 \
    || awaria "to nie jest repozytorium Git"

# core.hooksPath wylacza katalog hookow z common-dir. Bez tej kontroli
# instalacja bylaby cichym no-opem, a --verify porownywalby pliki, ktorych
# Git w ogole nie uruchamia. Fail-open w narzedziu, ktorego cala wartosc
# to fail-closed. Odmowa obowiazuje w OBU trybach.
#
# UWAGA 1: warunkiem jest ISTNIENIE klucza, nie niepustosc jego wartosci.
# `core.hooksPath` ustawione na PUSTY lancuch tez wylacza katalog z common-dir —
# Git szuka wtedy hooka pod "/pre-commit". Test `[ -n "$HOOKS_PATH" ]` bylby
# w tym przypadku falszem i przepuscilby instalacje, ktora niczego nie wlacza:
# fail-open dokladnie w kontroli istniejacej po to, by fail-open wykluczyc.
#
# UWAGA 2: uzywamy `--get-all`, nie `--get`. Klucz moze byc WIELOWARTOSCIOWY
# (dwukrotne `git config --add`), a wtedy Git i tak uzywa ostatniej wartosci.
# `--get` obsluguje przypadek wielu wartosci zaleznie od wersji i wariantu
# wywolania; `--get-all` jest udokumentowanym sposobem na ten przypadek
# i zwraca 0 zawsze, gdy klucz istnieje w jakiejkolwiek postaci.
# Zmierzone na Git 2.48.1: `--get` rowniez zwraca tu 0, wiec ta zmiana usuwa
# ZALEZNOSC OD WERSJI, a nie odtworzony na tej stacji blad.
HOOKS_PATH=$(git config --get-all core.hooksPath 2>/dev/null) || HOOKS_PATH=""
if git config --get-all core.hooksPath >/dev/null 2>&1; then
    printf '\n[install_hooks] BLAD TECHNICZNY — core.hooksPath jest ustawione.\n' >&2
    printf '  wartosci (Git uzyje OSTATNIEJ):\n' >&2
    printf '%s\n' "$HOOKS_PATH" | sed 's/^/    /' >&2
    printf '  Git uruchamia hooki STAMTAD, wiec instalacja do common-dir nic by nie dala.\n' >&2
    # --unset-all, NIE --unset: przy kluczu wielowartosciowym `--unset` konczy
    # sie kodem 5 z ostrzezeniem "has multiple values" i ZOSTAWIA klucz, wiec
    # operator idacy za komunikatem wpadlby w petle. `--unset-all` dziala dla
    # wszystkich trzech wariantow: zwyklego, pustego i wielowartosciowego.
    printf '  Rozwiazanie:  git config --unset-all core.hooksPath\n' >&2
    exit 2
fi

# --path-format wymaga Gita >= 2.31. Starszy Git zawiedzie tutaj, wiec powod
# jest w komunikacie — inaczej odmowa bylaby diagnostycznie slepa.
HOOKS=$(git rev-parse --path-format=absolute --git-common-dir) \
    || awaria "nie mozna ustalic git common-dir (--path-format wymaga Gita >= 2.31; masz: $(git --version 2>/dev/null))"
HOOKS="$HOOKS/hooks"

if [ "$TRYB" = install ]; then
    mkdir -p "$HOOKS" || awaria "nie mozna utworzyc katalogu: $HOOKS"
fi

printf '[install_hooks] tryb:   %s\n' "$TRYB"
printf '[install_hooks] zrodlo: %s\n' "$ZRODLO"
printf '[install_hooks] cel:    %s\n' "$HOOKS"
printf '[install_hooks] UWAGA: katalog hookow jest wspolny dla wszystkich worktree tego repo.\n'

if [ "$TRYB" = verify ]; then
    _rev=$(git -C "$ZRODLO" rev-parse --short HEAD 2>/dev/null) || _rev=nieznana
    _mod=$(git -C "$ZRODLO" status --porcelain -- "$ZRODLO" 2>/dev/null) || _mod=""
    if [ -n "$_mod" ]; then _stan="ZMODYFIKOWANE wzgledem HEAD"; else _stan="zgodne z HEAD"; fi
    printf '[install_hooks] rewizja zrodla: %s (%s)\n' "$_rev" "$_stan"
fi

# --- kontrola zrodla, wspolna dla obu trybow --------------------------------
sprawdz_zrodlo() {
    [ -f "$1" ] || awaria "brak pliku zrodlowego: $1"
    [ -s "$1" ] || awaria "plik zrodlowy jest pusty: $1"

    _pierwsza=$(head -n 1 -- "$1") || awaria "nie mozna odczytac: $1"
    [ "$_pierwsza" = "#!/bin/sh" ] \
        || awaria "plik zrodlowy nie zaczyna sie od #!/bin/sh: $1"

    # CR w zrodle = hook martwy na Linuksie (/bin/sh\r). Wykrycie bez grepa
    # na znaku sterujacym: porownujemy plik z jego wersja bez CR.
    if ! tr -d '\r' < "$1" | cmp -s - "$1"; then
        awaria "plik zrodlowy zawiera CR (CRLF): $1 — sprawdz .gitattributes"
    fi
}

# --- przebieg po parach ------------------------------------------------------
# `set --` + `shift 2` zamiast potoku: potok tworzy podpowloke, w ktorej
# STATUS nie wrocilby do rodzica. Ta sama pulapka, przed ktora ostrzega
# pre-commit.sh przy petli czytajacej liste zmian.
set -- pre-commit.sh pre-commit pre-merge-commit.sh pre-merge-commit

while [ $# -gt 0 ]; do
    NAZWA_ZR=$1
    NAZWA_CEL=$2
    SRC="$ZRODLO/$NAZWA_ZR"
    DST="$HOOKS/$NAZWA_CEL"

    sprawdz_zrodlo "$SRC"

    if [ "$TRYB" = verify ]; then
        if [ ! -f "$DST" ]; then
            printf '  BRAK PLIKU   %s\n' "$NAZWA_CEL"
            printf '    zainstalowana kopia nie istnieje — uruchom instalator\n'
            STATUS=1
        else
            cmp -s "$SRC" "$DST"
            _st=$?
            case $_st in
                0) printf '  ZGODNY       %s  (%s)\n' "$NAZWA_CEL" "$(suma "$SRC")" ;;
                1) printf '  ROZJAZD      %s\n' "$NAZWA_CEL"
                   printf '    zrodlo:        %s\n' "$(suma "$SRC")"
                   printf '    zainstalowany: %s\n' "$(suma "$DST")"
                   STATUS=1 ;;
                *) awaria "cmp zwrocil blad techniczny ($_st) przy porownaniu $DST" ;;
            esac
            if [ ! -x "$DST" ]; then
                printf '  BRAK BITU X  %s — Git na systemach POSIX pominalby ten hook BEZ ostrzezenia\n' \
                    "$NAZWA_CEL"
                STATUS=1
            fi
        fi
        shift 2
        continue
    fi

    # --- tryb instalacji ---
    if [ ! -f "$DST" ]; then
        # Swieza instalacja. NIE wymaga --force: bez tego wyjatku sciezka
        # swiezego klonu — czyli powod istnienia QR-A — dostalaby dodatkowa
        # bariere, a --force wszedlby ludziom w nawyk.
        cp -- "$SRC" "$DST" || awaria "nie mozna zapisac: $DST"
        printf '  ZAINSTALOWANY  %s  (%s)\n' "$NAZWA_CEL" "$(suma "$DST")"
    else
        cmp -s "$SRC" "$DST"
        _st=$?
        case $_st in
            0) printf '  BEZ ZMIAN      %s\n' "$NAZWA_CEL" ;;
            1)
                if [ "$WYMUS" -ne 1 ]; then
                    printf '\n[install_hooks] ODMOWA — zainstalowany hook rozni sie od zrodla: %s\n' \
                        "$NAZWA_CEL" >&2
                    printf '  zrodlo:        %s  (%s)\n' "$(suma "$SRC")" "$SRC" >&2
                    printf '  zainstalowany: %s  (%s)\n' "$(suma "$DST")" "$DST" >&2
                    _rev=$(git -C "$ZRODLO" rev-parse --short HEAD 2>/dev/null) || _rev=nieznana
                    printf '  rewizja zrodla: %s\n' "$_rev" >&2
                    printf '  Nadpisanie zmienia egzekwowanie we WSZYSTKICH worktree tego repo.\n' >&2
                    printf '  Jesli o to chodzi:  sh %s --force\n' "$0" >&2
                    exit 1
                fi
                _kopia="$DST.przed-instalacja.$(date +%s)"
                _n=1
                while [ -e "$_kopia" ]; do
                    _kopia="$DST.przed-instalacja.$(date +%s).$_n"
                    _n=$((_n + 1))
                done
                cp -- "$DST" "$_kopia" || awaria "nie mozna utworzyc kopii zapasowej: $_kopia"
                cp -- "$SRC" "$DST"    || awaria "nie mozna zapisac: $DST"
                printf '  NADPISANY      %s  (%s)\n' "$NAZWA_CEL" "$(suma "$DST")"
                printf '    kopia starej wersji: %s\n' "$_kopia"
                ;;
            *) awaria "cmp zwrocil blad techniczny ($_st) przy porownaniu $DST" ;;
        esac
    fi

    # chmod ZAWSZE, takze na sciezce "bez zmian": bit wykonywalnosci moze
    # zniknac niezaleznie od tresci, a Git na systemach POSIX pomija hook
    # bez bitu x po cichu, nie zglaszajac bledu.
    chmod +x "$DST" || awaria "nie mozna ustawic bitu wykonywalnosci: $DST"

    shift 2
done

if [ "$TRYB" = verify ]; then
    if [ "$STATUS" -eq 0 ]; then
        printf '\n[install_hooks] WERYFIKACJA OK — zainstalowane hooki sa zgodne ze zrodlem.\n'
    else
        printf '\n[install_hooks] WERYFIKACJA NEGATYWNA — patrz wyzej.\n' >&2
    fi
    printf '  Kontrola bitu wykonywalnosci nie jest rozstrzygajaca na systemach,\n'
    printf '  gdzie chmod nie ma efektu (Windows, core.filemode=false).\n'
    printf '  SOURCE VERSIONED nie znaczy CHRONIONE: swiezy klon startuje bez hooka\n'
    printf '  do czasu recznego uruchomienia tego instalatora.\n'
else
    printf '\n[install_hooks] GOTOWE. Sprawdz wynik:  sh %s --verify\n' "$0"
fi

exit "$STATUS"
