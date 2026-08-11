# 04_CATEGORY_STATUS

## Cel

Ten dokument pokazuje aktualny stan 5 kategorii Allegro używanych w Solarli.

Stan został sprawdzony na aktualnej bazie.

Ostatni checkpoint:

2026-08-11

---

## Kategorie używane w katalogu

### `322024`

Produkty:

`509`

Parametry zapisane w `alg_category_parameters`:

`13`

Wymagane:

`4`

Wymagane dla produktu:

`3`

Ostatni zapis parametrów:

`2026-04-16 00:27:15`

Status:

**snapshot istnieje**

---

### `46107`

Produkty:

`181`

Parametry:

`26`

Wymagane:

`8`

Wymagane dla produktu:

`7`

Ostatni zapis parametrów:

`2026-04-16 00:27:18`

Status:

**snapshot istnieje**

---

### `121600`

Produkty:

`42`

Parametry:

`21`

Wymagane:

`4`

Wymagane dla produktu:

`3`

Ostatni zapis parametrów:

`2026-04-15 23:27:20`

Status:

**snapshot istnieje**

---

### `121619`

Produkty:

`10`

Parametry:

`13`

Wymagane:

`5`

Wymagane dla produktu:

`4`

Ostatni zapis parametrów:

`2026-04-16 00:27:07`

Status:

**snapshot istnieje**

---

### `261258`

Produkty:

`7`

Parametry:

`19`

Wymagane:

`6`

Wymagane dla produktu:

`5`

Ostatni zapis parametrów:

`2026-04-16 00:27:11`

Status:

**snapshot istnieje**

---

## Ważny wniosek

Wszystkie 5 aktywnych kategorii ma obecnie dane w:

`alg_category_parameters`

Nie ma już problemu:

`brak snapshotu kategorii`

który był zapisany w starszych docs.

---

## Uwaga o aktualności

Snapshoty parametrów pochodzą z kwietnia 2026.

Nie zakładamy automatycznie,
że wymagania Allegro od tego czasu się nie zmieniły.

Przed przygotowaniem finalnego matrixu parametrów
należy ponownie pobrać parametry wszystkich 5 kategorii.

---

## Generator v2

Nie rozwijamy dalej generatora v2.

Kategorie:

- `121600`
- `322024`
- `46107`

mogą być używane jako historyczne przypadki testowe
i źródło wiedzy o wcześniejszym flow.

Nie traktujemy v2 jako docelowego rozwiązania.

---

## Następna praca z kategoriami

Nie jest teraz głównym priorytetem.

Najpierw:

Shoper reconciliation
-> smoke test
-> stabilne dane produktu

Dopiero potem wracamy do Allegro.

Wtedy trzeba:

1. odświeżyć parametry 5 kategorii
2. sprawdzić `required`
3. sprawdzić `required_for_product`
4. ustalić źródło każdej wartości
5. znaleźć braki blokujące publikację

---

## Kategorie kontrolne

Aktualny zestaw:

`322024`

`46107`

`121600`

`121619`

`261258`

Nie zakładamy,
że wcześniejszy status kategorii nadal jest prawdziwy
bez ponownego testu.