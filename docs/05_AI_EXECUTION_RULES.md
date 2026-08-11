# 05_AI_EXECUTION_RULES

## Cel

Ten dokument określa zasady pracy AI przy kodzie Solarli.

Głównym wykonawcą technicznym jest Claude Code.

ChatGPT pomaga planować i sprawdzać pracę.

---

## Claude Code

Claude Code może:

- czytać kod
- czytać docs
- analizować repo
- zmieniać kod lokalnie
- tworzyć testy
- uruchamiać lint
- sprawdzać `git diff`
- sprawdzać `git status`
- analizować testową bazę w trybie read-only

Claude Code nie jest źródłem prawdy.

---

## Przed większą zmianą

Claude najpierw:

1. czyta odpowiednie docs
2. sprawdza aktualny kod
3. sprawdza stan repo
4. opisuje problem
5. proponuje plan
6. opisuje ryzyko

Dopiero po zatwierdzeniu planu może implementować większą zmianę.

---

## Małe taski

Claude może samodzielnie wykonywać małe i bezpieczne taski.

Przykłady:

- poprawa jednej funkcji
- mały bug
- dodanie testu
- poprawa logowania
- mały refactor
- aktualizacja docs

Task nadal musi mieć jasny zakres i test.

---

## Duże taski

Claude nie powinien od razu implementować:

- dużego refactoru
- zmian wielu modułów
- zmian schematu bazy
- zmian pricingu całego systemu
- zmian lifecycle ofert
- dużych zmian synchronizacji danych

Najpierw analiza i plan.

---

## Baza danych

Na początku Claude dostaje tylko dostęp:

**read-only do testowej bazy**

Może wykonywać:

- `SELECT`
- sprawdzanie danych
- analizę tabel
- analizę logów

Bez zgody nie może wykonywać:

- `INSERT`
- `UPDATE`
- `DELETE`
- `ALTER`
- `DROP`
- migracji

Nie dostaje dostępu do produkcyjnej bazy.

---

## Git

Claude może:

- `git status`
- `git diff`
- `git log`
- pracować na aktualnym branchu
- przygotować lokalne zmiany

Bez zgody nie może:

- `git push`
- force push
- kasować branchy
- robić destrukcyjnego resetu
- zmieniać historii Git

---

## Deploy

Claude nie robi sam produkcyjnego deployu.

Na początku:

1. Claude przygotowuje zmianę
2. uruchamia test
3. pokazuje wynik
4. reviewer sprawdza zmianę
5. człowiek podejmuje decyzję o deployu

---

## Sekrety

Claude nie może:

- wypisywać sekretów
- kopiować sekretów do odpowiedzi
- commitować sekretów
- zmieniać `config.php` bez zgody
- zmieniać `config.env` bez zgody

Jeżeli znajdzie sekret,
nie powinien go wyświetlać.

---

## Brak zgadywania

Claude nie może zgadywać:

- ID
- `parameter_id`
- `value_id`
- mapowań
- danych API
- danych z bazy
- cen
- wymaganych parametrów

Jeżeli brakuje danych,
ma najpierw powiedzieć czego brakuje.

---

## Implementer

Implementer wykonuje konkretny task.

Ma:

- trzymać się zakresu
- robić małe zmiany
- uruchomić test
- pokazać wynik
- wskazać ryzyko

Nie powinien sam zatwierdzać swojej pracy.

---

## Code Reviewer

Code Reviewer sprawdza zmianę po implementacji.

Ma szukać:

- błędów
- regresji
- niepotrzebnych zmian
- złych założeń
- problemów z utrzymaniem kodu
- problemów bezpieczeństwa

Reviewer ma być krytyczny.

---

## DB Reviewer

DB Reviewer sprawdza wpływ zmiany na dane.

Szczególnie:

- Shoper RAW
- `products`
- pricing
- stock
- zdjęcia
- `product_attributes`
- spójność danych

Przy zmianach synchronizacji danych DB Reviewer jest obowiązkowy.

---

## Claude Council

Claude Council może być używany przy większych decyzjach.

Przykłady:

- wybór architektury
- zmiana modelu danych
- duży refactor
- wybór między dwoma rozwiązaniami

Nie używamy go do każdego małego taska.

Claude Council nie zastępuje Code Review.

---

## Definition of Done

Task jest skończony, gdy:

- zakres został wykonany
- nie rozszerzono taska bez zgody
- kod przechodzi podstawowe testy
- nie ma błędów składni
- wynik został sprawdzony
- opisano ryzyko
- reviewer nie znalazł blokującego problemu
- wiadomo, jak sprawdzić zmianę po wdrożeniu

---

## Ważna zasada

AI może mieć dużą samodzielność w bezpiecznym środowisku lokalnym.

Ryzykowne działania nadal wymagają decyzji człowieka.