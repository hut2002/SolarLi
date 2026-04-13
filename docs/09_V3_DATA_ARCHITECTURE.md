\# 09\_V3\_DATA\_ARCHITECTURE



\## Cel



Ten dokument zamyka etap planowania architektury danych dla generatora Allegro v3 w projekcie Solarli.



Celem v3 jest odejście od monolitycznej logiki v2 i przejście do modelu opartego na jasno rozdzielonych warstwach danych i odpowiedzialności.



\---



\## Status



Etap planowania architektury danych uznajemy za domknięty.



Na tym etapie:

\- nie wdrażamy jeszcze kodu

\- nie robimy jeszcze migracji

\- nie projektujemy jeszcze SQL

\- nie uruchamiamy jeszcze dużego refactoru



Najpierw zapisujemy model danych i kolejność przejścia do wdrożenia.



\---



\## Główne warstwy v3



\### 1. `products`

Bazowy lokalny katalog produktu.



To jest główna warstwa katalogowa i źródło bazowych danych produktu.



\### 2. `product\_attributes`

Kanałowo-neutralna warstwa faktów o produkcie.



Ta tabela odpowiada na pytanie:

\*\*co produkt ma / czym jest\*\*



Przykłady:

\- `brand = HELUKABEL`

\- `kind = elektrownia solarna`

\- `condition = nowy`

\- `ean = ...`



To nie jest warstwa Allegro i nie jest warstwa oferty.



\### 3. `alg\_attribute\_value\_map`

Warstwa tłumaczenia lokalnej wartości produktu na Allegro `value\_id`.



Ta tabela odpowiada na pytanie:

\*\*jak zakodować lokalny fakt produktu do Allegro\*\*



Przykład:

\- `brand = HELUKABEL`

\- parametr Allegro `Marka`

\- `value\_id = 248811\_1098229`



\### 4. `alg\_category\_parameters`

Warstwa reguł kategorii Allegro.



Ta tabela odpowiada na pytanie:

\*\*czego Allegro wymaga dla danej kategorii\*\*



Zawiera m.in.:

\- typ parametru

\- required

\- required\_for\_product

\- describes\_product

\- custom\_values\_enabled

\- dictionary\_json

\- restrictions\_json



\### 5. `alg\_offers`

Warstwa lokalnego stanu oferty i późniejszego lifecycle.



Ta tabela odpowiada na pytanie:

\*\*jaki jest stan lokalnej oferty i co dalej trzeba z nią zrobić\*\*



Na dziś jest zalążkiem tego modelu.

Docelowo ma wspierać:

\- create

\- update

\- disable / end

\- resume

\- skip



\### 6. `alg\_product\_manual\_attributes`

Most kompatybilności do v2.



Ta tabela zostaje tymczasowo jako warstwa ręcznych wyjątków i zabezpieczenie okresu przejściowego.

Nie jest docelowym rdzeniem v3.



\---



\## Twarde granice odpowiedzialności



\### `product\_attributes`

Przechowuje:

\- lokalne fakty produktu

\- kanałowo-neutralne wartości

\- biznesowe znaczenie produktu



Nie przechowuje jako głównego sensu:

\- Allegro `value\_id`

\- `parameter\_id`

\- `category\_id`

\- stanu oferty

\- decyzji lifecycle

\- reguł kategorii



\### `alg\_attribute\_value\_map`

Przechowuje:

\- tłumaczenie lokalnej wartości produktu na Allegro `value\_id`



Nie przechowuje:

\- źródła prawdy o produkcie

\- pełnych reguł kategorii

\- stanu oferty

\- pełnego słownika Allegro jako kopii `alg\_category\_parameters`



\### `alg\_category\_parameters`

Przechowuje:

\- wymagania i reguły kategorii Allegro



Nie przechowuje:

\- lokalnych faktów produktu

\- decyzji per produkt

\- stanu oferty

\- głównego mapowania lokalna wartość -> Allegro `value\_id`



\### `alg\_offers`

Przechowuje:

\- lokalny stan oferty

\- identyfikator Allegro

\- status

\- snapshot lokalnego modelu oferty



Nie przechowuje jako źródła prawdy:

\- faktów produktu

\- reguł kategorii

\- mapowań słownikowych



\### `alg\_product\_manual\_attributes`

Przechowuje:

\- ręczne wyjątki potrzebne do utrzymania v2 i okresu przejściowego



Nie jest:

\- głównym modelem produktu

\- głównym modelem mapowania Allegro

\- docelowym rdzeniem v3



\---



\## Najważniejsza zasada v3



W v3 obowiązuje twardy rozdział:



\- `product\_attributes` = \*\*co produkt ma\*\*

\- `alg\_attribute\_value\_map` = \*\*jak to zakodować do Allegro\*\*

\- `alg\_category\_parameters` = \*\*czego wymaga Allegro\*\*

\- `alg\_offers` = \*\*stan oferty\*\*

\- `alg\_product\_manual\_attributes` = \*\*most do v2\*\*



\---



\## Kanoniczne grupy `attr\_key`



\### Tożsamość i identyfikacja

\- `brand`

\- `manufacturer\_name`

\- `producer\_code`

\- `ean`

\- `model`

\- `series`



\### Klasyfikacja biznesowa

\- `kind`

\- `condition`

\- `application`

\- `material`

\- `mounting\_type`

\- `product\_family`



\### Parametry techniczne elektryczne

\- `working\_voltage`

\- `rated\_current`

\- `power\_w`

\- `voltage\_v`

\- `current\_a`

\- `cross\_section\_mm2`

\- `cores`



\### Parametry środowiskowo-mechaniczne

\- `ip\_rating`

\- `protection\_class`

\- `operating\_temperature`

