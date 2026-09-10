# 04_CATEGORY_STATUS

## Cel

Aktualny stan kategorii Allegro używanych w Solarli.

## Ostatnia aktualizacja

`2026-09-10`

Statusy zgodnie ze słownikiem z `docs/00_CURRENT_STATE.md`.

---

## Świeżość snapshotów parametrów

`zweryfikowano: 2026-08-21`

```
kategoria   parametrow   ostatni snapshot        stan
322024          14       2026-08-21 03:47:57     SWIEZY
46107           26       2026-04-16 00:27:18     do odswiezenia
121600          21       2026-04-15 23:27:20     do odswiezenia
121619          13       2026-04-16 00:27:07     do odswiezenia
261258          19       2026-04-16 00:27:11     do odswiezenia
```

Odświeżenie `322024` wykonano ręcznie (`php83 cron/allegro_fetch_category_parameters.php 322024`),
nie z crona. Skrypt dotyka **jednej** kategorii; izolacja potwierdzona — pozostałe
cztery mają niezmienione `max(updated_at)` i sumy kontrolne zestawu parametrów.

Uwaga: `cron/allegro_fetch_category_parameters.php` przy okazji odświeżenia tokenu
może zapisać nowy `refresh_token` do `alg_accounts`. To jedyny nieodwracalny skutek
uboczny tej operacji.

`zweryfikowano: 2026-09-10` — kategorie `147642` i `19167` (nowe od mapowania
`2026-09-10`) **nie mają żadnego snapshotu** w `alg_category_parameters`.
`--check-params` dla ich produktów da `5` (brak definicji) niezależnie od danych
produktu. Fetch = wywołanie API = bramka 8; nie wykonano. Pozycja `22` w `docs/06`.

---

## Liczba produktów per kategoria

`zweryfikowano: 2026-09-10` (post-check po backfillu, `xeto7t_cloude`)

```
322024          589
46107           197
121600           51
121619           10
261258            7
147642            1
19167             1
bez kategorii     0
                ---
razem           856
```

Stan `2026-08-21` (historyczny): `509 / 181 / 42 / 10 / 7 / bez kategorii 106 / razem 855`.
Różnica = backfill `107` produktów z mapy operatora + `1` nowy produkt z cyklu
nocnego `2026-09-09`. Szczegóły i dowody: `docs/00` sekcja A, „Mapowanie kategorii
Shoper -> Allegro".

---

## 322024 — kategoria główna, w toku

Status prac: **LOCAL COMMITTED** — nic nie wypchnięte, nic nie wdrożone.

### Parametry wymagane

```
218961  Rodzaj           dictionary  requiredForProduct   13 wartosci slownika
248811  Marka            dictionary  requiredForProduct   12 928 wartosci slownika
224017  Kod producenta   string      requiredForProduct   minLength 1 / maxLength 45
11323   Stan             dictionary
```

`2026-08-21` doszedł parametr `250792 Kod taryfy celnej` (string, `required = 0`,
`minLength 8` / `maxLength 14`) — niewymagany, poza zakresem prac.

### Stan rozwiązywania parametrów

```
parametr           resolved   missing   status prac
11323  Stan          509         0      bez zmian (wartosc stala 11323_1)
218961 Rodzaj        359       150      LOCAL COMMITTED  9a65cfc
248811 Marka         135       374      LOCAL COMMITTED  24c623c
224017 Kod prod.       0       509      BLOKER — brak zrodla MPN

Rodzaj + Marka jednoczesnie: 71 / 509
```

### Rodzaj (218961)

Dosłowne dopasowanie `product_attributes.kind` do słownika parametru. Bez fuzzy,
bez substring, bez wartości `inny`.

```
profil montażowy         256  ->  218961_283417
inwerter fotowoltaiczny   44  ->  218961_1768669
magazyn energii           37  ->  218961_2026986
przewód solarny           15  ->  218961_283413
konektor                   7  ->  218961_283421
panel fotowoltaiczny      33  ->  BRAK DOPASOWANIA — otwarte
brak kind                117  ->  brak danych
```

**`panel fotowoltaiczny` pozostaje nierozstrzygnięty.** Słownik ma dwie sąsiednie
wartości: `panele fotowoltaiczne` (`218961_1223722`) i `panel solarny`
(`218961_283397`). Wybór należy do operatora.

