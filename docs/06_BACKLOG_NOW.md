# 06_BACKLOG_NOW

## Cel

Lista **realnie otwartych** zadań w aktualnej kolejności.

Zadania zakończone nie są tu powtarzane — stan wykonany opisuje
`docs/00_CURRENT_STATE.md`.

## Ostatnia aktualizacja

`2026-09-23` (pozycja `1` TERAZ: product identity / MPN — closure `322024` PUSHED
w `1cfc484`; PRODUCTION WORKFLOW (run B+C) LOCAL, review PASS, NOT DEPLOYED; kroki ETAPU D
i lista deployu uzupełnione; reszta bez zmian)

Wcześniej tego dnia: ścieżka PDF-first READ-ONLY PUSHED w `90fffc5`; fallback producenta
w dry-run; LIVE pilot 3478 WYKONANY.

Poprzednio `2026-09-22` (pilot core PUSHED w `eed4691`; TARGET PDF-first).

Statusy zgodnie ze słownikiem z `docs/00_CURRENT_STATE.md`:
`DONE` / `LOCAL COMMITTED` / `MERGED` / `DEPLOYED` / `VERIFIED RUNTIME` / `PLANNED / POC`.

---

## MASTER: QUALITY RECOVERY — DO GOLDEN CHECKPOINT

Nadrzędny ciąg prac. Kolejność jest kontrolowana i **nie wolno jej wyprzedzać**.

> **GOLDEN CHECKPOINT osiągnięty `2026-09-09` — `QR-I` CLOSED.** Ciąg QR-A..QR-I
> rozstrzygnięty; FROZEN „do Golden Checkpoint" (MPN, generator v3, deploye spoza
> Quality Recovery) **zdjęty**. Otwarte pozostają wyłącznie pozycje post-golden:
> `QR-J` (nightly) oraz standing items z `QR-I` (rename gałęzi, backup review
> 2026-09-30) — żadna z nich nie jest częścią kolejki Quality Recovery.

> **Rozjazd odnotowany, nierozstrzygany tym wpisem:** sekcja `Cel` na górze tego
> pliku mówi „Lista realnie otwartych zadań **w aktualnej kolejności**".
> Od tego wpisu aktualną kolejnością jest kolejka `QR-` poniżej, a nie porządek
> pozostałych sekcji. Zdanie w `Cel` pozostaje niezmienione.

### Q8 — TARGET: Solarli adapter vs GLOBAL AI-Stack (decyzja `2026-09-04`)

Status: **Q8 PASS / CLOSED na poziomie decyzji architektonicznej.**
To jest **decyzja kierunkowa**, NIE pozycja kolejki `QR-`. Kolejka `QR-`
poniżej pozostaje w mocy i **nie jest wyprzedzana** tym wpisem.

**TARGET (wiążący, decyzja operatora):**

```
Solarli                            = czyste repo PROJEKTU (domena + polityka)
generic AI engineering             = GLOBAL AI-STACK (repo poza Solarli)
stary custom control-plane Solarli = LEGACY / FROZEN BASELINE
```

**Zero dalszego rozwoju w Solarli** funkcji generic: registry, guard, task
gate, orchestration, memory, pre-flight, code-intelligence. Nie refaktorujemy
ich i nie ulepszamy. `CURRENT POLICY` (`CLAUDE.md` + docs canonical) obowiązuje
bez zmian do czasu osobno bramkowanego „thin CLAUDE.md".

**Legacy zostaje FIZYCZNIE do `Q12`.** Nic nie jest usuwane ani przenoszone
przed `replacement proof` z `Q9`/`Q10`. `Sunk cost != KEEP`, ale
`brak proof != DELETE`.

**`QR-E` (Review Enforcement):** NIE rozwijamy jako historycznego custom
build item. **FROZEN / REPLACEMENT PENDING.** Wymaganie bezpieczeństwa
(obowiązkowe review + zakaz cichego `--no-verify`) **zachowujemy** do czasu
replacement proof; nośnik docelowy to polityka adaptera + natywne review
(plugin reviewers, `/code-review`, helper Codex), nie nowy mechanizm.

**`QR-E0` (task gate):** **FROZEN AS DESIGN / LEGACY BASELINE.** Praca żyje
w gałęzi `feat/qr-e0-preflight-gate` (NIE wpięta, NIE zmergowana). Nie
implementować `G3a`, nie wpinać `task_gate`, nie rozwijać dalej.
Cleanup/archive dopiero `Q12`. Claim `QR-E0-IMPL` zawężony `2026-09-04` do
`scripts/registry/` + testów legacy, `shared_files: none`, `PAUSED`.

**Ścieżka migracji adaptera** (osobna od kolejki `QR-`):

```
Q8   TARGET CONTRACT + granica GLOBAL vs PROJECT     CLOSED (2026-09-04)
Q9   REAL SOLARLI PILOT — jeden realny task Solarli  CLOSED (2026-09-07)
Q10  GLOBAL STACK V1 ACCEPTANCE — replacement proof  CLOSED (2026-09-07)
Q11  RECOVERY REBASE — klasyfikacja starych QR       CLOSED (2026-09-07)
     + migracja canonical -> main
Q12  CLEANUP — tylko elementy z replacement proof    CLOSED (2026-09-07)
     (patrz "Q11 + Q12" nizej; QR-F CLOSED 2026-09-09)
```

`docs/10` i `docs/11` pozostają **DRAFT** i **NIE są importowane do canonical**
tym wpisem.

> Pełny kontrakt granicy (7 pól na mechanizm, file-level target, wymagania
> `Q9`/`Q10`, zakres `Q12`) powstał jako **artefakt roboczy** w
> `.claude/reports/` — wg `CLAUDE.md` 1b NIE jest źródłem prawdy ani
> zależnością. Treść wiążąca to ten wpis oraz sekcja `Q8` w `docs/00`.

### Q9 — REAL SOLARLI PILOT: CLOSED (`2026-09-07`)

Status: **Q9 PASS / CLOSED.** Realny, mały task Solarli przeszedł **cały**
workflow: implementacja + testy + review (code + test) + poprawka REQUIRED +
targeted re-review + PASS + evidence + FREEZE DIFF + commit + push + merge + push
+ claim RELEASED. To jest **fakt wykonania**; pełny status i evidence żyją w
`docs/00`, sekcja `Q9`, i tam się je koryguje.

```
task           test paginacji fetchera producentow (3 czyste funkcje,
               cron/shoper_fetch_producers.php) — marker-extraction, prawdziwy kod
commit Q9      2fc8e87
merge canonical 94b92ffc3944c2af1b3f5d2ea14bd281ac7c1fc7  (merge --no-ff)
origin         feat/allegro-v2-322024 == 94b92ff (PUSHED)
claim          Q9-PRODUCERS-PARSE-TESTS = RELEASED
skutek         ZERO deploy / DB / API / schema
```

Kluczowe evidence Q9 (pełne w `docs/00` §Q9): mechanizm subagentow = **GLOBAL**;
definicje `code-reviewer`/`test-reviewer` = **SOLARLI PROJECT ADAPTER**
(`.claude/agents`, opus-5 / sonnet-5); legacy **registry + guard nadal potrzebne**;
reviewerzy zuzywali bardzo duzy budzet context/token; `.agents/.codex/AGENTS.md`
**nie uzyte** jako fallback.

GAP-y do oceny w **Q10** (NIE naprawiane): brak globalnego test-harnessu dla
czesci top-level PHP; brak globalnej koordynacji taskow (nadal legacy registry);
tooling Edit/Write psuje pliki cp1250/Latin-1; CLI/eval security finding w nowym
`tests/` zostawiony poza scope Q9; nieprzewidywalne permissions dla `git push`;
efektywnosc review/context/token do optymalizacji; **proba reformulacji komendy
w celu przejscia deny-po-podciagu — finding do Q10, NIE zaakceptowany workaround.**

Ścieżka migracji: **Q8 CLOSED → Q9 CLOSED → Q10 CLOSED → Q11 RECOVERY REBASE
(NEXT) → Q12.** Kolejka `QR-` bez zmian. Q10 domknięty `2026-09-07` — status,
evidence i granice w `docs/00` sekcja `Q10`.

### Q11 + Q12 — RECOVERY REBASE + LEGACY CLEANUP: CLOSED (`2026-09-07`)

Status: **Q11 PASS / CLOSED. Q12 PASS / CLOSED w zakresie cleanupu z replacement
proof.** Jedna zbiorcza bramka operatora. To jest **fakt wykonania**; pełny
status, dowody migracji i lista KEEP / DEFER żyją w `docs/00`, sekcja
`Q11 + Q12`, i tam się je koryguje.

```
baza kanoniczna     main (od 2026-09-07); feat/allegro-v2-322024 NIE jest juz canonical
history join        53a2600 = merge -s ours (ec99e8a + 07b99d7), drzewo == ec99e8a
main                53a2600 LOCAL COMMITTED; origin/main == 07b99d7 (ZERO push)
klasyfikacja QR     A/B/C/D CLOSED, E i E0 REPLACED, F/G/H/I/J STILL REAL
cleanup wykonany    worktree q9-producers, worktree qr-e0 (--force, WIP utracony
                    decyzja operatora), folder SolarLi-Q0-FROZEN-20260903,
                    claim QR-E0-IMPL RELEASED; w drzewie repo 0 plikow
legacy bez proof    KEEP / DEFER, bez rozwijania — lista w docs/00 sekcja Q11 + Q12
NIE w bramce        push, usuwanie galezi, DB/API/deploy, AI-Stack, NON-BLOCKING,
                    zastane .gitignore/.agents/.codex/AGENTS.md w Control Room
NEXT                QR-F CLOSED 2026-09-09 (kolejne: decyzja operatora)
```

### Rozjazdy wobec `CLAUDE.md` — przeniesione z `CLAUDE.md` (`2026-09-07`, Q10 G5)

