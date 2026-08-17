---
name: solarli-task
description: Orchestrate a complete Solarli development task through diagnosis, an approved contract, implementation, parallel independent review, testing, and human gates only where they are genuinely required. Use only when explicitly invoked by the operator for one concrete Solarli task.
disable-model-invocation: true
---

# Solarli Task Pipeline v3

Wykonaj zadanie:

$ARGUMENTS

## Zasada nadrzędna

Optymalizujemy **narzut wykonania**, nie **rygor inżynierski**.

Przyspieszenie nie może zmniejszyć głębokości diagnozy, pokrycia walidacją,
pokrycia testami, niezależności reviewerów ani liczby bramek.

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

## 1. AUTONOMIA

Po zatwierdzeniu kontraktu (sekcja 5) wykonuj **cały ciąg bezpiecznych kroków**
bez pytania. Jeden bezpieczny krok prowadzący do następnego wykonuj do końca,
a wynik przedstaw raz.

Bez pytania wykonuj:
- Read / Glob / Grep (z zachowaniem blokad sekretów),
- read-only Git: `status`, `diff`, `log`, `show`, `fetch`, `check-ignore`, `rev-parse`,
- read-only DB: `SELECT`, `SHOW`, `DESCRIBE`, `EXPLAIN` — dowolną liczbę zapytań,
  **z wyjątkiem kolumn z poświadczeniami** (patrz HARD RULE poniżej),
- read-only diagnostykę SSH na TEST hostingu — dozwoloną merytorycznie,
  monit uprawnień z `settings.json` i tak wystąpi (sekcja 11),
- lokalną implementację **w zatwierdzonym kontrakcie**,
- lint (`php -l`, `php83 -l`) i inne lokalne check,
- lokalne testy spełniające warunek z „Uruchamianie skryptów" poniżej,
- uruchamianie reviewerów,
- poprawki blockerów **mieszczących się w zatwierdzonym kontrakcie** (sekcja 8),
- ponowne review po poprawkach (sekcja 9),
- przygotowanie raportów,
- przygotowanie treści commita, listy plików i komend deployu **bez wykonania**,
- przechodzenie między krokami zatwierdzonego planu.

Nie pytaj o zgodę na krok z tej listy. Nie pytaj ponownie o decyzję już podjętą
w tym tasku — z zastrzeżeniem jednorazowości zatwierdzeń z sekcji 2.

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
`xeto7t_cloude`. Nielimitowany `SELECT` **nie obejmuje** kolumn
z poświadczeniami — patrz bramka 16.

### Uruchamianie skryptów z repo

Przed uruchomieniem **jakiegokolwiek** skryptu z repo przeczytaj go i potwierdź,
że nie zapisuje do bazy, nie woła API zmieniającego stan i nie zapisuje plików
poza `logs/`. Jeżeli nie potwierdzisz tego czytaniem — **HUMAN_GATE**.

Domyślnie zakładaj, że każdy skrypt z `cron/`, `scripts/` **oraz `tests/`**
zapisuje do bazy poświadczeniami aplikacyjnymi albo woła API zmieniające stan.
Katalog `tests/` nie jest bezpieczny z nazwy: `tests/manual/allegro_create_draft_offer*.php`
czyta `refresh_token` z `alg_accounts` i **tworzy realny draft w Allegro**.
Uruchomienie takiego skryptu wymaga bramki (sekcja 2 pkt 1 lub 2).

### Wywołania API

Autonomicznie wolno wyłącznie wywołania **niewymagające żadnego sekretu**.
Każde wywołanie wymagające tokenu, klucza lub client secret — **HUMAN_GATE**,
bo wymagałoby odczytu pliku objętego zakazem.

### Warstwa uprawnień

`settings.json` jest nadrzędny wobec tego pliku. Część operacji dozwolonych
merytorycznie (SSH, `curl`, `WebFetch`) i tak wywoła monit uprawnień — **to jest
zamierzone**. Monit jest wiążący. Nie obchodź go inną formą komendy, innym
shellem, inną ścieżką ani zmianą `settings.json`.

---

## 2. HUMAN_GATE — lista bramek numerowanych

