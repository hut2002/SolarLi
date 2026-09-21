<?php
declare(strict_types=1);

require_once __DIR__ . '/../IdentityFingerprint.php';
require_once __DIR__ . '/../IdentityRulesVersion.php';
require_once __DIR__ . '/../IdentityAdapterException.php';
require_once __DIR__ . '/../IdentityInvariantException.php';

/**
 * Bootstrap głowy product_identity (H0 / M2) — warstwa PERSISTENCE (lib/identity/repo/, plan v1 S5).
 *
 * Tworzy JEDNĄ głowę PENDING per produkt, wtedy i tylko wtedy, gdy jeszcze jej nie ma. To NIE jest
 * publikacja DONE/FAILED ani decyzja — H0 to stan sprzed pierwszej oceny (v4.1 §3.12: M2 = jedyny
 * wyjątek od „głowę pisze wyłącznie recompute_head", ograniczony do wierszy PENDING /
 * last_evaluation_id IS NULL; I19 zachowany, głowa jest POZA I7/T-N14, bo nie ma E do odbudowy).
 *
 * WARTOŚCI H0 — frozen (DDL plan v1 §"jak powstają identity heads"; v4.1 §3.12; schema §3.3 A3):
 *   revision = 0, verification_status = 'PENDING', last_evaluation_id = NULL (CHECK ck_pi_pending:
 *   PENDING <=> last_evaluation_id IS NULL), accepted_* = NULL, projection_status = 'PENDING',
 *   manufacturer_type = 'UNKNOWN', identity_class = 'UNKNOWN', manufacturer_id = NULL,
 *   identity_fingerprint = IdentityFingerprint::compute(identity_fields) TĄ SAMĄ funkcją co pipeline,
 *   rules_version = IdentityRulesVersion::current(), availability_state = adapter.availability (LITERAL).
 * manufacturer_type/identity_class = 'UNKNOWN' to STAN H0, nie wynik heurystyki — żadnego automatycznego
 * OWN_PROVED (rolę własną dowodzi dopiero decyzja/evaluation, nigdy bootstrap).
 *
 * registry_hash: przekazywany PRZEZ wołającego (RegistryHash::current() po M1). Bootstrap GO NIE liczy
 * — RegistryHash to osobny, późniejszy komponent (plan v1 S5, tu jeszcze niezaimplementowany); H0 nie
 * może zgadywać jego wartości, więc jest wejściem (kontrakt, nie zgadywanie).
 *
 * IDEMPOTENCJA + UNIQUE (schema §3.3 A3): uq_pi_supplier_ref (supplier_id, source_product_ref) oraz
 * uq_pi_product (product_id). Bootstrap NAJPIERW sprawdza obie osie i:
 *   - obie puste                          -> INSERT H0 (CREATED),
 *   - istnieje głowa tej pary i wskazuje TEN product_id -> NO-OP (EXISTS; NIE nadpisujemy, dowolny status),
 *   - para wskazuje INNY product_id / product zajęty przez INNĄ parę -> KONFLIKT: fail-closed, zero
 *     zapisu (IdentityInvariantException) — nie „przepinamy" po cichu produktu.
 * UNIQUE bazy jest OSTATECZNYM zabezpieczeniem także dla wyścigu (równoległy INSERT -> naruszenie
 * UNIQUE -> wyjątek -> fail-closed), więc żaden cichy re-pin nie przejdzie nawet między SELECT a INSERT.
 *
 * FAIL-CLOSED: dowolny błąd -> ROLLBACK -> wyjątek; NIGDY częściowy zapis. Bootstrap NIE mutuje
 * istniejących wierszy (zero UPDATE) i nie dotyka żadnej tabeli poza product_identity.
 */
final class SqlIdentityBootstrap
{
    public const T_IDENTITY = 'product_identity';

