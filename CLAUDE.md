# CLAUDE.md — Solarli (PROJECT ADAPTER)

Zasady generyczne (prawda, zakres, kontekst, uprawnienia, routing modeli,
helperzy zewnętrzni) żyją w GLOBAL briefie `~/.claude/CLAUDE.md` i skillach
`task-preflight`, `review-generic`, `helper-codex`, `helper-antigravity`.
Ten plik niesie wyłącznie politykę i domenę Solarli i może te zasady tylko
zaostrzać.

## Projekt

Solarli to system sprzedażowo-integracyjny dla dropshippingu w fotowoltaice.

Główny przepływ: Shoper -> Shoper RAW (`src_shoper_*`) -> `products`
-> `product_attributes` -> dane Allegro -> lokalny model oferty -> `alg_offers`.

Zasady projektu obowiązujące w każdym tasku:

@docs/02_PROJECT_RULES.md

---

## Źródła prawdy

Źródłem prawdy są wyłącznie: aktualny kod w repo, aktualny schema bazy,
aktywne dane w testowej bazie, aktualne docs projektu.

Nie są źródłem prawdy: pamięć z poprzednich rozmów, stare payloady, backupy,
stare wyniki testów, luźne ustalenia, własne przypuszczenia, artefakty
w `.claude/reports/`.

**Jeżeli docs nie zgadzają się z kodem lub bazą: zatrzymaj się i pokaż różnicę.
Nie poprawiaj jej po cichu.**

---

## Routing kontekstu — co czytać i kiedy

Docs canonical NIE są ładowane automatycznie. Czytasz je **na żądanie**,
według klasy taska, i **wymieniasz przeczytane pliki w pre-flight**.
Brak wymaganego doc dla klasy taska = `UNKNOWN` w pre-flight = STOP.

```
klasa taska                         przeczytaj PRZED planem
kazdy task                          docs/00: naglowek "Gdzie jestesmy dzisiaj"
                                    + sekcja modulu, ktorego dotyczy task
zmiana kodu cron/ lib/ scripts/     docs/00 sekcja A (Shoper) albo B (Allegro);
                                    docs/06: pozycja dotyczaca taska
architektura / nowy modul / lib     docs/01_ARCHITECTURE.md,
                                    docs/09_V3_DATA_ARCHITECTURE.md
kategorie Allegro / generator v2    docs/04_CATEGORY_STATUS.md, docs/00 sekcje C-D
decyzje biznesowe / docelowe        docs/08_PRODUCT_REQUIREMENTS.md
  zachowanie systemu
DB / schema / reconciliation /      docs/00 sekcja A, docs/06 sekcja FUNDAMENT
  pricing / stock
pliki sterujace AI (definicja       docs/02, docs/05_AI_EXECUTION_RULES.md,
  w punkcie 5)                      docs/07_OPERATOR_MANUAL.md — w calosci
backlog / stan projektu / handoff   docs/00 i docs/06 w calosci (koordynator)
enforcement legacy (rejestr, guard, docs/00 sekcje E-H
  Layer 1, QR-*)
kolejka QR-, FROZEN, Q8-Q12,        docs/06 sekcja MASTER
  lista rozjazdow docs vs CLAUDE.md
```

Reguła procesu: **jeden task = jeden cel**. Docs czytasz do zakresu taska,
nie „na wszelki wypadek". Reviewer dostaje w briefie diff, listę zmienionych
plików, bezpośrednie zależności i **fragmenty** docs, nie całe pliki.

---

## Workflow sesji — obowiązuje ZAWSZE

### 1. Jeden koordynator

Główna sesja prowadzi stan projektu i zatwierdza zakres, push, merge i deploy.
Pozostałe sesje wykonują wyłącznie przydzielony task: nie zmieniają zakresu,
nie pushują, nie mergują, nie deployują. Koordynatora wyznacza operator
w promptcie startowym.

### 1a. Własność plików współdzielonych

Edycja tego samego pliku w dwóch worktree jest niewidoczna dla żadnego z nich.
Dlatego **wyłącznie koordynator** edytuje:

