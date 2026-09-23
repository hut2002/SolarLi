<?php
declare(strict_types=1);

require_once __DIR__ . '/SqlIdentityState.php';
require_once __DIR__ . '/../IdentityFingerprint.php';
require_once __DIR__ . '/../IdentityTriage.php';
require_once __DIR__ . '/../IdentityPredicates.php';
require_once __DIR__ . '/../IdentityRecomputeHead.php';
require_once __DIR__ . '/../IdentityRulesVersion.php';
require_once __DIR__ . '/../IdentityQueueClass.php';
require_once __DIR__ . '/../IdentityAdapterException.php';
require_once __DIR__ . '/../IdentityInvariantException.php';

/**
 * Publikacja ZAKOŃCZONEJ oceny (evaluation DONE + kandydaci + evidence) — warstwa PERSISTENCE
 * (lib/identity/repo/). Frozen: v3 §5.1 (jedna krótka transakcja publikacji pod blokadą głowy),
 * v4 I9 (idem no-op PRZED warunkami revision), v4.1 3.5 (zbiór supersede), 3.16 (recompute + revision+1
 * + projection_status='PENDING'), v4.2.1 §2 (P_after / I24: brak ACCEPTED_BY_POLICY pod P).
 *
 * ZAKRES: kandydaci i evidence są WEJŚCIEM (dziś: ekstraktor + evidence podany przez operatora; jutro:
 * automatyczne discovery), publisher ich nie produkuje. NIE tworzy H0 (SqlIdentityBootstrap), NIE decyduje
 * (SqlIdentityDecisionWriter), NIE liczy registry_hash (wołający), NIE robi projekcji, NIE pisze FAILED
 * (brak fazy pracy z siecią — R0 czytane pod tą samą blokadą; odmowa = zero wierszy, jak odmowa decyzji
 * v4.1 §5 (6)), NIE ustawia ACCEPTED: result_status ∈ {REVIEW, UNKNOWN}, selected_* zawsze NULL, bo
 * AutoAcceptPolicy nie istnieje (enabled_paths = []). Akceptacja = wyłącznie decyzja operatora.
 *
 * TRANSAKCJA (własna; PDO już w transakcji -> IdentityInvariantException):
 *   BEGIN -> SELECT głowa FOR UPDATE -> zgodność głowy z wejściem adaptera (supplier_id, source_product_ref,
 *   product_id) -> fingerprint TĄ SAMĄ funkcją co bootstrap -> R-1 (E = head.last_evaluation_id)
 *   -> IdentityTriage::decide -> UNCHANGED = REFUSED (zero zapisu; retry po udanej publikacji dostaje id
 *   opublikowanej oceny) -> withdrawn = REFUSED (ocena WITHDRAWN poza zakresem) -> idem no-op po kolumnach
 *   idem_key (v4 I9, PRZED guardem revision) -> expected_revision (opcjonalny STALE_PUBLISH, v3 5.1 (c))
 *   -> INSERT evaluations -> INSERT candidates (PROPOSED | REJECTED z rejection_reason z reguł, status_by
 *   pipeline) -> INSERT evidence (candidate_id z mapy (source, key); evaluation_id/identity_id ustawia
 *   publisher) -> supersede ACTIVE CODE/ROLE -> SUPERSEDED_PENDING_REVIEW, gdy
 *   IdentityPredicates::supersedes(triage, trigger) -> decisions czytane PONOWNIE -> asercja I24
 *   -> IdentityRecomputeHead::compute -> UPDATE głowy (I7, revision+1, projection PENDING) WHERE revision = R0
 *   -> COMMIT.
 * FAIL-CLOSED: dowolny błąd -> ROLLBACK -> wyjątek (23000 -> IdentityInvariantException, inny PDO ->
 * IdentityAdapterException); NIGDY częściowy zapis.
 *
 * KLASYFIKACJA KOLEJKI (opcjonalne wejście `classification`, run B+C): {reason_code, suggested_action} z
 *   IdentityQueueClass::toEvaluation — zapisywane w ISTNIEJĄCYCH kolumnach oceny (reason_code, suggested_action);
 *   suggested_action z zamkniętej listy IdentityQueueClass::SUGGESTED_ACTIONS. result_status NADAL liczony wyłącznie
 *   z kandydatów (REVIEW | UNKNOWN) — klasyfikacja niczego nie akceptuje. Bez `classification` zachowanie jak dotąd.
 * run_id (opcjonalne): sys_sync_runs.id przebiegu runnera (FK fk_ev_run); pilot/CLI = NULL.
 *
 * IDEMPOTENCJA / RETRY: (1) retry po COMMIT -> triage UNCHANGED -> REFUSED z evaluation_id ostatniej oceny;
 * (2) ten sam (fp, rules, triage, trigger, base) już DONE -> NO_OP (I9); (3) crash przed COMMIT -> rollback
 * -> zwykła publikacja. UNIQUE idem_key na LIVE = straż ostateczna (23000). Duplikat evidence w jednym
 * wejściu (ten sam source_type, hash|url, kandydat, result) -> dedup_key 23000 -> IdentityInvariantException.
 */
