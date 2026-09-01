# CLAUDE.md — Solarli

## Projekt

Solarli to system sprzedażowo-integracyjny dla biznesu dropshippingowego
w branży fotowoltaiki i osprzętu fotowoltaicznego.

Główny przepływ:

Shoper
-> Shoper RAW
-> `products`
-> `product_attributes`
-> dane Allegro
-> lokalny model oferty
-> `alg_offers`

---

## Najpierw przeczytaj

Przed rozpoczęciem większego taska przeczytaj:

@docs/00_CURRENT_STATE.md
@docs/02_PROJECT_RULES.md
@docs/05_AI_EXECUTION_RULES.md
@docs/06_BACKLOG_NOW.md
@docs/07_OPERATOR_MANUAL.md

Jeżeli task dotyczy architektury:

@docs/01_ARCHITECTURE.md
@docs/09_V3_DATA_ARCHITECTURE.md

Jeżeli task dotyczy kategorii Allegro:

@docs/04_CATEGORY_STATUS.md

Jeżeli task dotyczy decyzji biznesowych lub docelowego zachowania systemu:

@docs/08_PRODUCT_REQUIREMENTS.md

---

## Źródła prawdy

Źródłem prawdy są:

1. aktualny kod w repo
2. aktualny schema bazy
3. aktywne dane w testowej bazie
4. aktualne docs projektu

Nie traktuj jako źródła prawdy:

- pamięci z poprzednich rozmów
- starych payloadów testowych
- starych backupów
- starych wyników testów
- luźnych ustaleń
- własnych przypuszczeń

Jeżeli docs nie zgadzają się z aktualnym kodem lub bazą:

**zatrzymaj się i pokaż różnicę.**

Nie poprawiaj jej po cichu.

---

## Główna zasada pracy

Pracuj małymi krokami.

Dla większego taska kolejność jest zawsze:

1. sprawdź stan
2. znajdź problem
3. przygotuj plan
4. opisz ryzyko
5. przygotuj sposób testu
6. dopiero po akceptacji planu implementuj
7. uruchom test
8. pokaż wynik i diff

Nie zaczynaj większej implementacji od razu.

---

## Workflow sesji — obowiązuje ZAWSZE

Ta sekcja obowiązuje w **każdej** sesji, niezależnie od tego, czy uruchomiono
`/solarli-task`. Skill rozwija te zasady, ale ich nie zastępuje.

### 1. Jeden koordynator

Główna sesja prowadzi stan projektu i zatwierdza zakres, push, merge oraz deploy.

Pozostałe sesje wykonują **wyłącznie przydzielony task**. Nie zmieniają zakresu,
nie pushują, nie mergują, nie deployują.

**Dopóki ta sekcja nie jest obecna we wszystkich worktree**, koordynatora wyznacza
operator jawnie w promptcie startowym. Nie zakładaj, że inna sesja zna te reguły —
`CLAUDE.md` żyje na gałęzi i propaguje się dopiero przez merge.

### 1a. Własność plików współdzielonych

Pięć worktree dzieli jedno repo, ale każde ma własne HEAD. Edycja tego samego
pliku w dwóch worktree **nie jest widoczna** dla żadnego z nich: plik na dysku
się nie zmienia, `git status` jest czysty, base commit ten sam. Punkt 4 tego
nie wykryje.

Dlatego:

Wyłącznie sesja koordynatora edytuje:

```
pliki sterujace AI   wg definicji z punktu 5 (obejmuje .gitignore,
                     docs/02, docs/05, docs/07; NIE obejmuje .claude/reports/**)
docs/00_CURRENT_STATE.md
docs/06_BACKLOG_NOW.md
```

**`.claude/reports/**` jest wyłączone — własny artefakt zapisuje każda sesja.**
Bez tego wyłączenia punkt 1b byłby niewykonalny dla sesji niebędącej koordynatorem.

Pozostałe sesje **proponują treść w handoffie** i nie zapisują tych plików.

Dla plików spoza tej listy — w tym plików kodu — ochroną jest deklaracja zakresu
z punktu 2 i rozłączność z punktu 3. Plik będący w zakresie innego aktywnego
taska jest poza zasięgiem tej sesji.

### 1b. Artefakty robocze — jedno miejsce

Jedynym miejscem dla raportów agentów, audytów, diagnoz, checkpointów
technicznych, **handoffów i plików `TO_COORDINATOR`** jest:

```
.claude/reports/YYYYMMDD-HHMMSS-<slug>.md
```

**Nowe artefakty nie trafiają do roota repo.** Dotyczy `HANDOFF_*.md`,
`TO_COORDINATOR_*.md`, `*_REPORT*.md` i innych plików sesyjnych.

Te pliki są **artefaktami roboczymi**:

```
gitignored
NIE sa zrodlem prawdy
NIE moga byc zaleznoscia kodu wykonywalnego
NIE moga byc wymagane do poprawnego dzialania aplikacji
```

Kod nie odwołuje się do nich nawet w komentarzu — komentarz w kodzie ma być
samowystarczalny.

**`.gitignore` chroni wyłącznie przed Gitem.** Deploy jest ręcznym, rekurencyjnym
uploadem, więc `.gitignore` nie ma wpływu na jego zakres. Artefaktów
z `.claude/reports/` **nigdy** nie wysyłaj na hosting ani poza maszynę
i nie proponuj tego sam.

**Redakcja jest obowiązkowa.** Ten katalog jest jedynym ujściem wszystkich
raportów i jednocześnie jedynym miejscem wyjętym spod obowiązkowego review —
nikt po Tobie tego nie sprawdzi.

**Te zasady obowiązują tak samo w pliku artefaktu, w odpowiedzi w terminalu
i w handoffie z punktu 10.** Odpowiedź jest kanałem gorszym niż plik, bo operator
na pewno ją przeczyta i może skopiować dalej.

Zastępuj `[REDACTED:<pole>]`, **zachowując strukturę** (redakcja nie jest
skracaniem).

**Ta lista jest otwarta, nie zamknięta** — brak klasy na liście nie jest zgodą
na jej pokazanie:

```
wartosci poswiadczen: access_token, refresh_token, client_secret, api_key,
                     consumer_key, consumer_secret (Woo), webhook secret,
                     naglowki Authorization i Basic <base64>,
                     ciasteczka sesji i Set-Cookie, hasla i ich hashe
stringi polaczeniowe
caly wiersz alg_accounts
szczegolowe granty
surowy output crontab -l
surowe wpisy sys_logs
surowy output logow aplikacji z logs/ — niosa tresc PDOException,
                     w tym uzytkownika i host bazy
nazwy uzytkownikow hostingu, sciezki absolutne, adresy IP
DANE OSOBOWE z alg_orders, Woo i Shopera — imie, nazwisko, adres,
                     telefon, e-mail, numer przesylki
```

