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
$pdo->rollBack()  ->  if ($pdo->inTransaction()) { $pdo->rollBack(); }
                  +   unset($e);
$lock->release()  ->  try { release() } catch {} + try { $lock = null } catch {}
```

`+13 / -2` linii kodu wykonywalnego. Reszta zmian w pliku to komentarze
opisujące mechanizm `(a)+(b)+(c)` i krótka notka w nagłówku.

**Zakres celowo wąski.** Ten task naprawiał jeden defekt i nie rozbudowywał
backlogu. Wszystko, co reviewerzy znaleźli poza tym defektem, jest w sekcji
`FINDINGS DO DECYZJI KOORDYNATORA` niżej — **nie zostało wdrożone i nie zostało
wpisane do `docs/06_BACKLOG_NOW.md`**.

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
Przy `ignore_args=Off` część `(b)` jest load-bearing samodzielnie; przy `On`
wystarczają `(a)+(c)`. Komplet działa przy obu.

Harnessy leżały w scratchpadzie sesji i **nie są wersjonowane** — spójne
z istniejącą konwencją (tak samo zrobiono przy walidatorze stocków), ale to
realna luka w trwałości dowodu. Backlog ma na to otwartą pozycję od `2026-08-17`
(`Brak testów logiki agregującej sweep`); nie zakładano nowej.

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

## 4. Co naprawiono po review — w granicach zakresu

- kotwica wzorca w backlogu zmieniona z `stocks:497` na zakres `485-518`.
  `497` to początek `finally`, więc część `(b)` `unset($e)` z linii `485`
  wypadała poza kotwicę — czyli zapis ostrzegający przed rozdzielaniem części
  sam wskazywał 2 z 3 (code-reviewer)
- nagłówek pozycji z „ZAMKNIĘTE" na „ROZWIĄZANY W DWÓCH TRZECICH", bo trzy linie
  niżej stoi otwarty checkbox o `shoper_reconcile_products.php` (architecture-reviewer)
- kotwice `images:453` / `:499` poprawione na faktyczne `:475` / `:523`
- tabela rozjazdu: dwa wiersze `nie` → `TAK` dla kolumny images

Wszystko inne, co reviewerzy zaproponowali, jest niżej — **nie wdrożone**.

---

# FINDINGS DO DECYZJI KOORDYNATORA

Poniższe **nie zostały wdrożone i nie są pozycjami backlogu.** To materiał do
rozstrzygnięcia. Każda pozycja jest osobną decyzją i osobnym taskiem.

## F1. Właściwa naprawa leży w `lib/CronLock.php` — NAJWAŻNIEJSZA

Zweryfikowane samodzielnie, nie przyjęte od reviewera:

```
new CronLock            12 plikow
jawny $lock->release()  ZERO trafien w cron/shoper_fetch_*.php  (5 plikow)
```

```
cron/shoper_fetch_products.php          <- WDROZONY NA HOSTING, brak jawnego release()
cron/shoper_fetch_product_stocks.php    <- brak jawnego release()
cron/shoper_fetch_product_images.php    <- brak jawnego release()
cron/shoper_fetch_option_values.php     <- brak jawnego release()
cron/shoper_fetch_producers.php         <- brak jawnego release()
cron/shoper_build_products.php
cron/products_enrich_attributes.php
cron/shoper_reconcile_products.php
cron/shoper_reconcile_product_stocks.php   <- osloniety
cron/shoper_reconcile_product_images.php   <- osloniety (ten task)
lib/shoper_ping.php
scripts/healthcheck/shoper_ping.php
```

Obejście `(a)+(b)+(c)` pokrywa **2 z 12** miejsc. Pięć fetcherów nie ma jawnego
`release()` — ich jedyną ścieżką zwolnienia blokady jest właśnie rzucający
destruktor, więc obejścia lokalnego **nie da się tam zastosować**. Profil ryzyka
jest tam wyższy niż w reconcilerach: fetcher stocków to 51 stron i ok. 150 s
na żywym połączeniu, reconciler to jeden `SELECT` i jeden `UPDATE`.
Jeden z tych plików jest wdrożony na hosting.

Proponowana naprawa u źródła — `lib/CronLock.php:41-44`:

```php
public function __destruct()
{
    try { $this->release(); } catch (\Throwable $ignorowany) {}
}
```

Naprawia 12 miejsc naraz. Ścieżka szczęśliwa nie zmienia się o bit — gałąź działa
wyłącznie wtedy, gdy destruktor i tak by rzucił. Po niej komplet `(a)+(b)+(c)`
w obu reconcilerach staje się **zbędny** (~60 linii komentarza i 20 linii
sterowania do usunięcia), a testowalność przenosi się z kruchej struktury ramek
wywołania do jednej klasy.

**Wariantu „`$locked = false` PRZED `execute()`" nie rekomendujemy** — zmienia
kontrakt klasy, oznaczając blokadę jako zwolnioną przy błędach innych niż
zerwane połączenie.

Uwaga o trwałości tej wiedzy: do `2026-08-19` istniała ona **wyłącznie**
w nagłówku `cron/shoper_reconcile_product_stocks.php:76-78` — czyli w pliku
przewidzianym do rozpuszczenia przy ekstrakcji. Teraz jest tutaj.

## F2. Nieme `catch` gubi sygnał na ścieżce sukcesu

Zmierzone `2026-08-19`. Blok `finally` wykonuje się także po `return 0`.
Gdy połączenie padnie już PO udanym commicie:

```
przed zmiana:  uncaught fatal, exit 255 mimo poprawnego commitu
po zmianie:    exit 0, ZERO sladu — ani na stderr, ani w pliku logu
```

Kod wyjścia jest merytorycznie poprawny (commit się wykonał, dane bezpieczne,
blokada ginie z sesją), ale sygnał o padzie połączenia znika. Oba `catch`
w `finally` są całkowicie nieme — nie logują nawet do pliku.

Świadomie nie dopisano logowania w tym tasku: bliźniak dla stocków ma identyczny
niemy `catch`, a celem było wyrównanie kopii, nie stworzenie nowej delty.
**Do rozstrzygnięcia dla OBU kopii naraz**, najmniejsza poprawka to jedna linia
wyłącznie do pliku logu, nigdy na stderr.

## F3. `getTraceAsString()` — KOREKTA ZASTANEJ POZYCJI BACKLOGU

**To nie jest nowy finding. To sprostowanie pozycji, która już stoi w backlogu**
(`docs/06_BACKLOG_NOW.md:1129-1137`, `zweryfikowano: 2026-08-18`, sekcja
`BEZPIECZEŃSTWO — POZOSTAJE OTWARTE`). Świadomie **nie poprawiłem jej w docs** —
zgodnie z `CLAUDE.md` rozjazd docs z pomiarem pokazuję, a nie naprawiam po cichu,
zwłaszcza że wykraczałoby to poza zakres cleanupu.

Zastany zapis twierdzi, że trace wypisuje *„użytkownika bazy i **prefiks hasła**"*.

Kontekst: `10` wystąpień `getTraceAsString()` w `9` plikach
(`zweryfikowano: 2026-08-19`). Dwa idą na **stdout**
(`cron/shoper_build_products.php:609`, `cron/products_enrich_attributes.php:711`),
osiem do `sys_logs`, czyli do bazy uznanej za skompromitowaną.

Security-reviewer poszedł dalej niż backlog i zgłosił jako najpoważniejszy wektor
w repo, że trace wynosi **hasło do bazy w całości** przy haśle poniżej 16 znaków.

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
z nazwą hosta (obcięty do 15 znaków) — ta sama klasa danych co w istniejącej
pozycji backlogu o treści wyjątku na stdout, o mniejszej wadze niż hasło,
ale niezerowej.

Zastrzeżenie do domknięcia: ochrona zależy od wersji PHP. Na PHP < 8.2 hasło
renderowałoby się normalnie. **Wersji interpretera na hostingu nie zweryfikowano** —
docs odwołują się do `php83`, co byłoby bezpieczne, ale to nie jest to samo
co pomiar.

**Do decyzji koordynatora:** czy poprawić zastany zapis w
`docs/06_BACKLOG_NOW.md:1129-1137`. Waga pozycji spada z „prefiks hasła"
do „użytkownik bazy + prefiks DSN", ale **pozycja nie znika** — user i host
to nadal dane, które nie powinny iść na stdout crona ani do `sys_logs`.
Zmiana wagi ma też skutek uboczny: sąsiednia pozycja „zmierzyć
`zend.exception_ignore_args` na hostingu" przestaje być warunkiem oceny hasła,
a zostaje warunkiem oceny ekspozycji nazwy użytkownika.

## F4. Pliki `*.md` z katalogu głównego poza wykluczeniami deployu

Lista wykluczeń w „Zasadzie przy przyszłym deployu" wymienia `docs/`, `CLAUDE.md`,
`.claude/`, `logs/`, `database/`, `config.php` — ale **nie obejmuje** `HANDOFF_*.md`
ani `TO_COORDINATOR_*.md`, które leżą w rootcie i niosą dokładnie ten sam typ
treści, m.in. gotowy opis niezamkniętych podatności.

Ten plik i `HANDOFF_IMAGES_HARDENING.md` są tego przykładem — dlatego świadomie
nie powtarzam w nich hosta, bazy ani użytkownika DB.

## F5. Liczba kopii nie jest kryterium wyboru przy ekstrakcji

Zapis w docs o „większości 2:1 na rzecz wariantu utwardzonego" opisuje stan
liczbowy. Gdyby awansować go na regułę decyzyjną, wybrałby wariant **gorszy**
w co najmniej dwóch wierszach tej samej tabeli rozjazdu:

```
nazwa bazy na stdout                 zawsze | zawsze | tylko --apply   <- lepszy ma 1:2
LISTA_PODGLAD, ucinanie dlugich list    nie |   nie  |  TAK            <- lepszy ma 1:2
finalize_sync_run sprawdza zapis          — |   nie  |  TAK            <- 1:1
```

Proponowana reguła jawna: **wygrywa wariant bardziej fail-closed i mniej
ujawniający, niezależnie od liczby kopii**; odstępstwo wymaga zapisanego
uzasadnienia.

Druga korekta do tego samego zapisu: wyrównanie zdjęć ze stockami **podniosło**
koszt ekstrakcji (więcej linii do scalenia), a nie obniżyło. Pilność nie spadła.

## F6. `@file_put_contents` — tu utwardzony jest images, NIE stocks

Wyłączone z zakresu decyzją operatora.

```
images:543   @file_put_contents(...)
stocks:451    file_put_contents(...)   bez malpy
```

Ustalenie odwracające domyślną intuicję: `@` tłumi warning PHP, który wydrukowałby
ścieżkę i przyczynę na wyjście, a wykrycie porażki i tak działa przez `=== false`.
**Przy ekstrakcji wybrać wariant images.** Heurystyka „stocks = wersja utwardzona"
wybrałaby tu gorzej.

## F7. Tripwire: `PDO::ATTR_PERSISTENT`

Zdanie „blokada wygasa razem z sesją MySQL", na którym stoi bezpieczeństwo
połknięcia wyjątku z `release()`, jest prawdziwe **wyłącznie dlatego**, że
`lib/Db.php:21-24` nie ustawia `PDO::ATTR_PERSISTENT` (zweryfikowane).

Gdyby ktoś kiedyś dodał połączenie trwałe — klasyczna „optymalizacja" na
współdzielonym hostingu — sesja MySQL przeżyje proces PHP, a połknięty błąd
`release()` zamieni się w wyciekniętą blokadę nazwaną, blokującą każdy kolejny
przebieg kodem `6`, bez śladu w logach.

## F8. Nagłówek pliku jako repozytorium danych operacyjnych

Nagłówek `cron/shoper_reconcile_product_images.php` ma ok. `115` linii i niesie
dane operacyjne: listę `gfx_id`, `product_id`, `sys_logs id 1040`, daty, arytmetykę
rozliczenia nadwyżki. Własna reguła pliku nakazuje aktualizować tę listę po każdym
`--apply` — czyli edytować kod wykonywalny z powodu niekodowego.

Każda taka edycja przesuwa kotwice liniowe w docs. **Ten cykl już raz zadziałał:**
kotwice `:453` / `:499` unieważnił commit `f042eaa`, który sam rozszerzył nagłówek
o 22 linie. Miejsce tych danych to `docs/00_CURRENT_STATE.md`.

## F9. Drobiazgi

- `catch (Throwable $ignorowany)` / `$ignorowanyDestruktor` — nieużywane zmienne;
  PHP 8 pozwala na `catch (Throwable)`. Zostawione dla parytetu ze stockami
- wewnętrzna sprzeczność sformułowań o tym, co trzyma trace (dwa komentarze
  w tym samym pliku) — dług skopiowany ze stocków, nie wprowadzony tutaj
- absolutne „wyłącznie `new PDO()` produkuje Access denied" jest lekką przesadą:
  MySQL odmawia też na poziomie zapytania (`UPDATE command denied to user ...`),
  i taki komunikat również niesie użytkownika i host

---

## 5. Następny krok

Zakres tego taska jest zamknięty. Poza nim, do decyzji koordynatora:

1. **F1** — naprawa u źródła w `lib/CronLock.php`. Trzy linie, 12 miejsc użycia.
2. **Ekstrakcja wspólnej warstwy** — nadal otwarta pozycja backlogu; koszt po tej
   zmianie nieznacznie wzrósł, nie spadł. Przy niej rozstrzygnąć F2, F5, F6.
3. **`cron/shoper_reconcile_products.php`** — nadal bez obu osłon, status
   `LOCAL TESTED / PASS`, stoi w kolejce deployu.
4. **Filtr martwych zdjęć w builderze** — nadal pozycja `TERAZ` w backlogu
   i jedyna blokująca końcowy rebuild oraz Allegro. Ten task jej nie dotknął.

Weryfikacja tej zmiany na żywych danych należy do operatora:

```
php cron/shoper_reconcile_product_images.php      (dry-run, bez --apply)
oczekiwane: exit 0, present 1428 / suspect 0 / missing 10 / undefined 0,
            liczba przejsc stanu 0, ZERO nowych wierszy w sys_logs
```

## 6. Czego ten task nie zrobił

Bez `push`. Bez deployu. Bez zapisu do bazy. Bez uruchamiania reconcilera.
Bez zmian w `lib/CronLock.php`, w `cron/shoper_build_products.php`
i w pozostałych dwóch reconcilerach. Bez ekstrakcji wspólnej warstwy.
Bez rozbudowy oficjalnego backlogu o nowe taski.
