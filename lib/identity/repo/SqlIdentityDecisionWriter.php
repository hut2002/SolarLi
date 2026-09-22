<?php
declare(strict_types=1);

require_once __DIR__ . '/SqlIdentityState.php';
require_once __DIR__ . '/../IdentityDecisionPlan.php';
require_once __DIR__ . '/../IdentityDecisionRules.php';
require_once __DIR__ . '/../IdentityRecomputeHead.php';
require_once __DIR__ . '/../IdentityAdapterException.php';
require_once __DIR__ . '/../IdentityInvariantException.php';

/**
 * Pisarz transakcji decyzji operatora (S6) na PDO — warstwa PERSISTENCE (lib/identity/repo/).
 *
 * Jedna atomiczna transakcja per decyzja (v3 §5.2, v4.2 §3.5):
 *   BEGIN -> SELECT głowa FOR UPDATE -> odczyt E/kandydaci/decyzje (SqlIdentityState)
 *   -> IdentityDecisionPlan::plan (CZYSTA logika: odmowa albo sekwencja)
 *   -> [odmowa] ROLLBACK, zero zapisów, DECISION_REFUSED:<code>
 *   -> [zapis]  pre_insert -> INSERT decyzji -> post_insert (wskaźniki -> nowa decyzja)
 *               -> candidate_updates -> recompute_head -> UPDATE głowy (revision+1, projection_status='PENDING')
 *               -> COMMIT.
 *
 * WSPÓŁBIEŻNOŚĆ: blokada wiersza głowy (FOR UPDATE) + bramka STALE_DECISION (revision/fingerprint/rules
 * z żądania == głowa) => "last-write-wins" niemożliwe; przegrywający dostaje DECISION_REFUSED:STALE_DECISION
 * bez zapisu (v3 §5.2). revision rośnie o 1 w KAŻDEJ transakcji zakończonej wierszem, także REJECT/REOPEN
 * (v4.2 §3.5, I23: decided_on_revision < head.revision po COMMIT). Odmowy nie bumpują.
 *
 * FAIL-CLOSED: dowolny błąd (PDO, więz, niespójność) -> ROLLBACK -> wyjątek; NIGDY częściowy zapis.
 *
 * PRZENOŚNOŚĆ: klauzula blokady 'FOR UPDATE' tylko dla MySQL/MariaDB; SQLite (test kontraktu)
 * serializuje zapisy transakcją i pomija klauzulę — to samo zachowanie sekwencji/odmów/recompute.
 * Produkcyjna blokada wiersza = MariaDB (statically reviewed); dialekt DDL/generated columns = S10.
 *
 * ZAKRES (S6 = decyzje operatora): odczyt+lock głowy, 6 akcji operatora, mutacje candidates.status,
 * recompute+revision. POZA ZAKRESEM: publikacja DONE/FAILED/WITHDRAWN, bootstrap/H0, projekcja do
 * product_attributes, RunLock/RegistryHash — osobne, późniejsze etapy.
 */
final class SqlIdentityDecisionWriter
{
    public const T_IDENTITY = 'product_identity';

    /** Fragment komunikatu walidacji wejścia (spójny tekst dla brakujących pól wymaganych). */
    private const AUDIT_MISSING = 'wymaga niepustego pola';

    private \PDO $pdo;
    private SqlIdentityState $reader;

    public function __construct(\PDO $pdo, SqlIdentityState $reader)
    {
        $this->pdo = $pdo;
        $this->reader = $reader;
    }

