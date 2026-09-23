<?php
declare(strict_types=1);

require_once __DIR__ . '/SqlIdentityState.php';
require_once __DIR__ . '/SqlIdentityDecisionWriter.php';
require_once __DIR__ . '/../IdentityDecisionPlan.php';
require_once __DIR__ . '/../IdentityDecisionRules.php';
require_once __DIR__ . '/../IdentityQueueClass.php';
require_once __DIR__ . '/../IdentityInvariantException.php';

/**
 * Kolejka operatora bez panelu webowego: EKSPORT pozycji do decyzji + ZASTOSOWANIE decyzji z pliku.
 *
 * EKSPORT (SELECT): ten sam predykat co widok v_identity_review_queue (verification_status IN AUTO_CANDIDATE,
 *   REVIEW, UNKNOWN), ale z identyfikatorami potrzebnymi do bezpiecznej decyzji (candidate_id, evidence_id, revision,
 *   fingerprint, rules_version) — widok ich nie wystawia. Portowalny SQL po tabelach bazowych.
 *
 * ZASTOSOWANIE: każda decyzja przechodzi WYŁĄCZNIE przez SqlIdentityDecisionWriter (append-only decisions, STALE,
 *   C1 wiązanie evidence, flaga own, semantyka NO_MPN). Zero bezpośrednich UPDATE. Dry-run (domyślny) liczy wynik
 *   CZYSTYM IdentityDecisionPlan::plan + IdentityDecisionRules::evidenceBindingViolation na odczycie stanu — te same
 *   reguły co writer, zero zapisu.
 *   Akcje operatora (kontrakt writera): ACCEPT_CANDIDATE (candidate_id + evidence_id WYMAGANE: MPN tylko z evidence),
 *   SET_CODE (value; own=1 -> is_own_code=1), MARK_NO_MPN, REJECT_CANDIDATE (candidate_id), REOPEN. Bundle nie ma
 *   osobnej akcji: SET_CODE albo MARK_NO_MPN. CONFIRM_OWN_ROLE poza tym narzędziem (wymaga manufacturer_id).
 *   Wymagane z eksportu: identity_id, revision, fingerprint, rules_version (bramka STALE_DECISION zawsze kompletna).
 */
final class SqlIdentityQueue
{
    public const OPERATOR_ACTIONS = ['ACCEPT_CANDIDATE', 'SET_CODE', 'MARK_NO_MPN', 'REJECT_CANDIDATE', 'REOPEN'];

    /** Kolumny pliku kolejki (eksport = wejście apply). Kolumny decision_* wypełnia operator. */
    public const COLUMNS = ['identity_id', 'product_id', 'supplier_id', 'source_product_ref', 'product_name', 'reason_code', 'suggested_action',
        'verification_status', 'revision', 'fingerprint', 'rules_version', 'last_evaluation_id', 'suggested_candidate_id',
        'suggested_code', 'suggested_evidence_id', 'suggested_evidence', 'candidates', 'search_attempts',
        'decision_action', 'decision_value', 'decision_candidate_id', 'decision_evidence_id', 'decision_own', 'decision_note'];

    private SqlIdentityState $state;

    public function __construct(private readonly \PDO $pdo)
    {
        $this->state = new SqlIdentityState($pdo);
    }

