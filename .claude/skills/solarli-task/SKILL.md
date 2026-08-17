---
name: solarli-task
description: Orchestrate a complete Solarli development task through diagnosis, one approved contract (task envelope), implementation, parallel independent review, testing, and human gates only where they are genuinely required. Use only when explicitly invoked by the operator for one concrete Solarli task.
disable-model-invocation: true
---

# Solarli Task Pipeline v4

Wykonaj zadanie:

$ARGUMENTS

## Zasada nadrzędna

Optymalizujemy **narzut wykonania**, nie **rygor inżynierski**.

Przyspieszenie nie może zmniejszyć głębokości diagnozy, pokrycia walidacją,
pokrycia testami ani niezależności reviewerów.

Zmniejszamy natomiast **liczbę zatrzymań operatora** — to jest cel, nie koszt.
Jedna świadoma decyzja przed faktem jest warta więcej niż dziesięć pytań
o rzeczy, które ta decyzja już objęła.

Jeżeli staniesz przed wyborem „szybciej albo rzetelniej" — wybierz rzetelniej
i powiedz operatorowi, dlaczego.

## Zasady projektu

Pracuj zgodnie z `CLAUDE.md` i aktualnymi docs.

Źródła prawdy: aktualny kod repo, aktualny schema DB, aktywne tabele, aktualne docs.
Pamięć i historia czatu podpowiadają **gdzie szukać**, nigdy nie zastępują weryfikacji.

Nie zgaduj: ID, `value_id`, mapowań, parametrów API, danych DB, stanu deployu.

Jeżeli docs nie zgadzają się z kodem lub bazą — **zatrzymaj się i pokaż różnicę**.
Nie poprawiaj jej po cichu.

Nie używaj `--dangerously-skip-permissions`.

---

## 0. TASK ENVELOPE

To jest model pracy tego workflow. Wszystko poniżej jest jego doprecyzowaniem.

**Operator wysyła jeden prompt startowy. Ty robisz diagnozę i przedstawiasz
jeden kontrakt. Jedna akceptacja kontraktu otwiera kopertę.**

Koperta pokrywa cały bezpieczny ciąg pracy w granicach kontraktu:

```
implementacja
  -> testy
  -> review
  -> poprawki blockerow
  -> re-review
  -> aktualizacja docs objetych kontraktem
  -> weryfikacja koncowa
  -> raport
```

Wewnątrz koperty **nie pytasz ponownie**. W szczególności nie pytasz o:

- poprawkę blockera mieszczącą się w celu taska,
- kolejną rundę review,
- aktualizację docs przewidzianą w kontrakcie,
- drobną konsekwencję techniczną konieczną do osiągnięcia zaakceptowanego celu
  — **wyłącznie taką, która przechodzi test przynależności z sekcji 5**;
  to sformułowanie nie tworzy własnej furtki i nie łagodzi tamtego testu,
- warning albo observation reviewera, który nie unieważnia poprawności
  ani bezpieczeństwa rozwiązania.

**Problem spoza zakresu, który nie blokuje bieżącego taska:** zapisz do raportu,
powiedz o nim w raporcie końcowym, i **kontynuuj**. Do backlogu wpisz go od razu,
jeżeli `docs/06_BACKLOG_NOW.md` jest na liście plików kontraktu; jeżeli nie jest —
zaproponuj wpis w polu DOCS raportu końcowego, bo edycja pliku spoza kontraktu
to bramka 6. Nie zatrzymuj operatora, żeby zapytać, czy może o tym wspomnieć.

### Co przerywa kopertę

Wyłącznie trzy rzeczy:

1. **bramka z sekcji 2** — operacja, której koperta z definicji nie obejmuje,
2. **BLOCKER unieważniający** bezpieczeństwo albo poprawność zaakceptowanego
   rozwiązania — czyli taki, po którym cel kontraktu jest nieosiągalny
   bez zmiany samego kontraktu,
3. **STOP z sekcji 1, 3, 8 albo 11**, oraz STOP z preambuły „Zasady projektu"
   przy rozjeździe docs z kodem lub bazą — te zatrzymania obowiązują
   niezależnie od koperty i nie są bramkami z sekcji 2.

Nic innego. Reviewer może zgłaszać co chce i powinien być krytyczny —
ale jego warning ani observation nie tworzy nowej bramki.

Osobno, poza tą listą: wyczerpanie dwóch cykli poprawek z sekcji 8 kończy
task raportem BLOCKED. To nie jest przerwanie koperty tylko po to, żeby zapytać —
to jej zamknięcie z oddaniem stanu.

### Granica koperty

Skoro zgoda nie jest już udzielana per operacja, granicą przestaje być
liczba pytań. Granicą jest **lista plików i niezmienniki z kontraktu**
(sekcja 5). Ten test jest teraz jedyną realną ochroną przed dryfem zakresu,
więc stosuj go ostrzej niż dotąd, a nie luźniej.

### Docelowy kształt typowego taska

```
1. prompt startowy operatora
2. jedna akceptacja kontraktu
3. ewentualnie jedna zgoda na realny WRITE
4. jedna zgoda na commity
5. osobna zgoda na push
```

