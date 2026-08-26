#!/bin/sh
#
# Test enforcement Layer 1 — canonical source, instalator, reguly hooka.
#
# Uruchomienie:  sh tests/githooks_layer1_test.sh
#
# ZERO dostepu do bazy, ZERO API, ZERO zapisu do prawdziwego repozytorium.
# Kazdy scenariusz destrukcyjny dostaje wlasne repozytorium w mktemp -d.
# Jedyna operacja na prawdziwym repo jest READ-ONLY (grupa K).
#
# ==================== ZASADY, KTORYCH NIE WOLNO ZLAMAC ====================
#
# 1. ASERCJA BLOCK JEST TROJKA. Sam kod wyjscia NIE WYSTARCZA: `git commit`
#    potrafi zwrocic niezero z powodow niezwiazanych z hookiem (pusty indeks,
#    brak konfiguracji). Kazdy scenariusz BLOCK sprawdza LACZNIE:
#      - kod wyjscia != 0,
#      - HEAD identyczny przed i po,
#      - konkretny powod w stderr.
#
# 2. $? PRZECHWYTYWANY BEZPOSREDNIO, NIGDY PRZEZ POTOK. Potok zwraca status
#    ostatniego czlonu i tworzy podpowloke, w ktorej liczniki przepadaja.
#    To ta sama pulapka, przed ktora ostrzega tests/build_wrapper_test.sh
#    przy `echo ... | while`.
#
# 3. ZADNEGO --no-verify. W zadnym scenariuszu, takze przygotowawczym.
#    Artefakty potrzebne jako SLEDZONE sa commitowane PRZED instalacja hookow,
#    a nie przez obejscie bramki.
#
# 4. FIXTURE'Y SEKRETOW SKLEJANE W RUNTIME. Literal naglowka klucza w tym
#    pliku uczynilby go NIECOMMITOWALNYM — dokladnie ten defekt, ktory QR-A
#    naprawia w pre-commit.sh. Nie upraszczac konstrukcji z printf.
#
# 5. FIXTURE'Y Z BAJTEM NUL IDA PRZEZ PLIK, NIGDY PRZEZ ZMIENNA. POSIX sh
#    ucina lancuch na pierwszym NUL, wiec zmienna testowalaby pusty lancuch
#    i dawala PASS z powodu niezwiazanego z logika parsera.
#
# 6. SKIP JEST GLOSNY. Trzeci kubelek licznikow, nazwy i powody wypisywane
#    w podsumowaniu. Cichy SKIP jest nieodrozninalny od PASS.
#
# ==========================================================================

set -u

ZRODLO=$(cd "$(dirname -- "$0")/.." && pwd) || exit 2
GITHOOKS="$ZRODLO/scripts/githooks"
BAZA=$(mktemp -d 2>/dev/null) || exit 2

zaliczone=0
bledy=0
pominiete=0
POMINIETE_OPIS=""

ok()   { zaliczone=$((zaliczone + 1)); printf '  PASS  %s\n' "$1"; }
zle()  { bledy=$((bledy + 1)); printf '  FAIL  %s\n' "$1"
         [ $# -gt 1 ] && printf '        %s\n' "$2"; return 0; }
pomin() {
    pominiete=$((pominiete + 1))
    printf '  SKIP  %s\n' "$1"
    printf '        powod: %s\n' "$2"
    POMINIETE_OPIS="${POMINIETE_OPIS}    $1
        $2
"
}
rowne() {
    if [ "$2" = "$3" ]; then ok "$1"; else zle "$1" "oczekiwano [$2], jest [$3]"; fi
}

# Kod wyjscia + POWOD. `install_hooks.sh` zwraca 2 z wielu roznych wywolan
# `awaria`, wiec sam kod jest lejkiem: scena moglaby przejsc mierzac zupelnie
# inna galaz niz deklaruje. To ta sama klasa ryzyka, ktora dala falszywy PASS
# przy atrapie awk — tam potwierdzona empirycznie, tu domknieta zapobiegawczo.
kod_i_powod() {   # $1 nazwa, $2 oczekiwany kod, $3 kod faktyczny, $4 wyjscie, $5 fragment
    if [ "$2" != "$3" ]; then
        zle "$1" "oczekiwano kodu [$2], jest [$3]"
        return 0
    fi
    case "$4" in
        *"$5"*) ok "$1" ;;
        *) zle "$1" "kod sie zgadza, ale powod nie zawiera [$5]" ;;
    esac
}
naglowek() { printf '\n%s\n' "$1"; }

# --- fixture'y sekretow, sklejane w runtime (zasada 4) -----------------------
pem_do()  { printf -- '-----BEGIN %s PRIVATE KEY-----\nAAAA\n' "RSA" > "$1"; }
pgp_do()  { printf -- '-----BEGIN PGP PRIVATE KEY BLO%s-----\nAAAA\n' "CK" > "$1"; }

# --- repozytorium testowe ----------------------------------------------------
# Artefakty, ktore musza byc SLEDZONE, commitujemy PRZED instalacja hookow
# (zasada 3). Dzieki temu scenariusze rename i staged delete maja na czym
# pracowac bez obchodzenia bramki.
nowe_repo() {
    _r="$BAZA/$1"
    mkdir -p "$_r" || return 1
    git init -q "$_r" >/dev/null 2>&1 || return 1
    git -C "$_r" config user.email test@test.local
    git -C "$_r" config user.name  "Test QR-A"
    git -C "$_r" config core.autocrlf "${2:-false}"
    git -C "$_r" config commit.gpgsign false

    mkdir -p "$_r/docs" "$_r/.claude/reports"
    printf 'baza\n'        > "$_r/a.txt"
    printf '<?php\n'       > "$_r/app.php"
    printf 'stary handoff\n'  > "$_r/HANDOFF_OLD.md"
    # drugi egzemplarz: scenariusze rename ZUZYWAJA plik zrodlowy, bo koncza sie
    # udanym commitem. Bez tego kolejny rename dostaje "nothing to commit"
    # i wyglada na blokade, ktorej nie bylo.
    printf 'stary handoff 2\n' > "$_r/HANDOFF_OLD2.md"
    printf 'do skasowania\n'  > "$_r/HANDOFF_DEL.md"
    git -C "$_r" add -A >/dev/null 2>&1
    git -C "$_r" commit -qm baza >/dev/null 2>&1 || return 1

    cp "$GITHOOKS/pre-commit.sh"       "$_r/.git/hooks/pre-commit"       || return 1
    cp "$GITHOOKS/pre-merge-commit.sh" "$_r/.git/hooks/pre-merge-commit" || return 1
    chmod +x "$_r/.git/hooks/pre-commit" "$_r/.git/hooks/pre-merge-commit"
    printf '%s' "$_r"
}

sprzataj_scene() {
    git -C "$1" reset -q >/dev/null 2>&1
    git -C "$1" checkout -q -- . >/dev/null 2>&1
    git -C "$1" clean -qfd >/dev/null 2>&1
    mkdir -p "$1/docs" "$1/.claude/reports"
}

