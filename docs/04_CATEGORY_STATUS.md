\# 04\_CATEGORY\_STATUS



\## Cel

To jest aktualna mapa statusu kategorii Allegro.



\---



\## Kategoria `121600`



\### Status

Technicznie odblokowana / działająca referencyjnie.



\### Co działa

\- podstawowy payload

\- krytyczne parametry

\- flow draft create

\- checkpoint referencyjny



\### Ryzyka

\- nadal zależna od hardcoded rules w generatorze v2

\- jeszcze nie jest częścią modularnego v3



\### Uwagi

To jest jedna z kategorii kontrolnych przy każdej zmianie generatora.



\---



\## Kategoria `322024`



\### Status

Regresja / niestabilna.



\### Problem

Parametry słownikowe są niepełne lub rozjechane, szczególnie:

\- Stan

\- Rodzaj

\- częściowo Marka



\### Cel

Przywrócić działanie minimalną zmianą bez naruszania `121600` i `46107`.



\### Ryzyka

\- niespójna obsługa słowników

\- słabszy zestaw fallbacków niż w `121600`

\- duże ryzyko regresji, jeśli zakres zmiany będzie za szeroki



\### Uwagi

To jest obecnie najwyższy priorytet techniczny w generatorze v2.



\---



\## Kategoria `46107`



\### Status

Technicznie odblokowana przy wsparciu manual attributes.



\### Co działa

\- ręczne pola per produkt / kategoria

\- EAN

\- napięcie pracy

\- prąd znamionowy

\- IP

\- kind\_value\_id

\- brand\_value\_id



\### Ryzyka

\- mocne uzależnienie od danych ręcznych

\- nie jest jeszcze wzorcem pełnej automatyzacji



\### Uwagi

To jest dobra kategoria kontrolna dla trudniejszych przypadków.



\---



\## Szablon dla kolejnej kategorii



\## Kategoria `ID`



\### Status

Nowa / analiza / test / działa / regresja



\### Co działa

\- ...



\### Problem

\- ...



\### Ryzyka

\- ...



\### Uwagi

\- ...