final class SqlIdentityEvaluationPublisher
{
    public const T_IDENTITY = 'product_identity';

    /** Wersja policy AUTO: policy nie istnieje (enabled_paths = []) — nazwana stała, nie literał w SQL. */
    public const POLICY_VERSION = 'policy-none-v0';

    public const RESULT_REVIEW = 'REVIEW';
    public const RESULT_UNKNOWN = 'UNKNOWN';
    /** suggested_action z zamrożonego słownika (v3 §3, IdentityDecisionRules::SUGGESTED_REQUEST_SUPPLIER_DATA). */
    public const SUGGESTED_ACCEPT_CANDIDATE = 'ACCEPT_CANDIDATE';
    public const SUGGESTED_REQUEST_SUPPLIER_DATA = 'REQUEST_SUPPLIER_DATA';

    public const STATUS_PUBLISHED = 'PUBLISHED';
    public const STATUS_NO_OP = 'NO_OP';
    public const STATUS_REFUSED = 'REFUSED';
    public const REFUSE_UNCHANGED = 'UNCHANGED';
    public const REFUSE_WITHDRAWN = 'WITHDRAWN_NOT_SUPPORTED';
    public const REFUSE_STALE_PUBLISH = 'STALE_PUBLISH';

    /** status_reason supersede (v4.1 3.5). */
    private const SUPERSEDE_REASON = ['CHANGED' => 'FINGERPRINT_CHANGED', 'REVERIFY' => 'RULES_CHANGED'];

    /** Enumy schematu §3.3 A5/A6 (001_create_tables.sql) — walidacja w PHP PRZED SQL. */
    private const CANDIDATE_SOURCES = ['local_sku', 'local_name', 'name_token', 'name_pattern', 'description', 'attachment_pdf', 'operator'];
    private const DESIGNATION_ROLES = ['SYSTEM', 'COMPONENT', 'BASE'];
    private const EVIDENCE_SOURCE_TYPES = ['local_sku', 'local_name', 'local_description', 'supplier_page', 'supplier_attachment',
        'manufacturer_site', 'manufacturer_datasheet', 'distributor_site', 'allegro_public', 'allegro_api_catalog', 'supplier_feed',
        'operator', 'brand_resolution'];
    private const EVIDENCE_RESULTS = ['FOUND', 'NOT_FOUND', 'UNAVAILABLE', 'BLOCKED', 'NOT_ATTEMPTED'];
    private const EVIDENCE_TIERS = ['A', 'B', 'C', 'D', 'E'];
    private const EVIDENCE_POLARITY = ['FOR', 'AGAINST'];
    private const EVIDENCE_MATCH_KINDS = ['MATCH_EXACT', 'MATCH_FAMILY', 'MATCH_BASE_ONLY', 'MATCH_SUFFIX_DIFF', 'NO_MATCH', 'REFUSE'];

    private \PDO $pdo;
    private SqlIdentityState $reader;

    public function __construct(\PDO $pdo, SqlIdentityState $reader)
    {
        $this->pdo = $pdo;
        $this->reader = $reader;
    }