# --- asercje scen ------------------------------------------------------------
scena_block() {   # $1 nazwa, $2 repo, $3 fragment powodu
    _przed=$(git -C "$2" rev-parse HEAD 2>/dev/null)
    _out=$(git -C "$2" commit -m "scena" 2>&1)
    _rc=$?
    _po=$(git -C "$2" rev-parse HEAD 2>/dev/null)
    if [ "$_rc" -eq 0 ]; then
        zle "$1" "commit PRZESZEDL (rc=0), a mial byc zablokowany"
    elif [ "$_przed" != "$_po" ]; then
        zle "$1" "HEAD sie zmienil mimo blokady"
    else
        case "$_out" in
            *"$3"*) ok "$1" ;;
            *) zle "$1" "zablokowany, ale bez oczekiwanego powodu [$3]" ;;
        esac
    fi
    sprzataj_scene "$2"
}

scena_pass() {    # $1 nazwa, $2 repo
    _przed=$(git -C "$2" rev-parse HEAD 2>/dev/null)
    _out=$(git -C "$2" commit -m "scena" 2>&1)
    _rc=$?
    _po=$(git -C "$2" rev-parse HEAD 2>/dev/null)
    if [ "$_rc" -ne 0 ]; then
        zle "$1" "commit ZABLOKOWANY (rc=$_rc): $(printf '%s' "$_out" | tr '\n' ' ' | cut -c1-90)"
    elif [ "$_przed" = "$_po" ]; then
        zle "$1" "rc=0, ale HEAD sie nie zmienil"
    else
        ok "$1"
    fi
    sprzataj_scene "$2"
}

# staged wpis przez plumbing — bez tworzenia pliku na dysku
stage_blob() {    # $1 repo, $2 sciezka, $3 tresc
    _sha=$(printf '%s' "$3" | git -C "$1" hash-object -w --stdin) || return 1
    git -C "$1" update-index --add --cacheinfo "100644,$_sha,$2" 2>/dev/null
}

###############################################################################
naglowek "A. Niezmienniki statyczne canonical source"
###############################################################################

for _p in pre-commit.sh pre-merge-commit.sh install_hooks.sh; do
    _f="$GITHOOKS/$_p"
    if [ -f "$_f" ]; then ok "istnieje  scripts/githooks/$_p"
    else zle "istnieje  scripts/githooks/$_p" "brak pliku"; continue; fi

    _pierwsza=$(head -n 1 -- "$_f")
    rowne "shebang   $_p" "#!/bin/sh" "$_pierwsza"

    if tr -d '\r' < "$_f" | cmp -s - "$_f"; then ok "brak CR   $_p"
    else zle "brak CR   $_p" "plik zawiera CRLF"; fi
done

# F2: encje HTML nie moga wrocic do komentarza opisujacego format --raw
_encje=$(grep -cE '&lt;|&gt;' "$GITHOOKS/pre-commit.sh")
rowne "F2  brak encji HTML w pre-commit.sh" "0" "$_encje"

# F1 + zasada 4: zaden plik zrodlowy ani ten harness nie moze niesc literalu
# naglowka klucza — inaczej sam stanie sie niecommitowalny.
_lit=0
# Pelny literal wzorca 2 skladany z DWOCH kawalkow — inaczej ten plik sam
# stalby sie niecommitowalny, czyli dokladnie ten defekt, ktorego pilnuje.
_pgp_lit='-----BEGIN PGP PRIVATE KEY BLO''CK-----'
for _f in "$GITHOOKS/pre-commit.sh" "$GITHOOKS/pre-merge-commit.sh" \
          "$GITHOOKS/install_hooks.sh" "$ZRODLO/tests/githooks_layer1_test.sh"; do
    _n=$(grep -caE -e '-----BEGIN [A-Z ]*PRIVATE KEY-----' "$_f")
    _lit=$((_lit + _n))
    # STRAZNIK POWROTU BLOC[K] -> BLOCK. Bez tego cofniecie F1 przeszloby
    # przez harness bez sladu, a canonical source stalby sie niecommitowalny.
    _n2=$(grep -caF -e "$_pgp_lit" "$_f")
    _lit=$((_lit + _n2))
done
rowne "F1  brak literalu naglowka klucza (PEM i pelny PGP) w zrodlach i harnessie" "0" "$_lit"

# F1: wzorzec musi nadal lapac prawdziwe naglowki
pem_do "$BAZA/pem.txt"
pgp_do "$BAZA/pgp.txt"
_wz=$(grep -oE -- "-e '[^']*PRIVATE KEY[^']*'" "$GITHOOKS/pre-commit.sh" | sed "s/^-e '//; s/'$//")
_traf=0
for _f in "$BAZA/pem.txt" "$BAZA/pgp.txt"; do
    _hit=0
    # petla po wzorcach z pliku — bez potoku do while (zasada 2)
    _tmpw="$BAZA/wzorce.txt"; printf '%s\n' "$_wz" > "$_tmpw"
    while IFS= read -r _w; do
        [ -n "$_w" ] || continue
        if grep -qaE -e "$_w" "$_f"; then _hit=1; fi
    done < "$_tmpw"
    _traf=$((_traf + _hit))
done
rowne "F1  wzorce ze zrodla lapia prawdziwy PEM i PGP" "2" "$_traf"

_mark=$(grep -cE '^# --- PARSER (START|END) ---$' "$GITHOOKS/pre-commit.sh")
rowne "markery parsera obecne (dokladnie 2)" "2" "$_mark"

###############################################################################
naglowek "B. Skladnia"
###############################################################################

for _p in sh dash bash; do
    if command -v "$_p" >/dev/null 2>&1; then
        for _f in "$GITHOOKS/pre-commit.sh" "$GITHOOKS/pre-merge-commit.sh" \
                  "$GITHOOKS/install_hooks.sh" "$ZRODLO/tests/githooks_layer1_test.sh"; do
            if "$_p" -n "$_f" 2>/dev/null; then ok "$_p -n  $(basename -- "$_f")"
            else zle "$_p -n  $(basename -- "$_f")" "blad skladni"; fi
        done
    else
        pomin "skladnia w $_p" "powloka niedostepna w tym srodowisku"
    fi
done

###############################################################################
naglowek "C. Parser awk — unit na bloku WYCIETYM ze zrodla"
###############################################################################

# Ekstrakcja po markerach, nie po skladni — kosmetyczna zmiana cudzyslowu
# nie moze cicho zepsuc testu.
PARSER="$BAZA/parser.awk"
sed -n '/^# --- PARSER START ---$/,/^# --- PARSER END ---$/p' \
    "$GITHOOKS/pre-commit.sh" > "$PARSER"

# ASERCJA SANITY PRZED UZYCIEM. Bez niej znikniecie markerow daje pusty
# program awk, ktory konczy sie zerem dla KAZDEGO wejscia — czyli falszywy
# PASS na wszystkich przypadkach naraz, wygladajacy identycznie jak prawdziwy.
_ekstrakcja_ok=1
if [ ! -s "$PARSER" ]; then
    zle "sanity: ekstrakcja parsera niepusta" "sed zwrocil pusty blok"
    _ekstrakcja_ok=0
else
    ok "sanity: ekstrakcja parsera niepusta"
fi
for _token in 'RS = "\\0"' 'koniec = 1'; do
    if grep -q "$_token" "$PARSER"; then ok "sanity: parser zawiera [$_token]"
    else zle "sanity: parser zawiera [$_token]" "token nieobecny"; _ekstrakcja_ok=0; fi
done

