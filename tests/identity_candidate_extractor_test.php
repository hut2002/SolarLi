<?php
declare(strict_types=1);
/**
 * Testy IdentityCandidateExtractor — deterministyczny ekstraktor KANDYDATÓW (nie MPN) z identity_fields.
 *
 * Uruchomienie:  php -d extension=intl tests/identity_candidate_extractor_test.php
 *                (candidateKey/nfkc wymagają ext/intl)
 *
 * ZERO DB / config / sieci — wejścia inline. Pokrycie C1-C12 z briefu MPN PILOT CORE:
 *   C1 determinizm, C2 kolejność tokenów bez wpływu, C3 SKU = kandydat (nigdy accepted), C4 sufiks czasowy
 *   odrzucony przez ISTNIEJĄCE reguły, C5 EAN, C6 SOLARLI-DEFAULT, C7 token ilości (x10), C8 dedup, C9 provenance,
 *   C10 brak normalizacji poza IdentityNormalizer, C11 czystość (statycznie + brak efektów), C12 zero hardcode pilota.
 */

require_once __DIR__ . '/../lib/identity/IdentityCandidateExtractor.php';

$zaliczone = 0;
$bledy = [];

function sprawdz(string $nazwa, bool $warunek, string $szczegol = ''): void
{
    global $zaliczone, $bledy;
    if ($warunek) {
        $zaliczone++;
        echo "  PASS  {$nazwa}\n";
    } else {
        $bledy[] = $nazwa . ($szczegol !== '' ? " — {$szczegol}" : '');
        echo "  FAIL  {$nazwa}" . ($szczegol !== '' ? " — {$szczegol}" : '') . "\n";
    }
}

function rzuca(callable $fn): string
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return get_class($e);
    }

    return '';
}

if (!class_exists(\Normalizer::class)) {
    echo "FAIL  brak ext/intl — uruchom: php -d extension=intl tests/identity_candidate_extractor_test.php\n";
    exit(2);
}

/** identity_fields o kształcie adaptera (10 kluczy FIELDS); nadpisania per test. */
function pola(array $o = []): array
{
    return $o + [
        'name' => 'Falownik hybrydowy XYZ-8K-HYB 8kW, wifi (3 fazy)',
        'short_description' => 's',
        'description' => 'd',
        'producer_label' => 'Producent',
        'sku' => 'XYZ-8K-HYB',
        'ean' => '',
        'category_id' => 130,
        'category_ref' => 130,
        'attachments' => [],
        'product_page_url' => 'https://example.invalid/p/1',
        'supplier_own_code' => null,
    ];
}

/** @return array<int, string> "source:key" */
function klucze(array $cands): array
{
    return array_map(static fn(array $c): string => $c['candidate_source'] . ':' . $c['candidate_key'], $cands);
}

echo "C1/C2. determinizm i kolejność\n";
$a = IdentityCandidateExtractor::extract(pola());
$b = IdentityCandidateExtractor::extract(pola());
sprawdz('C1: ten sam input -> identyczny output', $a === $b);
sprawdz('C1: SKU + token nazwy wykryte', klucze($a) === ['local_sku:XYZ-8K-HYB', 'name_token:XYZ-8K-HYB'], implode(',', klucze($a)));
$c = IdentityCandidateExtractor::extract(pola(['name' => 'wifi (3 fazy), 8kW XYZ-8K-HYB Falownik hybrydowy']));
sprawdz('C2: przestawione tokeny nazwy -> ten sam wynik', $c === $a);
$d = IdentityCandidateExtractor::extract(pola(['name' => 'Zestaw AAA-2 i BBB-1 oraz CCC-3']));
sprawdz('C2: tokeny posortowane po kluczu (strcmp), niezależnie od kolejności w nazwie',
    klucze($d) === ['local_sku:XYZ-8K-HYB', 'name_token:AAA-2', 'name_token:BBB-1', 'name_token:CCC-3'], implode(',', klucze($d)));
