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
# NIE WYKRYWA nieaktualnej bazy (R1..R4) — to jest `task_guard.sh`, QR-C.
# NIE KONTROLUJE, czy review sie odbylo — to jest QR-E.
#
# OD QR-D WYKRYWA KOLIZJE OWNERSHIPU i ODMAWIA: `register` oraz `update`
# koncza sie kodem 1, a wpis NIE POWSTAJE, jesli inny AKTYWNY wpis w trybie
# WRITE rosci sobie kolidujacy zakres. Kolizje ZAKRESU tworzy WYLACZNIE para
# WRITE <-> WRITE — rozpoznany READ-ONLY nie blokuje zakresu.
# UWAGA, DWIE ROZNE REGULY: wspolny WORKTREE to kolizja NOSNIKA i blokuje juz
# wtedy, gdy CO NAJMNIEJ JEDNA strona jest WRITE — commit jednej sesji zabiera
# prace drugiej niezaleznie od rozlacznosci zakresow. Skan, decyzja
# i zapis ida w SEKCJI KRYTYCZNEJ (jeden plik-zamek, `set -C`, bez TTL
# i bez autoretry). Logika porownania zakresow jest wspolna z guardem —
# blok WSPOLNE-C, porownywany bajtowo przez test.
#
# CZEGO TO NADAL NIE ROBI, i to jest granica QR-D:
# rejestr widzi WYLACZNIE to, co ktos ZADEKLAROWAL. Nic nie wymusza samej
# rejestracji, wiec sesja niezarejestrowana jest tu niewidzialna, a produkcyjny
# job na hostingu nie ma ani sesji, ani repozytorium i nigdy sie tu nie pojawi.
# Pusta kolumna `mode` NIE JEST dowodem, ze nikt nie pisze. `CLAUDE.md` punkt 3
# wymaga ponadto dwoch PRECONDITIONS przed taskiem WRITE, a zgoda na sama
# mutacje DB/API jest OSOBNA bramka z punktu 8 — rejestr nie zastepuje zadnego
# z nich.
#
# NIE EGZEKWUJE REGULY OSTRZEJSZEJ z `CLAUDE.md` punkt 3 i `docs/06` DoD QR-D
# punkt 4: "JEDEN WRITE TASK NA RAZ WSROD AKTOROW CONTROL-PLANE, NIEZALEZNIE
# OD ROZLACZNOSCI ZAKRESOW". Zmierzone: dwa taski WRITE o ROZLACZNYCH
# zakresach, w ROZNYCH worktree, rejestruja sie OBA kodem 0.
#
# To NIE jest przeoczenie, tylko granica obecnego schematu — i musi tu stac
# nazwana, bo poprzednia wersja tego naglowka niosla zastrzezenie o QR-D,
# a nowa skasowala je, nie stawiajac nic w zamian. Netto bylo wtedy MNIEJ
# prawdy niz przed QR-D.
#
# Powod, dla ktorego nie da sie tego zmechanizowac na tym schemacie: pole
# `mode` nie odroznia "pisze pliki repo" od "pisze do bazy albo wola API
# zmieniajace stan", a `CLAUDE.md` punkt 3 mowi wprost, ze tryb WRITE dotyczy
# TASKA, nie narzedzia. Egzekwowanie reguly ostrzejszej po samym `mode`
# odrzucaloby scene WYMAGANA przez DoD punkt 8 ("delegowany implementer,
# INNY worktree, po handoffie -> PRZECHODZI"). Rozstrzygniecie — dolozyc
# pole, czy przypisac regule gdzie indziej — nalezy do operatora.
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
# `format: 2` (QR-C) — TA REGULA ZOSTALA WLASNIE ZASTOSOWANA, nie obeszlismy
# jej. Pola `scope` i `shared_files` dostaly GRAMATYKE SCIEZKOWA (opis nizej),
# czyli ZMIENILO SIE ICH ZNACZENIE: z opisu dla czlowieka na dane porownywalne
# maszynowo. Zadne pole nie doszlo i zadne nie zniknelo.
#
# ODCZYT AKCEPTUJE `1` ORAZ `2` (`FORMATY_ODCZYT`), zapis idzie zawsze
# w `FORMAT`. Dzieki temu wpisy sprzed QR-C pozostaja CZYTELNE dla `list`
# i `show` i nie trzeba ich kasowac, zeby narzedzie dzialalo.
#
# CENA, KTORA TRZEBA ZNAC: `update` na wpisie `format: 1` MIGRUJE go do `2`,
# wiec przechodzi przez pelna walidacje — wpis z free-form `scope` zostanie
# ODRZUCONY, dopoki wolajacy nie poda `--scope` w nowej gramatyce. To jest
# fail-closed i zamierzone: cicha migracja zapisalaby jako "porownywalne"
# cos, czego porownac nie umiemy.
#
# KWALIFIKACJA WPISOW `format: 1` DLA GUARDA (QR-C) NIE MIESZKA TUTAJ —
# rozstrzyga ja `scripts/registry/task_guard.sh`. To narzedzie nie zna pojecia
# kolizji i nie wolno mu go tu dokladac.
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
# Od QR-D jest CZYTANY przy kontroli kolizji: kolizje ownershipu tworzy
# wylacznie para WRITE <-> WRITE; wspolny worktree blokuje juz przy JEDNEJ
# stronie WRITE. Pozostaje przy tym DEKLARACJA — patrz
# granica QR-D wyzej.
#
# `scope` a `shared_files` — to sa pola wejsciowe QR-C i musza znaczyc cos
# rozlacznego, inaczej QR-C dostanie niejednoznaczne wejscie:
#   scope         zakres WLASNY taska: pliki albo katalogi, ktore ta sesja zmienia
#   shared_files  WYLACZNIE pliki z listy `CLAUDE.md` 1a (pliki sterujace AI,
#                 docs/00, docs/06), do ktorych ta sesja rosci sobie prawo
# Plik nalezacy do 1a idzie do `shared_files`, NIE do obu.
#
# OD `format: 2` OBA POLA MAJA TE SAMA GRAMATYKE (patrz `sprawdz_sciezki`):
# liste sciezek rozdzielona spacja albo literal `none`. Roznica miedzy nimi
# jest wylacznie ZNACZENIOWA, nie skladniowa — i to jest celowe, bo guard
# porownuje sume obu zbiorow jednym mechanizmem zamiast trzema regulami.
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
# Od QR-D `register` ORAZ `update` biora ten sam plik-zamek, wiec dwie sesje
# robiace `update` jednoczesnie SA serializowane. Poprzednie brzmienie tego
# akapitu ("nie chronimy ... szersza serializacja nalezy do QR-D") opisywalo
# stan SPRZED tej zmiany.
#
# Czego to NIE obejmuje: reguly ostrzejszej "jeden WRITE task na raz wsrod
# aktorow control-plane" — patrz blok wyzej.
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

