<?php
declare(strict_types=1);
/**
 * Testy IdentityRegistryHash — deterministyczny producent registry_hash aktywnego
 * rejestru manufacturer_aliases (frozen design v3 §4.2; kontrakt byte-level w docblocku modułu).
 *
 * Uruchomienie:  php tests/identity_registry_hash_test.php
 *                (moduł jest PURE — nie wymaga ext/intl, DB, sieci ani config)
 *
 * Poziom dowodu: runtime tested (PHP 8.2 CLI). Known-vectory (empty / KV1 / collision / unicode)
 * są liczone NIEZALEŻNIE (surowy json_encode + sha256 w oracle scratchpad), więc przypinają
 * kontrakt byte-level, a nie powtarzają implementacji 1:1.
 */

require_once __DIR__ . '/../lib/identity/IdentityAdapterException.php';
require_once __DIR__ . '/../lib/identity/IdentityRegistryHash.php';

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

/** @return string nazwa klasy wyjątku albo '' */
function rzuca(callable $fn): string
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return get_class($e);
    }

    return '';
}

/**
 * Realistyczny wiersz manufacturer_aliases (wszystkie kolumny z §3.3 A2, także te
 * spoza 4-tuple), by udowodnić że nadmiarowe klucze są ignorowane i SELECT * działa.
 * @param array<string, mixed> $o nadpisania
 * @return array<string, mixed>
 */
function alias(array $o = []): array
{
    return $o + [
        'id' => 1,
        'manufacturer_id' => 7,
        'alias' => 'GoodWe',
        'alias_key' => 'goodwe',
        'match_kind' => 'BRAND_TOKEN',
        'supplier_scope' => '',
        'source' => 'seed_live_map',
        'is_active' => 1,
        'note' => null,
        'created_at' => '2026-09-21 00:00:00',
    ];
}

$RH = IdentityRegistryHash::class;

echo "A. determinizm i niezależność od kolejności\n";

$listaBaza = [
    alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '']),
    alias(['manufacturer_id' => 12, 'alias_key' => 'sofar', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => 'sup_a']),
    alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe.com', 'match_kind' => 'OFFICIAL_DOMAIN', 'supplier_scope' => '']),
];

// T1 — ta sama lista -> ten sam hash
sprawdz('T1: ta sama lista -> ten sam hash', $RH::compute($listaBaza) === $RH::compute($listaBaza));

// T2 / T13 — inna kolejność inputu -> ten sam hash (kolejność SELECT nie wpływa)
$rev = array_reverse($listaBaza);
$perm = [$listaBaza[1], $listaBaza[2], $listaBaza[0]];
sprawdz('T2: odwrócona kolejność -> ten sam hash', $RH::compute($rev) === $RH::compute($listaBaza));
sprawdz('T13: inna permutacja -> ten sam hash', $RH::compute($perm) === $RH::compute($listaBaza));

echo "\nB. czułość na każde pole logiczne (T3-T6)\n";

$one = [alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => 'x'])];
$base = $RH::compute($one);

$mut3 = [alias(['manufacturer_id' => 8, 'alias_key' => 'goodwe', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => 'x'])];
$mut4 = [alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe2', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => 'x'])];
$mut5 = [alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe', 'match_kind' => 'MODEL_PREFIX', 'supplier_scope' => 'x'])];
$mut6 = [alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => 'y'])];

sprawdz('T3: zmiana manufacturer_id -> inny hash', $RH::compute($mut3) !== $base);
sprawdz('T4: zmiana alias_key -> inny hash', $RH::compute($mut4) !== $base);
sprawdz('T5: zmiana match_kind -> inny hash', $RH::compute($mut5) !== $base);
sprawdz('T6: zmiana supplier_scope -> inny hash', $RH::compute($mut6) !== $base);

