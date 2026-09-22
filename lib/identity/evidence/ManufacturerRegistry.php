<?php
declare(strict_types=1);

/**
 * Rejestr producentów dla fallbacku MPN: producent -> ZWERYFIKOWANE domeny oficjalne -> oficjalne dokumenty.
 * PURE (zero DB / sieci / zegara). Dane: lib/identity/data/manufacturer_sources.json (kształt aliasów zgodny
 * z tabelą manufacturer_aliases: SUPPLIER_PRODUCER_LABEL, BRAND_TOKEN, OFFICIAL_DOMAIN — tabela na LIVE ma
 * 0 wierszy; seed do bazy = osobna bramka zapisu, nie ten moduł).
 *
 * WERYFIKACJA DOMENY (fail-closed, liczona przy wczytaniu, nie brana z pliku):
 *   VERIFIED  <=> >= 2 RÓŻNE typy sygnałów z SIGNAL_TYPES, każdy z niepustym ref i checked_at (YYYY-MM-DD).
 *   Host dopuszczony <=> jawnie wpisany pod zweryfikowaną domeną i równy jej albo jej subdomeną.
 *   Dokument dopuszczony <=> https, bez userinfo/query/fragmentu, host dopuszczony dla TEGO producenta.
 *   Wszystko inne jest odrzucane (lista rejected() z powodem) — nazwa producenta ani RAW nie wyznaczają hosta.
 *
 * ROZPOZNANIE PRODUCENTA PRODUKTU (resolve):
 *   1. etykieta producenta dostawcy (mapa producer_id -> nazwa) = SUPPLIER_PRODUCER_LABEL rejestru;
 *      gdy nazwa produktu zawiera token marki INNEGO producenta z rejestru -> CONFLICT (brak producenta);
 *   2. brak etykiety albo etykieta z listy non_manufacturer_labels (np. dystrybutor) -> token marki w nazwie;
 *      dokładnie jeden producent -> BRAND_TOKEN; więcej -> AMBIGUOUS;
 *   3. etykieta obecna, ale nieznana rejestrowi -> NOT_IN_REGISTRY (bez zgadywania po nazwie).
 */
final class ManufacturerRegistry
{
    public const SIGNAL_TYPES = ['wikidata_p856', 'printed_in_datasheet', 'tls_ov_org', 'operator_attested'];
    public const MIN_SIGNAL_TYPES = 2;

    /** @var array<string, array<string, mixed>> */
    private array $manufacturers = [];

    /** @var array<int, array{manufacturer: string, what: string, reason: string}> */
    private array $rejected = [];

    /** @var array<int, string> etykiety dostawcy, które NIE są producentem (np. dystrybutor) */
    private array $nonManufacturerLabels = [];

    /**
     * @param array<string, mixed> $data zdekodowany JSON rejestru
     */
    public static function fromArray(array $data): self
    {
        if (($data['schema'] ?? null) !== 'manufacturer_sources/v1' || !is_array($data['manufacturers'] ?? null)) {
            throw new InvalidArgumentException('ManufacturerRegistry: nieznany schemat albo brak listy manufacturers');
        }
        $r = new self();
        foreach ((array) ($data['non_manufacturer_labels'] ?? []) as $l) {
            if (is_string($l) && trim($l) !== '') {
                $r->nonManufacturerLabels[] = self::labelKey($l);
            }
        }
        foreach ($data['manufacturers'] as $i => $m) {
            $key = is_array($m) ? ($m['key'] ?? null) : null;
            if (!is_string($key) || preg_match('/^[a-z0-9_]{2,40}\z/', $key) !== 1 || isset($r->manufacturers[$key])) {
                throw new InvalidArgumentException("ManufacturerRegistry: manufacturers[{$i}] bez poprawnego, unikalnego key");
            }
            $hosts = [];
            $domains = [];
            foreach ((array) ($m['official_domains'] ?? []) as $d) {
                $domain = is_array($d) ? (string) ($d['domain'] ?? '') : '';
                $verified = self::isDnsName($domain) && self::verified((array) ($d['signals'] ?? []));
                $domains[$domain] = $verified;
                if (!$verified) {
                    $r->rejected[] = ['manufacturer' => $key, 'what' => $domain, 'reason' => 'DOMAIN_NOT_VERIFIED'];
                    continue;
                }
                foreach ((array) ($d['hosts'] ?? []) as $h) {
                    if (is_string($h) && self::isDnsName($h) && ($h === $domain || str_ends_with($h, '.' . $domain))) {
                        $hosts[$h] = true;
                    } else {
                        $r->rejected[] = ['manufacturer' => $key, 'what' => (string) (is_string($h) ? $h : ''), 'reason' => 'HOST_NOT_UNDER_DOMAIN'];
                    }
                }
            }
            $docs = [];
            foreach ((array) ($m['documents'] ?? []) as $doc) {
                $url = is_array($doc) ? (string) ($doc['url'] ?? '') : '';
                $p = parse_url($url);
                $host = is_array($p) ? strtolower((string) ($p['host'] ?? '')) : '';
                if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass']) || isset($p['query'])
                    || isset($p['fragment']) || !isset($hosts[$host])) {
                    $r->rejected[] = ['manufacturer' => $key, 'what' => $url, 'reason' => 'DOCUMENT_HOST_NOT_VERIFIED'];
                    continue;
                }
                if (!is_string($doc['found_via'] ?? null) || trim($doc['found_via']) === '') {
                    $r->rejected[] = ['manufacturer' => $key, 'what' => $url, 'reason' => 'DOCUMENT_WITHOUT_PROVENANCE'];
                    continue;
                }
                $docs[$url] = ['url' => $url, 'kind' => (string) ($doc['kind'] ?? 'datasheet'), 'covers' => (string) ($doc['covers'] ?? '')];
            }
            ksort($docs, SORT_STRING);
            $r->manufacturers[$key] = [
                'key' => $key,
                'canonical_name' => (string) ($m['canonical_name'] ?? $key),
                'labels' => array_map(self::labelKey(...), array_filter((array) ($m['supplier_producer_labels'] ?? []), 'is_string')),
                'brand_tokens' => array_values(array_filter(array_map(
                    static fn($t): string => is_string($t) ? mb_strtoupper(trim($t), 'UTF-8') : '',
                    (array) ($m['brand_tokens'] ?? [])
                ), static fn(string $t): bool => mb_strlen($t, 'UTF-8') >= 2)),
                'hosts' => array_keys($hosts),
                'domains' => $domains,
                'documents' => array_values($docs),
            ];
        }