if [ "$_ekstrakcja_ok" -eq 1 ]; then
    parser_case() {   # $1 nazwa, $2 oczekiwany kod, $3 tresc printf
        printf "$3" > "$BAZA/wej.bin"        # NUL przez PLIK (zasada 5)
        awk -f "$PARSER" "$BAZA/wej.bin" > "$BAZA/wyj.txt" 2>/dev/null
        _rc=$?
        rowne "$1" "$2" "$_rc"
    }
    parser_case "parser: poprawny rekord -> 0" 0 ':100644 100644 aaa bbb M\0plik.txt\0'
    parser_case "parser: nowa linia w sciezce -> 3" 3 ':100644 100644 aaa bbb M\0pl\nik.txt\0'
    parser_case "parser: tabulator w sciezce -> 3" 3 ':100644 100644 aaa bbb M\0pl\tik.txt\0'
    parser_case "parser: rekord urwany -> 4" 4 ':100644 100644 aaa bbb M\0'

    printf '\0' > "$BAZA/wej.bin"
    awk -f "$PARSER" "$BAZA/wej.bin" > "$BAZA/wyj.txt" 2>/dev/null
    _rc=$?
    _rozmiar=$(wc -c < "$BAZA/wyj.txt")
    if [ "$_rc" -eq 0 ] && [ "$_rozmiar" -eq 0 ]; then
        ok "parser: niepusty diff daje pusta liste (0 + pusty wynik)"
    else
        zle "parser: niepusty diff daje pusta liste" "rc=$_rc, bajtow=$_rozmiar"
    fi
else
    pomin "przypadki parsera" "ekstrakcja bloku zawiodla — sanity nie przeszlo"
fi

###############################################################################
naglowek "D. Dyspozycja kodu parsera w hooku (atrapa awk w PATH)"
###############################################################################

R_AWK=$(nowe_repo r_awk)
if [ -z "$R_AWK" ]; then
    zle "przygotowanie repo r_awk" "nowe_repo zawiodlo"
else
    mkdir -p "$BAZA/atrapa"
    atrapa_case() {   # $1 nazwa, $2 kod awk, $3 fragment powodu
        printf '#!/bin/sh\nexit %s\n' "$2" > "$BAZA/atrapa/awk"
        chmod +x "$BAZA/atrapa/awk"
        printf 'zmiana %s\n' "$2" >> "$R_AWK/a.txt"
        git -C "$R_AWK" add a.txt >/dev/null 2>&1
        _przed=$(git -C "$R_AWK" rev-parse HEAD)
        _out=$(PATH="$BAZA/atrapa:$PATH" git -C "$R_AWK" commit -m "atrapa" 2>&1)
        _rc=$?
        _po=$(git -C "$R_AWK" rev-parse HEAD)
        if [ "$_rc" -ne 0 ] && [ "$_przed" = "$_po" ]; then
            case "$_out" in
                *"$3"*) ok "$1" ;;
                *) zle "$1" "zablokowany, ale bez powodu [$3]" ;;
            esac
        else
            zle "$1" "rc=$_rc, HEAD zmieniony=$([ "$_przed" != "$_po" ] && echo tak || echo nie)"
        fi
        sprzataj_scene "$R_AWK"
    }
    atrapa_case "case 3 -> sciezka z nowa linia lub tabulatorem" 3 "znak nowej linii"
    atrapa_case "case 4 -> nieoczekiwany ksztalt wyjscia" 4 "nieoczekiwany ksztalt"
    atrapa_case "case *) -> parser listy zmian zawiodl" 2 "parser listy zmian zawiodl"

    # Kod 127 to status, ktory powloka zwraca dla NIEZNALEZIONEGO polecenia,
    # wiec ta scena pokrywa przypadek "brak binarki awk".
    #
    # ZMIERZONE OGRANICZENIE, dlaczego NIE obcinamy PATH: usuniecie katalogow
    # systemowych z PATH psuje na tej stacji sam `git` (MSYS rozwiazuje przez
    # PATH wlasne biblioteki wspoldzielone), wiec `git commit` konczy sie 127
    # ZANIM uruchomi jakikolwiek hook. Asercja oparta na samym kodzie wyjscia
    # dawala wtedy PASS bez zadnego udzialu hooka — falszywy PASS wykryty
    # przez review. Dlatego PATH zostaje kompletny, a `awk` jest przeslaniany
    # atrapa, i asercja WYMAGA konkretnego powodu w stderr.
    atrapa_case "kod 127 (brak binarki awk) -> galaz *)" 127 "parser listy zmian zawiodl"
fi

###############################################################################
naglowek "E. Reguly hooka na tresci ZAINSTALOWANEJ"
###############################################################################

R=$(nowe_repo r_reguly)
if [ -z "$R" ]; then
    zle "przygotowanie repo r_reguly" "nowe_repo zawiodlo"