    private \PDO $pdo;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Utwórz głowę H0, jeśli jeszcze nie istnieje. Idempotentne; wykrywa konflikt osi UNIQUE.
     *
     * @param array{supplier_id: string, source_product_ref: string, product_id: int,
     *              availability: string, identity_fields: array<string, mixed>} $input adapter.identityInput()
     * @param string      $registryHash RegistryHash::current() (po M1) — NIE liczony tutaj
     * @param string|null $rulesVersion domyślnie IdentityRulesVersion::current()
     * @param string|null $now          domyślnie date('Y-m-d H:i:s')
     * @return array{status: string, identity_id: int, created: bool}  status: 'CREATED' | 'EXISTS'
     */
    public function bootstrapHead(array $input, string $registryHash, ?string $rulesVersion = null, ?string $now = null): array
    {
        $supplierId = self::requireString($input, 'supplier_id');
        $sourceRef = self::requireString($input, 'source_product_ref');
        $productId = self::requirePositiveInt($input, 'product_id');
        $availability = self::requireString($input, 'availability');
        if (!isset($input['identity_fields']) || !is_array($input['identity_fields'])) {
            throw new IdentityAdapterException('SqlIdentityBootstrap: brak identity_fields w wejściu adaptera');
        }
        // registry_hash to char(64) sha256 (jak identity_fingerprint) — waliduj KSZTAŁT, nie tylko "niepuste".
        // Krótszy string byłby po cichu dopełniony spacjami w CHAR(64) (por. RTRIM w idem_key/dedup_key DDL)
        // i dawał błędne późniejsze porównania registry_hash (IdentityTriage 3(g)). Bootstrap go NIE liczy.
        if (preg_match('/^[0-9a-f]{64}\z/', $registryHash) !== 1) {
            throw new IdentityAdapterException('SqlIdentityBootstrap: registry_hash musi być 64-znakowym hexem sha256 lowercase (char(64), jak hash(\'sha256\')) — długość ' . strlen($registryHash));
        }

        $fingerprint = IdentityFingerprint::compute($input['identity_fields']);
        $rulesVersion ??= IdentityRulesVersion::current();
        $now ??= date('Y-m-d H:i:s');

        if ($this->pdo->inTransaction()) {
            throw new IdentityInvariantException('SqlIdentityBootstrap: PDO już w transakcji — bootstrap prowadzi własną');
        }

        $this->pdo->beginTransaction();
        try {
            $byRef = $this->headBy('supplier_id = ? AND source_product_ref = ?', [$supplierId, $sourceRef]);
            $byProduct = $this->headBy('product_id = ?', [$productId]);

            if ($byRef !== null) {
                if ((int) $byRef['product_id'] !== $productId) {
                    // para (supplier_id, source_product_ref) już wskazuje INNY produkt — cichy re-pin zabroniony
                    throw new IdentityInvariantException(
                        'SqlIdentityBootstrap: konflikt uq_pi_supplier_ref — (' . $supplierId . ', ' . $sourceRef
                        . ') wskazuje product_id=' . (int) $byRef['product_id'] . ', żądano ' . $productId
                    );
                }
                // ta sama para i ten sam produkt: spójność drugiej osi (UNIQUE product_id) obowiązkowa
                if ($byProduct === null || (int) $byProduct['id'] !== (int) $byRef['id']) {
                    throw new IdentityInvariantException(
                        'SqlIdentityBootstrap: niespójność osi UNIQUE — głowa pary nie zgadza się z głową product_id=' . $productId
                    );
                }
                $this->pdo->commit();

                return ['status' => 'EXISTS', 'identity_id' => (int) $byRef['id'], 'created' => false];
            }

            if ($byProduct !== null) {
                // product_id już zajęty przez INNĄ parę (supplier_id/source_product_ref) — cichy re-pin zabroniony
                throw new IdentityInvariantException(
                    'SqlIdentityBootstrap: konflikt uq_pi_product — product_id=' . $productId
                    . ' już należy do (' . (string) $byProduct['supplier_id'] . ', ' . (string) $byProduct['source_product_ref'] . ')'
                );
            }

            $identityId = $this->insertHead($supplierId, $sourceRef, $productId, $fingerprint, $rulesVersion, $registryHash, $availability, $now);
            $this->pdo->commit();

            return ['status' => 'CREATED', 'identity_id' => $identityId, 'created' => true];
        } catch (\PDOException $e) {
            $this->rollBackQuietly();
            // Wyścig: równoległy INSERT narusza uq_pi_supplier_ref / uq_pi_product (SQLSTATE 23000) =
            // TEN SAM konflikt, który wcześniejszy SELECT klasyfikuje jako IdentityInvariantException.
            // Zachowaj spójną klasę (spójny fail_reason w przyszłej warstwie publikacji, NOTE-3), nie ADAPTER_ERROR.
            if ((string) $e->getCode() === '23000') {
                throw new IdentityInvariantException('SqlIdentityBootstrap: naruszenie więzu integralności przy INSERT (wyścig UNIQUE?) — ' . $e->getMessage(), 0, $e);
            }
            throw new IdentityAdapterException('SqlIdentityBootstrap: błąd PDO — ' . $e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            $this->rollBackQuietly();
            throw $e;
        }
    }

    /**
     * @param array<int, scalar> $params
     * @return array<string, mixed>|null
     */
    private function headBy(string $where, array $params): ?array
    {
        $stmt = $this->run('SELECT * FROM ' . self::T_IDENTITY . ' WHERE ' . $where . ' LIMIT 2', $params);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === [] || $rows === false) {
            return null;
        }
        if (count($rows) > 1) {
            throw new IdentityInvariantException('SqlIdentityBootstrap: > 1 głowa po kluczu jednoznacznym (UNIQUE naruszony) — ' . $where);
        }

        /** @var array<string, mixed> $head */
        $head = $rows[0];

        return $head;
    }