```
pliki sterujace AI (definicja w punkcie 5; obejmuje .gitignore,
                    docs/02, docs/05, docs/07; NIE obejmuje .claude/reports/**)
docs/00_CURRENT_STATE.md
docs/06_BACKLOG_NOW.md
```

Pozostałe sesje proponują treść w handoffie. Dla innych plików ochroną jest
deklaracja zakresu (punkt 2) i rozłączność (punkt 3).

### 1b. Artefakty robocze i REDAKCJA

Jedyne miejsce dla raportów, audytów, diagnoz, checkpointów, handoffów
i plików `TO_COORDINATOR`: `.claude/reports/YYYYMMDD-HHMMSS-<slug>.md`.
Nic nowego do roota repo. Artefakty są gitignored, **nie są źródłem prawdy,
nie mogą być zależnością kodu** i nigdy nie wychodzą poza tę maszynę
(`.gitignore` nie chroni deployu).

**Redakcja jest obowiązkowa** w artefakcie, w odpowiedzi i w handoffie.
Zastępuj `[REDACTED:<pole>]` zachowując strukturę. Lista jest **otwarta**:

```
wartosci poswiadczen: access_token, refresh_token, client_secret, api_key,
    consumer_key, consumer_secret, webhook secret, naglowki Authorization
    i Basic <base64>, ciasteczka sesji i Set-Cookie, hasla i ich hashe
stringi polaczeniowe; caly wiersz alg_accounts; szczegolowe granty
surowy output crontab -l; surowe wpisy sys_logs; surowe logi z logs/
nazwy uzytkownikow hostingu, sciezki absolutne, adresy IP
DANE OSOBOWE z alg_orders, Woo i Shopera (imie, nazwisko, adres, telefon,
    e-mail, numer przesylki)
```

Wyjątek — dowody kontroli zostają jawne: z `CURRENT_USER()` część **przed** `@`
oraz wynik kontroli grantów jako PASS/FAIL bez treści.

Handoff nie staje się źródłem prawdy przez sam fakt istnienia — trwały stan
trafia do kodu albo canonical docs dopiero po weryfikacji i review.

### 2. Pre-flight przed każdym większym taskiem

Przed pracą podaj: `worktree`, `branch`, `HEAD / base commit` (wg GLOBAL
`task-preflight`), `cel`, `zakres plików`, `tryb READ-ONLY / WRITE`,
`wymagani reviewerzy`, `test końcowy`, `STOP condition`, **`docs przeczytane`**
(z tabeli routingu). Dla drobnego read-only wystarczy jedno zdanie.

**Rejestr tasków jest obowiązkowy:** pre-flight zaczyna się od
`sh scripts/registry/task_registry.sh list`, a kończy `register` z prawdziwymi
wartościami pól. Stan roszczenia: `CLAIMED -> RUNNING -> PAUSED / RELEASED`.
Przed pracą w trybie WRITE wykonaj `list` ponownie. `register`/`update`
odmawiają przy kolizji ownershipu (kod 1) — odmowy **nie wolno obchodzić**.
Pusty rejestr i kod 0 **nie są dowodem**, że nikt nie pracuje: rejestr zbiera
deklaracje, nie fakty. Szczegóły i granice: docs/00 sekcje F-H.

### 3. Praca równoległa, ownership i WRITE

Praca równoległa dozwolona wyłącznie dla tasków rozłącznych; preferowane
osobne worktree. **Jeden MAIN TASK OWNER na konfliktujący zakres.** Role:

```
MAIN TASK OWNER   jedyny odpowiedzialny za finalne zmiany w zakresie i JEDYNY
                  wykonujacy kontrolowany DB/API WRITE
reviewer          WYLACZNIE READ-ONLY; zapisuje tylko wlasny artefakt 1b
implementer       jawnie delegowany, ROZLACZNY podzakres; NIE wykonuje zapisu
(subagent)        do bazy ani API zmieniajacego stan (nie ma kanalu do
                  operatora, wiec nie przechodzi bramki 8); nie awansuje sam
                  siebie na ownera
```

