<?php
declare(strict_types=1);

require_once __DIR__ . '/PdfTableCellJoiner.php';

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
 *   SPRZĄTANIE    pliki tymczasowe usuwane zawsze (finally).
 *   KOMÓRKI       $joinTableCells (pdfnorm-v2): drugi przebieg `-layout` + PdfTableCellJoiner; sklejone kody
 *                 z komórek złamanych na dwie linie są DOPISYWANE na końcu tekstu (nic nie jest usuwane).
 *                 Błąd drugiego przebiegu = brak sklejeń, nie błąd ekstrakcji (sklejenie tylko dodaje dopasowania).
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
        private readonly int $maxChars = 2_000_000,
        private readonly bool $joinTableCells = false
    ) {
        if (!is_file($binary)) {
            throw new InvalidArgumentException('PdftotextExtractor: brak pliku wykonywalnego pdftotext');
        }
        if ($timeoutSec < 1 || $maxChars < 1) {
            throw new InvalidArgumentException('PdftotextExtractor: niepoprawne limity');
        }
    }

    /**
     * @return array{status: string, text: ?string, joined: int}
     */
    public function extract(string $pdfBytes): array
    {
        $in = tempnam(sys_get_temp_dir(), 'idpdf_');
        try {
            if ($in === false || @file_put_contents($in, $pdfBytes) !== strlen($pdfBytes)) {
                return ['status' => 'TMP_FAILED', 'text' => null, 'joined' => 0];
            }
            $main = $this->run($in, []);
            if ($main['text'] === null || !$this->joinTableCells) {
                return $main + ['joined' => 0];
            }
            $layout = $this->run($in, ['-layout']);
            $joined = is_string($layout['text']) ? PdfTableCellJoiner::joinedTokens($layout['text']) : [];
            $text = $main['text'];
            if ($joined !== [] && strlen($text) < $this->maxChars) {
                $text .= "\n" . implode("\n", $joined) . "\n";
                if (strlen($text) > $this->maxChars) {
                    $text = self::cutUtf8($text, $this->maxChars);
                }
            }

            return ['status' => $main['status'], 'text' => $text, 'joined' => count($joined)];
        } finally {
            if (is_string($in)) {
                @unlink($in);
            }
        }
    }

    /**
     * Jedno uruchomienie pdftotext (plik wejściowy -> plik tymczasowy wyjścia).
     *
     * @param array<int, string> $extraArgs
     * @return array{status: string, text: ?string}
     */
    private function run(string $in, array $extraArgs): array
    {
        $outFile = tempnam(sys_get_temp_dir(), 'idpdf_');
        try {
            if ($outFile === false) {
                return ['status' => 'TMP_FAILED', 'text' => null];
            }
            $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
            $cmd = array_merge([$this->binary, '-enc', 'UTF-8', '-q', '-nopgbrk'], $extraArgs, [$in, $outFile]);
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
                $text = self::cutUtf8($text, $this->maxChars);
            }
            if (!mb_check_encoding($text, 'UTF-8')) {
                return ['status' => 'NOT_UTF8', 'text' => null];
            }

            return ['status' => $truncated ? 'TRUNCATED' : self::OK, 'text' => $text];
        } finally {
            if (is_string($outFile)) {
                @unlink($outFile);
            }
        }
    }

    /** Ucięcie do $max bajtów bez niepełnej sekwencji UTF-8 na końcu (max 3 bajty odcięte). */
    private static function cutUtf8(string $text, int $max): string
    {
        $text = substr($text, 0, $max);
        for ($i = 0; $i < 3 && $text !== '' && !mb_check_encoding($text, 'UTF-8'); $i++) {
            $text = substr($text, 0, -1);
        }

        return $text;
    }
}
