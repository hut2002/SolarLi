<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityProfile.php';
require_once __DIR__ . '/IdentityQueueClass.php';
require_once __DIR__ . '/IdentityInvariantException.php';
require_once __DIR__ . '/evidence/PdfEvidenceSource.php';
require_once __DIR__ . '/evidence/PdfEvidenceAcquirer.php';
require_once __DIR__ . '/evidence/IdentitySourceHaltedException.php';
require_once __DIR__ . '/evidence/DocumentFetchOutcome.php';

/**
 * GENERYCZNY procesor JEDNEGO produktu: profil -> kandydaci -> źródła evidence (w kolejności profilu) -> klasyfikacja
 * -> wejście publishera. Zero DB, zero decyzji, zero akceptacji, zero AI. Nie zna dostawcy, kategorii ani branży —
 * całą specyfikę podaje IdentityProfile.
 *
 * WYNIK:
 *   PUBLISH  kandydaci + evidence + classification (IdentityQueueClass::toEvaluation) — gotowe dla
 *            SqlIdentityEvaluationPublisher (result_status liczy publisher: REVIEW | UNKNOWN; nigdy ACCEPTED).
 *   RETRY    BŁĄD PRZEJŚCIOWY (źródło zatrzymane, sieć, timeout, 429/WAF/403/503, 5xx, pdftotext niedostępny —
 *            DocumentFetchOutcome): NIC nie jest publikowane — produkt zostaje NEW/PENDING i wraca w kolejnym
 *            przebiegu. Brak evidence z powodu chwilowej niedostępności NIGDY nie staje się oceną REVIEW/UNKNOWN
 *            (inaczej wypadłby z NEW na zawsze).
 *   SKIP     produkt nie jest `present` (ocena WITHDRAWN poza zakresem publishera).
 *
 * KOLEJNOŚĆ ŹRÓDEŁ (PDF-first): źródła odpytywane po kolei; pierwsze, którego WŁASNE evidence daje dokładnie jeden
 * klucz FOUND/FOR/MATCH_EXACT, rozstrzyga — kolejnych się nie odpytuje (reguła wystarczalności docs/00). Evidence
 * wszystkich odpytanych źródeł jest publikowane (operator widzi komplet prób).
 *
 * BŁĄD STAŁY (publikacja z próbą w evidence): dokument bez tekstu po poprawnym pobraniu i ekstrakcji (skan), nie-PDF,
 * za duży, redirect, 4xx inne niż 403/429, niezgodny rozmiar, host spoza allowlisty; producent spoza rejestru, brak
 * dokumentu, kod nieznaleziony — to NIE jest powód do retry.
 */
final class IdentityProductProcessor
{
    public const OUTCOME_PUBLISH = 'PUBLISH';
    public const OUTCOME_RETRY = 'RETRY';
    public const OUTCOME_SKIP = 'SKIP';

    public function __construct(private readonly IdentityProfile $profile)
    {
    }

