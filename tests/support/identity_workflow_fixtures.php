<?php
declare(strict_types=1);

/**
 * Fixture'y testów production workflow (run B+C): fałszywe źródła evidence, rejestr producentów, profil Jelonek/PV
 * na fałszywej sieci, ZABAWKOWY profil innej branży (opony) — dowód, że rdzeń (processor, runner, selektor, kolejka)
 * działa z obcym adapterem bez zmian. NIE jest kodem produkcyjnym. Zero sieci / bazy produkcyjnej / config.
 */

require_once __DIR__ . '/identity_sqlite_schema.php';
require_once __DIR__ . '/../../lib/identity/IdentityProfile.php';
require_once __DIR__ . '/../../lib/identity/IdentityQueueClass.php';
require_once __DIR__ . '/../../lib/identity/IdentityCandidateExtractor.php';
require_once __DIR__ . '/../../lib/identity/IdentityFingerprint.php';
require_once __DIR__ . '/../../lib/identity/runner/IdentityMpnRunner.php';
require_once __DIR__ . '/../../lib/identity/evidence/PdfEvidenceSource.php';
require_once __DIR__ . '/../../lib/identity/evidence/IdentitySourceHaltedException.php';
require_once __DIR__ . '/../../lib/identity/evidence/ManufacturerRegistry.php';
require_once __DIR__ . '/../../lib/identity/evidence/OfficialManufacturerPdfSource.php';
require_once __DIR__ . '/../../lib/identity/adapter/JelonekPvIdentityProfile.php';

const WF_NOW = '2026-09-23 10:00:00';
const WF_DOC_GOODWE = 'https://en.goodwe.com/et.pdf';
const WF_DOC_DEYE = 'https://www.deyeinverter.com/sun.pdf';

/** Źródło PDF z pamięci: product id -> dokumenty; licznik wywołań; opcjonalnie zatrzymanie. */
final class WfFakeSource implements PdfEvidenceSource
{
    public int $calls = 0;
    public bool $halt = false;

    /** @param array<int, array<int, array<string, mixed>>> $docsByProduct */
    public function __construct(public array $docsByProduct = [])
    {
    }

    public function documentsFor(array $product): array
    {
        $this->calls++;
        if ($this->halt) {
            throw new IdentitySourceHaltedException('FAKE_HALT');
        }

        return $this->docsByProduct[(int) $product['id']] ?? [];
    }
}

/** Dokument źródła (kształt PdfEvidenceSource + statusy). */
function wf_doc(string $url, string $text, string $sourceType = 'supplier_attachment', string $fetch = 'OK', ?string $extract = 'OK', ?int $http = 200): array
{
    return ['source_type' => $sourceType, 'source_url' => $url, 'final_url' => $url,
        'document_hash' => $fetch === 'OK' ? hash('sha256', $url . $text) : null,
        'is_official_source' => $sourceType === 'manufacturer_datasheet' ? 1 : null, 'extraction_method' => 'pdftotext',
        'text' => $text, 'fetch_status' => $fetch, 'http_code' => $http, 'extract_status' => $fetch === 'OK' ? $extract : null];
}

function wf_registry(): ManufacturerRegistry
{
    $sig = static fn(string $t): array => ['type' => $t, 'ref' => 'x', 'checked_at' => '2026-09-23'];

    return ManufacturerRegistry::fromArray(['schema' => 'manufacturer_sources/v1', 'non_manufacturer_labels' => ['Sklep Jelonek-dystrybutor'],
        'manufacturers' => [
            ['key' => 'goodwe', 'canonical_name' => 'GoodWe', 'supplier_producer_labels' => ['GoodWe'], 'brand_tokens' => ['GOODWE'],
                'official_domains' => [['domain' => 'goodwe.com', 'hosts' => ['en.goodwe.com'], 'signals' => [$sig('wikidata_p856'), $sig('printed_in_datasheet')]]],
                'documents' => [['url' => WF_DOC_GOODWE, 'found_via' => 'w']]],
            ['key' => 'deye', 'canonical_name' => 'Deye', 'supplier_producer_labels' => ['Deye'], 'brand_tokens' => ['DEYE'],
                'official_domains' => [['domain' => 'deyeinverter.com', 'hosts' => ['www.deyeinverter.com'], 'signals' => [$sig('wikidata_p856'), $sig('printed_in_datasheet')]]],
                'documents' => [['url' => WF_DOC_DEYE, 'found_via' => 'w']]],
        ]]);
}

