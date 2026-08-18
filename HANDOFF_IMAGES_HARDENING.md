# HANDOFF — Images Reconciler Hardening

Dokument przekazania dla następnego wykonawcy.
Data: 2026-08-19 · Gałąź: `feat/images-reconciler-hardening` · Stan: `READY_FOR_INTEGRATION`

**Ten plik nie jest źródłem prawdy.** Jest zapisem stanu na `2026-08-19`.
Fakty weryfikuj ponownie na żywym kodzie i żywej bazie.

---

## 0. Zanim cokolwiek zrobisz

Przeczytaj: `CLAUDE.md`, `docs/00_CURRENT_STATE.md`, `docs/06_BACKLOG_NOW.md`.

Dostęp do bazy — wyłącznie konto read-only wskazane w `CLAUDE.md`, sekcja
HARD RULE. Host, baza i użytkownik są tam; **świadomie nie powtarzam ich w tym
pliku**, bo pliki `*.md` z katalogu głównego repo nie są dziś na liście wykluczeń
deployu (pozycja otwarta w `docs/06_BACKLOG_NOW.md`, dodana w tym tasku).
Przed pierwszym zapytaniem: `SELECT CURRENT_USER();` i `SHOW GRANTS FOR CURRENT_USER();`.
Jeżeli konto się nie zgadza albo ma uprawnienia zapisu — **STOP / BLOCKED**.

**Nie uruchamiaj** skryptów z `cron/` — wszystkie ładują `config.php` i łączą się
poświadczeniem aplikacyjnym, co łamie HARD RULE także w trybie dry-run.
Uruchamia je operator.

PHP do lintu jest na maszynie, ale **nie w `PATH`**: `C:\xampp\php\php.exe` (8.2.12).

## 1. Gdzie jest kod

```
galaz          feat/images-reconciler-hardening
baza           f042eaa  docs: sync Shoper foundation state after stocks+images integration
zmienione      3 pliki
```

```
cron/shoper_reconcile_product_images.php   +123 / -2   (kod wykonywalny: +13 / -2)
docs/00_CURRENT_STATE.md                    +78 / -?
docs/06_BACKLOG_NOW.md                     +177 / -?
```

Nowe pliki w rootcie: `TO_COORDINATOR_IMAGES_HARDENING.md`, `HANDOFF_IMAGES_HARDENING.md`.

Nic nie jest wypchnięte. Nic nie jest wdrożone.

## 2. Co dokładnie zmieniono w kodzie

Trzy miejsca, wszystkie na ścieżkach BŁĘDU. Ścieżka sukcesu nietknięta.

```
:503-506   if ($pdo->inTransaction()) { $pdo->rollBack(); }
:583       unset($e);
:584+      try { $lock->release(); } catch (Throwable $ignorowany) {}
           try { $lock = null; }    catch (Throwable $ignorowanyDestruktor) {}
```

**Uwaga: kotwice liniowe starzeją się w tym pliku szybciej niż gdziekolwiek indziej.**
Nagłówek ma 130 linii i rośnie przy każdym runie operacyjnym. Poprzedni zestaw
kotwic (`:453` / `:499`) unieważnił commit, który sam rozszerzył nagłówek o 22 linie.
Szukaj po treści, nie po numerze.

## 3. Mechanizm, którego nie wolno zepsuć

`lib/CronLock.php:32-44` ustawia `$locked = false` dopiero PO udanym `execute()`,
a `__destruct()` woła `release()` bezwarunkowo. Gdy `execute()` rzuci, flaga zostaje
`true` i destruktor woła `release()` ponownie — poza jakimkolwiek `try`.

Obejście ma **trzy części i działa wyłącznie w komplecie**:

```
(a) try/catch wokol $lock->release() w finally
(b) unset($e) na koncu glownego catch
(c) jawne $lock = null w finally, tez w try
```

Zmierzone (PHP 8.2.12, harness):

```
wariant                          ignore_args=Off   ignore_args=On
bez zadnej z trzech czesci             exit 255         exit 255
sam try/catch wokol release()          exit 255         exit 255
komplet (a)+(b)+(c)                    exit 1           exit 1
```

Drugi wiersz to dowód, że przeniesienie części przywraca defekt — dając przy tym
pisemne potwierdzenie, że go nie ma. Przy `ignore_args=Off` część `(b)` jest
load-bearing samodzielnie.

`unset($e)` **nie jest martwym kodem.** Stack trace wyjątku trzyma własny refcount
na obiekcie `CronLock` odczytanym ze slotu argumentu, więc samo `$lock = null`
niczego nie zwalnia.

## 4. Czego ten task NIE zrobił — i co jest najważniejsze dalej

**Właściwa naprawa leży w `lib/CronLock.php`, nie w tych plikach.**

```
new CronLock            12 plikow
jawny release()         ZERO w cron/shoper_fetch_*.php (5 plikow)
```

Obejście pokrywa 2 z 12 miejsc. Pięć fetcherów nie ma jawnego `release()`, więc
ich jedyną ścieżką zwolnienia blokady jest rzucający destruktor i obejścia
lokalnego nie da się tam zastosować. Jeden z nich jest wdrożony na hosting.

