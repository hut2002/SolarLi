# 06_BACKLOG_NOW

## Cel

Lista **realnie otwartych** zadań w aktualnej kolejności.

Zadania zakończone nie są tu powtarzane — stan wykonany opisuje
`docs/00_CURRENT_STATE.md`.

## Ostatnia aktualizacja

`2026-08-25`

Statusy zgodnie ze słownikiem z `docs/00_CURRENT_STATE.md`:
`DONE` / `LOCAL COMMITTED` / `MERGED` / `DEPLOYED` / `VERIFIED RUNTIME` / `PLANNED / POC`.

---

## MASTER: QUALITY RECOVERY — DO GOLDEN CHECKPOINT

Nadrzędny ciąg prac. Kolejność jest kontrolowana i **nie wolno jej wyprzedzać**.

> **Rozjazd odnotowany, nierozstrzygany tym wpisem:** sekcja `Cel` na górze tego
> pliku mówi „Lista realnie otwartych zadań **w aktualnej kolejności**".
> Od tego wpisu aktualną kolejnością jest kolejka `QR-` poniżej, a nie porządek
> pozostałych sekcji. Zdanie w `Cel` pozostaje niezmienione.

### DONE

```
Workflow Foundation / checkpoint CLAUDE.md
Retro-audit okresu bez reviewerow
  — wynik zyje dzis w artefakcie gitignored; przeniesienie listy CRITICAL/HIGH
    do tego pliku jest pierwszym krokiem QR-F
Technical Enforcement Layer 1
  — zainstalowany lokalnie i WERSJONOWANY od QR-A
QR-A  canonical source Layer 1 + instalacja + weryfikacja
  — WYKONANE 2026-08-26, ZACOMMITOWANE I WYPCHNIETE (korekta 2026-08-27)
  — galaz feat/qr-a-layer1-source scalona jako 294ad54, przodek
    origin/feat/allegro-v2-322024; testy 118/0/1 SKIP; 4 reviewerow PASS
```

`DONE` dotyczy **wykonanej pracy w danym kroku**. Nie oznacza, że findingi
bezpieczeństwa zostały przez to zamknięte.

### NEXT — w tej kolejności

```
QR-A  wersjonowane canonical source Layer 1 + procedura instalacji i weryfikacji
      WYKONANE 2026-08-26, zacommitowane i wypchniete — nastepny jest QR-B
      (korekta 2026-08-27: warunek wejscia do QR-B jest spelniony)
QR-B  Global Task Registry
QR-C  stale-base + collision control
QR-D  One DB/API Writer
QR-E  Review Enforcement / wykrywanie obejsc
QR-F  FIX-FORWARD pozycji CRITICAL/HIGH z retro-audytu
QR-G  odzyskanie read-only verification DB i SSH
QR-H  pelna weryfikacja regresyjna i runtime
QR-I  GOLDEN CHECKPOINT
QR-J  kontrolowane wznowienie nightly automation
```

### `QR-I` — treść canonical przeniesiona `2026-08-27`

Zapisane **teraz**, nie „gdy dojdziemy do `QR-I`". Powód: te decyzje żyły dotąd
wyłącznie w pliku roboczym poza repo, który wolno skasować bez śladu — czyli
w antywzorcu opisanym w kroku pierwszym `QR-F`.

```
baza kanoniczna    feat/allegro-v2-322024
```

Nazwa gałęzi jest **świadomie myląca** — zakotwicza jeden kanał i jedną kategorię
jako domyślny kontekst całego projektu. Rename gałęzi **oraz** awans `main`
do roli bazy kanonicznej to **jedna odłożona bramka `G-13`**, należąca do `QR-I`.

**Przypisanie `G-13` do `QR-I` jest decyzją planu konsolidacji, nie odczytem
tego backlogu** — `QR-I` nigdzie nie ma zdefiniowanej zawartości. Zapisane jawnie,
żeby nie udawało ustalenia.

**Linia wdrożona** — `deployed/2026-08-21`, tag anotowany na `e643023`, wypchnięty
na `origin`. Znaczy stan wrapperów `scripts/cron/reconcile_*_apply.sh` potwierdzony
przebiegiem nocnym `2026-08-21`; **dokładna rewizja plików na hostingu nie została
zweryfikowana**. Odtwarzalne również bez tagu: drugi rodzic commita `17f6cc3`.

**Cztery drafty bez refu** — `0b1bc44`, `106d024`, `ac30b2e`, `c1e09e1`.
Utrwalone tagami `archive/p11-*`, wypchniętymi na `origin`. Bez tego przepadłyby
samoistnie około `2026-09-17`. Dwa z nich niosą blob-y `cron/*.php` w wersjach
roboczych, nieobecne w żadnym innym obiekcie.

**Reguła procesu do rozstrzygnięcia osobno:** „w worktree bazy kanonicznej się
nie implementuje — wchodzą tam wyłącznie merge, push i edycje docs przez
koordynatora". Jej miejscem jest `docs/07` albo `CLAUDE.md`, a oba są plikami
sterującymi AI. **Sygnalizowane, nierozstrzygane tym wpisem.**

**`R14` — do sekcji `BEZPIECZEŃSTWO — POZOSTAJE OTWARTE`:** lista wykluczeń deployu
musi zostać wyprowadzona **od nowa**. Katalog `E:\Programowanie\SolarLi` jest
źródłem ręcznego uploadu i zawiera pełny zrzut danych bazy, dwa pliki konfiguracji
z sekretami, 11 plików `.bak` nadpisujących pliki sterujące AI, 14 raportów
i 67 logów. Do wykluczeń dochodzi `.claude/reports/20260822-233814-retro-audit-etap-2b.md`.
Pełny inwentarz w planie konsolidacji.

**Termin backupu konsolidacji:** przegląd `2026-09-30`, odpowiedzialny —
**koordynator** (rola, nie osoba). Termin uruchamia **przegląd, nie kasację**.
Ścieżki katalogu backupu świadomie tu nie zapisujemy.

---

**`QR-G` jest jedyną pozycją tej kolejki, którą wolno uruchomić równolegle
na etapie ZGŁOSZENIA** — ma zewnętrzny czas oczekiwania (dostawca hostingu).
Samo zgłoszenie nie jest ani zapisem, ani zmianą kodu, ani deployem.
Weryfikacja i użycie odzyskanego dostępu pozostają szeregowe.
Warunkiem zamknięcia `QR-G` jest `SELECT CURRENT_USER()` oraz kontrola grantów
z wynikiem PASS/FAIL i odtworzeniem **tego samego** modelu read-only,
nie szerszego.

**`QR-J` nie ma dziś horyzontu czasowego.** Pauza kumuluje dług: `source_state`
degraduje się przez cały czas jej trwania. Jeżeli kolejka się przedłuży, należy
rozważyć ręczne reconciliation pod HUMAN_GATE, zamiast pozwolić mitygacji
narastać bez końca.