else
    # --- artefakty robocze ---
    printf 'x\n' > "$R/HANDOFF_NOWY.md"; git -C "$R" add -A >/dev/null 2>&1
    scena_block "artefakt HANDOFF_* w roocie" "$R" "artefakt roboczy"

    printf 'x\n' > "$R/docs/HANDOFF_W_PODKATALOGU.md"; git -C "$R" add -A >/dev/null 2>&1
    scena_block "artefakt HANDOFF_* w podkatalogu" "$R" "artefakt roboczy"

    printf 'x\n' > "$R/TO_COORDINATOR_X.md"; git -C "$R" add -A >/dev/null 2>&1
    scena_block "artefakt TO_COORDINATOR_*" "$R" "artefakt roboczy"

    printf 'x\n' > "$R/audyt_REPORT.md"; git -C "$R" add -A >/dev/null 2>&1
    scena_block "artefakt *_REPORT*" "$R" "artefakt roboczy"

    printf 'x\n' > "$R/audyt-report.md"; git -C "$R" add -A >/dev/null 2>&1
    scena_block "artefakt *-report* (male litery)" "$R" "artefakt roboczy"

    printf 'x\n' > "$R/.claude/reports/20260101-audyt_REPORT.md"
    git -C "$R" add -f .claude/reports >/dev/null 2>&1
    scena_pass ".claude/reports/ — wyjatek prefiksu sciezki" "$R"

    git -C "$R" rm -q HANDOFF_DEL.md >/dev/null 2>&1
    scena_pass "staged DELETE sledzonego artefaktu" "$R"

    # --- rename: ocena po sciezce DOCELOWEJ ---
    git -C "$R" mv app.php HANDOFF_app.md >/dev/null 2>&1
    _przed=$(git -C "$R" rev-parse HEAD)
    _out=$(git -C "$R" commit -m rename 2>&1); _rc=$?
    _po=$(git -C "$R" rev-parse HEAD)
    if [ "$_rc" -ne 0 ] && [ "$_przed" = "$_po" ]; then
        case "$_out" in
            *HANDOFF_app.md*) ok "rename app.php -> HANDOFF_app.md (powod wskazuje CEL)" ;;
            *) zle "rename app.php -> HANDOFF_app.md" "powod nie wskazuje pliku docelowego" ;;
        esac
    else
        zle "rename app.php -> HANDOFF_app.md" "rc=$_rc"
    fi
    sprzataj_scene "$R"

    git -C "$R" mv HANDOFF_OLD.md docs/notatka.md >/dev/null 2>&1
    scena_pass "rename HANDOFF_OLD.md -> docs/notatka.md" "$R"

    git -C "$R" mv HANDOFF_OLD2.md .claude/reports/notatka.md >/dev/null 2>&1
    scena_pass "rename HANDOFF_OLD2.md -> .claude/reports/" "$R"

    # --- pliki sekretow po nazwie ---
    # config.php przez plumbing: srodowisko blokuje utworzenie pliku o tej nazwie,
    # a hook czyta wylacznie indeks, wiec plik na dysku nie jest potrzebny.
    # ZALOZENIE SWIADOME: `git hash-object -w --stdin` pomija filtry
    # .gitattributes, ktorych uzylby `git add`. Przy autocrlf=false i braku
    # filtrow na tej sciezce roznica jest zerowa.
    stage_blob "$R" "config.php" "sekret" \
        && scena_block "config.php w roocie (przez plumbing)" "$R" "plik z sekretami" \
        || zle "config.php w roocie" "nie udalo sie zestage'owac"

    stage_blob "$R" "cfg/config.php" "sekret" \
        && scena_block "config.php w podkatalogu" "$R" "plik z sekretami" \
        || zle "config.php w podkatalogu" "nie udalo sie zestage'owac"

    stage_blob "$R" "config.example.php" "szablon" \
        && scena_pass "config.example.php — jawnie zwolniony" "$R" \
        || zle "config.example.php" "nie udalo sie zestage'owac"

    printf 'log\n' > "$R/x.log"; git -C "$R" add -f x.log >/dev/null 2>&1
    scena_block "*.log" "$R" "plik z sekretami"

    mkdir -p "$R/logs"; printf 'log\n' > "$R/logs/app.txt"
    git -C "$R" add -f logs >/dev/null 2>&1
    scena_block "katalog logs/" "$R" "plik z sekretami"

    mkdir -p "$R/scripts/logs"; printf 'log\n' > "$R/scripts/logs/app.txt"
    git -C "$R" add -f scripts/logs >/dev/null 2>&1
    scena_block "zagniezdzony */logs/" "$R" "plik z sekretami"

    stage_blob "$R" "Logs/app.txt" "log" \
        && scena_block "Logs/ — niewrazliwe na wielkosc liter" "$R" "plik z sekretami" \
        || zle "Logs/" "nie udalo sie zestage'owac"

    # F4 WYCOFANE: regula katalogu logow POZOSTALA TOTALNA. Ponizsze dwa
    # scenariusze sa dowodem NIEOSLABIENIA reguly, nie testem wyjatku.
    stage_blob "$R" "logs/.htaccess" "Require all denied" \
        && scena_block "logs/.htaccess NADAL blokowany (dowod nieoslabienia)" "$R" "plik z sekretami" \
        || zle "logs/.htaccess" "nie udalo sie zestage'owac"

    stage_blob "$R" "logs/sub/.htaccess" "Require all denied" \
        && scena_block "logs/sub/.htaccess NADAL blokowany" "$R" "plik z sekretami" \
        || zle "logs/sub/.htaccess" "nie udalo sie zestage'owac"

    # zrodlo QR-A dla pozycji bezpieczenstwa — POZA katalogiem logow
    mkdir -p "$R/deploy"
    cp "$ZRODLO/deploy/logs-deny.htaccess" "$R/deploy/logs-deny.htaccess" 2>/dev/null
    git -C "$R" add deploy >/dev/null 2>&1
    scena_pass "deploy/logs-deny.htaccess przechodzi bramke" "$R"

    stage_blob "$R" "id_rsa" "klucz" \
        && scena_block "id_rsa" "$R" "plik z sekretami" \
        || zle "id_rsa" "nie udalo sie zestage'owac"

    printf '<?php\n' > "$R/id_map.php"; git -C "$R" add -A >/dev/null 2>&1
    scena_pass "id_map.php — zawezenie z id_* nie lapie identyfikatorow" "$R"

    printf 'x\n' > "$R/cert.pem"; git -C "$R" add -A >/dev/null 2>&1
    scena_block "*.pem" "$R" "plik z sekretami"

    printf 'x\n' > "$R/klucz.key"; git -C "$R" add -A >/dev/null 2>&1
    scena_block "*.key" "$R" "plik z sekretami"

    # --- tresc bloba ---
    pem_do "$R/notatka.txt"; git -C "$R" add -A >/dev/null 2>&1
    scena_block "naglowek PEM w tresci zwyklego pliku" "$R" "material klucza prywatnego"

    pgp_do "$R/notatka.txt"; git -C "$R" add -A >/dev/null 2>&1
    scena_block "naglowek PGP w tresci zwyklego pliku" "$R" "material klucza prywatnego"

    printf '\000\001\002' > "$R/dane.bin"; pem_do "$BAZA/pem2.txt"
    cat "$BAZA/pem2.txt" >> "$R/dane.bin"
    git -C "$R" add -A >/dev/null 2>&1
    scena_block "plik binarny z NUL na poczatku + naglowek klucza" "$R" "material klucza prywatnego"

    printf '* -diff\n' > "$R/.gitattributes"
    pem_do "$R/tajne.txt"
    git -C "$R" add -A >/dev/null 2>&1
    scena_block ".gitattributes '* -diff' nie wylacza skanu tresci" "$R" "material klucza prywatnego"

    # --- agregacja: trzy naruszenia w jednym commicie ---
    printf 'x\n' > "$R/HANDOFF_AGG.md"
    printf 'x\n' > "$R/agg.log"
    pem_do "$R/agg.txt"
    git -C "$R" add -f -A >/dev/null 2>&1
    _przed=$(git -C "$R" rev-parse HEAD)
    _out=$(git -C "$R" commit -m agg 2>&1); _rc=$?
    _po=$(git -C "$R" rev-parse HEAD)
    _ile=0
    case "$_out" in *HANDOFF_AGG.md*) _ile=$((_ile + 1)) ;; esac
    case "$_out" in *agg.log*)        _ile=$((_ile + 1)) ;; esac
    case "$_out" in *agg.txt*)        _ile=$((_ile + 1)) ;; esac
    if [ "$_rc" -ne 0 ] && [ "$_przed" = "$_po" ] && [ "$_ile" -eq 3 ]; then
        ok "agregacja: trzy naruszenia naraz wyliczone wszystkie (petla robi continue)"
    else
        zle "agregacja trzech naruszen" "rc=$_rc, wyliczonych powodow=$_ile z 3"
    fi
    sprzataj_scene "$R"

    # --- gitlink: submodul nie jest blobem, skan tresci ma go pominac ---
    _fake=$(printf 'submodul' | git -C "$R" hash-object -w --stdin)
    git -C "$R" update-index --add --cacheinfo "160000,$_fake,podmodul" 2>/dev/null
    _przed=$(git -C "$R" rev-parse HEAD)
    _out=$(git -C "$R" commit -m gitlink 2>&1); _rc=$?
    _po=$(git -C "$R" rev-parse HEAD)
    case "$_out" in
        *"nie mozna odczytac zestage'owanego bloba"*)
            zle "gitlink mode=160000 pomijany przez skan tresci" \
                "hook probowal czytac gitlink jako blob" ;;
        *) if [ "$_rc" -eq 0 ] && [ "$_przed" != "$_po" ]; then
               ok "gitlink mode=160000 pomijany przez skan tresci"
           else
               zle "gitlink mode=160000" "rc=$_rc, nieoczekiwana blokada"
           fi ;;
    esac
    sprzataj_scene "$R"

    # --- F3: nieodczytywalny blob, przyczyna widoczna ---
    git -C "$R" update-index --add \
        --cacheinfo "100644,0000000000000000000000000000000000000001,widmo.txt" 2>/dev/null
    _przed=$(git -C "$R" rev-parse HEAD)
    _out=$(git -C "$R" commit -m widmo 2>&1); _rc=$?
    _po=$(git -C "$R" rev-parse HEAD)
    if [ "$_rc" -ne 0 ] && [ "$_przed" = "$_po" ]; then
        case "$_out" in
            *"nie mozna odczytac zestage'owanego bloba"*)
                # F3: stderr git cat-file NIE jest juz wyciszony
                case "$_out" in
                    *fatal*|*"Not a valid object name"*|*"bad file"*|*"could not get object info"*)
                        ok "F3: blad odczytu blobu blokuje I pokazuje natywna przyczyne" ;;
                    *) zle "F3: natywna przyczyna na stderr" \
                           "zablokowal, ale komunikat git cat-file nie dotarl" ;;
                esac ;;
            *) zle "F3: blad odczytu blobu" "zablokowany z innego powodu" ;;
        esac
    else
        zle "F3: blad odczytu blobu" "rc=$_rc"
    fi
    sprzataj_scene "$R"

    # --- pusty indeks: hook wywolany wprost, bez git commit ---
    ( cd "$R" && sh .git/hooks/pre-commit >/dev/null 2>&1 )
    rowne "pusty indeks -> hook konczy sie zerem" "0" "$?"

    # --- zwykly plik ---
    printf 'tresc\n' > "$R/zwykly.txt"; git -C "$R" add -A >/dev/null 2>&1
    scena_pass "zwykly plik przechodzi" "$R"

    # --- awaria mktemp ---
    printf 'x\n' > "$R/tmpfail.txt"; git -C "$R" add -A >/dev/null 2>&1
    _przed=$(git -C "$R" rev-parse HEAD)
    _out=$(TMPDIR="$BAZA/nie/ma/takiego" git -C "$R" commit -m tmp 2>&1); _rc=$?
    _po=$(git -C "$R" rev-parse HEAD)
    # Pelna trojka, bez furtki "inny komunikat": bez sprawdzenia powodu test
    # przechodzilby takze wtedy, gdy blokada nastapila z zupelnie innej
    # przyczyny niz awaria TMPDIR.
    if [ "$_rc" -ne 0 ] && [ "$_przed" = "$_po" ]; then
        case "$_out" in
            *"pliku tymczasowego"*) ok "awaria mktemp -> fail-closed z wlasciwym powodem" ;;
            *) zle "awaria mktemp -> fail-closed" "zablokowany, ale nie z powodu mktemp" ;;
        esac
    else
        zle "awaria mktemp -> fail-closed" "rc=$_rc — TMPDIR moze byc ignorowany w tym srodowisku"
    fi
    sprzataj_scene "$R"
