# TO_COORDINATOR — Images Reconciler Hardening

Data: 2026-08-19
Gałąź: `feat/images-reconciler-hardening` (odbita dokładnie z `f042eaa`)
Status: **READY_FOR_INTEGRATION**
Deploy: **NIE** · Push: **NIE** · Zapis do bazy w tym tasku: **NIE**

---

## 1. Co zostało zrobione

Domknięty defekt zapisany w poprzednim tasku jako pierwsza pozycja do naprawy:
`cron/shoper_reconcile_product_images.php` nie miał dwóch zabezpieczeń, które ma
jego bliźniak dla stocków i które plik stocków jawnie nakazywał przenosić razem.

Delta kodu wykonywalnego — dokładnie trzy miejsca, nic poza nimi:

```
:503-506   $pdo->rollBack()  ->  if ($pdo->inTransaction()) { $pdo->rollBack(); }
:583       + unset($e);
:584-...   $lock->release()  ->  try { release() } catch {} + try { $lock = null } catch {}
```

Reszta zmian w pliku to komentarze i notka w nagłówku. `+123 / -2` na pliku,
z czego kod wykonywalny to `13` linii dodanych i `2` usunięte.

## 2. Poziom dowodu — nazwany wprost

```
php -l  images / stocks / lib/CronLock.php          PASS   runtime
harness CronLock, 3 warianty x 2 ustawienia         PASS   runtime NA HARNESSIE
harness rollBack, 2 warianty                        PASS   runtime NA HARNESSIE
harness obie awarie naraz, 2 warianty               PASS   runtime NA HARNESSIE
sam plik cron/shoper_reconcile_product_images.php   NIE URUCHOMIONY
```

**Plik nie był uruchomiony i nie wolno tego zapisu odczytać inaczej.** Ładuje
`config.php`, więc uruchomienie łamie HARD RULE dostępu do bazy. Harness odtwarza
strukturę ramek (obiekt tworzony w `wykonaj()`, przypisany do `&$lock`, wyjątek
rzucony po przypisaniu, globalny `try/catch/finally`) oraz kolejność z
`lib/CronLock.php:32-44`. Zgodność struktury potwierdził niezależnie test-reviewer,
który odtworzył wszystkie wyniki u siebie.

Zmierzone (PHP 8.2.12):

```
wariant                          ignore_args=Off   ignore_args=On
bez zadnej z trzech czesci             exit 255         exit 255
sam try/catch wokol release()          exit 255         exit 255
komplet (a)+(b)+(c)                    exit 1           exit 1

rollBack bez oslony            -> "There is no active transaction" (przyczyna zgubiona)
rollBack z oslona              -> pierwotna przyczyna przezywa
obie awarie naraz, bez oslon   -> exit 255 + zgubiona przyczyna
obie awarie naraz, z oslonami  -> exit 1  + pierwotna przyczyna
```

Drugi wiersz jest powodem, dla którego trzech części nie wolno przenosić osobno.

## 3. Review — pięciu reviewerów równolegle

Wszyscy z warunkiem wyzwalającym. **Żaden nie zgłosił blockera.**

```
code-reviewer          APPROVE / PASS
test-reviewer          PASS
db-data-reviewer       PASS
architecture-reviewer  PASS + 3 WARNING
security-reviewer      PASS + 3 WARNING, zero BLOCKER
```

Nie pominięto żadnego reviewera.

## 4. Co naprawiono po review

- kotwica wzorca w backlogu zmieniona z `stocks:497` na zakres `485-518`.
  `497` to początek `finally`, więc część `(b)` `unset($e)` z linii `485`
  wypadała poza kotwicę — czyli zapis ostrzegający przed rozdzielaniem części
  sam wskazywał 2 z 3 (code-reviewer)
- nagłówek pozycji w backlogu z „ZAMKNIĘTE" na „ROZWIĄZANY W DWÓCH TRZECICH",
  bo trzy linie niżej stoi otwarty checkbox (architecture-reviewer)
