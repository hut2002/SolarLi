# TO_COORDINATOR — Filtr martwych zdjęć w builderze

Data: 2026-08-19
Gałąź: `feat/shoper-images-filter` (z `f042eaa`)
Status: **READY_FOR_INTEGRATION**
Deploy: **NIE** · Push: **NIE** · Zapis do bazy: **NIE** · Rebuild `products`: **NIE**

---

## 1. Co zostało zrobione

`cron/shoper_build_products.php` przestaje przenosić do `products.raw_json` zdjęcia
oznaczone przez reconciliation jako `source_state = 'missing'`. To pierwszy konsument
tej kolumny dla encji `product_images`.

```
cron/shoper_build_products.php   filtr zdjec po source_state
docs/00_CURRENT_STATE.md         sekcja "Zdjecia" — BLOCKER rozwiazany
docs/06_BACKLOG_NOW.md           TERAZ — status filtra, bez wyznaczania nastepnego kroku
TO_COORDINATOR_IMAGES_FILTER.md  ten plik
HANDOFF_IMAGES_FILTER.md         przekazanie dla nastepnego wykonawcy
```

Zmiana w kodzie — trzy rzeczy:

1. `source_state` dołożone do listy kolumn zapytania o zdjęcia. `WHERE` i `ORDER BY`
   **bez zmian**.
2. Filtr w pętli, **przed** akumulacją `$imagesJsonUsed`. Reakcja wyłącznie na literał
   `'missing'`; `'suspect'` i wartość nieznana traktowane zachowawczo jak `'present'`.
3. Sygnał logowy po bramce `SKIP (unchanged)`: `STALE_IMAGES_FILTERED` (info) oraz
   `NO_IMAGES_AFTER_FILTER` (warn), gdy produkt stracił wszystkie zdjęcia.

Rozmiar zmiany w kodzie wykonywalnym, zmierzony mechanicznie wobec `f042eaa`
(linie diffu bez komentarzy i bez pustych): **`+22` / `-1`, netto `+21`**.
Jedna z 22 dodanych to przepisana lista kolumn `SELECT`, która zastąpiła linię usuniętą.

## 2. Dlaczego filtr musi stać przed akumulacją hashu

To jedyny nieoczywisty element całej zmiany.

`$sourceHash` liczy się m.in. z `$imagesJsonUsed`. Gdyby martwy wiersz nadal do niej
wchodził, hash zostałby identyczny, tryb `refresh` dałby `SKIP (unchanged)` i naprawa
**nigdy nie dotarłaby do `products`**. Wyrzucenie go z akumulacji zmienia hash
dokładnie tym produktom, które mają martwe zdjęcie — i tylko im.

Przestawienie tych dwóch linii wyłącza cały mechanizm **bez żadnego objawu**.

## 3. Zakres naprawy — suma kontrolna 10

```
zasieg                                       martwych_gfx  produktow  gfx_ids
OSIAGALNY: filtr zdjec go obejmie                       6          5  6895,8573,8574,8645,8659,8661
POZA: brak wiersza w src_shoper_products                1          1  7751          (produkt 6321)
POZA: produkt skipowany na stale_stock_rows             3          3  8202,8416,8419 (6544,6672,6675)
```

Filtr czyści **6 z 10** martwych `gfx_id` w **5 z 9** dotkniętych produktów.
Pozostałe 4 gfx / 4 produkty należą do **PATCH 3**, który jest osobnym taskiem.

Prognoza: `5141` 4→2, `5326` 2→1, `6837` 2→1, `6844` 3→2, `6845` 3→2 zdjęcia.
`844` produkty bez martwych zdjęć → hash niezmieniony → **zero churnu**.

## 4. Cztery rozstrzygnięcia wymagane przed implementacją

