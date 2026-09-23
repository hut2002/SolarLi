<?php
declare(strict_types=1);
/**
 * Testy IdentityProductProcessor + JelonekPvIdentityProfile (run B+C): klasy kolejki, kolejność źródeł (PDF-first ->
 * fallback producenta), wiązanie evidence z kandydatem, strażnicy nazwy jako odrzuceni kandydaci (cand-v3),
 * BŁĄD PRZEJŚCIOWY (RETRY, zero publikacji) vs BŁĄD STAŁY (publikacja z próbą), wiedza dostawcy wyłącznie w profilu.
 *
 * Uruchomienie:  php -d extension=intl tests/identity_processor_test.php
 * ZERO sieci / bazy / config: sieć i źródła są fałszywe (tests/support/identity_workflow_fixtures.php).
 */

require_once __DIR__ . '/support/identity_workflow_fixtures.php';
require_once __DIR__ . '/../lib/identity/IdentityProductProcessor.php';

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

if (!class_exists(\Normalizer::class)) {
    echo "FAIL  brak ext/intl — uruchom: php -d extension=intl tests/identity_processor_test.php\n";
    exit(2);
}

$okGoodwe = [WF_DOC_GOODWE => ['status' => 'OK', 'text' => "GoodWe ET series\nModel GW12K-ET-20 GW10K-ET-20 datasheet"]];
$proc = static function (array $net, ?WfFakeSource $att, array $row, ?array &$fetched = null): array {
    $fetched = [];
    $profile = wf_jelonek_profile($net, $att, $fetched);
    $profile->prepare([$row]);

    return (new IdentityProductProcessor($profile))->process($row, WF_NOW);
};
$candBy = static function (array $res, string $source, string $key): ?array {
    foreach ($res['candidates'] ?? [] as $c) {
        if ($c['candidate_source'] === $source && $c['candidate_key'] === $key) {
            return $c;
        }
    }

    return null;
};

echo "== klasy kolejki\n";
$r = $proc($okGoodwe, null, wf_product_row(1, 'GoodWe GW12K-ET-20 G2, AFCI, falownik hybrydowy', 7), $f);
sprawdz('P1 VERIFIED: kod w oficjalnym datasheecie -> PUBLISH, ACCEPT_CANDIDATE, resolved przez manufacturer_datasheet',
    $r['outcome'] === 'PUBLISH' && $r['class'] === 'VERIFIED_MANUFACTURER_MPN' && $r['classification'] === ['reason_code' => 'VERIFIED_MANUFACTURER_MPN',
    'suggested_action' => 'ACCEPT_CANDIDATE'] && $r['resolved']['code'] === 'GW12K-ET-20' && $r['resolved']['source_type'] === 'manufacturer_datasheet'
    && $r['resolved']['is_official_source'] === 1, json_encode($r['classification'] ?? $r));
$found = array_values(array_filter($r['evidence'], static fn(array $e): bool => $e['result'] === 'FOUND'));
sprawdz('P1b evidence FOUND związane z kandydatem (candidate_ref), tier A, MATCH_EXACT, FOR', $found !== []
    && $found[0]['candidate_ref'] === ['candidate_source' => 'name_token', 'candidate_key' => 'GW12K-ET-20'] && $found[0]['tier'] === 'A'
    && $found[0]['match_kind'] === 'MATCH_EXACT' && $found[0]['polarity'] === 'FOR', json_encode($found));

$r = $proc($okGoodwe, null, wf_product_row(2, 'EMS Klema końcowa H=40mm, L=50mm', 9), $f);
sprawdz('P2 osprzęt linii dostawcy -> OPERATOR_SET_CODE / SET_OWN_CODE (automat nie generuje kodu), zero requestów',
    $r['class'] === 'OPERATOR_SET_CODE' && $r['classification']['suggested_action'] === 'SET_OWN_CODE' && $f === [], json_encode([$r['class'], $f]));
$r = $proc($okGoodwe, null, wf_product_row(3, 'Klema montażowa skrajna dla T=30mm', 0), $f);
sprawdz('P3 osprzęt bez marki i kodu -> NO_MPN_CANDIDATE / CONFIRM_NO_MPN', $r['class'] === 'NO_MPN_CANDIDATE'
    && $r['classification']['suggested_action'] === 'CONFIRM_NO_MPN', (string) ($r['class'] ?? ''));