        return $r;
    }

    /** @return array<int, string> */
    public function officialHosts(string $key): array
    {
        return $this->manufacturers[$key]['hosts'] ?? [];
    }

    /** @return array<int, string> wszystkie dopuszczone hosty (allowlista fetchera) */
    public function allHosts(): array
    {
        $h = [];
        foreach ($this->manufacturers as $m) {
            foreach ($m['hosts'] as $x) {
                $h[$x] = true;
            }
        }
        $out = array_keys($h);
        sort($out, SORT_STRING);

        return $out;
    }

    /** @return array<int, array{url: string, kind: string, covers: string}> */
    public function documents(string $key): array
    {
        return $this->manufacturers[$key]['documents'] ?? [];
    }

    public function canonicalName(string $key): ?string
    {
        return $this->manufacturers[$key]['canonical_name'] ?? null;
    }

    /** @return array<int, array{manufacturer: string, what: string, reason: string}> */
    public function rejected(): array
    {
        return $this->rejected;
    }

    /** @return array<string, array<string, bool>> producent -> domena -> VERIFIED */
    public function domainStatus(): array
    {
        $out = [];
        foreach ($this->manufacturers as $k => $m) {
            $out[$k] = $m['domains'];
        }

        return $out;
    }

    /**
     * @return array{key: ?string, via: ?string, reason: ?string}
     */
    public function resolve(?string $supplierLabel, string $productName): array
    {
        $byToken = $this->brandTokenHits($productName);
        $label = $supplierLabel !== null && trim($supplierLabel) !== '' ? self::labelKey($supplierLabel) : null;
        if ($label !== null && !in_array($label, $this->nonManufacturerLabels, true)) {
            $byLabel = [];
            foreach ($this->manufacturers as $k => $m) {
                if (in_array($label, $m['labels'], true)) {
                    $byLabel[] = $k;
                }
            }
            if ($byLabel === []) {
                return ['key' => null, 'via' => null, 'reason' => 'NOT_IN_REGISTRY'];
            }
            if (count($byLabel) > 1) {
                return ['key' => null, 'via' => null, 'reason' => 'AMBIGUOUS'];
            }
            $others = array_diff($byToken, $byLabel);
            if ($others !== []) {
                return ['key' => null, 'via' => null, 'reason' => 'CONFLICT'];
            }

            return ['key' => $byLabel[0], 'via' => 'SUPPLIER_PRODUCER_LABEL', 'reason' => null];
        }
        if (count($byToken) === 1) {
            return ['key' => $byToken[0], 'via' => 'BRAND_TOKEN', 'reason' => null];
        }

        return ['key' => null, 'via' => null, 'reason' => $byToken === [] ? 'NONE' : 'AMBIGUOUS'];
    }

    /** @return array<int, string> klucze producentów, których token marki występuje w nazwie jako osobne słowo */
    private function brandTokenHits(string $productName): array
    {
        $name = mb_strtoupper($productName, 'UTF-8');
        $hits = [];
        foreach ($this->manufacturers as $k => $m) {
            foreach ($m['brand_tokens'] as $t) {
                if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($t, '/') . '(?![\p{L}\p{N}])/u', $name) === 1) {
                    $hits[] = $k;
                    break;
                }
            }
        }

        return $hits;
    }

    /** @param array<int, mixed> $signals */
    private static function verified(array $signals): bool
    {
        $types = [];
        foreach ($signals as $s) {
            if (!is_array($s)) {
                continue;
            }
            $t = $s['type'] ?? null;
            $ref = $s['ref'] ?? null;
            $at = $s['checked_at'] ?? null;
            if (in_array($t, self::SIGNAL_TYPES, true) && is_string($ref) && trim($ref) !== ''
                && is_string($at) && preg_match('/^\d{4}-\d{2}-\d{2}\z/', $at) === 1) {
                $types[$t] = true;
            }
        }

        return count($types) >= self::MIN_SIGNAL_TYPES;
    }

    private static function isDnsName(string $h): bool
    {
        return preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+\z/', $h) === 1;
    }

    private static function labelKey(string $l): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $l) ?? $l), 'UTF-8');
    }
}