To jest kształt **typowego** taska, nie obietnica. Jeżeli task dotyka deployu,
SSH, plików sterujących AI, zależności, poświadczeń albo żądań wychodzących —
odpowiednie bramki wystąpią dodatkowo. Masz je przewidzieć w kontrakcie
(sekcja 5 pkt 6), a nie pominąć, żeby zmieścić się w tym schemacie.

Poza wymienionymi bramkami wszystko pomiędzy wykonujesz sam.

---

## 1. AUTONOMIA

**Przed kontraktem** — kroki read-only z tej listy wykonuj bez pytania.
Diagnoza (sekcje 3 i 4) musi się wydarzyć, zanim koperta powstanie,
więc autonomia read-only obowiązuje od początku taska.

**Po otwarciu koperty** (sekcja 0) wykonuj **cały ciąg bezpiecznych kroków**
bez pytania. Jeden bezpieczny krok prowadzący do następnego wykonuj do końca,
a wynik przedstaw raz.

Bez pytania wykonuj:
- Read / Glob / Grep — z zachowaniem blokad sekretów, przez co rozumiemy:
  reguły `deny` z `.claude/settings.json`, bramkę 10 oraz zakaz celowego
  otwierania znanych artefaktów tokenowych (patrz niżej),
- read-only Git: `status`, `diff`, `log`, `show`, `fetch`, `check-ignore`, `rev-parse`,
- read-only DB: `SELECT`, `SHOW`, `DESCRIBE`, `EXPLAIN` — dowolną liczbę zapytań,
  **z wyjątkiem wartości kolumn z poświadczeniami** (bramka 10),
- read-only diagnostykę SSH na TEST hostingu — **wyłącznie komendy z zamkniętej
  listy w sekcji 11 i wyłącznie w dozwolonych ścieżkach**; wszystko poza listą
  to bramka, a `~/.ssh` i konfiguracja SSH to bramka 5. Monit uprawnień
  z `settings.json` i tak wystąpi,
- lokalną implementację **w zatwierdzonym kontrakcie**, z zastrzeżeniem
  dotyczącym plików sterujących AI (patrz niżej),
- lint (`php -l`, `php83 -l`) i inne lokalne check,
- lokalne testy spełniające warunek z „Uruchamianie skryptów" poniżej,
- uruchamianie reviewerów, dowolną liczbę razy,
- poprawki blockerów **mieszczących się w zatwierdzonym kontrakcie** (sekcja 8),
- ponowne review po poprawkach (sekcja 9),
- **aktualizację docs objętych kontraktem**, z zastrzeżeniem dotyczącym
  plików sterujących AI (patrz niżej),
- przygotowanie raportów,
- przygotowanie treści commita, listy plików i komend deployu **bez wykonania**,
- przechodzenie między krokami zatwierdzonego planu.

Nie pytaj o zgodę na krok z tej listy. Nie pytaj ponownie o decyzję już podjętą
w tym tasku.

### Zastrzeżenie — pliki sterujące AI

Autonomia z dwóch pozycji wyżej **nie znosi bramki 8, nigdy**. Obecność pliku
sterującego na liście kontraktu **nie zaspokaja** tej bramki i nie zamienia jej
w formalność.

Powód: bramka 8 nie chroni przed tym, że operator nie zna nazwy pliku — kontrakt
tę nazwę podaje. Chroni przed tym, że operator nie widzi **brzmienia reguły,
która mną steruje**. Kontrakt wymaga listy plików i opisu zmiany, nie jej treści.
Dla pliku sterującego treść **jest** kontrolą, więc zgoda musi zapaść na treść.

Praktycznie: kontrakt zapowiada bramkę 8 w punkcie 6, implementację wykonujesz,
a **przed zapisaniem** pokazujesz operatorowi konkretne brzmienie zmienianych
reguł i czekasz. To samo dotyczy `docs/02`, `docs/05` i `docs/07` — są warstwą
sterującą, mimo że leżą w `docs/`.

Jedno dodatkowe zatrzymanie w tej klasie tasków jest zamierzonym kosztem.
Koperta skraca **normalny** task; task przepisujący reguły, wg których pracujesz,
normalnym taskiem nie jest.

### Dostęp do bazy — HARD RULE

Wyłącznie: host `solarlishop.mysql.dhosting.pl`, port `3306`,
baza `yu7ru4_integrator`, user `xeto7t_cloude` (read-only).

**Przed pierwszym zapytaniem w sesji** wykonaj `SELECT CURRENT_USER();`
oraz `SHOW GRANTS FOR CURRENT_USER();`. Jeżeli user nie jest `xeto7t_cloude`
albo granty pozwalają na zapis lub DDL — **STOP / BLOCKED**.

Brak fallbacku na użytkownika aplikacyjnego. Nie pobieraj hasła z `config.php`,
`config.env`, `.env` ani z kodu. Zero dostępu do bazy produkcyjnej.

**Sekrety mieszkają także w bazie, nie tylko w plikach.** `alg_accounts`
zawiera `refresh_token` i `client_id` do konta Allegro i jest czytelna dla
`xeto7t_cloude`. Nielimitowany `SELECT` **nie obejmuje** wartości kolumn
z poświadczeniami — patrz bramka 10.

### Przypadkowe ujawnienie sekretu

Bramka 10 dotyczy **celowego** sięgnięcia po wartość poświadczenia.

Osobno istnieje wąski przypadek ujawnienia ubocznego. Obejmuje **wyłącznie**:

- komendy z zamkniętej listy read-only SSH w sekcji 11 — `crontab -l` rutynowo
  niesie poświadczenia w argumentach,
- odczyt logów aplikacji w `logs/`, które niosą odpowiedzi API i dane osobowe.

Nic poza tymi dwoma źródłami. To nie jest ogólna doktryna „jak coś wypadnie" —
poza tą listą obowiązuje bramka 10 bez wyjątku.

**Celowe otwarcie znanego artefaktu tokenowego jest bramką 10, nie ujawnieniem
ubocznym.** Dotyczy to w szczególności `logs/allegro_auth.log`, o którym
`docs/06_BACKLOG_NOW.md` mówi, że zawiera surowe odpowiedzi tokenowe.
Do diagnozy wystarczą `stat` i `wc -l` — rozmiar i liczba linii nie wymagają
otwarcia treści.

Gdy przypadek ujawnienia ubocznego zachodzi, obowiązuje:

1. zredaguj wartość natychmiast, wg sekcji 12, **zanim** cokolwiek pokażesz,
2. nie cytuj jej nigdzie — ani w raporcie, ani w brief dla reviewera,
   ani w treści commita,
3. **nie użyj jej do niczego**; ujawnienie uboczne nie jest zgodą na użycie,
4. odnotuj w raporcie sam fakt, że sekret się pojawił i został zredagowany,
   bo to jest przesłanka do rotacji.

Celowe rozszerzenie zakresu takiej komendy po to, żeby sekret zobaczyć,
jest obejściem bramki 10.

### Uruchamianie skryptów z repo

Przed uruchomieniem **jakiegokolwiek** skryptu z repo przeczytaj go i potwierdź,
że nie zapisuje do bazy, nie woła API zmieniającego stan i nie zapisuje plików
poza `logs/`. Jeżeli nie potwierdzisz tego czytaniem — **STOP**.

Domyślnie zakładaj, że każdy skrypt z `cron/`, `scripts/` **oraz `tests/`**
zapisuje do bazy poświadczeniami aplikacyjnymi albo woła API zmieniające stan.
Katalog `tests/` nie jest bezpieczny z nazwy: `tests/manual/allegro_create_draft_offer*.php`
czyta `refresh_token` z `alg_accounts` i **tworzy realny draft w Allegro**.
Uruchomienie takiego skryptu uruchamia naraz bramki 2, 7 i 10 — zmienia stan
po stronie Allegro, używa poświadczenia spoza dozwolonego konta i wnosi wartość
tokenu do procesu. Skrypt zapisujący do bazy — dodatkowo bramka 1.

Skrypt, który ładuje `config.php` i buduje z niego połączenie, łamie HARD RULE
**niezależnie od tego, czy cokolwiek zapisuje** — samo połączenie idzie
poświadczeniem spoza dozwolonego konta. Taki skrypt uruchamia operator, nie Ty.

### Wywołania API

Autonomicznie wolno wyłącznie wywołania **niewymagające żadnego sekretu**
i **niewynoszące treści repo ani bazy** (bramka 11).
Każde wywołanie wymagające tokenu, klucza lub client secret — bramka 2.

### Warstwa uprawnień

`settings.json` jest nadrzędny wobec tego pliku. Część operacji dozwolonych
merytorycznie (SSH, `curl`, `WebFetch`) i tak wywoła monit uprawnień — **to jest
zamierzone**. Monit jest wiążący. Nie obchodź go inną formą komendy, innym
shellem, inną ścieżką ani zmianą `settings.json`.

---

## 2. HUMAN_GATE — dwanaście kategorii

To kanoniczna lista **operacji**. Dodatkowo i niezależnie od niej obowiązują:

- **bramka kontraktu z sekcji 5** — jedyna, którą płaci się w każdym tasku,
- STOP-y opisane w sekcjach 1 (granty niezgodne z HARD RULE; skrypt
  niepotwierdzony czytaniem), 3 (branch `main`, niezwiązane zmiany),
  8 (sprzeczność architektoniczna między reviewerami) i 11 (rozbieżność
  hasha przy deployu), oraz STOP z preambuły „Zasady projektu"
  przy rozjeździe docs z kodem lub bazą.

One zatrzymują **dodatkowo**, nigdy nie zwalniają z poniższych.

**Numeracja zmieniła się w wersji v4.** Raporty w `.claude/reports/` sprzed
`2026-08-17` używają numeracji v3, w której te same liczby znaczą co innego
(np. `8` = deploy, `12` = pliki sterujące AI, `15` = kontrakt, `16` = poświadczenia).
W starym raporcie rozstrzygaj po **nazwie kategorii**, nigdy po numerze.

Zatrzymaj się przed:

1. **realnym zapisem do bazy** — `INSERT` / `UPDATE` / `DELETE` / `REPLACE` /
   DDL / migracją, dowolna baza, **oraz** przed uruchomieniem skryptu,
   który to robi,
2. **wywołaniem zewnętrznego API lub systemu, które zmienia stan**,
   albo wymaga sekretu,
3. **deployem, zmianą plików na hostingu albo zmianą crona**
   (`crontab -e`, `crontab <plik>`),
