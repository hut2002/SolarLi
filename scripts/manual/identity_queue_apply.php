<?php
declare(strict_types=1);
/**
 * identity_queue_apply.php — zastosowanie decyzji operatora z pliku kolejki (eksport identity_queue_export.php
 * z wypełnionymi kolumnami decision_*). DOMYŚLNIE DRY-RUN: te same reguły co SqlIdentityDecisionWriter
 * (IdentityDecisionPlan + wiązanie evidence C1), zero zapisu. Zapis WYŁĄCZNIE z --apply i WYŁĄCZNIE przez
 * SqlIdentityDecisionWriter (append-only decisions, STALE_DECISION, own code, NO_MPN) — bez bezpośrednich UPDATE.
 *
 *   php83 scripts/manual/identity_queue_apply.php --file=<plik.csv> --by=<operator> [--apply]
 *
 * decision_action: ACCEPT_CANDIDATE (decision_candidate_id + decision_evidence_id wymagane) | SET_CODE (decision_value;
 * decision_own=1 dla kodu własnego) | MARK_NO_MPN | REJECT_CANDIDATE (decision_candidate_id) | REOPEN.
 * Zestaw (DECIDE_BUNDLE): SET_CODE albo MARK_NO_MPN. Pusta decision_action = wiersz pominięty.
 * Ta sama identity dwa razy w pliku = oba wiersze odrzucone (DUPLICATE_IDENTITY_IN_FILE).
 *
 * KODY WYJŚCIA: 0 wszystko OK (APPLIED / WOULD_APPLY); 3 >= 1 odmowa / wiersz niepoprawny; 1 błąd; 2 argumenty / plik.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

require_once __DIR__ . '/../../lib/identity/repo/SqlIdentityQueue.php';

const IDENTITY_QUEUE_FILE_MAX_BYTES = 16 * 1024 * 1024;

/** @return array{file: string, by: string, apply: bool} */
function identity_queue_apply_parse_args(array $argv): array
{
    $o = ['file' => null, 'by' => null, 'apply' => false];
    $seen = [];
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--apply') {
            $name = 'apply';
        } elseif (preg_match('/^--(file|by)=(.+)\z/s', $arg, $m) === 1) {
            $name = $m[1];
            $o[$name] = $m[2];
        } else {
            throw new InvalidArgumentException("nieznany albo niepełny argument '{$arg}'");
        }
        if (isset($seen[$name])) {
            throw new InvalidArgumentException("zduplikowana flaga '--{$name}'");
        }
        $seen[$name] = true;
        if ($name === 'apply') {
            $o['apply'] = true;
        }
    }
    if ($o['file'] === null || $o['by'] === null) {
        throw new InvalidArgumentException('--file=<plik.csv> i --by=<operator> są wymagane');
    }

    return $o;
}

/**
 * CSV kolejki -> wiersze (klucze z nagłówka). Nagłówek MUSI zawierać wszystkie kolumny SqlIdentityQueue::COLUMNS.
 *
 * @return array<int, array<string, string>>
 */
function identity_queue_read_csv(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        throw new InvalidArgumentException('--file: plik nie istnieje albo nie jest czytelny');
    }
    $size = @filesize($path);
    if ($size === false || $size < 2 || $size > IDENTITY_QUEUE_FILE_MAX_BYTES) {
        throw new InvalidArgumentException('--file: rozmiar pliku poza zakresem');
    }
    $fh = @fopen($path, 'rb');
    if ($fh === false) {
        throw new InvalidArgumentException('--file: odczyt nie powiódł się');
    }
    try {
        $header = fgetcsv($fh, 0, ';');
        if (!is_array($header)) {
            throw new InvalidArgumentException('--file: brak nagłówka');
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]) ?? (string) $header[0];
        $header = array_map(static fn($h): string => trim((string) $h), $header);
        $missing = array_diff(SqlIdentityQueue::COLUMNS, $header);
        if ($missing !== []) {
            throw new InvalidArgumentException('--file: brak kolumn ' . implode(',', $missing) . ' (użyj eksportu identity_queue_export.php)');
        }
        $rows = [];
        while (($line = fgetcsv($fh, 0, ';')) !== false) {
            if ($line === [null]) {
                continue; // pusta linia
            }
            $row = [];
            foreach ($header as $i => $h) {
                $row[$h] = (string) ($line[$i] ?? '');
            }
            $rows[] = $row;
        }
    } finally {
        fclose($fh);
    }

    return $rows;
}

/** @param array{file: string, by: string, apply: bool} $opts */
function identity_queue_apply_run(array $opts, PDO $pdo, callable $out): int
{
    $rows = identity_queue_read_csv($opts['file']);
    $results = (new SqlIdentityQueue($pdo))->apply($rows, $opts['by'], $opts['apply']);
    $by = [];
    foreach ($results as $r) {
        $by[$r['result']] = ($by[$r['result']] ?? 0) + 1;
        $out('line=' . $r['line'] . ' identity_id=' . ($r['identity_id'] ?? '-') . ' action=' . ($r['action'] ?? '-') . ' ' . $r['result'] . ' ' . $r['detail']);
    }
    ksort($by);
    $line = ($opts['apply'] ? 'APPLY' : 'DRY-RUN') . ' decisions=' . count($results);
    foreach ($by as $k => $n) {
        $line .= ' ' . $k . '=' . $n;
    }
    $out($line);
    if (!$opts['apply']) {
        $out('DRY-RUN: zadna decyzja nie zostala zapisana (zapis wylacznie z --apply).');
    }
    $bad = count($results) - ($by['APPLIED'] ?? 0) - ($by['WOULD_APPLY'] ?? 0);

    return ($by['ERROR'] ?? 0) > 0 ? 1 : ($bad > 0 ? 3 : 0);
}

if (defined('IDENTITY_QUEUE_APPLY_NO_MAIN')) {
    return;
}

try {
    $opts = identity_queue_apply_parse_args($argv);
    identity_queue_read_csv($opts['file']); // walidacja pliku PRZED połączeniem z bazą
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, 'STOP: ' . $e->getMessage() . "\n");
    exit(2);
}
$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../lib/Db.php';
try {
    $pdo = (new Db($config['db'] ?? []))->pdo();
    unset($config);
    $code = identity_queue_apply_run($opts, $pdo, static function (string $l): void {
        echo $l, "\n";
    });
} catch (InvalidArgumentException $e) {
    echo 'STOP: ' . $e->getMessage() . "\n";
    $code = 2;
} catch (Throwable $e) {
    echo 'ERROR: ' . get_class($e) . ' w ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    $code = 1;
}
exit($code);