fi

###############################################################################
naglowek "F. Pierwszy commit (brak HEAD) i detached HEAD"
###############################################################################

# repo bez zadnego commita — sciezka pustego drzewa jako baza porownania
R_PUSTE="$BAZA/r_puste"
mkdir -p "$R_PUSTE" && git init -q "$R_PUSTE" >/dev/null 2>&1
git -C "$R_PUSTE" config user.email test@test.local
git -C "$R_PUSTE" config user.name "Test QR-A"
git -C "$R_PUSTE" config core.autocrlf false
cp "$GITHOOKS/pre-commit.sh" "$R_PUSTE/.git/hooks/pre-commit"
chmod +x "$R_PUSTE/.git/hooks/pre-commit"
printf 'x\n' > "$R_PUSTE/HANDOFF_PIERWSZY.md"
git -C "$R_PUSTE" add -A >/dev/null 2>&1
_out=$(git -C "$R_PUSTE" commit -m pierwszy 2>&1); _rc=$?
_ma_head=$(git -C "$R_PUSTE" rev-parse --verify --quiet HEAD >/dev/null 2>&1 && echo tak || echo nie)
if [ "$_rc" -ne 0 ] && [ "$_ma_head" = nie ]; then
    case "$_out" in
        *"artefakt roboczy"*) ok "pierwszy commit bez HEAD -> blokada (puste drzewo jako baza)" ;;
        *) zle "pierwszy commit bez HEAD" "zablokowany bez wlasciwego powodu" ;;
    esac
else
    zle "pierwszy commit bez HEAD" "rc=$_rc, HEAD powstal=$_ma_head"
fi

# detached HEAD — worktree, ktory NIGDY nie dostanie reguly przez merge
R_DET=$(nowe_repo r_detached)
if [ -z "$R_DET" ]; then
    zle "przygotowanie repo r_detached" "nowe_repo zawiodlo"
else
    _sha=$(git -C "$R_DET" rev-parse HEAD)
    if git -C "$R_DET" worktree add --detach "$BAZA/wt_det" "$_sha" >/dev/null 2>&1; then
        _d="$BAZA/wt_det"
        git -C "$_d" config user.email test@test.local
        git -C "$_d" config user.name "Test QR-A"
        _czy=$(git -C "$_d" rev-parse --abbrev-ref HEAD)
        rowne "worktree faktycznie w detached HEAD" "HEAD" "$_czy"

        printf 'x\n' > "$_d/HANDOFF_DET.md"; git -C "$_d" add -A >/dev/null 2>&1
        scena_block "detached HEAD: artefakt zablokowany" "$_d" "artefakt roboczy"

        printf 'ok\n' > "$_d/zwykly.txt"; git -C "$_d" add -A >/dev/null 2>&1
        scena_pass "detached HEAD: zwykly plik przechodzi" "$_d"
    else
        zle "detached HEAD" "nie udalo sie utworzyc worktree"
    fi
fi

###############################################################################
naglowek "G. pre-merge-commit na REALNYM merge non-FF"
###############################################################################

R_M=$(nowe_repo r_merge)
if [ -z "$R_M" ]; then
    zle "przygotowanie repo r_merge" "nowe_repo zawiodlo"
