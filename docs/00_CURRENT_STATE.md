# 00_CURRENT_STATE

## Projekt

Solarli

## Ostatnia aktualizacja

2026-08-17

---

## Zasada dat weryfikacji

Każdy blok danych w tym dokumencie ma podaną datę weryfikacji.

Oznaczenia:

- `zweryfikowano: RRRR-MM-DD` — liczba sprawdzona zapytaniem lub odczytem kodu w tej dacie
- `przeniesione z wcześniejszego checkpointu, nie re-weryfikowane` — dana pochodzi ze starszego zapisu i nie została ponownie sprawdzona

Danych z drugiej grupy nie traktujemy jak faktu bieżącego.

---

## Aktualny etap

Fundament danych po PATCH 1.

Etap zabezpieczenia hostingu jest **częściowo wykonany** — pozycje otwarte niżej.

Główny przepływ danych pozostaje ten sam:

Shoper -> RAW -> `products` -> `product_attributes` -> Allegro

Pierwsza z trzech tabel RAW objętych potwierdzonym problemem P1 ma już utwardzony pełny sweep.

PATCH 2 — reconciliation `src_shoper_products` — jest zakończony w statusie
**LOCAL TESTED / PASS — NOT DEPLOYED**. Kod nie jest na hostingu, ale zmiany
w bazie są realne i trwałe. Szczegóły w sekcji PATCH 2 niżej.

Następny krok to **sweep stocków**.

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

Branch:

`feat/v3-product-attributes-1b2`

HEAD:

`7812d55` — `chore: streamline solarli-task workflow` (`zweryfikowano: 2026-08-17`)

Working tree poza jedną zmianą czysty. Niezacommitowana zmiana:

`cron/shoper_fetch_product_stocks.php` — Sweep STOCKS Etap A, patrz sekcja niżej.

Wcześniejszy zapis w tym dokumencie podawał HEAD `5f73468`. Był nieaktualny
o trzy commity: `f8d0e12`, `39d048e`, `be0ca26`, `7812d55`.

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

Stan bramki CLI (`zweryfikowano: 2026-08-17`): `2` pliki —
`cron/shoper_reconcile_products.php` i `cron/shoper_fetch_product_stocks.php`.
Zapis „0 wystąpień" w sekcji o incydencie pochodzi z `2026-08-16` i był wtedy
prawdziwy; sekcji incydentu celowo nie zmieniamy. Pozycja pozostaje otwarta.

Lista w obu dokumentach ma być identyczna.

#### Zasada przy przyszłym deployu

Nie jest to pozycja do odhaczenia, tylko zasada obowiązująca przy każdym wdrożeniu.

W repo **nie ma skryptu deployu** — wdrożenie jest ręcznym, rekurencyjnym uploadem
katalogu projektu. `.gitignore` kontroluje wyłącznie Git i nie ma wpływu na zakres
uploadu, więc ręczny upload obejmie także pliki niewersjonowane przez Git.

Przed każdym przyszłym deployem trzeba kontrolować zakres wysyłanych plików
i jawnie wykluczyć artefakty lokalne, logi, dumpy bazy, konfigurację z sekretami,
pliki narzędziowe środowiska pracy oraz **dokumentację projektu i instrukcje
narzędziowe** (`docs/`, `CLAUDE.md`) — te ostatnie zawierają opis otwartych
podatności, ścieżki artefaktów i nazwy hosta, bazy oraz użytkowników.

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

## Images — nieutwardzone

Potwierdzone (`zweryfikowano: 2026-08-16`):

- `sys_sync_runs` i `last_seen_run_id` występują w `0` miejscach w `cron/shoper_fetch_product_images.php`

Po Etapie A stocków utwardzone są `2` z `3` tabel RAW objętych problemem P1
— przy czym stocki mają kod, ale jeszcze nie mają wykonanego runu.

Stan danych (`zweryfikowano: 2026-08-16`):

```
src_shoper_product_stocks   1271 rekordow, ostatni fetch 2026-08-11 20:12:14
src_shoper_product_images   1436 rekordow, ostatni fetch 2026-08-11 21:43:47
```

Sweep zdjęć ma używać tego samego `sys_sync_runs` i tego samego kontraktu `(cycle_id, source, entity)` co produkty — bez nowego mechanizmu.