### NIE PODLEGA tej kolejce

```
sekcja BEZPIECZENSTWO tego pliku
pozycje RODO
```

**Te pozycje NIE są FROZEN i nie czekają na Golden Checkpoint.** Rotacja
poświadczeń, identyfikacja i zablokowanie konta write-capable oraz decyzja
o zgłoszeniu naruszenia są wykonalne **dziś**, bez dostępu Claude do bazy
i do SSH. Biegną równolegle do `QR-A` .. `QR-J`.

Jeden wyjątek był **techniczny, nie kolejkowy**: repo-side dodanie
`logs/.htaccess` było blokowane przez Layer 1. `QR-A` rozstrzygnęło to
**bez osłabiania reguły** — źródło pliku żyje w `deploy/logs-deny.htaccess`,
poza katalogiem logów. Pozycja bezpieczeństwa pozostaje otwarta do czasu
dowodu HTTP 403; patrz dopisek przy niej w sekcji BEZPIECZEŃSTWO.

### BLOCKED / FROZEN do Golden Checkpoint

```
dalsze prace nad sweepem STOCKS      mechanizm istniejacy dziala; zamrozone
dalsze prace nad sweepem IMAGES      sa NOWE prace i nowe encje,
                                     nie bieganie istniejacego kodu
dalsze zmiany biznesowe generatora   fix-forward bezpieczenstwa NIE miesci sie
                                     w tej pozycji i nie jest zamrozony
MPN / product identity
generator v3
deploye niezwiazane z Quality Recovery
```

Sekcja `## TERAZ` poniżej **nie jest już kolejnością wykonania**. Jej pozycje
pozostają otwarte, ale są podporządkowane tej kolejce; część z nich jest
jednocześnie wymieniona we `FROZEN` powyżej.

### QR-A. Wersjonowane canonical source Layer 1

Status: **WYKONANE `2026-08-26`, ZACOMMITOWANE I WYPCHNIĘTE** (korekta `2026-08-27`)

Gałąź `feat/qr-a-layer1-source`, odbita z `3bbd81a`, scalona jako `294ad54` —
przodek `origin/feat/allegro-v2-322024`. Testy: `118` zaliczonych, `0` błędów,
`1` jawny SKIP. Review: architecture, security, code i test — PASS.

Wcześniejszy zapis „WYKONANE LOKALNIE — NIEZACOMMITOWANE" był nieaktualny.
To było **trzecie** wystąpienie tego statusu w tym pliku; dwa pozostałe
(sekcja `MASTER`) poprawiono tą samą korektą.

- [x] dodać canonical source do repo — `scripts/githooks/pre-commit.sh`,
      `scripts/githooks/pre-merge-commit.sh`
- [x] procedura instalacji: **kopiowanie** do `common-dir/hooks/` przez
      `scripts/githooks/install_hooks.sh`. `core.hooksPath` **nie jest
      ustawiane**, a instalator **odmawia**, gdy ktoś je ustawił — inaczej
      instalacja byłaby cichym no-opem
- [x] procedura weryfikacji: `install_hooks.sh --verify` — porównanie bajtowe,
      obie sumy kontrolne, kontrola bitu `x`, provenance źródła; rozróżnia
      „brak pliku" / „inna treść" / „brak bitu x"
- [x] statusy `LOCAL COMMITTED` / `MERGED` mają od teraz desygnat
- [x] skrócić bloki „Co blokuje" i „Dowód" w `docs/00` sekcja `E` do odsyłacza
- [x] domknąć dwa drobiazgi z review: niespójne wyciszenie błędu przy odczycie
      blobu (usunięte `2>/dev/null`) oraz encje HTML w komentarzu
- [x] powtórzyć na treści zainstalowanej dziewięć scenariuszy E2E
- [x] wykonać E2E w worktree w **detached HEAD** — status zmieniony
      z `EXPECTED — NOT VERIFIED` na zweryfikowany
- [x] weryfikacja `pre-merge-commit` realnym merge'em non-FF: blokada, HEAD bez
      zmian, liczba rodziców bez zmian, odzysk przez `git merge --abort`,
      plus kontrola pozytywna merge'a bez artefaktu
- [x] wybrać i udokumentować strategię integracji `feat/shoper-foundation` —
      patrz tabela niżej
- [x] **zaprojektować wyjątek albo poprawkę reguły dla katalogów logów** —
      wyjątek zaprojektowany i **świadomie ODRZUCONY**. Reguła katalogu logów
      pozostała totalna; źródło pliku mieszka poza nim, w
      `deploy/logs-deny.htaccess`. Uzasadnienie niżej
- [x] cleanup sześciu śledzonych artefaktów `HANDOFF_*` / `TO_COORDINATOR_*`
      w roocie — wykonany przez staged delete, bez obchodzenia bramki.
      Usunięty też jedyny komentarz w kodzie odsyłający do jednego z nich
      (`cron/shoper_reconcile_product_images.php`)

**Pozycje otwarte wyniesione z `QR-A` — do rozstrzygnięcia osobno:**

- [x] dopisać procedurę instalacji hooków do `docs/07_OPERATOR_MANUAL.md` —
      **wykonane `2026-08-26` po jawnym `HUMAN_GATE` operatora**, w zakresie
      ograniczonym do: świeży klon, instalacja, `--verify`, oraz zastrzeżenie,
      że samo źródło w repo nie oznacza aktywnej ochrony. Żadna inna zasada
      w `docs/07` nie została zmieniona. `docs/07` jest plikiem sterującym AI
      wg `CLAUDE.md` punkt 5, więc zmiana przeszła przez `security-reviewer`
      i `architecture-reviewer`
- [x] **domknięte `2026-08-26`**: warunek odmowy używa `--get-all`, nie `--get`.
      Powód zapisany uczciwie: na Git `2.48.1` **zmierzono, że `--get` również
      zwraca `0`** przy kluczu wielowartościowym, więc opisywany fail-open
      na tej stacji **nie odtwarza się**. `--get-all` jest udokumentowanym
      sposobem obsługi wielu wartości i usuwa zależność od zachowania
      konkretnej wersji Gita. Regresja pokryta trzema parami scenariuszy:
      klucz zwykły, pusty i wielowartościowy, każdy w obu trybach
- [ ] asercja skutku wykonuje polecenie **zaszyte w teście**, a nie sparsowane
      z treści komunikatu. Lukę domyka sprzężenie z `case` na literale — gdyby
      komunikat się zmienił, `case` zawiedzie — ale ostrzejszy wariant istnieje
      i został pokazany w review: wyciągnąć polecenie z wyjścia
      (`sed -n 's/^  Rozwiazanie:  //p'`) i wykonać to, co instalator faktycznie
      wypisał. Do rozważenia przy następnej edycji harnessu
