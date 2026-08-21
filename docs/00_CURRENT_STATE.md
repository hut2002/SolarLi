# 00_CURRENT_STATE

## Projekt

Solarli — system sprzedażowo-integracyjny dla dropshippingu w fotowoltaice.

## Ostatnia aktualizacja

`2026-08-21`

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

---

## Gdzie jesteśmy dzisiaj

Fundament Shoper **działa automatycznie na hostingu**. `2026-08-21` wykonał się
pierwszy pełny cykl bez udziału człowieka.

Warstwa Allegro dla kategorii `322024` ma trzy commity lokalne: tryb diagnostyczny
`--check-params`, mapowanie `Rodzaj` i mapowanie `Marka`. **Nic z tego nie jest
wypchnięte ani wdrożone.**

Publikację `322024` blokuje dziś jedna rzecz: **brak wiarygodnego źródła kodu
producenta (MPN)**. To nie jest problem kodu — to brak danych u źródła.

---

## A. Shoper foundation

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
- **wrappery reconcile poza gałęzią roboczą** — `scripts/cron/reconcile_*_apply.sh` istnieją na `feat/shoper-foundation` (`e643023`), ale nie na `feat/allegro-v2-322024`; przy scalaniu trzeba o nich pamiętać
- **tabele wysyłkowe** (`src_shoper_shippings`, `src_shoper_shipping_ranges`, `src_shoper_shipping_gauges`) — puste, bez sweepu i bez oceny
- **`6544` zamrożony** — żyje w RAW, ale jego jedyny stock jest `missing`, więc builder pomija go w każdym przebiegu; brak eskalacji po N przebiegach
- **trzy kopie logiki sync-run i trzy kopie reconcilera** — ekstrakcja wspólnej warstwy do `lib/` nadal otwarta

---

## B. Allegro v2

### Status: LOCAL COMMITTED — NIE wypchnięte, NIE wdrożone

`zweryfikowano: 2026-08-21`

```
branch   feat/allegro-v2-322024
HEAD     24c623c
upstream BRAK (fatal: no upstream configured)
drzewo   czyste
```

Trzy commity tej sesji, wszystkie lokalne:

```
24c623c  fix: resolve Allegro 322024 brand from dictionary
9a65cfc  fix: resolve Allegro 322024 product type from attributes
9084635  feat: add safe Allegro parameter check mode
```

`origin/feat/v3-product-attributes-1b2` nadal wskazuje stary stan. Nic z prac
`322024` nie trafiło na zdalne repo ani na hosting.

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
2. **POC product identity / MPN** — bez tego `322024` pozostaje niepublikowalna.
   Status: PLANNED / POC, patrz backlog.
3. **Task upstream na builder** — rozdzielenie `fallback_solarli_no_producer`
   i `mapped_jelonek_to_solarli` od realnej marki.
4. **`panel fotowoltaiczny`** — decyzja o wartości słownikowej dla 33 produktów.
5. **Push / deploy prac `322024`** — osobna bramka, obowiązuje
   `Zasada przy przyszłym deployu` z backlogu.

Nie rozstrzygam żadnego z tych punktów samodzielnie.
