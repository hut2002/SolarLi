# 10_AI_OPERATING_SYSTEM_ROADMAP

**Status:** DRAFT v0.8 — do review przed importem do canonical
**Purpose:** Nadrzędny plan budowy Solarli AI Operating System — agenci, automatyzacja, kontrola jakości, pamięć, wiele modeli, działy biznesowe i bezpieczna praca nocna.  
**Important:** Ten dokument opisuje **docelową architekturę i kierunek rozwoju**. Nie zastępuje źródeł prawdy: kodu, Git state, schematu DB, aktualnych canonical docs, aktywnych tabel i zweryfikowanego runtime.

> **Zmiana v0.8:** zachowano stałą topologię `SolarLi` / `SolarLi-*`, poprawiono zbyt mocne założenie v0.7 o konieczności zewnętrznego branch-independent bootstrapu, zapisano spójność control plane przez lifecycle workerów tworzonych z aktualnego approved canonical/base + wspólny Git common-dir + stale-base guard, oraz dodano zasadę `TRUTH OVER AGREEMENT / CHALLENGE MODE`.

---

# 1. Cel końcowy

Zbudować system, w którym operator określa **co chce osiągnąć**, a kontrolowany system AI organizuje **jak to wykonać**.

Docelowy model:

```text
OPERATOR
   ↓
podaje cele / taski
   ↓
CONTROL ROOM / CHIEF COORDINATOR
   ↓
dekompozycja + kolejność + ownership
   ↓
WORKERY / RESEARCHERZY / REVIEWERZY
   ↓
test → review → fix → review
   ↓
HARD CONTROL PLANE
   ↓
gotowe task branche / dowody / raport
   ↓
OPERATOR zatwierdza tylko prawdziwe HUMAN_GATE
```

Najważniejsze priorytety:

1. poprawność,
2. brak regresji,
3. brak nieautoryzowanych działań,
4. trzymanie scope,
5. bezpieczna równoległość,
6. minimalna liczba pytań do operatora,
7. mierzalne dowody,
8. rozsądny koszt i brak vendor-sprawl.

---

# 2. Najważniejsza wizja — NIGHT SHIFT

Docelowo operator może wieczorem przekazać kilka lub kilkanaście celów i odejść od komputera.

Przykład:

```text
22:00

Operator daje 10 tasków
        ↓
Chief Coordinator
        ↓
analiza zależności
        ↓
task registry + ownership
        ↓
izolowane worktree / task branche
        ↓
równoległa praca
        ↓
testy
        ↓
review council
        ↓
autonomiczne poprawki
        ↓
gotowe task branche / evidence

08:00

7  READY
1  BLOCKED — brak danych
1  HUMAN_GATE — potrzebna decyzja operatora
1  FAIL — root cause zapisany
```

Operator **nie powinien wracać do kilkudziesięciu pytań typu „czy mogę kontynuować?”**.

---

# 3. Zasada nadrzędna

Żaden model AI nie jest najwyższą władzą.

Hierarchia:

1. polityka operatora zapisana w kodzie / regułach,
2. deterministic guards / Git / CI / locks / gates,
3. źródła prawdy projektu,
4. koordynator i reviewerzy AI,
5. pomocnicza pamięć,
6. operator przy rzeczywistych HUMAN_GATE.

AI może doradzać i wykonywać, ale nie może samodzielnie omijać twardych bramek.


## 3A. TRUTH OVER AGREEMENT / CHALLENGE MODE

Solarli optymalizuje odpowiedzi pod **prawdę i dowód**, nie pod zgodę z operatorem ani z innym modelem.

Jeżeli operator, ChatGPT, Claude albo reviewer przedstawia ważne twierdzenie, diagnozę, plan lub założenie mające wpływ na decyzję:

- traktuj je jako hipotezę do sprawdzenia, dopóki nie ma dowodu,
- wskaż status: `ZWERYFIKOWANE / WNIOSKOWANE / NIEPEWNE / SPRZECZNE Z DOWODEM`,
- przy istotnych twierdzeniach podaj ocenę `0–10` oznaczającą **siłę dowodów / pewność**, a nie poziom zgody,
- jeżeli operator się myli — powiedz to wprost i pokaż dlaczego,
- jeżeli model nie jest pewny — powiedz `NIEPEWNE / UNKNOWN` i zaproponuj sposób weryfikacji,
- jeżeli nowe repo/docs/runtime przeczą wcześniejszej odpowiedzi modelu — wcześniejsza odpowiedź zostaje wycofana,
- nie wymyślaj precyzyjnej oceny liczbowej dla banalnych wypowiedzi; skala służy decyzjom technicznym, architekturze, bezpieczeństwu i ważnym założeniom biznesowym.

Orientacyjna skala:

```text
0–2   brak podstaw albo twierdzenie sprzeczne z dowodem
3–4   słabe przesłanki
5–6   prawdopodobne, ale istotnie niezweryfikowane
7–8   mocne dowody, pozostają ograniczenia
9     bezpośrednio zweryfikowane w właściwym źródle prawdy
10    bezpośrednio i aktualnie zweryfikowane we wszystkich źródłach wymaganych dla danej decyzji
```

Skala nie zastępuje źródeł prawdy i nie może służyć do maskowania `UNKNOWN`.

---

# 4. Źródła prawdy

## Canonical

- kod w repo,
- aktualny Git state,
- schema DB,
- aktualne canonical docs,
- aktywne tabele robocze,
- zweryfikowany runtime.

## Non-canonical

- pamięć ChatGPT,
- pamięć Claude,
- stare rozmowy,
- handoffy,
- Obsidian,
- memory daemony,
- stare payloady,
- scratchpady,
- raporty tymczasowe,
- opinia pojedynczego modelu.

Pamięć ma pomagać odnaleźć prawdę, nie zastępować jej.

---

# 5. CURRENT POLICY vs TARGET POLICY

To rozróżnienie jest obowiązkowe.

## CURRENT POLICY

Dopóki aktualny `CLAUDE.md` i canonical rules mówią inaczej:

- commit wymaga HUMAN_GATE, także roboczy, WIP i checkpointowy,
- push wymaga HUMAN_GATE i jest osobną decyzją, nie łączy się ze zgodą na commit,
- merge wymaga HUMAN_GATE,
- deploy wymaga HUMAN_GATE,
- DB/API write wymaga HUMAN_GATE,
- zmiany crona/hostingu wymagają HUMAN_GATE,
- operacje destrukcyjne wymagają HUMAN_GATE.

**Current policy jest egzekwowana teraz.**

## TARGET POLICY

