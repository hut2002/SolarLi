# 09_V3_DATA_ARCHITECTURE

## Cel

Ten dokument opisuje architekturę danych dla generatora Allegro v3 w projekcie Solarli.

Celem v3 jest odejście od dużej, monolitycznej logiki v2
i przejście do modelu z jasno rozdzielonymi warstwami danych.

---

## Status

Podstawowa architektura danych v3 jest ustalona.

Na tym etapie:

- nie budujemy jeszcze pełnego generatora v3
- nie robimy dużego refactoru
- nie dokładamy nowych dużych mechanizmów do generatora v2

Najpierw stabilizujemy dane wejściowe i pozostałe fundamenty systemu.

---

## Główne warstwy v3

### 1. `products`

Bazowy lokalny katalog produktów.

To jest główna warstwa katalogowa.

Przechowuje podstawowe dane produktu zbudowane na podstawie danych źródłowych.

---

### 2. `product_attributes`

Kanałowo-neutralna warstwa faktów o produkcie.

Ta tabela odpowiada na pytanie:

**co produkt ma / czym jest**

Przykłady:

- `brand = HELUKABEL`
- `kind = profil montażowy`
- `condition = nowy`
- `ean = ...`
- `ip_rating = IP20`

To nie jest warstwa Allegro.

Nie przechowujemy tutaj logiki konkretnego marketplace.

---

### 3. `alg_attribute_value_map`

Warstwa tłumaczenia lokalnych wartości na wartości Allegro.

Ta tabela odpowiada na pytanie:

**jak zakodować lokalny fakt produktu do Allegro**

Przykład:

lokalnie:

`brand = HELUKABEL`

Allegro:

- parametr `Marka`
- odpowiedni `value_id`

---

### 4. `alg_category_parameters`

Warstwa wymagań kategorii Allegro.

Ta tabela odpowiada na pytanie:

**czego Allegro wymaga dla danej kategorii**

Zawiera między innymi:

- typ parametru
- `required`
- `required_for_product`
- `describes_product`
- `custom_values_enabled`
- `dictionary_json`
- `restrictions_json`

---

### 5. `alg_offers`

Warstwa lokalnego stanu ofert.

Ta tabela odpowiada na pytanie:

**jaki jest stan oferty i co dalej trzeba z nią zrobić**

Docelowo powinna obsługiwać:

- create
- update
- pause
- end
- resume
- skip

---

### 6. `alg_product_manual_attributes`

Warstwa ręcznych wyjątków.

Zostaje jako rozwiązanie pomocnicze i most ze starszym flow.

Nie jest docelowym rdzeniem v3.

---

## Twardy podział odpowiedzialności

### `products`

Przechowuje:

- bazowy lokalny produkt
- cenę
- stock
- dane źródłowe
- podstawowe informacje katalogowe

Nie powinno przechowywać całej logiki Allegro.

---

### `product_attributes`

Przechowuje:

- lokalne fakty produktu
- wartości niezależne od kanału sprzedaży
- biznesowe znaczenie cechy produktu

Nie przechowuje jako głównego sensu:

- Allegro `value_id`
- `parameter_id`
- reguł kategorii Allegro
- stanu oferty

---

### `alg_attribute_value_map`

Przechowuje:

- mapowanie lokalnej wartości na Allegro `value_id`

Nie jest:

- źródłem prawdy o produkcie
- kopią całych słowników Allegro
- miejscem stanu oferty

---

### `alg_category_parameters`

Przechowuje:

- wymagania kategorii Allegro
- parametry
- słowniki
- ograniczenia

Nie przechowuje:

- lokalnych faktów produktu
- decyzji per produkt
- stanu ofert

---

### `alg_offers`

Przechowuje:

- lokalny stan oferty
- identyfikator Allegro
- status
- snapshot lokalnego modelu oferty
- informacje potrzebne do lifecycle

Nie jest źródłem prawdy o:

- produkcie
- wymaganiach kategorii
- mapowaniach parametrów

---

### `alg_product_manual_attributes`

Przechowuje:

- ręczne wyjątki
- dane potrzebne w okresie przejściowym

Nie jest:

- głównym modelem produktu
- główną warstwą mapowania
- docelowym rdzeniem v3

---

## Najważniejsza zasada v3

Podział odpowiedzialności:

`product_attributes`
= **co produkt ma**

`alg_attribute_value_map`
= **jak zakodować to do Allegro**

`alg_category_parameters`
= **czego wymaga Allegro**

`alg_offers`
= **jaki jest stan oferty**

`alg_product_manual_attributes`
= **ręczny wyjątek / most ze starszym flow**

---

## Kanoniczne grupy `attr_key`

### Tożsamość produktu

- `brand`
- `manufacturer_name`
- `producer_code`
- `ean`
- `model`
- `series`

---

### Klasyfikacja

- `kind`
- `condition`
- `application`
- `material`
- `mounting_type`
- `product_family`

---

### Parametry elektryczne

- `working_voltage`
- `rated_current`
- `power_w`
- `voltage_v`
- `current_a`
- `cross_section_mm2`
- `cores`

---

