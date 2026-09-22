<?php
declare(strict_types=1);
/**
 * Test INTEGRACYJNY end-to-end: nowa warstwa PDF-FIRST (acquirer) -> REALNY publisher ->
 * REALNY decision writer, na schemacie SQLite (mirror 001/002). Odtwarza pilota 3478
 * (Deye SUN-12K-SG05LP3-EU-SM2, kod złamany na wiersze w PDF) LOKALNIE i deterministycznie,
 * ale evidence pochodzi z PdfEvidenceAcquirer (a nie z ręcznego JSON operatora).
 *
 * Dowodzi: evidence zbudowane przez nową warstwę jest AKCEPTOWANE przez kontrakt publishera,
 * a decyzja ACCEPT_CANDIDATE daje ACCEPTED / accepted_code / accepted_evidence_id != NULL.
 *
 * Uruchomienie:  php -d extension=intl tests/identity_pdf_pipeline_integration_test.php
 * ZERO produkcyjnej bazy / config / sieci.
 */

require_once __DIR__ . '/support/identity_sqlite_schema.php';
require_once __DIR__ . '/../lib/identity/adapter/JelonekShoperIdentityAdapter.php';
require_once __DIR__ . '/../lib/identity/IdentityCandidateExtractor.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityBootstrap.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityState.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityEvaluationPublisher.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityDecisionWriter.php';
require_once __DIR__ . '/../lib/identity/evidence/PdfEvidenceAcquirer.php';
require_once __DIR__ . '/../lib/identity/evidence/PdfEvidenceSource.php';

$zaliczone = 0;
$bledy = [];
function sprawdz(string $n, bool $w, string $s = ''): void
{
    global $zaliczone, $bledy;
    if ($w) { $zaliczone++; echo "  PASS  {$n}\n"; }
    else { $bledy[] = $n; echo "  FAIL  {$n}" . ($s !== '' ? " — {$s}" : '') . "\n"; }
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) { echo "FAIL  brak pdo_sqlite\n"; exit(2); }
if (!class_exists(\Normalizer::class)) { echo "FAIL  brak ext/intl\n"; exit(2); }

const REG = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';
const NOW = '2026-09-22 10:00:00';
$DEYE = 'SUN-12K-SG05LP3-EU-SM2';

final class DeyeDatasheetSource implements PdfEvidenceSource
{
    public function __construct(private string $text) {}
    public function documentsFor(array $product): array
    {
        return [
            [
                'source_type' => 'manufacturer_datasheet',
                'source_url' => 'https://deye.test/datasheet.pdf',
                'document_hash' => str_repeat('3', 64),
                'is_official_source' => 1,
                'text' => $this->text,
            ],
            // drugi załącznik: skan bez tekstu -> acquirer emituje UNAVAILABLE bez candidate_ref (R3);
            // publisher MUSI to przyjąć jako search_attempt (candidate_id NULL, match_kind NULL)
            [
                'source_type' => 'supplier_attachment',
                'source_url' => 'https://shop.test/p/file/scan.pdf',
                'document_hash' => str_repeat('4', 64),
                'is_official_source' => 0,
                'text' => '',
            ],
            // trzeci: instrukcja innego produktu, bez żadnego kandydata -> NOT_FOUND attempt
            [
                'source_type' => 'supplier_attachment',
                'source_url' => 'https://shop.test/p/file/mount.pdf',
                'document_hash' => str_repeat('5', 64),
                'is_official_source' => 0,
                'text' => 'Instrukcja montażu uchwytów dachowych UD-100.',
            ],
        ];
    }
}

// --- Scena: produkt Deye w SQLite ---
$pdo = identity_sqlite_schema();
identity_sqlite_insert_product($pdo, 15, 6509, [
    'code' => $DEYE,
    'producer_name' => 'Deye',
    'translations' => ['pl_PL' => [
        'name' => "Deye {$DEYE}, trójfazowy falownik hybrydowy, 48V",
        'short_description' => 's', 'description' => '<p>opis</p>',
        'permalink' => 'https://shop.test/p/6509',
    ]],
]);
$row = $pdo->query('SELECT id, shoper_product_id, availability_status, raw_json FROM products WHERE id = 15')->fetch(PDO::FETCH_ASSOC);
$adapter = new JelonekShoperIdentityAdapter();
$in = $adapter->identityInput($row);
$boot = (new SqlIdentityBootstrap($pdo))->bootstrapHead($in, REG, null, NOW);
$iid = (int) $boot['identity_id'];
$cands = IdentityCandidateExtractor::extract($in['identity_fields']);
sprawdz('setup: >=1 kandydat local_sku = Deye', (bool) array_filter($cands, fn($c) => $c['candidate_source'] === 'local_sku' && $c['candidate_key'] === $DEYE));