    /**
     * @param string|null $reasonCode filtr po reason_code (np. VERIFIED_MANUFACTURER_MPN) albo null = wszystko
     * @return array<int, array<string, mixed>> wiersze w kolejności COLUMNS
     */
    public function exportRows(?string $reasonCode = null): array
    {
        $sql = 'SELECT h.id AS identity_id, h.product_id, h.supplier_id, h.source_product_ref, p.name AS product_name, h.reason_code, h.suggested_action,'
            . ' h.verification_status, h.revision, h.identity_fingerprint, h.rules_version, h.last_evaluation_id'
            . ' FROM product_identity h LEFT JOIN products p ON p.id = h.product_id'
            . " WHERE h.verification_status IN ('AUTO_CANDIDATE', 'REVIEW', 'UNKNOWN')";
        $params = [];
        if ($reasonCode !== null) {
            $sql .= ' AND h.reason_code = ?';
            $params[] = $reasonCode;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY h.reason_code, h.id');
        $stmt->execute($params);
        $out = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $h) {
            $evalId = $h['last_evaluation_id'] === null ? null : (int) $h['last_evaluation_id'];
            $cands = $evalId === null ? [] : $this->state->candidatesOf($evalId);
            $evidence = $evalId === null ? [] : $this->state->evidenceOf($evalId);
            $best = self::bestEvidence($cands, $evidence);
            $candList = [];
            foreach ($cands as $c) {
                $candList[] = (int) $c['id'] . ':' . $c['candidate_code'] . ':' . $c['candidate_source'] . ':' . $c['status']
                    . ($c['rejection_reason'] !== null ? ':' . $c['rejection_reason'] : '');
            }
            $attempts = [];
            foreach ($evidence as $e) {
                if ($e['candidate_id'] === null) {
                    $k = $e['source_type'] . ':' . $e['result'];
                    $attempts[$k] = ($attempts[$k] ?? 0) + 1;
                }
            }
            ksort($attempts);
            $attemptList = [];
            foreach ($attempts as $k => $n) {
                $attemptList[] = $k . '=' . $n;
            }
            $prefill = ($h['suggested_action'] ?? null) === IdentityQueueClass::ACCEPT_CANDIDATE && $best !== null;
            $out[] = [
                'identity_id' => (int) $h['identity_id'],
                'product_id' => (int) $h['product_id'],
                'supplier_id' => (string) $h['supplier_id'],
                'source_product_ref' => (string) $h['source_product_ref'],
                'product_name' => (string) ($h['product_name'] ?? ''),
                'reason_code' => (string) ($h['reason_code'] ?? ''),
                'suggested_action' => (string) ($h['suggested_action'] ?? ''),
                'verification_status' => (string) $h['verification_status'],
                'revision' => (int) $h['revision'],
                'fingerprint' => rtrim((string) $h['identity_fingerprint']),
                'rules_version' => (string) $h['rules_version'],
                'last_evaluation_id' => $evalId ?? '',
                'suggested_candidate_id' => $best !== null ? (int) $best['candidate']['id'] : '',
                'suggested_code' => $best !== null ? (string) $best['candidate']['candidate_code'] : '',
                'suggested_evidence_id' => $best !== null ? (int) $best['evidence']['id'] : '',
                'suggested_evidence' => $best !== null ? $best['evidence']['source_type'] . ' tier=' . $best['evidence']['tier']
                    . ' official=' . ($best['evidence']['is_official_source'] ?? '-') . ' ' . $best['evidence']['source_url']
                    . ' sha256=' . substr((string) $best['evidence']['document_hash'], 0, 16) : '',
                'candidates' => implode('|', $candList),
                'search_attempts' => implode('|', $attemptList),
                'decision_action' => '',
                'decision_value' => '',
                'decision_candidate_id' => $prefill ? (int) $best['candidate']['id'] : '',
                'decision_evidence_id' => $prefill ? (int) $best['evidence']['id'] : '',
                'decision_own' => '',
                'decision_note' => '',
            ];
        }

        return $out;
    }

    /**
     * Najlepsze evidence ZA kandydatem PROPOSED: FOUND / FOR / MATCH_EXACT (allowlista C1); preferencja oficjalne
     * źródło tier A, potem najniższe id evidence. Brak = null.
     *
     * @param array<int, array<string, mixed>> $cands
     * @param array<int, array<string, mixed>> $evidence
     * @return array{candidate: array<string, mixed>, evidence: array<string, mixed>}|null
     */
    private static function bestEvidence(array $cands, array $evidence): ?array
    {
        $byId = [];
        foreach ($cands as $c) {
            $byId[(int) $c['id']] = $c;
        }
        $best = null;
        $bestRank = null;
        foreach ($evidence as $e) {
            $cid = $e['candidate_id'] === null ? null : (int) $e['candidate_id'];
            if ($cid === null || !isset($byId[$cid]) || $byId[$cid]['status'] !== 'PROPOSED' || $e['result'] !== 'FOUND'
                || $e['polarity'] !== 'FOR' || $e['match_kind'] !== 'MATCH_EXACT') {
                continue;
            }
            $rank = [((int) ($e['is_official_source'] ?? 0) === 1 && $e['tier'] === 'A') ? 0 : 1, (int) $e['id']];
            if ($bestRank === null || $rank < $bestRank) {
                $bestRank = $rank;
                $best = ['candidate' => $byId[$cid], 'evidence' => $e];
            }
        }

        return $best;
    }

