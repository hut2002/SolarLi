\# 07\_OPERATOR\_MANUAL



\## Cel

To jest instrukcja codziennej obsługi projektu Solarli tak, żeby nie gubić się w pracy.



\## Zasada główna

Jedna sesja = jeden główny cel.



Nie wolno robić naraz:

\- repo cleanup

\- generator

\- shipping

\- orders

\- compliance



\## Co otwieram przed każdą sesją

Zawsze najpierw otwieram:

1\. `docs/00\_CURRENT\_STATE.md`

2\. `docs/06\_BACKLOG\_NOW.md`

3\. odpowiedni czat projektu GPT



Jeśli pracuję nad kategorią Allegro, otwieram też:

4\. `docs/04\_CATEGORY\_STATUS.md`



\## Jak wybieram model



\### GPT-5.4 Pro

Używam do:

\- tworzenia fundamentów

\- projektowania architektury

\- instrukcji projektu

\- trudnych decyzji o refactorze



\### GPT-5.4 Thinking

Używam do:

\- codziennej pracy managera

\- planowania tasków

\- analizy bieżącego stanu

\- aktualizacji dokumentacji



\### Codex

Używam do:

\- małych tasków wykonawczych

\- zmian w jednym module

\- zmian w jednej funkcji

\- zmian w jednej kategorii

\- ograniczonych refactorów



\## Jak zaczynam sesję

1\. czytam `00\_CURRENT\_STATE.md`

2\. czytam `06\_BACKLOG\_NOW.md`

3\. wybieram jeden konkretny task

4\. otwieram właściwy czat albo korzystam z istniejącego

5\. formułuję cel w 1 zdaniu



Przykład:

\- dziś naprawiam `322024`

\- dziś porządkuję repo

\- dziś aktualizuję docs

\- dziś planuję v3 pricing



\## Kiedy otwieram nowy czat

Nowy czat otwieram, gdy:

\- zmienia się moduł

\- zmienia się cel

\- poprzedni czat jest zaśmiecony debugiem

\- potrzebuję nowego briefu startowego



\## Jak zlecam task do Codex

Każdy task musi zawierać:

1\. kontekst

2\. cel

3\. zakres

4\. czego nie ruszać

5\. definition of done

6\. sposób weryfikacji



Nie daję Codexowi zadań szerokich.



\## Co robię po każdej większej sesji

Zawsze zapisuję:

\- co zrobiłem

\- co działa

\- co nie działa

\- co jest następnym krokiem

\- jakie jest ryzyko



I aktualizuję:

\- `00\_CURRENT\_STATE.md`

\- `06\_BACKLOG\_NOW.md`



Jeśli zmienił się stan kategorii:

\- `04\_CATEGORY\_STATUS.md`



\## Kiedy aktualizuję docs



\### Często

\- `00\_CURRENT\_STATE.md`

\- `06\_BACKLOG\_NOW.md`



\### Po zmianie stanu kategorii

\- `04\_CATEGORY\_STATUS.md`



\### Rzadko

\- `01\_ARCHITECTURE.md`

\- `02\_PROJECT\_RULES.md`

\- `03\_CHAT\_RULES.md`

\- `05\_CODEX\_RULES.md`



\## Jak wygląda dobry dzień pracy

1\. sprawdzam current state

2\. wybieram 1 task

3\. robię task

4\. weryfikuję wynik

5\. aktualizuję docs

6\. kończę sesję z jasnym następnym krokiem



\## Jak wygląda zły dzień pracy

\- 5 tematów naraz

\- kilka czatów bez celu

\- brak aktualizacji docs

\- brak checkpointu

\- zmiany bez opisania ryzyka



\## Reguła awaryjna

Jeśli czuję chaos:

1\. zatrzymuję kodowanie

2\. aktualizuję `00\_CURRENT\_STATE.md`

3\. aktualizuję `06\_BACKLOG\_NOW.md`

4\. otwieram nowy czat tylko do uporządkowania stanu



\## Reguła samodzielności

Najpierw sprawdzam:

\- current state

\- backlog

\- category status

\- operator manual



Dopiero potem pytam dalej.

Celem jest samodzielne prowadzenie projektu z pomocą AI, a nie zależność od jednego czatu.

