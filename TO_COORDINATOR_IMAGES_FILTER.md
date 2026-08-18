# TO_COORDINATOR — Filtr martwych zdjęć w builderze

Data: 2026-08-19
Gałąź: `feat/shoper-images-filter` (z `f042eaa`)
Status: **READY_FOR_INTEGRATION** — z jednym nazwanym warunkiem przed scaleniem
Deploy: **NIE** · Push: **NIE** · Zapis do bazy w tym tasku: **NIE** · Rebuild: **NIE**

---

## 0. WARUNEK NUMER 1 PRZED SCALENIEM — przeczytaj przed merge

**Nagłówek `cron/shoper_reconcile_product_images.php` po tej zmianie twierdzi nieprawdę.**

Sekcja „Czego ten skrypt świadomie NIE robi" mówi:

```
 *   - nie zmienia cron/shoper_build_products.php, ktory nadal czyta WSZYSTKIE
 *     wiersze zdjec produktu bez filtra stanu. Oznaczenie source_state jest
 *     tu zapisem prawdy o zrodle, a nie bramka dla buildera.
```

Od `2026-08-19` jest dokładnie odwrotnie. Ten plik był **zamrożony kontraktem**
(operator jawnie wyłączył zmiany w reconcilerach), więc korekta **nie została
wykonana** i jest decyzją operatora.

Proponowana treść zastępcza:

```
 * Czego ten skrypt swiadomie NIE robi:
 *   - nie dotyka tabeli products. Oznaczenie source_state jest tu zapisem prawdy
 *     o zrodle. Konsumentem tego zapisu jest od 2026-08-19
 *     cron/shoper_build_products.php, ktory pomija wiersze 'missing' przy budowie
 *     $.integrator.images (patrz: STALE_IMAGES_FILTERED).
```

Dlaczego to nie jest kosmetyka: nagłówek reconcilera zdjęć jest **wzorcem dla
kolejnych encji**. Dziś uczy zasady odwrotnej do obowiązującej, więc ktoś planujący
PATCH 3 albo sweep tabel wysyłkowych przeczyta go jako opis stanu i albo zaplanuje
pracę już wykonaną, albo doda drugi filtr.

Rozjazd jest **dodatkowo odnotowany w komentarzu w samym builderze**, żeby przeżył
merge nawet gdyby ten plik zaginął.

---

## 1. Co zostało zrobione

Jeden plik kodu, dwa pliki docs, dwa pliki przekazania.

```
cron/shoper_build_products.php   filtr zdjec po source_state
docs/00_CURRENT_STATE.md         sekcja "Zdjecia" BLOCKER -> rozwiazany, protokol weryfikacji
docs/06_BACKLOG_NOW.md           TERAZ -> rebuild, 10 nowych pozycji z review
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

Kod wykonawczy to **21 linii**. Reszta diffu to komentarze niosące ustalenia review.

## 2. Dlaczego filtr musi stać przed akumulacją hashu

To jest jedyny nieoczywisty element całej zmiany.

`$sourceHash` liczy się m.in. z `$imagesJsonUsed`, która akumuluje `data_json`
pobranych wierszy. Gdyby martwy wiersz nadal do niej wchodził, hash zostałby
identyczny, tryb `refresh` dałby `SKIP (unchanged)` i naprawa **nigdy nie dotarłaby
do `products`**. Wyrzucenie go z akumulacji zmienia hash dokładnie tym produktom,
które mają martwe zdjęcie — i tylko im.

## 3. Zakres naprawy — suma kontrolna 10

```
zasieg                                       martwych_gfx  produktow  gfx_ids
OSIAGALNY: filtr zdjec go obejmie                       6          5  6895,8573,8574,8645,8659,8661
POZA: brak wiersza w src_shoper_products                1          1  7751          (produkt 6321)
POZA: produkt skipowany na stale_stock_rows             3          3  8202,8416,8419 (6544,6672,6675)
```

Filtr czyści **6 z 10** martwych `gfx_id` w **5 z 9** dotkniętych produktów.
Pozostałe 4 naprawi PATCH 3 wraz z rozstrzygnięciem sieroty `6321`.

Prognoza: `5141` 4→2, `5326` 2→1, `6837` 2→1, `6844` 3→2, `6845` 3→2 zdjęcia.
`844` produkty bez martwych zdjęć → hash niezmieniony → **zero churnu**.

## 4. Cztery rozstrzygnięcia wymagane przed implementacją

| pytanie | rozstrzygnięcie |
|---|---|
| wpływ na `source_hash` / refresh | filtr przed akumulacją; hash zmienia się dokładnie 5 produktom; potwierdzone testem, nie założone |
| deterministyczny wybór `main` | bez kodu — filtr redukuje podwójny `is_main` z `5` produktów do `0`; determinizm daje `ORDER BY sort_order, gfx_id` przy `gfx_id` = PK |
| `is_hidden` | bez zmiany; `0` z `1438` wierszy; to polityka kanału, nie higiena RAW |
| `6544` / `6672` / `6675` | poza zasięgiem — jedyny stock każdego jest `missing`, skip wyprzedza blok zdjęć; PATCH 3 |

## 5. Poziom dowodu

```
php -l                        PASS                          statically reviewed
harness filtra                85/85 PASS                    runtime tested — LOGIKA FILTRA
  - blok wyciety programowo z faktycznego pliku
  - krzyzowa kontrola granic: licznik klamer vs tokenizer PHP (zgodne)
  - test negatywny: wstrzykniecie niesparowanej klamry -> BLAD, kod 2
  - test mutacyjny: predykat -> if(false) -> 43 FAIL (asercje lapia awarie)
  - asercja hashowa: sha1 wzorem z pliku, zmienia sie dla 5, stala dla 5116