// T14 — mutacja każdego pola zmienia też KANONICZNĄ SERIALIZACJĘ (nie tylko hash)
$canonBase = $RH::canonicalJson($one);
sprawdz('T14: mutacja manufacturer_id zmienia canonicalJson', $RH::canonicalJson($mut3) !== $canonBase);
sprawdz('T14: mutacja alias_key zmienia canonicalJson', $RH::canonicalJson($mut4) !== $canonBase);
sprawdz('T14: mutacja match_kind zmienia canonicalJson', $RH::canonicalJson($mut5) !== $canonBase);
sprawdz('T14: mutacja supplier_scope zmienia canonicalJson', $RH::canonicalJson($mut6) !== $canonBase);

echo "\nC. is_active — filtrowanie (kontrakt B) i ścisła interpretacja\n";

// T7 — nieaktywny alias nie wpływa na hash
$aktywny = alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '', 'is_active' => 1]);
$nieaktywny = alias(['manufacturer_id' => 99, 'alias_key' => 'dead', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '', 'is_active' => 0]);
sprawdz('T7: nieaktywny alias nie zmienia hasza', $RH::compute([$aktywny, $nieaktywny]) === $RH::compute([$aktywny]));

// is_active int vs string (PDO natywne vs emulowane) — obie reprezentacje spójne
$aktInt = alias(['is_active' => 1]);
$aktStr = alias(['is_active' => '1']);
$aktBool = alias(['is_active' => true]);
sprawdz('is_active 1 / "1" / true -> aktywny (spójnie)',
    $RH::compute([$aktInt]) === $RH::compute([$aktStr]) && $RH::compute([$aktStr]) === $RH::compute([$aktBool]));
$inaktInt = alias(['is_active' => 0]);
$inaktStr = alias(['is_active' => '0']);
$inaktBool = alias(['is_active' => false]);
sprawdz('is_active 0 / "0" / false -> nieaktywny (hash pusty)',
    $RH::compute([$inaktInt]) === $RH::EMPTY_REGISTRY_HASH
    && $RH::compute([$inaktStr]) === $RH::EMPTY_REGISTRY_HASH
    && $RH::compute([$inaktBool]) === $RH::EMPTY_REGISTRY_HASH);

// nieaktywny wiersz BEZ pól 4-tuple nie wywala się (skip przed wymogiem pól)
$inaktBezPol = ['is_active' => 0, 'manufacturer_id' => 7];
sprawdz('nieaktywny wiersz bez pól 4-tuple -> pomijany bez błędu',
    $RH::compute([$aktywny, $inaktBezPol]) === $RH::compute([$aktywny]));

echo "\nD. duplikaty (T11) — semantyka zbioru\n";

$A = alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '']);
sprawdz('T11: [A, A] == [A] (dedup identycznych rekordów)', $RH::compute([$A, $A]) === $RH::compute([$A]));
sprawdz('T11: [A, A, A] == [A]', $RH::compute([$A, $A, $A]) === $RH::compute([$A]));
// dedup patrzy na 4-tuple, nie na kolumny provenance: różne id/source, ten sam 4-tuple = 1 rekord
$Aprim = alias(['id' => 999, 'source' => 'operator', 'manufacturer_id' => 7, 'alias_key' => 'goodwe', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '']);
sprawdz('T11: różne id/source, ten sam 4-tuple -> dedup do 1', $RH::compute([$A, $Aprim]) === $RH::compute([$A]));

echo "\nE. collision-safety serializacji (T8, T15)\n";

// T8 / T15 — separator "|" w wartości nie może kolidować z granicą pola.
// Naiwne implode('|', pola) SPŁASZCZYŁOBY oba rekordy do identycznego stringa;
// kanoniczna serializacja JSON MUSI je rozróżnić. match_kind ma tu syntetyczne
// wartości ("c" / "b|c") — moduł bierze pola VERBATIM, więc test dotyczy granicy
// serializacji niezależnie od domeny enuma.
$listA = [alias(['manufacturer_id' => 1, 'alias_key' => 'a|b', 'match_kind' => 'c', 'supplier_scope' => 'x'])];
$listB = [alias(['manufacturer_id' => 1, 'alias_key' => 'a', 'match_kind' => 'b|c', 'supplier_scope' => 'x'])];

