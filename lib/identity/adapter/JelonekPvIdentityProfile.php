<?php
declare(strict_types=1);

require_once __DIR__ . '/../IdentityProfile.php';
require_once __DIR__ . '/../IdentityCandidateExtractor.php';
require_once __DIR__ . '/../IdentityNameGuards.php';
require_once __DIR__ . '/../evidence/PdfCodeMatcher.php';
require_once __DIR__ . '/../evidence/ManufacturerRegistry.php';
require_once __DIR__ . '/../evidence/OfficialManufacturerPdfSource.php';
require_once __DIR__ . '/../evidence/ShoperAttachmentPdfSource.php';
require_once __DIR__ . '/../evidence/ShoperProductFilesDiscovery.php';
require_once __DIR__ . '/../evidence/IdentitySourceHaltedException.php';
require_once __DIR__ . '/../IdentityAdapterException.php';
require_once __DIR__ . '/JelonekShoperIdentityAdapter.php';
require_once __DIR__ . '/IdentityClosureClassifier.php';

/**
 * PROFIL dostawcy Jelonek (Shoper) dla domeny fotowoltaiki — JEDYNE źródło reguł produkcyjnych specyficznych dla
 * tego dostawcy/branży (dotąd rozproszonych w scripts/manual/identity_closure_queue.php i identity_manufacturer_dryrun.php;
 * te skrypty delegują teraz tutaj). Rdzeń (IdentityProductProcessor, IdentityMpnRunner, kolejka) zna tylko IdentityProfile.
 *
 * Wiedza dostawcy (TYLKO tutaj): etykiety dystrybutorów (`Sklep Jelonek-dystrybutor`, `DB Invest Energy` — decyzja
 * operatora 2026-09-23, run B+C), prefiksy linii montażowych, marki spoza mapy producentów, tokeny specyfikacji,
 * zakres kategorii (initial enabled scope: Allegro 322024), ścieżki raw_json (JelonekShoperIdentityAdapter),
 * źródła evidence: załączniki produktu w Shoperze (PDF-first) -> oficjalne datasheety producentów z rejestru (fallback).
 *
 * Rejestr producentów (manufacturer_sources.json) = allowlista hostów i katalog dokumentów; jego lista
 * non_manufacturer_labels steruje WYŁĄCZNIE rozpoznaniem producenta (ManufacturerRegistry::resolve) i świadomie NIE jest
 * tu scalana z DISTRIBUTOR_LABELS (to zmieniłoby rozpoznanie 50 produktów DB Invest względem zamkniętego closure).
 *
 * Kandydaci: ekstraktor rdzenia + strażnicy nazwy (IdentityNameGuards) — klucze name_token po znaczniku
 * kompatybilności albo ucięte (końcówka kodu ze spacją / modyfikator wariantu) są zapisywane jako REJECTED
 * z rejection_reason (cand-v3) i NIE biorą udziału w dopasowaniu dokumentów.
 */
final class JelonekPvIdentityProfile implements IdentityProfile
{
    public const PROFILE_ID = 'jelonek_pv';

    /** Initial enabled scope (decyzja operatora, run B+C): wyłącznie Allegro 322024. */
    public const SCOPE_CATEGORY_IDS = ['322024'];

    /** Etykiety producenta dostawcy, które są dystrybutorem / linią dostawcy, nie marką urządzenia (lowercase). */
    public const DISTRIBUTOR_LABELS = ['sklep jelonek-dystrybutor', 'db invest energy'];

    /**
     * Tokeny SPECYFIKACJI, nie kody katalogowe (heurystyka kolejki, wyprowadzona z nazw LIVE 322024): wymiar klucz=wartość
     * (`L=50MM`, `H-40MM`), liczba z jednostką (`6MM2`, `2MPPT`, `15STOPNI`, `3-FAZOWY`), wymiary (`40X40X3-`, `L59X59X3`,
     * `C140X70X3`, `40CMX40CM`), stopień ochrony (`IP65`), chemia (`LIFEPO4`), normy kabli (`H1Z2Z2`, `H1Z2Z2-K`, `H07V-K`).
     * Forma z myślnikiem wymaga >= 2 cyfr, a normy kabli są wymienione wprost — kody `T-1`, `B-4`, `H5G`, `H3PRO` zostają
     * kodami (review kodu NB2).
     */
    public const SPEC_TOKEN = '/^([LHTWDB]\s?=\s?\d.*|[LHTWDB]\s?-\s?\d{2,}([.,\/]\d+)*(MM|CM|M)?|\d+([.,\/]\d+)?-?(MM2?|CM|M|KG|KWH|KWP|KW|WP|W|V|A|AH|MPPT|STOPNI|FAZOWY|FAZ|WARSTW|LAYERS|MB|SZT)|[A-Z]?\d+(MM|CM)?(X\d+([.,]\d+)?(MM|CM)?)+-?|IP\d{2}|LIFEP[O0]4|H07[A-Z]{1,3}-[KRU]|H1Z2Z2(-K)?)\z/u';