$e = IdentityCandidateExtractor::extract(pola(['name' => 'Zestaw CCC-3 oraz BBB-1 i AAA-2']));
sprawdz('C2: odwrotna kolejność w nazwie -> identyczna lista', $e === $d);
sprawdz('C2: local_sku zawsze przed name_token (rank źródła)', $a[0]['candidate_source'] === 'local_sku');

echo "C3. SKU jest kandydatem, nigdy prawdą\n";
$sku = $a[0];
sprawdz('C3: kandydat local_sku ma rejection_reason null (PROPOSED), a nie żaden status accepted', $sku['rejection_reason'] === null
    && !array_key_exists('status', $sku) && !array_key_exists('accepted', $sku) && !array_key_exists('accepted_code', $sku));
sprawdz('C3: wynik nie zawiera żadnego klucza sugerującego akceptację', !preg_match('/accept|verified|truth/i', implode(',', array_keys($sku))));

echo "C4-C7. reguły z IdentityCandidateRules (nie duplikowane)\n";
$ts = IdentityCandidateExtractor::extract(pola(['sku' => 'Jinko 560W_20250805103618', 'name' => 'Panel 560W']));
sprawdz('C4: sku z sufiksem czasowym -> kandydat z rejection_reason TIMESTAMP_SUFFIX (zachowany z provenance, nie wyrzucony)',
    count($ts) === 1 && $ts[0]['candidate_source'] === 'local_sku' && $ts[0]['rejection_reason'] === IdentityCandidateRules::REJ_TIMESTAMP_SUFFIX, json_encode($ts));
$ean = IdentityCandidateExtractor::extract(pola(['sku' => '5901234123457', 'name' => 'Produkt']));
sprawdz('C5: sku = goły EAN-13 -> rejection_reason EAN', count($ean) === 1 && $ean[0]['rejection_reason'] === IdentityCandidateRules::REJ_EAN);
$def = IdentityCandidateExtractor::extract(pola(['sku' => 'SOLARLI-DEFAULT', 'name' => 'Produkt']));
sprawdz('C6: SOLARLI-DEFAULT -> rejection_reason DEFAULT_PLACEHOLDER', count($def) === 1 && $def[0]['rejection_reason'] === IdentityCandidateRules::REJ_DEFAULT_PLACEHOLDER);
$qty = IdentityCandidateExtractor::extract(pola(['sku' => 'Śruba M8x25 x10', 'name' => 'Śruba imbusowa M8x25 x10 szt']));
$qtyMap = [];
foreach ($qty as $q) {
    $qtyMap[$q['candidate_source'] . ':' . $q['candidate_key']] = $q['rejection_reason'];
}
sprawdz('C7: sku "Śruba M8x25 x10" -> CONTAINS_QTY (I5 z reguł)', ($qtyMap['local_sku:ŚRUBA M8X25 X10'] ?? '?') === IdentityCandidateRules::REJ_CONTAINS_QTY, json_encode($qtyMap));
sprawdz('C7: token "M8x25" -> SIZE_ONLY (reguła), token "x10" bez litery+cyfry? "X10" ma literę i cyfrę -> CONTAINS_QTY',
    ($qtyMap['name_token:M8X25'] ?? '?') === IdentityCandidateRules::REJ_SIZE_ONLY && ($qtyMap['name_token:X10'] ?? '?') === IdentityCandidateRules::REJ_CONTAINS_QTY, json_encode($qtyMap));
sprawdz('C7: żaden kandydat z tokenem ilości nie jest PROPOSED', count(array_filter($qty, static fn($q) => $q['rejection_reason'] === null)) === 0);
sprawdz('reguły: wynik hardRejection ekstraktora == wynik reguł bezpośrednio (zero duplikacji)',
    (static function () use ($qty): bool {
        foreach ($qty as $q) {
            if ($q['rejection_reason'] !== IdentityCandidateRules::hardRejection($q['candidate_key'])) {
                return false;
            }
        }

        return true;
    })());