\- `housing\_material`

\- `color`

\- `connector\_type`



\### Parametry wymiarowe i fizyczne

\- `length\_m`

\- `width\_mm`

\- `height\_mm`

\- `diameter\_mm`

\- `weight\_g`

\- `weight\_kg`



\### Parametry zestawu jako cecha produktu

\- `unit\_count`

\- `package\_type`

\- `contains\_accessories`

\- `set\_elements`



\---



\## Rdzeniowe `attr\_key` na start



\### Foundation 1A

\- `brand`

\- `ean`

\- `producer\_code`

\- `condition`



\### Foundation 1B

\- `kind`

\- `ip\_rating`

\- `working\_voltage`

\- `rated\_current`



Uwaga:

`1B` jest celowo oddzielone od `1A`, bo te pola są bardziej ryzykowne semantycznie i częściej zależą od ręcznych uzupełnień lub mostu v2.



\---



\## Pierwsza fala Allegro



Najważniejsze dla pierwszej fali porządkowania:



\- `condition`

\- `kind`

\- `brand`

\- `producer\_code`

\- `ean`

\- `working\_voltage`

\- `rated\_current`

\- `ip\_rating`



To jest pierwszy praktyczny zestaw pod późniejsze mapowania i resolver kategorii.



\---



\## Oficjalne tryby mapowań w `alg\_attribute\_value\_map`



Dopuszczalne tryby:



\- `exact\_manual`

\- `exact\_auto`

\- `normalized\_auto`

\- `fallback\_manual`

\- `disabled`



Nie dopuszczamy na starcie:

\- `fuzzy\_auto`

\- `ai\_guess`

\- `semantic\_guess`



Priorytet zaufania:

1\. `exact\_manual`

2\. `exact\_auto`

3\. `normalized\_auto`

4\. `fallback\_manual`

5\. `disabled`



\---



\## Minimalny model logiczny `product\_attributes`



\### Obowiązkowo

\- `product\_id`

\- `attr\_key`

\- `value\_type`

\- `value`

\- `source`

\- `is\_active`

\- `confidence\_level`



\### Pomocniczo

\- `normalized\_value`

\- `unit`

\- `source\_detail`

\- `notes`

\- czas aktualizacji logicznej



\### Semantyka

\- jeden rekord = jeden lokalny fakt produktu

\- jeden aktywny rekord dla `product\_id + attr\_key`



\---



\## Minimalny model logiczny `alg\_attribute\_value\_map`



\### Obowiązkowo

\- `channel`

\- `category\_id`

\- `parameter\_id`

\- `attr\_key`

\- `local\_value`

\- `allegro\_value\_id`

\- `mapping\_mode`

\- `source`

\- `is\_active`

\- `confidence\_level`



\### Pomocniczo

\- `allegro\_value\_label`

\- `normalized\_local\_value`

\- `source\_detail`

\- `notes`

\- czas aktualizacji logicznej



\### Semantyka

\- jeden rekord = jedna reguła tłumaczenia lokalnej wartości produktu na Allegro `value\_id`

\- jeden aktywny rekord dla:

&#x20; `channel + category\_id + parameter\_id + attr\_key + local\_value`



\---



\## Kolejność przejścia do wdrożenia



\### Etap 0

Planowanie architektury danych — zamknięte.



\### Etap 1

Foundation danych produktu:

\- uporządkowanie `product\_attributes`

\- pierwszy bezpieczny task 1A



\### Etap 2

Foundation cen:

\- `PricingResolver`



\### Etap 3

Główny obszar porządkowania:

\- `alg\_attribute\_value\_map`

\- mapowania słowników

\- `CategoryRuleResolver`



\### Etap 4

Szersze spięcie z:

\- lokalnym modelem oferty

\- walidacją

\- `alg\_offers`



\### Etap 5

Później:

\- compliance / GPSR

\- shipping / delivery

\- orders / Woo



\---



\## Pierwszy realny task wdrożeniowy



\### Task 1A

Foundation `product\_attributes` dla:

\- `brand`

\- `ean`

\- `producer\_code`

\- `condition`



Cel:

ustawić `product\_attributes` jako kanałowo-neutralną warstwę lokalnych faktów produktu dla pierwszego, najbezpieczniejszego zestawu kluczy, bez ruszania sync flow, lifecycle i szerokiej logiki generatora v2.



\### Naturalny drugi task

\### Task 1B

Foundation `product\_attributes` dla:

\- `kind`

\- `ip\_rating`

\- `working\_voltage`

\- `rated\_current`



\---



\## Co zostaje mostem z v2



Tymczasowo zostają:

\- `alg\_product\_manual\_attributes`

\- obecny enrich do `product\_attributes`

\- obecny generator v2 jako referencja

\- obecna ścieżka `alg\_offers` + create draft



Nie wygaszamy tych elementów na starcie.



\---



\## Wniosek końcowy



Etap planowania architektury danych i kolejności przejścia do wdrożenia uznajemy za zamknięty.



Następny krok:

\- checkpoint docs

\- przygotowanie briefu wykonawczego

\- branch pod task 1A

\- dopiero potem wykonanie

## Checkpoint po `1A`

Task `1A` został zamknięty.

Zakres `1A`:
- `brand`
- `ean`
- `producer_code`
- `condition`

Wynik:
- `condition` działa poprawnie
- `brand` działa w modelu:
  - structured-first
  - fallback tylko z nazwy produktu
  - brak przypisania przy niejednoznaczności
- batch `products_enrich_attributes.php` działa poprawnie
- `ean` i `producer_code` nie mają jeszcze szerokiego pokrycia w danych źródłowych

Wniosek:
`1A` jest zamknięte i kolejnym krokiem jest `1B`.