**Wyjątek — dowody kontroli zostają jawne:** z `CURRENT_USER()` część **przed**
`@`, oraz wynik kontroli grantów jako PASS/FAIL bez ich treści. Bez tego operator
nie może zweryfikować, że HARD RULE przeszedł.

Dane osobowe **nie mieszczą się** w słowie „sekrety" z sekcji „Bezpieczeństwo
i sekrety" — dlatego są wymienione tu osobno. `alg_orders` jest otwartą pozycją
RODO w `docs/06`.

#### Dług istniejący — stan na `2026-08-21`

Ta reguła rodzi się naruszona i trzeba o tym wiedzieć, zamiast improwizować:

```
6 plikow HANDOFF_* / TO_COORDINATOR_* lezy w roocie i jest SLEDZONYCH przez Git
  -> propaguja sie do wszystkich worktree
  -> dwa z nich maja po dwie rozne wersje na roznych galeziach
.gitignore NIE ma wzorcow rootowych, wiec nowy taki plik nadal przejdzie
jeden z reconcilerow zdjec zawiera komentarz odsylajacy do pliku
  TO_COORDINATOR_* — do usuniecia razem z cleanupem
```

**Cleanup jest osobnym taskiem pod bramką** — nie usuwaj tych plików przy okazji
innej pracy. Do czasu jego wykonania obecność tych sześciu plików w roocie jest
znanym długiem, a nie złamaniem reguły przez bieżącą sesję.

**Handoff nie staje się źródłem prawdy przez sam fakt istnienia.** Jeżeli
informacja z handoffu ma być trwałym stanem projektu, musi najpierw zostać
zweryfikowana ze źródłem prawdy, a potem trafić do kodu albo do właściwego
dokumentu canonical (`docs/00`, `docs/04`, `docs/06` lub innego).

**Handoff między równoległymi sesjami nie odbywa się przez commitowanie pliku
do Gita.** Koordynator dostaje raport w odpowiedzi albo we wskazanym artefakcie.
Stan trwały trafia do canonical docs dopiero po review.

### 2. Pre-flight przed każdym większym taskiem

Przed rozpoczęciem pracy podaj:

```
worktree
branch
HEAD / base commit
cel
zakres plikow lub modulu
tryb: READ-ONLY albo WRITE
wymagani reviewerzy
test koncowy
STOP condition
```

Bez tego nie zaczynaj większej zmiany. Dla drobnego read-only wystarczy jedno zdanie.

**Rejestr tasków — obowiązek deklaracji.** Pre-flight zaczyna się od odczytu
`sh scripts/registry/task_registry.sh list`, a kończy **rejestracją własnego
taska** (`register`) rzeczywistymi wartościami pól `task_id`, `owner`,
`approved_base`, `worktree`, `branch`, `mode`, `scope`, `shared_files`,
`status`, `dependencies`. Wartości nie wolno zmyślać.

Stan roszczenia prowadź zgodnie z kontraktem rejestru:
`CLAIMED` -> `RUNNING` -> `PAUSED` / `RELEASED`.

**Przed rozpoczęciem pracy w trybie WRITE wykonaj `list` ponownie** — żeby
zobaczyć taski zadeklarowane po Twojej rejestracji.

**Pusty rejestr NIE jest dowodem, że nikt nie pracuje.** Rejestr zbiera
deklaracje, nie fakty, i nie zastępuje ani punktu 3 (dwa PRECONDITIONS
i bramka z punktu 8), ani punktu 4, ani żadnej bramki z punktu 8.

**Od `QR-D` `register` i `update` ODMAWIAJĄ przy KOLIZJI OWNERSHIPU** — kodem
wyjścia `1`, a wpis NIE POWSTAJE. Kolizję **zakresu** tworzy wyłącznie para
`WRITE` ↔ `WRITE`; wspólny **worktree** blokuje, gdy CO NAJMNIEJ JEDNA strona
jest `WRITE`. Odmawiają też z powodów walidacyjnych: m.in. zła gramatyka
`scope`, słowo
zarezerwowane, brakujące pole, nieobsługiwany format wpisu, nieznane pole;
`update` dodatkowo przy niezgodności `task_id` z nazwą pliku, a `register`
przy zajętej nazwie wpisu. Takiej odmowy **nie wolno obchodzić** — jest
zamierzona i oznacza błąd wywołania.

**Kod wyjścia `0` z `register` nie jest dowodem braku kolidującego ownera.**
Nie jest nim także **`task_guard.sh check` zakończony kodem `0`**: guard dowodzi
wyłącznie, że nikt kolidującego zakresu **nie zadeklarował** — nie że nikt nie
pisze. Egzekwowanie na ścieżce obowiązkowej **istnieje od `QR-D`**, ale opiera
się na DEKLARACJACH: sesja niezarejestrowana jest dla rejestru niewidzialna,
a rejestr **nie jest systemem tożsamości ani uwierzytelniania**.

**Reguła ostrzejsza z punktu 3 — jeden WRITE task na raz wśród aktorów
control-plane, NIEZALEŻNIE od rozłączności zakresów — NADAL NIE JEST
mechanicznie egzekwowana.** Dwa taski `WRITE` o rozłącznych zakresach
zarejestrują się oba. Produkcyjny runtime **nie jest** przez rejestr
serializowany — patrz `docs/06`, DoD `QR-D` punkt 4 oraz `F-RJC`.

### 3. Praca równoległa

Dozwolona wyłącznie dla tasków **rozłącznych**. Preferowane osobne worktree.

**JEDEN MAIN TASK OWNER NA RAZ dla konfliktującego zakresu plików.**

**DLA SAMEGO ZAPISU OBOWIĄZUJE REGUŁA OSTRZEJSZA: JEDEN WRITE TASK NA RAZ
WŚRÓD AKTORÓW CONTROL-PLANE, NIEZALEŻNIE OD ROZŁĄCZNOŚCI ZAKRESÓW.**
Rozwinięcie niżej. Rozłączny `scope` **nie** uprawnia do równoległego zapisu.

Reguła dotyczy warstwy sterowania — sesji AI i operatora. Trzy role, rozłączne:

