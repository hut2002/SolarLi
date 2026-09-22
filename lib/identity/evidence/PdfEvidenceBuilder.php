<?php
declare(strict_types=1);

require_once __DIR__ . '/PdfCodeMatcher.php';
require_once __DIR__ . '/../IdentityRulesVersion.php';

/**
 * Buduje JEDEN wiersz evidence w DOKŁADNYM kontrakcie wejściowym
 * SqlIdentityEvaluationPublisher::validateEvidence z wyniku PdfCodeMatcher + provenance
 * dokumentu. Czysta funkcja (zegar wstrzykiwany jako checked_at): ten sam input -> ten sam output.
 *
 * NIE akceptuje, NIE decyduje, NIE liczy tieru „na siłę": tier to jawna, deterministyczna
 * POLITYKA ZAUFANIA po źródle (patrz TIER_BY_SOURCE) — DZIŚ nie zamrożona w canonical docs,
 * więc oznaczona jako PROPOSED i podlega review. Publisher i tak waliduje wynik fail-closed.
 *
 * MAPOWANIE match_kind -> evidence:
 *   MATCH_EXACT  -> result FOUND,     match_kind MATCH_EXACT, polarity FOR,  tier wg źródła,
 *                   extracted_string = dopasowany ciąg, note = deterministyczny opis (N wystąpień,
 *                   metoda ekstrakcji). variant_match_basis = NULL — ZAWSZE (review R5): canonical
 *                   (IdentityCandidateRules §7.5) definiuje basis jako pochodzący Z PÓL PRODUKTU
 *                   (power_w / capacity / cross_section); „ciąg występuje w dokumencie" NIE jest basis
 *                   wariantu, tylko tautologią, którą §7.5 świadomie blokuje. Basis może dołożyć
 *                   wyłącznie osobna, zamrożona reguła porównująca pola produktu — nie ta warstwa.
 *   NO_MATCH     -> null (review R3): brak evidence per kandydat. Nieobecność ciągu w jednym
 *                   dokumencie NIE jest polarity AGAINST (semantyka AGAINST nie jest zamrożona, a pusty
 *                   tekst ze skanu dawałby AGAINST dla prawdziwego kodu). Ślad „dokument sprawdzony,
 *                   nic nie znaleziono" zapisuje PdfEvidenceAcquirer jako wiersz BEZ candidate_ref
 *                   (search_attempts w v_identity_review_queue), nie jako evidence kandydata.
 *   REFUSE(accessory) -> result NOT_FOUND, match_kind REFUSE, polarity NULL,  tier NULL, note
 *   REFUSE(hard/weak)  -> null (kandydat już odrzucony regułami; nie produkujemy szumu evidence)
 */
final class PdfEvidenceBuilder
{
    /**
     * Politykę tieru trzymamy w JEDNYM miejscu; PROPOSED (nie frozen) — do potwierdzenia w review.
     * Tier opisuje ZAUFANIE DO ŹRÓDŁA, nie jakość dopasowania (FOUND dla tokenu generycznego
     * w datasheecie producenta też dostanie 'A'). is_official_source nie wpływa dziś na tier (N5).
     */
    private const TIER_BY_SOURCE = [
        'manufacturer_datasheet' => 'A',
        'manufacturer_site' => 'A',
        'supplier_attachment' => 'B',
        'supplier_page' => 'B',
        'distributor_site' => 'C',
        'allegro_public' => 'D',
        'allegro_api_catalog' => 'D',
    ];

    private const EXTRACTED_MAX = 255;
    private const NOTE_MAX = 255;
    private const METHOD_MAX = 40;

    /** Domyślna metoda ekstrakcji, gdy źródło jej nie podało (PdfEvidenceSource powinien podawać własną). */
    public const DEFAULT_EXTRACTION_METHOD = 'pdftotext+bounded';

    /**
     * @param array<string, mixed> $match      wynik PdfCodeMatcher::match (match_kind, found, occurrences, extracted_string, refused_reason)
     * @param array<string, mixed> $candidate  kandydat (candidate_source, candidate_key)
     * @param array<string, mixed> $provenance {source_type, source_url?, final_url?, document_hash?,
     *                                          is_official_source?, extraction_method?, checked_at, note?}
     * @return array<string, mixed>|null  wiersz evidence (kontrakt publishera) albo null (brak evidence)
     */
    public static function build(array $match, array $candidate, array $provenance): ?array
    {
        $kind = (string) ($match['match_kind'] ?? '');

        // NO_MATCH: brak evidence per kandydat (R3) — ślad dokumentu zapisuje acquirer bez candidate_ref.
        if ($kind === PdfCodeMatcher::NO_MATCH) {
            return null;
        }
        // Twardo odrzucony / słaby kandydat: brak evidence (odrzucenie żyje na kandydacie).
        if ($kind === PdfCodeMatcher::REFUSE) {
            $reason = $match['refused_reason'] ?? null;
            if ($reason !== PdfCodeMatcher::REFUSE_ACCESSORY_CONTEXT_ONLY) {
                return null;
            }
        } elseif ($kind !== PdfCodeMatcher::MATCH_EXACT) {
            throw new \InvalidArgumentException('PdfEvidenceBuilder: nieznany match_kind "' . $kind . '"');
        }

        $row = self::baseRow($provenance);
        $row['candidate_ref'] = [
            'candidate_source' => (string) ($candidate['candidate_source'] ?? ''),
            'candidate_key' => (string) ($candidate['candidate_key'] ?? ''),
        ];

        if ($kind === PdfCodeMatcher::MATCH_EXACT) {
            $occ = (int) ($match['occurrences'] ?? 0);
            $row['result'] = 'FOUND';
            $row['match_kind'] = 'MATCH_EXACT';
            $row['polarity'] = 'FOR';
            $row['tier'] = self::TIER_BY_SOURCE[$row['source_type']] ?? 'E';
            $row['extracted_string'] = self::cap((string) ($match['extracted_string'] ?? $row['candidate_ref']['candidate_key']), self::EXTRACTED_MAX);
            // R5: basis wariantu NIE pochodzi z obecności ciągu w dokumencie — zawsze NULL w tej warstwie.
            $row['variant_match_basis'] = null;
            $row['note'] = self::cap(
                self::withProvenanceNote('exact bounded string match; wystapien=' . $occ . '; ekstrakcja=' . $row['extraction_method'], $provenance),
                self::NOTE_MAX
            );

            return $row;
        }

        // REFUSE accessory-context-only
        $row['result'] = 'NOT_FOUND';
        $row['match_kind'] = 'REFUSE';
        $row['polarity'] = null;
        $row['tier'] = null;
        $row['extracted_string'] = null;
        $row['variant_match_basis'] = null;
        $row['note'] = self::cap(
            self::withProvenanceNote('odrzucone: wystapienia wylacznie w kontekscie akcesorium/kompatybilnosci', $provenance),
            self::NOTE_MAX
        );

        return $row;
    }

