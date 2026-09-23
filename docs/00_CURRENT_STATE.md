# 00_CURRENT_STATE

## Projekt

Solarli — system sprzedażowo-integracyjny dla dropshippingu w fotowoltaice.

## Ostatnia aktualizacja

`2026-09-23` (sekcja C: Product identity — closure `322024` PUSHED w `1cfc484`;
PRODUCTION WORKFLOW MPN (run B+C: runner NEW-only, profil dostawcy, kolejka operatora)
LOCAL — niezacommitowany, NOT DEPLOYED, review PASS, pilot READ-ONLY zgodny z closure;
reszta bez zmian)

Wcześniej tego dnia: ścieżka PDF-first READ-ONLY PUSHED w `90fffc5`; fallback producenta
w dry-run; LIVE pilot 3478 WYKONANY (1 głowa ACCEPTED, decyzja operatora).

Poprzednio `2026-09-22` (pilot core PUSHED w `eed4691`; TARGET PDF-first).

---

## Jak czytać statusy

Nie mieszamy tych pojęć. „Zacommitowane" to nie „wdrożone".

```
DONE               zakres wykonany, nic wiecej do zrobienia w tym kroku
LOCAL COMMITTED    commit istnieje w lokalnym repo, NIE wypchniety
MERGED             scalone do galezi integracyjnej
DEPLOYED           kod dziala na hostingu
VERIFIED RUNTIME   potwierdzone przebiegiem na realnych danych, z dowodem w DB
PLANNED / POC      pomysl lub hipoteza; NIE zaimplementowane, NIE zrodlo prawdy
```

Każdy blok danych ma datę weryfikacji. `zweryfikowano: RRRR-MM-DD` oznacza sprawdzenie
zapytaniem do bazy albo odczytem kodu w tej dacie.

### Statusy dla LOCAL TOOLING

Narzędzia egzekwujące żyjące **poza drzewem roboczym** (hooki Gita, lokalne
bramki) nie mieszczą się w słowniku wyżej. Statusy `LOCAL COMMITTED` / `MERGED`
opisują **wersjonowane źródło**, a nie aktywną kopię w katalogu hooków.
Dla takich narzędzi obowiązuje osobna oś:

```
SOURCE VERSIONED   czy istnieje wersjonowane, odtwarzalne zrodlo w repo
INSTALLED LOCAL    czy kopia jest zainstalowana na tej stacji
ACTIVE LOCAL       czy jest faktycznie wywolywana przez narzedzie
TESTED             czy zachowanie potwierdzono testem
FINAL REVIEW       wynik obowiazkowego review koncowego
```

Dopuszczalne wartości: `YES`, `NO`, `PARTIAL`, `NOT VERIFIED`, `PASS`, `FAIL`.
Inne wartości wymagają rozszerzenia tej listy, nie improwizacji.

Trzy zasady użycia:

1. Dopóki `SOURCE VERSIONED` = `NO`, statusy `LOCAL COMMITTED` / `MERGED`
   **nie mają desygnatu** i nie wolno ich stosować.
2. Jeżeli narzędzie ma kilka punktów wejścia o różnym stopniu potwierdzenia,
   **każdy dostaje własny wiersz**.
3. **Status zbiorczy nie może być mocniejszy niż najsłabszy dowód**, który go
   składa. Przy dwóch lukach dowodowych właściwą wartością jest `PARTIAL`,
   nie `YES` z przypisem.

> Ta oś NIE dodaje statusu `PUSHED` do słownika `docs/00`. `PUSHED` żyje dziś
> wyłącznie w `CLAUDE.md` §9 i jego dopisanie tutaj pozostaje osobną pozycją.

---

## Gdzie jesteśmy dzisiaj

