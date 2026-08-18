# HANDOFF — Shoper Foundation

Dokument przekazania dla następnego wykonawcy.
Data: 2026-08-18 · Gałąź: `feat/shoper-foundation` · Stan: `READY_FOR_NEXT_TASK`

**Ten plik nie jest źródłem prawdy.** Jest zapisem stanu na `2026-08-18`.
Fakty weryfikuj ponownie na żywym kodzie i żywej bazie.

---

## 0. Zanim cokolwiek zrobisz

Przeczytaj: `CLAUDE.md`, `docs/00_CURRENT_STATE.md`, `docs/06_BACKLOG_NOW.md`.

Dostęp do bazy — wyłącznie konto read-only:

```
mysqlsh --sql --uri "xeto7t_cloude@solarlishop.mysql.dhosting.pl:3306/yu7ru4_integrator" -e "..."
```

Przed pierwszym zapytaniem: `SELECT CURRENT_USER();` i `SHOW GRANTS FOR CURRENT_USER();`.
Jeżeli to nie `xeto7t_cloude` albo są uprawnienia zapisu — **STOP / BLOCKED**.

**Nie uruchamiaj** skryptów z `cron/` — wszystkie ładują `config.php` i łączą się
poświadczeniem aplikacyjnym, co łamie HARD RULE także w trybie dry-run.
Uruchamia je operator.

PHP do lintu jest na maszynie, ale **nie w `PATH`**: `C:\xampp\php\php.exe` (8.2.12).

## 1. Gdzie jest kod

```
galaz robocza     feat/shoper-foundation    HEAD 978ce5e
galezie zrodlowe  feat/stocks-etap-b        (worktree E:/Programowanie/SolarLi-stocks)
                  feat/images-sweep         (worktree E:/Programowanie/SolarLi-images)
baza integracji   10c814a
```

Pięć plików różni się od bazy:

```
config.example.php                         klucze images_* + komentarze
cron/shoper_build_products.php             filtr martwych stockow (fab89db)
cron/shoper_fetch_product_images.php       przepisany na pelny sweep
cron/shoper_reconcile_product_images.php   nowy
cron/shoper_reconcile_product_stocks.php   nowy
```

Nic nie jest wypchnięte. Nic nie jest wdrożone.

## 2. Model, który obowiązuje

**Fetcher stempluje, osobny skrypt reconciliation klasyfikuje.** Utrzymane
konsekwentnie dla trzech encji. `entity` = sufiks tabeli RAW po `src_shoper_`.

Klasyfikacja `D7`, identyczna w trzech reconcilerach:

```
last_seen_run_id = R0                -> present
last_seen_run_id = R1                -> suspect
last_seen_run_id IS NULL lub < R1    -> missing
cokolwiek innego                     -> undefined -> STOP
```

`R0`/`R1` = dwa ostatnie runy `complete`, z predykatem na `source` **oraz** `entity`.
Obsługa `NULL` jest obowiązkowa (`D6`) — bez niej predykat `< R0` daje cichy no-op.

`D5`: safety limit `20` faktycznych przejść stanu, dokładnie 20 dozwolone,
STOP przy `> 20`. Limit nie dotyczy populacji `missing`.

`D3`: dry-run to literalnie zero zapisu, także do `sys_logs` — dlatego Logger
jest ładowany dopiero za wyjściem z dry-runu.

**Konsumpcja `source_state` w builderze**: reakcja wyłącznie na `missing`.
`suspect` i wartość nieznana traktowane zachowawczo jak `present`. Powód:
przy progu pokrycia `0.9` run może dostać `complete`, gubiąc część rekordów.

## 3. Co jest zrobione, a czego nie ma

```
ZROBIONE
  products         sweep + reconciliation      6672, 6675 = missing
  product_stocks   sweep + reconciliation      6 x missing
  product_images   sweep + reconciliation      10 x missing
  builder          filtr martwych STOCKOW      runtime PASS

NIE MA
  builder          filtru martwych ZDJEC       <- nastepny krok
  products.availability_status                 <- PATCH 3, nikt nie pisze i nie czyta
  tabele wysylkowe sweepu i oceny
  ekstrakcji wspolnej warstwy sync-run         <- 6 kopii, rozjechane
  testow wersjonowanych dla nowego kodu
```

## 4. Następny task — filtr martwych zdjęć

Cel: `cron/shoper_build_products.php` ma przestać wciągać do `products.raw_json`
zdjęcia oznaczone jako `missing`.

