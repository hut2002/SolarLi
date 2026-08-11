# 06_BACKLOG_NOW

## TERAZ

### 1. Uporządkować dokumentację Solarli

- [x] ustalić aktualną kolejność pracy
- [x] zaktualizować `00_CURRENT_STATE.md`
- [x] zaktualizować `06_BACKLOG_NOW.md`
- [x] sprawdzić pozostałe docs
- [x] usunąć stare i sprzeczne informacje

Cel:

docs mają pokazywać prawdziwy stan projektu przed rozpoczęciem większej pracy z Claude Code.

---

### 2. Przygotować Claude Code

Po aktualizacji docs:

- [ ] przygotować `CLAUDE.md`
- [ ] ustawić bezpieczne uprawnienia
- [ ] przygotować dostęp read-only do testowej bazy
- [ ] przygotować agentów i reviewerów
- [ ] sprawdzić i ewentualnie zainstalować `claude-council`

Claude Code ma mieć dużą swobodę przy pracy lokalnej,
ale nie może sam wykonywać ryzykownych operacji.

---

### 3. P1 — Shoper reconciliation

Potwierdzony problem:

system pobiera i aktualizuje rekordy z Shopera,
ale nie usuwa ani nie dezaktywuje rekordów,
które przestały istnieć w źródle.

Problem dotyczy co najmniej:

- `src_shoper_products`
- `src_shoper_product_stocks`
- `src_shoper_product_images`

Nie potwierdzono obecnie problemu dla:

- `src_shoper_option_values`

#### Potwierdzone przypadki

Produkty:

- `6672`
- `6675`

nie istnieją już w Shoperze,
ale nadal są w lokalnym RAW.

Produkt:

- `5116`

ma stare warianty w RAW.

Stare warianty wpłynęły na cenę:

- aktualne `purchase_price_net`: `3.20`
- oczekiwane z aktualnych wariantów: około `4.05`

Potwierdzono również stare rekordy zdjęć.

#### Zasada

Nie wolno usuwać rekordów tylko dlatego,
że mają stare `fetched_at`.

Najpierw trzeba potwierdzić,
że cały cykl pobierania zakończył się poprawnie.

#### Kolejność

- [ ] Claude analizuje problem bez zmiany kodu
- [ ] review planu
- [ ] wybrać minimalne rozwiązanie
- [ ] wdrożyć mały patch
- [ ] przetestować
- [ ] dopiero potem rozszerzać rozwiązanie

#### Produkty testowe

- `5116`
- `6672`
- `6675`

---

### 4. Manualny smoke test Solarli

Status:

**WSTRZYMANY**

Powód:

podczas testu znaleziono P1 Shoper reconciliation.

Po naprawie:

- [ ] ponownie sprawdzić Shoper RAW
- [ ] uruchomić `shoper_build_products.php`
- [ ] sprawdzić `products`
- [ ] uruchomić enrich `product_attributes`
- [ ] sprawdzić dane Allegro
- [ ] sprawdzić lokalny model ofert
- [ ] zrobić końcowy sanity check bazy

---

## NASTĘPNE

### 5. Allegro foundation

Po zakończeniu problemu RAW i smoke testu:

- [ ] sprawdzić aktualny stan 5 kategorii
- [ ] sprawdzić wymagane parametry
- [ ] przygotować matrix parametrów
- [ ] wskazać źródło każdej wartości
- [ ] znaleźć braki blokujące publikację

Kategorie:

- `322024`
- `46107`
- `121600`
- `121619`
- `261258`

Nie rozwijamy generatora v2.

V2 zostaje jako referencja.

---

### 6. Compliance / GPSR

- [ ] model producentów
- [ ] fallback własnej marki
- [ ] dane bezpieczeństwa
- [ ] GPSR
- [ ] sprawdzenie blokad publikacji

---

### 7. Shipping

- [ ] sprawdzić dane wysyłkowe z Shopera
- [ ] przygotować mapowanie do Allegro
- [ ] przygotować profile dostawy
- [ ] przypisać produkty do odpowiednich dostaw

---

### 8. Generator v3

Dopiero po uporządkowaniu wcześniejszych fundamentów:

- [ ] `alg_attribute_value_map`
- [ ] `PricingResolver`
- [ ] `CategoryRuleResolver`
- [ ] `PayloadBuilder`
- [ ] `OfferValidator`
- [ ] lifecycle `alg_offers`

Nie robimy teraz dużego refactoru v3.

---

## BŁĘDY / DO SPRAWDZENIA

### Produkt `6917`

- [ ] sprawdzić, czy brak zdjęcia w Shoperze jest prawidłowy

### Schema bazy

`database/` istnieje,
ale pliki `*.sql` są ignorowane przez Git.

- [ ] później przygotować bezpieczny sposób wersjonowania schematu

Nie jest to obecny blocker.

---

## PÓŹNIEJ

### Orders / Woo

- pobieranie zamówień
- zapis lokalny
- przekazywanie zamówień
- statusy
- tracking

### Dalsze kanały sprzedaży

- kolejne konta Allegro
- własny sklep
- inne marketplace'y
- B2B

### Dalsza automatyzacja

- opcjonalny performance reviewer
- opcjonalne zewnętrzne modele dla `claude-council`
- większa automatyzacja testów
- większa automatyzacja deployu po ustaleniu bezpiecznych bramek

---

## NIE RUSZAĆ TERAZ

- dużego refactoru generatora v2
- pełnego generatora v3
- produkcyjnego deployu przez Claude
- produkcyjnego zapisu do bazy przez Claude
- dużych zmian schematu bez osobnego planu
- wielu modułów jednocześnie

---

## NAJBLIŻSZY KROK

**P1 — Shoper full-sync reconciliation**

Najpierw analiza aktualnego kodu, schematu i danych.

Bez pisania patcha na tym etapie.

Sprawdzić:

1. `shoper_fetch_products.php`
2. `shoper_fetch_product_stocks.php`
3. `shoper_fetch_product_images.php`
4. sposób oznaczania kompletnego cyklu importu
5. najmniejszy bezpieczny mechanizm reconciliation
6. wpływ na `products`, pricing, stock i zdjęcia

Znane przypadki kontrolne:

- produkt `5116` — stale stock wpływa na pricing
- produkt `6672` — usunięty w Shoper, nadal w RAW
- produkt `6675` — usunięty w Shoper, nadal w RAW

Manualny smoke test jest wstrzymany do czasu naprawy P1.

Po diagnozie:

plan
-> review
-> patch
-> testy
-> wznowienie smoke testu