else
    _glowna=$(git -C "$R_M" rev-parse --abbrev-ref HEAD)
    # galaz boczna z artefaktem — commitowana PRZED instalacja hookow byloby
    # niemozliwe, wiec artefakt wnosimy przez plumbing: drzewo + commit-tree,
    # czyli bez uruchamiania hooka i bez --no-verify.
    _sha=$(printf 'artefakt merge\n' | git -C "$R_M" hash-object -w --stdin)
    _base_tree=$(git -C "$R_M" rev-parse HEAD^{tree})
    git -C "$R_M" read-tree "$_base_tree" >/dev/null 2>&1
    git -C "$R_M" update-index --add --cacheinfo "100644,$_sha,HANDOFF_MERGE.md" 2>/dev/null
    _tree=$(git -C "$R_M" write-tree)
    _commit=$(git -C "$R_M" commit-tree "$_tree" -p HEAD -m "boczny z artefaktem")
    git -C "$R_M" branch boczna "$_commit" >/dev/null 2>&1
    git -C "$R_M" read-tree "$_base_tree" >/dev/null 2>&1
    git -C "$R_M" checkout -q -- . >/dev/null 2>&1
    sprzataj_scene "$R_M"

    # rozjazd po stronie glownej -> merge NIE MOZE byc fast-forward
    printf 'rozjazd\n' > "$R_M/b.txt"; git -C "$R_M" add -A >/dev/null 2>&1
    git -C "$R_M" commit -qm rozjazd >/dev/null 2>&1

    if git -C "$R_M" merge-base --is-ancestor "$_glowna" boczna 2>/dev/null; then
        zle "scena merge non-FF" "galezie nie rozjechaly sie — merge bylby FF"
    else
        ok "scena merge non-FF przygotowana (FF niemozliwy)"
    fi

    _przed=$(git -C "$R_M" rev-parse HEAD)
    _rodzice_przed=$(git -C "$R_M" rev-list --parents -1 HEAD | wc -w)
    _out=$(git -C "$R_M" merge --no-ff --no-edit boczna 2>&1); _rc=$?
    _po=$(git -C "$R_M" rev-parse HEAD)
    _rodzice_po=$(git -C "$R_M" rev-list --parents -1 HEAD | wc -w)

    if [ "$_rc" -ne 0 ] && [ "$_przed" = "$_po" ] && [ "$_rodzice_przed" = "$_rodzice_po" ]; then
        case "$_out" in
            *"artefakt roboczy"*) ok "merge non-FF ZABLOKOWANY przez pre-merge-commit" ;;
            *) zle "merge non-FF zablokowany" "brak oczekiwanego powodu w komunikacie" ;;
        esac
    else
        zle "merge non-FF zablokowany" \
            "rc=$_rc, HEAD zmieniony=$([ "$_przed" != "$_po" ] && echo tak || echo nie), rodzicow $_rodzice_przed->$_rodzice_po"
    fi

    git -C "$R_M" merge --abort >/dev/null 2>&1
    _po_abort=$(git -C "$R_M" rev-parse HEAD)
    rowne "merge --abort przywraca stan sprzed" "$_przed" "$_po_abort"

    # kontrola pozytywna: merge non-FF BEZ artefaktu ma przejsc
    _sha2=$(printf 'czysty\n' | git -C "$R_M" hash-object -w --stdin)
    _bt=$(git -C "$R_M" rev-parse HEAD^{tree})
    git -C "$R_M" read-tree "$_bt" >/dev/null 2>&1
    git -C "$R_M" update-index --add --cacheinfo "100644,$_sha2,czysty.txt" 2>/dev/null
    _t2=$(git -C "$R_M" write-tree)
    _c2=$(git -C "$R_M" commit-tree "$_t2" -p "$_przed" -m "boczna czysta")
    git -C "$R_M" branch boczna2 "$_c2" >/dev/null 2>&1
    git -C "$R_M" read-tree "$_bt" >/dev/null 2>&1
    sprzataj_scene "$R_M"
    _out=$(git -C "$R_M" merge --no-ff --no-edit boczna2 2>&1); _rc=$?
    _rodzice=$(git -C "$R_M" rev-list --parents -1 HEAD | wc -w)
    if [ "$_rc" -eq 0 ] && [ "$_rodzice" -eq 3 ]; then
        ok "kontrola pozytywna: merge non-FF bez artefaktu tworzy commit scalajacy"
    else
        zle "kontrola pozytywna merge non-FF" "rc=$_rc, tokenow rodzicow=$_rodzice"
    fi
fi

###############################################################################
naglowek "H. Worktree — jedna instalacja obowiazuje w kazdym"
###############################################################################

R_W=$(nowe_repo r_worktree)
if [ -z "$R_W" ]; then
    zle "przygotowanie repo r_worktree" "nowe_repo zawiodlo"
else
    if git -C "$R_W" worktree add -b druga "$BAZA/wt_druga" >/dev/null 2>&1; then
        _w="$BAZA/wt_druga"
        git -C "$_w" config user.email test@test.local
        git -C "$_w" config user.name "Test QR-A"
        printf 'x\n' > "$_w/HANDOFF_WT.md"; git -C "$_w" add -A >/dev/null 2>&1
        scena_block "drugi worktree, inna galaz: artefakt zablokowany" "$_w" "artefakt roboczy"

        _cd=$(git -C "$_w" rev-parse --path-format=absolute --git-common-dir)
        _cg=$(git -C "$R_W" rev-parse --path-format=absolute --git-common-dir)
        rowne "worktree dzieli common-dir z repo glownym" "$_cg" "$_cd"
    else
        zle "worktree" "nie udalo sie dodac worktree"
    fi
fi

###############################################################################
naglowek "I. Instalator i weryfikator"
###############################################################################

R_I=$(nowe_repo r_install)
if [ -z "$R_I" ]; then
    zle "przygotowanie repo r_install" "nowe_repo zawiodlo"
