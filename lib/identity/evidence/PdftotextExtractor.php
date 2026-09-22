<?php
declare(strict_types=1);

/**
 * Ekstrakcja tekstu z bajtów PDF natywnym `pdftotext` (Xpdf / Poppler) — bez własnego parsera PDF.
 *
 *   BEZ POWŁOKI   proc_open z TABLICĄ argumentów (brak interpretacji przez shell, brak wstrzyknięcia).
 *   BEZ SIECI     pdftotext nie wykonuje JS ani nie pobiera zasobów; wejście = plik tymczasowy.
 *   BEZ POTOKÓW   tekst idzie do pliku tymczasowego, stdin/stdout/stderr -> urządzenie null. Na Windows potoki
 *                 nie są nieblokujące: czytanie stdout/stderr z timeoutem prowadziło do zakleszczenia
 *                 (proces czekał na pełny potok, PHP na drugi potok — zaobserwowane w dry-run 2026-09-22).
 *   TIMEOUT       polling proc_get_status; po $timeoutSec proces zabijany, wynik = null.
 *   LIMIT         czytane najwyżej $maxChars bajtów pliku wyjściowego (większy = TRUNCATED).
 *   UTF-8         `-enc UTF-8`; wynik niepoprawny UTF-8 -> null (PdfTextNormalizer i tak by odmówił).
 *   SPRZĄTANIE    oba pliki tymczasowe usuwane zawsze (finally).
 *
 * Zwraca: string (może być '' — PDF bez warstwy tekstowej, np. krzywe z Illustratora / skan) albo null
 * (błąd uruchomienia / timeout / zły kod wyjścia / zły UTF-8). Obie sytuacje źródło mapuje na tekst ''
 * (acquirer zapisze UNAVAILABLE), ale status jest raportowany osobno.
 */
final class PdftotextExtractor
{
    public const OK = 'OK';

    public function __construct(
        private readonly string $binary,
        private readonly int $timeoutSec = 30,
        private readonly int $maxChars = 2_000_000
    ) {
        if (!is_file($binary)) {
            throw new InvalidArgumentException('PdftotextExtractor: brak pliku wykonywalnego pdftotext');
        }
        if ($timeoutSec < 1 || $maxChars < 1) {
            throw new InvalidArgumentException('PdftotextExtractor: niepoprawne limity');
        }
    }

    /**
     * @return array{status: string, text: ?string}
     */
    public function extract(string $pdfBytes): array
    {
        $in = tempnam(sys_get_temp_dir(), 'idpdf_');
        $outFile = tempnam(sys_get_temp_dir(), 'idpdf_');
        try {
            if ($in === false || $outFile === false || @file_put_contents($in, $pdfBytes) !== strlen($pdfBytes)) {
                return ['status' => 'TMP_FAILED', 'text' => null];
            }
            $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
            $cmd = [$this->binary, '-enc', 'UTF-8', '-q', '-nopgbrk', $in, $outFile];
            $proc = proc_open($cmd, [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes, null, null,
                ['bypass_shell' => true]);
            if (!is_resource($proc)) {
                return ['status' => 'SPAWN_FAILED', 'text' => null];
            }
            $deadline = microtime(true) + $this->timeoutSec;
            $exit = null; // proc_get_status podaje exitcode tylko przy PIERWSZYM odczycie po zakończeniu
            while (true) {
                $st = proc_get_status($proc);
                if (!$st['running']) {
                    $exit = $st['exitcode'];
                    break;
                }
                if (microtime(true) > $deadline) {
                    // Windows: TerminateProcess; POSIX: SIGKILL (SIGTERM bywa ignorowany, proc_close by wisiał)
                    proc_terminate($proc, PHP_OS_FAMILY === 'Windows' ? 15 : 9);
                    proc_close($proc);

                    return ['status' => 'TIMEOUT', 'text' => null];
                }
                usleep(20000);
            }
            $code = proc_close($proc);
            if ($exit === -1) {
                $exit = $code;
            }
            if ($exit !== 0) {
                return ['status' => 'EXIT_' . (int) $exit, 'text' => null];
            }
            clearstatcache(true, $outFile);
            $size = filesize($outFile);
            if ($size === false) {
                return ['status' => 'NO_OUTPUT', 'text' => null];
            }
            $truncated = $size > $this->maxChars;
            $text = $size === 0 ? '' : file_get_contents($outFile, false, null, 0, min($size, $this->maxChars));
            if (!is_string($text)) {
                return ['status' => 'NO_OUTPUT', 'text' => null];
            }
            if ($truncated) {
                // ucięcie mogło przeciąć znak wielobajtowy — odetnij niepełną końcówkę (max 3 bajty)
                for ($i = 0; $i < 3 && $text !== '' && !mb_check_encoding($text, 'UTF-8'); $i++) {
                    $text = substr($text, 0, -1);
                }
            }
            if (!mb_check_encoding($text, 'UTF-8')) {
                return ['status' => 'NOT_UTF8', 'text' => null];
            }

            return ['status' => $truncated ? 'TRUNCATED' : self::OK, 'text' => $text];
        } finally {
            foreach ([$in, $outFile] as $f) {
                if (is_string($f)) {
                    @unlink($f);
                }
            }
        }
    }
}