/** Mapa producentów dostawcy (producer_id -> nazwa). */
function wf_producers(): array
{
    return ['7' => 'GoodWe', '8' => 'Deye', '9' => 'Sklep Jelonek-dystrybutor', '10' => 'DB Invest Energy', '11' => 'FoxESS'];
}

/**
 * Fałszywa sieć producenta: url -> ['status' => ..., 'text' => ...]. Zwraca [fetch, extract, &stats].
 *
 * @param array<string, array{status: string, text?: string, http?: int, extract?: string}> $net
 */
function wf_mfr_net(array $net, array &$fetched): array
{
    $fetch = static function (string $url) use ($net, &$fetched): array {
        $fetched[] = $url;
        $r = $net[$url] ?? ['status' => 'HTTP_NOT_200', 'http' => 404];
        $ok = $r['status'] === 'OK';
        $bytes = $ok ? "%PDF-\x01" . json_encode(['t' => $r['text'] ?? '', 'x' => $r['extract'] ?? 'OK']) : null;

        return ['status' => $r['status'], 'http_code' => $r['http'] ?? ($ok ? 200 : null), 'bytes' => $bytes,
            'sha256' => $bytes !== null ? hash('sha256', $bytes) : null, 'size' => $bytes !== null ? strlen($bytes) : 0];
    };
    $extract = static function (string $bytes): array {
        $d = json_decode(substr($bytes, 6), true);
        $status = (string) ($d['x'] ?? 'OK');

        return ['status' => $status, 'text' => $status === 'OK' ? (string) ($d['t'] ?? '') : null, 'joined' => 0];
    };

    return [$fetch, $extract];
}

/**
 * Profil Jelonek/PV na fałszywej sieci.
 *
 * @param array<string, array<string, mixed>> $mfrNet
 * @param WfFakeSource|null $attachments null = profil bez ścieżki załączników
 */
function wf_jelonek_profile(array $mfrNet, ?WfFakeSource $attachments, array &$fetched): JelonekPvIdentityProfile
{
    [$fetch, $extract] = wf_mfr_net($mfrNet, $fetched);
    $mfr = new OfficialManufacturerPdfSource(wf_registry(), $fetch, $extract, static function (int $ms): void {
    }, 0);
    $factory = $attachments === null ? null : static fn(array $rows): PdfEvidenceSource => $attachments;

    return new JelonekPvIdentityProfile(wf_registry(), wf_producers(), $mfr, $factory);
}

/** Wiersz products o kształcie LIVE dla profilu Jelonek (raw_json z producer_id). */
function wf_product_row(int $id, string $name, int $producerId, string $cat = '322024', string $avail = 'present', ?string $sku = null): array
{
    return ['id' => $id, 'shoper_product_id' => 10000 + $id, 'availability_status' => $avail, 'allegro_category_id' => $cat,
        'raw_json' => json_encode(['code' => $sku ?? ('SKU-' . $id), 'ean' => '', 'category_id' => 84, 'producer_id' => $producerId,
            'producer_name' => wf_producers()[(string) $producerId] ?? null,
            'translations' => ['pl_PL' => ['name' => $name, 'short_description' => '', 'description' => '',
                'permalink' => 'https://sklep.example/p/' . (10000 + $id)]]], JSON_UNESCAPED_UNICODE)];
}

function wf_insert_row(PDO $pdo, array $row): void
{
    $pdo->prepare('INSERT INTO products (id, shoper_product_id, name, allegro_category_id, availability_status, raw_json) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$row['id'], $row['shoper_product_id'], json_decode($row['raw_json'], true)['translations']['pl_PL']['name'],
            $row['allegro_category_id'], $row['availability_status'], $row['raw_json']]);
}

