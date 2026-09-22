<?php
declare(strict_types=1);

require_once __DIR__ . '/PdfEvidenceSource.php';
require_once __DIR__ . '/PdfEvidenceAcquirer.php';
require_once __DIR__ . '/../IdentityCandidateRules.php';

/**
 * Orkiestrator batcha katalogowego — DRY-RUN, deterministyczny, izolowany per produkt,
 * BEZ zapisu do bazy/API. Liczy, jaki byłby wynik pozyskiwania evidence dla zbioru produktów,
 * i raportuje outcome per produkt + zbiorcze liczniki. NIE akceptuje, NIE zapisuje, NIE decyduje,
 * NIE ocenia „eligibility" (AutoAcceptPolicy nie istnieje; review R2 — poprzednia etykieta
 * ELIGIBLE_ACCEPT była de facto proto-policy „dowolny FOUND" i została usunięta).
 *
 * OUTCOME (pierwszoklasowe REVIEW/UNKNOWN — brak dowodu != MPN, brak cichej akceptacji):
 *   PDF_EXACT_FOUND : DOKŁADNIE JEDEN różny candidate_key ma evidence FOUND/FOR (MATCH_EXACT) w >=1
 *                     dokumencie. To FAKT TEKSTOWY („ten ciąg występuje jako bounded w dokumencie"),
 *                     nie ocena, że kandydat jest MPN ani że nadaje się do akceptacji. Który klucz
 *                     i z jakich źródeł — zawsze w `found_keys` (operator widzi np. `name_token:IP65`).
 *   REVIEW          : są kandydaci PROPOSED, ale brak dowodu FOUND (albo tylko REFUSE / NOT_FOUND /
 *                     UNAVAILABLE), ALBO FOUND dla >1 RÓŻNYCH kluczy (niejednoznaczność — TARGET
 *                     docs/00: „wiele wariantów bez jednoznacznego wyboru" nie rozstrzyga; nie
 *                     wybieramy „lepszego" klucza).
 *   UNKNOWN         : brak jakiegokolwiek kandydata PROPOSED (wszyscy odrzuceni lub brak).
 *   ERROR           : wyjątek przy tym produkcie — IZOLOWANY, batch leci dalej.
 * NO_MPN NIE jest emitowane automatycznie: to decyzja operatora, nie batcha.
 *
 * IDEMPOTENCJA/RESUMABILITY: run() jest czystą funkcją wejść (produkty + provider kandydatów +
 * source + zegar). Ten sam input -> ten sam output; ponowne uruchomienie nic nie psuje.
 * Wynik posortowany po product_id (determinizm niezależny od kolejności wejścia); found_keys
 * posortowane leksykalnie.
 */
final class IdentityBatchRunner
{
    public const OUTCOME_PDF_EXACT_FOUND = 'PDF_EXACT_FOUND';
    public const OUTCOME_REVIEW = 'REVIEW';
    public const OUTCOME_UNKNOWN = 'UNKNOWN';
    public const OUTCOME_ERROR = 'ERROR';