- dopisana pozycja `1b` w backlogu: naprawa u źródła w `lib/CronLock.php`
  (architecture-reviewer) — szczegóły w §5
- dopisane ostrzeżenie, że **liczba kopii nie jest kryterium** wyboru wariantu
  przy ekstrakcji, z kontrprzykładami z tej samej tabeli (architecture-reviewer)
- tabela repro uzupełniona o `ignore_args=On`; usunięty stały się zbędny zapis
  „wartości na hostingu nie zweryfikowano", bo kod działa przy obu (code-reviewer)
- dopisany TRIPWIRE o `PDO::ATTR_PERSISTENT` (security-reviewer §4)
- dopisany znany koszt na ścieżce sukcesu (code-reviewer §2) — w kodzie i w docs
- złagodzone absolutne „wyłącznie `new PDO()` produkuje Access denied" —
  MySQL odmawia też na poziomie zapytania (code-reviewer §4)

## 5. NAJWAŻNIEJSZA POZYCJA DO DECYZJI — naprawa u źródła

Zweryfikowane samodzielnie, nie przyjęte od reviewera:

```
new CronLock            12 plikow
jawny $lock->release()  ZERO trafien w cron/shoper_fetch_*.php  (5 plikow)
```

Obejście `(a)+(b)+(c)` pokrywa **2 z 12** miejsc. Pięć fetcherów nie ma jawnego
`release()` — ich jedyną ścieżką zwolnienia blokady jest właśnie rzucający
destruktor, więc obejścia lokalnego **nie da się tam zastosować**. Profil ryzyka
jest tam wyższy niż w reconcilerach: fetcher stocków to 51 stron i ok. 150 s
na żywym połączeniu. Jeden z tych plików jest wdrożony na hosting.

Naprawa u źródła to trzy linie w `lib/CronLock.php:41-44`:

```php
public function __destruct()
{
    try { $this->release(); } catch (\Throwable $ignorowany) {}
}
```

Po niej komplet `(a)+(b)+(c)` w obu reconcilerach staje się zbędny.
**Wariantu „`$locked = false` PRZED `execute()`" nie rekomendujemy** — zmienia
kontrakt klasy, oznaczając blokadę jako zwolnioną przy błędach innych niż
zerwane połączenie.

Do tej pory ta wiedza istniała **wyłącznie** w nagłówku
`cron/shoper_reconcile_product_stocks.php:76-78`, czyli w pliku przewidzianym
do rozpuszczenia przy ekstrakcji. Nowy, obszerniejszy nagłówek pliku images
przepisał mechanizm, a to jedno zdanie pominął. Teraz jest w backlogu jako `1b`.

## 6. Findingi zapisane, nie naprawione

**`@file_put_contents` — wyłączone z zakresu decyzją operatora, bez wpisu do backlogu.**

```
images:543   @file_put_contents(...)
stocks:451    file_put_contents(...)   bez malpy
```

Security-reviewer zwrócił uwagę na rzecz odwracającą domyślną intuicję:
**tu utwardzony jest wariant images, nie stocks.** `@` tłumi warning PHP, który
wydrukowałby ścieżkę i przyczynę na wyjście, a wykrycie porażki i tak działa
przez `=== false`. Przy ekstrakcji wybrać wariant **images**. Heurystyka
„stocks = wersja utwardzona" wybrałaby tu gorzej.

**Pozostałe, zapisane do backlogu:**

- nieme `catch` w `finally` — po udanym commicie pad połączenia daje dziś
  exit `0` i zero śladu. Do rozstrzygnięcia dla OBU kopii naraz przy ekstrakcji
- `getTraceAsString()` jako sink danych połączeniowych, `10` wystąpień w `9` plikach
- `*.md` z katalogu głównego repo poza listą wykluczeń deployu

**Zapisane wyłącznie tutaj, bez wpisu do backlogu:**