    /**
     * @param array<int, array<string, mixed>> $rows wiersze pliku kolejki (klucze = COLUMNS; puste decision_action = pomiń)
     * @return array<int, array{line: int, identity_id: ?int, action: ?string, result: string, detail: string}>
     */
    public function apply(array $rows, string $decidedBy, bool $apply): array
    {
        if (preg_match('/^[\p{L}\p{N}._@-]{2,64}\z/u', $decidedBy) !== 1) {
            throw new InvalidArgumentException('decided_by: 2..64 znaki [litery, cyfry . _ @ -]');
        }
        $writer = new SqlIdentityDecisionWriter($this->pdo, $this->state);
        $results = [];
        $seen = [];
        $parsed = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2; // nagłówek = linia 1
            $action = strtoupper(trim((string) ($row['decision_action'] ?? '')));
            if ($action === '') {
                continue;
            }
            try {
                $req = self::request($row, $action, $decidedBy);
            } catch (InvalidArgumentException $e) {
                $results[] = ['line' => $line, 'identity_id' => null, 'action' => $action, 'result' => 'INVALID', 'detail' => $e->getMessage()];
                continue;
            }
            $seen[$req['identity_id']] = ($seen[$req['identity_id']] ?? 0) + 1;
            $parsed[] = [$line, $req];
        }
        foreach ($parsed as [$line, $req]) {
            $base = ['line' => $line, 'identity_id' => $req['identity_id'], 'action' => $req['action']];
            if ($seen[$req['identity_id']] > 1) {
                $results[] = $base + ['result' => 'INVALID', 'detail' => 'DUPLICATE_IDENTITY_IN_FILE'];
                continue;
            }
            try {
                if (!$apply) {
                    $results[] = $base + $this->predict($req);
                    continue;
                }
                $r = $writer->apply($req);
                $results[] = $base + ($r['status'] === 'APPLIED'
                    ? ['result' => 'APPLIED', 'detail' => 'decision_id=' . $r['decision_id'] . ' status=' . $r['verification_status']]
                    : ['result' => 'REFUSED', 'detail' => (string) $r['code']]);
            } catch (IdentityInvariantException $e) {
                $results[] = $base + ['result' => 'INVALID', 'detail' => $e->getMessage()];
            } catch (\Throwable $e) {
                $results[] = $base + ['result' => 'ERROR', 'detail' => get_class($e) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()];
            }
        }
        usort($results, static fn(array $a, array $b): int => $a['line'] <=> $b['line']);

