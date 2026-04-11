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

1. utrzymać działanie `322024` po naprawie
2. zachować działanie `121600` i `46107`
3. nie rozszerzać teraz zakresu o nowe feature'y
4. przygotować grunt pod generator v3
5. ustandaryzować repo, docs i workflow Codex


\## Źródła prawdy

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

- domknięto architekturę danych v3
- przyjęto twardy podział warstw:
  - `product_attributes` = fakty produktu
  - `alg_attribute_value_map` = tłumaczenie lokalnych wartości na Allegro `value_id`
  - `alg_category_parameters` = reguły kategorii Allegro
  - `alg_offers` = stan oferty
  - `alg_product_manual_attributes` = most do v2
- ustalono rdzeniowe grupy `attr_key`
- ustalono pierwszą falę foundation:
  - 1A: `brand`, `ean`, `producer_code`, `condition`
  - 1B: `kind`, `ip_rating`, `working_voltage`, `rated_current`
- etap planowania architektury danych uznano za zamknięty



## Następny krok

Przygotowanie pierwszego małego taska wdrożeniowego dla foundation `product_attributes` (1A), a następnie wejście w branch roboczy pod ten zakres.

