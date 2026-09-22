<?php
declare(strict_types=1);

require_once __DIR__ . '/PdfEvidenceSource.php';
require_once __DIR__ . '/PdfCodeMatcher.php';
require_once __DIR__ . '/PdfEvidenceBuilder.php';
require_once __DIR__ . '/PdfTextNormalizer.php';

/**
 * Czysta kompozycja: (produkt + kandydaci + PdfEvidenceSource) -> lista wierszy evidence
 * w kontrakcie publishera. Zero DB / sieci / zegara własnego (checked_at wstrzykiwany).
 * Deterministyczne: dokument normalizowany RAZ, kandydaci w podanej kolejności,
 * dokumenty w kolejności ze source (duplikaty po (source_type, hash|url) pomijane — pierwszy wygrywa,
 * bo publisher ma UNIQUE dedup_key per ocena i drugi identyczny dokument wywróciłby całą publikację).
 *
 * POLITYKA emisji (fail-closed, bez szumu; review R3):
 *   per kandydat:
 *     - MATCH_EXACT        -> evidence FOUND/FOR z candidate_ref (kandydat ma dowód tekstowy — NIE akceptacja),
 *     - REFUSE(accessory)  -> evidence REFUSE z candidate_ref (blokuje AUTO, kieruje do REVIEW),
 *     - NO_MATCH / REFUSE(hard/weak) -> BRAK evidence kandydata (brak dowodu != dowód przeciw;
 *                             polarity AGAINST nie jest tu nigdy emitowane).
 *   per dokument (ślad „sprawdzono", candidate_ref = NULL = search_attempts w widoku kolejki):
 *     - tekst pusty po normalizacji -> UNAVAILABLE (skan / ekstrakcja pusta — to NIE „nie znaleziono"),
 *     - tekst jest, ale żaden kandydat nie dał FOUND ani REFUSE -> NOT_FOUND,
 *     - w pozostałych przypadkach wiersze kandydatów są śladem dokumentu (bez dodatkowego wiersza).
 *
 * Ten moduł NICZEGO nie akceptuje ani nie zapisuje. Zwrócone evidence trafia do
 * SqlIdentityEvaluationPublisher (osobno, pod bramką), który waliduje je fail-closed.
 */
final class PdfEvidenceAcquirer
{
    /**
     * @param array<string, mixed>              $product
     * @param array<int, array<string, mixed>>  $candidates wynik IdentityCandidateExtractor::extract
     * @param string                            $checkedAt  zegar wstrzykiwany 'Y-m-d H:i:s'
     * @return array<int, array<string, mixed>> wiersze evidence (kontrakt publishera)
     */
    public static function acquire(array $product, array $candidates, PdfEvidenceSource $source, string $checkedAt): array
    {
        $docs = $source->documentsFor($product);
        $evidence = [];
        $seenDocs = [];
        foreach ($docs as $doc) {
            $sourceType = (string) ($doc['source_type'] ?? '');
            $hash = $doc['document_hash'] ?? null;
            $url = $doc['source_url'] ?? null;
            $dedup = $sourceType . '|' . (string) ($hash ?? $url ?? '');
            if (isset($seenDocs[$dedup])) {
                continue; // ten sam dokument drugi raz (dwa załączniki o tym samym hashu) — pierwszy wygrywa
            }
            $seenDocs[$dedup] = true;

            $provBase = [
                'source_type' => $sourceType,
                'source_url' => $url,
                'final_url' => $doc['final_url'] ?? null,
                'document_hash' => $hash,
                'is_official_source' => $doc['is_official_source'] ?? null,
                'extraction_method' => $doc['extraction_method'] ?? PdfEvidenceBuilder::DEFAULT_EXTRACTION_METHOD,
                'checked_at' => $checkedAt,
            ];

            $normText = PdfTextNormalizer::normalizeForSearch((string) ($doc['text'] ?? ''));
            if ($normText === '') {
                $evidence[] = PdfEvidenceBuilder::buildAttempt($provBase, 'UNAVAILABLE');
                continue;
            }

            $emittedForDoc = 0;
            foreach ($candidates as $candidate) {
                $match = PdfCodeMatcher::matchNormalized($normText, $candidate);
                $row = PdfEvidenceBuilder::build($match, $candidate, $provBase);
                if ($row === null) {
                    continue; // NO_MATCH / hard-rejected / weak -> brak evidence kandydata
                }
                $evidence[] = $row;
                $emittedForDoc++;
            }
            if ($emittedForDoc === 0) {
                $evidence[] = PdfEvidenceBuilder::buildAttempt($provBase, 'NOT_FOUND');
            }
        }

        return $evidence;
    }
}