        return $results;
    }

    /**
     * Wiersz pliku -> wejście SqlIdentityDecisionWriter::apply (fail-closed walidacja kształtu).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function request(array $row, string $action, string $decidedBy): array
    {
        if (!in_array($action, self::OPERATOR_ACTIONS, true)) {
            throw new InvalidArgumentException("akcja '{$action}' spoza " . implode('|', self::OPERATOR_ACTIONS));
        }
        $int = static function (string $col, bool $required) use ($row): ?int {
            $v = trim((string) ($row[$col] ?? ''));
            if ($v === '') {
                if ($required) {
                    throw new InvalidArgumentException("brak {$col}");
                }

                return null;
            }
            if (preg_match('/^\d{1,19}\z/', $v) !== 1 || (int) $v < 0) {
                throw new InvalidArgumentException("{$col} nie jest liczbą całkowitą >= 0");
            }

            return (int) $v;
        };
        $identityId = $int('identity_id', true);
        $revision = $int('revision', true);
        $fingerprint = trim((string) ($row['fingerprint'] ?? ''));
        $rules = trim((string) ($row['rules_version'] ?? ''));
        if (preg_match('/^[0-9a-f]{64}\z/', $fingerprint) !== 1) {
            throw new InvalidArgumentException('fingerprint musi być 64-znakowym hexem z eksportu');
        }
        if ($rules === '' || strlen($rules) > 64) {
            throw new InvalidArgumentException('brak rules_version z eksportu');
        }
        $candidateId = $int('decision_candidate_id', in_array($action, ['ACCEPT_CANDIDATE', 'REJECT_CANDIDATE'], true));
        $evidenceId = $int('decision_evidence_id', $action === 'ACCEPT_CANDIDATE');
        $value = trim((string) ($row['decision_value'] ?? ''));
        $own = trim((string) ($row['decision_own'] ?? ''));
        if (!in_array($own, ['', '0', '1'], true)) {
            throw new InvalidArgumentException('decision_own: 0, 1 albo puste');
        }
        if ($action === 'SET_CODE') {
            if ($value === '' || mb_strlen($value, 'UTF-8') > 64 || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                throw new InvalidArgumentException('SET_CODE wymaga decision_value 1..64 znaki bez znaków sterujących');
            }
        } elseif ($value !== '') {
            throw new InvalidArgumentException("decision_value dozwolone wyłącznie dla SET_CODE (ACCEPT bierze kod kandydata)");
        }
        if ($own === '1' && $action !== 'SET_CODE') {
            throw new InvalidArgumentException('decision_own=1 dozwolone wyłącznie dla SET_CODE');
        }
        if (!in_array($action, ['ACCEPT_CANDIDATE', 'REJECT_CANDIDATE'], true) && ($candidateId !== null || $evidenceId !== null)) {
            throw new InvalidArgumentException("{$action} nie przyjmuje decision_candidate_id / decision_evidence_id");
        }
        $note = trim((string) ($row['decision_note'] ?? ''));

        return [
            'identity_id' => $identityId,
            'action' => $action,
            'value' => $action === 'SET_CODE' ? $value : null,
            'candidate_id' => $candidateId,
            'evidence_id' => $evidenceId,
            'is_own_code' => $own === '1' ? 1 : 0,
            'decided_by' => $decidedBy,
            'seen_fingerprint' => $fingerprint,
            'seen_rules' => $rules,
            'seen_revision' => $revision,
            'note' => $note === '' ? null : mb_substr($note, 0, 1000, 'UTF-8'),
        ];
    }

    /**
     * Dry-run: ten sam plan i te same odmowy co SqlIdentityDecisionWriter, bez transakcji i bez zapisu.
     *
     * @param array<string, mixed> $req
     * @return array{result: string, detail: string}
     */
    private function predict(array $req): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_identity WHERE id = ?');
        $stmt->execute([$req['identity_id']]);
        $head = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($head === false) {
            return ['result' => 'INVALID', 'detail' => 'IDENTITY_NOT_FOUND'];
        }
        $head['revision'] = (int) $head['revision'];
        $lastEvaluationId = $head['last_evaluation_id'] === null ? null : (int) $head['last_evaluation_id'];
        $E = $this->state->lastDoneEvaluation((int) $req['identity_id']);
        if ($lastEvaluationId !== null && ($E === null || (int) $E['id'] !== $lastEvaluationId)) {
            return ['result' => 'INVALID', 'detail' => 'E_INCONSISTENT'];
        }
        $candidatesOfE = $E !== null ? $this->state->candidatesOf((int) $E['id']) : [];
        $plan = IdentityDecisionPlan::plan((string) $req['action'], [
            'candidate_id' => $req['candidate_id'], 'value' => $req['value'], 'evidence_id' => $req['evidence_id'],
            'manufacturer_id' => null, 'is_own_code' => $req['is_own_code'], 'decided_on_revision' => $req['seen_revision'],
            'decided_on_fingerprint' => $req['seen_fingerprint'], 'decided_on_rules' => $req['seen_rules'],
        ], $head, $E, $candidatesOfE, $this->state->decisionsFor((int) $req['identity_id']));
        if (isset($plan['refused'])) {
            return ['result' => 'WOULD_REFUSE', 'detail' => (string) $plan['refused']];
        }
        if (in_array($req['action'], ['ACCEPT_CANDIDATE', 'REJECT_CANDIDATE'], true) && $lastEvaluationId !== null) {
            $v = IdentityDecisionRules::evidenceBindingViolation((string) $req['action'], (int) $plan['new_decision']['candidate_id'],
                $req['evidence_id'] === null ? null : (int) $req['evidence_id'], $this->state->evidenceOf($lastEvaluationId));
            if ($v !== null) {
                return ['result' => 'INVALID', 'detail' => $v];
            }
        }

        return ['result' => 'WOULD_APPLY', 'detail' => 'value=' . ($plan['new_decision']['value'] ?? 'NULL')];
    }
}