FORMAT=2
# Formaty, ktore ta wersja potrafi ODCZYTAC. Zapis idzie zawsze w `FORMAT`.
# Rozdzielenie jest istota negocjacji wersji: bez niego podbicie formatu
# uczynilo by kazdy starszy wpis nieczytelnym dla `list`, czyli wylaczylo by
# rejestr dokladnie w chwili, w ktorej mial zaczac sluzyc do czegos wiecej.
FORMATY_ODCZYT="1 2"
STATUSY_DOZWOLONE="CLAIMED RUNNING PAUSED RELEASED"
# Statusy, ktore ROSZCZA sobie zakres. `PAUSED` MUSI tu byc — wstrzymany task
# bez roszczenia traci zakres. Ta sama lista co w `task_guard.sh`.
STATUSY_AKTYWNE="CLAIMED RUNNING PAUSED"
TRYBY_DOZWOLONE="READ-ONLY WRITE"
POLA="task_id owner approved_base worktree branch mode scope shared_files status dependencies"
MAKS_DLUGOSC=500

# Nazwa zajeta przez `register`, ale jeszcze niezapisana. Trap ja sprzata.
SPRZATAJ_PLIK=""

# Zamek sekcji krytycznej. Osobny slot, bo `sprzataj` musi zwolnic OBA,
# a kazdy z nich powstaje i znika w innym momencie.
SPRZATAJ_ZAMEK=""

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
    # Zamek zwalniamy TAKZE przy odmowie — inaczej pierwsza kolizja zakresu
    # zablokowalaby rejestr na trwale, a odmowa ma zatrzymac JEDNA rejestracje,
    # nie caly mechanizm.
    [ -z "$SPRZATAJ_ZAMEK" ] || rm -f "$SPRZATAJ_ZAMEK"
    SPRZATAJ_ZAMEK=""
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
            NIE stan dostarczenia z docs/00 — nie kopiowac miedzy osiami.
            `register` przyjmuje WYLACZNIE statusy AKTYWNE: CLAIMED,
            RUNNING, PAUSED — nowy claim nie moze powstac jako oddany.
            RELEASED ustawia sie przez `update`)
  mode:     READ-ONLY | WRITE                       (tryb z pre-flight;
            od QR-D CZYTANY przy kontroli kolizji — kolizje ownershipu
            ZAKRESU tworzy wylacznie para WRITE <-> WRITE; wspolny worktree
            blokuje juz przy JEDNEJ stronie WRITE)
  worktree: KROTKA NAZWA worktree, np. `allegro-v2`. NIE sciezka absolutna.
  scope:    wlasny zakres taska: LISTA SCIEZEK rozdzielona spacja
            albo literal `none`
  shared-files: WYLACZNIE pliki z listy CLAUDE.md 1a, do ktorych ta sesja
            rosci sobie prawo. Ta sama gramatyka co --scope.
            Plik z 1a idzie tutaj, NIE do --scope.

  GRAMATYKA SCIEZKI (od format 2): relatywna wobec roota repo, separator "/",
            segmenty ze znakow A-Za-z0-9._- , bez "/" na poczatku,
            bez ".." i ".", bez spacji w nazwie. Koncowy "/" wolno dopisac
            dla czytelnosci i NIE zmienia znaczenia.
              lista:      cron/shoper_build_products.php  scripts/registry/
              albo:       none          <- ALTERNATYWA dla listy, NIE jej element
              blednie:    "modul cron"   ../x   /etc/passwd   "a b.php"
                          NONE   None   "none docs/x.md"

  `none` jest slowem ZAREZERWOWANYM w KAZDEJ pisowni: alternatywe zapisuje sie
            wylacznie malymi literami, a `NONE` i `None` sa ODRZUCANE zamiast
            byc traktowane jak sciezka (guard porownuje sciezki nieczule
            na wielkosc liter, wiec przeszlyby jako zakres o nazwie "none").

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
    || awaria "tr -d nie dziala zgodnie z oczekiwaniem (wynik kontrolny: '$_kontrola')"

# DRUGI TRYB `tr` — od niego zalezy kontrola nazw zarezerwowanych Win32
# w `sprawdz_id`. Popsute `tr` w trybie zamiany przepuscilo by `nul.task`
# po cichu, bo `case` porownuje wersje WIELKIMI literami.
#
# LANCUCH KONTROLNY OBEJMUJE CALY ALFABET, nie probke. Wersja sprawdzajaca
# 'aBc' cwiczyla 2 litery z 26, wiec `tr` popsute dla pojedynczej litery
# (np. 'n' albo 'u') przechodzilo kontrole i po cichu przepuszczalo
# dokladnie te nazwe, przed ktora ta oslona stoi.
_kontrola2=$(printf 'abcdefghijklmnopqrstuvwxyz' | tr 'a-z' 'A-Z')
[ "$_kontrola2" = "ABCDEFGHIJKLMNOPQRSTUVWXYZ" ] \
    || awaria "tr a-z A-Z nie dziala zgodnie z oczekiwaniem (wynik kontrolny: '$_kontrola2')"

