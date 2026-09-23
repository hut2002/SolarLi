<?php
declare(strict_types=1);

require_once __DIR__ . '/PdfEvidenceSource.php';
require_once __DIR__ . '/ManufacturerRegistry.php';
require_once __DIR__ . '/DocumentFetchOutcome.php';

/**
 * PdfEvidenceSource: OFICJALNE dokumenty producenta (manufacturer_datasheet) z ManufacturerRegistry — fallback,
 * gdy ścieżka załączników dostawcy nie rozstrzyga. READ-ONLY.
 *
 *   PRODUCENT   product['manufacturer_key'] ustawia orkiestrator (ManufacturerRegistry::resolve); brak = 0 dokumentów.
 *   HOSTY       dokument pobierany tylko, gdy host jest w officialHosts(TEGO producenta) — obrona w głąb obok
 *               allowlisty fetchera. Poza listą = DOMAIN_NOT_ALLOWED, bez requestu.
 *   CACHE       każdy URL pobierany najwyżej raz na przebieg (datasheet rodziny obsługuje wiele produktów).
 *   STOP/HOST   RATE_LIMITED / BLOCKED_HTML / FORBIDDEN albo MAX_CONSECUTIVE_FAILURES awarii HOSTA z rzędu (sieć / timeout /
 *               5xx — DocumentFetchOutcome::isHostFailure; martwy link 404 / nie-PDF zeruje serię) ->
 *               host zatrzymany: kolejne dokumenty z niego = UNAVAILABLE bez requestu (inne hosty działają dalej;
 *               zatrzymany host jest raportowany, wynik produktów z niego nie jest „nie znaleziono").
 *   DOKUMENT    source_type manufacturer_datasheet, is_official_source=1 (domena zweryfikowana w rejestrze),
 *               document_hash = sha256 bajtów, final_url = source_url (fetcher bez redirectów). Błąd = tekst ''
 *               i brak hasha -> acquirer zapisze UNAVAILABLE, nigdy NOT_FOUND.
 */
final class OfficialManufacturerPdfSource implements PdfEvidenceSource
{
    public const SOURCE_TYPE = 'manufacturer_datasheet';
    public const HALT_STATUSES = ['RATE_LIMITED', 'BLOCKED_HTML', 'FORBIDDEN', 'SERVICE_UNAVAILABLE'];
    public const MAX_CONSECUTIVE_FAILURES = 3;

    /** @var callable(string): array<string, mixed> */
    private $fetch;
    /** @var callable(string): array{status: string, text: ?string, joined?: int} */
    private $extract;
    /** @var callable(int): void */
    private $sleepMs;

    /** @var array<string, array<string, mixed>> url -> dokument (cache przebiegu) */
    private array $cache = [];
    /** @var array<string, string> host -> powód zatrzymania */
    private array $haltedHosts = [];
    /** @var array<string, int> */
    private array $failures = [];
    private int $downloads = 0;
    /** @var array<int, array<string, mixed>> */
    private array $log = [];

    public function __construct(
        private readonly ManufacturerRegistry $registry,
        callable $fetch,
        callable $extract,
        callable $sleepMs,
        private readonly int $throttleMs = 2000
    ) {
        if ($throttleMs < 0) {
            throw new InvalidArgumentException('OfficialManufacturerPdfSource: niepoprawny throttle');
        }
        $this->fetch = $fetch;
        $this->extract = $extract;
        $this->sleepMs = $sleepMs;
    }

    /** @return array<string, string> */
    public function haltedHosts(): array
    {
        return $this->haltedHosts;
    }

    /** @return array<int, array<string, mixed>> log pobrań (jeden wpis na URL, bez treści) */
    public function log(): array
    {
        return $this->log;
    }

    public function documentsFor(array $product): array
    {
        $key = $product['manufacturer_key'] ?? null;
        if (!is_string($key) || $key === '') {
            return [];
        }
        $allowed = array_fill_keys($this->registry->officialHosts($key), true);
        $docs = [];
        foreach ($this->registry->documents($key) as $d) {
            $url = $d['url'];
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if (!isset($allowed[$host])) {
                continue; // rejestr już to odfiltrował; tu obrona w głąb
            }
            $docs[] = $this->document($url, $host);
        }
        usort($docs, static fn(array $a, array $b): int => strcmp((string) $a['source_url'], (string) $b['source_url']));

        return $docs;
    }

    /** @return array<string, mixed> */
    private function document(string $url, string $host): array
    {
        if (isset($this->cache[$url])) {
            return $this->cache[$url];
        }
        // fetch_status / http_code / extract_status (bez treści): rdzeń odróżnia błąd przejściowy od stałego
        $doc = [
            'source_type' => self::SOURCE_TYPE, 'source_url' => $url, 'final_url' => $url, 'document_hash' => null,
            'is_official_source' => 1, 'extraction_method' => 'pdftotext', 'text' => '',
            'fetch_status' => null, 'http_code' => null, 'extract_status' => null,
        ];
        $entry = ['url' => $url, 'host' => $host, 'fetch' => null, 'http_code' => null, 'size' => 0, 'sha256' => null,
            'extract' => null, 'joined' => 0, 'text_bytes' => 0];
        if (isset($this->haltedHosts[$host])) {
            $entry['fetch'] = 'HOST_HALTED';
            $doc['fetch_status'] = 'HOST_HALTED';
            $this->log[] = $entry;

            return $doc; // bez cache: raport pokazuje, że dokument NIE był sprawdzony
        }
        if ($this->downloads > 0 && $this->throttleMs > 0) {
            ($this->sleepMs)($this->throttleMs);
        }
        $this->downloads++;
        $r = ($this->fetch)($url);
        $entry['fetch'] = (string) ($r['status'] ?? 'UNKNOWN');
        $entry['http_code'] = $r['http_code'] ?? null;
        $entry['size'] = (int) ($r['size'] ?? 0);
        $doc['fetch_status'] = $entry['fetch'];
        $doc['http_code'] = $entry['http_code'];
        if ($entry['fetch'] === 'OK') {
            $this->failures[$host] = 0;
            $entry['sha256'] = (string) $r['sha256'];
            $doc['document_hash'] = $entry['sha256'];
            $x = ($this->extract)((string) $r['bytes']);
            $entry['extract'] = $x['status'];
            $doc['extract_status'] = (string) $x['status'];
            $entry['joined'] = (int) ($x['joined'] ?? 0);
            if (is_string($x['text'])) {
                $doc['text'] = $x['text'];
                $entry['text_bytes'] = strlen(trim($x['text']));
            }
            if ($entry['joined'] > 0) {
                $doc['extraction_method'] = 'pdftotext+cells';
            }
        } else {
            // seria liczy wyłącznie awarie HOSTA; martwy link (404 / nie-PDF) to błąd dokumentu, nie hosta -> reset
            $this->failures[$host] = DocumentFetchOutcome::isHostFailure($entry['fetch'], $entry['http_code']) ? ($this->failures[$host] ?? 0) + 1 : 0;
            if (in_array($entry['fetch'], self::HALT_STATUSES, true)) {
                $this->haltedHosts[$host] = $entry['fetch'];
            } elseif ($this->failures[$host] >= self::MAX_CONSECUTIVE_FAILURES) {
                $this->haltedHosts[$host] = 'CONSECUTIVE_FAILURES';
            }
        }
        $this->log[] = $entry;
        $this->cache[$url] = $doc;

        return $doc;
    }
}