Delegacja jest **przekazaniem** zwężonego zakresu, nie zagnieżdżeniem.

**Tryb WRITE dotyczy TASKA, nie narzędzia.** Sesja jest WRITE także wtedy,
gdy wynikiem ma być `--apply`, DDL albo deploy wykonany ręcznie przez operatora.
Jest jedna baza `yu7ru4_integrator`; **każdy zapis do niej przez task AI albo
operatora liczy się jako WRITE**. Dyskryminatorem jest **INICJACJA**: przebieg
z własnego harmonogramu hostingu = produkcyjny runtime; wszystko zainicjowane
przez sesję albo operatora (także w tle, przez `nohup`, kolejkę, `at`) = task
i przechodzi bramkę 8. Ręczne uruchomienie `cron/*` i `scripts/cron/*` JEST WRITE.

**REGUŁA OSTRZEJSZA DLA ZAPISU:** jeden WRITE task DB/API na raz wśród aktorów
control-plane, **niezależnie od rozłączności zakresów** — dwa rozłączne zakresy
plików potrafią pisać do tej samej tabeli.

**REGUŁA PRZEJŚCIOWA (do F-ENV / F-RJC):** task nie wykonuje WRITE równolegle
z produkcyjnym jobem mogącym dotknąć tej samej powierzchni danych albo operacji.
Gdy braku konfliktu nie da się potwierdzić — **UNKNOWN = STOP**. Odblokowanie:
kontrolowany `pause`/`drain` przez operatora. **Nie ma stałego okna czasowego
i nie wolno go dorabiać.** Domyślnie konfliktujący jest każdy job dzielący
z zapisem powierzchnię danych ALBO operacji (wywołanie API Allegro jest też
zapisem do `alg_accounts`).

**Przed każdym epizodem WRITE — dwa PRECONDITIONS i jedna BRAMKA:**

```
P1  CONTROL-PLANE  czy inny task AI albo operatora jest aktywnym writerem
                   DB/API (rejestr; `task_guard.sh check` pomocniczo);
                   wlasna sesja moze ustalic wylacznie KONFLIKT, nigdy
                   BRAK KONFLIKTU
P2  RUNTIME        czy trwa produkcyjny job na tej samej powierzchni
                   (sys_sync_runs, sys_logs, logi, stan hostingu — z redakcja 1b)
WYNIK: BRAK KONFLIKTU | KONFLIKT | UNKNOWN.   UNKNOWN = KONFLIKT = STOP
BRAMKA (punkt 8): zgoda na TE KONKRETNA mutacje DB/API — osobna i zawsze
```

Fakt podany przez operatora jest **daną wejściową precondition**, nie zgodą,
rozstrzyga wyłącznie nazwane joby i opisuje chwilę podania. Spełnione
preconditions **nie są** autoryzacją; zgoda z bramki **nie unieważnia** UNKNOWN.
Każdy epizod WRITE, także drugi pod bramką zbiorczą, wymaga własnych
preconditions. Dla WRITE nie istnieje odstępstwo znoszące UNKNOWN.

Odczyty diagnostyczne w trakcie cudzego WRITE są dozwolone, ale liczby zebrane
wtedy nie nadają się na `zweryfikowano:`, bo mogą opisywać stan przejściowy.

Znane rozjazdy narzędzi, docs i pamięci wobec tego pliku są zapisane w docs/06
sekcja MASTER; **do czasu wyrównania obowiązuje brzmienie tego pliku**, także
gdy narzędzie, dokument albo warstwa pamięci poda co innego.

### 4. Stale base

Jeżeli w trakcie taska zmienił się commit bazowy albo inna sesja zmieniła
wspólny plik — **STOP** i synchronizacja z koordynatorem. Bez przypadkowego
merge ani rebase.

### 5. Agent matrix i pliki sterujące AI

