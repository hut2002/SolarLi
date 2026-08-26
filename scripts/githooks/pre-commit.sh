#!/bin/sh
#
# Solarli — ENFORCEMENT LAYER 1: bramka artefaktow roboczych i sekretow.
#
# MIEJSCE: $GIT_COMMON_DIR/hooks/  (katalog .git glownego repozytorium).
# Instalowany rowniez jako pre-merge-commit — `git merge` z automatycznym
# commitem NIE uruchamia pre-commit, a to wlasnie merge przenosi artefakty
# miedzy galeziami.
#
# Wszystkie worktree wspoldziela ten katalog, wiec JEDNA instalacja obowiazuje
# w kazdym z nich — takze w worktree w detached HEAD, ktore nigdy nie dostanie
# niczego przez merge.
#
# CELOWO NIE uzywamy core.hooksPath wskazujacego katalog w drzewie roboczym:
# taki katalog jest ZAWARTOSCIA GALEZI i powtorzylby los commita e643023
# (plik istnieje na jednej galezi, nie istnieje na drugiej).
#
# ================= CANONICAL SOURCE (QR-A) ================================
# TEN PLIK jest zrodlem kanonicznym. Kopia wykonawcza zyje w katalogu hookow
# i NIE jest wersjonowana — to dwie rozne rzeczy i nie wolno ich mylic.
#
#   instalacja:   sh scripts/githooks/install_hooks.sh
#   weryfikacja:  sh scripts/githooks/install_hooks.sh --verify
#
# Samo istnienie tego pliku w repo NIE CHRONI NICZEGO. Swiezy klon startuje
# bez hooka do czasu recznego uruchomienia instalatora.
#
# Test: tests/githooks_layer1_test.sh — wycina stad blok parsera po markerach
# PARSER START / PARSER END, wiec markerow nie wolno usuwac ani przenosic.
# ==========================================================================
#
# ZAKRES: wylacznie zawartosc INDEKSU (staged), nigdy calego drzewa roboczego.
# Szesc istniejacych, sledzonych plikow HANDOFF_* / TO_COORDINATOR_* w roocie
# NIE blokuje kazdego commita — blokuja dopiero, gdy ktos zestage'uje ich tresc.
#
# USUWANIE JEST DOZWOLONE: filtr ACMRT nie obejmuje D, wiec staged delete
# starego artefaktu przechodzi. Bez tego cleanup rootow bylby niewykonalny.
#
# IDENTYFIKACJA BLOBA PO SHA, NIE PO SCIEZCE. Nazwa pliku pochodzi od autora
# commita. Skladnia ":sciezka" pozwolilaby nazwie 0:x.txt wskazac stage 0
# INNEGO pliku, a pathspec zachowuje magie glob mimo "--". Dlatego SHA bierzemy
# wprost z `git diff --cached --raw` i czytamy blob po SHA.
#
# ================= CO TA WARSTWA WYKRYWA, A CZEGO NIE =====================
# WYKRYWA:  artefakty robocze po nazwie bazowej (w calym drzewie),
#           pliki sekretow po nazwie bazowej i po prefiksie sciezki,
#           material klucza prywatnego w tresci (naglowki PEM/PGP/OpenSSH).
#           Skan tresci NIE MA limitu rozmiaru i obejmuje pliki binarne.
#
# NIE WYKRYWA:  hasel, client_secret, access_token / refresh_token, naglowkow
#           Authorization, ciasteczek sesji, stringow polaczeniowych, kluczy API
#           ani danych osobowych w zwyklym tekscie. To jest granica Layer 1.
#           W TRESCI nie wykrywa tez kluczy w formatach PuTTY
#           (PuTTY-User-Key-File-) ani RFC4716 (---- BEGIN SSH2 ...) — te
#           lapie wylacznie regula nazwy, np. *.ppk.
#
# NIE CHRONI:  deployu (reczny upload — hook nie dziala), historii Gita,
#           plikow juz scommitowanych, plikow niesledzonych na dysku,
#           `git commit --no-verify`, `git rebase`/`cherry-pick`/`revert`/`am`/`stash`,
#           ani wlasnej obecnosci (plik niewersjonowany, usuwalny bez sladu;
#           swiezy klon startuje BEZ tej kontroli).
#
#           UWAGA — MERGE FAST-FORWARD NIE JEST POKRYTY. FF nie tworzy commita,
#           wiec nie uruchamia ani pre-commit, ani pre-merge-commit. Instalacja
#           pre-merge-commit pokrywa wylacznie merge z faktycznym commitem scalajacym.
#           Przy galeziach feat/* scalanych do nieruszonej galezi FF bywa domyslny.
#
# FAIL-CLOSED: kazdy blad narzedzia, nieoczekiwany ksztalt danych i nieudany
# odczyt bloba koncza sie BLOKADA, nie przepuszczeniem.
# ==========================================================================

