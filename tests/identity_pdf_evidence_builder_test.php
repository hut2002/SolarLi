<?php
declare(strict_types=1);
/**
 * Testy PdfEvidenceBuilder — mapowanie wyniku PdfCodeMatcher na kontrakt evidence publishera.
 * Uruchomienie:  php -d extension=intl tests/identity_pdf_evidence_builder_test.php
 * ZERO DB / sieci. checked_at wstrzykiwany (determinizm).
 */

require_once __DIR__ . '/../lib/identity/evidence/PdfEvidenceBuilder.php';

$zaliczone = 0;
$bledy = [];
function sprawdz(string $n, bool $w, string $s = ''): void
{
    global $zaliczone, $bledy;
    if ($w) { $zaliczone++; echo "  PASS  {$n}\n"; }
    else { $bledy[] = $n; echo "  FAIL  {$n}" . ($s !== '' ? " — {$s}" : '') . "\n"; }
}
function rzuca(callable $f): bool { try { $f(); return false; } catch (\Throwable $e) { return true; } }

$cand = ['candidate_source' => 'local_sku', 'candidate_key' => 'SUN-12K-SG05LP3-EU-SM2'];
$hash = str_repeat('a', 64);
$prov = fn(string $st, array $o = []) => $o + [
    'source_type' => $st, 'source_url' => 'https://example.test/d.pdf', 'document_hash' => $hash,
    'is_official_source' => 1, 'extraction_method' => 'pdftotext+bounded', 'checked_at' => '2026-09-22 03:00:00',
];
$exact = ['match_kind' => 'MATCH_EXACT', 'found' => true, 'occurrences' => 2, 'extracted_string' => 'SUN-12K-SG05LP3-EU-SM2', 'refused_reason' => null];
$nomatch = ['match_kind' => 'NO_MATCH', 'found' => false, 'occurrences' => 0, 'extracted_string' => null, 'refused_reason' => null];
$refAcc = ['match_kind' => 'REFUSE', 'found' => false, 'occurrences' => 1, 'extracted_string' => 'X', 'refused_reason' => 'ACCESSORY_CONTEXT_ONLY'];
$refHard = ['match_kind' => 'REFUSE', 'found' => false, 'occurrences' => 0, 'extracted_string' => null, 'refused_reason' => 'HARD_REJECTED'];

// MATCH_EXACT + manufacturer_datasheet -> tier A
$e = PdfEvidenceBuilder::build($exact, $cand, $prov('manufacturer_datasheet'));
sprawdz('exact datasheet: result FOUND', $e['result'] === 'FOUND');
sprawdz('exact datasheet: match_kind MATCH_EXACT', $e['match_kind'] === 'MATCH_EXACT');
sprawdz('exact datasheet: polarity FOR', $e['polarity'] === 'FOR');
sprawdz('exact datasheet: tier A', $e['tier'] === 'A', (string) $e['tier']);
sprawdz('exact datasheet: candidate_ref', $e['candidate_ref']['candidate_source'] === 'local_sku' && $e['candidate_ref']['candidate_key'] === 'SUN-12K-SG05LP3-EU-SM2');
// R5: basis wariantu NIGDY nie pochodzi z obecności ciągu w dokumencie (§7.5 anty-tautologia)
sprawdz('exact datasheet: variant_match_basis is NULL (R5)', array_key_exists('variant_match_basis', $e) && $e['variant_match_basis'] === null, var_export($e['variant_match_basis'] ?? 'missing', true));
sprawdz('exact datasheet: note carries occurrences + method', is_string($e['note']) && str_contains($e['note'], 'wystapien=2') && str_contains($e['note'], 'pdftotext+bounded'), (string) $e['note']);
sprawdz('exact datasheet: extracted_string set', $e['extracted_string'] === 'SUN-12K-SG05LP3-EU-SM2');
sprawdz('exact datasheet: extraction_method from provenance', $e['extraction_method'] === 'pdftotext+bounded');
sprawdz('exact datasheet: checked_at injected', $e['checked_at'] === '2026-09-22 03:00:00');
sprawdz('exact datasheet: attempt_count 1', $e['attempt_count'] === 1);
sprawdz('exact datasheet: is_official 1', $e['is_official_source'] === 1);
sprawdz('exact datasheet: trust_rule_version set', is_string($e['trust_rule_version']) && $e['trust_rule_version'] !== '');
sprawdz('exact datasheet: document_hash 64hex lower', preg_match('/^[0-9a-f]{64}$/', (string) $e['document_hash']) === 1);

// MATCH_EXACT + supplier_attachment -> tier B
$e2 = PdfEvidenceBuilder::build($exact, $cand, $prov('supplier_attachment', ['is_official_source' => 0]));
sprawdz('exact supplier_attachment: tier B', $e2['tier'] === 'B', (string) $e2['tier']);
sprawdz('exact supplier_attachment: is_official 0', $e2['is_official_source'] === 0);

// NO_MATCH -> null (R3): nieobecność w jednym dokumencie nie jest evidence kandydata, nigdy AGAINST
sprawdz('no_match: null (no per-candidate evidence, R3)', PdfEvidenceBuilder::build($nomatch, $cand, $prov('manufacturer_datasheet')) === null);

