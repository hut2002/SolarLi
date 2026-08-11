# 03_CHAT_RULES

## Cel

Ten dokument określa, jak prowadzić rozmowy i sesje pracy w projekcie Solarli.

Najważniejsza zasada:

**jeden czat / jedna sesja = jeden główny cel.**

---

## Nie mieszamy tematów

Nie robimy w jednym czacie jednocześnie:

- Shoper sync
- Allegro
- shipping
- compliance
- orders
- konfiguracji Claude
- dużego refactoru

Jeżeli zmienia się główny cel, otwieramy nowy czat.

---

## Kiedy zostać w tym samym czacie

Zostajemy w tym samym czacie, jeżeli:

- nadal rozwiązujemy ten sam problem
- pracujemy nad tym samym modułem
- nie zmienia się definition of done
- nie zmienia się główny zakres

---

## Kiedy otworzyć nowy czat

Nowy czat otwieramy, gdy:

- zmienia się moduł
- zmienia się główny problem
- zmienia się zakres plików
- poprzedni czat jest pełny starego debugowania
- zaczynamy osobny większy etap

---

## Format pracy

Przy większym tasku rozmowa powinna mieć cztery proste części:

### Stan

Co wiemy teraz?

### Problem

Co dokładnie nie działa?

### Plan

Co chcemy zrobić?

### Test

Jak sprawdzimy wynik?

---

## Najpierw dane, potem rozwiązanie

Jeżeli brakuje danych, nie zgadujemy.

Dotyczy to szczególnie:

- danych z bazy
- logów
- odpowiedzi API
- `parameter_id`
- `value_id`
- ID produktów
- ID wariantów
- mapowań
- cen
- wymaganych parametrów

Najpierw trzeba napisać:

1. czego brakuje
2. skąd to pobrać
3. jak to sprawdzić

Dopiero po otrzymaniu danych przygotowujemy rozwiązanie.

---

## Praca z kodem

Przed większą zmianą:

1. sprawdzić aktualny kod
2. sprawdzić dane
3. ustalić problem
4. przygotować plan
5. ocenić ryzyko
6. dopiero potem zmieniać kod

Nie robimy dużych zmian od razu.

---

## Praca z Claude Code

Claude Code jest głównym wykonawcą technicznym.

Przy większym tasku:

1. Claude czyta odpowiednie docs
2. Claude sprawdza kod
3. Claude robi analizę
4. Claude proponuje plan
5. plan jest sprawdzany
6. dopiero potem Claude implementuje
7. Claude uruchamia testy
8. reviewer sprawdza zmianę

Claude nie jest źródłem prawdy.

---

## Rola ChatGPT

ChatGPT pomaga w:

- planowaniu
- diagnozie
- porządkowaniu tasków
- przygotowaniu zadań dla Claude
- sprawdzaniu planów Claude
- review wyników
- aktualizacji dokumentacji

ChatGPT również nie jest źródłem prawdy.

---

## Reviewer

Reviewer ma szukać problemów.

Nie ma tylko pisać:

`wygląda dobrze`

Powinien sprawdzać:

- błędy
- regresje
- złe założenia
- niepotrzebne zmiany
- ryzyko dla danych
- ryzyko dla pricingu
- bezpieczeństwo

---

## Czego nie robić

Nie robimy:

- „napraw wszystko”
- „przepisz cały system”
- kilku dużych modułów naraz
- zmian bez testu
- zmian na podstawie pamięci z czatu
- zgadywania brakujących danych
- rozszerzania zakresu bez zgody

---

## Koniec większej sesji

Na końcu zapisujemy:

- co zrobiono
- co działa
- co nie działa
- co zostało sprawdzone
- jakie jest ryzyko
- jaki jest następny krok

Jeżeli zmienił się stan projektu,
aktualizujemy odpowiednie docs.

---

## Ważna zasada

Czat służy do prowadzenia pracy.

Nie jest trwałym źródłem prawdy o projekcie.

Ważne ustalenia muszą trafić do:

- kodu
- docs
- schematu bazy
- aktywnych danych systemu