set -u

BLAD=0
POWODY=""
TMP_RAW=""
TMP_PARY=""
TMP_BLOB=""

sprzataj() {
    [ -n "$TMP_RAW" ]  && rm -f "$TMP_RAW"
    [ -n "$TMP_PARY" ] && rm -f "$TMP_PARY"
    [ -n "$TMP_BLOB" ] && rm -f "$TMP_BLOB"
    return 0
}
trap sprzataj EXIT
trap 'sprzataj; exit 130' INT
trap 'sprzataj; exit 143' TERM HUP

zglos() {
    BLAD=1
    POWODY="${POWODY}  $1
"
}

awaria() {
    printf '\n[pre-commit] BLOKADA — kontrola nie mogla sie wykonac.\n' >&2
    printf '  powod: %s\n' "$1" >&2
    printf '  Kontrola jest fail-closed: brak wyniku traktujemy jak wynik negatywny.\n' >&2
    exit 1
}

# --- baza porownania -------------------------------------------------------
if git rev-parse --verify --quiet HEAD >/dev/null 2>&1; then
    BAZA=HEAD
else
    BAZA=$(git hash-object -t tree /dev/null) \
        || awaria "nie mozna wyznaczyc identyfikatora pustego drzewa"
fi

TMP_RAW=$(mktemp 2>/dev/null)  || awaria "nie mozna utworzyc pliku tymczasowego"
TMP_PARY=$(mktemp 2>/dev/null) || awaria "nie mozna utworzyc pliku tymczasowego"
TMP_BLOB=$(mktemp 2>/dev/null) || awaria "nie mozna utworzyc pliku tymczasowego"

# --- lista zmian z indeksu, razem z SHA doceloweg bloba --------------------
# Format --raw -z:  ":<srcmode> <dstmode> <srcsha> <dstsha> <status>\0<sciezka>\0"
# Dla R/C sa DWIE sciezki (zrodlo, cel) — bierzemy cel.
# ACMRT: dodane, skopiowane, zmodyfikowane, przemianowane, zmiana typu.
# D (usuniete) swiadomie POMINIETE.
# --no-abbrev: porcelain skraca SHA do unikalnego prefiksu, a skrot jest
# rozwiazywany przez przestrzen nazw obiektow (ref przed prefiksem SHA).
# Pelne 40 znakow usuwa cala te klase pytan.
git diff --cached --raw --no-abbrev -z --diff-filter=ACMRT "$BAZA" > "$TMP_RAW" \
    || awaria "git diff --cached --raw zawiodl"

if [ ! -s "$TMP_RAW" ]; then
    exit 0
fi

# Parser rekordow. Kod 3 = sciezka ze znakiem nowej linii albo tabulatora
# (odmawiamy interpretacji, bo separatorem par jest TAB), 4 = rekord urwany.
# Flaga `koniec` jest konieczna: bez niej blok END nadpisalby kod 3 kodem 4.
awk '
# --- PARSER START ---
# Blok miedzy markerami jest wycinany przez tests/githooks_layer1_test.sh
# i uruchamiany w izolacji na spreparowanych wejsciach. Markery sa czescia
# kontraktu testu — nie usuwac, nie przenosic, nie zmieniac ich brzmienia.
BEGIN { RS = "\0"; state = 0; need = 0; got = 0; koniec = 0 }
{
    if (state == 0) {
        if ($0 == "") next
        dstmode = $2; dstsha = $4; st = $5
        need = (st ~ /^[RC]/) ? 2 : 1
        got = 0; state = 1
        next
    }
    if ($0 == "")            { koniec = 1; exit 4 }
    if (index($0, "\n") > 0) { koniec = 1; exit 3 }
    if (index($0, "\t") > 0) { koniec = 1; exit 3 }
    got++
    if (got == need) { print dstmode "\t" dstsha "\t" $0; state = 0 }
}
END { if (koniec == 0 && state == 1) exit 4 }
# --- PARSER END ---
' "$TMP_RAW" > "$TMP_PARY"

