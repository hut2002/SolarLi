# 06_BACKLOG_NOW

## Zasada dat weryfikacji

Każdy blok danych ma podaną datę weryfikacji.

- `zweryfikowano: RRRR-MM-DD` — sprawdzone zapytaniem lub odczytem kodu w tej dacie
- `przeniesione z wcześniejszego checkpointu, nie re-weryfikowane` — dana ze starszego zapisu, nie sprawdzona ponownie

---

## TERAZ

Jeden następny krok:

**Rebuild `products` — pierwsze uruchomienie filtra zdjęć na danych**

Filtr martwych zdjęć w `cron/shoper_build_products.php` jest **wykonany**
(`2026-08-19`, branch `feat/shoper-images-filter` z `f042eaa`,
**LOCAL TESTED / PASS — NOT DEPLOYED, NOT MERGED**).

Wszystkie trzy pytania, dla których ten task miał najpierw plan, są rozstrzygnięte:

1. **`source_hash`** — filtr stoi PRZED akumulacją `$imagesJsonUsed`, więc hash
   zmienia się dokładnie tym produktom, które mają martwe zdjęcie. Potwierdzone,
   nie założone: harness liczy `sha1()` wzorem z pliku dla obu wariantów.
2. **`6544` / `6672` / `6675`** — potwierdzone, że filtr ich nie obejmie
   (jedyny stock każdego z nich jest `missing` → `SKIP_INCOMPLETE_STOCKS`
   przed blokiem zdjęć). Poza zakresem, PATCH 3.
3. **`is_hidden`** — bez zmiany (`0` z `1438` wierszy; polityka kanału, nie higiena RAW).
   **Wybór `main`** — bez kodu: sam filtr redukuje populację podwójnego `is_main`
   z `5` do `0`, a determinizm zapewnia `ORDER BY sort_order, gfx_id` przy `gfx_id`
   będącym kluczem głównym.

Zakres naprawy (suma kontrolna `10`): filtr czyści **`6` z `10`** martwych `gfx_id`
w `5` z `9` dotkniętych produktów. Poza zasięgiem `4`: `7751`/`6321` (sierota),
`8202`/`6544`, `8416`/`6672`, `8419`/`6675` (odcięte na `stale_stock_rows`).

Następny krok wykonuje **operator**, nie Claude Code — skrypt ładuje `config.php`
i zapisuje do `products`. Protokół weryfikacji po rebuildzie: `docs/00_CURRENT_STATE.md`,
sekcja „Następny krok".

