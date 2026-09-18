<?php
declare(strict_types=1);

/**
 * Odczyt stanu warstwy tożsamości potrzebny predykatom (frozen design: triage v4 3.2,
 * R(head) v4.2.2 §2, P/P_after v4.2.1 §2, SHARED_DOC v4.1 3.5, recompute v4 4.3).
 *
 * Wiersze są tablicami asocjacyjnymi o kluczach = nazwy kolumn z planu v1 §3.3
 * (product_identity_evaluations / _candidates / _evidence / _decisions).
 * Implementacja produkcyjna (SQL, plan v1 S5) i testowa (in-memory, tests/support)
 * dzielą TEN interfejs — zero zależności od bazy w logice czystej (plan v2 §1.1 c/d).
 */
interface IdentityStateReader
{
    /** @return array<int, array<string, mixed>> wiersze decisions tej identity, ORDER BY id ASC */
    public function decisionsFor(int $identityId): array;

    /** @return array<string, mixed>|null ostatnia ocena run_state='DONE' (max id) albo null */
    public function lastDoneEvaluation(int $identityId): ?array;

    /** @return array<string, mixed>|null */
    public function evaluationById(int $evaluationId): ?array;

    /** @return array<int, array<string, mixed>> kandydaci oceny, ORDER BY id ASC */
    public function candidatesOf(int $evaluationId): array;

    /** @return array<int, array<string, mixed>> evidence oceny (CHECK i MATCH), ORDER BY id ASC */
    public function evidenceOf(int $evaluationId): array;

    /** @return array<string, mixed>|null */
    public function evidenceById(int $evidenceId): ?array;

    /**
     * SHARED_DOC e2 (v4.1 3.5): EXISTS evidence e2 WHERE e2.document_hash = :hash
     * AND e2.identity_id <> :identity AND e2.result = 'FOUND' AND e2.candidate_id IS NULL
     * AND e2.evaluation_id > :afterEvaluationId. Porządek po id ocen, nie po czasie (I14).
     */
    public function hasForeignDiscoveryAfter(string $documentHash, int $identityId, int $afterEvaluationId): bool;
}