### Parametry środowiskowe i mechaniczne

- `ip_rating`
- `protection_class`
- `operating_temperature`
- `housing_material`
- `color`
- `connector_type`

---

### Wymiary i parametry fizyczne

- `length_m`
- `width_mm`
- `height_mm`
- `diameter_mm`
- `weight_g`
- `weight_kg`

---

### Parametry zestawu

- `unit_count`
- `package_type`
- `contains_accessories`
- `set_elements`

---

## Rdzeniowe `attr_key`

### Foundation 1A

- `brand`
- `ean`
- `producer_code`
- `condition`

Status:

**wykonane**

---

### Foundation 1B

- `kind`
- `ip_rating`
- `working_voltage`
- `rated_current`

Status:

- `ip_rating` — wykonane
- `working_voltage` — wykonane
- `rated_current` — wykonane
- `kind` — częściowo wdrożone, wymaga dalszego sprawdzania per kategoria

---

## Pierwsza fala danych pod Allegro

Najważniejsze lokalne fakty produktu:

- `condition`
- `kind`
- `brand`
- `producer_code`
- `ean`
- `working_voltage`
- `rated_current`
- `ip_rating`

To jest podstawowy zestaw,
na którym później można budować mapowania Allegro.

---

## Tryby mapowania w `alg_attribute_value_map`

Dopuszczalne tryby:

- `exact_manual`
- `exact_auto`
- `normalized_auto`
- `fallback_manual`
- `disabled`

Na początku nie używamy:

- `fuzzy_auto`
- `ai_guess`
- `semantic_guess`

---

## Priorytet zaufania mapowania

Od najwyższego:

1. `exact_manual`
2. `exact_auto`
3. `normalized_auto`
4. `fallback_manual`
5. `disabled`

Nie zgadujemy wartości Allegro.

---

## Minimalny model logiczny `product_attributes`

### Główne pola

- `product_id`
- `attr_key`
- `value_type`
- `value`
- `source`
- `is_active`
- `confidence_level`

### Pola pomocnicze

- `normalized_value`
- `unit`
- `source_detail`
- `notes`
- czas aktualizacji

### Zasada

Jeden rekord oznacza jeden lokalny fakt produktu.

Docelowo powinien istnieć jeden aktywny rekord dla:

`product_id + attr_key`

---

## Minimalny model logiczny `alg_attribute_value_map`

### Główne pola

- `channel`
- `category_id`
- `parameter_id`
- `attr_key`
- `local_value`
- `allegro_value_id`
- `mapping_mode`
- `source`
- `is_active`
- `confidence_level`

### Pola pomocnicze

- `allegro_value_label`
- `normalized_local_value`
- `source_detail`
- `notes`
- czas aktualizacji

### Zasada

Jeden rekord oznacza jedną regułę mapowania lokalnej wartości na Allegro.

Docelowo jeden aktywny rekord dla:

`channel + category_id + parameter_id + attr_key + local_value`

---

## Shoper RAW jako fundament v3

V3 nie może działać poprawnie,
jeżeli dane wejściowe z Shopera są błędne.

Aktualny przepływ:

Shoper
-> `src_shoper_*`
-> `products`
-> `product_attributes`
-> dalsze warstwy

Dlatego poprawność RAW jest wcześniejszym fundamentem niż generator v3.

---

## Potwierdzony problem Shoper reconciliation

Obecne fetchery potrafią:

- dodawać rekordy
- aktualizować rekordy

Nie potrafią jeszcze bezpiecznie obsługiwać rekordów,
które zniknęły ze źródła.

Potwierdzony problem dotyczy:

- `src_shoper_products`
- `src_shoper_product_stocks`
- `src_shoper_product_images`

Nie potwierdzono obecnie problemu dla:

- `src_shoper_option_values`

---

## Wpływ reconciliation na v3

Stare dane RAW mogą powodować:

- błędny stock
- błędny pricing
- stare zdjęcia
- błędną aktywność produktu
- błędne dane przekazane dalej do ofert

Przykład historyczny:

produkt `5116`

Stare warianty pozostające w RAW powodowały:

`purchase_price_net = 3.20`

**Błąd jest naprawiony.** Stan bieżący: `4.05` (`zweryfikowano: 2026-08-21`).
Mitygacją jest allowlista stocków w `cron/shoper_build_products.php`.
`5116` pozostaje testem regresji, a nie otwartym błędem.

Dlatego reconciliation jest wymaganym fundamentem przed dalszą budową v3.

---

## Oczekiwany kierunek reconciliation

Nie wolno opierać rozwiązania tylko na:

`fetched_at`

Pojedyncze uruchomienie fetchera nie zawsze oznacza pełny cykl synchronizacji.

Bezpieczny kierunek:

START pełnego cyklu
-> pobranie wszystkich stron
-> zapamiętanie rekordów widzianych w cyklu
-> potwierdzenie sukcesu całego cyklu
-> wykrycie rekordów niewidzianych
-> kontrolowana dezaktywacja

Dla produktu znikającego ze źródła preferowany jest model:

