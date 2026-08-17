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

Następny krok to **PATCH 2 — reconciliation `src_shoper_products`**.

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

`5f73468` — `fix: harden Shoper products full sweep`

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
- rotacja hasła aplikacyjnego użytkownika bazy, nie tylko blokada
- skan historii Git pod kątem sekretów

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

**ZAPLANOWANY, NIEZAIMPLEMENTOWANY**

Potwierdzone (`zweryfikowano: 2026-08-16`):

- brak pliku `cron/shoper_reconcile_products.php`
- `source_state = 'present'` dla wszystkich `852` rekordów, czyli reconciliation nie została jeszcze wykonana

Status PATCH 1 nie przenosi się na PATCH 2.

PATCH 1 zapewnia tylko wiarygodne rozpoznanie pełnego cyklu i stempel runu.

Sama klasyfikacja rekordów zniknięcia ze źródła jest dopiero przed nami.

---

### Decyzje PATCH 2

**D1**

Klasyfikacja w wariancie A — na podstawie dwóch ostatnich kompletnych runów (`R1` / `R0`).

„Dwa ostatnie kompletne runy" wymagają predykatu, bo `sys_sync_runs` obsługuje wiele encji, a docelowo także wielu dostawców.

Predykat dosłownie:

```
status = 'complete' AND source = 'shoper' AND entity = 'products'
```

sortowane po `id` malejąco.

Predykat po stronie rekordu: `last_seen_run_id < R0`, NIE `NOT IN (R0, R1)`.

Powód: runy zakończone `failed` również stemplują wiersze
(`cron/shoper_fetch_products.php:479-485`, komentarz w linii `319`).
Predykat `NOT IN` dałby false positive na rekordach dotkniętych nieudanym runem.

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

Bezwzględny safety limit:

`20`

---

### Kryterium akceptacji dry-run PATCH 2

Kryterium akceptacji dry-run: lista zakwalifikowanych rekordów musi zawierać
dokładnie `6672` i `6675` i nic poza nimi. Każdy dodatkowy rekord = STOP i analiza,
zanim cokolwiek zostanie zapisane.

---

### Warunek do ustalenia przed implementacją i testem PATCH 2

To nie jest blokada, tylko warunek do ustalenia:

- diagnoza i dry-run read-only mogą potencjalnie korzystać z konta read-only Claude Code, o ile projekt testu zostanie tak bezpiecznie przygotowany
- test rzeczywistego zapisu będzie wymagał osobnego HUMAN_GATE i kontrolowanego dostępu do zapisu
- sposób realizacji obu ścieżek trzeba ustalić przed rozpoczęciem implementacji PATCH 2

---

## Stocks i images — nieutwardzone

Sweep nie został jeszcze wdrożony dla stocków i zdjęć.

Potwierdzone (`zweryfikowano: 2026-08-16`):

- `sys_sync_runs` i `last_seen_run_id` występują w `0` miejscach w `cron/shoper_fetch_product_stocks.php`
- `sys_sync_runs` i `last_seen_run_id` występują w `0` miejscach w `cron/shoper_fetch_product_images.php`

Czyli utwardzona jest `1` z `3` tabel RAW objętych potwierdzonym problemem P1.

Stan danych (`zweryfikowano: 2026-08-16`):

```
src_shoper_product_stocks   1271 rekordow, ostatni fetch 2026-08-11 20:12:14
src_shoper_product_images   1436 rekordow, ostatni fetch 2026-08-11 21:43:47
```

Sweep stocków i zdjęć ma używać tego samego `sys_sync_runs` i tego samego kontraktu `(cycle_id, source, entity)` co produkty — bez nowego mechanizmu.

Odwrotny profil ryzyka dla stocków: false positive przy reconciliation stocków nie psuje ceny, tylko przez fail-closed `SKIP_INCOMPLETE_STOCKS` wyłącza CAŁY produkt z buildu. To inny profil ryzyka niż przy produktach.

---

## Najważniejszy potwierdzony błąd

### Shoper reconciliation

Fetchery potrafią:

- dodać nowy rekord
- zaktualizować istniejący rekord

Nadal nie obsługują bezpiecznie sytuacji, gdy rekord znika ze Shopera.

PATCH 1 dał wiarygodne rozpoznanie pełnego cyklu dla produktów.

Nie dał jeszcze samej reconciliation ani niczego dla stocków i zdjęć.

---

## Potwierdzone przypadki kontrolne

### Produkty bez stempla

`zweryfikowano: 2026-08-16`

```
6672  fetched_at 2026-04-13 18:26:20  bez stempla
6675  fetched_at 2026-06-03 22:05:35  bez stempla
```

Oba produkty nie zostały objęte stemplem runu `5`, czyli Shoper przestał je zwracać.

Nadal mają `source_state = 'present'`, bo reconciliation nie została wykonana.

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

warstwa RAW nie jest jeszcze spójna — reconciliation produktów nie została wykonana, a stocki i zdjęcia nie mają sweepu.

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

**PATCH 2 — reconciliation `src_shoper_products`**

Kolejność:

1. ustalić sposób realizacji dry-run read-only i testu WRITE za HUMAN_GATE
2. implementacja zgodna z decyzjami `D1`–`D5`
3. dry-run w trybie ZERO WRITE
4. review
5. HUMAN_GATE przed testem zapisu
6. test zapisu na kontrolowanym dostępie
7. sprawdzenie przypadków `6672` i `6675`

Po PATCH 2:

- sweep stocków (test regresji na `5116`, bez usuwania allowlisty)
- sweep zdjęć
- PATCH 3 (`products.availability_status`, `6672` / `6675`, sierota `6321`, zerowanie stocku jako reguła buildera)
- pełny fetch stocków i zdjęć przed rebuildem `products`
- wznowienie manualnego smoke testu (po PATCH 3)

Poza tą ścieżką, jako osobna warstwa:

- lifecycle ofert — blokada publikacji, pause / end; wymaga `alg_offers` i modelu kanału
