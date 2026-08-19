# 00_CURRENT_STATE

## Projekt

Solarli

## Ostatnia aktualizacja

2026-08-20

---

## Zasada dat weryfikacji

Każdy blok danych w tym dokumencie ma podaną datę weryfikacji.

Oznaczenia:

- `zweryfikowano: RRRR-MM-DD` — liczba sprawdzona zapytaniem lub odczytem kodu w tej dacie
- `przeniesione z wcześniejszego checkpointu, nie re-weryfikowane` — dana pochodzi ze starszego zapisu i nie została ponownie sprawdzona

Danych z drugiej grupy nie traktujemy jak faktu bieżącego.

---

## Aktualny etap

Fundament Shoper RAW **domknięty dla wszystkich trzech tabel objętych problemem P1**.

Etap zabezpieczenia hostingu jest **częściowo wykonany** — pozycje otwarte niżej.

Główny przepływ danych pozostaje ten sam:

Shoper -> RAW -> `products` -> `product_attributes` -> Allegro

Stan trzech tabel RAW objętych P1 (`zweryfikowano: 2026-08-18`):

```
src_shoper_products         sweep PATCH 1   reconciliation PATCH 2      wykonane
src_shoper_product_stocks   sweep Etap A    reconciliation Etap B       wykonane
src_shoper_product_images   sweep           reconciliation              wykonane
```

Wszystkie sześć pozycji ma status **LOCAL / RUNTIME TESTED — NOT DEPLOYED**.
Kod nie jest na hostingu. Zmiany w bazie są natomiast realne i trwałe —
to dwie różne rzeczy i nie wolno ich mylić.

Cały ten kod jest od `2026-08-18` scalony na jednej gałęzi roboczej
`feat/shoper-foundation` — patrz sekcja „Stan repo".

`2026-08-19` domknięto na tej samej gałęzi **dwa kolejne taski**:

```
filtr martwych zdjęć w cron/shoper_build_products.php        wykonane
hardening cron/shoper_reconcile_product_images.php           wykonane
  (rollBack strzeżony inTransaction + CronLock 3 części)
```

Oba mają status **LOCAL TESTED / PASS — NOT DEPLOYED** i oba są **scalone**
na `feat/shoper-foundation`. Wcześniejszy zapis „NOT MERGED" pochodził
z okresu przed integracją i przestał być prawdziwy.

`2026-08-19`–`2026-08-20` wykonano **PATCH 3** — `products.availability_status`.
Status: **RUNTIME TESTED / PASS — NOT DEPLOYED**. Szczegóły w sekcji
„PATCH 3 — availability_status" niżej.

Pełny rebuild `products` **został wykonany** `2026-08-20 00:12`–`00:17`, po PATCH 3,
jako krok `7` uzgodnionej kolejności. Domknął runtime-verification filtra zdjęć
przy okazji weryfikacji PATCH 3.

Kolejność faktycznie wykonana (`K1`, uzgodniona z koordynatorem):

```
1-2  dwa pelne sweepy produktow            runy 11 i 12
3    reconciliation produktow              1 przejscie: 6544 present -> missing
3b   sweep + reconciliation stockow        runy 13, 14 — 0 przejsc
     sweep + reconciliation zdjec          runy 15, 16 — 0 przejsc
4    weryfikacja read-only stanu wejsciowego
5    implementacja PATCH 3                 3 rundy review, ostatnia PASS
6    apply skryptu sierot                  1 wiersz: 6321
7    jeden pelny rebuild products          22 wywolania do NO_WORK
8    runtime verification T0-T12           FINAL PASS, zero blockerow
9    aktualizacja docs                     ten zapis
```

---

## Aktualny rdzeń systemu

Shoper RAW
-> `products`
-> `product_attributes`
-> dane i wymagania Allegro
-> lokalny model oferty
-> `alg_offers`

Generator Allegro v2 nadal istnieje i może służyć jako referencja.

Nie rozwijamy v2 jako docelowego rozwiązania.

Generator v3 nie został rozpoczęty.

Warstwa danych v3 (`product_attributes`) jest częściowo wykonana — szczegóły niżej.

---

## Stan repo

`zweryfikowano: 2026-08-19`

Branch roboczy:

`feat/shoper-foundation`

Powstał `2026-08-18` z `10c814a` jako gałąź integracyjna. Przeszedł **dwie
integracje**, obie wykonane w tym samym schemacie: merge `--no-ff` na gałąź,
bez rozwiązywania konfliktów przez wybór całego pliku.

```
<tip>   docs+comment: reconcile D+E integration state    <- korekta spojnosci
fbb2e33 merge: Shoper images reconciler hardening (E)
709cb00 merge: Shoper images filter in product builder (D)
01b65f6 fix: harden Shoper images reconciler (rollBack + CronLock)     <- E
0517078 feat: skip stale images in product builder                     <- D
f042eaa docs: sync Shoper foundation state after stocks+images integration
978ce5e merge: Shoper images full sweep + reconciliation
b7b86e4 merge: Shoper stocks Etap B (reconciliation + builder guard)
76876d2 feat: add Shoper product images full sweep and reconciliation
fab89db feat: skip stale stock rows in product builder
62fbaca feat: add Shoper product stocks reconciliation (Etap B)
10c814a docs: record second stocks sweep and Etap B readiness   <- baza
```

Integracja `2026-08-19` (`zweryfikowano: 2026-08-19`): `D` i `E` odbite **dokładnie
z `f042eaa`** — `merge-base` obu gałęzi wynosi `f042eaa`, każda niesie dokładnie
jeden commit. Ich pliki wykonywalne są **rozłączne**: `D` dotyka wyłącznie
`cron/shoper_build_products.php`, `E` wyłącznie `cron/shoper_reconcile_product_images.php`.
Obie gałęzie zmieniały równolegle `docs/00` i `docs/06`; `git` scalił je bez
ani jednego markera konfliktu, a rozjazdy semantyczne zostały poprawione osobnym
commitem, nie wyborem wersji z jednej gałęzi.

Gałęzie źródłowe **zostają nietknięte** jako punkt odniesienia, każda we własnym
worktree: `feat/stocks-etap-b`, `feat/images-sweep`, `feat/shoper-images-filter`,
`feat/images-reconciler-hardening`.

Pliki różniące się od `10c814a` — **kod i konfiguracja**, dokładnie pięć:

```
config.example.php
cron/shoper_build_products.php
cron/shoper_fetch_product_images.php
cron/shoper_reconcile_product_images.php
cron/shoper_reconcile_product_stocks.php
```

Poza nimi różnią się `docs/00_CURRENT_STATE.md`, `docs/06_BACKLOG_NOW.md` oraz
pliki koordynacyjne w roocie repo (`HANDOFF_*.md`, `TO_COORDINATOR_*.md`).
Wcześniejszy zapis „dokładnie pięć" pomijał tę drugą grupę — liczba pięć dotyczy
kodu i konfiguracji, nie wszystkich plików gałęzi.

Dowód identyczności scalonego kodu z gałęziami źródłowymi (`zweryfikowano: 2026-08-19`):

```
git diff 709cb00 0517078 -- cron/shoper_build_products.php             PUSTY
git diff fbb2e33 01b65f6 -- cron/shoper_reconcile_product_images.php   PUSTY
git diff HEAD    0517078 -- cron/shoper_build_products.php             PUSTY
git diff HEAD    01b65f6 -- cron/shoper_reconcile_product_images.php   tylko naglowek
```

Ostatnia pozycja jest zamierzona: korekta komentarza nagłówkowego reconcilera,
wymuszona samą integracją — stary nagłówek twierdził, że builder czyta wszystkie
wiersze zdjęć bez filtra stanu, co po `D` przestało być prawdą. **Zero zmian
w kodzie wykonywalnym.**

`php -l`: PASS na obu plikach dotkniętych integracją (PHP 8.2.12, wykonane lokalnie
`2026-08-19`). PHP nie jest w `PATH` stacji, binarka leży w instalacji XAMPP.

Nic z tej gałęzi **nie jest wypchnięte** i **nie jest wdrożone**.
`origin/feat/v3-product-attributes-1b2` nadal wskazuje `10c814a`.

---

## Etap bezpieczeństwa

### Co się stało

Na współdzielonym koncie hostingowym doszło do kompromitacji instalacji WordPressa.

Katalog aplikacji Solarli był dodatkowo wystawiony na zewnątrz z powodu literówki w nazwie pliku:

`.htacces`

zamiast:

`.htaccess`

Skutek: przez około 200 dni każdy plik `.php` aplikacji był wywoływalny bezpośrednio przez HTTP.

Żaden plik projektu nie ma bramki CLI (`php_sapi_name`) — 0 wystąpień w kodzie projektu.

`zweryfikowano: 2026-08-16`

#### Artefakty incydentu

Zapis historyczny.

Fakty potwierdzone technicznie (`zweryfikowano: 2026-08-17`):

- w **katalogu roboczym** projektu istniał katalog `Wirus/`, zawierający próbki malware oraz artefakty sesji atakującego
- katalog był **nieśledzony przez Git** (untracked)
- katalog **nigdy nie trafił do historii Git** — `git log --all --diff-filter=A` dla tej ścieżki zwraca `0` commitów w historii osiągalnej z refów
- katalog nie występuje już w katalogu roboczym

Oświadczenie operatora:

- katalog został usunięty `2026-08-17` świadomą decyzją operatora
- kopia nie została zachowana; operator świadomie zdecydował, że nie utrzymuje tych próbek jako materiału dowodowego

Rozróżnienie „nieśledzony przez Git" vs „w repozytorium" jest tu istotne: usunięcie
dotyczyło wyłącznie katalogu roboczego i **nie wymaga żadnej operacji na historii Git**.

Wraz z jego usunięciem trzy powiązane pozycje zdjęto z listy otwartych pozycji
bezpieczeństwa, ale **nie z tego samego powodu**:

- dwie stały się bezprzedmiotowe wraz ze zniknięciem katalogu: wpis w `.gitignore`
  oraz miejsce przechowywania próbek
- trzecia — kontrola zakresu przy uploadzie — **nie została unieważniona, tylko
  uogólniona**, bo jej podstawą był model wdrożenia, a nie ten katalog.
  Patrz „Zasada przy przyszłym deployu" niżej

---

### Co potwierdzono technicznie

Fakty potwierdzone bezpośrednim sprawdzeniem (`zweryfikowano: 2026-08-16`):

- WordPress został usunięty, a hosting wyczyszczony
- w całym katalogu domowym konta jest `0` plików `.php`, `.sh` i `.phar`
- docrooty są puste
- `crontab -l` jest pusty
- `atq` jest pusty
- w `authorized_keys` nie ma obcych kluczy
- konto bazodanowe używane przez Claude Code jest read-only — wyłącznie `SELECT` i `SHOW VIEW`, bez uprawnień zapisu i bez DDL

---

### Co jest oświadczeniem operatora

Poniższe pozycje są **oświadczeniami operatora** i nie zostały zweryfikowane technicznie w tym checkpoincie:

- skan dhosting: `0` malware
- dPanel sprawdzony
- hasła dPanel, SSH i FTP/SFTP zmienione
- klucze WooCommerce usunięte
- aplikacyjny użytkownik bazy zablokowany
- token Shopera zmieniony i przetestowany: `HTTP 200` / `TOKEN_OK` / `AUTH_VARIANT=2`
- sprawa konta Allegro dotyczy sandboxa i świadomie nie blokuje dalszej pracy

„Zablokowany" to nie to samo co „zrotowany". Jeżeli konto aplikacyjne kiedyś wróci,
wraca ze starym poświadczeniem — rotacja hasła pozostaje otwartą pozycją.

Pośrednie potwierdzenie techniczne dla blokady zapisu do bazy (`zweryfikowano: 2026-08-16`):

- brak zapisu w sprawdzonych tabelach (`src_shoper_*`, `products`) od `2026-08-14 01:32` (ostatni run synchronizacji)
- brak zmian w `products` od `2026-08-13 00:09`

To jest spójne z oświadczeniem operatora o zablokowaniu aplikacyjnego użytkownika bazy, ale nie jest tym samym co bezpośrednia weryfikacja uprawnień tego konta.

Brak zapisów NIE jest dowodem bezpieczeństwa. Eksfiltracja przez SELECT nie zostawia zapisów.
Ten fakt mówi wyłącznie o braku modyfikacji, nie o braku odczytu.

---

### Co pozostaje otwarte