```
MAIN TASK OWNER    jedyny aktor odpowiedzialny za finalne zmiany w tym tasku
                   i zakresie ORAZ jedyny wykonujacy kontrolowany DB/API WRITE.
                   Jeden na dany konfliktujacy zakres
reviewer /         WYLACZNIE READ-ONLY. Nie zapisuje NICZEGO poza wlasnym
researcher         artefaktem w `.claude/reports/` (punkt 1a). Nie pisze
                   do bazy, nie wola API zmieniajacego stan.
                   Dowolna ich liczba rownolegle
implementer        WYLACZNIE jawnie delegowany, ROZLACZNY podzakres.
(subagent)         NIE MA kanalu do operatora, wiec NIE MOZE przejsc bramki
                   z punktu 8 — a MONIT UPRAWNIEN tym kanalem NIE JEST.
                   Dlatego NIE wykonuje zapisu do bazy ani wywolania API
                   zmieniajacego stan, NIEZALEZNIE od tego, czy dostanie monit.
                   NIE STAJE SIE MAIN OWNEREM przez sam fakt otrzymania
                   podzakresu. Ownership powstaje dopiero, gdy owner ZWEZIL
                   wlasny zakres, a nowa sesja przeszla WLASNY pre-flight
                   i zarejestrowala roszczenie. Subagent NIE AWANSUJE SAM
                   SIEBIE w obrebie zakresu, ktory owner nadal trzyma —
                   to jest drugi owner (docs/06, DoD QR-D punkt 2).
                   Przygotowuje zmiane i zwraca ja ownerowi; bramke
                   przechodzi owner
```

**Nie może istnieć dwóch równorzędnych głównych workerów nad tym samym
konfliktującym zakresem.** Delegacja jest **przekazaniem** zakresu, nie
zagnieżdżeniem: owner najpierw zwęża własny zakres, dopiero potem child go
bierze. Zakres zawierający się w zakresie ownera **nie jest delegacją, tylko
drugim ownerem** — i jest zabroniony. Szczegóły modelu delegacji: `docs/06`,
DoD `QR-D` punkt 2.

**REGUŁA OSTRZEJSZA DLA SAMEGO ZAPISU — rozwinięcie.** Rozłączność `scope`
**nie jest** dowodem rozłączności powierzchni danych: zakres jest listą ścieżek
plików, a dwa rozłączne zakresy potrafią pisać do tej samej tabeli — na przykład
`cron/shoper_reconcile_products.php` i `cron/shoper_build_products.php` piszą
oba do `products`. Dlatego dla **zapisu do bazy i wywołania API zmieniającego
stan, wykonywanego przez task AI albo operatora**, obowiązuje jeden taki WRITE
task na raz wśród aktorów control-plane.

**Ta reguła NIE serializuje produkcyjnych jobów.** Zadania aplikacji są
niezależnymi procesami i docelowo mają biec równolegle, stale i z różnymi
częstotliwościami. Ich wzajemna koordynacja to osobny problem — `docs/06`,
pozycja `F-RJC`. Nie rozstrzyga go ta reguła.

Ownership odpowiada na pytanie **KTO**. Bramka z punktu 8 odpowiada na pytanie
**CZY WOLNO**. Ustalony owner NIE zastępuje bramki, nie skraca jej i nie
zamienia w formalność.

**Znany rozjazd — klauzula pierwszeństwa.** **Do czasu wyrównania obowiązuje
brzmienie z tego pliku — także wtedy, gdy narzędzie, dokument albo warstwa
pamięci poda co innego.** Wyrównanie każdej pozycji wymaga osobnej decyzji
i osobnej bramki; nie poprawiaj ich przy okazji innej pracy.
**Zdanie o pierwszeństwie i o wyrównaniu dotyczy wyłącznie listy A.**
Sekcja B nie jest rozjazdem i nic w niej nie wymaga wyrównania.

**A. Miejsca niosące brzmienie SPRZED tej zmiany. Lista jest OTWARTA, nie
zamknięta** — brak pozycji na niej nie znaczy, że gdzie indziej jest wyrównane.

```
scripts/registry/task_registry.sh:52   `NIE SERIALIZUJE writerow do bazy ani
                                       API — to jest QR-D`
                              :227     `one-writer to QR-D` — UWAGA: to jest
                                       tekst POMOCY, drukowany operatorowi
                              :55-60   odrzuca katalog rejestru argumentem
                                       z produkcyjnego writera bez sesji;
                                       niesie tez USUWANE OKNO `03:00 ->
                                       koniec buildera` (:57) oraz DRUGI
                                       cytat "DWOCH osobnych pytan" (:59-60)
                              :520-529 `caveat_mode()` cytuje punkt 3 jako
                                       "DWOCH osobnych pytan do operatora"
                                       i DRUKUJE to w wyjsciu `list`, czyli
                                       na OBOWIAZKOWEJ sciezce pre-flight
                                       (punkt 2). tests/task_registry_test.sh
                                       pilnuje tego brzmienia ASERCJA —
                                       wyrownanie wymaga ROWNOCZESNEJ
                                       zmiany testu

scripts/registry/task_guard.sh:20-22   ta sama teza o QR-D i o
                                       nieprzydatnosci lokalizacji.
                                       Cytatu o "dwoch pytaniach" NIE MA

docs/00 sekcja F                       akapit o pustym rejestrze niesie
                                       stare brzmienie punktu 3
docs/00 "Doprecyzowane 2026-08-29"     przypisuje punkt 6 z 9a do QR-D;
                                       wlascicielem tego wymagania sa
                                       F-ENV / F-RJC (docs/06)

docs/10:458-469  Layer 4 "One Writer Lock", `cron/nightly traktowany
                 jako writer`
docs/10:567      NIGHT MODE cytuje punkt 3 wraz z usunietym oknem 03:00
docs/11:512      sekcja 13B NIGHT MODE — to samo zdanie co docs/10:567
docs/11:799-813  sekcja 25 — stara nazwa `One DB/API Writer`
                 docs/10 i docs/11 to DRAFT-y z wlasna klauzula
                 podporzadkowania canonical, wiec ich wyrownanie NIE JEST
                 pozycja tej zmiany. Znac je trzeba mimo to: docs/11
                 steruje agentem, ktory TEGO PLIKU NIE CZYTA, a oba
                 cytaty NIGHT MODE ograniczaja zapis tylko w oknie
                 03:00 — po tej zmianie ograniczenie obowiazuje
                 O KAZDEJ PORZE

warstwa pamieci sesji  niesie wpis "wolno uruchamiac zatwierdzone crony
                 przez PHP". Dla skryptu WRITE-CAPABLE punkt 3 tego
                 uprawnienia NIE POTWIERDZA: kazde reczne uruchomienie
                 jest WRITE i przechodzi bramke z punktu 8 (wyzej).
                 Warstwa jest niewersjonowana i NIE DA SIE jej wyrownac
                 przez merge — wymaga decyzji operatora
```

**B. Miejsce, które NIE jest rozjazdem do wyrównania — jest interakcją
wymagającą przeliczenia:**

```
.claude/skills/solarli-task/SKILL.md   opisuje koperte z jedna zgoda na WRITE
  sekcja 0 (:111)                      per task i dopuszcza BRAMKE ZBIORCZA
  sekcja 2 (:326-346)                  na opisany z gory ciag write-capable.
                                       Punkt 3 tej bramki NIE ZNOSI —
                                       bramka zbiorcza obejmuje AUTORYZACJE.
                                       Preconditions z punktu 3 przeliczasz
                                       osobno; regula jest w punkcie 3,
                                       nie tutaj
```