$att = new WfFakeSource([4 => [wf_doc('https://sklep.example/pl/p/file/a/a.pdf', 'GW10KN-ET datasheet')]]);
$r = $proc($okGoodwe, $att, wf_product_row(4, 'GoodWe zestaw: falownik GW10KN-ET + bateria', 7), $f);
sprawdz('P4 zestaw -> BUSINESS_DECISION_REQUIRED / DECIDE_BUNDLE, ŻADNEGO wyszukiwania (ani załączniki, ani producent)',
    $r['class'] === 'BUSINESS_DECISION_REQUIRED' && $r['classification']['suggested_action'] === 'DECIDE_BUNDLE' && $att->calls === 0 && $f === []
    && $r['evidence'] === [], json_encode([$r['class'], $att->calls, $f]));
$r = $proc($okGoodwe, null, wf_product_row(5, 'FoxESS T15-G3, 2MPPT, Wifi, falownik', 11), $f);
sprawdz('P5 producent spoza rejestru z kodem -> REVIEW / VERIFY_MANUFACTURER', $r['class'] === 'REVIEW'
    && $r['classification'] === ['reason_code' => 'REVIEW', 'suggested_action' => 'VERIFY_MANUFACTURER'], json_encode($r['classification'] ?? null));
$r = $proc(['https://en.goodwe.com/et.pdf' => ['status' => 'OK', 'text' => 'GoodWe ET series other models only']], null,
    wf_product_row(6, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
sprawdz('P6 kod nieznaleziony po poprawnym przebiegu źródła = BŁĄD STAŁY -> PUBLISH REVIEW_MPN (+ próba NOT_FOUND)',
    $r['outcome'] === 'PUBLISH' && $r['class'] === 'REVIEW' && $r['classification']['suggested_action'] === 'REVIEW_MPN'
    && in_array('NOT_FOUND', array_column($r['evidence'], 'result'), true), json_encode([$r['class'] ?? null, array_column($r['evidence'] ?? [], 'result')]));

echo "== kolejność źródeł (PDF-first, fallback)\n";
$att = new WfFakeSource([7 => [wf_doc('https://sklep.example/pl/p/file/b/b.pdf', 'Karta produktu GW12K-ET-20 GoodWe')]]);
$r = $proc($okGoodwe, $att, wf_product_row(7, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
sprawdz('F1 załącznik dostawcy rozstrzyga -> VERIFIED przez supplier_attachment, producent NIE odpytany (0 requestów)',
    $r['class'] === 'VERIFIED_MANUFACTURER_MPN' && $r['resolved']['source_type'] === 'supplier_attachment' && $att->calls === 1 && $f === [],
    json_encode([$r['resolved'] ?? null, $f]));
$att = new WfFakeSource([8 => [wf_doc('https://sklep.example/pl/p/file/c/c.pdf', 'Instrukcja montażu bez kodu')]]);
$r = $proc($okGoodwe, $att, wf_product_row(8, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
sprawdz('F2 załącznik nie rozstrzyga -> fallback producenta rozstrzyga; evidence obu źródeł opublikowane',
    $r['class'] === 'VERIFIED_MANUFACTURER_MPN' && $r['resolved']['source_type'] === 'manufacturer_datasheet' && $f === [WF_DOC_GOODWE]
    && in_array('supplier_attachment', array_column($r['evidence'], 'source_type'), true), json_encode([$r['resolved'] ?? null, $f]));
$att = new WfFakeSource([9 => [wf_doc('https://sklep.example/pl/p/file/d/d.pdf', 'Modele GW12K-ET-20 oraz SKU-9 w tabeli')]]);
$r = $proc(['https://en.goodwe.com/et.pdf' => ['status' => 'OK', 'text' => 'nic']], $att, wf_product_row(9, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
sprawdz('F3 >1 różny klucz FOUND w jednym źródle = niejednoznaczne -> brak rozstrzygnięcia (REVIEW), fallback odpytany',
    $r['class'] === 'REVIEW' && $r['resolved'] === null && $f === [WF_DOC_GOODWE], json_encode([$r['class'] ?? null, $f]));

echo "== kandydaci: strażnicy nazwy (cand-v3), wiązanie evidence\n";
$r = $proc([WF_DOC_GOODWE => ['status' => 'OK', 'text' => 'GW12K-ET-20 GW12K-ET-20 Pro']], null, wf_product_row(10, 'GoodWe GW12K-ET-20 Pro, falownik hybrydowy', 7), $f);
$g = $candBy($r, 'name_token', 'GW12K-ET-20');
sprawdz('C1 kod ucięty modyfikatorem wariantu (`… Pro`) -> kandydat ZAPISANY jako odrzucony PARTIAL_CODE, NIE dopasowany, nie VERIFIED',
    $g !== null && $g['rejection_reason'] === 'PARTIAL_CODE' && $r['class'] !== 'VERIFIED_MANUFACTURER_MPN'
    && !in_array('GW12K-ET-20', array_map(static fn(array $e): string => (string) ($e['candidate_ref']['candidate_key'] ?? ''), $r['evidence']), true),
    json_encode([$g, $r['class'] ?? null]));
$r = $proc([WF_DOC_DEYE => ['status' => 'OK', 'text' => 'SUN-12K-SG05LP3-EU-SM2']], null, wf_product_row(11, 'Przewód do falownika Deye SUN-12K-SG05LP3-EU-SM2', 8), $f);
$g = $candBy($r, 'name_token', 'SUN-12K-SG05LP3-EU-SM2');
sprawdz('C2 kod po znaczniku kompatybilności („do") -> odrzucony COMPAT_REFERENCE, nie VERIFIED', $g !== null
    && $g['rejection_reason'] === 'COMPAT_REFERENCE' && $r['class'] !== 'VERIFIED_MANUFACTURER_MPN', json_encode([$g, $r['class'] ?? null]));
$r = $proc($okGoodwe, null, wf_product_row(12, 'GoodWe GW12K-ET-20 G2 falownik', 7, '322024', 'present', 'GW12K-ET-20'), $f);
$refs = array_values(array_unique(array_map(static fn(array $e): string => json_encode($e['candidate_ref']), array_filter($r['evidence'],
    static fn(array $e): bool => $e['candidate_ref'] !== null))));
sprawdz('C3 ten sam kod jako SKU i token nazwy: jeden klucz -> rozstrzygnięte; evidence wskazuje wyłącznie kandydatów z wejścia',
    $r['class'] === 'VERIFIED_MANUFACTURER_MPN' && count($refs) === 2, json_encode($refs));
sprawdz('C4 każdy candidate_ref evidence należy do listy kandydatów do zapisu (kontrakt publishera)', (static function () use ($r): bool {
    $keys = array_map(static fn(array $c): string => $c['candidate_source'] . '|' . $c['candidate_key'], $r['candidates']);
    foreach ($r['evidence'] as $e) {
        if ($e['candidate_ref'] !== null && !in_array($e['candidate_ref']['candidate_source'] . '|' . $e['candidate_ref']['candidate_key'], $keys, true)) {
            return false;
        }
    }

    return true;
})());

echo "== błąd PRZEJŚCIOWY -> RETRY (zero publikacji)\n";
foreach (['TIMEOUT', 'CURL_ERROR', 'RATE_LIMITED', 'BLOCKED_HTML', 'FORBIDDEN', 'SERVICE_UNAVAILABLE', 'DNS_FAILED'] as $st) {
    $r = $proc([WF_DOC_GOODWE => ['status' => $st]], null, wf_product_row(20, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
    sprawdz("T1 pobranie {$st} -> RETRY (nie REVIEW)", $r['outcome'] === 'RETRY' && !isset($r['classification']), json_encode($r));
}
$r = $proc([WF_DOC_GOODWE => ['status' => 'HTTP_NOT_200', 'http' => 502]], null, wf_product_row(21, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
sprawdz('T2 HTTP 5xx -> RETRY', $r['outcome'] === 'RETRY', json_encode($r));
foreach (['SPAWN_FAILED', 'TMP_FAILED', 'TIMEOUT'] as $x) {
    $r = $proc([WF_DOC_GOODWE => ['status' => 'OK', 'extract' => $x]], null, wf_product_row(22, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
    sprawdz("T3 pdftotext {$x} (środowisko) -> RETRY", $r['outcome'] === 'RETRY', json_encode($r));
}
$att = new WfFakeSource([]);
$att->halt = true;
$r = $proc($okGoodwe, $att, wf_product_row(23, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
sprawdz('T4 źródło zatrzymane (IdentitySourceHaltedException) -> RETRY SOURCE_HALTED, fallback NIE odpytany', $r['outcome'] === 'RETRY'
    && $r['reason'] === 'SOURCE_HALTED' && $f === [], json_encode([$r, $f]));
// host zatrzymany przez 429: kolejny produkt tego producenta dostaje HOST_HALTED bez requestu -> też RETRY
$fetched = [];
$profile = wf_jelonek_profile([WF_DOC_GOODWE => ['status' => 'RATE_LIMITED']], null, $fetched);
$profile->prepare([]);
$p = new IdentityProductProcessor($profile);
$a = $p->process(wf_product_row(24, 'GoodWe GW12K-ET-20 G2 falownik', 7), WF_NOW);
$b = $p->process(wf_product_row(25, 'GoodWe GW10K-ET-20 G2 falownik', 7), WF_NOW);
sprawdz('T5 429 zatrzymuje host; kolejny produkt HOST_HALTED/cache -> RETRY, 1 request łącznie, haltedSources raportuje host',
    $a['outcome'] === 'RETRY' && $b['outcome'] === 'RETRY' && count($fetched) === 1 && isset($profile->haltedSources()['manufacturer:en.goodwe.com']),
    json_encode([$a, $b, $fetched, $profile->haltedSources()]));
sprawdz('T6 dokument bez statusu i bez tekstu = fail-closed przejściowy', IdentityProductProcessor::isTransient(['text' => '']) === true
    && IdentityProductProcessor::isTransient(['text' => 'abc']) === false);

echo "== błąd STAŁY -> publikacja z próbą (bez retry)\n";
foreach (['NOT_PDF_MAGIC', 'TOO_LARGE', 'REDIRECT', 'HOST_NOT_ALLOWED'] as $st) {
    $r = $proc([WF_DOC_GOODWE => ['status' => $st]], null, wf_product_row(30, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
    sprawdz("S1 {$st} -> PUBLISH (UNAVAILABLE w próbach), nie RETRY", $r['outcome'] === 'PUBLISH'
        && in_array('UNAVAILABLE', array_column($r['evidence'], 'result'), true), json_encode([$r['outcome'], array_column($r['evidence'] ?? [], 'result')]));
}
$r = $proc([WF_DOC_GOODWE => ['status' => 'HTTP_NOT_200', 'http' => 404]], null, wf_product_row(31, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
sprawdz('S2 HTTP 404 -> stały (PUBLISH)', $r['outcome'] === 'PUBLISH', json_encode($r['outcome']));
$r = $proc([WF_DOC_GOODWE => ['status' => 'OK', 'text' => '']], null, wf_product_row(32, 'GoodWe GW12K-ET-20 G2 falownik', 7), $f);
sprawdz('S3 skan (poprawne pobranie + ekstrakcja, pusty tekst) -> stały (PUBLISH, UNAVAILABLE)', $r['outcome'] === 'PUBLISH'
    && in_array('UNAVAILABLE', array_column($r['evidence'], 'result'), true));
$r = $proc($okGoodwe, null, wf_product_row(33, 'GoodWe GW12K-ET-20 G2 falownik', 7, '322024', 'missing'), $f);
sprawdz('S4 produkt nie-present -> SKIP (bez sieci)', $r['outcome'] === 'SKIP' && $f === []);

echo "== mapowanie klas (centralne) i spójność\n";
sprawdz('M1 każda klasa ma mapowanie; akcja spoza dozwolonych = wyjątek', (static function (): bool {
    foreach (IdentityQueueClass::CLASSES as $c) {
        $m = IdentityQueueClass::toEvaluation($c, null);
        if ($m['reason_code'] !== $c || !in_array($m['suggested_action'], IdentityQueueClass::SUGGESTED_ACTIONS, true)) {
            return false;
        }
    }
    try {
        IdentityQueueClass::toEvaluation('VERIFIED_MANUFACTURER_MPN', 'SET_OWN_CODE');

        return false;
    } catch (IdentityInvariantException $e) {
        return true;
    }
})());
sprawdz('M2 mapowanie klas zgodne z decyzją operatora', IdentityQueueClass::toEvaluation('OPERATOR_SET_CODE', null)['suggested_action'] === 'SET_OWN_CODE'
    && IdentityQueueClass::toEvaluation('NO_MPN_CANDIDATE', null)['suggested_action'] === 'CONFIRM_NO_MPN'
    && IdentityQueueClass::toEvaluation('BUSINESS_DECISION_REQUIRED', null)['suggested_action'] === 'DECIDE_BUNDLE'
    && IdentityQueueClass::toEvaluation('VERIFIED_MANUFACTURER_MPN', null)['suggested_action'] === 'ACCEPT_CANDIDATE'
    && IdentityQueueClass::DECISIONS_FOR['DECIDE_BUNDLE'] === ['SET_CODE', 'MARK_NO_MPN']);

echo "== wiedza dostawcy wyłącznie w profilu\n";
sprawdz('D1 profil: etykiety dystrybutorów Jelonek + DB Invest (decyzja operatora), zakres 322024', JelonekPvIdentityProfile::isDistributor('DB Invest Energy')
    && JelonekPvIdentityProfile::isDistributor('Sklep Jelonek-dystrybutor') && JelonekPvIdentityProfile::SCOPE_CATEGORY_IDS === ['322024']);
$r = $proc($okGoodwe, null, wf_product_row(40, 'Ekierka 15st poziom H', 10), $f);
sprawdz('D2 osprzęt z etykietą DB Invest -> OPERATOR_SET_CODE', $r['class'] === 'OPERATOR_SET_CODE', (string) ($r['class'] ?? ''));

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
