# HANDOFF — Filtr martwych zdjęć w builderze

Dokument przekazania dla następnego wykonawcy.
Data: 2026-08-19 · Gałąź: `feat/shoper-images-filter` (z `f042eaa`) · Stan: `READY_FOR_INTEGRATION`

**Ten plik nie jest źródłem prawdy.** Jest zapisem stanu na `2026-08-19`.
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
poświadczeniem aplikacyjnym, co łamie HARD RULE także w trybie dry-run. Uruchamia je operator.

PHP do lintu jest na maszynie, ale **nie w `PATH`**: `C:\xampp\php\php.exe`.

## 1. Gdzie jest kod

```
galaz    feat/shoper-images-filter
baza     f042eaa  (docs: sync Shoper foundation state after stocks+images integration)
zmiana   cron/shoper_build_products.php + 2 pliki docs + 2 pliki przekazania
```

Kod wykonywalny zmiany, zmierzony mechanicznie wobec `f042eaa` (linie diffu bez
komentarzy i bez pustych): **`+22` / `-1`, netto `+21`**. Trzy miejsca
w `cron/shoper_build_products.php`:

- lista kolumn zapytania o zdjęcia (dołożone `source_state`)
- filtr w pętli po `$imageRows`
- blok logowy po bramce `SKIP (unchanged)`

Reszta diffu to komentarze niosące ustalenia z dwóch rund review — nie usuwaj ich
bezmyślnie, kilka z nich to jedyny zapis rozstrzygnięć.

## 2. Jedna rzecz, którą musisz zrozumieć, zanim ruszysz ten kod

**Filtr MUSI stać przed `$imagesJsonUsed .=`.**

`$sourceHash` liczy się m.in. z tej akumulacji. Gdyby odfiltrowany wiersz nadal do niej
wchodził, hash zostałby identyczny, tryb `refresh` dałby `SKIP (unchanged)` i naprawa
nigdy nie dotarłaby do `products`. Przestawienie tych dwóch linii wyłącza cały mechanizm
**bez żadnego objawu** — testy nadal by przeszły, gdyby nie asercja hashowa w harnessie.

## 3. Stan danych (`zweryfikowano: 2026-08-19`, read-only)

```
src_shoper_product_images   1438 wierszy / 822 produkty
                            present 1428 · missing 10 · suspect 0
                            is_hidden = 1 -> 0 wierszy w calej tabeli
products                     853 wiersze, MAX(updated_at) 2026-08-18 02:12:55
                             33 produkty maja integrator.images = [] JUZ DZIS
alg_offers                    13 ofert, ZERO dla produktow dotknietych ta zmiana
stan buildera                {"mode":"refresh","last_id":0}
```

Dziesięć martwych `gfx_id` i ich los:

```
gfx_id  produkt  los
  6895     5326  filtr usunie
  8573     5141  filtr usunie
  8574     5141  filtr usunie
  8645     6837  filtr usunie
  8659     6844  filtr usunie
  8661     6845  filtr usunie
  7751     6321  POZA ZASIEGIEM — brak wiersza w src_shoper_products
  8202     6544  POZA ZASIEGIEM — jedyny stock 6973 = missing -> skip
  8416     6672  POZA ZASIEGIEM — jedyny stock 7101 = missing -> skip
  8419     6675  POZA ZASIEGIEM — jedyny stock 7104 = missing -> skip
```

## 4. Baseline przed rebuildem — punkt odniesienia „przed"

```
produkt  zdjec  source_hash
  5116       3  f78fe57c02163e7a1dfa90f7fb62ba25aac85970   <- KONTROLA NEGATYWNA
  5141       4  e2280ee999934cdf62d514c0705101709a733ef2
  5326       2  10a9c24f7a9fe27dcf4c0fb9eaabcf7f570bc3a2
  6837       2  b32176cc3769a4e52330251316599f57e45d0b0e
  6844       3  36d191a046704c5068de9fe381c85cf38ab1cd92
  6845       3  6f32769e3b3001f3261e6aa606408adfdc648c6f
```

Nazewnictwo, żeby nie pomylić dwóch różnych testów:

- **kontrola negatywna** = `5116` — brak collateral damage; ten produkt nie ma czego filtrować
- **ścieżka pozytywna** = `5141`, `5326`, `6837`, `6844`, `6845`

Protokół weryfikacji po rebuildzie: `docs/00_CURRENT_STATE.md`, sekcja „Następny krok",
siedem punktów z kryteriami STOP.

## 5. Pułapki, na które trafisz

**Kolejność deployu.** Builder czyta `source_state` z **DWÓCH** tabel RAW:
`src_shoper_product_stocks` (od `fab89db`) i `src_shoper_product_images` (od tej zmiany).
Upload buildera przed migracją DDL którejkolwiek wywraca **cały** build na
`Unknown column`, nie pojedynczy produkt. Kolejność: DDL obu tabel → weryfikacja
schematu → dopiero builder.

**Filtr nie obejmuje całego `raw_json`.** Klucz `$.main_image` z `data_json` przechodzi
nieprzefiltrowany i może wskazywać martwy `gfx_id` (dziś: tylko u `6544`/`6672`/`6675`).
Ma `0` czytelników w repo. Nie zakładaj, że `raw_json` jest wolny od martwych zdjęć —
wolna jest **jedna ścieżka**, `$.integrator.images`.