/** Głowa product_identity wstawiona wprost (testy selektora: stan bez przechodzenia pipeline). */
function wf_insert_head(PDO $pdo, int $productId, string $status, ?int $lastEval, string $rules = 'cand-v3|dec-v3|brand-v1|pdfnorm-v2|host-v3'): void
{
    $pdo->prepare("INSERT INTO product_identity (supplier_id, source_product_ref, product_id, revision, identity_fingerprint, rules_version,
        registry_hash, availability_state, manufacturer_type, identity_class, verification_status, accepted_code, last_evaluation_id,
        created_at, updated_at) VALUES ('jelonek_shoper', ?, ?, 1, ?, ?, ?, 'present', 'UNKNOWN', 'UNKNOWN', ?, ?, ?, ?, ?)")
        ->execute([(string) (10000 + $productId), $productId, str_repeat('a', 64), $rules, IdentityRegistryHash::EMPTY_REGISTRY_HASH,
            $status, $status === 'ACCEPTED' ? 'X-1' : null, $lastEval, WF_NOW, WF_NOW]);
}

/** Runner na PDO z fałszywą blokadą i zegarem; linie raportu -> $lines, wpisy sys_logs -> $sysLogs. */
function wf_runner(PDO $pdo, IdentityProfile $profile, bool $lockFree = true, ?array &$lines = null, ?array &$sysLogs = null): IdentityMpnRunner
{
    $lines = [];
    $sysLogs = [];

    return new IdentityMpnRunner($pdo, $profile, static fn(): bool => $lockFree, static fn(): string => WF_NOW,
        static function (string $l) use (&$lines): void {
            $lines[] = $l;
        },
        static function (string $level, string $msg, array $meta) use (&$sysLogs): void {
            $sysLogs[] = [$level, $msg];
        });
}

function wf_count(PDO $pdo, string $table, string $where = '1=1'): int
{
    return (int) $pdo->query("SELECT COUNT(*) FROM {$table} WHERE {$where}")->fetchColumn();
}

/**
 * ZABAWKOWY profil INNEJ branży (hurtownia opon) — test architektury: rdzeń nie wymaga zmian. Własne ścieżki
 * raw_json (`tyre.model_code`), własny zakres, własne źródło (fałszywe), własna klasyfikacja.
 */
final class WfTyreProfile implements IdentityProfile
{
    public function __construct(private readonly WfFakeSource $source)
    {
    }

    public function profileId(): string
    {
        return 'tyres_test';
    }

    public function scopeCategoryIds(): array
    {
        return ['999'];
    }

    public function identityInput(array $productRow): array
    {
        $raw = json_decode((string) $productRow['raw_json'], true);
        $fields = array_fill_keys(IdentityFingerprint::FIELDS, null);
        $fields['name'] = $raw['title'];
        $fields['sku'] = $raw['tyre']['model_code'];
        $fields['attachments'] = [];

        return ['supplier_id' => 'tyres_wholesale', 'source_product_ref' => (string) $productRow['shoper_product_id'],
            'product_id' => (int) $productRow['id'], 'availability' => (string) $productRow['availability_status'], 'identity_fields' => $fields];
    }

    public function prepare(array $productRows): void
    {
    }

    public function plan(array $productRow, array $identityInput): array
    {
        $c = IdentityCandidateExtractor::extract($identityInput['identity_fields']);

        return ['candidates' => $c, 'search_candidates' => $c, 'search' => true, 'source_product' => $productRow, 'facts' => []];
    }

    public function evidenceSources(): array
    {
        return [$this->source];
    }

    public function classify(array $facts, ?array $resolved): array
    {
        return $resolved !== null ? ['class' => IdentityQueueClass::VERIFIED, 'action' => null]
            : ['class' => IdentityQueueClass::REVIEW, 'action' => IdentityQueueClass::REVIEW_MPN];
    }

    public function haltedSources(): array
    {
        return [];
    }
}