Pełna lista otwartych pozycji: `docs/06_BACKLOG_NOW.md`, sekcja BEZPIECZEŃSTWO.

Skrót kompletnej listy:

- zawężenie grantów DB do modelu tabelarycznego
- decyzja o koncie Allegro — świadomie odłożona
- naprawa sinków sekretów w kodzie przy odbudowie
- wyniesienie katalogu aplikacji poza docroot
- bramka CLI (`php_sapi_name`) we wszystkich skryptach `cron` / `scripts` / `tests`
- usunięcie istniejących artefaktów zawierających tokeny — lokalnie i na hostingu
- ocena zakresu danych osobowych w `alg_orders`
- decyzja o zgłoszeniu naruszenia — z wyznaczoną datą rozstrzygnięcia i osobą odpowiedzialną
- rotacja pozostałych poświadczeń: konto bazodanowe Claude Code, `client_secret` Allegro, ewentualne klucze API hostingu
- zidentyfikować write-capable konto bazy i je zrotować lub zablokować —
  `2026-08-17` lokalny PATCH 2 skutecznie wykonał WRITE do realnej zdalnej bazy
  konfiguracją z `config.php`, a tożsamości tego konta NIE zweryfikowano,
  więc wcześniejsze stwierdzenie o zablokowaniu użytkownika aplikacyjnego
  nie jest potwierdzonym faktem
- skan historii Git pod kątem sekretów
- przenieść do `cron/shoper_fetch_products.php` poprawkę z `2026-08-17`:
  treść wyjątku nie może iść na stdout (`PDOException` niesie użytkownika
  i host bazy, stdout crona bywa mailowany). Plik jest wdrożony na hosting
- opakować awaryjne logowanie w blokach `catch` w `try/catch` — 6 plików
- redakcja `Bearer \S+` w podglądzie surowej odpowiedzi
- `mask()` ujawnia prefiks tokenu i jego długość, w 7 plikach
- katalog `logs/` jako zasób wrażliwy: fetchery zapisują tam pełne komunikaty
  `PDOException`; w repo nie ma ani jednego `.htaccess`
- sprawdzić `PHP_SAPI` dokładnie tym wywołaniem, którym pójdzie cron —
  wrapper CGI zatrzymałby skrypt bez żadnego śladu

Stan bramki CLI (`zweryfikowano: 2026-08-18`): `5` plików —
`cron/shoper_reconcile_products.php`, `cron/shoper_fetch_product_stocks.php`,
`cron/shoper_reconcile_product_stocks.php`, `cron/shoper_fetch_product_images.php`,
`cron/shoper_reconcile_product_images.php`.
Zapis „0 wystąpień" w sekcji o incydencie pochodzi z `2026-08-16` i był wtedy
prawdziwy; sekcji incydentu celowo nie zmieniamy. Pozycja pozostaje otwarta.

**Bramki nadal NIE MA `cron/shoper_build_products.php`**, który zapisuje do `products`.
Ten sam plik w końcowym `catch` (`:608-609`) wypisuje na stdout `getMessage()`
**oraz** `getTraceAsString()`. Przy awarii połączenia ramka `#0` trace'u to
`PDO->__construct(...)`, więc na stdout crona może trafić użytkownik bazy
i prefiks hasła — zależnie od `zend.exception_ignore_args`, którego wartości
na hostingu nikt nie zmierzył. To pozycja mocniejsza niż opisana dotąd dla
`cron/shoper_fetch_products.php`, bo tam chodzi o samą treść wyjątku, a nie o trace.
`zweryfikowano: 2026-08-18`

Lista w obu dokumentach ma być identyczna.

#### Zasada przy przyszłym deployu

Nie jest to pozycja do odhaczenia, tylko zasada obowiązująca przy każdym wdrożeniu.

W repo **nie ma skryptu deployu** — wdrożenie jest ręcznym, rekurencyjnym uploadem
katalogu projektu. `.gitignore` kontroluje wyłącznie Git i nie ma wpływu na zakres
uploadu, więc ręczny upload obejmie także pliki niewersjonowane przez Git.

Przed każdym przyszłym deployem trzeba kontrolować zakres wysyłanych plików
i jawnie wykluczyć artefakty lokalne, logi, dumpy bazy, konfigurację z sekretami,
pliki narzędziowe środowiska pracy, **dokumentację projektu i instrukcje
narzędziowe** (`docs/`, `CLAUDE.md`) oraz **pliki koordynacyjne w roocie repo**
(`HANDOFF_*.md`, `TO_COORDINATOR_*.md`, dopisane `2026-08-19`) — te dwie ostatnie
grupy zawierają opis otwartych podatności, findingi review, ścieżki artefaktów
i nazwy hosta, bazy oraz użytkowników. Wykluczenie katalogu `docs/` **nie**
obejmuje plików koordynacyjnych, bo te leżą w roocie.

Pełne rozwinięcie: `docs/06_BACKLOG_NOW.md`, sekcja BEZPIECZEŃSTWO.

#### Konto Allegro — świadomie przyjęte ryzyko

Data decyzji:

`2026-08-16`

Konto Allegro dotyczy środowiska **sandbox**.

Operator świadomie nie wstrzymuje z tego powodu dalszej pracy.

Wiersz konta w `alg_accounts` pozostaje aktywny.

To jest świadomie przyjęte ryzyko operatora, a nie potwierdzenie, że sprawa jest zamknięta.

#### Granty bazodanowe

Granty bazodanowe nie zostały zawężone do modelu tabelarycznego.

Pozostaje to otwartą pozycją bezpieczeństwa.

#### Dane osobowe

Baza była uznana za skompromitowaną.

Tabela `alg_orders` zawiera kolumny `buyer_email` oraz `raw_json` z pełnym payloadem zamówienia.

Liczba rekordów: `1` (`zweryfikowano: 2026-08-16`).

Zakres danych osobowych nie został oceniony i nie zapadła decyzja o zgłoszeniu naruszenia.

To jest decyzja z terminem, a nie czysto techniczna. Jeden rekord też wymaga świadomego rozstrzygnięcia oraz zapisania decyzji, uzasadnienia i daty.

Termin: incydent udokumentowany `2026-08-16`. Jeżeli zapadnie ocena,
że doszło do naruszenia ochrony danych, termin zgłoszenia liczy się
od stwierdzenia naruszenia i jest krótki. Zegar prawdopodobnie już biegnie.

Otwarta pozycja: wyznaczyć datę rozstrzygnięcia i osobę odpowiedzialną.

Założenie do oceny: wobec braku możliwości wykluczenia odczytu przez `SELECT`
ocenę prowadzimy przy założeniu, że dane z `alg_orders` wyciekły.

Kwestia prawna pozostaje nierozstrzygnięta — to otwarta decyzja z założeniem roboczym.

---

## Co działa

### Shoper

Działa pobieranie:

- produktów
- stocków i wariantów
- zdjęć
- option values
- producentów
- danych wysyłkowych

Dane trafiają do tabel `src_shoper_*`, z jednym wyjątkiem.

Dane producentów nie mają tabeli RAW. `cron/shoper_fetch_producers.php` zapisuje je do pliku
`logs/shoper_producers_map.json`. Ten plik jest poza modelem RAW i poza `sys_sync_runs` —
do rozstrzygnięcia, czy to stan docelowy. Zweryfikowano: 2026-08-17.

### Lokalny katalog

Działa:

- budowanie tabeli `products`
- ceny
- stock
- zdjęcia
- podstawowe dane produktu

### Product attributes

„Wykonane" oznacza tu **mechanizm zaimplementowany**, nie pełne pokrycie katalogu.

Pokrycie liczone jako liczba rekordów w `product_attributes` dla danego `attr_key`.

Katalog: `853` produkty w `products`.

Foundation `1A` — mechanizm wykonany (`zweryfikowano: 2026-08-16`):

```
condition        853
brand            215
producer_code      9
ean                0
```

`ean` — mechanizm zaimplementowany, ale źródło nie dostarcza danych: `0` rekordów `attr_key='ean'`.

Shoper nie zwraca EAN: `0` z `852` produktów i `0` z `1271` stocków (`zweryfikowano: 2026-08-16`).

Dopóki nie pojawi się inne źródło, `ean` nie da się uzupełnić z Shopera.

Foundation `1B` — mechanizm wykonany poza `kind` (`zweryfikowano: 2026-08-16`):

```
ip_rating        157
rated_current     15
working_voltage    2
kind             491
```

Pozostałe klucze obecne w `product_attributes` (`zweryfikowano: 2026-08-16`):

```
cores                190
length_m             133
cross_section_mm2     45
```

`kind` jest częściowo wdrożone i wymaga dalszego sprawdzania per kategoria.

Niskie pokrycie `working_voltage`, `rated_current` i `producer_code` nie jest tu rozstrzygnięte — nie wiadomo, czy to brak danych źródłowych, czy brak reguły ekstrakcji.

### Allegro

Działa:

- pobieranie parametrów kategorii
- ręczne atrybuty produktów
- lokalny model oferty
- zapis do `alg_offers`
- testowe tworzenie draftów w Allegro sandbox

Allegro pracuje na sandboxie.

Przesłanki (NIE dowód — realny `config.php` nie był czytany):

- `config.example.php` wskazuje endpointy `allegrosandbox.pl`
- `cron/allegro_generate_offer_v2.php:151` ma `$sandbox = true` na stałe

Endpointy Allegro pochodzą z `config.php`, którego nie weryfikowano (zakaz z `CLAUDE.md`).
`config.example.php` to szablon i nie mówi nic o konfiguracji runtime.
Flaga `$sandbox` w `allegro_generate_offer_v2.php:151` dotyczy tylko tego skryptu i nie obejmuje
pozostałych miejsc czytających `alg_accounts.refresh_token`.
Konsekwencja na przyszłość: `$sandbox = true` jest zaszyte na stałe, więc przejście na produkcję
będzie zmianą kodu w pliku, który zgodnie z zasadami ma pozostać nierozwijany.

`zweryfikowano: 2026-08-16`

---

## PATCH 1 — Shoper products full sweep

Status:

**ZAKOŃCZONY**

Commit:

`5f73468`

Zakres:

pełny, kontrolowany sweep `src_shoper_products` z rozpoznaniem kompletnego cyklu importu i stemplowaniem rekordów widzianych w runie.

Kontrakt wprowadzony przez PATCH 1:

`sys_sync_runs` ma unikalny klucz `(cycle_id, source, entity)`. Retry jest dopuszczalny wyłącznie w nowym `cycle_id`, więc ponowna próba nie może „dokleić się" do wcześniejszego cyklu. Dodatkowo run jest uznawany za kompletny tylko po przejściu bramki pokrycia `products_min_coverage_ratio`, przy hard capie liczby stron i watchdogu przerywającym zawieszony cykl.

Stan faktyczny: `--cycle-id` jest opcjonalny, a przy `NULL` UNIQUE nie chroni
(NULL-e nie kolidują). Orchestratora podającego `cycle_id` jeszcze nie ma —
kolumna występuje w jednym pliku w repo. Ochrona jest dziś bezczynna.
Przy sweepie stocków i zdjęć trzeba to rozstrzygnąć, a nie zakładać,
że wielo-encyjny cykl już działa.

`zweryfikowano: 2026-08-17`

Ten sam kontrakt ma obowiązywać dla kolejnych encji — patrz sweep stocków i zdjęć.

Wykonane:

- implementacja
- test lokalny
- test runtime uruchomiony z hostingu
- wdrożenie na hosting TEST

---

### Dowody z bazy

`sys_sync_runs` — `5` runów (`zweryfikowano: 2026-08-16`):

```
id 1  2026-08-13 21:48:34  failed    (0 rekordow)
id 2  2026-08-13 21:50:54  complete  17 stron  850/850
id 3  2026-08-13 21:53:22  complete  17 stron  850/850
id 4  2026-08-13 21:56:17  complete  17 stron  850/850
id 5  2026-08-14 01:31:12  complete  17 stron  850/850   <- uruchomiony z hostingu
```

Cztery kompletne runy zakończyły się poprawnie.

Run `1` zakończył się jako `failed` i nie zapisał rekordów — mechanizm poprawnie nie uznał go za pełny cykl.

Przyczyna runu `1` opisywana jako „przerwane połączenie sieciowe": przeniesione z wcześniejszego checkpointu, nie re-weryfikowane.

`src_shoper_products` (`zweryfikowano: 2026-08-16`):