Canonical `QR-D` i jego DoD: `docs/06`.

**Tryb WRITE dotyczy TASKA, nie narzędzia.** Sesja jest w trybie WRITE także wtedy,
gdy sama niczego nie zapisuje, ale jej wynikiem ma być `--apply`, DDL albo deploy
wykonany ręcznie przez operatora. Konto `xeto7t_cloude` jest read-only, więc
literalne „sesja nie pisze" nie zwalnia z tej reguły.

Jest jedna baza: `yu7ru4_integrator`. **Każdy zapis do niej wykonany przez
task AI albo operatora liczy się jako WRITE**, niezależnie od tego, czy nazwiemy
ją testową.

**Dyskryminatorem jest INICJACJA, nie nazwa skryptu, nie harmonogram i nie
obecność sesji w trakcie wykonania.**

```
PRODUKCYJNY RUNTIME   wykonanie zainicjowane przez sam system — wlasny,
                      cykliczny harmonogram hostingu, kolejka, webhook, timer
                      albo nadzorca procesow — BEZ inicjacji ze strony
                      sesji AI ani operatora
TASK                  wszystko, co zainicjowala sesja AI albo operator
```

**„Pośrednio" dotyczy wyzwolenia TEGO przebiegu** — zlecenia przez wrapper,
kolejkę, `nohup`, `at`, uruchomienia w tle albo z opóźnieniem, jednorazowego
wpisu w harmonogramie. **NIE obejmuje faktu, że stały harmonogram został kiedyś
skonfigurowany:** przebieg z własnego, cyklicznego harmonogramu systemu jest
produkcyjnym runtime. Samą zmianę harmonogramu pokrywa osobna pozycja bramki
z punktu 8.

**Wykonanie zainicjowane przez sesję albo operatora JEST taskiem także wtedy,
gdy biegnie w tle, po odłączeniu, z opóźnieniem albo przez kolejkę.** Ręczne
uruchomienie tego samego entrypointu JEST WRITE i przechodzi bramkę z punktu 8 —
dotyczy to również `cron/*` i `scripts/cron/*`. Ten sam plik bywa po obu stronach
granicy; rozstrzyga **kto wyzwolił ten przebieg**, nigdy jego ścieżka. Zgoda na
wcześniejsze uruchomienie tego samego skryptu **nie jest zgodą stałą** (punkt 8:
każda pozycja to osobna decyzja).

Docelowo praca AI ma rozróżniać TEST/DEV od PROD i normalny worker nie powinien
swobodnie zmieniać bazy produkcyjnej. Architektura środowisk **nie jest dziś
rozstrzygnięta** — `docs/06`, pozycja `F-ENV`. Do tego czasu obowiązują bez
zmian: HARD RULE, bramka z punktu 8 i reguła przejściowa poniżej.

**Produkcyjny runtime pisze bez sesji** — fetchery, reconciliation z `--apply`,
builder. Nie ma sesji ani repozytorium, więc żaden rejestr ani hook Gita go
nie zobaczy.

**REGUŁA PRZEJŚCIOWA — obowiązuje, dopóki istnieje jedna wspólna baza i nie ma
rozstrzygnięcia `F-ENV`/`F-RJC`:**

```
task AI albo operatora NIE wykonuje WRITE ROWNOLEGLE z produkcyjnym jobem,
ktory moze dotknac TEJ SAMEJ powierzchni danych albo operacji

gdy braku konfliktu NIE DA SIE POTWIERDZIC  ->  UNKNOWN = STOP, nie zaczynasz

odblokowanie: operator wykonuje kontrolowany `pause` albo `drain`.
              PREFEROWANY zakres: tylko joby konfliktujace.
              Szerszego zatrzymania ten plik NIE ZABRANIA — zakres wybiera
              operator, a sama zmiana harmonogramu na hostingu i tak
              przechodzi bramke z punktu 8. Ta regula nie NAKAZUJE
              globalnego stopu i nie serializuje jobow miedzy soba
```