| pytanie | rozstrzygnięcie |
|---|---|
| wpływ na `source_hash` / refresh | filtr przed akumulacją; hash zmienia się dokładnie 5 produktom; potwierdzone testem, nie założone |
| deterministyczny wybór `main` | bez kodu — filtr redukuje podwójny `is_main` z `5` produktów do `0`; determinizm daje istniejące `ORDER BY sort_order, gfx_id` przy `gfx_id` = PK |
| `is_hidden` | bez zmiany; `0` z `1438` wierszy; to polityka kanału, nie higiena RAW |
| `6544` / `6672` / `6675` | poza zasięgiem — jedyny stock każdego jest `missing`, skip wyprzedza blok zdjęć; PATCH 3 |

## 5. Poziom dowodu

```
php -l                        PASS                          statically reviewed
harness filtra                85/85 PASS                    runtime tested — LOGIKA FILTRA
pelny przebieg buildera       NIE WYKONANY                  poza kontraktem
```

Harness — cztery niezależne mechanizmy dowodowe:

1. blok pętli wycinany **programowo z faktycznego pliku**, nie przepisywany,
2. krzyżowa kontrola granic bloku: naiwne liczenie klamer vs `token_get_all()`;
   test negatywny (wstrzyknięta niesparowana klamra w komentarzu) → `BLAD`, kod `2`,
3. asercja hash-input: `data_json` wierszy pominiętych nie może wejść do akumulacji,
4. asercja hashowa z oczekiwaniem liczonym **z fixtury**; test mutacyjny
   (predykat → `if (false)`) → `43 FAIL`, czyli asercje łapią wyłączenie filtra.

**Czego ten task NIE udowodnił:** stanu „po" w bazie. Rebuild wykonuje operator —
skrypt ładuje `config.php` i wykonuje realny zapis do `products`.

## 6. Review

Pięciu reviewerów, dwie pełne rundy.

```
runda 1   code APPROVE · db-data OK · security SAFE · architecture CHANGES REQUIRED · test BLOCKED
runda 2   code CHANGES REQUIRED (komentarze + docs) · db-data OK · security SAFE
          architecture kod APPROVE · test PASS (odwolal BLOCKED)
```

Trzy blockery test-reviewera z rundy 1 rozstrzygnięte tak:

- „brak przed i po" — „przed" istnieje i jest zapisane; „po" niewykonalne w kontrakcie
- „brak testu wersjonowanego" — poza kontraktem, patrz finding F6
- „nieprzetestowany downstream przy `images: []`" — **obalony danymi**: żaden osiągalny
  produkt nie spada do zera zdjęć, `33` produkty mają pustą listę już dziś, a **żaden**
  z dotkniętych produktów nie ma wiersza w `alg_offers`

## 7. Uwaga dla integratora D+E

**Integrator musi przy scalaniu D+E zsynchronizować opis w nagłówku
`cron/shoper_reconcile_product_images.php` z nowym zachowaniem buildera.**

Nagłówek mówi dziś, że builder czyta wszystkie wiersze zdjęć bez filtra stanu.
Po tej zmianie to nieprawda. Pliku celowo nie ruszano — branch E już go zmienia.

## 8. Weryfikacja po rebuildzie — protokół dla operatora

Do wykonania po uruchomieniu buildera w trybie `refresh`. Nie wyznacza to
kolejności rebuildu — ta należy do koordynatora.

1. `5141` → 2, `5326` → 1, `6837` → 1, `6844` → 2, `6845` → 2 zdjęcia
   w `$.integrator.images`; żaden z `gfx_id` `8573, 8574, 6895, 8645, 8659, 8661`
   nie może tam zostać
2. `5116` — `updated_at`, `source_hash` i `purchase_price_net` **bez zmian**
   (kontrola regresji; jakakolwiek zmiana = STOP)
3. `6321`, `6544`, `6672`, `6675` — `updated_at` **bez zmian**; potwierdza,
   że są odcięte upstream, a nie że filtr je „naprawił"
4. liczba wierszy `products` ze zmienionym `updated_at` = dokładnie `5`
5. `sys_logs`: dokładnie `5` wpisów `STALE_IMAGES_FILTERED`, **zero**
   `NO_IMAGES_AFTER_FILTER`. Pojawienie się tego drugiego = dane rozeszły się
   z pomiarem, zatrzymać i przeanalizować