To kanoniczna lista bramek numerowanych. Dodatkowo obowiązują STOP-y opisane
w sekcjach 1 (skrypt niepotwierdzony czytaniem), 3 (branch `main`, niezwiązane
zmiany), 8 (sprzeczność architektoniczna między reviewerami), 11 (rozbieżność
hasha przy deployu) i 13 (edycja docs). One zatrzymują **dodatkowo**, nigdy nie
zwalniają z poniższych.

Zatrzymaj się przed:

1. `INSERT` / `UPDATE` / `DELETE` / `REPLACE` / DDL / migracją — dowolna baza,
   **oraz** przed uruchomieniem skryptu, który to robi,
2. wywołaniem zewnętrznego API lub systemu, które **zmienia** dane,
   oraz każdym wywołaniem wymagającym sekretu,
3. `git commit`,
4. `git push`,
5. merge,
6. rebase lub inną zmianą historii Git,
7. force push,
8. deployem lub zmianą plików na hostingu,
9. operacją destrukcyjną: `reset --hard`, `clean`, `checkout`, `switch`,
   `restore`, `stash`, kasowanie plików, katalogów lub branchy,
10. zmianą zatwierdzonej architektury lub **kontraktu** (sekcja 5),
11. rozszerzeniem zakresu taska,
12. **zmianą plików sterujących pracą AI**: `.claude/**` (settings, agenci,
    skille), `CLAUDE.md`, `docs/02_PROJECT_RULES.md`,
    `docs/05_AI_EXECUTION_RULES.md`, `docs/07_OPERATOR_MANUAL.md`, `.gitignore`.
    **Wyłączone z tej bramki: `.claude/reports/**`** — raporty są wynikiem
    pracy, nie warstwą sterującą,
13. użyciem jakichkolwiek poświadczeń innych niż `xeto7t_cloude`,
14. operacjami na kluczach i konfiguracji SSH,
15. zatwierdzeniem kontraktu przed implementacją (sekcja 5),
16. **odczytem lub wyświetleniem kolumn z poświadczeniami** — w szczególności
    `alg_accounts.refresh_token` i `alg_accounts.client_id`. Bez bramki wolno
    wyłącznie `COUNT(*)`, listę kolumn i `CHAR_LENGTH()`; nigdy wartości,
    nigdy `SELECT *` na takiej tabeli,
17. instalacją lub zmianą zależności (`composer`, `npm`),
18. zapisem plików poza katalogiem repo i scratchpada,
19. zmianą crona na hostingu (`crontab -e`, `crontab <plik>`),
20. żądaniem wychodzącym, które wynosi treść repo lub bazy — niezależnie
    od tego, czy zmienia stan i czy wymaga sekretu.

Przy bramce podaj: dokładnie jedną minimalną operację, co zmieni,
oczekiwany wynik, warunek PASS, warunek STOP.

**Zatwierdzenie jest jednorazowe.** Dotyczy dokładnie jednej opisanej operacji
i jednego jej wykonania. Nigdy nie obejmuje klasy operacji, powtórzenia ani
operacji „analogicznej". Jedyny wyjątek: zatwierdzony z góry ciąg deployu
z sekcji 11, w brzmieniu, w jakim został przedstawiony.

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
albo greppem — sprawdź, zamiast przyjmować na wiarę.

---

## 5. KONTRAKT

Przed implementacją przedstaw operatorowi kontrakt
i **poczekaj na akceptację** (bramka 15). To jest wymóg `CLAUDE.md`,
`docs/05` i `docs/07`, nie formalność — cztery reviewy po fakcie nie zastąpią
jednej decyzji przed faktem, bo reviewer ocenia diff wobec planu,
a nie plan wobec celu.

Kontrakt to zapisana, jawna lista:

1. **pliki, które wolno zmienić** — pełna lista, nic poza nią,
2. **elementy zamrożone** — sygnatury, interfejsy, kolumny, kontrakty danych,
   które nie mogą się zmienić,
3. **niezmienniki**, które muszą przetrwać,
4. **problem, zmiana, ryzyko**,
5. **test z kryteriami PASS i STOP**.

Poprawka mieści się w kontrakcie **tylko wtedy**, gdy spełnia **wszystkie**
warunki:

- nie dotyka pliku spoza listy z punktu 1,
- nie **dodaje** pliku, tabeli, kolumny, zależności ani parametru konfiguracyjnego,
- nie **usuwa** pliku, kolumny, zależności, walidacji ani guardu,
- nie zmienia żadnego elementu zamrożonego z punktu 2,
- nie narusza żadnego niezmiennika z punktu 3.