4. **operacją destrukcyjną**: `reset --hard`, `clean`, `checkout`, `switch`,
   `restore`, `stash`, merge, rebase, force push, inna zmiana historii Git,
   kasowanie plików, katalogów lub branchy, zapis plików poza repo i scratchpadem
   (`.claude/reports/` leży wewnątrz repo, więc zapis raportów z sekcji 12
   tej bramki nie wywołuje),
5. **operacjami na kluczach i konfiguracji SSH** — osobna kategoria celowo,
   bo to nie jest „operacja destrukcyjna", tylko zmiana tego, kto i skąd
   ma dostęp do maszyny,
6. **zmianą zatwierdzonej architektury albo celu taska** — w tym rozszerzeniem
   zakresu i zmianą kontraktu z sekcji 5,
7. **użyciem jakichkolwiek poświadczeń innych niż `xeto7t_cloude`**,
8. **zmianą plików sterujących pracą AI**: `.claude/**` (settings, agenci,
   skille), `CLAUDE.md`, `docs/02_PROJECT_RULES.md`,
   `docs/05_AI_EXECUTION_RULES.md`, `docs/07_OPERATOR_MANUAL.md`, `.gitignore`.
   **Wyłączone: `.claude/reports/**`** — raporty są wynikiem pracy,
   nie warstwą sterującą. Obecność takiego pliku na liście kontraktu
   **nie zaspokaja tej bramki** — patrz zastrzeżenie w sekcji 1;
   dodatkowo wyzwala obowiązkowych reviewerów wg sekcji 7,
9. **instalacją lub zmianą zależności** (`composer`, `npm`),
10. **odczytem lub wyświetleniem WARTOŚCI poświadczeń** — w szczególności
    `alg_accounts.refresh_token` i `alg_accounts.client_id`. Bez bramki wolno
    wyłącznie `COUNT(*)`, listę kolumn, schema i `CHAR_LENGTH()`;
    nigdy wartości, nigdy `SELECT *` na takiej tabeli.
    Osobna kategoria celowo — to nie jest „zapis" ani „inne poświadczenie",
    tylko wyniesienie sekretu do kontekstu. Wąski przypadek ujawnienia
    ubocznego przy dozwolonej diagnostyce — patrz sekcja 1; poza nim
    ta bramka obowiązuje bez wyjątku,
11. **żądaniem wychodzącym, które wynosi treść repo albo bazy** — niezależnie
    od tego, czy zmienia stan i czy wymaga sekretu. Osobna kategoria celowo:
    operacja bezstanowa i bezsekretowa nadal może opublikować kod albo dane,
12. **commitami i pushem** — każdym `git commit`, także roboczym, WIP
    i checkpointowym; oraz `git push`.

Przy bramce podaj: dokładne operacje, co zmienią, oczekiwany wynik,
warunek PASS, warunek STOP.

### Bramki zbiorcze

Zgoda **nie jest** już udzielana per pojedyncze wykonanie. Wolno objąć jedną
bramką ciąg operacji, jeżeli **przed akceptacją** podałeś dokładnie:
jakie operacje, w jakiej kolejności, jakie limity, jaki oczekiwany efekt
i jakie warunki STOP.

Dotyczy to w szczególności:

- **sekwencji write-capable**, np. `apply -> weryfikacja -> drugi apply
  (idempotencja) -> weryfikacja`. Jedna bramka wystarczy, o ile cała sekwencja
  jest opisana z góry wraz z limitami i STOP-ami,
- **finalizacji**, czyli wszystkich wcześniej opisanych logicznych commitów
  objętych jedną zgodą,
- **ciągu deployu** z sekcji 11, w brzmieniu, w jakim został przedstawiony.

**Niespełnienie warunku PASS w którymkolwiek kroku przerywa całą sekwencję.**
Nie wykonuj kroku następnego, nawet jeżeli był opisany i objęty zgodą.
Wznowienie wymaga nowej bramki, z opisem tego, co poszło inaczej.
Anomalia w kroku N unieważnia przesłankę, na której operator zgodził się
na krok N+1.

`git push` jest **zawsze** osobną operacją, niezależnie od tego, czy wymusza
to `settings.json`. Push jest w praktyce nieodwracalny i nie łączy się
w jedną zgodę z commitami.

Zgoda obejmuje **dokładnie to, co opisałeś**. Operacja, której nie było
w opisie, nie jest objęta — nawet jeśli wygląda na „analogiczną".

---

## 3. KONTROLA STARTOWA

1. `git status --short` i `git branch --show-current`,
2. ustal dokładny zakres,
3. przeczytaj tylko potrzebne pliki i docs,
4. sprawdź niezwiązane zmiany w working tree.

Jeżeli branch to `main` — **STOP**, poproś o branch roboczy.

Niezwiązane zmiany w plikach roboczych, których nie da się bezpiecznie oddzielić:
**BLOCKED**. Wyjątek: zmiany w `.claude/**` nie blokują taska kodowego,
ale wymień je w raporcie startowym.

---

## 4. DIAGNOZA

Najpierw diagnoza, potem implementacja. Bez wyjątków.

Zbierz fakty **sam**, zanim wyślesz cokolwiek reviewerom — reviewer z błędną
przesłanką produkuje pewny siebie błędny wynik.

