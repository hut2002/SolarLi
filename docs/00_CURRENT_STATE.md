# 00_CURRENT_STATE

## Projekt

Solarli

## Ostatnia aktualizacja

2026-08-11

---

## Aktualny etap

Porządkujemy i stabilizujemy główny przepływ danych:

Shoper -> RAW -> products -> product_attributes -> Allegro

Przed dalszą pracą techniczną przygotowujemy też poprawne środowisko pracy dla Claude Code.

---

## Aktualny rdzeń systemu

Shoper RAW
-> `products`
-> `product_attributes`
-> dane i wymagania Allegro
-> lokalny model oferty
-> `alg_offers`

Generator Allegro v2 nadal istnieje i może służyć jako referencja.

Nie rozwijamy już v2 jako docelowego rozwiązania.

Generator v3 powstanie później, po uporządkowaniu fundamentów systemu.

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

Dane trafiają do tabel `src_shoper_*`.

### Lokalny katalog

Działa:

- budowanie tabeli `products`
- ceny
- stock
- zdjęcia
- podstawowe dane produktu

### Product attributes

Zrobione są podstawy dla:

- `brand`
- `ean`
- `producer_code`
- `condition`
- `ip_rating`
- `working_voltage`
- `rated_current`

`kind` jest częściowo wdrożone i będzie dalej rozwijane później.

### Allegro

Działa:

- pobieranie parametrów kategorii
- ręczne atrybuty produktów
- lokalny model oferty
- zapis do `alg_offers`
- testowe tworzenie draftów w Allegro sandbox

---

## Najważniejszy potwierdzony błąd

### Shoper reconciliation

Obecne fetchery potrafią:

- dodać nowy rekord
- zaktualizować istniejący rekord

Ale nie potrafią poprawnie obsłużyć sytuacji, gdy rekord znika ze Shopera.

Przez to stare dane mogą zostać w lokalnych tabelach RAW.

---

## Potwierdzone przypadki

### Produkty

Produkty:

- `6672`
- `6675`

nie istnieją już w Shoperze, ale nadal są w:

`src_shoper_products`

---

### Stocki / warianty

Produkt:

`5116`

ma aktualne stocki:

- `5204`
- `7423`
- `7424`
- `7425`

Ale w RAW nadal są stare:

- `5329`
- `5669`
- `5721`

Stare warianty wpływają na wyliczenie ceny.

Potwierdzony wynik:

`purchase_price_net = 3.20`

Na podstawie aktualnych wariantów oczekiwana cena to około:

`4.05`

Czyli ten błąd może realnie powodować błędne ceny.

---

### Zdjęcia

Potwierdzono stare zdjęcia pozostające w RAW po zmianie zdjęć w Shoperze.

Dotyczy to między innymi produktów:

- `5141`
- `5326`
- `6837`
- `6844`
- `6845`

Są też zdjęcia pozostałe po usuniętych produktach.

---

### Option values

Po wykonaniu pełnego cyklu synchronizacji:

`stale_option_values = 0`

Na ten moment nie potwierdzono problemu dla `src_shoper_option_values`.

---

## Wniosek

Potwierdzony problem dotyczy co najmniej:

- `src_shoper_products`
- `src_shoper_product_stocks`
- `src_shoper_product_images`

Potrzebny jest jeden bezpieczny mechanizm pełnej synchronizacji.

Nie robimy prostego:

`usuń wszystko ze starym fetched_at`

ponieważ fetchery działają stronami i pojedyncze uruchomienie nie zawsze oznacza pełną synchronizację.

Najpierw trzeba potwierdzić pełny cykl pobierania.

Dopiero potem można oznaczyć rekordy, których Shoper już nie zwraca.

---

## Oczekiwane zachowanie

Jeżeli produkt znika u dostawcy:

- produkt zostaje w naszej bazie
- produkt dostaje status nieaktywny
- stock powinien wynosić 0
- nie wolno publikować nowej aktywnej oferty
- docelowo aktywna oferta powinna zostać zatrzymana lub zakończona

Nie usuwamy automatycznie całej historii produktu.

---

## Manualny smoke test

Pełny smoke test Solarli został rozpoczęty.

Podczas sprawdzania warstwy Shoper RAW znaleziono błąd reconciliation.

Dlatego pełny smoke test jest obecnie wstrzymany.

Po naprawieniu błędu trzeba go dokończyć.

---

## Aktualna kolejność pracy

### Organizacja

1. uporządkować dokumentację
2. przygotować `CLAUDE.md`
3. ustawić bezpieczne uprawnienia Claude Code
4. przygotować read-only dostęp do testowej bazy
5. przygotować agentów i reviewerów
6. sprawdzić `claude-council`

### Następny duży task techniczny

Shoper full-sync reconciliation.

Najpierw analiza i plan.

Dopiero później implementacja.

---

## Testy dla reconciliation

Główne przypadki testowe:

- `5116` — stare warianty nie mogą wpływać na cenę
- `6672` — produkt usunięty ze Shopera
- `6675` — produkt usunięty ze Shopera

Po naprawie trzeba ponownie zbudować `products` i sprawdzić wynik.

---

## Źródła prawdy

Źródłem prawdy są:

- aktualny kod w repo
- schema aktualnej bazy
- aktywne tabele systemu
- aktualne docs

Najważniejsze tabele:

- `src_shoper_*`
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

### Checkpoint 2026-08-12

Środowisko pracy Claude Code zostało przygotowane i przetestowane.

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

Testowa baza została potwierdzona jako read-only.

Council działa i poprawnie uruchamia kilka niezależnych ról Claude oraz tworzy syntezę.

### Najbliższy cel

**P1 — Shoper full-sync reconciliation**

Najpierw diagnoza bez implementacji:

1. sprawdzić aktualne fetchery produktów, stocków i zdjęć
2. potwierdzić miejsca z UPSERT bez reconciliation
3. zaprojektować bezpieczne rozpoznanie pełnego cyklu importu
4. przygotować minimalny plan zmiany
5. określić ryzyko i testy regresji

Dopiero po zatwierdzeniu planu powstaje patch.

Manualny smoke test pozostaje wstrzymany do czasu naprawy reconciliation.