Wcześniej cała kategoria dostawała `218961_283429` („elektrownia solarna") —
wartość nieodpowiadającą ani jednemu z 509 produktów.

### Marka (248811)

Dopasowanie dosłowne, potem normalizacja: `trim`, zwielokrotnione spacje na jedną,
małe litery. Wyłącznie przy trafieniu jednoznacznym. Bez fallbacku.

```
exact        89   Deye, Jinko, Huawei, Trina Solar, Ja Solar, SolarEdge,
                  Adelid, Astronergy, Elektrokabel, Dipower, Titanium
normalized   46   FoxESS, MUST, GoodWe, HELUKABEL, SolaX, Jolywood,
                  ZINERIC, AVIA, SUNGROW
brak match  374
```

Rozbicie braku dopasowania:

```
brand_name 'Solarli'              283   znacznik "marki nie ustalono" — patrz nizej
marka realna spoza slownika        90   DB Invest Energy 49, Dyness 22, LONGI 8,
                                        Hyundai Solar 5, Heysolar 2, Leapton 1,
                                        PYLONTECH 1, PHONO 1, GOKIN 1
brak brand_name                     1
```

`Dyness`, `LONGI`, `PYLONTECH`, `DB Invest Energy`, `Heysolar` i `Leapton`
**nie występują w słowniku Allegro w żadnej postaci** — sprawdzone na świeżym
snapshocie, więc nie była to kwestia nieaktualnych danych.

`Hyundai Solar`, `PHONO` i `GOKIN` mają w słowniku pozycje *podobne*
(`Hyundai`, `PhonoSolar`, `GOKIN SOLAR`), ale to **nie są dopasowania** i nie
zostały użyte.

**`248811_958954` znaczy „bez marki" i nie jest używane w `322024` w żadnym przypadku.**

### Solarli — problem upstream

`283` produkty z `brand_name = 'Solarli'`, z czego **zero** pochodzi od producenta:

```
fallback_solarli_no_producer   173   brak producenta w RAW
mapped_jelonek_to_solarli      110   producent = dystrybutor "Sklep Jelonek-dystrybutor"
```

Naprawa należy do `cron/shoper_build_products.php`, nie do generatora.

### Kod producenta (224017) — bloker

Brak wiarygodnego źródła MPN w jakiejkolwiek warstwie danych. `sku` / `code` nie jest
zatwierdzonym kodem producenta — `30` z `509` wartości nosi sufiks czasowy
`_RRRRMMDDGGMMSS` z duplikowania produktu w Shoperze, co dowodzi, że to pole
wewnętrzne sklepu. `product_attributes.producer_code` ma `source = enrich_regex`
i jedną wartość `H1Z2Z2-K` na `9` produktów.

Szczegóły i pełna ocena kandydatów: `docs/00_CURRENT_STATE.md`, sekcja C.

---

## 46107 — kategoria kontrolna, działająca

Status: **bez regresji**, potwierdzone runtime `2026-08-21`.

`26` parametrów, snapshot z `2026-04-16`. Produkt kontrolny `5336`:

```
11323  Stan               11323_1
129912 Rodzaj             129912_3            <- z alg_product_manual_attributes
224017 Kod producenta     (sku)
248811 Marka              248811_1145510      <- z alg_product_manual_attributes
225693 EAN (GTIN)         5901122685319
247931 Napiecie pracy     385 V
249474 Prad znamionowy    40000 A
235878 Stopien ochrony IP 235878_479949
```

Jedyna kategoria korzystająca z `alg_product_manual_attributes` — `3` wiersze,
wszystkie `is_ready = 0`.

---

## 121600 — kategoria kontrolna, działająca

Status: **bez regresji**, potwierdzone runtime `2026-08-21`.

`21` parametrów, snapshot z `2026-04-15`. Produkt kontrolny `5133`:

```
11323  Stan                       11323_1
230741 Rodzaj                     230741_355549
224017 Kod producenta             (sku)
248811 Marka                      248811_958954   <- fallback nadal obowiazuje
230753 Liczba sztuk w opakowaniu  10
```

**Legacy behavior `248811_958954` pozostawione świadomie.** Zmiana była bramkowana
do `322024`. Obecny priorytet dla tej kategorii to **BRAK REGRESJI**, a nie
wyrównanie zachowania.

Nie zakładamy, że zachowanie `322024` należy automatycznie przenieść na `121600` —
ewentualna analiza wymaga osobnego taska i HUMAN_GATE.

---

## 121619 i 261258

Snapshoty istnieją (`13` i `19` parametrów, kwiecień `2026`). Brak prac nad
mapowaniem parametrów. `10` i `7` produktów.

Stan zweryfikowany w kodzie (`zweryfikowano: 2026-08-21`):
`resolveCriticalDictionaryValueId` w `cron/allegro_generate_offer_v2.php` ma gałęzie
wyłącznie dla `121600`, `322024` i `46107`. Dla `121619` i `261258` wykonanie wpada
w końcowe `return null`, więc parametry słownikowe (`Stan`, `Rodzaj`, `Marka`)
nie rozwiązują się w ogóle.

**Nie mają zatem fallbacku `248811_958954` — mają brak mapowania.** To inna sytuacja
niż w `121600` i nie należy jej opisywać przez analogię.

Zachowania tych dwóch kategorii **nie testowano runtime**. Przed jakimikolwiek
pracami wymagają własnej diagnozy.

---

## Produkty bez kategorii

**`0` — CLOSED, VERIFIED RUNTIME `2026-09-10`.** Wcześniejsze `106`/`107` produktów
bez `allegro_category_id` to były produkty utworzone po `2026-04-13`, dla których
nie istniał żaden mechanizm stosujący mapę operatora
`product_category_map_shoper_alg` (builder nie znał kolumny). Od `549478a`
builder wypełnia `NULL` z mapy po głównej kategorii Shoper (istniejąca wartość
= override, nigdy nie nadpisywana), a `107` istniejących wypełnił jednorazowy
backfill operatora. Nowe mapy: `133/135/136 -> 322024`, `137 -> 147642`;
override `6946 -> 19167`. Dowody i post-check: `docs/00` sekcja A.

## 147642 i 19167

`147642` (Narzędzia > Agregaty prądotwórcze) — `1` produkt (`6945`), DEFAULT dla
Shoper `137`. `19167` — `1` produkt (`6946`, akumulator LiFePO4), override per
produkt. **Brak snapshotów parametrów**, brak gałęzi w generatorze v2, zero prac
nad mapowaniem parametrów. Nie są kategoriami kontrolnymi.

---

## Zasada

Nie zakładamy, że wcześniejszy status kategorii jest nadal prawdziwy bez
ponownego sprawdzenia. Snapshoty kwietniowe wymagają odświeżenia **przed**
budową matrixu parametrów dla tych kategorii.