    /**
     * Marki widoczne w nazwach 322024 BEZ etykiety producenta w mapie dostawcy (obserwacja LIVE 2026-09-23) — tylko
     * po to, by produkt marki nie trafił do NO_MPN_CANDIDATE / UNKNOWN; nie weryfikuje producenta ani domeny.
     */
    public const EXTRA_BRANDS = ['kstar', 'stäubli', 'staubli', 'tongwei', 'gcl', 'qn-solar', 'ecobss', 'chisage', 'hanover',
        'sunova', 'thurnova', 'ampere', 'anglo', 'ulica', 'solaredge', 'elpar'];

    /** Prefiksy linii montażowych dostawcy w nazwie (pierwszy token, także po `NOWY - ` i w `[...]`; LIVE 322024). */
    public const SUPPLIER_LINE_PREFIXES = ['EMS', 'AERO', 'KG', 'KG-DPH', 'KG-DPV', 'KG_JPV', 'PROD', 'BG', 'CARPORT'];

    /** Słowa zbyt ogólne, by pierwszy wyraz nazwy producenta był tokenem marki. */
    public const GENERIC_WORDS = ['solar', 'energy', 'power', 'sklep', 'invest'];

    /** rejection_reason kandydatów odrzuconych strażnikami nazwy (cand-v3; kolumna varchar(40)). */
    public const REJ_COMPAT_REFERENCE = 'COMPAT_REFERENCE';
    public const REJ_PARTIAL_CODE = 'PARTIAL_CODE';

    private JelonekShoperIdentityAdapter $adapter;
    /** @var array<int, string> */
    private array $brandWords;
    /** @var callable(array<int, array<string, mixed>>): PdfEvidenceSource|null */
    private $attachmentsFactory;
    private ?PdfEvidenceSource $attachments = null;

    /**
     * @param array<string, string> $producers mapa producer_id -> nazwa (logs/shoper_producers_map.json)
     * @param (callable(array<int, array<string, mixed>>): PdfEvidenceSource)|null $attachmentsFactory
     *        buduje źródło załączników dla wybranych produktów (listing u dostawcy); null = BEZ ścieżki załączników
     *        (jawna decyzja wołającego — np. pilot bez API dostawcy; wejście produkcyjne jej wymaga)
     */
    public function __construct(
        private readonly ManufacturerRegistry $registry,
        private readonly array $producers,
        private readonly OfficialManufacturerPdfSource $manufacturerSource,
        ?callable $attachmentsFactory
    ) {
        $this->adapter = new JelonekShoperIdentityAdapter();
        $this->brandWords = self::brandWords($producers);
        $this->attachmentsFactory = $attachmentsFactory;
    }

    public function profileId(): string
    {
        return self::PROFILE_ID;
    }

    public function scopeCategoryIds(): array
    {
        return self::SCOPE_CATEGORY_IDS;
    }

    public function identityInput(array $productRow): array
    {
        return $this->adapter->identityInput($productRow);
    }

    public function prepare(array $productRows): void
    {
        $this->attachments = null;
        if ($this->attachmentsFactory !== null && $productRows !== []) {
            $this->attachments = ($this->attachmentsFactory)($productRows);
        }
    }

    public function plan(array $productRow, array $identityInput): array
    {
        $m = self::classifyManufacturer($productRow, $this->producers, $this->registry);
        $name = $m['name'];
        $cands = IdentityCandidateExtractor::extract($identityInput['identity_fields']);
        $compat = array_fill_keys(IdentityNameGuards::compatReferenced($name, $cands), true);
        $partial = array_fill_keys(IdentityNameGuards::partialSpacedCodes($name, $cands), true);

        $persist = [];
        $search = [];
        foreach ($cands as $c) {
            $guarded = $c['candidate_source'] === 'name_token' && (isset($compat[$c['candidate_key']]) || isset($partial[$c['candidate_key']]));
            if (!$guarded) {
                $search[] = $c;
            } elseif ($c['rejection_reason'] === null) {
                $c['rejection_reason'] = isset($compat[$c['candidate_key']]) ? self::REJ_COMPAT_REFERENCE : self::REJ_PARTIAL_CODE;
            }
            $persist[] = $c;
        }

        return [
            'candidates' => $persist,
            'search_candidates' => $search,
            // zestaw: kody w nazwie należą do komponentów — żadnego wyszukiwania (decyzja biznesowa DECIDE_BUNDLE)
            'search' => $m['class'] !== IdentityClosureClassifier::BUSINESS,
            'source_product' => ['manufacturer_key' => $m['key']] + $productRow,
            'facts' => [
                'name' => $name, 'label' => $m['label'], 'mfr_class' => $m['class'], 'manufacturer_key' => $m['key'],
                'candidate_codes' => self::codes($name, $cands), 'brand_hit' => self::brandHit($name, $this->brandWords),
                'distributor_label' => self::isDistributor($m['label']), 'supplier_line' => self::supplierLine($name),
            ],
        ];
    }

