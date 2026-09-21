<?php
declare(strict_types=1);

require_once __DIR__ . '/../IdentityFingerprint.php';
require_once __DIR__ . '/../IdentityAdapterException.php';
require_once __DIR__ . '/../IdentityInvariantException.php';

/**
 * Adapter tożsamości dostawcy Jelonek/Shoper (frozen design v1 §5.3; plan v1 S4).
 *
 * ZAKRES (H0 / bootstrap): jedna deterministyczna ścieżka products.raw_json -> identity_fields
 * wymagane przez IdentityFingerprint::FIELDS + metadane głowy (supplier_id, source_product_ref,
 * product_id, availability). TA SAMA funkcja liczy fingerprint dla bootstrapu (H0/M2) i pipeline'u
 * (T2, „jedna implementacja użyta przez M2 i pipeline", plan v1 §5 FINGERPRINT).
 *
 * POZA ZAKRESEM (celowo, później): candidate extraction, discovery/attachments (fetch strony —
 * SEARCH ATTEMPTS, sieć), evidence, evaluation, brand resolution, decyzja, projekcja. Dlatego:
 *   - attachments := [] (jawna pusta wartość zgodna z frozen contract — discovery jest sieciowe
 *     i należy do późniejszego etapu; frozen fingerprint dopuszcza [] / null, brak KLUCZA = błąd);
 *   - supplier_own_code := null (Jelonek: brak feedu z kodem własnym, design §5.3 own_code=null).
 * Adapter NIE decyduje AUTO/REVIEW/UNKNOWN, NIE rozpoznaje marek, NIE wnioskuje producenta ani MPN
 * (design §5.3: to core + rejestr). producer_label to SUROWA etykieta dostawcy, nigdy dowód roli
 * producenta — brand_mode/Solarli nie może z niej wyniknąć OWN_PROVED (to ustala evaluation, nie H0).
 *
 * MAPOWANIE ŚCIEŻEK — potwierdzone na LIVE (yu7ru4_integrator.products, 858 wierszy, read-only):
 *   name              <- raw.translations.pl_PL.name              (858/858)
 *   short_description <- raw.translations.pl_PL.short_description  (858/858)
 *   description       <- raw.translations.pl_PL.description        (858/858)
 *   producer_label    <- raw.producer_name                        (857/858; ta sama wartość co
 *                          integrator.producer.producer_name wszędzie, gdzie oba są obecne — rozjazd
 *                          design §5.3 pozorny; kod produkcyjny = źródło prawdy. Jedyny wiersz bez
 *                          obu ścieżek: products.id=1630 / shoper 6321, availability='missing' (sierota)
 *                          -> producer_label = null, co jest FAKTEM, nie zgadywaniem)
 *   sku               <- raw.code                                 (858/858; == shoper_build productData['code'])
 *   ean               <- raw.ean                                  (858/858; bywa "" — wartość literalna)
 *   category_ref      <- raw.category_id                          (858/858; kategoria źródłowa Shoper, NIE allegro_category_id)
 *   product_page_url  <- raw.translations.pl_PL.permalink         (858/858; pełny URL absolutny; NIE $.permalink = 0/858)
 *   attachments       := []                                       (H0: bez discovery)
 *   supplier_own_code := null                                     (Jelonek: brak feedu)
 * Wartości oddawane LITERALNIE (bez trim/NFKC) — normalizacja żyje WYŁĄCZNIE w IdentityFingerprint,
 * żeby bootstrap i pipeline liczyły identyczny hash z jednej reguły.
 *
 * FAIL-CLOSED: raw_json nie-JSON / nie-obiekt -> IdentityAdapterException (nie ciche puste pola).
 * Kompletność: identity_fields ZAWSZE ma DOKŁADNIE IdentityFingerprint::FIELDS; brak mapowania dla
 * pola wymaganego przez FIELDS -> IdentityInvariantException (błąd adaptera, nie zgadywanie).
 */
final class JelonekShoperIdentityAdapter
{
    /** adapter.id (design §5.3); supplier_id głowy product_identity. */
    public const SUPPLIER_ID = 'jelonek_shoper';

    /**
     * Zbuduj wejście tożsamości dla jednego produktu.
     *
     * @param array<string, mixed> $productRow wiersz products: {id, shoper_product_id,
     *        availability_status, raw_json (string JSON albo już zdekodowana tablica)}
     * @return array{supplier_id: string, source_product_ref: string, product_id: int,
     *         availability: string, identity_fields: array<string, mixed>}
     */
    public function identityInput(array $productRow): array
    {
        // product_id / source_product_ref muszą być dodatnimi liczbami całkowitymi (products.id,
        // shoper_product_id = bigint unsigned na LIVE) — jawny fail-closed w adapterze, nie ciche 0.
        $productId = self::positiveInt($productRow['id'] ?? null, 'products.id');
        $shoperId = self::positiveInt($productRow['shoper_product_id'] ?? null, 'products.shoper_product_id');

        // availability_state głowy (LITERAL, NOTE-2) — POZA fingerprintem (design §5.2: bez availability).
        // Wymagane niepuste tutaj: czytelniejszy błąd niż dopiero w warstwie zapisu.
        $availability = $productRow['availability_status'] ?? null;
        if (!is_string($availability) || $availability === '') {
            throw new IdentityAdapterException('JelonekShoperIdentityAdapter: brak/puste products.availability_status');
        }

        $raw = $this->decodeRaw($productRow['raw_json'] ?? null);

        return [
            'supplier_id' => self::SUPPLIER_ID,
            'source_product_ref' => (string) $shoperId,
            'product_id' => $productId,
            'availability' => $availability,
            'identity_fields' => $this->identityFields($raw),
        ];
    }