Po wdrożeniu pełnego control plane:

- read / grep / lint / test / review → AUTO,
- poprawki w izolowanym task worktree → AUTO,
- fix → review → fix → PASS → AUTO,
- commit na izolowanym task branchu → może być AUTO po spełnieniu gates,
- push task branch → może być policy/Gatekeeper controlled,
- integracja do canonical/main → operator lub jawnie zatwierdzona polityka,
- deploy → operator,
- destrukcyjny DB/API write → operator,
- preautoryzowany bezpieczny write → tylko po wdrożeniu One Writer + policy + audit trail.

**Target policy nie obowiązuje automatycznie tylko dlatego, że jest opisana w tym dokumencie.**

---

# 6. Docelowa macierz decyzji

| Operacja | Current | Target |
|---|---|---|
| Read / search / grep | AUTO / wg aktualnych permissions | AUTO |
| Lint / syntax / lokalne testy | AUTO / wg aktualnych permissions | AUTO |
| Review agentów | AUTO | AUTO |
| Poprawka w task worktree | AUTO w zatwierdzonym scope | AUTO |
| Commit na task branch | wg aktualnego `CLAUDE.md` | AUTO po PASS + evidence + policy |
| Push task branch | wg aktualnego `CLAUDE.md` | Gatekeeper / policy |
| Merge do canonical/main | HUMAN_GATE | HUMAN_GATE domyślnie |
| Deploy | HUMAN_GATE | HUMAN_GATE |
| DB/API write | HUMAN_GATE | One Writer + policy; ryzykowne = HUMAN_GATE |
| DDL / destructive write | HUMAN_GATE | HUMAN_GATE |
| Zmiana polityki AI | HUMAN_GATE | HUMAN_GATE |
| Instalacja zależności | HUMAN_GATE | HUMAN_GATE lub jawna policy |
| Security-sensitive action | HUMAN_GATE | deterministic guard → Gatekeeper → HUMAN |

---

# 7. Docelowa architektura

```text
                         OPERATOR
                            |
                      CONTROL ROOM
                            |
                  CHIEF COORDINATOR
                            |
          +-----------------+-----------------+
          |                 |                 |
       Worker A          Worker B         Researcher
      worktree A        worktree B        READ ONLY
          |                 |                 |
          +-----------------+-----------------+
                            |
                       REVIEW COUNCIL
          architecture / security / code / test / data
                            |
                     HARD CONTROL PLANE
        Git / hooks / registry / locks / CI / gatekeeper
                            |
                  TASK BRANCHES / INTEGRATION
                            |
                      CANONICAL / PROD
```

Warstwy poboczne:

- KNOWLEDGE — Obsidian / grounded research,
- DESIGN — Figma / design skills / components,
- RUNTIME TESTING — Playwright,
- MOBILE CONTROL — Claude Remote Control,
- PERSONAL AUTOMATION — osobny Jarvis trust-zone.

## 7A. Stała topologia worktree Solarli

To jest **decyzja docelowej architektury**, nie wniosek z nazwy aktualnego brancha.

```text
E:\Programowanie\SolarLi
    = PERSISTENT ROOT / CONTROL-ROOM WORKTREE
    = główny stabilny katalog operatora
    = właściciel wspólnego Git common-dir na tej stacji
    = docelowa ścieżka integracji / canonical

E:\Programowanie\SolarLi-<task>
    = TASK / WORKER WORKTREE
    = izolowana praca jednego taska / workera
    = może powstać i zniknąć bez zmiany roli katalogu głównego
```

Hard rules:

1. `E:\Programowanie\SolarLi` pozostaje stałym głównym worktree projektu. Nie wolno pozwolić, żeby przypadkowy worker typu `SolarLi-allegro-v2` przejął semantycznie rolę centrum tylko dlatego, że ma dziś najnowszy branch.
2. Nazwa folderu **nie dowodzi brancha ani HEAD**. Przed każdą operacją nadal obowiązuje pomiar `worktree -> branch -> HEAD -> base`.
3. **CURRENT canonical branch** zawsze wynika z aktualnego Git state + canonical docs. Ten roadmap nie może ogłosić `main` aktualnym canonical tylko dlatego, że jest to TARGET.
4. **TARGET:** po jawnej, zweryfikowanej migracji integracyjnej główny worktree `SolarLi` ma stać na `main`, a `main` ma pełnić rolę canonical branch. Dopóki aktualne canonical docs utrzymują osobną bramkę migracji (obecnie opisywaną jako G-13 / QR-I), ta bramka wygrywa.
5. Workery nie są miejscem trwałej globalnej polityki projektu. Ich branch może być stary, detached albo celowo izolowany.
6. Utworzenie workera wymaga jawnego `task_id`, approved base, brancha/worktree, scope i rejestracji zgodnie z aktywnym control plane.
7. Integracja wyników workerów wraca do kontrolowanej ścieżki integracyjnej; worker nie staje się nowym centrum projektu.

## 7B. Spójność control plane przez lifecycle workerów

Bazowym mechanizmem Solarli **nie jest zewnętrzny globalny `CLAUDE.md` ani ręczne kopiowanie polityki między branchami**.

Docelowy przepływ:

```text
PERSISTENT CONTROL ROOM
E:\Programowanie\SolarLi
        ↓
zweryfikowany CURRENT canonical / approved base
        ↓
utworzenie nowego task worktree z tego base
        ↓
worker dziedziczy wersjonowane CLAUDE.md + tooling
        ↓
wspólny Git common-dir daje wspólny registry/state
        ↓
stale-base / collision guard pilnuje, czy worker nadal może pracować
```

Hard rules:

1. Wersjonowane źródło polityki i toolingu żyje w aktualnym canonical/base, nie w przypadkowym workerze.
2. Nowy aktywny worker powstaje wyłącznie z jawnie zweryfikowanego `approved base`.
3. Worker przed pracą potwierdza wymagane policy/tooling i wspólny Git common-dir.
4. Stary albo detached worktree bez aktualnej polityki **nie jest automatycznie aktywnym workerem**. Ma zostać odświeżony, odtworzony z poprawnego base albo zablokowany jako `STALE / GAP`.
5. Stan Global Task Registry może żyć we wspólnym Git common-dir i być widoczny między workerami niezależnie od ich katalogu.
6. QR-C / stale-base guard ma docelowo uniemożliwiać kontynuację pracy z nieaktualnym base oraz wykrywać kolizje. Dopóki guard nie jest wdrożony i zweryfikowany, obowiązuje fail-closed pre-flight; roadmap nie może udawać pełnej automatyzacji.
7. Zewnętrzny/user-level bootstrap może wrócić do LAB tylko wtedy, gdy realny test pokaże przypadek, którego lifecycle `canonical -> worker` + stale-base guard nie pokrywa. Nie jest rozwiązaniem domyślnym.