    public function evidenceSources(): array
    {
        return $this->attachments !== null ? [$this->attachments, $this->manufacturerSource] : [$this->manufacturerSource];
    }

    public function classify(array $facts, ?array $resolved): array
    {
        $r = IdentityClosureClassifier::classify($facts + ['verified_code' => $resolved['code'] ?? null]);

        return ['class' => $r['class'], 'action' => $r['action']];
    }

    public function haltedSources(): array
    {
        $out = [];
        foreach ($this->manufacturerSource->haltedHosts() as $host => $why) {
            $out['manufacturer:' . $host] = $why;
        }
        $halted = $this->attachments !== null && method_exists($this->attachments, 'halted') ? $this->attachments->halted() : null;
        if (is_string($halted)) {
            $out['supplier_attachments'] = $halted;
        }
        ksort($out);

        return $out;
    }

    // ------------------------------------------------------------------ reguły dostawcy (pure, statyczne)

    /**
     * Klasyfikacja producenta jednego produktu bez sieci (dawniej identity_mfr_classify).
     *
     * @param array<string, mixed> $row
     * @param array<string, string> $producers
     * @return array{class: string, name: string, label: ?string, key: ?string, via: ?string, reason: ?string}
     */
    public static function classifyManufacturer(array $row, array $producers, ManufacturerRegistry $reg): array
    {
        $raw = is_string($row['raw_json'] ?? null) ? json_decode($row['raw_json'], true) : ($row['raw_json'] ?? null);
        $name = is_array($raw) ? (string) ($raw['translations']['pl_PL']['name'] ?? '') : '';
        $pid = is_array($raw) ? (string) ($raw['producer_id'] ?? '') : '';
        $label = $producers[$pid] ?? null;
        $base = ['name' => $name, 'label' => $label, 'key' => null, 'via' => null, 'reason' => null];
        if (IdentityNameGuards::isKit($name)) {
            return ['class' => 'BUSINESS_DECISION_REQUIRED'] + $base;
        }
        $res = $reg->resolve($label, $name);
        if ($res['key'] === null) {
            return ['class' => $res['reason'] === 'NOT_IN_REGISTRY' ? 'NOT_IN_REGISTRY' : 'NO_MANUFACTURER', 'reason' => $res['reason']] + $base;
        }
        if ($reg->documents($res['key']) === []) {
            return ['class' => 'NO_OFFICIAL_DOCUMENT', 'key' => $res['key'], 'via' => $res['via']] + $base;
        }

        return ['class' => 'BATCH', 'key' => $res['key'], 'via' => $res['via']] + $base;
    }

    /**
     * Słownik tokenów marek z nazw producentów dostawcy (pełna fraza + pierwszy wyraz >= 3 znaki, nie ogólny).
     *
     * @param array<string, string> $producers
     * @return array<int, string>
     */
    public static function brandWords(array $producers): array
    {
        $w = [];
        foreach ($producers as $name) {
            $n = mb_strtolower(trim($name), 'UTF-8');
            if ($n === '' || in_array($n, self::DISTRIBUTOR_LABELS, true)) {
                continue;
            }
            $w[$n] = true;
            $first = (string) (preg_split('/\s+/u', $n)[0] ?? '');
            if (mb_strlen($first, 'UTF-8') >= 3 && !in_array($first, self::GENERIC_WORDS, true)) {
                $w[$first] = true;
            }
        }
        foreach (self::EXTRA_BRANDS as $b) {
            $w[$b] = true;
        }
        $out = array_keys($w);
        sort($out, SORT_STRING);

        return $out;
    }

