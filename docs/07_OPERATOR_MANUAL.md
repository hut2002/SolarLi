# 07_OPERATOR_MANUAL

## Cel

To jest prosta instrukcja codziennej pracy nad Solarli.

Najważniejsza zasada:

**jeden cel na jedną sesję.**

Nie robimy kilku dużych tematów naraz.

---

## Co sprawdzam przed rozpoczęciem pracy

Zawsze najpierw:

1. `docs/00_CURRENT_STATE.md`
2. `docs/06_BACKLOG_NOW.md`
3. odpowiedni dokument dla modułu
4. aktualny kod w repo

Jeżeli coś w docs nie zgadza się z aktualnym kodem lub bazą,
najpierw wyjaśniamy różnicę.

---

## Enforcement Layer 1 — instalacja po świeżym klonie

Hooki Gita **nie instalują się same**. Źródło jest w repo, ale kopia
wykonawcza żyje w katalogu `.git/hooks`, którego Git nie wersjonuje.

Po świeżym klonie oraz po utracie katalogu Gita:

```
sh scripts/githooks/install_hooks.sh
sh scripts/githooks/install_hooks.sh --verify
```

Pierwsze polecenie kopiuje hooki do wspólnego katalogu `.git/hooks`, drugie
sprawdza bajt w bajt, że kopia wykonawcza zgadza się ze źródłem. Kod wyjścia
`0` oznacza zgodność, `1` rozjazd albo odmowę, `2` błąd techniczny.

Jedna instalacja obowiązuje we **wszystkich worktree** tego repozytorium,
bo dzielą jeden katalog Gita.

**Samo istnienie źródła w repo NIE oznacza aktywnej ochrony.** Dopóki nikt nie
uruchomi instalatora, świeży klon pracuje bez tej bramki, a `--verify` niczego
nie pilnuje — wykrywa rozjazd tylko wtedy, gdy zostanie wywołany.

Zakres ochrony i jej granice: `docs/00_CURRENT_STATE.md`, sekcja
`E. Enforcement lokalny — Layer 1`.

---

## Główne role

### ChatGPT

Używam do:

- planowania
- porządkowania tasków
- analizy problemów
- decyzji architektonicznych
- przygotowania tasków dla Claude
- review wyników Claude
- aktualizacji docs

ChatGPT nie jest źródłem prawdy.

---

### Claude Code

Claude Code jest głównym wykonawcą technicznym.

Używam go do:

- czytania repo
- analizy kodu
- zmian kodu
- tworzenia testów
- lintowania
- sprawdzania `git diff`
- małych refactorów

Claude ma pracować według `CLAUDE.md`.

---

### Reviewer

Reviewer ma sprawdzać pracę Claude.

Nie ma tylko potwierdzać, że wszystko jest dobrze.

Ma szukać:

- błędów
- regresji
- złych założeń
- niepotrzebnych zmian
- ryzyka dla danych
- ryzyka dla pricingu
- problemów bezpieczeństwa

---

## Jak zaczynam task

Każdy większy task zaczynam od:

### 1. Stan

Co mamy teraz?

### 2. Problem

Co dokładnie nie działa?

### 3. Plan

Co chcemy zmienić?

### 4. Test

Jak sprawdzimy, że działa?

Dopiero potem zmieniamy kod.

---

## Jak zlecam task Claude

Task dla Claude powinien zawierać:

1. kontekst
2. dokładny cel
3. pliki lub moduł
4. czego nie wolno ruszać
5. ryzyko
6. sposób testu
7. definition of done

Nie dajemy tasków typu:

`napraw cały system`

albo:

`zrób całe v3`

---

## Większe zmiany

Przy większej zmianie pracujemy tak:

1. Claude robi analizę
2. Claude proponuje plan
3. plan jest sprawdzany
4. dopiero potem Claude zmienia kod
5. Claude robi test
6. reviewer sprawdza zmianę
7. człowiek zatwierdza wynik

---

## Małe zmiany

Przy małym i bezpiecznym tasku Claude może:

- zrobić zmianę lokalnie
- uruchomić test
- pokazać diff
- opisać wynik

Ale nadal nie może sam robić ryzykownych operacji.

---

## Baza danych

Na początku Claude powinien mieć tylko:

**read-only dostęp do testowej bazy**

Może:

- robić `SELECT`
- sprawdzać dane
- analizować tabele
- sprawdzać logi

Nie może sam:

- robić `INSERT`
- robić `UPDATE`
- robić `DELETE`
- zmieniać schematu
- pracować na produkcyjnej bazie

Zmiany bazy wymagają osobnej zgody.

---

## Git

Claude może:

- `git status`
- `git diff`
- `git log`
- sprawdzać branch
- przygotowywać zmiany lokalnie

Bez zgody nie może:

- `git push`
- force push
- resetować historii
- kasować branchy
- wykonywać dużych operacji Git

---

## Deploy

Claude nie robi sam produkcyjnego deployu.

Na początku:

- zmiany powstają lokalnie
- testujemy je
- sprawdzamy diff
- człowiek decyduje o deployu

Deploy pozostaje kontrolowany ręcznie.

---

## Sekrety

Claude nie powinien:

- drukować sekretów
- kopiować sekretów do odpowiedzi
- dodawać sekretów do repo
- commitować `config.php`
- commitować `config.env`

Jeżeli podczas pracy znajdzie sekret,
nie powinien go pokazywać.

---

## Agenci

Na start planujemy trzy role:

### Implementer

Wykonuje konkretny task.

### Code Reviewer

Sprawdza kod i regresje.

### DB Reviewer

Sprawdza wpływ zmiany na:

- RAW
- `products`
- stock
- pricing
- zdjęcia
- integralność danych

Później można dodać kolejne role.

---

## Claude Council

`claude-council` może być używany przy większych decyzjach.

Przykłady:

- wybór architektury
- zmiana modelu danych
- większy refactor
- wybór między kilkoma rozwiązaniami

Nie trzeba go używać do każdego małego patcha.

---

## Jak kończę task

Po większym tasku zawsze zapisuję:

- co zmieniono
- co działa
- co nie działa
- wynik testu
- ryzyko
- następny krok

Jeżeli zmienił się stan projektu,
aktualizuję odpowiednie docs.

---

## Jak aktualizuję docs

Najczęściej:

- `00_CURRENT_STATE.md`
- `06_BACKLOG_NOW.md`

Jeżeli zmieniła się architektura:

- `01_ARCHITECTURE.md`
- `09_V3_DATA_ARCHITECTURE.md`

Jeżeli zmieniły się zasady pracy:

- `02_PROJECT_RULES.md`
- `07_OPERATOR_MANUAL.md`

Jeżeli zmienił się stan kategorii Allegro:

- `04_CATEGORY_STATUS.md`

---

## Reguła awaryjna

Jeżeli zaczyna robić się chaos:

1. zatrzymujemy kodowanie
2. sprawdzamy aktualny stan
3. wybieramy jeden problem
4. ustalamy jeden następny krok
5. dopiero potem wracamy do pracy

---

## Aktualna kolejność przygotowania Claude Code

1. uporządkować docs
2. przygotować `CLAUDE.md`
3. ustawić permissions
4. przygotować read-only dostęp do testowej bazy
5. przygotować agentów i reviewerów
6. sprawdzić `claude-council`
7. dopiero potem dać Claude większy task techniczny

---

## Aktualny pierwszy duży task dla Claude

Po przygotowaniu środowiska:

**Shoper full-sync reconciliation**

Najpierw:

- analiza
- plan
- review

Dopiero potem:

- implementacja
- test