```
maly read-only / diagnoza          Claude sam
zmiana kodu                        code-reviewer + test-reviewer OBOWIAZKOWO
DB / schema / reconciliation       dodatkowo db-data-reviewer
nowy modul / architektura          dodatkowo architecture-reviewer
security / sekrety / deploy        dodatkowo security-reviewer
pliki sterujace AI                 security-reviewer + architecture-reviewer OBA
duzy checkpoint / merge            claude-council, jesli dostepny
```

**Pliki sterujące AI:** `CLAUDE.md`, `.gitignore`, `.claude/**` z wyłączeniem
`.claude/reports/**`, `docs/02`, `docs/05`, `docs/07`. Plik, który steruje
Twoją pracą, nie może być jedyną kontrolą samego siebie. Przy dopasowaniu
do kilku wierszy uruchom sumę zestawów. `implementer` nie jest reviewerem.
**Blocker od reviewera = STOP przed commitem.** Pełna macierz i re-review:
`.claude/skills/solarli-task/SKILL.md`.

### 6. Gdy sesja nie może uruchomić wymaganego reviewera

Powiedz operatorowi którego i dlaczego, poproś o zgodę albo świadome
odstąpienie, zapisz brak review w raporcie. **Fail-closed:** bez jawnego
odstąpienia nie commituj, zamknij task jako `BLOCKED`.

### 7. Commit

Przed finalnym commitem: zakres diffu zgodny z taskiem; test wykonany
z wynikiem; wymagane review bez blockerów; `git diff --check`; kontrola
niezamierzonych plików. Nie commituj zmian spoza zakresu taska.

### 8. Operacje nieodwracalne i wychodzące — HUMAN_GATE

**Lista otwarta.** Jeżeli operacja jest nieodwracalna albo wynosi cokolwiek
poza tę maszynę, a nie ma jej niżej — i tak zapytaj.

```
commit                      takze roboczy, WIP i checkpointowy
push                        osobna decyzja, NIE laczy sie ze zgoda na commit
merge
deploy plikow na hosting
zmiana crona na hostingu
zapis do bazy               INSERT/UPDATE/DELETE/DDL/migracja/--apply,
                            TAKZE gdy komende wykonuje operator
wywolanie API zmieniajace stan   w tym tworzenie draftu w Allegro; czesc
                            plikow w tests/ NIE jest bezpieczna z nazwy
zadanie wychodzace          wynoszace tresc repo albo bazy poza maszyne;
                            zgoda na narzedzie to NIE zgoda na wyniesienie tresci
operacje na kluczach i SSH
instalacja / zmiana zaleznosci
```

**Nigdy automatycznie po commicie.** Każda pozycja to osobna decyzja.
**Pliki sterujące AI przechodzą tę bramkę PRZED zapisaniem treści** — operator
musi zobaczyć brzmienie reguły, zanim zacznie ona sterować sesją.

### 9. Statusy — rozdzielaj

```
LOCAL COMMITTED    commit lokalny, NIE wypchniety
PUSHED             na zdalnym repo, NIE scalony
MERGED             scalone do galezi integracyjnej
DEPLOYED           dziala na hostingu — PODAJ, czym potwierdzono
VERIFIED RUNTIME   potwierdzone przebiegiem na realnych danych, z dowodem
```

To nie jest drabina: `MERGED` i `DEPLOYED` nie implikują `PUSHED`. Nie pisz
„wdrożone", gdy commit istnieje tylko lokalnie.

### 9a. Enforcement

Mechanicznie egzekwowane są dziś: Layer 1 (hooki Gita) i odmowa rejestru
przy kolizji ownershipu. Reszta jest egzekwowana przez czytanie tego pliku.
Status, granice i wymagania docelowe: docs/00 sekcje E-H, docs/06 sekcja MASTER.
Nie improwizuj enforcementu przy okazji innej pracy.

### 10. Handoff po większym tasku

Raport zawiera: commit / hash, branch, co zmieniono, co zweryfikowano, czego
NIE zrobiono, otwarte blockery, następny krok.

---

## Format odpowiedzi

