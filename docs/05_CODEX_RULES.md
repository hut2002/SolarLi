\# 05\_CODEX\_RULES



\## Rola Codex

Codex jest wykonawcą ograniczonych tasków.

Nie jest źródłem prawdy.

Nie jest menedżerem projektu.

Nie dostaje otwartych poleceń typu “ogarnij cały generator”.



\## Jakie taski dostaje Codex

Dobre taski:

\- jedna funkcja

\- jedna kategoria

\- jeden resolver

\- jeden lock / logger / helper

\- jeden mały refactor

\- jeden test diagnostyczny



\## Jakich tasków Codex nie dostaje

Złe taski:

\- “przepisz cały generator”

\- “zrób v3”

\- “napraw wszystko”

\- “ogarnij architekturę całego projektu”

\- “zrób shipping, compliance i orders naraz”



\## Czego Codex nie rusza bez zgody

\- schema bazy

\- globalna logika cen

\- logika pakietów < 1 PLN

\- create/update flow ofert Allegro

\- config i sekrety

\- wiele modułów jednocześnie

\- szeroki refactor bez checkpointu



\## Definition of done

Task jest skończony tylko wtedy, gdy:

\- zakres jest zgodny z briefem

\- nie ma syntax error

\- opisano co zmieniono

\- opisano ryzyko

\- podano sposób weryfikacji

\- jeśli task dotyczy kategorii, wskazano produkt testowy i oczekiwany wynik



\## Checklista przed akceptacją zmiany

\- czy zakres się nie rozszerzył?

\- czy nie ruszono innych kategorii bez potrzeby?

\- czy nie zmieniono create/update flow bez zgody?

\- czy logger nadal działa?

\- czy lock nadal działa?

\- czy wiadomo jakie pliki były wejściem i wyjściem taska?

\- czy wiadomo jak sprawdzić wynik?



\## Format taska dla Codex

Każdy task dla Codex powinien mieć:

1\. kontekst

2\. cel

3\. dokładny zakres

4\. czego nie wolno ruszać

5\. definition of done

6\. komendy / sposób sprawdzenia



\## Zasada

Codex ma pomagać skalować pracę.

Nie może wprowadzać ukrytego chaosu.