// --- Acquire evidence z datasheetu (kod złamany na wiersze) ---
$datasheet = "Deye Datasheet SUN Series\nModel:\nSUN-8K-SG05LP3-EU-SM2\nSUN-12K-SG05\nLP3-EU-SM2\nSUN-16K-SG05LP3-EU-SM2\nRated power 12 kW";
$source = new DeyeDatasheetSource($datasheet);
$evidence = PdfEvidenceAcquirer::acquire(['id' => 15, 'shoper_product_id' => 6509], $cands, $source, '2026-09-22 09:30:00');
$found = array_values(array_filter($evidence, fn($e) => $e['result'] === 'FOUND' && $e['polarity'] === 'FOR'));
sprawdz('acquire: >=1 FOUND/FOR evidence (split-line code)', count($found) >= 1, 'liczba=' . count($found));
$attempts = array_values(array_filter($evidence, fn($e) => $e['candidate_ref'] === null));
sprawdz('acquire: 2 document attempts without candidate_ref (UNAVAILABLE + NOT_FOUND)', count($attempts) === 2 && in_array('UNAVAILABLE', array_column($attempts, 'result'), true) && in_array('NOT_FOUND', array_column($attempts, 'result'), true), json_encode(array_column($attempts, 'result')));
sprawdz('acquire: no AGAINST / NO_MATCH / variant_match_basis anywhere (R3/R5)', array_filter($evidence, fn($e) => ($e['polarity'] ?? null) === 'AGAINST' || ($e['match_kind'] ?? null) === 'NO_MATCH' || ($e['variant_match_basis'] ?? null) !== null) === []);

// --- REALNY publisher konsumuje evidence z nowej warstwy ---
$publisher = new SqlIdentityEvaluationPublisher($pdo, new SqlIdentityState($pdo));
$res = $publisher->publish(['identity_id' => $iid, 'adapter' => $in,
    'code' => ['rules_version' => IdentityRulesVersion::current(), 'registry_hash' => REG, 'enabled_paths' => [], 'freshness_days' => null, 'now' => new DateTimeImmutable(NOW)],
    'candidates' => $cands, 'evidence' => $evidence, 'now' => NOW]);
sprawdz('publish: STATUS PUBLISHED, result REVIEW, revision 1', $res['status'] === 'PUBLISHED' && $res['result_status'] === 'REVIEW' && $res['revision'] === 1, json_encode($res));

