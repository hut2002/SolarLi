<?php
declare(strict_types=1);

require_once __DIR__ . '/../../lib/identity/IdentityStateReader.php';

/**
 * Testowa implementacja IdentityStateReader w PAMIĘCI (plan v2 §1.1 c/d, S3).
 * Zero DB, zero config, zero sieci. Symuluje AUTO_INCREMENT (porządek = id, I14)
 * i tylko te kolumny, które czytają predykaty / recompute.
 *
 * NIE jest kodem produkcyjnym i NIE jest źródłem prawdy o schemacie — schemat = plan v1 §3.3.
 */
final class InMemoryIdentityState implements IdentityStateReader
{
    /** @var array<int, array<string, mixed>> */
    private array $evaluations = [];
    /** @var array<int, array<string, mixed>> */
    private array $candidates = [];
    /** @var array<int, array<string, mixed>> */
    private array $evidence = [];
    /** @var array<int, array<string, mixed>> */
    private array $decisions = [];
    private int $nextId = 1;

    /** @param array<string, mixed> $row */
    public function addEvaluation(array $row): int
    {
        $row += ['run_state' => 'DONE', 'result_status' => 'REVIEW', 'selected_candidate_id' => null,
            'selected_evidence_id' => null, 'policy_path' => null, 'component_codes_json' => null,
            'reason_code' => null, 'suggested_action' => null, 'retry_after_signal' => null, 'confidence' => null,
            'resolved_manufacturer_type' => 'UNKNOWN', 'resolved_manufacturer_id' => null,
            'resolved_identity_class' => 'UNKNOWN', 'input_snapshot_json' => ['availability' => 'present'],
            'finished_at' => '2026-09-17 07:00:00'];
        $id = $this->assignId($row);
        $this->evaluations[$id] = $row;

        return $id;
    }

    /** @param array<string, mixed> $row */
    public function addCandidate(array $row): int
    {
        $row += ['status' => 'PROPOSED', 'designation_role' => null, 'candidate_source' => 'local_name'];
        $id = $this->assignId($row);
        $this->candidates[$id] = $row;

        return $id;
    }

    /** @param array<string, mixed> $row */
    public function addEvidence(array $row): int
    {
        $row += ['candidate_id' => null, 'result' => 'FOUND', 'document_hash' => null, 'checked_at' => '2026-09-17 06:59:00'];
        $id = $this->assignId($row);
        $this->evidence[$id] = $row;

        return $id;
    }

    /** @param array<string, mixed> $row */
    public function addDecision(array $row): int
    {
        $row += ['value' => null, 'candidate_id' => null, 'evidence_id' => null, 'manufacturer_id' => null,
            'is_own_code' => 0, 'decided_at' => '2026-09-17 08:00:00', 'status' => 'ACTIVE'];
        $id = $this->assignId($row);
        $this->decisions[$id] = $row;

        return $id;
    }

    /** Jedyna mutacja decyzji dozwolona designem: kolumny status* i wskaźniki przyczyn (I4). */
    public function setDecisionStatus(int $id, string $status, array $extra = []): void
    {
        $this->decisions[$id]['status'] = $status;
        foreach ($extra as $k => $v) {
            $this->decisions[$id][$k] = $v;
        }
    }

    public function setCandidateStatus(int $id, string $status): void
    {
        $this->candidates[$id]['status'] = $status;
    }

    public function updateEvaluation(int $id, array $fields): void
    {
        foreach ($fields as $k => $v) {
            $this->evaluations[$id][$k] = $v;
        }
    }

    public function decisionsFor(int $identityId): array
    {
        $rows = array_filter($this->decisions, static fn(array $d): bool => (int) $d['identity_id'] === $identityId);
        ksort($rows);

        return array_values($rows);
    }

    public function lastDoneEvaluation(int $identityId): ?array
    {
        $best = null;
        foreach ($this->evaluations as $id => $e) {
            if ((int) $e['identity_id'] !== $identityId || $e['run_state'] !== 'DONE') {
                continue;
            }
            if ($best === null || $id > (int) $best['id']) {
                $best = $e;
            }
        }

        return $best;
    }

    public function evaluationById(int $id): ?array
    {
        return $this->evaluations[$id] ?? null;
    }

    public function candidatesOf(int $evaluationId): array
    {
        $rows = array_filter($this->candidates, static fn(array $c): bool => (int) $c['evaluation_id'] === $evaluationId);
        ksort($rows);

        return array_values($rows);
    }

    public function evidenceOf(int $evaluationId): array
    {
        $rows = array_filter($this->evidence, static fn(array $e): bool => (int) $e['evaluation_id'] === $evaluationId);
        ksort($rows);

        return array_values($rows);
    }

    public function evidenceById(int $evidenceId): ?array
    {
        return $this->evidence[$evidenceId] ?? null;
    }

    public function hasForeignDiscoveryAfter(string $documentHash, int $identityId, int $afterEvaluationId): bool
    {
        foreach ($this->evidence as $e) {
            if (($e['document_hash'] ?? null) === $documentHash
                && (int) $e['identity_id'] !== $identityId
                && $e['result'] === 'FOUND'
                && ($e['candidate_id'] ?? null) === null
                && (int) $e['evaluation_id'] > $afterEvaluationId
            ) {
                return true;
            }
        }

        return false;
    }

    /** AUTO_INCREMENT; jawne 'id' w wierszu (fikstura) jest honorowane i przesuwa licznik. */
    private function assignId(array &$row): int
    {
        if (isset($row['id'])) {
            $id = (int) $row['id'];
            $this->nextId = max($this->nextId, $id + 1);
        } else {
            $id = $this->nextId++;
        }
        $row['id'] = $id;

        return $id;
    }
}
