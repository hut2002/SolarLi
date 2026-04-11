\# 03\_CHAT\_RULES



\## Cel

Ten dokument określa, jak prowadzić czaty w projekcie Solarli, żeby nie gubić kontekstu.



\## Zasada główna

Jeden czat = jeden moduł albo jeden cel.



\## Typy czatów



\### 00 — zarządzanie projektem

Przykład:

\- `00 CTO / Current State`

\- `00 Repo / Cleanup / Security`



\### 10 — generator Allegro v2

Przykład:

\- `10 Allegro V2 / Stabilizacja 322024`



\### 20 — generator v3

Przykład:

\- `20 V3 / Architektura`

\- `21 V3 / PricingResolver`

\- `22 V3 / CategoryRuleResolver`



\### 30 — compliance / producenci / GSPR



\### 40 — shipping / cenniki / profile



\### 50 — orders / Woo / flow zamówień



\## Kiedy zostać w tym samym czacie

Zostajesz w tym samym czacie, jeśli:

\- nadal pracujesz nad tym samym modułem

\- nadal masz ten sam cel

\- nie zmienia się definition of done

\- nie wchodzisz w nowy obszar systemu



\## Kiedy otworzyć nowy czat

Otwórz nowy czat, jeśli:

\- zmienia się moduł

\- zmienia się cel

\- zmienia się zakres plików

\- poprzedni czat jest już zaśmiecony debugiem

\- potrzebujesz nowego briefu startowego



\## Format pracy w czacie

Każdy ważny task powinien mieć:

1\. kontekst

2\. cel

3\. zakres

4\. czego nie ruszać

5\. wynik końcowy

6\. sposób weryfikacji



\## Czego nie robić

\- nie mieszaj kilku modułów w jednym czacie

\- nie wrzucaj do jednego czatu repo cleanup, generatora i shippingu naraz

\- nie rób “napraw wszystko”

\- nie opieraj się na pamięci z innego czatu



\## Obowiązkowy koniec większej sesji

Na końcu sesji trzeba zapisać:

\- co zmieniono

\- co działa

\- co dalej

\- co jest ryzykiem


## Zasada brakujących danych

Jeśli chat nie ma kompletu danych potrzebnych do wdrożenia, nie może zgadywać brakujących wartości.

Dotyczy to szczególnie:
- `parameter_id`
- `value_id`
- mapowań słowników
- danych z bazy
- danych z logów
- danych z API
- rzeczy, które nie wynikają jednoznacznie z kodu

W takiej sytuacji chat ma:
1. napisać, czego dokładnie mu brakuje
2. wskazać, skąd to pobrać
3. podać konkretne zapytanie SQL, log lub miejsce w kodzie
4. dopiero po uzupełnieniu danych podać finalny patch


I zaktualizować odpowiednie docs.