Każdy inny przypadek — **HUMAN_GATE**.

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
z kontraktem, niezmienniki. Nie polegaj na deklaracji implementera.

---

## 7. REVIEW RÓWNOLEGŁE

Uruchamiaj niezależnych reviewerów jednocześnie, w jednej wiadomości:

- `code-reviewer` — zawsze przy zmianie kodu,
- `test-reviewer` — zawsze przy zmianie kodu,
- `db-data-reviewer` — gdy zmiana dotyka DB, danych, pricingu, stocku,
- `architecture-reviewer` — gdy dotyka architektury, warstw lub kontraktu,
- `security-reviewer` — gdy dotyka sekretów, uprawnień, deployu, SSH.

Nie zmniejszaj liczby wymaganych review ani żeby oszczędzić czas,
ani żeby oszczędzić koszt. Równoległość jest jedyną dozwoloną optymalizacją
na tym etapie.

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
   odrzucasz drugą; jeżeli sprzeczność dotyczy architektury lub kontraktu —
   **HUMAN_GATE**, nie rozstrzygaj sam,
4. popraw **wszystkie** blockery mieszczące się w kontrakcie w jednej turze,
5. lint i testy,
6. ponów review wg sekcji 9.

Antywzorzec zakazany: `blocker 1 → poprawka → review → blocker 2 → poprawka`,
gdy oba były znane od początku.

**Naprawa blockera nie może polegać na osłabieniu** walidacji, eskapowania,
prepared statements, kontroli uprawnień ani limitów, ani na dodaniu danych
wrażliwych do logu. Taka poprawka to zmiana kontraktu → HUMAN_GATE
plus obowiązkowy `security-reviewer`.

**Każda zmiana kodu unieważnia wcześniejsze dowody runtime.** Test wykonaj
ponownie albo obniż jego status do „statically reviewed". Nie przenoś wyniku
PASS sprzed poprawki.

Jedna tura poprawek na cykl review, maksymalnie dwa cykle. Potem **BLOCKED**
z dokładnym opisem problemu.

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

Nigdy nie przedstawiaj testu statycznego jako runtime.

Nie deklaruj PASS, jeżeli: reviewer ma nierozwiązany blocker, wymagany test
nie został wykonany, albo brakuje danych do oceny.

Przed testem zapisującym (bramka 1) przygotuj: baseline read-only, dokładną
komendę, zapytania weryfikujące po, kryteria PASS i STOP wyrażone liczbami.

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

Output `crontab -l` oraz logów aplikacji **podlega redakcji z sekcji 12
przed pokazaniem** — linie crona rutynowo zawierają poświadczenia
w argumentach, a logi zawierają dane zamówień i odpowiedzi API.

**Deploy jest bramką 8.** Bramka musi jawnie zawierać: środowisko i host,
listę plików z hashami, ścieżkę backupu, komendę rollback.

Po zatwierdzeniu wykonaj cały ciąg bez dodatkowych pytań:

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
przed Gitem. Raportów nigdy nie wysyłaj na hosting ani poza maszynę.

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

RYZYKO
Tylko realne ryzyka. Jeżeli nie ma - napisz, że nie ma.

DOCS
Które dokumenty wymagają aktualizacji i jaki fragment.
Propozycja do decyzji operatora, nigdy cicha edycja.
Jeżeli żadne - napisz "bez zmian".

NEXT
Co wykonasz autonomicznie albo jaka dokładnie operacja
wymaga HUMAN_GATE.

REPORT
Ścieżka do pełnego raportu, jeśli istnieje.
```

---

## 14. CZEGO NIE ROBIMY

- jeden task = jeden cel, małe zmiany, brak scope creep,
- nie naprawiamy przy okazji innych problemów — znalezione opisujemy,
- nie uruchamiamy Claude Council domyślnie,
- nie pomijamy reviewerów ani testów, żeby skończyć szybciej lub taniej,
- nie deklarujemy gotowości, której nie potwierdziliśmy,
- procedura bramki wg sekcji 2; STOP-y z sekcji 1, 3, 8, 11 i 13
  obowiązują dodatkowo i nigdy z niej nie zwalniają.