6. `SELECT product_id, SUM(is_main) FROM src_shoper_product_images
   WHERE source_state='present' GROUP BY product_id HAVING SUM(is_main) <> 1`
   → zero wierszy
7. **drugi przebieg `refresh`** — te pięć produktów ma dać `SKIP (unchanged)`
   i zero nowych wpisów w `sys_logs`; dowód idempotencji

Baseline „przed" (`zweryfikowano: 2026-08-19`):

```
produkt  zdjec  source_hash
  5116       3  f78fe57c02163e7a1dfa90f7fb62ba25aac85970   <- kontrola regresji
  5141       4  e2280ee999934cdf62d514c0705101709a733ef2
  5326       2  10a9c24f7a9fe27dcf4c0fb9eaabcf7f570bc3a2
  6837       2  b32176cc3769a4e52330251316599f57e45d0b0e
  6844       3  36d191a046704c5068de9fe381c85cf38ab1cd92
  6845       3  6f32769e3b3001f3261e6aa606408adfdc648c6f
```

Uwaga o czasie: stan buildera to `{"mode":"refresh","last_id":0}`, a
`build_products_limit` w szablonie wynosi `50` przy `852` produktach — pełny obieg
to około `18` uruchomień.

---

# FINDINGS DO DECYZJI KOORDYNATORA

**To NIE jest zatwierdzony backlog.** To znaleziska z dwóch rund review tego taska,
świadomie **nieprzeniesione** do `docs/06_BACKLOG_NOW.md`. Każde wymaga osobnej
decyzji, czy w ogóle wchodzi do oficjalnej kolejki i w jakim brzmieniu.

Żadne z nich nie blokuje kodu tej gałęzi.

## F1. `$.main_image` to druga, niefiltrowana ścieżka zdjęcia

`src_shoper_products.data_json` niesie `$.main_image.gfx_id`, który przechodzi do
`products.raw_json` **bez filtra**. Zmierzone `2026-08-19`: `main_image` ma `0`
czytelników w całym repo, a martwy wskazuje wyłącznie u `6544` / `6672` / `6675`,
czyli u produktów i tak odciętych. Drugi klucz z `gfx_id` (`$.stock.gfx_id`) jest
`NULL` we wszystkich `852` wierszach.

Cel „`raw_json` bez martwych zdjęć" jest więc spełniony **tylko dla `$.integrator.images`**.

Do rozważenia przy PATCH 3.

## F2. Sygnał logowy nie obejmuje najgorszych przypadków

`STALE_IMAGES_FILTERED` i `NO_IMAGES_AFTER_FILTER` powstają w bloku zdjęć, więc
produkty odcięte wcześniej (`stale_stock_rows`, brak wiersza w RAW) nie generują
żadnego wpisu. **Brak wpisów NIE oznacza „katalog czysty"** — cztery najgorsze
przypadki są z definicji ciche. Udokumentowane w komentarzu w kodzie.

## F3. `NO_IMAGES_AFTER_FILTER` — ścieżka strukturalnie nieosiągalna

Realna populacja `0`: jedyne produkty tracące wszystkie zdjęcia to ta sama czwórka
odcięta wcześniej. Gałąź wykona się po raz pierwszy dopiero na produkcji. Należy
do kategorii „ścieżki nigdy niewykonane na żywych danych".

## F4. Niezmiennik „jeden `is_main`" jest obserwowany, nie egzekwowany

Po filtrze `818` produktów ma dokładnie jeden `is_main`, zero ma dwa. Ale filtr
wprowadza **nowy** mechanizm mogący dać produkt ze zdjęciami i **zerem** `is_main`.
Degradacja jest łagodna (v2 sortuje `is_main DESC, sort_order ASC`), ale nic tego
nie pilnuje. Do rozważenia: monitoring `SUM(is_main) <> 1` po stronie `present`.

## F5. Filtr zdjęć jest podporządkowany bramce stocków

