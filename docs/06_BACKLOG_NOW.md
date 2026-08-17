# 06_BACKLOG_NOW

## Zasada dat weryfikacji

Każdy blok danych ma podaną datę weryfikacji.

- `zweryfikowano: RRRR-MM-DD` — sprawdzone zapytaniem lub odczytem kodu w tej dacie
- `przeniesione z wcześniejszego checkpointu, nie re-weryfikowane` — dana ze starszego zapisu, nie sprawdzona ponownie

---

## TERAZ

Jeden następny krok:

**Sweep STOCKS**

Szczegóły i lista zadań: sekcja `KOLEJKA FUNDAMENTÓW`, pozycja `5. Sweep STOCKS`.

PATCH 2 jest zakończony w statusie `LOCAL TESTED / PASS — NOT DEPLOYED` —
patrz sekcja `ZROBIONE`, pozycja `4`.

Wdrożenie PATCH 2 na hosting jest osobną pozycją kolejki
(`KOLEJKA FUNDAMENTÓW`, pozycja `4b`), a nie częścią zakresu sweepu stocków.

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

Status:

**DO ZROBIENIA**

Potwierdzone (`zweryfikowano: 2026-08-16`):

`sys_sync_runs` i `last_seen_run_id` występują w `0` miejscach w
`cron/shoper_fetch_product_stocks.php`.

Stan danych (`zweryfikowano: 2026-08-16`):

```
src_shoper_product_stocks   1271 rekordow, ostatni fetch 2026-08-11 20:12:14
```

- [ ] utwardzić pełny cykl fetchu stocków
- [ ] stempel runu na rekordach
- [ ] reconciliation stocków
- [ ] test regresji pricingu na `5116`
- [ ] ustalić bezpieczny mechanizm dry-runu na koncie read-only —
      dziś skrypt ładuje `config.php` i łączy się poświadczeniem stamtąd,
      więc Claude Code nie może go uruchomić bez złamania HARD RULE
- [ ] rozstrzygnąć `products_min_coverage_ratio` — domyślne `0.9` oznacza,
      że run dostaje status `complete`, widząc `765` z `850` produktów.
      To fail-open bramki z PATCH 1: po PATCH 3 przekłada się
      na `availability_status` i zerowanie stocku.

Sweep ma używać tego samego `sys_sync_runs` i tego samego kontraktu `(cycle_id, source, entity)` co dla produktów — bez nowego mechanizmu.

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

**DO ZROBIENIA**

Potwierdzone (`zweryfikowano: 2026-08-16`):

`sys_sync_runs` i `last_seen_run_id` występują w `0` miejscach w
`cron/shoper_fetch_product_images.php`.

Stan danych (`zweryfikowano: 2026-08-16`):

```
src_shoper_product_images   1436 rekordow, ostatni fetch 2026-08-11 21:43:47
```

- [ ] utwardzić pełny cykl fetchu zdjęć
- [ ] stempel runu na rekordach
- [ ] reconciliation zdjęć

Sweep ma używać tego samego `sys_sync_runs` i tego samego kontraktu `(cycle_id, source, entity)` co dla produktów — bez nowego mechanizmu.

Znane stare zdjęcia w RAW dotyczą między innymi produktów:

`5141`, `5326`, `6837`, `6844`, `6845`.

Są też zdjęcia pozostałe po usuniętych produktach.

`przeniesione z wcześniejszego checkpointu, nie re-weryfikowane`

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
- [ ] bramka CLI (`php_sapi_name`) we wszystkich skryptach `cron` / `scripts` / `tests`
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
- usuwania allowlisty stocków w `cron/shoper_build_products.php` przy okazji sweepu stocków
- warstwy `products` w ramach PATCH 2 (decyzja `D2`)
- sweepu zdjęć równolegle ze sweepem stocków — jedna encja naraz
- uruchamiania przez Claude Code skryptów ładujących `config.php`
  (w tym `cron/shoper_reconcile_products.php`), także w trybie dry-run —
  połączenie poświadczeniem z `config.php` łamie HARD RULE niezależnie od tego,
  czy cokolwiek zostanie zapisane
- podnoszenia limitu D5 w reakcji na STOP — to sygnał problemu z pokryciem sweepu,
  nie za ciasny próg
- wgrywania rekurencyjnie katalogu projektu na hosting bez sprawdzenia, co faktycznie zawiera
- produkcyjnego deployu przez Claude
- produkcyjnego zapisu do bazy przez Claude bez HUMAN_GATE
- dużych zmian schematu bez osobnego planu
- wielu modułów jednocześnie