Pisz prosto i konkretnie. Dla większych tasków: **Stan** (co mamy),
**Problem** (co jest nie tak), **Plan** (co proponujesz), **Test** (jak
sprawdzimy). Bez teorii, jeżeli nie jest potrzebna.

---

## Brak zgadywania

Nigdy nie zgaduj: `product_id`, `stock_id`, `gfx_id`, `parameter_id`,
`value_id`, category ID, mapowań, cen, danych z bazy, odpowiedzi API,
wymaganych parametrów Allegro, MPN. Jeżeli brakuje danych: napisz czego,
skąd je pobrać, podaj konkretny SELECT/log/plik/endpoint, poczekaj na dane,
dopiero potem proponuj patch.

---

## Generator Allegro v2 i v3

`cron/allegro_generate_offer_v2.php` jest **bieżącym, aktywnie stabilizowanym
generatorem**; naprawy `322024` prowadzimy w v2. v3 jest późniejszym,
kontrolowanym refactorem, nie powodem, by v2 zostawić bez napraw. Ograniczenia:
bez kolejnych dużych hardkodów, bez dużego refactoru, zmiany punktowe,
bramkowane kategorią i pokryte testami; nie zmieniaj v2, jeżeli task tego
nie wymaga. Kategorie kontrolne `121600` i `46107` = brak regresji.

**Nie zaczynaj budowy pełnego v3.** Najpierw stabilne: Shoper RAW,
reconciliation, `products`, `product_attributes`, pricing, wymagania Allegro,
compliance / GPSR, shipping. Stan prac: docs/00 sekcja B; rozjazd
docs/02 Zasada 7 i architecture-reviewer wobec tej sekcji: docs/06 — obowiązuje
brzmienie z tego pliku; blocker reviewera wynikający z tego rozjazdu
przekazujesz operatorowi, nie rozstrzygasz sam.

---

## Shoper RAW

Warstwa `src_shoper_*` to dane źródłowe (szczególnie `products`,
`product_stocks`, `product_images`, `option_values`). Stary `fetched_at`
**nie** oznacza rekordu usuniętego ze Shopera. Fetchery działają częściami.
Reconciliation wolno wykonywać dopiero po potwierdzeniu pełnego, poprawnego
cyklu. Allowlista stocków w builderze pozostaje obowiązkowa (test regresji
`5116`: `purchase_price_net = 4.05`, `stock = 0`).

---

## HARD RULE — dostęp Claude do bazy Solarli

Każdy dostęp Claude, subagenta lub reviewera do bazy Solarli musi używać wyłącznie:

- host: `solarlishop.mysql.dhosting.pl`
- port: `3306`
- database: `yu7ru4_integrator`
- user: `xeto7t_cloude`

Użytkownik `xeto7t_cloude` jest użytkownikiem read-only.

Hasło jest zapisane w MySQL Shell credential store.

Nie pobieraj hasła z: `config.php`, `config.env`, `.env`, kodu aplikacji,
innych plików projektu.

Nigdy nie używaj jako fallbacku: użytkownika aplikacyjnego, innego użytkownika
MySQL, credentials znalezionych w repo lub konfiguracji aplikacji.

Jeżeli połączenie jako `xeto7t_cloude` nie działa: **STOP i zwróć BLOCKED.**
Nie próbuj innego sposobu logowania.

Przed pierwszym użyciem bazy w każdej nowej sesji potwierdź:
`SELECT CURRENT_USER();` oraz `SHOW GRANTS FOR CURRENT_USER();`

Jeżeli `CURRENT_USER()` nie wskazuje `xeto7t_cloude` albo użytkownik ma
uprawnienia zapisu / DDL: **STOP i zwróć BLOCKED.**

