\# 01\_ARCHITECTURE



\## Cel

Ten dokument opisuje faktyczną architekturę Solarli na obecnym etapie.



\## Warstwy systemu



\### 1. Warstwa źródłowa

Dane pochodzą z Shopera i są pobierane do lokalnych tabel RAW:

\- `src\_shoper\_products`

\- `src\_shoper\_product\_stocks`

\- `src\_shoper\_product\_images`

\- `src\_shoper\_option\_values`

\- `src\_shoper\_shippings`

\- `src\_shoper\_shipping\_ranges`

\- `src\_shoper\_shipping\_gauges`



To jest surowa warstwa źródłowa.



\### 2. Warstwa katalogu lokalnego

Tabela `products` jest lokalnym katalogiem roboczym projektu.

Na tym poziomie mamy:

\- podstawowe dane produktu

\- stock

\- ceny

\- kategorię Allegro

\- `raw\_json`

\- obrazy i część logiki brand/producer fallback



\### 3. Warstwa wzbogacania

Tabela `product\_attributes` przechowuje dodatkowe atrybuty wyciągane lub uzupełniane lokalnie.

To jest warstwa pomocnicza, nie pełna prawda domenowa.



\### 4. Warstwa wiedzy o Allegro

Tabela `alg\_category\_parameters` przechowuje wymagania kategorii Allegro:

\- typy parametrów

\- wymagania

\- słowniki

\- ograniczenia

\- dane raw odpowiedzi API



Tabela `alg\_product\_manual\_attributes` przechowuje ręczne uzupełnienia per produkt i kategoria.



\### 5. Warstwa generowania oferty

Aktywny generator:

\- `cron/allegro\_generate\_offer\_v2.php`



Obecny pipeline generatora:

1\. ładowanie produktu z `products`

2\. budowa source model

3\. ładowanie manual attributes

4\. pricing / pakiety / stock

5\. budowa content

6\. walidacja lokalna

7\. zapis do `alg\_offers`

8\. precheck parametrów kategorii

9\. opcjonalny send draftu do Allegro



\### 6. Warstwa publikacji / sync

Tabela `alg\_offers` przechowuje:

\- lokalny stan oferty

\- status

\- `allegro\_offer\_id`

\- `raw\_json`

\- sync metadata



Obecna ścieżka publikacji jest zorientowana na create draft, nie na pełny update istniejących ofert.



\### 7. Warstwa zamówień

Tabela `alg\_orders` istnieje i ma fundament pod idempotentne pobieranie zamówień, ale flow biznesowe nie jest jeszcze domknięte.



\### 8. Warstwa WooCommerce

Istnieje `WooApi.php` i test połączenia, ale nie ma jeszcze pełnego, stabilnego flow biznesowego.



\## Struktura katalogów



\### `cron/`

Skrypty produkcyjne / cykliczne.



\### `lib/`

Klasy wspólne:

\- DB

\- logger

\- lock

\- HTTP

\- Allegro API

\- Woo API



\### `scripts/`

Narzędzia ręczne:

\- auth

\- healthcheck

\- manual



\### `tests/`

Testy ręczne / stare proof-of-concepty.



\### `docs/`

Pamięć operacyjna projektu.



\### `database/`

Schema i pliki związane z bazą.



\## Docelowy kierunek

Nie rozbudowujemy dalej generatora v2 przez dokładanie kolejnych if-ów.

Docelowo przechodzimy do kontrolowanego v3 przez wydzielanie osobnych modułów:

\- ProductSourceLoader

\- PricingResolver

\- CategoryRuleResolver

\- PayloadBuilder

\- OfferValidator

\- OfferRepository

\- OfferSyncService

