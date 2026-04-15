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

### 3. Audit 5 kategorii Allegro + pełne wymagania

- [x] potwierdzono 5 aktywnych kategorii Allegro w katalogu:
  - `322024`
  - `46107`
  - `121600`
  - `121619`
  - `261258`
- [x] potwierdzono pełne snapshoty `alg_category_parameters` tylko dla:
  - `322024`
  - `46107`
- [ ] pobrać brakujące `alg_category_parameters` dla:
  - `121600`
  - `121619`
  - `261258`
- [ ] rozpisać matrix wymagań dla 5 kategorii:
  - `required`
  - `required_for_product`
  - źródło danych dla każdego parametru
  - braki blokujące MVP publikacyjne
- [ ] dopiero po matrixie ocenić, co jeszcze ma sens dopisać do enrich `product_attributes`
- [ ] nie zakładać, że każdy produkt ma producenta zewnętrznego:
  - uwzględnić markę własną / produkt własny / fallback / wyjątki ręczne

---

## NASTĘPNE

### 4. MVP publikacyjne przed generatorem v3

- minimalny model producentów
- fallback własnej marki / produktów własnych
- minimalny model bezpieczeństwa / GSPR
- minimalny model safety information do oferty
- profile dostawy i mapowanie produktów do dostaw
- spięcie tego z wymaganiami 5 kategorii Allegro

### 5. V3 foundation / końcowe spięcie generatora

- `alg_attribute_value_map`
- `CategoryRuleResolver`
- `PayloadBuilder`
- `OfferValidator`
- generator v3 jako punkt końcowy, nie następny bezpośredni task

---

## PÓŹNIEJ

### 6. Rozszerzenia danych produktu

- osobno ocenić, czy później analizować dodatkowe lokalne pola dla napięć typu:
  - `Voc`
  - `Vmp`
  - `napięcie systemowe`

### 7. Orders / Woo

- pobieranie zamówień
- zapis lokalny
- przekazanie do Shopera
- przekazanie do Woo
- statusy i tracking

---

## NIE RUSZAĆ TERAZ


\- pełnej przebudowy bazy

\- pełnego update flow ofert

\- nowych marketplace'ów

\- dużych eksperymentów w generatorze v2

\- szerokiego przepisywania projektu bez checkpointu