Dozwolone wyłącznie operacje read-only: `SELECT`, `SHOW`, `SHOW VIEW`,
`SHOW GRANTS`, `DESCRIBE`, `EXPLAIN`. Zabronione między innymi: `INSERT`,
`UPDATE`, `DELETE`, `ALTER`, `CREATE`, `DROP`, `TRUNCATE`, migracje, zmiany
schematu. Nie pracuj na produkcyjnej bazie bez wyraźnej zgody. Zmiana schematu
wymaga osobnego planu (docs/02 Zasada 10). Wartości kolumn z poświadczeniami
(`alg_accounts`) nie czytasz nawet `SELECT`-em — to bramka 8.

---

## Bezpieczeństwo i sekrety

Nie pokazuj ani nie kopiuj wartości sekretów: `config.php`, `config.env`,
tokeny, hasła, klucze API, client secrets, dane dostępowe do bazy. Nie dodawaj
ich do odpowiedzi, logów, testów, commitów, dokumentacji. Nie zmieniaj plików
z sekretami bez zgody. Jeżeli nie potrzebujesz sekretu, nie czytaj jego wartości.

---

## Git, deploy, zmiany kodu, testy

Git bez pytania: `status`, `diff`, `log`, `branch --show-current`, `rev-parse`.
Bez wyraźnej zgody: `push`, force push, `reset --hard`, destrukcyjny `clean`,
kasowanie branchy, przepisywanie historii, merge do `main`. Nie twórz commita,
jeżeli użytkownik nie poprosił. Pracuj na aktualnym branchu.

Deploy: nigdy samodzielnie. Flow: zmiana lokalna -> test -> diff -> review ->
decyzja człowieka -> deploy. Przed deployem obowiązuje lista wykluczeń
z docs/06 („Zasada przy przyszłym deployu").

Zmiany kodu: przeczytaj implementację, sprawdź wywołania i zależności, ustal
wpływ, wybierz najmniejszy patch. Preferuj mały patch, mało plików, prostą
logikę, łatwy rollback i test. Unikaj przepisywania, nowych abstrakcji
i zależności bez potrzeby, ukrytych zmian zachowania.

Testowanie — minimum: składnia zmienionych plików; test dotyczący problemu;
regresja najbliższych zależnych elementów; `git diff`. Jeżeli nie możesz
wykonać testu: powiedz dlaczego, nie twierdź, że działa, podaj dokładny test.
Nazywaj poziom dowodu: runtime tested / statically reviewed / not tested.

---

## Pricing

Zmiany mogące wpływać na pricing są wysokiego ryzyka. Przed zmianą pokaż dane
wejściowe, aktualny i oczekiwany wynik; po zmianie porównaj przed/po, sprawdź
przypadek testowy i brak wpływu na inne produkty. Nie zmieniaj globalnej logiki
cen przy okazji innego taska.

---

## Reviewer

Protokół generyczny: GLOBAL skill `review-generic`. Kto jest obowiązkowy
w Solarli: punkt 5. Reviewer projektu dodaje wyłącznie wiedzę domenową
(dane, pricing, kategorie kontrolne, HARD RULE DB).

---

## Dokumentacja

Po większej zmianie sprawdź, czy trzeba zaktualizować docs; nie aktualizuj
całej dokumentacji po drobnej zmianie. `docs/00`, `docs/04` i `docs/06`
aktualizuj dopiero, gdy zmienia się faktyczny stan projektu (blocker,
priorytet, status deploymentu, wynik zweryfikowany runtime). Nie aktualizuj
docs danymi, których nie potwierdzono. Architektura: docs/01, docs/09.
Kategorie: docs/04. Zasady pracy: docs/02, 05, 07.

---

## Definition of Done

Task jest skończony dopiero gdy: wykonano uzgodniony zakres; nie rozszerzono
zakresu bez zgody; kod przechodzi dostępne testy; brak błędów składni;
sprawdzono wynik i `git diff`; opisano ryzyko; wiadomo, jak zweryfikować zmianę
po wdrożeniu; większa zmiana przeszła review.

---

## Najważniejsza zasada końcowa

Jeżeli nie jesteś pewien faktu: **sprawdź go.** Jeżeli nie możesz go sprawdzić:
**powiedz, czego brakuje.** Nie wypełniaj braków zgadywaniem.
