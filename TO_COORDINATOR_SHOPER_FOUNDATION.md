# TO_COORDINATOR — Shoper Foundation

Data: 2026-08-18
Gałąź: `feat/shoper-foundation`
Status: **READY_FOR_NEXT_TASK**
Deploy: **NIE** · Push: **NIE** · Zapis do bazy w tym tasku: **NIE**

---

## 1. Co zostało zrobione

Zintegrowano dwa zakończone taski w jedną gałąź roboczą i zsynchronizowano docs
ze stanem faktycznym kodu oraz bazy.

```
978ce5e  merge: Shoper images full sweep + reconciliation
b7b86e4  merge: Shoper stocks Etap B (reconciliation + builder guard)
76876d2  feat: add Shoper product images full sweep and reconciliation
fab89db  feat: skip stale stock rows in product builder
62fbaca  feat: add Shoper product stocks reconciliation (Etap B)
10c814a  docs: record second stocks sweep and Etap B readiness   <- baza
```

Gałęzie źródłowe `feat/stocks-etap-b` i `feat/images-sweep` zostały **nietknięte**,
każda we własnym worktree — są punktem odniesienia.

## 2. Stan fundamentu Shoper RAW

```
encja              sweep            reconciliation      status
products           PATCH 1          PATCH 2             wykonane, NOT DEPLOYED
product_stocks     Etap A           Etap B              wykonane, NOT DEPLOYED
product_images     sweep            reconciliation      wykonane, NOT DEPLOYED
```

Trzy tabele RAW objęte problemem P1 są domknięte. Poza zakresem pozostają trzy
tabele wysyłkowe — nie mają ani sweepu, ani oceny.

Stan danych (`zweryfikowano: 2026-08-18`, read-only):

```
src_shoper_products          852    present 850  / missing  2
src_shoper_product_stocks   1273    present 1267 / missing  6
src_shoper_product_images   1438    present 1428 / missing 10
products                     853    MAX(updated_at) 2026-08-18 02:12:55
```

Runy zdjęć: `8` i `9`, oba `complete`, 143 strony, 1428/1428, obie ścieżki baseline
przetestowane, `count_mismatch false` w obu.

## 3. Wynik testów i review

```
T1 diff vs feat/stocks-etap-b dla jej plikow        PUSTY      PASS
T2 diff vs feat/images-sweep dla jej plikow         PUSTY      PASS
T3 pliki rozne od 10c814a                           5          PASS
T4 git status                                       czysty     PASS
T5 log 10c814a..HEAD                                3 + 2 merge PASS
T6 kopie finalize_sync_run                          3          pomiar
T7 pliki z bramka CLI                               5          pomiar (prognoza 4 byla bledna)
php -l na 5 plikach                                 PASS       PHP 8.2.12, wykonane lokalnie
```

Pięciu reviewerów, wszyscy równolegle: code, test, db-data, architecture, security.
Żaden nie zakwestionował samego scalenia. Wszystkie liczby z pakietu faktów zostały
niezależnie potwierdzone przez db-data-reviewera.

## 4. Co reviewerzy znaleźli — i co z tym zrobiono

**Naprawione w tym tasku (w granicach kontraktu):**

- nagłówek `cron/shoper_reconcile_product_images.php` deklarował zestaw kontrolny
  „DOKŁADNIE 9", a w bazie jest `10`. Poprawiony na `10` wraz z rozliczeniem
  arytmetycznym nadwyżki i zastrzeżeniem proceduralnym,
- `docs/00_CURRENT_STATE.md` i `docs/06_BACKLOG_NOW.md` twierdziły, że sweep zdjęć
  jest „DO ZROBIENIA", a Etap B stocków „GOTOWY DO ZAPLANOWANIA". Zsynchronizowane.

**NIEROZWIĄZANE — świadomie, bo kontrakt zabraniał zmian kodu wykonywalnego:**

`cron/shoper_reconcile_product_images.php` nie ma dwóch zabezpieczeń, które ma
jego bliźniak dla stocków i które plik stocków jawnie nakazuje przenosić razem:

```
:453   $pdo->rollBack()   bez sprawdzenia inTransaction()
:499   $lock->release()   bez try/catch, bez unset($e), bez $lock = null
```