**WARUNEK NUMER 1 PRZED SCALENIEM GAŁĘZI:** nagłówek
`cron/shoper_reconcile_product_images.php` (sekcja „Czego ten skrypt świadomie NIE robi")
twierdzi po tej zmianie NIEPRAWDĘ — mówi, że builder czyta wszystkie wiersze zdjęć
bez filtra stanu. Plik był zamrożony kontraktem, więc korekta należy do operatora.
Gotowa treść zastępcza: `docs/00_CURRENT_STATE.md`, sekcja „Następny krok".

Szczegóły i pomiary: `docs/00_CURRENT_STATE.md`, sekcja „Zdjęcia".

Pozycje otwarte wyniesione z review integracji `2026-08-18` — sekcja
`BŁĘDY / DO SPRAWDZENIA`, pozycje o rozjeździe trzech kopii reconcilera,
wyzwalaczu ekstrakcji, `SAFETY_LIMIT` dla zdjęć, zamrożonym produkcie `6544`
i kolejności deployu wobec migracji DDL.

Wdrożenie czegokolwiek na hosting jest osobną decyzją i osobną bramką —
patrz `4b` oraz `Zasada przy przyszłym deployu`.

---

## ZROBIONE

### 1. Uporządkować dokumentację Solarli

- [x] ustalić aktualną kolejność pracy
- [x] zaktualizować `00_CURRENT_STATE.md`
- [x] zaktualizować `06_BACKLOG_NOW.md`
- [x] sprawdzić pozostałe docs
- [x] usunąć stare i sprzeczne informacje

---

### 2. Przygotować Claude Code

Checkpoint `2026-08-12`.

- [x] przygotować `CLAUDE.md`
- [x] ustawić bezpieczne uprawnienia
- [x] przygotować dostęp read-only do testowej bazy
- [x] przygotować agentów i reviewerów
- [x] sprawdzić i ewentualnie zainstalować `claude-council`

Konto Claude Code do bazy potwierdzone jako read-only:

wyłącznie `SELECT` i `SHOW VIEW`, bez zapisu i bez DDL.

---

### 3. PATCH 1 — Shoper products full sweep

Status:

**ZAKOŃCZONY**

Commit:

`5f73468`

- [x] analiza problemu bez zmiany kodu
- [x] plan i review
- [x] implementacja
- [x] test lokalny
- [x] test runtime uruchomiony z hostingu
- [x] wdrożenie na hosting TEST

Dowód z `sys_sync_runs` (`zweryfikowano: 2026-08-16`):

```
id 1  2026-08-13 21:48:34  failed    (0 rekordow)
id 2  2026-08-13 21:50:54  complete  17 stron  850/850
id 3  2026-08-13 21:53:22  complete  17 stron  850/850
id 4  2026-08-13 21:56:17  complete  17 stron  850/850
id 5  2026-08-14 01:31:12  complete  17 stron  850/850
```

Przyczyna runu `1` opisywana jako „przerwane połączenie sieciowe": przeniesione z wcześniejszego checkpointu, nie re-weryfikowane.

`src_shoper_products` (`zweryfikowano: 2026-08-16`):

```
852 rekordy
  ze stemplem run 5    850
  bez stempla            2   -> 6672 i 6675
```

Kontrakt wprowadzony przez PATCH 1:

`sys_sync_runs` ma unikalny klucz `(cycle_id, source, entity)`. Retry jest dopuszczalny wyłącznie w nowym `cycle_id`, więc ponowna próba nie doklei się do wcześniejszego cyklu. Run jest uznawany za kompletny dopiero po przejściu bramki pokrycia `products_min_coverage_ratio`, przy hard capie liczby stron i watchdogu przerywającym zawieszony cykl.

Stan faktyczny: `--cycle-id` jest opcjonalny, a przy `NULL` UNIQUE nie chroni
(NULL-e nie kolidują). Orchestratora podającego `cycle_id` jeszcze nie ma —
kolumna występuje w jednym pliku w repo. Ochrona jest dziś bezczynna.
Przy sweepie stocków i zdjęć trzeba to rozstrzygnąć, a nie zakładać,
że wielo-encyjny cykl już działa.

`zweryfikowano: 2026-08-17`

Zakres PATCH 1 dotyczy wyłącznie `src_shoper_products`.

---

### 4. PATCH 2 — reconciliation `src_shoper_products`

Status:

**LOCAL TESTED / PASS — NOT DEPLOYED**

#### Dwie rzeczy, których nie wolno pomylić

Potwierdzenie operatora (hostingu nie sprawdzano technicznie w tym checkpoincie):

- kod PATCH 2 **nie został wdrożony na hosting**
- testy były wykonywane **lokalnie**
- połączenie szło do **realnej zdalnej bazy**
- dlatego zmiany `source_state` w bazie są **realne i trwałe**

Kod nie działa na hostingu, a mimo to produkty `6672` i `6675` mają dziś
`source_state = 'missing'` naprawdę, nie w symulacji.

Plik:

`cron/shoper_reconcile_products.php`

`389` linii, nowy, nieśledzony przez Git.

#### Cel

Rozpoznać rekordy `src_shoper_products`, których Shoper przestał zwracać,
i w kontrolowany sposób oznaczyć ich `source_state`.

Bez usuwania historii.

#### Wyniki

`zweryfikowano: 2026-08-17`

```
R0 = 5 (2026-08-14 01:31)   R1 = 4 (2026-08-13 21:56)

present    850
suspect      0
missing      2   -> dokladnie 6672 i 6675
undefined    0

dry-run    PASS, zero zapisu do bazy
           dowod: sys_logs nie uroslo ani o wiersz
apply #1   zmieniono dokladnie 2 rekordy
apply #2   0 zmian, "brak zmian do zapisania" — idempotencja PASS
           dowod: sys_logs nadal jeden wpis, id 978

products   853, MAX(updated_at) 2026-08-13 00:09:07 — nietkniete (D2)
sys_logs   jeden wpis audytowy: id 978, RECONCILE_OK,
           meta zawiera oba product_id, zero pol wrazliwych
```

Stan `src_shoper_products` po PATCH 2 (`zweryfikowano: 2026-08-17`):

```
852 rekordy
  present  850
  missing    2   -> 6672 (fetched_at 2026-04-13 18:26:20)
                    6675 (fetched_at 2026-06-03 22:05:35)
```

`fetched_at`, `updated_at` i `last_seen_run_id` tych dwóch rekordów **nie zostały zmienione**.

Skrypt celowo nie rusza `updated_at`, żeby kolumna zachowała znaczenie
„ostatnia zmiana danych ze źródła".

#### Decyzje

- `D1` — klasyfikacja w wariancie A, na podstawie dwóch ostatnich kompletnych runów (`R1` / `R0`)
- `D2` — `products.availability_status` **nie jest ruszane** w PATCH 2
- `D3` — dry-run oznacza literalnie **ZERO WRITE** do bazy
- `D4` — zaakceptowana semantyka historii
- `D5` — bezwzględny safety limit: `20` faktycznych przejść stanu
- `D6` — predykat MUSI obsłużyć `NULL`
- `D7` — klasyfikacja trójstanowa (patrz niżej)

Doprecyzowanie `D1`:

`sys_sync_runs` obsługuje wiele encji, a docelowo także wielu dostawców, więc „dwa ostatnie kompletne runy" bez filtra jest gotowym błędem.

Klasyfikacja trójstanowa, wdrożona i przetestowana:

```
last_seen_run_id = R0                -> present
last_seen_run_id = R1                -> suspect
last_seen_run_id IS NULL lub < R1    -> missing
cokolwiek innego                     -> undefined -> STOP
```

Obsługa NULL jest obowiązkowa. Predykat `last_seen_run_id < R0` sam w sobie
NIE łapie NULL-i, bo `NULL < liczba` daje w SQL `NULL`, nie `TRUE`.
Oba realne przypadki (`6672`, `6675`) mają stempel `NULL`, więc implementacja
wg starego zapisu byłaby cichym no-opem: zero rekordów, zero błędów,
raport „wszystko w porządku".

Zapis `last_seen_run_id < R0` jako obowiązujący predykat jest **błędem historycznym**
tego dokumentu i został zastąpiony powyższą klasyfikacją.

Predykat wyboru runów bez zmian:

```
status = 'complete' AND source = 'shoper' AND entity = 'products'
```

sortowane po `id` malejąco.

Nadal obowiązuje powód odrzucenia `NOT IN (R0, R1)`: runy zakończone `failed`
również stemplują wiersze (`cron/shoper_fetch_products.php:479-485`,
komentarz w linii `319`), więc `NOT IN` dałby false positive na rekordach
dotkniętych nieudanym runem.

`zweryfikowano: 2026-08-17`

Doprecyzowanie `D3`:

`lib/Logger.php` wykonuje `INSERT INTO sys_logs`, a każdy skrypt cron loguje przez Logger (`zweryfikowano: 2026-08-16`).

W trybie dry-run logowanie do bazy musi być wyłączone — raport idzie na stdout lub do pliku. To jedyne odstępstwo od konwencji logowania.

`CronLock` jest bezpieczny, używa `GET_LOCK` bez zapisu do tabel.

Doprecyzowanie `D5`:

Bezwzględny safety limit: `20` FAKTYCZNYCH PRZEJŚĆ STANU
w jednym uruchomieniu, we wszystkich kierunkach — także przy powrocie
`missing`/`suspect` -> `present`.

Dokładnie 20 jest dozwolone. STOP dopiero przy `> 20`.

Limit NIE dotyczy populacji rekordów `missing`. Stan `missing` jest lepki:
raz wycofany produkt ma zamrożony stempel, a każdy kolejny kompletny run
oddala go od R1, więc populacja rośnie monotonicznie. Limit na populacji
wyłączyłby ten mechanizm na stałe po około 21 wycofanych produktach.

#### Warunek do ustalenia przed implementacją i testem — rozstrzygnięty

Rozstrzygnięcie (`2026-08-17`):

Skrypt ładuje `config.php` i łączy się poświadczeniem stamtąd.
**Nie zweryfikowano, jakie to konto** — `config.php` jest objęty zakazem odczytu.
Zakładamy, że jest to konto aplikacyjne, bo taki jest wzorzec wszystkich cronów.

Nie ma mechanizmu nadpisania na konto read-only. Dlatego Claude Code nie uruchamiał
skryptu ani razu, także w dry-run: samo połączenie tym poświadczeniem łamałoby
HARD RULE, niezależnie od tego, czy cokolwiek zostanie zapisane.

Wszystkie trzy uruchomienia (dry-run, apply #1, apply #2) wykonał operator
ręcznie, lokalnie. Claude Code weryfikował wynik wyłącznie zapytaniami
read-only na koncie `xeto7t_cloude`.

Bezpieczny mechanizm dry-runu na koncie read-only nadal NIE ISTNIEJE.
To pozostaje otwarte przed sweepem stocków, jeżeli ma być uruchamiany
przez Claude Code.

Wynika stąd sprzeczność do rozstrzygnięcia: sekcja o etapie zabezpieczenia
niesie oświadczenie operatora „aplikacyjny użytkownik bazy zablokowany",
a PATCH 2 wykonał 2026-08-17 realny zapis do bazy poświadczeniem z `config.php`.
Obie tezy nie mogą być prawdziwe jednocześnie. Możliwe wyjaśnienia:
konto nigdy nie było zablokowane, zostało odblokowane, albo `config.php`
zawiera dziś inne poświadczenie zapisujące.

- [ ] rozstrzygnąć, jakie konto wykonało zapis PATCH 2

Sekcja `ETAP ZABEZPIECZENIA HOSTINGU` pozostaje niezmieniona — to zastrzeżenie
jest zapisane tutaj celowo, żeby nie modyfikować zamrożonego zapisu incydentu.

#### Konsekwencja dla dowodu z sekcji o incydencie

Sekcja o etapie zabezpieczenia używa argumentu „brak zapisu w sprawdzonych
tabelach od `2026-08-14 01:32`" jako pośredniego potwierdzenia.

PATCH 2 pokazał, że ta metoda **nie wykrywa zapisów tego typu**: `UPDATE`
zmienia wyłącznie `source_state` i celowo nie rusza `updated_at`, więc
realny zapis z `2026-08-17` nie przesunął żadnego znacznika czasu.
Jedynym śladem jest wpis w `sys_logs` (id 978).

Heurystyka czasowa nadaje się do wykrywania zapisów zmieniających dane,
nie zmieniających metadane klasyfikacji.

`zweryfikowano: 2026-08-17`

#### Schemat kolumny `source_state`

Schemat kolumny (`zweryfikowano: 2026-08-17`):

```
source_state  varchar(16)  NOT NULL  DEFAULT 'present'
CHECK constraints: BRAK
```

Schema nie wymusza słownika wartości. `present`, `suspect` i `missing`
mieszczą się w 16 znakach. Literówka w wartości stanu przeszłaby
niezauważona aż do PATCH 3.

#### Świadomie przyjęte ryzyko operatora

Data decyzji: `2026-08-17`

Zapis PATCH 2 wykonano poświadczeniem, którego rotacja pozostaje otwartą
pozycją bezpieczeństwa. Operator został o tym uprzedzony przed bramką
i świadomie zdecydował o wykonaniu zapisu.

Uzasadnienie: dwa wiersze w kolumnie, której dziś nie czyta żaden kod
(`source_state` — 0 wystąpień poza `cron/shoper_reconcile_products.php`).
Promień rażenia do czasu PATCH 3 jest praktycznie zerowy.

To jest świadomie przyjęte ryzyko operatora, a nie potwierdzenie,
że sprawa poświadczeń jest zamknięta.

#### Kryterium akceptacji dry-run

Kryterium akceptacji dry-run: lista zakwalifikowanych rekordów musi zawierać
dokładnie `6672` i `6675` i nic poza nimi. Każdy dodatkowy rekord = STOP i analiza,
zanim cokolwiek zostanie zapisane.

Kryterium **zostało spełnione** — lista zawierała dokładnie `6672` i `6675`
(`zweryfikowano: 2026-08-17`).

#### Dwa tryby zatrzymania, których należy się spodziewać

**Run `failed` po ostatnim `complete` wywoła `undefined` i STOP.**
`cron/shoper_fetch_products.php` stempluje wiersze na każdej stronie, zanim
wiadomo, czy run się powiedzie. Nieudany przebieg zostawia więc stemple
z numerem wyższym niż R0. Takie rekordy trafiają do stanu `undefined`
i skrypt zatrzymuje się z kodem `4`. To zachowanie zamierzone, fail-closed.
Reconciliation odblokuje się po następnym kompletnym runie.
Scenariusz jest codzienny, nie egzotyczny.

**Coverage ratio `0.9` może wygenerować ponad 20 przejść.**
`products_min_coverage_ratio` domyślnie wynosi `0.9`, więc run może dostać
status `complete`, widząc `765` z `850` produktów. Wtedy około `85` wierszy
legalnie zostaje bez stempla R0, co daje około `85` przejść stanu i STOP
na bramce D5 z kodem `5`.

**Limitu D5 NIE WOLNO wtedy podnosić.** To sygnał problemu z pokryciem
sweepu, a nie za ciasny próg. Podniesienie limitu zamieni bezpieczne
zatrzymanie w masową, błędną dezaktywację produktów.

Zamiast podnosić limit należy zbadać pokrycie ostatniego runu i w razie
potrzeby powtórzyć pełny fetch przed reconciliation.

#### Kolejność

- [x] ustalić sposób realizacji dry-run read-only i testu WRITE
- [x] implementacja zgodna z `D1`–`D7`
- [x] dry-run w trybie ZERO WRITE
- [x] review
- [x] HUMAN_GATE przed testem zapisu
- [x] test zapisu na kontrolowanym dostępie
- [x] sprawdzenie wyniku na przypadkach kontrolnych
- [ ] wdrożenie na hosting — patrz pozycja `4b. Wdrożenie PATCH 2 na hosting`

#### Produkty testowe

- `6672` — `fetched_at 2026-04-13 18:26:20`, po PATCH 2 `source_state = 'missing'`
- `6675` — `fetched_at 2026-06-03 22:05:35`, po PATCH 2 `source_state = 'missing'`

`zweryfikowano: 2026-08-17`

Produkt `5116` nie należy do PATCH 2 — jest testem regresji sweepu stocków, patrz pozycja `Sweep STOCKS`.

---

## ETAP ZABEZPIECZENIA HOSTINGU

Nie jest to pozycja zrobiona — dlatego stoi poza sekcją `ZROBIONE`.

Status:

**CZĘŚCIOWO WYKONANY** — pozycje otwarte w sekcji `BEZPIECZEŃSTWO — POZOSTAJE OTWARTE`.

Uwaga nazewnicza: to jest etap zabezpieczenia **hostingu**, a nie „środowiska pracy Claude Code" (pozycja `2` w `ZROBIONE`).

Potwierdzone technicznie (`zweryfikowano: 2026-08-16`):

- [x] WordPress usunięty, hosting wyczyszczony
- [x] `0` plików `.php` / `.sh` / `.phar` w katalogu domowym konta
- [x] docrooty puste
- [x] `crontab -l` pusty
- [x] `atq` pusty
- [x] brak obcych kluczy w `authorized_keys`
- [x] konto bazodanowe Claude Code read-only (`SELECT`, `SHOW VIEW`)

Oświadczenia operatora, niezweryfikowane technicznie w tym checkpoincie:

- skan dhosting: `0` malware
- dPanel sprawdzony
- hasła dPanel, SSH i FTP/SFTP zmienione
- klucze WooCommerce usunięte
- aplikacyjny użytkownik bazy zablokowany
- token Shopera zmieniony i przetestowany: `HTTP 200` / `TOKEN_OK` / `AUTH_VARIANT=2`

Pośrednie potwierdzenie techniczne blokady zapisu do bazy (`zweryfikowano: 2026-08-16`):

brak zapisu w sprawdzonych tabelach (`src_shoper_*`, `products`) od `2026-08-14 01:32`
oraz brak zmian w `products` od `2026-08-13 00:09`.

Brak zapisów NIE jest dowodem bezpieczeństwa. Eksfiltracja przez SELECT nie zostawia zapisów.
Ten fakt mówi wyłącznie o braku modyfikacji, nie o braku odczytu.

Skutek literówki `.htacces`: przez około 200 dni każdy plik `.php` aplikacji był wywoływalny bezpośrednio przez HTTP.
Żaden plik projektu nie ma bramki CLI (`php_sapi_name`) — 0 wystąpień w kodzie projektu (`zweryfikowano: 2026-08-16`).

Artefakty incydentu — zapis historyczny:

w **katalogu roboczym** projektu istniał katalog `Wirus/` z artefaktami incydentu.
Był nieśledzony przez Git i nigdy nie trafił do historii repozytorium
(`zweryfikowano: 2026-08-17`).

Został usunięty `2026-08-17`. Kopii nie zachowano — świadoma decyzja operatora.

Trzy powiązane pozycje zdjęto z listy bezpieczeństwa niżej. Dwie były bezprzedmiotowe
wraz ze zniknięciem katalogu; wymóg kontroli zakresu uploadu został uogólniony
i przeniesiony do sekcji „Zasada przy przyszłym deployu".

Szczegóły incydentu: `docs/00_CURRENT_STATE.md`.

---

## KOLEJKA FUNDAMENTÓW

### 4b. Wdrożenie PATCH 2 na hosting

Status:

**DO ZROBIENIA**

To nie jest część zakresu sweepu stocków — dlatego stoi jako osobna pozycja.

- [ ] wdrożyć `cron/shoper_reconcile_products.php` na hosting
      (PATCH 2 jest przetestowany lokalnie, ale NIE wdrożony)

Kontekst do świadomej decyzji: wdrożenie nastąpi w sytuacji, w której pozycje
bezpieczeństwa „wyniesienie katalogu aplikacji poza docroot" oraz „bramka CLI
(`php_sapi_name`) we wszystkich skryptach `cron` / `scripts` / `tests`"
są **nadal otwarte**. Ten konkretny plik ma już bramkę CLI
(`zweryfikowano: 2026-08-17`), co nie zamyka żadnej z tych dwóch pozycji.

Obowiązuje przy tym sekcja `Zasada przy przyszłym deployu`.

---

### 5. Sweep STOCKS

Podzielony na dwa etapy o różnej testowalności.

Powód podziału: Etapu B **nie da się przetestować na danych**, dopóki nie istnieją
DWA kompletne runy encji `product_stocks`. Na `2026-08-17` jest ich zero,
a wykonać je może wyłącznie operator.

#### Etap A — pełny fetch + stempel runu

Status:

**RUNTIME TESTED / PASS — NOT DEPLOYED**

Migracja DDL i pierwszy pełny run wykonane przez operatora `2026-08-17`.
Decyzja o uznaniu za PASS: operator, `2026-08-17` — patrz „Zestaw kontrolny" niżej.

Plik: `cron/shoper_fetch_product_stocks.php` (przepisany, 272 -> ok. 725 linii,
niezacommitowany).

Wynik runu (`zweryfikowano: 2026-08-17`):

```
run_id 6   cycle_id NULL   status complete   pages_total 51
items_seen 1267   distinct_seen 1267   czas 155 s
coverage_ratio 0.9969   skipped_items 0   count_mismatch 0
src_shoper_product_stocks  1273 rekordy: 1267 ze stemplem, 6 bez, 0 z innym
sys_logs +1 (id 979)   kod wyjscia 0
products i src_shoper_products bez zmian
5116: allowlista cala ze stemplem, martwe warianty bez stempla, cena 4.05
```

Stan przed zmianą (`zweryfikowano: 2026-08-17`):

```
src_shoper_product_stocks   1271 rekordow, 852 produkty
                            ostatni fetch 2026-08-11 20:12:14
                            BRAK kolumn last_seen_run_id i source_state
sys_sync_runs               5 runow, wszystkie entity='products'
                            zero runow dla product_stocks
feed przy limit=25          51 stron, ostatnia 16 pozycji -> ok. 1266 pozycji
                            (dowod: sys_logs, meta.pages_last_seen, wpisy z 2026-08-11)
stocks_max_pages_per_run    realnie 1 -> pelny cykl to dzis 51 uruchomien crona
```

- [x] utwardzić pełny cykl fetchu stocków
- [x] stempel runu na rekordach
- [x] **KROK 0 — migracja DDL** — wykonana `2026-08-17`, schemat zweryfikowany
      read-only: obie kolumny obecne, `1271 / 0 / 1271` przed runem
- [x] pierwszy run wykonany przez operatora + weryfikacja kryteriów PASS
- [x] kontrola stempli na `5116` — allowlista cała ostemplowana, martwe warianty bez stempla
- [ ] test regresji pricingu na `5116` **po rebuildzie** — wymaga uruchomienia
      `cron/shoper_build_products.php`, czyli osobnego kroku poza Etapem A
- [x] **drugi kompletny run** — wykonany `2026-08-17`, run `7`, PASS.
      Warunek wejścia do Etapu B spełniony: `R0 = 7`, `R1 = 6`
- [ ] wdrożenie na hosting — osobna pozycja, obowiązuje `Zasada przy przyszłym deployu`

#### Wynik runu 7 — drugi kompletny run

`zweryfikowano: 2026-08-17`

```
run_id 7   cycle_id NULL   status complete   pages_total 51
items_seen 1267   distinct_seen 1267   czas 149 s

baseline_source     last_complete_run   <- PIERWSZY RAZ, nie fallback
baseline_run_id     6
baseline_raw_count  1267                <- distinct_seen runu 6, nie COUNT(*)
coverage_ratio      1.0                 (prog 0.9)
count_reported      1267   count_mismatch 0
skipped_items       0      fail_reason NULL

rows_all 1273:  stempel 7 = 1267,  stempel 6 = 0,  NULL = 6,
                stempel < 6 = 0,   stempel > 7 = 0
source_state    1273 x 'present'  — fetcher nadal nie dotyka
sys_logs        dokladnie +1: id 980, info, OK
kod wyjscia     0

products             853, MAX(updated_at) 2026-08-13 00:09:07  BEZ ZMIAN
src_shoper_products  852, MAX(updated_at) 2026-08-14 01:32:01  BEZ ZMIAN
5116                 allowlista ze stemplem 7, martwe warianty NULL, cena 4.05
```

Run 7 przetestował **jedyną nieprzetestowaną dotąd ścieżkę baseline**
(`last_complete_run`). Zachował się idempotentnie: `distinct_seen` bez zmian,
zero rekordów utraconych, zero nowych, zero stanów `undefined`.

Bez aktualnego stempla nadal dokładnie ta sama szóstka:
`5329, 5669, 5721, 6973, 7101, 7104`.

#### Plan migracji — wymagany przez Zasadę 10 z `docs/02_PROJECT_RULES.md`

Problem: `src_shoper_product_stocks` nie ma czym oznaczyć rekordu widzianego
w runie ani czym zapisać jego stanu. Bez tego nie istnieje pojęcie „pełny cykl"
dla tej encji, a więc nie ma podstawy do reconciliation.

Zakres: dwie nowe kolumny, zero zmian w istniejących, zero zmian danych.

DDL:

```sql
ALTER TABLE src_shoper_product_stocks
  ADD COLUMN last_seen_run_id BIGINT(20) UNSIGNED NULL DEFAULT NULL AFTER updated_at,
  ADD COLUMN source_state VARCHAR(16) NOT NULL DEFAULT 'present' AFTER last_seen_run_id;
```

Weryfikacja po migracji (read-only):

```sql
SHOW CREATE TABLE src_shoper_product_stocks;
SELECT COUNT(*) AS wszystkie,
       COUNT(last_seen_run_id) AS ze_stemplem,
       SUM(source_state = 'present') AS present
FROM src_shoper_product_stocks;
```

Oczekiwane: `1271 / 0 / 1271`.

Rollback:

```sql
ALTER TABLE src_shoper_product_stocks
  DROP COLUMN source_state,
  DROP COLUMN last_seen_run_id;
```

Ryzyko migracji: niskie. `1271` wierszy, brak kluczy obcych na tej tabeli
(`information_schema.KEY_COLUMN_USAGE`: wyłącznie `PRIMARY (stock_id)`).
Typy zgodne 1:1 z `src_shoper_products`, gdzie te same kolumny działają od PATCH 1/2.
Rollback przed pierwszym runem jest bezstratny; po pierwszym runie oznacza
wyłącznie utratę stempli do odtworzenia kolejnym sweepem, nie utratę danych źródłowych.

`sys_sync_runs` **nie wymaga migracji** — `entity` to `varchar(32)`,
a `product_stocks` ma 14 znaków (`zweryfikowano: 2026-08-17`).

**Pułapka przy pomyłce kolejności — pierwszy run PRZED migracją spala `cycle_id`.**

Wiersz w `sys_sync_runs` powstaje PRZED pierwszym UPSERT-em. Jeżeli skrypt zostanie
uruchomiony przed `ALTER TABLE` z jawnym `--cycle-id`, kolejność jest taka:
wiersz runu powstaje, dopiero UPSERT rzuca `Unknown column`. Wiersz zostaje domknięty
jako `failed`, ale **zajmuje na stałe klucz `(cycle_id, 'shoper', 'product_stocks')`**.

Retry po wykonaniu DDL z tym samym `cycle_id` odbije się o `RUN_ALREADY_EXISTS`
i sweep się nie wykona. **Retry musi użyć NOWEGO `cycle_id`.**

Danych to nie psuje — fail-closed, zero zapisu do RAW. Uruchomienie standalone
(bez `--cycle-id`) tego problemu nie ma, bo `NULL` nie koliduje w UNIQUE.

Dlatego pierwszy run zalecany jest **bez `--cycle-id`**.

Decyzja operatora z `2026-08-17`: obie kolumny w jednym oknie DDL, mimo że
`source_state` nie ma jeszcze ani pisarza, ani czytelnika. Uzasadnienie: drugie
okno DDL to druga bramka, a promień rażenia nieużywanej kolumny jest zerowy —
dokładnie jak przy PATCH 2.

#### Kryteria PASS pierwszego runu

```
KOLEJNOŚĆ NIEPRZEKRACZALNA: DDL -> weryfikacja schematu -> run -> weryfikacja

sys_sync_runs  jeden nowy wiersz, source='shoper', entity='product_stocks',
               status='complete', pages_total=51, items_seen = distinct_seen
stemple        COUNT(last_seen_run_id = <run_id>) = distinct_seen
BEZ stempla    dokładnie 5 i dokładnie te: 5329, 5669, 5721, 7101, 7104
               KRYTERIUM TOŻSAMOŚCI, nie liczby — inna lista oznacza realną
               zmianę w źródle, nie błąd skryptu, i wymaga analizy przed Etapem B
source_state   1271 x 'present' — fetcher tej kolumny nie dotyka
sys_logs       dokładnie +1 wiersz, level='info',
               context='shoper_fetch_product_stocks'
meta           odczytać SUROWE count_reported oraz distinct_seen, nie samą flagę
               count_mismatch — trzeba odróżnić "wykryto usunięcie pozycji"
               od "pole count liczy inny zbiór niż nasz sweep"
meta           baseline_source='raw_count_fallback', baseline_raw_count=1271,
               coverage_ratio ok. 0.996, skipped_items=0
regresja       products 853 / MAX(updated_at) 2026-08-13 00:09:07 bez zmian,
               src_shoper_products bez zmian
kod wyjścia    0
```

#### Zestaw kontrolny — wynik: 6 rekordów, nie 5

Kryterium zapisane przed runem brzmiało „dokładnie 5 i dokładnie te".
Po runie `6` bez stempla jest **sześć**:

```
5329, 5669, 5721   trzy martwe warianty produktu 5116
7101               stock produktu 6672  (missing po PATCH 2)
7104               stock produktu 6675  (missing po PATCH 2)
6973               stock produktu 6544  <- NOWY, nieprzewidziany
```

Decyzja operatora `2026-08-17`: **PASS — realna zmiana w źródle, nie błąd kodu.**

Podstawa: różnica domyka się co do jednego rekordu i jest wykazana z `created_at`
i `fetched_at`, nie założona.

```
feed 11.08        1266
  + 2 nowe     -> 1268   7503 (produkt 6949), 7504 (produkt 6950)
                          created_at 2026-08-17 22:39:33
  - 1 znikniety -> 1267   6973 (produkt 6544), fetched_at 2026-08-11 20:02:27
                        = items_seen

RAW 1271 + 2 nowe = 1273 = rows_all
1273 - 1267 = 6 bez stempla = 5 znanych martwych + 6973
```

To jest pierwszy przypadek, w którym sweep wykrył zniknięcie stocku ze źródła —
czyli dokładnie to, po co powstał.

#### Semantyka `count` — POTWIERDZONA

`zweryfikowano: 2026-08-17`

```
count_reported = 1267 = distinct_seen     count_mismatch = 0
```

Pole `count` z API liczy ten sam zbiór co nasz sweep. To zamyka pomiar wymagany
przed decyzją o awansie `count` na twardą bramkę — patrz pozycja
`Baseline pokrycia jest samoodnośny` niżej. Bramka `COUNT_MISMATCH` jest
od teraz technicznie uzasadniona dla obu encji.

#### Bramka pokrycia przy pierwszym runie — ryzyko trwałej blokady

Brak runu `complete` dla tej encji oznacza, że baseline pójdzie ścieżką
`raw_count_fallback`, czyli `COUNT(*) = 1271` — a w tej liczbie siedzi 5 martwych
wierszy. Próg to `floor(1271 * 0.9) = 1143`, żywych pozycji jest ok. `1266`,
więc zapas wynosi `123` rekordy (`zweryfikowano: 2026-08-17`).

Gdyby jednak `COVERAGE_DROP` wystąpił, blokada jest **trwała, nie jednorazowa**:
nieudany run nie tworzy wiersza `complete`, więc przy kolejnej próbie baseline
znowu wyniesie `1271`.

**Nie wolno wtedy po cichu obniżyć `stocks_min_coverage_ratio`** — obowiązuje ta
sama zasada co przy limicie D5. Właściwą reakcją jest zapisana decyzja o baseline
dla pierwszego runu, z uzasadnieniem i datą.

#### Etap B — reconciliation stocków

Status:

**RUNTIME TESTED / PASS — NOT DEPLOYED** (`zweryfikowano: 2026-08-18`)

Plik: `cron/shoper_reconcile_product_stocks.php`, `521` linii, commit `62fbaca`.
Łatka buildera: commit `fab89db`.

Wynik apply (`sys_logs` id `981`, `2026-08-18 01:35:42`):

```
R0 = 7   R1 = 6

present   1267
suspect      0
missing      6   -> 5329, 5669, 5721, 6973, 7101, 7104
undefined    0

przejsc stanu: 6   (limit D5 = 20)
```

Wynik pokrył się co do rekordu z symulacją read-only wykonaną przed implementacją
(zapisaną niżej — zostawiona świadomie, bo pokazuje, że prognoza była trafna).

- [x] reconciliation stocków (odpowiednik PATCH 2, klasyfikacja trójstanowa R0/R1)
- [x] rozstrzygnąć blocker `6544` / `6973` — rozstrzygnięty w builderze, patrz niżej
- [ ] ustalić bezpieczny mechanizm dry-runu na koncie read-only — **nadal otwarte**;
      skrypt ładuje `config.php`, więc Claude Code nie może go uruchomić.
      Wszystkie uruchomienia wykonał operator
- [ ] rozstrzygnąć próg `min_coverage_ratio` dla stocków — **nadal otwarte**
- [ ] rozstrzygnąć `products_min_coverage_ratio` — **nadal otwarte**

##### Rozstrzygnięcie blockera `6544` / `6973`

Builder czyta `source_state` stocków z allowlisty i traktuje `missing` jak brak
wiersza, z jedną różnicą: nowy powód skipu (`stale_stock_rows`) **nie przerywa**
trybu `build`. Powód zapisany w kodzie — stan `missing` jest lepki, więc `break`
zatrzymałby postęp trybu `build` na tym produkcie na stałe.

Reakcja wyłącznie na `missing`. `suspect` i wartość nieznana traktowane
zachowawczo jak `present`.

Dowód runtime (`sys_logs`, rebuild `2026-08-18 02:07`–`02:12`):

```
id 1025  produkt 6544  reason=stale_stock_rows:6973
id 1028  produkt 6672  reason=stale_stock_rows:7101
id 1029  produkt 6675  reason=stale_stock_rows:7104
```

Rebuild nie przerwał się i doszedł do `NO_WORK` (id `1037`).
Regresja `5116`: `purchase_price_net = 4.05`, `stock = 0` — bez zmian.

Zapis poniżej pochodzi sprzed implementacji i jest zachowany jako kontekst
historyczny.

##### Klasyfikacja przy obecnym stanie — symulacja read-only

`zweryfikowano: 2026-08-17`

Wynik zapytania odwzorowującego logikę D7, przy `R0 = 7`, `R1 = 6`.
**Symulacja SELECT-em. Żaden `source_state` nie został zmieniony.**

```
present     1267
suspect        0
missing        6   -> 5329, 5669, 5721, 6973, 7101, 7104
undefined      0

przejsc stanu do wykonania: 6   (limit D5 = 20)
```

`suspect = 0` nie jest przypadkiem — nic nie zniknęło ze źródła między runem 6
a 7, więc warstwa pośrednia jest pusta. Pierwszy prawdziwy `suspect` pojawi się
dopiero, gdy stock wypadnie z feedu dokładnie między dwoma kolejnymi runami.

Wszystkie sześć `missing` wynika z `NULL`, nie ze stempla `< R1` — kolumna
powstała dopiero przy runie 6. To dokładnie przypadek, dla którego `D6` wymagał
jawnej obsługi `NULL`: predykat `last_seen_run_id < R0` złapałby tu **zero**
rekordów i dał cichy no-op z raportem „wszystko w porządku". Ta sama pułapka
co przy produktach `6672` / `6675`.

- [ ] reconciliation stocków (odpowiednik PATCH 2, klasyfikacja trójstanowa R0/R1)
- [ ] ustalić bezpieczny mechanizm dry-runu na koncie read-only —
      dziś skrypt ładuje `config.php` i łączy się poświadczeniem stamtąd,
      więc Claude Code nie może go uruchomić bez złamania HARD RULE
- [ ] rozstrzygnąć próg `min_coverage_ratio` dla stocków — domyślne `0.9`
      jest fail-open; przy `1266` pozycjach run dostanie `complete`, widząc `1140`.
      Profil ryzyka jest tu odwrotny niż przy produktach: fałszywy brak stempla
      przez `SKIP_INCOMPLETE_STOCKS` wyłącza CAŁY produkt z buildu, nie jedną cenę.
- [ ] rozstrzygnąć `products_min_coverage_ratio` — ta sama fail-open bramka
      z PATCH 1 dla encji `products`

#### BLOCKER ARCHITEKTONICZNY — produkt 6544 / stock 6973

Status: **DO ROZSTRZYGNIĘCIA PRZED IMPLEMENTACJĄ ETAPU B**

`zweryfikowano: 2026-08-17`, potwierdzone po obu runach (`6` i `7`)

**Samo oznaczenie `source_state` NIE WYSTARCZY.**

Stock `6973` jest jednocześnie: w allowliście produktu `6544` (jako jedyny —
`options` puste), obecny w RAW jako wiersz, nieobecny w źródle (nie wrócił
ani w runie 6, ani w 7) i klasyfikowany przez D7 jako `missing`.

`cron/shoper_build_products.php` sprawdza **obecność wiersza**, nie stempel
i nie stan. Po oznaczeniu `6973` jako `missing` builder **nadal użyje jego danych
z `2026-08-11`** do policzenia ceny produktu `6544`.

Czyli reconciliation zapisze prawdę o źródle, a pricing i tak policzy się
ze stanu nieaktualnego. Oznaczenie bez zmiany po stronie odbiorcy tej informacji
niczego nie chroni.

Populacja: `1` przypadek po dwóch runach. Nie zero — nie jest to przypadek teoretyczny.

**Sposobu naprawy nie rozstrzygamy tutaj.** Decyzja należy do planu Etapu B.
Do rozważenia co najmniej: czytanie stanu rekordu przez builder, wygaszanie
produktu inną drogą, albo świadome uznanie przypadku za dopuszczalny
z zapisanym uzasadnieniem.

- [ ] rozstrzygnąć ten blocker PRZED napisaniem kodu Etapu B

Nie wolno potraktować tej pozycji jako szczegółu implementacyjnego.

---

Kontekst pierwotny (`run 6`):

Przed runem był hipotezą do zmierzenia. Run go potwierdził.

```
6544  source_state 'present', last_seen_run_id 5   -> produkt ZYJE
      allowlista = [6973], options = []            -> jeden jedyny stock
      6973 bez stempla runu 6                      -> zrodlo przestalo go zwracac
```

Trzeci stan, którego nie obejmuje ani „brak wiersza", ani „wiersz spoza allowlisty":
**wiersz obecny w RAW i w allowliście, ale z danymi nieświeżymi.**

Dziś nieszkodliwe — builder sprawdza obecność wiersza, nie stempel, więc
`SKIP_INCOMPLETE_STOCKS` się nie odpala.

Pomiar populacji powtórzony po runie `7`: nadal `1` przypadek, ten sam rekord.
Nie rośnie, ale też nie znika — stock pozostaje nieobecny w źródle w obu
kompletnych runach, więc nie był to jednorazowy błąd pobrania.

#### Dwie sieroty stocków

`zweryfikowano: 2026-08-17`

```
7503 -> produkt 6949     7504 -> produkt 6950
```

Stocki produktów, których `src_shoper_products` nie zna — ostatni sweep produktów
pochodzi z `2026-08-14`, stocki są z `2026-08-17`. Przed runem orphanów było `0`.

Naturalna konsekwencja rozjechanych dat obu warstw, nie błąd. Powinno zniknąć
przy najbliższym pełnym fetchu produktów.

- [ ] potwierdzić, że po następnym sweepie produktów orphany znikają

Ustalenie, które **zmniejsza** zakres Etapu B (`zweryfikowano: 2026-08-17`):
`cron/shoper_build_products.php` pobiera stocki wyłącznie po allowliście z
`src_shoper_products.data_json`, czyli listą pozytywną — to gate silniejszy niż
flaga stanu. Reconciliation stocków **nie wymaga zmian w builderze**.
Dołożenie tam odczytu `source_state` byłoby drugim gate'em obok działającego.

Przypadek rezydualny do zmierzenia po pierwszym reconciliation, nie do zgadywania:
ile oznaczonych `stock_id` należy jednocześnie do jakiejś allowlisty. Zero
zamyka temat buildera na stałe; wynik niezerowy dopiero uzasadnia jakąkolwiek
zmianę w `cron/shoper_build_products.php`.

Sweep ma używać tego samego `sys_sync_runs` i tego samego kontraktu `(cycle_id, source, entity)` co dla produktów — bez nowego mechanizmu.

Reguła nazewnicza encji (`zweryfikowano: 2026-08-17`):

`entity` = sufiks nazwy tabeli RAW po `src_shoper_`.

Daje `products`, `product_stocks`, `product_images`, `option_values`, `shippings`,
`shipping_ranges`, `shipping_gauges` — bez decyzji ad hoc przy każdej encji.

#### Uzasadnienie — higiena RAW, nie naprawa błędu cenowego

To **nie jest** naprawa aktywnego błędu cenowego.

Stan produktu `5116` (`zweryfikowano: 2026-08-17`):

```
5116  purchase_price_net = 4.05   stock = 0   updated_at 2026-08-13 00:08:57
```

Wartość `3.20` jest **historyczna** — sprzed commita `09f1198`. Nie opisuje stanu bieżącego.

Ryzyko pricingu ze starych wariantów jest od commita `09f1198` mitygowane allowlistą `$.stock.stock_id` + `$.options[]` w `cron/shoper_build_products.php` (fail-closed, `SKIP_INCOMPLETE_STOCKS`).

W `src_shoper_product_stocks` dla `5116` nadal są wszystkie stock_id: `5204, 5329, 5669, 5721, 7423, 7424, 7425`.

Allowlista dla `5116` obejmuje `5204` + `[7423, 7424, 7425]`, więc stare `5329` / `5669` / `5721` nie wpływają już na cenę.

Prawdziwe uzasadnienie sweepu:

stare rekordy nadal są w RAW, a allowlista jest obejściem na poziomie builda, nie naprawą źródła.

#### Ostrzeżenia

NIE WOLNO usunąć allowlisty, uznając, że sweep ją zastępuje. Inaczej błąd ceny wróci.

`5116` jest testem regresji — kontrolą, że mitygacja nie została zepsuta, a nie otwartym błędem.

Odwrotny profil ryzyka: false positive przy reconciliation stocków nie psuje ceny, tylko przez fail-closed `SKIP_INCOMPLETE_STOCKS` wyłącza CAŁY produkt z buildu. To inny profil ryzyka niż przy produktach.

---

### 6. Sweep IMAGES

Status:

**RUNTIME TESTED / PASS — NOT DEPLOYED** (`zweryfikowano: 2026-08-18`)

Zapis z `2026-08-16` o `0` wystąpieniach `sys_sync_runs` w fetcherze zdjęć
jest **nieaktualny**.

Pliki (commit `76876d2`):

```
cron/shoper_fetch_product_images.php       przepisany (+869/-112)
cron/shoper_reconcile_product_images.php   nowy, 505 linii
config.example.php                         klucze images_*
```

- [x] migracja DDL `src_shoper_product_images` — wykonana przez operatora,
      obie kolumny zweryfikowane read-only
- [x] utwardzić pełny cykl fetchu zdjęć
- [x] stempel runu na rekordach
- [x] dwa kompletne runy — `8` i `9`, oba `complete`
- [x] reconciliation zdjęć — apply `2026-08-18 02:40:43`, `sys_logs` id `1040`
- [ ] wdrożenie na hosting — osobna pozycja, obowiązuje `Zasada przy przyszłym deployu`

Runy:

```
id 8   143 strony   1428/1428   327 s   baseline raw_count_fallback 1436
                                        coverage 0.9944   count_mismatch false
id 9   143 strony   1428/1428   323 s   baseline last_complete_run (run 8) 1428
                                        coverage 1.0      count_mismatch false
```

Obie ścieżki baseline przetestowane. `sys_logs`: dokładnie `+2` wpisy (`1038`, `1039`).

Ostrzeżenie zapisane przed sweepem — bramka pokrycia liczona z `COUNT(*)`
zawierającego rekordy martwe — **nie zmaterializowało się**: `1428` wobec progu
`1292`, zapas `136` rekordów.

Reconciliation:

```
present 1428   suspect 0   missing 10   undefined 0
```

Zestaw kontrolny wyszedł na `10`, a nagłówek skryptu zapowiadał `9`. Nadwyżka to
`gfx 8202` produktu `6544`. Rozliczenie arytmetyczne (`2026-08-18`, read-only):

```
RAW przed sweepem  1436  + 2 nowe (8797->6949, 8798->6950)  = 1438 = rows_all
1438 - 1428 distinct_seen = 10 bez stempla = 9 z prognozy + 8202
```

Różnica domyka się co do jednego rekordu. `8202` to jedyne zdjęcie produktu `6544`,
którego jedyny stock `6973` również przestał być zwracany — `fetched_at` obu
z `2026-08-11`. Produkt zniknął ze źródła w obu warstwach spójnie.
Decyzja: **PASS, realna zmiana w źródle.** Nagłówek skryptu poprawiony
`2026-08-18` (`9` -> `10`, z rozliczeniem i zastrzeżeniem proceduralnym).

- [ ] przy następnym `--apply` przywrócić kolejność pierwotną:
      dry-run -> rozliczenie różnicy wobec listy w nagłówku -> apply.
      Tym razem rozliczenie powstało PO apply, wbrew własnej regule skryptu

Stare zdjęcia po podmianie dotyczą produktów `5141`, `5326`, `6837`, `6844`, `6845` —
**zmierzone, nie przeniesione z checkpointu**. Zdjęcia po produktach nieobecnych
w źródle: `6321`, `6544`, `6672`, `6675`.

Konsument tej informacji nie istnieje — patrz `TERAZ`, filtr zdjęć w builderze.

---

### 7. PATCH 3 — availability w `products`

Status:

**ODROCZONY** decyzją `D2`

`products.availability_status` nie jest ruszane w PATCH 2.

Stan danych (`zweryfikowano: 2026-08-16`):

```
products   853 rekordy, availability_status: 853 x 'present'
           ostatnia zmiana 2026-08-13 00:09:07
```

Zakres PATCH 3 — wyłącznie warstwa `products`:

- [ ] propagacja `source_state` z RAW do `products.availability_status`
- [ ] obsługa `6672` i `6675` po stronie `products`
- [ ] obsługa sieroty `6321` — wiersz w `products` bez odpowiednika w `src_shoper_products`
- [ ] zerowanie stocku dla produktów zniknięcych ze źródła

Poza zakresem PATCH 3:

blokada publikacji oraz pause / end aktywnej oferty — to warstwa kanału i lifecycle `alg_offers`.

Patrz pozycja `Lifecycle ofert` w sekcji `NASTĘPNE`.

Podstawa rozdziału: `docs/08_PRODUCT_REQUIREMENTS.md` §7 i §11 — status produktu bazowego to co innego niż status oferty kanałowej.

Wrzucenie blokady publikacji do `products` uniemożliwiłoby drugiemu kontu Allegro własną politykę.

#### Pisarz i czytelnik `availability_status`

`products.availability_status` nie ma dziś ani pisarza, ani czytelnika — `0` wystąpień w kodzie (`zweryfikowano: 2026-08-16`).

Po PATCH 3:

- pisarz: `cron/shoper_build_products.php`
- czytelnik: na razie nikt — świadomie; docelowo bramka publikacji w warstwie kanału

#### Zerowanie stocku jako reguła, nie mutacja

`cron/shoper_build_products.php` ma `stock = VALUES(stock)` w upsercie, więc jednorazowy `UPDATE products SET stock = 0` zostanie nadpisany przy najbliższym buildzie (`zweryfikowano: 2026-08-16`).

Reguła derywacji w builderze: `stock = 0`, gdy `source_state` jest różny od `'present'`.

Jeden pisarz do `products`.

#### Otwarta decyzja: czy `suspect` też zeruje stock

Reguła `stock = 0, gdy source_state <> 'present'` powstała, gdy stany były dwa.
Po PATCH 2 stany są trzy, a `suspect` jest realnie zapisywany do bazy.

`suspect` oznacza „produkt nie był widziany w OSTATNIM kompletnym runie,
ale był w poprzednim". Przy `products_min_coverage_ratio = 0.9` run może
dostać status `complete`, nie widząc części produktów — więc `suspect`
nie jest równoznaczny ze zniknięciem ze źródła.

Propozycja domyślna, do rozstrzygnięcia przed implementacją PATCH 3:
zerować stock wyłącznie dla `missing`, NIE dla `suspect`.

Bez tej decyzji implementer PATCH 3 zaimplementuje regułę dosłownie
i wygasi produkty po jednym pominięciu w runie.

- [ ] rozstrzygnąć, czy `suspect` zeruje stock

`zweryfikowano: 2026-08-17`

#### Uwaga do `6321`

Klasyfikacja napędzana przez `src_shoper_products` go nie obejmie,
bo w RAW nie ma takiego wiersza.

To przypadek odwrotny do `6672` / `6675`.

#### Pytanie otwarte

Co dzieje się z `product_attributes` produktu, który zniknął ze źródła — czy rekordy zostają aktywne.

Nie rozstrzygamy tego teraz. Pozycja do decyzji przed implementacją PATCH 3.

---

### 8. Manualny smoke test Solarli

Status:

**WSTRZYMANY**

Powód:

warstwa RAW nie jest jeszcze spójna — reconciliation produktów jest wykonana w bazie,
ale kod nie jest wdrożony, stocki nie mają sweepu, zdjęcia nie mają sweepu.

Wznowić **po PATCH 3**, gdy RAW i `products` są spójne.

PATCH 2 usuwa jedną z trzech przyczyn i tylko na poziomie RAW, nie na poziomie `products`.
Pozostałe dwie zostają, dlatego smoke test wznawiamy po PATCH 3.

Warunek wejścia:

pełny fetch stocków i zdjęć **przed** rebuildem `products`.

Powód: RAW produktów pochodzi z `2026-08-14 01:31`, a stocki i zdjęcia z `2026-08-11` (`zweryfikowano: 2026-08-16`).
Builder jest fail-closed, więc rebuild na rozjechanym RAW może dać masowe `SKIP_INCOMPLETE_STOCKS`,
co zostanie błędnie odczytane jako nowa regresja.

- [ ] pełny fetch stocków i zdjęć przed rebuildem
- [ ] ponownie sprawdzić Shoper RAW
- [ ] uruchomić `shoper_build_products.php`
- [ ] sprawdzić `products`
- [ ] uruchomić enrich `product_attributes`
- [ ] sprawdzić dane Allegro
- [ ] sprawdzić lokalny model ofert
- [ ] zrobić końcowy sanity check bazy

---

## BEZPIECZEŃSTWO — POZOSTAJE OTWARTE

Ta lista jest listą źródłową. `docs/00_CURRENT_STATE.md` ma zawierać jej skrót w tym samym zakresie.

- [ ] zawężenie grantów DB do modelu tabelarycznego
- [ ] decyzja o koncie Allegro — obecnie świadomie odłożona
- [ ] naprawa sinków sekretów w kodzie przy odbudowie
- [ ] wyniesienie katalogu aplikacji poza docroot
- [ ] bramka CLI (`php_sapi_name`) we wszystkich skryptach `cron` / `scripts` / `tests`.
      Stan `2026-08-18`: `5` plików ma bramkę. **Nie ma jej
      `cron/shoper_build_products.php`**, który zapisuje do `products`
- [ ] `cron/shoper_build_products.php:608-609` wypisuje na stdout `getMessage()`
      **oraz `getTraceAsString()`**. Przy awarii połączenia ramka `#0` trace'u to
      `PDO->__construct(...)`, a PHP wypisuje argumenty skalarne ucięte do 15 znaków —
      czyli użytkownika bazy i **prefiks hasła**. Zależy od `zend.exception_ignore_args`,
      którego wartości na hostingu **nikt nie zmierzył** (lokalnie `Off`, czyli
      argumenty SĄ wypisywane). To pozycja mocniejsza niż analogiczna dla
      `cron/shoper_fetch_products.php`, gdzie chodzi o samą treść wyjątku.
      Wzorzec poprawki gotowy w `cron/shoper_fetch_product_images.php:878-888`.
      `zweryfikowano: 2026-08-18`
- [ ] zmierzyć `zend.exception_ignore_args` na hostingu — tym samym wywołaniem,
      którym pójdzie cron. Bez tego waga pozycji wyżej pozostaje **nieznana**,
      a nie niska. Łączy się z pozycją o `PHP_SAPI` niżej
- [ ] znaleźć i usunąć istniejące artefakty zawierające tokeny — lokalnie i na hostingu.
      Potwierdzony lokalnie: `logs/allegro_auth.log` (istnieje, zweryfikowano 2026-08-17).
      Sinki zapisu: `lib/allegro_auth_finish.php`, `scripts/auth/allegro_auth_finish.php`,
      `scripts/auth/allegro_auth_start.php`.
      Rotacja tokenów bez usunięcia tych plików zostawia artefakt,
      który przy następnym uruchomieniu auth znów się napełni.
- [ ] ocena zakresu danych osobowych: `alg_orders.buyer_email` i `alg_orders.raw_json` (1 rekord)
- [ ] decyzja o zgłoszeniu naruszenia — zapisać decyzję, uzasadnienie i datę
- [ ] rotacja pozostałych poświadczeń: hasło konta bazodanowego używanego przez Claude Code, `client_secret` Allegro, ewentualne klucze API hostingu
- [ ] zidentyfikować write-capable konto bazy i je zrotować lub zablokować.
      „Zablokowany" to nie to samo co „zrotowany"; jeżeli konto kiedyś wróci,
      wraca ze starym poświadczeniem.

      Stan potwierdzony `2026-08-17`: lokalny PATCH 2 **skutecznie wykonał
      WRITE do realnej zdalnej bazy**, używając konfiguracji z lokalnego
      `config.php`. Zdalny MySQL przyjął przy tym połączenie ze stacji operatora.

      Dokładna tożsamość użytkownika DB użytego przez `config.php`
      **NIE została zweryfikowana** — pliku nie wolno czytać i nie wolno
      zgadywać, jakie konto tam jest.

      Dlatego wcześniejsze stwierdzenie, że skutecznie używany użytkownik bazy
      jest zablokowany, **nie może być traktowane jako potwierdzony fakt**.

      Otwarte pozostają dwie rzeczy naraz: identyfikacja używanego konta
      oraz rotacja albo zablokowanie write-capable poświadczeń.
- [ ] przeskanować historię Git pod kątem sekretów (docs i cały repo) — usunięcie z pliku nie usuwa z historii, branch jest wypchnięty
- [ ] przenieść do `cron/shoper_fetch_products.php` poprawkę wykonaną
      `2026-08-17` w fetcherze stocków: treść wyjątku nie może iść na stdout.
      Dwa miejsca: `finalize_sync_run` oraz główny `catch`.
      `PDOException` z nieudanego połączenia niesie `Access denied for user '...'@'...'`,
      a stdout crona bywa mailowany poza serwer plaintextem.
      **Ten plik jest wdrożony na hosting**, więc podatność jest aktywna.
- [ ] opakować awaryjne logowanie w blokach `catch` w `try { } catch (Throwable) { }`.
      Wyjątek rzucony wewnątrz `catch` nie jest łapany przez ten sam `try`:
      gdy padło połączenie DB, `$logger->error(...)` rzuci ponownie i skrypt
      zakończy się uncaught fatal z pełnym komunikatem i stack trace,
      z kodem wyjścia `255` zamiast `1`.
      Dotyczy: `cron/shoper_fetch_products.php`, `cron/shoper_fetch_product_stocks.php`,
      `cron/shoper_fetch_product_images.php`, `cron/shoper_fetch_option_values.php`,
      `cron/shoper_build_products.php`, `cron/products_enrich_attributes.php`.
- [ ] redakcja wzorca `Bearer \S+` w `$rawPreview` przed wypisaniem i przed zapisem
      do `sys_sync_runs.meta` — gdyby dostawca kiedykolwiek odbił nagłówek
      `Authorization` w treści błędu, 300 bajtów podglądu wyniesie go na stdout i do bazy.
      Łączyć z pozycją o `mask()` niżej — ta sama robota.
- [ ] `mask()` ujawnia 6 pierwszych znaków tokenu ORAZ jego dokładną długość,
      przy każdym runie, do `sys_logs` — czyli do bazy uznanej za skompromitowaną.
      Docelowa wersja ma nie ujawniać **ani prefiksu, ani długości**
      (wystarczy `set` / `missing` albo skrót kryptograficzny).
      Funkcja jest zadeklarowana w `7` plikach (`zweryfikowano: 2026-08-17`):
      `cron/shoper_fetch_option_values.php`, `cron/shoper_fetch_producers.php`,
      `cron/shoper_fetch_products.php`, `cron/shoper_fetch_product_images.php`,
      `cron/shoper_fetch_product_stocks.php`, `lib/shoper_ping.php`,
      `scripts/healthcheck/shoper_ping.php`.
      Poprawka w jednym pliku nie zamyka wycieku i tworzy dwie konwencje maskowania
      tego samego tokenu — dlatego świadomie NIE wykonano jej przy sweepie stocków.
      Stan `2026-08-18`: deklaracja nadal w `7` plikach, ale
      `cron/shoper_fetch_product_images.php` **przestał ją wywoływać** — do `sys_logs`
      idą boole `token_set` / `client_id_set` zamiast prefiksu i długości.
      To ściśle lepsze i nie rozbija jednorazowej poprawki w pozostałych `6` miejscach.
      Pozycja pozostaje otwarta; przy jej domykaniu użyć wariantu z fetchera zdjęć.
- [ ] katalog `logs/` jest zasobem wrażliwym, nie tylko nieuporządkowanym:
      fetchery zapisują tam pełne komunikaty `PDOException`, w tym
      `Access denied for user '...'@'...'`. Dopóki katalog może być osiągalny
      po HTTP, jest to ekspozycja poświadczeń. W repo nie ma ani jednego
      pliku `.htaccess` (`zweryfikowano: 2026-08-17`).
      Pozycja powiązana z „wyniesienie katalogu aplikacji poza docroot".
- [ ] sprawdzić `PHP_SAPI` dokładnie tym wywołaniem, którym pójdzie cron na hostingu
      (`php -r 'echo PHP_SAPI;'` przez ten sam wrapper). Bramka CLI odrzuca wszystko
      poza `cli`, więc wrapper CGI zatrzymałby skrypt kodem `7` **bez żadnego śladu** —
      bramka stoi przed plikiem logu i przed Loggerem. Warunek przed deployem.

Stan bramki CLI (`zweryfikowano: 2026-08-17`): występuje w `2` plikach —
`cron/shoper_reconcile_products.php`, `cron/shoper_fetch_product_stocks.php`,
`cron/shoper_reconcile_product_stocks.php`, `cron/shoper_fetch_product_images.php`,
`cron/shoper_reconcile_product_images.php` (`zweryfikowano: 2026-08-18` — było `2`,
jest `5`).
Zapis „0 wystąpień w kodzie projektu" w sekcji `ETAP ZABEZPIECZENIA HOSTINGU`
pochodzi z `2026-08-16` i był wtedy prawdziwy; sekcji incydentu celowo nie zmieniamy.
Pozycja pozostaje otwarta — pięć plików jej nie zamyka, a najważniejszego
(`cron/shoper_build_products.php`, pisarz do `products`) wśród nich nie ma.

### Zasada przy przyszłym deployu

To nie jest zadanie do odhaczenia, tylko zasada obowiązująca przy każdym wdrożeniu.

Fakt o procesie: w repo **nie ma skryptu deployu**. Wdrożenie jest ręcznym,
rekurencyjnym uploadem katalogu projektu.

Konsekwencja: `.gitignore` kontroluje wyłącznie Git i **nie ma żadnego wpływu
na zakres uploadu**. Ręczny upload obejmie także pliki niewersjonowane przez Git,
czyli dokładnie te, których w `git status` nie widać.

Przed każdym przyszłym deployem trzeba świadomie kontrolować zakres wysyłanych
plików i jawnie wykluczyć co najmniej:

- artefakty lokalne, które nie należą do aplikacji
- logi (`logs/`)
- dumpy i zrzuty bazy (`database/`)
- konfigurację zawierającą sekrety (`config.php`, `config.env`, `.env`)
- pliki narzędziowe środowiska pracy (`.claude/`)
- **dokumentację projektu i instrukcje narzędziowe (`docs/`, `CLAUDE.md`)**

Ostatnia pozycja bywa pomijana, a jest jedną z najwrażliwszych. Te pliki zawierają
opis otwartych podatności systemu, ścieżki do artefaktów z tokenami, imienną listę
plików wypisujących surowe odpowiedzi tokenowe oraz nazwy hosta, bazy i użytkowników.
Nie ma tam wartości sekretów, ale jest gotowa mapa celów. Dopóki pozycja
„wyniesienie katalogu aplikacji poza docroot" pozostaje otwarta, wgranie ich
na hosting oznaczałoby opublikowanie tej mapy pod adresem WWW.

Ta zasada jest niezależna od jakiegokolwiek pojedynczego katalogu i obowiązuje
także po zamknięciu pozycji „wyniesienie katalogu aplikacji poza docroot".

---

### Sinki sekretów — konkretne lokalizacje

Pozycja bez wskazania miejsc jest niewykonalna. Do sprawdzenia przy odbudowie:

- `lib/allegro_auth_finish.php` — echo surowej odpowiedzi tokenowej
- `scripts/auth/allegro_auth_finish.php` — duplikat tej samej logiki w drugiej lokalizacji
- `scripts/auth/allegro_auth_start.php` — zapis danych device-flow do `sys_logs`
- `scripts/healthcheck/test_woo.php`

Duplikat auth-finish w dwóch lokalizacjach trzeba rozstrzygnąć — inaczej naprawa jednej kopii nic nie daje.

Istniejący artefakt (`zweryfikowano: 2026-08-17`):

```
logs/allegro_auth.log   ISTNIEJE   44 506 B   mtime 2026-04-08 21:27:19
```

Plik jest ignorowany przez Git (`.gitignore:7` -> `logs/`), więc nie ma wycieku do repo.
W oknie ekspozycji leżał jednak w katalogu osiągalnym po HTTP.

### Dane osobowe

Tabela `alg_orders` zawiera kolumny `buyer_email` oraz `raw_json` z pełnym payloadem zamówienia.

Liczba rekordów: `1` (`zweryfikowano: 2026-08-16`).

Baza była uznana za skompromitowaną.

To jest decyzja z terminem, a nie czysto techniczna. Jeden rekord też wymaga świadomego rozstrzygnięcia i zapisania go wraz z uzasadnieniem i datą.

Termin: incydent udokumentowany `2026-08-16`. Jeżeli zapadnie ocena,
że doszło do naruszenia ochrony danych, termin zgłoszenia liczy się
od stwierdzenia naruszenia i jest krótki. Zegar prawdopodobnie już biegnie.

- [ ] wyznaczyć datę rozstrzygnięcia i osobę odpowiedzialną

Założenie do oceny: wobec braku możliwości wykluczenia odczytu przez `SELECT`
ocenę prowadzimy przy założeniu, że dane z `alg_orders` wyciekły.

Kwestia prawna nie jest tu rozstrzygana — to otwarta decyzja z założeniem roboczym.

### Konto Allegro

Dotyczy środowiska sandbox.

Operator świadomie nie wstrzymuje z tego powodu dalszej pracy.

Wiersz konta w `alg_accounts` pozostaje aktywny.

Data decyzji: `2026-08-16`.

To jest świadomie przyjęte ryzyko operatora.

---

## NASTĘPNE

### 9. Allegro foundation

Po zakończeniu problemu RAW i smoke testu:

- [ ] odświeżyć snapshoty parametrów 5 kategorii
- [ ] sprawdzić wymagane parametry
- [ ] przygotować matrix parametrów
- [ ] wskazać źródło każdej wartości
- [ ] znaleźć braki blokujące publikację
- [ ] `kind` per kategoria — Etap 1 wg `docs/09_V3_DATA_ARCHITECTURE.md`, przed generatorem
- [ ] `alg_attribute_value_map` — Etap 4 wg `docs/09_V3_DATA_ARCHITECTURE.md`, przed generatorem

Oba ostatnie punkty stały wcześniej pod „Generator v3".

`docs/09_V3_DATA_ARCHITECTURE.md` jest tu niejednoznaczny — Etap 4 mówi o przygotowaniu mapowań,
a Etap 5 wymienia `alg_attribute_value_map` wśród komponentów generatora.
Wybieramy Etap 4: mapowania powstają przed generatorem.

Kategorie i liczba produktów w `products` (`zweryfikowano: 2026-08-16`):

```
322024 = 509
46107  = 181
121600 = 42
121619 = 10
261258 = 7
bez kategorii = 104
```

Snapshoty parametrów w `alg_category_parameters` pochodzą z `15-16 kwietnia 2026`
(`zweryfikowano: 2026-08-16`).

Trzeba je odświeżyć **przed** budową matrixu parametrów.

Nie rozwijamy generatora v2.

V2 zostaje jako referencja.

---

### 10. Compliance / GPSR

- [ ] model producentów
- [ ] fallback własnej marki
- [ ] dane bezpieczeństwa
- [ ] GPSR
- [ ] sprawdzenie blokad publikacji

---

### 11. Shipping

Uwaga: tabele wysyłkowe RAW nie mają sweepu ani oceny — patrz `BŁĘDY / DO SPRAWDZENIA`.

- [ ] sprawdzić dane wysyłkowe z Shopera
- [ ] przygotować mapowanie do Allegro
- [ ] przygotować profile dostawy
- [ ] przypisać produkty do odpowiednich dostaw

---

### 12. Lifecycle ofert

Status:

**DO ZROBIENIA** — warstwa kanału, poza PATCH 3.

Przeniesione z PATCH 3, bo dotyczy oferty kanałowej, a nie produktu bazowego.

- [ ] blokada publikacji
- [ ] pause / end aktywnej oferty
- [ ] resume po powrocie produktu

Wymaga `alg_offers` i modelu kanału.

Podstawa: `docs/08_PRODUCT_REQUIREMENTS.md` §7 i §11 — status produktu bazowego to co innego niż status oferty kanałowej.

Bramka publikacji ma czytać `products.availability_status`, ale decyzja o publikacji należy do kanału i konta.

---

### 13. Generator v3

Generator v3 jest **nierozpoczęty**.

Warstwa danych v3 jest częściowo gotowa:

- `product_attributes` Foundation `1A` — mechanizm wykonany, `ean` bez danych (`0` rekordów)
- `product_attributes` Foundation `1B` — mechanizm wykonany poza `kind`, pokrycie częściowe

Pokrycie `attr_key` w `product_attributes` (`zweryfikowano: 2026-08-16`):

```
condition           853
kind                491
brand               215
cores               190
ip_rating           157
length_m            133
cross_section_mm2    45
rated_current        15
producer_code         9
working_voltage       2
ean                   0
```

`ean` — mechanizm zaimplementowany, ale źródło nie dostarcza danych.

Shoper nie zwraca EAN: `0` z `852` produktów i `0` z `1271` stocków (`zweryfikowano: 2026-08-16`).

Komponenty generatora, do zrobienia dopiero po uporządkowaniu fundamentów:

- [ ] `PricingResolver`
- [ ] `CategoryRuleResolver`
- [ ] `PayloadBuilder`
- [ ] `OfferValidator`
- [ ] `OfferRepository`
- [ ] `OfferSyncService`

Lista odpowiada Etapowi 5 w `docs/09_V3_DATA_ARCHITECTURE.md` bez `alg_attribute_value_map`,
które przeniesiono do pozycji `Allegro foundation`.

`kind` i `alg_attribute_value_map` przeniesione do pozycji `Allegro foundation`.

Lifecycle `alg_offers` przeniesiony do pozycji `Lifecycle ofert`.

Nie robimy teraz dużego refactoru v3.

---

## BŁĘDY / DO SPRAWDZENIA

### Znaleziska review filtra zdjęć

`zweryfikowano: 2026-08-19`

Pięciu reviewerów (code, test, db-data, architecture, security), dwie rundy,
branch `feat/shoper-images-filter`. Poniższe **nie zostały naprawione** — każda
pozycja jest osobną decyzją, a kontrakt taska obejmował wyłącznie
`cron/shoper_build_products.php` i dwa pliki docs.

#### 1. Nagłówek reconcilera zdjęć twierdzi nieprawdę — WARUNEK PRZED SCALENIEM

`cron/shoper_reconcile_product_images.php`, sekcja „Czego ten skrypt świadomie
NIE robi", mówi że builder „nadal czyta WSZYSTKIE wiersze zdjęć produktu bez filtra
stanu" i że `source_state` „nie jest bramką dla buildera". Od `2026-08-19` odwrotnie.

Plik zamrożony kontraktem (operator jawnie wyłączył zmiany w reconcilerach), więc
korekta należy do operatora. Rozjazd odnotowany dodatkowo w komentarzu w builderze,
żeby przeżył merge. Gotowa treść zastępcza: `docs/00_CURRENT_STATE.md`, „Następny krok".

- [ ] poprawić nagłówek reconcilera zdjęć PRZED scaleniem gałęzi

#### 2. `$.main_image` to druga, niefiltrowana ścieżka zdjęcia

`src_shoper_products.data_json` niesie `$.main_image.gfx_id`, który przechodzi do
`products.raw_json` **bez filtra**. Zmierzone `2026-08-19`: `main_image` ma `0`
czytelników w całym repo, a martwy wskazuje wyłącznie u `6544` / `6672` / `6675`,
czyli u produktów i tak odciętych. Drugi klucz z `gfx_id` (`$.stock.gfx_id`) jest
`NULL` we wszystkich `852` wierszach.

Cel „`raw_json` bez martwych zdjęć" jest więc spełniony **tylko dla `$.integrator.images`**.

- [ ] rozstrzygnąć przy PATCH 3, czy `main_image` ma podlegać filtrowi

#### 3. Sygnał logowy nie obejmuje najgorszych przypadków

`STALE_IMAGES_FILTERED` i `NO_IMAGES_AFTER_FILTER` powstają w bloku zdjęć, więc
produkty odcięte wcześniej (`stale_stock_rows`, brak wiersza w RAW) nie generują
żadnego wpisu. Brak wpisów NIE oznacza „katalog czysty". Udokumentowane w kodzie.

#### 4. `NO_IMAGES_AFTER_FILTER` — ścieżka strukturalnie nieosiągalna

Realna populacja `0`: jedyne produkty tracące wszystkie zdjęcia to ta sama czwórka
odcięta wcześniej. Gałąź wykona się po raz pierwszy dopiero na produkcji. Należy
do listy „ścieżki nigdy niewykonane na żywych danych".

#### 5. Niezmiennik „jeden `is_main`" jest obserwowany, nie egzekwowany

Po filtrze `818` produktów ma dokładnie jeden `is_main`, zero ma dwa. Ale filtr
wprowadza **nowy** mechanizm mogący dać produkt ze zdjęciami i **zerem** `is_main`.
Degradacja łagodna (v2 sortuje `is_main DESC, sort_order ASC`), ale nic tego nie pilnuje.

- [ ] zdecydować, czy monitorować `SUM(is_main) <> 1` po stronie `present`

#### 6. Test filtra żyje poza repo — TRZECIE odnotowanie tego samego problemu

Harness (`85/85 PASS`, w tym test mutacyjny i krzyżowa kontrola ekstrakcji
tokenizerem PHP) istnieje wyłącznie w scratchpadzie i zniknie z sesją. Dodanie
pliku do `tests/` było poza kontraktem tego taska.

To trzecie odnotowanie: wcześniej walidator strony sweepu stocków i funkcje czyste
sweepu zdjęć. Dopóki tego nie ma, każda przyszła zmiana pętli zdjęć jest niechroniona.

- [ ] rozstrzygnąć wreszcie, czy testy funkcji czystych wolno wersjonować w `tests/`

#### 7. Kolejność deployu — builder czyta `source_state` z DWÓCH tabel RAW

Ostrzeżenie z review integracji wymieniało tylko `src_shoper_product_stocks`.
Po tej zmianie dotyczy także `src_shoper_product_images`. Upload buildera przed
migracją DDL **którejkolwiek** wywraca **cały** build na `Unknown column`.

- [ ] przy deployu: DDL obu tabel RAW → weryfikacja schematu → dopiero builder

#### 8. Filtr zdjęć jest podporządkowany bramce stocków

Produkt odcięty na `SKIP_INCOMPLETE_STOCKS` ma zamrożone **wszystkie** pozostałe
wymiary, łącznie z martwym URL zdjęcia — czyli produkty w najgorszym stanie
źródłowym są jedynymi, których `raw_json` nie zostanie posprzątany.

**Nie wolno utrwalić skipu jako kontraktu.** Docelowym kształtem jest reguła
derywacji z PATCH 3 (`stock = 0` + `availability_status`), nie skip całego produktu.
Gdy to nastąpi, zależność znika sama.

#### 9. Propozycje do plików spoza kontraktu — decyzja operatora

- `docs/01_ARCHITECTURE.md` — nie wspomina `source_state` ani razu, a to pierwszy
  kontrakt danych przecinający dwie warstwy. Wystarczy jeden akapit z regułą:
  fail-closed tam, gdzie niekompletne wejście psuje wartość wystawianą na zewnątrz;
  fail-open tam, gdzie psuje wyłącznie cache detekcji zmian.
- `docs/07_OPERATOR_MANUAL.md` — kolejność `fetch → reconcile → build` nie jest
  nigdzie zadeklarowana. Builder przed reconcilerem przepuszcza martwe zdjęcia;
  reconciler przestający chodzić zamraża `source_state` na optymistycznym `present`.
- `HANDOFF_SHOPER_FOUNDATION.md` — zapis o kolejności DDL wymienia tylko tabelę
  stocków, po tej zmianie jest niepełny.

- [ ] zdecydować o tych trzech wpisach

#### 10. Drobne, odrzucone świadomie

- duplikacja licznika: `kept=N` w `STALE_IMAGES_FILTERED` powiela `IMAGES=N`
  z istniejącego `echo` — kosmetyka
- brak spójnego snapshotu między builderem a reconcilerem (osobne nazwy blokad,
  równoległy `--apply` może przestawić stan w trakcie przebiegu) — wzorzec
  identyczny jak przy stockach, nieutworzony przez tę zmianę
- `main_image`, `NO_VALID_IMAGES` i inne kotwice w komentarzach: przy tej zmianie
  celowo przestawione z numerów linii na identyfikatory symboliczne, bo numery
  w cudzym pliku gniją po cichu. Pozostałe komentarze w repo tego nie robią.

---

### Znaleziska review integracji STOCKS + IMAGES

`zweryfikowano: 2026-08-18`

Pięciu reviewerów (code, test, db-data, architecture, security) na gałęzi
`feat/shoper-foundation`. Żadne z poniższych nie zostało naprawione przy okazji —
kontrakt integracji zabraniał zmian kodu wykonywalnego poza merge.

#### 1. Rozjazd zabezpieczeń w `shoper_reconcile_product_images.php` — NIEROZWIĄZANE

Zgłoszone niezależnie przez trzech reviewerów. Potwierdzone odczytem obu plików.

```
cron/shoper_reconcile_product_images.php:453    $pdo->rollBack()   bez inTransaction()
cron/shoper_reconcile_product_images.php:499    $lock->release()   bez try/catch
cron/shoper_reconcile_product_stocks.php:411    ma oslone inTransaction()
cron/shoper_reconcile_product_stocks.php:485    ma pelny hardening CronLock (3 czesci)
```

Plik stocków zapisał wprost, że obie poprawki mają trafić do wersji wspólnej,
i ostrzegał, że przeniesienie części przywraca defekt. Plik images powstał później
i nie ma ani jednej z nich.

Skutek przy awarii: pierwotna przyczyna zastąpiona komunikatem „no active transaction",
oraz uncaught fatal z kodem `255` zamiast `1` i stack trace na stderr
(mechanizm: `lib/CronLock.php:32-44` — `$locked = false` dopiero po udanym
`execute()`, więc `__destruct()` woła `release()` ponownie).

Dane pozostają bezpieczne (InnoDB, rollback po stronie serwera). Traci diagnostyka.

- [ ] wyrównać trzy kopie reconcilera albo wykonać ekstrakcję —
      patrz pozycja `Ekstrakcja wspólnej warstwy sync-run`

#### 2. `SAFETY_LIMIT = 20` dla zdjęć bez ponownego wyprowadzenia

Limit `D5` przeniesiono z produktów i stocków wprost do zdjęć. Tam chronił przed
ubogim sweepem. Przy zdjęciach podmiana zdjęcia to **rutynowa operacja handlowa**,
nie anomalia: podmiana w ≥21 produktach między dwoma reconciliation da STOP kodem `5`,
a plik jednocześnie zakazuje podnoszenia limitu i nie definiuje innej ścieżki wyjścia.

- [ ] wyprowadzić próg `D5` osobno dla encji `product_images` albo zdefiniować
      procedurę odblokowania

#### 3. Produkt `6544` zamrożony bezterminowo, bez alarmu i bez samo-naprawy

Żyje w `src_shoper_products` (`source_state = 'present'`, `last_seen_run_id = 5`),
ale jego jedyny stock `6973` jest `missing`, więc builder pomija go w każdym przebiegu.

Allowlista pochodzi z `src_shoper_products.data_json`, więc dla wycofanego **wariantu**
zamrożenie rozwiąże się po następnym sweepie produktów. Dla wycofanego **stocku
głównego** takiej ścieżki nie ma. Jedynym sygnałem jest jeden `warn` na przebieg;
nic nie liczy, ile przebiegów produkt jest zamrożony.

Dziś promień rażenia zerowy: `products.stock = 0`, brak wpisu w `alg_offers`.

- [ ] ustalić, czy potrzebna jest eskalacja po N przebiegach skipu

#### 4. Pułapka kolejności deployu — builder przed migracją DDL

`cron/shoper_build_products.php:280` czyta `source_state` ze `src_shoper_product_stocks`.
Wdrożenie tego pliku na hosting **przed** migracją DDL tej tabeli wywróci **cały**
build (`Unknown column`), a nie pojedynczy produkt. Plik nie ma o tym ani słowa,
w odróżnieniu od fetchera zdjęć, który wymagane DDL opisuje w nagłówku.

Repo nie ma wersjonowania schematu, a deploy jest ręcznym uploadem.

- [ ] przy deployu potwierdzić kolejność: DDL na hostingu -> weryfikacja schematu
      -> dopiero potem `shoper_build_products.php`

#### 5. Zero testów wersjonowanych w gałęzi

Doszły trzy funkcje czyste — `shoper_images_validate_page`,
`shoper_images_redact_preview`, `shoper_images_redact_url` — dwie z nich
bezpieczeństwa, plus nowa gałąź decyzyjna w builderze, której cały sens
to bezpieczeństwo. W `tests/` nie ma ani jednego pliku ich dotyczącego.

Regresja w funkcjach redakcji będzie **cicha**. Znane ograniczenia, udokumentowane:
redakcja literalna działa dla wartości `>= 8` znaków i jest case-sensitive.

- [ ] rozstrzygnąć, czy utrwalić testy funkcji czystych w `tests/` jako pliki
      wersjonowane (ta sama pozycja co przy walidatorze stocków)

#### 6. Ścieżki nigdy niewykonane na żywych danych

`suspect` ma populację `0` w obu encjach, bo między `R1` a `R0` nic nie wypadło
z feedu. Nietknięte pozostają: branch `suspect`, `undefined`, przekroczenie `D5`,
`COVERAGE_DROP`, `HARD_CAP`, `WATCHDOG`, `DUPLICATE_IDS`, `SKIPPED_ITEMS`,
`BLOCKED_HTML` w nowym fetcherze zdjęć.

Dziś zweryfikowane wyłącznie przez review i `php -l`. Błąd w tych gałęziach ujawni się
przy pierwszym realnym incydencie źródła, czyli w najgorszym możliwym momencie.

#### 7. Drobne, jednolinijkowe

- `cron/shoper_reconcile_product_stocks.php:165` wypisuje nazwę bazy na stdout
  **zawsze**, także w dry-run. Bliźniaczy plik zdjęć robi to poprawnie
  (`:193-197`: na stdout tylko przy `--apply`, do pliku zawsze). Nazwa bazy
  to nie sekret, ale jest metadaną infrastruktury, a dry-run bywa wołany z crona.
- `cron/shoper_fetch_product_images.php:654` — `fail_curl_error` nie przechodzi
  przez `shoper_images_redact_url()`. Sink wyłącznie do bazy.

#### 8. Zagłodzenie trybu `build` odsunięte, nie usunięte

`$totalUpserts > 0` pozostaje jedynym warunkiem zapisu postępu. Gdyby cała partia
(`build_products_limit`, w szablonie `50`) składała się z samych skipów, `last_id`
nie ruszy i następny przebieg zobaczy to samo okno. Runtime `2026-08-18` tego nie
pokazał — build doszedł od `last_id = 0` do `NO_WORK`, trzy skipy nie zatrzymały
postępu. Gwarancją jest jednak „co najmniej jeden upsert na partię", a nie „postęp".

### Sierota `6321`

`product_id 6321` istnieje w `products`, ale nie ma wiersza w `src_shoper_products` (`zweryfikowano: 2026-08-16`).

`products` jest w praktyce append-only — w kodzie nie ma `DELETE FROM products` (`zweryfikowano: 2026-08-16`).

To wyjaśnia zarówno istnienie sieroty `6321`, jak i arytmetykę `853` vs `852`.

Nie jest to więc „wiersz nie wiadomo skąd", tylko konkretna własność katalogu.

- [ ] ustalić docelowe zachowanie dla wierszy bez odpowiednika w RAW

Nie jest blokerem PATCH 2 — należy do PATCH 3.

### Produkt `6917`

- [ ] sprawdzić, czy brak zdjęcia w Shoperze jest prawidłowy

### Produkty bez kategorii Allegro

`104` produkty nie mają `allegro_category_id` (`zweryfikowano: 2026-08-16`).

- [ ] sprawdzić, czy to braki kategoryzacji, czy produkty świadomie pominięte

### Tabele RAW bez sweepu i bez oceny

Pełna lista tabel `src_shoper_*` — dokładnie `7` tabel (`zweryfikowano: 2026-08-17`):

```
src_shoper_option_values
src_shoper_product_images
src_shoper_product_stocks
src_shoper_products
src_shoper_shipping_gauges
src_shoper_shipping_ranges
src_shoper_shippings
```

Bez sweepu i bez oceny problemu reconciliation pozostają trzy tabele wysyłkowe:

`src_shoper_shippings`, `src_shoper_shipping_ranges`, `src_shoper_shipping_gauges`.

Nie mają ani `last_seen_run_id`, ani `source_state`.

Pozycja `Shipping` stoi na tych tabelach.

- [ ] ocenić, czy dotyczy ich ten sam problem co produktów, stocków i zdjęć

Dane producentów nie mają tabeli RAW. `cron/shoper_fetch_producers.php` zapisuje je do pliku
`logs/shoper_producers_map.json`. Ten plik jest poza modelem RAW i poza `sys_sync_runs` —
do rozstrzygnięcia, czy to stan docelowy. Zweryfikowano: 2026-08-17.

### Rozjazd docs/01 i docs/09

`docs/01_ARCHITECTURE.md` i `docs/09_V3_DATA_ARCHITECTURE.md` nie zostały
zaktualizowane w tym tasku — kontrakt obejmował wyłącznie `00` i `06`.

Nadal zawierają:

- `purchase_price_net = 3.20` jako aktualny błąd, bez wzmianki o mitygacji allowlistą
- checkpoint `2026-08-11`
- „następny krok: przygotować środowisko Claude Code", wykonane `2026-08-12`
- brak wiedzy o PATCH 1 i `sys_sync_runs`

- [ ] zsynchronizować oba pliki — wymaga osobnego kontraktu

Ryzyko: oba są lekturą obowiązkową przy taskach architektonicznych.
Ktoś może uznać `5116` za otwarty błąd i „naprawić" go po raz drugi
albo usunąć allowlistę przy sweepie stocków.

### Pułapka: klucz konfiguracyjny współdzielony przez dwie encje

`zweryfikowano: 2026-08-17`

`cron/shoper_fetch_option_values.php:71` czyta **cudzy** klucz jako swój fallback:

```php
$maxPagesPerRun = (int) (($c['option_values_max_pages_per_run']
    ?? $c['stocks_max_pages_per_run']
    ?? $c['product_stocks_max_pages_per_run'] ?? 1));
```

Od sweepu stocków klucz `stocks_max_pages_per_run` jest przez fetcher stocków
**ignorowany** i odnotowywany w `meta` jako `stocks_max_pages_per_run_ignored`.
To czytelne zaproszenie, żeby ktoś uznał go za martwy i usunął z `config.php`.

**NIE USUWAĆ tego klucza z `config.php`** bez wcześniejszej zmiany w
`cron/shoper_fetch_option_values.php`. Usunięcie po cichu zmieni zachowanie
option_values.

- [ ] rozdzielić klucze konfiguracyjne per encja; klucz nie powinien obsługiwać dwóch encji

### `config.example.php` nie zna kluczy sweepu

`zweryfikowano: 2026-08-17`

Szablon nie zawiera ani kluczy z PATCH 1 (`products_max_pages_hard_cap`,
`products_sweep_budget_sec`, `products_min_coverage_ratio`), ani nowych kluczy
stocków (`stocks_max_pages_hard_cap`, `stocks_sweep_budget_sec`,
`stocks_min_coverage_ratio`). Zawiera za to `stocks_max_pages_per_run => 1`,
czyli klucz, który stocki ignorują, a option_values na nim stoją.

Operator, który zobaczy `FAIL reason=COVERAGE_DROP`, nie ma dziś jak odkryć,
gdzie ten próg mieszka.

Stan `2026-08-18`: sweep zdjęć **dołożył swoje trzy klucze**
(`images_max_pages_hard_cap`, `images_sweep_budget_sec`, `images_min_coverage_ratio`)
wraz z komentarzem o wartościach domyślnych oraz jawnym ostrzeżeniem, że klucze
`products_*` i `stocks_*` w szablonie nadal **nie występują**. Szablon opisuje też,
że `images_max_pages_per_run` jest ignorowany i trafia do `meta` jako
`images_max_pages_per_run_ignored`.

Pozycja pozostaje otwarta dla dwóch pozostałych encji.

- [ ] uzupełnić `config.example.php` o klucze sweepów `products_*` i `stocks_*`,
      z komentarzem o wartościach domyślnych

### Ekstrakcja wspólnej warstwy sync-run — WYZWALACZ PRZEKROCZONY

`zweryfikowano: 2026-08-18`

**Kolejność zapisana w tej pozycji nie została dotrzymana.** Wymagała ekstrakcji
przed sweepem zdjęć; sweep zdjęć powstał jako trzecia kopia. Odnotowane jako fakt,
nie oceniane tu jako błąd — decyzja o kolejności należała do operatora.

Stan po integracji `2026-08-18`: **sześć** kopii w dwóch niezależnych osiach.

```
os 1 — sweep / finalize_sync_run
  cron/shoper_fetch_products.php:21        <- WDROZONY NA HOSTING
  cron/shoper_fetch_product_stocks.php:61
  cron/shoper_fetch_product_images.php:120

os 2 — reconciliation (D1-D7, SAFETY_LIMIT, klasyfikacja, transakcja)
  cron/shoper_reconcile_products.php
  cron/shoper_reconcile_product_stocks.php
  cron/shoper_reconcile_product_images.php
```

Oś 2 nie była w tej pozycji przewidziana. To ok. 1400 linii przy dużej części
wspólnej logiki, w tym **bramek bezpieczeństwa danych** (`D5`, `D7`).

Kopie **już się rozjechały**, w obie strony (`zweryfikowano: 2026-08-18`):

```
                                   products | stocks | images
rollBack strzezony inTransaction        nie |   TAK  |  nie
hardening CronLock (3 czesci)           nie |   TAK  |  nie
LISTA_PODGLAD, ucinanie dlugich list    nie |   nie  |  TAK
nazwa bazy na stdout                 zawsze | zawsze |  tylko --apply
finalize_sync_run sprawdza zapis          — |   nie  |  TAK
mkdir(logs)                            brak | w wykonaj() | przed raport()
```

Co się zmieniło w bilansie argumentów: wybór wersji docelowej jest teraz
**łatwiejszy**, nie trudniejszy. Trzy z pięciu spornych delt osi 1 mają większość
`2:1` na rzecz wariantu utwardzonego (`BLOCKED_HTML`, treść wyjątku do pliku,
sygnatura 8-parametrowa), a jedynym plikiem wdrożonym na hosting — czyli jedynym
wymagającym własnego testu — jest `cron/shoper_fetch_products.php`. Pozostałe pięć
nie jest wdrożone, więc okno na tanią ekstrakcję jest teraz najszersze, jakie będzie.

Zakres do wydzielenia — świadomie minimalny, żeby nie urosło w mini-framework:

- oś 1: `finalize_sync_run()` bez `$logFile` i bez I/O, parsowanie `--cycle-id`,
  precheck + rejestracja runu, wyliczenie baseline,
- oś 2: wybór `R0`/`R1` oraz zapytanie klasyfikujące `D7` sparametryzowane tabelą
  i nazwą klucza tożsamości; `SAFETY_LIMIT` jako jedna wspólna stała,
- **zostaje w plikach encji**: walidator strony, UPSERT, tożsamość rekordu.

Nie budować klasy bazowej ani hierarchii. Trzy skrypty wołające kilka funkcji.

Przy ekstrakcji rozważyć, żeby `source` przestał być literałem `'shoper'`
w sześciu plikach — nie po to, żeby budować teraz warstwę wielu dostawców,
tylko żeby jej nie zabetonować.

Pięć delt, które ekstrakcja musi rozstrzygnąć jawnie (inaczej wykonawca wybierze
jedną wersję po cichu). Cztery z pięciu idą w kierunku stocks -> products,
czyli są zmianą zachowania pliku wdrożonego i wymagają własnego testu:

```
BLOCKED_HTML                     stocks: jest, przed content-type | products: brak
RAW preview na stdout            stocks: tylko przy bramce strony | products: zawsze
tresc wyjatku, glowny catch      stocks: do pliku                 | products: na stdout
tresc wyjatku, finalize_sync_run stocks: do pliku                 | products: na stdout
sygnatura finalize_sync_run      stocks: 8 parametrow             | products: 7
```

Decyzja projektowa dla piątej delty, do zastosowania przy ekstrakcji:
wspólna funkcja **nie przyjmuje `$logFile` i nie wykonuje żadnego I/O**.

```
finalize_sync_run(?PDO, int $runId, string $status, ?int $pagesTotal,
                  ?int $itemsSeen, ?int $distinctSeen, array $meta): array
zwraca ['ok' => bool, 'error' => ?string]
```

Wołający sam decyduje, gdzie zapisać wynik. Powód: parametr `$logFile` wnosi
do funkcji w `lib/` politykę prezentacji i politykę ścieżek plików, czyli dwie
obce odpowiedzialności.

Wariant „rzucanie wyjątku" jest **odrzucony**: funkcja jest wołana z bloku `catch`,
więc wyjątek zamaskowałby pierwotny błąd sweepu i wyleciałby poza `try`, gubiąc
`ob_get_clean()` i końcowy wpis do logu. Ta funkcja musi pozostać bezwyjątkowa.

Przy okazji wyrównać: `finalize_sync_run` w stockach nie sprawdza wyniku
`file_put_contents`, w odróżnieniu od głównego `catch` — przy niezapisywalnym
`logs/` komunikat „Szczegoly w ..." byłby nieprawdziwy.

- [ ] wydzielić wspólną warstwę sync-run do `lib/` po teście Etapu A stocków

### Baseline pokrycia jest samoodnośny — grzechotka w dół

`zweryfikowano: 2026-08-17`

Pozycja **przekrojowa**, dotyczy obu encji. Nie jest regresją sweepu stocków —
mechanizm jest wiernym odwzorowaniem kontraktu wdrożonego w PATCH 1
(`cron/shoper_fetch_products.php:322-345, 520-525`), zgodnie z wymogiem
„bez nowego mechanizmu". Ale wart nazwania po imieniu.

Baseline bramki pokrycia to `distinct_seen` **ostatniego runu `complete`**.
Każdy kolejny run może więc legalnie zejść o `10%` względem poprzedniego
i nadal dostać `complete`. Pięć takich runów pod rząd:

```
1271 -> 1143 -> 1028 -> 925 -> 833 -> 750
```

Każdy z osobna „poprawny", a katalog stopniał o 40% bez jednego sygnału błędu.

Jedyny niezależny od nas sygnał prawdy to `count` zwracany przez API.
Jest już pobierany, `count_mismatch` jest liczone — i **nieegzekwowane**,
trafia wyłącznie do `meta`.

Warunek awansu `count` na twardą bramkę był taki: pierwszy run musi pokazać,
że `count_reported` faktycznie równa się `distinct_seen`.

**Pomiar wykonany `2026-08-17` w runie `6`: `count_reported = 1267 = distinct_seen`,
`count_mismatch = 0`. Semantyka potwierdzona — `count` liczy ten sam zbiór
co nasz sweep.**

Odpadły dwa warianty negatywne, które trzeba było wykluczyć: pole nie jest
licznikiem strony (byłoby `25`) ani licznikiem innego zbioru (byłaby stała różnica).

- [x] rozstrzygnąć semantykę `count` — potwierdzona dla encji `product_stocks`
      **oraz `product_images`** (runy `8` i `9`, `2026-08-18`:
      `count_reported = 1428 = distinct_seen`, `count_mismatch false` w obu)
- [ ] zdecydować o awansie `count` na twardą bramkę `COUNT_MISMATCH`.
      Uwaga: potwierdzenie dotyczy endpointów `product-stocks` i `product-images`.
      Dla `products` semantyki NADAL NIE zweryfikowano — nie zakładać jej przez analogię.

### Brak reapera dla runów `running`

`zweryfikowano: 2026-08-17`

`kill`, OOM albo timeout wrappera w środku sweepu nie uruchamia ani `catch`,
ani finalizacji — wiersz zostaje `running` na zawsze, a wiersze już ostemplowane
zostają ostemplowane. Reconciliation zobaczy wtedy stemple wyższe niż R0,
zaklasyfikuje je jako `undefined` i zatrzyma się (fail-closed, zamierzone).

Przy stockach prawdopodobieństwo jest wyższe niż przy produktach: 51 stron
i ok. 90 s zamiast 17 stron i ok. 25 s. Reapera nie ma dziś nigdzie w repo.

- [ ] ustalić, czy potrzebny jest mechanizm domykania osieroconych runów `running`

### Kadencja crona po zmianie modelu sweepu

`zweryfikowano: 2026-08-17`

Przed zmianą jedno uruchomienie fetchera stocków = 1 request. Po zmianie = 51
requestów w ok. 90 s. Harmonogram, który to wołał, był budowany pod stary profil,
a endpoint ma WAF (detekcja `BLOCKED_HTML` istnieje nie bez powodu).

`crontab -l` na hoście jest dziś pusty, więc to pozycja do ustalenia przy
odtwarzaniu crona, nie natychmiastowa regresja.

- [ ] ustalić kadencję crona dla sweepów pod nowy profil obciążenia API

### Pomiar żywej liczby zdjęć przed pierwszym runem IMAGES — ZAMKNIĘTE

`zweryfikowano: 2026-08-18`

Ryzyko było realne, ale **nie zmaterializowało się**. Run `8` poszedł baseline'em
`raw_count_fallback` z `COUNT(*) = 1436`, próg wyniósł `1292`, a sweep zobaczył
`1428` pozycji — zapas `136` rekordów. Martwych okazało się `10`, nie „nieznana
liczba".

Wynik obala roboczą obawę, że `1436` wierszy zawiera dużą populację martwych zdjęć.
Zawierało `10`.

- [x] pozycja zamknięta wynikiem runu `8`

Reguła zostaje w mocy dla **kolejnych encji bez runu `complete`** (tabele wysyłkowe):
przy pierwszym runie mianownikiem jest `COUNT(*)`, a nieudany run nie tworzy punktu
odniesienia, więc blokada byłaby trwała.

### Brak testów logiki agregującej sweep

`zweryfikowano: 2026-08-17`

`shoper_stocks_validate_page()` jest funkcją czystą i została pokryta testem
jednostkowym (23 przypadki, wykonane lokalnie, plik roboczy poza repo).
Logika agregująca — `DUPLICATE_IDS`, `SKIPPED_ITEMS`, `COVERAGE_DROP`, `HARD_CAP`,
`WATCHDOG`, parsowanie `--cycle-id` — nie jest pokryta wcale, bo operuje na stanie
pętli i na PDO. Te ścieżki są dziś zweryfikowane wyłącznie przez review i lint.

- [ ] ustalić, czy wydzielić logikę agregującą do postaci testowalnej
      i czy utrwalić testy w `tests/` jako pliki wersjonowane

### Schema bazy

`database/` istnieje,
ale pliki `*.sql` są ignorowane przez Git.

- [ ] później przygotować bezpieczny sposób wersjonowania schematu

Nie jest to obecny blocker.

---

## PÓŹNIEJ

### Orders / Woo

Stan (`zweryfikowano: 2026-08-16`):

```
alg_offers   13
alg_orders    1
```

Uwaga: `alg_orders` zawiera dane osobowe — patrz sekcja `BEZPIECZEŃSTWO`.

- pobieranie zamówień
- zapis lokalny
- przekazywanie zamówień
- statusy
- tracking

### Dalsze kanały sprzedaży

- kolejne konta Allegro
- własny sklep
- inne marketplace'y
- B2B

### Dalsza automatyzacja

- opcjonalny performance reviewer
- opcjonalne zewnętrzne modele dla `claude-council`
- większa automatyzacja testów
- większa automatyzacja deployu po ustaleniu bezpiecznych bramek

---

## NIE RUSZAĆ TERAZ

- dużego refactoru generatora v2
- pełnego generatora v3
- usuwania allowlisty stocków w `cron/shoper_build_products.php` — nadal aktualne;
  sweep i reconciliation jej NIE zastępują. Test regresji: `5116`
- warstwy `products` w ramach PATCH 2 (decyzja `D2`)
- uruchamiania przez Claude Code skryptów ładujących `config.php` — w tym
  `cron/shoper_reconcile_products.php`, `cron/shoper_reconcile_product_stocks.php`
  i `cron/shoper_reconcile_product_images.php` — także w trybie dry-run.
  Połączenie poświadczeniem z `config.php` łamie HARD RULE niezależnie od tego,
  czy cokolwiek zostanie zapisane
- rebuildu `products` **kodem bez filtra martwych zdjęć** — utrwaliłby martwe URL-e
  w `raw_json`, a `source_hash` niewrażliwy na `source_state` sprawiłby,
  że kolejny `refresh` uzna te produkty za niezmienione.
  Od `2026-08-19` filtr istnieje na `feat/shoper-images-filter`, ale **nie jest
  scalony ani wdrożony** — rebuild wolno robić wyłącznie kodem z tą gałęzią
- podnoszenia limitu D5 w reakcji na STOP — to sygnał problemu z pokryciem sweepu,
  nie za ciasny próg
- wgrywania rekurencyjnie katalogu projektu na hosting bez sprawdzenia, co faktycznie zawiera
- produkcyjnego deployu przez Claude
- produkcyjnego zapisu do bazy przez Claude bez HUMAN_GATE
- dużych zmian schematu bez osobnego planu
- wielu modułów jednocześnie