    /**
     * @param array<string, mixed> $input {
     *   identity_id: int,
     *   adapter: array{supplier_id, source_product_ref, product_id, availability, identity_fields} (adapter.identityInput()),
     *   code: array{rules_version: string, registry_hash: string, enabled_paths: string[], freshness_days: ?int, now: \DateTimeImmutable},
     *   candidates: array<int, array{candidate_source, candidate_code, candidate_key, rejection_reason?, generator_version?, designation_role?}>,
     *   evidence: array<int, array<string, mixed>> (patrz validateEvidence),
     *   expected_revision?: ?int, now?: ?string, run_id?: ?int,
     *   classification?: ?array{reason_code: string, suggested_action: string}
     * }
     * @return array{status: string, code: ?string, evaluation_id: ?int, triage: ?string, trigger_ref: ?string, result_status: ?string, revision: ?int}
     */
    public function publish(array $input): array
    {
        $identityId = self::requirePositiveInt($input['identity_id'] ?? null, 'identity_id');
        $adapter = self::requireArray($input, 'adapter');
        $code = self::requireArray($input, 'code');
        $candidatesIn = self::requireList($input, 'candidates');
        $evidenceIn = self::requireList($input, 'evidence');
        $expectedRevision = self::intOrNull($input['expected_revision'] ?? null);
        $now = isset($input['now']) ? (string) $input['now'] : date('Y-m-d H:i:s');
        $runId = ($input['run_id'] ?? null) === null ? null : self::requirePositiveInt($input['run_id'], 'run_id');
        $classification = self::validateClassification($input['classification'] ?? null);

        $supplierId = self::requireString($adapter, 'supplier_id', 'adapter');
        $sourceRef = self::requireString($adapter, 'source_product_ref', 'adapter');
        $productId = self::requirePositiveInt($adapter['product_id'] ?? null, 'adapter.product_id');
        $availability = self::requireString($adapter, 'availability', 'adapter');
        if (!isset($adapter['identity_fields']) || !is_array($adapter['identity_fields'])) {
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: brak identity_fields w wejściu adaptera');
        }
        $rulesVersion = self::requireString($code, 'rules_version', 'code');
        $registryHash = self::requireString($code, 'registry_hash', 'code');
        if (preg_match('/^[0-9a-f]{64}\z/', $registryHash) !== 1) {
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: registry_hash musi być 64-znakowym hexem sha256 lowercase');
        }
        if (!($code['now'] ?? null) instanceof \DateTimeImmutable) {
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: code.now musi być DateTimeImmutable (triage)');
        }
        $code['enabled_paths'] = (array) ($code['enabled_paths'] ?? []);
        $code['freshness_days'] = self::intOrNull($code['freshness_days'] ?? null);

        $fingerprint = IdentityFingerprint::compute($adapter['identity_fields']);
        $candidates = $this->validateCandidates($candidatesIn);
        $evidence = $this->validateEvidence($evidenceIn, $candidates, $now);
        $snapshot = $adapter['identity_fields'] + ['availability' => $availability];
        $snapshotJson = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($snapshotJson === false) {
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: input_snapshot_json nie do zakodowania — ' . json_last_error_msg());
        }

        if ($this->pdo->inTransaction()) {
            throw new IdentityInvariantException('SqlIdentityEvaluationPublisher: PDO już w transakcji — publisher prowadzi własną');
        }

        $this->pdo->beginTransaction();
        try {
            $head = $this->lockHead($identityId);
            if ($head === null) {
                throw new IdentityInvariantException("SqlIdentityEvaluationPublisher: brak głowy product_identity id={$identityId}");
            }
            if ((string) $head['supplier_id'] !== $supplierId || (string) $head['source_product_ref'] !== $sourceRef || (int) $head['product_id'] !== $productId) {
                throw new IdentityInvariantException('SqlIdentityEvaluationPublisher: głowa nie zgadza się z wejściem adaptera (supplier_id / source_product_ref / product_id)');
            }
            $head['revision'] = (int) $head['revision'];
            $revision0 = $head['revision'];
            $lastEvaluationId = self::intOrNull($head['last_evaluation_id'] ?? null);

            $ePrev = $this->reader->lastDoneEvaluation($identityId);
            if ($lastEvaluationId !== null && ($ePrev === null || (int) $ePrev['id'] !== $lastEvaluationId)) {
                throw new IdentityInvariantException('SqlIdentityEvaluationPublisher: E niespójne z head.last_evaluation_id=' . $lastEvaluationId . ' (R-1)');
            }

            $triage = IdentityTriage::decide($head, ['fingerprint' => $fingerprint, 'availability' => $availability], $code, $this->reader);
            if ($triage['triage'] === IdentityTriage::UNCHANGED) {
                $this->pdo->rollBack();

                return self::result(self::STATUS_REFUSED, self::REFUSE_UNCHANGED, $lastEvaluationId, $triage, null, $revision0);
            }
            if ($triage['withdrawn'] === true) {
                $this->pdo->rollBack();

                return self::result(self::STATUS_REFUSED, self::REFUSE_WITHDRAWN, $lastEvaluationId, $triage, null, $revision0);
            }

            $baseEvaluationId = $lastEvaluationId ?? 0;
            $existing = $this->findIdempotent($identityId, $fingerprint, $rulesVersion, $triage['triage'], $triage['trigger_ref'], $baseEvaluationId);
            if ($existing !== null) {
                $this->pdo->rollBack();

                return self::result(self::STATUS_NO_OP, null, $existing, $triage, null, $revision0);
            }
            if ($expectedRevision !== null && $expectedRevision !== $revision0) {
                $this->pdo->rollBack();

                return self::result(self::STATUS_REFUSED, self::REFUSE_STALE_PUBLISH, $lastEvaluationId, $triage, null, $revision0);
            }

            $proposed = 0;
            foreach ($candidates as $c) {
                if ($c['rejection_reason'] === null) {
                    $proposed++;
                }
            }
            $resultStatus = $proposed > 0 ? self::RESULT_REVIEW : self::RESULT_UNKNOWN;
            $suggested = $proposed > 0 ? self::SUGGESTED_ACCEPT_CANDIDATE : self::SUGGESTED_REQUEST_SUPPLIER_DATA;
            $reasonCode = null;
            if ($classification !== null) {
                $suggested = $classification['suggested_action'];
                $reasonCode = $classification['reason_code'];
            }

            $evaluationId = $this->insertEvaluation($identityId, $triage, $fingerprint, $rulesVersion, $registryHash, $baseEvaluationId, $resultStatus, $suggested, $snapshotJson, $now, $runId, $reasonCode);
            $candidateIds = $this->insertCandidates($evaluationId, $identityId, $candidates, $now);
            $this->insertEvidence($evaluationId, $identityId, $evidence, $candidateIds);

            if (IdentityPredicates::supersedes($triage['triage'], $triage['trigger_ref'])) {
                $this->supersedeActiveDecisions($identityId, $evaluationId, self::SUPERSEDE_REASON[$triage['triage']], $now);
            }

            // decyzje czytane PONOWNIE po supersede (P liczone na aktualnym zbiorze; wzorzec SqlIdentityDecisionWriter)
            $decisionsAfter = $this->reader->decisionsFor($identityId);
            // I24 (v4.2.1 §2): ACCEPTED_BY_POLICY nigdy pod P_after; publisher nie emituje ABP z konstrukcji — asercja fail-closed
            if ($resultStatus === 'ACCEPTED_BY_POLICY' && IdentityPredicates::pAfter($decisionsAfter, $triage['triage'], $triage['trigger_ref'])) {
                throw new IdentityInvariantException('SqlIdentityEvaluationPublisher: I24 — ACCEPTED_BY_POLICY pod P_after');
            }
            $eNew = $this->reader->evaluationById($evaluationId);
            if ($eNew === null) {
                throw new IdentityInvariantException('SqlIdentityEvaluationPublisher: wstawiona ocena nieczytelna (id=' . $evaluationId . ')');
            }
            $recomputed = IdentityRecomputeHead::compute(
                $eNew,
                $this->reader->candidatesOf($evaluationId),
                $decisionsAfter,
                $this->reader->evidenceOf($evaluationId)
            );
            $this->updateHead($identityId, $recomputed, $revision0, $now);

            $this->pdo->commit();

            return self::result(self::STATUS_PUBLISHED, null, $evaluationId, $triage, $resultStatus, $revision0 + 1);
        } catch (\PDOException $e) {
            $this->rollBackQuietly();
            if ((string) $e->getCode() === '23000') {
                throw new IdentityInvariantException('SqlIdentityEvaluationPublisher: naruszenie więzu integralności (UNIQUE/FK/CHECK) — ' . $e->getMessage(), 0, $e);
            }
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: błąd PDO — ' . $e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            $this->rollBackQuietly();
            throw $e;
        }
    }

