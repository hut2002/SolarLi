# 02_PROJECT_RULES

## Zasada 1 — źródła prawdy

Źródłem prawdy są:

- aktualny kod w repo
- schema aktualnej bazy
- aktywne tabele robocze
- aktualne docs projektu

Nie są źródłem prawdy:

- pamięć z czatów
- stare testowe payloady
- stare backupy kodu
- stare wyniki testów
- luźne ustalenia niezapisane w docs lub kodzie

---

## Zasada 2 — bezpieczeństwo

- prawdziwy `config.php` nie trafia do repo
- prawdziwy `config.env` nie trafia do repo
- do repo trafia tylko konfiguracja przykładowa
- sekrety nie trafiają do chatu
- sekrety nie trafiają do commitów
- logi i pliki state nie trafiają do repo

Claude Code nie może samodzielnie:

- robić deployu produkcyjnego
- zmieniać produkcyjnej bazy
- robić `git push`
- wykonywać niebezpiecznych operacji Git
- ujawniać sekretów

---

## Zasada 3 — małe kroki

Każdy task ma być:

- mały
- jasno opisany
- testowalny
- możliwy do sprawdzenia

Nie robimy dużych zmian naraz.

---

## Zasada 4 — najpierw diagnoza

Kolejność pracy:

1. sprawdzić stan
2. znaleźć problem
3. przygotować plan
4. ocenić ryzyko
5. dopiero wtedy zmienić kod
6. wykonać test
7. sprawdzić wynik

Nie naprawiamy problemu na podstawie zgadywania.

---

## Zasada 5 — brak zgadywania danych

Nie wolno zgadywać:

- `parameter_id`
- `value_id`
- ID produktów
- ID wariantów
- mapowań
- danych z bazy
- odpowiedzi API
- wartości cenowych
- wymaganych parametrów

Jeżeli danych brakuje:

1. wskazać czego brakuje
2. wskazać skąd to pobrać
3. pobrać lub poprosić o dane
4. dopiero wtedy przygotować rozwiązanie

---

## Zasada 6 — brak rozszerzania zakresu

Jeżeli task dotyczy jednego problemu,
nie wolno przy okazji przebudowywać innych modułów.

Każda większa zmiana zakresu wymaga osobnej decyzji.

---

## Zasada 7 — generator v2

Generator Allegro v2:

- zostaje w repo
- może służyć jako referencja
- może służyć do porównania zachowania
- nie jest już kierunkiem dalszego rozwoju

Nie dokładamy do v2 kolejnych dużych mechanizmów,
jeżeli nie jest to konieczne do usunięcia krytycznego błędu.

Nie robimy dużego refactoru v2.

---

## Zasada 8 — generator v3

Generator v3 powstaje później.

Najpierw muszą być stabilne fundamenty:

- dane Shoper RAW
- reconciliation
- `products`
- `product_attributes`
- pricing
- wymagania Allegro
- compliance
- shipping

Dopiero potem składamy pełny generator v3.

---

## Zasada 9 — brak regresji

Każda zmiana musi sprawdzać,
czy nie psuje działających części systemu.

Jeżeli zmiana dotyczy danych źródłowych,
trzeba sprawdzić wpływ na:

- `products`
- pricing
- stock
- zdjęcia
- `product_attributes`
- oferty

Jeżeli zmiana dotyczy Allegro,
trzeba sprawdzić działające kategorie kontrolne.

---

## Zasada 10 — zmiany bazy

Zmiana schematu bazy wymaga wcześniej:

- opisu problemu
- powodu zmiany
- zakresu
- ryzyka
- planu migracji
- planu testu

Nie zmieniamy schematu przy okazji innego taska.

---

## Zasada 11 — praca z Claude Code

Claude Code jest wykonawcą technicznym.

Nie jest źródłem prawdy.

Przed większym taskiem powinien:

1. przeczytać odpowiednie docs
2. sprawdzić aktualny kod
3. sprawdzić aktualny stan repo
4. przygotować analizę
5. przygotować plan
6. wskazać ryzyka

Przy większych zmianach najpierw review planu,
dopiero potem implementacja.

---

## Zasada 12 — review

Większe zmiany powinny być sprawdzone przez osobnego reviewera.

Reviewer nie powinien tylko potwierdzać rozwiązania.

Ma szukać:

- błędów
- regresji
- złych założeń
- niepotrzebnego skomplikowania
- problemów z danymi
- problemów bezpieczeństwa

---

## Zasada 13 — standard commitów

Commit ma być krótki i jasny.

Przykłady:

- `fix: reconcile removed shoper stocks`
- `fix: ignore stale shoper images`
- `docs: refresh current project state`

Jeden commit powinien dotyczyć jednego logicznego zakresu.

---

## Zasada 14 — aktualizacja docs

Po większej zmianie aktualizujemy odpowiednie docs.

Najczęściej:

- `00_CURRENT_STATE.md`
- `06_BACKLOG_NOW.md`

Jeżeli zmienia się architektura:

- `01_ARCHITECTURE.md`
- `09_V3_DATA_ARCHITECTURE.md`

Jeżeli zmieniają się zasady pracy:

- `02_PROJECT_RULES.md`
- `07_OPERATOR_MANUAL.md`

Jeżeli zmienia się stan kategorii:

- `04_CATEGORY_STATUS.md`

---

## Zasada 15 — każda większa zmiana musi mieć

- zakres
- problem
- plan
- ryzyko
- sposób testu
- wynik testu

Nie robimy zmian, których później nie umiemy sprawdzić.