$naiveA = implode('|', ['1', 'a|b', 'c', 'x']);
$naiveB = implode('|', ['1', 'a', 'b|c', 'x']);
sprawdz('T15: naiwny implode("|") DAŁBY kolizję (test jest sensowny)', $naiveA === $naiveB);
sprawdz('T15: kanoniczna serializacja JEST różna', $RH::canonicalJson($listA) !== $RH::canonicalJson($listB));
sprawdz('T8: hasze są różne mimo kolizji naiwnej konkatenacji', $RH::compute($listA) !== $RH::compute($listB));

// dodatkowo: cudzysłów / backslash / przecinek w wartości nie psują struktury
$quirky = [alias(['manufacturer_id' => 1, 'alias_key' => 'a"b\\c,d]e', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => ''])];
sprawdz('T8: wartość z " \\ , ] -> hash 64-hex (bez wyjątku)', preg_match('/^[0-9a-f]{64}\z/', $RH::compute($quirky)) === 1);

echo "\nF. unicode (T9)\n";

$uni = [alias(['manufacturer_id' => 1, 'alias_key' => 'żółć', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => ''])];
sprawdz('T9: unicode deterministyczny (dwa wywołania równe)', $RH::compute($uni) === $RH::compute($uni));
sprawdz('T9: unicode canonicalJson zawiera surowe UTF-8 (JSON_UNESCAPED_UNICODE)', str_contains($RH::canonicalJson($uni), 'żółć'));

echo "\nG. pusty rejestr (T10)\n";

sprawdz('T10: [] -> canonicalJson "[]"', $RH::canonicalJson([]) === '[]');
sprawdz('T10: [] -> EMPTY_REGISTRY_HASH', $RH::compute([]) === $RH::EMPTY_REGISTRY_HASH);
sprawdz('T10: EMPTY_REGISTRY_HASH == hash(sha256, "[]")', $RH::EMPTY_REGISTRY_HASH === hash('sha256', '[]'));
sprawdz('T10: sama lista nieaktywnych -> pusty hash', $RH::compute([$nieaktywny, $inaktBezPol]) === $RH::EMPTY_REGISTRY_HASH);

echo "\nH. kształt outputu (T12)\n";

sprawdz('T12: compute() pasuje do ^[0-9a-f]{64}$', preg_match('/^[0-9a-f]{64}\z/', $RH::compute($listaBaza)) === 1);
sprawdz('T12: EMPTY_REGISTRY_HASH pasuje do ^[0-9a-f]{64}$', preg_match('/^[0-9a-f]{64}\z/', $RH::EMPTY_REGISTRY_HASH) === 1);

echo "\nI. KNOWN-VECTORY (byte-level pin; oracle niezależny)\n";

// EMPTY
sprawdz('KV empty: canonicalJson === "[]"', $RH::canonicalJson([]) === '[]');
sprawdz('KV empty: hash === 4f53cda1...b945',
    $RH::compute([]) === '4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945');

// KV1 — wejście celowo pomieszane, z duplikatem i nieaktywnym; oczekiwany canon posortowany bajtowo
$kv1input = [
    alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe.com', 'match_kind' => 'OFFICIAL_DOMAIN', 'supplier_scope' => '']),
    alias(['manufacturer_id' => 12, 'alias_key' => 'sofar', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => 'sup_a']),
    alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '']),
    alias(['manufacturer_id' => 12, 'alias_key' => 'sofar', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => 'sup_a']), // duplikat
    alias(['manufacturer_id' => 500, 'alias_key' => 'ghost', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '', 'is_active' => 0]), // nieaktywny
];
$kv1canon = '[["12","sofar","BRAND_TOKEN","sup_a"],["7","goodwe","BRAND_TOKEN",""],["7","goodwe.com","OFFICIAL_DOMAIN",""]]';
sprawdz('KV1: canonicalJson === literał (sort bajtowy: "12" < "7"; dedup; skip inactive)',
    $RH::canonicalJson($kv1input) === $kv1canon, $RH::canonicalJson($kv1input));
