# 10_AI_OPERATING_SYSTEM_ROADMAP

**Status:** DRAFT v0.2  
**Purpose:** Nadrzędny plan budowy Solarli AI Operating System — warstwy agentów, automatyzacji, kontroli jakości i bezpiecznej pracy nocnej.  
**Important:** Ten dokument opisuje **docelową architekturę i kierunek rozwoju**. Nie zastępuje źródeł prawdy: kodu, Git state, schematu DB, aktualnych canonical docs, aktywnych tabel i zweryfikowanego runtime.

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

- commit może wymagać HUMAN_GATE,
- push może wymagać HUMAN_GATE,
- merge może wymagać HUMAN_GATE,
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
- taski mają jawny scope,
- osobne worktree,
- worker nie edytuje cudzego scope,
- reviewer jest niezależny,
- integrator składa wynik,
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

Pierwszy wybór:

**Claude Remote Control**

Cel:

- kod zostaje lokalnie,
- operator może sterować z telefonu,
- HUMAN_GATE trafia jako jasna decyzja,
- brak potrzeby budowania własnej infrastruktury od razu.

Później:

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

# 23. Fazy wdrożenia

## Phase 0 — Quality Recovery
Status: IN PROGRESS

## Phase 1 — Hard Control Plane
- task registry,
- stale-base,
- collision guard,
- one-writer,
- review enforcement,
- permission gatekeeper,
- CI/gates.

## Phase 2 — Native Claude Orchestration
- Agent View,
- cross-session messaging,
- Agent Teams,
- Advisor,
- Dynamic Workflows,
- Remote Control.

## Phase 3 — Multi-model Review
- niezależny drugi model,
- disagreement protocol,
- critical-gate reviewer.

## Phase 4 — Knowledge
- Obsidian,
- grounded notebooks,
- memory benchmark.

## Phase 5 — Design / Frontend Factory
- Figma,
- components,
- Motion,
- Playwright.

## Phase 6 — Jarvis
- osobny trust zone,
- read-first,
- human approval dla akcji.

---

# 24. Definition of Done — AI OS v1

AI OS v1 jest gotowy, gdy:

- operator może zlecić duży cel jednemu coordinatorowi,
- task jest automatycznie rozbijany,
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
- task branch może dojść autonomicznie do READY bez integracji do produkcji.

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
3. wdrażać AI OS etapami,
4. każdy etap mierzyć,
5. dopiero potem zwiększać autonomię.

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

