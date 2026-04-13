\# 06\_BACKLOG\_NOW



\## TERAZ



\### 1. Repo i standard projektu

\- czyste repo

\- docs

\- README

\- operator manual

\- config.example.php

\- bezpieczny workflow pod Git + Codex



### 2. Stabilizacja generatora v2

- checkpoint `121600` utrzymany
- checkpoint `46107` utrzymany
- `322024` naprawiona
- parametry krytyczne `322024` odblokowane:
  - `Stan`
  - `Rodzaj`
  - `Marka`
  - `Kod producenta`
- dodane zabezpieczenie na martwe URL-e obrazków przed send stage
- nie rozszerzać zakresu


### Foundation v3 — product_attributes

- [x] `1A` zamknięte:
  - `brand`
  - `ean`
  - `producer_code`
  - `condition`
- [x] poprawiono logikę `brand` do bezpiecznego fallbacku tylko z nazwy produktu
- [x] naprawiono batch runtime w `products_enrich_attributes.php`
- [x] `1B` zamknięte:
  - `ip_rating`
  - `working_voltage`
  - `rated_current`
- [x] potwierdzono, że `working_voltage` ma niskie pokrycie przy obecnej bezpiecznej semantyce
- [ ] osobno ocenić, czy później analizować dodatkowe lokalne pola dla napięć typu:
  - `Voc`
  - `Vmp`
  - `napięcie systemowe`
- [ ] wejść w plan pierwszej fali `alg_attribute_value_map`

\---



\## NASTĘPNE



\### 4. V3 foundation

\- PricingResolver

\- CategoryRuleResolver

\- PayloadBuilder

\- OfferValidator

\- OfferSyncService



\### 5. Przepięcie pierwszej kategorii do v3

\- najpierw stabilna kategoria

\- nie zaczynać od szerokiej migracji wszystkiego



\---



\## PÓŹNIEJ



\### 6. Compliance / producenci / GSPR

\- model danych

\- minimalny model wdrożeniowy

\- dopięcie do oferty



\### 7. Shipping / cenniki

\- model profili wysyłki

\- mapowanie produktów do profili

\- spięcie z ofertą Allegro



\### 8. Orders / Woo

\- pobieranie zamówień

\- zapis lokalny

\- przekazanie do Shopera

\- przekazanie do Woo

\- statusy i tracking



\---



\## NIE RUSZAĆ TERAZ



\- pełnej przebudowy bazy

\- pełnego update flow ofert

\- nowych marketplace'ów

\- dużych eksperymentów w generatorze v2

\- szerokiego przepisywania projektu bez checkpointu