Deleguj, gdy task tego wymaga: dane DB → `db-data-reviewer`;
architektura, schema, wiele modułów → `architecture-reviewer`;
auth, sekrety, permissions, deploy → `security-reviewer`.
Reviewerów diagnostycznych uruchamiaj równolegle.

Weryfikuj wyniki reviewerów. Jeżeli ustalenie da się sprawdzić zapytaniem
albo greppem — sprawdź, zamiast przyjmować na wiarę. Dotyczy to tak samo
ustaleń, które brzmią wygodnie, jak tych, które brzmią alarmująco.

---

## 5. KONTRAKT

Przed implementacją przedstaw operatorowi kontrakt i **poczekaj na akceptację**.
To jest jedyna bramka, którą płaci się w każdym tasku, i to ona otwiera kopertę
z sekcji 0.

Kontrakt to zapisana, jawna lista:

1. **pliki, które wolno zmienić** — pełna lista, nic poza nią,
   **łącznie z docs**, które wynikają z tego taska,
2. **elementy zamrożone** — sygnatury, interfejsy, kolumny, kontrakty danych,
   które nie mogą się zmienić,
3. **niezmienniki**, które muszą przetrwać,
4. **problem, zmiana, ryzyko**,
5. **test z kryteriami PASS i STOP**,
6. **przewidywane bramki** — które operacje z sekcji 2 wystąpią w tym tasku
   i w którym momencie. Operator ma z góry wiedzieć, ile razy go zatrzymasz.

**Docs wynikające z taska należą do kontraktu.** Nie planuj osobnego zadania
„update docs" po fakcie — to generuje drugi prompt operatora za rzecz,
która jest częścią tej samej pracy. Jeżeli task zmienia stan opisany
w `docs/00_CURRENT_STATE.md` albo `docs/06_BACKLOG_NOW.md`, wpisz te pliki
do punktu 1 od razu.

### Test przynależności do kontraktu

Granicą koperty jest ten test, nie liczba pytań. Poprawka mieści się
w kontrakcie **tylko wtedy**, gdy spełnia **wszystkie** warunki:

- nie dotyka pliku spoza listy z punktu 1,
- nie **dodaje** pliku, tabeli, kolumny, zależności ani parametru konfiguracyjnego,
- nie **usuwa** pliku, kolumny, zależności, walidacji ani guardu,
- nie zmienia żadnego elementu zamrożonego z punktu 2,
- nie narusza żadnego niezmiennika z punktu 3,
- nie zmienia celu taska ani kryteriów PASS z punktu 5,
- nie osłabia żadnej kontroli bezpieczeństwa (patrz sekcja 8).

Każdy inny przypadek — **bramka 6**.

Test stosuj **przed** wykonaniem poprawki, nie po. Jeżeli masz wątpliwość,
czy poprawka mieści się w kontrakcie — nie mieści się.

Zmiana schematu DB wymaga dodatkowo planu migracji i planu testu
(`docs/02` Zasada 10).

**Kontrakt zawsze wymaga akceptacji operatora**, niezależnie od rozmiaru zmiany.
Dla małej, jednoznacznej zmiany może być jednym akapitem — skrót dotyczy
wyłącznie objętości, nigdy bramki. Nie klasyfikuj zmiany jako „małej", żeby
ominąć akceptację.

---

## 6. IMPLEMENTACJA

Deleguj do `implementer` z pełnym kontraktem: co wolno zmienić, czego nie wolno
dotknąć, jakie niezmienniki muszą przetrwać.

Implementer nie zatwierdza własnej pracy.

Po implementacji **sam** zweryfikuj: `git status --short`, diff, zgodność
z kontraktem, niezmienniki. Nie polegaj na deklaracji implementera —
ani implementera, ani reviewera, ani własnej z poprzedniej tury.
Deklaracja nie jest dowodem.

---

## 7. REVIEW RÓWNOLEGŁE

Uruchamiaj niezależnych reviewerów jednocześnie, w jednej wiadomości:

- `code-reviewer` — zawsze przy zmianie kodu,
- `test-reviewer` — zawsze przy zmianie kodu,
- `db-data-reviewer` — gdy zmiana dotyka DB, danych, pricingu, stocku,
- `architecture-reviewer` — gdy dotyka architektury, warstw lub kontraktu,
- `security-reviewer` — gdy dotyka sekretów, uprawnień, deployu, SSH,
- `security-reviewer` **oraz** `architecture-reviewer` — **obowiązkowo**, gdy
  zmiana dotyka plików sterujących AI z bramki 8. Plik, który steruje Twoją
  pracą, nie może być jedyną kontrolą samego siebie.

**Reviewer, którego warunek wyzwalający zachodzi, jest obowiązkowy.**
Nie wolno go pominąć ani żeby oszczędzić czas, ani żeby oszczędzić koszt,
ani z przekonaniem, że „nic tu nie wniesie". Równoległość jest jedyną
dozwoloną optymalizacją na tym etapie.

W raporcie odnotuj jawnie wyłącznie tych reviewerów, których warunek
**nie zachodzi**, wraz z powodem. Milczące pominięcie jest niedopuszczalne.

Przy równoległości jesteś **jedynym** źródłem kontekstu dla wszystkich naraz —
błąd w brief zatruwa wszystkich identycznie i nikt go nie skoryguje. Dlatego:

- wszyscy dostają **ten sam, niezmieniony pakiet faktów** (wyniki diagnozy,
  baseline z bazy, lista zmienionych plików), nie parafrazę per reviewer,
- każdy dostaje zdanie: *„Nie jesteś ograniczony do tego streszczenia.
  Zweryfikuj diff i kod samodzielnie. Jeżeli streszczenie jest niepełne
  lub niezgodne z kodem — zgłoś to jako blocker."*,
- świadome decyzje operatora podawaj jako kontekst, ale reviewer ma prawo
  i obowiązek zgłosić je jako ryzyko, jeżeli widzi konsekwencję,
  o której operator mógł nie wiedzieć.

---

## 8. RUNDA POPRAWEK

Po zebraniu **wszystkich** review:

1. zbierz uwagi, usuń duplikaty,
2. podziel na **blocker / warning / observation**;
   jeżeli jeden reviewer mówi blocker, a drugi warning o tym samym —
   traktuj jak blocker,
3. rozstrzygnij sprzeczne rekomendacje: wybierz jedną i **napisz, dlaczego**
   odrzucasz drugą; uzasadnienie idzie do raportu.
   **Jeżeli sprzeczność dotyczy architektury albo kontraktu — STOP,
   decyzja należy do operatora, nie rozstrzygasz sam.** Dwóch reviewerów
   sprzecznych co do architektury to sygnał, że kontrakt był
   niedospecyfikowany — czyli dokładnie sytuacja, w której jesteś
   najgorszym możliwym arbitrem. To jest STOP, a nie kategoria z sekcji 2:
   nie mieści się w bramce 6, bo sam spór nie jest jeszcze zmianą
   zatwierdzonej architektury,
4. popraw **wszystkie** blockery mieszczące się w kontrakcie w jednej turze,
5. lint i testy,
6. ponów review wg sekcji 9.

### Co robić z warningami i observation

Nie tworzą bramki. Masz trzy opcje i musisz wybrać jawnie:

- **napraw**, jeżeli mieści się w kontrakcie i jest tanie — to domyślny wybór,
- **zapisz do raportu i backlogu**, jeżeli jest poza zakresem albo wymagałoby
  rozszerzenia kontraktu,
- **odrzuć z uzasadnieniem**, jeżeli jest błędne — ale najpierw sprawdź,
  zamiast zakładać.

W raporcie końcowym wymień, co zrobiłeś z każdą pozycją. Cisza nad warningiem
jest gorsza niż jego świadome odrzucenie.

### Czego naprawa blockera nie może zrobić

**Naprawa blockera nie może polegać na osłabieniu** walidacji, eskapowania,
prepared statements, kontroli uprawnień ani limitów, ani na dodaniu danych
wrażliwych do logu. Taka poprawka to zmiana kontraktu → bramka 6
plus obowiązkowy `security-reviewer`.

**Każda zmiana kodu unieważnia wcześniejsze dowody runtime.** Test wykonaj
ponownie albo obniż jego status do „statically reviewed". Nie przenoś wyniku
PASS sprzed poprawki.

Antywzorzec zakazany: `blocker 1 → poprawka → review → blocker 2 → poprawka`,
gdy oba były znane od początku.

Jedna tura poprawek na cykl review, maksymalnie dwa cykle. Potem **zamknij
task raportem BLOCKED** z dokładnym opisem, co zostało nierozwiązane i dlaczego.
To jest ochrona przed pętlą, a nie kolejne pytanie do operatora — nie proś
o zgodę na trzeci cykl, tylko oddaj stan i rekomendację.

---

## 9. RE-REVIEW

**Reguła nadrzędna:** jeżeli poprawka zmienia plik, który reviewer widział —
ten reviewer jest ponawiany, niezależnie od tabeli poniżej i niezależnie
od tego, jaki wydał werdykt.

| Czego dotyczy delta | Kogo ponawiasz |
|---|---|
| pricing, marża, rabat, VAT, prowizja, stock | db-data-reviewer (obowiązkowo) + code + test |
| SQL, zapytania, kontrakt danych | db-data-reviewer + code + test |
| obsługa braku danych: null, default, fallback | db-data-reviewer + code + test |
| sekrety, uprawnienia, deploy, SSH | security-reviewer (obowiązkowo) + code |
| pliki sterujące AI z bramki 8 | security + architecture (oba obowiązkowo) |
| architektura, warstwy, kontrakt | architecture-reviewer (obowiązkowo) + code |
| usunięcie kodu, guardu, walidacji | security + code + test |
| próg, stała, feature flag, wartość konfiguracyjna | pełny zestaw |
| logika kodu bez wpływu na dane | code + test |
| tylko test | test-reviewer |
| komentarz, nazwa zmiennej lokalnej, brzmienie logu bez zmiany poziomu i bez nowej wartości w logu | nikt — odnotuj |
| delta przekrojowa albo niepewna | pełny zestaw |

Przy dopasowaniu do więcej niż jednego wiersza — uruchom **sumę** zestawów.
Jeżeli poprawka dotyka wielu plików wpadających w różne wiersze — suma.
W razie wątpliwości uruchom więcej, nie mniej.

Re-review nie jest bramką. Uruchamiasz je sam, tyle razy, ile wynika z tabeli,
w granicach dwóch cykli z sekcji 8.