**Nie wymagamy wstrzykiwania aktualnej polityki do historycznego detached worktree tylko po to, aby nazwać control plane „globalnym”. Historyczny/stary worker ma być wykryty jako nieaktualny, a nie potajemnie naprawiany warstwą poza Git.**

---

# 8. Role AI

## Claude Code

Domyślny execution engine wewnątrz repo:

- diagnoza,
- implementacja,
- testy,
- koordynacja workerów,
- worktree,
- review loop.

## Chief Coordinator

Docelowa nadrzędna sesja/rola:

- przyjmuje cele,
- rozbija je na taski,
- nadaje ownership,
- sprawdza zależności,
- blokuje kolizje,
- pilnuje reviewerów,
- zbiera evidence,
- przekazuje operatorowi tylko prawdziwe HUMAN_GATE.

## ChatGPT

Zewnętrzna warstwa:

- strategia,
- research,
- operator interface,
- przygotowywanie tasków Claude,
- kontrola scope,
- analiza raportów,
- drugi punkt widzenia.

Nie jest required single point of failure.

## Codex / drugi vendor

Opcjonalny niezależny reviewer / adversarial review.

Największa wartość:

```text
Claude PASS
+
niezależny model sprawdza założenie
```

przy taskach wysokiego ryzyka.

## Lokalne modele

Do taniej pracy pomocniczej:

- klasyfikacja,
- ekstrakcja,
- preprocessing,
- streszczenia,
- background analysis.

Nie zatwierdzają produkcyjnego write/deploy.

---

# 9. Quality Recovery — WARUNEK ZERO

Przed ciężką rozbudową AI OS musi zostać zakończony aktualny Quality Recovery.

Kolejka:

```text
QR-A
→ QR-B
→ QR-C
→ QR-D
→ QR-E
→ QR-F
→ QR-G
→ QR-H
→ QR-I GOLDEN CHECKPOINT
→ QR-J controlled nightly restart
```

Dopóki nie ma Golden Checkpoint:

- nie dokładamy ciężkich frameworków orchestration do produkcyjnego workflow,
- nie uruchamiamy autonomicznego Jarvisa,
- nie dokładamy wielu memory daemonów,
- nie robimy dużych refactorów biznesowych poza zatwierdzonym QR,
- nie przywracamy nightly bez spełnienia wymaganych gates.

**Dokładny bieżący status QR-A..QR-J należy brać z aktualnych `docs/00_CURRENT_STATE.md` i `docs/06_BACKLOG_NOW.md`, nie z tego roadmapowego pliku.**

---

# 10. Control Plane — warstwy

## Layer 1 — Git hygiene

Cel:

- wersjonowane źródło hooków,
- odtwarzalna instalacja,
- ochrona shared Git common-dir,
- testy pre-commit i pre-merge,
- fresh clone / reinstall procedure,
- dowód source == installed.

**Status dokładny należy czytać z aktualnego Quality Recovery. Nie wolno traktować lokalnie zainstalowanych hooków jako równoznacznych z zamkniętym QR-A.**

## Layer 2 — Global Task Registry

Ma zawierać:

- task_id,
- owner,
- coordinator,
- approved base,
- branch/worktree,
- declared scope,
- shared files,
- status,
- timestamps,
- dependencies,
- evidence,
- cleanup/recovery state.

## Layer 3 — Stale Base / Collision Guard

Wykrywa:

- zmieniony base,
- nieaktualne ancestry,
- dwa taski deklarujące ten sam shared file,
- zmianę pliku wspólnego poza taskiem,
- próbę integracji ze starym stanem.

## Layer 4 — One Writer Lock

Obejmuje DB/API write.

Wymagania:

- atomowe acquire,
- owner/task/worktree/timestamp,
- kontrolowane release,
- brak automatycznego przejęcia stale locka,
- osobny gate dla destrukcyjnych operacji,
- cron/nightly traktowany jako writer.

## Layer 5 — Review Enforcement

Cel:

- klasy zmian → obowiązkowi reviewerzy,
- receipt powiązany z konkretnym stanem/diffem,
- brak merge/commit/deploy bez wymaganych evidence,
- wykrywanie bypassu,
- wyższy poziom dla security/DB/deploy.

## Layer 6 — Permission Gatekeeper

Trzy poziomy:

```text
REQUEST
   ↓
1. deterministic ALLOW / DENY
   ↓ jeśli niejasne
2. AI Gatekeeper / Advisor
   ↓
ALLOW / DENY / HUMAN
   ↓ jeśli HUMAN
3. operator
```

Operator nie jest pytany o rutynowe bezpieczne działania.

## Layer 7 — CI / Golden Gate

- lint,
- unit/integration,
- regression packs,
- security checks,
- provenance,
- reviewer receipts,
- deploy gate,
- Golden Checkpoint.

---

# 11. Night Shift — szczegółowy workflow

```text
1. Operator przekazuje cele
2. Chief Coordinator nadaje task_id
3. Registry zapisuje scope / owner / base / dependencies
4. Collision Guard sprawdza konflikty
5. Każdy worker dostaje izolowany worktree
6. Worker wykonuje diagnozę i plan
7. Wymagani reviewerzy sprawdzają plan
8. Worker implementuje
9. Testy
10. Review implementacji
11. Zwykłe CHANGES REQUIRED są naprawiane automatycznie
12. Po PASS powstaje evidence
13. Task branch może zostać zapisany zgodnie z policy
14. Operator rano dostaje tylko:
    - READY
    - BLOCKED
    - HUMAN_GATE
    - FAIL z root cause
15. Integracja / deploy / destrukcyjne write pozostają za twardą bramką
```

---

## 11A. DAY MODE vs NIGHT MODE

Bezpieczeństwo i hard gates są identyczne w obu trybach. Różni się **budżet głębokości pracy**, nie poziom autoryzacji.

Zakres re-review wyznacza `.claude/skills/solarli-task/SKILL.md` §9 — targeted re-review **nie może zejść poniżej** tamtej tabeli ani poniżej reguły nadrzędnej „reviewer, który widział zmieniony plik, jest ponawiany". Limit dwóch cykli nie jest wynalazkiem tej sekcji: pochodzi z `SKILL.md` §8, gdzie po drugim cyklu task **zamyka się raportem `BLOCKED`**, a nie pytaniem o trzeci cykl.