Skutek przy awarii: pierwotny błąd zastąpiony komunikatem „no active transaction",
oraz uncaught fatal z kodem `255` zamiast `1`. Dane bezpieczne, traci diagnostyka.
**To pierwsza pozycja do domknięcia w następnym tasku.**

**Zapisane do backlogu (`docs/06_BACKLOG_NOW.md`):** wyzwalacz ekstrakcji wspólnej
warstwy przekroczony (6 kopii w 2 osiach, rozjazd w 6 wymiarach), `SAFETY_LIMIT = 20`
przeniesiony do zdjęć bez wyprowadzenia, produkt `6544` zamrożony bezterminowo,
pułapka kolejności deployu (builder czyta `source_state`, więc wymaga DDL wcześniej),
zero testów wersjonowanych, ścieżki `suspect`/`undefined`/bramki awaryjne niewykonane
na żywych danych, dwie drobne niespójności jednolinijkowe.

**Zapisane do sekcji bezpieczeństwa:** `cron/shoper_build_products.php` nie ma bramki
CLI i wypisuje na stdout `getMessage()` **oraz** `getTraceAsString()` — przy awarii
połączenia trace niesie użytkownika bazy i prefiks hasła, zależnie od
`zend.exception_ignore_args`, którego na hostingu nikt nie zmierzył.
To pozycja zastana, nietknięta przez merge, ale **blokująca przed deployem**.

## 5. Rozliczenie nadwyżki 10. rekordu

Wymagane przez własną regułę skryptu. Wykonane read-only `2026-08-18`:

```
RAW przed sweepem        1436   (= baseline_raw_count runu 8)
  + 2 nowe            -> 1438   8797 (produkt 6949), 8798 (produkt 6950)
                                created_at 2026-08-18 02:29:22
  rows_all               1438
  - distinct_seen        1428
  = bez stempla            10   = 9 z prognozy + 8202
```

Nadwyżka `8202` to jedyne zdjęcie produktu `6544`, którego jedyny stock `6973`
również przestał być zwracany; `fetched_at` obu z `2026-08-11`. Produkt zniknął
ze źródła w obu warstwach spójnie. Ten sam mechanizm co „przewidziano 5, wyszło 6"
przy stockach. **PASS — realna zmiana w źródle.**

Zastrzeżenie: rozliczenie powstało **po** `--apply`, a reguła wymaga **przed**.
Zapisane w nagłówku skryptu i w backlogu jako zobowiązanie na następny raz.

## 6. Następny krok

**Filtr martwych zdjęć w `cron/shoper_build_products.php` — najpierw plan.**

Jedyna pozycja blokująca końcowy rebuild i Allegro. Zmierzone:

- `10` martwych `gfx_id` siedzi dziś w `products.raw_json`,
- dla `5141`, `5326`, `6837`, `6844`, `6845` martwe zdjęcie jest **pierwsze**
  na liście i ma `is_main = 1` (oba wiersze mają `is_main = 1`),
- `6321`, `6544`, `6672`, `6675` zostaną z zerem żywych zdjęć.

Trzy rzeczy do rozstrzygnięcia w planie tamtego taska:

1. `source_hash` nie widzi `source_state` — w trybie `refresh` produkty wpadają
   w `SKIP (unchanged)`; dodanie filtra powinno samo wymusić rebuild, ale to trzeba
   potwierdzić, nie założyć,
2. produkty `6544`, `6672`, `6675` są skipowane z powodu `stale_stock_rows`
   **zanim** builder dojdzie do zdjęć — filtr ich nie obejmie,
3. `is_hidden` jest pobierane i nieużywane; wybór zdjęcia głównego musi być
   deterministyczny także wtedy, gdy po filtrze zostaje więcej niż jeden `is_main`.

Kolejność dalsza: ekstrakcja wspólnej warstwy -> wyrównanie trzech kopii
reconcilera -> PATCH 3 -> pełny fetch produktów -> rebuild -> smoke test.

## 7. Czego ten task nie zrobił

Bez `push`. Bez deployu. Bez zapisu do bazy. Bez uruchamiania cronów.
Bez zmian kodu wykonywalnego poza merge. Bez rozpoczynania taska naprawy zdjęć.

Pełny raport: `.claude/reports/20260818-214756-integracja-stocks-images-diagnoza.md`