    /**
     * Zastosuj decyzję operatora atomowo.
     *
     * @param array<string, mixed> $input {identity_id, action, value?, candidate_id?, evidence_id?,
     *                                      manufacturer_id?, is_own_code?, decided_by, seen_fingerprint,
     *                                      seen_rules, seen_revision, note?}
     * @return array<string, mixed> ['status'=>'DECISION_REFUSED','code'=>…] albo
     *                              ['status'=>'APPLIED','decision_id'=>int,'revision'=>int,'verification_status'=>string]
     */
    public function apply(array $input): array
    {
        $action = (string) ($input['action'] ?? '');
        if (!in_array($action, IdentityDecisionPlan::ACTIONS, true)) {
            throw new IdentityInvariantException("SqlIdentityDecisionWriter: nieznana akcja '{$action}'");
        }
        $identityId = self::requireInt($input, 'identity_id');
        $decidedBy = self::requireString($input, 'decided_by');
        if ($action === 'CONFIRM_OWN_ROLE' && ($input['manufacturer_id'] ?? null) === null) {
            throw new IdentityInvariantException('SqlIdentityDecisionWriter: CONFIRM_OWN_ROLE ' . self::AUDIT_MISSING . ' manufacturer_id');
        }
        // R-5: seen_revision z CLI/panelu bywa stringiem; znormalizuj do int PRZED transakcją (fail-closed na malformed),
        // inaczej "5" !== 5 (revision int ze sterownika php83/EMULATE_PREPARES=false) dałoby fałszywy STALE_DECISION.
        $seenRevision = self::parseRevision($input['seen_revision'] ?? null);
        if ($this->pdo->inTransaction()) {
            throw new IdentityInvariantException('SqlIdentityDecisionWriter: PDO już w transakcji — pisarz decyzji prowadzi własną');
        }

        $this->pdo->beginTransaction();
        try {
            $head = $this->lockHead($identityId);
            if ($head === null) {
                throw new IdentityInvariantException("SqlIdentityDecisionWriter: brak głowy product_identity id={$identityId}");
            }
            $head['revision'] = (int) $head['revision']; // R-5: STALE i revision+1 na int, nie na stringu ze sterownika
            $lastEvaluationId = self::intOrNull($head['last_evaluation_id'] ?? null);
            $E = $this->reader->lastDoneEvaluation($identityId);
            // R-1: głowa z oceną (nie PENDING) MUSI mieć E = head.last_evaluation_id (I19; plan v1 §5 "E = head.last_evaluation_id").
            // Rozjazd (np. nowsza ocena DONE niż wskazuje głowa) = niespójność -> fail-closed PRZED jakimkolwiek zapisem
            // (inaczej recompute przepisałby head.last_evaluation_id na E.id). PENDING (last_evaluation_id NULL) -> NO_EVALUATION w planerze.
            if ($lastEvaluationId !== null && ($E === null || (int) $E['id'] !== $lastEvaluationId)) {
                throw new IdentityInvariantException(
                    'SqlIdentityDecisionWriter: E niespójne z head.last_evaluation_id=' . $lastEvaluationId
                    . ($E === null ? ' (brak oceny DONE)' : ' (lastDoneEvaluation.id=' . (int) $E['id'] . ')')
                );
            }
            $candidatesOfE = $E !== null ? $this->reader->candidatesOf((int) $E['id']) : [];
            $decisions = $this->reader->decisionsFor($identityId);

            $req = [
                'candidate_id' => $input['candidate_id'] ?? null,
                'value' => $input['value'] ?? null,
                'evidence_id' => $input['evidence_id'] ?? null,
                'manufacturer_id' => $input['manufacturer_id'] ?? null,
                'is_own_code' => $input['is_own_code'] ?? 0,
                'decided_on_revision' => $seenRevision, // R-5: znormalizowany int
                'decided_on_fingerprint' => self::strOrNull($input['seen_fingerprint'] ?? null),
                'decided_on_rules' => self::strOrNull($input['seen_rules'] ?? null),
            ];

            $plan = IdentityDecisionPlan::plan($action, $req, $head, $E, $candidatesOfE, $decisions);
            if (isset($plan['refused'])) {
                $this->pdo->rollBack(); // zero zapisów
                return ['status' => 'DECISION_REFUSED', 'code' => (string) $plan['refused']];
            }

            $now = date('Y-m-d H:i:s');
            if ($lastEvaluationId === null) {
                // NO_EVALUATION powinno było odmówić wcześniej (bramka DecisionRules) — fail-closed, gdyby nie.
                throw new IdentityInvariantException('SqlIdentityDecisionWriter: last_evaluation_id NULL przy decyzji zapisanej');
            }

            // C1: wiązanie evidence↔kandydat egzekwowane w PHP PRZED jakimkolwiek zapisem (fail-closed,
            // niezależnie od fk_dec_evidence_candidate MariaDB). evidence oceny E czytane raz i reużyte w recompute
            // (evidence NIE jest mutowane w tej transakcji, więc odczyt sprzed zapisów pozostaje aktualny).
            $evidenceOfE = $this->reader->evidenceOf($lastEvaluationId);
            if ($action === 'ACCEPT_CANDIDATE' || $action === 'REJECT_CANDIDATE') {
                $nd = $plan['new_decision'];
                $violation = IdentityDecisionRules::evidenceBindingViolation(
                    $action,
                    (int) $nd['candidate_id'],
                    self::intOrNull($nd['evidence_id'] ?? null),
                    $evidenceOfE
                );
                if ($violation !== null) {
                    throw new IdentityInvariantException('SqlIdentityDecisionWriter: ' . $violation);
                }
            }

            foreach ($plan['pre_insert'] as $u) {
                $this->applyDecisionStatus($u, $now, null);
            }

            $decisionId = $this->insertDecision(
                $identityId,
                $plan['new_decision'],
                $decidedBy,
                $now,
                $req,
                $lastEvaluationId,
                $this->evidenceSnapshot($lastEvaluationId),
                self::strOrNull($input['note'] ?? null)
            );

            foreach ($plan['post_insert'] as $u) {
                $this->applyDecisionStatus($u, $now, $decisionId);
            }
            foreach ($plan['candidate_updates'] as $u) {
                $this->applyCandidateStatus($u, $now);
            }

            $decisionsAfter = $this->reader->decisionsFor($identityId);
            $candidatesAfter = $this->reader->candidatesOf($lastEvaluationId);
            // $evidenceOfE odczytane wyżej (przed zapisami) — evidence nie jest mutowane w tej transakcji.
            // E niepuste i spójne z lastEvaluationId zapewnia R-1 (asercja przed zapisem); NO_EVALUATION odmówiłoby wcześniej.
            $recomputed = IdentityRecomputeHead::compute($E, $candidatesAfter, $decisionsAfter, $evidenceOfE);

            if ($action === 'REJECT_CANDIDATE') {
                // G1-3: REJECT + 0 PROPOSED bez Dc/R -> suggested_action = REQUEST_SUPPLIER_DATA (reguła transakcji, nie recompute).
                $sug = IdentityDecisionRules::rejectSuggestedAction($candidatesAfter, $decisionsAfter, $lastEvaluationId);
                if ($sug !== null) {
                    $recomputed['suggested_action'] = $sug;
                }
            }

            $newRevision = (int) $head['revision'] + 1;
            $this->updateHead($identityId, $recomputed, $newRevision, $now);

            $this->pdo->commit();

            return [
                'status' => 'APPLIED',
                'decision_id' => $decisionId,
                'revision' => $newRevision,
                'verification_status' => (string) $recomputed['verification_status'],
            ];
        } catch (\PDOException $e) {
            $this->rollBackQuietly();
            throw new IdentityAdapterException('SqlIdentityDecisionWriter: błąd PDO — ' . $e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            $this->rollBackQuietly();
            throw $e;
        }
    }

    /** @return array<string, mixed>|null głowa z blokadą wiersza (MySQL: FOR UPDATE). */
    private function lockHead(int $identityId): ?array
    {
        $sql = 'SELECT * FROM ' . self::T_IDENTITY . ' WHERE id = ?' . $this->lockClause();
        $stmt = $this->run($sql, [$identityId]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === [] || $rows === false) {
            return null;
        }
        if (count($rows) > 1) {
            throw new IdentityInvariantException('SqlIdentityDecisionWriter: > 1 głowa o tym samym id (UNIQUE naruszony)');
        }

        /** @var array<string, mixed> $head */
        $head = $rows[0];

        return $head;
    }

    private function lockClause(): string
    {
        $driver = (string) $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

        return $driver === 'mysql' ? ' FOR UPDATE' : '';
    }

    /**
     * @param array<string, mixed> $newDecision
     * @param array<string, mixed> $req
     */
    private function insertDecision(
        int $identityId,
        array $newDecision,
        string $decidedBy,
        string $now,
        array $req,
        int $lastEvaluationId,
        string $evidenceSnapshotJson,
        ?string $note
    ): int {
        $cols = [
            'identity_id' => $identityId,
            'action' => (string) $newDecision['action'],
            'value' => $newDecision['value'],
            'candidate_id' => $newDecision['candidate_id'],
            'evidence_id' => $newDecision['evidence_id'],
            'manufacturer_id' => $newDecision['manufacturer_id'],
            'is_own_code' => (int) $newDecision['is_own_code'],
            'decided_by' => $decidedBy,
            'decided_at' => $now,
            'decided_on_fingerprint' => (string) $req['decided_on_fingerprint'],
            'decided_on_rules' => (string) $req['decided_on_rules'],
            'decided_on_revision' => (int) $req['decided_on_revision'],
            'decided_on_evaluation_id' => $lastEvaluationId,
            'evidence_snapshot_json' => $evidenceSnapshotJson,
            'status' => (string) $newDecision['status'],
            'status_at' => $now,
            'status_reason' => null, // nowy wiersz ACTIVE/RECORDED nie ma powodu
            'note' => $note,
        ];
        $names = array_keys($cols);
        $placeholders = array_fill(0, count($names), '?');
        $sql = 'INSERT INTO ' . SqlIdentityState::T_DECISIONS
            . ' (' . implode(', ', $names) . ') VALUES (' . implode(', ', $placeholders) . ')';
        $this->run($sql, array_values($cols));

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Mutacja WYŁĄCZNIE kolumn status* i wskaźnika (replaced_by/revoked_by) — jedyna dozwolona
     * mutacja decisions (I4, append-only). $newDecisionId ustawia wskaźnik na świeżo wstawiony wiersz.
     *
     * @param array<string, mixed> $u {id, status?, status_reason?, pointer?}
     */
    private function applyDecisionStatus(array $u, string $now, ?int $newDecisionId): void
    {
        $setParts = [];
        $params = [];
        if (array_key_exists('status', $u)) {
            $setParts[] = 'status = ?';
            $params[] = (string) $u['status'];
            $setParts[] = 'status_at = ?';
            $params[] = $now;
            $setParts[] = 'status_reason = ?';
            $params[] = self::strOrNull($u['status_reason'] ?? null);
        }
        if (array_key_exists('pointer', $u)) {
            if ($newDecisionId === null) {
                throw new IdentityInvariantException('SqlIdentityDecisionWriter: wskaźnik decyzji bez id nowej decyzji (błąd sekwencji)');
            }
            $pointer = (string) $u['pointer'];
            if ($pointer !== 'replaced_by_decision_id' && $pointer !== 'revoked_by_decision_id') {
                throw new IdentityInvariantException("SqlIdentityDecisionWriter: niedozwolony wskaźnik '{$pointer}'");
            }
            $setParts[] = $pointer . ' = ?';
            $params[] = $newDecisionId;
        }
        if ($setParts === []) {
            throw new IdentityInvariantException('SqlIdentityDecisionWriter: pusta aktualizacja decyzji');
        }
        $params[] = (int) $u['id'];
        $sql = 'UPDATE ' . SqlIdentityState::T_DECISIONS . ' SET ' . implode(', ', $setParts) . ' WHERE id = ?';
        $this->run($sql, $params);
    }

    /**
     * @param array<string, mixed> $u {id, status, status_by[, rejection_reason]}
     * rejection_reason (R-2) dokładany TYLKO gdy planer go poda (REJECT_CANDIDATE -> 'OPERATOR_REJECTED').
     */
    private function applyCandidateStatus(array $u, string $now): void
    {
        $setParts = ['status = ?', 'status_by = ?', 'status_at = ?'];
        $params = [(string) $u['status'], (string) $u['status_by'], $now];
        if (array_key_exists('rejection_reason', $u)) {
            $setParts[] = 'rejection_reason = ?';
            $params[] = (string) $u['rejection_reason'];
        }
        $params[] = (int) $u['id'];
        $sql = 'UPDATE ' . SqlIdentityState::T_CANDIDATES . ' SET ' . implode(', ', $setParts) . ' WHERE id = ?';
        $this->run($sql, $params);
    }

    /**
     * @param array<string, mixed> $recomputed kolumny I7 (IdentityRecomputeHead::compute)
     */
    private function updateHead(int $identityId, array $recomputed, int $newRevision, string $now): void
    {
        $setParts = [];
        $params = [];
        foreach (IdentityRecomputeHead::I7_COLUMNS as $col) {
            $setParts[] = $col . ' = ?';
            $params[] = self::scalarForBind($recomputed[$col] ?? null);
        }
        $setParts[] = 'revision = ?';
        $params[] = $newRevision;
        $setParts[] = "projection_status = 'PENDING'"; // decyzja unieważnia projekcję (v3 §8); projekcja nie bumpuje revision
        $setParts[] = 'updated_at = ?';
        $params[] = $now;
        $params[] = $identityId;
        $sql = 'UPDATE ' . self::T_IDENTITY . ' SET ' . implode(', ', $setParts) . ' WHERE id = ?';
        $this->run($sql, $params);
    }

    /** evidence_snapshot_json (audyt, v1 §6.3 „evidence widziane przy decyzji") = evidence ostatniej oceny E. */
    private function evidenceSnapshot(int $evaluationId): string
    {
        $rows = $this->reader->evidenceOf($evaluationId);
        $json = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? '[]' : $json;
    }

    private function rollBackQuietly(): void
    {
        if ($this->pdo->inTransaction()) {
            try {
                $this->pdo->rollBack();
            } catch (\Throwable) {
                // rollback na już zamkniętej/zerwanej transakcji — nie maskuj pierwotnego błędu
            }
        }
    }

    /**
     * Przygotuj + wykonaj; fail-closed niezależnie od trybu błędów PDO.
     * @param array<int, mixed> $params
     */
    private function run(string $sql, array $params): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        if ($stmt === false) {
            throw new IdentityAdapterException('SqlIdentityDecisionWriter: prepare() nieudany — ' . $sql);
        }
        if ($stmt->execute($params) === false) {
            throw new IdentityAdapterException('SqlIdentityDecisionWriter: execute() nieudany — ' . $sql);
        }

        return $stmt;
    }

    /** @param array<string, mixed> $input */
    private static function requireInt(array $input, string $key): int
    {
        if (($input[$key] ?? null) === null) {
            throw new IdentityInvariantException("SqlIdentityDecisionWriter: brak wymaganego pola {$key}");
        }

        return (int) $input[$key];
    }

    /** @param array<string, mixed> $input */
    private static function requireString(array $input, string $key): string
    {
        $v = $input[$key] ?? null;
        if ($v === null || $v === '') {
            throw new IdentityInvariantException("SqlIdentityDecisionWriter: brak wymaganego pola {$key}");
        }

        return (string) $v;
    }

    private static function scalarForBind(mixed $v): mixed
    {
        if (is_bool($v)) {
            return $v ? 1 : 0;
        }

        return $v; // string/int/float/null wiązane bez konwersji (JSON już string z E)
    }

    private static function intOrNull(mixed $v): ?int
    {
        return $v === null ? null : (int) $v;
    }

    /**
     * R-5: znormalizuj seen_revision do kontraktu INT UNSIGNED (revision >= 0). Akceptuje int oraz
     * string złożony wyłącznie z cyfr ("5" -> 5). Odrzuca (fail-closed) null, "", "5x", float, ujemne,
     * hex, spacje — inaczej wejście string kontra revision int dawałoby fałszywy STALE_DECISION.
     */
    private static function parseRevision(mixed $v): int
    {
        if (is_int($v)) {
            if ($v < 0) {
                throw new IdentityInvariantException('SqlIdentityDecisionWriter: seen_revision ujemny (INT UNSIGNED)');
            }

            return $v;
        }
        if (is_string($v) && preg_match('/^\d+$/', $v) === 1) {
            return (int) $v;
        }
        $shown = is_scalar($v) ? (string) $v : gettype($v);
        throw new IdentityInvariantException("SqlIdentityDecisionWriter: seen_revision niepoprawny ('{$shown}') — wymagany nieujemny integer");
    }

    private static function strOrNull(mixed $v): ?string
    {
        return $v === null ? null : (string) $v;
    }
}