    // ------------------------------------------------------------------ walidacja wejścia

    /**
     * @param array<int, mixed> $rows
     * @return array<int, array<string, mixed>>
     */
    private function validateCandidates(array $rows): array
    {
        $out = [];
        $seen = [];
        foreach ($rows as $i => $c) {
            if (!is_array($c)) {
                throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: candidates[{$i}] nie jest tablicą");
            }
            $source = self::requireEnum($c, 'candidate_source', self::CANDIDATE_SOURCES, "candidates[{$i}]");
            $codeV = self::requireBounded($c, 'candidate_code', 1, 64, "candidates[{$i}]");
            $key = self::requireBounded($c, 'candidate_key', 1, 64, "candidates[{$i}]");
            $reason = self::optionalBounded($c, 'rejection_reason', 40, "candidates[{$i}]");
            $role = self::optionalEnum($c, 'designation_role', self::DESIGNATION_ROLES, "candidates[{$i}]");
            $gen = self::optionalBounded($c, 'generator_version', 32, "candidates[{$i}]") ?? IdentityRulesVersion::generatorVersion();
            $dedup = $source . '|' . $key;
            if (isset($seen[$dedup])) {
                throw new IdentityInvariantException("SqlIdentityEvaluationPublisher: duplikat kandydata ({$source}, {$key}) w wejściu (uq_cand_eval_key)");
            }
            $seen[$dedup] = true;
            $out[] = [
                'candidate_source' => $source,
                'candidate_code' => $codeV,
                'candidate_key' => $key,
                'rejection_reason' => $reason,
                'designation_role' => $role,
                'generator_version' => $gen,
            ];
        }

        return $out;
    }