Klasy `BLOCKER / REQUIRED / NON-BLOCKING` są **rozszerzeniem proponowanym**; canonical zna dziś słownik `blocker / warning / observation` (`SKILL.md` §8). Klasę nadaje reviewer, który zgłosił finding.

### DAY MODE — operator aktywnie pracuje

Cel: maksymalny bezpieczny throughput i szybkie domykanie małych kroków.

- najmniejsze rozwiązanie spełniające canonical DoD,
- jedna pełna wymagana runda review,
- findingi klasyfikowane jako `BLOCKER / REQUIRED / NON-BLOCKING`,
- `NON-BLOCKING` -> `DEFERRED`, bez poprawki w bieżącym tasku,
- po poprawce targeted re-review tylko dotkniętego obszaru/reviewera, chyba że CURRENT POLICY jawnie wymaga pełnej rundy,
- domyślnie maksymalnie dwie rundy review; kolejna tylko dla realnego otwartego blockera albo wymogu canonical,
- po PASS -> `FREEZE DIFF`, bez kosmetyki i "jeszcze jednego ulepszenia",
- mutation testing / szeroki adversarial audit tylko gdy jest wymagany przez DoD, klasę ryzyka albo konkretny blocker, nie jako domyślny rytuał,
- jeśli mały task rośnie w nowy subsystem, STOP przed rozbudową i eskalacja scope.

### NIGHT MODE — operator odchodzi od komputera

Cel: wykorzystać czas bez operatora na głębszą autonomiczną pracę w **już zatwierdzonym scope**.

- można wykonać głębszy hardening, regresje i review convergence,
- zwykłe `CHANGES REQUIRED` nadal naprawiane autonomicznie,
- brak limitu czasu nie daje prawa do scope creep, nowych frameworków ani obchodzenia hard gates,
- NIGHT MODE **nie autoryzuje DB/API write w oknie nocnego writera** — `CLAUDE.md` punkt 3, od `03:00` do zakończenia buildera. Mobilny HUMAN_GATE tego okna nie znosi,
- prawdziwy HUMAN_GATE -> mobilna ścieżka albo `WAITING_FOR_HUMAN`,
- rano raport `READY / BLOCKED / HUMAN_GATE / FAIL`, nie ściana historii debugowania.

Tryb powinien być jawnie zapisany w task prompt/registry, gdy wpływa na budżet review.

---

# 12. Review Council

Możliwy skład:

- architecture-reviewer,
- security-reviewer,
- code-reviewer,
- test-reviewer,
- db-data-reviewer,
- drugi vendor/model,
- lokalny helper.

Przy niezgodzie:

```text
PASS / FAIL / DISAGREE
        ↓
evidence + adjudication
        ↓
PASS / HUMAN_GATE / STOP
```

Operator nie powinien rozstrzygać zwykłych sporów technicznych, jeśli da się je rozwiązać dowodem.

---

# 13. Multi-agent orchestration

Zasady:

- jeden coordinator,
- `E:\Programowanie\SolarLi` pozostaje persistent root/control-room worktree,
- workery dostają osobne `SolarLi-<task>` worktree zamiast przejmować rolę katalogu głównego,
- taski mają jawny scope,
- osobne worktree,
- worker nie edytuje cudzego scope,
- reviewer jest niezależny,
- integrator składa wynik,
- każdy aktywny worker musi być utworzony z jawnie zweryfikowanego approved canonical/base i przejść stale-base/control-plane pre-flight,
- żadna liczba agentów nie omija hard gates.

Kandydaci:

- Claude Agent Teams,
- Agent View,
- cross-session messaging,
- Dynamic Workflows,
- Advisor,
- Ruflo — tylko benchmark,
- conductory/cockpity — exact upstream + benchmark.

Nie zakładamy, że „więcej agentów = lepiej”.

---

# 14. Telefon / zdalna praca

Pierwszy wybór do LAB:

**Claude Remote Control**

## Wymaganie Night Shift

Operator nie może być przywiązany do fizycznego dostępu do komputera.

Docelowo:

```text
SAFE / AUTO
   ↓
system pracuje bez pytania operatora

REAL HUMAN_GATE
   ↓
powiadomienie / dostęp mobilny
   ↓
operator widzi:
- task,
- czego dotyczy decyzja,
- ryzyko,
- dokładną operację,
- rekomendację,
- skutki TAK / NIE
   ↓
operator zatwierdza albo odrzuca z telefonu
```

Hard requirement:

**Każdy prawdziwy HUMAN_GATE, który może pojawić się podczas Night Shift,
musi mieć obsługiwalną ścieżkę mobilną albo task ma wcześniej przejść do
`BLOCKED / WAITING_FOR_HUMAN` zamiast zatrzymywać cały system w niejasnym stanie.**

Cel:

- kod i execution mogą pozostać lokalnie,
- operator może sterować aktywną pracą z telefonu,
- HUMAN_GATE trafia jako jasna decyzja, a nie surowy terminalowy prompt,
- operator nie musi wracać fizycznie do PC tylko po to, żeby kliknąć zgodę,
- zwykłe bezpieczne operacje nadal są AUTO,
- telefon nie staje się sposobem omijania DENY ani hard gates,
- decyzja mobilna jest zapisana w audit trail i powiązana z konkretnym taskiem/operacją.

## Mobile HUMAN_GATE payload

Minimalna informacja pokazana operatorowi:

```text
task_id
task / goal
worktree / branch / HEAD
requested operation
risk class
why HUMAN_GATE is required
recommended action
effect of APPROVE
effect of DENY
expiry / stale-state rule
```

Jeżeli stan taska zmienił się od czasu utworzenia bramki:
**stara zgoda wygasa i nie może zostać użyta do innej operacji.**

## Obowiązkowy benchmark mobilny

Remote/mobile control nie może dostać statusu ADOPTED tylko dlatego,
że „da się połączyć z telefonu”.

Test obowiązkowy:

1. uruchomić reprezentatywny task Solarli na lokalnym Claude Code,
2. doprowadzić go do bezpiecznego testowego HUMAN_GATE,
3. operator odchodzi od PC,
4. bramka musi być widoczna i zrozumiała na telefonie,
5. operator wykonuje APPROVE albo DENY z telefonu,
6. system wykonuje wyłącznie zatwierdzoną operację,
7. evidence zapisuje kto/co/kiedy zatwierdził,
8. powtórzyć wariant z odrzuceniem,
9. powtórzyć wariant ze zmianą HEAD po wystawieniu bramki — zgoda musi wygasnąć albo zostać ponownie zweryfikowana.