- nagłówek pliku images ma dziś `130` linii i niesie dane operacyjne
  (lista `gfx_id`, `sys_logs id 1040`, daty), a własna reguła pliku nakazuje
  aktualizować tę listę po każdym `--apply` — czyli edytować kod wykonywalny
  z powodu niekodowego. Każda taka edycja przesuwa kotwice liniowe w docs.
  Ten cykl już raz zadziałał: kotwice `:453`/`:499` unieważnił commit `f042eaa`,
  który sam rozszerzył nagłówek. Miejsce tych danych to `docs/00_CURRENT_STATE.md`
- `catch (Throwable $ignorowany)` — nieużywane zmienne; PHP 8 pozwala
  na `catch (Throwable)`. Zostawione dla parytetu ze stockami
- wewnętrzna sprzeczność sformułowań o tym, co trzyma trace (`:601` vs `:563`) —
  dług skopiowany ze stocków, nie wprowadzony tutaj

## 7. Korekta alarmującego findingu security

Security-reviewer zgłosił jako najpoważniejszy wektor: `getTraceAsString()` miałby
wynosić **hasło do bazy w całości**, jeżeli ma poniżej 16 znaków.

**Zweryfikowane sondą lokalną i CZĘŚCIOWO OBALONE** (PHP 8.2.12, fikcyjne
poświadczenie, host bez nasłuchu — zero kontaktu z realną bazą):

```
#0 ... PDO->__construct('mysql:host=127....', 'fikcyjny_user',
                        Object(SensitiveParameterValue), Array)
#1 ... Db->__construct(Array)
```

PHP 8.2+ oznacza parametr hasła w `PDO::__construct` jako `#[\SensitiveParameter]`,
więc `getTraceAsString()` renderuje `Object(SensitiveParameterValue)` niezależnie
od długości hasła. Ramka `Db->__construct` renderuje samo `Array`.

**Hasło nie wycieka.** Wyciekają: użytkownik bazy w całości oraz prefiks DSN
z nazwą hosta (obcięty do 15 znaków) — czyli ta sama klasa danych co w istniejącej
pozycji o treści wyjątku na stdout, o mniejszej wadze niż hasło, ale niezerowej.

Zastrzeżenie, które trzeba domknąć: ochrona zależy od wersji PHP. Na PHP < 8.2
hasło renderowałoby się normalnie. **Wersji interpretera na hostingu nie
zweryfikowano** — docs odwołują się do `php83`, co byłoby bezpieczne, ale to
nie jest to samo co pomiar.

## 8. Następny krok

Kolejność rekomendowana, każda pozycja to osobna decyzja:

1. **`lib/CronLock.php` — naprawa u źródła.** Trzy linie, 12 miejsc użycia,
   zero zmiany ścieżki szczęśliwej. Odblokowuje usunięcie obejść z reconcilerów.
2. **Ekstrakcja wspólnej warstwy** — nadal otwarta, koszt po tej zmianie
   nieznacznie wzrósł, nie spadł.
3. **Filtr martwych zdjęć w builderze** — to nadal pozycja `TERAZ` w backlogu
   i jedyna blokująca końcowy rebuild oraz Allegro. Ten task jej nie dotknął.

Weryfikacja tej zmiany na żywych danych należy do operatora:

```
php cron/shoper_reconcile_product_images.php      (dry-run, bez --apply)
oczekiwane: exit 0, present 1428 / suspect 0 / missing 10 / undefined 0,
            liczba przejsc stanu 0, ZERO nowych wierszy w sys_logs
```

## 9. Czego ten task nie zrobił

Bez `push`. Bez deployu. Bez zapisu do bazy. Bez uruchamiania reconcilera.
Bez zmian w `lib/CronLock.php`, w `cron/shoper_build_products.php`
i w pozostałych dwóch reconcilerach. Bez ekstrakcji wspólnej warstwy.
