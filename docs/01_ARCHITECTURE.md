# 01_ARCHITECTURE

## Cel

Ten dokument opisuje aktualną architekturę Solarli.

Pokazuje główne warstwy systemu i ich odpowiedzialność.

---

## Główny przepływ danych

Shoper
-> Shoper RAW
-> `products`
-> `product_attributes`
-> dane i wymagania Allegro
-> lokalny model oferty
-> `alg_offers`

---

## 1. Shoper RAW

Dane z Shopera trafiają do tabel:

- `src_shoper_products`
- `src_shoper_product_stocks`
- `src_shoper_product_images`
- `src_shoper_option_values`
- `src_shoper_shippings`
- `src_shoper_shipping_ranges`
- `src_shoper_shipping_gauges`

To jest surowa warstwa danych dostawcy.

Fetchery pobierają dane i zapisują je lokalnie.

---

## Problem Shoper RAW

Obecne fetchery dobrze obsługują:

- nowe rekordy
- zmienione rekordy

Ale nie obsługują jeszcze poprawnie rekordów,
które zniknęły ze Shopera.

Przez to w RAW mogą zostać:

- usunięte produkty
- stare warianty
- stare zdjęcia

Potwierdzono, że ten problem może wpływać na dalsze dane,
w tym na pricing.

Dlatego potrzebny jest mechanizm:

full sync
-> potwierdzenie pełnego cyklu
-> reconciliation brakujących rekordów

Nie można opierać tego tylko na starym `fetched_at`.

---

## 2. Lokalny katalog `products`

Tabela `products` jest głównym lokalnym katalogiem produktów.

Zawiera między innymi:

- nazwę
- cenę
- stock
- kategorię Allegro
- dane producenta
- obrazy
- `raw_json`

`products` jest budowane z danych Shoper RAW.

Dlatego błędne lub stare dane w RAW mogą wpływać na `products`.

---

## 3. `product_attributes`

Tabela `product_attributes` przechowuje lokalne fakty o produkcie.

Przykłady:

- marka
- EAN
- kod producenta
- stan
- rodzaj
- stopień IP
- napięcie
- prąd

Ta warstwa nie powinna zawierać logiki konkretnego marketplace.

Jej zadanie to odpowiedzieć:

**co wiemy o produkcie**

---

## 4. Dane Allegro

### `alg_category_parameters`

Przechowuje wymagania kategorii Allegro.

Między innymi:

- parametry
- wymagane pola
- słowniki
- ograniczenia
- odpowiedzi API

### `alg_product_manual_attributes`

Przechowuje ręczne wyjątki dla produktów.

Jest to rozwiązanie pomocnicze.

Nie jest docelowym głównym modelem danych.

---

## 5. Generator Allegro v2

Plik:

`cron/allegro_generate_offer_v2.php`

nadal istnieje.

**V2 jest aktywnie stabilizowany jako bieżący generator.** Nie jest docelową
architekturą długoterminową; v3 pozostaje późniejszym, kontrolowanym refactorem.

Bieżący priorytet: stabilizacja v2 → naprawa `322024` → brak regresji `121600`
i `46107` → dopiero potem v3.

Ograniczenia obowiązujące przy pracy nad v2:

- nie dokładamy kolejnych dużych hardkodów
- nie robimy dużego refactoru
- zmiany mają być punktowe, bramkowane kategorią i pokryte testami

---

## 6. `alg_offers`

Tabela `alg_offers` przechowuje lokalny stan oferty Allegro.

Docelowo powinna obsługiwać:

- utworzenie
- aktualizację
- wstrzymanie
- zakończenie
- wznowienie
- pominięcie oferty

Nie jest źródłem prawdy o produkcie.

---

## 7. Status produktu źródłowego

Docelowo system musi rozpoznawać,
czy produkt nadal istnieje u dostawcy.

Jeżeli produkt znika ze Shopera:

- lokalny rekord produktu powinien pozostać
- produkt powinien zostać oznaczony jako nieaktywny
- stock powinien zostać wyzerowany
- publikacja powinna zostać zablokowana
- aktywna oferta powinna docelowo zostać zatrzymana lub zakończona

Jeżeli produkt wróci,
system powinien móc go ponownie aktywować.

---

## 8. Pricing

Pricing korzysta z danych źródłowych,
w tym z wariantów produktu.

Dlatego stare rekordy stocków mogą wpływać na cenę.

Potwierdzony przykład historyczny:

produkt `5116`

Stare warianty pozostałe w RAW powodowały błędne:

`purchase_price_net = 3.20`

**Błąd jest naprawiony.** Stan bieżący: `purchase_price_net = 4.05`, `stock = 0`
(`zweryfikowano: 2026-08-21`). Mitygacją jest allowlista stocków
(`$.stock.stock_id` + `$.options[]`) w `cron/shoper_build_products.php`.

`5116` pozostaje **testem regresji**, a nie otwartym błędem. Wartości `3.20`
nie wolno traktować jako stanu bieżącego.

NIE WOLNO usunąć allowlisty, uznając, że sweep ją zastępuje — błąd ceny wróci.

Dlatego reconciliation RAW jest częścią poprawności pricingu.

---

## 9. Warstwa publikacji

Obecny flow potrafi technicznie tworzyć drafty Allegro.

Pełny lifecycle ofert nie jest jeszcze gotowy.

Docelowo system ma obsługiwać:

- create
- update
- pause
- end
- resume

Lifecycle ofert powinien korzystać ze stanu lokalnego produktu.

---

## 10. Zamówienia

Tabela `alg_orders` daje podstawę do obsługi zamówień.

Pełny flow biznesowy nie jest jeszcze gotowy.

Docelowo:

Allegro
-> Solarli
-> Shoper dostawcy
-> status
-> tracking

---

## 11. WooCommerce

Istnieje integracja techniczna WooCommerce.

Nie ma jeszcze pełnego gotowego flow biznesowego.

WooCommerce ma być później:

- panelem
- kanałem sprzedaży
- częścią obsługi zamówień

---

## Struktura katalogów

### `cron/`

Główne skrypty synchronizacji i przetwarzania danych.

### `lib/`

Wspólne klasy:

- DB
- HTTP
- logger
- lock
- Allegro API
- Woo API

### `scripts/`

Narzędzia ręczne i diagnostyczne.

### `tests/`

Testy i stare eksperymenty.

Nie każdy plik w `tests/` jest aktualnym źródłem prawdy.

### `docs/`

Dokumentacja projektu.

### `database/`

Miejsce związane ze schematem bazy.

Obecnie schema wymaga jeszcze uporządkowania pod wersjonowanie w repo.

---

## Kierunek v3

Docelowo chcemy rozdzielić odpowiedzialności.

Planowane moduły:

- `ProductSourceLoader`
- `PricingResolver`
- `CategoryRuleResolver`
- `PayloadBuilder`
- `OfferValidator`
- `OfferRepository`
- `OfferSyncService`

Ale nie budujemy ich wszystkich teraz.

Najpierw stabilizujemy dane i główne fundamenty.

---

## Kolejność architektoniczna

Najpierw:

Shoper RAW
-> reconciliation
-> `products`
-> `product_attributes`

Potem:

wymagania Allegro
-> pricing
-> compliance
-> shipping

Dopiero później:

generator v3
-> lifecycle ofert
-> orders
-> kolejne kanały

---

## Najważniejsza zasada

Każda warstwa ma mieć jedną jasną odpowiedzialność.

Nie chcemy ponownie stworzyć dużego pliku,
który robi wszystko naraz.