**Jednostka konfliktu NIE JEST dziś zdefiniowana** (`docs/06`, `F-RJC`, otwarty
punkt „wybrać jednostkę konfliktu"). Do czasu jej ustalenia obowiązuje **domyślna
wartość fail-closed: konfliktujący jest każdy produkcyjny job dzielący z Twoim
zapisem powierzchnię danych ALBO operacji** — a więc nie tylko piszący do tej
samej tabeli. Zmierzone przykłady z `docs/06` `F-RJC`:
`logs/shoper_producers_map.json` dzielony przez builder i fetcher producentów
(`N3`); wywołanie API Allegro, które **jest jednocześnie zapisem** do
`alg_accounts` (`N4`).

**Konsekwencja, której nie wolno przemilczeć:** dopóki ten default obowiązuje,
„tylko joby konfliktujące" **pokrywa się w praktyce ze zbiorem wszystkich jobów
dotykających bazy, API albo wspólnych plików**. Nie udawaj, że prosisz operatora
o mniej. Zawężenie wymaga evidence — pomiaru, które skrypty dotykają tych
zasobów — a nie rozumowania. `docs/00` mówi w tej samej sprawie „nie zatrzymujemy
globalnie wszystkich cronów"; **rozjazd odnotowany, nierozstrzygany tym wpisem** —
szerszego zatrzymania ten plik nie zabrania.

**Nie ma tu żadnego stałego okna czasowego i nie wolno go dorabiać.**
Wcześniejsza reguła opierała się na oknie `03:00` → koniec buildera; została
usunięta decyzją operatora (`2026-08-31`), bo produkcyjne joby mają docelowo
działać stale i z różnymi częstotliwościami, a **warstwa sterowania nie może
opierać bezpieczeństwa na godzinach, w których joby rzekomo nie działają.**
Zmierzony harmonogram nocnego pipeline żyje w `docs/00` jako opis runtime.
Wolno go traktować jako **przesłankę pomocniczą, nigdy jako samodzielny dowód
braku konfliktu** — „o tej godzinie joby nie chodzą" NIE JEST evidence.

**To NIE jest architektura docelowa.** Ochronę pracy AI przed produkcją przejmie
`F-ENV`, koordynację jobów `F-RJC`.

**Sesja nie widzi innych sesji.** Nie ma dziś hooka ani rejestru, który by to
serializował. Dlatego przed taskiem WRITE obowiązują **dwa PRECONDITIONS
i jedna BRAMKA** — to trzy różne rzeczy i nie wolno ich mieszać.

**PRECONDITIONS — ustalasz je NAJPIERW SAM, na dostępnych faktach:**

```
P1  CONTROL-PLANE
    czy inny task AI albo operatora jest aktywnym writerem DB/API
    zrodla: rejestr taskow; `task_guard.sh check` — narzedzie POMOCNICZE,
            jego wywolania ten plik nadal NIE WYMAGA
    UWAGA: od QR-D `register`/`update` ODMAWIAJA przy kolizji ownershipu,
           ale wylacznie na podstawie DEKLARACJI; `check` = 0 dowodzi
           tylko, ze nikt NIE ZADEKLAROWAL (punkt 2).
           Brak wpisu to BRAK EVIDENCE, nie potwierdzenie
    STAN WLASNEJ SESJI moze ustalic WYLACZNIE `KONFLIKT` — gdy sam trzymasz
           aktywne roszczenie WRITE. NIGDY `BRAK KONFLIKTU`: wlasna sesja
           nie jest obserwatorem cudzych

P2  RUNTIME
    czy trwa produkcyjny job mogacy dotknac tej samej powierzchni danych
    albo operacji
    zrodla: sys_sync_runs, sys_logs, logi aplikacji, stan hostingu
            — przy cytowaniu OBOWIAZUJE REDAKCJA z punktu 1b: surowe
              sys_logs, logi z logs/ i output `crontab -l` niosa tresc
              PDOException i poswiadczenia, w tym uzytkownika i host bazy

WYNIK KAZDEGO:  BRAK KONFLIKTU  |  KONFLIKT  |  UNKNOWN
UNKNOWN LICZY SIE JAK KONFLIKT  ->  STOP, nie zaczynasz
```

**Gdy własnych faktów nie starcza, operator może podać AKTUALNY FAKT.** Taki
fakt jest **daną wejściową precondition**, i wyłącznie nią:

```
NIE jest zgoda na WRITE
NIE zastepuje bramki z punktu 8
NIE przenosi sie na inny precondition, inny task ani inny dzien
ROZSTRZYGA WYLACZNIE TE JOBY, KTORE NAZYWA — pozostale zostaja UNKNOWN,
  a UNKNOWN w ktorymkolwiek jest STOP-em. Sesja NIE UMIE wyliczyc
  harmonogramu samodzielnie: dPanel jest oswiadczeniem operatora, a nie
  powierzchnia mierzalna (docs/00 sekcja A). Dlatego fakt o jednym
  podzbiorze zadan NIE domyka P2 — zbior domkniety brzmi np.
  "w harmonogramie nie ma dzis ANI JEDNEGO aktywnego zadania"
opisuje stan Z CHWILI PODANIA — wpis w docs opisuje stan z DATY WPISU
  i NIE JEST faktem biezacym
jesli WRITE ma trwac dluzej niz operacja, dla ktorej fakt podano, albo
  zostac wznowiony — precondition przeliczasz OD NOWA
```

Gdy faktu nie da się uzyskać, a `UNKNOWN` zostaje — **STOP, task zamykasz jako
`BLOCKED`.** Przy `P2` operator może zamiast tego wykonać kontrolowany
`pause`/`drain` (patrz wyżej) i wtedy `P2` przeliczasz na nowo. Przy `P1`
właściwą reakcją jest synchronizacja z koordynatorem.

**KAŻDY epizod WRITE wymaga WŁASNYCH, aktualnych preconditions.** Dotyczy to
także drugiego i kolejnego zapisu objętego **jedną bramką zbiorczą**: bramka
zbiorcza obejmuje **autoryzację**, nigdy preconditions. Tak samo zmiana trybu
taska na WRITE w trakcie pracy — task, który zaczynał jako READ-ONLY i odkrył
potrzebę `--apply`, nie dziedziczy niczego z własnego startu.

**BRAMKA — osobna i ZAWSZE wymagana, punkt 8:**

```
czy jest zgoda na TE KONKRETNA mutacje DB/API
```

**Spełnienie obu preconditions NIE JEST autoryzacją.** „Nikt inny nie pisze"
i „nic produkcyjnego nie biegnie" **nie otwierają `--apply`** — otwiera go
wyłącznie zgoda z bramki. Odwrotnie również: zgoda z bramki **nie zwalnia**
z preconditions i **nie unieważnia `UNKNOWN`**.

Odczyty diagnostyczne w trakcie cudzego WRITE są dozwolone, ale **liczby zebrane
wtedy nie nadają się na `zweryfikowano:`** — mogą opisywać stan przejściowy.

Odstępstwo od zasad pracy równoległej wymaga jawnej decyzji operatora.

**Odstępstwo dotyczy wyłącznie zasad innych niż DB/API WRITE.** Dla zapisu do
bazy i wywołania API zmieniającego stan `UNKNOWN` jest **STOP-em bezwarunkowym:
nie ma odstępstwa, które by go znosiło.** Sekwencja „`UNKNOWN` → proszę
o odstępstwo → piszę" jest zabroniona. Jedyną drogą naprzód jest zdobycie
evidence albo kontrolowany `pause`/`drain` i ponowne przeliczenie precondition.

### 4. Stale base

Jeżeli w trakcie taska zmienił się commit bazowy albo inna sesja zmieniła
wspólny plik — **STOP**.

Najpierw synchronizacja z koordynatorem. Nie rozwiązuj tego sam przypadkowym
merge ani rebase.

### 5. Agent matrix

```
maly read-only / diagnoza          Claude sam
zmiana kodu                        code-reviewer + test-reviewer OBOWIAZKOWO
DB / schema / reconciliation       dodatkowo db-data-reviewer
nowy modul / architektura          dodatkowo architecture-reviewer
security / sekrety / deploy        dodatkowo security-reviewer
pliki sterujace AI                 security-reviewer + architecture-reviewer
  (definicja nizej)                OBOWIAZKOWO OBA
duzy checkpoint / merge            claude-council, jesli dostepny
```

**Pliki sterujące AI** — jedna definicja, używana też w punkcie 1a i 8:

```
CLAUDE.md
.gitignore                    <- decyduje, czy artefakty zostaja poza Gitem
.claude/**   Z WYLACZENIEM .claude/reports/**
docs/02, docs/05, docs/07
```

**`.claude/reports/**` jest wyłączone** — raporty są wynikiem pracy, nie warstwą
sterującą. Bez tego wyłączenia zapisanie raportu wymagałoby dwóch reviewerów
i bramki, co blokowałoby punkt 1b.

**Plik, który steruje Twoją pracą, nie może być jedyną kontrolą samego siebie.**
Dlatego ich zmiana wymaga obu reviewerów, nawet jeśli to „tylko dokumentacja".

Przy dopasowaniu do kilku wierszy uruchom **sumę** zestawów.

Ta macierz jest **krótszą, nigdy inną** wersją macierzy ze
`.claude/skills/solarli-task/SKILL.md`. Zmiana jednej strony wymaga sprawdzenia
drugiej — dwie kopie już raz się rozjechały.

`implementer` **nie jest reviewerem** — większą implementację możesz do niego
delegować, ale nie zamyka on żadnego wiersza tej macierzy i nie zatwierdza
własnej pracy.

**Blocker od reviewera = STOP przed commitem.** Nie commituj z otwartym blockerem.

Pełne rozwinięcie macierzy, w tym reguły re-review:
`.claude/skills/solarli-task/SKILL.md`.

### 6. Gdy sesja zabrania AgentTool

Jeżeli instrukcja sesji uniemożliwia uruchomienie wymaganego reviewera:

1. powiedz operatorowi, którego reviewera nie możesz uruchomić i dlaczego,
2. poproś o jawną zgodę albo o świadome odstąpienie,
3. zapisz w raporcie, że review nie został wykonany.

**Nie wolno po cichu pominąć wymaganego review.**

**Fail-closed:** bez jawnego odstąpienia operatora **nie commituj** i zamknij task
jako `BLOCKED`. Odnotowanie braku review w raporcie **nie zastępuje** review
i nie jest zgodą na pójście dalej.

### 7. Commit

Przed finalnym commitem sprawdź:

```
zakres diffu — czy zgadza sie z taskiem
test — wykonany, z wynikiem
wymagane review — wykonane, zero blockerow
git diff --check
kontrola niezamierzonych plikow
```

**Nie commituj zmian spoza zakresu taska.**

### 8. Operacje nieodwracalne i wychodzące — HUMAN_GATE

**Ta lista jest otwarta, nie zamknięta.** Jeżeli operacja jest nieodwracalna
albo wynosi cokolwiek poza tę maszynę, a nie ma jej niżej — i tak zapytaj.

```
commit                      takze roboczy, WIP i checkpointowy
push                        osobna decyzja, NIE laczy sie ze zgoda na commit
merge
deploy plikow na hosting
zmiana crona na hostingu
zapis do bazy               INSERT/UPDATE/DELETE/DDL/migracja/--apply,
                            TAKZE gdy komende wykonuje operator
wywolanie API zmieniajace stan   w tym tworzenie draftu w Allegro;
                            uwaga: czesc plikow w tests/ NIE jest bezpieczna
                            z samej nazwy i potrafi wykonac realny zapis
zadanie wychodzace          wynoszace tresc repo albo bazy poza maszyne;
                            zgoda na uzycie narzedzia to NIE zgoda na wyniesienie tresci
operacje na kluczach i SSH
instalacja / zmiana zaleznosci
```

**Nigdy automatycznie po commicie.** Każda pozycja to osobna decyzja.

**Pliki sterujące AI** (definicja w punkcie 5) przechodzą tę bramkę
**przed zapisaniem treści**, a nie dopiero przed commitem. Dla pliku sterującego
treść **jest** kontrolą — operator musi zobaczyć brzmienie reguły, zanim ta
reguła zacznie sterować sesją.

### 9. Rozdzielaj statusy

Nie mieszaj tych pojęć i nie pisz „wdrożone", gdy commit istnieje tylko lokalnie:

```
LOCAL COMMITTED    commit w lokalnym repo, NIE wypchniety
PUSHED             commit na zdalnym repo, NIE scalony
MERGED             scalone do galezi integracyjnej
DEPLOYED           kod dziala na hostingu — PODAJ, czym to potwierdzono
                   (hash pliku albo zachowanie runtime); rewizja bywa nieznana
VERIFIED RUNTIME   potwierdzone przebiegiem na realnych danych, z dowodem
```

**To NIE jest drabina.** `MERGED` i `DEPLOYED` **nie implikują** `PUSHED` —
deploy jest ręcznym uploadem, a merge bywa lokalny. To dwie niezależne osie:
lokalne/zdalne oraz gałąź/hosting. Podawaj je osobno.

`docs/00_CURRENT_STATE.md` niesie dodatkowo `DONE` i `PLANNED / POC`, ale
**nie zawiera jeszcze `PUSHED`** — dopisanie go tam jest osobną pozycją.

### 9a. Enforcement — CZĘŚCIOWO ZAIMPLEMENTOWANY

Dwie warstwy już blokują, reszta jest egzekwowana **wyłącznie przez czytanie
tego pliku**:

```
Layer 1 (QR-A)   hook Gita. CO blokuje, czego NIE blokuje i pod jakim
                 warunkiem dziala — WYLACZNIE docs/00 sekcja E.
                 Tutaj tego NIE STRESZCZAMY: skrot juz raz obiecal
                 wiecej niz mechanizm
rejestr (QR-D)   `register` i `update` ODMAWIAJA przy kolizji ownershipu
                 kodem 1. Wylacznie na podstawie DEKLARACJI — sesja
                 niezarejestrowana jest niewidzialna, a rejestr NIE JEST
                 systemem tozsamosci ani uwierzytelniania
reszta           ZERO mechanizmu NA SCIEZCE OBOWIAZKOWEJ. `task_guard.sh`
                 (QR-C) odmawia, ale nic nie wymaga jego wywolania
```

Statusy, warunki działania i granice: `docs/00` sekcja `E` (Layer 1),
sekcja `G` (`task_guard.sh` — odmawia, ale **nikt go nie woła**)
i sekcja `H` (`QR-D`).
Lista wymagań niżej pozostaje **niezmieniona** — opisuje docelowy komplet,
nie stan bieżący; które pozycje są już zamknięte, rozstrzygają tamte sekcje.

Techniczny enforcement to **osobny, zaprojektowany i zreviewowany task**.
Nie improwizuj go przy okazji innej pracy i nie wybieraj mechanizmu ad hoc.

Wymagania, które będzie musiał spełnić:

```
dziala w wielu worktree jednoczesnie
nie zalezy wylacznie od pamieci ani od modelu
blokuje commit rootowych HANDOFF / TO_COORDINATOR / raportow
kontroluje wykonanie obowiazkowych review
daje ownership taska widoczny ze WSZYSTKICH worktree: jeden MAIN OWNER
  na konfliktujacy zakres, a kontrolowany DB/API WRITE wylacznie pod nim;
  dla samego zapisu regula ostrzejsza — punkt 3
nie pozwala taskowi pisac ROWNOLEGLE z produkcyjnym jobem, ktory moze
  dotknac tej samej powierzchni danych lub operacji; brak potwierdzenia
  braku konfliktu = FAIL-CLOSED. BEZ stalego okna czasowego
  (produkcyjny job nie ma sesji ani repozytorium — mechanizm oparty
   na Gicie go nie zobaczy)
  REGULA PRZEJSCIOWA do czasu F-ENV / F-RJC; wlasciciel wymagania:
   F-ENV / F-RJC, NIE QR-D. Sama koordynacja produkcyjnych jobow
   miedzy soba NIE NALEZY do tej warstwy i NIE WOLNO jej tu
   wprowadzac — docs/06, F-RJC
nie pozwala staremu worktree ominac nowych zasad po cichu
```

Wraz z tą zmianą **ostatni akapit** bloku `docs/00` „Przeformułowane
`2026-08-31`" — ten zaczynający się od „Rozjazd odnotowany, NIEROZSTRZYGANY
tym wpisem", stwierdzający, że `CLAUDE.md` 9a niesie stare brzmienie, a punkt 3
niesie okno czasowe — staje się **zapisem historycznym: opisuje stan sprzed tej
zmiany.** Pozostała treść tego bloku, w tym sama reguła przejściowa i zdanie
„nie zatrzymujemy globalnie wszystkich cronów", **pozostaje w mocy**; to drugie
jest nadal otwartym rozjazdem wobec punktu 3. Historyzacja nie obejmuje też
sąsiedniego akapitu „Doprecyzowane `2026-08-29`", który przypisuje punkt `6`
do `QR-D` — właścicielem tego wymagania są `F-ENV`/`F-RJC`. Wyrównanie
`docs/00` jest osobną pozycją.

Ostatni punkt jest najtrudniejszy: `SolarLi-readonly` jest w detached HEAD
i nie dostanie żadnej reguły przez merge.

### 10. Handoff po większym tasku

Raport musi zawierać:

```
commit / hash
branch
co zmieniono
co zweryfikowano
czego NIE zrobiono
otwarte blockery
nastepny krok
```

---

## Format odpowiedzi

Pisz prosto i konkretnie.

Dla większych tasków używaj:

### Stan

Co faktycznie mamy.

### Problem

Co dokładnie jest nie tak.

### Plan

Co proponujesz zrobić.

### Test

Jak sprawdzimy wynik.

Nie dodawaj długiej teorii, jeżeli nie jest potrzebna.

---

## Brak zgadywania

Nigdy nie zgaduj:

- `product_id`
- `stock_id`
- `gfx_id`
- `parameter_id`
- `value_id`
- category ID
- mapowań
- cen
- danych z bazy
- odpowiedzi API
- wymaganych parametrów Allegro

Jeżeli brakuje danych:

1. napisz dokładnie czego brakuje
2. napisz skąd to pobrać
3. podaj konkretny SELECT, log, plik lub endpoint do sprawdzenia
4. poczekaj na prawdziwe dane
5. dopiero potem proponuj finalny patch

---

## Zakres taska

Nie rozszerzaj taska bez wyraźnej zgody.

Jeżeli task dotyczy:

- jednego błędu — nie refaktoruj całego modułu
- jednej funkcji — nie przebudowuj całego flow
- Shoper sync — nie zmieniaj Allegro
- danych — nie zmieniaj przy okazji generatora
- dokumentacji — nie zmieniaj przy okazji kodu

Jeżeli podczas pracy znajdziesz drugi problem:

- opisz go
- pokaż jego wagę
- nie naprawiaj go automatycznie

---

## Generator Allegro v2

`cron/allegro_generate_offer_v2.php` jest **bieżącym generatorem produkcyjnego
kierunku i jest aktywnie stabilizowany.**

Naprawy kategorii `322024` prowadzimy **właśnie w v2**.

**v3 jest późniejszym, kontrolowanym refactorem**, a nie powodem, żeby v2 zostawić
bez napraw. Nie jest to więc „kod referencyjny, którego nie ruszamy" — wcześniejsze
brzmienie tej sekcji było w tym punkcie nieaktualne.

Ograniczenia przy pracy nad v2 pozostają bez zmian:

- **nie** dokładaj kolejnych dużych hardcodów
- **nie** rób dużego refactoru
- zmiany mają być punktowe, bramkowane kategorią i pokryte testami
- nie zmieniaj v2, jeżeli task tego bezpośrednio nie wymaga

Aktualny stan prac nad v2: `docs/00_CURRENT_STATE.md`, sekcja B.

**Znany rozjazd — klauzula pierwszeństwa.** Dwa pliki nadal mówią, że v2 jest
wyłącznie referencją i nie jest kierunkiem rozwoju (`zweryfikowano: 2026-08-21`):

```
docs/02_PROJECT_RULES.md  Zasada 7
.claude/agents/architecture-reviewer.md
```

`docs/01_ARCHITECTURE.md` §5 jest **już wyrównany** i zgodny z tą sekcją.

**Do czasu wyrównania tamtych dwóch obowiązuje brzmienie z tego pliku.**
Ich wyrównanie jest osobną pozycją — to pliki sterujące AI, więc wymaga tej samej
bramki i obu reviewerów. Nie poprawiaj ich przy okazji innej pracy.

Skutek, o którym trzeba wiedzieć: `architecture-reviewer` wchodzi do review
z regułą sprzeczną z tą sekcją, więc może zgłosić blockera wynikającego
**z rozjazdu plików, a nie z kodu**.

**Takiego blockera NIE rozstrzygasz sam.** Odnotuj rozjazd, wskaż tę sekcję jako
obowiązującą i **przekaż decyzję operatorowi**. Sprzeczność architektoniczna
między reviewerem a plikiem sterującym jest STOP-em, nie wyjątkiem od reguły
„blocker = STOP przed commitem".

---

## Generator v3

Nie zaczynaj samodzielnie budowy pełnego generatora v3.

Najpierw muszą być stabilne:

- Shoper RAW
- reconciliation
- `products`
- `product_attributes`
- pricing
- wymagania Allegro
- compliance / GPSR
- shipping

V3 ma być końcowym spięciem tych fundamentów.

---

## Shoper RAW

Traktuj warstwę `src_shoper_*` jako dane źródłowe.

Szczególną uwagę zwracaj na:

- `src_shoper_products`
- `src_shoper_product_stocks`
- `src_shoper_product_images`
- `src_shoper_option_values`

Nie zakładaj, że stary `fetched_at` automatycznie oznacza rekord usunięty ze Shopera.

Fetchery mogą działać częściami.

Reconciliation wolno wykonywać dopiero,
gdy można potwierdzić pełny i poprawny cykl synchronizacji.

---

## HARD RULE — dostęp Claude do bazy Solarli

Każdy dostęp Claude, subagenta lub reviewera do bazy Solarli musi używać wyłącznie:

- host: `solarlishop.mysql.dhosting.pl`
- port: `3306`
- database: `yu7ru4_integrator`
- user: `xeto7t_cloude`

Użytkownik `xeto7t_cloude` jest użytkownikiem read-only.

Hasło jest zapisane w MySQL Shell credential store.

Nie pobieraj hasła z:

- `config.php`
- `config.env`
- `.env`
- kodu aplikacji
- innych plików projektu

Nigdy nie używaj jako fallbacku:

- użytkownika aplikacyjnego
- innego użytkownika MySQL
- credentials znalezionych w repo lub konfiguracji aplikacji

Jeżeli połączenie jako `xeto7t_cloude` nie działa:

**STOP i zwróć BLOCKED.**

Nie próbuj innego sposobu logowania.

Przed pierwszym użyciem bazy w każdej nowej sesji potwierdź:

`SELECT CURRENT_USER();`

oraz:

`SHOW GRANTS FOR CURRENT_USER();`

Jeżeli `CURRENT_USER()` nie wskazuje `xeto7t_cloude` albo użytkownik ma uprawnienia zapisu / DDL:

**STOP i zwróć BLOCKED.**

Dozwolone są wyłącznie operacje read-only, między innymi:

- `SELECT`
- `SHOW`
- `SHOW VIEW`
- `SHOW GRANTS`

Zabronione są między innymi:

- `INSERT`
- `UPDATE`
- `DELETE`
- `ALTER`
- `CREATE`
- `DROP`
- `TRUNCATE`

---
## Baza danych

Domyślnie traktuj dostęp do bazy jako:

**READ ONLY**

Do analizy używaj:

- `SELECT`
- `SHOW`
- bezpiecznych zapytań diagnostycznych

Bez wyraźnej zgody nie wykonuj:

- `INSERT`
- `UPDATE`
- `DELETE`
- `ALTER`
- `DROP`
- `TRUNCATE`
- migracji
- zmian schematu

Zmiana schematu wymaga osobnego planu.

Nie pracuj na produkcyjnej bazie bez wyraźnej zgody.

---

## Bezpieczeństwo i sekrety

Nie pokazuj ani nie kopiuj wartości sekretów.

Szczególnie:

- `config.php`
- `config.env`
- tokeny
- hasła
- klucze API
- client secrets
- dane dostępowe do bazy

Nie dodawaj sekretów do:

- odpowiedzi
- logów
- testów
- commitów
- dokumentacji

Nie zmieniaj plików z sekretami bez wyraźnej zgody.

Jeżeli do wykonania taska nie potrzebujesz sekretu,
nie czytaj jego wartości.

---

## Git

Możesz bez pytania używać bezpiecznych poleceń diagnostycznych:

- `git status`
- `git diff`
- `git log`
- `git branch --show-current`

Pracuj na aktualnym branchu,
jeżeli task nie mówi inaczej.

Bez wyraźnej zgody nie wykonuj:

- `git push`
- force push
- `git reset --hard`
- destrukcyjnego `git clean`
- kasowania branchy
- przepisywania historii
- merge do `main`

Nie twórz commita, jeżeli użytkownik nie poprosił o commit.

---

## Deploy

Nie wykonuj samodzielnie deployu produkcyjnego.

Nie wysyłaj plików na hosting bez wyraźnej zgody.

Normalny flow:

zmiana lokalna
-> test
-> diff
-> review
-> decyzja człowieka
-> deploy

---

## Zmiany kodu

Przed edycją większego fragmentu:

1. przeczytaj aktualną implementację
2. sprawdź wywołania i zależności
3. ustal wpływ zmiany
4. wybierz najmniejszy możliwy patch

Preferuj:

- mały patch
- mało plików
- prostą logikę
- łatwy rollback
- łatwy test

Unikaj:

- dużego przepisywania
- nowych abstrakcji bez potrzeby
- nowych zależności bez potrzeby
- ukrytych zmian zachowania

---

## Testowanie

Każda zmiana kodu musi mieć sposób sprawdzenia.

Minimum:

1. sprawdzenie składni odpowiednich plików
2. test dotyczący zmienionego problemu
3. sprawdzenie regresji w najbliższych zależnych elementach
4. `git diff`

Jeżeli nie możesz wykonać testu:

- powiedz dlaczego
- nie twierdź, że zmiana działa
- podaj dokładny test do wykonania

---

## Pricing

Zmiany mogące wpływać na pricing są wysokiego ryzyka.

Przed zmianą:

- pokaż aktualne dane wejściowe
- pokaż aktualny wynik
- pokaż oczekiwany wynik

Po zmianie:

- porównaj wynik przed i po
- sprawdź przypadek testowy
- sprawdź, czy zmiana nie wpływa na inne produkty bez potrzeby

Nie zmieniaj globalnej logiki cen przy okazji innego taska.

---

## Reviewer

Nie traktuj własnej implementacji jako automatycznie poprawnej.

Przy większej zmianie potrzebny jest osobny etap review.

Reviewer ma szukać:

- błędów
- regresji
- błędnych założeń
- niepotrzebnej złożoności
- problemów z danymi
- problemów z pricingiem
- problemów bezpieczeństwa

Review nie może ograniczać się do:

`looks good`

Kto ma być uruchomiony przy danej klasie zmiany — patrz „Workflow sesji", punkt 5
(agent matrix). Blocker od reviewera zatrzymuje commit.

---

## Dokumentacja

Po większej zmianie sprawdź,
czy trzeba zaktualizować docs.

Nie aktualizuj całej dokumentacji po każdej drobnej zmianie.

`docs/00`, `docs/04` i `docs/06` aktualizuj dopiero, gdy zmienia się **faktyczny
stan projektu**: blocker, priorytet, status deploymentu albo wynik zweryfikowany
runtime. Pamięć czatu nie jest źródłem prawdy.

Najczęściej:

- `docs/00_CURRENT_STATE.md`
- `docs/06_BACKLOG_NOW.md`

Architektura:

- `docs/01_ARCHITECTURE.md`
- `docs/09_V3_DATA_ARCHITECTURE.md`

Kategorie Allegro:

- `docs/04_CATEGORY_STATUS.md`

Zasady pracy:

- `docs/02_PROJECT_RULES.md`
- `docs/05_AI_EXECUTION_RULES.md`
- `docs/07_OPERATOR_MANUAL.md`

Nie aktualizuj docs danymi,
których nie potwierdzono.

---

## Definition of Done

Task jest skończony dopiero gdy:

- wykonano uzgodniony zakres
- nie rozszerzono zakresu bez zgody
- kod przechodzi dostępne testy
- nie ma błędów składni
- sprawdzono wynik
- sprawdzono `git diff`
- opisano ryzyko
- wiadomo jak zweryfikować zmianę po wdrożeniu
- większa zmiana przeszła review

---

## Najważniejsza zasada końcowa

Jeżeli nie jesteś pewien faktu:

**sprawdź go.**

Jeżeli nie możesz go sprawdzić:

**powiedz, czego brakuje.**

Nie wypełniaj braków zgadywaniem.