    /**
     * identity_fields = DOKŁADNIE IdentityFingerprint::FIELDS (10 kluczy), wartości literalne z raw_json.
     *
     * @param array<string, mixed> $raw zdekodowany products.raw_json
     * @return array<string, mixed>
     */
    public function identityFields(array $raw): array
    {
        $fields = [
            'name' => $this->path($raw, 'translations', 'pl_PL', 'name'),
            'short_description' => $this->path($raw, 'translations', 'pl_PL', 'short_description'),
            'description' => $this->path($raw, 'translations', 'pl_PL', 'description'),
            'producer_label' => $this->path($raw, 'producer_name'),
            'sku' => $this->path($raw, 'code'),
            'ean' => $this->path($raw, 'ean'),
            'category_ref' => $this->path($raw, 'category_id'),
            'attachments' => [],          // H0: discovery poza zakresem; frozen contract dopuszcza []
            'product_page_url' => $this->path($raw, 'translations', 'pl_PL', 'permalink'),
            'supplier_own_code' => null,  // Jelonek: brak feedu z kodem własnym (design §5.3)
        ];

        // Kompletność względem frozen FIELDS: brak/nadmiar klucza = błąd adaptera, nie ciche zgadywanie.
        $expected = IdentityFingerprint::FIELDS;
        sort($expected);
        $actual = array_keys($fields);
        sort($actual);
        if ($actual !== $expected) {
            throw new IdentityInvariantException(
                'JelonekShoperIdentityAdapter: identity_fields != IdentityFingerprint::FIELDS'
                . ' (brakuje/nadmiar klucza — zaktualizuj adapter razem z FIELDS)'
            );
        }

        return $fields;
    }

    /**
     * Zejdź po ścieżce kluczy; zwróć wartość literalną albo null, gdy dowolny poziom nie istnieje
     * lub nie jest tablicą. Nie rzutuje wartości (fingerprint sam waliduje typ przez asString).
     *
     * @param array<string, mixed> $node
     */
    private function path(array $node, string ...$keys): mixed
    {
        $current = $node;
        foreach ($keys as $key) {
            if (!is_array($current) || !array_key_exists($key, $current)) {
                return null;
            }
            $current = $current[$key];
        }

        return $current;
    }

    /**
     * @param mixed $rawJson string JSON obiektu albo już zdekodowana tablica asocjacyjna
     * @return array<string, mixed>
     */
    private function decodeRaw(mixed $rawJson): array
    {
        if (is_array($rawJson)) {
            $decoded = $rawJson;
        } elseif (is_string($rawJson) && $rawJson !== '') {
            $decoded = json_decode($rawJson, true);
            if (!is_array($decoded)) {
                throw new IdentityAdapterException(
                    'JelonekShoperIdentityAdapter: products.raw_json nie jest poprawnym JSON-em obiektu — ' . json_last_error_msg()
                );
            }
        } else {
            throw new IdentityAdapterException('JelonekShoperIdentityAdapter: products.raw_json puste albo nie-string');
        }
        // Musi być OBIEKTEM produktu, nie listą ani pustym {} / [] (json_decode('{}') == [] w PHP; lista/pusta
        // dałaby głowę H0 z bezsensownym, identycznym fingerprintem). Kontrola dotyczy OBU wejść: string i tablica.
        if (array_is_list($decoded)) {
            throw new IdentityAdapterException('JelonekShoperIdentityAdapter: products.raw_json nie jest obiektem produktu (lista albo pusty)');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /** Dodatnia liczba całkowita (int albo string z samych cyfr, > 0); inaczej fail-closed. */
    private static function positiveInt(mixed $v, string $label): int
    {
        if (is_int($v)) {
            $n = $v;
        } elseif (is_string($v) && preg_match('/^\d+\z/', $v) === 1) {
            $n = (int) $v;
        } else {
            $shown = is_scalar($v) ? (string) $v : gettype($v);
            throw new IdentityAdapterException("JelonekShoperIdentityAdapter: {$label} nie jest dodatnią liczbą całkowitą ('{$shown}')");
        }
        if ($n <= 0) {
            throw new IdentityAdapterException("JelonekShoperIdentityAdapter: {$label} musi być > 0");
        }

        return $n;
    }
}
