\# 02\_PROJECT\_RULES



\## Zasada 1 — źródło prawdy

Źródłem prawdy są:

\- kod w repo

\- schema bazy

\- aktywne tabele robocze

\- docs w tym katalogu



Nie są źródłem prawdy:

\- pamięć z rozmów

\- pojedyncze testowe payloady

\- stare eksperymenty

\- luźne ustalenia nie zapisane w docs lub kodzie



\## Zasada 2 — bezpieczeństwo

\- prawdziwy `config.php` nie trafia do repo

\- prawdziwy `config.env` nie trafia do repo

\- do repo trafia tylko `config.example.php`

\- sekrety nigdy nie są wklejane do chatu ani commita

\- logi i pliki state nie trafiają do repo



\## Zasada 3 — małe kroki

Nie robimy dużych niekontrolowanych refactorów.

Każdy task powinien być:

\- mały

\- ograniczony

\- testowalny

\- opisany



\## Zasada 4 — najpierw stabilizacja, potem rozwój

Kolejność:

1\. naprawa regresji

2\. checkpoint

3\. dopiero potem nowe funkcje

4\. dopiero potem większy refactor



\## Zasada 5 — brak ukrytego rozszerzania zakresu

Jeśli task dotyczy jednej kategorii lub jednej funkcji, nie wolno przy okazji przepisywać innych modułów.



\## Zasada 6 — brak regresji dla działających kategorii

Każda zmiana w generatorze musi sprawdzać:

\- `121600`

\- `322024`

\- `46107`

lub inny aktualny zestaw kontrolny



\## Zasada 7 — v2 to referencja, v3 to kontrolowany refactor

Nie wyrzucamy od razu v2.

Najpierw stabilizujemy v2.

Potem wydzielamy moduły do v3.

Dopiero potem przepinamy kolejne elementy.



\## Zasada 8 — standard commitów

Commit ma być krótki i jasny.

Przykłady:

\- `fix: restore 322024 parameter resolution`

\- `refactor: extract pricing resolver from generator v2`

\- `docs: add operator manual and category status`



\## Zasada 9 — aktualizacja docs

Po każdej większej sesji aktualizujemy:

\- `00\_CURRENT\_STATE.md`

\- `06\_BACKLOG\_NOW.md`



Po zmianie stanu kategorii aktualizujemy:

\- `04\_CATEGORY\_STATUS.md`



\## Zasada 10 — żadnych tajnych zmian

Każda większa zmiana musi być opisana:

\- co zmieniono

\- dlaczego

\- ryzyko

\- jak sprawdzić