sprawdz('KV1: hash === bb34bbd5...c1d8',
    $RH::compute($kv1input) === 'bb34bbd531df748eaf873b17fcc03c84971f744fd918e9164fd8584f43f8c1d8');

// KV collision — przypięte hasze obu list
sprawdz('KV collision A: hash === 849ab1a8...27d8',
    $RH::compute($listA) === '849ab1a8c4eaea1885a809d65890328d45f00d2ee84c7b8dc3713fcfd68b27d8');
sprawdz('KV collision B: hash === c801c95a...6903',
    $RH::compute($listB) === 'c801c95adf0075b044a9eb895d5ed777a0d75287571852605c63450fb3a36903');

// KV unicode
sprawdz('KV unicode: hash === 786d17a2...d638',
    $RH::compute($uni) === '786d17a291ea2d2a23bf19b79b04f2957897a7b7e8ace40e193d184227afd638');

echo "\nJ. manufacturer_id — kanoniczna reprezentacja\n";

$mInt = [alias(['manufacturer_id' => 42, 'alias_key' => 'k', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => ''])];
$mStr = [alias(['manufacturer_id' => '42', 'alias_key' => 'k', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => ''])];
$mPad = [alias(['manufacturer_id' => '042', 'alias_key' => 'k', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => ''])];
sprawdz('manufacturer_id int 42 == string "42" == "042" (kanon "42")',
    $RH::compute($mInt) === $RH::compute($mStr) && $RH::compute($mStr) === $RH::compute($mPad));
$mZero = [alias(['manufacturer_id' => '0', 'alias_key' => 'k', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => ''])];
sprawdz('manufacturer_id "0" -> kanon "0" (nie pusty)', str_contains($RH::canonicalJson($mZero), '["0","k"'));
// bigint > PHP_INT_MAX jako string cyfr — bez rzutowania, zachowany w kanonie
$big = '18446744073709551615';
$mBig = [alias(['manufacturer_id' => $big, 'alias_key' => 'k', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => ''])];
sprawdz('manufacturer_id bigint > PHP_INT_MAX zachowany w kanonie', str_contains($RH::canonicalJson($mBig), $big));

echo "\nK. fail-closed (zero zgadywania)\n";