Ostrzeżenie przed sweepem IMAGES: bramka pokrycia przy pierwszym runie liczy
baseline z `COUNT(*)` tabeli RAW, w której siedzą także rekordy martwe. Przy stockach
zapas do progu wyniósł `123` rekordy. Przy zdjęciach liczba żywych **nie jest znana**,
a `1436` wierszy zawiera stare zdjęcia po zmianie zdjęć oraz zdjęcia po usuniętych
produktach. Zmierzyć PRZED pierwszym runem, nie po — nieudany run nie tworzy
punktu odniesienia, więc blokada byłaby trwała.

Odwrotny profil ryzyka dla stocków: false positive przy reconciliation stocków nie psuje ceny, tylko przez fail-closed `SKIP_INCOMPLETE_STOCKS` wyłącza CAŁY produkt z buildu. To inny profil ryzyka niż przy produktach.

---

## Najważniejszy potwierdzony błąd

### Shoper reconciliation

Fetchery potrafią:

- dodać nowy rekord
- zaktualizować istniejący rekord

Same fetchery nadal nie rozpoznają sytuacji, gdy rekord znika ze Shopera.

PATCH 1 dał wiarygodne rozpoznanie pełnego cyklu dla produktów.

PATCH 2 dał reconciliation produktów — osobnym skryptem, poza fetcherem.
Status: **LOCAL TESTED / PASS — NOT DEPLOYED**. Kod istnieje wyłącznie lokalnie,
ale klasyfikacja została wykonana na realnej bazie i jej wynik jest trwały.
Dopóki kod nie jest na hostingu, reconciliation nie wykonuje się cyklicznie sama.

Otwarte pozostają stocki i zdjęcia — nie mają ani sweepu, ani reconciliation.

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

Stare zdjęcia pozostające w RAW po zmianie zdjęć w Shoperze.

Dotyczy to między innymi produktów:

- `5141`
- `5326`
- `6837`
- `6844`
- `6845`

Są też zdjęcia pozostałe po usuniętych produktach.

`przeniesione z wcześniejszego checkpointu, nie re-weryfikowane`

Warstwa zdjęć nie jest objęta PATCH 1.

---

### Option values

Po wykonaniu pełnego cyklu synchronizacji:

`stale_option_values = 0`

Na ten moment nie potwierdzono problemu dla `src_shoper_option_values`.

`przeniesione z wcześniejszego checkpointu, nie re-weryfikowane`

---

## Stan danych

`zweryfikowano: 2026-08-16`

```
src_shoper_products    852
products               853   (availability_status: 853 x 'present')
                             ostatnia zmiana 2026-08-13 00:09:07
alg_offers              13
alg_orders               1
```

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

Reguła: `stock = 0`, gdy `source_state` jest różny od `'present'`.

Jeden pisarz do `products`.

Zmiana `products.availability_status` należy do PATCH 3, nie do PATCH 2.

`products.availability_status` nie ma dziś ani pisarza, ani czytelnika — `0` wystąpień w kodzie (`zweryfikowano: 2026-08-16`).

Po PATCH 3:

- pisarz: `cron/shoper_build_products.php`
- czytelnik: na razie nikt — świadomie; docelowo bramka publikacji w warstwie kanału

Pytanie otwarte do PATCH 3:

co dzieje się z `product_attributes` produktu, który zniknął ze źródła — czy rekordy zostają aktywne. Nie rozstrzygnięte.

#### Otwarta decyzja: czy `suspect` też zeruje stock

Reguła `stock = 0, gdy source_state <> 'present'` powstała, gdy stany były dwa.
Po PATCH 2 stany są trzy, a `suspect` jest realnie zapisywany do bazy.

`suspect` oznacza „produkt nie był widziany w OSTATNIM kompletnym runie,
ale był w poprzednim". Przy `products_min_coverage_ratio = 0.9` run może
dostać status `complete`, nie widząc części produktów — więc `suspect`
nie jest równoznaczny ze zniknięciem ze źródła.

Propozycja domyślna, do rozstrzygnięcia przed implementacją PATCH 3:
zerować stock wyłącznie dla `missing`, NIE dla `suspect`.

Bez tej decyzji implementer PATCH 3 zaimplementuje regułę dosłownie
i wygasi produkty po jednym pominięciu w runie.

`zweryfikowano: 2026-08-17`

### Warstwa kanału

