# Solarli

Solarli to integrator sprzedażowy oparty o PHP + MySQL.

## Obecny zakres projektu

Aktualny rdzeń systemu:

- import danych z Shopera do lokalnych tabel `src_shoper_*`
- budowa lokalnego katalogu `products`
- enrich części atrybutów do `product_attributes`
- pobieranie parametrów kategorii Allegro do `alg_category_parameters`
- generowanie lokalnego modelu oferty Allegro i zapis do `alg_offers`
- techniczne testy draftów Allegro sandbox

## Aktualny priorytet

1. ustabilizować generator ofert Allegro v2
2. naprawić regresję kategorii `322024`
3. zachować działanie kategorii `121600` i `46107`
4. dopiero potem rozpocząć kontrolowany refactor do generatora v3

## Struktura katalogów

- `cron/` — skrypty cykliczne / produkcyjne
- `lib/` — klasy wspólne
- `docs/` — dokumentacja operacyjna i projektowa
- `database/` — schema i pliki związane z bazą
- `scripts/` — ręczne narzędzia pomocnicze
- `tests/` — testy ręczne / eksperymenty

## Zasady bezpieczeństwa

- prawdziwy `config.php` nie trafia do repo
- prawdziwe sekrety nie trafiają do repo
- do repo trafia tylko `config.example.php`
- logi, locki i pliki state nie trafiają do repo

## Dokumentacja projektu

Najważniejsze pliki w `docs/`:

- `00_CURRENT_STATE.md`
- `01_ARCHITECTURE.md`
- `02_PROJECT_RULES.md`
- `03_CHAT_RULES.md`
- `04_CATEGORY_STATUS.md`
- `05_CODEX_RULES.md`
- `06_BACKLOG_NOW.md`
- `07_OPERATOR_MANUAL.md`
- `08_PRODUCT_REQUIREMENTS.md`

## Workflow

1. najpierw diagnoza i plan
2. potem mały, ograniczony task
3. potem weryfikacja
4. potem aktualizacja docs

## Status

Projekt jest na etapie stabilizacji i profesjonalizacji.

To nie jest jeszcze finalna wersja produkcyjna.

Najbardziej rozwijany moduł to `allegro_generate_offer_v2.php`.