    private function insertHead(
        string $supplierId,
        string $sourceRef,
        int $productId,
        string $fingerprint,
        string $rulesVersion,
        string $registryHash,
        string $availability,
        string $now
    ): int {
        // Kolumny H0 jawnie; kolumny nullowalne pominięte = NULL (accepted_*, manufacturer_id,
        // last_evaluation_id, confidence, reason_code, suggested_action, retry_after_signal,
        // last_evaluated_at, freshness_checked_at, component_codes_json, projection_error, projected_at).
        $cols = [
            'supplier_id' => $supplierId,
            'source_product_ref' => $sourceRef,
            'product_id' => $productId,
            'revision' => 0,
            'identity_fingerprint' => $fingerprint,
            'rules_version' => $rulesVersion,
            'registry_hash' => $registryHash,
            'availability_state' => $availability,
            'manufacturer_type' => 'UNKNOWN',
            'identity_class' => 'UNKNOWN',
            'verification_status' => 'PENDING',
            'projection_status' => 'PENDING',
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $names = array_keys($cols);
        $placeholders = array_fill(0, count($names), '?');
        $sql = 'INSERT INTO ' . self::T_IDENTITY . ' (' . implode(', ', $names) . ') VALUES (' . implode(', ', $placeholders) . ')';
        $this->run($sql, array_values($cols));

        return (int) $this->pdo->lastInsertId();
    }

    private function rollBackQuietly(): void
    {
        if ($this->pdo->inTransaction()) {
            try {
                $this->pdo->rollBack();
            } catch (\Throwable) {
                // rollback na zerwanej transakcji — nie maskuj pierwotnego błędu
            }
        }
    }

    /**
     * Przygotuj + wykonaj; fail-closed niezależnie od trybu błędów PDO.
     * @param array<int, scalar> $params
     */
    private function run(string $sql, array $params): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        if ($stmt === false) {
            throw new IdentityAdapterException('SqlIdentityBootstrap: prepare() nieudany — ' . $sql);
        }
        if ($stmt->execute($params) === false) {
            throw new IdentityAdapterException('SqlIdentityBootstrap: execute() nieudany — ' . $sql);
        }

        return $stmt;
    }

    /** @param array<string, mixed> $input */
    private static function requireString(array $input, string $key): string
    {
        $v = $input[$key] ?? null;
        if ($v === null || $v === '') {
            throw new IdentityAdapterException("SqlIdentityBootstrap: brak wymaganego pola {$key}");
        }

        return (string) $v;
    }

    /** Dodatnia liczba całkowita (int albo string z samych cyfr, > 0); inaczej fail-closed (nie ciche 0). */
    private static function requirePositiveInt(array $input, string $key): int
    {
        $v = $input[$key] ?? null;
        if (is_int($v)) {
            $n = $v;
        } elseif (is_string($v) && preg_match('/^\d+\z/', $v) === 1) {
            $n = (int) $v;
        } else {
            $shown = is_scalar($v) ? (string) $v : gettype($v);
            throw new IdentityAdapterException("SqlIdentityBootstrap: {$key} nie jest dodatnią liczbą całkowitą ('{$shown}')");
        }
        if ($n <= 0) {
            throw new IdentityAdapterException("SqlIdentityBootstrap: {$key} musi być > 0");
        }

        return $n;
    }
}
