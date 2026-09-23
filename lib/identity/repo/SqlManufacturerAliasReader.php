<?php
declare(strict_types=1);

require_once __DIR__ . '/../IdentityRegistryHash.php';

/**
 * READ path rejestru aliasów producentów (M1) — WYŁĄCZNIE SELECT. registry_hash = IdentityRegistryHash::compute
 * na wierszach canonical tabeli manufacturer_aliases (filtr is_active i kanonizacja żyją w IdentityRegistryHash).
 * Pusta tabela -> EMPTY_REGISTRY_HASH (ta sama wartość co jawny PILOT OVERRIDE `--allow-empty-registry`, więc
 * głowa pilota 3478 nie zmienia statusu przez samo przejście na ten reader). Runner produkcyjny NIE używa overridu.
 *
 * Rejestr hostów / dokumentów (lib/identity/data/manufacturer_sources.json) to INNE pojęcie: allowlista requestów
 * i katalog datasheetów profilu — nie wchodzi do registry_hash (jego wersję niesie człon host-vN rules_version).
 */
final class SqlManufacturerAliasReader
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function rows(): array
    {
        $stmt = $this->pdo->query('SELECT manufacturer_id, alias_key, match_kind, supplier_scope, is_active FROM manufacturer_aliases ORDER BY id');
        $rows = $stmt === false ? [] : $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    public function registryHash(): string
    {
        return IdentityRegistryHash::compute($this->rows());
    }
}