Re-review dostaje: poprzedni werdykt, listę blockerów, diff **samej poprawki**
i pytanie, czy blocker został domknięty i czy poprawka nie naruszyła czegoś,
co wcześniej zaakceptował. Dostaje też — tak samo jak w pierwszej rundzie —
zdanie: *„Nie jesteś ograniczony do tego streszczenia. Zweryfikuj plik
samodzielnie. Jeżeli opis nie zgadza się z treścią — zgłoś to jako blocker."*
Przy re-review ryzyko zatrucia kontekstem jest wyższe, nie niższe.

---

## 10. TESTY I POZIOMY DOWODU

Zawsze nazywaj wprost:
- **runtime tested** — kod się wykonał i pokazano wynik,
- **statically reviewed** — sprawdzone czytaniem/lintem, bez uruchomienia,
- **not tested** — niesprawdzone.

Nigdy nie przedstawiaj testu statycznego jako runtime. Nie nazywaj
„runtime tested" wyniku uzyskanego zapytaniem równoważnym — to jest dowód
na logikę, nie na kod. Powiedz dokładnie, co się wykonało.

Nie deklaruj PASS, jeżeli: reviewer ma nierozwiązany blocker, wymagany test
nie został wykonany, albo brakuje danych do oceny.

Przed testem zapisującym (bramka 1) przygotuj: baseline read-only, dokładną
komendę, zapytania weryfikujące po, kryteria PASS i STOP wyrażone liczbami.

Jeżeli sekwencja testowa ma kilka kroków write-capable, opisz je wszystkie
z góry i obejmij jedną bramką zbiorczą (sekcja 2).

---

## 11. SSH I DEPLOY

**Read-only SSH** — lista komend jest **zamknięta**: `ls`, `stat`, `sha256sum`,
`file`, `wc`, `find`, `head -n <N>`, `tail -n <N>`, `php83 -l`, `php83 -v`,
`crontab -l`. Nic poza tą listą bez bramki. Monit uprawnień z `settings.json`
i tak wystąpi — to zamierzone.

`find` **wyłącznie** do wyszukiwania. Zakaz `-exec`, `-execdir`, `-ok`,
`-delete`, `-fprintf` — z nimi `find` jest dowolnym wykonawcą poleceń
i przestaje być read-only.

`head`/`tail` wyłącznie z jawnym `-n` i wyłącznie w katalogu logów aplikacji.

**Jedna komenda z listy na wywołanie.** Zakaz potoków, `$( )`, backticków,
przekierowań, `;`, `&&`, `||` oraz `xargs` — inaczej lista komend nie znaczy
nic, bo każdy zakaz da się obejść kompozycją.

Ograniczenia ścieżek: wyłącznie katalog wdrożeniowy aplikacji.
**Zakaz** dotykania `~/.ssh`, `~/.my.cnf`, `~/.mysql_history`, historii powłoki,
`config*`, `*.env*`, `*.pem`, `*.key` — także przez `grep -r` po katalogu.
Cokolwiek dotyczy `~/.ssh` i konfiguracji SSH to bramka 5, nie diagnostyka.

Output `crontab -l` oraz logów aplikacji **podlega redakcji z sekcji 12
przed pokazaniem** — linie crona rutynowo zawierają poświadczenia
w argumentach, a logi zawierają dane zamówień i odpowiedzi API.
Obowiązuje tu w całości reguła „Przypadkowe ujawnienie sekretu" z sekcji 1:
zredaguj, nie cytuj, nie użyj, odnotuj fakt.

**Deploy jest bramką 3.** Bramka musi jawnie zawierać: środowisko i host,
listę plików z hashami, ścieżkę backupu, komendę rollback.

Po zatwierdzeniu wykonaj cały ciąg bez dodatkowych pytań — z zastrzeżeniem,
że **FAIL dowolnego kroku przerywa ciąg** wg reguły przerwania sekwencji
zbiorczej z sekcji 2:

```
inspekcja pliku docelowego (rozmiar, hash, timestamp, zakończenia linii)
  + wykrycie istniejących *.bak / *.old / *.orig w katalogu docelowym
  -> backup poza katalogiem serwowanym po HTTP
  -> upload wyłącznie plików z zatwierdzonej listy
  -> php83 -l na hostingu
  -> porównanie hash lokalny vs serwerowy
  -> weryfikacja, że nic innego się nie zmieniło
  -> raport
```

**Rozbieżność hasha pliku docelowego wobec oczekiwanego stanu = FAIL i STOP** —
oznacza ręczną zmianę na serwerze, której nie wolno cicho nadpisać.

Backup **nigdy** w katalogu serwowanym po HTTP: plik `x.php.bak` nie jest
wykonywany przez PHP, tylko oddawany jako tekst — to ujawnienie źródła.
Nigdy nie twórz backupu pliku konfiguracyjnego.

Nie deployuj `.claude/**` ani `.claude/reports/**`.

Zakończenia linii: przy `core.autocrlf=true` kopia robocza ma CRLF, a serwer LF.
Wdrażaj zawartość z commita (`git show <ref>:<path>`), nie kopię roboczą,
i porównuj hash tej samej postaci.

---

## 12. DŁUGIE RAPORTY DO PLIKU