- [ ] po wykonaniu polecenia naprawczego harness sprawdza odblokowanie tylko
      trybu `install`, nie `--verify`. Oba tryby dzielą ten sam blok kontrolny
      przed rozgałęzieniem, więc ryzyko jest niskie, ale scena nie potwierdza
      tego wprost
- [ ] przy `core.hooksPath` ustawionym na pusty łańcuch komunikat drukuje samą
      linię wcięcia jako „wartość". Fail-closed zachowany (kod `2`),
      czytelność słaba — kosmetyka do sprzątnięcia przy okazji
- [ ] **ograniczenie testu `--get-all`, nazwane wprost.** Nowe scenariusze
      dowodzą poprawności bieżącego zachowania, ale **nie wykryją cofnięcia**
      `--get-all` z powrotem na `--get` — na Git `2.48.1` oba warianty dają
      identyczny wynik i kod wyjścia, więc podmiana przechodzi harness bez
      ostrzeżenia. Regresyjna ochrona zadziałałaby dopiero na wersji Gita,
      w której `--get` faktycznie zawodzi na kluczu wielowartościowym, a takiej
      nie ma na tej stacji. Waga niska: komentarz w kodzie i wpis wyżej mówią
      to samo, a scenariusz i tak dokumentuje poprawne zachowanie
- [ ] **usunąć liczbę zaliczonych asercji ze stempla w `docs/00` §E**, zamiast
      dokładać strażnika pilnującego jej zgodności. Rozstrzygnięcie z review:
      strażnik kazałby harnessowi czytać prozę dokumentu i wywracać się na jego
      formatowaniu, czyli wniósłby do `tests/` wiedzę o brzmieniu `docs/` — ta
      sama klasa wycieku, przed którą broni się `install_hooks.sh`. Sama liczba
      nie mówi nic o pokryciu, tylko ile razy wywołano asercję, więc przy
      rozjeździe najtańszą reakcją jest podbicie stempla, nie analiza.
      Kierunek: zostawić w `docs/00` §E polecenie uruchomienia, datę ostatniego
      przebiegu i wynik `PASS`, bez liczby. To zmiana w `docs/00`, poza
      zakresem tej delty — osobna decyzja
- [ ] **`docs/07` nie wskazuje aktora instalacji.** Plik jest ładowany do każdej
      sesji AI przez `CLAUDE.md`, a nowa sekcja podaje wykonywalne polecenie bez
      zdania, kto je uruchamia. Sesja AI mogłaby uznać instalację za „bezpieczny
      krok naprawczy", a instalacja zmienia egzekwowanie we **wszystkich**
      worktree, także na starszych gałęziach. Ryzyko jest dziś ograniczone,
      bo ścieżka szkodliwa jest fail-closed: zwykły `install` przy rozjeżdżonej
      kopii **odmawia**, a `--force` świadomie nie jest w instrukcji.
      Dopisanie „instalatora uruchamia operator" byłoby **nową regułą**
      w pliku sterującym AI, więc wykracza poza udzielony `HUMAN_GATE`
      i wymaga osobnej decyzji
- [ ] `docs/07` mówi skrótowo o katalogu `.git/hooks`; instalator celuje
      w `--git-common-dir`/hooks, a w podłączonym worktree `.git` jest plikiem,
      nie katalogiem. Zdanie następne niesie właściwy sens, więc to nieścisłość
      redakcyjna, nie błędna procedura
- [ ] wyjście instalatora zawiera ścieżki absolutne (`cel:`, `zrodlo:`,
      wartości `core.hooksPath`). Zachowanie zastane, nie nowe — przy wklejaniu
      wyniku do artefaktu obowiązuje redakcja z `CLAUDE.md` 1b
- [ ] kontrola `core.hooksPath` jest **per-worktree**: przy włączonym
      `extensions.worktreeConfig` inny worktree może mieć własną wartość,
      której to wywołanie nie zobaczy. Wąskie, wymaga celowego działania,
      nie jest regresją tej zmiany
- [ ] rozstrzygnąć konsekwencję wzorca `*_REPORT*`: reguła dopasowuje **nazwę
      bazową w całym drzewie**, więc zablokuje także plik kodu w rodzaju
      `cron/generate_report.php` czy `lib/ReportBuilder.php`. Dziś takich plików
      w repo nie ma, ale od `QR-A` reguła jest **wersjonowana, czyli trwała**,
      a jedynym wyjściem byłby rename albo `--no-verify`. To polityka
      odziedziczona z Layer 1, nie regresja `QR-A`

**Cleanup NIE zamyka wymiaru historii.** Pliki zniknęły z `HEAD`, ale zostają
w każdym commicie, który je zawiera; świeży klon i `git push` nadal je niosą.
Ten wymiar zamyka wyłącznie otwarta pozycja „przeskanować historię Git pod kątem
sekretów" z sekcji BEZPIECZEŃSTWO.

**Dlaczego wyjątek dla `logs/.htaccess` odrzucono.** Problemem zapisanym w tym
pliku jest „repo nie ma źródła pliku", a nie „plik musi leżeć pod `logs/`".
Wersjonowanie źródła poza katalogiem logów zamyka dokładnie ten problem przy
**zerowej** zmianie jedynej reguły, która jest totalna. Wyjątek wymagałby
dodatkowo allowlisty dyrektyw (bo reguła treści wykrywa tylko klucze prywatne,
a `.htaccess` bywa nośnikiem poświadczeń), czyli nowego kodu do utrzymania
i do review. Wariant z wyjątkiem pozostaje udokumentowany jako możliwy, gdyby
operator chciał plik w repo pod `logs/`: dwa wzorce na znormalizowanej ścieżce
przed blokiem `logs/*`, wyłącznie basename `.htaccess`, allowlista dyrektyw
fail-closed, komunikat kierujący do rozwiązania a nie do `--no-verify`.

**Integracja `feat/shoper-foundation` — ZMIERZONE (`2026-08-26`).**

Pomiar w repozytoriach tymczasowych, na hooku-atrapie logującym każde wywołanie.
Kolumna „artefakt w HEAD" mówi, czy plik `HANDOFF_*` z gałęzi bocznej wylądował
w drzewie po operacji.

```
wariant                     uruchomiony hook     artefakt w HEAD
merge --no-ff               pre-merge-commit     NIE  (blokada)
merge --squash + commit     pre-commit           NIE  (blokada)
merge --ff-only             ZADEN                TAK
rebase                      ZADEN                TAK
cherry-pick                 ZADEN                TAK
```