// REFUSE accessory -> evidence REFUSE
$e4 = PdfEvidenceBuilder::build($refAcc, $cand, $prov('distributor_site'));
sprawdz('refuse accessory: match_kind REFUSE', $e4['match_kind'] === 'REFUSE');
sprawdz('refuse accessory: result NOT_FOUND', $e4['result'] === 'NOT_FOUND');
sprawdz('refuse accessory: polarity null', $e4['polarity'] === null);
sprawdz('refuse accessory: tier null', $e4['tier'] === null);
sprawdz('refuse accessory: basis null, extracted null', $e4['variant_match_basis'] === null && $e4['extracted_string'] === null);
sprawdz('refuse accessory: candidate_ref present', $e4['candidate_ref']['candidate_key'] === 'SUN-12K-SG05LP3-EU-SM2');

// REFUSE hard/weak -> null (brak evidence)
sprawdz('refuse hard: null', PdfEvidenceBuilder::build($refHard, $cand, $prov('manufacturer_datasheet')) === null);
$refWeak = ['match_kind' => 'REFUSE', 'found' => false, 'occurrences' => 0, 'extracted_string' => null, 'refused_reason' => 'WEAK_CANDIDATE'];
sprawdz('refuse weak: null', PdfEvidenceBuilder::build($refWeak, $cand, $prov('manufacturer_datasheet')) === null);

// nieznany match_kind -> wyjątek (fail-closed), nie cichy wiersz
sprawdz('unknown match_kind throws', rzuca(fn() => PdfEvidenceBuilder::build(['match_kind' => 'MATCH_FAMILY'], $cand, $prov('manufacturer_datasheet'))));

// provenance.note doklejany do note wygenerowanego, cap 255
$e5 = PdfEvidenceBuilder::build($exact, $cand, $prov('manufacturer_datasheet', ['note' => 'strona 3']));
sprawdz('note: provenance note appended', is_string($e5['note']) && str_ends_with($e5['note'], '; strona 3'), (string) $e5['note']);
$e6 = PdfEvidenceBuilder::build($exact, $cand, $prov('manufacturer_datasheet', ['note' => str_repeat('n', 400)]));
sprawdz('note: capped to 255', mb_strlen((string) $e6['note'], 'UTF-8') === 255);

// extraction_method: z provenance, cap 40, default gdy brak/pusty
$e7 = PdfEvidenceBuilder::build($exact, $cand, $prov('manufacturer_datasheet', ['extraction_method' => str_repeat('m', 60)]));
sprawdz('extraction_method capped to 40', mb_strlen($e7['extraction_method'], 'UTF-8') === 40);
$e8 = PdfEvidenceBuilder::build($exact, $cand, $prov('manufacturer_datasheet', ['extraction_method' => '']));
sprawdz('extraction_method empty -> default', $e8['extraction_method'] === PdfEvidenceBuilder::DEFAULT_EXTRACTION_METHOD);

// nieznany source_type -> tier E (publisher i tak odrzuci source_type spoza enum)
$e9 = PdfEvidenceBuilder::build($exact, $cand, $prov('supplier_feed'));
sprawdz('unmapped source_type -> tier E', $e9['tier'] === 'E');

// is_official_source: null -> null; truthy -> 1; falsy -> 0
sprawdz('official null passthrough', PdfEvidenceBuilder::build($exact, $cand, $prov('manufacturer_datasheet', ['is_official_source' => null]))['is_official_source'] === null);
sprawdz('official "1" -> 1', PdfEvidenceBuilder::build($exact, $cand, $prov('manufacturer_datasheet', ['is_official_source' => '1']))['is_official_source'] === 1);

// --- buildAttempt (ślad dokumentu bez kandydata; search_attempts) ---
$a1 = PdfEvidenceBuilder::buildAttempt($prov('supplier_attachment'), 'NOT_FOUND');
sprawdz('attempt NOT_FOUND: candidate_ref null', array_key_exists('candidate_ref', $a1) && $a1['candidate_ref'] === null);
sprawdz('attempt NOT_FOUND: match_kind/polarity/tier null', $a1['match_kind'] === null && $a1['polarity'] === null && $a1['tier'] === null);
sprawdz('attempt NOT_FOUND: result + checked_at', $a1['result'] === 'NOT_FOUND' && $a1['checked_at'] === '2026-09-22 03:00:00');
$a2 = PdfEvidenceBuilder::buildAttempt($prov('supplier_attachment'), 'UNAVAILABLE');
sprawdz('attempt UNAVAILABLE: result + note', $a2['result'] === 'UNAVAILABLE' && str_contains((string) $a2['note'], 'bez tekstu'));
sprawdz('attempt: invalid result throws', rzuca(fn() => PdfEvidenceBuilder::buildAttempt($prov('supplier_attachment'), 'FOUND')));
sprawdz('attempt: missing url+hash throws', rzuca(fn() => PdfEvidenceBuilder::buildAttempt(['source_type' => 'supplier_attachment', 'checked_at' => '2026-09-22 03:00:00'], 'NOT_FOUND')));

// determinizm
sprawdz('deterministic build', PdfEvidenceBuilder::build($exact, $cand, $prov('manufacturer_datasheet')) === PdfEvidenceBuilder::build($exact, $cand, $prov('manufacturer_datasheet')));

// walidacje wejścia
sprawdz('missing source_type throws', rzuca(fn() => PdfEvidenceBuilder::build($exact, $cand, ['checked_at' => 'x', 'source_url' => 'u'])));
sprawdz('missing url+hash throws', rzuca(fn() => PdfEvidenceBuilder::build($exact, $cand, ['source_type' => 'manufacturer_datasheet', 'checked_at' => '2026-09-22 03:00:00'])));
sprawdz('missing checked_at throws', rzuca(fn() => PdfEvidenceBuilder::build($exact, $cand, ['source_type' => 'manufacturer_datasheet', 'source_url' => 'u'])));

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
exit(count($bledy) > 0 ? 1 : 0);