Naprawa u źródła — `try/catch` w `__destruct()` — naprawia 12 miejsc naraz
i czyni komplet `(a)+(b)+(c)` zbędnym. Pozycja `1b` w `docs/06_BACKLOG_NOW.md`.

Pozostałe otwarte, w kolejności:

1. `lib/CronLock.php` — naprawa u źródła
2. ekstrakcja wspólnej warstwy sync-run — **nadal otwarta**; punktowe wyrównanie
   dwóch kopii jej nie zastępuje i podniosło jej koszt, nie obniżyło
3. `cron/shoper_reconcile_products.php` — nadal bez obu osłon, status
   `LOCAL TESTED / PASS`, stoi w kolejce deployu
4. **filtr martwych zdjęć w builderze** — to nadal pozycja `TERAZ` w backlogu
   i jedyna blokująca końcowy rebuild oraz Allegro

## 5. Pułapki, na które trafisz

**Reguła większości przy ekstrakcji jest zakazana.** Zapis o „większości 2:1
na rzecz wariantu utwardzonego" opisuje stan liczbowy, nie kryterium. W tej samej
tabeli rozjazdu wariant bezpieczniejszy bywa w mniejszości (`nazwa bazy na stdout`
1:2, `LISTA_PODGLAD` 1:2). Obowiązuje: wygrywa wariant bardziej fail-closed
i mniej ujawniający, niezależnie od liczby kopii.

**`@file_put_contents` — tu utwardzony jest images, nie stocks.** Odwrotnie
niż podpowiada intuicja „stocks = wersja utwardzona". `@` tłumi warning PHP,
który wydrukowałby ścieżkę i przyczynę na wyjście, a wykrycie porażki i tak
działa przez `=== false`. Przy ekstrakcji wybrać wariant images.

**Nieme `catch` gubi sygnał na ścieżce sukcesu.** `finally` wykonuje się także
po `return 0`. Pad połączenia po udanym commicie daje dziś exit `0` i zero śladu.
Kod wyjścia jest poprawny, sygnał ginie. Rozstrzygać dla obu kopii naraz.

**Harnessy zginęły ze scratchpadem.** Nie są w `tests/`. Backlog ma na to otwartą
pozycję. Jeżeli ruszasz ten mechanizm, harness trzeba napisać od nowa — albo,
lepiej, naprawić u źródła i testować jedną klasę zamiast struktury ramek.

## 6. Stan danych — do ponownej weryfikacji, nie do przyjęcia na wiarę

`zweryfikowano: 2026-08-19`, read-only, konto z HARD RULE:

```
src_shoper_product_images   1438   present 1428 / missing 10 / suspect 0
src_shoper_product_stocks   1273   present 1267 / missing  6 / suspect 0
src_shoper_products          852   present  850 / missing  2 / suspect 0
products                     853

sys_sync_runs (shoper / product_images):
  id 9  complete  2026-08-18 02:30:38  distinct_seen 1428   <- R0
  id 8  complete  2026-08-18 02:23:55  distinct_seen 1428   <- R1
```

Ten task **nie zmienił ani jednego wiersza** w bazie.

## 7. Jak zweryfikować tę zmianę po wdrożeniu

Wykonuje operator, nie Claude:

```
php cron/shoper_reconcile_product_images.php      (dry-run, bez --apply)

PASS:  exit 0
       raport: present 1428 / suspect 0 / missing 10 / undefined 0
       liczba przejsc stanu: 0
       ZERO nowych wierszy w sys_logs
STOP:  cokolwiek innego, w szczegolnosci niezerowa liczba przejsc stanu
```

Kontrola read-only po dry-runie:

```sql
SELECT source_state, COUNT(*) FROM src_shoper_product_images GROUP BY source_state;
-- oczekiwane: present 1428, missing 10, bez zmian
SELECT MAX(id) FROM sys_logs;
-- oczekiwane: bez przyrostu
```

Przed deployem obowiązuje dodatkowo otwarta pozycja: sprawdzić `PHP_SAPI` dokładnie
tym wywołaniem, którym pójdzie cron — bramka CLI odrzuca wszystko poza `cli`
kodem `7`, **bez żadnego śladu**, bo stoi przed plikiem logu i przed Loggerem.

## 8. Review tej zmiany

Pięciu reviewerów równolegle, wszyscy z warunkiem wyzwalającym, **zero blockerów**:
`code` APPROVE, `test` PASS, `db-data` PASS, `architecture` PASS + 3 WARNING,
`security` PASS + 3 WARNING.

Pełne rozliczenie znalezisk — co naprawiono, co zapisano, co obalono:
`TO_COORDINATOR_IMAGES_HARDENING.md`.

Jedno znalezisko security zostało **częściowo obalone** własnym pomiarem:
`getTraceAsString()` nie wynosi hasła do bazy, bo PHP 8.2+ oznacza ten parametr
`#[\SensitiveParameter]`. Wynosi użytkownika bazy i prefiks DSN. Szczegóły
i zastrzeżenie o wersji PHP na hostingu — w `TO_COORDINATOR`, §7.
