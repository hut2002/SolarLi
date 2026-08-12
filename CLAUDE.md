# CLAUDE.md — Solarli

## Projekt

Solarli to system sprzedażowo-integracyjny dla biznesu dropshippingowego
w branży fotowoltaiki i osprzętu fotowoltaicznego.

Główny przepływ:

Shoper
-> Shoper RAW
-> `products`
-> `product_attributes`
-> dane Allegro
-> lokalny model oferty
-> `alg_offers`

---

## Najpierw przeczytaj

Przed rozpoczęciem większego taska przeczytaj:

@docs/00_CURRENT_STATE.md
@docs/02_PROJECT_RULES.md
@docs/05_AI_EXECUTION_RULES.md
@docs/06_BACKLOG_NOW.md
@docs/07_OPERATOR_MANUAL.md

Jeżeli task dotyczy architektury:

@docs/01_ARCHITECTURE.md
@docs/09_V3_DATA_ARCHITECTURE.md

Jeżeli task dotyczy kategorii Allegro:

@docs/04_CATEGORY_STATUS.md

Jeżeli task dotyczy decyzji biznesowych lub docelowego zachowania systemu:

@docs/08_PRODUCT_REQUIREMENTS.md

---

## Źródła prawdy

Źródłem prawdy są:

1. aktualny kod w repo
2. aktualny schema bazy
3. aktywne dane w testowej bazie
4. aktualne docs projektu

Nie traktuj jako źródła prawdy:

- pamięci z poprzednich rozmów
- starych payloadów testowych
- starych backupów
- starych wyników testów
- luźnych ustaleń
- własnych przypuszczeń

Jeżeli docs nie zgadzają się z aktualnym kodem lub bazą:

**zatrzymaj się i pokaż różnicę.**

Nie poprawiaj jej po cichu.

---

## Główna zasada pracy

Pracuj małymi krokami.

Dla większego taska kolejność jest zawsze:

1. sprawdź stan
2. znajdź problem
3. przygotuj plan
4. opisz ryzyko
5. przygotuj sposób testu
6. dopiero po akceptacji planu implementuj
7. uruchom test
8. pokaż wynik i diff

Nie zaczynaj większej implementacji od razu.

---

## Format odpowiedzi

Pisz prosto i konkretnie.

Dla większych tasków używaj:

### Stan

Co faktycznie mamy.

### Problem

Co dokładnie jest nie tak.

### Plan

Co proponujesz zrobić.

### Test

Jak sprawdzimy wynik.

Nie dodawaj długiej teorii, jeżeli nie jest potrzebna.

---

## Brak zgadywania

Nigdy nie zgaduj:

- `product_id`
- `stock_id`
- `gfx_id`
- `parameter_id`
- `value_id`
- category ID
- mapowań
- cen
- danych z bazy
- odpowiedzi API
- wymaganych parametrów Allegro

Jeżeli brakuje danych:

1. napisz dokładnie czego brakuje
2. napisz skąd to pobrać
3. podaj konkretny SELECT, log, plik lub endpoint do sprawdzenia
4. poczekaj na prawdziwe dane
5. dopiero potem proponuj finalny patch

---

## Zakres taska

Nie rozszerzaj taska bez wyraźnej zgody.

Jeżeli task dotyczy:

- jednego błędu — nie refaktoruj całego modułu
- jednej funkcji — nie przebudowuj całego flow
- Shoper sync — nie zmieniaj Allegro
- danych — nie zmieniaj przy okazji generatora
- dokumentacji — nie zmieniaj przy okazji kodu

Jeżeli podczas pracy znajdziesz drugi problem:

- opisz go
- pokaż jego wagę
- nie naprawiaj go automatycznie

---

## Generator Allegro v2

`cron/allegro_generate_offer_v2.php` jest kodem referencyjnym.

Może służyć do:

- sprawdzania starego flow
- porównania zachowania
- analizy wcześniejszych rozwiązań

Nie jest docelową architekturą.