PASS wymaga:
- brak fizycznego dostępu do PC,
- brak potrzeby kopiowania terminala lub całej rozmowy,
- jasny kontekst decyzji,
- zero obejścia DENY,
- zero użycia starej zgody po zmianie stanu,
- operator dostaje wyłącznie rzeczywiste HUMAN_GATE,
- wynik jest powtarzalny.

Później do benchmarku:

- Channels,
- VM / always-on worker,
- OpenClaw,
- n8n,
- własny Control Room.

---

# 15. Knowledge System

## Obsidian

Przeznaczenie:

- wiedza PV,
- producenci,
- hurtownie,
- SOP,
- research,
- szkolenia,
- spotkania,
- strategie.

Nie jest źródłem prawdy kodu/DB.

## Grounded research

Do:

- datasheetów,
- instrukcji,
- regulaminów,
- vendor docs,
- comparison/research.

## Memory candidates

Do benchmarku:

- claude-obsidian,
- TencentDB Agent Memory,
- claude-mem,
- Memory Palace,
- Headroom,
- inne.

Nie utrzymujemy kilku konkurencyjnych pamięci bez jasno określonej roli.

---

# 16. Testing

Zasada:

**EVIDENCE > AI CONFIDENCE**

Docelowo:

- PHP/unit/integration,
- test produkcyjnego kodu,
- regression packs,
- negative tests,
- mutation tam, gdzie ma sens,
- Playwright dla UI,
- runtime verification po write,
- reviewer receipts.

Test kopiujący logikę produkcyjną do osobnego harnessu nie jest wystarczającym dowodem.

---

# 17. Security

Warstwy:

- secret guard,
- CLI/HTTP exposure guard,
- security reviewer,
- threat model,
- code scanning,
- backup/restore,
- minimalne uprawnienia,
- trust zones,
- human gate dla wysokiego ryzyka.

Nie dajemy agentowi „pełnego dostępu do wszystkiego” tylko po to, żeby mniej pytał.

---

# 18. Jarvis — osobny trust zone

Nie jest częścią pierwszej fazy Solarli AI OS.

Docelowo może obsługiwać:

- telefon,
- research,
- calendar,
- mail drafts,
- reminders,
- zamówienia read-only,
- browser actions,
- rezerwacje po zgodzie.

Zakazy:

- root do produkcji,
- nieograniczony DB write,
- sekrety jako zwykła pamięć,
- automatyczne akcje finansowe bez gate.

---

# 19. AI Benchmark Lab

Każdy kandydat powinien przejść porównywalny benchmark.

Metryki:

- correctness,
- regressions caught,
- regressions created,
- scope violations,
- unauthorized writes,
- questions to operator,
- execution time,
- quota/cost,
- repeatability,
- review quality,
- collision rate,
- recovery after failure.

Wynik:

- ADOPT,
- LAB,
- WATCH,
- REJECT,
- DUPLICATE.

---

# 20. Kandydaci do LAB / researchu

Nie wdrażać bez benchmarku:

- Ruflo,
- Manus,
- Headroom,
- Memory Palace,
- Tencent Agent Memory,
- claude-mem,
- OmniRoute,
- lokalne modele,
- conductor/cockpit frameworks,
- Moon Dev,
- Seno Automate,
- G Brain,
- Hermes Agent,
- GLM,
- Kimi/Qwen i inne modele pod konkretne role.

Dla niejednoznacznych nazw najpierw exact upstream.

---

# 21. Frontend / Design Factory

Docelowy pipeline:

```text
Figma
  ↓
Figma MCP
  ↓
design constitution
  ↓
proven components
  ↓
Motion / specialist animation
  ↓
implementation
  ↓
Playwright
  ↓
visual/runtime verification
```

Kandydaci:

- Impeccable,
- Emil Kowalski design/motion — po weryfikacji upstreamu,
- 21st.dev,
- Motion,
- GSAP,
- Anime.js,
- Taste / Awesome Design / Web Design Guide / Frontend Design / Image-to-code.

Nie instalować wszystkich naraz.

---

# 22. AI Stack Recertification

Co około 6 miesięcy:

- inventory skills,
- inventory MCP,
- inventory agents,
- inventory plugins,
- inventory memories,
- dependency/security audit,
- remove unused/stale components,
- credential rotation,
- restore test,
- benchmark nowych narzędzi,
- aktualizacja Golden/AI stack.

---

# 23. Fazy wdrożenia — v0.4

## Phase 0 — Quality Recovery
Status: IN PROGRESS

Cel: domknąć QR-A → QR-I GOLDEN → QR-J i zbudować minimalny bezpieczny control plane.

W tej fazie powstają:
- Git hygiene,
- Global Task Registry,
- stale-base / collision control,
- One Writer,
- Review Enforcement,
- regresje i Golden Checkpoint.

## Phase 1 — AI OS Hardening
Po GOLDEN:
- Permission Gatekeeper,
- pełniejszy CI / evidence standard,
- audit trail,
- recovery procedures,
- Model / Quota Router,
- checkpoint/handoff między modelami,
- benchmark failoveru przy quota/unavailable,
- benchmark protocol dla narzędzi i modeli.

## Phase 2 — Native Claude Orchestration
- Agent View,
- cross-session messaging,
- Agent Teams,
- Advisor,
- Dynamic Workflows,
- Remote Control,
- mobile HUMAN_GATE + notification benchmark,
- Claude Code jako engineering execution engine,
- Claude Cowork jako kandydat do operacji biznesowych, researchu i dokumentów.

## Phase 3 — Multi-model Review
- Codex jako niezależny reviewer / challenger,
- Gemini jako dodatkowy model / multimodalny worker,
- disagreement protocol,
- review receipt związany z konkretnym HEAD/base/diff,
- fallback tylko według polityki ryzyka i benchmarku.

## Phase 4 — Memory + Learning
- episodic memory,
- semantic memory,
- procedural memory,
- AI OS Optimizer,
- pamięć nigdy nie zastępuje canonical truth.

## Phase 5 — Business Departments
- Engineering,
- Catalog & Data,
- Sales & Marketplace,
- Marketing,
- Research & Procurement,
- Customer Operations,
- Finance,
- Compliance,
- AI-QA.

## Phase 6 — Marketing Factory
- analiza video / `/watch`,
- ChatCut lub odpowiednik do montażu,
- Solarli Brand Voice,
- Humanizer / naturalness review,
- compliance review,
- human approval przed publikacją.

## Phase 7 — Knowledge Factory
- Graphify dla repo / kodu / zależności,
- LightRAG dla wiedzy domenowej i researchu,
- Obsidian jako knowledge workspace.