**Brak wpisów w logu nie znaczy „katalog czysty".** `STALE_IMAGES_FILTERED` powstaje
w bloku zdjęć, więc produkty odcięte wcześniej (skip stocków, brak wiersza w RAW)
są z definicji ciche. To dokładnie te cztery najgorsze przypadki.

**Naprawa nie domknie się w jednym runie.** `build_products_limit` w szablonie to `50`
przy `852` produktach — pełny obieg `refresh` to około `18` uruchomień.

**Nie usuwaj allowlisty stocków** `$.stock.stock_id` + `$.options[]`. Sweep,
reconciliation ani ten filtr jej NIE zastępują. Test regresji: `5116`.

## 6. Test — jak go odtworzyć

Harness **nie jest w repo** (dodanie pliku do `tests/` było poza kontraktem — to trzecie
odnotowanie tego samego długu, patrz backlog). Żył w scratchpadzie sesji i z nią zniknie.

Gdybyś go odtwarzał, oto co robił i co warto zachować:

```
1. wycina blok petli foreach ($imageRows as $imgRow) PROGRAMOWO z faktycznego pliku
   (NIE przepisuje recznie) i wykonuje go w domknieciu
2. krzyzowa kontrola granic bloku: naiwne liczenie klamer VS token_get_all()
   — tokenizer zna roznice miedzy klamra w kodzie a w komentarzu/literale
3. asercje per przypadek: zachowane gfx_id i ich kolejnosc, pominiete gfx_id,
   BRAK data_json pominietych w hash-inpucie, ksztalt elementu images[]
4. asercja hashowa: sha1 wzorem z pliku dla starego i nowego imagesJsonUsed;
   oczekiwanie liczone Z FIXTURY, nie z wyniku testowanego kodu
5. przypadki: 5141, 5326, 6837, 6844, 6845, 5116, brzegowy uklad 6544,
   suspect, wartosc nieznana, pusty string, wszystkie missing, brak wierszy,
   'MISSING' wielkimi literami
```

Wynik: **85/85 PASS**.

Dwie pułapki, w które sam wpadłem przy pisaniu tego harnessu — nie powtarzaj ich:

- **`preg_split('/\R/')` bez modyfikatora `/u`** działa na bajtach i traktuje bajt `0x85`
  jak NEL. `0x85` to drugi bajt litery `ą` w UTF-8. Na tym pliku dawało `681` „linii"
  zamiast `671` i mogło uszkodzić wycinany blok. Używaj `explode` po normalizacji CRLF.
- **asercja wyprowadzona z wyniku testowanego kodu jest bezwartościowa.** Pierwsza wersja
  liczyła oczekiwanie jako `$stl !== []`, czyli pytała kod, czy coś odfiltrował, i
  porównywała z tym, co odfiltrował. Po podmianie predykatu na `if (false)` filtr
  przestawał działać, a asercja **raportowała sukces**. Oczekiwanie musi pochodzić
  z fixtury. Sprawdź to testem mutacyjnym, nie na oko.

## 7. Co jest otwarte

Findingi review tego taska są w `TO_COORDINATOR_IMAGES_FILTER.md`, sekcja
**FINDINGS DO DECYZJI KOORDYNATORA** (F1–F9). **To nie jest zatwierdzony backlog** —
celowo nie ma ich w `docs/06_BACKLOG_NOW.md`, dopóki koordynator nie zdecyduje,
które wchodzą do oficjalnej kolejki.

Najważniejsze trzy:

1. **`$.main_image` niefiltrowany** (F1) — do rozstrzygnięcia przy PATCH 3.
2. **Test poza repo** (F6) — trzecie wystąpienie tego samego długu.
3. **Kolejność deployu wobec dwóch tabel RAW** (F7).

Osobno, dla integratora: przy scalaniu D+E trzeba zsynchronizować opis w nagłówku
`cron/shoper_reconcile_product_images.php` z nowym zachowaniem buildera. Pliku
celowo nie ruszano, bo branch E już go zmienia.

## 8. Czego NIE ruszać

- allowlisty stocków i ścieżki `SKIP_INCOMPLETE_STOCKS` w tym samym pliku
- `WHERE` i `ORDER BY` zapytania o zdjęcia — `(sort_order, gfx_id)` to porządek liniowy,
  bo `gfx_id` jest kluczem głównym; to on daje determinizm listy
- kształtu elementu `integrator.images` — czyta go `cron/allegro_generate_offer_v2.php`
- pozostałych składników `$sourceHash`
- reconcilerów i wspólnej warstwy sync-run
- sondy `filterReachableImageUrls()` w v2 — **nie jest** duplikatem tego filtra.
  Sonda pyta „czy URL odpowiada teraz", filtr pyta „czy wiersz istnieje u dostawcy".
  Builder składa URL syntetycznie z `gfx_id` i `name`, więc wiersz `present` nadal może
  dać `404` po czyszczeniu cache Shopera. Kto usuwa sondę, musi zachować sprawdzenie
  licznika `NO_VALID_IMAGES` albo awansować `NO_IMAGES` do błędu.