echo "C8. dedup\n";
$dup = IdentityCandidateExtractor::extract(pola(['name' => 'XYZ-8K-HYB xyz-8k-hyb XYZ–8K–HYB', 'sku' => 'XYZ-8K-HYB']));
sprawdz('C8: trzy pisownie w nazwie (case, en-dash) = jeden name_token; plus local_sku o tym samym kluczu = 2 wiersze (różne źródła)',
    klucze($dup) === ['local_sku:XYZ-8K-HYB', 'name_token:XYZ-8K-HYB'], implode(',', klucze($dup)));
sprawdz('C8: dedup pierwszy wygrywa — candidate_code z pierwszego wystąpienia (displayForm)', $dup[1]['candidate_code'] === 'XYZ-8K-HYB');

echo "C9. provenance\n";
sprawdz('C9: każdy kandydat niesie candidate_source, raw_value, candidate_code, candidate_key, rejection_reason, generator_version, designation_role',
    (static function () use ($a): bool {
        foreach ($a as $c) {
            foreach (['candidate_source', 'raw_value', 'candidate_code', 'candidate_key', 'rejection_reason', 'generator_version', 'designation_role'] as $k) {
                if (!array_key_exists($k, $c)) {
                    return false;
                }
            }
        }

        return true;
    })());
sprawdz('C9: raw_value tokenu = token z nazwy; generator_version = IdentityRulesVersion::generatorVersion(); designation_role null',
    $a[1]['raw_value'] === 'XYZ-8K-HYB' && $a[1]['generator_version'] === IdentityRulesVersion::generatorVersion() && $a[1]['designation_role'] === null);
sprawdz('C9: candidate_source ∈ enum schematu (local_sku|name_token)', in_array($a[0]['candidate_source'], ['local_sku', 'name_token'], true) && in_array($a[1]['candidate_source'], ['local_sku', 'name_token'], true));

echo "C10. normalizacja wyłącznie przez IdentityNormalizer\n";
$u = IdentityCandidateExtractor::extract(pola(['sku' => 'Stäubli MC4-EVO2', 'name' => "Złączka Stäubli MC4\u{2011}EVO2  (T)"]));
$uMap = [];
foreach ($u as $x) {
    $uMap[$x['candidate_source']] = $x;
}
sprawdz('C10: candidate_key = IdentityNormalizer::candidateKey(raw) (ä zachowane, non-breaking hyphen -> -)',
    $uMap['local_sku']['candidate_key'] === IdentityNormalizer::candidateKey('Stäubli MC4-EVO2') && $uMap['local_sku']['candidate_key'] === 'STÄUBLI MC4-EVO2');
sprawdz('C10: candidate_code = displayForm(raw) (bez upper-case); token nazwy po NFKC (U+2011 -> U+2010), bez własnej zamiany myślników',
    $uMap['local_sku']['candidate_code'] === 'Stäubli MC4-EVO2'
    && $uMap['name_token']['candidate_code'] === IdentityNormalizer::nfkc("MC4\u{2011}EVO2")
    && $uMap['name_token']['candidate_code'] !== 'MC4-EVO2'
    && $uMap['name_token']['candidate_key'] === 'MC4-EVO2');
sprawdz('C10: NFKC pełnej szerokości w nazwie -> klucz ASCII', IdentityCandidateExtractor::extract(pola(['name' => "Falownik \u{FF33}\u{FF35}\u{FF2E}-8K"]))[1]['candidate_key'] === 'SUN-8K');