pomiary bazy                  wszystkie zweryfikowane niezaleznie przez db-data-reviewer
pelny przebieg buildera       NIE WYKONANY                  poza kontraktem
```

**Czego ten task NIE udowodnił:** stanu „po" w bazie. Rebuild wykonuje operator —
skrypt ładuje `config.php` i wykonuje realny zapis do `products`.

## 6. Review

Pięciu reviewerów, dwie pełne rundy.

```
runda 1   code APPROVE · db-data OK · security SAFE · architecture CHANGES REQUIRED · test BLOCKED
runda 2   code CHANGES REQUIRED (komentarze+docs) · db-data OK · security SAFE
          architecture kod APPROVE, B1 = pozycja operatora · test PASS (odwolal BLOCKED)
```

Wszystkie blockery są albo naprawione, albo jawnie przeniesione do backlogu
z uzasadnieniem. Nic nie zniknęło bez śladu — pełna lista w `docs/06_BACKLOG_NOW.md`,
sekcja „Znaleziska review filtra zdjęć" (10 pozycji).

Trzy blockery test-reviewera z rundy 1 rozstrzygnięte tak:

- „brak przed i po" — „przed" istnieje i jest zapisane; „po" niewykonalne w kontrakcie
- „brak testu wersjonowanego" — poza kontraktem, trzecie odnotowanie w backlogu
- „nieprzetestowany downstream przy `images: []`" — **obalony danymi**: żaden osiągalny
  produkt nie spada do zera zdjęć, `33` produkty mają pustą listę już dziś, a **żaden**
  z dotkniętych produktów nie ma wiersza w `alg_offers`

## 7. Co koordynator musi zrobić

1. **Rozstrzygnąć warunek numer 1** (sekcja 0) — przed merge.
2. Zdecydować o trzech propozycjach do plików spoza kontraktu: akapit o `source_state`
   w `docs/01_ARCHITECTURE.md`, kolejność `fetch → reconcile → build`
   w `docs/07_OPERATOR_MANUAL.md`, uzupełnienie `HANDOFF_SHOPER_FOUNDATION.md`
   o drugą tabelę RAW w kolejności DDL.
3. Zaplanować rebuild `products` — protokół weryfikacji w `docs/00_CURRENT_STATE.md`,
   sekcja „Następny krok". Pełny obieg to ok. `18` uruchomień przy `build_products_limit = 50`.

## 8. Czego NIE zrobiono — świadomie

- nie ruszono PATCH 3, Allegro, reconcilerów, wspólnej warstwy sync-run
- nie ruszono allowlisty stocków ani ścieżki `SKIP_INCOMPLETE_STOCKS`
- nie zmieniono schematu bazy — zero DDL
- nie dodano bramki fail-closed na braku zdjęć (to warstwa kanału)
- nie dodano reguły wyboru zdjęcia głównego (populacja problemu = 0)
- nie usunięto `is_hidden` z zapytania
- bez push, bez deployu, bez zapisu do bazy