# --- walidacja -----------------------------------------------------------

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

# --- gramatyka sciezkowa pol `scope` i `shared_files` (od FORMAT 2) -------
#
# POWOD ISTNIENIA, zapisany tu, a nie tylko w backlogu: QR-C porownuje zakresy
# DWOCH taskow. Na wartosci free-form takie porownanie jest interpretacja
# jezyka naturalnego, a nie pomiarem. Rozstrzygajacy kontrprzyklad, zmierzony
# na zywych wpisach sprzed QR-C: zdanie "nie ruszam cron/" parser oparty
# na heurystyce "token ze slashem" przeczyta jako ROSZCZENIE do `cron/`,
# czyli DOKLADNIE ODWROTNIE, niz mowi. Negacji w prozie nie da sie odczytac
# bez zgadywania, a `docs/02` Zasada 5 zgadywania zakazuje.
#
#   wartosc := "none" | sciezka (" " sciezka)*
#   sciezka := relatywna wobec roota repo, separator "/",
#              segmenty ze znakow A-Za-z0-9._- ,
#              BEZ wiodacego "/", BEZ segmentu "." i "..", BEZ pustych
#              segmentow (czyli i bez "//"),
#              NIE JEST sciezka zaden token, ktorego wersja malymi literami
#              brzmi "none" — patrz nizej,
#              opcjonalny KONCOWY "/" dozwolony i BEZ SEMANTYKI — guard liczy
#              prefiks tak samo dla `cron` i `cron/`, wiec ukosnik jest
#              wylacznie czytelnoscia
#
#   "none" JEST SLOWEM ZAREZERWOWANYM W KAZDEJ PISOWNI. Jako ALTERNATYWA dla
#   listy przyjmowane jest wylacznie `none` malymi literami; `NONE`, `None`
#   i kazdy inny wariant sa ODRZUCANE, a NIE traktowane jako zwykla sciezka.
#   Powod jest po stronie konsumenta: `task_guard.sh` porownuje sciezki
#   NIECZULE na wielkosc liter, wiec `NONE` przyjete jako sciezka malowaloby
#   sie na `none` i dwa taski o ROZLACZNYM zakresie blokowalyby sie nawzajem
#   na slowie oznaczajacym "brak zakresu". Odrzucamy przy ZAPISIE, zeby wpis
#   niejednoznaczny w ogole nie powstal.
#
# DWA OGRANICZENIA NAZWANE WPROST, zeby nie zostaly odziedziczone w milczeniu:
#
# 1. SEPARATOREM JEST SPACJA, wiec sciezka ze spacja jest NIEREPREZENTOWALNA.
#    Zmierzone 2026-08-30 na tym repo: `git ls-files | grep -c ' '` -> 0.
#    To jest ograniczenie KONTRAKTU DANYCH, nie fakt o swiecie. Pierwszy plik
#    ze spacja w nazwie wymusi zmiane separatora, czyli kolejne podbicie
#    FORMAT — a nie ciche rozszerzenie tej funkcji.
# 2. ALLOWLISTA SEGMENTU jest wezsza niz POSIX. Zmierzone tego samego dnia:
#    wszystkie sciezki z `git ls-files` mieszcza sie w niej bez reszty.
#    Allowlista, nie blocklista — z tego samego powodu co w `sprawdz_id`:
#    lista zlych przypadkow zawsze cos przepusci.
#
# GRANICA TEJ GRAMATYKI — NAZWANA WPROST, BO NIE DA SIE JEJ ZAMKNAC:
# kontrola jest SKLADNIOWA. Slowo `cron` jest poprawna sciezka jednosegmentowa
# i MUSI nia byc, bo `cron/` to realny katalog tego repo. W konsekwencji proza
# zlozona z SAMYCH GOLYCH SLOW przechodzi jako lista sciezek.
#
#   ZMIERZONE 2026-08-30 na wartosciach z prawdziwego rejestru:
#     "scripts/registry/task_registry.sh (komentarz naglowka)"   ODRZUCONE
#     "review ... pod blockera: scripts/registry/task_registry.sh" ODRZUCONE
#     "test infrastruktury QR-B; zero zmian w plikach repo"       ODRZUCONE
#     "modul cron i lib"                                          PRZESZLO
#
# Wszystkie TRZY wpisy, ktore realnie zyly w rejestrze przed QR-C, odpadaja —
# proza w praktyce niesie interpunkcje (nawias, srednik, dwukropek), a ta
# nie nalezy do allowlisty. Przechodzi wylacznie proza bez znakow specjalnych.
#
# DLACZEGO NIE DOKLADAMY TU HEURYSTYKI: kazda regula odrozniajaca "slowo"
# od "nazwy pliku" (wymog `/`, wymog kropki, limit liczby tokenow) jest
# arbitralna i odrzucalaby legalne deklaracje w rodzaju `cron` albo `lib`.
# Sprawdzenie, czy sciezka ISTNIEJE, tez odpada: task ma prawo deklarowac plik,
# ktory dopiero utworzy.
#
# KIERUNEK BLEDU JEST FAIL-CLOSED i to jest powod, dla ktorego ta granica jest
# akceptowalna: "nie ruszam cron/" zostanie odczytane jako roszczenie do `nie`,
# `ruszam` ORAZ `cron/`. Wpis roszczy sobie WIECEJ, niz autor napisal, wiec
# guard zablokuje za duzo, a nie za malo. Realna sciezka ukryta w prozie NIGDY
# nie ginie.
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
    printf 'UWAGA: `mode` to DEKLARACJA sesji, NIE detektor faktow.\n'
    printf 'Od QR-D `register` i `update` ODMAWIAJA przy kolizji ZAKRESU WRITE <-> WRITE,\n'
    printf 'a przy WSPOLNYM WORKTREE juz przy JEDNEJ stronie WRITE.\n'
    printf 'Wszystko ponizej wylacznie na podstawie tego, co ZADEKLAROWANO.\n'
    printf 'Rejestr NIE EGZEKWUJE reguly ostrzejszej: jeden WRITE task na raz\n'
    printf 'wsrod aktorow control-plane, niezaleznie od rozlacznosci zakresow\n'
    printf '(CLAUDE.md punkt 3). Dwa rozlaczne taski WRITE zarejestruja sie OBA.\n'
    printf 'Brak wiersza WRITE NIE dowodzi, ze nikt nie pisze:\n'
    printf '  1. produkcyjny job na hostingu nie ma sesji ani repozytorium\n'
    printf '     i NIGDY sie tu nie pojawi,\n'
    printf '  2. rejestracja nie jest przez nic wymuszona,\n'
    printf '  3. `mode` moze byc zadeklarowany blednie.\n'
    printf 'CLAUDE.md punkt 3: przed taskiem WRITE ustal dwa PRECONDITIONS\n'
    printf '(P1 control-plane, P2 runtime). UNKNOWN liczy sie jak KONFLIKT.\n'
    printf 'Zgoda na sama mutacje DB/API to OSOBNA bramka z punktu 8.\n'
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