source missing
-> produkt lokalny nieaktywny
-> stock 0
-> blokada publikacji
-> później pause / end aktywnej oferty

Nie chcemy automatycznie usuwać całej historii produktu.

---

## Kolejność przejścia do wdrożenia

### Etap 0 — architektura danych

Zamknięte.

Podstawowy podział odpowiedzialności v3 jest ustalony.

---

### Etap 1 — `product_attributes`

Foundation `1A` wykonane:

- `brand`
- `ean`
- `producer_code`
- `condition`

Foundation `1B` wykonane dla:

- `ip_rating`
- `working_voltage`
- `rated_current`

`kind` jest częściowo wdrożone i będzie dalej sprawdzane per kategoria.

---

### Etap 2 — stabilizacja danych źródłowych

Aktualny priorytet techniczny.

Najpierw trzeba naprawić:

**Shoper full-sync reconciliation**

Potwierdzony problem dotyczy:

- produktów
- stocków / wariantów
- zdjęć

Dalsza budowa v3 jest wstrzymana,
dopóki dane wejściowe nie będą stabilne.

---

### Etap 3 — pełny checkpoint systemu

Po naprawie reconciliation:

- ponownie sprawdzić Shoper RAW
- ponownie zbudować `products`
- sprawdzić pricing
- sprawdzić stock
- sprawdzić zdjęcia
- uruchomić `product_attributes`
- dokończyć manualny smoke test

---

### Etap 4 — fundamenty przed generatorem v3

Następnie:

- odświeżyć wymagania kategorii Allegro
- przygotować matrix parametrów
- przygotować mapowania atrybutów
- uporządkować pricing
- przygotować compliance / GPSR
- przygotować shipping

Dopiero po potwierdzeniu tych fundamentów przechodzimy dalej.

---

### Etap 5 — generator v3

Docelowe elementy:

- `PricingResolver`
- `alg_attribute_value_map`
- `CategoryRuleResolver`
- `PayloadBuilder`
- `OfferValidator`
- `OfferRepository`
- `OfferSyncService`

Generator v3 jest końcowym spięciem wcześniejszych warstw.

Nie jest aktualnym taskiem.

---

## Rola generatora v2

**Generator v2 jest aktywnie stabilizowany jako bieżący generator.**

Nie jest docelową architekturą długoterminową — v3 pozostaje późniejszym,
kontrolowanym refactorem. Nie oznacza to jednak, że v2 jest wyłącznie referencją,
której nie rozwijamy: prace nad kategorią `322024` toczą się właśnie w v2
(`docs/00_CURRENT_STATE.md`, sekcja B).

Ograniczenia przy pracy nad v2: bez dużych hardkodów, bez dużego refactoru,
zmiany punktowe i bramkowane kategorią.

---

## Co zostaje ze starego flow

Na okres przejściowy zostają:

- `alg_product_manual_attributes`
- obecny enrich `product_attributes`
- generator v2 jako **bieżący, aktywnie stabilizowany** generator
- `alg_offers`
- techniczny create draft Allegro

Nie usuwamy tych elementów teraz.

---

## Checkpoint historyczny

Stan na:

`2026-08-11`

**Ten blok opisuje stan sprzed prac fundamentowych i nie jest obrazem bieżącym.**
Aktualny stan: `docs/00_CURRENT_STATE.md`.

Potwierdzono:

- architektura danych v3 jest ustalona
- Foundation `1A` jest wykonane
- `ip_rating`, `working_voltage`, `rated_current` z `1B` są wykonane
- `kind` jest częściowo wdrożone
- wszystkie 5 używanych kategorii ma snapshot w `alg_category_parameters`
- snapshoty Allegro wymagają później odświeżenia
- znaleziono P1 w Shoper RAW
- stare stocki mogą realnie psuć pricing
- stare zdjęcia mogą pozostawać w RAW
- usunięte produkty mogą pozostawać w RAW
- `option_values` po pełnym cyklu nie wykazały stale rekordów

---

## Aktualny następny krok

Nie implementujemy teraz kolejnego modułu v3.

Środowisko pracy Claude Code oraz sweep i reconciliation Shoper RAW są wykonane
(`zweryfikowano: 2026-08-21`) — wcześniejszy zapis wskazujący je jako następny
krok jest nieaktualny.

Bieżąca kolejność i statusy: `docs/00_CURRENT_STATE.md` oraz `docs/06_BACKLOG_NOW.md`.

Skrótowo:

stabilizacja v2 i naprawa 322024
-> zrodlo MPN (POC product identity, status PLANNED / POC)
-> dalsze fundamenty
-> kontrolowany refactor v3

Cykl automatyczny Shoper (fetch -> reconcile -> builder) jest już wykonany
i zweryfikowany runtime `2026-08-21`.

---

## Wniosek końcowy

Architektura v3 pozostaje aktualnym kierunkiem projektu.

Nie zaczynamy jednak od generatora.

Najpierw musimy mieć poprawne i stabilne dane wejściowe.

Dlatego obecny najważniejszy problem techniczny to:

**Shoper full-sync reconciliation**

Po jego rozwiązaniu wracamy do dalszych fundamentów v3.