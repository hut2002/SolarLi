<?php
declare(strict_types=1);

require_once __DIR__ . '/../IdentityInvariantException.php';

/**
 * Selektor INCREMENTAL workflow tożsamości — WYŁĄCZNIE SELECT, portowalny SQL (MariaDB + SQLite testów).
 *
 * NEW (zwykły przebieg / weekly) — produkt, którego workflow NIGDY nie ocenił:
 *   products.availability_status = 'present'
 *   AND products.allegro_category_id IN (zakres profilu)
 *   AND ( brak wiersza product_identity
 *         OR głowa PENDING bez oceny: verification_status = 'PENDING' AND last_evaluation_id IS NULL )
 *   ORDER BY (najpierw bez głowy, potem PENDING-retry), products.id; LIMIT = safety cap.
 * Źródłem prawdy „czy workflow już obsłużył produkt" jest stan tożsamości, NIE created_at. Głowa z oceną
 * (REVIEW / UNKNOWN / AUTO_CANDIDATE / ACCEPTED / NO_MPN / REJECTED) NIGDY nie wraca do zwykłego przebiegu —
 * także po zmianie fingerprintu (CHANGED) albo reguł (REVERIFY). Te wracają wyłącznie trybem maintenance
 * (maintenanceRows: jawna lista products.id, tylko produkty z oceną).
 * PENDING bez oceny = produkt po błędzie przejściowym (bootstrap bez publikacji) — wraca automatycznie.
 */
final class SqlIdentityNewProductSelector
{
    /** Pełny wiersz products: które kolumny są potrzebne (np. identyfikator u dostawcy), wie wyłącznie adapter profilu. */
    private const COLUMNS = 'p.*';

    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @param array<int, string> $scope products.allegro_category_id
     * @return array<int, array<string, mixed>>
     */
    public function selectNew(array $scope, int $limit): array
    {
        if ($limit < 1) {
            throw new IdentityInvariantException('SqlIdentityNewProductSelector: limit musi być >= 1');
        }
        [$in, $params] = self::scopeIn($scope);
        $sql = 'SELECT ' . self::COLUMNS . ' FROM products p LEFT JOIN product_identity pi ON pi.product_id = p.id'
            . " WHERE p.availability_status = 'present' AND p.allegro_category_id IN ({$in})"
            . " AND (pi.id IS NULL OR (pi.verification_status = 'PENDING' AND pi.last_evaluation_id IS NULL))"
            // NIGDY nieprzetworzone najpierw, retry PENDING potem: trwale przejściowe produkty (np. host za WAF) nie mogą
            // zająć całego limitu i zagłodzić nowych produktów (review kodu B+C, REQUIRED 1)
            . ' ORDER BY CASE WHEN pi.id IS NULL THEN 0 ELSE 1 END, p.id LIMIT ' . (int) $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Tryb maintenance (REVERIFY / CHANGED): wyłącznie jawnie podane produkty, present, w zakresie, Z OCENĄ.
     *
     * @param array<int, string> $scope
     * @param array<int, int>    $productIds
     * @return array<int, array<string, mixed>>
     */
    public function maintenanceRows(array $scope, array $productIds): array
    {
        if ($productIds === []) {
            throw new IdentityInvariantException('SqlIdentityNewProductSelector: maintenance wymaga jawnej listy products.id');
        }
        foreach ($productIds as $id) {
            if (!is_int($id) || $id < 1) {
                throw new IdentityInvariantException('SqlIdentityNewProductSelector: products.id musi być dodatnią liczbą całkowitą');
            }
        }
        [$in, $params] = self::scopeIn($scope);
        $ids = implode(', ', array_fill(0, count($productIds), '?'));
        $sql = 'SELECT ' . self::COLUMNS . ' FROM products p JOIN product_identity pi ON pi.product_id = p.id'
            . " WHERE p.availability_status = 'present' AND p.allegro_category_id IN ({$in})"
            . " AND pi.last_evaluation_id IS NOT NULL AND p.id IN ({$ids}) ORDER BY p.id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge($params, array_values($productIds)));

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Liczniki zakresu do podsumowania przebiegu (bez treści produktów).
     *
     * @param array<int, string> $scope
     * @return array{scope_present: int, scope_evaluated: int, scope_new: int, pending_heads: int, oldest_pending: ?string}
     */
    public function scopeCounts(array $scope): array
    {
        [$in, $params] = self::scopeIn($scope);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) AS present_total,'
            . ' SUM(CASE WHEN pi.last_evaluation_id IS NOT NULL THEN 1 ELSE 0 END) AS evaluated,'
            . " SUM(CASE WHEN pi.id IS NULL OR (pi.verification_status = 'PENDING' AND pi.last_evaluation_id IS NULL) THEN 1 ELSE 0 END) AS new_total,"
            . " SUM(CASE WHEN pi.verification_status = 'PENDING' AND pi.last_evaluation_id IS NULL THEN 1 ELSE 0 END) AS pending_heads,"
            . " MIN(CASE WHEN pi.verification_status = 'PENDING' AND pi.last_evaluation_id IS NULL THEN pi.created_at END) AS oldest_pending"
            . ' FROM products p LEFT JOIN product_identity pi ON pi.product_id = p.id'
            . " WHERE p.availability_status = 'present' AND p.allegro_category_id IN ({$in})");
        $stmt->execute($params);
        $r = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];

        return [
            'scope_present' => (int) ($r['present_total'] ?? 0),
            'scope_evaluated' => (int) ($r['evaluated'] ?? 0),
            'scope_new' => (int) ($r['new_total'] ?? 0),
            'pending_heads' => (int) ($r['pending_heads'] ?? 0),
            'oldest_pending' => isset($r['oldest_pending']) ? (string) $r['oldest_pending'] : null,
        ];
    }

    /**
     * @param array<int, string> $scope
     * @return array{0: string, 1: array<int, string>}
     */
    private static function scopeIn(array $scope): array
    {
        if ($scope === []) {
            throw new IdentityInvariantException('SqlIdentityNewProductSelector: pusty zakres profilu');
        }
        foreach ($scope as $c) {
            if (!is_string($c) || preg_match('/^\d{1,12}\z/', $c) !== 1) {
                throw new IdentityInvariantException('SqlIdentityNewProductSelector: zakres = liczbowe allegro_category_id (string)');
            }
        }

        return [implode(', ', array_fill(0, count($scope), '?')), array_values($scope)];
    }
}