    /**
     * @param array<int, array<string, mixed>> $products     wiersze produktów (co najmniej id)
     * @param PdfEvidenceSource                 $source       szew I/O (fake w testach)
     * @param callable(array<string,mixed>): array<int, array<string,mixed>> $candidatesOf
     *        zwraca kandydatów dla produktu (domyślnie adapter+extractor; wstrzykiwalne w testach)
     * @param string                            $checkedAt    zegar wstrzykiwany 'Y-m-d H:i:s'
     * @return array{results: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    public static function run(array $products, PdfEvidenceSource $source, callable $candidatesOf, string $checkedAt): array
    {
        $results = [];
        foreach ($products as $product) {
            $results[] = self::runOne($product, $source, $candidatesOf, $checkedAt);
        }

        usort($results, static fn(array $a, array $b): int => ($a['product_id'] <=> $b['product_id']));

        $summary = [
            self::OUTCOME_PDF_EXACT_FOUND => 0,
            self::OUTCOME_REVIEW => 0,
            self::OUTCOME_UNKNOWN => 0,
            self::OUTCOME_ERROR => 0,
            'total' => count($results),
        ];
        foreach ($results as $r) {
            $summary[$r['outcome']] = ($summary[$r['outcome']] ?? 0) + 1;
        }

        return ['results' => $results, 'summary' => $summary];
    }

    /**
     * @param array<string, mixed> $product
     * @param callable(array<string,mixed>): array<int, array<string,mixed>> $candidatesOf
     * @return array<string, mixed>
     */
    private static function runOne(array $product, PdfEvidenceSource $source, callable $candidatesOf, string $checkedAt): array
    {
        $productId = (int) ($product['id'] ?? 0);
        $shoperRef = $product['shoper_product_id'] ?? null;
        try {
            $candidates = $candidatesOf($product);
            $proposed = 0;
            foreach ($candidates as $c) {
                // ta sama reguła co matcher: brak rejection_reason w wierszu nie znaczy „PROPOSED" —
                // liczy się hardRejection z klucza (N6)
                $rej = $c['rejection_reason'] ?? IdentityCandidateRules::hardRejection((string) ($c['candidate_key'] ?? ''));
                if ($rej === null) {
                    $proposed++;
                }
            }
            $evidence = PdfEvidenceAcquirer::acquire($product, $candidates, $source, $checkedAt);
            $found = 0;
            $refused = 0;
            $attempts = 0;
            $foundKeys = [];   // "source:key" (unikalne)
            $distinctKeys = []; // candidate_key (unikalne, niezależnie od źródła)
            foreach ($evidence as $e) {
                $ref = $e['candidate_ref'] ?? null;
                if ($ref === null) {
                    $attempts++;
                    continue;
                }
                if (($e['result'] ?? null) === 'FOUND' && ($e['polarity'] ?? null) === 'FOR') {
                    $found++;
                    $foundKeys[$ref['candidate_source'] . ':' . $ref['candidate_key']] = true;
                    $distinctKeys[$ref['candidate_key']] = true;
                } elseif (($e['match_kind'] ?? null) === 'REFUSE') {
                    $refused++;
                }
            }
            $foundKeyList = array_keys($foundKeys);
            sort($foundKeyList, SORT_STRING);

            if (count($distinctKeys) === 1) {
                $outcome = self::OUTCOME_PDF_EXACT_FOUND;
            } elseif ($proposed > 0) {
                $outcome = self::OUTCOME_REVIEW; // brak FOUND albo FOUND dla >1 różnych kluczy (niejednoznaczne)
            } else {
                $outcome = self::OUTCOME_UNKNOWN;
            }

            return [
                'product_id' => $productId,
                'shoper_product_id' => $shoperRef,
                'outcome' => $outcome,
                'candidate_count' => count($candidates),
                'proposed_count' => $proposed,
                'evidence_total' => count($evidence),
                'evidence_found' => $found,
                'evidence_refused' => $refused,
                'document_attempts' => $attempts,
                'found_keys' => $foundKeyList,
                'distinct_found_keys' => count($distinctKeys),
                'error' => null,
            ];
        } catch (\Throwable $e) {
            // Izolacja: jeden produkt nie psuje batcha. Bez wycieku szczegółów (klasa + plik:linia).
            return [
                'product_id' => $productId,
                'shoper_product_id' => $shoperRef,
                'outcome' => self::OUTCOME_ERROR,
                'candidate_count' => 0,
                'proposed_count' => 0,
                'evidence_total' => 0,
                'evidence_found' => 0,
                'evidence_refused' => 0,
                'document_attempts' => 0,
                'found_keys' => [],
                'distinct_found_keys' => 0,
                'error' => get_class($e) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(),
            ];
        }
    }
}
