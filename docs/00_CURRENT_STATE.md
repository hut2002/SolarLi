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

- zamknięto task `1B` dla `product_attributes`
- wdrożono bezpieczny enrich dla:
  - `ip_rating`
  - `working_voltage`
  - `rated_current`
- `kind` pozostało poza zakresem tego etapu
- `ip_rating` ma dobre pokrycie na danych źródłowych opartych głównie o opisy HTML
- `rated_current` działa przy jawnych etykietach semantycznych
- `working_voltage` działa, ale ma niskie pokrycie przy obecnej konserwatywnej regule
- potwierdzono, że w sprawdzonych danych źródłowych:
  - `attributes` są zwykle puste
  - brak realnych pól strukturalnych typu `ip_rating`, `working_voltage`, `rated_current`
  - dane techniczne siedzą głównie w `translations.pl_PL.description`
- `1B` zostało świadomie zrobione zgodnie z zasadą:
  - lepiej pusto niż błędnie
- następny krok:
  - pierwsza fala `alg_attribute_value_map`


## Następny krok

Przygotowanie briefu `1B` dla `product_attributes` w zakresie:
- `kind`
- `ip_rating`
- `working_voltage`
- `rated_current`

