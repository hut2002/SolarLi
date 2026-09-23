<?php
declare(strict_types=1);

require_once __DIR__ . '/../IdentityProfile.php';
require_once __DIR__ . '/../IdentityProductProcessor.php';
require_once __DIR__ . '/../IdentityRulesVersion.php';
require_once __DIR__ . '/../IdentityInvariantException.php';
require_once __DIR__ . '/../evidence/IdentitySourceHaltedException.php';
require_once __DIR__ . '/../repo/SqlIdentityState.php';
require_once __DIR__ . '/../repo/SqlIdentityBootstrap.php';
require_once __DIR__ . '/../repo/SqlIdentityEvaluationPublisher.php';
require_once __DIR__ . '/../repo/SqlManufacturerAliasReader.php';
require_once __DIR__ . '/../repo/SqlIdentityNewProductSelector.php';

/**
 * GENERYCZNY przebieg workflow tożsamości (weekly / backfill / maintenance) — bez wiedzy o dostawcy i branży
 * (IdentityProfile), bez AI, bez AutoAccept. Zapis WYŁĄCZNIE przez istniejące writery: SqlIdentityBootstrap (głowa
 * PENDING), SqlIdentityEvaluationPublisher (ocena DONE + kandydaci + evidence); decyzje = osobne narzędzie operatora
 * (SqlIdentityDecisionWriter). Runner nie zna SqlIdentityDecisionWriter i niczego nie akceptuje.
 *
 * TRYBY:
 *   dry-run (domyślny)  ZERO zapisu do bazy (bez sys_sync_runs, sys_logs, bootstrapu, publikacji) i bez blokady
 *                       (dry-run nie może zablokować zaplanowanego przebiegu apply); źródła evidence = GET.
 *   apply               CronLock -> domknięcie osieroconych przebiegów `running` tego joba -> sys_sync_runs running
 *                       -> produkty NEW (limit) -> per produkt: bootstrap + publikacja albo PENDING (retry) -> finalizacja.
 *   maintenance=reverify WYŁĄCZNIE jawnie (lista products.id, tylko produkty z oceną): triage publishera rozstrzyga
 *                       CHANGED / REVERIFY (supersede decyzji ACTIVE). Weekly NIGDY go nie używa.
 *
 * KAŻDY PRODUKT OSOBNO (izolacja): błąd produktu = errors++, produkt zostaje NEW/PENDING; transakcje są per writer,
 * więc crash w połowie paczki zostawia produkty przetworzone jako DONE, a resztę jako NEW (żaden stan pośredni).
 * Błąd przejściowy (IdentityProductProcessor::OUTCOME_RETRY) = bootstrap PENDING bez oceny -> wraca w kolejnym
 * przebiegu. Listing źródła niepełny (profil prepare) = przebieg `failed`, nic nie opublikowane.
 *
 * KODY: 0 OK / LOCKED; 1 błąd (przebieg albo >= 1 produkt); 3 przebieg niepełny (retry przejściowe albo źródło zatrzymane).
 * sys_sync_runs.status: complete = pętla zakończona bez błędów produktów; failed = błąd produktu, przerwanie (utrata
 * połączenia z bazą, niepełne przygotowanie źródeł) albo wyjątek przebiegu. Liczniki zawsze w meta.
 * Selektor: najpierw produkty bez głowy, potem PENDING-retry (trwale przejściowe nie głodzą nowych).
 */
final class IdentityMpnRunner
{
    public const LOCK_NAME = 'identity_mpn_run';
    public const RUN_SOURCE = 'identity';
    public const RUN_ENTITY = 'mpn';
    public const MAINTENANCE_REVERIFY = 'reverify';
    public const DEFAULT_LIMIT = 100;
    public const MAX_LIMIT = 1000;
    private const ERROR_SAMPLES = 20;

    /** @var callable(): bool */
    private $acquireLock;
    /** @var callable(): string */
    private $clock;
    /** @var callable(string): void */
    private $out;
    /** @var (callable(string, string, array<string, mixed>): void)|null */
    private $sysLog;