```
852 rekordy
  ze stemplem run 5    850
  bez stempla            2   -> dokladnie 6672 i 6675
  source_state         852 x 'present'
```

---

## PATCH 2 — reconciliation `src_shoper_products`

Status:

**LOCAL TESTED / PASS — NOT DEPLOYED**

### Dwie rzeczy, których nie wolno pomylić

Potwierdzenie operatora (hostingu nie sprawdzano technicznie w tym checkpoincie):

- kod PATCH 2 **nie został wdrożony na hosting**
- testy były wykonywane **lokalnie**
- połączenie szło do **realnej zdalnej bazy**
- dlatego zmiany `source_state` w bazie są **realne i trwałe**

Czyli jednocześnie prawdziwe są dwa zdania: kod nie działa na hostingu,
a produkty `6672` i `6675` mają dziś `source_state = 'missing'` naprawdę,
nie w symulacji.

Plik:

`cron/shoper_reconcile_products.php`

`389` linii. **Zacommitowany** w `39d048e` — `feat: add Shoper product reconciliation (PATCH 2)`
(`zweryfikowano: 2026-08-17`).

Wcześniejszy zapis „nowy, nieśledzony przez Git" jest nieaktualny.
Status `NOT DEPLOYED` pozostaje w mocy — plik jest w repo, ale nie na hostingu.
To dwie różne rzeczy i nie należy ich mylić.

---

### Wyniki

`zweryfikowano: 2026-08-17`

```
R0 = 5 (2026-08-14 01:31)   R1 = 4 (2026-08-13 21:56)

present    850
suspect      0
missing      2   -> dokladnie 6672 i 6675
undefined    0

dry-run    PASS, zero zapisu do bazy
           dowod: sys_logs nie uroslo ani o wiersz
apply #1   zmieniono dokladnie 2 rekordy
apply #2   0 zmian, "brak zmian do zapisania" — idempotencja PASS
           dowod: sys_logs nadal jeden wpis, id 978

products   853, MAX(updated_at) 2026-08-13 00:09:07 — nietkniete (D2)
sys_logs   jeden wpis audytowy: id 978, RECONCILE_OK,
           meta zawiera oba product_id, zero pol wrazliwych
```

Stan `src_shoper_products` po PATCH 2 (`zweryfikowano: 2026-08-17`):

```
852 rekordy
  present  850
  missing    2   -> 6672 (fetched_at 2026-04-13 18:26:20)
                    6675 (fetched_at 2026-06-03 22:05:35)
```

`fetched_at`, `updated_at` i `last_seen_run_id` tych dwóch rekordów **nie zostały zmienione**.

Skrypt celowo nie rusza `updated_at`, żeby kolumna zachowała znaczenie
„ostatnia zmiana danych ze źródła".

---

### Decyzje PATCH 2

**D1**

Klasyfikacja w wariancie A — na podstawie dwóch ostatnich kompletnych runów (`R1` / `R0`).

„Dwa ostatnie kompletne runy" wymagają predykatu, bo `sys_sync_runs` obsługuje wiele encji, a docelowo także wielu dostawców.

Klasyfikacja trójstanowa, wdrożona i przetestowana:

```
last_seen_run_id = R0                -> present
last_seen_run_id = R1                -> suspect
last_seen_run_id IS NULL lub < R1    -> missing
cokolwiek innego                     -> undefined -> STOP
```

Obsługa NULL jest obowiązkowa. Predykat `last_seen_run_id < R0` sam w sobie
NIE łapie NULL-i, bo `NULL < liczba` daje w SQL `NULL`, nie `TRUE`.
Oba realne przypadki (`6672`, `6675`) mają stempel `NULL`, więc implementacja
wg starego zapisu byłaby cichym no-opem: zero rekordów, zero błędów,
raport „wszystko w porządku".

Zapis `last_seen_run_id < R0` jako obowiązujący predykat jest **błędem historycznym**
tego dokumentu i został zastąpiony powyższą klasyfikacją.

Predykat wyboru runów bez zmian:

```
status = 'complete' AND source = 'shoper' AND entity = 'products'
```

sortowane po `id` malejąco.

Nadal obowiązuje powód odrzucenia `NOT IN (R0, R1)`: runy zakończone `failed`
również stemplują wiersze (`cron/shoper_fetch_products.php:479-485`,
komentarz w linii `319`), więc `NOT IN` dałby false positive na rekordach
dotkniętych nieudanym runem.

`zweryfikowano: 2026-08-17`

**D2**

`products.availability_status` **nie jest ruszane** w PATCH 2.

Warstwa `products` jest poza zakresem PATCH 2.

**D3**

Dry-run oznacza literalnie **ZERO WRITE** do bazy.

Kolizja do rozwiązania w implementacji: `lib/Logger.php` wykonuje `INSERT INTO sys_logs`, a każdy skrypt cron loguje przez Logger.

W trybie dry-run logowanie do bazy musi być wyłączone — raport idzie na stdout lub do pliku. To jedyne odstępstwo od konwencji logowania.

`CronLock` jest bezpieczny, używa `GET_LOCK` bez zapisu do tabel.

**D4**

Zaakceptowana semantyka historii.

**D5**

Bezwzględny safety limit: `20` FAKTYCZNYCH PRZEJŚĆ STANU
w jednym uruchomieniu, we wszystkich kierunkach — także przy powrocie
`missing`/`suspect` -> `present`.

Dokładnie 20 jest dozwolone. STOP dopiero przy `> 20`.

Limit NIE dotyczy populacji rekordów `missing`. Stan `missing` jest lepki:
raz wycofany produkt ma zamrożony stempel, a każdy kolejny kompletny run
oddala go od R1, więc populacja rośnie monotonicznie. Limit na populacji
wyłączyłby ten mechanizm na stałe po około 21 wycofanych produktach.

**D6**

Predykat MUSI obsłużyć `NULL`.

**D7**

Klasyfikacja trójstanowa — patrz `D1`.

---

### Kryterium akceptacji dry-run PATCH 2

Kryterium akceptacji dry-run: lista zakwalifikowanych rekordów musi zawierać
dokładnie `6672` i `6675` i nic poza nimi. Każdy dodatkowy rekord = STOP i analiza,
zanim cokolwiek zostanie zapisane.

Kryterium **zostało spełnione** — lista zawierała dokładnie `6672` i `6675`
(`zweryfikowano: 2026-08-17`).

---

### Warunek do ustalenia przed implementacją i testem PATCH 2 — rozstrzygnięty

Rozstrzygnięcie (`2026-08-17`):

Skrypt ładuje `config.php` i łączy się poświadczeniem stamtąd.
**Nie zweryfikowano, jakie to konto** — `config.php` jest objęty zakazem odczytu.
Zakładamy, że jest to konto aplikacyjne, bo taki jest wzorzec wszystkich cronów.

Nie ma mechanizmu nadpisania na konto read-only. Dlatego Claude Code nie uruchamiał
skryptu ani razu, także w dry-run: samo połączenie tym poświadczeniem łamałoby
HARD RULE, niezależnie od tego, czy cokolwiek zostanie zapisane.