# --- SEKCJA KRYTYCZNA (QR-D) ----------------------------------------------
#
# CZEGO ZAMEK BRONI, a czego nie broni `set -C` na nazwie wpisu: tamto czyni
# atomowym zajecie JEDNEJ NAZWY. NIE czyni atomowym skanu POZOSTALYCH wpisow.
# Dwie sesje rejestrujace ROZNE `task_id` o kolidujacym zakresie moglyby obie
# zobaczyc czysty rejestr i obie zapisac. Zamek zamyka dokladnie to okno.
#
# TEN SAM PRYMITYW co przy zajmowaniu nazwy (`set -C`, czyli `O_EXCL`).
# Swiadomie nie wprowadzamy drugiego (np. `mkdir`) do jednego skryptu.
#
# BEZ TTL i BEZ AUTORETRY — dokladnie JEDNA proba zajecia. Petla ponawiania
# wymaga parametru czasowego, a parametr czasowy jest poczatkiem myslenia
# o TTL, ktore ten projekt odrzucil. Zajety zamek znaczy "inna sesja wlasnie
# rejestruje" i odmowa jest wtedy poprawna.
#
# RECOVERY NALEZY DO CZLOWIEKA. Sesja, ktora dostala odmowe, NIE MOZE uznac
# zamka za stale ani go usunac: bylo by to obejscie enforcementu, ktory ten
# zamek realizuje, a roznica miedzy "zamek stale" a "inna sesja wlasnie
# pracuje" jest z jej perspektywy NIEROZSTRZYGALNA. Dlatego komunikat jest
# DIAGNOSTYCZNY i CELOWO NIE ZAWIERA wykonywalnego polecenia usuwajacego.
zajmij_zamek() {
    _zamek="$REJESTR/.rejestr.lock"
    if ( set -C; : > "$_zamek" ) 2>/dev/null; then
        SPRZATAJ_ZAMEK="$_zamek"
        return 0
    fi
    _czas_zamka=$(date -u -r "$_zamek" '+%Y-%m-%dT%H:%M:%SZ' 2>/dev/null) \
        || _czas_zamka="nieznany"
    odmowa "rejestr jest zajety przez inna sesje. Zamek: $_zamek (zmodyfikowany: $_czas_zamka).
  Nie ponawiaj automatycznie i NIE USUWAJ zamka samodzielnie — sesja, ktora
  dostala te odmowe, NIE MOZE odroznic zamka porzuconego od trwajacej pracy.
  Usuniecie wymaga jawnej decyzji koordynatora albo operatora, PO potwierdzeniu,
  ze zadna rejestracja ani aktualizacja nie trwa. Ten komunikat celowo nie
  podaje polecenia usuwajacego."
}

# --- KOLIZJA OWNERSHIPU (QR-D) --------------------------------------------
#
# Kolizje tworzy WYLACZNIE para WRITE <-> WRITE. READ-ONLY NIE BLOKUJE:
# `CLAUDE.md` punkt 3 zezwala na odczyt diagnostyczny w trakcie cudzego WRITE,
# a blokowanie go bylo nadmiarowoscia wobec kontraktu — nazwana w docs/06 jako
# otwarta pozycja i zamknieta tutaj.
#
# Porownanie idzie na SUMIE `scope` i `shared_files` obu wpisow, przez blok
# WSPOLNE-C — te sama logike ma `task_guard.sh`, bajtowo.
#
# Czyta pola CUDZEGO wpisu przez `wczytaj_wpis`, ktory pisze do tych samych
# `P_*`. Dlatego wlasne pola sa snapshotowane i przywracane — bez tego
# rejestracja zapisalaby czyjs wpis pod wlasna nazwa.
#
# Zwraca 0 = KOLIZJA (opis w `KOLIZJA_POWOD`), 1 = brak kolizji.
# Odpowiednik `kompletny()` z `task_guard.sh`, na zmiennych `P_*`.
#
# NIE MOZE trafic do bloku WSPOLNE: guard czyta wpis do `W_*`, rejestr do
# `P_*`, wiec bajtowa identycznosc jest niemozliwa. Rozjazd tych dwoch kopii
# NIE JEST pilnowany — to ta sama otwarta pozycja, co przy `sprawdz_z_listy`
# i `bezpieczny` (docs/06). Zapisane tu wprost, zeby nie udawac parytetu.
#
# Bez tej kontroli sciezka OBOWIAZKOWA byla SLABSZA niz guard: cudzy wpis
# `format: 2`, aktywny, WRITE, z USUNIETA linia `worktree:` dawal
# `P_worktree=""`, ktore nigdy nie zrownalo sie z moim worktree — wiec regula
# NOSNIKA milkla, a `register` konczyl sie kodem 0. Guard ten sam wpis
# blokowal. Zmierzone; zgloszone niezaleznie przez trzech reviewerow.
POWOD_NIEKOMPLETNY=""
wpis_kompletny() {
    POWOD_NIEKOMPLETNY=""
    for _pk in $POLA; do
        case "$_pk" in
            task_id)       _pw=$P_task_id ;;
            owner)         _pw=$P_owner ;;
            approved_base) _pw=$P_approved_base ;;
            worktree)      _pw=$P_worktree ;;
            branch)        _pw=$P_branch ;;
            mode)          _pw=$P_mode ;;
            scope)         _pw=$P_scope ;;
            shared_files)  _pw=$P_shared_files ;;
            status)        _pw=$P_status ;;
            dependencies)  _pw=$P_dependencies ;;
            # Galaz nieosiagalna przy obecnej liscie $POLA. Degradacja jest
            # fail-closed: pusta wartosc zatrzyma wpis linijke nizej.
            *)             _pw="" ;;
        esac
        if [ -z "$_pw" ]; then
            POWOD_NIEKOMPLETNY="brak pola: $_pk"
            return 1
        fi
    done
    return 0
}