    /**
     * Zdekodowany JSON mapy producentów dostawcy (logs/shoper_producers_map.json: {"map": {producer_id: nazwa|{name}}})
     * -> producer_id => nazwa. Brak obiektu `map` = wyjątek (fail-closed, bez pustego słownika marek).
     *
     * @return array<string, string>
     */
    public static function producersFromMap(mixed $decoded): array
    {
        $map = is_array($decoded) ? ($decoded['map'] ?? null) : null;
        if (!is_array($map) || $map === [] || array_is_list($map)) {
            throw new InvalidArgumentException("mapa producentów: brak obiektu 'map'");
        }
        $out = [];
        foreach ($map as $id => $name) {
            if (is_array($name)) {
                $name = $name['name'] ?? null;
            }
            if (preg_match('/^\d{1,10}\z/', (string) $id) === 1 && is_string($name) && trim($name) !== '') {
                $out[(string) $id] = $name;
            }
        }

        return $out;
    }

    /** Etykieta producenta dostawcy to dystrybutor / linia montażowa, nie marka urządzenia. */
    public static function isDistributor(?string $label): bool
    {
        return $label !== null && in_array(mb_strtolower(trim($label), 'UTF-8'), self::DISTRIBUTOR_LABELS, true);
    }

    public static function supplierLine(string $name): bool
    {
        $n = preg_replace('/^\s*(NOWY\s*-\s*)?\[?/iu', '', $name) ?? $name;
        $first = strtoupper((string) (preg_split('/[\s\]"]+/u', trim($n))[0] ?? ''));

        return in_array($first, self::SUPPLIER_LINE_PREFIXES, true);
    }