Lista żyła dotąd w `CLAUDE.md` punkt 3 i sekcji v2. Od G5 `CLAUDE.md` niesie
tylko regułę pierwszeństwa („do czasu wyrównania obowiązuje brzmienie
`CLAUDE.md`"), a otwarte pozycje są tutaj. Wyrównanie każdej pozycji wymaga
osobnej decyzji i osobnej bramki; nie poprawiać przy okazji innej pracy.
Zweryfikowano LIVE `2026-09-07` wyłącznie delta (grep po cytowanych
frazach), bez audytu całości.

**LIVE — otwarte:**

- [ ] `docs/00` sekcja F, akapit o pustym rejestrze: „`CLAUDE.md` punkt 3 nadal
      wymaga **dwóch osobnych pytań** do operatora" — punkt 3 mówi dziś o dwóch
      PRECONDITIONS (P1/P2) i jednej bramce
- [ ] `docs/10` (Layer 4 „One Writer Lock", NIGHT MODE z oknem `03:00`) oraz
      `docs/11` (sekcja NIGHT MODE) niosą usunięte okno czasowe; oba to DRAFT-y
      z klauzulą podporządkowania canonical — decyzja A8 (archiwum)
- [ ] warstwa pamięci sesji Claude niesie wpis „wolno uruchamiać zatwierdzone
      crony przez PHP"; punkt 3 tego nie potwierdza (ręczny run = WRITE + bramka
      8). Warstwa niewersjonowana — wymaga decyzji operatora, nie merge'a
- [ ] `docs/02` Zasada 7 („v2 nie jest już kierunkiem rozwoju") wobec sekcji v2
      w `CLAUDE.md` (v2 aktywnie stabilizowany); `docs/01` §5 wyrównany
- [ ] `.claude/skills/solarli-task/SKILL.md` sekcja 0 i 2: bramka zbiorcza
      obejmuje autoryzację, nie preconditions — interakcja do przeliczania,
      nie rozjazd; zapisane, żeby nikt nie „wyrównywał"

**HISTORICAL — wyrównane przez `QR-D` (`2026-09-01`), zostawione dla kontekstu:**
nagłówki `scripts/registry/task_registry.sh` i `task_guard.sh` oraz caveat
wyjścia `list` cytowały wcześniej „dwóch osobnych pytań" i okno `03:00`; dziś
mówią o dwóch PRECONDITIONS i `F-RJC`. Pozycja `architecture-reviewer.md`
(„v2 tylko referencją") zamknięta w G5 przez nową definicję agenta.

**UNKNOWN — pominięte, bez researchu:** `docs/00` akapit „Doprecyzowane
`2026-08-29`", `docs/11` sekcja 25, kierunek asercji w
`tests/task_registry_test.sh` o starym brzmieniu caveatu.

### DONE

```
CATEGORY-MAP  produkty bez allegro_category_id (pierwszy task biznesowy po Golden)
  — CLOSED 2026-09-10, VERIFIED RUNTIME. Kod 549478a + e5a7f08 (origin/main,
    DEPLOYED). Model: mapa operatora = DEFAULT per kategoria Shoper, istniejaca
    wartosc = override, builder wypelnia tylko NULL. Mapa +4 (133/135/136->322024,
    137->147642; 35 aktywnych), override 6946->19167. Backfill operator-run
    107/107, NULL 0; post-check read-only PASS (rozklad 856, mismatch 0, CRC
    pozostalych kolumn / product_attributes / alg_offers = baseline).
    Pelny status: docs/00 sekcja A "Mapowanie kategorii", liczby: docs/04.
  — NIE zamyka: snapshoty 147642/19167 (poz. 22), enrich poza cyklem (poz. 4)
QR-G  odzyskanie read-only verification DB i SSH
  — WYKONANE 2026-09-08. Warunek zamkniecia spelniony: SELECT CURRENT_USER()
    = xeto7t_cloude, kontrola grantow = PASS (bez tresci, 1b), model
    read-only NIE szerszy. SSH kluczem PASS. Zero zapisu zdalnego
  — root cause blokady 2026-08-22..09-08 NIE USTALONY; rotacja poswiadczen
    przed QR-G bez odnotowanej daty = UNKNOWN
  — NIE wykonano: pomiar runtime F-1 (monit), odswiezenie bloku Stan danych,
    pomiar pauzy nightly przez SSH
  — TO JEST JEDYNE MIEJSCE w tym pliku z warunkiem zamkniecia i granicami
    QR-G; MASTER, F-1 i pozycja db-data-reviewer.md tylko odsylaja tutaj.
    PELNY status zyje w docs/00 sekcja A
Workflow Foundation / checkpoint CLAUDE.md
Retro-audit okresu bez reviewerow
  — QR-F CLOSED 2026-09-09: C5/H9 skanonikalizowane w sekcji QR-F, reszta
    rozdysponowana; pelna lista werbatim pozostaje w artefakcie gitignored
Technical Enforcement Layer 1
  — zainstalowany lokalnie i WERSJONOWANY od QR-A
QR-A  canonical source Layer 1 + instalacja + weryfikacja
  — WYKONANE 2026-08-26, ZACOMMITOWANE I WYPCHNIETE (korekta 2026-08-27)
  — galaz feat/qr-a-layer1-source scalona jako 294ad54, przodek
    origin/feat/allegro-v2-322024; testy 118/0/1 SKIP; 4 reviewerow PASS
QR-B  Global Task Registry
  — WYKONANE 2026-08-28 commitem 6a6763a (scripts/registry/task_registry.sh,
    tests/task_registry_test.sh oraz obowiazek deklaracji w CLAUDE.md punkt 2);
    6a6763a jest przodkiem origin/feat/allegro-v2-322024
  — status canonical zapisany 2026-08-29; test PASS; 4 reviewerow
  — DoD z sekcji "QR-B .. QR-E" spelnione W ZAKRESIE DEKLARACJI: `list` zwraca
    to, co inne sesje ZADEKLAROWALY, a nie co faktycznie robia. Nic nie wymusza
    rejestracji — sesja niezarejestrowana jest niewidzialna
  — TO JEST JEDYNE MIEJSCE z PELNYM statusem QR-B (data, hash, dowod, granice)
    w tym pliku. Pozostale DWA — kolejka NEXT oraz naglowek sekcji
    "QR-B .. QR-E" — niosa sam fakt wykonania i odsylaja tutaj, celowo BEZ daty
    i hasha. Przy korekcie statusu trzeba ruszyc TO miejsce; tamte dwa tylko
    wtedy, gdy zmienia sie sam fakt wykonania. Powtorzony status z data i hashem
    juz raz wymusil korekte przy QR-A
  — granice, poziomy dowodu i otwarta polowa: docs/00 sekcja F
QR-D  Task Ownership dla kontrolowanych zapisow
  — WYKONANE 2026-09-01. PIERWSZY mechanizm ODMAWIAJACY na sciezce
    OBOWIAZKOWEJ: `register` i `update` sa wymagane przez CLAUDE.md punkt 2
    i to ONE odmawiaja. QR-B nigdy nie odmawial, QR-C odmawial przez guarda,
    ktorego nic nie wola
  — DWIE ROZNE REGULY: kolizja ZAKRESU = para WRITE <-> WRITE;
    kolizja NOSNIKA = wspolny worktree, gdy CO NAJMNIEJ JEDNA strona WRITE
    (decyzja operatora 2026-09-01; macierz w docs/00 sekcja G)
  — DoD punkt 4 (jeden WRITE na raz NIEZALEZNIE od rozlacznosci) NIE JEST
    ZMECHANIZOWANY — `mode` nie odroznia zapisu do plikow od zapisu do bazy.
    Ujawnione w naglowku skryptu i w `caveat_mode`. Do rozstrzygniecia
    przez operatora
  — enforcement spelniony wobec sesji KOOPERUJACYCH, NIE wobec aktora
    zlosliwego: rejestr NIE MA tozsamosci i NIE JEST security boundary.
    Swiadoma decyzja operatora, nie przeoczenie
  — TO JEST JEDYNE MIEJSCE z faktem wykonania QR-D w tym pliku.
    PELNY status zyje w docs/00 sekcja H i TAM sie go koryguje
  — Layer 1 NIETKNIETY; regresja bez zmian, --verify PASS
QR-C  stale-base + collision guard
  — WYKONANE 2026-08-30, DOMKNIETE 2026-08-31. Kwalifikator nie jest
    kosmetyka: 2026-08-30 rdzen detekcji stale-base byl jeszcze FAIL-OPEN
    (hex-owa nazwa refa jako approved_base — patrz pozycja
    `R1 BASE_JEST_REFEM` nizej), wiec DoD NIE bylo wtedy spelnione.
    Bez tego zdania dwa miejsca tego pliku orzekalyby rzeczy wzajemnie
    sprzeczne. Data domkniecia BEZ hasha i BEZ opisu — klauzula
    "JEDYNE MIEJSCE" ponizej zostaje nienaruszona
  — zakres: scripts/registry/task_guard.sh (nowy),
    FORMAT 2 + gramatyka sciezkowa w scripts/registry/task_registry.sh,
    tests/task_guard_test.sh (nowy), tests/task_registry_test.sh (rozszerzony)
  — pierwszy KONSUMENT rejestru: do QR-C pole `approved_base` bylo zapisywane
    i przez nikogo nieczytane
  — DoD z sekcji "QR-B .. QR-E" spelnione W ZAKRESIE DETEKCJI. Guard WYKRYWA;
    nic nie wymusza jego wywolania i — inaczej niz przy QR-B — zaden plik
    sterujacy nawet nie KAZE go wolac. `ACTIVE LOCAL = NO`, nie `PARTIAL`
  — TO JEST JEDYNE MIEJSCE w tym pliku z faktem wykonania QR-C.
    PELNY status (dowody, granice, model R1..R4, kwalifikacja legacy)
    zyje w docs/00 sekcja G i TAM sie go koryguje. Tutaj swiadomie BEZ
    hasha — powtorzony hash juz raz wymusil korekte przy QR-A
  — ZAPIS: patrz docs/00 sekcja G — DWIE OSIE, i tam sie je koryguje.
    `DONE` opisuje WYKONANA PRACE, nie stan zapisu. Bez tego odsylacza
    blok konczacy sie slowami "nastepny jest QR-D" autoryzowalby przejscie
    dalej bez ani jednego sygnalu o stanie zapisu; QR-A i QR-B mialy ten
    sygnal wprost. Swiadomie BEZ wartosci i BEZ daty — kopia wartosci
    perishable zlamalaby klauzule "JEDYNE MIEJSCE" dwie linie wyzej
    i przy pierwszym commicie trzeba by ruszyc dwa pliki zamiast jednego
  — Layer 1 NIETKNIETY: regresja bez zmian oraz --verify PASS
```

`DONE` dotyczy **wykonanej pracy w danym kroku**. Nie oznacza, że findingi
bezpieczeństwa zostały przez to zamknięte.

### NEXT — w tej kolejności

```
QR-A  wersjonowane canonical source Layer 1 + procedura instalacji i weryfikacji
      WYKONANE 2026-08-26, zacommitowane i wypchniete — nastepny jest QR-B
      (korekta 2026-08-27: warunek wejscia do QR-B jest spelniony)
QR-B  Global Task Registry
      WYKONANE — status i granice w bloku DONE wyzej
QR-C  stale-base + collision control
      WYKONANE — status i granice w bloku DONE wyzej
      oraz w docs/00 sekcja G; nastepny jest QR-D
QR-D  Task Ownership dla kontrolowanych zapisow (control plane)
      WYKONANE — status i granice w bloku DONE wyzej
      oraz w docs/00 sekcja H; nastepny jest QR-E
QR-E  Review Enforcement / wykrywanie obejsc
      REPLACED (Q11, 2026-09-07) — nosnik: polityka adaptera + review-generic
      + reviewerzy adaptera + helper-codex; wymaganie bezpieczenstwa zachowane
      jako polityka. Patrz sekcja "Q8 — TARGET" i "Q11 + Q12" wyzej
QR-F  FIX-FORWARD retro-audytu — CLOSED 2026-09-09 (C5+H9; C2/C3 -> BEZPIECZENSTWO)
QR-G  odzyskanie read-only verification DB i SSH
      WYKONANE — fakt i granice w bloku DONE wyzej; pelny status w docs/00
      sekcja A; sync db-data-reviewer.md: pozycja w sekcji BEZPIECZENSTWO
QR-H  pelna weryfikacja regresyjna i runtime
      PASS/CLOSED 2026-09-09 — safe regression sweep 0 regresji; fresh php83
      operator-run dry-run canary EXIT=0, zero DB mutation (post-check); core 0 UNKNOWN;
      QR-F wowczas STILL REAL, zamkniete 2026-09-09 (osobno); 322024 niewdrozone, poza zakresem
QR-I  GOLDEN CHECKPOINT — CLOSED 2026-09-09. Ciag QR-A..H rozstrzygniety
      (QR-F CLOSED+PUSHED); G-13 awans main WYKONANY w Q11. Post-golden, NIE
      blokery: rename/usuniecie galezi (osobna bramka), backup review 2026-09-30,
      QR-J (nightly), R14 (-> BEZPIECZENSTWO). Golden zdejmuje FROZEN z MPN / v3 /
      deployow spoza Quality Recovery
QR-J  kontrolowane wznowienie nightly automation
      CLOSED 2026-09-09 — VERIFIED RUNTIME: pelny 9-jobowy cykl 06:11-07:10 complete
      (sys_sync_runs 23-25), 0 error/fatal, 0 exit 5, delty +1/+3/+8 < SAFETY_LIMIT;
      build odswiezyl products (5116=4.05/0, orphan attrs 0, mapa producentow OK:
      0 Solarli fallback /215). Poza zakresem, nie blokery: suspect=1 pierwszy live
      (prod 6625); product_attributes i option_values poza cyklem (osobne joby)
```

### `QR-I` — treść canonical przeniesiona `2026-08-27`

**Status: CLOSED (GOLDEN CHECKPOINT, `2026-09-09`).** Ciąg Quality Recovery
QR-A..QR-H rozstrzygnięty; `QR-F` CLOSED i wypchnięty (`0a996f4` na `origin/main`);
G-13 (awans `main` do bazy kanonicznej) wykonany w Q11. Pozycje przeniesione jako
**post-golden standing items — NIE blokery golden:** rename/usunięcie gałęzi
(osobna bramka HUMAN_GATE; historia zabezpieczona tagami `archive/p11-*`,
`deployed/2026-08-21` na `origin`), przegląd backupu `2026-09-30` (koordynator,
przegląd — nie kasacja), `QR-J` (kontrolowane wznowienie nightly), `R14` (lista
wykluczeń deployu → sekcja BEZPIECZEŃSTWO). Golden **zdejmuje FROZEN** z MPN /
product identity, generatora v3 i deployów spoza Quality Recovery — dalszy
kierunek prac = decyzja operatora. Treść poniżej pozostaje jako zapis historyczny.

Zapisane **teraz**, nie „gdy dojdziemy do `QR-I`". Powód: te decyzje żyły dotąd
wyłącznie w pliku roboczym poza repo, który wolno skasować bez śladu — czyli
w antywzorcu opisanym w kroku pierwszym `QR-F`.

```
baza kanoniczna    main (od 2026-09-07, Q11 — G-13 wykonane)
                   do 2026-09-07: feat/allegro-v2-322024 (zapis historyczny nizej)
```

Nazwa gałęzi jest **świadomie myląca** — zakotwicza jeden kanał i jedną kategorię
jako domyślny kontekst całego projektu. Rename gałęzi **oraz** awans `main`
do roli bazy kanonicznej to **jedna odłożona bramka `G-13`**, należąca do `QR-I`.

**Przypisanie `G-13` do `QR-I` jest decyzją planu konsolidacji, nie odczytem
tego backlogu** — `QR-I` nigdzie nie ma zdefiniowanej zawartości. Zapisane jawnie,
żeby nie udawało ustalenia.

**Linia wdrożona** — `deployed/2026-08-21`, tag anotowany na `e643023`, wypchnięty
na `origin`. Znaczy stan wrapperów `scripts/cron/reconcile_*_apply.sh` potwierdzony
przebiegiem nocnym `2026-08-21`; **dokładna rewizja plików na hostingu nie została
zweryfikowana**. Odtwarzalne również bez tagu: drugi rodzic commita `17f6cc3`.

**Cztery drafty bez refu** — `0b1bc44`, `106d024`, `ac30b2e`, `c1e09e1`.
Utrwalone tagami `archive/p11-*`, wypchniętymi na `origin`. Bez tego przepadłyby
samoistnie około `2026-09-17`. Dwa z nich niosą blob-y `cron/*.php` w wersjach
roboczych, nieobecne w żadnym innym obiekcie.

**Reguła procesu do rozstrzygnięcia osobno:** „w worktree bazy kanonicznej się
nie implementuje — wchodzą tam wyłącznie merge, push i edycje docs przez
koordynatora". Jej miejscem jest `docs/07` albo `CLAUDE.md`, a oba są plikami
sterującymi AI. **Sygnalizowane, nierozstrzygane tym wpisem.**

**`R14` — do sekcji `BEZPIECZEŃSTWO — POZOSTAJE OTWARTE`:** lista wykluczeń deployu
musi zostać wyprowadzona **od nowa**. Katalog `E:\Programowanie\SolarLi` jest
źródłem ręcznego uploadu i zawiera pełny zrzut danych bazy, dwa pliki konfiguracji
z sekretami, 11 plików `.bak` nadpisujących pliki sterujące AI, 14 raportów
i 67 logów. Do wykluczeń dochodzi `.claude/reports/20260822-233814-retro-audit-etap-2b.md`.
Pełny inwentarz w planie konsolidacji.

**Termin backupu konsolidacji:** przegląd `2026-09-30`, odpowiedzialny —
**koordynator** (rola, nie osoba). Termin uruchamia **przegląd, nie kasację**.
Ścieżki katalogu backupu świadomie tu nie zapisujemy.

---

**`QR-G` jest jedyną pozycją tej kolejki, którą wolno uruchomić równolegle
na etapie ZGŁOSZENIA** — ma zewnętrzny czas oczekiwania (dostawca hostingu).
Samo zgłoszenie nie jest ani zapisem, ani zmianą kodu, ani deployem.
Weryfikacja i użycie odzyskanego dostępu pozostają szeregowe.
Warunkiem zamknięcia `QR-G` jest `SELECT CURRENT_USER()` oraz kontrola grantów
z wynikiem PASS/FAIL i odtworzeniem **tego samego** modelu read-only,
nie szerszego.

> **CLOSED 2026-09-09.** Nightly wznowione i zweryfikowane runtime (pełny 9-jobowy
> cykl `06:11`–`07:10` complete; patrz status `QR-J` wyżej i `docs/00`). Akapit
> poniżej to zapis historyczny sprzed wznowienia.

**`QR-J` nie ma dziś horyzontu czasowego.** Pauza kumuluje dług: `source_state`
degraduje się przez cały czas jej trwania. Jeżeli kolejka się przedłuży, należy
rozważyć ręczne reconciliation pod HUMAN_GATE, zamiast pozwolić mitygacji
narastać bez końca.

### NIE PODLEGA tej kolejce

```
sekcja BEZPIECZENSTWO tego pliku
pozycje RODO
```

**Te pozycje NIE są FROZEN i nie czekają na Golden Checkpoint.** Rotacja
poświadczeń, identyfikacja i zablokowanie konta write-capable oraz decyzja
o zgłoszeniu naruszenia są wykonalne **dziś**, bez dostępu Claude do bazy
i do SSH. Biegną równolegle do `QR-A` .. `QR-J`.

Jeden wyjątek był **techniczny, nie kolejkowy**: repo-side dodanie
`logs/.htaccess` było blokowane przez Layer 1. `QR-A` rozstrzygnęło to
**bez osłabiania reguły** — źródło pliku żyje w `deploy/logs-deny.htaccess`,
poza katalogiem logów. Pozycja bezpieczeństwa pozostaje otwarta do czasu
dowodu HTTP 403; patrz dopisek przy niej w sekcji BEZPIECZEŃSTWO.

### BLOCKED / FROZEN do Golden Checkpoint

```
dalsze prace nad sweepem STOCKS      mechanizm istniejacy dziala; zamrozone
dalsze prace nad sweepem IMAGES      sa NOWE prace i nowe encje,
                                     nie bieganie istniejacego kodu
dalsze zmiany biznesowe generatora   fix-forward bezpieczenstwa NIE miesci sie
                                     w tej pozycji i nie jest zamrozony
MPN / product identity
generator v3
deploye niezwiazane z Quality Recovery
```

Sekcja `## TERAZ` poniżej **nie jest już kolejnością wykonania**. Jej pozycje
pozostają otwarte, ale są podporządkowane tej kolejce; część z nich jest
jednocześnie wymieniona we `FROZEN` powyżej.

### QR-A. Wersjonowane canonical source Layer 1

Status: **WYKONANE `2026-08-26`, ZACOMMITOWANE I WYPCHNIĘTE** (korekta `2026-08-27`)

Gałąź `feat/qr-a-layer1-source`, odbita z `3bbd81a`, scalona jako `294ad54` —
przodek `origin/feat/allegro-v2-322024`. Testy: `118` zaliczonych, `0` błędów,
`1` jawny SKIP. Review: architecture, security, code i test — PASS.

Wcześniejszy zapis „WYKONANE LOKALNIE — NIEZACOMMITOWANE" był nieaktualny.
To było **trzecie** wystąpienie tego statusu w tym pliku; dwa pozostałe
(sekcja `MASTER`) poprawiono tą samą korektą.

- [x] dodać canonical source do repo — `scripts/githooks/pre-commit.sh`,
      `scripts/githooks/pre-merge-commit.sh`
- [x] procedura instalacji: **kopiowanie** do `common-dir/hooks/` przez
      `scripts/githooks/install_hooks.sh`. `core.hooksPath` **nie jest
      ustawiane**, a instalator **odmawia**, gdy ktoś je ustawił — inaczej
      instalacja byłaby cichym no-opem
- [x] procedura weryfikacji: `install_hooks.sh --verify` — porównanie bajtowe,
      obie sumy kontrolne, kontrola bitu `x`, provenance źródła; rozróżnia
      „brak pliku" / „inna treść" / „brak bitu x"
- [x] statusy `LOCAL COMMITTED` / `MERGED` mają od teraz desygnat
- [x] skrócić bloki „Co blokuje" i „Dowód" w `docs/00` sekcja `E` do odsyłacza
- [x] domknąć dwa drobiazgi z review: niespójne wyciszenie błędu przy odczycie
      blobu (usunięte `2>/dev/null`) oraz encje HTML w komentarzu
- [x] powtórzyć na treści zainstalowanej dziewięć scenariuszy E2E
- [x] wykonać E2E w worktree w **detached HEAD** — status zmieniony
      z `EXPECTED — NOT VERIFIED` na zweryfikowany
- [x] weryfikacja `pre-merge-commit` realnym merge'em non-FF: blokada, HEAD bez
      zmian, liczba rodziców bez zmian, odzysk przez `git merge --abort`,
      plus kontrola pozytywna merge'a bez artefaktu
- [x] wybrać i udokumentować strategię integracji `feat/shoper-foundation` —
      patrz tabela niżej
- [x] **zaprojektować wyjątek albo poprawkę reguły dla katalogów logów** —
      wyjątek zaprojektowany i **świadomie ODRZUCONY**. Reguła katalogu logów
      pozostała totalna; źródło pliku mieszka poza nim, w
      `deploy/logs-deny.htaccess`. Uzasadnienie niżej
- [x] cleanup sześciu śledzonych artefaktów `HANDOFF_*` / `TO_COORDINATOR_*`
      w roocie — wykonany przez staged delete, bez obchodzenia bramki.
      Usunięty też jedyny komentarz w kodzie odsyłający do jednego z nich
      (`cron/shoper_reconcile_product_images.php`)

**Pozycje otwarte wyniesione z `QR-A` — do rozstrzygnięcia osobno:**

- [x] dopisać procedurę instalacji hooków do `docs/07_OPERATOR_MANUAL.md` —
      **wykonane `2026-08-26` po jawnym `HUMAN_GATE` operatora**, w zakresie
      ograniczonym do: świeży klon, instalacja, `--verify`, oraz zastrzeżenie,
      że samo źródło w repo nie oznacza aktywnej ochrony. Żadna inna zasada
      w `docs/07` nie została zmieniona. `docs/07` jest plikiem sterującym AI
      wg `CLAUDE.md` punkt 5, więc zmiana przeszła przez `security-reviewer`
      i `architecture-reviewer`
- [x] **domknięte `2026-08-26`**: warunek odmowy używa `--get-all`, nie `--get`.
      Powód zapisany uczciwie: na Git `2.48.1` **zmierzono, że `--get` również
      zwraca `0`** przy kluczu wielowartościowym, więc opisywany fail-open
      na tej stacji **nie odtwarza się**. `--get-all` jest udokumentowanym
      sposobem obsługi wielu wartości i usuwa zależność od zachowania
      konkretnej wersji Gita. Regresja pokryta trzema parami scenariuszy:
      klucz zwykły, pusty i wielowartościowy, każdy w obu trybach
- [ ] asercja skutku wykonuje polecenie **zaszyte w teście**, a nie sparsowane
      z treści komunikatu. Lukę domyka sprzężenie z `case` na literale — gdyby
      komunikat się zmienił, `case` zawiedzie — ale ostrzejszy wariant istnieje
      i został pokazany w review: wyciągnąć polecenie z wyjścia
      (`sed -n 's/^  Rozwiazanie:  //p'`) i wykonać to, co instalator faktycznie
      wypisał. Do rozważenia przy następnej edycji harnessu
- [ ] po wykonaniu polecenia naprawczego harness sprawdza odblokowanie tylko
      trybu `install`, nie `--verify`. Oba tryby dzielą ten sam blok kontrolny
      przed rozgałęzieniem, więc ryzyko jest niskie, ale scena nie potwierdza
      tego wprost
- [ ] przy `core.hooksPath` ustawionym na pusty łańcuch komunikat drukuje samą
      linię wcięcia jako „wartość". Fail-closed zachowany (kod `2`),
      czytelność słaba — kosmetyka do sprzątnięcia przy okazji
- [ ] **ograniczenie testu `--get-all`, nazwane wprost.** Nowe scenariusze
      dowodzą poprawności bieżącego zachowania, ale **nie wykryją cofnięcia**
      `--get-all` z powrotem na `--get` — na Git `2.48.1` oba warianty dają
      identyczny wynik i kod wyjścia, więc podmiana przechodzi harness bez
      ostrzeżenia. Regresyjna ochrona zadziałałaby dopiero na wersji Gita,
      w której `--get` faktycznie zawodzi na kluczu wielowartościowym, a takiej
      nie ma na tej stacji. Waga niska: komentarz w kodzie i wpis wyżej mówią
      to samo, a scenariusz i tak dokumentuje poprawne zachowanie
- [ ] **usunąć liczbę zaliczonych asercji ze stempla w `docs/00` §E**, zamiast
      dokładać strażnika pilnującego jej zgodności. Rozstrzygnięcie z review:
      strażnik kazałby harnessowi czytać prozę dokumentu i wywracać się na jego
      formatowaniu, czyli wniósłby do `tests/` wiedzę o brzmieniu `docs/` — ta
      sama klasa wycieku, przed którą broni się `install_hooks.sh`. Sama liczba
      nie mówi nic o pokryciu, tylko ile razy wywołano asercję, więc przy
      rozjeździe najtańszą reakcją jest podbicie stempla, nie analiza.
      Kierunek: zostawić w `docs/00` §E polecenie uruchomienia, datę ostatniego
      przebiegu i wynik `PASS`, bez liczby. To zmiana w `docs/00`, poza
      zakresem tej delty — osobna decyzja
- [ ] **`docs/07` nie wskazuje aktora instalacji.** Plik jest ładowany do każdej
      sesji AI przez `CLAUDE.md`, a nowa sekcja podaje wykonywalne polecenie bez
      zdania, kto je uruchamia. Sesja AI mogłaby uznać instalację za „bezpieczny
      krok naprawczy", a instalacja zmienia egzekwowanie we **wszystkich**
      worktree, także na starszych gałęziach. Ryzyko jest dziś ograniczone,
      bo ścieżka szkodliwa jest fail-closed: zwykły `install` przy rozjeżdżonej
      kopii **odmawia**, a `--force` świadomie nie jest w instrukcji.
      Dopisanie „instalatora uruchamia operator" byłoby **nową regułą**
      w pliku sterującym AI, więc wykracza poza udzielony `HUMAN_GATE`
      i wymaga osobnej decyzji
- [ ] `docs/07` mówi skrótowo o katalogu `.git/hooks`; instalator celuje
      w `--git-common-dir`/hooks, a w podłączonym worktree `.git` jest plikiem,
      nie katalogiem. Zdanie następne niesie właściwy sens, więc to nieścisłość
      redakcyjna, nie błędna procedura
- [ ] wyjście instalatora zawiera ścieżki absolutne (`cel:`, `zrodlo:`,
      wartości `core.hooksPath`). Zachowanie zastane, nie nowe — przy wklejaniu
      wyniku do artefaktu obowiązuje redakcja z `CLAUDE.md` 1b
- [ ] kontrola `core.hooksPath` jest **per-worktree**: przy włączonym
      `extensions.worktreeConfig` inny worktree może mieć własną wartość,
      której to wywołanie nie zobaczy. Wąskie, wymaga celowego działania,
      nie jest regresją tej zmiany
- [ ] rozstrzygnąć konsekwencję wzorca `*_REPORT*`: reguła dopasowuje **nazwę
      bazową w całym drzewie**, więc zablokuje także plik kodu w rodzaju
      `cron/generate_report.php` czy `lib/ReportBuilder.php`. Dziś takich plików
      w repo nie ma, ale od `QR-A` reguła jest **wersjonowana, czyli trwała**,
      a jedynym wyjściem byłby rename albo `--no-verify`. To polityka
      odziedziczona z Layer 1, nie regresja `QR-A`

**Cleanup NIE zamyka wymiaru historii.** Pliki zniknęły z `HEAD`, ale zostają
w każdym commicie, który je zawiera; świeży klon i `git push` nadal je niosą.
Ten wymiar zamyka wyłącznie otwarta pozycja „przeskanować historię Git pod kątem
sekretów" z sekcji BEZPIECZEŃSTWO.

**Dlaczego wyjątek dla `logs/.htaccess` odrzucono.** Problemem zapisanym w tym
pliku jest „repo nie ma źródła pliku", a nie „plik musi leżeć pod `logs/`".
Wersjonowanie źródła poza katalogiem logów zamyka dokładnie ten problem przy
**zerowej** zmianie jedynej reguły, która jest totalna. Wyjątek wymagałby
dodatkowo allowlisty dyrektyw (bo reguła treści wykrywa tylko klucze prywatne,
a `.htaccess` bywa nośnikiem poświadczeń), czyli nowego kodu do utrzymania
i do review. Wariant z wyjątkiem pozostaje udokumentowany jako możliwy, gdyby
operator chciał plik w repo pod `logs/`: dwa wzorce na znormalizowanej ścieżce
przed blokiem `logs/*`, wyłącznie basename `.htaccess`, allowlista dyrektyw
fail-closed, komunikat kierujący do rozwiązania a nie do `--no-verify`.

**Integracja `feat/shoper-foundation` — ZMIERZONE (`2026-08-26`).**

Pomiar w repozytoriach tymczasowych, na hooku-atrapie logującym każde wywołanie.
Kolumna „artefakt w HEAD" mówi, czy plik `HANDOFF_*` z gałęzi bocznej wylądował
w drzewie po operacji.

```
wariant                     uruchomiony hook     artefakt w HEAD
merge --no-ff               pre-merge-commit     NIE  (blokada)
merge --squash + commit     pre-commit           NIE  (blokada)
merge --ff-only             ZADEN                TAK
rebase                      ZADEN                TAK
cherry-pick                 ZADEN                TAK
```

**Zbiór dopuszczalnych wariantów jest ograniczony a priori do tych, które
uruchamiają bramkę.** `rebase`, `cherry-pick` i `am` są zdyskwalifikowane
z definicji (patrz „Czego Layer 1 NIE chroni" w `docs/00`), fast-forward również.
Pomiar to potwierdza, a nie wybiera.

**Rekomendacja: `git merge --no-ff`.** Alternatywa: `--squash` z osobnym
`git commit`.

Stan gałęzi zmierzony read-only `2026-08-26`: `merge-base --is-ancestor` dawał
wynik negatywny w obie strony, rozjazd `6 / 1`, więc fast-forward był niemożliwy
i bramka wystąpiła niezależnie od intencji.

**ZAPIS HISTORYCZNY — scalenie wykonane `2026-08-27`.** Rozjazd urósł w międzyczasie
do `11 / 1` (QR-A dołożyło pięć commitów po stronie docelowej) i został scalony
commitem `17f6cc3` (`merge --no-ff`, drugi rodzic `e643023`). Delta: 5 plików,
`+347`, `-0`, zero konfliktów. Rozjazd wynosi dziś `0`.

To ilustruje ostrzeżenie zapisane wyżej: liczba `6 / 1` zestarzała się dokładnie
tak, jak przewidywał ten akapit. Liczby rozjazdu nie są stanem trwałym.

**Po scaleniu, PRZED pushem, obowiązkowa kontrola niezależna od hooka:**
`git ls-files` przefiltrowane wzorcami artefaktów i nazw sekretów. Layer 1
ma udokumentowane dziury na wszystkich pozostałych ścieżkach, więc pojedyncza
kontrola oparta wyłącznie na nim jest niewystarczająca.

Sam merge pozostaje **HUMAN_GATE** i nie jest częścią `QR-A`.

**HUMAN_GATE WYKONANY `2026-08-27`.** Operator zatwierdził scalenie po
zweryfikowaniu obu warunków wejścia: `install_hooks.sh --verify` PASS
(`pre-commit 37a2b52`, `pre-merge-commit 002fb06`) oraz czyste drzewo w worktree
docelowym. Wykonano `git merge --no-ff`, bez `--no-verify`. Weryfikacja po scaleniu:
`tests/reconcile_wrappers_test.sh` **52/52 PASS**, `tests/githooks_layer1_test.sh`
**PASS**, kontrola `git ls-files` wzorcami artefaktów i sekretów — **0 trafień**.

### QR-B .. QR-E. Kolejne warstwy enforcementu — WYMAGANIA, nie rozwiązania

Status: **`QR-B`, `QR-C` i `QR-D` WYKONANE — patrz blok `DONE`. `QR-E`
pozostaje `PLANNED / POC`**

Poniżej zapisane są **wymagania**. Nośnik techniczny każdego z nich zostanie
wybrany w osobnym projekcie i przejdzie własne review. **Nie przesądzamy dziś
mechanizmu** — poza `QR-B`, `QR-C` i `QR-D`, których nośniki są już wybrane;
status każdego w bloku `DONE`.

**Wymaganie `QR-B` poniżej pozostaje niezmienione celowo** — jest źródłem DoD,
z którym porównano implementację, a nie opisem tego, co powstało. Opis stanu
i granic mieszka w `docs/00_CURRENT_STATE.md`, sekcja `F`.

**Otwarta połowa `QR-B` — pozycja do zaplanowania:**

- [ ] **`.claude/skills/solarli-task/SKILL.md` nie niesie obowiązku rejestracji.**
      Zero trafień na `rejestr|registry|register` w **całym** pliku. `CLAUDE.md`
      punkt 2 obowiązek ma, więc formalnie obejmuje każdą sesję — ale sesja idąca
      checklistą z sekcji `3` skillu rejestru nie zobaczy.
      **Zamknięcie tej pozycji podnosi wyłącznie człon `SKILL.md` z `NO`.
      NIE podnosi statusu zbiorczego `ACTIVE LOCAL` na `YES`** — oś definiuje ten
      wiersz jako „czy jest faktycznie wywoływana przez narzędzie", a rejestru
      nie wywołuje żadne narzędzie i **nikt nie mierzy**, czy sesje go wołają.
      `YES` oparty na tym, że dwa dokumenty tak każą, byłby dokładnie tym
      przeszacowaniem, przed którym broni się §F.
      `SKILL.md` jest plikiem sterującym AI wg `CLAUDE.md` punkt 5 — własna
      bramka przed zapisem treści i **obaj** reviewerzy.
      Świadomie **nie** proponujemy strażnika w teście: test czytający prozę
      `SKILL.md` wniósłby do `tests/` wiedzę o brzmieniu pliku sterującego —
      ta sama klasa sprzężenia, którą projekt odrzucił przy liczbie asercji w §E.

**Otwarte pozycje wynikające z `QR-D` (`2026-09-01`):**

- [ ] **`worktree` porównywany z uwzględnieniem wielkości liter**, podczas gdy
      ścieżki są porównywane **bez**. Kierunek fail-open; dotyczy obu plików
      poza blokiem `WSPOLNE`, więc wymaga własnej bramki
- [ ] **`kompletny` / `wpis_kompletny` i stała `POLA`** — dwie kopie poza
      `WSPOLNE` (`W_*` vs `P_*`), bajtowa identyczność niemożliwa, rozjazd
      niepilnowany. Ujawnione w podsumowaniu harnessu
- [ ] **harness rejestru pod OBCIĄŻENIEM RÓWNOLEGŁYM bywa niedeterministyczny**
      (zmierzone: `319/6`, `323/2`, `317/8`, `325/0`). W izolacji `6/6`
      czystych przebiegów. Klasa znana z `docs/06` dla harnessu guarda,
      rozszerzona przez zamek, scenę sygnałową i wyścig pięciu procesów
- [ ] **DoD punkt 7 opisuje stan sprzed `QR-D`** („dziś reguła K guarda `mode`
      NIE CZYTA") — konwencja bloków wymagań, ale przy edycji nie powtarzać

**Otwarte pozycje wynikające z `QR-C`:**

- [ ] **ŻADEN plik sterujący nie każe wołać `task_guard.sh check`.** `QR-B`
      miał przynajmniej obowiązek `list` + `register` zapisany w `CLAUDE.md`
      punkt 2; `QR-C` nie ma **żadnego** — ani w `CLAUDE.md`, ani w `SKILL.md`.
      Dlatego `docs/00` §G podaje `ACTIVE LOCAL = NO`, a nie `PARTIAL`.
      Dopisanie obowiązku do pre-flight to zmiana **pliku sterującego AI**
      wg `CLAUDE.md` punkt 5: własna bramka przed zapisem treści i **obaj**
      reviewerzy. **Zamknięcie tej pozycji podniesie wyłącznie człon
      `CLAUDE.md` — NIE podniesie statusu zbiorczego na `YES`**, bo nadal nikt
      nie mierzy, czy sesje faktycznie wołają guarda. To ta sama pułapka
      przeszacowania, którą §F nazwał przy `QR-B`
- [ ] **`canonical_ref` nie ma instalatora ani właściciela.** Jest ręcznym
      plikiem w katalogu Gita, więc świeży klon startuje bez niego, a guard
      wtedy odmawia (fail-closed, zamierzone). Do rozstrzygnięcia: kto i kiedy
      go ustawia oraz co się dzieje, gdy baza kanoniczna zmieni się przy
      bramce `G-13` (rename gałęzi + awans `main`) — wtedy **trzeba go ruszyć
      ręcznie**, a nic o tym nie przypomni
- [ ] **`R3` jest dziś kontrolą martwą** — `canonical_ref` wskazuje gałąź,
      na której toczy się praca, więc przesuwa się z każdym commitem. Treść
      pojawi się dopiero w układzie `canonical → osobny worker`. Wiąże się to
      z regułą procesu „w worktree bazy kanonicznej się nie implementuje",
      która jest w tym pliku (sekcja `QR-I`) jawnie **nierozstrzygnięta**.
      Guard dlatego **ostrzega, a nie blokuje**
- [ ] **rozstrzygnąć, czy `K GALAZ` ma pozostać ostrzeżeniem.** Dwa aktywne
      wpisy na tej samej gałęzi w różnych worktree są dziś tylko sygnałem,
      bo Git odmawia podwójnego checkoutu — ale **tego założenia test nie
      mierzy**, jest przyjęte z dokumentacji Gita
- [ ] **guard nie wykonuje `git fetch`**, więc przy `canonical_ref` będącym
      refem remote-tracking odpowiedź jest tak świeża jak ostatni fetch.
      Guard o tym ostrzega. Czy `fetch` ma być częścią pre-flightu — osobna
      decyzja; `SKILL.md` wymienia go jako operację read-only, a ten plik ma
      już otwarty rozjazd co do tej kwalifikacji
- [ ] **czy `task_registry.sh` ma sygnalizować niezakotwiczony `approved_base`
      przy ZAPISIE.** Dziś rejestr przyjmie `--approved-base master` albo
      `HEAD`, a odmawia dopiero guard — wzorzec przyjęty dla `format: 1`
      (rejestr zapisuje, konsument odmawia). Uzasadnieniem **nie jest** koszt
      podbicia `FORMAT`: pole od `QR-B` znaczy „zatwierdzony commit bazowy",
      więc kontrola postaci egzekwowałaby istniejący kontrakt. Powodem jest to,
      że polityka konsumenta nie należy do generycznego magazynu deklaracji.

      **Waga NIE jest niska** — wcześniejszy zapis był tu zaniżony.
      `register` jest **obowiązkowy**, `check` nie jest wołany przez nic,
      a `list` **nie oznacza** takiego wpisu jako niespójnego (inaczej niż przy
      złej gramatyce `scope`). Jedyne obowiązkowe narzędzie pre-flightu nie
      pokaże więc tego problemu nigdy, a wpis z `approved_base: HEAD` może żyć
      w rejestrze bezterminowo. Fail-closed guarda pomaga wyłącznie wtedy,
      gdy guard biegnie.

      Rozważany wariant bez zmiany kontraktu pola i bez `FORMAT 3`:
      `register` / `update` drukuje **nieblokujące ostrzeżenie** (kod wyjścia
      `0`, wpis powstaje), więc informacja trafia do jedynego punktu, przez
      który sesja przechodzi obowiązkowo. **Nie jest to natomiast pretekst
      do przeniesienia `sprawdz_object_id` do bloku `WSPOLNE`** — guard
      i rejestr użyłyby go do dwóch różnych rzeczy (odmowa vs sygnał),
      a dzielenie funkcji o dwóch umowach to początek długu, który
      bloki właśnie zamknęły
- [x] ~~**ref o nazwie złożonej z samych znaków hex omija kontrolę postaci**~~ —
      **DOMKNIĘTE `2026-08-31`** jako `R1 BASE_JEST_REFEM` w `task_guard.sh`.
      Pozycja została wpisana jako otwarta z wagą **NIE niską**: zmierzono, że
      hex-ref jako `approved_base` zostawiał `R1`, `R2`, `R3` **i** `R4`
      przechodzące bez końca (gałąź przesunięta o osiem commitów, guard nadal
      `BRAK PRZESZKOD` kodem `0`). To był **fail-open w rdzeniu DoD `QR-C`**
      — stale-base detection — więc domknięcie nie było kosmetyką ani
      hardeningiem ponad zakres, tylko warunkiem prawdziwości `QR-C`.

      Mechanizm: `git rev-parse --symbolic-full-name` zwraca pustkę dla wartości
      rozwiązującej się do obiektu i pełną ścieżkę `refs/…` dla każdej nazwy
      refa. **Bez nowej zależności** — guard używa tej samej komendy przy
      `canonical_ref`. Obejmuje tagi (`refs/tags/…`) i nazwy ambiwalentne
      (gałąź nazwana jak skrócony SHA — blokowana świadomie, fail-closed).

      Dowód pokrycia jest **mutacyjny, nie ilościowy**: po neutralizacji tej
      kontroli sceny `T-B1h`/`T-B1i`/`T-B1j` zawodzą, a `T-B1i` wraca kodem `0`,
      odtwarzając stan sprzed poprawki; kontrole pozytywne `T-B1k` (ten sam
      commit podany jako pełny i skrócony SHA) przechodzą w OBU wariantach,
      więc sceny rozróżniają ref od commita. `T-B1l` pilnuje, że hex spoza
      repozytorium pozostaje `BASE_UNKNOWN`. Pełny opis: `docs/00` sekcja `G`.

      **NIE zamyka to pozycji sąsiedniej** o sygnalizowaniu niezakotwiczonego
      `approved_base` przy ZAPISIE — `task_registry.sh` nadal przyjmie
      `--approved-base deadbeef`, a odmawia dopiero konsument. Wzorzec
      „rejestr zapisuje, konsument odmawia" pozostaje nietknięty.
- [ ] **`sprawdz_z_listy` i `bezpieczny` są zduplikowane POZA blokami
      `WSPOLNE-A` / `WSPOLNE-B`**, więc ich rozjazd nie jest pilnowany.
      `bezpieczny` ma celowo różną szerokość obcięcia (80 w rejestrze,
      120 w guardzie), więc nie da się jej wciągnąć do bloku bez decyzji,
      która wartość jest właściwa. Harness wypisuje tę lukę w podsumowaniu.

      **Doprecyzowane `2026-08-30`:** ZACHOWANIE `bezpieczny` jest od tej rundy
      pokryte po stronie guarda (scena `T-ESC`: bajt `ESC` z pliku rejestru nie
      wychodzi na terminal). Niepilnowana pozostaje **ZGODNOŚĆ obu kopii** —
      to dwie różne rzeczy i zamknięcie pierwszej nie zamyka drugiej.
      Do listy funkcji poza blokami dochodzą osłony `_kontrola*`, które
      w obu plikach mają **odwrotny kierunek `tr`**, więc z założenia nie mogą
      trafić do bloku wymagającego identyczności bajtowej
- [ ] **regresja WYDAJNOŚCI guarda jest dziś niewykrywalna.** Całe uzasadnienie
      przepisania `przetnij()` było **adopcyjne** („narzędzie chodzące minuty
      nie będzie wołane"), więc spowolnienie jest tu regresją funkcjonalną —
      a harness nie mierzy czasu ani jednym przypadkiem. Liczby `167 s` / `36 s`
      / `14 s` w `docs/00` §G są pomiarem jednorazowym i **celowo nie noszą
      stempla `zweryfikowano:`**. Do rozstrzygnięcia: scena z hojnym progiem
      (np. `6` wpisów × `12` ścieżek poniżej `60 s`) kontra świadome
      pozostawienie tej klasy poza testami
- [x] ~~**reguła `K` nie czyta pola `mode`.**~~ — **ZAMKNIĘTE `2026-09-01`
      przez `QR-D`.** Kolizję **zakresu** tworzy wyłącznie para `WRITE` ↔
      `WRITE`, więc dwa taski `READ-ONLY` na tym samym pliku przechodzą.
      Wspólny **worktree** jest regułą osobną — kolizja NOŚNIKA — i blokuje,
      gdy **co najmniej jedna** strona jest `WRITE` (decyzja operatora
      `2026-09-01`; macierz w `docs/00` §G). Nierozpoznany albo pusty `mode`
      aktywnego wpisu nadal liczy się jak kolidujący — `UNKNOWN` pozostaje
      fail-closed po obu stronach porównania
- [ ] **`check` drukuje ścieżki absolutne** (katalog rejestru przy każdym
      przebiegu, `Popraw plik:` przy błędzie `canonical_ref`). Zachowanie
      odziedziczone po `list` z `QR-B`, więc **nie jest regresją** — ale `check`
      jest powierzchnią przeznaczoną do wklejania do handoffu, więc albo
      redakcja przy każdym użyciu (`CLAUDE.md` 1b), albo skrócenie ścieżki
      do postaci względnej wobec roota repo.

      Wariant wart rozważenia, wyprowadzony z doktryny samego narzędzia:
      `check` drukuje w wyjściu caveat o `mode` i o „kod 0 nie dowodzi", bo
      dokumentacji „nikt nie czyta przy dziesiątym wywołaniu". Obowiązek
      redakcji jest tej samej klasy, a jako jedyny mieszka wyłącznie w docs
- [ ] **`list` drukuje `updated_at` i `created_at` SUROWO** —
      `task_registry.sh` nie ma tych dwóch pól w liście `POLA`, więc pętla
      kontroli spójności ich **nie sprawdza**, a `updated_at` trafia na stdout
      w wierszu uznanym za zdrowy. Wpis poprawiony ręcznie (a `README` wprost
      każe poprawiać ręcznie, na stacji windowsowej) z `CR` albo `ESC` w tym
      polu wypuści je na terminal. To dokładnie model zagrożenia opisany nad
      `bezpieczny()`: `CR` pozwala nadpisać początek wiersza i pokazać
      `RELEASED / READ-ONLY` dla taska, który jest `RUNNING / WRITE`.
      **Zastane w `QR-B`, NIE wprowadzone przez `QR-C`.** Guard tej dziury
      nie ma — `wczytaj` w ogóle nie czyta tych pól
- [ ] **`bezpieczny()` nie filtruje zakresu C1** (`0x80`–`0x9F`, w tym `0x9B`
      = ośmiobitowy `CSI`, czyli start sekwencji sterującej **bez** bajtu
      `ESC`). Na terminalu UTF-8 nieinterpretowane, więc ryzyko realne jest
      dziś niskie — ale scena `T-ESC` szuka wyłącznie `\033`, więc regresja
      w tym wymiarze byłaby niewidoczna. Do rozstrzygnięcia razem z pozycją
      o rozjeździe dwóch kopii `bezpieczny`
- [ ] **`tests/task_guard_test.sh` nie jest odporny na równoległe obciążenie
      stacji.** Zmierzone przez code-review: przy uruchomieniu razem z innymi
      ciężkimi zadaniami pojedyncze asercje potrafią dać niedeterministyczny
      `FAIL` (obserwowane na `T-CASE`, `T-G1d`, `T-ESC`), przy 5/5 czystych
      przebiegach w izolacji i poprawnej logice w 400/400 oraz 1500/1500
      powtórzeniach. **Nie jest to defekt kodu produkcyjnego**, ale ma skutek
      praktyczny: harnessu nie wolno uruchamiać równolegle z innymi zadaniami,
      bo pojedynczy przebieg może dać fałszywy sygnał w mutation-testingu.
      Do rozstrzygnięcia, czy udokumentować to w nagłówku harnessu
- [ ] **rozstrzygnąć, czy `list` ma pokazywać kolumnę `format`.** Dziś trzy
      narzędzia dają trzy różne werdykty o tym samym wpisie (`format: 1`
      + aktywny): `list` mówi „zdrowy", `update` odmawia, guard blokuje.
      Operator nie widzi z `list`, które wpisy zablokują guarda, dopóki guard
      mu ich nie wymieni. Dodanie kolumny to zmiana zachowania `list`,
      zamrożonego kontraktem QR-C — osobna decyzja
- [ ] **własny wpis `RELEASED` daje `BRAK PRZESZKOD` bez słowa komentarza.**
      Guard nie mówi, że pracujesz bez ważnego roszczenia. Kolizje z cudzymi
      aktywnymi wpisami nadal łapie, więc to luka **informacyjna**, nie
      fail-open
- [ ] **`branch: DETACHED` jest wieloznacznikiem** — `R4` spełnia się dla
      **dowolnego** odłączonego commita, więc dla `SolarLi-readonly` niesie
      prawie zero informacji

```
QR-B  GLOBAL TASK / WORKTREE COORDINATION
      rejestr zadan widoczny ze WSZYSTKICH worktree
      sesja ma moc ustalic, co robia pozostale

QR-C  STALE-BASE + COLLISION DETECTION
      wykrycie, ze commit bazowy sie zmienil
      albo ze inna sesja tyka ten sam zakres
      dzis punkt 4 CLAUDE.md NIE wykrywa edycji tego samego pliku
      w dwoch worktree

QR-D  TASK OWNERSHIP DLA KONTROLOWANYCH ZAPISOW (CONTROL PLANE)

      ROLE — rozlaczne:
        MAIN TASK OWNER   jeden na zakres; jedyny odpowiedzialny za finalne
                          zmiany i jedyny wykonujacy kontrolowany DB/API WRITE
        reviewer/research WYLACZNIE READ-ONLY, dowolna liczba rownolegle
        implementer       jawnie delegowany, ROZLACZNY podzakres.
        (subagent)        NIGDY nie wykonuje zapisu do bazy ani wywolania API
                          zmieniajacego stan — nie ma kanalu do operatora,
                          wiec nie moze przejsc bramki z CLAUDE.md punkt 8

      ZERO dwoch rownorzednych glownych workerow nad tym samym
        konfliktujacym zakresem

      DELEGACJA JEST HANDOFFEM, NIE ZAGNIEZDZENIEM — owner NAJPIERW zweza
        wlasny zakres, dopiero potem child go bierze. Zakres zawierajacy sie
        w zakresie ownera = drugi owner = ZABRONIONE

      ROZLACZNY `scope` NIE DOWODZI ROZLACZNOSCI DANYCH — dlatego dla samego
        zapisu do bazy i API zmieniajacego stan obowiazuje regula ostrzejsza:
        jeden taki writer na raz wsrod aktorow control-plane

      OBOWIAZKOWA sciezka pre-flight ODMAWIA fail-closed drugiemu
        konfliktujacemu MAIN OWNEROWI — WARUNEK KONIECZNY, nie cecha dodatkowa

      HUMAN_GATE z CLAUDE.md punkt 8 pozostaje BEZ ZMIAN — ownership
        odpowiada KTO, bramka odpowiada CZY WOLNO

      ownership widoczny ze WSZYSTKICH worktree TEGO repozytorium
        (worktree != klon — ograniczenie odziedziczone po QR-B)

      POZA ZAKRESEM, JAWNIE:
        concurrency produkcyjnych jobow i cronow          -> F-RJC
        rozdzial srodowisk TEST/DEV vs PROD               -> F-ENV
        model workflow -> task -> subtask                 -> QR-E
        wymuszenie samego WEJSCIA w sciezke pre-flight    -> future
                                                             control-plane
                                                             activation
                                                             (PO zamknieciu
                                                             QR-D, osobny sync)

QR-E  REVIEW ENFORCEMENT / WYKRYWANIE OBEJSC
      kontrola, czy obowiazkowe review faktycznie sie odbylo
      wykrywanie uzycia --no-verify
```

**Ustalenie, które musi przetrwać do projektowania `QR-D`:** zapis do bazy
i wywołanie API **nie przechodzą przez Gita**, a produkcyjny writer na hostingu
nie ma ani sesji, ani repozytorium. Po redefinicji `QR-D` (`2026-08-31`) nie jest
to już przeszkodą: produkcyjny writer należy do `F-RJC`, a **wszyscy** aktorzy
`QR-D` mają sesję i repozytorium. Nośnika to nie przesądza.

### QR-D. DoD — definition of done

Status: **WYKONANE `2026-09-01`** — patrz `docs/00` sekcja `H`.
Blok wymagań i DoD poniżej pozostaje **niezmieniony celowo**: jest źródłem,
z którym porównano implementację, a nie opisem tego, co powstało (ta sama
konwencja co przy `QR-B`).

```
 1. SOURCE VERSIONED
    mechanizm ownershipu ma wersjonowane zrodlo w repo

 2. ROLE ROZROZNIONE W MECHANIZMIE, NIE TYLKO W PROZIE
    role z bloku wymagan wyzej rozroznia mechanizm po danych, na ktorych
      faktycznie decyduje
    trzy postacie delegacji rozstrzygniete jednoznacznie:
      child w INNYM worktree, po handoffie zakresu        -> PRZECHODZI
      subagent w TYM SAMYM worktree, bez wlasnego wpisu   -> nie ma czego
                                                            porownywac
      child z wpisem przy zachowanym szerszym zakresie
        ownera                                            -> DENY
    `dependencies` NIE bierze udzialu w decyzji — jest wolnym tekstem,
      nieczytanym przez regule i wpisywanym przez samo dziecko

 3. ZAKRES AKTOROW — nazwany POZYTYWNIE i NEGATYWNIE
    OBEJMUJE      sesje AI, subagentow, operatora
    NIE OBEJMUJE  produkcyjnych jobow i cronow aplikacji  -> F-RJC

 4. JEDEN WRITER DB/API NA RAZ WSROD AKTOROW CONTROL-PLANE
    ownership zakresu NIE WYSTARCZA dla samego zapisu: `scope` jest lista
      SCIEZEK PLIKOW, a dwa rozlaczne zakresy pisza do TEJ SAMEJ tabeli
      (cron/shoper_reconcile_products.php i cron/shoper_build_products.php
       -> oba do `products`)
    dlatego dla zapisu do bazy i API zmieniajacego stan obowiazuje regula
      ostrzejsza niz ownership zakresu

 5. ENFORCEMENT NA SCIEZCE OBOWIAZKOWEJ          <-- WARUNEK KONIECZNY
    normalna, wymagana sciezka pre-flight MUSI fail-closed ODMOWIC drugiemu
      konfliktujacemu MAIN OWNEROWI
    odmowa = niezerowy kod wyjscia ORAZ BRAK zapisu roszczenia
    ta sama odmowa przy ZMIANIE wpisu tworzacej konflikt (podniesienie `mode`
      do WRITE, poszerzenie `scope`) — inaczej bramka jest omijalna dwoma
      poleceniami zamiast jednego
    mechanizm NIE MOZE polegac na tym, ze agent PAMIETA o sprawdzeniu

    PRECEDENS, KTOREGO NIE WOLNO POWTORZYC:
      QR-B  rejestracja zapisuje i NIGDY nie odmawia
      QR-C  guard odmawia, ale NIC nie wymaga jego wywolania
            (docs/00 sekcja G: ACTIVE LOCAL = NO)
    QR-D jest inna klasa WYLACZNIE wtedy, gdy odmawia sciezka OBOWIAZKOWA.
    Bez tego QR-D NIE MOZE zostac uznany za wykonany

 6. ATOMOWOSC DECYZJI O KONFLIKCIE
    skan wpisow, decyzja i zapis roszczenia musza byc ATOMOWE wobec innych
      rejestracji; zajecie nazwy pojedynczego wpisu tego NIE ZAPEWNIA
    dwie rownoczesne rejestracje o kolidujacym zakresie: DOKLADNIE JEDNA
      moze sie powiesc
    sekcja krytyczna BEZ TTL i BEZ autoretry

    RECOVERY JEST FAIL-CLOSED I NALEZY DO CZLOWIEKA:
      sesja zablokowana NIE MOZE uznac zamka za stale ani go usunac —
        byloby to obejscie enforcementu, ktory ten zamek realizuje
      usuniecie wymaga jawnej decyzji koordynatora albo operatora,
        PO weryfikacji, ze zadna rejestracja ani aktualizacja nie trwa
      komunikat odmowy jest DIAGNOSTYCZNY; wykonywalna recepta usuniecia
        jest w nim ZABRONIONA (asercja negatywna w testach)

 7. SEMANTYKA `mode` ROZSTRZYGNIETA — READ-ONLY NIE JEST BLOKOWANY
    dzis regula K guarda `mode` NIE CZYTA, wiec dwa taski READ-ONLY na tym
      samym zakresie dostaja blokade, choc CLAUDE.md punkt 3 zezwala na
      odczyt diagnostyczny w trakcie cudzego WRITE
    QR-D musi to rozstrzygnac, a nie dolozyc trzeciej semantyki obok
      istniejacych — patrz otwarta pozycja o regule K wyzej
    zastrzezenie zostaje: liczby zebrane w trakcie cudzego WRITE nie nadaja
      sie na `zweryfikowano:`

 8. TESTED — DOWOD OBEJMUJE SCIEZKE NEGATYWNA
    testy lokalne, BEZ zywej bazy i BEZ hostingu
    sceny wymagane minimalnie:
      drugi MAIN OWNER na kolidujacym zakresie            -> DENY
      reviewer READ-ONLY na tym samym zakresie            -> wg punktu 7
      delegowany implementer, INNY worktree, po handoffie -> PRZECHODZI
      delegowany implementer, TEN SAM worktree            -> DENY
      child z wpisem, owner zachowuje szerszy scope       -> DENY
      update podnoszacy `mode` do WRITE w konflikcie      -> DENY
      update poszerzajacy `scope` w konflikt              -> DENY
      wpis RELEASED nie blokuje                           -> PRZECHODZI
      zamek zajety -> rejestracja ODMAWIA, wpis NIE POWSTAJE
      zamek zwolniony po sukcesie ORAZ po odmowie z kolizji
      przerwanie sygnalem w sekcji krytycznej -> zamek zwolniony
      komunikat odmowy: sciezka zamka + czas modyfikacji + zdanie o decyzji
        czlowieka; ASERCJA NEGATYWNA: BRAK wykonywalnego polecenia usuniecia
      ZERO autoretry: dokladnie jedna proba zajecia zamka
      N rownoleglych rejestracji o kolidujacym zakresie -> DOKLADNIE JEDNA
        konczy sie kodem 0, powtorzone K razy
    pokrycie mierzone MUTACJAMI, nie liczba asercji (precedens QR-A/B/C)

 9. FINAL REVIEW
    wg macierzy CLAUDE.md punkt 5

10. STATUS ZAPISANY BEZ PRZESZACOWANIA — I BEZ ZANIZENIA
    os LOCAL TOOLING; status zbiorczy nie mocniejszy niz najslabszy czlon
    `OWNERSHIP EXISTS != SESJE GO RESPEKTUJA` zostaje jako GRANICA, ale NIE
      jest powodem do obnizenia punktu 5
    QR-D zamyka enforcement NA SCIEZCE WYMAGANEJ; wymuszenie samego WEJSCIA
      w te sciezke nalezy do future control-plane activation PO QR-D
    `ACTIVE LOCAL` dla QR-D nie moze byc `NO` — to bylby powtorzony QR-C
    SAM ZAPIS NICZEGO NIE EGZEKWUJE: do czasu implementacji guard nadal nie
      jest przez nic wolany, a SKILL.md nadal nie zna rejestru. Zmienila sie
      DOKTRYNA, nie egzekwowanie
```

**Czego w DoD celowo NIE MA:**

```
DDL wykonany                       NIE — jesli mechanizm go wymaga: QR-G
kod wdrozony na hosting            NIE — deploy jest osobna bramka i nie jest
                                   pozycja zadnej kolejki QR-
prawdziwy nocny cykl przebiegl     NIE — QR-J jest PO QR-D; wpisanie tego
                                   odtwarza zaleznosc CYKLICZNA
VERIFIED RUNTIME                   NIE — najwczesniej QR-H
okno 03:00 -> koniec buildera      NIE — USUNIETE decyzja operatora 2026-08-31
concurrency produkcyjnych cronow   NIE — F-RJC
architektura srodowisk             NIE — F-ENV
model workflow -> task -> subtask   NIE — QR-E
```

**Dlaczego okna nie ma — żeby nie wróciło.** Było następstwem starej, błędnie
szerokiej koncepcji globalnego One Writer. Produkcyjne crony mają docelowo
działać stale i z różnymi częstotliwościami, więc **warstwa control-plane nie
może opierać bezpieczeństwa na godzinach, w których crony rzekomo nie działają.**
Zmierzony harmonogram nocnego pipeline pozostaje w `docs/00` jako opis runtime,
**nie jako reguła bezpieczeństwa `QR-D`.** Ochrona pracy AI przed produkcją
należy do `F-ENV`, koordynacja jobów do `F-RJC`.

### F-RJC. Runtime Job Concurrency

Status: **OTWARTE — wymaganie ZGŁOSZONE, mechanizm NIEZAPROJEKTOWANY**

**NIE należy do kolejki `QR-A`..`QR-J` i NIE jest `FROZEN`.** Przypisanie do
etapu jest decyzją operatora, nie odczytem tego pliku.

Produkcyjne zadania aplikacji są niezależnymi procesami i docelowo mają biec
**równolegle, stale i z różnymi częstotliwościami** — np. `orders` co 2 minuty
obok stocków i produktów. Konflikty należy blokować **wyłącznie tam, gdzie
istnieje rzeczywista wspólna powierzchnia danych lub operacji**, nie globalnie.
Globalna serializacja została **odrzucona decyzją operatora** (`2026-08-31`);
`QR-D` jej nie realizuje i nie wolno jej tam wprowadzać z powrotem.

Zmierzone przesłanki i wynikające z nich hazardy
(`zweryfikowano: 2026-08-31`, `HEAD 398f9fd`) — fakty, nie projekt:

```
N1  9 niezaleznych wyzwalaczy zegarowych + mutex per skrypt + brak kolejki:
    etap przeciagniety powoduje, ze nastepny trafia na LOCKED i konczy sie
    bez pracy. Builder robi to KODEM 0 -> pominiecie WYGLADA JAK SUKCES
N2  ownership nie przezywa granicy procesu: lib/CronLock.php to
    SELECT GET_LOCK(name,0), czyli blokada wiazana z SESJA POLACZENIA,
    a lib/Db.php nie uzywa ATTR_PERSISTENT -> nowe polaczenie na proces.
    build_until_no_work.sh robi do MAX_ITER=40 procesow PHP, kazdy z wlasnym
    acquire+release -> do 39 szczelin w JEDNYM etapie
N3  logs/shoper_producers_map.json — build_until_no_work.sh broni sie
    prechckiem PRZED KAZDA iteracja, bo shoper_fetch_producers moze nadpisac
    plik rownolegle; objaw braku sekwencjonowania na wspolnej powierzchni
N4  skrypty Allegro (allegro_generate_offer_v2, allegro_fetch_category_
    parameters, allegro_fetch_order) maja ZERO CronLock, a wszystkie trzy
    wykonuja UPDATE alg_accounts SET refresh_token — wiec kazde wywolanie
    API Allegro jest TAKZE zapisem do bazy, poza jakimkolwiek mutexem

granulacja dzis      12 nazw blokad, per skrypt; ZERO nazwy globalnej
tozsamosc cyklu      --cycle-id znaja 3 z 9 etapow nocnych; producers,
                     option_values, 4 reconcilery i builder — NIE
ograniczenie dPanel  wpis CRON przyjmuje SCIEZKE, NIE przyjmuje argumentow
```

- [ ] wybrać jednostkę konfliktu (tabela? encja? zasób API?) — dziś nie istnieje
- [ ] rozstrzygnąć `N1`..`N4`
- [ ] ustalić, czy harmonogram pozostaje oknem czasowym, czy staje się kolejką

Analiza mechanizmów z `2026-08-31` powstała pod **starą** definicję `QR-D`;
jej ponowne użycie wymaga przemierzenia pod właściwe pytanie.

### F-ENV. Rozdział środowisk TEST/DEV vs PROD

Status: **OTWARTE — zgłoszone przez operatora `2026-08-31`**

Docelowo praca AI ma rozróżniać TEST/DEV od PROD. **Zasada: normalna praca AI
nie odbywa się swobodnie na bazie produkcyjnej.**

```
Zmierzona przeslanka: jest JEDNA baza `yu7ru4_integrator`. CLAUDE.md i docs/00
mowia to zgodnie. Dzis jedyna ochrona sa: read-only konto `xeto7t_cloude`
(HARD RULE) oraz bramka z CLAUDE.md punkt 8 — czyli kontrola DOSTEPU
i kontrola DECYZJI, ale ZERO rozdzialu SRODOWISK.
```

**Zależność, którą trzeba znać.** Po usunięciu okna `03:00` → koniec buildera
z `QR-D` (decyzja operatora, `2026-08-31`) **`F-ENV` jest jedyną pozycją
adresującą ochronę pracy AI przed produkcją.** Do czasu jej rozstrzygnięcia
obowiązują wyłącznie HARD RULE i bramka z punktu 8 — i to jest świadomie
przyjęty stan, a nie przeoczenie.

- [ ] rozstrzygnąć, czy powstaje osobna baza / schemat TEST
- [ ] ustalić, jak worker rozpoznaje, na czym pracuje
- [ ] ustalić, co wolno na PROD i pod jaką bramką

Architektury w tej pozycji nie projektujemy.

### QR-F. FIX-FORWARD pozycji CRITICAL/HIGH z retro-audytu

Status: **CLOSED** — QR-F proper obejmował dwie pozycje kod-rozstrzygalne (C5, H9);
obie naprawione. C2 i C3 rozstrzygnięte przez operatora jako MOVED OUT do sekcji
BEZPIECZEŃSTWO; pozostałe historyczne findingi przypisane do właściwych obszarów
(Q11 / QR-G / QR-J / BEZPIECZEŃSTWO) i **nie blokują QR-F**. Patrz „Zamknięcie
QR-F — C5 + H9" niżej.

Layer 1 **nie naprawił żadnej** pozycji z retro-audytu — dołożył kontrolę na inne
ryzyko. Pozycje CRITICAL/HIGH zostały rozstrzygnięte dopiero później: C5 i H9
przez QR-F (niżej), reszta rozdysponowana poza QR-F.

- [ ] **KROK PIERWSZY: przenieść listę CRITICAL/HIGH do tego pliku jako treść
      canonical.** Dziś wynik retro-audytu żyje w artefakcie gitignored, który
      wg `CLAUDE.md` 1b **nie jest źródłem prawdy i nie może być zależnością**.
      Backlog odsyłający do pliku, który wolno skasować bez śladu, jest kolejką
      bez treści.

Podział findingów jest **obowiązkowy** i decyduje o tym, co wolno tknąć w `QR-F`,
a co czeka na `QR-G`:

- do FIX-FORWARD w `QR-F` wchodzi finding, dla którego **oba** warunki są
  prawdziwe: **diagnoza rozstrzygalna wyłącznie z kodu** ORAZ **test wykonalny
  bez bazy i bez hostingu** (lint, test funkcji czystej, kontrola deklaracji)
- findingi wymagające **wartości z bazy, hostingu albo przebiegu runtime**
  pozostają **BLOCKED** do `QR-G`
- **w razie wątpliwości finding jest `runtime-blocked`** — kwalifikacja
  jest fail-closed
- **żadnych ID, mapowań, wartości ani założeń runtime nie wolno zgadywać** —
  brakujący dowód oznacza pozycję zablokowaną, nie pozycję do oszacowania

Kwalifikację findingu **CRITICAL/HIGH zatwierdza security-reviewer albo
HUMAN_GATE.** Sesja, która chce naprawić finding, nie kwalifikuje go sama.

Przy każdym findingu przenoszonym do `QR-F` należy zapisać, na jakiej podstawie
uznano go za rozstrzygalny bez runtime.

**Wynik `QR-F` zatrzymuje się na `LOCAL COMMITTED`.** Nie wolno mu nadać
`DEPLOYED` ani `VERIFIED RUNTIME` przed `QR-G` i `QR-H`.

**Część pozycji bezpieczeństwa nie należy ani do `QR-F`, ani do `QR-G`** —
rotacja `client_secret`, rotacja lub zablokowanie konta write-capable oraz
decyzja RODO są wykonalne bez dostępu Claude do bazy i SSH. `QR-G` nie może
być uzasadnieniem ich odkładania.

#### Zamknięcie QR-F — C5 + H9

`zweryfikowano: 2026-09-09` (statycznie + testy lokalne, bez bazy i bez sieci).
Recovery rebase retro-audytu (`.claude/reports/20260822-233814-retro-audit-etap-2b.md`,
artefakt gitignored — NIE źródło prawdy) sklasyfikował pozycje CRITICAL/HIGH wobec
LIVE kodu na `main`. Do FIX-FORWARD w QR-F kwalifikują się tylko dwie: kod-rozstrzygalne
i testowalne bez bazy/hostingu. Kwalifikacja przez **HUMAN_GATE** (task operatora
„QR-F MINIMAL FIX", wskazał C5 i H9 jako zakres) — sesja nie kwalifikowała sama.

**C5 — CLOSED — niekotwiczone markery LOCKED/NO_WORK w `scripts/cron/build_until_no_work.sh`.**
Wrapper wykrywał markery buildera przez `case "$wyjscie" in *LOCKED*` / `*NO_WORK*`
(dopasowanie substringu na CAŁYM wyjściu). Przypadkowy tekst w zwykłym wyjściu
buildera (np. nazwa/SKU produktu ze Shopera — builder wypisuje je surowo,
`cron/shoper_build_products.php:931`) dawał fałszywy exit 0 przy niedokończonym
buildzie. Podstawa „bez runtime": czysty shell, test bez bazy/hostingu.
Fix: dopasowanie zakotwiczone do linii (`^LOCKED$`, `^NO_WORK_(BUILD|REFRESH)`),
zgodne z realnym formatem markerów (`shoper_build_products.php:68,158,163`).
Test: `tests/build_wrapper_test.sh` sekcje I (fałszywe markery, dyskryminujące
oba kotwice) + J (kontrakt markerów po stronie buildera) — 53/53.

**H9 — CLOSED — cichy sukces po wyjątku w `cron/shoper_fetch_option_values.php`.**
Błąd łapany w `catch (Throwable)` nie zmieniał kodu wyjścia → proces kończył
exit 0 = cron raportował sukces przy awarii. Podstawa „bez runtime": ścieżka
wyjątku, test bez bazy/hostingu (throwing config przy `require`).
Fix: `$exitCode` = 1 w catch, `exit($exitCode)` na końcu pliku (po `ob_get_clean()`
i zapisie logu); ścieżka LOCKED `exit(0)` i happy-path exit 0 zachowane.
Test: `tests/option_values_exit_test.sh` — 6/6.
**ZAKRES:** H9 obejmuje TYLKO ścieżkę `Throwable`. Błędy bez wyjątku (HTTP != 200,
zły JSON — `$errors` + `break`) NADAL kończą się exit 0 — osobny, niezamknięty
finding „silent success przy HTTP error", poza QR-F.

**C2 — MOVED OUT → BEZPIECZEŃSTWO** (rozstrzygnięcie operatora). Rdzeń C2 (uncaught
fatal `255` z bloku `finally`/`catch` w `shoper_reconcile_products.php`) jest już
canonical w sekcji BEZPIECZEŃSTWO („opakować awaryjne logowanie w blokach catch
w try/catch — 6 plików"), która jawnie NIE podlega kolejce QR-. Plik jest też
pierwszym `--apply` w łańcuchu nocnym (powierzchnia C1/QR-J). Nie blokuje QR-F.

**C3 — MOVED OUT → BEZPIECZEŃSTWO** (rozstrzygnięcie operatora). Bramka CLI dla
plików `cron/` jest osobnym canonical security itemem w sekcji BEZPIECZEŃSTWO,
poza kolejką QR-. Nie blokuje QR-F. (Szczegół dowodowy: 6 plików `cron/` nadal
bez `php_sapi_name` — śledzone w tamtej sekcji, nie tutaj.)

**Reszta retro-audytu — przypisana do właściwych obszarów, NIE blokuje QR-F:**
- H6 (4 wrappery `--apply` poza HEAD), H8 (3 commity Allegro bez dowodu w VCS)
  — CLOSED przez Q11 (scalenie historii; `e643023` i `97a9837` są przodkami `main`).
- C1 (nocny bezobsługowy `--apply`) — QR-J (nightly PAUSED) + decyzja operatora.
- H1 (getMessage na stdout), H3 (RODO) — sekcja BEZPIECZEŃSTWO (poza kolejką QR-).
- C4 (testy nie wykonują kodu prod.), H4, H5, H7 (pricing), H10 (322024) — BLOCKED
  do QR-G / bramkowane runtime/pricing/generator.

**Status kodu:** C5 i H9 naprawione w working tree, przed commitem (commit pod
bramką operatora). Wynikowi nie nadaje się `DEPLOYED`/`VERIFIED RUNTIME` przed
QR-G/QR-H. Review: code-reviewer + test-reviewer — PASS (dwie rundy).

---

## TERAZ — pozycje o najwyższym priorytecie

### 1. Product identity / MPN enrichment

Status `2026-09-23` (`zweryfikowano: 2026-09-23`, LIVE Git + LIVE DB read-only):
**ścieżka PDF-first READ-ONLY PUSHED (`90fffc5` == `origin/main`)** — discovery
załączników Shopera, pobranie PDF, ekstrakcja, dry-run. **LIVE pilot WYKONANY**
(`2026-09-22`): 1 głowa `product_identity` (produkt 3478) ACCEPTED, kod
`SUN-12K-SG05LP3-EU-SM2`, decyzja operatora, evidence = oficjalny datasheet Deye.
Fallback oficjalnych dokumentów producenta PUSHED (`a960b0e` == `origin/main`).
**CLOSURE `322024`** (`2026-09-23`, dry-run + raport offline, PUSHED `1cfc484` ==
`origin/main`): 591/591 produktów ma jedną klasę i akcję operatora —
VERIFIED_MANUFACTURER_MPN 36, OPERATOR_SET_CODE 294, NO_MPN_CANDIDATE 10,
BUSINESS_DECISION_REQUIRED 32, REVIEW 219, UNKNOWN 0; 0 znanych false-positive.

**PRODUCTION WORKFLOW (run B+C, `2026-09-23`) — LOCAL, NIE commit, NIE DEPLOYED:**
runner NEW-only (`cron/identity_mpn_run.php` + `scripts/cron/identity_mpn_weekly_apply.sh`,
limit 100), generyczny rdzeń + profil `jelonek_pv` (zakres 322024), kolejka operatora
(`scripts/manual/identity_queue_export.php` / `identity_queue_apply.php`, decyzje wyłącznie
przez `SqlIdentityDecisionWriter`), `rules_version` w kodzie `cand-v3|dec-v3|brand-v1|pdfnorm-v2|host-v3`,
zero migracji, zero AutoAccept, zero AI w runtime. Review 5x PASS (po poprawkach), 25 suit
identity PASS, pilot READ-ONLY = closure 1:1 (36/294/10/32/219/0), selektor LIVE 587 NEW
(3478 pominięty). Żaden automatyczny wynik nie jest zapisany w bazie; to jeszcze **nie**
jest production-live pipeline. Szczegóły: `docs/00_CURRENT_STATE.md`, sekcja C,
„Product identity — PRODUCTION WORKFLOW (run B+C)”.

Poprzedni status `2026-09-22`: pilot core PUSHED (`eed4691`) na SCHEMA FOUNDATION LIVE.

**Wykonane checkpointy techniczne (LIVE Git, `origin/main`):**

```
G1    pure identity core                       6560b0c   COMMITTED + PUSHED
G1-b  CandidateRules + DecisionRules           6560b0c   COMMITTED + PUSHED
S5    SQL state reader                         149afcc   COMMITTED + PUSHED
S6    decision transaction writer              b81af24   COMMITTED + PUSHED
S2    DDL 7 tabel + view + rollback            291f264   COMMITTED + PUSHED,
      + identity_schema_check.php (--expect)             review chain PASS,
      + identity_schema_check_test.php                   freeze diff = TAK
S2    hotfix #1901 (001 z RTRIM)               911a034   COMMITTED + PUSHED
      + regression test #1901
H0    JelonekShoperIdentityAdapter             9867da4   COMMITTED + PUSHED
      + SqlIdentityBootstrap (glowa H0)
RH    IdentityRegistryHash (PURE)              1a811de   COMMITTED + PUSHED
PC    IdentityCandidateExtractor               eed4691   COMMITTED + PUSHED
      + SqlIdentityEvaluationPublisher                   architecture gate +
      + scripts/manual/identity_pilot.php                4 review + targeted
      + 3 testy + tests/support/identity_sqlite_schema   re-review PASS;
                                                         (HEAD == origin/main)
```

Co **jest** wykonane (`zweryfikowano: 2026-09-19`, read-only, konto
`xeto7t_cloude`): S2 DDL `001 -> 002 -> 003` wykonane ręcznie przez operatora;
na LIVE istnieje 7 tabel identity + view `v_identity_review_queue`; 0 rows we
wszystkich 7; FK 16 (001) + 9 (002) = 25; named CHECK `ck_*` = 20; kolumny
generowane STORED (idem_key `RTRIM(identity_fingerprint)`, dedup_key
`RTRIM(document_hash)`, active_key); view = 27 kolumn, SQL SECURITY INVOKER,
`decision_history ORDER BY dh.id`; ENGINE InnoDB / utf8mb4.

Czym to **NIE** jest: kod aplikacji nie jest DEPLOYED; logika pipeline nie była
wykonana na danych LIVE (0 rows); `identity_schema_check.php --expect` **nie** był
uruchomiony (DEFERRED/UNKNOWN — checker łączy się kontem aplikacyjnym, poza
bramką read-only). GAP `origin/main` ↔ LIVE dla schematu **ZAMKNIĘTY**
(`zweryfikowano: 2026-09-19`, hotfix #1901 w `911a034`). Od `eed4691` w repo są
także: adapter H0 + bootstrap, registry hash, ekstraktor kandydatów, publisher ocen
i CLI pilota — **wszystkie tylko w repo**, nie na hostingu. Szczegóły i granice:
`docs/00_CURRENT_STATE.md`, sekcja C, „Product identity — foundation + pilot core
w main" oraz „Product identity — CURRENT vs TARGET (PDF-first)".

Czego **nadal brak** (`zweryfikowano: 2026-09-23`, LIVE kod + dry-run): zapisu
automatycznego evidence do bazy (bramka; wymaga decyzji `rules_version`),
AutoAcceptPolicy, SQL readera `manufacturer_aliases` (M1; rejestr producentów jest
dziś TYMCZASOWYM plikiem `lib/identity/data/manufacturer_sources.json` — aliasy da się
zasilić do `manufacturer_aliases` (0 wierszy na LIVE, seed = bramka), a sygnały
weryfikacji, hosty i katalog dokumentów nie mają dziś tabeli), weryfikacji domen
producentów spoza 6 obsługiwanych (FoxESS, Dyness, MUST, SolaX, Felicity, AIKO,
Sungrow — w rejestrze ich nie ma; sesja `2026-09-23` znalazła dla nich najwyżej
1 typ sygnału: FoxESS / Felicity certyfikat OV, Sungrow Wikidata, AIKO nadruk
w datasheecie; Dyness / MUST / SolaX żadnego), decyzji biznesowej dla
zestawów (32 produkty `322024` po korekcie „kompletna" ≠ zestaw), decyzji operatora
z kolejki closure, konsumenta `accepted_code` w generatorze
(`224017` w `322024` fail-closed). Fetch i parser PDF oraz discovery załączników
**istnieją** od `90fffc5` (READ-ONLY dry-run).

Bez tego kategoria `322024` pozostaje niepublikowalna — parametr `224017`
(`Kod producenta`) jest wymagany i nierozwiązany dla wszystkich `509` produktów.

Ustalenie z `2026-08-21` — **nadal prawdziwe** (`zweryfikowano: 2026-09-18`,
LIVE DB read-only): nie istnieje dziś **żadne** wiarygodne źródło MPN — ani
w Shoper RAW, ani w `products`, ani w `product_attributes`, ani
w `alg_product_manual_attributes`. Foundation tego nie zmienia; daje tylko
miejsce na kandydatów, evidence i decyzje. Szczegółowa ocena kandydatów
i liczby z `2026-09-18`: `docs/00_CURRENT_STATE.md`, sekcja C.

**CURRENT (stan `eed4691`; od `90fffc5` dochodzi ścieżka PDF READ-ONLY — patrz wyżej)**:

```
products.raw_json -> adapter -> H0 -> IdentityCandidateExtractor (local_sku,
name_token; kazdy przez IdentityCandidateRules) -> evidence PODANY PRZEZ OPERATORA
(plik JSON) -> SqlIdentityEvaluationPublisher (ocena DONE REVIEW|UNKNOWN)
-> SqlIdentityDecisionWriter (decyzja operatora) -> accepted_code
```

**TARGET — PDF-FIRST (zatwierdzony przez operatora `2026-09-22`; częściowo
zaimplementowany jako dry-run READ-ONLY — bez zapisu evidence i bez decyzji):**

```
dane lokalne (name / description / sku / specyfikacja) = WYLACZNIE KANDYDAT
  -> discovery zalaczonych plikow / PDF produktu w Shoperze
  -> ekstrakcja z PDF + dopasowanie kandydata
  -> evidence -> evaluation -> decyzja / accepted_code
  -> web fallback (manufacturer site / datasheet / inne wiarygodne zrodla)
     WYLACZNIE gdy sciezka PDF nie rozstrzyga
```

Reguła: **exact code + exact product/variant match w PDF = wystarczające
evidence**, bez dodatkowego web-search dla potwierdzenia. Sam numer w PDF nie
wystarcza. Fallback do sieci, gdy PDF nie istnieje, nie zawiera kodu, ma wiele
wariantów bez jednoznacznego wyboru, nie pasuje do produktu albo jest
niewiarygodny. Internet = fallback, nie pierwsza ścieżka. Od `90fffc5` system
pobiera PDF załączników automatycznie **w dry-run READ-ONLY** (zapis evidence nadal
pod bramką). Fallback: oficjalne datasheety producenta wyłącznie ze zweryfikowanych
domen (rejestr, ≥ 2 typy sygnałów); wyszukiwarka służy tylko do znalezienia URL.
Automatyczny ACCEPT nie istnieje i nie jest deklarowany; przyszła policy AUTO na tej
regule = osobny task implementacyjny + review.

Wynik LIVE READ-ONLY `322024` (`zweryfikowano: 2026-09-23`, 591 produktów):

```
PDF u dostawcy                 76/591 produktow (82 PDF); dry-run 50 -> 1 FOUND
fallback producenta (dry-run)  klasy: BATCH 82, ZESTAW 32, BRAK PRODUCENTA 289,
                               PRODUCENT SPOZA REJESTRU 161, BRAK DOKUMENTU 27
                               BATCH 82 -> 36 FOUND / 44 REVIEW / 2 UNKNOWN, 0 znanych FP
laczenie                       36/591 z pelnym kodem w oficjalnym zrodle
                               (5320 znaleziony obiema sciezkami)
closure (raport offline)       VERIFIED 36 / OPERATOR_SET_CODE 294 / NO_MPN_CANDIDATE 10
                               / BUSINESS 32 / REVIEW 219 / UNKNOWN 0 = 591
                               akcje: SET_OWN_CODE 294, CONFIRM_NO_MPN 10,
                               DECIDE_BUNDLE 32, REVIEW_MPN 156, VERIFY_MANUFACTURER 63
```

Kolejka operatora (CSV / JSON, artefakt 1b w `.claude/reports/`, lokalny) i podział
351 produktów bez producenta urządzenia na grupy A-F: `docs/00_CURRENT_STATE.md`,
sekcja C, „CLOSURE 322024". Rekomendacja `rules_version`
(`zweryfikowano: 2026-09-23`, LIVE kod + LIVE DB read-only): kod pisze dziś
`cand-v2|dec-v2|brand-v1|pdfnorm-v1|host-v2`; na LIVE jest 1 głowa (3478) z tą
wersją i 1 decyzja ACTIVE `ACCEPT_CANDIDATE` `SUN-12K-SG05LP3-EU-SM2`. Propozycja
`cand-v2|dec-v2|brand-v1|pdfnorm-v2|host-v3` (pdfnorm-v2 = sklejanie komórek,
MIN_ALNUM, FAMILY_DESIGNATOR, DIMENSION, strażnicy nazwy; host-v3 = rejestr
zweryfikowanych domen producenta). Wpływ: każda zmiana członu -> 3478 REVERIFY
`rules` i supersede decyzji ACTIVE; dry-run closure ponownie potwierdza ten sam kod
z oficjalnego datasheetu Deye. Uwaga review architektury: strażnicy nazwy filtrują
kandydatów, więc semantycznie pasują też do `cand-v3` — wybór etykiety = decyzja
operatora; skutek (REVERIFY 3478) ten sam.

### Kontrakt POC — co wolno, a czego nie

**DOZWOLONE:** wyciąganie **kandydata** modelu lub kodu z nazwy, opisu
i specyfikacji produktu — także przez AI lub regex. Kandydat służy do
**wyszukania** w źródłach zewnętrznych i do **rankingu** wyników.

**NIEDOZWOLONE:** uznanie za MPN kandydata znalezionego **wyłącznie lokalnie**.
Sam fakt, że ciąg wygląda jak kod i jest unikalny, nie dowodzi, że jest kodem
producenta.

Źródłem prawdy dla **zaakceptowanego** MPN musi być evidence zewnętrzny:

```
producent / datasheet
katalog Allegro
wiarygodny dystrybutor
inne zrodlo z jawnym kodem producenta
```

Pozostałe zasady:

- **AI NIE MOŻE ZGADYWAĆ MPN.** Może zaproponować kandydata; nie może go zatwierdzić.
- Każdy zaakceptowany MPN musi nieść **dowód pochodzenia** i **poziom pewności**.
- Wartość bez zewnętrznego potwierdzenia nie trafia do parametru `224017` — trafia do `missing_values`.
- SKU dostawcy jest kandydatem jak każdy inny (przechodzi te same reguły), nigdy MPN z automatu.

### Kroki — kolejność pozyskania evidence ROZSTRZYGNIĘTA (`2026-09-22`, PDF-first)

Zatwierdzona kolejność: **1) PDF / karta produktu załączona w Shoperze**
(wystarczające przy exact code + exact variant), **2) fallback: strona /
datasheet producenta, inne wiarygodne źródła** — tylko gdy PDF nie rozstrzyga.

- [x] LIVE pilot na 1 produkcie przez `scripts/manual/identity_pilot.php` — WYKONANY
      `2026-09-22` (produkt 3478 ACCEPTED, decyzja operatora; `zweryfikowano: 2026-09-23`
      read-only)
- [x] discovery załączników / PDF produktu w Shoperze — `90fffc5` (READ-ONLY;
      kontrakt LIVE product-files, pokrycie 76/591 w `322024`)
- [x] ekstrakcja z PDF + dopasowanie kandydata (exact code) — `90fffc5` dry-run;
      AUTO-ACCEPT na tej regule = nadal osobny task + review
- [x] web fallback (manufacturer site / datasheet) — `a960b0e` PUSHED: rejestr
      zweryfikowanych domen + oficjalne datasheety (6 producentów; dry-run
      `2026-09-23`: 36/591 FOUND); zapis evidence = osobna bramka
- [x] closure `322024` — raport offline 591/591, PUSHED `1cfc484`;
      kolejka operatora: SET_OWN_CODE 294, CONFIRM_NO_MPN 10, DECIDE_BUNDLE 32,
      REVIEW_MPN 156, VERIFY_MANUFACTURER 63
- [x] production workflow w kodzie (run B+C) — LOCAL, review PASS; `rules_version`
      podbite w kodzie do `cand-v3|dec-v3|brand-v1|pdfnorm-v2|host-v3` (baza bez zmian)

**ETAP D — kolejność, każda pozycja = osobna bramka §8:**

- [ ] commit B+C (lista plików w handoffie run B+C) — potem osobno push
- [ ] `pdftotext` na hostingu (dziś NIEDOSTĘPNY; `php82`/`php83` + `intl` OK) — decyzja:
      instalacja przez hosting albo wgranie binarki; ścieżka -> `config['identity']['pdftotext_bin']`
- [ ] `config.php` na hostingu: klucze `identity.pdftotext_bin`, `identity.storefront_host`
      (kotwica hosta sklepu dostawcy) — edycja pliku z sekretami przez operatora
- [ ] decyzja: gdzie operator uruchamia narzędzia kolejki (hosting przez SSH = wgranie
      `scripts/manual/identity_queue_*.php`, albo stacja robocza — wtedy poświadczenia DB
      aplikacji na stacji; patrz lista deployu niżej)
- [ ] deploy (lista niżej) + dry-run na hostingu (`php82 cron/identity_mpn_run.php --limit=5`)
- [ ] jednorazowy backfill = TEN SAM runner: `--apply --limit=1000` (≈587 NEW), P1/P2
- [ ] kolejka operatora po backfillu: wsadowe `ACCEPT_CANDIDATE` dla VERIFIED (35 bez 3478),
      decyzje SET_CODE own / MARK_NO_MPN / zestawy
- [ ] cron weekly w dPanel -> `scripts/cron/identity_mpn_weekly_apply.sh`, dzień/godzina poza
      oknem nocnym 06:11–07:10 (także z czasem trwania przebiegu)
- [ ] smoke: pierwszy weekly — `sys_sync_runs` (`source='identity'`) `complete`, `meta.selected`
      = liczba nowych produktów, brak `running` z poprzednich przebiegów
- [ ] (opcjonalnie) 3478: REVERIFY na nowej etykiecie reguł tylko jawnie
      (`--maintenance=reverify --product-ids=3478`) — supersede decyzji ACTIVE, ponowne ACCEPT
- [~] jedna lista „to nie producent": decyzja operatora (run B+C) — profil `jelonek_pv`
      traktuje Sklep Jelonek-dystrybutor ORAZ DB Invest Energy jako etykiety dystrybutora
      (klasyfikacja kolejki); rejestr JSON `non_manufacturer_labels` (rozpoznanie producenta)
      świadomie bez zmian — scalenie zmieniłoby rozpoznanie 50 produktów DB Invest (osobna decyzja)
- [x] decyzja `rules_version` przed pierwszym zapisem automatycznego evidence —
      `cand-v3|dec-v3|brand-v1|pdfnorm-v2|host-v3` (decyzja operatora, run B+C; `brand-v1`
      bez zmian: zapisywane rozpoznanie marki nie istnieje); 3478 NIE przechodzi REVERIFY
      w zwykłym przebiegu
- [ ] decyzja biznesowa: zestawy (32 produkty `322024`) — własny MPN, kod własny czy NO_MPN
- [ ] weryfikacja domen kolejnych producentów (operator_attested) — FoxESS, Dyness,
      MUST, SolaX, Felicity, AIKO, Sungrow
- [ ] zapytać dostawcę, czy jego Shoper przechowuje MPN w polu spoza naszego zakresu API (`ean`, `attributes`, `additional_codes` są puste w 100% — pytanie brzmi: niewypełnione czy niewidoczne) — opcja, nie warunek wstępny
- [ ] konsument `accepted_code` w generatorze (`224017`) — dopiero po pierwszym ACCEPTED z evidence

### MODEL DANYCH — WYKONANY NA LIVE (S2 DDL), RUNTIME SCHEMA VERIFIED

Model danych jest zaprojektowany, przeszedł review i **jest fizycznie na LIVE**
(`zweryfikowano: 2026-09-19`). DDL w repo (`sql/identity/001..003`, rollback
`900`); poprawione 001 (hotfix #1901) jest w `911a034` = `origin/main`
(historia: `291f264` niosło 001 sprzed hotfixa — RESOLVED). Uzasadnienie modelu bez
zmian: zaakceptowany MPN niesie **evidence** i **confidence**, pojedyncza kolumna
`producer_code` tego nie zapewnia — stąd osobne tabele kandydatów, evidence
i decyzji.

**Wykonano** na `yu7ru4_integrator` (ręcznie przez operatora, 2026-09-19,
bez ERROR/WARNING): `001 -> 002 -> 003`. Runtime schema zweryfikowany read-only:
7 tabel + 1 view, 0 rows, 25 FK, 20 named CHECK, generated STORED+RTRIM, view
INVOKER + `ORDER BY dh.id`, InnoDB/utf8mb4.

**Errata #1901 (resolved).** Pierwszy `001` przerwał się na MariaDB #1901
(PERSISTENT generated nad `CHAR(64)` bez jawnego `RTRIM`; A1-A3 puste). Fix:
`RTRIM(identity_fingerprint)` w `idem_key` + `RTRIM(document_hash)` w `dedup_key`.
Rerun 001/002/003 PASS. Regresja pokryta asercjami `#1901`
w `tests/identity_schema_check_test.php` (FAIL bez RTRIM). Źródło hotfixa `001`
+ test regresji **COMMITTED + PUSHED w `911a034`** (`origin/main == 911a034`,
`zweryfikowano: 2026-09-19`); `origin/main` == kontrakt schematu LIVE.

Odłożone do dalszego etapu runtime MariaDB (nie zamknięte tym checkpointem):

- [ ] semantyka `ADD FOREIGN KEY IF NOT EXISTS` przy rerunie — DEFERRED/UNKNOWN
- [ ] `identity_schema_check.php --expect` na tabelach LIVE — DEFERRED/UNKNOWN
      (checker łączy się kontem aplikacyjnym; krok operatora)
- [ ] sortowanie agregatów JSON widoku na realnych danych — DEFERRED (0 rows)
- [ ] wykonanie logiki pipeline (evaluations/candidates/evidence/decisions)

**R1 — traceability VALIDATION 282: CLOSED `2026-09-19`** przez recovered
independent review evidence (niezależny review z 2026-09-11 istniał, brakowało
tylko utrwalonego artefaktu). Canonical rekord dowodu: docs/00 sekcja C,
podsekcja „R1 — recovered independent review evidence" (refs, pełne sha256,
fingerprint próbki `a5380a9a3565898f65d27c89b6ca4daf9263498cf32cb91eb4b9d7397cc6ef55`,
verdict PASS — READY TO DESIGN, findings F1-F5). Supplemental lokalny artefakt:
`.claude/reports/20260919-022843-mpn-r1-traceability-recovery.md`, sha256
`3a2f8c095dec7de8bfd2ad3ad46b54b8d2012fc356ec93de6b8bd36ddc8c1853` (1b, nie
canonical). VALIDATION 282 NIE powtórzono, nowego review NIE wykonano, bez
waivera. R1 nie blokuje już G4 z tego tytułu; G4 NIE jest automatycznie READY —
pozostałe bramki (kontrakt 224017, źródło MPN, pipeline na danych, §8) obowiązują.

**NEXT po pilot core (jedno):** LIVE pilot na 1 produkcie przez
`identity_pilot.php` (bootstrap → evaluate z evidence z PDF sprawdzonego przez
operatora → decide) — osobny task WRITE za bramką §8 z P1/P2. Po nim: diagnoza
discovery PDF w Shoperze (READ-ONLY). Kontrakt `224017` i konsument
`accepted_code` w generatorze bez zmian, wg pozycji niżej.

Docelowy kontrakt reguły w generatorze — również do zatwierdzenia:

```
MPN z potwierdzonym evidence i w zakresie z restrictions_json  -> parametr 224017
w kazdym innym przypadku                                       -> missing_values
```

### 2. Task upstream — brand_mode w builderze

Status: **OTWARTE**

`cron/shoper_build_products.php` nadpisuje nieustaloną markę wartością `'Solarli'`
w dwóch różnych sytuacjach, czyniąc je nieodróżnialnymi od marki własnej:

```
fallback_solarli_no_producer   173 produktow w 322024   brak producenta w RAW
mapped_jelonek_to_solarli      110 produktow w 322024   producent = dystrybutor
```

Skutek: `5116` „Kabel przewód solarny 6mm² czarny HELUKABEL" ma `brand_name = 'Solarli'`,
choć `Helukabel` jest w słowniku Allegro i byłby dopasowywalny.

Generator może co najwyżej przestać fałszować — marki nie odzyska, bo została
nadpisana warstwę wcześniej.

- [ ] rozstrzygnąć, czy mapowanie `Sklep Jelonek-dystrybutor` → `Solarli` jest zamierzone
- [ ] rozdzielić „marka nieustalona" od „marka własna" w `raw_json`
- [ ] ocenić wpływ na `source_hash` i skalę rebuildu

---

## NASTĘPNE — kategoria 322024

### 3. `panel fotowoltaiczny` — decyzja o wartości słownikowej

Status: **OTWARTE — decyzja operatora**

`33` produkty z `kind = 'panel fotowoltaiczny'` nie mają dosłownego odpowiednika.
Słownik `218961` ma `panele fotowoltaiczne` (`218961_1223722`) oraz `panel solarny`
(`218961_283397`).

- [ ] wybrać wartość albo uznać, że produkty pozostają zablokowane

### 4. Brak `kind` — 117 produktów w 322024

Status: **OTWARTE** — brak danych, nie brak mapowania

- [ ] rozszerzyć enrich `product_attributes` o brakujące `kind`, albo uznać za zablokowane
- [ ] `2026-09-10`: po backfillu kategorii `80` produktów weszło w PV scope
      (`322024`/`121619`) enrich, a enrich nie biegł od `2026-08-11` — przy
      następnym przebiegu zmieni się derywacja `kind` dla tych produktów.
      Baseline `product_attributes` sprzed backfillu: `2110` wierszy,
      `MAX(updated_at) 2026-08-11 20:15:14`. NON-BLOCKING dla CATEGORY-MAP

### 5. Push i deploy prac 322024

Status: **PUSH — STAN FAKTYCZNY DOKONANY, DECYZJA NIEODNOTOWANA. DEPLOY — OTWARTE**

**Korekta `2026-08-27`.** Zapis „trzy commity istnieją **wyłącznie lokalnie**,
gałąź nie ma upstreamu" był nieprawdziwy w chwili pomiaru. `9084635`, `9a65cfc`
i `24c623c` są przodkami `origin/feat/allegro-v2-322024`; upstream istnieje.

**Kiedy i przez kogo nastąpił ten push — nie da się ustalić z repozytorium.**
Git tego nie zapisuje. Dwa możliwe odczyty, nierozstrzygalne pomiarem:
push `QR-A` pociągnął te commity jako przodków (skutek uboczny), albo bramkę
przekroczono świadomie bez aktualizacji tego wpisu.

- [x] ~~decyzja o push~~ — **stan faktyczny dokonany przed `2026-08-27`,
      bez zapisu decyzji.** Pozycja domknięta faktem, nie decyzją
- [ ] **rozstrzygnąć, czy brak zapisu decyzji o pushu wymaga działania
      naprawczego** — pozycja nowa, wynikła z tej korekty
- [ ] decyzja o deploy; obowiązuje `Zasada przy przyszłym deployu` niżej —
      **NADAL OTWARTE, nietknięte**

**Zastrzeżenie do konsolidacji Gita z `2026-08-27`:** wykonany wtedy push
(`b3925b1..17f6cc3`) niósł **wyłącznie** `e643023` i commit scalający.
**Nie dodał ani jednego commita `322024`** — te były na `origin` wcześniej.
Nie zmienił też ekspozycji z `Zasady przy przyszłym deployu`: sześć artefaktów
`HANDOFF_*` / `TO_COORDINATOR_*` było w historii `origin` już przedtem.

---

## FUNDAMENT — pozycje otwarte

### 6. `option_values` — poza cyklem i poza `source_hash`

`zweryfikowano: 2026-08-21`

Encja nie ma sweepu ze stemplem runu, nie ma `source_state` i **nie wchodzi
do cyklu automatycznego**.

```
src_shoper_option_values                364 wiersze
ostatni fetch                           2026-08-11 21:47:54
produkty zalezne od option_values       193   (niepuste $.options[] w RAW)
```

**Sedno ryzyka:** `option_values.data_json` niesie modyfikatory ceny wariantu
(`change_price_type`, `change_price_value`) i builder je czyta
(`cron/shoper_build_products.php:264`), ale **nie wchodzą one do `source_hash`**:

```php
$sourceHash = sha1($dataJson . '|' . $stocksJsonUsed . '|' . $imagesJsonUsed
                 . '|' . $producerId . '|' . $producerNameForHash . '|' . $brandNameForHash);
```

Skutek: zmiana ceny wariantu pod **tym samym** `option_value_id` nie zmienia
`source_hash`, więc bramka `SKIP (unchanged)` może pominąć produkt i cena
pozostanie nieaktualna.

**To nie blokuje obecnego nocnego cyklu Shoper** — dziś nikt nie publikuje ofert
automatycznie. Jest to natomiast realne ryzyko **przed produkcyjnym uruchomieniem
Allegro**, bo dotyczy pricingu 193 produktów.

- [ ] ocenić, czy encja wymaga sweepu, `source_state` i miejsca w cyklu automatycznym
- [ ] rozstrzygnąć, czy `option_values` mają wejść do `source_hash` — **przed** produkcyjnym Allegro

Naprawy nie implementujemy teraz.

### 7. Tabele wysyłkowe bez sweepu

`src_shoper_shippings`, `src_shoper_shipping_ranges`, `src_shoper_shipping_gauges` —
puste, bez `last_seen_run_id`, bez `source_state`, bez oceny.

- [ ] ocenić, czy dotyczy ich problem reconciliation

### 8. Produkt `6544` zamrożony bezterminowo

Żyje w `src_shoper_products`, ale jego jedyny stock jest `missing`, więc builder
pomija go w każdym przebiegu. Jedynym sygnałem jest jedno ostrzeżenie na przebieg;
nic nie liczy, ile przebiegów produkt jest zamrożony.

Promień rażenia dziś zerowy: `stock = 0`, brak wpisu w `alg_offers`.

- [ ] ustalić, czy potrzebna jest eskalacja po N przebiegach skipu

### 9. Ekstrakcja wspólnej warstwy sync-run

Sześć kopii w dwóch osiach: trzy `finalize_sync_run` w fetcherach i trzy
reconcilery realizujące te same decyzje `D1`–`D7`. Kopie już się rozjechały —
`cron/shoper_reconcile_products.php` nadal nie ma osłon `rollBack`/`CronLock`,
które mają pliki stocków i zdjęć.

Zakres do wydzielenia, świadomie minimalny: `finalize_sync_run()` bez I/O,
parsowanie `--cycle-id`, precheck i rejestracja runu, wyliczenie baseline,
wybór `R0`/`R1`, zapytanie klasyfikujące sparametryzowane tabelą, `SAFETY_LIMIT`
jako jedna stała. **Zostaje w plikach encji:** walidator strony, UPSERT, tożsamość rekordu.

Nie budować klasy bazowej ani hierarchii.

- [ ] wydzielić wspólną warstwę do `lib/`
- [ ] przy okazji rozstrzygnąć pięć spornych delt (`BLOCKED_HTML`, RAW preview na stdout, treść wyjątku do pliku vs stdout, sygnatura `finalize_sync_run`)

### 10. `SAFETY_LIMIT = 20` dla zdjęć

Limit przeniesiono z produktów wprost do zdjęć. Podmiana zdjęcia to rutynowa
operacja handlowa — podmiana w ≥21 produktach między dwoma reconciliation
da STOP kodem `5`, a plik zakazuje podnoszenia limitu i nie definiuje ścieżki wyjścia.

- [ ] wyprowadzić próg osobno dla `product_images` albo zdefiniować procedurę odblokowania

### 11. Ścieżki nigdy niewykonane na żywych danych

`suspect` ma populację `0` we wszystkich encjach. Nietknięte pozostają: branch
`suspect`, `undefined`, przekroczenie `SAFETY_LIMIT`, `COVERAGE_DROP`, `HARD_CAP`,
`WATCHDOG`, `DUPLICATE_IDS`, `SKIPPED_ITEMS`, `BLOCKED_HTML`.

Zweryfikowane wyłącznie przez review, lint i testy jednostkowe.

### 12. Brak reapera dla runów `running`

`kill`, OOM albo timeout w środku sweepu zostawia wiersz `running` na zawsze,
a wiersze już ostemplowane zostają ostemplowane. Reconciliation zobaczy wtedy
stemple wyższe niż `R0` i zatrzyma się na `undefined` (fail-closed, zamierzone).

- [ ] ustalić, czy potrzebny jest mechanizm domykania osieroconych runów

### 13. `scripts/*` — błędna ścieżka do `config.php`

`zweryfikowano: 2026-08-20`

Wszystkie `7` plików w `scripts/` ładuje `require __DIR__ . '/../config.php'`,
ale leżą o poziom głębiej niż `cron/`, więc ścieżka wskazuje na `scripts/`.
Powinno być `/../../config.php`. Pliki w `cron/` używają tego samego zapisu
i działają poprawnie — defekt dotyczy wyłącznie `scripts/`.

Drugi defekt w tym samym miejscu: `scripts/healthcheck/db_healthcheck.php` zwraca
kod wyjścia `0` mimo błędu. Healthcheck raportujący sukces przy niedziałającej
bazie jest gorszy niż jego brak.

- [ ] poprawić ścieżkę w 7 plikach
- [ ] rozstrzygnąć kod wyjścia `db_healthcheck.php`
- [ ] zdecydować, czy `scripts/auth/*` w ogóle wracają — są jednocześnie sinkami sekretów

### 14. `dictionary_json` zawsze `NULL`

`zweryfikowano: 2026-08-21`

`cron/allegro_fetch_category_parameters.php:123` czyta `$param['dictionary']['values']`,
a API zwraca płaską tablicę pod `$param['dictionary']`. Ścieżka nie odpowiada
kształtowi odpowiedzi, więc kolumna jest `NULL` we wszystkich wierszach
wszystkich kategorii.

Nie blokuje: mapowania `Rodzaj` i `Marka` czytają słownik z `raw_json`.

- [ ] poprawić ścieżkę albo świadomie uznać `raw_json` za jedyne źródło słownika

### 15. Parser CLI fetchera parametrów bez walidacji

`cron/allegro_fetch_category_parameters.php` tylko trimuje `argv[1]`. Literówka
w `category_id` pobierze i zapisze **inną, nową kategorię** zamiast się zatrzymać.
Ta sama klasa problemu, którą naprawiono w generatorze v2.

- [ ] dodać walidację fail-closed

### 16. `FORCE_REBUILD_STOCK_MISMATCH` — cleanup sygnału

Sygnał wypisuje się przy każdej różnicy stocku, także gdy `source_hash` i tak
by się rozjechał. Nazwa obiecuje więcej, niż mierzy. Zachowanie danych poprawne.

- [ ] rozstrzygnąć, czy sygnał ma rozróżniać przypadki, czy wystarczy zmiana nazwy

### 17. Cleanup 6 ofert sandboxowych w 322024

Sześć ofert w `alg_offers` powstało przed zmianami `Rodzaj`/`Marka` i niesie
stare wartości (`218961_283429`, `Kod producenta` = nazwa produktu).

- [ ] rozstrzygnąć po decyzji o deployu

### 18. Zero testów wersjonowanych dla funkcji czystych fundamentu

`shoper_images_validate_page`, `shoper_images_redact_preview`,
`shoper_images_redact_url` — dwie z nich bezpieczeństwa — nie mają testów w `tests/`.
Regresja w funkcjach redakcji będzie cicha.

- [ ] rozstrzygnąć, czy utrwalić testy funkcji czystych w `tests/`

### 19. Klucz konfiguracyjny współdzielony przez dwie encje

`cron/shoper_fetch_option_values.php:71` czyta `stocks_max_pages_per_run` jako
własny fallback. Fetcher stocków ten klucz **ignoruje**, co jest zaproszeniem,
żeby uznać go za martwy i usunąć z `config.php`.

**NIE USUWAĆ tego klucza** bez wcześniejszej zmiany w `shoper_fetch_option_values.php`.

- [ ] rozdzielić klucze konfiguracyjne per encja

### 20. `config.example.php` nie zna kluczy sweepów

Szablon zawiera klucze `images_*`, ale nie zawiera `products_*` ani `stocks_*`.
Operator, który zobaczy `FAIL reason=COVERAGE_DROP`, nie ma jak odkryć, gdzie
mieszka próg.

- [ ] uzupełnić szablon o brakujące klucze z komentarzem o wartościach domyślnych

---

## BEZPIECZEŃSTWO — pozostaje otwarte

Kontekst: `2026-08-16` udokumentowano kompromitację WordPressa na współdzielonym
koncie hostingowym. Literówka `.htacces` zamiast `.htaccess` wystawiała katalog
aplikacji przez około 200 dni — każdy plik `.php` był wywoływalny po HTTP.

Potwierdzone technicznie `2026-08-16`: WordPress usunięty, `0` plików
`.php`/`.sh`/`.phar` w katalogu domowym, docrooty puste, brak obcych kluczy
w `authorized_keys`, konto Claude Code read-only.

Stan bramki CLI (`zweryfikowano: 2026-08-21`): `php_sapi_name` występuje w **8**
plikach `cron/`, w tym w `cron/shoper_build_products.php`. Poprawiło to `6586edc`.
Pozycja pozostaje otwarta dla `scripts/` i `tests/`.

- [ ] zawężenie grantów DB do modelu tabelarycznego
- [ ] wyniesienie katalogu aplikacji poza docroot
- [ ] bramka CLI w `scripts/` i `tests/`
- [ ] zmierzyć `zend.exception_ignore_args` na hostingu — bez tego waga pozycji o `getTraceAsString()` pozostaje **nieznana**, a nie niska
- [ ] usunąć artefakty zawierające tokeny — potwierdzony lokalnie `logs/allegro_auth.log`; rotacja bez usunięcia pliku zostawia artefakt, który znów się napełni

      Layer 1 **nie blokuje** tego cleanupu: filtr zmian pomija status `D`,
      więc staged delete przechodzi. Dowód: odczyt reguły oraz scenariusz
      z rewizji sprzed poprawek nieblokujących; powtórzenie należy do `QR-A`.

- [ ] naprawa sinków sekretów: `lib/allegro_auth_finish.php`, `scripts/auth/allegro_auth_finish.php`, `scripts/auth/allegro_auth_start.php`, `scripts/healthcheck/test_woo.php` — duplikat auth-finish w dwóch lokalizacjach trzeba rozstrzygnąć, inaczej naprawa jednej kopii nic nie daje
- [ ] `mask()` ujawnia prefiks tokenu i jego długość przy każdym runie; deklaracja w `7` plikach. Wzorzec docelowy jest już w `cron/shoper_fetch_product_images.php` (boole `token_set` zamiast prefiksu)
- [ ] redakcja wzorca `Bearer \S+` w podglądzie surowej odpowiedzi
- [ ] opakować awaryjne logowanie w blokach `catch` w `try/catch` — 6 plików; wyjątek rzucony w `catch` daje uncaught fatal z kodem `255` zamiast `1`
- [ ] katalog `logs/` jako zasób wrażliwy — fetchery zapisują tam pełne komunikaty `PDOException`; w repo nie ma ani jednego `.htaccess`

      **ROZSTRZYGNIĘTE w `QR-A` (`2026-08-26`) — bez osłabiania reguły.**
      Reguła obejmująca katalogi logów **pozostała totalna**: `logs/.htaccess`
      i `logs/sub/.htaccess` nadal są blokowane, co harness sprawdza jako
      dowód nieosłabienia. Wyjątek zaprojektowano i świadomie odrzucono.

      Źródło pliku żyje w repo **poza** katalogiem logów:
      `deploy/logs-deny.htaccess`. Instalacja to ręczny upload na hosting pod
      nazwą `logs/.htaccess` — operacja deployu, czyli **HUMAN_GATE**.

      **Ta pozycja NADAL JEST OTWARTA.** Zamyka ją dopiero dowód HTTP 403,
      nie samo istnienie pliku w repo.

      Ścieżka natychmiastowa, legalna i NIE wymagająca obejścia bramki:
      realna ekspozycja to katalog logów osiągalny po HTTP, a nie brak pliku
      w repo. Deploy jest ręcznym uploadem, więc `.htaccess` można umieścić
      **bezpośrednio na hostingu, bez commitowania go**. To operacja deploy,
      czyli **HUMAN_GATE**, i **nie zamyka tej pozycji** — repo nadal nie ma
      źródła pliku.

      Po umieszczeniu pliku **potwierdzić żądaniem HTTP**, że znany plik
      z katalogu logów zwraca `403`. Bez tego dowodu pozycja nie może zostać
      uznana za zmitygowaną: `.htaccess` działa na Apache i LiteSpeed przy
      `AllowOverride`, a na nginx nie robi nic — plik, który nic nie robi,
      jest gorszy niż jego brak, bo zamyka temat w głowie operatora.

      Rozwiązaniem docelowym pozostaje wyniesienie katalogu aplikacji poza
      docroot — osobna, już otwarta pozycja tej sekcji.

      **NIGDY `--no-verify`.** Obejście bramki przy naprawie bezpieczeństwa
      nauczyłoby obchodzenia jej przy każdej następnej niewygodzie.

- [ ] zidentyfikować write-capable konto bazy i je zrotować lub zablokować. „Zablokowany" to nie to samo co „zrotowany"
- [ ] rotacja pozostałych poświadczeń: hasło konta Claude Code, `client_secret` Allegro, klucze API hostingu
- [ ] przeskanować historię Git pod kątem sekretów
- [ ] ocena zakresu danych osobowych: `alg_orders.buyer_email` i `raw_json` (`1` rekord)
- [ ] decyzja o zgłoszeniu naruszenia — zapisać decyzję, uzasadnienie i datę; wyznaczyć osobę odpowiedzialną
- [ ] decyzja o koncie Allegro — świadomie odłożona `2026-08-16`, dotyczy sandboxa

### Warstwa uprawnień Claude Code — `F-1` .. `F-7`

`zweryfikowano: 2026-08-27` — pomiar lokalny na stacji operatora, wszystkie
worktree. **Nie dotyczy** bazy ani hostingu (oba `BLOCKED`, patrz `docs/00` sekcja A).

Treść canonical findingów z diagnozy `PERMISSIONS / GATEKEEPER V1`. Diagnoza
żyła w artefakcie `gitignored`, który wg `CLAUDE.md` 1b **nie jest źródłem
prawdy i nie może być zależnością** — dlatego findingi mieszkają od teraz tutaj.
Diagnoza ma status `PASS`, ale **`PASS` dotyczył PLANU, nie wdrożenia.**
Ta sekcja jest samowystarczalna: identyfikatory z diagnozy są niżej rozwinięte,
żeby po skasowaniu artefaktu nie zostały wskaźniki w pustkę.

Zakwalifikowanie tych findingów do sekcji BEZPIECZEŃSTWO — która **jawnie
NIE PODLEGA kolejce `QR-`** — jest **decyzją operatora z `2026-08-27`**, nie
samokwalifikacją sesji wykonującej naprawę (`QR-F`: „sesja, która chce naprawić
finding, nie kwalifikuje go sama"). Same findingi nie są `FROZEN`.

**Ostrzeżenie nazewnicze:** prefiks `F-` należy do tej diagnozy. `QR-F` wniesie
do tej samej sekcji findingi retro-audytu — jeżeli przyjdą z prefiksem `F-`,
trzeba je rozróżnić, zanim powstaną dwie kolidujące numeracje.

**Osobna oś statusów.** `OPEN` / `PARTIAL` / `MITIGATED` opisuje **finding**,
a nie zadanie ani narzędzie, więc nie mieści się w żadnym z dwóch słowników
z `docs/00`. `docs/00` wymaga, żeby nowe wartości **rozszerzały listę, a nie
były improwizowane** — formalne dopisanie tej osi do `docs/00` jest pozycją
otwartą niżej. Do tego czasu obowiązuje tu, z jedną regułą przeniesioną
z `docs/00`: **status złożony zapisuje się od członu NAJSŁABSZEGO.**

**Rozjazd odnotowany, nierozstrzygany tym wpisem:** nagłówek tego pliku mówi
„Statusy zgodnie ze słownikiem z `docs/00_CURRENT_STATE.md`" i wylicza sześć
wartości. Ta sekcja świadomie używa czwartej osi, spoza tamtego słownika.
Nagłówek pozostaje niezmieniony — jego poprawienie należy do pozycji otwartej
o dopisaniu osi do `docs/00`.

```
OPEN        finding zyje, nic go nie zdejmuje
PARTIAL     mitygacja czesciowa albo warunkowa — MUSI nazwac, czego nie obejmuje
MITIGATED   skutek zdjety, PRZYCZYNA ZYJE
CLOSED      przyczyna usunieta, z dowodem
```

#### Trzy warstwy uprawnień

```
~/.claude/settings.json        stacja, NIEwersjonowana, NIEreviewowana
                               allow 13 PRZED F-1 / allow 12 PO F-1
                               ORAZ `hooks`  <- NADAL NIE PRZEJRZANA
.claude/settings.json          repo,   wersjonowana,    reviewowana
                               allow 25 / ask 14 / deny 28   PRZED F-1
                               allow 24 / ask 14 / deny 28   PO F-1
.claude/settings.local.json    per-worktree, NIEwersjonowana, NIEreviewowana
                               159 regul `allow` PRZED  KROKIEM A
                                96 regul `allow` PO     KROKU A
                               NIETKNIETA przez F-1
```

Liczności `PO F-1` zmierzone `2026-08-28` na obu plikach (`allow` / `ask` / `deny`
policzone programowo po sparsowaniu JSON). Dotyczą stanu po commicie `58c8a0a`.

**Warstwa stacji nie została przejrzana i nie ma tu findingu — to luka, nie
domknięcie.** Wartość `allow 13` (stan sprzed `F-1`) i obecność `hooks` pochodzą
z pomiaru diagnozy, nie z tego taska. `hooks` to **mechanizm wykonania polecenia przy zdarzeniach
narzędziowych**, a więc inna klasa niż lista zgód. Warstwa jest niewersjonowana,
poza repo i poza zasięgiem review, czyli ma wszystkie własności uzasadniające
`F-3` i `F-4`, plus tę jedną. Treści nie oceniamy — patrz pozycja otwarta niżej.

Porównanie jednoznaczne, `allow` do `allow`: **`159` wobec `25`**, czyli warstwa
niereviewowana była ponad sześciokrotnie większa od reviewowanej. Licząc warstwę
do warstwy (`159` wobec `67` pozycji wszystkich trzech tablic) stosunek wynosi
`2,4×`. Podajemy oba, bo pierwsza liczba bez drugiej wyolbrzymia.

**Liczba `96` jest fotografią, nie stanem trwałym** — to jest wprost treść `F-3`.
Zestarzeje się przy pierwszym zatwierdzeniu monitu. Stan sprzed `KROKU A` nie jest
odtwarzalny z repozytorium (plik nigdy nie był śledzony); kopia sprzed edycji
powstała poza repo — `[REDACTED:sciezka]` — i **nie jest wersjonowana ani trwała**.

`klasa B` — dziesięć reguł `deny` warstwy projektu dopasowywanych po **podciągu
tekstu komendy**, nie po działaniu; obejmują nazwy plików konfiguracyjnych,
`.env`, `.key`, `.pem`. To one blokują odczyt sekretów przez powłokę.

Wykonany jest **wyłącznie `KROK A`**: cleanup warstwy lokalnej, wpis
w `.gitignore` i ten zapis. `KROK B1` (`ask` + `deny` w warstwie projektu)
oraz `KROK B2` (`allow`) są **PAUSED decyzją operatora** i nie mają dziś
pozycji w żadnej kolejce.

#### Status findingów PO `KROKU A`

```
F-1  szeroki `mysqlsh` w warstwie uprawnien                        KRYTYCZNY
     wildcard obejmowal dowolny host, uzytkownika, haslo i ladunek SQL
     -> bramka  1 (zapis do bazy)        BEZ ZATRZYMANIA
     -> bramka  7 (inne poswiadczenia)   BEZ ZATRZYMANIA
     -> bramka 10 (wartosci poswiadczen) BEZ ZATRZYMANIA
     Bramki 1 i 7 stoja jeszcze na grantach serwera, dopoki nikt nie poda
     innych poswiadczen. BRAMKA 10 NIE STOI NA NICZYM: `SELECT` na tabeli
     z poswiadczeniami jest dla konta read-only legalny
     STATUS: MITIGATED w warstwie PROJEKTU i STACJI / MITIGATED w LOKALNEJ
             NIE jest CLOSED — skutek zdjety, PRZYCZYNA ZYJE
             2026-08-28, WARIANT A, commit 58c8a0a: szeroka regula `mysqlsh`
             z otwartym ladunkiem `-e` USUNIETA z warstwy PROJEKTU
             oraz z warstwy STACJI. Zmierzone tego dnia: w warstwie projektu
             0 wpisow `mysqlsh`, w warstwie stacji 1 — lokalizator
             `command -v mysqlsh`, bez pozycji na ladunek. Warstwa LOKALNA
             tego worktree ma 1 wpis literalny z ladunkiem DOMKNIETYM
             (kontrola HARD RULE) — nietknieta, bo poza autoryzacja
             PRZYCZYNA, ktora zyje: F-3. Warstwa lokalna narasta samoczynnie,
             wiec pierwsze zatwierdzenie monitu w formie prefiksowej odtworzy
             te sama zgode w pliku niewersjonowanym. Usunieto INSTANCJE,
             nie MECHANIZM
             SKUTEK UBOCZNY, zamierzony: wywolania `mysqlsh` inne niz literaly
             juz obecne w warstwie lokalnej ida teraz Z MONITEM. Monit NIE JEST
             utrata kontroli i NIE WOLNO go „naprawiac" szeroka regula
             RUNTIME: NIEZWERYFIKOWANE i dzis NIEWERYFIKOWALNE — dostep do bazy
             ma status BLOCKED (docs/00 sekcja A). Brak monitow w najblizszych
             sesjach NIE jest dowodem. Najwczesniejszy moment: QR-G
             2026-09-08: dostep odzyskany (QR-G), pomiar NADAL niewykonany;
             Auto Mode nie gwarantuje monitu (pozycja db-data-reviewer.md
             nizej) — wplyw na MITIGATED do oceny przez security-reviewer
             ZAKRES POMIARU: tylko worktree feat/allegro-v2-322024.
             Warstwy lokalne pozostalych czterech worktree NIEZMIERZONE

F-2  `Bash(curl.exe *)` omijal `ask Bash(curl *)` sama pisownia    WYSOKI
     zasada ogolna: kazda bramka oparta na nazwie czasownika jest
     omijalna INNA PISOWNIA tego samego programu
     STATUS: OPEN jako KLASA / MITIGATED w zgloszonej instancji

F-3  warstwa lokalna narasta SAMOCZYNNIE, takze od subagentow      WYSOKI
     dopisuje ja harness przy zatwierdzaniu wywolan; jedyna sciezka,
     ktora plik sterujacy AI zmienia sie BEZ czyjejkolwiek decyzji
     STATUS: OPEN — KROK A czysci, NIE zapobiega narastaniu

F-4  `.claude/settings.local.json` poza `.gitignore` repo          WYSOKI
     ignorowany byl WYLACZNIE przez globalny plik ignorowania stacji;
     `git add -A` zaciagnalby cala niereviewowana warstwe do warstwy
     wersjonowanej, propagujacej sie na wszystkie worktree
     STATUS: PARTIAL — i to jest slabszy czlon, wiec obowiazuje. Czego
             mitygacja NIE obejmuje:
             (a) wpis zyje na JEDNEJ galezi i NIE JEST zacommitowany;
                 pozostale worktree stoja dalej na globalnym pliku
                 ignorowania stacji, ktory jest kasowalny bez sladu
             (b) `SolarLi-readonly` jest w detached HEAD i NIE dostanie
                 wpisu zadnym merge'em
             (c) Layer 1 NIE ZNA tej nazwy pliku — `czy_artefakt`
                 i `czy_sekret_po_nazwie` w `scripts/githooks/pre-commit.sh`
                 jej nie wymieniaja, wiec `git add -f` przechodzi
             Dowod na czysta historie, wykonany 2026-08-27:
             `git log --all -- .claude/settings.local.json` -> 0 commitow,
             `git ls-files` -> brak. ZAKRES DOWODU: `--all` przechodzi po
             REFACH, nie po obiektach nieosiagalnych. Dla tego repo to
             wystarcza, bo cztery drafty bez refu zostaly w QR-A utrwalone
             tagami `archive/p11-*`, wiec `--all` je obejmuje

F-5  zarejestrowana proba zlamania HARD RULE                       SREDNI
     komenda budujaca polaczenie poswiadczeniem aplikacyjnym z pliku
     konfiguracyjnego; zablokowana przez klase B. Tresci nie cytujemy
     STATUS: OPEN — waga procesowa; przeslanka przy pozycji
             „rotacja pozostalych poswiadczen" wyzej

F-6  reguly sciezkowe `Read()` sa ZAKRESOWE                        SREDNI
     `deny` obowiazuje w zasiegu projektu, wiec plik konfiguracyjny
     w INNYM worktree byl poza jego zasiegiem
     STATUS: OPEN — wlasnosc silnika, nieusuwalna regula. KROK A usunal
             lokalne `allow`, ktore ten zasieg POSZERZALY

F-7  odczyt tresci z pominieciem regul sciezkowych `Read()`        SREDNI
     dotyczy narzedzia `Grep`, a w tej samej klasie takze czytnikow
     powloki (`grep`, `cat`, `head`, `Get-Content`): `deny Read(**/*.sql)`
     i `Read(**/*.bak)` NIE MAJA odpowiednika w klasie B, wiec zrzut bazy
     w repo nie jest zatrzymany niczym
     do tej samej klasy nalezy `git diff --no-index <plik1> <plik2>`, ktore
     drukuje pelna tresc dowolnego pliku SPOZA repo jako diff. Regula
     `Bash(git diff *)` zyje zarowno lokalnie, jak i w warstwie REVIEWOWANEJ,
     wiec KROK A tego nie dotyka — ekspozycja istniala przed nim
     STATUS: OPEN i NIEZMIERZONE. Pomiaru nie wykonano, bo wymagalby
             zapisania wabika do repo. KROK A usunal szerokie lokalne
             `Bash(grep *)`, co ZWEZA powierzchnie i NIE zamyka findingu
```

#### Co `KROK A` usunął — klasy, nie pojedyncze reguły

`63` reguły `allow` w czterech worktree (`159` → `96`). Worktree
`SolarLi-readonly` nie ma tego pliku w ogóle.

```
mysqlsh z nieograniczonym ladunkiem albo dowolnym hostem   F-1
  — takze pisownie ze sciezka absolutna i `.exe` (zasada z F-2)
  — takze forma `-f <plik>`, bo tresc pliku jest MUTOWALNA
  — takze forma urwana na `-e` bez ladunku: nie odblokowuje niczego
    przy dopasowaniu doslownym, a przy prefiksowym daje bramke 10.
    Semantyka NIEZMIERZONA, wiec fail-closed
`curl.exe` z wildcardem                                    F-2
wykonanie dowolnego kodu ze stdin (`python -`)
interpreter z wildcardem = dowolne wykonanie kodu
  (`php.exe *`, `php.exe -r`, `$PHP *` — regula pozornie
   martwa, ale forma BEZ cudzyslowow dopasowuje sie)
wykonanie skryptu repo albo scratchpada PO SCIEZCE
  — allowlista po sciezce ufa MUTOWALNEJ tresci
  — w tym JEDNA regula uruchamiajaca reconciliation z `--apply`,
    czyli ZAPIS DO BAZY bez bramki
`Read()` poszerzajace zasieg poza projekt: inny worktree, caly profil
  uzytkownika (a wiec `~/.ssh` i credential store), caly dysk systemowy,
  caly `Program Files`, caly katalog serwera WWW               F-6
  — takze `Read(//c/Program Files/MySQL//**)`: nadzbior dwoch wezszych regul
    obok, ktore zostaly. PODWOJNY ukosnik, czyli znowu semantyka
    NIEZMIERZONA -> ta sama zasada fail-closed
czytniki tresci z wildcardem: `Bash(grep *)` w trzech worktree  F-7
`php -i` — drukuje zmienne srodowiskowe
DWIE konkretne reguly `git` z wildcardem: `Bash(git *)` i `Bash(git branch *)`
  — `git -c core.hooksPath=<pusty>` wylacza CALY Layer 1 BEZ `--no-verify`
  — `git branch -d` kasuje galaz; `CLAUDE.md` punkt 8 NIE wymienia jej
    z nazwy, podstawa jest klauzula otwartej listy z tego samego punktu
    („jezeli operacja jest nieodwracalna [...] i tak zapytaj")
`Bash(git add *)` w dwoch worktree, ktorych nowy wpis w `.gitignore`
  NIE OBEJMUJE — czyli dokladnie tam, gdzie model zagrozenia F-4 zyje
`gh repo *` — operacja wychodzaca i zmieniajaca stan
`awk ' *` — dowolny program awk: `system()`, zapis do pliku, `ENVIRON`
`cp` miedzy worktree — zapis poza wlasnym worktree, wbrew `CLAUDE.md` 1a
odczyt `*.sql` przez powloke z pominieciem `deny Read(**/*.sql)`
```

#### Co świadomie ZOSTAŁO — rezydua nazwane

Zostawione, żeby następny przegląd ich nie odkrywał jako nowych. **Żadne
z nich nie jest zgodą na poszerzanie** — to lista do rozstrzygnięcia, nie
lista zaakceptowana:

Wyliczenie jest **dosłowne i z worktree**, nie parafrazą — parafraza już raz
zamaskowała regułę szerszą, niż brzmiał jej opis.

```
regula                                     worktree            powod pozostawienia
Read(//tmp/**)                             SolarLi, stocks     w Git Bash to katalog TEMP
                                                               stacji, a wiec scratchpady
                                                               WSZYSTKICH sesji. Srodowisko
                                                               nakazuje uzywac scratchpada
Read(//c/xampp/php/**)                     stocks              instalacja PHP
Read(//c/Program Files/MySQL/MySQL Shell 8.0/bin/**)  SolarLi  lokalizacja binarki mysqlsh
Read(//c/Program Files/MySQL/MySQL Shell 8.4/bin/**)  SolarLi  jw.
Bash(C:/xampp/php/php.exe -l *)            SolarLi             TRZECIA pisownia lintu —
                                                               patrz uwaga o lincie nizej
Bash(cd *)                                 SolarLi             redundantne: zmierzono, ze
                                                               idiom `cd X && ...` przechodzi
                                                               juz bez zadnej reguly
Bash(where mysqlsh *)                      SolarLi, images     lokalizator, NIE launcher.
Bash(where.exe mysqlsh *)                  SolarLi             ZYWY przyklad klasy F-2:
Bash(where mysql *)                        SolarLi             ta sama komenda w dwoch
Bash(where php *)                          images, stocks      pisowniach, obie wpuszczone.
Bash(where.exe php *)                      stocks              `where.exe php` jest TYLKO
Bash(ls /c/php* /c/xampp/php/php.exe ...)  images              w stocks — nie skracac tego
                                                               do „obie w obu"
Bash(nslookup <literalny host>)            images              JEDYNA pozostala regula
                                                               dotykajaca bramki 11.
                                                               Zapytanie DNS na literalny
                                                               host, NIE wynosi tresci repo
Bash(git diff *)                           stocks              dubluje warstwe projektu —
                                                               patrz UWAGA przy F-7
Bash(git check-ignore *)                   SolarLi             read-only plumbing. NIE MAJA
Bash(git fsck *)                           SolarLi, stocks     odpowiednika w warstwie
Bash(git rev-list *)                       SolarLi             reviewowanej, wiec zyja
Bash(git ls-tree *)                        SolarLi, stocks     WYLACZNIE w niereviewowanej.
Bash(git merge-tree *)                     SolarLi             Zadne nie siega bramki z §8,
                                                               z WYJATKIEM zastrzezenia:
                                                               `git merge-tree --write-tree`
                                                               zapisuje obiekty do bazy
                                                               obiektow, bez refow i commita.
                                                               Ta jedna regula jest TYLKO
                                                               w SolarLi — NIE w stocks
Bash(git -C <inny worktree> status ...)    SolarLi (8 regul)   odczyt miedzyworktree;
                                                               samo `status`, bez tresci
Bash(./mysqlsh.exe ...)                    SolarLi (5 regul)   ladunek SQL DOMKNIETY, ale
                                                               binarka jest brana ze SCIEZKI
                                                               WZGLEDNEJ — ta sama zasada
                                                               „allowlista po sciezce ufa
                                                               mutowalnej tresci", mocniejsza
reguly martwe i zuzyte                     images (2)          odwolania do plikow i sesji,
                                                               ktore juz nie istnieja
```

**Uwaga o lincie.** `php -l` nie wykonuje skryptu, ale `-d extension=` jest ścieżką
ładowania modułu. **Ta sama klasa istnieje w warstwie REVIEWOWANEJ** (`php -l *`,
`php83 -l *`), więc usunięcie kopii lokalnej niczego by nie zamknęło. Ma to
znaczenie przy pauzie `KROKU B2`: `php.exe -l` był jego ostatnią pozycją,
a część tej zgody **już żyje** w warstwie lokalnej.

**Uwaga o kontroli HARD RULE — stan po `KROKU A`, zmierzony `2026-08-27`:**

```
stocks        3 reguly literalne z ABSOLUTNA sciezka: `SELECT CURRENT_USER()`
              ORAZ `SHOW GRANTS FOR CURRENT_USER()`   <- kontrola pelna
SolarLi       regula z obiema czesciami istnieje, ale przez `./mysqlsh.exe`,
              czyli dziala tylko przy cwd = katalog binariow  <- w praktyce martwa
allegro-v2    wylacznie `SELECT CURRENT_USER()`, BEZ `SHOW GRANTS`
images        ZADNEJ — sa literalne `mysqlsh`, ale zapytania diagnostyczne
```

Skutek: w trzech z czterech worktree **druga połowa kontroli HARD RULE
(`SHOW GRANTS`) pójdzie z monitem** — o ile zostanie wywołana w pisowni
nieobjętej regułą warstwy projektu; ta sama warunkowość co w `F-2`.
Monit **nie jest utratą kontroli** i **NIE WOLNO go „naprawiać" szeroką regułą
`mysqlsh`** — to była pierwsza przyczyna `F-1`. Jeżeli reguła ma wrócić, to
wyłącznie jako literał z absolutną ścieżką, wzorem `stocks`.

Literalne reguły `mysqlsh` zostawione poza kontrolą HARD RULE to **zużyte
zapytania diagnostyczne** (`sys_logs`, `sys_sync_runs.meta`, `SHOW COLUMNS`,
`SHOW CREATE TABLE`) — kategoria „martwe i zużyte", nie „kontrola". Dwie z nich
wstępnie autoryzują odczyt **surowych `sys_logs`**; odczyt jest legalny, ale
przy wklejaniu wyniku obowiązuje redakcja z `CLAUDE.md` 1b.

#### Czego `KROK A` NIE zrobił

```
NIE zmienil `.claude/settings.json` ani `~/.claude/settings.json`
NIE zapobiega ponownemu narastaniu warstwy lokalnej (F-3)
NIE domyka bramki 10: warstwa PROJEKTU nadal ma regule `mysqlsh`
     z otwartym ladunkiem `-e` — decyzja operatora: nie ruszac teraz
NIE naprawia blokad po PODCIAGU w tekscie komendy (nizej)
NIE jest DLP i nie wykrywa hasel, tokenow ani danych osobowych
NIE zmierzyl semantyki dopasowania regul BEZ trailing `*` — dlatego
     reguly o nieznanej semantyce usunieto zamiast ocenic
NIE zostal zacommitowany — commit jest osobnym HUMAN_GATE
```

**Ta lista opisuje `KROK A` i pozostaje prawdziwa HISTORYCZNIE.** Dwa jej wiersze
przestały opisywać stan bieżący po `F-1` z `2026-08-28` (commit `58c8a0a`):
warstwy `.claude/settings.json` i `~/.claude/settings.json` **zostały** zmienione,
a bramka 10 **jest** domknięta w obu — szeroka reguła `mysqlsh` z otwartym `-e`
już w nich nie istnieje. Pozostałe wiersze listy są nadal aktualne; w szczególności
`F-3` (narastanie warstwy lokalnej) jest nietknięty i to on trzyma `F-1`
na `MITIGATED` zamiast `CLOSED`. Wierszy nie usuwamy — `KROK A` i `F-1` to dwie
różne zmiany i historia jednej nie jest opisem drugiej.

**Blokady po podciągu — zachowanie zastane, NIE naprawiane.** Reguły `deny`
klasy B dopasowują **tekst komendy**, nie jej działanie. Skutkiem jest twarda
blokada — bez monitu, więc operator jej nie widzi — dla komend dowodliwie
nieszkodliwych, np. `git check-ignore` albo `test -f` na nazwie pliku
konfiguracyjnego. Zmierzono osiem takich przypadków. **Właściwą reakcją NIE
jest przeformułowywanie komendy tak, żeby nie wymawiała nazwy pliku** — to jest
uczenie się obchodzenia własnej kontroli. Naprawa jest osobną, otwartą pozycją.

**Rozjazd odnotowany, NIEROZSTRZYGANY tym wpisem:**
`.claude/skills/solarli-task/SKILL.md` sekcja 1 wymienia `git fetch` jako
autonomiczną operację read-only. Technicznie `git fetch <refspec>` aktualizuje
refy, `--prune` je usuwa, a transport `ext::` wykonuje polecenie lokalnie.
Decyzja należy do operatora.

#### Pozycje otwarte wynikające z tego zapisu

- [x] ~~**rozstrzygnąć regułę `mysqlsh` w warstwie PROJEKTU**~~ — **ROZSTRZYGNIĘTE
      `2026-08-28`, WARIANT A**, commit `58c8a0a` (`PUSHED`, NIE `DEPLOYED` —
      `.claude/` jest na liście wykluczeń deployu). Reguła usunięta z warstwy
      projektu **i** z warstwy stacji; nie zastąpiono jej żadną nową regułą,
      w szczególności żadnym `deny` — `deny` blokowałoby ścieżkę HARD RULE twardo
      i bez monitu, czyli powielałoby patologię „blokad po podciągu".
      Bramka 10 stoi teraz na **uwadze operatora czytającego treść monitu**, a nie
      na mechanizmie. To świadome ograniczenie WARIANTU A, nie przeoczenie.
      **Pozycja `KRYTYCZNA` zamknięta; finding `F-1` pozostaje `MITIGATED`,
      nie `CLOSED`** — przyczyną nadal żyjącą jest `F-3` (pozycja niżej)
- [x] **`.claude/agents/db-data-reviewer.md` wymaga synchronizacji z aktualną
      polityką uprawnień PRZED przywróceniem dostępu do bazy w `QR-G`.**
      **WYKONANE `2026-09-08`** pod bramką operatora (fakt zamknięcia `QR-G`:
      blok DONE): plik mówi teraz „autonomicznie, ale dopiero po kontroli
      połączenia", powtarza wyjątek `alg_accounts`, zakazuje `--no-password`
      i kopiowania hasha/treści grantów z `SHOW GRANTS`, i zapisuje, że
      Auto Mode nie gwarantuje monitu z `settings.json` (obserwacja sesji,
      nie specyfikacja). Decyzja operatora: `mysqlsh` NIE trafia do `ask`;
      `settings.json` nietknięty. Zapis historyczny pozycji: plik
      deklaruje, że zapytania diagnostyczne wolno wykonywać **bez pytania**,
      i podaje dosłownie komendę, której `allow` usunięto w `F-1` — po zmianie
      ta ścieżka idzie z monitem. Plik nigdy nie nadawał uprawnień, tylko je
      opisywał, więc **nie jest to regresja `F-1`**, tylko rozjazd docs↔stan.
      Nie poprawiono go przy okazji: to **plik sterujący AI** wg `CLAUDE.md`
      punkt 5, więc wymaga własnej bramki i obu reviewerów
- [ ] **`F-3`: mechanizm przeciw narastaniu warstwy lokalnej.** Naturalnym
      adresem jest `QR-E` (review enforcement), ale `QR-E` jest dziś zdefiniowane
      jako kontrola review i wykrywanie `--no-verify` — **o warstwie uprawnień
      nie mówi nic**. Przypisanie `F-3` do `QR-E` byłoby więc decyzją, nie
      odczytem tego backlogu, i **nie jest tu dokonywane**. Do czasu rozstrzygnięcia
      `F-3` pozostaje pozycją bezpieczeństwa, czyli **poza kolejką `QR-`** —
      inaczej mechanizm samoczynnego narastania zostałby zamrożony do Golden
      Checkpoint, wbrew wyłączeniu zapisanemu na górze tej sekcji
- [ ] **wyznaczyć wyzwalacz i właściciela przeglądu warstwy lokalnej** — bez tego
      cleanup jest jednorazowy, a `F-3` gwarantuje powrót do stanu sprzed `KROKU A`
- [ ] **przejrzeć warstwę stacji `~/.claude/settings.json`** — diagnoza
      odnotowała `allow 13` **oraz `hooks`**, czyli mechanizm wykonania
      polecenia przy zdarzeniach narzędziowych. Warstwa jest niewersjonowana,
      poza repo i nigdy nie była reviewowana. **POZA zakresem `KROKU A`, bez
      oceny treści** — zgłoszony jest brak przeglądu, nie zawartość
- [ ] **dopisać oś statusów findingów do `docs/00`** (`OPEN` / `PARTIAL` /
      `MITIGATED` / `CLOSED`), żeby findingi `QR-F` nie wniosły drugiego,
      równoległego słownika do tej samej sekcji. **Ostrzeżenie dla przyszłego
      edytora:** token `PARTIAL` jest już użyty w `docs/00` w osi LOCAL TOOLING
      w znaczeniu „dwie luki dowodowe". Znaczenia są bliskie, ale NIE tożsame —
      nie sklejać obu osi przez wspólny token
- [ ] **rozstrzygnąć rezydua** z bloku „Co świadomie ZOSTAŁO"
- [ ] **naprawa blokad po podciągu** — dziś model uczy się przeformułowywać
      komendy zamiast trafiać na bramkę

### Zasada przy przyszłym deployu

To nie jest zadanie do odhaczenia, tylko zasada obowiązująca przy każdym wdrożeniu.

W repo **nie ma skryptu deployu** — wdrożenie jest ręcznym, rekurencyjnym uploadem.
`.gitignore` kontroluje wyłącznie Git i **nie ma wpływu na zakres uploadu**.

Przed każdym deployem jawnie wykluczyć:

- artefakty lokalne, logi (`logs/`), dumpy bazy (`database/`)
- konfigurację z sekretami (`config.php`, `config.env`, `.env`)
- pliki narzędziowe środowiska (`.claude/`)
- **dokumentację projektu i instrukcje (`docs/`, `CLAUDE.md`)**
- **pliki koordynacyjne w roocie (`HANDOFF_*.md`, `TO_COORDINATOR_*.md`)** —
  od `QR-A` usunięte z `HEAD`, ale wykluczenie zostaje: wracają przy checkoucie
  starszej rewizji
- **`scripts/githooks/`** — narzędzia stacji roboczej, na hostingu bezużyteczne
- **`scripts/registry/`** — jw.; narzędzie stacji roboczej. Dodane `2026-08-29`
  wraz z `QR-B`. `scripts/` jest katalogiem wdrażanym **selektywnie**
  (`scripts/cron/reconcile_*_apply.sh` są na hostingu), więc bez tego wpisu
  domyślnym skutkiem rekurencyjnego uploadu jest wgranie `task_registry.sh`.
  Waga nie bierze się z tego, że skrypt „coś zrobi" — na hostingu nie ma repo,
  więc padnie na `git rev-parse`. Bierze się stąd, że dowodem po incydencie
  `2026-08-16` było **zero plików `.php`/`.sh`/`.phar` w katalogu domowym**,
  a ten katalog cicho dokłada `.sh` do zbioru domyślnie wysyłanego
- **`tests/`**, w tym `tests/githooks_layer1_test.sh` i `tests/task_registry_test.sh`

**Workflow MPN / identity (run B+C, `2026-09-23`) — jawnie DOŁĄCZYĆ do wdrażanego zbioru:**

- `cron/identity_mpn_run.php` oraz cały `lib/identity/` **razem z** `lib/identity/data/manufacturer_sources.json`
  (rejestr = allowlista hostów; brak pliku = runner kończy się błędem bez pracy)
- `scripts/cron/identity_mpn_weekly_apply.sh` — `scripts/` jest wdrażany selektywnie, więc wrapper
  trzeba dopisać jawnie (inaczej wpis crona w dPanel nie ma czego wołać)
- `scripts/manual/identity_queue_export.php` / `identity_queue_apply.php` — **tylko jeśli** operator
  zdecyduje, że kolejkę obsługuje na hostingu (oba mają bramkę CLI przed odczytem `config.php`);
  pozostałe `scripts/manual/identity_*` (dry-runy, pilot) NIE są wdrażane
- `config.php` na hostingu: nowe klucze `identity.pdftotext_bin`, `identity.storefront_host`
  (wzór: `config.example.php`); wymaga binarki `pdftotext` na hostingu (dziś brak)
- `tests/` nadal wykluczone (w tym `tests/support/identity_*`)

Osobno **`deploy/`**: to katalog ŹRÓDEŁ, a nie treści do wgrania pod tą nazwą.
`deploy/logs-deny.htaccess` instaluje się **jako `logs/.htaccess`**, nie jako
`deploy/logs-deny.htaccess`. Rekurencyjny upload całego `deploy/` nie zrobi
szkody (plik niesie same dyrektywy odmowy), ale **nie zamknie** pozycji
bezpieczeństwa — ta wymaga dowodu HTTP 403 z katalogu logów.

Grupy z dokumentacją i plikami koordynacyjnymi bywają pomijane, a są wśród
najwrażliwszych: zawierają opis otwartych podatności, ścieżki do artefaktów
z tokenami oraz nazwy hosta, bazy i użytkowników. Nie ma tam wartości sekretów,
ale jest gotowa mapa celów.

---

## PÓŹNIEJ

### 21. Lifecycle ofert

`products.availability_status` ma pisarza i **nadal nie ma czytelnika**.
Docelowym czytelnikiem jest bramka publikacji w warstwie kanału.

- [ ] blokada publikacji
- [ ] pause / end aktywnej oferty
- [ ] resume po powrocie produktu

Podstawa rozdziału: `docs/08_PRODUCT_REQUIREMENTS.md` §7 i §11 — status produktu
bazowego to co innego niż status oferty kanałowej.

### 22. Allegro foundation — pozostałe kategorie

- [ ] odświeżyć snapshoty `46107`, `121600`, `121619`, `261258` (kwiecień 2026)
- [ ] pobrać PIERWSZE snapshoty `147642` i `19167` — kategorie nowe od mapowania
      `2026-09-10` (po `1` produkcie: `6945`, `6946`); bez nich `--check-params`
      daje `5`. Fetch = API = bramka 8. NON-BLOCKING dla zamkniętego CATEGORY-MAP
- [ ] przygotować matrix parametrów
- [ ] `alg_attribute_value_map` — tabela nie istnieje w bazie

**`121600` i `46107` są kategoriami kontrolnymi. Obecny priorytet to BRAK REGRESJI.**

Legacy behavior `248811_958954` w `121600` **pozostawione świadomie**. Nie zakładamy,
że zachowanie `322024` należy automatycznie przenieść na pozostałe kategorie —
ewentualna analiza wymaga osobnego taska i HUMAN_GATE.

### 23. Compliance / GPSR

`safety_information` w RAW ma strukturę, ale wszystkie pola są `null`,
`gpsr_certificates` puste.

- [ ] model producentów, fallback własnej marki, dane bezpieczeństwa, blokady publikacji

### 24. Shipping

Stoi na trzech pustych tabelach RAW bez sweepu — patrz pozycja `8`.

### 25. Generator v3

Nierozpoczęty. Komponenty: `PricingResolver`, `CategoryRuleResolver`,
`PayloadBuilder`, `OfferValidator`, `OfferRepository`, `OfferSyncService`.

### 26. Orders / Woo

`alg_offers` `13`, `alg_orders` `1`. Uwaga: `alg_orders` zawiera dane osobowe.

---

## NIE RUSZAĆ TERAZ

- dużego refactoru generatora v2
- pełnego generatora v3
- **usuwania allowlisty stocków** w `cron/shoper_build_products.php` — sweep jej NIE zastępuje; test regresji: `5116` (`purchase_price_net = 4.05`)
- podnoszenia `SAFETY_LIMIT` w reakcji na STOP — to sygnał problemu z pokryciem sweepu, nie za ciasny próg
- wgrywania rekurencyjnie katalogu projektu na hosting bez sprawdzenia zawartości
- produkcyjnego deployu przez Claude
- produkcyjnego zapisu do bazy przez Claude bez HUMAN_GATE
- zmian schematu bez osobnego planu migracji
- **zgadywania MPN** — dotyczy także POC z pozycji `2`