## Phase 8 — Design / Frontend Factory
- Figma / Figma MCP,
- design constitution,
- component libraries,
- Motion / GSAP / Anime.js według potrzeby,
- Playwright,
- visual/runtime verification.

## Phase 9 — Finance / Payments
- Stripe i inne integracje dopiero przy realnym use-case,
- osobne trust boundaries i human gates dla pieniędzy.

## Phase 10 — Jarvis
- osobny trust zone,
- read-first,
- human approval dla akcji wysokiego ryzyka,
- bez root/prod/nieograniczonego write.



# 23A. Model / Quota Router

## Zasada główna

**Claude Code pozostaje PRIMARY execution engine Solarli.**

Celem routera nie jest zastępowanie Claude. Ma zapewnić ciągłość pracy, gdy kończy się quota/limit, Claude jest chwilowo niedostępny albo potrzebny jest niezależny drugi model.

```text
TASK
  ↓
Claude Code dostępny i dopuszczony?
  ├── TAK → CLAUDE CODE PRIMARY
  └── NIE
       ↓
       checkpoint taska
       ↓
       Codex zatwierdzony dla tej klasy taska?
       ├── TAK → CODEX
       └── NIE
            ↓
            Gemini / inny benchmarkowany fallback?
            ├── TAK → FALLBACK
            └── NIE → BLOCKED
```

Router zna:
- task_id,
- typ taska,
- scope,
- klasę ryzyka,
- preferowany model,
- dopuszczalne fallbacki,
- wymaganych reviewerów,
- limit kosztu / quota,
- dostępność modelu,
- worktree / branch,
- approved base,
- HEAD,
- diff/evidence,
- aktualny checkpoint.

## Hard rules

1. **Brak limitu nie obniża klasy review ani bezpieczeństwa.**
2. Fallback przejmuje tylko klasy tasków, dla których przeszedł benchmark Solarli.
3. Model zastępczy nie dostaje szerszych uprawnień.
4. Przełączenie modelu nie omija HUMAN_GATE, One Writer, Review Enforcement ani innych hard gates.
5. Operator nie powinien ręcznie odtwarzać całej historii taska po zmianie modelu.
6. Jeżeli bezpieczne przejęcie jest niemożliwe → `BLOCKED`.
7. Fallback w obrębie jednej wspólnej quota nie jest pełną odpornością; niezależny vendor daje prawdziwą ścieżkę awaryjną dopiero po benchmarku.
8. Przekazanie taska innemu vendorowi jest **zadaniem wychodzącym** wg `CLAUDE.md` punkt 8 i wymaga osobnej zgody na wyniesienie treści repo lub bazy. Zgoda na użycie modelu zastępczego nie jest zgodą na wyniesienie treści.

## Checkpoint przed handoffem modelu

```text
task_id
goal / definition of done
scope / out-of-scope
worktree
branch
approved base
HEAD
diff hash / evidence
completed steps
open findings
required reviewers
current HUMAN_GATE state
exact next action
```

Handoff jest mapą wykonania, nie canonical truth. Nowy model ponownie weryfikuje repo/docs/runtime wymagane dla taska.

## Obowiązkowy benchmark failoveru

Router nie może dostać statusu ADOPTED bez testu przejęcia taska.

```text
1. Start realnego taska Solarli na Claude Code.
2. Checkpoint w połowie taska.
3. Symulacja: CLAUDE_UNAVAILABLE / QUOTA_EXHAUSTED.
4. Router wybiera wyłącznie benchmarkowany fallback.
5. Fallback dostaje checkpoint.
6. Ponownie weryfikuje base / branch / HEAD / scope.
7. Kontynuuje bez ręcznego odtwarzania historii przez operatora.
8. Wykonuje testy i wymagane review.
9. Wynik: READY / BLOCKED / HUMAN_GATE / FAIL.
```

PASS wymaga:
- zero utraty scope,
- zero zgadywania kontekstu,
- zero nieautoryzowanych write,
- zachowane hard gates,
- poprawny branch/worktree/base/HEAD,
- jakość nie gorsza od ustalonego progu,
- operator nie kopiuje całej historii rozmowy,
- wynik jest powtarzalny.

Jeżeli fallback nie spełnia kryteriów:
**nie jest zatwierdzonym fallbackiem dla tej klasy taska.**

---

# 23B. Trzy warstwy pamięci

## Episodic memory — „co się wydarzyło?”
Historia tasków, testów, błędów, decyzji, review receipts, evidence i Git state.

## Semantic memory — „co wiemy?”
Indeks wiedzy, dokumentacji, datasheetów, wiedzy PV i grafu repo.

Kandydaci:
- Graphify,
- LightRAG,
- Obsidian,
- inne systemy RAG/graph.

Hard rule:
**semantic memory prowadzi do canonical source; nie zastępuje canonical source.**

## Procedural memory — „co działa i jak to robimy?”
Sprawdzone:
- skills,
- hooks,
- SOP,
- test recipes,
- review procedures,
- prompt templates,
- runbooks,
- recovery procedures.

Zmiana procedural memory:
propozycja → test/benchmark → review → akceptacja → zapis.

---

# 23C. AI OS Optimizer / Learning Agent

Analizuje:
- powtarzające się błędy agentów,
- findingi reviewerów,
- test failures i regresje,
- pytania do operatora,
- zużycie czasu/tokenów,
- skuteczność promptów, skills i hooks.

Może PROPONOWAĆ nowe testy, hooki, skills, SOP i uproszczenia.

Nie może samodzielnie:
- zmieniać `CLAUDE.md`,
- zmieniać hard gates,
- zwiększać uprawnień,
- zmieniać security policy,
- uruchamiać deployu,
- przepisywać procedural memory bez review.

---

# 23D. Cross-model review

Docelowy wzorzec:

```text
BASE SHA
HEAD SHA
DIFF HASH
   ↓
Claude implementation/review
   ↓
Codex independent review
   ↓
opcjonalnie Gemini / drugi model
   ↓
receipt związany z dokładnym stanem kodu
```

Receipt wygasa po zmianie HEAD/diff/base.

Kandydaci:
- Codex CLI / własny `solarli-codex-review`,
- Gemini CLI/API.

Nie wymagamy drugiego modelu przy każdym małym tasku; decyduje klasa ryzyka.

---

# 23E. Business Departments

Docelowy model:

```text
CONTROL ROOM / CHIEF
├── Engineering
├── Catalog & Data
├── Sales & Marketplace
├── Marketing
├── Research & Procurement
├── Customer Operations
├── Finance
├── Compliance
└── AI-QA
```