Wszystkie trzy uruchomienia (dry-run, apply #1, apply #2) wykonał operator
ręcznie, lokalnie. Claude Code weryfikował wynik wyłącznie zapytaniami
read-only na koncie `xeto7t_cloude`.

Bezpieczny mechanizm dry-runu na koncie read-only nadal NIE ISTNIEJE.
To pozostaje otwarte przed sweepem stocków, jeżeli ma być uruchamiany
przez Claude Code.

Wynika stąd sprzeczność do rozstrzygnięcia: sekcja o etapie zabezpieczenia
niesie oświadczenie operatora „aplikacyjny użytkownik bazy zablokowany",
a PATCH 2 wykonał 2026-08-17 realny zapis do bazy poświadczeniem z `config.php`.
Obie tezy nie mogą być prawdziwe jednocześnie. Możliwe wyjaśnienia:
konto nigdy nie było zablokowane, zostało odblokowane, albo `config.php`
zawiera dziś inne poświadczenie zapisujące.

Rozstrzygnięcie tej sprzeczności jest częścią istniejącej pozycji
„zidentyfikować write-capable konto bazy i je zrotować lub zablokować"
na liście otwartych pozycji bezpieczeństwa — patrz sekcja „Co pozostaje otwarte"
wyżej oraz lista źródłowa w `docs/06_BACKLOG_NOW.md`, sekcja
`BEZPIECZEŃSTWO — POZOSTAJE OTWARTE`.

Nie jest to nowa pozycja — stan potwierdzony `2026-08-17` został dopisany
do treści pozycji już istniejącej. Liczba pozycji bezpieczeństwa
pozostaje bez zmian.

Sekcja „Etap bezpieczeństwa" wyżej pozostaje niezmieniona — to zastrzeżenie
jest zapisane tutaj celowo, żeby nie modyfikować zamrożonego zapisu incydentu.

---

#### Konsekwencja dla dowodu z sekcji o incydencie

Sekcja o etapie zabezpieczenia używa argumentu „brak zapisu w sprawdzonych
tabelach od `2026-08-14 01:32`" jako pośredniego potwierdzenia.

PATCH 2 pokazał, że ta metoda **nie wykrywa zapisów tego typu**: `UPDATE`
zmienia wyłącznie `source_state` i celowo nie rusza `updated_at`, więc
realny zapis z `2026-08-17` nie przesunął żadnego znacznika czasu.
Jedynym śladem jest wpis w `sys_logs` (id 978).

Heurystyka czasowa nadaje się do wykrywania zapisów zmieniających dane,
nie zmieniających metadane klasyfikacji.

`zweryfikowano: 2026-08-17`

---

#### Schemat kolumny `source_state`

Schemat kolumny (`zweryfikowano: 2026-08-17`):

```
source_state  varchar(16)  NOT NULL  DEFAULT 'present'
CHECK constraints: BRAK
```

Schema nie wymusza słownika wartości. `present`, `suspect` i `missing`
mieszczą się w 16 znakach. Literówka w wartości stanu przeszłaby
niezauważona aż do PATCH 3.

---

#### Świadomie przyjęte ryzyko operatora

Data decyzji: `2026-08-17`

Zapis PATCH 2 wykonano poświadczeniem, którego rotacja pozostaje otwartą
pozycją bezpieczeństwa. Operator został o tym uprzedzony przed bramką
i świadomie zdecydował o wykonaniu zapisu.

Uzasadnienie: dwa wiersze w kolumnie, której dziś nie czyta żaden kod
(`source_state` — 0 wystąpień poza `cron/shoper_reconcile_products.php`).
Promień rażenia do czasu PATCH 3 jest praktycznie zerowy.

To jest świadomie przyjęte ryzyko operatora, a nie potwierdzenie,
że sprawa poświadczeń jest zamknięta.

---

### Dwa tryby zatrzymania, których należy się spodziewać

**Run `failed` po ostatnim `complete` wywoła `undefined` i STOP.**
`cron/shoper_fetch_products.php` stempluje wiersze na każdej stronie, zanim
wiadomo, czy run się powiedzie. Nieudany przebieg zostawia więc stemple
z numerem wyższym niż R0. Takie rekordy trafiają do stanu `undefined`
i skrypt zatrzymuje się z kodem `4`. To zachowanie zamierzone, fail-closed.
Reconciliation odblokuje się po następnym kompletnym runie.
Scenariusz jest codzienny, nie egzotyczny.

**Coverage ratio `0.9` może wygenerować ponad 20 przejść.**
`products_min_coverage_ratio` domyślnie wynosi `0.9`, więc run może dostać
status `complete`, widząc `765` z `850` produktów. Wtedy około `85` wierszy
legalnie zostaje bez stempla R0, co daje około `85` przejść stanu i STOP
na bramce D5 z kodem `5`.

**Limitu D5 NIE WOLNO wtedy podnosić.** To sygnał problemu z pokryciem
sweepu, a nie za ciasny próg. Podniesienie limitu zamieni bezpieczne
zatrzymanie w masową, błędną dezaktywację produktów.

Zamiast podnosić limit należy zbadać pokrycie ostatniego runu i w razie
potrzeby powtórzyć pełny fetch przed reconciliation.

---

## Sweep STOCKS — Etap A

Status:

**RUNTIME TESTED / PASS — NOT DEPLOYED**

`zweryfikowano: 2026-08-17`

Migracja DDL wykonana przez operatora `2026-08-17`. Dwa pełne runy wykonane
tego samego dnia, oba standalone (bez `--cycle-id`). Wyniki niżej.

**Warunek wejścia do Etapu B jest spełniony**: istnieją dwa runy `complete`
tej samej encji i tego samego źródła.

```
R0 = 7  (2026-08-17 23:05:48)
R1 = 6  (2026-08-17 22:36:58)
```

Kod nie jest wdrożony na hosting — zmiany w bazie są jednak realne i trwałe.
To ta sama para faktów co przy PATCH 2 i nie wolno ich mylić.

Plik `cron/shoper_fetch_product_stocks.php` został przepisany na model pełnego
sweepu wzorem PATCH 1 (272 -> ok. 725 linii, niezacommitowany).

Co wprowadza: rejestrację runu w `sys_sync_runs` z `entity = 'product_stocks'`,
stempel `last_seen_run_id` na każdym rekordzie, komplet bramek walidacyjnych strony,
kontrole `DUPLICATE_IDS` / `SKIPPED_ITEMS` / `COVERAGE_DROP`, hard cap, watchdog,
bramkę CLI oraz kody wyjścia fail-closed. Znika resume po stronach i plik
`logs/.shoper_stocks_page.state`.

Poziom dowodu:

```
php -l                          PASS
test jednostkowy walidatora     23/23 PASS — funkcja wycinana z faktycznego pliku
                                (artefakt roboczy poza repo, nieodtwarzalny)
review                          5 reviewerow, dwie tury poprawek
pelny run na realnym zrodle     PASS — run_id 6, patrz nizej
```

### Wynik runu 6

```
id 6   cycle_id NULL   shoper / product_stocks
started  2026-08-17 22:36:58    finished 22:39:33    (155 s)
status   complete    pages_total 51
items_seen 1267   distinct_seen 1267

meta  baseline_source     raw_count_fallback
      baseline_raw_count  1271
      coverage_ratio      0.9969   (prog 0.9)
      skipped_items       0
      fail_reason         NULL
      count_reported      1267
      count_mismatch      0
      stale_state_file_removed  1

src_shoper_product_stocks  1273 rekordy  (bylo 1271)
  ze stemplem run 6   1267
  bez stempla            6
  z innym stemplem       0
  source_state        1273 x 'present'  — fetcher nie dotyka

sys_logs   dokladnie +1: id 979, info, shoper_fetch_product_stocks, OK
kod wyjscia 0
```

Regresja czysta (`zweryfikowano: 2026-08-17`):

```
5116  allowlista 5204, 7423, 7424, 7425  -> WSZYSTKIE ze stemplem 6
      martwe 5329, 5669, 5721            -> bez stempla
      products: purchase_price_net 4.05, stock 0, updated_at 2026-08-13 00:08:57

src_shoper_products  852, MAX(updated_at) 2026-08-14 01:32:01  BEZ ZMIAN
products             853, MAX(updated_at) 2026-08-13 00:09:07  BEZ ZMIAN
```

Mechanizm rozdzielił żywe warianty `5116` od martwych dokładnie tak, jak miał.

### Zestaw kontrolny — 6 rekordów, nie 5

Kryterium akceptacji zapisane przed runem brzmiało „dokładnie 5 i dokładnie te".
Po runie bez stempla jest `6`:

```
5329, 5669, 5721   trzy martwe warianty produktu 5116
7101               stock produktu 6672  (source_state = 'missing' po PATCH 2)
7104               stock produktu 6675  (source_state = 'missing' po PATCH 2)
6973               stock produktu 6544  <- NOWY, nieprzewidziany
```

Decyzja operatora z `2026-08-17`: **PASS** — realna zmiana w źródle, nie błąd kodu.

Podstawa decyzji: różnica domyka się co do jednego rekordu i jest wykazana
z `created_at` oraz `fetched_at`, a nie założona.

```
feed 11.08        1266
  + 2 nowe     -> 1268     7503 (produkt 6949), 7504 (produkt 6950)
                            created_at 2026-08-17 22:39:33
  - 1 znikniety -> 1267     6973 (produkt 6544), fetched_at 2026-08-11 20:02:27
                          = items_seen

RAW 1271 + 2 nowe = 1273 = rows_all
1273 - 1267 = 6 bez stempla = 5 znanych martwych + 6973
```

Semantyka pola `count` z API **potwierdzona**: `count_reported = 1267 = distinct_seen`,
`count_mismatch = 0`. To odblokowuje decyzję o awansie `count` na twardą bramkę
wykrywającą usunięcie pozycji w trakcie sweepu — patrz `docs/06_BACKLOG_NOW.md`.

### Wynik runu 7 — drugi kompletny run

`zweryfikowano: 2026-08-17`

```
id 7   cycle_id NULL   shoper / product_stocks
started  2026-08-17 23:05:48    finished 23:08:17    (149 s)
status   complete    pages_total 51
items_seen 1267   distinct_seen 1267

meta  baseline_source     last_complete_run   <- PIERWSZY RAZ, nie fallback
      baseline_run_id     6
      baseline_raw_count  1267                <- distinct_seen runu 6, nie COUNT(*)
      coverage_ratio      1.0                 (prog 0.9)
      count_reported      1267   count_mismatch 0
      skipped_items       0      fail_reason NULL
      stale_state_file_removed  brak klucza   <- plik usuniety juz w runie 6

sys_logs   dokladnie +1: id 980, info, shoper_fetch_product_stocks, OK
kod wyjscia 0
```

Run 7 przetestował **jedyną nieprzetestowaną dotąd ścieżkę baseline**. Mianownik
bramki pokrycia przestał być `COUNT(*)` z tabeli, a stał się `distinct_seen`
poprzedniego kompletnego runu. Pokrycie wyszło równo `1.0`.

Grupy stempli po runie 7:

```
rows_all       1273
stempel 7      1267
stempel 6         0     <- nic nie znikneło miedzy runami
NULL              6
stempel < 6       0
stempel > 7       0     <- zero stanow undefined
source_state   1273 x 'present'   — fetcher nadal nie dotyka
```

Bez aktualnego stempla — **dokładnie ta sama szóstka co po runie 6**:

```
5329, 5669, 5721   produkt 5116
6973               produkt 6544
7101               produkt 6672
7104               produkt 6675
```

Regresja i integralność (`zweryfikowano: 2026-08-17`):

```
products             853, MAX(updated_at) 2026-08-13 00:09:07   BEZ ZMIAN
src_shoper_products  852, MAX(updated_at) 2026-08-14 01:32:01   BEZ ZMIAN
5116                 allowlista 5204, 7423, 7424, 7425 -> stempel 7
                     martwe 5329, 5669, 5721           -> NULL
                     purchase_price_net 4.05, stock 0
                     updated_at 2026-08-13 00:08:57
```

Run zachował się idempotentnie: `distinct_seen` bez zmian, zero rekordów
utraconych, zero nowych, zero stanów niezdefiniowanych.

### Klasyfikacja dla Etapu B — symulacja read-only

`zweryfikowano: 2026-08-17`

Wynik zapytania odwzorowującego logikę D7 z PATCH 2, przy `R0 = 7`, `R1 = 6`.
**To jest symulacja SELECT-em. Żaden `source_state` nie został zmieniony.**

```
present     1267
suspect        0
missing        6   -> 5329, 5669, 5721, 6973, 7101, 7104
undefined      0

przejsc stanu do wykonania: 6   (limit D5 = 20)
```

Trzy rzeczy, które ten wynik mówi o Etapie B:

**`suspect = 0` nie jest przypadkiem.** Nic nie zniknęło ze źródła między runem 6
a 7, więc warstwa pośrednia jest pusta. Pierwszy prawdziwy `suspect` pojawi się
dopiero, gdy jakiś stock wypadnie z feedu dokładnie między dwoma kolejnymi runami.

**Wszystkie sześć `missing` wynika z `NULL`, nie ze stempla `< R1`** — bo kolumna
powstała dopiero przy runie 6. To dokładnie przypadek, dla którego decyzja `D6`
wymagała jawnej obsługi `NULL`. Predykat `last_seen_run_id < R0` złapałby tu
**zero** rekordów i dał cichy no-op z raportem „wszystko w porządku".
Ta sama pułapka co przy produktach `6672` / `6675`.

**Sześć przejść mieści się w limicie D5**, więc bramka bezpieczeństwa nie
zatrzymałaby zapisu.

### Produkt 6544 — przypadek rezydualny wystąpił naprawdę

`zweryfikowano: 2026-08-17`

Ten przypadek był przewidziany jako hipoteza przed runem. Run go potwierdził,
więc przestaje być hipotezą.

```
6544  source_state 'present', last_seen_run_id 5   -> produkt ZYJE
      allowlista = [6973], options = []            -> jeden jedyny stock
      6973 nie przyszedl w runie 6                 -> bez stempla
```

Stock jest jednocześnie **w allowliście**, **w RAW** i **nieobecny w źródle**.
To nie jest ani „brak wiersza", ani „wiersz spoza allowlisty" — to trzeci stan:
wiersz obecny, ale z danymi nieświeżymi.

Dziś nieszkodliwe: `cron/shoper_build_products.php` sprawdza **obecność wiersza**,
nie stempel, więc `SKIP_INCOMPLETE_STOCKS` się nie odpala i build jest bezpieczny.

### BLOCKER ARCHITEKTONICZNY PRZED IMPLEMENTACJĄ ETAPU B

Potwierdzony po dwóch kompletnych runach (`zweryfikowano: 2026-08-17`).

**Samo oznaczenie `source_state` NIE WYSTARCZY.**

Stock `6973` jest jednocześnie:

- w allowliście produktu `6544` (jako jedyny — `options` jest puste),
- obecny w RAW jako wiersz,
- nieobecny w źródle — nie wrócił ani w runie 6, ani w runie 7,
- klasyfikowany przez logikę D7 jako `missing`.

`cron/shoper_build_products.php` sprawdza **obecność wiersza**, nie stempel
i nie stan. Po oznaczeniu `6973` jako `missing` builder **nadal użyje jego danych
z `2026-08-11`** do policzenia ceny produktu `6544`.

Czyli reconciliation zapisze prawdę o źródle, a pricing i tak policzy się
ze stanu nieaktualnego. Oznaczenie bez zmiany po stronie odbiorcy tej informacji
niczego nie chroni.

Pomiar populacji: `1` przypadek po dwóch runach. Nie zero — więc nie jest to
przypadek teoretyczny.

**Sposobu naprawy nie rozstrzygamy w tym miejscu.** Decyzja należy do planu
Etapu B i musi zapaść **przed** implementacją, a nie w jej trakcie.
Do rozważenia są co najmniej: czytanie stanu rekordu przez builder,
wygaszanie produktu inną drogą, albo uznanie tego przypadku za dopuszczalny
z jawnie zapisanym uzasadnieniem.

Nie wolno zacząć Etapu B, traktując tę pozycję jako szczegół implementacyjny.

### Dwie sieroty stocków

`zweryfikowano: 2026-08-17`

```
7503 -> produkt 6949     7504 -> produkt 6950
```

Stocki produktów, których `src_shoper_products` jeszcze nie zna — ostatni sweep
produktów pochodzi z `2026-08-14`, a stocki są z dzisiaj. Przed runem orphanów
było `0`.

To naturalna konsekwencja rozjechanych dat obu warstw, nie błąd. Rozwiąże się
przy najbliższym pełnym fetchu produktów. Odwrotność sieroty `6321`, która jest
wierszem w `products` bez odpowiednika w RAW.

Reguła nazewnicza encji, ustalona przy tym etapie:

`entity` = sufiks nazwy tabeli RAW po `src_shoper_`.

Daje `products`, `product_stocks`, `product_images`, `option_values`, `shippings`,
`shipping_ranges`, `shipping_gauges` — bez decyzji ad hoc przy każdej encji.

---

## Sweep STOCKS — Etap B (reconciliation)

Status:

**RUNTIME TESTED / PASS — NOT DEPLOYED**

`zweryfikowano: 2026-08-18`

Plik: `cron/shoper_reconcile_product_stocks.php` (`521` linii, commit `62fbaca`).
Odpowiednik PATCH 2 dla encji `product_stocks`, z decyzjami `D1`–`D7` przeniesionymi
bez zmian.

Wynik apply (`sys_logs` id `981`, `2026-08-18 01:35:42`):

```
R0 = 7   R1 = 6

present   1267
suspect      0
missing      6   -> 5329, 5669, 5721, 6973, 7101, 7104
undefined    0

przejsc stanu: 6   (limit D5 = 20)
```

Wynik pokrywa się co do rekordu z symulacją read-only wykonaną przed implementacją.
Wszystkie sześć `missing` wynika ze stempla `NULL`, nie ze stempla `< R1` — kolumna
powstała dopiero przy runie 6. To dokładnie przypadek, dla którego `D6` wymagał
jawnej obsługi `NULL`.

### Blocker `6544` / `6973` — rozstrzygnięty w builderze

Blocker zapisany przed Etapem B brzmiał: samo oznaczenie `source_state` nie wystarczy,
dopóki builder czyta obecność wiersza, a nie jego stan.

Rozstrzygnięcie (commit `fab89db`, `cron/shoper_build_products.php`):

builder czyta `source_state` stocków z allowlisty i traktuje `missing` jak brak wiersza,
z jedną różnicą — nowy powód skipu **nie przerywa** trybu `build`. Powód jest zapisany
w kodzie: stan `missing` jest lepki i cofa go wyłącznie reconciliation, więc `break`
zatrzymałby postęp trybu `build` na tym produkcie na stałe.

Reakcja jest wyłącznie na `missing`. `suspect` oraz wartość nieznana są traktowane
zachowawczo jak `present` — przy progu pokrycia `0.9` run może dostać `complete`,
gubiąc część stocków, więc reakcja na `suspect` wyłączyłaby z buildu produkty, które żyją.

Dowód runtime (`sys_logs`, rebuild `2026-08-18 02:07`–`02:12`):

```
id 1025  produkt 6544  reason=stale_stock_rows:6973  stale_stock_ids=[6973]
id 1028  produkt 6672  reason=stale_stock_rows:7101  stale_stock_ids=[7101]
id 1029  produkt 6675  reason=stale_stock_rows:7104  stale_stock_ids=[7104]
```

Rebuild po tych skipach **nie przerwał się** i doszedł do `NO_WORK` (id `1037`),
czyli mechanizm zadziałał zgodnie z projektem.

Regresja pricingu `5116`: `purchase_price_net = 4.05`, `stock = 0` — bez zmian,
allowlista nietknięta (`zweryfikowano: 2026-08-18`).

---

## Sweep IMAGES — wykonany

Status:

**RUNTIME TESTED / PASS — NOT DEPLOYED**

`zweryfikowano: 2026-08-18`

Wcześniejszy zapis „Images — nieutwardzone", w tym stwierdzenie o `0` wystąpieniach
`sys_sync_runs` w fetcherze zdjęć, pochodzi z `2026-08-16` i jest **nieaktualny**.

Pliki (commit `76876d2`):

```
cron/shoper_fetch_product_images.php       przepisany na model pelnego sweepu (+869/-112)
cron/shoper_reconcile_product_images.php   nowy, 505 linii
config.example.php                         klucze images_* + komentarze
```

Migracja DDL `src_shoper_product_images` wykonana przez operatora — obie kolumny
obecne i zweryfikowane read-only: `last_seen_run_id bigint(20) unsigned NULL`,
`source_state varchar(16) NOT NULL DEFAULT 'present'`.

### Runy 8 i 9

```
id 8   shoper/product_images   complete   2026-08-18 02:23:55 -> 02:29:22   (327 s)
       143 strony   items_seen 1428   distinct_seen 1428
       baseline_source raw_count_fallback   baseline_raw_count 1436
       coverage_ratio 0.9944   (prog 0.9)   skipped_items 0
       count_reported 1428   count_mismatch false

id 9   shoper/product_images   complete   2026-08-18 02:30:38 -> 02:36:01   (323 s)
       143 strony   items_seen 1428   distinct_seen 1428
       baseline_source last_complete_run   baseline_run_id 8
       baseline_raw_count 1428   coverage_ratio 1.0
       count_reported 1428   count_mismatch false
```

`sys_logs`: dokładnie `+2` wpisy — id `1038` i `1039`, oba `info` / `OK`.

Obie ścieżki baseline zostały przetestowane, tak samo jak przy stockach: run 8 poszedł
fallbackiem z `COUNT(*)`, run 9 mianownikiem z `distinct_seen` poprzedniego runu.

Ostrzeżenie zapisane przed sweepem — bramka pokrycia liczona z `COUNT(*)` zawierającego
rekordy martwe — **nie zmaterializowało się**: zapas do progu wyniósł `1428` wobec
progu `1292`, czyli `136` rekordów.

### Reconciliation zdjęć

Wynik apply (`sys_logs` id `1040`, `2026-08-18 02:40:43`):

```
present   1428
suspect      0
missing     10
undefined    0
```

Dziesięć rekordów `missing`:

```
gfx_id  product_id  powod
  6895        5326  stare zdjecie po podmianie
  7751        6321  SIEROTA — produktu nie ma w src_shoper_products
  8202        6544  jedyne zdjecie produktu, ktory zniknal ze zrodla
  8416        6672  produkt source_state = 'missing' (PATCH 2)
  8419        6675  produkt source_state = 'missing' (PATCH 2)
  8573        5141  stare zdjecie po podmianie
  8574        5141  stare zdjecie po podmianie
  8645        6837  stare zdjecie po podmianie
  8659        6844  stare zdjecie po podmianie
  8661        6845  stare zdjecie po podmianie
```

### Zestaw kontrolny — 10 rekordów, nie 9

Kryterium zapisane w nagłówku skryptu przed runem brzmiało „DOKŁADNIE 9 i dokładnie te".
Faktyczny wynik to `10`. Nadwyżką jest `gfx 8202` produktu `6544`.

Rozliczenie arytmetyczne (`zweryfikowano: 2026-08-18`, read-only):

```
RAW przed sweepem        1436   (= baseline_raw_count runu 8)
  + 2 nowe            -> 1438   8797 (produkt 6949), 8798 (produkt 6950)
                                created_at 2026-08-18 02:29:22
  rows_all               1438
  - distinct_seen        1428
  = bez stempla            10   = 9 z prognozy + 8202
```

Różnica domyka się co do jednego rekordu. Nadwyżka `8202` to jedyne zdjęcie produktu
`6544`, którego jedyny stock `6973` również przestał być zwracany; `fetched_at` obu
rekordów to `2026-08-11` (`20:02:27` stock, `20:09:36` zdjęcie). Produkt zniknął
ze źródła w **obu warstwach spójnie**.

Prognoza nie mogła go objąć, bo w snapshocie z `2026-08-11` nic nie odróżniało go
od żywych — wykrywalny stał się dopiero wtedy, gdy pełny sweep go nie zobaczył.
To ten sam mechanizm co „przewidziano 5, wyszło 6" przy stockach.

Decyzja: **PASS — realna zmiana w źródle, nie błąd kodu.**

Zastrzeżenie proceduralne, zapisane świadomie: własna reguła skryptu wymaga rozliczenia
**przed** `--apply`, a to rozliczenie powstało **po**. Przy następnym `--apply` obowiązuje
kolejność pierwotna: dry-run -> rozliczenie różnicy wobec powyższej listy -> apply.

### Semantyka `count` potwierdzona dla drugiej encji

```
run 8   count_reported 1428 = distinct_seen 1428   count_mismatch false
run 9   count_reported 1428 = distinct_seen 1428   count_mismatch false
```

Pole `count` z API liczy ten sam zbiór co sweep — potwierdzone teraz dla
`product-stocks` **oraz** `product-images`. Dla `products` semantyki nadal
NIE zweryfikowano i nie wolno jej zakładać przez analogię.

### Dwie sieroty zdjęć — te same produkty co przy stockach

```
8797 -> produkt 6949     8798 -> produkt 6950
```

Plus sierota `7751` -> produkt `6321`, czyli wiersz w `products` bez odpowiednika
w RAW. Razem `3` sieroty w zdjęciach.

`6949` i `6950` mają teraz wiersze w stockach **i** w zdjęciach, a nie mają
w `src_shoper_products` — ostatni sweep produktów pochodzi z `2026-08-14`.
Powinno zniknąć przy najbliższym pełnym fetchu produktów.

---

## Najważniejszy potwierdzony błąd

### Shoper reconciliation

Fetchery potrafią:

- dodać nowy rekord
- zaktualizować istniejący rekord

Same fetchery nadal nie rozpoznają sytuacji, gdy rekord znika ze Shopera — i nie
mają jej rozpoznawać. Podział jest celowy: **fetcher stempluje, osobny skrypt
reconciliation klasyfikuje**. Utrzymany konsekwentnie dla trzech encji
(`zweryfikowano: 2026-08-18`).

Stan na `2026-08-18`:

```
products         PATCH 1 sweep + PATCH 2 reconciliation      wykonane
product_stocks   Etap A sweep + Etap B reconciliation        wykonane
product_images   sweep + reconciliation                      wykonane
```

Wszystkie sześć w statusie **NOT DEPLOYED**. Kod istnieje wyłącznie lokalnie,
na gałęzi `feat/shoper-foundation`; klasyfikacje zostały wykonane na realnej
bazie i ich wyniki są trwałe. Dopóki kod nie jest na hostingu, żadna z tych
operacji nie wykonuje się cyklicznie sama.

Otwarte pozostają trzy tabele wysyłkowe (`src_shoper_shippings`,
`src_shoper_shipping_ranges`, `src_shoper_shipping_gauges`) — nie mają ani sweepu,
ani oceny, czy dotyczy ich ten sam problem.

---

## PATCH 3 — `products.availability_status`

Status:

**RUNTIME TESTED / PASS — NOT DEPLOYED**

`zweryfikowano: 2026-08-20`

Kolumna przestała być martwa. Ma pisarza i realne wartości; **czytelnika nadal
nie ma** — patrz „Czego PATCH 3 świadomie nie robi" niżej.

### Decyzje operatora (HUMAN_GATE `G1`–`G8`, `2026-08-19`)

```
G1 = A2        lustro src_shoper_products.source_state + regula sieroty
G2 = missing   slownik zamkniety: present / suspect / missing; BEZ wartosci 'orphan'
G3 = D2        present -> present
               suspect -> suspect, BEZ zerowania stocku
               missing -> missing + stock 0
G4 = C1        zerowany wylacznie stock; purchase_price_net, allegro_price_gross
               i price_gross NIETKNIETE
G5 = B3        builder obsluguje wiersze majace odpowiednik w src_shoper_products;
               osobny skrypt obsluguje WYLACZNIE sieroty. Zbiory rozlaczne strukturalnie
G6 = K1        dane najpierw, kod potem (pelna kolejnosc w sekcji „Aktualny etap")
G7 = E1        kolumna opisuje WYLACZNIE obecnosc w zrodle;
               $.translations.pl_PL.active pozostaje osobna osia
G8 = H1        $.main_image poza zakresem
```

### Pliki

```
cron/shoper_build_products.php              +298 / -5   (85 linii wykonywalnych,
                                            reszta to komentarze i docblock)
cron/shoper_reconcile_orphan_products.php   nowy, 424 linie
tests/patch3_availability_test.php          nowy, 449 linii, 150 asercji
```

Liczby wobec `ea22449`, po trzech rundach review (`zweryfikowano: 2026-08-20`).
Usuniętych linii jest **pięć** i żadna nie należy do pricingu, allowlisty ani
filtra zdjęć D — bloki te są bajtowo identyczne z `ea22449`, co sprawdza `T12`.

Gałąź `feat/patch3-availability`, odbita z `ea22449`. **Nie scalona i nie zacommitowana**
na dzień `2026-08-20`.

### Mechanizm

Builder zapisuje status **przed** trzema bramkami wyjścia z iteracji: przed
`json_decode`, przed `SKIP_INCOMPLETE_STOCKS` i przed `SKIP (unchanged)`. To jest
sedno patcha — bez tego produkty `6544`, `6672`, `6675` nigdy nie doszłyby do zapisu,
bo są odcinane przez skip stocków, a `6321` nie jest w ogóle iterowany.

`stock = 0` dla `missing` jest **regułą derywacji**, nie mutacją: upsert ma
`stock = VALUES(stock)`, więc jednorazowy `UPDATE` zostałby cofnięty.

`source_state` **NIE wchodzi** do `source_hash` — dodanie unieważniłoby cache całego
katalogu. Zamiast tego bramkę hasha omijają dwa wąskie przypadki:

```
recovery missing -> present      zeby wyzerowany stock dalo sie odbudowac
roznica stock wyliczony vs zapisany   bo flaga recovery jest JEDNORAZOWA i pierwszy
                                 przebieg ja zuzywa, gdy stock jest jeszcze 'missing'
```

Drugi warunek wykryło dopiero **drugie review** — pierwsza wersja utrwalała
`stock = 0` na stałe dla produktu wracającego ze źródła.

`TOTAL_STATUS_WRITES` liczy **wyłącznie faktyczne zmiany wartości statusu**,
wyprowadzone z porównania poprzedniej i nowej wartości. `rowCount()` tego `UPDATE`
tym licznikiem NIE jest — `WHERE` ma dwa alternatywne warunki i drugi podnosi
`rowCount` bez zmiany statusu.

### Wynik — stan po pełnym rebuildzie

`zweryfikowano: 2026-08-20`

```
products                     855   (bylo 853; +6949, +6950)
  present                    851
  missing                      4   -> 6321, 6544, 6672, 6675
  suspect                      0
  missing z niezerowym stockiem  0

TOTAL_STATUS_WRITES            3   -> 6544, 6672, 6675
orphan reconciler              1   -> 6321: present -> missing, stock 426 -> 0
rebuild                       22 wywolania do NO_WORK, 141 upsertow, 863 skipy
sys_logs                      +34: 21 x OK, 5 x STALE_IMAGES_FILTERED,
                              4 x warn SKIP_INCOMPLETE_STOCKS, 3 x AVAILABILITY_CHANGED,
                              1 x NO_WORK
```

Cztery `missing` i ich pochodzenie:

```
6321   brak wiersza w src_shoper_products (sierota)   -> pisze osobny skrypt
6544   RAW source_state = 'missing'                   -> pisze builder, mimo skipu stockow
6672   RAW source_state = 'missing'                   -> jw.
6675   RAW source_state = 'missing'                   -> jw.
```

Zgodność zbiorów sprawdzona jako **różnica symetryczna, nie jako lista**:

```sql
(availability_status <> 'present') <> (brak RAW OR RAW.source_state <> 'present')
-> 0 niezgodnosci
```

### Runtime verification `T0`–`T12`

**FINAL: PASS, zero blockerów** (`2026-08-20`).

```
T0  baseline (potwierdzenie historyczne)      PASS
T1  kryterium dry-run co do wiersza            PASS   {6544} oraz {6321}
T2  ZERO WRITE w dry-run                       PASS   sys_logs stalo na 1048
T3  idempotencja                               PASS   drugi apply: 0 zmian, brak wpisu
T4  regresja pricingu                          PASS   bloki bajtowo identyczne z ea22449,
                                                      5116 = 4.05 / 6.46
T5  regresja postepu buildera                  PASS   NO_WORK osiagniete
T6  trwalosc zapisu po buildzie                PASS*  patrz ograniczenie nizej
T7  odpornosc UPDATE statusu                   PASS   144 z 855 wierszy dotknietych,
                                                      zero Invalid parameter number
T8  regresja filtra zdjec D                    PASS   5 oczyszczonych, 4 pozostaja
T9  sciezka suspect                            PASS   0 = 0 we wszystkich warstwach
T10 slownik zamkniety                          PASS   {missing, present}
T11 rozlacznosc wlascicieli                    PASS   854 + 1 = 855, czesc wspolna 0
T12 lint i diff                                PASS   php -l x3, harness 150/150
```

`*` **Ograniczenie `T6`, zapisane świadomie:** ścieżka „produkt jednocześnie `missing`
**i** osiągalny przez UPSERT" nie ma dziś ani jednego przypadku w danych — wszystkie
trzy RAW-`missing` mają też martwe stocki. Trwałość na tej ścieżce opiera się na
regule derywacji w kodzie i na harnessie, nie na runtime.

### Filtr zdjęć — faktyczny wynik rebuildu

```
OCZYSZCZONE (5)   5141 [8591,8590]  5326 [8594]  6837 [8657]
                  6844 [8665,8658]  6845 [8664,8660]
POZOSTAJA  (4)    6321 [7751]  6544 [8202]  6672 [8416]  6675 [8419]
```

Cztery nieoczyszczone to dokładnie zbiór nieosiągalny dla filtra: jeden bez wiersza
w RAW, trzy odcięte przez `SKIP_INCOMPLETE_STOCKS` przed sekcją zdjęć. **To jest
zachowanie zgodne z projektem**, opisane w kodzie filtra od `2026-08-19`.
Ich `updated_at` przesunął się przez zapis statusu, ale `raw_json` pozostał zamrożony —
martwe `gfx_id` w nim zostały.

### Czego PATCH 3 świadomie nie robi

**`products.availability_status` ma pisarza, ale NADAL NIE MA CZYTELNIKA.**
Żaden kod nie podejmuje na jego podstawie decyzji. Docelowym czytelnikiem jest
bramka publikacji w warstwie kanału — osobna pozycja backlogu („Lifecycle ofert").

Dopóki jej nie ma, przed publikacją produktu wycofanego chroni **wyłącznie**
`stock = 0` i `INVALID_OFFER_STOCK` w `cron/allegro_generate_offer_v2.php`.
Różnica wobec stanu sprzed PATCH 3 jest jednak istotna: to `0` jest teraz wynikiem
**reguły**, a nie zbiegu okoliczności — wcześniej `6321` bronił się przed publikacją
tylko tym, że nikt nie policzył mu ceny.

Poza zakresem świadomie: `$.main_image` (`G8`), `product_attributes`, ceny (`G4`),
blokada publikacji i lifecycle ofert.

### Pozycja niedomknięta, nieblokująca

`FORCE_REBUILD_STOCK_MISMATCH` — sygnał wypisuje się przy każdej różnicy między
wyliczonym a zapisanym stockiem, także wtedy, gdy `source_hash` i tak by się rozjechał
i bramka przepuściłaby wiersz bez tego mechanizmu. Nazwa obiecuje więcej, niż mierzy.
Zachowanie danych jest poprawne; to cleanup nazewnictwa i logowania.
Patrz `docs/06_BACKLOG_NOW.md`.

Dwa wystąpienia przy rebuildzie `2026-08-20` — produkty `5286` i `6717` — zweryfikowano:
oba mają w świeżym RAW (run 14) `stock_qty = 0` przy `active = 1`, więc `products.stock`
był nieaktualny od buildu z `2026-08-18`. Korekta jest poprawna, oba pozostały `present`,
`availability_status` nie brał w tym udziału.

---

## Potwierdzone przypadki kontrolne

### Produkty bez stempla

`zweryfikowano: 2026-08-16`

```
6672  fetched_at 2026-04-13 18:26:20  bez stempla
6675  fetched_at 2026-06-03 22:05:35  bez stempla
```

Oba produkty nie zostały objęte stemplem runu `5`, czyli Shoper przestał je zwracać.

Po PATCH 2 mają `source_state = 'missing'` (`zweryfikowano: 2026-08-17`).

---

### Sierota `6321`

Nowy przypadek, odwrotny do `6672` / `6675` (`zweryfikowano: 2026-08-16`):

- `product_id 6321` istnieje w `products`
- nie ma odpowiadającego wiersza w `src_shoper_products`

Wyjaśnienie: `products` jest w praktyce append-only — w kodzie nie ma `DELETE FROM products` (`zweryfikowano: 2026-08-16`).

To tłumaczy zarówno istnienie sieroty `6321`, jak i arytmetykę `853` wierszy w `products` przy `852` rekordach w `src_shoper_products`.

Nie jest to więc „wiersz nie wiadomo skąd", tylko konkretna własność katalogu.

Klasyfikacja napędzana przez `src_shoper_products` **go nie obejmie**, bo w RAW po prostu go nie ma.

To **nie jest bloker PATCH 2** — decyzja `D2` wyklucza warstwę `products` z zakresu PATCH 2.

Przypadek należy do przyszłego PATCH 3.

---

### Stocki / warianty — produkt `5116`

Stan aktualny (`zweryfikowano: 2026-08-17`):

```
5116  purchase_price_net = 4.05   stock = 0   updated_at 2026-08-13 00:08:57
```

Wartość `3.20` jest **historyczna** — pochodzi sprzed commita `09f1198` i nie opisuje stanu bieżącego.

W `src_shoper_product_stocks` dla produktu `5116` nadal są WSZYSTKIE stock_id:

```
5204, 5329, 5669, 5721, 7423, 7424, 7425
```

Czyli stare rekordy `5329`, `5669`, `5721` nie zostały usunięte z RAW.

Nie wpływają już jednak na cenę.

Mitygacja:

ryzyko pricingu ze starych wariantów jest od commita `09f1198` mitygowane allowlistą `$.stock.stock_id` + `$.options[]` w `cron/shoper_build_products.php` (fail-closed, `SKIP_INCOMPLETE_STOCKS`).

Allowlista jest budowana z `src_shoper_products.data_json`. Dla `5116` obejmuje `5204` oraz `[7423, 7424, 7425]`.

Cena zakupu jest liczona z wariantów w:

`cron/shoper_build_products.php`

Wniosek:

to nie jest otwarty błąd cenowy. To otwarty problem **higieny RAW** — stare rekordy nadal tam są, a allowlista jest obejściem na poziomie builda, nie naprawą źródła.

Ostrzeżenie na czas sweepu stocków:

NIE WOLNO usunąć allowlisty, uznając, że sweep ją zastępuje. Inaczej błąd ceny wróci.

`5116` zostaje jako **test regresji** dla sweepu stocków — kontrola, że mitygacja nie została zepsuta.

---

### Zdjęcia

`zweryfikowano: 2026-08-18` — pozycja przestała być „nie re-weryfikowana".

Stare zdjęcia pozostające w RAW po zmianie zdjęć w Shoperze są **zmierzone
i oznaczone**: `10` rekordów `source_state = 'missing'`, lista w sekcji
„Sweep IMAGES" wyżej.

Produkty z podmienionym zdjęciem: `5141`, `5326`, `6837`, `6844`, `6845`.
Zdjęcia po produktach nieobecnych w źródle: `6321`, `6544`, `6672`, `6675`.

**BLOCKER ROZWIĄZANY — builder filtruje zdjęcia po `source_state`.**

Status: **LOCAL TESTED / PASS — NOT DEPLOYED**. Powstało na gałęzi
`feat/shoper-images-filter` z `f042eaa`, **scalone** na `feat/shoper-foundation`
`2026-08-19` (`zweryfikowano: 2026-08-19`).

`cron/shoper_build_products.php:158` czyta zdjęcia teraz tak:

```
SELECT gfx_id, sort_order, is_main, is_hidden, extension, name, data_json, source_state
FROM src_shoper_product_images
WHERE product_id = :product_id
ORDER BY sort_order ASC, gfx_id ASC
```

`WHERE` i `ORDER BY` **bez zmian**. Filtr działa w pętli, a nie w zapytaniu —
dzięki temu da się policzyć i zalogować, co odpadło. Kolumna `is_hidden` nadal jest
pobierana i **nigdy nieużywana** — świadoma decyzja, patrz niżej.

Zakres naprawy, zweryfikowany osobnym zapytaniem (suma kontrolna `10`):

```
zasieg                                       martwych_gfx  produktow
OSIAGALNY: filtr zdjec go obejmie                       6          5
POZA: brak wiersza w src_shoper_products                1          1
POZA: produkt skipowany na stale_stock_rows             3          3
```

Czyli filtr czyści **`6` z `10`** martwych `gfx_id`, w `5` z `9` dotkniętych
produktów. Poza zasięgiem zostają `4`: `7751` (sierota `6321`) oraz `8202` / `8416`
/ `8419` (produkty `6544` / `6672` / `6675`, odcięte wcześniej na `stale_stock_rows`).
Te cztery naprawi dopiero PATCH 3 wraz z rozstrzygnięciem sieroty.

Stan przed zmianą (`zweryfikowano: 2026-08-18`): wszystkie `10` martwych
`gfx_id` jest osadzonych w `products.raw_json`, a dla pięciu produktów martwe
zdjęcie jest **pierwsze na liście**, bo przy równym `sort_order` wygrywa niższy
`gfx_id`, a martwe są zawsze starsze:

```
produkt  martwe (pierwsze)  zywe
  5141   8574  sort 1       8591  sort 1
  5326   6895  sort 1       8594  sort 2
  6837   8645  sort 1       8657  sort 1
  6844   8659  sort 1       8665  sort 2
  6845   8661  sort 1       8664  sort 2
```

Dla `5141`, `5326`, `6837`, `6844`, `6845` **oba** wiersze mają `is_main = 1`.

### Rozstrzygnięcia taska filtra (`2026-08-19`)

**`source_hash`.** Filtr stoi PRZED akumulacją `$imagesJsonUsed`, która wchodzi do
`$sourceHash`. Dzięki temu hash zmienia się **dokładnie tym `5` produktom**, które
mają martwe zdjęcie, i wymusza na nich rebuild w trybie `refresh`. Pozostałe `844`
produkty bez martwych zdjęć mają hash niezmieniony — zero churnu.

**Wybór zdjęcia głównego.** Bez zmian w kodzie. Sam filtr redukuje populację
produktów z więcej niż jednym `is_main = 1` z `5` do `0`. Determinizm kolejności
zapewnia istniejące `ORDER BY sort_order ASC, gfx_id ASC` przy `gfx_id` będącym
kluczem głównym.

**`is_hidden`.** Bez zmiany — kolumna nadal jest pobierana i nieużywana.
`is_hidden = 1` występuje w `0` z `1438` wierszy (`zweryfikowano: 2026-08-19`).

**`6544` / `6672` / `6675`.** Poza zasięgiem filtra — jedyny stock każdego z nich
ma `source_state = 'missing'`, więc builder kończy iterację na
`SKIP_INCOMPLETE_STOCKS` zanim czyta zdjęcia. Ich `raw_json` zachowa martwy URL.
To stan zastany, nie regresja tego taska. Należy do **PATCH 3**, który pozostaje
osobnym taskiem.

### Kontrola regresji i baseline

`5116` pozostaje **kontrolą regresji**: `3` zdjęcia, `0` martwych, więc jego
`source_hash` i `purchase_price_net` mają pozostać niezmienione.

Baseline zmierzony przed rebuildem (`zweryfikowano: 2026-08-19`):

```
produkt  zdjec  source_hash
  5116       3  f78fe57c02163e7a1dfa90f7fb62ba25aac85970   <- kontrola regresji
  5141       4  e2280ee999934cdf62d514c0705101709a733ef2
  5326       2  10a9c24f7a9fe27dcf4c0fb9eaabcf7f570bc3a2
  6837       2  b32176cc3769a4e52330251316599f57e45d0b0e
  6844       3  36d191a046704c5068de9fe381c85cf38ab1cd92
  6845       3  6f32769e3b3001f3261e6aa606408adfdc648c6f
```

### Pełny rebuild NIE został wykonany

Stan „po" nie istnieje empirycznie. Poziom dowodu tej zmiany to lint oraz test
logiki filtra; pełnego przebiegu `cron/shoper_build_products.php` nie uruchomiono,
bo skrypt ładuje `config.php` i wykonuje realny zapis do `products`.

Rebuild będzie potrzebny **później**, do runtime-verification filtra. Jego kolejność
względem PATCH 3 i względem integracji gałęzi **ustala koordynator** — nie jest
tu wyznaczana.
---

### Option values

Po wykonaniu pełnego cyklu synchronizacji:

`stale_option_values = 0`

Na ten moment nie potwierdzono problemu dla `src_shoper_option_values`.

`przeniesione z wcześniejszego checkpointu, nie re-weryfikowane`

---

## Stan danych

`zweryfikowano: 2026-08-20`

```
src_shoper_products          854    present 851 / suspect 0 / missing 3
                                    ostatni sweep: run 12, 2026-08-19 22:09
src_shoper_product_stocks   1273    present 1267 / suspect 0 / missing 6
                                    ostatni sweep: run 14, 2026-08-19 22:26
src_shoper_product_images   1438    present 1428 / suspect 0 / missing 10
                                    ostatni sweep: run 16, 2026-08-19 22:39
products                     855    present 851 / suspect 0 / missing 4
                                    MAX(updated_at) 2026-08-20 00:17:17
alg_offers                    13
alg_orders                     1
```

Trzy warstwy RAW są **zsynchronizowane** — wszystkie pochodzą z tego samego wieczoru
`2026-08-19`. Wcześniejszy rozjazd czterech dni między warstwą produktów a pozostałymi
zniknął.

`products` zostało w pełni przebudowane `2026-08-20 00:12`–`00:17` (`sys_logs`
id `1050`–`1083`, kończy się `NO_WORK`). Rebuild wykonał się **po** reconciliation
wszystkich trzech warstw i **po** PATCH 3, więc `raw_json` jest wolny od martwych
zdjęć wszędzie tam, gdzie builder w ogóle dociera — z czterema wyjątkami opisanymi
w sekcji „PATCH 3".

`suspect` ma populację `0` we wszystkich czterech miejscach. Ta ścieżka nigdy nie
wykonała się na żywych danych i jest pokryta wyłącznie testem jednostkowym.

Kategorie Allegro w `products` (`zweryfikowano: 2026-08-16`):

```
322024 = 509
46107  = 181
121600 = 42
121619 = 10
261258 = 7
bez kategorii = 104
```

Snapshoty parametrów w `alg_category_parameters` pochodzą z `15-16 kwietnia 2026`
(`zweryfikowano: 2026-08-16`).

Nie zakładamy, że nadal są aktualne.

---

## Oczekiwane zachowanie

Rozdzielamy dwie warstwy.

### Warstwa produktu bazowego

`products.availability_status` to **fakt o produkcie bazowym**.

Jeżeli produkt znika u dostawcy:

- produkt zostaje w naszej bazie
- produkt dostaje status nieaktywny w `products.availability_status`
- stock ma wynosić `0`

Nie usuwamy automatycznie całej historii produktu.

Zerowanie stocku ma być **regułą derywacji w builderze**, a nie jednorazową mutacją.

Powód: `cron/shoper_build_products.php` ma `stock = VALUES(stock)` w upsercie, więc jednorazowy `UPDATE products SET stock = 0` zostanie nadpisany przy najbliższym buildzie (`zweryfikowano: 2026-08-16`).

Reguła zapisana pierwotnie brzmiała `stock = 0, gdy source_state <> 'present'`
i powstała, gdy stany były dwa. **PATCH 3 ją zawęził** decyzją `G3 = D2`:
zeruje wyłącznie `missing`, `suspect` nie rusza stocku. Powód w sekcji „PATCH 3".

Stan po PATCH 3 (`zweryfikowano: 2026-08-20`):

- **pisarz jest**: `cron/shoper_build_products.php` dla wierszy mających odpowiednik
  w `src_shoper_products` oraz `cron/shoper_reconcile_orphan_products.php` dla sierot.
  Zbiory są rozłączne strukturalnie — to jest treść decyzji `G5 = B3`, a nie
  złamanie zasady jednego pisarza: każdy WIERSZ ma dokładnie jednego właściciela
- **czytelnika nadal NIE MA**: `0` miejsc w kodzie podejmujących decyzję na podstawie
  tej kolumny. Docelowo bramka publikacji w warstwie kanału — patrz pozycja
  „Lifecycle ofert" w `docs/06_BACKLOG_NOW.md`

Pytanie otwarte, **świadomie pozostawione poza PATCH 3**:

co dzieje się z `product_attributes` produktu, który zniknął ze źródła — czy rekordy
zostają aktywne. PATCH 3 tej tabeli **nie dotknął** i to była decyzja, nie przeoczenie:
atrybut to fakt o produkcie („marka to X", „IP20"), a fakt nie przestaje być prawdziwy,
gdy dostawca wycofa produkt; kasowanie utrudniłoby wznowienie oferty przy powrocie.

Dodatkowo wariant „dezaktywuj atrybuty" jest dziś **niewykonalny bez DDL**:
`product_attributes` nie ma kolumn `is_active` ani `confidence_level`, mimo że
`docs/09_V3_DATA_ARCHITECTURE.md` je wymienia. To osobny rozjazd docs vs schema —
patrz `docs/06_BACKLOG_NOW.md`, sekcja o rozjeździe `docs/01` i `docs/09`.

#### Czy `suspect` zeruje stock — ROZSTRZYGNIĘTE `2026-08-19`

**Decyzja `G3 = D2`: `suspect` zmienia status na `'suspect'`, ale NIE zeruje stocku.**

Uzasadnienie ilościowe: `suspect` oznacza „produkt nie był widziany w OSTATNIM
kompletnym runie, ale był w poprzednim". Przy `products_min_coverage_ratio = 0.9`
run może dostać status `complete`, nie widząc do ~85 produktów z 850 — reakcja
zerowaniem wygasiłaby je wszystkie po **jednym** pominięciu. Profil ryzyka jest
niesymetryczny: fałszywe wygaszenie zdejmuje żywy produkt ze sprzedaży, fałszywe
„dostępny" naprawia się przy następnym runie.

Zaimplementowane i pokryte testem. **Populacja live nadal `0`** — ścieżka nie
wykonała się ani razu na żywych danych, w żadnej warstwie, więc jedynym dowodem
jej poprawności jest `tests/patch3_availability_test.php`.

### Warstwa kanału

Decyzja o publikacji oraz lifecycle oferty (pause / end / resume) **nie należą** do warstwy `products`.

Należą do warstwy kanału i `alg_offers`, i będą realizowane osobno.

Podstawa: `docs/08_PRODUCT_REQUIREMENTS.md` §7 i §11 — status produktu bazowego to co innego niż status oferty kanałowej.

Wrzucenie blokady publikacji do `products` uniemożliwiłoby drugiemu kontu Allegro własną politykę.

Dlatego blokada publikacji i pause / end są poza PATCH 3 — patrz pozycja „Lifecycle ofert" w `docs/06_BACKLOG_NOW.md`.

---

## Manualny smoke test

Status:

**WARUNKI WEJŚCIA SPEŁNIONE — do wznowienia decyzją koordynatora**

`zweryfikowano: 2026-08-20`

Wszystkie przyczyny wstrzymania zostały zdjęte:

```
trzy tabele RAW maja sweep i reconciliation      2026-08-18
filtr martwych zdjec w builderze                 2026-08-19, scalony
rozjazd dat warstw RAW                           usuniety 2026-08-19 (runy 11-16)
sieroty 6949 / 6950                              domkniete, maja wiersz w products
PATCH 3 (availability_status)                    2026-08-20, T0-T12 FINAL PASS
rebuild products z filtrem                       2026-08-20 00:12-00:17
```

`products.raw_json` jest wolny od martwych `gfx_id` wszędzie tam, gdzie builder
dociera. Zostają cztery wyjątki — `6321`, `6544`, `6672`, `6675` — nieosiągalne
dla filtra i **oznaczone jako `missing` ze `stock = 0`**, więc bramka kanału
i tak ich nie wypuści. To zachowanie zgodne z projektem, nie zaległość.

Smoke testu nie wznawiam samodzielnie — to osobna decyzja.

---

## Środowisko pracy Claude Code

Checkpoint `2026-08-12`.

Środowisko jest przygotowane i przetestowane.

Gotowe:

- root `CLAUDE.md`
- `.claude/settings.json`
- bezpieczne uprawnienia Claude Code
- read-only dostęp Claude do testowej bazy `yu7ru4_integrator`
- agent `implementer`
- agent `code-reviewer`
- agent `db-data-reviewer`
- agent `architecture-reviewer`
- agent `security-reviewer`
- agent `test-reviewer`
- `claude-council`
- lokalny test `claude-council --local`
- `jq`

Konto Claude Code do bazy zostało potwierdzone jako read-only: wyłącznie `SELECT` i `SHOW VIEW`.

---

## Stan warstw v3

- `product_attributes`: Foundation `1A` — mechanizm wykonany, `ean` bez danych (`0` rekordów)
- `product_attributes`: Foundation `1B` — mechanizm wykonany poza `kind`, pokrycie częściowe
- generator v3: **nierozpoczęty**
- generator v2: referencja, nierozwijany

Liczby pokrycia: sekcja „Product attributes" wyżej.

Warstwa danych v3 jest częściowo gotowa.

Sam generator v3 to osobna sprawa i nie jest teraz w pracy.

---

## Źródła prawdy

Źródłem prawdy są:

- aktualny kod w repo
- schema aktualnej bazy
- aktywne tabele systemu
- aktualne docs

Najważniejsze tabele:

- `src_shoper_*`
- `sys_sync_runs`
- `products`
- `product_attributes`
- `alg_category_parameters`
- `alg_product_manual_attributes`
- `alg_offers`
- `sys_logs`

---

## Nie są źródłem prawdy

Nie traktujemy jako źródła prawdy:

- pamięci z czatów
- starych payloadów testowych
- starych backupów kodu
- luźnych ustaleń
- starych wyników testów
- Notion jako technicznego źródła prawdy

---

## Ważna zasada

Nie zgadujemy brakujących:

- ID
- `parameter_id`
- `value_id`
- mapowań
- danych z bazy
- danych API

Jeżeli czegoś nie wiemy, najpierw to sprawdzamy.

---

## Następny krok

Fundament RAW jest domknięty dla trzech tabel objętych P1 i scalony na jednej
gałęzi `feat/shoper-foundation` (`zweryfikowano: 2026-08-19`).

Dwa taski domknięte `2026-08-19` i **scalone** na tej gałęzi, oba
**LOCAL TESTED / PASS — NOT DEPLOYED**:

- **filtr martwych zdjęć** w `cron/shoper_build_products.php` — szczegóły
  i pomiary w sekcji „Zdjęcia" wyżej,
- **hardening** `cron/shoper_reconcile_product_images.php` — `rollBack()`
  strzeżony przez `inTransaction()` plus trzyczęściowy hardening `CronLock`;
  szczegóły w pozycji `1` niżej.

**PATCH 3 domknięty `2026-08-20`** — `T0`–`T12` FINAL PASS, zero blockerów.
Rebuild `products` wykonany i zweryfikowany. Kod na gałęzi
`feat/patch3-availability`, **niescalony i niezacommitowany**. Szczegóły
w sekcji „PATCH 3 — `products.availability_status`".

Następny krok merytoryczny:

**scalenie `feat/patch3-availability` do `feat/shoper-foundation`** — osobna
decyzja, wymaga commita, którego jeszcze nie wykonano.

Potem, w kolejności do ustalenia przez koordynatora:

- lifecycle ofert / bramka publikacji — dopiero to daje `availability_status`
  czytelnika. Dziś kolumna ma pisarza i nikogo, kto ją czyta
- wznowienie manualnego smoke testu — warunki wejścia są od `2026-08-20` spełnione:
  trzy warstwy RAW zsynchronizowane, `products` przebudowane po reconciliation
- ekstrakcja wspólnej warstwy sync-run do `lib/` — pozycja `2` niżej, nadal otwarta
- hardening `cron/shoper_reconcile_products.php` — trzecia kopia nadal bez obu osłon
- wdrożenie na hosting — osobna bramka; uwaga: builder czyta `source_state`
  z **trzech** tabel RAW, patrz pozycja `5` niżej

### Pozycje otwarte, wyniesione z review integracji `2026-08-18`

Znaleziska pięciu reviewerów, których **nie wolno** naprawiać przy okazji —
każda jest osobną decyzją:

1. **Rozjazd trzech kopii reconcilera — ROZWIĄZANY W DWÓCH TRZECICH `2026-08-19`.**
   `cron/shoper_reconcile_product_images.php` ma dziś obie osłony: `rollBack()`
   strzeżony przez `inTransaction()` oraz trzyczęściowy hardening `CronLock`
   (`try/catch` wokół `release()`, `unset($e)`, jawne `$lock = null`).
   Powstało na gałęzi `feat/images-reconciler-hardening` odbitej z `f042eaa`,
   **scalone** na `feat/shoper-foundation` `2026-08-19`. Status: NOT DEPLOYED.
   Poziom dowodu: `php -l` PASS oraz runtime PASS **na harnessie** odtwarzającym
   strukturę ramek — nie na samym pliku, który ładuje `config.php`, więc uruchamia
   go wyłącznie operator. Pięciu reviewerów, zero blockerów.

   Skutek defektu przed poprawką: pierwotny błąd zastąpiony komunikatem
   „no active transaction", oraz uncaught fatal z kodem `255` zamiast `1`
   i stack trace na stderr. Dane pozostawały bezpieczne (InnoDB), traciła diagnostyka.

   **Pozostaje otwarte:** `cron/shoper_reconcile_products.php` nadal nie ma żadnej
   z tych dwóch osłon — status `LOCAL TESTED / PASS`, stoi w kolejce deployu,
   więc jego zmiana jest osobną decyzją. Ekstrakcja wspólnej warstwy również
   pozostaje otwarta; punktowe wyrównanie dwóch kopii jej nie zastępuje.

   Poprzedni zapis cytował `images:453` i `:499-503`. Kotwice były nieaktualne już
   w chwili zapisu — commit `f042eaa` rozszerzył nagłówek pliku o 22 linie, przez
   co faktyczne miejsca to były `:475` i `:523`. Poprawione `2026-08-19`.

   Findingi reviewerów wykraczające poza ten defekt są w
   `TO_COORDINATOR_IMAGES_HARDENING.md` i **nie** zostały wpisane do backlogu —
   to propozycje do rozstrzygnięcia, nie zatwierdzone taski.

2. **Wyzwalacz ekstrakcji został przekroczony.**
   Backlog wymagał ekstrakcji wspólnej warstwy sync-run **przed** sweepem zdjęć.
   Nie wykonano. Dziś są `3` kopie `finalize_sync_run` (products, stocks, images)
   oraz `3` kopie reconcilera realizujące te same decyzje `D1`–`D7`.
   Zmierzone wymiary rozjazdu: strzeżony `rollBack`, hardening `CronLock`,
   `mkdir(logs)`, nazwa bazy na stdout, ucinanie długich list w raporcie,
   sprawdzanie wyniku zapisu w `finalize_sync_run`.
   Od `2026-08-19` dwa pierwsze wymiary zgadzają się między stockami a zdjęciami,
   ale nadal nie z `cron/shoper_reconcile_products.php`.
   Argument, który się zmienił: wybór wersji docelowej jest teraz **łatwiejszy**,
   bo trzy z pięciu spornych delt mają większość 2:1 na rzecz wariantu utwardzonego,
   a jedynym plikiem wdrożonym na hosting jest `cron/shoper_fetch_products.php`.

3. **`SAFETY_LIMIT = 20` przeniesiony do zdjęć bez ponownego wyprowadzenia.**
   Podmiana zdjęć to rutynowa operacja handlowa, nie anomalia. Podmiana w ≥21
   produktach między dwoma reconciliation da STOP kodem `5`, a plik jednocześnie
   zakazuje podnoszenia limitu i nie definiuje innej ścieżki wyjścia.

4. **Produkt `6544` jest zamrożony bezterminowo.** Żyje w `src_shoper_products`
   (`source_state = 'present'`), ale jego jedyny stock `6973` jest `missing`,
   więc builder pomija go w każdym przebiegu. Allowlista pochodzi z
   `src_shoper_products.data_json`, więc dla wycofanego **wariantu** zamrożenie
   rozwiąże się po następnym sweepie produktów — dla wycofanego **stocku głównego**
   takiej ścieżki nie ma. Jedynym sygnałem jest jeden `warn` na przebieg;
   nic nie liczy, ile przebiegów produkt jest zamrożony.
   Dziś promień rażenia zerowy: `products.stock = 0`, brak wpisu w `alg_offers`.

5. **Pułapka kolejności deployu — TRZY tabele, nie dwie.**
   `cron/shoper_build_products.php` czyta `source_state` z **trzech** tabel RAW
   (`zweryfikowano: 2026-08-20`):

   ```
   src_shoper_products          <- dodane przez PATCH 3
   src_shoper_product_images    <- dodane przez D (0517078)
   src_shoper_product_stocks    <- istniejące (fab89db)
   ```

   Wszystkie trzy kolumny **istnieją już w bazie**, więc PATCH 3 nie wymagał migracji.
   Warunek deployu rośnie natomiast z dwóch kolumn do trzech: przed wgraniem tego
   pliku trzeba potwierdzić read-only obecność `source_state` we wszystkich trzech
   tabelach. Odhaczenie samych stocków i zdjęć **nie** jest spełnieniem warunku.
   Kotwice liniowe świadomie usunięte — gniją przy każdej edycji pliku.

   Wdrożenie tego pliku na hosting **przed** migracją DDL **którejkolwiek**
   z nich wywróci **cały** build (`Unknown column`), a nie pojedynczy produkt.
   `lib/Db.php:24` ustawia `PDO::ATTR_EMULATE_PREPARES => false`, więc każde
   `prepare()` idzie na serwer od razu, a w pliku jest jeden `try` (`:21`)
   i jeden `catch` (`:685`) na cały przebieg — zero obsługi per produkt.

   Moment awarii różni się między tabelami i tylko tym:

   ```
   images   prepare przed petla (:157)  -> pada przed pierwszym produktem
   stocks   prepare leniwy w petli, cache po liczbie placeholderow (:277-285)
                                        -> pada na pierwszym produkcie z allowlista
   ```

   Skutek jest w obu przypadkach ten sam: wyjątek leci do głównego `catch`
   i przerywa przebieg. Repo nie ma wersjonowania schematu, a deploy jest
   ręcznym uploadem.

   Wymagana kolejność: **DDL obu tabel -> weryfikacja obu kolumn `source_state`
   read-only -> dopiero `cron/shoper_build_products.php`.**

   Wcześniejszy zapis tej pozycji wymieniał wyłącznie `:280` i tabelę stocków.
   Był prawdziwy do `f042eaa`; `D` dodało drugą zależność, a checklista nie
   została wtedy poszerzona. Odhaczenie samego DDL stocków **nie** jest
   spełnieniem warunku.

6. **Zero testów wersjonowanych w gałęzi.** Doszły trzy funkcje czyste
   (`shoper_images_validate_page`, `shoper_images_redact_preview`,
   `shoper_images_redact_url`), dwie z nich bezpieczeństwa, plus nowa gałąź
   decyzyjna w builderze. W `tests/` nie ma ani jednego pliku ich dotyczącego.

7. **Ścieżki nigdy niewykonane na żywych danych.** `suspect` ma populację `0`
   w obu encjach, więc branch `suspect`, `undefined`, przekroczenie `D5`,
   `COVERAGE_DROP`, `HARD_CAP`, `WATCHDOG`, `DUPLICATE_IDS`, `SKIPPED_ITEMS`
   i `BLOCKED_HTML` są dziś zweryfikowane wyłącznie przez review i lint.

Ostrzeżenie nadal obowiązujące:

NIE WOLNO usunąć allowlisty `$.stock.stock_id` + `$.options[]`
w `cron/shoper_build_products.php`, uznając, że sweep ją zastępuje.
Inaczej błąd ceny wróci. Test regresji: `5116`.

Dalsza kolejność:

- ~~filtr martwych zdjęć w builderze~~ — **wykonane `2026-08-19`**, SCALONE, NOT DEPLOYED
- ~~hardening `shoper_reconcile_product_images.php`~~ — **wykonane `2026-08-19`**,
  SCALONE, NOT DEPLOYED
- ~~rebuild `products` do runtime-verification filtra~~ — **wykonane `2026-08-20`**
  jako krok `7` PATCH 3
- ~~PATCH 3 (`products.availability_status`, `6672` / `6675`, sierota `6321`,
  zerowanie stocku jako reguła buildera)~~ — **wykonane `2026-08-20`**,
  `T0`–`T12` FINAL PASS, NIESCALONE, NOT DEPLOYED
- ~~pełny fetch produktów (domknie sieroty `6949` / `6950`)~~ — **wykonane `2026-08-19`**,
  runy `11` i `12`; oba produkty mają dziś wiersz w `products`
- scalenie `feat/patch3-availability` do `feat/shoper-foundation` — wymaga commita
- ekstrakcja wspólnej warstwy sync-run do `lib/` — pozycja 2 wyżej, **nadal otwarta**;
  punktowe wyrównanie dwóch kopii jej nie zastępuje
- hardening `cron/shoper_reconcile_products.php` — **trzecia kopia nadal bez obu
  osłon**, pozycja 1 wyżej; osobna decyzja, plik stoi w kolejce deployu
- cleanup sygnału `FORCE_REBUILD_STOCK_MISMATCH` — nieblokujący, patrz
  `docs/06_BACKLOG_NOW.md`
- wznowienie manualnego smoke testu — warunki wejścia spełnione od `2026-08-20`
- wdrożenie na hosting — osobna decyzja, obowiązuje `Zasada przy przyszłym deployu`
  oraz pozycja 5 wyżej (od PATCH 3 dotyczy **trzech** tabel RAW, nie dwóch)

Poza tą ścieżką, jako osobna warstwa:

- lifecycle ofert — blokada publikacji, pause / end; wymaga `alg_offers` i modelu kanału
