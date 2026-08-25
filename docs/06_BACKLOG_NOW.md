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
  — zainstalowany lokalnie, NIEWERSJONOWANY (patrz QR-A)
```

`DONE` dotyczy **wykonanej pracy w danym kroku**. Nie oznacza, że findingi
bezpieczeństwa zostały przez to zamknięte.

### NEXT — w tej kolejności

```
QR-A  wersjonowane canonical source Layer 1 + procedura instalacji i weryfikacji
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

Jeden wyjątek jest **techniczny, nie kolejkowy**: repo-side dodanie
`logs/.htaccess` jest dziś blokowane przez Layer 1 — patrz `QR-A` i dopisek
przy tej pozycji w sekcji BEZPIECZEŃSTWO.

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

Status: **OTWARTE** — pierwszy krok kolejki

Hook żyje wyłącznie jako aktywna kopia w katalogu hooków. Nie ma źródła,
z którego da się go odtworzyć po utracie katalogu Gita, po świeżym klonie ani na
innej stacji. Zreviewowana treść istnieje w jednym egzemplarzu, a jej zniknięcie
nie zostawia śladu.

- [ ] dodać canonical source do repo
- [ ] procedura instalacji: **kopiowanie** do `common-dir/hooks/`; **NIE**
      ustawiać `core.hooksPath` na katalog w drzewie roboczym — katalog w drzewie
      jest zawartością gałęzi i powtórzy los `e643023`
- [ ] procedura weryfikacji: jak sprawdzić, że kopia jest obecna i zgodna
      ze źródłem; dopiero tutaj zapis sumy kontrolnej ma sens
- [ ] dopiero po tym kroku statusy `LOCAL COMMITTED` / `MERGED` zaczynają
      mieć desygnat
- [ ] po dodaniu canonical source **skrócić** bloki „Co blokuje" i „Dowód"
      w `docs/00` sekcja `E` do odsyłacza — dwie kopie tej samej reguły
      rozjadą się, tak jak rozjechały się trzy kopie reconcilera
- [ ] domknąć dwa drobiazgi z review: niespójne wyciszenie błędu przy odczycie
      blobu oraz encje HTML w komentarzu opisującym format
- [ ] powtórzyć na treści zainstalowanej dziewięć scenariuszy E2E wykonanych
      na rewizji sprzed poprawek nieblokujących
- [ ] wykonać E2E w worktree w **detached HEAD** — dziś pokrycie ma status
      `EXPECTED — NOT VERIFIED`
- [ ] weryfikacja `pre-merge-commit` realnym merge'em non-FF: gałąź jednorazowa,
      oczekiwany blok, przerwanie merge'a
- [ ] wybrać i udokumentować strategię integracji `feat/shoper-foundation`,
      wraz ze sprawdzeniem, czy wybrany wariant uruchamia bramkę
- [ ] **zaprojektować wyjątek albo poprawkę reguły dla katalogów logów** —
      dziś Layer 1 blokuje dodanie `logs/.htaccess`, czyli otwartą pozycję
      bezpieczeństwa z tego pliku
- [ ] cleanup sześciu śledzonych artefaktów `HANDOFF_*` / `TO_COORDINATOR_*`
      w roocie — Layer 1 celowo przepuszcza staged delete; zazębia się
      z decyzją o integracji `feat/shoper-foundation`, bo dwa z tych plików
      mają różne wersje na różnych gałęziach

**Integracja `feat/shoper-foundation` — do rozstrzygnięcia PRZED scaleniem.**

```
merge tworzacy commit scalajacy (non-FF)   moze uruchomic pre-merge-commit
merge fast-forward                         nie tworzy commita,
                                           wiec tego hooka nie uruchamia
```

Strategię trzeba wybrać osobno przed scaleniem. **Nie przesądzamy dziś** wariantu
squash, rebase, cherry-pick ani integracji ręcznej — każdy z nich ma własne
zachowanie wobec bramki i **żadne z nich nie zostało dotąd sprawdzone**.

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

Status: **OTWARTE — osobna bramka**

Trzy commity (`9084635`, `9a65cfc`, `24c623c`) istnieją **wyłącznie lokalnie**.
Gałąź `feat/allegro-v2-322024` nie ma upstreamu.

- [ ] decyzja o push
- [ ] decyzja o deploy; obowiązuje `Zasada przy przyszłym deployu` niżej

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

      **UWAGA: enforcement Layer 1 blokuje dziś tę naprawę.** Reguła obejmująca
      katalogi logów zatrzyma commit dodający do nich plik `.htaccess`, także
      w wariancie zagnieżdżonym pod `scripts/`.

      Docelowo: **zaprojektowany wyjątek albo poprawiona reguła**, przechodząca
      przez normalne review — pozycja jest na checkliście `QR-A`.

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
- **pliki koordynacyjne w roocie (`HANDOFF_*.md`, `TO_COORDINATOR_*.md`)**

Dwie ostatnie grupy bywają pomijane, a są wśród najwrażliwszych: zawierają opis
otwartych podatności, ścieżki do artefaktów z tokenami oraz nazwy hosta, bazy
i użytkowników. Nie ma tam wartości sekretów, ale jest gotowa mapa celów.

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