    /** @param array<int, string> $brandWords */
    public static function brandHit(string $name, array $brandWords): bool
    {
        $n = mb_strtolower($name, 'UTF-8');
        foreach ($brandWords as $b) {
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($b, '/') . '(?![\p{L}\p{N}])/u', $n) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kody-kandydaci z NAZWY (name_token): dopasowywalne, nie wymiar, nie token specyfikacji, bez odwołań kompatybilności
     * i końcówek kodów ze spacją. SKU dostawcy (local_sku) NIE jest tu liczony (nie przesądza klasy).
     *
     * @param array<int, array<string, mixed>> $cands wynik IdentityCandidateExtractor::extract (bez strażników)
     * @return array<int, string>
     */
    public static function codes(string $name, array $cands): array
    {
        $drop = array_fill_keys(array_merge(IdentityNameGuards::compatReferenced($name, $cands), IdentityNameGuards::partialSpacedCodes($name, $cands)), true);
        $out = [];
        foreach ($cands as $c) {
            $k = (string) $c['candidate_key'];
            if ($c['candidate_source'] !== 'name_token' || $c['rejection_reason'] !== null || !PdfCodeMatcher::isMatchableKey($k)
                || isset($drop[$k]) || preg_match(self::SPEC_TOKEN, $k) === 1) {
                continue;
            }
            $out[$k] = true;
        }

        return array_keys($out);
    }

    /**
     * Klucze kandydatów, z którymi może się wiązać evidence (wszystko poza name_token odrzuconymi przez strażników).
     *
     * @param array<int, array<string, mixed>> $cands
     * @return array<int, string>
     */
    public static function bindableKeys(string $name, array $cands): array
    {
        $drop = array_fill_keys(array_merge(IdentityNameGuards::compatReferenced($name, $cands), IdentityNameGuards::partialSpacedCodes($name, $cands)), true);
        $out = [];
        foreach ($cands as $c) {
            if ($c['candidate_source'] !== 'name_token' || !isset($drop[$c['candidate_key']])) {
                $out[] = (string) $c['candidate_key'];
            }
        }

        return $out;
    }

    /** @param array<int, array<string, mixed>> $cands */
    public static function supplierSku(array $cands): ?string
    {
        foreach ($cands as $c) {
            if ($c['candidate_source'] === 'local_sku') {
                return (string) $c['candidate_code'];
            }
        }

        return null;
    }

    /**
     * Host storefrontu z permalinków RAW: dokładnie jeden host, https — inaczej wyjątek (bez zgadywania).
     *
     * @param iterable<array<string, mixed>> $rawRows wiersze src_shoper_products (product_id, data_json)
     */
    public static function storefrontFromRaw(iterable $rawRows): string
    {
        $hosts = [];
        foreach ($rawRows as $row) {
            $d = is_string($row['data_json'] ?? null) ? json_decode($row['data_json'], true) : ($row['data_json'] ?? null);
            foreach (is_array($d['translations'] ?? null) ? $d['translations'] : [] as $tr) {
                $p = is_array($tr) ? ($tr['permalink'] ?? null) : null;
                if (!is_string($p)) {
                    continue;
                }
                $u = parse_url($p);
                if (!is_array($u) || ($u['scheme'] ?? '') !== 'https' || !isset($u['host'])) {
                    throw new InvalidArgumentException('permalink RAW nie jest adresem https');
                }
                $hosts[strtolower($u['host'])] = true;
            }
        }
        if (count($hosts) !== 1) {
            throw new InvalidArgumentException('permalinki RAW wskazują ' . count($hosts) . ' hostów (oczekiwany dokładnie 1)');
        }

        return 'https://' . array_key_first($hosts);
    }

    /**
     * Fabryka źródła załączników dla wybranych produktów: RAW wybranych produktów -> kotwica storefrontu (host z RAW MUSI
     * równać się hostowi podanemu przez operatora) -> pełny listing product-files (GET, fail-closed) -> przypisanie
     * przez translation_id -> ShoperAttachmentPdfSource. Listing niepełny / host niezgodny = IdentitySourceHaltedException
     * (błąd przejściowy przebiegu: nic nie jest publikowane, produkty zostają NEW).
     *
     * @param callable(array<int, int>): array<int, array<string, mixed>> $rawRowsLoader shoper_product_id[] -> wiersze RAW
     * @param callable(string): array<string, mixed> $apiGet GET listy product-files (auth w środku)
     * @param callable(string): array<string, mixed> $fetchPdf PdfHttpFetcher::fetch (allowlista = kotwica)
     * @param callable(string): array{status: string, text: ?string} $extract
     * @param callable(int): void $sleepMs
     * @return callable(array<int, array<string, mixed>>): PdfEvidenceSource
     */
    public static function attachmentSourceFactory(callable $rawRowsLoader, callable $apiGet, string $apiBase, string $storefrontHost,
        callable $fetchPdf, callable $extract, callable $sleepMs, int $maxPages = 40, int $listThrottleMs = 1500): callable
    {
        return static function (array $productRows) use ($rawRowsLoader, $apiGet, $apiBase, $storefrontHost, $fetchPdf, $extract, $sleepMs,
            $maxPages, $listThrottleMs): PdfEvidenceSource {
            $ids = array_values(array_unique(array_map(static fn(array $p): int => (int) $p['shoper_product_id'], $productRows)));
            $raw = $rawRowsLoader($ids);
            try {
                $storefront = self::storefrontFromRaw($raw);
            } catch (InvalidArgumentException $e) {
                throw new IdentitySourceHaltedException('ATTACHMENTS_STOREFRONT_UNRESOLVED');
            }
            if (parse_url($storefront, PHP_URL_HOST) !== $storefrontHost) {
                throw new IdentitySourceHaltedException('ATTACHMENTS_STOREFRONT_ANCHOR_MISMATCH');
            }
            $translationMap = ShoperProductFilesDiscovery::translationMap($raw);
            $r = ShoperProductFilesDiscovery::fetchAll($apiGet, $apiBase, $maxPages, $sleepMs, $listThrottleMs);
            if ($r['status'] !== 'OK') {
                throw new IdentitySourceHaltedException('ATTACHMENTS_LISTING_' . $r['status']);
            }
            $att = ShoperProductFilesDiscovery::attribute($r['files'], $translationMap);
            $source = new ShoperAttachmentPdfSource($att['by_product'], $storefront, $fetchPdf, $extract, $sleepMs);
            // produkt bez wiersza RAW: jego pliki nie dają się przypisać (translation_id) — ocena „bez załączników" byłaby
            // cichym fałszem; fail-closed błąd PRODUKTU (runner: errors++, produkt zostaje NEW), bez zatrzymania reszty
            $withRaw = array_fill_keys(array_map(static fn(array $row): int => (int) $row['product_id'], $raw), true);
            $missing = array_values(array_filter($ids, static fn(int $id): bool => !isset($withRaw[$id])));

            return $missing === [] ? $source : new class ($source, $missing) implements PdfEvidenceSource {
                /** @param array<int, int> $missing */
                public function __construct(private readonly PdfEvidenceSource $inner, private readonly array $missing)
                {
                }

                public function documentsFor(array $product): array
                {
                    if (in_array((int) ($product['shoper_product_id'] ?? 0), $this->missing, true)) {
                        throw new IdentityAdapterException('ATTACHMENTS_RAW_ROW_MISSING');
                    }

                    return $this->inner->documentsFor($product);
                }

                public function halted(): ?string
                {
                    return $this->inner instanceof ShoperAttachmentPdfSource ? $this->inner->halted() : null;
                }
            };
        };
    }
}