sprawdz('brak klucza is_active -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([['manufacturer_id' => 7, 'alias_key' => 'a', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '']])) === 'IdentityAdapterException');
sprawdz('aktywny wiersz bez alias_key -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([['is_active' => 1, 'manufacturer_id' => 7, 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '']])) === 'IdentityAdapterException');
sprawdz('aktywny wiersz bez manufacturer_id -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([['is_active' => 1, 'alias_key' => 'a', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '']])) === 'IdentityAdapterException');
sprawdz('niejednoznaczne is_active (2) -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([alias(['is_active' => 2])])) === 'IdentityAdapterException');
sprawdz('niejednoznaczne is_active ("yes") -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([alias(['is_active' => 'yes'])])) === 'IdentityAdapterException');
sprawdz('is_active null -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([alias(['is_active' => null])])) === 'IdentityAdapterException');
sprawdz('manufacturer_id ujemny -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([alias(['manufacturer_id' => -1])])) === 'IdentityAdapterException');
sprawdz('manufacturer_id nie-liczbowy string -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([alias(['manufacturer_id' => '7a'])])) === 'IdentityAdapterException');
sprawdz('manufacturer_id float -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([alias(['manufacturer_id' => 7.0])])) === 'IdentityAdapterException');
sprawdz('alias_key nie-string (int) -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([alias(['alias_key' => 123])])) === 'IdentityAdapterException');
sprawdz('match_kind null -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([alias(['match_kind' => null])])) === 'IdentityAdapterException');
sprawdz('wiersz nie-tablica -> IdentityAdapterException',
    rzuca(fn() => $RH::compute(['not-an-array'])) === 'IdentityAdapterException');

echo "\nL. VERBATIM (bez lowercase/trim) — rdzeń kontraktu, wykrywa cichą normalizację\n";

// alias_key/supplier_scope brane co do bajtu: wielkość liter i białe znaki ZNACZĄCE.
// Gdyby ktoś dodał strtolower()/trim() w requireString(), te asercje MUSZĄ paść
// (renormalizacja zamaskowałaby zmianę przechowanych bajtów — sens istnienia modułu).
$vb = [alias(['manufacturer_id' => 7, 'alias_key' => 'GoodWe ', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => ' Sup A '])];
$vbCanon = $RH::canonicalJson($vb);
sprawdz('VERBATIM: canonicalJson zawiera dokładnie "GoodWe " (wielkość + spacja)', str_contains($vbCanon, '"GoodWe "'));
sprawdz('VERBATIM: canonicalJson zawiera dokładnie " Sup A " (spacje wiodące/końcowe)', str_contains($vbCanon, '" Sup A "'));
sprawdz('VERBATIM KV: canonicalJson === literał',
    $vbCanon === '[["7","GoodWe ","BRAND_TOKEN"," Sup A "]]', $vbCanon);
sprawdz('VERBATIM KV: hash === 32a08475...36b3',
    $RH::compute($vb) === '32a08475255080e4f07055bea95e5680241900b948bfc8a77b65cbb0ddf936b3');

// lowercase/trim DAŁYBY inny (kolidujący) wynik — dowód, że moduł tego NIE robi
$vbNorm = [alias(['manufacturer_id' => 7, 'alias_key' => 'goodwe', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => 'Sup A'])];
sprawdz('VERBATIM: hash("GoodWe "/" Sup A ") != hash lowercase+trim', $RH::compute($vb) !== $RH::compute($vbNorm));
sprawdz('VERBATIM: alias_key case znaczący (GoodWe != goodwe)',
    $RH::compute([alias(['alias_key' => 'GoodWe'])]) !== $RH::compute([alias(['alias_key' => 'goodwe'])]));
sprawdz('VERBATIM: alias_key trailing space znaczący ("x " != "x")',
    $RH::compute([alias(['alias_key' => 'x '])]) !== $RH::compute([alias(['alias_key' => 'x'])]));
sprawdz('VERBATIM: supplier_scope leading space znaczący (" a" != "a")',
    $RH::compute([alias(['supplier_scope' => ' a'])]) !== $RH::compute([alias(['supplier_scope' => 'a'])]));

// JSON_UNESCAPED_SLASHES: "/" w wartości pozostaje surowe (nie \/)
$slash = [alias(['manufacturer_id' => 7, 'alias_key' => 'a/b', 'match_kind' => 'OFFICIAL_DOMAIN', 'supplier_scope' => ''])];
sprawdz('SLASHES: canonicalJson zawiera surowe "a/b" (nie a\\/b)', str_contains($RH::canonicalJson($slash), 'a/b'));
sprawdz('SLASHES KV: hash === 69bc31f7...61ee',
    $RH::compute($slash) === '69bc31f747f6c0e5d53274ad1fdbff97cda6b69916119275b0cc6f4045b761ee');

// domknięcie fail-closed dla pozostałych pól 4-tuple (ta sama ścieżka co siostrzane, jawnie)
sprawdz('aktywny wiersz bez match_kind -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([['is_active' => 1, 'manufacturer_id' => 7, 'alias_key' => 'a', 'supplier_scope' => '']])) === 'IdentityAdapterException');
sprawdz('aktywny wiersz bez supplier_scope -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([['is_active' => 1, 'manufacturer_id' => 7, 'alias_key' => 'a', 'match_kind' => 'BRAND_TOKEN']])) === 'IdentityAdapterException');
sprawdz('supplier_scope nie-string (int) -> IdentityAdapterException',
    rzuca(fn() => $RH::compute([alias(['supplier_scope' => 0])])) === 'IdentityAdapterException');

// ---------------------------------------------------------------------------
echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
