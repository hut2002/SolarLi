<?php
declare(strict_types=1);

require_once __DIR__ . '/PdfEvidenceSource.php';
require_once __DIR__ . '/IdentitySourceHaltedException.php';
require_once __DIR__ . '/DocumentFetchOutcome.php';

/** Źródło zatrzymane (429 / strona WAF) — każde kolejne wywołanie rzuca, zero dalszych requestów. */
final class ShoperAttachmentSourceHaltedException extends IdentitySourceHaltedException
{
}

/**
 * PdfEvidenceSource dla plików PRZYPIĘTYCH do produktu w Shoperze (supplier_attachment), READ-ONLY.
 *
 * DISCOVERY  wyłącznie pliki z API product-files przypisane do produktu przez translation_id
 *            (ShoperProductFilesDiscovery::attribute) — bez wyszukiwania po nazwie, bez zgadywania plików.
 *            Brane: pdf_class=PDF i active=1, rosnąco po file_id, max $maxDocsPerProduct.
 * URL        {storefront}/pl/p/file/{hash}/{hash}.pdf, gdzie {hash} = file_name z API w postaci ^[0-9a-f]{32}$
 *            (LIVE 2026-09-22: file_name to 32 znaki hex bez rozszerzenia; dla file_id=2 identyczny z hashem
 *            w linku „pliki do pobrania" i JSON-LD subjectOf.DigitalDocument.url publicznej karty produktu).
 *            Ostatni segment (slug) serwer ignoruje (te same bajty dla innego slugu). file_name w innej postaci
 *            = plik pominięty (FILE_NAME_UNEXPECTED), nie zgadujemy URL.
 * WIĄZANIE   pobrane bajty muszą mieć %PDF- (fetcher) ORAZ rozmiar == file_size z API (gdy API go podało)
 *            — inaczej dokument bez tekstu (SIZE_MISMATCH), a nie dowód.
 * STOP       RATE_LIMITED / BLOCKED_HTML / FORBIDDEN (403) albo MAX_CONSECUTIVE_FAILURES kolejnych AWARII HOSTA
 *            (sieć / timeout / 5xx — DocumentFetchOutcome::isHostFailure; 404 / nie-PDF to błąd dokumentu i zeruje
 *            serię) -> źródło zatrzymane: to i każde następne wywołanie rzuca
 *            ShoperAttachmentSourceHaltedException (batch oznaczy ERROR), zero kolejnych requestów.
 * THROTTLE   przerwa $throttleMs przed każdym pobraniem poza pierwszym.
 *
 * Dokument nieudany (sieć / nie-PDF / rozmiar / ekstrakcja) jest zwracany z tekstem '' i bez hasha —
 * acquirer zapisze UNAVAILABLE z source_url (ślad „sprawdzono, nie dało się przeczytać"), nigdy NOT_FOUND.
 * is_official_source = null: załącznik dostawcy bywa kartą producenta, ale tego nie wiemy (bez zgadywania).
 * Log per dokument (bez treści, bez sekretów): log().
 */
final class ShoperAttachmentPdfSource implements PdfEvidenceSource
{
    public const SOURCE_TYPE = 'supplier_attachment';
    public const EXTRACTION_METHOD = 'pdftotext';

    /** Statusy fetchera, po których dalsze requesty do storefrontu są wstrzymane. */
    public const HALT_STATUSES = ['RATE_LIMITED', 'BLOCKED_HTML', 'FORBIDDEN', 'SERVICE_UNAVAILABLE'];

    /** Tyle nieudanych pobrań z rzędu = zatrzymanie (blokada, której fetcher nie rozpoznał po treści). */
    public const MAX_CONSECUTIVE_FAILURES = 3;

    /** @var callable(string): array<string, mixed> */
    private $fetch;
    /** @var callable(string): array{status: string, text: ?string} */
    private $extract;
    /** @var callable(int): void */
    private $sleepMs;

    private string $base;
    private int $downloads = 0;
    private int $consecutiveFailures = 0;
    private ?string $halted = null;

    /** @var array<int, array<string, mixed>> */
    private array $log = [];

    /**
     * @param array<int, array<int, array<string, mixed>>> $filesByShoperProduct wynik attribute()['by_product']
     * @param callable(string): array<string, mixed>        $fetch   PdfHttpFetcher::fetch (fake w testach)
     * @param callable(string): array{status: string, text: ?string} $extract PdftotextExtractor::extract
     */
    public function __construct(
        private readonly array $filesByShoperProduct,
        string $storefrontBase,
        callable $fetch,
        callable $extract,
        callable $sleepMs,
        private readonly int $throttleMs = 1500,
        private readonly int $maxDocsPerProduct = 5
    ) {
        $b = rtrim($storefrontBase, '/');
        if (preg_match('#^https://[a-z0-9.-]+$#', $b) !== 1) {
            throw new InvalidArgumentException('ShoperAttachmentPdfSource: storefront musi mieć postać https://host (bez ścieżki)');
        }
        if ($maxDocsPerProduct < 1 || $throttleMs < 0) {
            throw new InvalidArgumentException('ShoperAttachmentPdfSource: niepoprawne limity');
        }
        $this->base = $b;
        $this->fetch = $fetch;
        $this->extract = $extract;
        $this->sleepMs = $sleepMs;
    }