Miejsce: linia ~159, `SELECT ... FROM src_shoper_product_images WHERE product_id = :product_id
ORDER BY sort_order ASC, gfx_id ASC` — bez filtra stanu.

**Rozstrzygnij PRZED implementacją, nie w trakcie:**

1. **`source_hash` nie widzi `source_state`.** Hash liczy się z `data_json`
   (`:452`, `:475`), więc dziś oznaczenie zdjęcia nie unieważnia cache'u i tryb
   `refresh` daje `SKIP (unchanged)`. Dodanie filtra zmieni `$imagesJsonUsed`,
   więc powinno samo wymusić rebuild — **potwierdź to, nie zakładaj**.
2. **Trzy produkty nigdy nie dojdą do filtra.** Skip stocków kończy iterację
   (`continue`, `:345`) zanim builder czyta zdjęcia (`:445`). `6544`, `6672`, `6675`
   są dziś skipowane z powodu `stale_stock_rows`. Filtr naprawi katalog wszędzie
   poza produktami, które mają jednocześnie martwy stock.
3. **Wybór zdjęcia głównego.** Dla `5141`, `5326`, `6837`, `6844`, `6845` **oba**
   wiersze mają `is_main = 1`, a martwe wygrywa, bo ma niższy `gfx_id`.
   Sam filtr `source_state` te 5 przypadków rozwiązuje, ale reguła musi być
   deterministyczna także dla dwóch żywych `is_main`.
4. **`is_hidden`** jest pobierane w `SELECT` i nigdy nieużywane. Zdecyduj świadomie,
   czy wchodzi w zakres, czy zostaje osobną pozycją.

Oczekiwany efekt na danych (`zweryfikowano: 2026-08-18`):

```
5 produktow zmieni zdjecie glowne     5141, 5326, 6837, 6844, 6845
4 produkty zostana z zerem zdjec      6321, 6544, 6672, 6675
```

Builder **nie jest** fail-closed na braku zdjęć — pusty `$images` nie generuje
skipu ani błędu. Filtr nie grozi masowym wypadnięciem katalogu z buildu.

Test regresji obowiązkowy: `5116` — `purchase_price_net = 4.05`, `stock = 0`,
allowlista `5204, 7423, 7424, 7425` nietknięta.

**NIE WOLNO** usunąć allowlisty `$.stock.stock_id` + `$.options[]`, uznając,
że sweep ją zastępuje. Błąd ceny wróci.

## 5. Pozycja do domknięcia razem z tym taskiem albo tuż po

`cron/shoper_reconcile_product_images.php` nie ma dwóch osłon, które ma jego
bliźniak dla stocków:

```
:453   rollBack() bez inTransaction()        stocks ma to w :411
:499   release() bez try/catch               stocks ma pelny hardening w :485-518
```

Plik stocków zapisał wprost, że obie mają iść razem i że przeniesienie części
przywraca defekt. Skutek: `255` zamiast `1` i zamaskowanie pierwotnego błędu.

## 6. Bramki, o których łatwo zapomnieć

- **Deploy buildera przed migracją DDL `src_shoper_product_stocks` wywróci cały
  build** (`Unknown column source_state`), nie pojedynczy produkt.
- Przed każdym `--apply` reconcilera: dry-run, potem **rozliczenie różnicy**
  wobec listy kontrolnej w nagłówku, dopiero potem apply. Przy zdjęciach ta
  kolejność została raz złamana — nie powtarzaj.
- Deploy wyklucza `docs/`, `CLAUDE.md`, `.claude/`, `logs/`, `database/`,
  `config.php` — patrz `Zasada przy przyszłym deployu`.
- `cron/shoper_build_products.php` nie ma bramki CLI i wypisuje trace na stdout.
  Do naprawy **przed** deployem.

## 7. Przypadki kontrolne, które warto znać

```
5116   test regresji pricingu; martwe warianty 5329/5669/5721 poza allowlista
6544   zyje w RAW, ale jego jedyny stock 6973 i jedyne zdjecie 8202 sa missing
       -> skipowany przez buildera w kazdym przebiegu, zamrozony bezterminowo
6321   sierota: wiersz w products bez odpowiednika w src_shoper_products
6672   produkt missing po PATCH 2, stock 7101 missing, zdjecie 8416 missing
6675   jak wyzej: stock 7104, zdjecie 8419
6949   nowy produkt: ma juz stock i zdjecie, nie ma wiersza w src_shoper_products
6950   jak wyzej
5326   martwe zdjecie Jinko 6895 stoi przed zywym Longi 8594
```