    /**
     * @param array<string, mixed> $productRow wiersz products
     * @return array<string, mixed> {outcome, product_id, reason?, input?, candidates?, evidence?, classification?, class?, resolved?, docs}
     */
    public function process(array $productRow, string $checkedAt): array
    {
        $input = $this->profile->identityInput($productRow);
        $productId = (int) $input['product_id'];
        if ($input['availability'] !== 'present') {
            return ['outcome' => self::OUTCOME_SKIP, 'product_id' => $productId, 'reason' => 'NOT_PRESENT', 'docs' => []];
        }
        $plan = $this->profile->plan($productRow, $input);
        foreach (['candidates', 'search_candidates', 'search', 'source_product', 'facts'] as $k) {
            if (!array_key_exists($k, $plan)) {
                throw new IdentityInvariantException("IdentityProductProcessor: plan profilu bez klucza '{$k}'");
            }
        }

        $evidence = [];
        $resolved = null;
        $docStats = [];
        if ($plan['search'] === true) {
            foreach ($this->profile->evidenceSources() as $source) {
                $recorder = self::recorder($source);
                try {
                    $rows = PdfEvidenceAcquirer::acquire($plan['source_product'], $plan['search_candidates'], $recorder, $checkedAt);
                } catch (IdentitySourceHaltedException $e) {
                    return self::retry($productId, 'SOURCE_HALTED', $docStats);
                }
                foreach ($recorder->docs as $d) {
                    $status = DocumentFetchOutcome::label($d);
                    $docStats[$status] = ($docStats[$status] ?? 0) + 1;
                    if (DocumentFetchOutcome::isTransient($d)) {
                        return self::retry($productId, 'DOCUMENT_' . $status, $docStats);
                    }
                }
                $evidence = array_merge($evidence, $rows);
                $resolved = self::resolved($rows);
                if ($resolved !== null) {
                    break;
                }
            }
        }

        $cls = $this->profile->classify($plan['facts'], $resolved);
        $classification = IdentityQueueClass::toEvaluation((string) $cls['class'], $cls['action'] ?? null);
        // VERIFIED wyłącznie z rozstrzygającym evidence (i odwrotnie: rozstrzygnięty klucz = VERIFIED) — spójność profilu
        if (($cls['class'] === IdentityQueueClass::VERIFIED) !== ($resolved !== null)) {
            throw new IdentityInvariantException('IdentityProductProcessor: klasa VERIFIED niezgodna z evidence rozstrzygającym');
        }
        ksort($docStats);

        return [
            'outcome' => self::OUTCOME_PUBLISH,
            'product_id' => $productId,
            'input' => $input,
            'candidates' => $plan['candidates'],
            'evidence' => $evidence,
            'classification' => $classification,
            'class' => (string) $cls['class'],
            'resolved' => $resolved,
            'docs' => $docStats,
        ];
    }

    /**
     * Dokument z pustym tekstem z powodu chwilowej niedostępności (delegacja do warstwy evidence).
     *
     * @param array<string, mixed> $doc
     */
    public static function isTransient(array $doc): bool
    {
        return DocumentFetchOutcome::isTransient($doc);
    }

    /**
     * Evidence rozstrzygające jednego źródła: dokładnie JEDEN różny candidate_key z FOUND/FOR/MATCH_EXACT
     * (ta sama reguła co IdentityBatchRunner PDF_EXACT_FOUND; >1 klucz = niejednoznaczne = brak rozstrzygnięcia).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array{candidate_key: string, code: string, source_type: string, is_official_source: ?int}|null
     */
    private static function resolved(array $rows): ?array
    {
        $byKey = [];
        foreach ($rows as $e) {
            $ref = $e['candidate_ref'] ?? null;
            if (!is_array($ref) || ($e['result'] ?? null) !== 'FOUND' || ($e['polarity'] ?? null) !== 'FOR'
                || ($e['match_kind'] ?? null) !== 'MATCH_EXACT') {
                continue;
            }
            $byKey[(string) $ref['candidate_key']] ??= $e;
        }
        if (count($byKey) !== 1) {
            return null;
        }
        $key = (string) array_key_first($byKey);
        $e = $byKey[$key];
        $official = $e['is_official_source'] ?? null;

        return ['candidate_key' => $key, 'code' => (string) ($e['extracted_string'] ?? $key), 'source_type' => (string) $e['source_type'],
            'is_official_source' => $official === null ? null : (int) $official];
    }

    /** @param array<string, int> $docStats */
    private static function retry(int $productId, string $reason, array $docStats): array
    {
        ksort($docStats);

        return ['outcome' => self::OUTCOME_RETRY, 'product_id' => $productId, 'reason' => $reason, 'docs' => $docStats];
    }

    /** Źródło nagrywające zwrócone dokumenty (statusy do klasyfikacji błędu); deleguje bez zmian. */
    private static function recorder(PdfEvidenceSource $inner): object
    {
        return new class ($inner) implements PdfEvidenceSource {
            /** @var array<int, array<string, mixed>> */
            public array $docs = [];

            public function __construct(private readonly PdfEvidenceSource $inner)
            {
            }

            public function documentsFor(array $product): array
            {
                $docs = $this->inner->documentsFor($product);
                foreach ($docs as $d) {
                    $this->docs[] = $d;
                }

                return $docs;
            }
        };
    }
}