$eRows = $pdo->query('SELECT * FROM product_identity_evidence ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$foundRow = null;
foreach ($eRows as $e) { if ($e['result'] === 'FOUND' && $e['match_kind'] === 'MATCH_EXACT') { $foundRow = $e; break; } }
sprawdz('publish: evidence FOUND/MATCH_EXACT/A/FOR persisted', $foundRow !== null && $foundRow['tier'] === 'A' && $foundRow['polarity'] === 'FOR');
sprawdz('publish: evidence linked to a candidate_id', $foundRow !== null && $foundRow['candidate_id'] !== null);
sprawdz('publish: persisted variant_match_basis IS NULL (R5)', $foundRow !== null && $foundRow['variant_match_basis'] === null, var_export($foundRow['variant_match_basis'] ?? 'missing', true));
sprawdz('publish: persisted extracted_string = matched split-line string', $foundRow !== null && $foundRow['extracted_string'] === 'SUN-12K-SG05 LP3-EU-SM2', (string) ($foundRow['extracted_string'] ?? ''));
$attemptRows = array_values(array_filter($eRows, fn($e) => $e['candidate_id'] === null));
sprawdz('publish: 2 search_attempt rows persisted (candidate_id NULL, match_kind NULL, polarity NULL, tier NULL)',
    count($attemptRows) === 2 && array_filter($attemptRows, fn($e) => $e['match_kind'] !== null || $e['polarity'] !== null || $e['tier'] !== null) === [],
    json_encode(array_map(fn($e) => [$e['result'], $e['source_url']], $attemptRows)));
sprawdz('publish: UNAVAILABLE attempt has checked_at (not NOT_ATTEMPTED)', (bool) array_filter($attemptRows, fn($e) => $e['result'] === 'UNAVAILABLE' && $e['checked_at'] !== null));
sprawdz('publish: no AGAINST persisted', array_filter($eRows, fn($e) => $e['polarity'] === 'AGAINST') === []);
sprawdz('publish: total evidence rows = 2 FOUND (local_sku + name_token) + 2 attempts', count($eRows) === 4, 'rows=' . count($eRows));

// --- Granica automatu: publisher NIE ustawia ACCEPTED ani selected_* mimo evidence FOUND/A/FOR ---
$evalRow = $pdo->query('SELECT result_status, selected_candidate_id, selected_evidence_id, policy_path FROM product_identity_evaluations ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
sprawdz('boundary: evaluation REVIEW, selected_candidate_id/selected_evidence_id/policy_path NULL', $evalRow['result_status'] === 'REVIEW' && $evalRow['selected_candidate_id'] === null && $evalRow['selected_evidence_id'] === null && $evalRow['policy_path'] === null, json_encode($evalRow));
$headMid = $pdo->query('SELECT verification_status, accepted_code, accepted_evidence_id FROM product_identity WHERE id = ' . $iid)->fetch(PDO::FETCH_ASSOC);
sprawdz('boundary: head REVIEW, accepted_code NULL before operator decision', $headMid['verification_status'] === 'REVIEW' && $headMid['accepted_code'] === null && $headMid['accepted_evidence_id'] === null, json_encode($headMid));

// --- Idempotencja publikacji: ten sam input drugi raz -> REFUSED UNCHANGED, zero nowych wierszy ---
$res2 = $publisher->publish(['identity_id' => $iid, 'adapter' => $in,
    'code' => ['rules_version' => IdentityRulesVersion::current(), 'registry_hash' => REG, 'enabled_paths' => [], 'freshness_days' => null, 'now' => new DateTimeImmutable(NOW)],
    'candidates' => $cands, 'evidence' => $evidence, 'now' => NOW]);
sprawdz('republish same input -> REFUSED UNCHANGED', $res2['status'] === 'REFUSED' && $res2['code'] === 'UNCHANGED', json_encode($res2));
sprawdz('republish: evidence row count unchanged', (int) $pdo->query('SELECT COUNT(*) FROM product_identity_evidence')->fetchColumn() === 4);

// candidate local_sku id + evidence id dla tego kandydata
$skuId = (int) $pdo->query("SELECT id FROM product_identity_candidates WHERE candidate_source='local_sku' AND candidate_key='{$DEYE}'")->fetchColumn();
$evForSku = (int) $pdo->query("SELECT id FROM product_identity_evidence WHERE candidate_id={$skuId} AND result='FOUND' ORDER BY id LIMIT 1")->fetchColumn();
sprawdz('ids: candidate local_sku + evidence FOUND znalezione', $skuId > 0 && $evForSku > 0, "cand={$skuId} ev={$evForSku}");

// --- REALNY decision writer: ACCEPT_CANDIDATE ---
$head = $pdo->query('SELECT * FROM product_identity WHERE id = ' . $iid)->fetch(PDO::FETCH_ASSOC);
$writer = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$dr = $writer->apply([
    'identity_id' => $iid, 'action' => 'ACCEPT_CANDIDATE', 'value' => null,
    'candidate_id' => $skuId, 'evidence_id' => $evForSku, 'manufacturer_id' => null, 'is_own_code' => 0,
    'decided_by' => 'operator', 'seen_fingerprint' => (string) $head['identity_fingerprint'],
    'seen_rules' => (string) $head['rules_version'], 'seen_revision' => (int) $head['revision'], 'note' => 'pilot-integration',
]);
sprawdz('decide: APPLIED, verification_status ACCEPTED', ($dr['status'] ?? '') === 'APPLIED' && ($dr['verification_status'] ?? '') === 'ACCEPTED', json_encode($dr));

$h2 = $pdo->query('SELECT * FROM product_identity WHERE id = ' . $iid)->fetch(PDO::FETCH_ASSOC);
sprawdz('final: verification_status = ACCEPTED', $h2['verification_status'] === 'ACCEPTED');
sprawdz('final: accepted_code = Deye', $h2['accepted_code'] === $DEYE, (string) $h2['accepted_code']);
sprawdz('final: accepted_evidence_id != NULL', $h2['accepted_evidence_id'] !== null && (int) $h2['accepted_evidence_id'] === $evForSku);
sprawdz('final: revision progressed to 2', (int) $h2['revision'] === 2, (string) $h2['revision']);

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
exit(count($bledy) > 0 ? 1 : 0);