KOLIZJA_POWOD=""
sprawdz_kolizje_ownership() {
    KOLIZJA_POWOD=""
    # WLASNY tryb NIE BRAMKUJE calej funkcji. Bramkowal — i to bylo
    # naruszenie niezmiennika: ponizej stoja kontrole, ktore od trybu NIE
    # ZALEZA (format, gramatyka, WSPOLNY WORKTREE), wiec `return 1` przy
    # trybie READ-ONLY wylaczal je wszystkie naraz. Wspolny worktree to
    # wspolne drzewo robocze, indeks i HEAD; commit jednej sesji zabiera
    # zmiany drugiej niezaleznie od tego, jaki tryb zadeklarowala.
    # Tryb zawęża WYLACZNIE porownanie ZAKRESOW — brama stoi przy nim.
    # Ta sama kolejnosc co w `task_guard.sh`; rozjazd miedzy tymi plikami
    # znaczylby, ze sciezka OBOWIAZKOWA (register/update) jest slabsza
    # niz sciezka, ktorej nie wymusza nic.
    #
    # WLASNY `mode` jest tu juz ZWALIDOWANY: `waliduj_wszystkie_pola` biegnie
    # przed ta funkcja w OBU sciezkach (`register` i `update`), wiec wartosc
    # spoza `TRYBY_DOZWOLONE` nie dochodzi do tego miejsca. W `task_guard.sh`
    # tak NIE jest — tam wpis wlasny jest czytany z dysku i musi miec wlasna
    # brame fail-closed.
    #
    # WLASNY status musi byc AKTYWNY. Bez tego `update --status RELEASED`
    # na wpisie, ktory JUZ koliduje, dostawal ODMOWE — czyli kolizji nie dalo
    # sie zlikwidowac narzedziem, a recepta migracyjna drukowana przez
    # `task_guard.sh` (`update --scope ... --status RELEASED`) stawala sie
    # MARTWA. Operatorowi zostawala reczna edycja pliku albo `rm`, czyli
    # dokladnie ten skutek, przed ktorym QR-C sie bronilo.
    # Wpis, ktory oddaje zakres, nie moze byc blokowany przez zakres,
    # ktory wlasnie oddaje.
    sprawdz_z_listy "$P_status" "$STATUSY_AKTYWNE" || return 1
    [ -d "$KAT_TASKI" ] || return 1

    _s_id=$P_task_id;      _s_owner=$P_owner
    _s_base=$P_approved_base; _s_wt=$P_worktree
    _s_branch=$P_branch;   _s_mode=$P_mode
    _s_scope=$P_scope;     _s_shared=$P_shared_files
    _s_status=$P_status;   _s_dep=$P_dependencies
    _s_created=$P_created_at; _s_updated=$P_updated_at
    # `_plik` TEZ jest snapshotowane, i to NIE jest ostroznosc: `wczytaj_wpis`
    # przypisuje `_plik=$1`, czyli tej samej nazwy uzywaja bloki `register`
    # i `update`. Bez tego skan zostawialby `_plik` wskazujacy OSTATNI cudzy
    # wpis — `register` probowalby zajac cudza nazwe, a `update` zapisalby
    # wynik DO CUDZEGO PLIKU. Zmierzone: bez tej linii harness wywracal sie
    # na "register T2 z innego worktree".
    _s_plik=${_plik:-}

    _wynik=1

    for _kp in "$KAT_TASKI"/*.task; do
        [ -e "$_kp" ] || continue
        _kn=${_kp##*/}; _kn=${_kn%.task}
        [ "$_kn" != "$_s_id" ] || continue

        if ! wczytaj_wpis "$_kp"; then
            KOLIZJA_POWOD="wpis $(bezpieczny "$_kn") jest nieczytelny albo w nieobslugiwanym formacie — zakresu nie da sie bezpiecznie porownac"
            _wynik=0
            break
        fi

        # KOLEJNOSC BRAM JEST TRESCIOWA, nie kosmetyczna.
        #
        # Najpierw status ZNANY, potem aktywny, potem tryb ZNANY, dopiero
        # potem pominiecie po READ-ONLY. Odwrotna kolejnosc — brama trybu
        # przed kontrolami fail-closed — powodowala, ze wartosc NIEZNANA
        # (literowka `RUNNNING`, puste `mode:`, `write` malymi literami)
        # byla traktowana jak READ-ONLY i wpis PRZECHODZIL. Zmierzone:
        # `task_guard.sh` z HEAD taki wpis BLOKOWAL, wiec byla to regresja
        # wobec QR-C, a nie tylko luka nowej sciezki.
        #
        # "READ-ONLY nie blokuje" dotyczy trybu ROZPOZNANEGO. "Niepoprawne"
        # to nie "READ-ONLY" — caveat tego narzedzia mowi wprost, ze UNKNOWN
        # liczy sie jak KONFLIKT.
        if ! sprawdz_z_listy "$P_status" "$STATUSY_DOZWOLONE"; then
            KOLIZJA_POWOD="wpis $(bezpieczny "$_kn") ma NIEROZPOZNANY status '$(bezpieczny "$P_status")' — liczy sie jak kolidujacy"
            _wynik=0
            break
        fi
        sprawdz_z_listy "$P_status" "$STATUSY_AKTYWNE" || continue

        if ! sprawdz_z_listy "$P_mode" "$TRYBY_DOZWOLONE"; then
            KOLIZJA_POWOD="wpis $(bezpieczny "$_kn") jest AKTYWNY i ma NIEROZPOZNANY tryb '$(bezpieczny "$P_mode")' — liczy sie jak kolidujacy"
            _wynik=0
            break
        fi
        # BRAMA WRITE <-> WRITE STOI NIZEJ, PRZY POROWNANIU ZAKRESOW — patrz
        # komentarz na poczatku funkcji. Kontrole ponizej sa od trybu
        # NIEZALEZNE i wczesniej byly przez nia wylaczane.

        # KOMPLETNOSC i TOZSAMOSC — lustro guarda. Aktywny wpis, ktorego pol
        # nie da sie odczytac albo ktory klamie o wlasnym identyfikatorze,
        # jest NIEROZSTRZYGALNY, wiec liczy sie jak kolidujacy.
        if ! wpis_kompletny; then
            KOLIZJA_POWOD="wpis $(bezpieczny "$_kn") jest AKTYWNY, ale niekompletny — $POWOD_NIEKOMPLETNY. Liczy sie jak kolidujacy"
            _wynik=0
            break
        fi
        if [ "$P_task_id" != "$_kn" ]; then
            KOLIZJA_POWOD="wpis $(bezpieczny "$_kn") niesie task_id '$(bezpieczny "$P_task_id")' niezgodny z nazwa pliku — liczy sie jak kolidujacy"
            _wynik=0
            break
        fi

        if [ "$WCZYTAJ_FORMAT" != "2" ]; then
            KOLIZJA_POWOD="wpis $(bezpieczny "$_kn") jest AKTYWNY i ma format $WCZYTAJ_FORMAT — jego scope jest opisowy, wiec nie da sie go bezpiecznie porownac. Zmigruj go przez 'update --scope'"
            _wynik=0
            break
        fi

        if ! sprawdz_sciezki "$P_scope" || ! sprawdz_sciezki "$P_shared_files"; then
            KOLIZJA_POWOD="wpis $(bezpieczny "$_kn") jest AKTYWNY i ma niepoprawna gramatyke scope/shared_files — liczy sie jak kolidujacy"
            _wynik=0
            break
        fi

        # WSPOLNY WORKTREE — kolizja NOSNIKA, nie zakresu. Blokuje, gdy
        # CO NAJMNIEJ JEDNA strona jest WRITE.
        #
        # To NIE jest ani "bezwarunkowo", ani regula zakresu (WRITE <-> WRITE).
        # Zagrozeniem jest wspolny indeks i HEAD: commit albo zmiana w drzewie
        # zabiera prace drugiej sesji. Do tego wystarczy JEDEN piszacy —
        # ale przy DWOCH czytajacych nie ma czego zabrac.
        #
        # Dlaczego nie "bezwarunkowo": canonical DoD punkt 7 nazywa blokowanie
        # dwoch taskow READ-ONLY DEFEKTEM do naprawy, a `CLAUDE.md` punkt 3
        # zezwala na dowolna liczbe rownoleglych sesji READ-ONLY. Wariant
        # bezwarunkowy lamal oba i — zmierzone — wywracal 10 asercji, w ktorych
        # obie strony byly READ-ONLY.
        #
        # Dlaczego nie WRITE <-> WRITE: wtedy sesja READ-ONLY wchodzilaby do
        # worktree, w ktorym ktos WLASNIE PISZE, czyli tryb READ-ONLY
        # WYLACZALBY te kontrole — wprost zakazane przez niezmiennik kontraktu.
        if [ "$P_worktree" = "$_s_wt" ] \
           && { [ "$_s_mode" = "WRITE" ] || [ "$P_mode" = "WRITE" ]; }; then
            KOLIZJA_POWOD="wpis $(bezpieczny "$_kn") ($P_status, $P_mode) deklaruje TEN SAM worktree '$_s_wt', a co najmniej jedna ze stron jest WRITE (twoj tryb: $_s_mode). Dzielicie drzewo robocze, indeks i HEAD"
            _wynik=0
            break
        fi

        # Dopiero TU tryb ma znaczenie: ownership ZAKRESU tworzy wylacznie
        # para WRITE <-> WRITE. Rozpoznany READ-ONLY nie rosci sobie zakresu.
        [ "$_s_mode" = "WRITE" ] || continue
        [ "$P_mode" = "WRITE" ] || continue

        # CZTERY OSOBNE PARY POL, nie sklejka `scope`+`shared_files`.
        # To NIE jest kosmetyka: `przetnij` traktuje `none` jako literal
        # alternatywy TYLKO wtedy, gdy jest CALA lista. W sklejce
        # "cron/x.php none" token `none` staje sie zwykla sciezka i koliduje
        # z cudzym `none` — czyli KAZDE dwa wpisy bez shared_files
        # raportowaly kolizje. Zmierzone: sceny QD-3 i QD-7.
        # `task_guard.sh` porownuje dokladnie te cztery pary i z tego samego
        # powodu; suma zbiorow jest ich NADZBIOREM tylko na papierze.
        _kolizja_pary=""
        for _para in "scope:scope" "scope:shared" "shared:scope" "shared:shared"; do
            case $_para in
                scope:scope)   _pa=$_s_scope;  _pb=$P_scope ;;
                scope:shared)  _pa=$_s_scope;  _pb=$P_shared_files ;;
                shared:scope)  _pa=$_s_shared; _pb=$P_scope ;;
                shared:shared) _pa=$_s_shared; _pb=$P_shared_files ;;
                *) awaria "nieznana para pol: $_para" ;;
            esac
            if przetnij "$_pa" "$_pb"; then
                _kolizja_pary=$_para
                break
            fi
        done
        if [ -n "$_kolizja_pary" ]; then
            KOLIZJA_POWOD="wpis $(bezpieczny "$_kn") ($P_status, WRITE) rosci sobie '$PARA_B' [$_kolizja_pary], co koliduje z twoim '$PARA_A'"
            _wynik=0
            break
        fi
    done

    P_task_id=$_s_id;      P_owner=$_s_owner
    P_approved_base=$_s_base; P_worktree=$_s_wt
    P_branch=$_s_branch;   P_mode=$_s_mode
    P_scope=$_s_scope;     P_shared_files=$_s_shared
    P_status=$_s_status;   P_dependencies=$_s_dep
    P_created_at=$_s_created; P_updated_at=$_s_updated
    _plik=$_s_plik

    return $_wynik
}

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

    format: 2
    task_id: <id>
    owner: <kto prowadzi>
    approved_base: <zatwierdzony commit bazowy>
    worktree: <KROTKA NAZWA worktree, np. allegro-v2 — NIE sciezka absolutna>
    branch: <galaz albo literal DETACHED>
    mode: READ-ONLY | WRITE
    scope: <LISTA SCIEZEK rozdzielona spacja, albo "none">
    shared_files: <WYLACZNIE pliki z listy CLAUDE.md 1a, ta sama gramatyka>
    status: CLAIMED | RUNNING | PAUSED | RELEASED
    dependencies: <zaleznosci albo "none">
    created_at: <UTC ISO-8601>
    updated_at: <UTC ISO-8601>