echo "gramatyka tokenu (ekstrakcja, nie reguła)\n";
$g = IdentityCandidateExtractor::extract(pola(['sku' => 'S', 'name' => 'Falownik 10kW 5V 435W 2.5mm 12345 abc DEF-1, GH2; (IJ3) [KL4] MN5. OP6mm2 6mm2']));
$gk = array_values(array_filter(klucze($g), static fn(string $k): bool => str_starts_with($k, 'name_token:')));
sprawdz('token: wartość z jednostką (10KW, 5V, 435W, 2.5MM) NIE jest kandydatem', !in_array('name_token:10KW', $gk, true) && !in_array('name_token:5V', $gk, true) && !in_array('name_token:435W', $gk, true) && !in_array('name_token:2.5MM', $gk, true), implode(',', $gk));
sprawdz('token: same cyfry / same litery NIE są kandydatem', !in_array('name_token:12345', $gk, true) && !in_array('name_token:ABC', $gk, true) && !in_array('name_token:FALOWNIK', $gk, true));
sprawdz('token: separatory , ; ( ) [ ] i kropka końcowa zdejmowane', in_array('name_token:DEF-1', $gk, true) && in_array('name_token:GH2', $gk, true) && in_array('name_token:IJ3', $gk, true) && in_array('name_token:KL4', $gk, true) && in_array('name_token:MN5', $gk, true), implode(',', $gk));
sprawdz('token: "6mm2" (cyfra-litery-cyfra) NIE pasuje do wzorca jednostki -> kandydat (przypadek graniczny nazwany; szum dopuszczalny, kandydat != MPN)', in_array('name_token:6MM2', $gk, true) && in_array('name_token:OP6MM2', $gk, true));
sprawdz('sku 1-znakowy przechodzi (min 1 dla local_sku); token 2-znakowy nie (min 3)', in_array('local_sku:S', klucze($g), true) && !in_array('name_token:A1', klucze(IdentityCandidateExtractor::extract(pola(['name' => 'X A1 Y']))), true));
$long = str_repeat('A1', 40);
sprawdz('długość > 64 (mb_strlen) -> pominięty bez wyjątku', IdentityCandidateExtractor::extract(pola(['sku' => $long, 'name' => 'Produkt ' . $long])) === []);
sprawdz('pusty / null sku i name -> pusta lista (bez wyjątku)', IdentityCandidateExtractor::extract(pola(['sku' => null, 'name' => '   '])) === [] && IdentityCandidateExtractor::extract(pola(['sku' => '', 'name' => null])) === []);
sprawdz('sku liczbowe (int z JSON) traktowane jak tekst i odrzucane regułą EAN gdy 13 cyfr', IdentityCandidateExtractor::extract(pola(['sku' => 5901234123457, 'name' => 'P']))[0]['rejection_reason'] === IdentityCandidateRules::REJ_EAN);
sprawdz('brak klucza FIELDS w wejściu -> IdentityAdapterException (błąd adaptera, nie zgadywanie)', rzuca(static fn() => IdentityCandidateExtractor::extract(['sku' => 'X'])) === 'IdentityAdapterException');

echo "C11/C12. czystość i brak hardcode pilota\n";
$src = php_strip_whitespace(__DIR__ . '/../lib/identity/IdentityCandidateExtractor.php');
sprawdz('C11: brak PDO/curl/sieci/zegara/losowości/globali w kodzie ekstraktora',
    !preg_match('/\bPDO\b|curl_|mysqli|fsockopen|file_get_contents|\bdate\s*\(|\btime\s*\(|microtime|\brand\s*\(|mt_rand|random_|\$GLOBALS|\bglobal\s|static\s+\$/i', $src));
sprawdz('C11: brak nazw dostawcy (bramka T-N10 z identity_unit_test obejmuje ten plik przez glob lib/identity/*.php)', !preg_match('/Jelonek|Shoper|DB Invest/i', $src));
sprawdz('C12: brak ID produktu pilota, marki ani konkretnego MPN w kodzie', !preg_match('/6407|FoxESS|P3-10|GW\d|Deye|Huawei|SUN-8K/i', $src));
sprawdz('C12: brak literalnego "SKU = MPN" — sku przechodzi przez hardRejection', str_contains($src, 'hardRejection'));
$before = pola();
IdentityCandidateExtractor::extract($before);
sprawdz('C11: wejście nie jest mutowane', $before === pola());

echo "\n";
if ($bledy === []) {
    echo 'WYNIK: ' . $zaliczone . " PASS, 0 FAIL\n";
    exit(0);
}
echo 'WYNIK: ' . $zaliczone . ' PASS, ' . count($bledy) . " FAIL\n";
foreach ($bledy as $bl) {
    echo "  - {$bl}\n";
}
exit(1);