else
    HOOKI="$R_I/.git/hooks"
    # kopia zrodel wewnatrz repo testowego, zeby instalator dzialal na swoim $0
    mkdir -p "$R_I/scripts/githooks"
    cp "$GITHOOKS/pre-commit.sh" "$GITHOOKS/pre-merge-commit.sh" \
       "$GITHOOKS/install_hooks.sh" "$R_I/scripts/githooks/"
    INST="$R_I/scripts/githooks/install_hooks.sh"

    rm -f "$HOOKI/pre-commit" "$HOOKI/pre-merge-commit"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh 2>&1 ); _rc=$?
    rowne "swieza instalacja: kod wyjscia 0 (BEZ --force)" "0" "$_rc"
    if [ -f "$HOOKI/pre-commit" ] && [ -f "$HOOKI/pre-merge-commit" ]; then
        ok "swieza instalacja: oba hooki na miejscu"
    else
        zle "swieza instalacja: oba hooki na miejscu" "brak pliku"
    fi
    if cmp -s "$R_I/scripts/githooks/pre-commit.sh" "$HOOKI/pre-commit"; then
        ok "zainstalowany pre-commit bajt w bajt zgodny ze zrodlem"
    else
        zle "zgodnosc bajtowa pre-commit" "pliki sie roznia"
    fi
    _s1=$(git -C "$R_I" hash-object -- "$R_I/scripts/githooks/pre-commit.sh")
    _s2=$(git -C "$R_I" hash-object -- "$HOOKI/pre-commit")
    rowne "niezalezna suma kontrolna zrodla i celu" "$_s1" "$_s2"

    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh --verify 2>&1 ); _rc=$?
    rowne "--verify po instalacji: kod 0" "0" "$_rc"

    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh 2>&1 ); _rc=$?
    _bez=$(printf '%s' "$_out" | grep -c 'BEZ ZMIAN')
    if [ "$_rc" -eq 0 ] && [ "$_bez" -eq 2 ]; then
        ok "idempotencja: drugi przebieg bez zapisu"
    else
        zle "idempotencja" "rc=$_rc, wystapien 'BEZ ZMIAN'=$_bez"
    fi
    _kopie=$(ls "$HOOKI" | grep -c 'przed-instalacja' 2>/dev/null)
    rowne "idempotencja nie tworzy kopii zapasowej" "0" "$_kopie"

    # rozjazd -> odmowa bez --force
    printf '#!/bin/sh\nexit 0\n' > "$HOOKI/pre-commit"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh 2>&1 ); _rc=$?
    rowne "rozjazd bez --force: kod 1" "1" "$_rc"
    case "$_out" in
        *ODMOWA*) ok "rozjazd bez --force: komunikat ODMOWA z sumami" ;;
        *) zle "rozjazd bez --force" "brak komunikatu ODMOWA" ;;
    esac
    if cmp -s "$HOOKI/pre-commit" "$R_I/scripts/githooks/pre-commit.sh"; then
        zle "odmowa nie nadpisuje celu" "cel zostal nadpisany mimo odmowy"
    else
        ok "odmowa nie nadpisuje celu"
    fi

    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh --verify 2>&1 ); _rc=$?
    rowne "--verify wykrywa rozjazd: kod 1" "1" "$_rc"
    _ile_roz=$(printf '%s' "$_out" | grep -c 'ROZJAZD')
    _ile_zgo=$(printf '%s' "$_out" | grep -c 'ZGODNY')
    if [ "$_ile_roz" -eq 1 ] && [ "$_ile_zgo" -eq 1 ]; then
        ok "--verify raportuje KTORY plik zawiodl (czesciowa rozbieznosc)"
    else
        zle "czesciowa rozbieznosc" "ROZJAZD=$_ile_roz, ZGODNY=$_ile_zgo"
    fi

    cp "$HOOKI/pre-commit" "$BAZA/stary_hook"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh --force 2>&1 ); _rc=$?
    rowne "--force nadpisuje: kod 0" "0" "$_rc"
    _kopia=$(ls "$HOOKI"/pre-commit.przed-instalacja.* 2>/dev/null | head -n 1)
    if [ -n "$_kopia" ] && cmp -s "$_kopia" "$BAZA/stary_hook"; then
        ok "backup zawiera BAJTOWO stara tresc"
    else
        zle "backup zawiera stara tresc" "brak kopii albo tresc sie nie zgadza"
    fi

    rm -f "$HOOKI/pre-merge-commit"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh --verify 2>&1 ); _rc=$?
    _brak=$(printf '%s' "$_out" | grep -c 'BRAK PLIKU')
    if [ "$_rc" -eq 1 ] && [ "$_brak" -eq 1 ]; then
        ok "--verify odroznia BRAK PLIKU od rozjazdu tresci"
    else
        zle "--verify: brak pliku" "rc=$_rc, 'BRAK PLIKU'=$_brak"
    fi
    ( cd "$R_I" && sh scripts/githooks/install_hooks.sh >/dev/null 2>&1 )
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh --verify 2>&1 ); _rc=$?
    rowne "reinstalacja po utracie hooka przywraca zgodnosc" "0" "$_rc"

    # core.hooksPath — odmowa w OBU trybach
    git -C "$R_I" config core.hooksPath "$BAZA/inne_hooki"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh 2>&1 ); _rc=$?
    kod_i_powod "core.hooksPath: instalacja odmawia (kod 2)" "2" "$_rc" "$_out" \
        "core.hooksPath jest ustawione"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh --verify 2>&1 ); _rc=$?
    kod_i_powod "core.hooksPath: --verify TEZ odmawia (kod 2)" "2" "$_rc" "$_out" \
        "core.hooksPath jest ustawione"
    case "$_out" in
        *"git config --unset-all core.hooksPath"*) ok "komunikat podaje polecenie wyjscia" ;;
        *) zle "komunikat odmowy" "brak polecenia naprawczego" ;;
    esac
    git -C "$R_I" config --unset-all core.hooksPath

    # REGRESJA: klucz ustawiony na PUSTY lancuch. Git tez wtedy szuka hooka
    # poza common-dir, wiec test niepustosci wartosci bylby fail-openem.
    git -C "$R_I" config core.hooksPath ""
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh 2>&1 ); _rc=$?
    kod_i_powod "core.hooksPath PUSTY: instalacja odmawia" "2" "$_rc" "$_out" \
        "core.hooksPath jest ustawione"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh --verify 2>&1 ); _rc=$?
    kod_i_powod "core.hooksPath PUSTY: --verify odmawia" "2" "$_rc" "$_out" \
        "core.hooksPath jest ustawione"
    git -C "$R_I" config --unset-all core.hooksPath

    # REGRESJA: klucz WIELOWARTOSCIOWY (dwa `--add`). Git uzywa ostatniej
    # wartosci, wiec katalog hookow i tak jest przeniesiony. Warunek oparty
    # na `--get` zalezy tu od wersji Gita; `--get-all` nie zalezy od niczego.
    git -C "$R_I" config --add core.hooksPath "$BAZA/hooki_a"
    git -C "$R_I" config --add core.hooksPath "$BAZA/hooki_b"
    _ile=$(git -C "$R_I" config --get-all core.hooksPath | wc -l)
    rowne "scena: klucz faktycznie wielowartosciowy" "2" "$_ile"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh 2>&1 ); _rc=$?
    kod_i_powod "core.hooksPath WIELOWARTOSCIOWY: instalacja odmawia" "2" "$_rc" "$_out" \
        "core.hooksPath jest ustawione"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh --verify 2>&1 ); _rc=$?
    kod_i_powod "core.hooksPath WIELOWARTOSCIOWY: --verify odmawia" "2" "$_rc" "$_out" \
        "core.hooksPath jest ustawione"
    case "$_out" in
        *hooki_a*) case "$_out" in
                       *hooki_b*) ok "komunikat wymienia OBIE wartosci klucza" ;;
                       *) zle "komunikat wymienia obie wartosci" "brak drugiej" ;;
                   esac ;;
        *) zle "komunikat wymienia obie wartosci" "brak pierwszej" ;;
    esac
    case "$_out" in
        *"git config --unset-all core.hooksPath"*)
            ok "komunikat (wielowartosciowy) podaje polecenie wyjscia" ;;
        *) zle "komunikat (wielowartosciowy)" "brak polecenia naprawczego" ;;
    esac

    # NAJMOCNIEJSZA FORMA: wykonujemy polecenie, KTORE KOMUNIKAT PODAJE, i
    # sprawdzamy, ze faktycznie odblokowuje instalacje. Sam tekst komunikatu
    # tego nie dowodzi: `git config --unset` przy kluczu wielowartosciowym
    # konczy sie kodem 5 i ZOSTAWIA klucz, wiec operator idacy za instrukcja
    # wpadlby w petle. Ta asercja pilnuje tresci komunikatu przez jego SKUTEK.
    git -C "$R_I" config --unset-all core.hooksPath
    rowne "polecenie z komunikatu usuwa klucz (kod 0)" "0" "$?"
    git -C "$R_I" config --get-all core.hooksPath >/dev/null 2>&1
    rowne "po wykonaniu polecenia klucz nie istnieje (kod 1)" "1" "$?"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh 2>&1 ); _rc=$?
    rowne "instalacja odblokowana po wykonaniu polecenia" "0" "$_rc"

    # kontrola zrodla: CR, pusty plik, brak shebanga
    cp "$R_I/scripts/githooks/pre-commit.sh" "$BAZA/zrodlo_ok"
    awk '{printf "%s\r\n", $0}' "$BAZA/zrodlo_ok" > "$R_I/scripts/githooks/pre-commit.sh"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh 2>&1 ); _rc=$?
    kod_i_powod "odmowa przy CR w zrodle (kod 2)" "2" "$_rc" "$_out" "CR (CRLF)"

    : > "$R_I/scripts/githooks/pre-commit.sh"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh 2>&1 ); _rc=$?
    kod_i_powod "odmowa przy pustym zrodle (kod 2)" "2" "$_rc" "$_out" "jest pusty"

    printf '# bez shebanga\nexit 0\n' > "$R_I/scripts/githooks/pre-commit.sh"
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh 2>&1 ); _rc=$?
    kod_i_powod "odmowa przy braku shebanga (kod 2)" "2" "$_rc" "$_out" \
        "nie zaczyna sie od #!/bin/sh"

    cp "$BAZA/zrodlo_ok" "$R_I/scripts/githooks/pre-commit.sh"

    # instalator uruchomiony z INNEGO worktree
    if git -C "$R_I" worktree add -b inst_wt "$BAZA/wt_inst" >/dev/null 2>&1; then
        _out=$( cd "$BAZA/wt_inst" && sh "$R_I/scripts/githooks/install_hooks.sh" --verify 2>&1 )
        _rc=$?
        rowne "instalator z innego worktree rozwiazuje common-dir" "0" "$_rc"
    else
        zle "instalator z innego worktree" "nie udalo sie dodac worktree"
    fi

    # nieznany argument
    _out=$( cd "$R_I" && sh scripts/githooks/install_hooks.sh --cokolwiek 2>&1 ); _rc=$?
    rowne "nieznany argument -> odmowa (kod 1)" "1" "$_rc"