FORMAT 2 (QR-C) nadal odczytuje wpisy `format: 1`, wiec starych wpisow NIE
trzeba kasowac. `update` na wpisie `format: 1` migruje go do `2` i wtedy
wymaga, by `scope` i `shared_files` mialy gramatyke sciezkowa.

GRAMATYKA SCIEZKI: relatywna wobec roota repo, separator "/", segmenty
ze znakow A-Za-z0-9._- , bez "/" na poczatku, bez ".." i ".", bez spacji
w nazwie (spacja jest separatorem listy). Koncowy "/" jest dozwolony
i nie zmienia znaczenia.

OBOK TEGO KATALOGU zyje plik `canonical_ref` — jedna linia z refem bazy
kanonicznej, ustawiana RECZNIE przez koordynatora. Czyta go wylacznie
`scripts/registry/task_guard.sh`. Brak pliku = guard odmawia; guard NIGDY
nie zgaduje, ktora galaz jest kanoniczna.

Plik czyta sie zwyklym `cat`. Narzedzie NIE jest potrzebne do odczytu stanu —
i to jest celowe: rejestr ma byc czytelny takze w worktree, ktore nie ma tego
skryptu na swojej galezi.

`status` opisuje STAN ROSZCZENIA SESJI, nie stan dostarczenia z docs/00.
Tokeny sa celowo inne niz `DONE` / `BLOCKED` / `PLANNED` i NIE WOLNO ich
przenosic miedzy osiami.

