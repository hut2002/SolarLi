\# 00\_CURRENT\_STATE



\## Projekt

Solarli



\## Aktualny etap

Stabilizacja i profesjonalizacja rdzenia integratora.



\## Aktualny rdzeń systemu

Shoper RAW -> local catalog `products` -> generator ofert Allegro v2 -> `alg\_offers`



\## Co działa

\- pobieranie produktów z Shopera do tabel RAW

\- pobieranie stocków z Shopera do tabel RAW

\- pobieranie zdjęć z Shopera do tabel RAW

\- pobieranie option values z Shopera do tabel RAW

\- pobieranie producer map z Shopera

\- budowa lokalnej tabeli `products`

\- częściowe enrich atrybutów do `product\_attributes`

\- pobieranie parametrów kategorii Allegro do `alg\_category\_parameters`

\- odczyt ręcznych atrybutów z `alg\_product\_manual\_attributes`

\- generowanie lokalnego modelu oferty Allegro v2

\- zapis lokalnego stanu oferty do `alg\_offers`

\- techniczne wysyłanie draftów do Allegro sandbox



## Co jest obecnie problemem

- generator v2 jest zbyt duży i miesza za dużo odpowiedzialności
- logika kategorii jest częściowo zahardkodowana
- część produktów ma nieaktualne / martwe URL-e obrazków w `products.raw_json`
- compliance / GSPR nie jest jeszcze domknięte
- shipping i cenniki nie są jeszcze spięte end-to-end
- zamówienia Allegro -> Shoper -> Woo nie są jeszcze gotowym flow produkcyjnym



## Co jest teraz najważniejsze

1. domknąć audit 5 aktywnych kategorii Allegro
2. pobrać brakujące `alg_category_parameters` dla:
   - `121600`
   - `121619`
   - `261258`
3. rozpisać matrix wymaganych parametrów dla 5 kategorii:
   - co jest `required`
   - co jest `required_for_product`
   - skąd ma przyjść dana wartość
   - co blokuje MVP publikacyjne
4. przygotować minimalny model:
   - producentów / fallbacku własnej marki
   - bezpieczeństwa / GSPR
   - dostaw / shipping
5. dopiero potem spiąć generator v3 jako końcowy punkt integracyjny

## Źródła prawdy

\- kod w repo

\- schema bazy

\- tabele:

&#x20; - `src\_shoper\_\*`

&#x20; - `products`

&#x20; - `alg\_category\_parameters`

&#x20; - `alg\_product\_manual\_attributes`

&#x20; - `alg\_offers`

&#x20; - `sys\_logs`



\## Nie traktować jako źródła prawdy

\- pamięci z czatów

\- starych testowych payloadów

\- Notion jako technicznej prawdy o aktualnym kodzie

\- starych skryptów testowych, jeśli są sprzeczne z aktywnym flow



## Ostatni checkpoint

- zamknięto task `1B` dla `product_attributes`
- wdrożono bezpieczny enrich dla:
  - `ip_rating`
  - `working_voltage`
  - `rated_current`
- `kind` pozostało poza zakresem tego etapu
- potwierdzono 5 aktywnych kategorii Allegro w katalogu:
  - `322024`
  - `46107`
  - `121600`
  - `121619`
  - `261258`
- potwierdzono, że pełne snapshoty `alg_category_parameters` istnieją dziś tylko dla:
  - `322024`
  - `46107`
- potwierdzono brak snapshotów `alg_category_parameters` dla:
  - `121600`
  - `121619`
  - `261258`
- potwierdzono, że obecny enrich `product_attributes` nie może być rozwijany w ciemno per globalna lista pól, bo każda kategoria ma inny zestaw wymagań Allegro
- potwierdzono, że część produktów może nie mieć klasycznego producenta zewnętrznego i musi być obsłużona przez model:
  - marka / produkt własny
  - fallback
  - ręczne wyjątki
- zmieniono tor prac:
  - najpierw pełny audit 5 kategorii i wymaganych parametrów Allegro
  - potem MVP producentów / bezpieczeństwa / dostaw
  - dopiero potem generator v3 jako końcowe spięcie

## Następny krok

Pobrać brakujące `alg_category_parameters` dla:
- `121600`
- `121619`
- `261258`

Następnie rozpisać matrix 5 kategorii:
- wymagane parametry
- źródło danych:
  - `products`
  - `product_attributes`
  - `alg_product_manual_attributes`
  - compliance / bezpieczeństwo
  - shipping
- braki blokujące MVP publikacyjne


## Następny krok

Przygotowanie briefu `1B` dla `product_attributes` w zakresie:
- `kind`
- `ip_rating`
- `working_voltage`
- `rated_current`