Decyzja o publikacji oraz lifecycle oferty (pause / end / resume) **nie należą** do warstwy `products`.

Należą do warstwy kanału i `alg_offers`, i będą realizowane osobno.

Podstawa: `docs/08_PRODUCT_REQUIREMENTS.md` §7 i §11 — status produktu bazowego to co innego niż status oferty kanałowej.

Wrzucenie blokady publikacji do `products` uniemożliwiłoby drugiemu kontu Allegro własną politykę.

Dlatego blokada publikacji i pause / end są poza PATCH 3 — patrz pozycja „Lifecycle ofert" w `docs/06_BACKLOG_NOW.md`.

---

## Manualny smoke test

Status:

**WSTRZYMANY**

Powód:

warstwa RAW nie jest jeszcze spójna — reconciliation produktów jest wykonana w bazie, ale kod nie jest wdrożony, a stocki i zdjęcia nie mają sweepu.

Smoke test wznawiamy **po PATCH 3**, gdy RAW i `products` są spójne.

PATCH 2 usuwa jedną z trzech przyczyn i tylko na poziomie RAW, nie na poziomie `products`.
Pozostałe dwie zostają, dlatego smoke test wznawiamy po PATCH 3.

### Warunek wejścia do smoke testu

Pełny fetch stocków i zdjęć **przed** rebuildem `products`.

Powód:

RAW produktów pochodzi z `2026-08-14 01:31`, a stocki i zdjęcia z `2026-08-11` (`zweryfikowano: 2026-08-16`).

Builder jest fail-closed, więc rebuild na rozjechanym RAW może dać masowe `SKIP_INCOMPLETE_STOCKS`, co zostanie błędnie odczytane jako nowa regresja.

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

Sweep STOCKS Etap A jest zakończony w statusie **RUNTIME TESTED / PASS — NOT DEPLOYED**.
Migracja DDL wykonana, runy `6` i `7` zaliczone, kod nie jest na hostingu.

Warunek wejścia do Etapu B jest spełniony: `R0 = 7`, `R1 = 6`, oba `complete`.

Następny krok:

**plan Etapu B — reconciliation stocków**

Nie implementacja. Najpierw plan, bo przed napisaniem kodu trzeba rozstrzygnąć
blocker architektoniczny opisany wyżej: samo oznaczenie `source_state` nie
wystarczy, dopóki builder czyta obecność wiersza, a nie jego stan.

Przewidywany kształt Etapu B: odpowiednik `cron/shoper_reconcile_products.php`
dla encji `product_stocks`, z klasyfikacją D7 i limitem D5. Symulacja read-only
przy obecnym stanie daje `present 1267 / suspect 0 / missing 6 / undefined 0`,
czyli 6 przejść stanu przy limicie 20.

Otwarte przed implementacją:

- blocker `6544` / `6973` — patrz sekcja wyżej
- bezpieczny mechanizm dry-runu na koncie read-only — nadal nie istnieje
- próg `min_coverage_ratio` dla stocków

Ostrzeżenie obowiązujące przy sweepie stocków:

NIE WOLNO usunąć allowlisty `$.stock.stock_id` + `$.options[]`
w `cron/shoper_build_products.php`, uznając, że sweep ją zastępuje.
Inaczej błąd ceny wróci. Test regresji: `5116`.

Pozycja otwarta, przeniesiona do Etapu B:

- bezpieczny mechanizm dry-runu na koncie read-only — dziś nie istnieje

Wdrożenie `cron/shoper_reconcile_products.php` na hosting jest osobną pozycją
kolejki (`4b` w `docs/06_BACKLOG_NOW.md`), a nie częścią zakresu sweepu stocków.

Dalsza kolejność:

- Etap B stocków — reconciliation; dopiero po DWÓCH kompletnych runach
- ekstrakcja wspólnej warstwy sync-run do `lib/` — PRZED sweepem zdjęć
- sweep zdjęć
- PATCH 3 (`products.availability_status`, `6672` / `6675`, sierota `6321`, zerowanie stocku jako reguła buildera)
- pełny fetch stocków i zdjęć przed rebuildem `products`
- wznowienie manualnego smoke testu (po PATCH 3)

Poza tą ścieżką, jako osobna warstwa:

- lifecycle ofert — blokada publikacji, pause / end; wymaga `alg_offers` i modelu kanału