**Zbiór dopuszczalnych wariantów jest ograniczony a priori do tych, które
uruchamiają bramkę.** `rebase`, `cherry-pick` i `am` są zdyskwalifikowane
z definicji (patrz „Czego Layer 1 NIE chroni" w `docs/00`), fast-forward również.
Pomiar to potwierdza, a nie wybiera.

**Rekomendacja: `git merge --no-ff`.** Alternatywa: `--squash` z osobnym
`git commit`.

Stan gałęzi zmierzony read-only `2026-08-26`: `merge-base --is-ancestor` dawał
wynik negatywny w obie strony, rozjazd `6 / 1`, więc fast-forward był niemożliwy
i bramka wystąpiła niezależnie od intencji.

**ZAPIS HISTORYCZNY — scalenie wykonane `2026-08-27`.** Rozjazd urósł w międzyczasie
do `11 / 1` (QR-A dołożyło pięć commitów po stronie docelowej) i został scalony
commitem `17f6cc3` (`merge --no-ff`, drugi rodzic `e643023`). Delta: 5 plików,
`+347`, `-0`, zero konfliktów. Rozjazd wynosi dziś `0`.

To ilustruje ostrzeżenie zapisane wyżej: liczba `6 / 1` zestarzała się dokładnie
tak, jak przewidywał ten akapit. Liczby rozjazdu nie są stanem trwałym.

**Po scaleniu, PRZED pushem, obowiązkowa kontrola niezależna od hooka:**
`git ls-files` przefiltrowane wzorcami artefaktów i nazw sekretów. Layer 1
ma udokumentowane dziury na wszystkich pozostałych ścieżkach, więc pojedyncza
kontrola oparta wyłącznie na nim jest niewystarczająca.

Sam merge pozostaje **HUMAN_GATE** i nie jest częścią `QR-A`.

**HUMAN_GATE WYKONANY `2026-08-27`.** Operator zatwierdził scalenie po
zweryfikowaniu obu warunków wejścia: `install_hooks.sh --verify` PASS
(`pre-commit 37a2b52`, `pre-merge-commit 002fb06`) oraz czyste drzewo w worktree
docelowym. Wykonano `git merge --no-ff`, bez `--no-verify`. Weryfikacja po scaleniu:
`tests/reconcile_wrappers_test.sh` **52/52 PASS**, `tests/githooks_layer1_test.sh`
**PASS**, kontrola `git ls-files` wzorcami artefaktów i sekretów — **0 trafień**.

### QR-B .. QR-E. Kolejne warstwy enforcementu — WYMAGANIA, nie rozwiązania

Status: **PLANNED / POC**

Poniżej zapisane są **wymagania**. Nośnik techniczny każdego z nich zostanie
wybrany w osobnym projekcie i przejdzie własne review. **Nie przesądzamy dziś
mechanizmu.**

```
QR-B  GLOBAL TASK / WORKTREE COORDINATION
      rejestr zadan widoczny ze WSZYSTKICH worktree
      sesja ma moc ustalic, co robia pozostale

QR-C  STALE-BASE + COLLISION DETECTION
      wykrycie, ze commit bazowy sie zmienil
      albo ze inna sesja tyka ten sam zakres
      dzis punkt 4 CLAUDE.md NIE wykrywa edycji tego samego pliku
      w dwoch worktree

QR-D  ONE DB/API WRITER
      jeden writer naraz w calym projekcie
      z uwzglednieniem nocnego writera BEZ sesji i BEZ repozytorium

QR-E  REVIEW ENFORCEMENT / WYKRYWANIE OBEJSC
      kontrola, czy obowiazkowe review faktycznie sie odbylo
      wykrywanie uzycia --no-verify
```

**Ustalenie, które musi przetrwać do projektowania `QR-D`:** zapis do bazy
i wywołanie API **nie przechodzą przez Gita**, a nocny writer nie ma ani sesji,
ani repozytorium. Warstwa oparta wyłącznie na hookach Gita nie zadziała dokładnie
w tych przypadkach, dla których powstaje.

### QR-F. FIX-FORWARD pozycji CRITICAL/HIGH z retro-audytu

Status: **OTWARTE**

Layer 1 **nie naprawił żadnej** pozycji z retro-audytu — dołożył kontrolę na inne
ryzyko. Wszystkie pozycje CRITICAL i HIGH pozostają otwarte.

- [ ] **KROK PIERWSZY: przenieść listę CRITICAL/HIGH do tego pliku jako treść
      canonical.** Dziś wynik retro-audytu żyje w artefakcie gitignored, który
      wg `CLAUDE.md` 1b **nie jest źródłem prawdy i nie może być zależnością**.
      Backlog odsyłający do pliku, który wolno skasować bez śladu, jest kolejką
      bez treści.

Podział findingów jest **obowiązkowy** i decyduje o tym, co wolno tknąć w `QR-F`,
a co czeka na `QR-G`:

- do FIX-FORWARD w `QR-F` wchodzi finding, dla którego **oba** warunki są
  prawdziwe: **diagnoza rozstrzygalna wyłącznie z kodu** ORAZ **test wykonalny
  bez bazy i bez hostingu** (lint, test funkcji czystej, kontrola deklaracji)
- findingi wymagające **wartości z bazy, hostingu albo przebiegu runtime**
  pozostają **BLOCKED** do `QR-G`
- **w razie wątpliwości finding jest `runtime-blocked`** — kwalifikacja
  jest fail-closed
- **żadnych ID, mapowań, wartości ani założeń runtime nie wolno zgadywać** —
  brakujący dowód oznacza pozycję zablokowaną, nie pozycję do oszacowania

Kwalifikację findingu **CRITICAL/HIGH zatwierdza security-reviewer albo
HUMAN_GATE.** Sesja, która chce naprawić finding, nie kwalifikuje go sama.

Przy każdym findingu przenoszonym do `QR-F` należy zapisać, na jakiej podstawie
uznano go za rozstrzygalny bez runtime.

**Wynik `QR-F` zatrzymuje się na `LOCAL COMMITTED`.** Nie wolno mu nadać
`DEPLOYED` ani `VERIFIED RUNTIME` przed `QR-G` i `QR-H`.

**Część pozycji bezpieczeństwa nie należy ani do `QR-F`, ani do `QR-G`** —
rotacja `client_secret`, rotacja lub zablokowanie konta write-capable oraz
decyzja RODO są wykonalne bez dostępu Claude do bazy i SSH. `QR-G` nie może
być uzasadnieniem ich odkładania.

---

## TERAZ — pozycje o najwyższym priorytecie

### 1. POC product identity / MPN enrichment

Status: **PLANNED / POC — DO ANALIZY**

**NIE ZAIMPLEMENTOWANE. NIE JEST ŹRÓDŁEM PRAWDY. NIE JEST ZATWIERDZONĄ ARCHITEKTURĄ.**

Bez tego kategoria `322024` pozostaje niepublikowalna — parametr `224017`
(`Kod producenta`) jest wymagany i nierozwiązany dla wszystkich `509` produktów.

Ustalenie z `2026-08-21`: nie istnieje dziś **żadne** wiarygodne źródło MPN —
ani w Shoper RAW, ani w `products`, ani w `product_attributes`, ani w
`alg_product_manual_attributes`. Szczegółowa ocena kandydatów:
`docs/00_CURRENT_STATE.md`, sekcja C.

Hipoteza do zbadania:

```
lokalne dane produktu (nazwa / opis / specyfikacja)
  -> KANDYDAT modelu lub kodu           <- tu AI i regex SA dozwolone
  -> wyszukanie w zrodlach zewnetrznych
  -> evidence + confidence
  -> dopiero zatwierdzony MPN
```

### Kontrakt POC — co wolno, a czego nie

**DOZWOLONE:** wyciąganie **kandydata** modelu lub kodu z nazwy, opisu
i specyfikacji produktu — także przez AI lub regex. Kandydat służy do
**wyszukania** w źródłach zewnętrznych i do **rankingu** wyników.

**NIEDOZWOLONE:** uznanie za MPN kandydata znalezionego **wyłącznie lokalnie**.
Sam fakt, że ciąg wygląda jak kod i jest unikalny, nie dowodzi, że jest kodem
producenta.

Źródłem prawdy dla **zaakceptowanego** MPN musi być evidence zewnętrzny:

```
producent / datasheet
katalog Allegro
wiarygodny dystrybutor
inne zrodlo z jawnym kodem producenta
```

Pozostałe zasady:

- **AI NIE MOŻE ZGADYWAĆ MPN.** Może zaproponować kandydata; nie może go zatwierdzić.
- Każdy zaakceptowany MPN musi nieść **dowód pochodzenia** i **poziom pewności**.
- Wartość bez zewnętrznego potwierdzenia nie trafia do parametru `224017` — trafia do `missing_values`.
- Wynik POC nie staje się architekturą bez osobnej decyzji.

### Kroki — kolejność nie jest jeszcze rozstrzygnięta

Możliwe ścieżki pozyskania evidence, żadna nie jest obowiązkowo pierwsza:

- [ ] zapytać dostawcę, czy jego Shoper przechowuje MPN w polu spoza naszego zakresu API (`ean`, `attributes`, `additional_codes` są puste w 100% — pytanie brzmi: niewypełnione czy niewidoczne)
- [ ] mapowanie `shoper_product_id` → MPN plikiem od dostawcy — **jedna z opcji**, nie warunek wstępny
- [ ] katalog Allegro jako źródło evidence
- [ ] karty katalogowe producentów
- [ ] POC identyfikacji: kandydat → wyszukanie → ranking → evidence

### MODEL DANYCH = DO USTALENIA W POC

**Nie jest zaprojektowany. Nie ma zatwierdzonego DDL. Nie proponujemy tu tabeli
ani kolumn.**

Powód, dla którego nie da się tego rozstrzygnąć teraz: kontrakt POC wymaga, żeby
zaakceptowany MPN niósł **evidence** (źródło zewnętrzne) i **confidence**
(poziom pewności). Pojedyncza kolumna typu `producer_code` **tego nie zapewnia** —
przechowałaby samą wartość, gubiąc to, skąd pochodzi i jak bardzo jest pewna.
Wartość bez pochodzenia jest nieodróżnialna od zgadniętej, czyli dokładnie tym,
czego POC ma unikać.

Do ustalenia w POC, po zebraniu evidence:

- co dokładnie trzeba przechowywać obok samej wartości MPN
- jak reprezentować wiele kandydatów i ich ranking
- gdzie to mieszka i czy wymaga nowej struktury

Dopiero po tym powstaje plan migracji zgodnie z Zasadą 10 z `docs/02_PROJECT_RULES.md`.

Docelowy kontrakt reguły w generatorze — również do zatwierdzenia:

```
MPN z potwierdzonym evidence i w zakresie z restrictions_json  -> parametr 224017
w kazdym innym przypadku                                       -> missing_values
```

### 2. Task upstream — brand_mode w builderze

Status: **OTWARTE**

`cron/shoper_build_products.php` nadpisuje nieustaloną markę wartością `'Solarli'`
w dwóch różnych sytuacjach, czyniąc je nieodróżnialnymi od marki własnej:

```
fallback_solarli_no_producer   173 produktow w 322024   brak producenta w RAW
mapped_jelonek_to_solarli      110 produktow w 322024   producent = dystrybutor
```

Skutek: `5116` „Kabel przewód solarny 6mm² czarny HELUKABEL" ma `brand_name = 'Solarli'`,
choć `Helukabel` jest w słowniku Allegro i byłby dopasowywalny.

Generator może co najwyżej przestać fałszować — marki nie odzyska, bo została
nadpisana warstwę wcześniej.

- [ ] rozstrzygnąć, czy mapowanie `Sklep Jelonek-dystrybutor` → `Solarli` jest zamierzone
- [ ] rozdzielić „marka nieustalona" od „marka własna" w `raw_json`
- [ ] ocenić wpływ na `source_hash` i skalę rebuildu

---

## NASTĘPNE — kategoria 322024

### 3. `panel fotowoltaiczny` — decyzja o wartości słownikowej

Status: **OTWARTE — decyzja operatora**

`33` produkty z `kind = 'panel fotowoltaiczny'` nie mają dosłownego odpowiednika.
Słownik `218961` ma `panele fotowoltaiczne` (`218961_1223722`) oraz `panel solarny`
(`218961_283397`).

- [ ] wybrać wartość albo uznać, że produkty pozostają zablokowane

### 4. Brak `kind` — 117 produktów w 322024

Status: **OTWARTE** — brak danych, nie brak mapowania

- [ ] rozszerzyć enrich `product_attributes` o brakujące `kind`, albo uznać za zablokowane

### 5. Push i deploy prac 322024

Status: **PUSH — STAN FAKTYCZNY DOKONANY, DECYZJA NIEODNOTOWANA. DEPLOY — OTWARTE**

**Korekta `2026-08-27`.** Zapis „trzy commity istnieją **wyłącznie lokalnie**,
gałąź nie ma upstreamu" był nieprawdziwy w chwili pomiaru. `9084635`, `9a65cfc`
i `24c623c` są przodkami `origin/feat/allegro-v2-322024`; upstream istnieje.

**Kiedy i przez kogo nastąpił ten push — nie da się ustalić z repozytorium.**
Git tego nie zapisuje. Dwa możliwe odczyty, nierozstrzygalne pomiarem:
push `QR-A` pociągnął te commity jako przodków (skutek uboczny), albo bramkę
przekroczono świadomie bez aktualizacji tego wpisu.

- [x] ~~decyzja o push~~ — **stan faktyczny dokonany przed `2026-08-27`,
      bez zapisu decyzji.** Pozycja domknięta faktem, nie decyzją
- [ ] **rozstrzygnąć, czy brak zapisu decyzji o pushu wymaga działania
      naprawczego** — pozycja nowa, wynikła z tej korekty
- [ ] decyzja o deploy; obowiązuje `Zasada przy przyszłym deployu` niżej —
      **NADAL OTWARTE, nietknięte**

**Zastrzeżenie do konsolidacji Gita z `2026-08-27`:** wykonany wtedy push
(`b3925b1..17f6cc3`) niósł **wyłącznie** `e643023` i commit scalający.
**Nie dodał ani jednego commita `322024`** — te były na `origin` wcześniej.
Nie zmienił też ekspozycji z `Zasady przy przyszłym deployu`: sześć artefaktów
`HANDOFF_*` / `TO_COORDINATOR_*` było w historii `origin` już przedtem.

---

## FUNDAMENT — pozycje otwarte

### 6. `option_values` — poza cyklem i poza `source_hash`

`zweryfikowano: 2026-08-21`

Encja nie ma sweepu ze stemplem runu, nie ma `source_state` i **nie wchodzi
do cyklu automatycznego**.

```
src_shoper_option_values                364 wiersze
ostatni fetch                           2026-08-11 21:47:54
produkty zalezne od option_values       193   (niepuste $.options[] w RAW)
```

**Sedno ryzyka:** `option_values.data_json` niesie modyfikatory ceny wariantu
(`change_price_type`, `change_price_value`) i builder je czyta
(`cron/shoper_build_products.php:264`), ale **nie wchodzą one do `source_hash`**:

```php
$sourceHash = sha1($dataJson . '|' . $stocksJsonUsed . '|' . $imagesJsonUsed
                 . '|' . $producerId . '|' . $producerNameForHash . '|' . $brandNameForHash);
```

Skutek: zmiana ceny wariantu pod **tym samym** `option_value_id` nie zmienia
`source_hash`, więc bramka `SKIP (unchanged)` może pominąć produkt i cena
pozostanie nieaktualna.

**To nie blokuje obecnego nocnego cyklu Shoper** — dziś nikt nie publikuje ofert
automatycznie. Jest to natomiast realne ryzyko **przed produkcyjnym uruchomieniem
Allegro**, bo dotyczy pricingu 193 produktów.

- [ ] ocenić, czy encja wymaga sweepu, `source_state` i miejsca w cyklu automatycznym
- [ ] rozstrzygnąć, czy `option_values` mają wejść do `source_hash` — **przed** produkcyjnym Allegro

Naprawy nie implementujemy teraz.

### 7. Tabele wysyłkowe bez sweepu

`src_shoper_shippings`, `src_shoper_shipping_ranges`, `src_shoper_shipping_gauges` —
puste, bez `last_seen_run_id`, bez `source_state`, bez oceny.

- [ ] ocenić, czy dotyczy ich problem reconciliation

### 8. Produkt `6544` zamrożony bezterminowo

Żyje w `src_shoper_products`, ale jego jedyny stock jest `missing`, więc builder
pomija go w każdym przebiegu. Jedynym sygnałem jest jedno ostrzeżenie na przebieg;
nic nie liczy, ile przebiegów produkt jest zamrożony.

Promień rażenia dziś zerowy: `stock = 0`, brak wpisu w `alg_offers`.

- [ ] ustalić, czy potrzebna jest eskalacja po N przebiegach skipu

### 9. Ekstrakcja wspólnej warstwy sync-run

Sześć kopii w dwóch osiach: trzy `finalize_sync_run` w fetcherach i trzy
reconcilery realizujące te same decyzje `D1`–`D7`. Kopie już się rozjechały —
`cron/shoper_reconcile_products.php` nadal nie ma osłon `rollBack`/`CronLock`,
które mają pliki stocków i zdjęć.

Zakres do wydzielenia, świadomie minimalny: `finalize_sync_run()` bez I/O,
parsowanie `--cycle-id`, precheck i rejestracja runu, wyliczenie baseline,
wybór `R0`/`R1`, zapytanie klasyfikujące sparametryzowane tabelą, `SAFETY_LIMIT`
jako jedna stała. **Zostaje w plikach encji:** walidator strony, UPSERT, tożsamość rekordu.

Nie budować klasy bazowej ani hierarchii.

- [ ] wydzielić wspólną warstwę do `lib/`
- [ ] przy okazji rozstrzygnąć pięć spornych delt (`BLOCKED_HTML`, RAW preview na stdout, treść wyjątku do pliku vs stdout, sygnatura `finalize_sync_run`)

### 10. `SAFETY_LIMIT = 20` dla zdjęć

Limit przeniesiono z produktów wprost do zdjęć. Podmiana zdjęcia to rutynowa
operacja handlowa — podmiana w ≥21 produktach między dwoma reconciliation
da STOP kodem `5`, a plik zakazuje podnoszenia limitu i nie definiuje ścieżki wyjścia.

- [ ] wyprowadzić próg osobno dla `product_images` albo zdefiniować procedurę odblokowania

### 11. Ścieżki nigdy niewykonane na żywych danych

`suspect` ma populację `0` we wszystkich encjach. Nietknięte pozostają: branch
`suspect`, `undefined`, przekroczenie `SAFETY_LIMIT`, `COVERAGE_DROP`, `HARD_CAP`,
`WATCHDOG`, `DUPLICATE_IDS`, `SKIPPED_ITEMS`, `BLOCKED_HTML`.

Zweryfikowane wyłącznie przez review, lint i testy jednostkowe.

### 12. Brak reapera dla runów `running`

`kill`, OOM albo timeout w środku sweepu zostawia wiersz `running` na zawsze,
a wiersze już ostemplowane zostają ostemplowane. Reconciliation zobaczy wtedy
stemple wyższe niż `R0` i zatrzyma się na `undefined` (fail-closed, zamierzone).

- [ ] ustalić, czy potrzebny jest mechanizm domykania osieroconych runów

### 13. `scripts/*` — błędna ścieżka do `config.php`

`zweryfikowano: 2026-08-20`

Wszystkie `7` plików w `scripts/` ładuje `require __DIR__ . '/../config.php'`,
ale leżą o poziom głębiej niż `cron/`, więc ścieżka wskazuje na `scripts/`.
Powinno być `/../../config.php`. Pliki w `cron/` używają tego samego zapisu
i działają poprawnie — defekt dotyczy wyłącznie `scripts/`.

Drugi defekt w tym samym miejscu: `scripts/healthcheck/db_healthcheck.php` zwraca
kod wyjścia `0` mimo błędu. Healthcheck raportujący sukces przy niedziałającej
bazie jest gorszy niż jego brak.

- [ ] poprawić ścieżkę w 7 plikach
- [ ] rozstrzygnąć kod wyjścia `db_healthcheck.php`
- [ ] zdecydować, czy `scripts/auth/*` w ogóle wracają — są jednocześnie sinkami sekretów

### 14. `dictionary_json` zawsze `NULL`

`zweryfikowano: 2026-08-21`

`cron/allegro_fetch_category_parameters.php:123` czyta `$param['dictionary']['values']`,
a API zwraca płaską tablicę pod `$param['dictionary']`. Ścieżka nie odpowiada
kształtowi odpowiedzi, więc kolumna jest `NULL` we wszystkich wierszach
wszystkich kategorii.

Nie blokuje: mapowania `Rodzaj` i `Marka` czytają słownik z `raw_json`.

- [ ] poprawić ścieżkę albo świadomie uznać `raw_json` za jedyne źródło słownika

### 15. Parser CLI fetchera parametrów bez walidacji

`cron/allegro_fetch_category_parameters.php` tylko trimuje `argv[1]`. Literówka
w `category_id` pobierze i zapisze **inną, nową kategorię** zamiast się zatrzymać.
Ta sama klasa problemu, którą naprawiono w generatorze v2.

- [ ] dodać walidację fail-closed

### 16. `FORCE_REBUILD_STOCK_MISMATCH` — cleanup sygnału

Sygnał wypisuje się przy każdej różnicy stocku, także gdy `source_hash` i tak
by się rozjechał. Nazwa obiecuje więcej, niż mierzy. Zachowanie danych poprawne.

- [ ] rozstrzygnąć, czy sygnał ma rozróżniać przypadki, czy wystarczy zmiana nazwy

### 17. Cleanup 6 ofert sandboxowych w 322024

Sześć ofert w `alg_offers` powstało przed zmianami `Rodzaj`/`Marka` i niesie
stare wartości (`218961_283429`, `Kod producenta` = nazwa produktu).

- [ ] rozstrzygnąć po decyzji o deployu

### 18. Zero testów wersjonowanych dla funkcji czystych fundamentu

`shoper_images_validate_page`, `shoper_images_redact_preview`,
`shoper_images_redact_url` — dwie z nich bezpieczeństwa — nie mają testów w `tests/`.
Regresja w funkcjach redakcji będzie cicha.

- [ ] rozstrzygnąć, czy utrwalić testy funkcji czystych w `tests/`

### 19. Klucz konfiguracyjny współdzielony przez dwie encje

`cron/shoper_fetch_option_values.php:71` czyta `stocks_max_pages_per_run` jako
własny fallback. Fetcher stocków ten klucz **ignoruje**, co jest zaproszeniem,
żeby uznać go za martwy i usunąć z `config.php`.

**NIE USUWAĆ tego klucza** bez wcześniejszej zmiany w `shoper_fetch_option_values.php`.

- [ ] rozdzielić klucze konfiguracyjne per encja

### 20. `config.example.php` nie zna kluczy sweepów

Szablon zawiera klucze `images_*`, ale nie zawiera `products_*` ani `stocks_*`.
Operator, który zobaczy `FAIL reason=COVERAGE_DROP`, nie ma jak odkryć, gdzie
mieszka próg.

- [ ] uzupełnić szablon o brakujące klucze z komentarzem o wartościach domyślnych

---

## BEZPIECZEŃSTWO — pozostaje otwarte

Kontekst: `2026-08-16` udokumentowano kompromitację WordPressa na współdzielonym
koncie hostingowym. Literówka `.htacces` zamiast `.htaccess` wystawiała katalog
aplikacji przez około 200 dni — każdy plik `.php` był wywoływalny po HTTP.

Potwierdzone technicznie `2026-08-16`: WordPress usunięty, `0` plików
`.php`/`.sh`/`.phar` w katalogu domowym, docrooty puste, brak obcych kluczy
w `authorized_keys`, konto Claude Code read-only.

Stan bramki CLI (`zweryfikowano: 2026-08-21`): `php_sapi_name` występuje w **8**
plikach `cron/`, w tym w `cron/shoper_build_products.php`. Poprawiło to `6586edc`.
Pozycja pozostaje otwarta dla `scripts/` i `tests/`.

- [ ] zawężenie grantów DB do modelu tabelarycznego
- [ ] wyniesienie katalogu aplikacji poza docroot
- [ ] bramka CLI w `scripts/` i `tests/`
- [ ] zmierzyć `zend.exception_ignore_args` na hostingu — bez tego waga pozycji o `getTraceAsString()` pozostaje **nieznana**, a nie niska
- [ ] usunąć artefakty zawierające tokeny — potwierdzony lokalnie `logs/allegro_auth.log`; rotacja bez usunięcia pliku zostawia artefakt, który znów się napełni

      Layer 1 **nie blokuje** tego cleanupu: filtr zmian pomija status `D`,
      więc staged delete przechodzi. Dowód: odczyt reguły oraz scenariusz
      z rewizji sprzed poprawek nieblokujących; powtórzenie należy do `QR-A`.

- [ ] naprawa sinków sekretów: `lib/allegro_auth_finish.php`, `scripts/auth/allegro_auth_finish.php`, `scripts/auth/allegro_auth_start.php`, `scripts/healthcheck/test_woo.php` — duplikat auth-finish w dwóch lokalizacjach trzeba rozstrzygnąć, inaczej naprawa jednej kopii nic nie daje
- [ ] `mask()` ujawnia prefiks tokenu i jego długość przy każdym runie; deklaracja w `7` plikach. Wzorzec docelowy jest już w `cron/shoper_fetch_product_images.php` (boole `token_set` zamiast prefiksu)
- [ ] redakcja wzorca `Bearer \S+` w podglądzie surowej odpowiedzi
- [ ] opakować awaryjne logowanie w blokach `catch` w `try/catch` — 6 plików; wyjątek rzucony w `catch` daje uncaught fatal z kodem `255` zamiast `1`
- [ ] katalog `logs/` jako zasób wrażliwy — fetchery zapisują tam pełne komunikaty `PDOException`; w repo nie ma ani jednego `.htaccess`

      **ROZSTRZYGNIĘTE w `QR-A` (`2026-08-26`) — bez osłabiania reguły.**
      Reguła obejmująca katalogi logów **pozostała totalna**: `logs/.htaccess`
      i `logs/sub/.htaccess` nadal są blokowane, co harness sprawdza jako
      dowód nieosłabienia. Wyjątek zaprojektowano i świadomie odrzucono.

      Źródło pliku żyje w repo **poza** katalogiem logów:
      `deploy/logs-deny.htaccess`. Instalacja to ręczny upload na hosting pod
      nazwą `logs/.htaccess` — operacja deployu, czyli **HUMAN_GATE**.

      **Ta pozycja NADAL JEST OTWARTA.** Zamyka ją dopiero dowód HTTP 403,
      nie samo istnienie pliku w repo.

      Ścieżka natychmiastowa, legalna i NIE wymagająca obejścia bramki:
      realna ekspozycja to katalog logów osiągalny po HTTP, a nie brak pliku
      w repo. Deploy jest ręcznym uploadem, więc `.htaccess` można umieścić
      **bezpośrednio na hostingu, bez commitowania go**. To operacja deploy,
      czyli **HUMAN_GATE**, i **nie zamyka tej pozycji** — repo nadal nie ma
      źródła pliku.

      Po umieszczeniu pliku **potwierdzić żądaniem HTTP**, że znany plik
      z katalogu logów zwraca `403`. Bez tego dowodu pozycja nie może zostać
      uznana za zmitygowaną: `.htaccess` działa na Apache i LiteSpeed przy
      `AllowOverride`, a na nginx nie robi nic — plik, który nic nie robi,
      jest gorszy niż jego brak, bo zamyka temat w głowie operatora.

      Rozwiązaniem docelowym pozostaje wyniesienie katalogu aplikacji poza
      docroot — osobna, już otwarta pozycja tej sekcji.

      **NIGDY `--no-verify`.** Obejście bramki przy naprawie bezpieczeństwa
      nauczyłoby obchodzenia jej przy każdej następnej niewygodzie.

- [ ] zidentyfikować write-capable konto bazy i je zrotować lub zablokować. „Zablokowany" to nie to samo co „zrotowany"
- [ ] rotacja pozostałych poświadczeń: hasło konta Claude Code, `client_secret` Allegro, klucze API hostingu
- [ ] przeskanować historię Git pod kątem sekretów
- [ ] ocena zakresu danych osobowych: `alg_orders.buyer_email` i `raw_json` (`1` rekord)
- [ ] decyzja o zgłoszeniu naruszenia — zapisać decyzję, uzasadnienie i datę; wyznaczyć osobę odpowiedzialną
- [ ] decyzja o koncie Allegro — świadomie odłożona `2026-08-16`, dotyczy sandboxa

### Zasada przy przyszłym deployu

To nie jest zadanie do odhaczenia, tylko zasada obowiązująca przy każdym wdrożeniu.

W repo **nie ma skryptu deployu** — wdrożenie jest ręcznym, rekurencyjnym uploadem.
`.gitignore` kontroluje wyłącznie Git i **nie ma wpływu na zakres uploadu**.

Przed każdym deployem jawnie wykluczyć:

- artefakty lokalne, logi (`logs/`), dumpy bazy (`database/`)
- konfigurację z sekretami (`config.php`, `config.env`, `.env`)
- pliki narzędziowe środowiska (`.claude/`)
- **dokumentację projektu i instrukcje (`docs/`, `CLAUDE.md`)**
- **pliki koordynacyjne w roocie (`HANDOFF_*.md`, `TO_COORDINATOR_*.md`)** —
  od `QR-A` usunięte z `HEAD`, ale wykluczenie zostaje: wracają przy checkoucie
  starszej rewizji
- **`scripts/githooks/`** — narzędzia stacji roboczej, na hostingu bezużyteczne
- **`tests/`**, w tym `tests/githooks_layer1_test.sh`

Osobno **`deploy/`**: to katalog ŹRÓDEŁ, a nie treści do wgrania pod tą nazwą.
`deploy/logs-deny.htaccess` instaluje się **jako `logs/.htaccess`**, nie jako
`deploy/logs-deny.htaccess`. Rekurencyjny upload całego `deploy/` nie zrobi
szkody (plik niesie same dyrektywy odmowy), ale **nie zamknie** pozycji
bezpieczeństwa — ta wymaga dowodu HTTP 403 z katalogu logów.

Grupy z dokumentacją i plikami koordynacyjnymi bywają pomijane, a są wśród
najwrażliwszych: zawierają opis otwartych podatności, ścieżki do artefaktów
z tokenami oraz nazwy hosta, bazy i użytkowników. Nie ma tam wartości sekretów,
ale jest gotowa mapa celów.

---

## PÓŹNIEJ

### 21. Lifecycle ofert

`products.availability_status` ma pisarza i **nadal nie ma czytelnika**.
Docelowym czytelnikiem jest bramka publikacji w warstwie kanału.

- [ ] blokada publikacji
- [ ] pause / end aktywnej oferty
- [ ] resume po powrocie produktu

Podstawa rozdziału: `docs/08_PRODUCT_REQUIREMENTS.md` §7 i §11 — status produktu
bazowego to co innego niż status oferty kanałowej.

### 22. Allegro foundation — pozostałe kategorie

- [ ] odświeżyć snapshoty `46107`, `121600`, `121619`, `261258` (kwiecień 2026)
- [ ] przygotować matrix parametrów
- [ ] `alg_attribute_value_map` — tabela nie istnieje w bazie

**`121600` i `46107` są kategoriami kontrolnymi. Obecny priorytet to BRAK REGRESJI.**

Legacy behavior `248811_958954` w `121600` **pozostawione świadomie**. Nie zakładamy,
że zachowanie `322024` należy automatycznie przenieść na pozostałe kategorie —
ewentualna analiza wymaga osobnego taska i HUMAN_GATE.

### 23. Compliance / GPSR

`safety_information` w RAW ma strukturę, ale wszystkie pola są `null`,
`gpsr_certificates` puste.

- [ ] model producentów, fallback własnej marki, dane bezpieczeństwa, blokady publikacji

### 24. Shipping

Stoi na trzech pustych tabelach RAW bez sweepu — patrz pozycja `8`.

### 25. Generator v3

Nierozpoczęty. Komponenty: `PricingResolver`, `CategoryRuleResolver`,
`PayloadBuilder`, `OfferValidator`, `OfferRepository`, `OfferSyncService`.

### 26. Orders / Woo

`alg_offers` `13`, `alg_orders` `1`. Uwaga: `alg_orders` zawiera dane osobowe.

---

## NIE RUSZAĆ TERAZ

- dużego refactoru generatora v2
- pełnego generatora v3
- **usuwania allowlisty stocków** w `cron/shoper_build_products.php` — sweep jej NIE zastępuje; test regresji: `5116` (`purchase_price_net = 4.05`)
- podnoszenia `SAFETY_LIMIT` w reakcji na STOP — to sygnał problemu z pokryciem sweepu, nie za ciasny próg
- wgrywania rekurencyjnie katalogu projektu na hosting bez sprawdzenia zawartości
- produkcyjnego deployu przez Claude
- produkcyjnego zapisu do bazy przez Claude bez HUMAN_GATE
- zmian schematu bez osobnego planu migracji
- **zgadywania MPN** — dotyczy także POC z pozycji `2`