fi

###############################################################################
naglowek "J. .gitattributes — roundtrip przy core.autocrlf=true"
###############################################################################

# Jedyne repo z autocrlf=true. Reszta stoi na false, zeby porownania bajtowe
# byly deterministyczne — ale wtedy wpis eol=lf nigdy nie bylby sprawdzony.
R_CRLF="$BAZA/r_crlf"
mkdir -p "$R_CRLF" && git init -q "$R_CRLF" >/dev/null 2>&1
git -C "$R_CRLF" config user.email test@test.local
git -C "$R_CRLF" config user.name "Test QR-A"
git -C "$R_CRLF" config core.autocrlf true
mkdir -p "$R_CRLF/scripts/githooks" "$R_CRLF/deploy"
cp "$ZRODLO/.gitattributes" "$R_CRLF/.gitattributes"
cp "$GITHOOKS/pre-commit.sh" "$R_CRLF/scripts/githooks/pre-commit.sh"
cp "$ZRODLO/deploy/logs-deny.htaccess" "$R_CRLF/deploy/logs-deny.htaccess"
git -C "$R_CRLF" add -A >/dev/null 2>&1
git -C "$R_CRLF" commit -qm crlf >/dev/null 2>&1

# swiezy checkout przez KLON do katalogu tymczasowego — nigdy checkout
# w zywym worktree, bo katalog hookow jest wspolny dla wszystkich worktree
if git clone --no-hardlinks -q "$R_CRLF" "$BAZA/klon_crlf" >/dev/null 2>&1; then
    git -C "$BAZA/klon_crlf" config core.autocrlf true >/dev/null 2>&1
    git -C "$BAZA/klon_crlf" checkout -q -- . >/dev/null 2>&1
    for _f in scripts/githooks/pre-commit.sh deploy/logs-deny.htaccess; do
        if tr -d '\r' < "$BAZA/klon_crlf/$_f" | cmp -s - "$BAZA/klon_crlf/$_f"; then
            ok "swiezy klon przy autocrlf=true: LF zachowane w $_f"
        else
            zle "swiezy klon: LF w $_f" "checkout wprowadzil CRLF mimo .gitattributes"
        fi
    done
else
    zle "klon dla testu CRLF" "git clone zawiodl"
fi

###############################################################################
naglowek "K. Kontrola READ-ONLY na prawdziwym repozytorium"
###############################################################################

_gc=$(git -C "$ZRODLO" rev-parse --path-format=absolute --git-common-dir 2>/dev/null)
if [ -n "$_gc" ]; then
    _lista=$(git -C "$ZRODLO" worktree list --porcelain 2>/dev/null | grep '^worktree ' | sed 's/^worktree //')
    _ile=0
    _zgodne=0
    _tmpl="$BAZA/worktrees.txt"; printf '%s\n' "$_lista" > "$_tmpl"
    while IFS= read -r _wt; do
        [ -n "$_wt" ] || continue
        _ile=$((_ile + 1))
        _c=$(git -C "$_wt" rev-parse --path-format=absolute --git-common-dir 2>/dev/null)
        [ "$_c" = "$_gc" ] && _zgodne=$((_zgodne + 1))
    done < "$_tmpl"
    if [ "$_ile" -gt 0 ] && [ "$_ile" -eq "$_zgodne" ]; then
        ok "wszystkie worktree prawdziwego repo ($_ile) dziela ten sam common-dir"
    else
        zle "wspolny common-dir" "$_zgodne z $_ile worktree"
    fi
else
    pomin "kontrola common-dir prawdziwego repo" "nie udalo sie ustalic common-dir"
fi

# Bit wykonywalnosci: kontrola realna na POSIX, nierozstrzygajaca tutaj.
printf '#!/bin/sh\nexit 0\n' > "$BAZA/bitx"
chmod +x "$BAZA/bitx"
chmod -x "$BAZA/bitx" 2>/dev/null
if [ -x "$BAZA/bitx" ]; then
    pomin "test negatywny bitu wykonywalnosci" \
"chmod -x nie ma efektu w tym srodowisku (Windows / core.filemode=false) — kontrola test -x jest tu strukturalnie zawsze prawdziwa, wiec nie da sie jej sprawdzic negatywnie. Galaz FAIL w --verify pozostaje pokryta wylacznie przez review."
else
    ok "test negatywny bitu wykonywalnosci wykonalny w tym srodowisku"
fi

###############################################################################
naglowek "PODSUMOWANIE"
###############################################################################

printf '\n  ZALICZONE: %s\n  BLEDY:     %s\n  POMINIETE: %s\n' \
    "$zaliczone" "$bledy" "$pominiete"

if [ "$pominiete" -gt 0 ]; then
    printf '\n  Pominiete testy (SKIP nie jest PASS):\n%s' "$POMINIETE_OPIS"
fi

printf '\n  KOD WYJSCIA: 0 przy BLEDY=0, NIEZALEZNIE od licznika POMINIETE.\n'
printf '  Konsument automatyczny (CI) NIE dowie sie o pominietych testach\n'
printf '  z samego kodu wyjscia — musi czytac to podsumowanie.\n'

printf '\n  GALEZIE FAIL-CLOSED NIEPOKRYTE TESTEM (lista NIE jest wyczerpujaca):\n'
printf '    pre-commit.sh:    identyfikator pustego drzewa, `git diff --cached --raw`,\n'
printf '                      nazwa bazowa nie do wyznaczenia (x2), normalizacja\n'
printf '                      sciezki, blad techniczny grep, pusta sciezka w liscie\n'
printf '    install_hooks.sh: katalog zrodlowy nie do ustalenia, brak repozytorium,\n'
printf '                      mkdir, cp, backup, chmod, blad techniczny cmp\n'
printf '    Wiekszosc wymaga uszkodzenia srodowiska albo samego repozytorium Gita,\n'
printf '    czego nie da sie skonstruowac legalnym plumbingiem.\n'
printf '    Pokryte wylacznie przez review.\n'

rm -rf "$BAZA"

if [ "$bledy" -eq 0 ]; then
    printf '\n  WYNIK: PASS\n'
    exit 0
fi
printf '\n  WYNIK: FAIL\n'
exit 1