    /**
     * @param callable(): bool   $acquireLock blokada joba (CronLock::acquire(LOCK_NAME, 0)); używana tylko w apply
     * @param callable(): string $clock       'Y-m-d H:i:s'
     * @param callable(string): void $out     linia raportu (stdout / plik logu), bez sekretów
     * @param (callable(string, string, array<string, mixed>): void)|null $sysLog sys_logs (Logger) — tylko apply
     */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly IdentityProfile $profile,
        callable $acquireLock,
        callable $clock,
        callable $out,
        ?callable $sysLog = null
    ) {
        $this->acquireLock = $acquireLock;
        $this->clock = $clock;
        $this->out = $out;
        $this->sysLog = $sysLog;
    }

    /**
     * @param array{apply?: bool, limit?: int, maintenance?: ?string, product_ids?: ?array<int, int>} $opts
     * @return array{status: string, exit_code: int, run_id: ?int, summary: array<string, mixed>}
     */
    public function run(array $opts): array
    {
        $apply = (bool) ($opts['apply'] ?? false);
        $limit = (int) ($opts['limit'] ?? self::DEFAULT_LIMIT);
        $maintenance = $opts['maintenance'] ?? null;
        $productIds = $opts['product_ids'] ?? null;
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new IdentityInvariantException('IdentityMpnRunner: limit poza zakresem 1..' . self::MAX_LIMIT);
        }
        if ($maintenance !== null && $maintenance !== self::MAINTENANCE_REVERIFY) {
            throw new IdentityInvariantException("IdentityMpnRunner: nieznany tryb maintenance '{$maintenance}'");
        }
        if (($maintenance === null) !== ($productIds === null)) {
            throw new IdentityInvariantException('IdentityMpnRunner: lista products.id wyłącznie razem z trybem maintenance');
        }

        $mode = $apply ? 'APPLY' : 'DRY-RUN';
        if ($apply && !($this->acquireLock)()) {
            ($this->out)('LOCKED: inny przebieg ' . self::LOCK_NAME . ' trwa — koniec bez pracy');

            return ['status' => 'LOCKED', 'exit_code' => 0, 'run_id' => null, 'summary' => ['mode' => $mode]];
        }

        $scope = $this->profile->scopeCategoryIds();
        $summary = [
            'mode' => $mode, 'profile' => $this->profile->profileId(), 'scope' => $scope, 'maintenance' => $maintenance,
            'rules_version' => IdentityRulesVersion::current(), 'limit' => $limit,
            'selected' => 0, 'processed' => 0, 'published_review' => 0, 'published_unknown' => 0, 'would_publish' => 0,
            'pending_transient' => 0, 'skipped_not_present' => 0, 'skipped_already_processed' => 0, 'publisher_refused' => [],
            'errors' => 0, 'classes' => [], 'suggested_actions' => [], 'retry_reasons' => [], 'docs' => [], 'halted_hosts' => [],
            'orphans_reaped' => 0, 'error_samples' => [],
        ];
        $runId = null;
        try {
            $selector = new SqlIdentityNewProductSelector($this->pdo);
            $registryHash = (new SqlManufacturerAliasReader($this->pdo))->registryHash();
            $before = $selector->scopeCounts($scope);
            $summary['scope_before'] = $before;
            $summary['registry_hash'] = substr($registryHash, 0, 12);
            if ($apply) {
                $summary['orphans_reaped'] = $this->reapOrphans();
                $runId = $this->startRun($summary);
            }

            $rows = $maintenance !== null ? $selector->maintenanceRows($scope, $productIds) : $selector->selectNew($scope, $limit);
            $summary['selected'] = count($rows);
            // weekly: produkty z oceną nie są wybierane — to jest dokładnie „already processed"
            $summary['skipped_already_processed'] = $maintenance === null ? $before['scope_evaluated'] : 0;
            ($this->out)("{$mode} profile={$summary['profile']} scope=" . implode(',', $scope) . ' selected=' . count($rows)
                . ' scope_present=' . $before['scope_present'] . ' scope_evaluated=' . $before['scope_evaluated']
                . ' scope_new=' . $before['scope_new'] . ' limit=' . $limit . ($maintenance !== null ? ' maintenance=' . $maintenance : ''));

            if ($rows !== []) {
                try {
                    $this->profile->prepare($rows);
                } catch (IdentitySourceHaltedException $e) {
                    $summary['pending_transient'] = count($rows);
                    $summary['retry_reasons'] = ['PREPARE_' . self::safeCode($e->getMessage()) => count($rows)];
                    $summary['halted_hosts'] = $this->profile->haltedSources();
                    ($this->out)('STOP: przygotowanie źródeł niepełne (' . self::safeCode($e->getMessage()) . ') — nic nie opublikowano, produkty zostają NEW');

                    return $this->finish($runId, 'failed', 3, $summary, $selector, $scope);
                }
            }

            $processor = new IdentityProductProcessor($this->profile);
            $state = new SqlIdentityState($this->pdo);
            $bootstrap = new SqlIdentityBootstrap($this->pdo);
            $publisher = new SqlIdentityEvaluationPublisher($this->pdo, $state);
            foreach ($rows as $row) {
                $pid = (int) ($row['id'] ?? 0);
                try {
                    $res = $processor->process($row, ($this->clock)());
                    foreach ($res['docs'] as $st => $n) {
                        $summary['docs'][$st] = ($summary['docs'][$st] ?? 0) + $n;
                    }
                    if ($res['outcome'] === IdentityProductProcessor::OUTCOME_SKIP) {
                        $summary['skipped_not_present']++;
                        continue;
                    }
                    $summary['processed']++;
                    if ($res['outcome'] === IdentityProductProcessor::OUTCOME_RETRY) {
                        $summary['pending_transient']++;
                        $summary['retry_reasons'][$res['reason']] = ($summary['retry_reasons'][$res['reason']] ?? 0) + 1;
                        if ($apply && $maintenance === null) {
                            // głowa PENDING bez oceny = jawny ślad „próbowano, retry"; produkt nadal NEW
                            $bootstrap->bootstrapHead($this->profile->identityInput($row), $registryHash, null, ($this->clock)());
                        }
                        ($this->out)("product id={$pid} RETRY reason={$res['reason']}");
                        continue;
                    }
                    $class = (string) $res['class'];
                    $suggested = (string) $res['classification']['suggested_action'];
                    $summary['classes'][$class] = ($summary['classes'][$class] ?? 0) + 1;
                    $summary['suggested_actions'][$suggested] = ($summary['suggested_actions'][$suggested] ?? 0) + 1;
                    $line = "product id={$pid} class={$class} suggested={$suggested} candidates=" . count($res['candidates'])
                        . ' evidence=' . count($res['evidence']) . ($res['resolved'] !== null ? ' resolved=' . $res['resolved']['code']
                        . ' via=' . $res['resolved']['source_type'] : '');
                    if (!$apply) {
                        $summary['would_publish']++;
                        ($this->out)($line . ' DRY-RUN');
                        continue;
                    }
                    $now = ($this->clock)();
                    $boot = $bootstrap->bootstrapHead($res['input'], $registryHash, null, $now);
                    $pub = $publisher->publish([
                        'identity_id' => (int) $boot['identity_id'],
                        'adapter' => $res['input'],
                        'code' => ['rules_version' => IdentityRulesVersion::current(), 'registry_hash' => $registryHash, 'enabled_paths' => [],
                            'freshness_days' => null, 'now' => new \DateTimeImmutable($now)],
                        'candidates' => $res['candidates'],
                        'evidence' => $res['evidence'],
                        'classification' => $res['classification'],
                        'run_id' => $runId,
                        'now' => $now,
                    ]);
                    if ($pub['status'] === SqlIdentityEvaluationPublisher::STATUS_PUBLISHED) {
                        $pub['result_status'] === 'UNKNOWN' ? $summary['published_unknown']++ : $summary['published_review']++;
                        ($this->out)($line . ' PUBLISHED evaluation_id=' . $pub['evaluation_id'] . ' result=' . $pub['result_status']);
                    } else {
                        $key = $pub['status'] . ($pub['code'] !== null ? ':' . $pub['code'] : '');
                        $summary['publisher_refused'][$key] = ($summary['publisher_refused'][$key] ?? 0) + 1;
                        ($this->out)($line . ' ' . $key);
                    }
                } catch (\Throwable $e) {
                    $summary['errors']++;
                    if (count($summary['error_samples']) < self::ERROR_SAMPLES) {
                        $summary['error_samples'][] = 'product_id=' . $pid . ' ' . self::safeException($e);
                    }
                    ($this->out)("product id={$pid} ERROR " . self::safeException($e));
                    if (self::isConnectionLost($e)) {
                        // połączenie z bazą zerwane (np. wait_timeout po długiej fazie sieciowej): każdy kolejny produkt
                        // skończyłby się tym samym błędem — przerwij paczkę; produkty zostają NEW (review db B+C, R1)
                        $summary['connection_lost'] = true;
                        ($this->out)('STOP: połączenie z bazą utracone — przebieg przerwany, pozostałe produkty zostają NEW');

                        return $this->finish($runId, 'failed', 1, $summary, null, $scope);
                    }
                }
            }
            $summary['halted_hosts'] = $this->profile->haltedSources();
            $exit = $summary['errors'] > 0 ? 1 : (($summary['pending_transient'] > 0 || $summary['halted_hosts'] !== []) ? 3 : 0);

            // `complete` wyłącznie bez błędów produktów (inne joby: complete = wszystkie bramki przeszły; review kodu NB1)
            return $this->finish($runId, $summary['errors'] > 0 ? 'failed' : 'complete', $exit, $summary, $selector, $scope);
        } catch (\Throwable $e) {
            $summary['errors']++;
            $summary['error_samples'][] = 'run ' . self::safeException($e);
            ($this->out)('ERROR: przebieg przerwany ' . self::safeException($e));

            return $this->finish($runId, 'failed', 1, $summary, null, $scope);
        }
    }

    /**
     * @param array<string, mixed> $summary
     * @param array<int, string>   $scope
     * @return array{status: string, exit_code: int, run_id: ?int, summary: array<string, mixed>}
     */
    private function finish(?int $runId, string $status, int $exit, array $summary, ?SqlIdentityNewProductSelector $selector, array $scope): array
    {
        if ($selector !== null) {
            try {
                $after = $selector->scopeCounts($scope);
                $summary['scope_after'] = $after;
                $summary['oldest_pending'] = $after['oldest_pending'];
            } catch (\Throwable $e) {
                $summary['scope_after'] = null;
            }
        }
        ksort($summary['classes']);
        ksort($summary['suggested_actions']);
        ksort($summary['docs']);
        $summary['run_status'] = $status;
        $summary['exit_code'] = $exit;
        if ($runId !== null) {
            $this->finalizeRun($runId, $status, $summary);
        }
        if ($this->sysLog !== null && $summary['mode'] === 'APPLY') {
            try {
                ($this->sysLog)($status === 'complete' && $exit === 0 ? 'info' : ($exit === 3 ? 'warn' : 'error'), 'SUMMARY', $summary + ['run_id' => $runId]);
            } catch (\Throwable $e) {
                ($this->out)('WARN: zapis sys_logs nie powiódł się ' . self::safeException($e));
            }
        }
        ($this->out)('summary ' . json_encode(array_diff_key($summary, ['error_samples' => 1]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach ($summary['error_samples'] as $s) {
            ($this->out)('error ' . $s);
        }

        return ['status' => $status, 'exit_code' => $exit, 'run_id' => $runId, 'summary' => $summary];
    }

    /** Osierocone `running` TEGO joba (crash / kill) — bezpieczne wyłącznie pod blokadą joba (apply). */
    private function reapOrphans(): int
    {
        $stmt = $this->pdo->prepare("UPDATE sys_sync_runs SET status = 'failed', finished_at = ? WHERE source = ? AND entity = ? AND status = 'running'");
        $stmt->execute([($this->clock)(), self::RUN_SOURCE, self::RUN_ENTITY]);

        return $stmt->rowCount();
    }

    /** @param array<string, mixed> $summary */
    private function startRun(array $summary): int
    {
        $meta = self::json(['profile' => $summary['profile'], 'scope' => $summary['scope'], 'limit' => $summary['limit'],
            'maintenance' => $summary['maintenance'], 'rules_version' => $summary['rules_version']]);
        $stmt = $this->pdo->prepare("INSERT INTO sys_sync_runs (cycle_id, source, entity, started_at, status, meta) VALUES (NULL, ?, ?, ?, 'running', ?)");
        $stmt->execute([self::RUN_SOURCE, self::RUN_ENTITY, ($this->clock)(), $meta]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $summary */
    private function finalizeRun(int $runId, string $status, array $summary): void
    {
        try {
            $stmt = $this->pdo->prepare('UPDATE sys_sync_runs SET finished_at = ?, status = ?, items_seen = ?, distinct_seen = ?, meta = ? WHERE id = ?');
            $stmt->execute([($this->clock)(), $status, (int) $summary['selected'],
                (int) $summary['published_review'] + (int) $summary['published_unknown'], self::json($summary), $runId]);
        } catch (\Throwable $e) {
            ($this->out)('WARN: finalizacja sys_sync_runs nie powiodła się ' . self::safeException($e));
        }
    }

    /** @param array<string, mixed> $v */
    private static function json(array $v): ?string
    {
        $j = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return $j === false ? null : $j; // kolumna meta ma CHECK json_valid: brak meta lepszy niż złamany JSON
    }

    /** Wyjątek bez treści (bez wiadomości: może nieść dane produktu / URL): klasa + plik:linia. */
    public static function safeException(\Throwable $e): string
    {
        return get_class($e) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    /**
     * Zerwane połączenie MySQL/MariaDB (2006 server has gone away, 2013 lost connection) gdziekolwiek w łańcuchu
     * wyjątków (writery opakowują PDOException w IdentityAdapterException).
     */
    public static function isConnectionLost(\Throwable $e): bool
    {
        for ($x = $e; $x !== null; $x = $x->getPrevious()) {
            if ($x instanceof \PDOException) {
                $driverCode = (int) ($x->errorInfo[1] ?? 0);
                if (in_array($driverCode, [2006, 2013], true)
                    || preg_match('/server has gone away|lost connection to (mysql|mariadb|server)/i', $x->getMessage()) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function safeCode(string $s): string
    {
        return preg_match('/^[A-Z0-9_]{1,60}\z/', $s) === 1 ? $s : 'UNSPECIFIED';
    }
}