> **STAN NA `2026-08-25` (dostępy DB/SSH: `2026-09-08`) — PRZECZYTAJ PRZED RESZTĄ PLIKU**
>
> ```
> NIGHTLY AUTOMATION   RESUMED 2026-09-09 (QR-J) — VERIFIED RUNTIME: pelny 9-jobowy
>                      cykl 06:11-07:10 complete, 0 error/fatal, 0 exit 5
>                      (sys_sync_runs 23-25). Wczesniej PAUSED BY OPERATOR
>                      2026-08-22..2026-09-09 (oswiadczenie operatora + zmierzona cisza)
> DATABASE ACCESS      RESTORED read-only 2026-09-08 (QR-G) — przyczyna blokady NIE USTALONA
> SSH ACCESS           RESTORED 2026-09-08 (QR-G) — przyczyna blokady NIE USTALONA
> CATEGORY MAPPING     CLOSED 2026-09-10 — VERIFIED RUNTIME: 856/856 produktow ma
>                      allegro_category_id (bylo 107 NULL); builder wypelnia NULL z mapy
>                      operatora (549478a + e5a7f08, DEPLOYED); szczegoly: sekcja A,
>                      "Mapowanie kategorii Shoper -> Allegro"
> MPN / IDENTITY       PDF EVIDENCE PATH PUSHED 2026-09-22 (90fffc5 == origin/main):
>                      discovery zalacznikow Shopera (product-files), pobranie PDF
>                      ze storefrontu, pdftotext, dry-run CLI — READ-ONLY, bez
>                      zapisu. Wczesniej: pilot core eed4691, PDF pipeline b88470c,
>                      C1 binding 906d51c. LIVE PILOT WYKONANY 2026-09-22 (read-only
>                      zweryfikowano 2026-09-23): 1 glowa product_identity (produkt
>                      3478) ACCEPTED, kod SUN-12K-SG05LP3-EU-SM2, decyzja operatora,
>                      evidence = oficjalny datasheet Deye. Kod NIE jest DEPLOYED.
>                      Pokrycie PDF u dostawcy (322024): 76/591 produktow. Fallback
>                      oficjalnych dokumentow producenta PUSHED (a960b0e ==
>                      origin/main). CLOSURE 322024 (2026-09-23, dry-run + raport
>                      offline, PUSHED 1cfc484 == origin/main): 591/591
>                      sklasyfikowane — VERIFIED_MANUFACTURER_MPN 36,
>                      OPERATOR_SET_CODE 294, NO_MPN_CANDIDATE 10,
>                      BUSINESS_DECISION_REQUIRED 32, REVIEW 219, UNKNOWN 0;
>                      0 znanych false-positive.
>                      PRODUCTION WORKFLOW (run B+C, 2026-09-23): LOCAL, NIE
>                      commit, NIE DEPLOYED — runner NEW-only + wrapper weekly,
>                      profil jelonek_pv (322024), kolejka operatora CSV;
>                      review 5x PASS; pilot READ-ONLY = closure 1:1. Brak nadal:
>                      AutoAcceptPolicy (swiadomie), deploy + pdftotext na
>                      hostingu, backfill, cron w dPanel, konsument accepted_code
>                      w generatorze. Szczegoly: sekcja C, "Product identity —
>                      PRODUCTION WORKFLOW (run B+C)".
> ```
>
> **Sekcje poniżej opisują stan sprzed `2026-08-22` i NIE zostały tym wpisem
> zaktualizowane.** Dotyczy to w szczególności akapitu otwierającego
> („Fundament Shoper **działa automatycznie na hostingu**") oraz zdania
> „Publikację `322024` blokuje dziś jedna rzecz" — od tego wpisu obowiązuje
> także kolejka `MASTER: QUALITY RECOVERY` z `docs/06`, wraz z listą `FROZEN`.
>
> **Te rozjazdy są odnotowane świadomie i NIE są rozstrzygane tym wpisem.**
> Nie wolno ich „posprzątać po cichu" przy najbliższej edycji.
>
> Szczegóły: sekcja `A` (pauza, dostępy), sekcja `E` (enforcement Layer 1),
> `docs/06` sekcja `MASTER`.

Fundament Shoper **działa automatycznie na hostingu**. `2026-08-21` wykonał się
pierwszy pełny cykl bez udziału człowieka.

Warstwa Allegro dla kategorii `322024` ma trzy commity: tryb diagnostyczny
`--check-params`, mapowanie `Rodzaj` i mapowanie `Marka`. **Są wypchnięte
na `origin`, NIE są wdrożone.**

`zweryfikowano: 2026-08-27` — `9084635`, `9a65cfc` i `24c623c` są przodkami
`origin/feat/allegro-v2-322024`. Wcześniejszy zapis „nic z tego nie jest wypchnięte"
pochodził z `2026-08-21` i przestał być prawdziwy. Kiedy i przez kogo nastąpił push,
**nie da się ustalić z repozytorium** — Git tego nie zapisuje. Pozycja `5` backlogu
(„Push i deploy prac `322024`") pozostaje z nieodhaczoną decyzją o pushu, mimo że
praca jest na zdalnym repo; ta sprzeczność jest odnotowana, nie rozstrzygnięta.

Publikację `322024` blokuje dziś jedna rzecz: **brak wiarygodnego źródła kodu
producenta (MPN)**. To nie jest problem kodu — to brak danych u źródła.

---

## A. Shoper foundation

> **NIGHTLY AUTOMATION: PAUSED BY OPERATOR** — `2026-08-22`
>
> Operator ręcznie wyłączył w dPanel wszystkie 9 zadań cyklu `03:00`–`04:10`.
> Źródło: **oświadczenie operatora**. NIE jest to `VERIFIED RUNTIME` — sesja nie
> ma dostępu do dPanel ani SSH i nie potwierdziła tego pomiarem.
>
> **Pauza jest MITYGACJĄ, nie naprawą.** Żadna przyczyna nie została usunięta.
> Przez cały czas jej trwania `source_state` degraduje się względem źródła.
>
> Opis cyklu poniżej pozostaje prawdziwy **historycznie** (przebieg `2026-08-21`),
> ale **nie opisuje stanu bieżącego**. Dotyczy to również bloku `### Stan danych`
> w tej samej sekcji — te liczby starzeją się od `2026-08-22` i są dziś
> nieweryfikowalne.
>
> Przy wznawianiu: pierwsza porcja przejść stanu może przekroczyć
> `SAFETY_LIMIT = 20` i zatrzymać reconciliation kodem `5`. To trzeba
> zaplanować, a nie odkryć.
>
> **Znane rozjazdy, których ten wpis NIE rozstrzyga:**
> sekcja `Następny krok` punkt `1` twierdzi, że reconciliation nie jest jeszcze
> w cyklu automatycznym, co przeczy tej sekcji; punkt `5` tej samej listy
> („Push / deploy prac `322024`") jest dziś `FROZEN` wg `docs/06`.
> Obie sprzeczności są odnotowane i pozostają otwarte.

**DATABASE ACCESS: RESTORED (read-only) — `QR-G` CLOSED `2026-09-08`**

`zweryfikowano: 2026-09-08`

```
CURRENT_USER   xeto7t_cloude (czesc przed @; reszta = redakcja 1b)
GRANTS         PASS — bez tresci (1b); kryterium = HARD RULE CLAUDE.md;
               ten sam model read-only co przed blokada, nie szerszy
SCIEZKA        mysqlsh + credential store (HARD RULE CLAUDE.md), zero fallbacku
TARGET         read-only DB dziala AUTONOMICZNIE po obowiazkowym
               CURRENT_USER() + SHOW GRANTS (decyzja operatora 2026-09-08);
               `mysqlsh` celowo NIE trafia do `ask` w settings.json;
               Auto Mode nie gwarantuje monitu — bramka = polityka
ROOT CAUSE     blokady 2026-08-22..09-08 NADAL NOT VERIFIED; hipotezy nizej
               pozostaja nierozstrzygniete. Rotacja poswiadczen przed QR-G:
               brak odnotowanej daty = UNKNOWN
SNAPSHOT       sys_sync_runs ostatni id 22 (2026-08-22 03:30, complete) —
               brak runow od 2026-08-22, zgodne z PAUSED; products = 855.
               Dowod dzialania dostepu, NIE odswiezenie bloku Stan danych
```

Zapis historyczny blokady (zachowany, bo przyczyna nie jest zamknięta):

```
OBSERVED     timeout TCP, MySQL Error 2003 (HY000), port 3306 bez odpowiedzi;
             powtorzone z wielu sesji; port 22 tego samego dostawcy ODPOWIADA
ROOT CAUSE   NOT VERIFIED
HYPOTHESES   nierozstrzygniete, kolejnosc NIEUSTALONA:
             - allowlista IP dla zdalnego MySQL
             - odwolanie albo rotacja konta
             - zmiana grantu host-based
             - dzialanie hostingu po incydencie
             - zmiana adresu wychodzacego po NASZEJ stronie
               (allowlisty bywaja per-usluga, wiec dzialajacy port 22
                tego NIE wyklucza)
```

**Poszerzenie allowlisty NIE JEST domyślną naprawą.** Rozszerzanie dostępu
sieciowego przy nieustalonej przyczynie wymaga HUMAN_GATE. `HARD RULE`
z `CLAUDE.md` nakazuje tu `BLOCKED`, nie fallback.

**SSH ACCESS: RESTORED — `QR-G` CLOSED `2026-09-08`**

`zweryfikowano: 2026-09-08` — logowanie kluczem przez alias `solarli-host`,
wyłącznie komendy odczytu (`uptime`, `php -v`); przyczyna wcześniejszego
`Permission denied` NIE USTALONA.

**Model SSH (decyzja operatora `2026-09-08`):** konto SSH jest zwykłym
kontem hostingu — „read-only" opisuje DOZWOLONĄ DIAGNOSTYKĘ (odczyt logów,
stanu procesów, wersji), nie techniczne uprawnienia konta. Każda zdalna
mutacja — deploy, upload, edycja pliku, zmiana crona, uruchomienie
`cron/*` — pozostaje `HUMAN_GATE` (`CLAUDE.md` punkt 8). Auto Mode NIE
gwarantuje monitu z `settings.json` (źródło: obserwacja sesji `2026-09-08`,
nie specyfikacja narzędzia); bramką jest polityka, nie narzędzie.

**SSH nie jest kanałem dostępu do bazy ani do sekretów:** żadnego uruchamiania
`mysql`, żadnego `php` z kodem aplikacji ani skryptu ładującego poświadczenia
aplikacji (`php -v` = odczyt wersji, nie kod aplikacji), żadnego odczytu
`config.php`, `config.env`, `.env`, kluczy, `~/.ssh` ani plików credential.
HARD RULE (`xeto7t_cloude` przez `mysqlsh`) obowiązuje także zdalnie; surowy
output logów i `crontab -l` przechodzi redakcję 1b.
Zapis historyczny:

```
OBSERVED     klucz jest oferowany, serwer odrzuca (Permission denied publickey);
             host odpowiada, banner OpenSSH obecny
ROOT CAUSE   NOT VERIFIED
HYPOTHESES   nierozstrzygniete: klucz poza authorized_keys; niewlasciwy login;
             usuniecie klucza przy sprzataniu po incydencie
```

Od `2026-09-08` DB działa read-only, a SSH w reżimie dozwolonej diagnostyki;
stemple `zweryfikowano:` są znów możliwe. **Twierdzenia z okresu
`2026-08-22`..`2026-09-08` pozostają niezweryfikowane** — ich odświeżenie
nie należy do `QR-G`; właściciel do wyznaczenia (`QR-H` / `QR-J`).

**Rotacja poświadczeń wykonana przed `QR-G` musi zostać odnotowana z datą** —
inaczej `QR-G` będzie ścigać przyczynę, którą sami wywołaliśmy. Nie jest to
powód do wstrzymywania rotacji: odkładanie rotacji potencjalnie
skompromitowanego poświadczenia dla wygody diagnostyki jest gorszym wyborem.

### Status: DEPLOYED + VERIFIED RUNTIME

`zweryfikowano: 2026-08-21`

Pierwszy pełny automatyczny cykl, w całości bez udziału operatora. Pełny łańcuch
to **fetch → reconcile → builder**:

```
03:00  shoper_fetch_producers            OK   (log 03:00:04)
03:10  shoper_fetch_products             OK   sys_sync_runs id 17, 851/851
03:20  shoper_fetch_product_stocks       OK   sys_sync_runs id 18, 1267/1267
03:30  shoper_fetch_product_images       OK   sys_sync_runs id 19, 1428/1428
03:45  reconcile_products_apply.sh
03:50  reconcile_stocks_apply.sh
03:55  reconcile_images_apply.sh
04:00  reconcile_orphan_apply.sh
04:10  shoper_build_products             22 x OK, 4 x SKIP_INCOMPLETE_STOCKS, NO_WORK
```

Reconciliation jest wywoływane przez wrappery `scripts/cron/reconcile_*_apply.sh`
(commit `e643023`, `2026-08-21 03:04:59`, gałąź `feat/shoper-foundation`).
Powód ich istnienia: zadanie CRON w dPanel przyjmuje ścieżkę skryptu, ale **nie
przyjmuje argumentów**, więc flaga `--apply` musi mieszkać w pliku. Wrapper nie
ma logiki biznesowej i propaguje kod wyjścia PHP bez zmiany.

### Dlaczego reconciliation nie zostawia śladu w `sys_logs`

`zweryfikowano: 2026-08-21`

Cisza w `sys_logs` **nie oznacza, że skrypt się nie wykonał**. Przy zerze przejść
stanu reconciliation kończy się, zanim w ogóle załaduje Logger:

```php
if ($doZmiany === []) {
    raport("APPLY: brak zmian do zapisania.\n", $logFile);
    return 0;
}
// dopiero PONIZEJ: require lib/Logger.php
```

`cron/shoper_reconcile_products.php:278-281`; identyczna ścieżka w pozostałych
trzech reconcilerach. Raport idzie wtedy wyłącznie do pliku w `logs/`.

To jest stan oczekiwany: ostatnie realne przejścia stanu miały miejsce
`2026-08-18`–`2026-08-20`, a od tego czasu źródło się nie zmieniło —
`src_shoper_products` `3` missing, stocks `6`, images `10`, bez zmian.

### Zastrzeżenia do statusu DEPLOYED

Status wnioskuję z zachowania systemu — wiersze w `sys_sync_runs`, ostrzeżenia
`SKIP_INCOMPLETE_STOCKS` z osłony `source_state` — a **nie z inspekcji plików
na hostingu**. Dokładnej wdrożonej rewizji nie da się ustalić z repo.

Konfiguracja harmonogramu w dPanel jest **oświadczeniem operatora**; technicznie
potwierdzony jest fakt wykonania cyklu oraz istnienie wrapperów w repo.

**Poza cyklem pozostaje `option_values`** — patrz `docs/06_BACKLOG_NOW.md`.

### Sweepy i reconciliation — MERGED

Wszystkie trzy encje RAW mają pełny sweep ze stemplem runu i osobny skrypt
reconciliation. Podział jest celowy: **fetcher stempluje, reconciliation klasyfikuje.**

```
encja             sweep    reconciliation   status
products          tak      tak              MERGED, DEPLOYED, w cyklu 03:45
product_stocks    tak      tak              MERGED, DEPLOYED, w cyklu 03:50
product_images    tak      tak              MERGED, DEPLOYED, w cyklu 03:55
sieroty products    —      tak              MERGED, DEPLOYED, w cyklu 04:00
```

`SAFETY_LIMIT` (`D5 = 20` faktycznych przejść stanu) obowiązuje także w cyklu
automatycznym. Kod wyjścia `5` oznacza STOP na limicie i jest zachowaniem
**poprawnym** — nie jest powodem do podnoszenia progu.

### PATCH 3 — `products.availability_status`

Status: **MERGED** (commit `8ffdeb7`) + **VERIFIED RUNTIME**

`zweryfikowano: 2026-08-21`

Reguła derywacji `stock = 0` dla `missing` **przeżyła pełny automatyczny build**:

```
products                        855   present 851 / missing 4
missing z niezerowym stockiem     0   <- regula dziala

6321  missing  stock 0  kat 322024   (sierota, brak wiersza w RAW)
6544  missing  stock 0  kat 46107
6672  missing  stock 0  kat 322024
6675  missing  stock 0  kat 322024
```

`suspect` ma populację `0` we wszystkich warstwach. Ta ścieżka nigdy nie wykonała się
na żywych danych — jedynym dowodem jej poprawności jest `tests/patch3_availability_test.php`.

**Kolumna nadal nie ma czytelnika.** Żaden kod nie podejmuje decyzji na jej podstawie.
Docelowym czytelnikiem jest bramka publikacji — patrz backlog, pozycja „Lifecycle ofert".

### Builder

`cron/shoper_build_products.php` czyta `source_state` z **trzech** tabel RAW
i traktuje `missing` jak brak wiersza. Ma bramkę CLI (`6586edc`).

Osłona działa na produkcji: `4` ostrzeżenia `SKIP_INCOMPLETE_STOCKS` w cyklu
`2026-08-21`, build mimo to doszedł do `NO_WORK`.

Allowlista stocków (`$.stock.stock_id` + `$.options[]`) **pozostaje obowiązkowa**.
Sweep jej NIE zastępuje. Test regresji: produkt `5116` — `purchase_price_net = 4.05`,
`stock = 0` (`zweryfikowano: 2026-08-21`). Wartość `3.20` jest historyczna.

### Mapowanie kategorii Shoper -> Allegro

### Status: CLOSED — VERIFIED RUNTIME `2026-09-10`

Model (decyzja operatora `2026-09-10`): tabela `product_category_map_shoper_alg`
(utrzymywana ręcznie przez operatora) jest **DEFAULT-em per główna kategoria
Shoper** (`$.category_id`; `$.categories[]` ignorowane). Istniejące
`products.allegro_category_id` jest **override per produkt i ma pierwszeństwo**.
Builder **wypełnia wyłącznie `NULL`** (`COALESCE` w upsercie) i nigdy nie nadpisuje
istniejącej wartości; brak mapowania = `NULL` + `CATEGORY_UNMAPPED` w logu,
bez przerywania builda. Kategoria **nie wchodzi** do `source_hash`, więc zmiana
mapy nie dociera do istniejących produktów przez builder — do tego służy
jednorazowy `scripts/manual/backfill_allegro_category.php` (DRY-RUN domyślnie,
`--apply` osobno, UPDATE tylko przy `NULL`, lock buildera, transakcja).

Kod: `549478a` (`fix: add Allegro category mapping`) + `e5a7f08`
(`fix: secure Allegro category backfill errors` — zamknięcie A1 z security review:
błąd połączenia bez wycieku DSN/użytkownika/trace). Oba na `origin/main`,
**DEPLOYED** (`cron/shoper_build_products.php`, `scripts/manual/backfill_allegro_category.php`;
sha1 hosta po normalizacji CR = bloby commitów; `php83 -l` PASS; backup poprzedniego
backfillu w `logs/backup/`). Test: `tests/category_map_test.php` (57/57).

Przed tym taskiem **żaden** mechanizm nie stosował mapy (repo, cała historia gita,
triggery/eventy/procedury DB = 0); wszystkie 749 przypisań pochodziło z operacji
sprzed repo (`<= 2026-03-28`), a każdy produkt utworzony od `2026-04-13` miał `NULL`.

Mapa uzupełniona przez operatora `2026-09-10` (WRITE poza kodem): `133/135/136 -> 322024`,
`137 -> 147642` (Narzędzia > Agregaty prądotwórcze); aktywnych map `35`.
Override: `6946` (akumulator LiFePO4, Shoper `137`) `-> 19167`.

Backfill (operator-run na hostingu): DRY-RUN `107/107`, bez mapowania `0`, exit `0`;
`--apply`: zapisano `107`, pozostało `NULL 0`, exit `0`. Post-check read-only
(`xeto7t_cloude`, `2026-09-10 08:44`): rozkład `322024 589 / 46107 197 / 121600 51 /
121619 10 / 261258 7 / 147642 1 / 19167 1 / NULL 0 / razem 856`; `6945 -> 147642`,
`6946 -> 19167`, `5116` bez zmian (`4.05 / 0 / 322024`); mismatch vs aktywna mapa
(`COLLATE utf8mb4_general_ci`, bez `6946`) = `0`; suma CRC pozostałych kolumn
`products`, `product_attributes` (2110 / `MAX(updated_at) 2026-08-11`), `alg_offers` (13)
i `alg_product_manual_attributes` (3) identyczne z baseline sprzed `--apply`.

Otwarte, NIE blokery (żyją w istniejących pozycjach backlogu): brak snapshotów
`alg_category_parameters` dla `147642` i `19167` (poz. 22); enrich poza cyklem od
`2026-08-11` — po backfillu 80 produktów wchodzi w PV scope `kind` (poz. 4).

### Stan danych

`zweryfikowano: 2026-08-21`

```
src_shoper_products          854   present 851 / missing 3    ostatni fetch 03:11:45
src_shoper_product_stocks   1273   present 1267 / missing 6   ostatni fetch 03:21:27
src_shoper_product_images   1438   present 1428 / missing 10  ostatni fetch 03:33:52
src_shoper_option_values     364   ostatni fetch 2026-08-11 21:47:54   <- POZA CYKLEM
products                     855   MAX(updated_at) 2026-08-21 04:10:05
alg_offers                    13
alg_orders                     1
```

Trzy warstwy RAW pochodzą z tego samego cyklu. `option_values` odstaje o dziesięć dni.

### Znane otwarte problemy fundamentu

- **`option_values` poza cyklem** — dane z `2026-08-11`; encja nie ma sweepu ani `source_state`, a jej `data_json` **nie wchodzi do `source_hash`** buildera; szczegóły i ryzyko w backlogu
- ~~**wrappery reconcile poza gałęzią roboczą**~~ — **ZAMKNIĘTE `2026-08-27`**. `scripts/cron/reconcile_*_apply.sh` oraz `tests/reconcile_wrappers_test.sh` są na `feat/allegro-v2-322024` od merge'a `17f6cc3` (`--no-ff`, drugi rodzic `e643023`, 5 plików / +347 / -0, zero konfliktów). Test `52/52 PASS`. Linię wdrożoną znaczy tag `deployed/2026-08-21`
- **tabele wysyłkowe** (`src_shoper_shippings`, `src_shoper_shipping_ranges`, `src_shoper_shipping_gauges`) — puste, bez sweepu i bez oceny
- **`6544` zamrożony** — żyje w RAW, ale jego jedyny stock jest `missing`, więc builder pomija go w każdym przebiegu; brak eskalacji po N przebiegach
- **trzy kopie logiki sync-run i trzy kopie reconcilera** — ekstrakcja wspólnej warstwy do `lib/` nadal otwarta

---

## B. Allegro v2

### Status: WYPCHNIĘTE — NIE wdrożone, nieprzepuszczone przez `QR-H`

`zweryfikowano: 2026-08-27`

```
branch   feat/allegro-v2-322024
HEAD     17f6cc3   (merge --no-ff, drugi rodzic e643023)
upstream origin/feat/allegro-v2-322024 — ISTNIEJE, == HEAD
drzewo   czyste
```

Trzy commity prac `322024`, wszystkie na `origin`:

```
24c623c  fix: resolve Allegro 322024 brand from dictionary
9a65cfc  fix: resolve Allegro 322024 product type from attributes
9084635  feat: add safe Allegro parameter check mode
```

**Korekta wobec zapisu z `2026-08-21`.** Poprzednia wersja tej sekcji podawała
`HEAD 24c623c`, `upstream BRAK` i „Nic z prac `322024` nie trafiło na zdalne repo".
Pomiar z `2026-08-27` obala wszystkie trzy zdania. Nie wiadomo, kiedy nastąpił push —
Git nie zapisuje tej informacji, więc rozbieżność jest **odnotowana, nie wyjaśniona**.

Etykieta `LOCAL COMMITTED` została usunięta celowo: słownik w sekcji „Jak czytać
statusy" definiuje ją jako „commit istnieje w lokalnym repo, **NIE wypchnięty**",
co jest sprzeczne z pomiarem. Słownik nie ma statusu `PUSHED` — to znana otwarta
pozycja, nierozstrzygana tym wpisem.

`origin/feat/v3-product-attributes-1b2` nadal wskazuje stary stan (`10c814a`).

### Tryb `--check-params`

Status: **LOCAL COMMITTED** (`9084635`) + **VERIFIED RUNTIME**

Diagnostyka rozwiązywania parametrów kategorii **bez wysyłki**. Powód istnienia:
rozwiązywanie parametrów żyje wyłącznie w ścieżce `send`, więc przebieg lokalny
bez `--send` nigdy nie dotykał parametrów, a status `ready_to_sync` nie mówił nic
o tym, czy wymagane parametry w ogóle się rozwiązują.

```
php83 cron/allegro_generate_offer_v2.php SHOPER_PRODUCT_ID --check-params

0  wszystkie krytyczne parametry rozwiazane
4  brak allegro_category_id
5  brak definicji lub brak wartosci parametru
```

Nie tworzy Loggera, nie zapisuje `alg_offers`, nie dotyka API. Parser CLI jest
fail-closed: nieznany argument, duplikat flagi i `--send` razem z `--check-params`
zatrzymują przebieg **przed** utworzeniem połączenia z bazą.

### Status generatora v2

**v2 jest aktywnie stabilizowany jako bieżący generator.** Nie jest docelową
architekturą długoterminową; v3 pozostaje późniejszym, kontrolowanym refactorem.

Nie jest to więc „referencja, której nie rozwijamy". Bieżący priorytet projektu to
kolejno: stabilizacja v2 → naprawa `322024` → brak regresji `121600` i `46107` →
dopiero potem kontrolowany v3.

Potwierdzenie aktywnych prac w historii gałęzi:

```
9084635  feat: add safe Allegro parameter check mode
9a65cfc  fix: resolve Allegro 322024 product type from attributes
24c623c  fix: resolve Allegro 322024 brand from dictionary
```

Obowiązuje przy tym ograniczenie z `docs/02_PROJECT_RULES.md`: nie dokładamy do v2
kolejnych dużych hardkodów i nie robimy dużego refactoru. Zmiany mają być punktowe,
bramkowane kategorią i pokryte testami.

Pozostałe elementy bez zmian: `$sandbox = true` zaszyte na stałe; endpointy
pochodzą z `config.php` — `2026-08-21` potwierdzono odczytem samego hosta,
że `api_base` wskazuje `api.allegro.pl.allegrosandbox.pl`.

Generator czyta `product_attributes` wyłącznie dla `kind` w `322024`.

---

## C. Kategoria 322024

`zweryfikowano: 2026-08-21`

Snapshot parametrów odświeżony `2026-08-21 03:47:57` (uruchomienie ręczne, nie cron).

```
parametrow w kategorii   14   (bylo 13; doszedl 250792 "Kod taryfy celnej")
```

Parametry wymagane:

```
218961  Rodzaj           dictionary  required  requiredForProduct   13 wartosci slownika
248811  Marka            dictionary  required  requiredForProduct   12 928 wartosci
224017  Kod producenta   string      required  requiredForProduct   minLength 1 / maxLength 45
11323   Stan             dictionary  required
```

Produktów w kategorii: `509`.

Izolacja refreshu potwierdzona: `121600`, `121619`, `261258` i `46107` mają nadal
`max(updated_at)` z kwietnia i niezmienione sumy kontrolne zestawu parametrów.

### RODZAJ (218961) — LOCAL COMMITTED `9a65cfc`

Reguła: **dosłowne dopasowanie** `product_attributes.kind` do słownika parametru
z `raw_json`. Trim brzegów wejścia jest stosowany (konwencja `normalizeNullableString`).
Bez fuzzy, bez substring, bez wartości `inny`.

```
resolved   359 / 509
missing    150 / 509
```

Rozkład rozwiązanych: `profil montażowy` 256, `inwerter fotowoltaiczny` 44,
`magazyn energii` 37, `przewód solarny` 15, `konektor` 7.

Otwarte przypadki:

- **`panel fotowoltaiczny` — 33 produkty.** Słownik ma `panele fotowoltaiczne`
  (`218961_1223722`) oraz `panel solarny` (`218961_283397`). **Świadomie
  nierozstrzygnięte** — wybór należy do operatora, kod nie zgaduje.
- **brak `kind` — 117 produktów.** Brak danych, nie brak mapowania.

Przed zmianą wszystkie `509` produktów dostawało `218961_283429`
(„elektrownia solarna") — wartość nieodpowiadającą **ani jednemu** z nich.
Dowód historyczny: `alg_offers` id `11` i `12` z kwietnia niosą tę wartość
dla klemy montażowej i uchwytu dachowego.

### MARKA (248811) — LOCAL COMMITTED `24c623c`

Reguła: dopasowanie **dosłowne**, potem **bezpieczna normalizacja** — dokładnie
trzy operacje: `trim`, zwielokrotnione spacje na jedną, małe litery. Nic więcej.
Wartość użyta wyłącznie przy jednoznacznym trafieniu.

```
resolved   135 / 509    (89 exact + 46 normalized)
missing    374 / 509
```

Normalizacja jest potrzebna, nie kosmetyczna — trzy dopasowania różnią się
wyłącznie wielkością liter: `FoxESS`/`Foxess`, `GoodWe`/`GOODWE`, `HELUKABEL`/`Helukabel`.
Normalizacja nie tworzy ani jednej kolizji w słowniku 12 928 wartości.

**Brak fallbacku.** Usunięty został zapis `?? $brandMap['solarli']`, który każdej
marce spoza trzyelementowej mapy przypisywał `248811_958954`, czyli w słowniku
Allegro dosłownie **„bez marki"**. Dotyczyło to `91` produktów o realnej, znanej marce.

`248811_958954` **nie jest używane w `322024` w żadnym przypadku.**

### Solarli — problem upstream, nie marka

`zweryfikowano: 2026-08-21`

`283` produkty mają `brand_name = 'Solarli'`. Audyt `raw_json.integrator.brand.brand_mode`
wykazał, że **ani jeden** nie pochodzi od producenta:

```
fallback_solarli_no_producer   173   producer_id w RAW = null, brak producenta w zrodle
mapped_jelonek_to_solarli      110   producer = "Sklep Jelonek-dystrybutor" (DYSTRYBUTOR)
producer_as_brand z Solarli      0
```

Mechanizm: `cron/shoper_build_products.php` — brak producenta albo producent równy
`Sklep Jelonek-dystrybutor` daje `brand_name = 'Solarli'`.

**„Solarli" jest więc znacznikiem „marki nie ustalono", a nie marką.** Dwa różne
stany świata zostały scalone w jedną wartość nieodróżnialną od marki własnej.

Skutek: produkt `5116` „Kabel przewód solarny 6mm² czarny **HELUKABEL**" ma
`brand_name = 'Solarli'`, choć `Helukabel` jest w słowniku Allegro
(`248811_1098229`) i byłby dopasowywalny.

Generator traktuje `Solarli` jako brak marki. **Właściwa naprawa należy do buildera** —
patrz backlog, pozycja upstream.

### KOD PRODUCENTA (224017) — BLOKER PUBLIKACJI

`zweryfikowano: 2026-08-21`

**Nie istnieje dziś wiarygodne źródło MPN.** Przeszukano wyczerpująco, przez
enumerację wszystkich ścieżek JSON, a nie zgadywanie nazw pól:

```
src_shoper_products.data_json        109 sciezek, 7 identyfikatorowych
src_shoper_product_stocks.data_json   45 sciezek, 3 identyfikatorowe
src_shoper_option_values.data_json    12 sciezek, 0 identyfikatorowych
```

Nie ma pola `symbol`, `model`, `part_number`, `catalog_number`, `mpn` ani
`manufacturer_code` w żadnej warstwie.

Ocena kandydatów wyłącznie na danych:

```
kandydat                       per-product  stabilny  unikalny  <=45  dowod MPN
products.code / sku            tak          NIE       tak       490   NIE
stock.code                     nie 506/828  nie       -         -     NIE
ean, stock.ean                 brak danych (0 wypelnionych)
additional_codes               brak danych (0 wypelnionych)
pkwiu                          puste; klasyfikacja podatkowa    -     NIE
producer_id                    tak          tak       nie (31)  tak   NIE (marka)
product_attributes.producer_code  nie 9 szt.  -        NIE       tak   NIE
gpsr_producer_id               null we wszystkich
```

Dwa rozstrzygające ustalenia:

1. **`code` nie jest stabilny.** `30` z `509` wartości kończy się sufiksem
   `_RRRRMMDDGGMMSS` (np. `Jinko 560W_20250805103618`) — artefakt Shopera przy
   duplikowaniu produktu. Kod producenta nigdy nie zyskuje znacznika czasu.
   Sufiks bywa też przyczyną przekroczenia `maxLength`.
2. **`product_attributes.producer_code` nie jest źródłem prawdy.** Wszystkie
   wiersze `product_attributes` dla tej kategorii mają `source = enrich_regex`,
   czyli pochodzą ze skanowania tekstu produktu. Jedyna wartość w całej bazie
   to `H1Z2Z2-K` na `9` różnych produktach — to oznaczenie normy kabla,
   a nie identyfikator konkretnego produktu.

`alg_product_manual_attributes` **nie ma kolumny** na kod producenta, więc ręczne
uzupełnienie jest dziś niewykonalne bez zmiany schematu.

**Konsekwencja:** parametr `224017` pozostaje nierozwiązany dla całej kategorii
i blokuje publikację. Bez nowego źródła danych żadna zmiana w generatorze tego
nie odblokuje.

> Powyższy blok to **historyczny problem evidence** (`2026-08-21`) i nadal jest
> prawdziwy co do źródła danych: lokalnego, wiarygodnego MPN nie ma
> (`zweryfikowano: 2026-09-18`, LIVE DB read-only: `856` produktów RAW,
> `0` z `ean` / `additional_codes` / `attributes` / `pkwiu` / `gpsr_producer_id`,
> `0` kluczy JSON typu `symbol`/`model`/`mpn`/`manufacturer_code` w products,
> stocks i option_values; `product_attributes.producer_code` nadal `9` wierszy,
> `1` wartość, `source = enrich_regex`; `alg_product_manual_attributes` nadal
> bez kolumny na kod producenta; `43` z `856` `code` z sufiksem czasowym). Od
> `2026-09-18` istnieje natomiast zaimplementowany **foundation** product
> identity, a od `2026-09-22` **pilot core** (poniżej). Żaden z nich tego
> problemu **nie rozwiązuje** u źródła: dane lokalne (name / description / sku /
> specyfikacja) są wyłącznie źródłem **kandydata**; zaakceptowany MPN wymaga
> evidence zewnętrznego (TARGET: PDF-first, niżej).

### Product identity — foundation + pilot core w main

`zweryfikowano: 2026-09-22` — odczyt LIVE Git (`origin/main`), nie handoffów.

Commity na `main`, wszystkie wypchnięte na `origin/main`:

```
6560b0c  feat(identity): add MPN identity core and decision rules   G1 + G1-b
149afcc  feat(identity): add SQL identity state reader              S5
b81af24  feat(identity): add decision transaction writer            S6
291f264  feat(identity): add product identity schema                S2
7a04ea6  docs(identity): sync MPN state after S2                    docs
911a034  fix(identity): align S2 schema with MariaDB runtime        hotfix #1901
                                                                    + regression test
9867da4  feat(identity): add H0 supplier adapter and bootstrap      H0
1a811de  feat(identity): add deterministic registry hash            registry hash
eed4691  feat(identity): add MPN pilot core                         extractor +
                                                                    publisher + CLI
                                                                    <- HEAD == origin/main
```

Zawartość w repo (`git ls-files`):

```
lib/identity/*.php                       G1 pure core (normalizer, fingerprint,
                                         predicates, triage, decision plan,
                                         rules version) + G1-b CandidateRules
                                         i DecisionRules
lib/identity/IdentityRegistryHash.php    1a811de: deterministyczny hash aktywnego
                                         rejestru aliasow (PURE; SQL reader
                                         aliasow NIE istnieje)
lib/identity/IdentityCandidateExtractor.php   eed4691: PURE ekstraktor KANDYDATOW
                                         z identity_fields (local_sku, name_token);
                                         kazdy kandydat przez IdentityCandidateRules;
                                         kandydat != MPN
lib/identity/adapter/JelonekShoperIdentityAdapter.php   9867da4: raw_json ->
                                         identity_fields (10 pol) + metadane glowy
lib/identity/repo/SqlIdentityBootstrap.php   9867da4: glowa H0 PENDING (idempotentna)
lib/identity/repo/SqlIdentityState.php   S5 SQL state reader
lib/identity/repo/SqlIdentityDecisionWriter.php   S6 decision transaction writer
lib/identity/repo/SqlIdentityEvaluationPublisher.php   eed4691: publikacja oceny
                                         DONE + kandydaci + evidence (wejscie od
                                         wolajacego) w jednej transakcji; triage ->
                                         supersede -> recompute -> revision+1;
                                         result REVIEW|UNKNOWN, nigdy ACCEPTED
scripts/manual/identity_pilot.php        eed4691: cienki CLI pilota: inspect |
                                         bootstrap | evaluate | decide; dry-run
                                         domyslnie, --apply do zapisu; decide
                                         WYLACZNIE przez SqlIdentityDecisionWriter;
                                         --allow-empty-registry = jawny PILOT
                                         OVERRIDE (tylko przy 0 aktywnych aliasow)
sql/identity/001_create_tables.sql       S2: 7 tabel identity (manufacturers,
                                         manufacturer_aliases, product_identity,
                                         product_identity_evaluations,
                                         product_identity_candidates,
                                         product_identity_evidence,
                                         product_identity_decisions)
sql/identity/002_add_fk.sql              S2: klucze obce
sql/identity/003_view.sql                S2: view v_identity_review_queue
sql/identity/900_rollback.sql            S2: rollback
scripts/manual/identity_schema_check.php S2: read-only checker (tryb --expect)
tests/identity_*.php                     testy G1/G1-b/S5/S6/S2/H0/registry hash/
                                         extractor/publisher/CLI (11 suit)
tests/support/identity_sqlite_schema.php eed4691: testowy mirror schematu 001/002
                                         w SQLite (NIE produkcyjny, NIE zrodlo prawdy)
```

Status wg słownika (`CLAUDE.md` §9) — **nie przesadzać**:

```
CODED             tak (S2 + H0 + registry hash + pilot core)
REVIEWED          tak — S2: FULL REVIEW + erraty + re-review PASS; pilot core
                  (eed4691): architecture gate PASS WITH REQUIRED (11/12 edycji
                  wykonanych; #9 "SQL reader aliasow" = decyzja operatora: poza
                  zakresem, zamiast tego jawny --allow-empty-registry), code /
                  test / db-data / security review + targeted re-review PASS;
                  0 BLOCKER, 0 REQUIRED (artefakty sesji w .claude/reports,
                  nie sa zrodlem prawdy)
TESTED            lokalnie (11 suit identity, PHP 8.2 + intl, SQLite in-memory:
                  255/35/40/31/49/42/65/102/37/48/39 PASS) + RUNTIME SCHEMA
                  read-only na LIVE (struktura, 2026-09-19). Wykonanie logiki
                  pipeline na danych LIVE: NIE
LOCAL COMMITTED   tak
PUSHED            tak (origin/main == eed4691 == HEAD, zweryfikowano 2026-09-22)
DEPLOYED          NIE (schema DDL wykonane na LIVE, kod aplikacji nie wdrozony;
                  identity_pilot.php nie jest na hostingu)
EXECUTED LIVE DB  TAK — DDL 001 -> 002 -> 003 wykonane recznie przez operatora na
                  yu7ru4_integrator (2026-09-19), bez ERROR/WARNING
VERIFIED RUNTIME  SCHEMA: TAK (read-only verify 2026-09-19, konto xeto7t_cloude):
                  7 tabel + 1 view v_identity_review_queue; 0 rows we wszystkich 7;
                  FK 16 (001) + 9 (002) = 25; named CHECK ck_* = 20; generated
                  idem_key/dedup_key/active_key = STORED, idem_key ma
                  RTRIM(identity_fingerprint), dedup_key ma RTRIM(document_hash);
                  view = 27 kolumn, SQL SECURITY INVOKER, decision_history
                  ORDER BY dh.id; ENGINE InnoDB / utf8mb4.
                  PIPELINE na danych: NIE VERIFIED. LIVE PILOT NIE WYKONANY —
                  tabele identity na LIVE uznawane za 0 rows do czasu nowego
                  dowodu read-only (ostatni: 2026-09-21, 0 rows we wszystkich 7)
```

**Errata #1901 (resolved).** Pierwszy `001` zatrzymal sie na MariaDB #1901:
PERSISTENT wyrazenie generowane nad `CHAR(64)` bez jawnego `RTRIM` (padding CHAR
niedeterministyczny). A1-A3 powstaly puste. Fix punktowy: `RTRIM(identity_fingerprint)`
w `idem_key` + `RTRIM(document_hash)` w `dedup_key` (+ komentarz). Rerun 001 PASS,
potem 002 PASS, 003 PASS. LIVE odpowiada temu hotfixowi. Regresja pokryta:
`tests/identity_schema_check_test.php` (asercje `#1901`, FAIL na wersji bez RTRIM).
Zrodlo hotfixa `001` + test regresji sa **COMMITTED + PUSHED w `911a034`**
(`zweryfikowano: 2026-09-19`, `origin/main == 911a034`); `origin/main` == kontrakt
schematu LIVE dla poprawionego 001. GAP `origin/main` <-> LIVE: **ZAMKNIETY**.

Odłożone do dalszego etapu runtime MariaDB (nie zamknięte tym checkpointem):

- semantyka `ADD FOREIGN KEY IF NOT EXISTS` przy rerunie — DEFERRED/UNKNOWN
  (weryfikacja = ponowny DDL; nie wykonano),
- `identity_schema_check.php --expect` na docelowych tabelach — DEFERRED/UNKNOWN
  (checker laczy sie kontem aplikacyjnym z `config.php`, poza bramka read-only
  weryfikacji; do uruchomienia przez operatora),
- sortowanie agregatow JSON widoku na realnych danych — DEFERRED (0 rows),
- wykonanie logiki pipeline (evaluations/candidates/evidence/decisions) na danych
  (= LIVE pilot przez `identity_pilot.php`; osobny task WRITE, P1/P2, bramka 8).

### Product identity — CURRENT vs TARGET (PDF-first)

`zweryfikowano: 2026-09-22` (CURRENT = odczyt LIVE kodu `eed4691`; TARGET =
decyzja operatora `2026-09-22`, NIE zaimplementowana).

**CURRENT — co kod potrafi dziś (bez sieci, bez PDF):**

```
products.raw_json
  -> JelonekShoperIdentityAdapter        identity_fields (10 pol) + fingerprint
  -> SqlIdentityBootstrap                 glowa H0 PENDING (revision 0)
  -> IdentityCandidateExtractor           KANDYDACI: local_sku + name_token,
                                          kazdy przez IdentityCandidateRules
                                          (odrzuceni zostaja z rejection_reason)
  -> evidence PODANY PRZEZ OPERATORA      plik JSON (--evidence): zrodlo, URL/hash,
                                          candidate_ref, match_kind, tier, polarity
  -> SqlIdentityEvaluationPublisher       ocena DONE (REVIEW | UNKNOWN), kandydaci,
                                          evidence, supersede, recompute, revision+1
  -> SqlIdentityDecisionWriter            decyzja operatora (ACCEPT_CANDIDATE /
                                          SET_CODE / ...) -> accepted_code
```

Czego CURRENT **nie ma** (stan na `eed4691`; od `90fffc5` ścieżka PDF istnieje —
patrz „Stan ścieżki evidence" niżej): automatycznego evidence acquisition, fetchu i parsera
PDF, web discovery, AutoAcceptPolicy (result nigdy `ACCEPTED_BY_POLICY`),
publikacji WITHDRAWN/FAILED, SQL readera `manufacturer_aliases` (M1), konsumenta
`accepted_code` w generatorze Allegro (parametr `224017` w `322024` nadal
fail-closed).

**TARGET — PDF-FIRST (zatwierdzony przez operatora `2026-09-22`):**

```
dane lokalne (name / description / sku / specyfikacja)
                                        = WYLACZNIE zrodlo KANDYDATA, nigdy evidence
  -> kandydat
  -> discovery zalaczonych plikow / PDF produktu w Shoperze
  -> ekstrakcja z PDF + dopasowanie kandydata
  -> evidence (source_type supplier_attachment | manufacturer_datasheet, hash, URL,
     match_kind, variant_match_basis)
  -> evaluation
  -> decyzja / accepted_code
  -> web fallback (manufacturer_site / manufacturer_datasheet / inne wiarygodne
     zrodla) WYLACZNIE gdy sciezka PDF nie rozstrzyga
```

Reguła wystarczalności: **exact code + exact product/variant match w PDF =
wystarczające evidence dla MPN**; wtedy NIE wykonujemy dodatkowego web-search
tylko dla potwierdzenia. Sam fakt wystąpienia dowolnego numeru w PDF **nie
wystarcza**. Fallback do sieci dopiero, gdy PDF: nie istnieje, nie zawiera kodu,
zawiera wiele wariantów bez jednoznacznego wyboru, nie pasuje do produktu albo
jest niewiarygodny / nie wiadomo, czego dotyczy. Internet jest **fallbackiem**,
nie domyślną pierwszą ścieżką.

Semantyka akceptacji w obecnym pilocie: evidence z PDF spełniający regułę
wyżej jest wystarczający do decyzji operatora `ACCEPT_CANDIDATE` przez istniejący
`SqlIdentityDecisionWriter`. **Nie istnieje** i **nie jest tym wpisem deklarowany**
żaden automatyczny ACCEPT; przyszła policy AUTO może użyć tej reguły, ale wymaga
osobnego taska implementacyjnego i review.

**Stan ścieżki evidence (`zweryfikowano: 2026-09-23`, LIVE READ-ONLY, bez zapisu):**

```
ZALACZNIKI DOSTAWCY (PUSHED 90fffc5)
  ShoperProductFilesDiscovery   GET /webapi/rest/product-files (kontrakt LIVE: date_add)
  ShoperAttachmentPdfSource     plik -> produkt przez translation_id; URL ze file_name
  PdfHttpFetcher / Pdftotext    https, allowlista, bez redirectow, SSRF, limity
  pokrycie 322024               76/591 produktow z >= 1 PDF (82 pliki PDF)
  dry-run 50 produktow          55/55 PDF pobrane, 1 PDF_EXACT_FOUND (GW12K-ET-20),
                                0 false-positive (po C2: klucz >= 4 alfanumeryki)

FALLBACK PRODUCENTA (PUSHED a960b0e; rejestr +2 dokumenty Deye LOKALNIE)
  ManufacturerRegistry          domena oficjalna VERIFIED przy >= 2 typach sygnalow
                                (wikidata_p856 / printed_in_datasheet / tls_ov_org /
                                operator_attested); 6 producentow: Deye, GoodWe,
                                Huawei, Jinko, Trina, LONGi; allowlista 9 hostow
                                (bez zmian wobec a960b0e)
  OfficialManufacturerPdfSource oficjalne datasheety (20) ze zweryfikowanych hostow
  pdfnorm-v2                    sklejanie komorek tabel zlamanych na 2 linie (Deye)
  dry-run 322024 (591)          BATCH 82 -> 36 PDF_EXACT_FOUND z oficjalnego
  (2026-09-23, --limit=600)     datasheetu (77 wierszy evidence), 44 REVIEW,
                                2 UNKNOWN, 0 ERROR, 20/20 dokumentow OK; 0 znanych
                                FP (3 FP wariantu `SE-F5 Pro-C` / `SE-G5.1 PRO-B`
                                usuniete straznikiem sufiksu wariantu); Deye 18,
                                Huawei 12, GoodWe 6; Jinko 0 (datasheety maja
                                w tekscie tylko kod zakresu, np.
                                JKM425-450N-54HL4R-BDB-F3-EN), Trina / LONGi 0
                                (brak dokumentow w rejestrze = NO_OFFICIAL_DOCUMENT)

CLOSURE 322024 (2026-09-23, PUSHED 1cfc484 == origin/main, raport OFFLINE)
  IdentityClosureClassifier     PURE: 6 klas + akcja operatora + grupa A-F
  identity_closure_queue.php    wejscie: eksport products, mapa producentow,
                                evidence z dry-run (--evidence-out); VERIFIED tylko
                                z wiersza oficjalnego tier A zwiazanego z biezacym
                                kandydatem; NIE nadaje kodow, NIE ustawia NO_MPN
  wynik 591/591                 VERIFIED_MANUFACTURER_MPN   36
                                OPERATOR_SET_CODE          294  (SET_OWN_CODE)
                                NO_MPN_CANDIDATE            10  (CONFIRM_NO_MPN)
                                BUSINESS_DECISION_REQUIRED  32  (DECIDE_BUNDLE)
                                REVIEW                     219  (REVIEW_MPN 156,
                                                                 VERIFY_MANUFACTURER 63)
                                UNKNOWN                      0          SUMA 591
  bez producenta urzadzenia     351 = brak etykiety albo etykieta dystrybutora
                                (Sklep Jelonek-dystrybutor, DB Invest Energy):
                                A marka bez metadanych 29, B osprzet generyczny 4,
                                C wlasny / dystrybutorski 296, D commodity 8,
                                E zestaw 14, F niejasny 0. Uzgodnienie z 273:
                                273 + 16 (EMS „Kompletna klema" to nie zestaw)
                                = 289 NO_MANUFACTURER dry-run; + 12 zestawow bez
                                producenta + 50 DB Invest (dry-run: NOT_IN_REGISTRY)
  zestawy 32                    GoodWe falownik + Lynx 6, stosy Lynx 4, Dyness +
                                GoodWe 4, KStar 4, SolarEdge zestawy przewodow 4,
                                zestawy PV dostawcy 4, pary MC4 2, konstrukcje
                                DB Invest 2, Zineric 1, Deye + Zineric + turbina 1;
                                zaden kod zestawu (bundle MPN) nie ma evidence
  kolejka operatora             .claude/reports/ (artefakt 1b, gitignored, lokalny)
```

System pobiera PDF automatycznie wyłącznie w dry-run (READ-ONLY). Wynik `PDF_EXACT_FOUND`
to fakt tekstowy, nie akceptacja; zapis evidence i decyzji nadal wymaga bramki.
PDF-only nie wystarcza dla pełnego katalogu (76/591), a fallback producenta pokrywa
dziś produkty, których nazwa zawiera pełny kod modelu. Reszta `322024` jest
w kolejce operatora (closure wyżej): osprzęt własny / dystrybutorski do nadania
kodu własnego, zestawy do decyzji biznesowej, marki do weryfikacji producenta.

### Product identity — PRODUCTION WORKFLOW (run B+C)

`zweryfikowano: 2026-09-23` — odczyt LIVE kodu (working tree na `1cfc484`), testy lokalne,
LIVE DB read-only (konto `xeto7t_cloude`), SSH read-only (`solarli-host`, tylko wersje).

**Status (CLAUDE.md §9) — nie przesadzać:**

```
CURRENT (PUSHED)   do 1cfc484: silnik, PDF-first dry-run, fallback producenta, closure 322024
LOCAL B+C          working tree, NIE commit, NIE push (task MPN-PRODUCTION-WORKFLOW-BC):
                   production workflow gotowy w kodzie, review PASS, testy PASS, pilot RO PASS
NOT DEPLOYED       nic z B+C nie jest na hostingu; cron nie istnieje; LIVE DB bez zmian
                   (1 glowa: 3478 ACCEPTED, stara etykieta regul)
TARGET/HUMAN_GATE  commit -> push -> pdftotext na hostingu -> config['identity'] -> deploy
                   -> backfill (--apply) -> cron weekly w dPanel -> smoke
```

**Co jest w kodzie (LOCAL B+C):**

```
rdzen generyczny  lib/identity/IdentityProfile.php (granica rdzen <-> dostawca/branza),
                  IdentityProductProcessor (1 produkt: kandydaci -> zrodla w kolejnosci
                  profilu -> klasyfikacja -> wejscie publishera; ZERO DB/AI/akceptacji),
                  IdentityQueueClass (klasa kolejki -> reason_code / suggested_action
                  w ISTNIEJACYCH kolumnach), runner/IdentityMpnRunner (przebieg),
                  repo/SqlIdentityNewProductSelector, SqlManufacturerAliasReader (M1:
                  registry_hash z manufacturer_aliases; pusta = EMPTY, jak pilot),
                  SqlIdentityQueue (eksport + decyzje WYLACZNIE przez DecisionWriter)
adapter           lib/identity/adapter/JelonekPvIdentityProfile (cala wiedza dostawcy:
                  etykiety dystrybutorow Jelonek + DB Invest, prefiksy linii, marki,
                  tokeny specyfikacji, zakres 322024, zrodla: zalaczniki Shoper ->
                  datasheety producenta), IdentityClosureClassifier (przeniesiony z rdzenia)
evidence          DocumentFetchOutcome (przejsciowy vs staly), IdentitySourceHaltedException
wejscia           cron/identity_mpn_run.php (dry-run domyslnie; --apply; --limit;
                  --maintenance=reverify --product-ids=... WYLACZNIE jawnie),
                  scripts/cron/identity_mpn_weekly_apply.sh (--apply --limit=100
                  --profile=jelonek_pv; NIGDY maintenance),
                  scripts/manual/identity_queue_export.php / identity_queue_apply.php
rules_version     cand-v3|dec-v3|brand-v1|pdfnorm-v2|host-v3 (w kodzie; w bazie nadal
                  tylko glowa 3478 ze stara etykieta — zwykly przebieg jej NIE rusza)
schema            ZERO migracji (istniejace 001..003 + sys_sync_runs + fk_ev_run)
```

**Weekly = wyłącznie NEW:** `present` + zakres profilu + (brak `product_identity` albo
`PENDING` bez oceny); najpierw nigdy nieprzetworzone, potem PENDING-retry; limit 100.
Produkty z oceną (REVIEW / UNKNOWN / ACCEPTED / NO_MPN / REJECTED) — także CHANGED i
REVERIFY — wracają WYŁĄCZNIE trybem maintenance. Błąd przejściowy (429 / WAF / 403 / 503 /
5xx / timeout / sieć / pdftotext / niepełny listing) = brak publikacji, produkt zostaje NEW.
ZERO AutoAccept: VERIFIED to `REVIEW` z sugestią `ACCEPT_CANDIDATE`; decyzję podejmuje operator.

**Pilot READ-ONLY (`2026-09-23`, eksport LIVE kontem read-only, snapshot SQLite poza repo,
GET wyłącznie oficjalnych datasheetów, BEZ API Shopera — `config.php` poza zasięgiem sesji AI):**

```
selektor NEW (322024)     587 = 588 present - 3478 (pominiety); pierwsze okno = 100
regresja vs closure       36 / 294 / 10 / 32 / 219 / 0 = 591, roznice per produkt 0,
                          retry 0, dokumenty 20/20 OK (na finalnym kodzie po poprawkach)
po backfillu (symulacja)  587 opublikowanych lokalnie -> kolejny weekly wybiera 0;
                          + 1 hipotetyczny nowy produkt -> wybiera dokladnie 1
NIE wykonano              sciezka zalacznikow Shopera na LIVE (wymaga API z config.php);
                          byla sprawdzona dry-runem 90fffc5 (50 produktow, 1 FOUND)
```

**Hosting (SSH read-only, `2026-09-23`):** `php82` 8.2.33 i `php83` 8.3.33 — `intl`, `curl`,
`pdo_mysql` obecne; `proc_open` dostępne; `/usr/bin/php82` istnieje (domyślny `PHP_BIN`
wrapperów). **`pdftotext` NIEDOSTĘPNY** (brak w PATH i typowych lokalizacjach) — bloker
deployu (bez niego źródła PDF dają błąd przejściowy i nic nie jest publikowane).

**Review (run B+C):** architecture / test / security PASS WITH NON-BLOCKING; code i db-data
CHANGES REQUIRED -> poprawki (głodzenie selektora przez PENDING-retry; seria błędów STAŁYCH
zatrzymywała źródło; utrata połączenia przy `wait_timeout` 600 s) -> targeted re-review PASS.
Na pytanie „czy nowy dostawca / branża wymaga zmian DB / runnera / kolejki / decyzji":
**NIE** — nowy profil + konfiguracja (test: zabawkowy profil opon przez ten sam runner).
Znane granice (NON-BLOCKING): zakres = `products.allegro_category_id`; `rules_version`
globalne (reguły profilu bez własnej wersji); brak limitu prób retry (sygnał:
`oldest_pending`, exit 3); dwie listy „to nie producent" (rejestr JSON vs profil).

**R1 (traceability VALIDATION 282) — CLOSED `2026-09-19`** przez recovered
independent review evidence. Rekord canonical: podsekcja niżej. R1 nie blokował
G1 / S2 i **nie blokuje już pierwszego produkcyjnego `--apply` (G4)** z tytułu
braku artefaktu review. To NIE oznacza, że G4 jest READY: pozostałe bramki
(kontrakt reguły 224017, źródło MPN u dostawcy, pipeline na danych, bramki §8)
obowiązują bez zmian. Validation nie została powtórzona.

### R1 — recovered independent review evidence

`zweryfikowano: 2026-09-19` — odczyt plików i transkryptu przez sesję
`sesja-mpn-r1-traceability-fable` (READ-ONLY, task `MPN-R1-TRACEABILITY-RECOVERY`);
wartości niżej są przepisane z odczytu, nie z pamięci.

**Czym był R1.** R1 był luką traceability, NIE brakiem samego review. Primary
VALIDATION 282 istniał (raport ownera wykonania). Niezależny review istniał
i został wykonany w osobnej sesji, przez innego ownera, na zlecenie operatora
z briefem „Nie ufaj verdictowi ownera", ale jego wynik nie został wtedy zapisany
jako plik w `.claude/reports/`. Ta podsekcja jest **canonical, trwałym rekordem**
tego dowodu; żaden plik poza repo nie jest źródłem prawdy.

**Primary VALIDATION 282** (owner wykonania, nie review):

```
ref      .claude/reports/20260911-080123-mpn-validation-282-results.md
         (artefakt 1b, gitignored; lokalny)
sha256   38792d61639edd6541fdf5a42c8924ff4eabaacb6877379e42ce9727785344d9
mtime    2026-09-11 08:04 (lokalny) — niezmieniony od tej daty
rejestr  MPN-VALIDATION-282, owner sesja-mpn-validation-282-opus, READ-ONLY,
         base a62758b4bfeb4f44def6e8e2d02e77213a478f4d (przodek HEAD),
         2026-09-11 05:26Z -> 06:04Z
werdykt  ownera: „VALIDATION EXECUTION PASS — READY FOR INDEPENDENT REVIEW"
```

**Zamrożona próbka 282** (scratchpad sesji VALIDATION `c3679837-13d9-4db9-9c0b-218605db8d6b`,
`mpn282/out/`, poza repo):

```
fingerprint   a5380a9a3565898f65d27c89b6ca4daf9263498cf32cb91eb4b9d7397cc6ef55
              = sha256 posortowanych shoper_product_id złączonych przecinkiem;
              przeliczony 2026-09-19 z frozen_sample.json -> dokładne dopasowanie
frozen_sample.json   sha256 1f21c3b28386715800361ca1756ebab9bdebb869849a31e3a83b982f5446154a
results_final.json   sha256 8da088258060289884b59a520dcc3bf46a33fca9e2e5e1fecf8d31615570af4b
```

**Independent review** (istniał; niezależny od ownera wykonania):

```
sesja        Claude Code c1e2d49e-dc1e-4394-858c-c26f7b4f9e33 (cwd = to repo, branch main,
             start 2026-09-11T06:26:44Z, model raportu claude-opus-4-8)
rejestr      MPN-VALIDATION-282-REVIEW, owner sesja-mpn-282-independent-review-opus,
             READ-ONLY, dep MPN-VALIDATION-282, base a62758b4bfeb4f44def6e8e2d02e77213a478f4d,
             2026-09-11 06:32Z -> RELEASED 06:45:21Z (zgodne z tool_result w transkrypcie)
raport       transkrypt sesji, linia 362, timestamp 2026-09-11T06:47:06.964Z,
             tytuł „MPN VALIDATION 282 — INDEPENDENT REVIEW", 11 452 znaki
sha256       tekst raportu: 675da6d8635bb439eed311cfd5a6fb71ce509b8a5e3b628b74aacaff17de7e84
             plik transkryptu (.jsonl, 1 199 296 B, w chwili odczytu 2026-09-19):
             70b404abefe73366f511230938bdb40166f5b841543fe207641adabd5e5e0bb9
po raporcie  linie 363-367 = wyłącznie wpisy system/bridge — brak korekty werdyktu
powiązanie   skrypty reviewera (b2_verify.py, cmp_final.py) czytają frozen_sample.json
             i results_final.json ownera; b2_verify.py dopasowuje fingerprint a5380a9a…;
             review odtworzył status wszystkich 282 wobec results_final.json
```

**Recovered verdict:** `PASS — READY TO DESIGN PRODUCTION PIPELINE / DATA MODEL
(Zasada 10)`. Wprost w raporcie: „To NIE jest PRODUCTION READY"; „Ponowna
VALIDATION całych 282 NIE jest wymagana".

**Findings review:** BLOCKER brak; CHANGES REQUIRED brak; NON-BLOCKING do
implementacji: F1/C normalizacja minowanego kandydata (sufiks/prefiks `(T)`,
`TSM-`; kolaps wariantów przed bramką SERIES), F2 etap propozycji AUTO
niebezpieczny bez bramki ręcznej (4/6 = 67 % precyzji propozycji; 0 FP finalne
dzięki bramce), F3 brak sygnału „nierozpoznana marka" (cicha utrata recall),
F4 kontaminacja kandydatów z opisów kompatybilności, F5 T3 „0 sieci" jako stała
+ martwa gałąź REVERIFY w podstawowym `triage()`. AUTO 4/4 zweryfikowane
u źródła przez reviewera (6809, 6810, 6862, 6867), 0 FP; 114/278 (41 %)
REVIEW/UNKNOWN skontrolowane; 0 fałszywych EXTERNAL.

**Recovery provenance:** odzyskanie wykonano `2026-09-19` (task
`MPN-R1-TRACEABILITY-RECOVERY`, READ-ONLY, HEAD 911a0349c7b0242deb1b626509a2b12746a89f9d).
Supplemental, lokalny artefakt z pełną treścią review verbatim i hashami
wszystkich plików roboczych:
`.claude/reports/20260919-022843-mpn-r1-traceability-recovery.md`,
sha256 `3a2f8c095dec7de8bfd2ad3ad46b54b8d2012fc356ec93de6b8bd36ddc8c1853`
— artefakt 1b, gitignored, **NIE jest canonical source**; canonical = ta podsekcja.

**Czego NIE zweryfikowano ponownie:** treści weryfikacji 4 AUTO u źródła
(pliki reviewera 6809/6810/6862/6867.txt istnieją i są datowane, ale nie były
oceniane merytorycznie — to byłoby nowe review); wyników P1-P10 i testów
T2-T7b (przyjęte z raportów); żaden dowód nie jest w Git ani na niezmiennym
nośniku — transkrypt i scratchpady są lokalne i ulotne, a ich stan utrwalają
wyłącznie hashe powyżej. **VALIDATION 282 NIE została powtórzona. Nowego
review NIE wykonano.**

**Status R1: CLOSED.** R1 nie blokuje już pierwszego produkcyjnego `--apply`
/ G4 z tytułu braku artefaktu review. G4 NIE jest przez to automatycznie
READY — pozostałe bramki i polityka (CLAUDE.md §3, §8; docs/06) obowiązują.

### Pokrycie łączne 322024

```
Rodzaj resolved            359 / 509
Marka  resolved            135 / 509
Rodzaj + Marka jednoczesnie 71 / 509
Kod producenta resolved      0 / 509    <- sciezka krytyczna
```

---

## D. Kategorie kontrolne — bez regresji

`zweryfikowano: 2026-08-21`

`121600` i `46107` zachowują **dokładnie** dotychczasową logikę. Potwierdzone
runtime przez `--check-params` oraz testami kształtu `alg_offers.raw_json`.

```
5133  121600   Stan 11323_1 | Rodzaj 230741_355549 | Kod producenta | Marka 248811_958954
               | Liczba sztuk w opakowaniu 10                    -> 5 parametrow, OK
5336  46107    Stan | Rodzaj 129912_3 | Kod producenta | Marka 248811_1145510
               | EAN 5901122685319 | 385 V | 40000 A | IP 235878_479949
                                                                -> 8 parametrow, OK
```

Zmiany `322024` są bramkowane dwuwarstwowo: gałąź kategorii w resolverze oraz
warunek dodania bloku `product_attributes` do modelu oferty. `raw_json` dla
pozostałych kategorii ma niezmieniony zestaw kluczy.

Fallback `248811_958954` **nadal obowiązuje w `121600`** — to zamierzone,
poza zakresem prac nad `322024`.

---

## E. Enforcement lokalny — Layer 1

`zweryfikowano: 2026-08-25` — stempel dotyczy **lokalnego narzędzia**,
nie stanu bazy ani hostingu (te pozostają `BLOCKED`, patrz sekcja A).

Techniczna bramka Gita blokująca **zestage'owaną** treść artefaktów roboczych
i plików z sekretami. Pierwsza warstwa enforcementu z `CLAUDE.md` punkt 9a.

> **Ta sekcja NIE zamyka retro-audytu.** Layer 1 nie naprawił żadnej pozycji
> CRITICAL/HIGH; dołożył kontrolę na inne ryzyko. Rozstrzygnięcie findingów
> nastąpiło później — patrz `docs/06`, pozycja `QR-F` (C5/H9 CLOSED; C2/C3 →
> BEZPIECZEŃSTWO; reszta rozdysponowana poza QR-F).

### Status

```
SOURCE VERSIONED       YES      scripts/githooks/pre-commit.sh
                                scripts/githooks/pre-merge-commit.sh
                                instalator: scripts/githooks/install_hooks.sh

PRE-COMMIT
  INSTALLED LOCAL      YES
  ACTIVE LOCAL         YES      potwierdzone prawdziwym `git commit`,
                                commit nie powstal, HEAD bez zmian
  TESTED               YES      tests/githooks_layer1_test.sh
                                OBIE luki dowodowe ZAMKNIETE — patrz "Dowod"

PRE-MERGE-COMMIT
  INSTALLED LOCAL      YES
  ACTIVE LOCAL         YES      potwierdzone REALNYM merge'em non-FF: blokada,
                                HEAD bez zmian, liczba rodzicow bez zmian,
                                odzysk przez `git merge --abort`
  TESTED               YES      wlasna sciezka wywolania potwierdzona

FINAL REVIEW           PASS     dotyczy TRESCI HOOKA, nie stanu bezpieczenstwa
                                projektu ani zakresu jego ochrony
```

Stan zapisu QR-A: **LOCAL, NIEZACOMMITOWANE** na dzień `2026-08-26`, gałąź
`feat/qr-a-layer1-source` odbita z `3bbd81a`. Tabela opisuje stan, który utrwala
commit niosący ten wpis.

### Co się przez QR-A NIE zmienia

`SOURCE VERSIONED = YES` **NIE ZNACZY „CHRONIONE"**. Źródło w repo nie instaluje
się samo: świeży klon startuje **bez** hooka do czasu ręcznego uruchomienia
`scripts/githooks/install_hooks.sh`. Zmieniło się to, że hook **da się odtworzyć**
i że rozjazd kopii wykonawczej wobec źródła jest **wykrywalny** — a nie to,
że cokolwiek pilnuje instalacji.

`--verify` wykrywa rozjazd, **nie zapobiega mu**, i nie działa nieuruchomiony.

Bez zmian pozostają **wszystkie** pozycje z „Czego Layer 1 NIE chroni" niżej:
merge fast-forward, `--no-verify`, rebase / cherry-pick / revert / am / stash,
deploy, historia Gita, brak hooka `commit-msg`, brak hooka `pre-push`.
QR-A nie dotknęło żadnej z nich.

Reguła obejmująca **katalogi logów pozostała totalna**. Wyjątek dla
`logs/.htaccess` został zaprojektowany i **świadomie odrzucony** — źródło pliku
mieszka poza katalogiem logów, w `deploy/logs-deny.htaccess`. Pozycja
bezpieczeństwa o katalogu `logs/` **pozostaje otwarta** do czasu dowodu HTTP 403.

### Właściwość konstrukcyjna

```
worktree jednego repozytorium dziela JEDEN git common-dir
hook instalowany w  common-dir/hooks/  obowiazuje w kazdym z nich
```

Warunek: musi to być **worktree tego samego repozytorium, a nie osobny klon**.
Osobny klon ma własny katalog Gita i własny katalog hooków.

Z konstrukcji wynika, że zasięg obejmuje również worktree w **detached HEAD**,
czyli takie, które nigdy nie dostanie reguły przez merge.
Status tego pokrycia: **ZWERYFIKOWANY** (`QR-A`, `2026-08-26`) — w repozytorium
tymczasowym utworzono worktree przez `git worktree add --detach`, potwierdzono
że jest faktycznie w detached HEAD, i wykonano w nim scenę blokującą oraz
przepuszczającą. Wcześniejszy status brzmiał `EXPECTED — NOT VERIFIED`.

Harness sprawdza dodatkowo **read-only**, że wszystkie worktree prawdziwego repo
(`5` na dzień `2026-08-26`) dzielą ten sam common-dir.

`core.hooksPath` **celowo nie wskazuje katalogu w drzewie roboczym** — taki
katalog jest zawartością gałęzi i powtórzyłby los commita `e643023`, który
istnieje na jednej gałęzi i nie istnieje na drugiej.

> **CURRENT WORKSTATION OBSERVATION** — nie jest właściwością architektury,
> nie jest przenośne: `core.hooksPath` puste w zakresie repo, użytkownika
> i systemu; wersja Gita spełnia wymóg konieczny dla `pre-merge-commit`.

Sumy kontrolnej **nadal nie zapisujemy w dokumentacji** — wartość aktualizowana
ręcznie zestarzeje się przy pierwszej poprawce i nikt tego nie zauważy.
Zastępuje ją `install_hooks.sh --verify`, które liczy i wypisuje **obie** sumy
w chwili sprawdzenia, więc wynik da się powtórzyć bez ufania instalatorowi.

Osobnego pliku z sumami (manifestu) świadomie **nie tworzymy**: leżałby w tym
samym commicie co źródło i byłby edytowalny przez tego samego autora w tej samej
zmianie, więc nie dawałby integralności — dokładałby tylko piąty plik
i pułapkę utrzymaniową. Kotwicą dla treści źródła pozostaje historia Gita
i review diffu.

### Co blokuje

```
artefakty robocze   dopasowanie po nazwie bazowej w calym drzewie
pliki sekretow      dopasowanie po nazwie bazowej i po prefiksie sciezki
tresc bloba         naglowki klucza prywatnego PEM / PGP / OpenSSH
```

**Pełna lista wzorców celowo NIE jest tu powtórzona.** Jedynym źródłem jest
`scripts/githooks/pre-commit.sh` — funkcje `czy_artefakt`,
`czy_sekret_po_nazwie` i `czy_sekret_w_tresci`. Dwie kopie tej samej reguły
rozjechałyby się, tak jak rozjechały się trzy kopie reconcilera; skrót w docs
zestarzałby się przy pierwszej zmianie wzorca, a nikt by tego nie zauważył.

Do `QR-A` ten skrót był jedynym zapisem reguły poza plikiem niewersjonowanym
i dlatego musiał tu stać. Przestał być potrzebny w chwili, w której źródło
trafiło do repo.

**Usuwanie przechodzi.** Filtr zmian nie obejmuje statusu `D`, więc cleanup
rootowych artefaktów oraz `logs/allegro_auth.log` jest wykonalny bez obchodzenia
bramki.

### Dowód

Dowód jest **wykonywalny i wersjonowany**: `tests/githooks_layer1_test.sh`.
Uruchomienie: `sh tests/githooks_layer1_test.sh`.

Stempel ostatniego przebiegu (`zweryfikowano: 2026-08-26`):

```
ZALICZONE 118   BLEDY 0   POMINIETE 1
SKIP: test negatywny bitu wykonywalnosci — chmod -x nie ma efektu na tej
      stacji (Windows, core.filemode=false), wiec kontrola test -x jest tu
      strukturalnie zawsze prawdziwa i nie da sie jej sprawdzic negatywnie
```

**Obie luki dowodowe zamknięte.** Dziewięć scenariuszy z rewizji sprzed poprawek
nieblokujących zostało powtórzonych na treści zainstalowanej. Scenariusz dla
`config.php` wykonano bez tworzenia pliku o tej nazwie — przez
`git hash-object -w` i `git update-index --cacheinfo`, bo hook czyta wyłącznie
indeks. Świadome założenie: `hash-object` pomija filtry `.gitattributes`,
których użyłby `git add`; przy `core.autocrlf=false` i braku filtrów na tej
ścieżce różnica jest zerowa.

Zamknięte też dwa statusy `NOT VERIFIED`: pokrycie **detached HEAD** oraz własna
ścieżka wywołania **`pre-merge-commit`** na realnym merge non-FF.

Blok parsera `awk` jest testowany **wycięty ze źródła po markerach**
`PARSER START` / `PARSER END`, a nie z kopii — dzięki temu test i źródło nie mają
jak się rozjechać. To ta sama technika co jednorazowy test walidatora sweepu
stocków, ale bez jego wady: tamten skończył jako artefakt poza repo,
nieodtwarzalny. Markerów nie wolno usuwać ani przenosić.

**Świadomie niepokryte testem** dwie gałęzie fail-closed: nieudane wyznaczenie
identyfikatora pustego drzewa oraz awaria `git diff --cached --raw`. Obie
wymagają uszkodzenia samego repozytorium Gita, czego nie da się skonstruować
legalnym plumbingiem. Pokryte wyłącznie przez review — harness wypisuje to
w podsumowaniu, żeby nie stały się cichymi białymi plamami.

### Czego Layer 1 NIE chroni

```
deploy                    reczny rekurencyjny upload, hook nie dziala
git push                  brak hooka pre-push. Szesc artefaktow z roota jest
                          od QR-A USUNIETYCH Z HEAD, ale NADAL SA W HISTORII —
                          push niesie kazdy commit, ktory je zawiera
tresc commit message      brak hooka commit-msg; sekret w opisie commita przechodzi
historia Gita             sekrety juz scommitowane pozostaja
merge FAST-FORWARD        NIE tworzy commita, wiec nie uruchamia tego hooka
git commit --no-verify    omija kazdy hook, wlasciwosc Gita
rebase, cherry-pick, revert, am, stash
pliki niesledzone na dysku
wlasna obecnosc           plik niewersjonowany, usuwalny bez sladu w repo
```

**Layer 1 nie jest DLP.** Nie wykrywa haseł, `client_secret`, tokenów, nagłówków
`Authorization`, stringów połączeniowych ani danych osobowych w zwykłym tekście.

**OBIE reguły są nazewnicze — także reguła sekretów.** Skan treści szuka
wyłącznie nagłówków klucza prywatnego, a dopasowanie obejmuje wymienione nazwy
bazowe i prefiksy ścieżek. Przechodzą więc bez blokady, z pełnymi hasłami
w środku:

```
config.local.php   config.prod.php   settings.inc.php   db.php
secrets.php        config.php.bak    cfg/params.php
git mv config.php settings.php    ocena po sciezce DOCELOWEJ  ->  PASS
```

**Ta lista jest mapą luk, nie menu obejść.** Żadna z wymienionych ścieżek nie
jest autoryzowana dla plików z sekretami; przemianowanie pliku sekretu, żeby
przeszedł bramkę, jest naruszeniem, nie obejściem technicznym.

Dla artefaktów rename na nazwę neutralną jest natomiast **zamierzony** — ta sama
ścieżka jest potrzebna do cleanupu.

**Wyjątek `.claude/reports/` jest świadomy i nie ma kontroli technicznej.**
`git add -f` wprowadzi tam plik do repo bez blokady reguły artefaktów. Jedyną
kontrolą tego katalogu jest **obowiązkowa redakcja** z `CLAUDE.md` 1b, czyli
dyscyplina, nie mechanizm.

> Ta sekcja podnosi wagę wykluczenia katalogu `docs/` przy deployu —
> patrz `docs/06`, `Zasada przy przyszłym deployu`.

### CLAUDE.md punkt 9a — NADAL OTWARTY

```
1. dziala w wielu worktree jednoczesnie
   ZAMKNIETE (lokalnie; ODTWARZALNE od QR-A — zrodlo w repo + instalator;
   dowod obejmuje takze worktree w detached HEAD)
2. nie zalezy wylacznie od pamieci ani od modelu
   ZAMKNIETE (lokalnie; ODTWARZALNE od QR-A)
3. blokuje commit rootowych HANDOFF/TO_COORDINATOR/raportow
   ZAMKNIETE dla `git commit` i merge non-FF;
   NIE dla rebase / cherry-pick / revert / am / stash / --no-verify
4. kontroluje wykonanie obowiazkowych review                 OTWARTE
5. ownership taska widoczny ze WSZYSTKICH worktree:          OTWARTE
   jeden MAIN OWNER na zakres, kontrolowany DB/API WRITE
   wylacznie pod nim
6. task nie pisze ROWNOLEGLE z produkcyjnym jobem, ktory     OTWARTE
   moze dotykac tej samej powierzchni danych lub operacji;
   brak potwierdzenia braku konfliktu = FAIL-CLOSED.
   BEZ stalego okna czasowego
7. stare worktree nie omija zasad po cichu                   CZESCIOWO
```

Punkty `1` i `2` zmieniły status wyłącznie w wymiarze **odtwarzalności** —
`QR-A` dało źródło, z którego da się hook odtworzyć, i sposób sprawdzenia
zgodności. Nie dało automatycznej instalacji.

Punkt `7` **pozostaje częściowy**, mimo zamknięcia pokrycia detached HEAD:
świeży klon nadal startuje bez hooka do czasu ręcznego uruchomienia instalatora,
a `--no-verify` nadal omija.

Punkty `4`, `5` i `6` należą do `QR-B`..`QR-E` i `QR-A` ich nie dotknęło.

> **Przeformułowane `2026-08-31` — punkty `5` i `6`.** `QR-D` zostało
> przedefiniowane z „ONE DB/API WRITER" na **ownership taska w warstwie
> sterowania**; canonical brzmienie żyje w `docs/06`. Punkt `6` **stracił stałe
> okno `03:00` → koniec buildera** decyzją operatora: warstwa control-plane nie
> może opierać bezpieczeństwa na godzinach, w których crony rzekomo nie działają.
>
> W jego miejsce obowiązuje reguła **PRZEJŚCIOWA, do czasu `F-ENV`/`F-RJC`**:
> dopóki istnieje jedna wspólna baza, task AI albo operatora nie wykonuje WRITE
> równolegle z produkcyjnym jobem mogącym dotknąć tej samej powierzchni danych
> lub operacji. Gdy braku konfliktu **nie da się potwierdzić** — fail-closed,
> a odblokowanie wymaga kontrolowanego `pause`/`drain` **tego** joba przez
> operatora. **Nie zatrzymujemy globalnie wszystkich cronów.** To nie jest
> architektura docelowa.
>
> **Rozjazd odnotowany, NIEROZSTRZYGANY tym wpisem:** `CLAUDE.md` punkt 9a
> nadal niesie stare brzmienie obu wymagań, a punkt `3` nadal niesie okno
> czasowe jako regułę. Wyrównanie `CLAUDE.md` jest osobną pozycją i osobną
> bramką — **nie poprawiaj go przy okazji innej pracy.** Statusy `OTWARTE`
> obu punktów są nietknięte: zmieniło się brzmienie wymagania, nie jego
> spełnienie.
>
> **Ten akapit opisuje stan sprzed `QR-D` (`2026-08-31`) i od `2026-09-01`
> jest ZAPISEM HISTORYCZNYM w części dotyczącej punktu `5`.** `QR-D` został
> wykonany: `register` i `update` odmawiają przy kolizji ownershipu na
> ścieżce obowiązkowej — patrz sekcja `H`. `CLAUDE.md` punkt 9a został
> wyrównany tą samą decyzją operatora. Punkt `6` pozostaje `OTWARTY`
> bez zmian: reguła ostrzejsza NIE JEST mechanicznie egzekwowana.

> **Doprecyzowane `2026-08-29` po zamknięciu `QR-B`:** zdanie wyżej opisuje
> przedział kolejki, nie przypisanie. Właściwym adresem punktów `4`, `5` i `6`
> są `QR-D` i `QR-E` — **`QR-B` nie dotknęło żadnego z nich** i samo również
> nie odhacza niczego z punktu 9a. Patrz sekcja `F`.

**Punktu 9a nie wolno odhaczyć na podstawie Layer 1.**

---

## F. Global Task Registry — QR-B

`zweryfikowano: 2026-08-29` — stempel dotyczy **lokalnego narzędzia i repo**,
nie bazy ani hostingu (oba `BLOCKED`, patrz sekcja A).

Rejestr deklaracji tasków, wspólny dla wszystkich worktree jednego repozytorium.
Źródło: `scripts/registry/task_registry.sh` (commit `6a6763a`, `2026-08-28`).
Dane: `$GIT_COMMON_DIR/solarli-task-registry/` — **niewersjonowane celowo**,
to stan stacji, nie treść repo.

### Status

```
SOURCE VERSIONED       YES      scripts/registry/task_registry.sh
                                tests/task_registry_test.sh

INSTALLED LOCAL        YES      katalog rejestru istnieje w common-dir;
                                powstaje sam przy pierwszym zapisie —
                                nie ma osobnego instalatora

ACTIVE LOCAL — UWAGA: os definiuje ten wiersz jako "czy jest faktycznie
wywolywana przez narzedzie". Rejestru NIE WYWOLUJE zadne narzedzie — jest
tylko obowiazek tekstowy. Dlatego wiersz opisuje ZAPIS obowiazku, a nie
pomiar wywolan, i ma dwa punkty wejscia o ROZNYM dowodzie:
  CLAUDE.md punkt 2    YES      obowiazek `list` + `register` ZAPISANY
                                w pre-flight. NIE zmierzono, czy sesje
                                go wykonuja
  SKILL.md             NO       ZERO trafien na `rejestr|registry|register`
                                w CALYM pliku, nie tylko w sekcji 3; sesja
                                prowadzona samym skillem go nie dotknie
  status zbiorczy      PARTIAL  os LOCAL TOOLING, regula 3: przy DWOCH lukach
                                dowodowych wlasciwa wartoscia jest PARTIAL,
                                a status zbiorczy nie moze byc mocniejszy niz
                                najslabszy czlon. Luki: SKILL.md = NO oraz
                                BRAK POMIARU wywolan po stronie CLAUDE.md

TESTED                 YES      sh tests/task_registry_test.sh -> PASS
                                (`zweryfikowano: 2026-08-29`)
                                Liczby asercji swiadomie NIE zapisujemy —
                                ta sama decyzja co otwarta pozycja QR-A
                                dla sekcji E: liczba nie mowi nic
                                o pokryciu i starzeje sie niezauwazona

FINAL REVIEW           PASS     4 reviewerow, 2026-08-29: code, test,
                                architecture, security.
                                Dotyczy TRESCI narzedzia i zapisu statusu,
                                NIE stanu koordynacji miedzy sesjami.
                                Przebieg rund NIE jest tu zapisywany —
                                wiersz opowiadajacy wlasna historie review
                                powstaje przed koncem ostatniej rundy,
                                wiec starzeje sie z kazda nastepna.
                                Przebieg zyje w tresci commita
```

> **Tabela opisuje stan, który utrwala commit niosący ten wpis.** Przed tym
> commitem wartość `FINAL REVIEW` nie ma desygnatu — tak samo jak przy `QR-A`.

Commit `6a6763a` niosący implementację **jest przodkiem `origin/feat/allegro-v2-322024`**
(`zweryfikowano: 2026-08-29`). Zapisane jawnie, bo pominięcie stanu zdalnego przy
`QR-A` kosztowało osobną korektę — patrz `docs/06`, pozycja `5`.

**Stan zapisu tej sekcji — dwie różne osie, nie mieszać** (`CLAUDE.md` §9):

```
implementacja QR-B (6a6763a)   PUSHED — przodek origin/feat/allegro-v2-322024
ten wpis statusowy (sekcja F)  LOCAL, NIEZACOMMITOWANY na dzien 2026-08-29
```

Bez tego rozdzielenia zestawienie „`6a6763a` jest na `origin`" obok
„`FINAL REVIEW PASS`" czyta się jako „całość wypchnięta i zreviewowana".
Zreviewowany jest **wpis**, wypchnięta jest **implementacja**.

`DEPLOYED` nie dotyczy tu niczego, ale **z dwóch różnych powodów, o różnej sile**:

```
.claude/  docs/  scripts/registry/   sa na liscie wykluczen deployu
                                     — REGULA, patrz docs/06
dane rejestru w katalogu Gita        `.git/` NIE JEST na tej liscie
                                     — jedyna ochrona jest DYSCYPLINA
                                     operatora przy recznym uploadzie
```

**Nie wolno tego skrócić do „na hosting nie trafia nic z tej warstwy".**
Dla skryptu to prawda oparta na regule; dla danych rejestru to prawda oparta
wyłącznie na tym, że nikt ich dotąd nie wgrał. Wpis `scripts/registry/`
na liście wykluczeń dodano **tą samą zmianą** — przedtem rekurencyjny upload
zabrałby `task_registry.sh` domyślnie.

### Co QR-B daje, a czego NIE daje

DoD z `docs/06` brzmi: *rejestr widoczny ze wszystkich worktree* oraz *sesja ma
moc ustalić, co robią pozostałe*. **Oba człony są spełnione w zakresie
DEKLARACJI** — `list` zwraca stan **zadeklarowany** przez inne sesje, bez
historii rozmowy.

**Kwalifikator „w zakresie deklaracji" jest częścią twierdzenia, nie ozdobą.**
Drugi człon działa wyłącznie dla sesji, które **się zarejestrowały**. Sesja
niezarejestrowana jest dla rejestru niewidzialna, a nic rejestracji nie wymusza.
To wystarcza do uznania `QR-B` za wykonane, bo mechanizm był wybierany świadomie
jako rejestr deklaracji, a egzekwowanie przypisano do `QR-C`/`QR-D`/`QR-E`.

**`REGISTRY EXISTS` NIE ZNACZY `SESJE SIĘ REJESTRUJĄ`.** To ta sama klasa co
`SOURCE VERSIONED = YES` przy Layer 1: nic nie wymusza rejestracji i nic nie
sprawdza, czy wpis odpowiada rzeczywistości. To rejestr **deklaracji**, nie
detektor faktów.

**Pusty rejestr ani brak wiersza `WRITE` NIE JEST dowodem, że nikt nie pisze.**
`CLAUDE.md` punkt 3 nadal wymaga **dwóch osobnych pytań** do operatora, a nocny
writer na hostingu nie ma ani sesji, ani repozytorium i nigdy się tu nie pojawi.

Poza zakresem QR-B, jawnie: wykrywanie kolizji i nieaktualnej bazy (`QR-C`),
ownership taska dla kontrolowanych zapisów (`QR-D`), kontrola review (`QR-E`).

### Zakres dowodu na „wszystkie worktree"

Współdzielenie przez `git common-dir` — w tym worktree w **detached HEAD** —
jest potwierdzone **testem** w repozytorium tymczasowym z trzema worktree,
a nie pomiarem na stacji. Powód jest faktyczny: `2026-08-29` prawdziwe repo ma
**jeden** worktree, więc nie ma na nim czego porównywać.

> **Rozjazd odnotowany, NIEROZSTRZYGANY tym wpisem:** sekcja `E` mówi o `5`
> worktree (`2026-08-26`), a `docs/06` `F-1` opisuje cztery z własną warstwą
> `settings.local.json`. `git worktree list` zwraca dziś wyłącznie `SolarLi`,
> `.git/worktrees` nie istnieje. Dotyczy to zapisów `QR-A` i `F-1`, nie
> statusu `QR-B`. **Nie poprawiać tego przy okazji innej pracy.**

**Konsekwencja dla samego `QR-B`, nie tylko dla `QR-A`: worktree ≠ klon.**
Wspólny rejestr wymaga worktree **tego samego repozytorium**. Osobny klon ma
własny katalog Gita, więc i własny, **oddzielny** rejestr. Jeżeli brakujące
kopie robocze wrócą jako klony zamiast worktree, rejestr po cichu się podzieli
dokładnie tam, gdzie koordynacja jest potrzebna — a `list` nie powie o tym ani
słowa, bo w swoim katalogu zobaczy komplet.

**Utrata katalogu Gita = utrata całego stanu koordynacji**, po cichu i bez śladu
w historii. Świeży klon zaczyna od pustego rejestru.

**`QR-B` nie odhacza żadnego punktu z `CLAUDE.md` 9a.** Punkty `4`, `5` i `6`
należą do `QR-D` i `QR-E`.

Nagłówek skryptu odrzucał tę lokalizację jako writer-lock, argumentując
produkcyjnym writerem bez sesji i bez repozytorium. **Po redefinicji `QR-D`
(`2026-08-31`) ten argument nie opisuje już jego zakresu** — produkcyjny writer
należy do `F-RJC`, a wszyscy aktorzy `QR-D` mają sesję i repozytorium. Nagłówki
`scripts/registry/*.sh` nadal niosą stare uzasadnienie; ich wyrównanie jest
osobną pozycją. Nośnika `QR-D` to nie przesądza.

---

## G. Stale-base + collision guard — QR-C

`zweryfikowano: 2026-08-31` — stempel dotyczy **lokalnego narzędzia i repo**,
nie bazy ani hostingu (oba `BLOCKED`, patrz sekcja A).

Pierwszy konsument rejestru z `QR-B`. Do `QR-C` pole `approved_base` było
zapisywane i **przez nikogo nieczytane** — zmierzone greppem po całym repo:
zero wywołań `git merge-base --is-ancestor` poza artefaktem retro-audytu.

Źródło: `scripts/registry/task_guard.sh` (nowy), zmiana w
`scripts/registry/task_registry.sh` (`FORMAT 2` + gramatyka ścieżkowa),
`tests/task_guard_test.sh` (nowy), `tests/task_registry_test.sh` (rozszerzony).

### Status

```
SOURCE VERSIONED       YES      scripts/registry/task_guard.sh
                                scripts/registry/task_registry.sh
                                tests/task_guard_test.sh
                                tests/task_registry_test.sh

INSTALLED LOCAL        PARTIAL  katalog rejestru istnieje i dziala;
                                `canonical_ref` zainicjalizowany 2026-08-30.
                                PARTIAL, bo `canonical_ref` jest plikiem
                                RECZNYM w katalogu Gita — nie ma instalatora
                                i nie powstaje sam. Swiezy klon zaczyna
                                BEZ niego, a guard wtedy ODMAWIA (fail-closed)

ACTIVE LOCAL — os definiuje ten wiersz jako "czy jest faktycznie wywolywana
przez narzedzie". Guarda NIE WYWOLUJE nic i — w odroznieniu od QR-B — zaden
plik sterujacy nawet nie KAZE go wolac:
  CLAUDE.md punkt 2    NO       pre-flight wymaga `list` i `register`,
                                NIE wymaga `task_guard.sh check`
  SKILL.md             NO       zero trafien na `task_guard` w calym pliku.
                                Slowo `guard` wystepuje DWA razy, ale w sensie
                                ogolnym ("usuniecie kodu, guardu, walidacji") —
                                zadne z nich nie jest obowiazkiem wywolania.
                                Wczesniejszy zapis mowil "zero trafien na
                                `guard`" i byl PO PROSTU NIEPRAWDZIWY: wniosek
                                sie nie zmienia, ale pomiar podany na jego
                                poparcie nie odtwarzal sie
                                (to ta sama luka co przy QR-B)
  hook / automat       NO       swiadomie — patrz "Czego QR-C NIE daje"
  status zbiorczy      NO       nie `PARTIAL`: przy QR-B jeden czlon byl
                                `YES` (obowiazek zapisany w CLAUDE.md).
                                Tutaj KAZDY czlon jest `NO`, wiec `PARTIAL`
                                byloby zawyzeniem

TESTED                 YES      sh tests/task_guard_test.sh          -> PASS
                                sh tests/task_registry_test.sh       -> PASS
                                POWLOKA=dash oba                     -> PASS
                                regresja Layer 1 i --verify           -> PASS
                                (`zweryfikowano: 2026-08-31`)
                                STEMPEL OBEJMUJE sceny T-B1h..T-B1l —
                                przebieg z 2026-08-30 powstal PRZED nimi,
                                wiec nie mogl ich certyfikowac. Data jest
                                tu trescia, nie formalnoscia: caly rezim
                                dowodowy tego pliku stoi na tym, ze
                                `zweryfikowano:` wskazuje przebieg, ktory
                                FAKTYCZNIE objal opisywana tresc
                                Liczby asercji swiadomie NIE zapisujemy —
                                ta sama decyzja co przy QR-A i QR-B

FINAL REVIEW           PASS     code, test, architecture, security —
                                2026-08-30/31. Dotyczy TRESCI narzedzia
                                i zapisu statusu, NIE stanu koordynacji
                                miedzy sesjami.

                                PRZEBIEGU RUND TU NIE ZAPISUJEMY — wiersz
                                opowiadajacy wlasna historie review powstaje
                                przed koncem ostatniej rundy, wiec starzeje sie
                                z kazda nastepna. Ta sama decyzja co w §F przy
                                QR-B; poprzednia wersja tego wiersza ja porzucila
                                i natychmiast sie na tym przewrocila, orzekajac
                                o "trzeciej rundzie", ktora wlasnie trwala.
                                Przebieg zyje w tresci commita.

                                `security-reviewer` ZOSTAL uruchomiony i jest
                                to WLASNA DECYZJA prowadzacego, NIE wymog
                                macierzy: `CLAUDE.md` punkt 5 zada go dla
                                plikow sterujacych AI, a `scripts/registry/`,
                                `tests/`, `docs/00` i `docs/06` na tej liscie
                                NIE SA. Powodem uruchomienia bylo utwardzanie
                                sciezki podatnej na wstrzykniecie polecenia.
                                Decyzja sie oplacila: znalazl pozycje, ktorej
                                pozostali trzej nie mieli powodu szukac —
                                recepta `R1` podpowiadala operatorowi
                                polecenie SAMO-ZATWIERDZAJACE baze.

                                ZAKRES DOWODU — co ten wiersz obejmuje,
                                a czego NIE:

                                OBEJMUJE: kazdy z czterech reviewerow widzial
                                komplet szesciu plikow. Brak regresji
                                w porownywaniu sciezek potwierdzily DWA
                                niezalezne pomiary — code-review 20
                                scenariuszami pod `sh` i `dash`, test-review
                                mutacjami na kopii. NIE jest to potwierdzenie
                                "wszystkich trzech": architecture-review tej
                                wlasnosci nie mierzyl i nie mial takiego
                                mandatu.

                                NIE OBEJMUJE: poprawki wykonane po OSTATNIEJ
                                rundzie review nie maja opinii reviewera.
                                Ich pokryciem sa testy (mutacje zmierzone
                                przez prowadzacego) i lint. Limit dwoch cykli
                                poprawek jest regula `SKILL.md` sekcja 8.

                                RUNDA 2026-08-31 (QR-C FINAL RECOVERY) —
                                osobna sesja, wlasne dwa cykle. Wszyscy
                                czterej reviewerzy widzieli poprawke
                                `R1 BASE_JEST_REFEM` wraz ze scenami
                                T-B1h..T-B1l. Zdanie "poprawki po ostatniej
                                rundzie nie maja opinii reviewera" opisuje
                                wiec stan SPRZED tej rundy i NIE dotyczy
                                domkniecia hex-refa. Zapisane wprost, bo
                                pozostawione bez kwalifikatora bylo juz
                                nieprawdziwe w chwili commita.

                                ZNALEZIONE PRZEZ REVIEW I NAPRAWIONE:
                                (runda 2026-08-31) komentarz DYSKRYMINATORA
                                opisywal mechanizm NIEPRAWDZIWIE — hex spoza
                                repozytorium nie zwraca pustki, tylko echuje
                                argument kodem 128, wiec oslona
                                `|| _base_ref=""` jest NOSNA, a nie
                                redundantna; pomoc guarda twierdzila
                                "R1 approved_base rozwiazuje sie do commita",
                                choc galaz hex WLASNIE sie rozwiazuje i mimo
                                to jest blokowana; naglowek
                                `sprawdz_object_id` przedstawial sie jako
                                cala kontrola zakotwiczenia, choc jest jej
                                POLOWA; stemple `zweryfikowano:` byly o dobe
                                starsze niz opisywana tresc.
                                (rundy wczesniejsze) recepta `R1` podpowiadala
                                `--approved-base $(git rev-parse HEAD)`,
                                czyli polecenie zakotwiczajace jako
                                "zatwierdzona" baze, na ktorej worker akurat
                                stoi — po jego wykonaniu R1 i R2 milkna
                                na zawsze BEZ zatwierdzenia koordynatora;
                                wartosc z rejestru trafiala w srodek `$( )`
                                w recepcie przeznaczonej do WYKONANIA;
                                ostrzezenie o martwocie R3 znikalo przy
                                `canonical_ref` w postaci `refs/heads/<galaz>`;
                                `NONE`/`None` przechodzilo jako sciezka
                                i dawalo falszywa kolizje na slowie `none`;
                                oslona `tr` cwiczyla 2 litery z 26 i pomijala
                                drugi kierunek uzywany przez `sprawdz_id`.

                                POKRYCIE TESTOWE UZUPELNIONE: `element()`
                                (oryginalna pisownia oraz indeks > 1),
                                `bezpieczny()` na OBU strumieniach osobno,
                                odczyt wpisu z CRLF, `none` w kazdej pisowni,
                                `w_recepcie()` w obu kierunkach (placeholder
                                dla ladunku ORAZ echo dla wartosci czystej),
                                gałąź `refs/heads/<galaz>` ostrzezenia R3,
                                oraz negatywne asercje na samo-zatwierdzenie
                                w recepcie `R1`.

                                KAZDA z tych pozycji byla wczesniej
                                NIEPOKRYTA, co zmierzono MUTACJAMI: przed
                                dopisaniem scen kazda mutacja przechodzila
                                harness bez ani jednego FAIL, po dopisaniu
                                kazda jest lapana. To jedyny dowod pokrycia,
                                ktory tu uznajemy — liczba asercji nim NIE
                                JEST i dlatego jej nie zapisujemy.
```

> **Tabela opisuje stan, który utrwala commit niosący ten wpis.** Przed tym
> commitem `FINAL REVIEW` nie ma desygnatu — tak samo jak przy `QR-A` i `QR-B`.

**Stan zapisu — dwie osie, nie mieszać** (`CLAUDE.md` §9):

```
implementacja QR-C   commit 530372c880f7a3ce9291d014956ad6337ecbff22
wpis statusowy (§G)  TEN SAM commit — docs/00 i docs/06 sa jego czescia
PUSHED               pomiar 2026-08-31: HEAD galezi feat/allegro-v2-322024
                     ORAZ upstream origin/feat/allegro-v2-322024 wskazywaly
                     530372c
NIE MERGED           pomiar 2026-08-31: 530372c nie byl przodkiem zadnej
                     innej galezi
DEPLOYED             NIE DOTYCZY — scripts/registry/, tests/ i docs/ sa na
                     liscie wykluczen deployu w docs/06. To REGULA wykluczenia,
                     NIE pomiar hostingu
```

Pomiar `PUSHED` i `NIE MERGED`: `git rev-parse HEAD` oraz `@{u}` dawały tę samą
wartość, a `git branch -a --contains 530372c` zwracał wyłącznie
`feat/allegro-v2-322024` i jej ref zdalny.

`MERGED` i `DEPLOYED` **nie wynikają z `PUSHED`** — `CLAUDE.md` §9 mówi wprost,
że to niezależne osie, a nie drabina.

Obie osie są tu **zgodne**, co jest różnicą wobec `QR-B`, gdzie implementacja
była już `PUSHED`, a wpis nie: tam rozjazd był realny, tu jeden commit niesie
oba.

**Korekta rozjazdu — zapis historyczny.** Wersja §G zawarta w `530372c`
orzekała o obu osiach `LOCAL, NIEZACOMMITOWANA`, co ten sam commit
natychmiast unieważnił: `docs/00` i `docs/06` były jego częścią. Blok powyżej
zdejmuje ten rozjazd i **celowo nie orzeka o stanie zapisu samego siebie** —
zdanie o własnym commicie starzeje się w chwili tego commita, co było dokładną
przyczyną tamtego rozjazdu.

### Model stale-base — cztery reguły, żadna nie porównuje na równość

```
R1  BASE_NIEZAKOTWICZONY  approved_base nie ma POSTACI identyfikatora commita
R1  BASE_JEST_REFEM       approved_base ma postac hex, ale JEST NAZWA REFA
R1  BASE_UNKNOWN          approved_base nie rozwiazuje sie do commita
R2  BASE_REWRITTEN        approved_base NIE jest przodkiem HEAD
R3  BASE_STALE            canonical_ref NIE jest przodkiem HEAD
R4  BRANCH_DRIFT          faktyczna galaz != zadeklarowana (albo DETACHED)
```

**Kontrola postaci `approved_base` NIE jest formalnością — bez niej `R2` nie
mierzy niczego.** Zmierzone w review: `--approved-base master` oraz
`--approved-base HEAD` dawały `R1/R2 OK` po dowolnej liczbie kolejnych
commitów, bo ruchomy ref rozwiązuje się za każdym razem na nowo, a pytanie
„czy `X` jest przodkiem `X`" jest tautologią. `HEAD` jest przy tym najbardziej
naturalną rzeczą do wpisania w pre-flight, więc nie chodzi o złośliwość.
Guard wymaga identyfikatora obiektu (`7`–`40` znaków hex) i drukuje
**zadeklarowaną** wartość obok rozwiązanej — sam rozwiązany SHA czytał się
jak dowód, że zatwierdzono konkretny commit.

**Sama postać hex NIE wystarcza — i to była dziura, nie doprecyzowanie.**
Gałąź albo tag o nazwie złożonej z samych znaków hex (`deadbeef`) przechodził
kontrolę postaci, a `rev-parse` rozwiązywał wtedy **ref**, nie obiekt — czyli
dokładnie ta sama tautologia `R2`, przed którą broni akapit wyżej, tyle że
w przebraniu. **Skutek zmierzony był szerszy niż sam `R2`:** przy `canonical_ref`
wskazującym gałąź roboczą (a więc gdy `R3` jest martwe) taki wpis zostawiał
`R1`, `R2`, `R3` **i** `R4` przechodzące bez końca — gałąź przesuwana kolejnymi
commitami, a guard za każdym razem `BRAK PRZESZKOD` kodem `0`, rozwiązując
„zatwierdzoną bazę" na inny commit.

Domknięte `2026-08-31` (`R1 BASE_JEST_REFEM`): guard odrzuca wartość, dla której
`git rev-parse --symbolic-full-name` **zakończone kodem `0`** zwraca niepusty
wynik — ta komenda daje pustkę dla wartości rozwiązującej się do obiektu
i pełną ścieżkę `refs/…` dla każdej nazwy refa. **Nie wnosi to nowej
zależności** — guard używa tej samej komendy przy `canonical_ref`. Tag jest
objęty tak samo jak gałąź (`refs/tags/…`), a nazwa **ambiwalentna** (gałąź
nazwana dokładnie jak skrócony SHA) jest blokowana świadomie: nie zakotwicza
jednoznacznie, a `rev-parse` i tak przedkłada nad nią ref.

**Zastrzeżenie o kodzie wyjścia jest częścią mechanizmu, nie ostrożnością
redakcyjną.** Zmierzone: dla wartości hex, która nie jest w repo ani refem,
ani obiektem, komenda kończy się kodem `128` i **echuje argument na stdout**
(`abcdefabcdef` → `rc=128`, `stdout=[abcdefabcdef]`). Osłona `|| _base_ref=""`
w guardzie jest więc **nośna, nie redundantna**: bez niej taka wartość
dostałaby klasę `BASE_JEST_REFEM` zamiast `BASE_UNKNOWN` — kierunek pozostałby
fail-closed, ale komunikat kłamałby. Pilnuje tego scena `T-B1l`. Wyjątek
bez wpływu na werdykt: wartość o **dokładnie** `40` znakach hex ma kształt
pełnego SHA-1, więc kończy się kodem `0` z pustym wynikiem nawet dla obiektu
nieistniejącego — i tak trafia w `BASE_UNKNOWN` przy `^{commit}`.

Pokrycie zmierzone **mutacją**, nie liczbą asercji: po neutralizacji tej jednej
kontroli sceny `T-B1h`/`T-B1i`/`T-B1j` zawodzą, a `T-B1i` wraca dokładnie
kodem `0` — czyli odtwarza stan sprzed poprawki. Kontrole pozytywne (`T-B1k`:
ten sam commit podany jako pełny i skrócony SHA) przechodzą w obu wariantach,
więc sceny rozróżniają **ref od commita**, a nie „blokuje wszystko".
`T-B1l` pilnuje, że hex spoza repozytorium nadal jest `BASE_UNKNOWN`,
a nie został przejęty przez nową klasę.

`task_registry.sh` nadal **przyjmie** `--approved-base master`. Powód **nie
jest** taki, że kosztowałoby to kolejne podbicie `FORMAT` — `approved_base`
od `QR-B` jest udokumentowany jako „zatwierdzony commit bazowy", więc kontrola
postaci egzekwowałaby **istniejący** kontrakt, a nie zmieniała go. Ten argument
przenosił się błędnie z pola `scope`, gdzie zmieniło się **znaczenie**.

Prawdziwy powód: rejestr jest **generycznym magazynem deklaracji**, nie
właścicielem polityki konsumenta. „Musi być zakotwiczonym identyfikatorem
obiektu" to wymóg kontroli stale-base, a nie własność pola — inny przyszły
konsument może legalnie przyjmować tag albo gałąź. Obowiązuje wzorzec przyjęty
dla `format: 1`: rejestr zapisuje, **konsument odmawia**.

> **Cena, której nie wolno przemilczeć.** `register` jest **obowiązkowy**
> (`CLAUDE.md` punkt 2), a `check` nie jest wymagany przez nic
> (`ACTIVE LOCAL = NO`). Kontrola stoi więc w punkcie, w którym sesja
> najprawdopodobniej **nigdy nie spojrzy**, zamiast w tym jedynym, przez który
> przechodzi na pewno. Do tego `list` **nie oznacza** takiego wpisu jako
> niespójnego — inaczej niż przy złej gramatyce `scope` — więc jedyne
> obowiązkowe narzędzie nie pokaże tego problemu nigdy. Pozycja otwarta
> w `docs/06`; waga **nie jest** niska.

**Brak fałszywych alarmów od własnych commitów jest tu konstrukcyjny, nie
wynikiem strojenia.** Żadna reguła nie porównuje `approved_base` z `HEAD` na
równość — a porównanie na równość było jedynym źródłem tej klasy błędu. Własny
commit tylko wydłuża `HEAD` w przód i nigdy nie zrywa relacji „jest przodkiem".

`R3` istnieje dlatego, że `R2` z definicji nie wykryje układu
**canonical `A→B`, worker `A→W`**: commit `A` nadal jest przodkiem `W`, więc
`R2` milczy, a worker pracuje na nieaktualnej bazie. Pokryte testem.

`canonical_ref` jest **daną wejściową, nie domysłem**. Repo ma `main`,
`origin/main` oraz kilkanaście gałęzi lokalnych, a `docs/06` (sekcja `QR-I`)
wskazuje `feat/allegro-v2-322024` i **w tym samym akapicie nazywa tę nazwę
mylącą**. Każdy wybór „po nazwie" byłby zgadywaniem, więc brak pliku
`canonical_ref` jest **odmową**, nie wartością domyślną.

> Dokładnej liczby gałęzi świadomie tu **nie zapisujemy**: zestarzeje się przy
> pierwszym `git branch -d`, a nikt tego nie zauważy. Argument nie zależy od
> liczby, tylko od tego, że kandydatów jest wielu i żaden nie wygrywa nazwą.

Plik żyje w katalogu Gita, więc **dzieli los całego rejestru**: utrata `.git`
kasuje go bez śladu w historii, a jedynym miejscem, z którego da się odtworzyć
jego treść, jest `docs/06` sekcja `QR-I`. To nie to samo co „świeży klon
startuje bez niego" — tam brak jest widoczny i fail-closed, tu chodzi
o odtworzenie **właściwej wartości**.

### Model kolizji

Aktywność wprost ze słownika `QR-B`: `CLAIMED` / `RUNNING` / `PAUSED` blokują
(`PAUSED` **musi** — inaczej wstrzymany task traci zakres), `RELEASED` nie.

Porównanie liczone na **sumie** `scope ∪ shared_files` obu wpisów. Suma jest
nadzbiorem trzech osobnych reguł (`scope×scope`, `scope×shared`,
`shared×shared`), a dodatkowo łapie wpis **niepoprawny**, który wsadził plik
z listy `CLAUDE.md` 1a do `scope` — trzy osobne reguły właśnie ten przypadek
by przepuściły.

Prefiks jest **katalogowy, nie tekstowy**: `cron` koliduje z `cron/x.php`, ale
`cron/x.php` nie koliduje z `cron/x.php.bak`, a `cron` nie koliduje
z `cronjobs/y.php`.

Porównanie ścieżek jest **nieczułe na wielkość liter**. Stacja jest windowsowa,
więc `Docs/x.md` i `docs/x.md` to jeden plik — bez tej normalizacji dwa taski
deklarujące go różną pisownią dostawały „zakres rozłączny". Cena: na systemie
plików rozróżniającym wielkość liter guard zgłosi kolizję, której nie ma.
Kierunek wybrany świadomie — nadmiarowa blokada jest odwracalna rozmową,
przeoczona kolizja na wspólnym pliku nie jest.

Normalizacja idzie **raz na całą listę**, nie na każdą porównywaną parę.
Pierwsza wersja forkowała `tr` w najgłębszej pętli i review to zmierzył:
`6` wpisów × `12` ścieżek szło **167 s**. Narzędzie, którego nic nie wymusza,
a które chodzi minuty, po prostu nie byłoby wołane — ryzyko **adopcyjne**,
nie poprawnościowe, ale ze skutkiem takim samym: `QR-C` odhaczone jako
wykonane i martwe. Po poprawce ten sam scenariusz: **14 s**, czyli szybciej
także niż stan sprzed wprowadzenia nieczułości na wielkość liter (`36 s`).

**Przyczyna, dla której `14 s` jest szybsze od `36 s`, NIE ZOSTAŁA ustalona.**
Wcześniejsze brzmienie tłumaczyło to tym, że „porównanie prefiksów nie forkuje
już wcale" — a to nie jest wyjaśnienie: wariant `36 s` nie miał `tr` w ogóle,
więc też nie forkował. Zdanie usunięte, bo pozorne wyjaśnienie jest gorsze
niż jego brak.

**Te trzy liczby są pomiarem JEDNORAZOWYM i celowo nie noszą stempla
`zweryfikowano:`.** Nic w repo ich nie odtwarza — harness nie mierzy czasu.
Skoro całe uzasadnienie przepisania było **adopcyjne** („narzędzie chodzące
minuty nie będzie wołane"), regresja wydajności jest tu regresją funkcjonalną
i jest dziś **niewykrywalna**. Pozycja otwarta w `docs/06`.

**Wspólny `worktree` blokuje, gdy CO NAJMNIEJ JEDNA strona jest `WRITE`;
ta sama `branch` tylko ostrzega.** To jest świadome zawężenie: `docs/06` mówi
o kolizji **zakresu**, a gałąź zakresem nie jest. Wspólny worktree to natomiast
wspólne drzewo robocze, indeks i `HEAD` — kolizja **nośnika**, niezależna od
rozłączności zakresów.

> **Zmienione `2026-09-01` decyzją operatora.** Poprzednie brzmienie —
> "Ten sam `worktree` blokuje", bez warunku na tryb — zostało
> **zastąpione, a nie doprecyzowane**: przy dwóch sesjach `READ-ONLY` blokady
> **nie ma**. Powód: wspólny indeks i `HEAD` stają się zagrożeniem dopiero
> wtedy, gdy co najmniej jedna strona **może pisać**; dwie sesje czytające
> nie mają sobie czego zabrać. Pełna macierz:
>
> ```
> READ-ONLY + READ-ONLY   PASS
> WRITE     + READ-ONLY   DENY
> READ-ONLY + WRITE       DENY
> WRITE     + WRITE       DENY
> ```
>
> Reguła obowiązuje **tak samo** w `task_registry.sh` i w `task_guard.sh`;
> rozjazd między nimi znaczyłby, że ścieżka OBOWIĄZKOWA (`register`/`update`)
> jest słabsza niż ścieżka, której nie wymusza nic.

> **Asymetria, którą trzeba znać: `branch` jest mierzony, `worktree` nie.**
> `R4` konfrontuje gałąź z rzeczywistością (`git symbolic-ref`), natomiast
> reguła `K WORKTREE` porównuje **dwa zadeklarowane łańcuchy tekstu** — bez
> słownika nazw i bez pomiaru. Literówka (`wt2` vs `wt-2`) po cichu wyłącza
> jedyną twardą blokadę chroniącą przed wspólnym indeksem i `HEAD`.
> Automatycznego wyprowadzenia krótkiej nazwy świadomie nie robimy: konwencja
> jest ludzka (`allegro-v2` dla katalogu `SolarLi`), więc kod musiałby ją
> zgadywać. Zdanie wyżej o „wspólnym drzewie roboczym" opisuje **rzeczywistość,
> której reguła nie mierzy** — to ta sama klasa przeszacowania, co
> `REGISTRY EXISTS ≠ SESJE SIĘ REJESTRUJĄ` w sekcji `F`.

### FORMAT 2 — dlaczego był konieczny

Porównanie zakresów wymaga, żeby `scope` był danymi, a nie prozą. To **zmiana
znaczenia pola**, a polityka zapisana w nagłówku `QR-B` wymaga wtedy podbicia
`FORMAT`. Nie obeszliśmy jej.

Odczyt akceptuje `1` i `2`, więc **starych wpisów nie trzeba kasować**, żeby
narzędzie ruszyło.

**Zawężenie `format: 2` o słowo zarezerwowane `none` (każda pisownia) NIE
wymagało `FORMAT 3`** — i powód jest mocniejszy niż „to tylko doprecyzowanie".
Doprecyzowaniem to nie jest: literałem alternatywy było `none` małymi literami,
a `NONE` było wg gramatyki **legalną ścieżką**, więc zbiór akceptowanych
wartości faktycznie się skurczył. To jest zmiana kontraktu, tyle że
mikroskopijna i fail-closed.

Właściwy powód: **w chwili zawężania `format: 2` nie był jeszcze
zacommitowany ani wydany.** Cały `QR-C` był wtedy lokalny, więc poza tą stacją
nie istniał ani jeden wpis `format: 2`, a wszystkie wpisy w rejestrze stacji
używały `none` małymi literami (zmierzone). Zawężenie formatu **przed jego
pierwszym wydaniem** nie jest zdarzeniem kompatybilnościowym — nie było czego
zepsuć. Gdyby `format: 2` był wtedy już wydany, ta sama zmiana wymagałaby
`FORMAT 3`.

**Od `530372c` `format: 2` JEST wydany.** Ten akapit uzasadnia decyzję podjętą
wcześniej i **nie jest zgodą na kolejne zawężenie bez podbicia `FORMAT`** —
warunek, na którym stał, przestał obowiązywać wraz z tym commitem.

> **`format: 1` to nie tylko wpisy stare — gałęzie sprzed QR-C nadal takie
> PRODUKUJĄ.** Dane rejestru są wspólne dla wszystkich worktree, ale skrypt
> żyje per gałąź. Dopóki QR-C nie jest wszędzie, każda sesja spoza tej gałęzi
> rejestruje **nowy** wpis `format: 1`, a guard zablokuje go, jeśli jest
> aktywny — i każe „zmigrować", czego autor ze swojej gałęzi zrobić nie może.
> `SolarLi-readonly` w detached HEAD **nigdy nie dostanie nowszego skryptu
> przez merge**. Ryzyko jest dziś zerowe (jeden worktree), ale strukturalne.
>
> **Koszt lustrzany, po stronie starej gałęzi:** sesja ze starym skryptem
> zobaczy każdy wpis `format: 2` jako `?NIEOBSLUGIWANY-FORMAT`, a `list`
> wyjdzie kodem `1` — czyli pre-flightowy krok z `CLAUDE.md` punkt 2 „zawiedzie".
> **To NIE jest uszkodzony rejestr, tylko negocjacja wersji.** Odzysk jest
> wbudowany: nazwa pliku w takim wierszu **jest** `task_id`, a `show` używa
> `cat` bez parsowania, więc odczyt pojedynczego wpisu działa mimo rozjazdu.
> Bez tego zdania pierwsza sesja, która to zobaczy, zacznie „naprawiać" rejestr.

Kwalifikacja legacy (decyzja operatora z `2026-08-30`).
**Ta tabela dotyczy wpisów CUDZYCH:**

```
format 1 + RELEASED                   IGNORE — nie rosci sobie zakresu
format 1 + CLAIMED/RUNNING/PAUSED     BLOCK  — opisowego scope nie da sie
                                              bezpiecznie porownac
malformed / status nierozpoznany      BLOCK  — fail-closed
```

**Dla wpisu WŁASNEGO reguła jest węższa i bezwarunkowa: `format: 1` blokuje
NIEZALEŻNIE od statusu**, także `RELEASED`. Powód: bez porównywalnego
**własnego** zakresu cała reguła `K` jest bezprzedmiotowa — nie ma czego
zestawiać z cudzymi wpisami. Zapisane wprost, bo sama tabela wyżej czytana
w oderwaniu sugeruje wniosek odwrotny (`format 1 + RELEASED → IGNORE`)
i sesja nie zrozumiałaby odmowy dla własnego, zwolnionego wpisu.

`update` migruje wpis do `2` i wtedy wymusza gramatykę — cicha migracja
zapisałaby jako „porównywalne" coś, czego porównać nie umiemy.

### Czego QR-C NIE daje

**`GUARD EXISTS` NIE ZNACZY `SESJE GO WOŁAJĄ`.** To ta sama klasa co
`SOURCE VERSIONED = YES` przy Layer 1 i `REGISTRY EXISTS` przy `QR-B`. Tutaj
jest nawet słabiej: `QR-B` miał przynajmniej obowiązek zapisany w `CLAUDE.md`
punkt 2, a `QR-C` nie ma **żadnego** — dopisanie go to zmiana pliku sterującego
AI, czyli osobna bramka i obaj reviewerzy. Pozycja otwarta w `docs/06`.

**`check = 0` NIE DOWODZI, że nikt nie edytuje pliku** — dowodzi, że nikt tego
nie **zadeklarował**. Guard wypisuje ten caveat przy każdym przebiegu
zakończonym powodzeniem, wzorem `caveat_mode` z `QR-B`.

~~**Reguła `K` NIE CZYTA pola `mode`.**~~ — **ZAMKNIĘTE `2026-09-01`
przez `QR-D`.** Reguła `K` czyta `mode` od tej zmiany: kolizję **zakresu**
tworzy wyłącznie para `WRITE` ↔ `WRITE`, więc dwa taski `READ-ONLY` na tym
samym pliku **przechodzą** — zgodnie z `CLAUDE.md` punkt 3. Nadmiarowość
wobec kontraktu, nazwana tu przy `QR-C`, przestała istnieć.

Nierozpoznany albo pusty `mode` aktywnego wpisu **nadal liczy się jak
kolidujący**: zawężenie dotyczy wyłącznie wartości ROZPOZNANEJ, a `UNKNOWN`
pozostaje fail-closed — po obu stronach porównania, także dla wpisu WŁASNEGO.

**`check` drukuje ścieżki absolutne** — katalog rejestru przy każdym przebiegu,
a `Popraw plik: …` przy błędzie `canonical_ref`. Na koncie, gdzie repo leży
pod katalogiem domowym, wycieka też nazwa użytkownika. **Nie jest to regresja** —
`list` z `QR-B` robi to samo — ale `check` jest **nową** powierzchnią wyjścia,
przeznaczoną do wklejania do handoffu, więc obowiązuje przy niej redakcja
z `CLAUDE.md` 1b.

**`R3` jest dziś kontrolą martwą.** `canonical_ref` wskazuje
`feat/allegro-v2-322024`, czyli gałąź, na której toczy się praca — wtedy
canonical przesuwa się z każdym commitem i `R3` nie może zawieść. Guard mówi to
głośno przy każdym przebiegu. Treść `R3` pojawi się dopiero w układzie
`canonical → osobny worker`, a reguła procesu „w worktree bazy kanonicznej się
nie implementuje" jest w `docs/06` jawnie **nierozstrzygnięta**. Dlatego guard
**ostrzega, a nie blokuje** — blokowałby regułę, której projekt nie przyjął.

**Guard nie wykonuje `git fetch`.** Przy `canonical_ref` będącym refem
remote-tracking widzi stan z ostatniego fetchu i ostrzega o tym.

**Gramatyka ścieżkowa jest kontrolą składniową i ma nazwaną granicę.**
Zmierzone `2026-08-30` na wartościach z prawdziwego rejestru: wszystkie trzy
wpisy sprzed `QR-C` są odrzucane (niosą nawias, średnik albo dwukropek), ale
proza złożona z **samych gołych słów** przechodzi jako lista ścieżek — bo `cron`
i `lib` są poprawnymi ścieżkami jednosegmentowymi i muszą nimi być.
Heurystyki odróżniającej „słowo" od „nazwy pliku" świadomie nie dokładamy —
każda byłaby arbitralna, a sprawdzanie istnienia ścieżki odbierałoby taskowi
prawo do deklarowania pliku, który dopiero powstanie.

**Dwa twierdzenia, których nie wolno skleić** — bo tylko pierwsze jest prawdziwe:

```
o PARSOWANIU podanych slow   fail-closed. "nie ruszam cron/" zostanie
                             odczytane jako roszczenie do `nie`, `ruszam`
                             ORAZ `cron/` — wiec za duzo, nie za malo
o DEKLARACJI jako calosci    BRAK JAKIEJKOLWIEK GWARANCJI. Proza w rodzaju
                             "generator v2" nie zawiera zadnego tokenu
                             pokrywajacego `cron/allegro_generate_offer_v2.php`,
                             wiec kolidujacy task PRZEJDZIE
```

Drugi wiersz nie jest wadą gramatyki — to granica modelu **deklaracyjnego**,
nazwana już niżej („`scope` jest DEKLARACJĄ, nie pomiarem"). Ale zestawienie
obu zdań w jednym akapicie sugerowałoby gwarancję mocniejszą, niż istnieje.

Poza zakresem, jawnie: ownership taska dla kontrolowanych zapisów (`QR-D`),
kontrola review (`QR-E`), Layer 1 (nietknięty — regresja `118/0/1 SKIP`
i `--verify` PASS).

### Zakres dowodu

Wielo-worktree i detached HEAD są potwierdzone **testem w repozytorium
tymczasowym z trzema worktree**, nie pomiarem na stacji — `2026-08-30`
prawdziwe repo ma nadal **jeden** worktree. To ten sam zakres dowodu co
przy `QR-B` i ten sam odnotowany rozjazd z sekcją `E` (`5` worktree,
`2026-08-26`), **nierozstrzygany tym wpisem**.

---

## H. Task Ownership dla kontrolowanych zapisów — QR-D

`zweryfikowano: 2026-09-01` — stempel dotyczy **lokalnego narzędzia i repo**,
nie bazy ani hostingu (oba `BLOCKED`, patrz sekcja A).

Pierwszy mechanizm, który **ODMAWIA na ścieżce OBOWIĄZKOWEJ**. `QR-B` zapisywał
i nigdy nie odmawiał; `QR-C` odmawiał, ale nic nie wymagało jego wywołania.
`register` i `update` są wymagane przez `CLAUDE.md` punkt 2 — i to one odmawiają.

### Status

```
SOURCE VERSIONED       YES      scripts/registry/task_registry.sh
                                scripts/registry/task_guard.sh
                                tests/task_registry_test.sh
                                tests/task_guard_test.sh

INSTALLED LOCAL        PARTIAL  jak QR-C — katalog rejestru dziala,
                                `canonical_ref` pozostaje plikiem RECZNYM

ACTIVE LOCAL — dwa punkty wejscia o ROZNYM dowodzie:
  CLAUDE.md punkt 2    YES      `register` jest OBOWIAZKOWY i to ON odmawia.
                                To jest roznica klasy wobec QR-C, gdzie
                                odmawial guard, ktorego nic nie wolalo
  SKILL.md             NO       nadal ZERO trafien na rejestr — otwarta
                                pozycja odziedziczona po QR-B
  status zbiorczy      PARTIAL  regula 3 osi LOCAL TOOLING: nie mocniejszy
                                niz najslabszy czlon. NIE `YES` — nikt nie
                                mierzy, czy sesje sie rejestruja

TESTED                 YES      rejestr 333/0, guard 216/0, sekwencyjnie
                                Layer 1 bez regresji, --verify rc=0
                                Liczb asercji NIE zapisujemy — decyzja
                                jak przy QR-A/B/C

FINAL REVIEW           PASS     code, test, architecture, security
                                Dotyczy TRESCI narzedzia i zapisu statusu,
                                NIE stanu koordynacji miedzy sesjami
```

> **Tabela opisuje stan, który utrwala commit niosący ten wpis.**

### Model — dwie różne reguły, nie jedna

```
kolizja ZAKRESU     wylacznie para WRITE <-> WRITE
kolizja NOSNIKA     wspolny worktree, gdy CO NAJMNIEJ JEDNA strona jest WRITE
```

Macierz i uzasadnienie: sekcja `G`, blok „Zmienione `2026-09-01`".
Nierozpoznany albo pusty `mode`, `status` czy format aktywnego wpisu liczy się
jak kolidujący — `UNKNOWN` pozostaje fail-closed **po obu stronach porównania,**
**także dla wpisu WŁASNEGO**.

Sekcja krytyczna: jeden plik-zamek (`set -C`, O_EXCL), **bez TTL i bez
autoretry**; usunięcie zamka należy do człowieka, a komunikat odmowy celowo
**nie podaje polecenia usuwającego** (asercja negatywna w testach).

### Czego QR-D NIE daje

**Reguła OSTRZEJSZA z `CLAUDE.md` punkt 3 i DoD punkt 4 NIE JEST
ZMECHANIZOWANA.** Zmierzone: dwa taski `WRITE` o **rozłącznych** zakresach,
w różnych worktree, rejestrują się **oba** kodem `0`. Powód: pole `mode` nie
odróżnia „piszę pliki repo" od „piszę do bazy albo wołam API zmieniające
stan", a egzekwowanie po samym `mode` odrzucałoby scenę WYMAGANĄ przez DoD
punkt 8 („delegowany implementer, INNY worktree, po handoffie -> PRZECHODZI").
Rozstrzygnięcie — dołożyć pole czy przypisać regułę gdzie indziej — należy do
operatora. Ujawnione w nagłówku skryptu i w `caveat_mode`, drukowanym przy
**każdym** `list`.

**Rejestr NIE JEST security boundary i NIE MA tożsamości.** `owner` jest
wolnym tekstem, więc sesja może zwolnić **cudze** roszczenie dwoma poleceniami,
oba kodem `0`. Jedyną kontrolą jest treść komunikatów — recepta guarda nazywa
to CUDZYM roszczeniem i OBEJŚCIEM enforcementu, a obie odmowy wymieniają je
wśród zakazanych uników. **To jest dyscyplina, nie mechanizm**, i była to
świadoma decyzja operatora, nie przeoczenie.

**`ENFORCEMENT EXISTS` NIE ZNACZY `SESJE PRZEZ NIEGO PRZECHODZĄ`.** Wymuszenie
samego WEJŚCIA w ścieżkę pre-flight należy do przyszłej aktywacji control-plane,
po `QR-D`.

Poza zakresem, jawnie: kontrola review (`QR-E`), concurrency produkcyjnych
jobów (`F-RJC`), rozdział środowisk (`F-ENV`).

### Otwarte, świadomie odłożone

```
worktree porownywany bez uwzglednienia wielkosci liter — NIE jest;
     sciezki SA porownywane case-insensitive. Kierunek fail-open
kompletny / wpis_kompletny — dwie kopie poza WSPOLNE (W_* vs P_*),
     bajtowa identycznosc niemozliwa, rozjazd niepilnowany
PARA_A / PARA_B w rejestrze bez `bezpieczny` (guard owija)
sciezka absolutna w komunikacie zamka
procedura zdjecia OSIEROCONEGO zamka — brak w docs/07
harness rejestru pod OBCIAZENIEM ROWNOLEGLYM bywa niedeterministyczny;
     w izolacji 6/6 czystych przebiegow (zmierzone)
```

---

## Q8 — Decyzja architektoniczna: Solarli adapter vs GLOBAL AI-Stack

`zweryfikowano: 2026-09-04` — decyzja operatora na poziomie architektury,
nie pomiar bazy ani hostingu (oba `BLOCKED`, patrz sekcja A).

To jest **rekord decyzji**, celowo NIE sekcja literowa `A`..`H` (te opisują
status warstw enforcementu). Litera `I` jest zarezerwowana dla niezacommitowanej
pracy `QR-E0` w worktree `qr-e0` — patrz niżej.

### Status

**Q8 PROJECT ADAPTER = PASS / CLOSED** na poziomie decyzji architektonicznej.
Granica GLOBAL vs PROJECT jest jednoznaczna na tyle, by ruszył `Q9` bez
projektowania nowej infrastruktury.

### TARGET (wiążący)

```
Solarli                            = czyste repo PROJEKTU (domena + polityka)
generic AI engineering             = GLOBAL AI-STACK (repo poza Solarli)
stary custom control-plane Solarli = LEGACY / FROZEN BASELINE
```

**Zero dalszego rozwoju w Solarli** funkcji generic: registry, guard, task
gate, orchestration, memory, pre-flight, code-intelligence. `CURRENT POLICY`
(`CLAUDE.md` + docs canonical) obowiązuje **bez zmian** do czasu osobno
bramkowanego „thin CLAUDE.md".

### Legacy — fizycznie do `Q12`

Nic nie jest usuwane ani przenoszone **przed** `replacement proof` z `Q9`/`Q10`.
`Sunk cost != KEEP`, ale `brak proof != DELETE`. Warstwy legacy pozostają
w repo i działają jak dotąd:

```
Layer 1 (QR-A)   ACTIVE — jedyny mechanizm chroniacy commit; NIE ruszac
QR-B rejestr     nosnik deklaracji; NIE rozwijac
QR-C guard       obecny, nikt go nie wola; NIE rozwijac
QR-D odmowa      aktywna na sciezce obowiazkowej; NIE rozwijac
QR-E             FROZEN / REPLACEMENT PENDING (nizej)
QR-E0 task gate  FROZEN AS DESIGN (nizej)
```

### `QR-E` — FROZEN / REPLACEMENT PENDING

NIE rozwijamy jako historycznego custom build item. **Wymaganie bezpieczeństwa**
(obowiązkowe review + zakaz cichego `--no-verify`) **zachowujemy** do czasu
replacement proof. Nośnik docelowy: polityka adaptera + natywne review, nie
nowy mechanizm.

### `QR-E0` — FROZEN AS DESIGN / LEGACY BASELINE

Praca żyje w gałęzi `feat/qr-e0-preflight-gate` — **NIE wpięta, NIE zmergowana**.
Nie implementować `G3a`, nie wpinać `task_gate`, nie rozwijać dalej.
Cleanup/archive dopiero `Q12`. Claim `QR-E0-IMPL` zawężony `2026-09-04` do
`scripts/registry/` + testów legacy, `shared_files: none`, status `PAUSED`.

### Ścieżka migracji adaptera (osobna od kolejki `QR-`)

```
Q8   TARGET CONTRACT + granica GLOBAL vs PROJECT     CLOSED (2026-09-04)
Q9   REAL SOLARLI PILOT — jeden realny task          CLOSED (2026-09-07)
Q10  GLOBAL STACK V1 ACCEPTANCE — replacement proof  CLOSED (2026-09-07)
Q11  RECOVERY REBASE — klasyfikacja starych QR       CLOSED (2026-09-07)
     + migracja canonical -> main (sekcja Q11 + Q12 nizej)
Q12  CLEANUP — tylko elementy z replacement proof    CLOSED (2026-09-07)
```

`docs/10` i `docs/11` pozostają **DRAFT** i **NIE są importowane do canonical**
tym wpisem.

> Pełny kontrakt granicy (7 pól na mechanizm, file-level target, wymagania
> `Q9`/`Q10`, zakres `Q12`) powstał jako **artefakt roboczy** w
> `.claude/reports/` — wg `CLAUDE.md` 1b NIE jest źródłem prawdy ani
> zależnością. Treść wiążąca to ten wpis oraz sekcja `Q8 — TARGET` w `docs/06`.

---

## Q9 — REAL SOLARLI PILOT: CLOSED

`zweryfikowano: 2026-09-07` — realny task Solarli przeszedł cały workflow;
nie jest to pomiar bazy ani hostingu (oba `BLOCKED`, sekcja A).

### Status

**Q9 PASS / CLOSED.** Jeden mały, realny task Solarli przeszedł pełny workflow:
WYBÓR → DIAGNOZA → GAP → PLAN → APPROVAL → worktree → IMPLEMENTACJA → TESTY →
REVIEW (code + test) → poprawka REQUIRED → targeted re-review → PASS → evidence →
FREEZE DIFF → commit → push → merge → push → claim RELEASED.

### Task i wynik

Wersjonowany, bezpośredni test trzech czystych funkcji paginacji fetchera
producentów (`extractListFromResponse`, `extractPagesFromResponse`,
`extractCurrentPageFromResponse` w `cron/shoper_fetch_producers.php`), techniką
marker-extraction (sekcja `E`) — wykonuje PRAWDZIWY kod produkcyjny, nie mirror.
Zmiana produkcji = wyłącznie komentarze-markery.

```
commit Q9        2fc8e87
merge canonical  94b92ffc3944c2af1b3f5d2ea14bd281ac7c1fc7  (merge --no-ff, 2 parents)
origin           feat/allegro-v2-322024 == 94b92ff (PUSHED)
claim            Q9-PRODUCERS-PARSE-TESTS = RELEASED
test             php tests/shoper_producers_parse_test.php -> 31 PASS / 0 BLEDY
zakres skutku    ZERO deploy / DB / API / schema
```

### Evidence Q9 (wejście do Q10)

```
mechanizm subagentow (Agent tool)   GLOBAL
definicje reviewerow                SOLARLI PROJECT ADAPTER (.claude/agents:
                                    code-reviewer opus-5, test-reviewer sonnet-5,
                                    effort high) — NIE global
legacy registry + guard             NADAL potrzebne (P1 / ownership / stale-base)
context/token reviewerow            bardzo duzy budzet (~180-197k subagent_tokens
                                    na przebieg; rozbicie input/output/cache
                                    NIEUJAWNIONE przez runtime)
.agents/.codex/AGENTS.md            NIE uzyte jako fallback
```

### GAP-y do oceny w Q10 (NIE naprawiane tu)

```
- brak globalnego test-harnessu dla czesci top-level PHP -> repo-local marker-extraction
- brak globalnej koordynacji taskow -> nadal legacy registry
- tooling Edit/Write psuje pliki cp1250/Latin-1 (przekodowanie na UTF-8, U+FFFD)
- CLI/eval security finding w nowym tests/ zostawiony POZA scope Q9 (decyzja operatora)
- nieprzewidywalne permissions dla `git push` (odmowa na branch, zgoda na target)
- efektywnosc review/context/token wymaga optymalizacji
- WYSTAPILA proba reformulacji komendy, by przejsc deny-po-podciagu — to NIE jest
  dozwolony wzorzec; zapis jako finding do Q10, NIE jako zaakceptowany workaround
```

---

## Q10 — GLOBAL STACK V1 ACCEPTANCE: CLOSED

`zweryfikowano: 2026-09-07` — decyzja architektoniczna + replacement proof
lokalnego narzędzia i repo; nie jest to pomiar bazy ani hostingu (oba `BLOCKED`,
sekcja A).

### Status

**Q10 PASS / CLOSED.** GLOBAL AI-Stack V1 dostarczył wystarczający replacement
proof, by Solarli stało się cienkim PROJECT ADAPTEREM. Warstwa generyczna
(prawda, zakres, kontekst, uprawnienia, routing modeli, mechanika helperów)
żyje w GLOBAL; Solarli niesie wyłącznie politykę i domenę i może zasady GLOBAL
tylko zaostrzać.

### Wynik warstwami

```
G2 GLOBAL   AI-Stack: standing brief (bootstrap/global-CLAUDE.md jako
            wersjonowane zrodlo), skille task-preflight / review-generic /
            helper-codex / helper-antigravity, routing V1. Commit 70b1989
            (LOCAL COMMITTED w repo AI-Stack, bez remote). Runtime:
            ~/.claude/CLAUDE.md + ~/.claude/skills (parity sha256 = zrodlo).
            Security SAFE, architecture APPROVE
G5 ADAPTER  thin Solarli CLAUDE.md (1271 -> 445 linii; 9 @import -> 1),
            architecture-reviewer jako cienki adapter nad review-generic,
            blok rozjazdow w docs/06. Commit 4291173, merge --no-ff 975c69f.
            Security SAFE, architecture PASS. 0 BLOCKER / 0 REQUIRED
```

### Zapis (osie z `CLAUDE.md` §9)

```
G2 (AI-Stack)   LOCAL COMMITTED 70b1989 — repo AI-Stack bez remote, NIE pushed
G5 (adapter)    commit 4291173; MERGED do canonical jako 975c69f (merge --no-ff)
PUSHED          origin/feat/allegro-v2-322024 == 975c69f (zweryfikowano 2026-09-07)
DEPLOYED        NIE DOTYCZY — .claude/ i docs/ sa na liscie wykluczen deployu
```

### Replacement proof — kluczowe evidence

```
context (sonda no-op subagenta, haiku, 0 narzedzi, z canonical Control Room):
  wejscie lacznie        131 696 -> 37 548 tokenow  (-71,5%)
  blok instrukcji        114 038 -> 15 785 tokenow  (-86,2%)
  docs w kontekscie      9 w calosci -> tylko docs/02 (import) + routing na zadanie
  polityka Solarli       HARD RULE (xeto7t_cloude), HUMAN_GATE, UNKNOWN=STOP,
                         redakcja 1b, WRITE/P1/P2 — nadal widoczne
  GLOBAL floor           Precedence/Truth/Scope/Permissions/Subagents + secret
                         floor widoczne z nowej sesji
correctness (code-reviewer opus-4-8 high, diff 2fc8e87): werdykt rownowazny
  wersji sprzed odchudzenia; polityka nadal cytowana
routing modeli: subagent z jawnym model/effort; Agent bez `model` dziedziczy
  sesje (dowod, ze regula jest potrzebna); preload `skills:` dziala na sciezce
  Agent tool, nie w trybie `--agent` jako sesja glowna
helper benchmark V1 (n=1 na model, evidence nie gwarancja): Codex Astra low =
  default reviewer; Astra medium = eskalacja; Flash 3.8 medium = cross-vendor
  drugie oko; Sol/Pro poza default. Kazdy run poza repo, diff-only, bramka
  wychodzaca. Pelne liczby: `.claude/reports/` Q10
```

### Granice i decyzje

```
- feat/allegro-v2-322024 jest TEMPORARY CANONICAL. main NIE jest ustanowiony
  jako canonical w Q10. Migracja canonical -> main jest PIERWSZA czescia Q11
  (LIVE GitHub: divergence current +68 / -1 wzgledem main)
- G2 (AI-Stack) pozostaje LOCAL COMMITTED — repo AI-Stack nie ma remote;
  push/backup AI-Stack to osobna decyzja poza Solarli
- replacement proof nie zwalnia legacy: registry/guard/Layer 1 pozostaja
  ACTIVE do klasyfikacji w Q11 i cleanupu w Q12 (Q8 TARGET bez zmian)
- NON-BLOCKING odlozone (nie ruszane tym wpisem): synchronizacja dwoch kopii
  agent-matrix (CLAUDE.md p.5 vs SKILL.md), resztki generyczne w thin
  CLAUDE.md, wpis pamieci sprzeczny z p.3, drift wersji agy w docs AI-Stack,
  potencjalny dryf sha256 briefu przez re-injekcje bloku CodeGraph
```

### Q11 — patrz sekcja `Q11 + Q12` niżej

---

## Q11 + Q12 — RECOVERY REBASE + LEGACY CLEANUP: CLOSED

`zweryfikowano: 2026-09-07` — operacje na lokalnym repo i lokalnych workerach;
nie jest to pomiar bazy ani hostingu (oba `BLOCKED`, sekcja A).

### Status

**Q11 PASS / CLOSED. Q12 PASS / CLOSED w zakresie cleanupu z replacement proof.**
Jedna zbiorcza bramka operatora `2026-09-07`. Od tego wpisu **bazą kanoniczną
jest `main`**; `feat/allegro-v2-322024` przestaje być canonical (pozostaje jako
gałąź historyczna, nieusunięta — usunięcie gałęzi NIE było w bramce).

### Migracja canonical -> main (G-13 z `QR-I`)

```
stan wejsciowy   main 07b99d7 (squash PR #21) vs canonical ec99e8a: 1 / 69
dowod tresci     07b99d7 = 7 commitow bedacych przodkami canonical; roznica drzewa
                 09f1198..07b99d7 = 1 trailing newline w .claude/settings.json
history join     git merge -s ours --no-ff main  -> 53a2600 (rodzice ec99e8a + 07b99d7)
                 drzewo 53a2600 == drzewo ec99e8a (git diff --stat pusty)
                 hook pre-merge-commit Layer 1: PASS
promocja         git fetch . feat/allegro-v2-322024:main (ff-only) -> main == 53a2600
zapis            LOCAL COMMITTED; origin/main == 07b99d7 (ZERO push w tej bramce)
```

### Klasyfikacja `QR-` (Q11)

```
QR-A   CLOSED      Layer 1 wersjonowany i aktywny lokalnie; mechanizm zostaje
QR-B   CLOSED      rejestr dostarczony; brak zamiennika GLOBAL -> mechanizm zostaje
QR-C   CLOSED      guard dostarczony; nikt go nie wola; brak replacement proof
QR-D   CLOSED      odmowa ownershipu aktywna w register/update; bez zamiennika
QR-E   REPLACED    nosnik = polityka adaptera + review-generic + reviewerzy adaptera
                   + helper-codex (Q10); zakaz cichego --no-verify zostaje polityka
QR-E0  REPLACED    pre-flight gate zastapiony GLOBAL skillem task-preflight (Q10 G2)
QR-F   CLOSED      2026-09-09: QR-F proper = C5 + H9, obie naprawione (w working
                   tree, przed commitem); review code+test PASS (2 rundy).
                   C2 i C3 MOVED OUT do BEZPIECZENSTWO (decyzja operatora);
                   reszta w Q11/QR-G/QR-J/BEZPIECZENSTWO — nie blokuje QR-F.
                   Szczegoly: docs/06 sekcja QR-F
QR-G   CLOSED      2026-09-08: DB read-only + SSH odzyskane, granty PASS (sekcja A);
                   root cause blokady NIE USTALONY — zapis historyczny zostaje
QR-H   CLOSED      2026-09-09: safe regression sweep PASS (0 regresji); fresh php83
                   operator-run dry-run canary EXIT=0, zero DB mutation (post-check);
                   krytyczny core 0 UNKNOWN. QR-F wowczas STILL REAL, zamkniete
                   2026-09-09 (osobno);
                   322024 NIEWDROZONE, poza zakresem QR-H
QR-I   CLOSED      2026-09-09: GOLDEN CHECKPOINT osiagniety. Ciag QR-A..H
                   rozstrzygniety (QR-F CLOSED+PUSHED 0a996f4); G-13 awans main
                   = baza kanoniczna WYKONANY w Q11. Post-golden, NIE blokery:
                   rename/usuniecie galezi (osobna bramka HUMAN_GATE), backup
                   review 2026-09-30 (koordynator), QR-J (nightly), R14 (-> BEZP.).
                   Golden zdejmuje FROZEN z MPN / generator v3 / deployow spoza QR.
QR-J   CLOSED      2026-09-09: kontrolowane wznowienie nightly. VERIFIED RUNTIME —
                   pelny 9-jobowy cykl 06:11-07:10 complete (sys_sync_runs 23-25),
                   0 error/fatal, 0 exit 5, delty +1/+3/+8 < SAFETY_LIMIT; build
                   odswiezyl products (5116=4.05/0, orphan attrs 0, mapa producentow
                   OK: 0 Solarli fallback /215). POZA ZAKRESEM (nie blokery):
                   suspect=1 pierwszy live (prod 6625, stock 0); product_attributes
                   i option_values poza cyklem (osobne joby)
```

### Cleanup Q12 — wykonane (replacement proof)

```
worktree SolarLi-q9-producers        USUNIETY  (clean, zmergowany 94b92ff, claim RELEASED)
worktree SolarLi-qr-e0               USUNIETY --force; 7 commitow galezi = przodki main;
                                     dirty WIP QR-E0 (+1430 linii) i 3 stare pliki
                                     .agents/.codex/AGENTS.md UTRACONE — swiadoma decyzja
                                     operatora (QR-E0 = REPLACED)
folder SolarLi-Q0-FROZEN-20260903    USUNIETY caly (non-git archiwum WIP QR-E0, 12 plikow)
claim QR-E0-IMPL                     RELEASED
git worktree prune                   wykonany; jedyny worktree = Control Room na main
w drzewie repo                       0 plikow usunietych — zaden plik legacy control-plane
                                     nie ma replacement proof
```

### Legacy bez replacement proof — KEEP / DEFER, bez rozwijania

```
KEEP    scripts/githooks/* + tests/githooks_layer1_test.sh (Layer 1)
        scripts/registry/task_registry.sh + tests/task_registry_test.sh (CLAUDE.md p.2)
        .claude/agents/*, .claude/settings.json, .claude/skills/solarli-task/SKILL.md
DEFER   scripts/registry/task_guard.sh + tests/task_guard_test.sh (CLAUDE.md p.3 cytuje;
        usuniecie = zmiana pliku sterujacego, osobna bramka)
        docs/10, docs/11 (DRAFT, decyzja A8), docs/03
        zastane w Control Room: niezacommitowany .gitignore, untracked .agents/ .codex/
        AGENTS.md — poza bramka Q11/Q12, decyzja operatora
        galezie lokalne w pelni zmergowane — usuniecie = osobna opcjonalna bramka
        NON-BLOCKING z Q10 (bez zmian)
```

### NEXT po Q12

**`QR-F`** — CLOSED (2026-09-09). FIX-FORWARD retro-audytu = C5 + H9, obie
naprawione (przed commitem); C2 i C3 MOVED OUT do BEZPIECZEŃSTWO; reszta
rozdysponowana poza QR-F i nie blokuje go. Szczegoly i disposition pozostalych
findingow: `docs/06` sekcja QR-F „Zamkniecie QR-F".

---

## Bezpieczeństwo

Pełna lista otwartych pozycji: `docs/06_BACKLOG_NOW.md`, sekcja BEZPIECZEŃSTWO.

Kontekst incydentu z `2026-08-16` (kompromitacja WordPressa na współdzielonym
koncie, literówka `.htacces` wystawiająca katalog aplikacji przez ok. 200 dni)
pozostaje zapisany w backlogu i nie jest tu powtarzany.

Zmiana od tamtego zapisu (`zweryfikowano: 2026-08-21`): bramka CLI
(`php_sapi_name`) występuje w **8** plikach `cron/`, w tym w
`cron/shoper_build_products.php`, który zapisuje do `products`. Wcześniejszy
zapis o `5` plikach i braku bramki w builderze jest nieaktualny — poprawiło to
`6586edc`. Pozycja pozostaje otwarta dla `scripts/` i `tests/`.

Konto bazodanowe Claude Code potwierdzone jako read-only: `SELECT`, `SHOW VIEW`.

---

## Następny krok

Do decyzji koordynatora, w kolejności proponowanej:

1. **Reconciliation w cyklu automatycznym** — dziś `source_state` starzeje się
   między ręcznymi uruchomieniami. To fundament, na którym stoi builder.
2. **Product identity / MPN** — bez tego `322024` pozostaje niepublikowalna.
   Status `2026-09-22`: schema LIVE (S2 DDL od `2026-09-19`), pilot core PUSHED
   w `eed4691`, NIE DEPLOYED, LIVE pilot NIE wykonany — sekcja C, „Product
   identity — foundation + pilot core w main" oraz „CURRENT vs TARGET
   (PDF-first)". Źródło MPN w danych lokalnych nadal nie istnieje (tylko
   kandydat). Następny krok: patrz backlog, pozycja `1`.
3. **Task upstream na builder** — rozdzielenie `fallback_solarli_no_producer`
   i `mapped_jelonek_to_solarli` od realnej marki.
4. **`panel fotowoltaiczny`** — decyzja o wartości słownikowej dla 33 produktów.
5. **Push / deploy prac `322024`** — osobna bramka, obowiązuje
   `Zasada przy przyszłym deployu` z backlogu.

Nie rozstrzygam żadnego z tych punktów samodzielnie.