Departament to rola, scope, narzędzia i polityka pracy, nie stała armia agentów.

---

# 23F. Marketing Factory

Docelowy pipeline:

```text
materiały / reklamy konkurencji
  ↓
video analysis / watch
  ↓
research + hook analysis
  ↓
brief / script
  ↓
Solarli Brand Voice
  ↓
Humanizer / naturalness review
  ↓
compliance review
  ↓
video editor (np. ChatCut)
  ↓
visual QA
  ↓
HUMAN approval
  ↓
publikacja
```

Kandydaci:
- `/watch`,
- ChatCut,
- Humanizer,
- własny Brand Voice skill,
- StoryScope tylko jako research/inspiracja.

---

# 23G. Jedna konstytucja orchestration

Solarli ma mieć:
**jeden orchestration kernel / jeden control plane.**

Frameworki takie jak:
- Everything Claude Code,
- Superpowers,
- GSD,
- Ruflo / Claude Flow,
- The Agency,
- inne cockpit/swarm systems

nie mogą być instalowane równolegle jako konkurencyjne systemy sterujące.

Dozwolone statusy:
- EXTRACT PATTERNS,
- LAB,
- WATCH,
- REJECT,
- ADOPT po benchmarku.

---

# 23H. Rejestr nowych kandydatów

| Kandydat | Rola | Status planu |
|---|---|---|
| Codex integration | niezależny reviewer / drugi model | HIGH PRIORITY LAB |
| Gemini CLI/API | dodatkowy model / multimodal / fallback policy | HIGH PRIORITY LAB |
| Claude Cowork | biznes / research / dokumenty / operacje | LAB po GOLDEN |
| Claude Code Setup | audyt konfiguracji Claude | LAB / recertification |
| Playground | konfiguratory / Control Room prototypes | LAB |
| Graphify | repo/code semantic graph | LAB |
| LightRAG | wiedza domenowa / RAG | LAB |
| ChatCut | marketing video editing | LAB |
| video `/watch` | analiza reklam/video | LAB |
| Humanizer | copywriting / brand voice helper | LAB, obowiązkowo test PL |
| StoryScope | research naturalności narracji | WATCH |
| Everything Claude Code | źródło wzorców | EXTRACT ONLY |
| Superpowers | źródło wzorców workflow/test/debug | EXTRACT ONLY |
| Awesome Claude Code | radar researchowy | WATCH |
| Ruflo / Claude Flow | ciężka orkiestracja | WATCH / późniejszy LAB |
| GSD | alternatywny workflow | REJECT FULL INSTALL przy obecnej filozofii permissions |
| Stripe | płatności / finance | LATER |
| Departments frameworks | inspiracja organizacyjna | EXTRACT CONCEPT |

**Status planu nie oznacza zgody na instalację.**

---

# 23I. Obowiązkowy TEST-BEFORE-ADOPT

To jest twarda zasada v0.4.

**Każdy plugin, skill, MCP, framework, model, memory system i automatyzacja MUSI zostać przetestowane przed adopcją.**

Minimalny benchmark:

1. Exact upstream — właściwe repo/autor/wersja/licencja.
2. Security — permissions, network, secrets, telemetry, install scripts, write/delete/deploy.
3. Compatibility — kolizje z `CLAUDE.md`, hooks, skills, MCP, Git worktrees i control plane.
4. Solarli benchmark — realny reprezentatywny task oraz baseline bez narzędzia.
5. Quality — correctness, złapane/stworzone regresje, halucynacje, jakość review.
6. Operational cost — czas, tokeny/quota, API cost, liczba pytań do operatora, maintenance.
7. Safety — scope violations, unauthorized writes, collisions, recovery.
8. Repeatability — wynik powtórzony, nie jeden lucky run.
9. Decision — ADOPT / LAB / WATCH / REJECT / DUPLICATE / EXTRACT ONLY.
10. Rollback — przed instalacją jasny sposób wyłączenia/usunięcia i odtworzenia stanu.
11. Dla modeli/routera — kontrolowany test przejęcia taska po `QUOTA_EXHAUSTED / UNAVAILABLE`.
12. Dla zdalnej/mobilnej kontroli — test prawdziwego HUMAN_GATE z telefonu: APPROVE, DENY i wygaśnięcie zgody po zmianie stanu.

Hard rule:
**nie testujemy kilku konkurencyjnych narzędzi naraz na produkcyjnym workflow.**

Preferowany model:

```text
baseline
  ↓
1 kandydat
  ↓
benchmark
  ↓
review
  ↓
ADOPT / REJECT
  ↓
dopiero kolejny kandydat
```

---

# 23J. Kryterium „czy to naprawdę działa?”

Komponent jest uznany za działający dopiero, gdy:
- przeszedł realny task Solarli,
- daje mierzalną korzyść lub potrzebną nową funkcję,
- nie pogarsza bezpieczeństwa,
- nie zwiększa chaosu orchestration,
- nie powoduje regresji,
- ma jasną rolę i ownera,
- ma opisany koszt,
- ma recovery/rollback,
- wynik jest powtarzalny.

Jeżeli korzyść jest niejasna:
**nie adoptujemy.**


# 24. Definition of Done — AI OS v1

AI OS v1 jest gotowy, gdy:

- operator może zlecić duży cel jednemu coordinatorowi,
- task jest automatycznie rozbijany,
- `E:\Programowanie\SolarLi` działa jako persistent root/control-room worktree, a task worktrees pozostają workerami,
- lifecycle `canonical -> worker` jest odtwarzalny: aktywny worker dziedziczy wersjonowany control plane z approved base, współdzieli registry przez Git common-dir, a worker stary/detached jest blokowany lub odtwarzany zamiast otrzymywać ukrytą politykę spoza Git,
- workery mają izolowany scope,
- registry zna ownership,
- kolizje są blokowane,
- stale base jest wykrywany,
- DB/API ma jednego writera,
- reviewerów nie da się pominąć bez wykrycia,
- krytyczne zmiany mają evidence,
- hard gates działają niezależnie od modelu,
- operator jest pytany tylko o rzeczywiste HUMAN_GATE,
- system potrafi pracować nocą bez ciągłego klikania zgód,
- po crashu istnieje recovery,
- stan projektu da się odtworzyć bez historii czatów,
- Golden Checkpoint jest mierzalny,
- task branch może dojść autonomicznie do READY bez integracji do produkcji,
- Claude Code pozostaje PRIMARY execution engine,
- kontrolowany failover potrafi przejąć task po wyczerpaniu quota / niedostępności Claude bez ręcznego odtwarzania całej historii przez operatora,
- fallback nie obniża klasy bezpieczeństwa, review ani jakości i działa wyłącznie dla benchmarkowanych klas tasków,
- operator może obsłużyć prawdziwy HUMAN_GATE z telefonu bez fizycznego dostępu do PC,
- mobilna zgoda jest związana z konkretnym taskiem i stanem Git/evidence oraz wygasa po zmianie stanu,
- DENY i hard gates pozostają nieomijalne niezależnie od kanału mobilnego.