    /**
     * Wiersz evidence od wołającego (operator dziś, automat jutro). CHECK-i A6 egzekwowane w PHP:
     * ck_evd_match_kind (candidate <=> match_kind), ck_evd_polarity, ck_evd_nomatch, ck_evd_tier,
     * ck_evd_not_attempted (NOT_ATTEMPTED <=> checked_at NULL; przy innym result brak checked_at = now).
     * source_url albo document_hash WYMAGANE (dedup_key liczy COALESCE(hash, url, '') — dwa wiersze bez obu
     * kolidowałyby). candidate_ref = {candidate_source, candidate_key} musi wskazywać kandydata z wejścia.
     *
     * @param array<int, mixed> $rows
     * @param array<int, array<string, mixed>> $candidates
     * @return array<int, array<string, mixed>>
     */
    private function validateEvidence(array $rows, array $candidates, string $now): array
    {
        $out = [];
        foreach ($rows as $i => $e) {
            $lbl = "evidence[{$i}]";
            if (!is_array($e)) {
                throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl} nie jest tablicą");
            }
            $sourceType = self::requireEnum($e, 'source_type', self::EVIDENCE_SOURCE_TYPES, $lbl);
            $resultV = self::requireEnum($e, 'result', self::EVIDENCE_RESULTS, $lbl);
            $sourceUrl = self::optionalBounded($e, 'source_url', 1024, $lbl);
            $finalUrl = self::optionalBounded($e, 'final_url', 1024, $lbl);
            $documentHash = self::optionalBounded($e, 'document_hash', 64, $lbl);
            if ($documentHash !== null && preg_match('/^[0-9a-f]{64}\z/', $documentHash) !== 1) {
                throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl}.document_hash musi być 64-znakowym hexem lowercase");
            }
            if ($sourceUrl === null && $documentHash === null) {
                throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl} wymaga source_url albo document_hash (dedup_key)");
            }
            $tier = self::optionalEnum($e, 'tier', self::EVIDENCE_TIERS, $lbl);
            if ($tier !== null && $resultV !== 'FOUND') {
                throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl}.tier dozwolony tylko przy result=FOUND (ck_evd_tier)");
            }
            $polarity = self::optionalEnum($e, 'polarity', self::EVIDENCE_POLARITY, $lbl);
            $matchKind = self::optionalEnum($e, 'match_kind', self::EVIDENCE_MATCH_KINDS, $lbl);

            $candidateIndex = null;
            $ref = $e['candidate_ref'] ?? null;
            if ($ref !== null) {
                if (!is_array($ref) || !isset($ref['candidate_source'], $ref['candidate_key'])) {
                    throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl}.candidate_ref musi mieć candidate_source i candidate_key");
                }
                foreach ($candidates as $ci => $c) {
                    if ($c['candidate_source'] === (string) $ref['candidate_source'] && $c['candidate_key'] === (string) $ref['candidate_key']) {
                        $candidateIndex = $ci;
                        break;
                    }
                }
                if ($candidateIndex === null) {
                    throw new IdentityInvariantException("SqlIdentityEvaluationPublisher: {$lbl}.candidate_ref nie wskazuje kandydata z wejścia");
                }
            }
            if (($candidateIndex !== null) !== ($matchKind !== null)) {
                throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl}: match_kind wymagany dokładnie wtedy, gdy jest candidate_ref (ck_evd_match_kind)");
            }
            if ($polarity !== null && $candidateIndex === null) {
                throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl}: polarity wymaga candidate_ref (ck_evd_polarity)");
            }
            if ($matchKind === 'NO_MATCH' && $polarity === 'FOR') {
                throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl}: NO_MATCH nie może mieć polarity FOR (ck_evd_nomatch)");
            }
            $checkedAt = self::optionalBounded($e, 'checked_at', 19, $lbl);
            if ($resultV === 'NOT_ATTEMPTED') {
                if ($checkedAt !== null) {
                    throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl}: NOT_ATTEMPTED wymaga checked_at NULL (ck_evd_not_attempted)");
                }
            } elseif ($checkedAt === null) {
                $checkedAt = $now;
            }
            $attempt = $e['attempt_count'] ?? 1;
            if (!is_int($attempt) || $attempt < 1) {
                throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl}.attempt_count musi być int >= 1");
            }
            $official = $e['is_official_source'] ?? null;
            if ($official !== null && $official !== 0 && $official !== 1) {
                throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$lbl}.is_official_source musi być 0/1/null");
            }

            $out[] = [
                'candidate_index' => $candidateIndex,
                'source_type' => $sourceType,
                'source_url' => $sourceUrl,
                'final_url' => $finalUrl,
                'document_hash' => $documentHash,
                'result' => $resultV,
                'tier' => $tier,
                'polarity' => $polarity,
                'match_kind' => $matchKind,
                'extracted_string' => self::optionalBounded($e, 'extracted_string', 255, $lbl),
                'extraction_method' => self::optionalBounded($e, 'extraction_method', 40, $lbl),
                'variant_match_basis' => self::optionalBounded($e, 'variant_match_basis', 255, $lbl),
                'is_official_source' => $official,
                'trust_rule_version' => self::optionalBounded($e, 'trust_rule_version', 16, $lbl) ?? IdentityRulesVersion::trustRuleVersion(),
                'attempt_count' => $attempt,
                'checked_at' => $checkedAt,
                'note' => self::optionalBounded($e, 'note', 255, $lbl),
            ];
        }

        return $out;
    }

    /**
     * Klasyfikacja kolejki (IdentityQueueClass::toEvaluation) — kształt i słownik egzekwowane PRZED SQL.
     *
     * @return array{reason_code: string, suggested_action: string}|null
     */
    private static function validateClassification(mixed $c): ?array
    {
        if ($c === null) {
            return null;
        }
        if (!is_array($c)) {
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: classification musi być tablicą albo null');
        }
        $reason = $c['reason_code'] ?? null;
        $action = $c['suggested_action'] ?? null;
        if (!is_string($reason) || preg_match('/^[A-Z][A-Z0-9_]{0,39}\z/', $reason) !== 1) {
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: classification.reason_code musi pasować do ^[A-Z][A-Z0-9_]{0,39}$');
        }
        if (!is_string($action) || !in_array($action, IdentityQueueClass::SUGGESTED_ACTIONS, true)) {
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: classification.suggested_action spoza IdentityQueueClass::SUGGESTED_ACTIONS');
        }

        return ['reason_code' => $reason, 'suggested_action' => $action];
    }

    // ------------------------------------------------------------------ SQL

    /** @return array<string, mixed>|null */
    private function lockHead(int $identityId): ?array
    {
        $driver = (string) $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $sql = 'SELECT * FROM ' . self::T_IDENTITY . ' WHERE id = ?' . ($driver === 'mysql' ? ' FOR UPDATE' : '');
        $rows = $this->run($sql, [$identityId])->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === [] || $rows === false) {
            return null;
        }
        if (count($rows) > 1) {
            throw new IdentityInvariantException('SqlIdentityEvaluationPublisher: > 1 głowa o tym samym id');
        }

        /** @var array<string, mixed> $head */
        $head = $rows[0];

        return $head;
    }

    /** I9: ocena DONE o tych samych składnikach idem_key -> id albo null. */
    private function findIdempotent(int $identityId, string $fp, string $rules, string $triage, string $trigger, int $base): ?int
    {
        $stmt = $this->run(
            'SELECT id FROM ' . SqlIdentityState::T_EVALUATIONS
                . " WHERE identity_id = ? AND run_state = 'DONE' AND identity_fingerprint = ? AND rules_version = ?"
                . ' AND triage = ? AND trigger_ref = ? AND base_evaluation_id = ? ORDER BY id DESC LIMIT 1',
            [$identityId, $fp, $rules, $triage, $trigger, $base]
        );
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /** @param array{triage: string, trigger_ref: string, withdrawn: bool} $triage */
    private function insertEvaluation(int $identityId, array $triage, string $fp, string $rules, string $registryHash, int $base, string $resultStatus, string $suggested, string $snapshotJson, string $now, ?int $runId, ?string $reasonCode): int
    {
        $this->insert(SqlIdentityState::T_EVALUATIONS, [
            'identity_id' => $identityId,
            'run_id' => $runId,
            'run_state' => 'DONE',
            'fail_reason' => null,
            'triage' => $triage['triage'],
            'trigger_ref' => $triage['trigger_ref'],
            'identity_fingerprint' => $fp,
            'rules_version' => $rules,
            'registry_hash' => $registryHash,
            'policy_version' => self::POLICY_VERSION,
            'base_evaluation_id' => $base,
            'result_status' => $resultStatus,
            'resolved_manufacturer_type' => 'UNKNOWN',
            'resolved_manufacturer_id' => null,
            'resolved_identity_class' => 'UNKNOWN',
            'selected_candidate_id' => null,
            'selected_evidence_id' => null,
            'policy_path' => null,
            'component_codes_json' => null,
            'reason_code' => $reasonCode,
            'suggested_action' => $suggested,
            'retry_after_signal' => null,
            'confidence' => null,
            'input_snapshot_json' => $snapshotJson,
            'started_at' => $now,
            'finished_at' => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     * @return array<int, int> indeks wejściowy -> candidates.id
     */
    private function insertCandidates(int $evaluationId, int $identityId, array $candidates, string $now): array
    {
        $ids = [];
        foreach ($candidates as $i => $c) {
            $this->insert(SqlIdentityState::T_CANDIDATES, [
                'evaluation_id' => $evaluationId,
                'identity_id' => $identityId,
                'candidate_code' => $c['candidate_code'],
                'candidate_key' => $c['candidate_key'],
                'candidate_source' => $c['candidate_source'],
                'designation_role' => $c['designation_role'],
                'origin_evidence_id' => null,
                'generator_version' => $c['generator_version'],
                'confidence' => null,
                'status' => $c['rejection_reason'] === null ? 'PROPOSED' : 'REJECTED',
                'status_by' => 'pipeline',
                'status_at' => $now,
                'rejection_reason' => $c['rejection_reason'],
            ]);
            $ids[$i] = (int) $this->pdo->lastInsertId();
        }

        return $ids;
    }

    /**
     * @param array<int, array<string, mixed>> $evidence
     * @param array<int, int> $candidateIds
     */
    private function insertEvidence(int $evaluationId, int $identityId, array $evidence, array $candidateIds): void
    {
        foreach ($evidence as $e) {
            $candidateId = $e['candidate_index'] === null ? null : $candidateIds[$e['candidate_index']];
            $this->insert(SqlIdentityState::T_EVIDENCE, [
                'evaluation_id' => $evaluationId,
                'identity_id' => $identityId,
                'candidate_id' => $candidateId,
                'discovery_evidence_id' => null,
                'source_type' => $e['source_type'],
                'source_url' => $e['source_url'],
                'final_url' => $e['final_url'],
                'document_hash' => $e['document_hash'],
                'result' => $e['result'],
                'tier' => $e['tier'],
                'polarity' => $e['polarity'],
                'match_kind' => $e['match_kind'],
                'extracted_string' => $e['extracted_string'],
                'extraction_method' => $e['extraction_method'],
                'variant_match_basis' => $e['variant_match_basis'],
                'is_official_source' => $e['is_official_source'],
                'trust_rule_version' => $e['trust_rule_version'],
                'attempt_count' => $e['attempt_count'],
                'checked_at' => $e['checked_at'],
                'note' => $e['note'],
            ]);
        }
    }

    /** v4.1 3.5: ACTIVE CODE/ROLE -> SUPERSEDED_PENDING_REVIEW (superseded_by = nowa ocena; ck_dec_superseded). */
    private function supersedeActiveDecisions(int $identityId, int $evaluationId, string $reason, string $now): void
    {
        $actions = array_merge(IdentityPredicates::CODE_ACTIONS, [IdentityPredicates::ROLE_ACTION]);
        $placeholders = implode(', ', array_fill(0, count($actions), '?'));
        $this->run(
            'UPDATE ' . SqlIdentityState::T_DECISIONS
                . " SET status = 'SUPERSEDED_PENDING_REVIEW', status_at = ?, status_reason = ?, superseded_by_evaluation_id = ?"
                . " WHERE identity_id = ? AND status = 'ACTIVE' AND action IN (" . $placeholders . ')',
            array_merge([$now, $reason, $evaluationId, $identityId], $actions)
        );
    }

    /**
     * Zapis warunkowy (v3 5.1 (c)): WHERE revision = R0; inny rowCount = niespójność -> wyjątek -> rollback.
     * UWAGA: lib/Db.php nie ustawia MYSQL_ATTR_FOUND_ROWS, więc rowCount = wiersze ZMIENIONE; guard === 1 działa
     * wyłącznie dlatego, że SET zawsze zmienia revision (R0+1). Nie usuwać revision z SET bez zmiany guardu.
     * @param array<string, mixed> $recomputed
     */
    private function updateHead(int $identityId, array $recomputed, int $revision0, string $now): void
    {
        $setParts = [];
        $params = [];
        foreach (IdentityRecomputeHead::I7_COLUMNS as $col) {
            $setParts[] = $col . ' = ?';
            $v = $recomputed[$col] ?? null;
            $params[] = is_bool($v) ? ($v ? 1 : 0) : $v;
        }
        $setParts[] = 'revision = ?';
        $params[] = $revision0 + 1;
        $setParts[] = "projection_status = 'PENDING'";
        $setParts[] = 'updated_at = ?';
        $params[] = $now;
        $params[] = $identityId;
        $params[] = $revision0;
        $stmt = $this->run('UPDATE ' . self::T_IDENTITY . ' SET ' . implode(', ', $setParts) . ' WHERE id = ? AND revision = ?', $params);
        if ($stmt->rowCount() !== 1) {
            throw new IdentityInvariantException('SqlIdentityEvaluationPublisher: zapis warunkowy głowy nie objął dokładnie 1 wiersza (revision zmieniony?)');
        }
    }

    /** @param array<string, mixed> $cols */
    private function insert(string $table, array $cols): void
    {
        $names = array_keys($cols);
        $placeholders = array_fill(0, count($names), '?');
        $this->run('INSERT INTO ' . $table . ' (' . implode(', ', $names) . ') VALUES (' . implode(', ', $placeholders) . ')', array_values($cols));
    }

    /** @param array<int, mixed> $params */
    private function run(string $sql, array $params): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        if ($stmt === false) {
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: prepare() nieudany — ' . $sql);
        }
        if ($stmt->execute($params) === false) {
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: execute() nieudany — ' . $sql);
        }

        return $stmt;
    }

    private function rollBackQuietly(): void
    {
        if ($this->pdo->inTransaction()) {
            try {
                $this->pdo->rollBack();
            } catch (\Throwable) {
                // nie maskuj pierwotnego błędu
            }
        }
    }

    // ------------------------------------------------------------------ helpery

    /**
     * @param array{triage: string, trigger_ref: string, withdrawn: bool} $triage
     * @return array{status: string, code: ?string, evaluation_id: ?int, triage: ?string, trigger_ref: ?string, result_status: ?string, revision: ?int}
     */
    private static function result(string $status, ?string $code, ?int $evaluationId, array $triage, ?string $resultStatus, int $revision): array
    {
        return [
            'status' => $status,
            'code' => $code,
            'evaluation_id' => $evaluationId,
            'triage' => $triage['triage'],
            'trigger_ref' => $triage['trigger_ref'],
            'result_status' => $resultStatus,
            'revision' => $revision,
        ];
    }

    private static function requirePositiveInt(mixed $v, string $label): int
    {
        if (is_int($v) && $v > 0) {
            return $v;
        }
        if (is_string($v) && preg_match('/^\d+\z/', $v) === 1 && (int) $v > 0) {
            return (int) $v;
        }
        throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$label} musi być dodatnią liczbą całkowitą");
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private static function requireArray(array $input, string $key): array
    {
        if (!isset($input[$key]) || !is_array($input[$key])) {
            throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: brak tablicy {$key} w wejściu");
        }

        return $input[$key];
    }

    /** @param array<string, mixed> $input @return array<int, mixed> */
    private static function requireList(array $input, string $key): array
    {
        if (!array_key_exists($key, $input) || !is_array($input[$key]) || !array_is_list($input[$key])) {
            throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$key} musi być listą (może być pusta)");
        }

        return $input[$key];
    }

    /** @param array<string, mixed> $a */
    private static function requireString(array $a, string $key, string $label): string
    {
        $v = $a[$key] ?? null;
        if (!is_string($v) || $v === '') {
            throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$label}.{$key} wymagane, niepuste");
        }

        return $v;
    }

    /** @param array<string, mixed> $a @param array<int, string> $allowed */
    private static function requireEnum(array $a, string $key, array $allowed, string $label): string
    {
        $v = $a[$key] ?? null;
        if (!is_string($v) || !in_array($v, $allowed, true)) {
            throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$label}.{$key} spoza enum schematu");
        }

        return $v;
    }

    /** @param array<string, mixed> $a @param array<int, string> $allowed */
    private static function optionalEnum(array $a, string $key, array $allowed, string $label): ?string
    {
        $v = $a[$key] ?? null;
        if ($v === null) {
            return null;
        }

        return self::requireEnum($a, $key, $allowed, $label);
    }

    /** @param array<string, mixed> $a */
    private static function requireBounded(array $a, string $key, int $min, int $max, string $label): string
    {
        $v = $a[$key] ?? null;
        if (!is_string($v)) {
            throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$label}.{$key} musi być stringiem");
        }
        $len = mb_strlen($v, 'UTF-8');
        if ($len < $min || $len > $max) {
            throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$label}.{$key} długość poza {$min}..{$max}");
        }

        return $v;
    }

    /** @param array<string, mixed> $a */
    private static function optionalBounded(array $a, string $key, int $max, string $label): ?string
    {
        $v = $a[$key] ?? null;
        if ($v === null) {
            return null;
        }
        if (!is_string($v)) {
            throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$label}.{$key} musi być stringiem albo null");
        }
        if ($v === '') {
            return null;
        }
        if (mb_strlen($v, 'UTF-8') > $max) {
            throw new IdentityAdapterException("SqlIdentityEvaluationPublisher: {$label}.{$key} dłuższe niż {$max}");
        }

        return $v;
    }

    private static function intOrNull(mixed $v): ?int
    {
        if ($v === null) {
            return null;
        }
        if (is_int($v)) {
            return $v;
        }
        if (is_string($v) && preg_match('/^\d+\z/', $v) === 1) {
            return (int) $v;
        }
        throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: wartość całkowita niepoprawna');
    }
}