case $? in
    0) ;;
    3) awaria "sciezka w indeksie zawiera znak nowej linii lub tabulatora; odmawiam interpretacji" ;;
    4) awaria "nieoczekiwany ksztalt wyjscia git diff --raw" ;;
    *) awaria "parser listy zmian zawiodl" ;;
esac

if [ ! -s "$TMP_PARY" ]; then
    awaria "niepusty diff dal pusta liste plikow"
fi

# --- reguly ----------------------------------------------------------------

# 1. Artefakty robocze — dopasowanie nazwy bazowej w CALYM drzewie.
#    Sam root nie wystarczy: docs/HANDOFF_X.md niesie te sama tresc.
#    WYJATEK MA PIERWSZENSTWO: .claude/reports/ jest wg CLAUDE.md 1b JEDYNYM
#    dozwolonym miejscem na raporty. Wyjatek jest testem PREFIKSU SCIEZKI,
#    nie nazwy — inaczej regula 1b stalaby sie niewykonalna.
czy_artefakt() {
    _p=$1
    case "$_p" in
        .claude/reports/*) return 1 ;;
    esac
    _n=$(basename -- "$_p" | tr '[:lower:]' '[:upper:]')
    # Bez tej kontroli brak basename/tr w PATH wylaczylby regule po cichu.
    [ -n "$_n" ] || awaria "nie mozna wyznaczyc nazwy bazowej dla: $_p"
    case "$_n" in
        HANDOFF_*|HANDOFF-*)                return 0 ;;
        TO_COORDINATOR_*|TO-COORDINATOR-*)  return 0 ;;
        *_REPORT*|*-REPORT*)                return 0 ;;
    esac
    return 1
}

# 2. Pliki niosace sekrety — nazwa bazowa w calym drzewie oraz prefiks sciezki.
#    Powtarzamy wrazliwe wzorce z .gitignore, bo .gitignore upada przy `add -f`.
#    config.example.php ma inna nazwe bazowa, wiec nie koliduje z config.php.
czy_sekret_po_nazwie() {
    _p=$1

    # Sciezka na male litery: repozytorium ma core.ignorecase = true, wiec
    # regula wrazliwa na wielkosc liter dalaby sie ominac przez "Logs/".
    _pl=$(printf '%s' "$_p" | tr '[:upper:]' '[:lower:]')
    [ -n "$_pl" ] || awaria "nie mozna znormalizowac sciezki: $_p"

    # `*/logs/*` obok `logs/*`: scripts/auth/* i scripts/healthcheck/* zapisuja
    # do `__DIR__ . '/../logs/'`, co przy ich polozeniu daje `scripts/logs/`.
    # Tam trafia artefakt z tokenami wskazany w docs/06.
    case "$_pl" in
        logs/*|*/logs/*) return 0 ;;
    esac

    _b=$(basename -- "$_pl")
    [ -n "$_b" ] || awaria "nie mozna wyznaczyc nazwy bazowej dla: $_p"
    case "$_b" in
        config.example.php|config.example.env|.env.example)  return 1 ;;
        config.php|config.env)                               return 0 ;;
        .env|.env.*|*.env)                                   return 0 ;;
        # Zawezone z `id_*`: to projekt integracyjny pelen identyfikatorow
        # (product_id, stock_id, parameter_id), a `id_map.php` nie jest sekretem.
        id_rsa*|id_dsa*|id_ecdsa*|id_ed25519*)               return 0 ;;
        .netrc|.my.cnf|.pgpass|.htpasswd)                    return 0 ;;
        credentials|credentials.json)                        return 0 ;;
        *.log)                                               return 0 ;;
        *.pem|*.key|*.p12|*.pfx|*.jks|*.keystore|*.ppk)      return 0 ;;
    esac
    return 1
}

# 3. Material klucza prywatnego w TRESCI. Czytamy blob PO SHA — nigdy po
#    sciezce — wiec nazwa pliku nie moze przekierowac kontroli na inny obiekt.
#    Bez limitu rozmiaru; grep -a obejmuje takze pliki binarne, dzieki czemu
#    NUL na poczatku pliku ani `* -diff` w .gitattributes niczego nie wylaczaja.
czy_sekret_w_tresci() {
    _mode=$1
    _sha=$2

    # 160000 = gitlink (submodul). Nie jest blobem — nie ma czego skanowac.
    [ "$_mode" = "160000" ] && return 1

    # stderr CELOWO NIE jest wyciszony: reszta pliku zglasza przyczyny bledow,
    # a `2>/dev/null` w tym jednym miejscu ukrywalby powod nieudanego odczytu.
    # Przy powodzeniu `git cat-file blob` nie pisze na stderr i nie echuje
    # tresci blobu, wiec odsloniecie go niczego nie wynosi.
    git cat-file blob "$_sha" > "$TMP_BLOB" \
        || awaria "nie mozna odczytac zestage'owanego bloba $_sha"

    # UWAGA — DWA WZORCE, ZADEN NIE JEST REDUNDANTNY.
    # Wzorzec 1 NIE lapie naglowka PGP: po "PRIVATE KEY" stoi tam " BLOCK",
    # a wzorzec wymaga "-----" bezposrednio. Wzorzec 2 jest JEDYNA obrona
    # przed PGP i nie wolno go usunac jako duplikatu.
    #
    # "BLOC[K]" to jednoznakowe wyrazenie nawiasowe. Jako ERE dopasowuje
    # dokladnie to samo co "BLOCK", ale jako TEKST nie dopasowuje samo siebie —
    # dzieki temu ten plik da sie zacommitowac wlasna regula. Bez tego zabiegu
    # canonical source bylby blokowany przez wlasny hook (QR-A).
    # NIE zamieniac `grep -E` na `grep -F`: zepsuje to nawias TU oraz
    # klase [A-Z ]* we wzorcu 1.
    grep -qaE \
        -e '-----BEGIN [A-Z ]*PRIVATE KEY-----' \
        -e '-----BEGIN PGP PRIVATE KEY BLOC[K]-----' \
        "$TMP_BLOB"
    _st=$?
    case $_st in
        0) return 0 ;;
        1) return 1 ;;
        *) awaria "grep zwrocil blad techniczny ($_st) przy skanie tresci" ;;
    esac
}

# --- przebieg --------------------------------------------------------------
# Petla czyta z PLIKU przez przekierowanie, nie z pipe'a. Pipe uruchomilby ja
# w podpowloce i flaga BLAD nie wrocilaby do rodzica — cichy PASS.
TABULATOR=$(printf '\t')
while IFS="$TABULATOR" read -r mode sha plik; do
    # Sciezka nie moze byc pusta — awk odrzuca puste rekordy wczesniej.
    # `awaria` zamiast `continue`: ciche pominiecie przeczyloby fail-closed.
    [ -n "$plik" ] || awaria "pusta sciezka w liscie zmian"

    if czy_artefakt "$plik"; then
        zglos "$plik  — artefakt roboczy (naleza do .claude/reports/)"
        continue
    fi

    if czy_sekret_po_nazwie "$plik"; then
        zglos "$plik  — plik z sekretami (dopasowanie po nazwie lub sciezce)"
        continue
    fi

    if czy_sekret_w_tresci "$mode" "$sha"; then
        zglos "$plik  — material klucza prywatnego w tresci"
        continue
    fi
done < "$TMP_PARY"

if [ "$BLAD" -ne 0 ]; then
    printf '\n[pre-commit] COMMIT ZABLOKOWANY — Solarli enforcement layer 1\n\n' >&2
    # UWAGA: format jest LITERALEM, nazwa pliku idzie jako dane. Zamiana na
    # printf "$POWODY" wprowadzilaby format-string sterowany nazwa pliku.
    printf '%s' "$POWODY" >&2
    printf '\n  Artefakty robocze naleza do .claude/reports/ (gitignored), nie do repo.\n' >&2
    printf '  Sekrety nie wchodza do repozytorium w zadnej postaci.\n' >&2
    printf '  Usuwanie starych artefaktow (staged delete) jest DOZWOLONE.\n\n' >&2
    exit 1
fi

exit 0