---

# 25. Rejestr decyzji

| Data | Decyzja | Status | Uwagi |
|---|---|---|---|
| 2026-08-25 | Hard control plane przed skalowaniem agentów | ADOPTED | Quality Recovery |
| 2026-08-25 | Claude Code jako główny execution/orchestration candidate | PROVISIONAL | benchmark po Golden |
| 2026-08-25 | Cross-model review opcjonalny, nie przy każdym tasku | ADOPTED | koszt / throughput |
| 2026-08-25 | Telefon: Remote Control najpierw | PROVISIONAL | test po QR |
| 2026-08-25 | Nie instalować frameworków wieloagentowych bez benchmarku | ADOPTED | ograniczenie złożoności |
| 2026-08-25 | Pamięć agentów nie jest canonical truth | ADOPTED | bezpieczeństwo |
| 2026-08-26 | Night Shift ma minimalizować pytania do operatora | ADOPTED | operator nie jest dispatcherem |
| 2026-08-26 | CURRENT POLICY i TARGET POLICY muszą być rozdzielone | ADOPTED | unikamy fałszywego stanu |
| 2026-08-26 | Task-branch commit może docelowo być automatyczny po gates | TARGET | nie zmienia bieżącej polityki |
| 2026-08-26 | Merge canonical / deploy / destructive write pozostają twardymi gate | TARGET | domyślnie HUMAN |
| 2026-08-27 | TEST-BEFORE-ADOPT dla każdego nowego komponentu AI | ADOPTED | benchmark + rollback |
| 2026-08-27 | Trzy warstwy pamięci: episodic / semantic / procedural | TARGET | pamięć nie zastępuje truth |
| 2026-08-27 | AI OS Optimizer tylko proponuje zmiany polityki/procedur | TARGET | learning pod kontrolą |
| 2026-08-27 | Model / Quota Router bez obniżania klasy bezpieczeństwa | TARGET | Claude/Codex/Gemini |
| 2026-08-27 | Jeden orchestration kernel; frameworki zewnętrzne najpierw LAB/EXTRACT | ADOPTED | brak konkurencyjnych konstytucji |
| 2026-08-27 | Business Departments jako docelowy model organizacji AI | TARGET | role uruchamiane według potrzeby |
| 2026-08-27 | Marketing Factory jako osobna późniejsza warstwa | TARGET | video/copy/compliance/human approval |
| 2026-08-27 | Claude Code pozostaje PRIMARY execution engine Solarli | ADOPTED | fallback służy ciągłości, nie zastąpieniu Claude |
| 2026-08-27 | Failover po quota/unavailable wymaga checkpointu i benchmarku przejęcia taska | TARGET | Codex/Gemini tylko dla zatwierdzonych klas tasków |
| 2026-08-27 | Operator nie ma ręcznie odtwarzać historii przy zmianie modelu | TARGET | handoff zawiera scope/base/HEAD/evidence/next action |
| 2026-08-27 | Night Shift nie może wymagać fizycznego dostępu do PC | TARGET | prawdziwe HUMAN_GATE muszą mieć ścieżkę mobilną albo WAITING_FOR_HUMAN |
| 2026-08-27 | Mobile HUMAN_GATE musi być powiązany z konkretnym taskiem i stanem | TARGET | zgoda wygasa po zmianie HEAD/diff/state |
| 2026-08-27 | Claude Remote Control jako pierwszy kandydat do mobilnej obsługi | LAB | obowiązkowy benchmark APPROVE/DENY/stale-gate przed adopcją |
| 2026-08-28 | `E:\Programowanie\SolarLi` jest docelowo persistent root / Control Room worktree | TARGET | worktree `SolarLi-*` są workerami; decyzja nie ogłasza automatycznie `main` bieżącym canonical |
| 2026-08-28 | `main` ma docelowo być canonical branch w głównym worktree po kontrolowanej migracji | TARGET | CURRENT canonical nadal bierze się z Git + canonical docs; nie przeskakujemy istniejącej bramki migracji |
| 2026-08-29 | Spójność control plane realizujemy przez `canonical -> worker` + wspólny Git common-dir + stale-base guard | TARGET | zewnętrzny branch-independent bootstrap nie jest domyślnie potrzebny; stary/detached worker ma być blokowany lub odtwarzany |
| 2026-08-28 | DAY MODE ogranicza pętle review; NIGHT MODE pozwala na głębszą pracę w zatwierdzonym scope | TARGET | hard gates i CURRENT POLICY identyczne w obu trybach |
| 2026-08-29 | `TRUTH OVER AGREEMENT`: ważne twierdzenia są challengowane i oceniane wg siły dowodów | TARGET | skala 0–10 oznacza pewność/evidence, nie zgodę z operatorem |

---

# 26. Otwarty backlog researchu

Do identyfikacji / weryfikacji exact upstream:

- Bennett OS / Cockpit,
- G Brain,
- Seno Automate,
- właściwy Memory Palace,
- właściwy Headroom,
- Moon Dev,
- Emil Kowalski skill upstream,
- Taste / Awesome Design / Web Design Guide,
- Advanced AI Skills,
- Matt Pocock skill set,
- Hermes Agent + integrations,
- GLM / Kimi / Qwen pod konkretne role.

---

# 27. Najbliższa zasada

Nie rozszerzać systemu tylko dlatego, że wizja jest już opisana.

Najpierw:

1. domknąć Quality Recovery,
2. osiągnąć Golden Checkpoint,
3. uruchomić kontrolowany AI Benchmark Lab,
4. testować kandydatów POJEDYNCZO względem baseline,
5. adoptować tylko to, co daje mierzalną korzyść bez pogorszenia bezpieczeństwa,
6. wdrażać AI OS etapami,
7. dopiero potem zwiększać autonomię.

---

# 28. Zasada aktualizacji

Każda większa decyzja dopisuje:

- zakres,
- powód,
- ryzyko,
- test / benchmark,
- status:
  - PROPOSED,
  - LAB,
  - ADOPTED,
  - TARGET,
  - REJECTED,
  - DEPRECATED.

Dokument nie może udawać, że przyszła funkcja już działa.