Zapisz pełną wersję do `.claude/reports/YYYYMMDD-HHMMSS-<slug>.md`
(katalog utwórz, jeśli nie istnieje) i pokaż w terminalu krótkie podsumowanie
plus ścieżkę, gdy wynik zawiera: SQL lub DDL, długi diff, review dłuższe
niż ~50 linii, dużą tabelę, pełny plan testów albo długi log.

Zasady treści — **obowiązują tak samo w pliku raportu, w terminalu
i w odpowiedzi końcowej**, nie tylko w raporcie:

- **nigdy** nie skracaj SQL ani kodu przez `...`,
- **redakcja nie jest skracaniem i jest obowiązkowa** — zastępuj wartość
  znacznikiem `[REDACTED:<pole>]`, zachowując strukturę,
- redaguj co najmniej: `access_token`, `refresh_token`, `client_secret`,
  `api_key`, `consumer_key`, `consumer_secret`, webhook secret, hasła i ich
  hashe, nagłówki `Authorization` i `Basic <base64>`, ciasteczka sesji
  i `Set-Cookie`, stringi połączeniowe, **cały wiersz `alg_accounts`**,
  szczegółowe granty, surowe wpisy `sys_logs`, surowy output `crontab -l`
  i logów serwera, absolutne ścieżki i nazwy użytkowników hostingu,
  adresy IP, oraz **dane osobowe** z `alg_orders`, tabel Woo i danych Shopera
  (imię, nazwisko, adres, telefon, e-mail, numer przesyłki),
- **wyjątek — dowody kontroli zostają jawne**: z `CURRENT_USER()` wyłącznie
  część **przed** `@` (część hosta podlega redakcji jak każdy adres), fakt
  zaliczenia kontroli grantów jako PASS/FAIL bez ich treści, oraz hashe
  **wyłącznie plików z zatwierdzonej listy deployu**. To nie są sekrety
  (user jest jawny w `CLAUDE.md`), a bez nich operator nie może zweryfikować,
  że HARD RULE i porównanie hashy przeszły,
- w terminalu prosty Markdown i zwykły tekst, bez ramek box-drawing.

`.claude/reports/` jest ignorowane przez Git, ale `.gitignore` chroni **tylko**
przed Gitem. Raportów **nigdy** nie wysyłaj na hosting ani poza maszynę.
Nie proponuj tego sam i nie traktuj jako operacji do zatwierdzenia.
Gdyby operator zażądał tego wprost, obowiązuje dodatkowo bramka 3
(hosting) albo bramka 11 (poza maszynę) — to druga warstwa, nie złagodzenie
powyższego zakazu.

**Raport nie jest źródłem prawdy w kolejnym tasku.** Jest zapisem tego,
co ustalono w danym momencie. Fakty weryfikuj ponownie na żywym stanie.

---

## 13. FORMAT RAPORTU KOŃCOWEGO ETAPU

```
PO LUDZKU
2-5 prostych zdań: co zrobiono, po co, czy działa,
czy jest problem, co dalej.

STAN
PASS / FAIL / BLOCKED / READY_FOR_HUMAN_GATE

TECHNICZNIE
Najważniejsze fakty, liczby i pliki.
Poziom dowodu przy każdym twierdzeniu.

RYZYKO
Tylko realne ryzyka. Jeżeli nie ma - napisz, że nie ma.

ZNALEZISKA REVIEWEROW
Co naprawiono, co zapisano do backlogu, co odrzucono i dlaczego,
co pozostaje NIEROZWIĄZANE po wyczerpaniu dwóch cykli z sekcji 8.
Wymień też reviewerów, których warunek wyzwalający nie zachodził.
Nic nie może zniknąć bez śladu.

DOCS
Docs objęte kontraktem: co zaktualizowano.
Docs poza kontraktem, które wymagają zmiany: propozycja dla operatora.
Jeżeli żadne - napisz "bez zmian".

NEXT
Co wykonasz autonomicznie, jaka dokładnie operacja wymaga HUMAN_GATE,
albo — przy stanie BLOCKED — rekomendacja: co proponujesz zrobić
i czego brakuje, żeby to odblokować.

REPORT
Ścieżka do pełnego raportu, jeśli istnieje.
```

---

## 14. CZEGO NIE ROBIMY

- jeden task = jeden cel, małe zmiany, brak scope creep,
- nie naprawiamy przy okazji problemów spoza kontraktu — znalezione opisujemy
  w raporcie, a w backlogu tylko wtedy, gdy `docs/06_BACKLOG_NOW.md` jest
  w kontrakcie (sekcja 0), bez zatrzymywania operatora,
- nie uruchamiamy Claude Council domyślnie,
- nie pomijamy reviewerów ani testów, żeby skończyć szybciej lub taniej;
  reviewer, którego warunek wyzwalający zachodzi, jest obowiązkowy,
- nie deklarujemy gotowości, której nie potwierdziliśmy,
- nie przekazujemy dalej cudzych ustaleń jako faktów — ani od implementera,
  ani od reviewera — bez własnej weryfikacji, jeżeli da się je sprawdzić,
- nie mnożymy bramek tam, gdzie koperta z sekcji 0 już objęła decyzję;
  procedura bramki wg sekcji 2, bramka kontraktu z sekcji 5, STOP-y
  z sekcji 1, 3, 8 i 11 oraz STOP przy rozjeździe docs z kodem lub bazą
  obowiązują dodatkowo.