Nie rozwijaj v2 przez dokładanie kolejnych dużych hardcodów.

Nie rób dużego refactoru v2.

Nie zmieniaj v2, jeżeli task tego bezpośrednio nie wymaga.

---

## Generator v3

Nie zaczynaj samodzielnie budowy pełnego generatora v3.

Najpierw muszą być stabilne:

- Shoper RAW
- reconciliation
- `products`
- `product_attributes`
- pricing
- wymagania Allegro
- compliance / GPSR
- shipping

V3 ma być końcowym spięciem tych fundamentów.

---

## Shoper RAW

Traktuj warstwę `src_shoper_*` jako dane źródłowe.

Szczególną uwagę zwracaj na:

- `src_shoper_products`
- `src_shoper_product_stocks`
- `src_shoper_product_images`
- `src_shoper_option_values`

Nie zakładaj, że stary `fetched_at` automatycznie oznacza rekord usunięty ze Shopera.

Fetchery mogą działać częściami.

Reconciliation wolno wykonywać dopiero,
gdy można potwierdzić pełny i poprawny cykl synchronizacji.

---

## HARD RULE — dostęp Claude do bazy Solarli

Każdy dostęp Claude, subagenta lub reviewera do bazy Solarli musi używać wyłącznie:

- host: `solarlishop.mysql.dhosting.pl`
- port: `3306`
- database: `yu7ru4_integrator`
- user: `xeto7t_cloude`

Użytkownik `xeto7t_cloude` jest użytkownikiem read-only.

Hasło jest zapisane w MySQL Shell credential store.

Nie pobieraj hasła z:

- `config.php`
- `config.env`
- `.env`
- kodu aplikacji
- innych plików projektu

Nigdy nie używaj jako fallbacku:

- użytkownika aplikacyjnego
- innego użytkownika MySQL
- credentials znalezionych w repo lub konfiguracji aplikacji

Jeżeli połączenie jako `xeto7t_cloude` nie działa:

**STOP i zwróć BLOCKED.**

Nie próbuj innego sposobu logowania.

Przed pierwszym użyciem bazy w każdej nowej sesji potwierdź:

`SELECT CURRENT_USER();`

oraz:

`SHOW GRANTS FOR CURRENT_USER();`

Jeżeli `CURRENT_USER()` nie wskazuje `xeto7t_cloude` albo użytkownik ma uprawnienia zapisu / DDL:

**STOP i zwróć BLOCKED.**

Dozwolone są wyłącznie operacje read-only, między innymi:

- `SELECT`
- `SHOW`
- `SHOW VIEW`
- `SHOW GRANTS`

Zabronione są między innymi:

- `INSERT`
- `UPDATE`
- `DELETE`
- `ALTER`
- `CREATE`
- `DROP`
- `TRUNCATE`

---
## Baza danych

Domyślnie traktuj dostęp do bazy jako:

**READ ONLY**

Do analizy używaj:

- `SELECT`
- `SHOW`
- bezpiecznych zapytań diagnostycznych

Bez wyraźnej zgody nie wykonuj:

- `INSERT`
- `UPDATE`
- `DELETE`
- `ALTER`
- `DROP`
- `TRUNCATE`
- migracji
- zmian schematu

Zmiana schematu wymaga osobnego planu.

Nie pracuj na produkcyjnej bazie bez wyraźnej zgody.

---

## Bezpieczeństwo i sekrety

Nie pokazuj ani nie kopiuj wartości sekretów.

Szczególnie:

- `config.php`
- `config.env`
- tokeny
- hasła
- klucze API
- client secrets
- dane dostępowe do bazy

Nie dodawaj sekretów do:

- odpowiedzi
- logów
- testów
- commitów
- dokumentacji

Nie zmieniaj plików z sekretami bez wyraźnej zgody.

Jeżeli do wykonania taska nie potrzebujesz sekretu,
nie czytaj jego wartości.

---

## Git