    /**
     * Wiersz „próba na dokumencie" BEZ kandydata (search_attempts w v_identity_review_queue, kontrakt
     * publishera: candidate_ref = null <=> match_kind = null, polarity = null, tier = null):
     *   result NOT_FOUND    — dokument miał tekst, żaden kandydat nie dał FOUND ani REFUSE,
     *   result UNAVAILABLE  — dokument bez tekstu (skan / nieudana ekstrakcja): NIE jest to „nie znaleziono".
     *
     * @param array<string, mixed> $provenance jak w build()
     * @return array<string, mixed>
     */
    public static function buildAttempt(array $provenance, string $result): array
    {
        if ($result !== 'NOT_FOUND' && $result !== 'UNAVAILABLE') {
            throw new \InvalidArgumentException('PdfEvidenceBuilder::buildAttempt: result musi być NOT_FOUND albo UNAVAILABLE');
        }
        $row = self::baseRow($provenance);
        $row['candidate_ref'] = null;
        $row['result'] = $result;
        $row['match_kind'] = null;
        $row['polarity'] = null;
        $row['tier'] = null;
        $row['extracted_string'] = null;
        $row['variant_match_basis'] = null;
        $row['note'] = self::cap(self::withProvenanceNote(
            $result === 'UNAVAILABLE'
                ? 'dokument bez tekstu do przeszukania (skan / ekstrakcja pusta)'
                : 'dokument przeszukany; zaden kandydat nie wystapil jako bounded ciag',
            $provenance
        ), self::NOTE_MAX);

        return $row;
    }

    /**
     * Wspólna część wiersza z provenance (walidacja wejścia + pola źródła).
     * @param array<string, mixed> $provenance
     * @return array<string, mixed>
     */
    private static function baseRow(array $provenance): array
    {
        $sourceType = (string) ($provenance['source_type'] ?? '');
        if ($sourceType === '') {
            throw new \InvalidArgumentException('PdfEvidenceBuilder: provenance.source_type wymagane');
        }
        $checkedAt = $provenance['checked_at'] ?? null;
        if (!is_string($checkedAt) || $checkedAt === '') {
            throw new \InvalidArgumentException('PdfEvidenceBuilder: provenance.checked_at (string) wymagane (zegar wstrzykiwany)');
        }
        if (($provenance['source_url'] ?? null) === null && ($provenance['document_hash'] ?? null) === null) {
            throw new \InvalidArgumentException('PdfEvidenceBuilder: provenance wymaga source_url albo document_hash (dedup_key)');
        }
        $method = $provenance['extraction_method'] ?? null;
        if (!is_string($method) || $method === '') {
            $method = self::DEFAULT_EXTRACTION_METHOD;
        }

        return [
            'source_type' => $sourceType,
            'source_url' => $provenance['source_url'] ?? null,
            'final_url' => $provenance['final_url'] ?? null,
            'document_hash' => $provenance['document_hash'] ?? null,
            'is_official_source' => self::officialFlag($provenance),
            'extraction_method' => self::cap($method, self::METHOD_MAX),
            'trust_rule_version' => IdentityRulesVersion::trustRuleVersion(),
            'attempt_count' => 1,
            'checked_at' => $checkedAt,
        ];
    }

    /** @param array<string, mixed> $provenance */
    private static function withProvenanceNote(string $generated, array $provenance): string
    {
        $extra = $provenance['note'] ?? null;
        if (!is_string($extra) || trim($extra) === '') {
            return $generated;
        }

        return $generated . '; ' . trim($extra);
    }

    /** @param array<string, mixed> $provenance */
    private static function officialFlag(array $provenance): ?int
    {
        if (!array_key_exists('is_official_source', $provenance) || $provenance['is_official_source'] === null) {
            return null;
        }

        return $provenance['is_official_source'] ? 1 : 0;
    }

    private static function cap(string $s, int $max): string
    {
        return mb_strlen($s, 'UTF-8') > $max ? mb_substr($s, 0, $max, 'UTF-8') : $s;
    }
}