    /** URL pliku z file_name API albo null, gdy file_name nie ma oczekiwanej postaci. */
    public function fileUrl(string $fileName): ?string
    {
        if (preg_match('/^[0-9a-f]{32}\z/', $fileName) !== 1) {
            return null;
        }

        return $this->base . '/pl/p/file/' . $fileName . '/' . $fileName . '.pdf';
    }

    public function halted(): ?string
    {
        return $this->halted;
    }

    /** @return array<int, array<string, mixed>> */
    public function log(): array
    {
        return $this->log;
    }

    public function documentsFor(array $product): array
    {
        if ($this->halted !== null) {
            throw new ShoperAttachmentSourceHaltedException('zrodlo zatrzymane: ' . $this->halted);
        }
        $productId = (int) ($product['id'] ?? 0);
        $sid = (int) ($product['shoper_product_id'] ?? 0);
        $files = array_values(array_filter(
            $this->filesByShoperProduct[$sid] ?? [],
            static fn(array $f): bool => ($f['pdf_class'] ?? null) === 'PDF' && ($f['active'] ?? null) === 1
        ));
        usort($files, static fn(array $a, array $b): int => $a['file_id'] <=> $b['file_id']);
        $files = array_slice($files, 0, $this->maxDocsPerProduct);

        $docs = [];
        foreach ($files as $f) {
            $entry = ['product_id' => $productId, 'shoper_product_id' => $sid, 'file_id' => (int) $f['file_id'],
                'file_name' => (string) ($f['file_name'] ?? ''),
                'fetch' => null, 'http_code' => null, 'size' => 0, 'sha256' => null, 'extract' => null, 'text_bytes' => 0];
            $url = $this->fileUrl((string) ($f['file_name'] ?? ''));
            if ($url === null) {
                $entry['fetch'] = 'FILE_NAME_UNEXPECTED';
                $this->log[] = $entry;
                continue; // bez URL i hasha nie ma śladu dla publishera — tylko log
            }
            if ($this->downloads > 0 && $this->throttleMs > 0) {
                ($this->sleepMs)($this->throttleMs);
            }
            $this->downloads++;
            $r = ($this->fetch)($url);
            $entry['fetch'] = (string) ($r['status'] ?? 'UNKNOWN');
            $entry['http_code'] = $r['http_code'] ?? null;
            $entry['size'] = (int) ($r['size'] ?? 0);
            $doc = [
                'source_type' => self::SOURCE_TYPE, 'source_url' => $url, 'final_url' => $url, 'document_hash' => null,
                'is_official_source' => null, 'extraction_method' => self::EXTRACTION_METHOD, 'text' => '',
                // status pobrania/ekstrakcji (bez treści): rdzeń odróżnia błąd przejściowy od stałego
                'fetch_status' => $entry['fetch'], 'http_code' => $entry['http_code'], 'extract_status' => null,
            ];
            // seria liczy wyłącznie awarie HOSTA (sieć / 5xx); błąd dokumentu (404, nie-PDF...) = host odpowiedział -> reset
            $this->consecutiveFailures = DocumentFetchOutcome::isHostFailure($entry['fetch'], $entry['http_code']) ? $this->consecutiveFailures + 1 : 0;
            if (in_array($entry['fetch'], self::HALT_STATUSES, true) || $this->consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                $this->halted = in_array($entry['fetch'], self::HALT_STATUSES, true) ? $entry['fetch'] : 'CONSECUTIVE_FAILURES';
                $this->log[] = $entry;
                throw new ShoperAttachmentSourceHaltedException('zrodlo zatrzymane: ' . $this->halted);
            }
            if ($entry['fetch'] === 'OK') {
                $apiSize = $f['file_size'] ?? null;
                if ($apiSize !== null && (int) $apiSize !== $entry['size']) {
                    $entry['fetch'] = 'SIZE_MISMATCH';
                    $doc['fetch_status'] = 'SIZE_MISMATCH';
                } else {
                    $entry['sha256'] = (string) $r['sha256'];
                    $doc['document_hash'] = $entry['sha256'];
                    $x = ($this->extract)((string) $r['bytes']);
                    $entry['extract'] = $x['status'];
                    $doc['extract_status'] = (string) $x['status'];
                    if (is_string($x['text'])) {
                        $doc['text'] = $x['text'];
                        $entry['text_bytes'] = strlen(trim($x['text'])); // bez białych znaków na brzegach
                    }
                }
            }
            $this->log[] = $entry;
            $docs[] = $doc;
        }
        usort($docs, static fn(array $a, array $b): int => strcmp((string) $a['source_url'], (string) $b['source_url']));

        return $docs;
    }
}
