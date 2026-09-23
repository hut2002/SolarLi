<?php
declare(strict_types=1);
/**
 * identity_queue_export.php — eksport kolejki operatora (product_identity w stanie AUTO_CANDIDATE / REVIEW / UNKNOWN)
 * do CSV (separator `;`, UTF-8 z BOM), z identyfikatorami potrzebnymi do bezpiecznej decyzji. WYŁĄCZNIE SELECT.
 *
 *   php82 scripts/manual/identity_queue_export.php --out=<nowy_plik.csv> [--reason=<REASON_CODE>]   (plik nie może istnieć)
 *     --reason: np. VERIFIED_MANUFACTURER_MPN, OPERATOR_SET_CODE, NO_MPN_CANDIDATE, BUSINESS_DECISION_REQUIRED, REVIEW, UNKNOWN
 *
 * Operator wypełnia kolumny decision_* i podaje plik do identity_queue_apply.php (domyślnie dry-run). Dla pozycji
 * z suggested_action=ACCEPT_CANDIDATE eksport wstępnie wpisuje decision_candidate_id / decision_evidence_id
 * (evidence FOUND/FOR/MATCH_EXACT, preferencja oficjalne tier A) — operator zatwierdza wpisując ACCEPT_CANDIDATE.
 * Wybierając w takim wierszu INNĄ akcję (SET_CODE / MARK_NO_MPN / REOPEN), operator czyści decision_candidate_id
 * i decision_evidence_id — inaczej apply odrzuci wiersz jako INVALID (fail-closed).
 * Identyfikacja u dostawcy: supplier_id + source_product_ref (dla profilu jelonek_pv source_product_ref = ID produktu
 * w Shoperze, products.shoper_product_id).
 * Kolumny tekstowe zaczynające się od = + - @ dostają prefiks ' (ochrona przed formułami arkusza).
 *
 * KODY WYJŚCIA: 0 OK; 1 błąd; 2 argumenty. Bez sekretów w wyjściu.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

require_once __DIR__ . '/../../lib/identity/repo/SqlIdentityQueue.php';

/** Kolumny opisowe (nieczytane przez apply) — neutralizacja formuł arkusza. */
const IDENTITY_QUEUE_TEXT_COLUMNS = ['supplier_id', 'source_product_ref', 'product_name', 'suggested_code', 'suggested_evidence',
    'candidates', 'search_attempts'];

/** @return array{out: string, reason: ?string} */
function identity_queue_export_parse_args(array $argv): array
{
    $o = ['out' => null, 'reason' => null];
    foreach (array_slice($argv, 1) as $arg) {
        if (preg_match('/^--(out|reason)=(.+)\z/s', $arg, $m) !== 1) {
            throw new InvalidArgumentException("nieznany albo niepełny argument '{$arg}'");
        }
        if ($o[$m[1]] !== null) {
            throw new InvalidArgumentException("zduplikowana flaga '--{$m[1]}'");
        }
        $o[$m[1]] = $m[2];
    }
    if ($o['out'] === null) {
        throw new InvalidArgumentException('--out=<plik.csv> jest wymagane');
    }
    // pomyłka ścieżki nie może nadpisać istniejącego pliku (np. konfiguracji) — tylko NOWY plik .csv
    if (preg_match('/\.csv\z/i', $o['out']) !== 1) {
        throw new InvalidArgumentException('--out: wymagane rozszerzenie .csv');
    }
    if (file_exists($o['out'])) {
        throw new InvalidArgumentException('--out: plik już istnieje (eksport nie nadpisuje plików)');
    }
    if ($o['reason'] !== null && preg_match('/^[A-Z][A-Z0-9_]{0,39}\z/', $o['reason']) !== 1) {
        throw new InvalidArgumentException('--reason: kod reason_code (A-Z0-9_)');
    }

    return $o;
}

function identity_queue_cell(string $col, mixed $v): string
{
    $s = (string) $v;
    if (in_array($col, IDENTITY_QUEUE_TEXT_COLUMNS, true) && preg_match('/^[=+\-@\t\r]/', $s) === 1) {
        return "'" . $s;
    }

    return $s;
}

/** @param array<int, array<string, mixed>> $rows */
function identity_queue_write_csv(string $path, array $rows): void
{
    $fh = @fopen($path, 'wb');
    if ($fh === false) {
        throw new RuntimeException('zapis CSV nie powiódł się');
    }
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, SqlIdentityQueue::COLUMNS, ';');
    foreach ($rows as $r) {
        $line = [];
        foreach (SqlIdentityQueue::COLUMNS as $c) {
            $line[] = identity_queue_cell($c, $r[$c] ?? '');
        }
        fputcsv($fh, $line, ';');
    }
    fclose($fh);
}

/** @param array{out: string, reason: ?string} $opts */
function identity_queue_export_run(array $opts, PDO $pdo, callable $out): int
{
    $rows = (new SqlIdentityQueue($pdo))->exportRows($opts['reason']);
    identity_queue_write_csv($opts['out'], $rows);
    $by = [];
    foreach ($rows as $r) {
        $k = ($r['reason_code'] === '' ? '-' : $r['reason_code']) . '/' . ($r['suggested_action'] === '' ? '-' : $r['suggested_action']);
        $by[$k] = ($by[$k] ?? 0) + 1;
    }
    ksort($by);
    $out('queue rows=' . count($rows));
    foreach ($by as $k => $n) {
        $out('  ' . $k . '=' . $n);
    }
    $out('EXPORT ZAKONCZONY (tylko SELECT). Plik: ' . basename($opts['out']));

    return 0;
}

if (defined('IDENTITY_QUEUE_EXPORT_NO_MAIN')) {
    return;
}

try {
    $opts = identity_queue_export_parse_args($argv);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, 'STOP: ' . $e->getMessage() . "\n");
    exit(2);
}
$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../lib/Db.php';
try {
    $pdo = (new Db($config['db'] ?? []))->pdo();
    unset($config);
    $code = identity_queue_export_run($opts, $pdo, static function (string $l): void {
        echo $l, "\n";
    });
} catch (Throwable $e) {
    echo 'ERROR: ' . get_class($e) . ' w ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    $code = 1;
}
exit($code);