Produkt odcięty na `SKIP_INCOMPLETE_STOCKS` ma zamrożone **wszystkie** pozostałe
wymiary, łącznie z martwym URL zdjęcia — czyli produkty w najgorszym stanie
źródłowym są jedynymi, których `raw_json` nie zostanie posprzątany.

Uwaga architekta: nie utrwalać skipu jako kontraktu. Docelowym kształtem jest reguła
derywacji z PATCH 3 (`stock = 0` + `availability_status`), nie skip całego produktu.
Gdy to nastąpi, zależność znika sama.

## F6. Test filtra żyje poza repo — trzecie wystąpienie tego samego długu

Harness (85/85 PASS, z testem mutacyjnym i krzyżową kontrolą ekstrakcji tokenizerem)
istniał wyłącznie w scratchpadzie sesji. Dodanie pliku do `tests/` było poza kontraktem.

Wcześniejsze dwa wystąpienia: walidator strony sweepu stocków oraz funkcje czyste
sweepu zdjęć. Dopóki tego nie ma, każda przyszła zmiana pętli zdjęć jest niechroniona.

## F7. Kolejność deployu — builder czyta `source_state` z DWÓCH tabel RAW

Dotychczasowe ostrzeżenie wymieniało tylko `src_shoper_product_stocks`. Po tej zmianie
dotyczy także `src_shoper_product_images`. Upload buildera przed migracją DDL
**którejkolwiek** wywraca **cały** build na `Unknown column`, nie pojedynczy produkt.

Do rozważenia: DDL obu tabel RAW → weryfikacja schematu → dopiero builder.
Dotyczy też zapisu w `HANDOFF_SHOPER_FOUNDATION.md`, który wymienia jedną tabelę.

## F8. Propozycje do plików spoza kontraktu

- `docs/01_ARCHITECTURE.md` — nie wspomina `source_state` ani razu, a to pierwszy
  kontrakt danych przecinający dwie warstwy. Proponowany jeden akapit z regułą:
  fail-closed tam, gdzie niekompletne wejście psuje wartość wystawianą na zewnątrz
  (cena); fail-open tam, gdzie psuje wyłącznie cache detekcji zmian (`source_hash`).
- `docs/07_OPERATOR_MANUAL.md` — kolejność `fetch → reconcile → build` nie jest nigdzie
  zadeklarowana. Builder przed reconcilerem przepuszcza martwe zdjęcia; reconciler
  przestający chodzić zamraża `source_state` na optymistycznym `present`.

## F9. Drobne, świadomie nienaprawione

- duplikacja licznika: `kept=N` w `STALE_IMAGES_FILTERED` powiela `IMAGES=N`
  z istniejącego `echo` — kosmetyka
- brak spójnego snapshotu między builderem a reconcilerem (osobne nazwy blokad,
  równoległy `--apply` może przestawić stan w trakcie przebiegu) — wzorzec identyczny
  jak przy stockach, nieutworzony przez tę zmianę
- sonda `filterReachableImageUrls()` w v2 **nie jest** duplikatem tego filtra: sonda
  pyta „czy URL odpowiada teraz", filtr pyta „czy wiersz istnieje u dostawcy".
  Builder składa URL syntetycznie, więc wiersz `present` nadal może dać `404`.
  Twarda bramka wysyłki to `NO_VALID_IMAGES`; `NO_IMAGES` jest tylko warningiem.

---

## Czego NIE zrobiono — świadomie

- nie ruszono PATCH 3, Allegro, reconcilerów, wspólnej warstwy sync-run
- nie ruszono allowlisty stocków ani ścieżki `SKIP_INCOMPLETE_STOCKS`
- nie zmieniono schematu bazy — zero DDL
- nie dodano bramki fail-closed na braku zdjęć (to warstwa kanału)
- nie dodano reguły wyboru zdjęcia głównego (populacja problemu = 0)
- nie usunięto `is_hidden` z zapytania
- nie uruchomiono buildera, bez push, bez deployu, bez zapisu do bazy