Możesz bez pytania używać bezpiecznych poleceń diagnostycznych:

- `git status`
- `git diff`
- `git log`
- `git branch --show-current`

Pracuj na aktualnym branchu,
jeżeli task nie mówi inaczej.

Bez wyraźnej zgody nie wykonuj:

- `git push`
- force push
- `git reset --hard`
- destrukcyjnego `git clean`
- kasowania branchy
- przepisywania historii
- merge do `main`

Nie twórz commita, jeżeli użytkownik nie poprosił o commit.

---

## Deploy

Nie wykonuj samodzielnie deployu produkcyjnego.

Nie wysyłaj plików na hosting bez wyraźnej zgody.

Normalny flow:

zmiana lokalna
-> test
-> diff
-> review
-> decyzja człowieka
-> deploy

---

## Zmiany kodu

Przed edycją większego fragmentu:

1. przeczytaj aktualną implementację
2. sprawdź wywołania i zależności
3. ustal wpływ zmiany
4. wybierz najmniejszy możliwy patch

Preferuj:

- mały patch
- mało plików
- prostą logikę
- łatwy rollback
- łatwy test

Unikaj:

- dużego przepisywania
- nowych abstrakcji bez potrzeby
- nowych zależności bez potrzeby
- ukrytych zmian zachowania

---

## Testowanie

Każda zmiana kodu musi mieć sposób sprawdzenia.

Minimum:

1. sprawdzenie składni odpowiednich plików
2. test dotyczący zmienionego problemu
3. sprawdzenie regresji w najbliższych zależnych elementach
4. `git diff`

Jeżeli nie możesz wykonać testu:

- powiedz dlaczego
- nie twierdź, że zmiana działa
- podaj dokładny test do wykonania

---

## Pricing

Zmiany mogące wpływać na pricing są wysokiego ryzyka.

Przed zmianą:

- pokaż aktualne dane wejściowe
- pokaż aktualny wynik
- pokaż oczekiwany wynik

Po zmianie:

- porównaj wynik przed i po
- sprawdź przypadek testowy
- sprawdź, czy zmiana nie wpływa na inne produkty bez potrzeby

Nie zmieniaj globalnej logiki cen przy okazji innego taska.

---

## Reviewer

Nie traktuj własnej implementacji jako automatycznie poprawnej.

Przy większej zmianie potrzebny jest osobny etap review.

Reviewer ma szukać:

- błędów
- regresji
- błędnych założeń
- niepotrzebnej złożoności
- problemów z danymi
- problemów z pricingiem
- problemów bezpieczeństwa

Review nie może ograniczać się do:

`looks good`

---

## Dokumentacja

Po większej zmianie sprawdź,
czy trzeba zaktualizować docs.

Najczęściej:

- `docs/00_CURRENT_STATE.md`
- `docs/06_BACKLOG_NOW.md`

Architektura:

- `docs/01_ARCHITECTURE.md`
- `docs/09_V3_DATA_ARCHITECTURE.md`

Kategorie Allegro:

- `docs/04_CATEGORY_STATUS.md`

Zasady pracy:

- `docs/02_PROJECT_RULES.md`
- `docs/05_AI_EXECUTION_RULES.md`
- `docs/07_OPERATOR_MANUAL.md`

Nie aktualizuj docs danymi,
których nie potwierdzono.

---

## Definition of Done

Task jest skończony dopiero gdy:

- wykonano uzgodniony zakres
- nie rozszerzono zakresu bez zgody
- kod przechodzi dostępne testy
- nie ma błędów składni
- sprawdzono wynik
- sprawdzono `git diff`
- opisano ryzyko
- wiadomo jak zweryfikować zmianę po wdrożeniu
- większa zmiana przeszła review

---

## Najważniejsza zasada końcowa

Jeżeli nie jesteś pewien faktu:

**sprawdź go.**

Jeżeli nie możesz go sprawdzić:

**powiedz, czego brakuje.**

Nie wypełniaj braków zgadywaniem.