`mode` jest DEKLARACJA. Od QR-D `register` i `update` odmawiaja przy kolizji
WRITE <-> WRITE, ale wylacznie na podstawie deklaracji. Pusta kolumna `mode`
NIE JEST dowodem, ze nikt nie pisze do bazy — produkcyjny job na hostingu nie
ma sesji ani repozytorium i nigdy sie tu nie pojawi.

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
# Format FAKTYCZNIE odczytany z wpisu. Potrzebny wolajacemu, bo od `format: 2`
# nie kazda kontrola stosuje sie do kazdego formatu — gramatyka sciezkowa
# obowiazuje wpisy `2`, a wpisow `1` nie wolno nia oceniac wstecz.
WCZYTAJ_FORMAT=""
wczytaj_wpis() {
    _plik=$1
    WCZYTAJ_NIEZNANE=""
    WCZYTAJ_FORMAT=""
    _widziany_format=""

    # ZEROWANIE WSZYSTKICH `P_*` — od QR-D warunek konieczny poprawnosci,
    # nie higiena. Do QR-D funkcje wolano RAZ na wpis, wiec brak zerowania
    # nie mial konsekwencji. Od QR-D `sprawdz_kolizje_ownership` wola ja
    # W PETLI po cudzych wpisach, a wtedy wpis pozbawiony pola dziedziczy
    # wartosc POPRZEDNIKA: wpis bez `mode:` dostawal cudze `READ-ONLY`
    # i byl POMIJANY, a przy pustej petli — `WRITE` wolajacego, przez co
    # komunikat przypisywal mu tryb, ktorego nie deklaruje.
    # Guardowe `wczytaj()` zeruje `W_*` z tego samego powodu.
    #
    # BEZPIECZNE dla `update`: blok `update` zapisuje wartosci z argv
    # do `_n_*` PRZED wywolaniem tej funkcji i odtwarza je po niej.
    P_task_id=""; P_owner=""; P_approved_base=""; P_worktree=""; P_branch=""
    P_mode=""; P_scope=""; P_shared_files=""; P_status=""; P_dependencies=""
    P_created_at=""; P_updated_at=""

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

    sprawdz_z_listy "$_widziany_format" "$FORMATY_ODCZYT" || return 3
    WCZYTAJ_FORMAT=$_widziany_format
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

    # Gramatyka sciezkowa. Stoi TU, a nie w `sprawdz_wartosc`, bo dotyczy
    # dokladnie dwoch pol — pozostale osiem nadal przyjmuje zwykly tekst.
    #
    # Komunikat MUSI wymieniac przypadek migracji, inaczej `update` na wpisie
    # sprzed QR-C odmawia w sposob diagnostycznie slepy: wolajacy nie podal
    # `--scope`, wiec nie spodziewa sie bledu w polu, ktorego nie tknal.
    sprawdz_sciezki "$P_scope" \
        || odmowa "niepoprawna wartosc pola scope: '$P_scope' — oczekiwana lista sciezek rozdzielona spacja albo literal 'none' (segmenty: A-Za-z0-9._- ; bez '/' na poczatku, bez '..', bez spacji w nazwie). Jesli aktualizujesz wpis sprzed QR-C (format 1), jego opisowy scope trzeba podac na nowo przez --scope"
    sprawdz_sciezki "$P_shared_files" \
        || odmowa "niepoprawna wartosc pola shared_files: '$P_shared_files' — oczekiwana lista sciezek rozdzielona spacja albo literal 'none'. Jesli aktualizujesz wpis sprzed QR-C (format 1), podaj wartosc na nowo przez --shared-files"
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
                   # Gramatyka sciezkowa WYLACZNIE dla `format: 2`. Bez tego
                   # `list` mowilby "zdrowy" o wpisie, ktorego `update`
                   # nie przyjmie i ktorego guard nie policzy — czyli dokladnie
                   # ten rozjazd narzedzi, ktory ten blok mial zamknac.
                   # Wpisow `format: 1` NIE oceniamy ta regula wstecz: ich
                   # kontrakt jej nie obejmowal.
                   if [ "$WCZYTAJ_FORMAT" = 2 ]; then
                       sprawdz_sciezki "$P_scope" \
                           || _niespojne="$_niespojne zla-sciezka:scope"
                       sprawdz_sciezki "$P_shared_files" \
                           || _niespojne="$_niespojne zla-sciezka:shared_files"
                   fi
                   if [ -n "$_niespojne" ]; then
                       _uszkodzone=$((_uszkodzone + 1))
                       printf '%s\t?NIESPOJNY:%s\t-\t-\t-\t-\t-\n' \
                           "$(bezpieczny "$_nazwa_pliku")" "$(bezpieczny "$_niespojne")"
                   else
                       printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\n' \
                           "$P_task_id" "$P_status" "$P_mode" "$P_owner" \
                           "$P_branch" "$P_worktree" "$(bezpieczny "$P_updated_at")"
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

        # NOWY CLAIM POWSTAJE JAKO AKTYWNY. `RELEASED` sluzy do ODDANIA
        # istniejacego roszczenia przez `update` — nie da sie oddac zakresu,
        # ktory dopiero sie deklaruje.
        #
        # Bez tej bramy `register --status RELEASED` tworzyl wpis MIMO kolizji
        # (zmierzone: rc=0, `mode: WRITE`, kolidujacy `scope`), bo
        # `sprawdz_kolizje_ownership` wychodzi na nieaktywnym WLASNYM statusie.
        # Ten wyjatek jest potrzebny WYLACZNIE sciezce `update`; przyznany
        # obu, dawal wpis mylacy w `list`. Ownershipu tak nie zdobywasz —
        # podniesienie do RUNNING jest lapane — ale kontrakt stanow
        # z `CLAUDE.md` punkt 2 (CLAIMED -> RUNNING -> PAUSED / RELEASED)
        # nie przewiduje claimu POWSTAJACEGO jako nieaktywny.
        sprawdz_z_listy "$P_status" "$STATUSY_AKTYWNE" \
            || odmowa "polecenie 'register' wymaga statusu AKTYWNEGO (dozwolone: $STATUSY_AKTYWNE), a dostalo '$(bezpieczny "$P_status")'.
  Nowy claim powstaje jako aktywny. Status '$P_status' oddaje istniejace
  roszczenie i ustawia sie go przez 'update --task-id <ID> --status $P_status'."

        przygotuj_katalog
        # SEKCJA KRYTYCZNA: skan cudzych wpisow, decyzja o kolizji i zajecie
        # nazwy musza byc atomowe WOBEC INNYCH REJESTRACJI. Zamek obejmuje
        # wszystkie trzy; `set -C` nizej chroni tylko trzecia z nich.
        zajmij_zamek
        _plik="$KAT_TASKI/$P_task_id.task"
        [ ! -e "$_plik" ] || odmowa "task juz zarejestrowany: $P_task_id"
        if sprawdz_kolizje_ownership; then
            odmowa "KOLIZJA OWNERSHIPU — $KOLIZJA_POWOD.
  Wpis NIE POWSTAL. Nie obchodz tej odmowy zmiana \`task_id\`, zawezeniem
  deklarowanego \`scope\` ponizej faktycznego zakresu, ZWOLNIENIEM ALBO ZAWEZENIEM
  CUDZEGO WPISU, ani POMINIECIEM REJESTRACJI — wlasciwa reakcja jest
  synchronizacja z koordynatorem (CLAUDE.md punkt 4)."
        fi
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

        # SEKCJA KRYTYCZNA obejmuje odczyt wpisu, decyzje o kolizji i zapis.
        # Bez tego `update` podnoszacy `mode` do WRITE mogl przejsc rownolegle
        # z cudza rejestracja, czyli bramka bylaby omijalna dwoma poleceniami
        # zamiast jednego.
        przygotuj_katalog
        zajmij_zamek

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
            3) odmowa "wpis $_plik jest pusty, urwany albo w nieobslugiwanym formacie (obslugiwane do odczytu: $FORMATY_ODCZYT; zapis idzie zawsze w $FORMAT) — napraw albo usun go recznie" ;;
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

        # Kolizje liczymy na WYNIKOWYM wpisie, nie na tym z dysku — inaczej
        # podniesienie `mode` do WRITE albo poszerzenie `scope` przechodziloby
        # bez kontroli.
        if sprawdz_kolizje_ownership; then
            odmowa "KOLIZJA OWNERSHIPU po tej zmianie — $KOLIZJA_POWOD.
  Wpis NIE ZOSTAL zmieniony. Nie obchodz tej odmowy zawezeniem deklarowanego
  \`scope\` ponizej faktycznego zakresu, ZWOLNIENIEM ALBO ZAWEZENIEM CUDZEGO
  WPISU, ani POMINIECIEM REJESTRACJI — wlasciwa reakcja jest synchronizacja
  z koordynatorem (CLAUDE.md punkt 4)."
        fi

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
