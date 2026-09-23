<?php
declare(strict_types=1);
/**
 * Testy jednostkowe warstwy tożsamości (MPN / product identity) — G1 CODE DARK.
 *
 * Uruchomienie:  php -d extension=intl tests/identity_unit_test.php
 *                (NFKC wymaga ext/intl; na stacji: C:\xampp\php\php.exe -d extension=intl ...)
 *
 * ZERO dostępu do bazy, ZERO config.php, ZERO sieci, ZERO fikstur plikowych — wejścia inline.
 * Pokrycie frozen design (v4.2 + v4.2.1 + v4.2.2, E-1) w zakresie G1:
 *   A. normalizacja candidate_key (v1 7.1, R-D)          T-N3, T-N47 (część unit)
 *   B. fingerprint (v1 5.2)                                T2, ADAPTER_ERROR
 *   C. rules_version (v1 5.4)                              T-N7
 *   D. predykaty Dc/Dr/P/R/P_after/role/eligible/SHARED_DOC  T-N52 (e)(e1-e4), T-N51, T-N47, T-N44
 *   E. triage jako tabela stan -> triage                   T-N40 A-E, T-N42, T-N37, T-N43, T-N32, T-N54
 *   F. recompute_head                                      T-N50 (8 przypadków), T-N49, T-N14, I1, I20, T-N53
 *   H. CandidateRules (§7.3/I5/§7.4/§7.5)                   T-N4, T-N30, T-N17, T-N18
 *   I. DecisionRules (v4.2.2 §3(ii), v4.1 §3.10, v4.2 §4)  T-N47 (pełne, bramki decyzji), T-N51 (część unit), G1-3
 *   G. niezmienniki statyczne modułu                       T-N10 (część statyczna), T-N39, E-1
 * Poziom dowodu: runtime tested (logika czysta); DB/schema/integracja = poza G1.
 */

require_once __DIR__ . '/../lib/identity/IdentityNormalizer.php';
require_once __DIR__ . '/../lib/identity/IdentityFingerprint.php';
require_once __DIR__ . '/../lib/identity/IdentityRulesVersion.php';
require_once __DIR__ . '/../lib/identity/IdentityPredicates.php';
require_once __DIR__ . '/../lib/identity/IdentityTriage.php';
require_once __DIR__ . '/../lib/identity/IdentityRecomputeHead.php';
require_once __DIR__ . '/../lib/identity/IdentityCandidateRules.php';
require_once __DIR__ . '/../lib/identity/IdentityDecisionRules.php';
require_once __DIR__ . '/support/InMemoryIdentityState.php';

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

/** @return string nazwa klasy wyjątku albo '' gdy brak wyjątku */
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
    echo "FAIL  brak ext/intl — uruchom: php -d extension=intl tests/identity_unit_test.php\n";
    exit(2);
}

// ---------------------------------------------------------------------------
// A. NORMALIZACJA (v1 7.1 dosłownie; R-D z v4.2.1)
// ---------------------------------------------------------------------------
echo "A. IdentityNormalizer::candidateKey / displayForm\n";

$k = fn(string $s): string => IdentityNormalizer::candidateKey($s);
sprawdz('upper-case', $k('luna2000-5-e0') === 'LUNA2000-5-E0');
sprawdz('spacje wokol separatora - znikaja (R-D)', $k('luna2000 - 5 - e0') === 'LUNA2000-5-E0', $k('luna2000 - 5 - e0'));
sprawdz('en-dash -> -', $k("LUNA2000\u{2013}5\u{2013}E0") === 'LUNA2000-5-E0');
sprawdz('em-dash -> -', $k("LUNA2000\u{2014}5\u{2014}E0") === 'LUNA2000-5-E0');
sprawdz('non-breaking hyphen -> -', $k("LUNA2000\u{2011}5\u{2011}E0") === 'LUNA2000-5-E0');
sprawdz('hyphen U+2010 -> -', $k("LUNA2000\u{2010}5\u{2010}E0") === 'LUNA2000-5-E0');
sprawdz('minus U+2212 -> -', $k("LUNA2000\u{2212}5\u{2212}E0") === 'LUNA2000-5-E0');
sprawdz('spacja WEWNETRZNA bez separatora = INNY klucz (R-D, granica tokenu)', $k('LUNA2000 5 E0') === 'LUNA2000 5 E0' && $k('LUNA2000 5 E0') !== $k('LUNA2000-5-E0'));
sprawdz('spacje wokol . i / znikaja', $k('TSM-NEG9RC .27 / 435') === 'TSM-NEG9RC.27/435', $k('TSM-NEG9RC .27 / 435'));
sprawdz('sufiks nawiasowy zachowany w kluczu', $k('SS-BG430-54MDH(T)') === 'SS-BG430-54MDH(T)');
sprawdz('(T) rozroznia klucze (T-N3)', $k('SS-BG430-54MDH') !== $k('SS-BG430-54MDH(T)'));
sprawdz('TSM-NEG9RC.27 435W zachowuje spacje wewnetrzna (R-D: != TSM-NEG9RC.27-435)', $k('TSM-NEG9RC.27 435W') === 'TSM-NEG9RC.27 435W' && $k('TSM-NEG9RC.27 435W') !== $k('TSM-NEG9RC.27-435'));
sprawdz('NBSP i tab zwijane do spacji', $k("JKM570N\u{00A0} \t72HL4-BDV") === 'JKM570N 72HL4-BDV', $k("JKM570N\u{00A0} \t72HL4-BDV"));
sprawdz('NFKC: pelnej szerokosci znaki -> ASCII', $k("\u{FF33}\u{FF35}\u{FF2E}-8K") === 'SUN-8K', $k("\u{FF33}\u{FF35}\u{FF2E}-8K"));
sprawdz('brak transliteracji poza NFKC (ä zostaje)', $k('Stäubli MC4') === 'STÄUBLI MC4');
sprawdz('trim + wielokrotne spacje', $k('  SUN-8K-SG01LP1-EU   AM2 ') === 'SUN-8K-SG01LP1-EU AM2');

$d = fn(string $s): string => IdentityNormalizer::displayForm($s);
sprawdz('display: trim + zwiniecie bialych znakow, bez upper-case', $d("  tsm-NEG9RC.27  435W \n") === 'tsm-NEG9RC.27 435W');
sprawdz('display zachowuje prefiks TSM- i (T)', $d('TSM-NEG9RC.27-435 (T)') === 'TSM-NEG9RC.27-435 (T)');
sprawdz('display nie zamienia myslnikow', $d("LUNA2000\u{2013}5") === "LUNA2000\u{2013}5");

// ---------------------------------------------------------------------------
// B. FINGERPRINT (v1 5.2; T2)
// ---------------------------------------------------------------------------
echo "B. IdentityFingerprint::compute\n";

$pola = [
    'name' => 'Falownik Deye SUN-8K-SG01LP1-EU',
    'short_description' => 'Hybrydowy 8 kW',
    'description' => '<p>Falownik <b>Deye</b> &amp; magazyn</p>',
    'producer_label' => 'Deye',
    'sku' => 'DEYE-8K',
    'ean' => null,
    'category_ref' => 130,
    'attachments' => [['url' => 'https://x.example/b.pdf', 'hash' => 'bb', 'name' => 'b.pdf'], ['url' => 'https://x.example/a.pdf', 'hash' => 'aa', 'name' => 'a.pdf']],
    'product_page_url' => 'https://x.example/p/8k',
    'supplier_own_code' => null,
];
$fp1 = IdentityFingerprint::compute($pola);
sprawdz('sha256 hex 64', (bool) preg_match('/^[0-9a-f]{64}$/', $fp1));
sprawdz('deterministyczny', IdentityFingerprint::compute($pola) === $fp1);
sprawdz('T2: cena/stock/zdjecia/availability (dodatkowe klucze) nie zmieniaja hasha',
    IdentityFingerprint::compute($pola + ['price' => 9.99, 'stock' => 3, 'images' => ['x'], 'availability' => 'missing']) === $fp1);
$polaOdwrocone = array_reverse($pola, true);
sprawdz('kolejnosc pol poza fingerprintem', IdentityFingerprint::compute($polaOdwrocone) === $fp1);
$polaZal = $pola;
$polaZal['attachments'] = array_reverse($pola['attachments']);
sprawdz('kolejnosc zalacznikow poza fingerprintem (NOTE G1-1)', IdentityFingerprint::compute($polaZal) === $fp1);
$polaZmiana = $pola;
$polaZmiana['name'] = 'Falownik Deye SUN-10K-SG01LP1-EU';
sprawdz('zmiana nazwy -> inny hash (CHANGED)', IdentityFingerprint::compute($polaZmiana) !== $fp1);
$polaZal2 = $pola;
$polaZal2['attachments'][] = ['url' => 'https://x.example/c.pdf', 'hash' => 'cc', 'name' => 'c.pdf'];
sprawdz('attachment_added -> inny hash', IdentityFingerprint::compute($polaZal2) !== $fp1);
$polaHtml = $pola;
$polaHtml['description'] = "<div>Falownik   <i>Deye</i>\n&amp;  magazyn</div>";
sprawdz('description: tekst bez HTML, encje, biale znaki -> ten sam hash', IdentityFingerprint::compute($polaHtml) === $fp1);
$polaNfkc = $pola;
$polaNfkc['name'] = "Falownik\u{00A0}Deye SUN-8K-SG01LP1-EU ";
sprawdz('NFKC + trim + zwiniecie w polach tekstowych', IdentityFingerprint::compute($polaNfkc) === $fp1);
$polaProducent = $pola;
$polaProducent['producer_label'] = 'Sklep Jelonek-dystrybutor';
sprawdz('producer_set -> inny hash', IdentityFingerprint::compute($polaProducent) !== $fp1);
$polaBrak = $pola;
unset($polaBrak['ean']);
sprawdz('brak KLUCZA pola -> IdentityAdapterException (ADAPTER_ERROR, nie zgadujemy)', rzuca(fn() => IdentityFingerprint::compute($polaBrak)) === 'IdentityAdapterException');
sprawdz('null w polu jest dopuszczalny (ean null != brak klucza)', rzuca(fn() => IdentityFingerprint::compute($pola)) === '');
sprawdz('zalacznik bez url/hash/name -> IdentityAdapterException', rzuca(fn() => IdentityFingerprint::compute(array_merge($pola, ['attachments' => [['type' => 'pdf']]]))) === 'IdentityAdapterException');
sprawdz('attachments null == pusta lista', IdentityFingerprint::compute(array_merge($pola, ['attachments' => null])) === IdentityFingerprint::compute(array_merge($pola, ['attachments' => []])));
$json = IdentityFingerprint::canonicalJson($pola);
sprawdz('kanoniczny JSON ma posortowane klucze', str_starts_with($json, '{"attachments":') && strpos($json, '"category_ref"') < strpos($json, '"description"'), $json);
sprawdz('kanoniczny JSON: attachments posortowane (a przed b)', strpos($json, '"hash":"aa"') < strpos($json, '"hash":"bb"'));

// ---------------------------------------------------------------------------
// C. RULES VERSION (v1 5.4; T-N7)
// ---------------------------------------------------------------------------
echo "C. IdentityRulesVersion\n";
$rv = IdentityRulesVersion::current();
sprawdz('format cand|dec|brand|pdfnorm|host', (bool) preg_match('/^cand-v\d+\|dec-v\d+\|brand-v\d+\|pdfnorm-v\d+\|host-v\d+$/', $rv), $rv);
sprawdz('generator_version = czlon cand', IdentityRulesVersion::generatorVersion() === IdentityRulesVersion::CANDIDATE_RULES);
sprawdz('trust_rule_version = host-v3 (rejestr zweryfikowanych domen producentow)', IdentityRulesVersion::trustRuleVersion() === 'host-v3');
sprawdz('rules_version produkcyjne = cand-v3|dec-v3|brand-v1|pdfnorm-v2|host-v3 (run B+C)', $rv === 'cand-v3|dec-v3|brand-v1|pdfnorm-v2|host-v3', $rv);
sprawdz('current() sklada dokladnie 5 stalych w kolejnosci cand|dec|brand|pdfnorm|host',
    $rv === IdentityRulesVersion::CANDIDATE_RULES . '|' . IdentityRulesVersion::DECISION_RULES . '|' . IdentityRulesVersion::BRAND_RULES . '|' . IdentityRulesVersion::PDFNORM_RULES . '|' . IdentityRulesVersion::HOST_RULES);

// ---------------------------------------------------------------------------
// pomocnicze buildery stanu
// ---------------------------------------------------------------------------
function glowa(array $override = []): array
{
    return $override + [
        'id' => 1, 'identity_fingerprint' => 'FP-A', 'rules_version' => IdentityRulesVersion::current(),
        'registry_hash' => 'REG-1', 'availability_state' => 'present', 'verification_status' => 'REVIEW',
        'accepted_source_type' => null, 'accepted_policy_path' => null, 'accepted_evidence_id' => null,
        'freshness_checked_at' => null, 'last_evaluation_id' => 10,
    ];
}

function kod(array $override = []): array
{
    return $override + [
        'rules_version' => IdentityRulesVersion::current(), 'registry_hash' => 'REG-1', 'enabled_paths' => [],
        'now' => new \DateTimeImmutable('2026-09-17 09:00:00'), 'freshness_days' => null,
    ];
}

// ---------------------------------------------------------------------------
// D. PREDYKATY
// ---------------------------------------------------------------------------
echo "D. IdentityPredicates\n";

$dec = fn(int $id, string $action, string $status, int $onEval = 10, array $x = []): array =>
    $x + ['id' => $id, 'identity_id' => 1, 'action' => $action, 'status' => $status, 'decided_on_evaluation_id' => $onEval];

sprawdz('Dc: ACCEPT_CANDIDATE ACTIVE', IdentityPredicates::codeActive([$dec(1, 'ACCEPT_CANDIDATE', 'ACTIVE')])['id'] === 1);
sprawdz('Dc: MARK_NO_MPN ACTIVE jest wymiaru CODE', IdentityPredicates::codeActive([$dec(1, 'MARK_NO_MPN', 'ACTIVE')]) !== null);
sprawdz('Dc: CONFIRM_OWN_ROLE nie jest CODE', IdentityPredicates::codeActive([$dec(1, 'CONFIRM_OWN_ROLE', 'ACTIVE')]) === null);
sprawdz('Dr: CONFIRM_OWN_ROLE ACTIVE', IdentityPredicates::roleActive([$dec(1, 'CONFIRM_OWN_ROLE', 'ACTIVE')])['id'] === 1);
sprawdz('Dc: REVOKED/REPLACED/SUPERSEDED nie sa ACTIVE',
    IdentityPredicates::codeActive([$dec(1, 'SET_CODE', 'REVOKED'), $dec(2, 'SET_CODE', 'REPLACED'), $dec(3, 'SET_CODE', 'SUPERSEDED_PENDING_REVIEW')]) === null);
sprawdz('Dc: dwie CODE ACTIVE -> IdentityInvariantException (UNIQUE active_key)',
    rzuca(fn() => IdentityPredicates::codeActive([$dec(1, 'SET_CODE', 'ACTIVE'), $dec(2, 'ACCEPT_CANDIDATE', 'ACTIVE')])) === 'IdentityInvariantException');
sprawdz('Dc + Dr wspolistnieja (T-N20)', IdentityPredicates::codeActive([$dec(1, 'SET_CODE', 'ACTIVE'), $dec(2, 'CONFIRM_OWN_ROLE', 'ACTIVE')]) !== null
    && IdentityPredicates::roleActive([$dec(1, 'SET_CODE', 'ACTIVE'), $dec(2, 'CONFIRM_OWN_ROLE', 'ACTIVE')]) !== null);
sprawdz('P: SUPERSEDED CODE', IdentityPredicates::pendingReview([$dec(1, 'SET_CODE', 'SUPERSEDED_PENDING_REVIEW')]));
sprawdz('P: SUPERSEDED ROLE tez liczy sie do P (v4.1 3.11)', IdentityPredicates::pendingReview([$dec(1, 'CONFIRM_OWN_ROLE', 'SUPERSEDED_PENDING_REVIEW')]));
sprawdz('P: brak SUPERSEDED -> FALSE', !IdentityPredicates::pendingReview([$dec(1, 'SET_CODE', 'ACTIVE'), $dec(2, 'REOPEN', 'RECORDED')]));

// R(head) — T-N52 (e) jako unit: d1 REOPEN, d2 CODE ACTIVE nowsza -> skonsumowany
$d1 = $dec(5, 'REOPEN', 'RECORDED', 10);
sprawdz('R: REOPEN RECORDED na E -> TRUE (T-N43, po id nie po czasie)', IdentityPredicates::reopenPending([$d1], 10)['id'] === 5);
sprawdz('R: REOPEN na starszej ocenie -> FALSE', IdentityPredicates::reopenPending([$d1], 11) === null);
sprawdz('R: last_evaluation_id NULL -> FALSE', IdentityPredicates::reopenPending([$d1], null) === null);
sprawdz('R: REOPEN o statusie innym niz RECORDED nie liczy sie (guard statusu)', IdentityPredicates::reopenPending([$dec(5, 'REOPEN', 'REVOKED', 10)], 10) === null);
sprawdz('T-N52(e): nowsza SET_CODE ACTIVE (id 6 > 5) konsumuje REOPEN -> R FALSE',
    IdentityPredicates::reopenPending([$d1, $dec(6, 'SET_CODE', 'ACTIVE', 10)], 10) === null);
sprawdz('T-N52(e) wariant MARK_NO_MPN konsumuje', IdentityPredicates::reopenPending([$d1, $dec(6, 'MARK_NO_MPN', 'ACTIVE', 10)], 10) === null);
sprawdz('T-N52(e) wariant ACCEPT_CANDIDATE konsumuje', IdentityPredicates::reopenPending([$d1, $dec(6, 'ACCEPT_CANDIDATE', 'ACTIVE', 10)], 10) === null);
sprawdz('(e2) REJECT_CANDIDATE (EVENT RECORDED) NIE konsumuje (T-N32)', IdentityPredicates::reopenPending([$d1, $dec(6, 'REJECT_CANDIDATE', 'RECORDED', 10)], 10) !== null);
sprawdz('(e4) CONFIRM_OWN_ROLE ACTIVE NIE konsumuje (wymiar ROLE)', IdentityPredicates::reopenPending([$d1, $dec(6, 'CONFIRM_OWN_ROLE', 'ACTIVE', 10)], 10) !== null);
sprawdz('(e3) nowszy REOPEN d3 po Dc2 REVOKED -> R TRUE dla d3, trigger = MAX(d.id)',
    IdentityPredicates::reopenPending([$d1, $dec(6, 'SET_CODE', 'REVOKED', 10), $dec(7, 'REOPEN', 'RECORDED', 10)], 10)['id'] === 7);
sprawdz('starsza CODE ACTIVE (id < d.id) nie konsumuje (klauzula d2.id > d.id)',
    IdentityPredicates::reopenPending([$dec(3, 'SET_CODE', 'ACTIVE', 10), $d1], 10) !== null);
sprawdz('CODE nowsza ale REPLACED -> nie konsumuje sama; konsumuje jej nastepca ACTIVE',
    IdentityPredicates::reopenPending([$d1, $dec(6, 'SET_CODE', 'REPLACED', 10)], 10) !== null
    && IdentityPredicates::reopenPending([$d1, $dec(6, 'SET_CODE', 'REPLACED', 10), $dec(7, 'SET_CODE', 'ACTIVE', 10)], 10) === null);
sprawdz('NOTE-5: dwa REOPEN spelniajace R -> MAX(d.id)',
    IdentityPredicates::reopenPending([$dec(5, 'REOPEN', 'RECORDED', 10), $dec(8, 'REOPEN', 'RECORDED', 10)], 10)['id'] === 8);

// P_after (v4.2.1 §2)
sprawdz('P_after: istniejace SUPERSEDED -> TRUE niezaleznie od triage', IdentityPredicates::pAfter([$dec(1, 'SET_CODE', 'SUPERSEDED_PENDING_REVIEW')], 'NEW', ''));
sprawdz('P_after: Dc ACTIVE + CHANGED -> TRUE', IdentityPredicates::pAfter([$dec(1, 'SET_CODE', 'ACTIVE')], 'CHANGED', ''));
sprawdz('P_after: Dr ACTIVE + REVERIFY rules -> TRUE', IdentityPredicates::pAfter([$dec(1, 'CONFIRM_OWN_ROLE', 'ACTIVE')], 'REVERIFY', 'rules'));
sprawdz('P_after: Dc ACTIVE + REVERIFY decision -> FALSE (decision nie supersede)', !IdentityPredicates::pAfter([$dec(1, 'SET_CODE', 'ACTIVE')], 'REVERIFY', 'decision:5'));
sprawdz('P_after: brak decyzji + CHANGED -> FALSE', !IdentityPredicates::pAfter([], 'CHANGED', ''));
sprawdz('P_after: REOPEN RECORDED + CHANGED -> FALSE (EVENT nie jest ACTIVE)', !IdentityPredicates::pAfter([$dec(1, 'REOPEN', 'RECORDED')], 'CHANGED', ''));
sprawdz('supersedes: tylko CHANGED i REVERIFY rules', IdentityPredicates::supersedes('CHANGED', '') && IdentityPredicates::supersedes('REVERIFY', 'rules')
    && !IdentityPredicates::supersedes('REVERIFY', 'freshness:2026-09-17') && !IdentityPredicates::supersedes('IDENTITY_MISSING', 'signal:registry_changed:x') && !IdentityPredicates::supersedes('NEW', ''));

// role_component / eligible (T-N47 R-B)
$cand = fn(int $id, string $key, ?string $role, string $status = 'PROPOSED', string $src = 'local_name'): array =>
    ['id' => $id, 'evaluation_id' => 10, 'candidate_key' => $key, 'candidate_code' => $key, 'designation_role' => $role, 'status' => $status, 'candidate_source' => $src];
$E1 = [$cand(1, 'LUNA2000-5-E0', 'COMPONENT', 'PROPOSED', 'attachment_pdf'), $cand(2, 'LUNA2000-5-E0', null, 'PROPOSED', 'local_name'), $cand(3, 'LUNA2000-15-S0', 'SYSTEM')];
sprawdz('role_component: klucz COMPONENT w E -> TRUE takze dla kandydata z innego zrodla (R-B)', IdentityPredicates::roleComponent($E1, 'LUNA2000-5-E0'));
sprawdz('role_component: klucz SYSTEM -> FALSE', !IdentityPredicates::roleComponent($E1, 'LUNA2000-15-S0'));
sprawdz('role_component po candidate_key(value) odmiany zapisu (R-D)', IdentityPredicates::roleComponent($E1, IdentityNormalizer::candidateKey('luna2000 - 5 - e0')));
sprawdz('role_component: granica N-12 — "LUNA2000 5 E0" inny klucz -> FALSE', !IdentityPredicates::roleComponent($E1, IdentityNormalizer::candidateKey('LUNA2000 5 E0')));
$E1rej = $E1;
$E1rej[0]['status'] = 'REJECTED';
sprawdz('role_component niezalezne od statusu (COMPONENT REJECTED nadal blokuje)', IdentityPredicates::roleComponent($E1rej, 'LUNA2000-5-E0'));
$el = IdentityPredicates::eligible($E1);
sprawdz('eligible: c2 (klucz komponentu, rola NULL) nie eligible; SYSTEM zawezenie -> tylko c3', count($el) === 1 && $el[0]['id'] === 3);
sprawdz('eligible: REJECTED z rola NULL nie eligible; SELECTED SYSTEM nie liczy sie do EXISTS SYSTEM (T-N47)',
    count(IdentityPredicates::eligible([$cand(1, 'A', null, 'REJECTED'), $cand(2, 'B', 'SYSTEM', 'SELECTED'), $cand(3, 'C', 'BASE')])) === 1
    && IdentityPredicates::eligible([$cand(1, 'A', null, 'REJECTED'), $cand(2, 'B', 'SYSTEM', 'SELECTED'), $cand(3, 'C', 'BASE')])[0]['id'] === 3);
sprawdz('eligible: konflikt rol (K SYSTEM + K COMPONENT) -> nikt (fail-closed, N-10)',
    IdentityPredicates::eligible([$cand(1, 'K', 'SYSTEM'), $cand(3, 'K', 'COMPONENT')]) === []);
sprawdz('eligible: jedyny COMPONENT -> pusty (COMPONENT_ONLY)', IdentityPredicates::eligible([$cand(1, 'K', 'COMPONENT')]) === []);
$elSB = IdentityPredicates::eligible([$cand(1, 'A', 'BASE'), $cand(2, 'B', 'SYSTEM'), $cand(3, 'C', null)]);
sprawdz('eligible: {BASE, SYSTEM, NULL} PROPOSED -> zawezenie do SYSTEM (tylko id 2)', count($elSB) === 1 && $elSB[0]['id'] === 2);
sprawdz('eligible: rola spoza {NULL,SYSTEM,BASE} (np. nieznana) nie eligible — whitelist rol', IdentityPredicates::eligible([$cand(1, 'A', 'OTHER')]) === []);
sprawdz('eligible: SELECTED SYSTEM + PROPOSED BASE -> BASE eligible (SYSTEM liczone tylko wsrod eligible)', IdentityPredicates::eligible([$cand(1, 'A', 'SYSTEM', 'SELECTED'), $cand(2, 'B', 'BASE')])[0]['id'] === 2);
sprawdz('eligible: 2 x BASE bez SYSTEM -> oba (PICK_VARIANT decyduje dalej)', count(IdentityPredicates::eligible([$cand(1, 'A', 'BASE'), $cand(2, 'B', 'BASE')])) === 2);

// SHARED_DOC (v4.1 3.5) — T-N44 po id ocen, nie po czasie
$st = new InMemoryIdentityState();
$eA = $st->addEvaluation(['identity_id' => 1, 'result_status' => 'AUTO_CANDIDATE']);               // id 1
$cA = $st->addCandidate(['evaluation_id' => $eA, 'identity_id' => 1, 'candidate_key' => 'GW12K-ET-20', 'candidate_code' => 'GW12K-ET-20']);
$chkA = $st->addEvidence(['evaluation_id' => $eA, 'identity_id' => 1, 'document_hash' => str_repeat('h', 64)]);
$matchA = $st->addEvidence(['evaluation_id' => $eA, 'identity_id' => 1, 'candidate_id' => $cA, 'document_hash' => str_repeat('h', 64)]);
$st->updateEvaluation($eA, ['selected_candidate_id' => $cA, 'selected_evidence_id' => $matchA]);
$headA = glowa(['id' => 1, 'verification_status' => 'AUTO_CANDIDATE', 'last_evaluation_id' => $eA]);
sprawdz('SHARED_DOC: brak innego produktu na hashu -> null', IdentityPredicates::sharedDocHash($headA, $st) === null);
$eB = $st->addEvaluation(['identity_id' => 2]);                                                     // id > eA
$st->addEvidence(['evaluation_id' => $eB, 'identity_id' => 2, 'document_hash' => str_repeat('h', 64), 'checked_at' => '2026-09-17 06:59:00']);
sprawdz('SHARED_DOC: discovery innego produktu z evaluation_id > naszej (ta sama sekunda) -> hash (T-N44)', IdentityPredicates::sharedDocHash($headA, $st) === str_repeat('h', 64));
sprawdz('SHARED_DOC: ACCEPTED-operator -> null (I15)', IdentityPredicates::sharedDocHash(glowa(['id' => 1, 'verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator', 'accepted_evidence_id' => $matchA, 'last_evaluation_id' => $eA]), $st) === null);
// ACCEPTED-auto: accepted_evidence_id wskazuje INNY dokument (hash g) niz E.selected (hash h) -> galaz accepted_evidence_id musi byc uzyta
$matchG = $st->addEvidence(['evaluation_id' => $eA, 'identity_id' => 1, 'candidate_id' => $cA, 'document_hash' => str_repeat('g', 64)]);
$headAutoG = glowa(['id' => 1, 'verification_status' => 'ACCEPTED', 'accepted_source_type' => 'auto', 'accepted_evidence_id' => $matchG, 'last_evaluation_id' => $eA]);
sprawdz('SHARED_DOC: ACCEPTED-auto po accepted_evidence_id (hash g bez sibling-a) -> null mimo sibling-a na h', IdentityPredicates::sharedDocHash($headAutoG, $st) === null);
$eB2 = $st->addEvaluation(['identity_id' => 3]);
$st->addEvidence(['evaluation_id' => $eB2, 'identity_id' => 3, 'document_hash' => str_repeat('g', 64)]);
sprawdz('SHARED_DOC: ACCEPTED-auto po accepted_evidence_id -> hash g po discovery sibling-a na g', IdentityPredicates::sharedDocHash($headAutoG, $st) === str_repeat('g', 64));
sprawdz('SHARED_DOC: REVIEW -> null', IdentityPredicates::sharedDocHash(glowa(['id' => 1, 'verification_status' => 'REVIEW', 'last_evaluation_id' => $eA]), $st) === null);
$eA2 = $st->addEvaluation(['identity_id' => 1, 'result_status' => 'AUTO_CANDIDATE']);               // REVERIFY -> REFUSE: bez selected_evidence
sprawdz('SHARED_DOC (T-N44): AUTO_CANDIDATE po REVERIFY, E bez selected_evidence -> strukturalnie FALSE', IdentityPredicates::sharedDocHash(glowa(['id' => 1, 'verification_status' => 'AUTO_CANDIDATE', 'last_evaluation_id' => $eA2]), $st) === null);
$eC = $st->addEvaluation(['identity_id' => 4]);
$st->addEvidence(['evaluation_id' => $eC, 'identity_id' => 4, 'document_hash' => str_repeat('h', 64)]);
sprawdz('SHARED_DOC (T-N44 czesc 3): kolejne discovery C na h -> A nadal FALSE (brak selected evidence)', IdentityPredicates::sharedDocHash(glowa(['id' => 1, 'verification_status' => 'AUTO_CANDIDATE', 'last_evaluation_id' => $eA2]), $st) === null);
sprawdz('SHARED_DOC: last_evaluation_id wskazujacy nieistniejaca ocene -> IdentityInvariantException (FK)', rzuca(fn() => IdentityPredicates::sharedDocHash(glowa(['id' => 1, 'verification_status' => 'AUTO_CANDIDATE', 'last_evaluation_id' => 9999]), $st)) === 'IdentityInvariantException');
sprawdz('SHARED_DOC: accepted_evidence_id nieistniejacy -> IdentityInvariantException (FK)', rzuca(fn() => IdentityPredicates::sharedDocHash(glowa(['id' => 1, 'verification_status' => 'ACCEPTED', 'accepted_source_type' => 'auto', 'accepted_evidence_id' => 9999, 'last_evaluation_id' => $eA]), $st)) === 'IdentityInvariantException');

// ---------------------------------------------------------------------------
// E. TRIAGE — tabela stan -> triage (v4 3.2 + v4.1 + v4.2 + v4.2.2)
// ---------------------------------------------------------------------------
echo "E. IdentityTriage::decide\n";

/** stan domyślny: istnieje ocena DONE id 10 dla identity 1 (glowa() wskazuje last_evaluation_id 10 — FK) */
$stanDomyslny = function (): InMemoryIdentityState {
    $s = new InMemoryIdentityState();
    $s->addEvaluation(['id' => 10, 'identity_id' => 1, 'result_status' => 'REVIEW']);
    return $s;
};
$t = function (?array $head, string $fp, string $avail, array $codeOverride = [], ?InMemoryIdentityState $state = null) use ($stanDomyslny): array {
    return IdentityTriage::decide($head, ['fingerprint' => $fp, 'availability' => $avail], kod($codeOverride), $state ?? $stanDomyslny());
};
$oczekuj = fn(array $r, string $triage, string $trigger, bool $withdrawn = false): bool =>
    $r['triage'] === $triage && $r['trigger_ref'] === $trigger && $r['withdrawn'] === $withdrawn;

sprawdz('1 NEW: brak glowy', $oczekuj($t(null, 'FP-A', 'present'), 'NEW', ''));
sprawdz('1 NEW: glowa PENDING (last_evaluation_id NULL) po M2 (T-M1)', $oczekuj($t(glowa(['last_evaluation_id' => null, 'verification_status' => 'PENDING']), 'FP-A', 'present'), 'NEW', ''));
sprawdz('0 NEW absent -> WITHDRAWN (T-N40)', $oczekuj($t(null, 'FP-A', 'missing'), 'NEW', '', true));
sprawdz('6 UNCHANGED: identyczny stan, 0 pracy (T3)', $oczekuj($t(glowa(), 'FP-A', 'present'), 'UNCHANGED', ''));
sprawdz('2 CHANGED: fingerprint <>', $oczekuj($t(glowa(), 'FP-B', 'present'), 'CHANGED', ''));
sprawdz('T2: zmiana ceny (ten sam fp) -> UNCHANGED', $oczekuj($t(glowa(), 'FP-A', 'present'), 'UNCHANGED', ''));
sprawdz('3(a) rules bump -> REVERIFY rules (T-N7)', $oczekuj($t(glowa(['rules_version' => 'cand-v1|dec-v1|brand-v1|pdfnorm-v1|host-v1']), 'FP-A', 'present'), 'REVERIFY', 'rules'));
sprawdz('2 przed 3: CHANGED ma pierwszenstwo nad rules', $oczekuj($t(glowa(['rules_version' => 'x']), 'FP-B', 'present'), 'CHANGED', ''));

// T-N40 A-E: bramka 0
$stR = new InMemoryIdentityState();
sprawdz('0 (ii) AUTO_CANDIDATE present->absent bez P/R -> IDENTITY_MISSING absent, WITHDRAWN (T-N40 A)',
    $oczekuj($t(glowa(['verification_status' => 'AUTO_CANDIDATE']), 'FP-A', 'missing', [], $stR), 'IDENTITY_MISSING', 'signal:availability:absent', true));
sprawdz('0: REJECTED + absent -> UNCHANGED (T-N40 A run+1)', $oczekuj($t(glowa(['verification_status' => 'REJECTED', 'availability_state' => 'missing']), 'FP-A', 'missing'), 'UNCHANGED', ''));
sprawdz('0: ACCEPTED-operator + absent -> UNCHANGED (T-N40 B)', $oczekuj($t(glowa(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator']), 'FP-A', 'missing'), 'UNCHANGED', ''));
sprawdz('0: ACCEPTED-auto + absent + rules bump -> UNCHANGED, odroczone (T-N40 C)', $oczekuj($t(glowa(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'auto', 'rules_version' => 'x']), 'FP-A', 'missing'), 'UNCHANGED', ''));
sprawdz('0: CHANGED na wycofanym REVIEW o availability_state absent -> UNCHANGED (odroczone)', $oczekuj($t(glowa(['availability_state' => 'missing']), 'FP-B', 'missing'), 'UNCHANGED', ''));
$stP = new InMemoryIdentityState();
$stP->addDecision(['identity_id' => 1, 'action' => 'SET_CODE', 'value' => 'X', 'status' => 'SUPERSEDED_PENDING_REVIEW', 'decided_on_evaluation_id' => 9]);
sprawdz('0 (Δ1): REVIEW z P TRUE + absent -> UNCHANGED, E zostaje w widoku (T-N40 D)', $oczekuj($t(glowa(), 'FP-A', 'missing', [], $stP), 'UNCHANGED', ''));
$stRe = new InMemoryIdentityState();
$stRe->addDecision(['identity_id' => 1, 'action' => 'REOPEN', 'status' => 'RECORDED', 'decided_on_evaluation_id' => 10]);
sprawdz('0 (Δ1): REVIEW z R TRUE + absent -> UNCHANGED (T-N40 E)', $oczekuj($t(glowa(), 'FP-A', 'missing', [], $stRe), 'UNCHANGED', ''));
sprawdz('5(iii): REJECTED + present -> IDENTITY_MISSING availability:present (T-N40 A powrot)',
    $oczekuj($t(glowa(['verification_status' => 'REJECTED', 'availability_state' => 'missing']), 'FP-A', 'present'), 'IDENTITY_MISSING', 'signal:availability:present'));
sprawdz('literalna wartosc adaptera: "absent" jako inna niz present tez jest wycofaniem (NOTE-2)',
    $oczekuj($t(glowa(['verification_status' => 'REVIEW']), 'FP-A', 'absent'), 'IDENTITY_MISSING', 'signal:availability:absent', true));

// 3(c) R(head) + konsumpcja — T-N43, T-N32, T-N52(e)
sprawdz('3(c): REOPEN RECORDED na E -> REVERIFY decision:<id> (T-N43)', $oczekuj($t(glowa(), 'FP-A', 'present', [], $stRe), 'REVERIFY', 'decision:1'));
$stE = new InMemoryIdentityState();
$stE->addDecision(['identity_id' => 1, 'action' => 'SET_CODE', 'value' => 'X', 'status' => 'REVOKED', 'decided_on_evaluation_id' => 10, 'revoked_by_decision_id' => 2]);
$stE->addDecision(['identity_id' => 1, 'action' => 'REOPEN', 'status' => 'RECORDED', 'decided_on_evaluation_id' => 10]);
$stE->addDecision(['identity_id' => 1, 'action' => 'SET_CODE', 'value' => 'Y', 'status' => 'ACTIVE', 'decided_on_evaluation_id' => 10]);
sprawdz('T-N52(e): REOPEN d1 -> SET_CODE Y (Dc2 nowsza) -> run UNCHANGED (0 ocen)',
    $oczekuj($t(glowa(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator']), 'FP-A', 'present', [], $stE), 'UNCHANGED', ''));
$stE2 = new InMemoryIdentityState();
$stE2->addDecision(['identity_id' => 1, 'action' => 'REOPEN', 'status' => 'RECORDED', 'decided_on_evaluation_id' => 10]);
$stE2->addDecision(['identity_id' => 1, 'action' => 'REJECT_CANDIDATE', 'status' => 'RECORDED', 'candidate_id' => 99, 'decided_on_evaluation_id' => 10]);
sprawdz('(e2)/T-N32: REJECT po REOPEN -> nadal REVERIFY decision:1', $oczekuj($t(glowa(), 'FP-A', 'present', [], $stE2), 'REVERIFY', 'decision:1'));
$stE3 = new InMemoryIdentityState();
$stE3->addDecision(['identity_id' => 1, 'action' => 'REOPEN', 'status' => 'RECORDED', 'decided_on_evaluation_id' => 10]);
$stE3->addDecision(['identity_id' => 1, 'action' => 'SET_CODE', 'value' => 'Y', 'status' => 'REVOKED', 'decided_on_evaluation_id' => 10]);
$stE3->addDecision(['identity_id' => 1, 'action' => 'REOPEN', 'status' => 'RECORDED', 'decided_on_evaluation_id' => 10]);
sprawdz('(e3): nowszy REOPEN d3 po rewokacji Dc2 -> REVERIFY decision:3 (MAX id)', $oczekuj($t(glowa(), 'FP-A', 'present', [], $stE3), 'REVERIFY', 'decision:3'));
$stE4 = new InMemoryIdentityState();
$stE4->addDecision(['identity_id' => 1, 'action' => 'REOPEN', 'status' => 'RECORDED', 'decided_on_evaluation_id' => 10]);
$stE4->addDecision(['identity_id' => 1, 'action' => 'CONFIRM_OWN_ROLE', 'manufacturer_id' => 7, 'status' => 'ACTIVE', 'decided_on_evaluation_id' => 10]);
sprawdz('(e4): CONFIRM_OWN_ROLE po REOPEN nie konsumuje -> REVERIFY decision:1', $oczekuj($t(glowa(), 'FP-A', 'present', [], $stE4), 'REVERIFY', 'decision:1'));

// 4 skrót — T-N42, T-N46
$stDc = new InMemoryIdentityState();
$stDc->addDecision(['identity_id' => 1, 'action' => 'SET_CODE', 'value' => 'X', 'status' => 'ACTIVE', 'decided_on_evaluation_id' => 10]);
$acc = glowa(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator']);
sprawdz('4: SET_CODE -> run+1 UNCHANGED (T-N42)', $oczekuj($t($acc, 'FP-A', 'present', [], $stDc), 'UNCHANGED', ''));
sprawdz('4: ACCEPTED-operator + registry bump -> UNCHANGED (rejestr poza zakresem decyzji, T-N46/T-N54)', $oczekuj($t($acc, 'FP-A', 'present', ['registry_hash' => 'REG-2'], $stDc), 'UNCHANGED', ''));
sprawdz('4: ACCEPTED-operator + policy toggle -> UNCHANGED', $oczekuj($t($acc, 'FP-A', 'present', ['enabled_paths' => ['P-A1-EXACT']], $stDc), 'UNCHANGED', ''));
sprawdz('CHANGED przy Dc ACTIVE -> CHANGED (jedyna droga supersede + rules)', $oczekuj($t($acc, 'FP-B', 'present', [], $stDc), 'CHANGED', ''));
sprawdz('rules przy Dc ACTIVE -> REVERIFY rules', $oczekuj($t(glowa(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator', 'rules_version' => 'x']), 'FP-A', 'present', [], $stDc), 'REVERIFY', 'rules'));
sprawdz('4: NO_MPN (MARK_NO_MPN ACTIVE) -> UNCHANGED', (function () use ($t) {
    $s = new InMemoryIdentityState();
    $s->addDecision(['identity_id' => 1, 'action' => 'MARK_NO_MPN', 'status' => 'ACTIVE', 'decided_on_evaluation_id' => 10]);
    return $t(glowa(['verification_status' => 'NO_MPN']), 'FP-A', 'present', ['registry_hash' => 'REG-2'], $s)['triage'] === 'UNCHANGED';
})());

// 3(b) freshness — T-N37 scope
$auto = glowa(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'auto', 'accepted_policy_path' => 'P-A1-EXACT', 'freshness_checked_at' => '2026-01-01 00:00:00']);
sprawdz('3(b): ACCEPTED-auto po progu -> REVERIFY freshness:<data runu>', $oczekuj($t($auto, 'FP-A', 'present', ['freshness_days' => 30, 'enabled_paths' => ['P-A1-EXACT']]), 'REVERIFY', 'freshness:2026-09-17'));
sprawdz('3(b): ACCEPTED-auto przed progiem -> nie freshness', $t(glowa(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'auto', 'accepted_policy_path' => 'P-A1-EXACT', 'freshness_checked_at' => '2026-09-10 00:00:00']), 'FP-A', 'present', ['freshness_days' => 30, 'enabled_paths' => ['P-A1-EXACT']])['triage'] === 'UNCHANGED');
sprawdz('3(b): prog wylaczony (N1: freshness_days null) -> nie freshness', $t($auto, 'FP-A', 'present', ['enabled_paths' => ['P-A1-EXACT']])['triage'] === 'UNCHANGED');
sprawdz('T-N37: REVIEW nigdy freshness', $t(glowa(['freshness_checked_at' => '2026-01-01 00:00:00']), 'FP-A', 'present', ['freshness_days' => 30])['triage'] === 'UNCHANGED');
sprawdz('T-N37: ACCEPTED-operator nigdy freshness', $t(glowa(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator', 'freshness_checked_at' => '2026-01-01 00:00:00']), 'FP-A', 'present', ['freshness_days' => 30], $stDc)['triage'] === 'UNCHANGED');

// 3(e), 3(g), 5(i) — T-N54, T-N25
sprawdz('3(e): auto path wylaczony -> REVERIFY auto_path_disabled:<path>', $oczekuj($t($auto, 'FP-A', 'present', ['enabled_paths' => []]), 'REVERIFY', 'auto_path_disabled:P-A1-EXACT'));
sprawdz('3(g): ACCEPTED-auto + registry bump -> REVERIFY registry:<hash16> (T-N54)', $oczekuj($t($auto, 'FP-A', 'present', ['enabled_paths' => ['P-A1-EXACT'], 'registry_hash' => 'REG-2']), 'REVERIFY', 'registry:REG-2'));
sprawdz('5(i): REVIEW + registry bump -> IDENTITY_MISSING signal:registry_changed (T-N25)', $oczekuj($t(glowa(), 'FP-A', 'present', ['registry_hash' => str_repeat('a', 64)]), 'IDENTITY_MISSING', 'signal:registry_changed:' . str_repeat('a', 16)));
sprawdz('5(i): UNKNOWN + registry bump -> IDENTITY_MISSING', $t(glowa(['verification_status' => 'UNKNOWN']), 'FP-A', 'present', ['registry_hash' => 'REG-2'])['triage'] === 'IDENTITY_MISSING');
sprawdz('5(i): AUTO_CANDIDATE + registry bump -> IDENTITY_MISSING (zbior {REVIEW, UNKNOWN, AUTO_CANDIDATE})', $t(glowa(['verification_status' => 'AUTO_CANDIDATE']), 'FP-A', 'present', ['registry_hash' => 'REG-2'])['triage'] === 'IDENTITY_MISSING');
sprawdz('kolejnosc 3(e) przed 3(g): auto path wylaczony + registry bump -> auto_path_disabled', $t($auto, 'FP-A', 'present', ['enabled_paths' => [], 'registry_hash' => 'REG-2'])['trigger_ref'] === 'auto_path_disabled:P-A1-EXACT');
sprawdz('5(i): REJECTED + registry bump -> availability:present ma pierwszenstwo? NIE: REJECTED nie jest w zbiorze 5(i); 5(iii) -> present',
    $oczekuj($t(glowa(['verification_status' => 'REJECTED', 'availability_state' => 'missing']), 'FP-A', 'present', ['registry_hash' => 'REG-2']), 'IDENTITY_MISSING', 'signal:availability:present'));
sprawdz('T-N25: ten sam hash -> UNCHANGED (predykat skonsumowany przez DONE)', $t(glowa(['registry_hash' => 'REG-2']), 'FP-A', 'present', ['registry_hash' => 'REG-2'])['triage'] === 'UNCHANGED');

// 3(d) SHARED_DOC w triage
sprawdz('3(d): AUTO_CANDIDATE z discovery sibling-a po naszej ocenie -> REVERIFY document_shared:<hash16>',
    $oczekuj($t($headA, 'FP-A', 'present', [], $st), 'REVERIFY', 'document_shared:' . str_repeat('h', 16)));
sprawdz('kolejnosc 3: rules przed document_shared',
    $t(glowa(['verification_status' => 'AUTO_CANDIDATE', 'last_evaluation_id' => $eA, 'rules_version' => 'x']), 'FP-A', 'present', [], $st)['trigger_ref'] === 'rules');
$stRS = clone $st;
$idReopenRS = $stRS->addDecision(['identity_id' => 1, 'action' => 'REOPEN', 'status' => 'RECORDED', 'decided_on_evaluation_id' => $eA]);
sprawdz('kolejnosc 3: decision (R) przed document_shared — oba TRUE -> decision:<id>',
    $t($headA, 'FP-A', 'present', [], $stRS)['trigger_ref'] === 'decision:' . $idReopenRS && IdentityPredicates::sharedDocHash($headA, $stRS) !== null);

// ---------------------------------------------------------------------------
// F. RECOMPUTE HEAD (v4 4.3 + v4.1 3.1(iv)/3.9 + v4.2 3.4 + v4.2.2 R)
// ---------------------------------------------------------------------------
echo "F. IdentityRecomputeHead::compute\n";

$ev = fn(array $o = []): array => $o + ['id' => 10, 'identity_id' => 1, 'run_state' => 'DONE', 'result_status' => 'REVIEW',
    'identity_fingerprint' => 'FP-A', 'rules_version' => IdentityRulesVersion::current(), 'registry_hash' => 'REG-1',
    'input_snapshot_json' => ['availability' => 'present', 'name' => 'x'], 'resolved_manufacturer_type' => 'EXTERNAL',
    'resolved_manufacturer_id' => 3, 'resolved_identity_class' => 'EXTERNAL_MANUFACTURER_MPN', 'selected_candidate_id' => null,
    'selected_evidence_id' => null, 'policy_path' => null, 'component_codes_json' => null, 'reason_code' => 'NOTATION_AMBIGUOUS',
    'suggested_action' => 'PICK_VARIANT', 'retry_after_signal' => 'attachment_added', 'confidence' => '0.40', 'finished_at' => '2026-09-17 07:00:00'];
$C0 = [$cand(1, 'TSM-NEG9RC.27-435', null)];
$dcAccept = $dec(20, 'ACCEPT_CANDIDATE', 'ACTIVE', 10, ['value' => 'TSM-NEG9RC.27-435', 'candidate_id' => 1, 'evidence_id' => 5, 'is_own_code' => 0, 'decided_at' => '2026-09-17 08:00:00']);
$dcSetOwn = $dec(21, 'SET_CODE', 'ACTIVE', 10, ['value' => 'JEL-123', 'is_own_code' => 1, 'decided_at' => '2026-09-17 08:01:00']);
$dcNoMpn = $dec(22, 'MARK_NO_MPN', 'ACTIVE', 10, ['decided_at' => '2026-09-17 08:02:00']);
$drActive = $dec(30, 'CONFIRM_OWN_ROLE', 'ACTIVE', 10, ['manufacturer_id' => 7]);

$h = IdentityRecomputeHead::compute($ev(), $C0, [], []);
sprawdz('brak decyzji: verification_status = E.result_status, reason/action/confidence/retry z E', $h['verification_status'] === 'REVIEW' && $h['reason_code'] === 'NOTATION_AMBIGUOUS' && $h['suggested_action'] === 'PICK_VARIANT' && $h['confidence'] === '0.40' && $h['retry_after_signal'] === 'attachment_added');
sprawdz('kolumny E -> glowa (fp, rules, registry, availability_state, last_evaluation_id/at)', $h['identity_fingerprint'] === 'FP-A' && $h['registry_hash'] === 'REG-1' && $h['availability_state'] === 'present' && $h['last_evaluation_id'] === 10 && $h['last_evaluated_at'] === '2026-09-17 07:00:00');
$I7_DESIGN = ['identity_fingerprint', 'rules_version', 'registry_hash', 'availability_state', 'manufacturer_type', 'manufacturer_id', 'identity_class',
    'verification_status', 'accepted_code', 'accepted_source_type', 'accepted_policy_path', 'accepted_evidence_id', 'accepted_decision_id', 'accepted_at',
    'component_codes_json', 'confidence', 'reason_code', 'suggested_action', 'retry_after_signal', 'last_evaluation_id', 'last_evaluated_at', 'freshness_checked_at'];
sprawdz('zbior I7 = literalna lista z v4 4.3 + v4.1 3.1(i)/3.8 (22 kolumny), dokladnie i tylko', count($I7_DESIGN) === 22 && array_keys($h) === $I7_DESIGN && IdentityRecomputeHead::I7_COLUMNS === $I7_DESIGN);
sprawdz('brak Dc: accepted_* NULL x6, freshness NULL', $h['accepted_code'] === null && $h['accepted_source_type'] === null && $h['accepted_policy_path'] === null && $h['accepted_evidence_id'] === null && $h['accepted_decision_id'] === null && $h['accepted_at'] === null && $h['freshness_checked_at'] === null);
sprawdz('brak Dr: manufacturer_* i identity_class z E.resolved_*', $h['manufacturer_type'] === 'EXTERNAL' && $h['manufacturer_id'] === 3 && $h['identity_class'] === 'EXTERNAL_MANUFACTURER_MPN');

// T-N50: tabela 3.9 × {Dc: brak, ACCEPT own=0, SET_CODE own=1, MARK_NO_MPN} × {Dr: brak, ACTIVE} = 8 przypadków
$przypadki = [
    // [Dc, Dr, status, class, type, mfr_id, accepted_code, reason, action]
    [null, null, 'REVIEW', 'EXTERNAL_MANUFACTURER_MPN', 'EXTERNAL', 3, null, 'NOTATION_AMBIGUOUS', 'PICK_VARIANT'],
    [$dcAccept, null, 'ACCEPTED', 'EXTERNAL_MANUFACTURER_MPN', 'EXTERNAL', 3, 'TSM-NEG9RC.27-435', null, null],
    [$dcSetOwn, null, 'ACCEPTED', 'UNKNOWN', 'EXTERNAL', 3, 'JEL-123', 'OWN_ROLE_UNPROVED', 'CONFIRM_OWN_ROLE'],
    [$dcNoMpn, null, 'NO_MPN', 'NO_MPN', 'EXTERNAL', 3, null, null, null],
    [null, $drActive, 'REVIEW', 'UNKNOWN', 'OWN_PROVED', 7, null, 'CODE_MISSING', 'SET_CODE'],
    [$dcAccept, $drActive, 'ACCEPTED', 'EXTERNAL_MANUFACTURER_MPN', 'OWN_PROVED', 7, 'TSM-NEG9RC.27-435', null, null],
    [$dcSetOwn, $drActive, 'ACCEPTED', 'SUPPLIER_OWN_PRODUCT_CODE', 'OWN_PROVED', 7, 'JEL-123', null, null],
    [$dcNoMpn, $drActive, 'NO_MPN', 'NO_MPN', 'OWN_PROVED', 7, null, null, null],
];
foreach ($przypadki as $i => [$Dc, $Dr, $vs, $cls, $mt, $mid, $code, $reason, $action]) {
    $decs = array_values(array_filter([$Dc, $Dr]));
    $r = IdentityRecomputeHead::compute($ev(), $C0, $decs, []);
    $ok = $r['verification_status'] === $vs && $r['identity_class'] === $cls && $r['manufacturer_type'] === $mt && $r['manufacturer_id'] === $mid
        && $r['accepted_code'] === $code && $r['reason_code'] === $reason && $r['suggested_action'] === $action;
    sprawdz("T-N50 przypadek " . ($i + 1) . " (Dc=" . ($Dc['action'] ?? 'brak') . ", Dr=" . ($Dr ? 'ACTIVE' : 'brak') . ") -> {$vs}/{$cls}/{$mt}", $ok, json_encode([$r['verification_status'], $r['identity_class'], $r['manufacturer_type'], $r['manufacturer_id'], $r['accepted_code'], $r['reason_code'], $r['suggested_action']]));
}
$r = IdentityRecomputeHead::compute($ev(), $C0, [$dcAccept], []);
sprawdz('Dc: accepted_* = (value, operator, NULL, evidence_id, decision id, decided_at)', $r['accepted_source_type'] === 'operator' && $r['accepted_policy_path'] === null && $r['accepted_evidence_id'] === 5 && $r['accepted_decision_id'] === 20 && $r['accepted_at'] === '2026-09-17 08:00:00' && $r['freshness_checked_at'] === null);
sprawdz('Dc: confidence/retry NULL (NOTE G1-2)', $r['confidence'] === null && $r['retry_after_signal'] === null);
$r = IdentityRecomputeHead::compute($ev(), $C0, [$dcNoMpn], []);
sprawdz('MARK_NO_MPN: accepted_code NULL, accepted_decision_id = Dc.id (I1 trzyma)', $r['accepted_code'] === null && $r['accepted_decision_id'] === 22 && $r['verification_status'] === 'NO_MPN');
$evidenceDr = [['id' => 5, 'evaluation_id' => 10, 'identity_id' => 1, 'candidate_id' => 1, 'checked_at' => '2026-09-16 12:00:00']];
$r = IdentityRecomputeHead::compute($ev(['result_status' => 'ACCEPTED_BY_POLICY', 'selected_candidate_id' => 1, 'selected_evidence_id' => 5, 'reason_code' => null, 'suggested_action' => null]), $C0, [$drActive], $evidenceDr);
sprawdz('Dr bez Dc, E=ABP (N-13): ACCEPTED-auto, klasa UNKNOWN (CODE_MISSING/SET_CODE, tabela 3.9 literalnie) = "ACCEPTED z klasa UNKNOWN" osobny raport',
    $r['verification_status'] === 'ACCEPTED' && $r['accepted_source_type'] === 'auto' && $r['identity_class'] === 'UNKNOWN' && $r['manufacturer_type'] === 'OWN_PROVED' && $r['reason_code'] === 'CODE_MISSING' && $r['suggested_action'] === 'SET_CODE');

// gałęzie R i P — kolejność Dc -> R -> P -> E
$reopen = $dec(40, 'REOPEN', 'RECORDED', 10);
$r = IdentityRecomputeHead::compute($ev(), $C0, [$dec(39, 'SET_CODE', 'REVOKED', 10, ['value' => 'X']), $reopen], []);
sprawdz('R: REOPEN na E bez nowszej Dc -> REVIEW OPERATOR_REOPEN / DEFER_RETRY, accepted NULL', $r['verification_status'] === 'REVIEW' && $r['reason_code'] === 'OPERATOR_REOPEN' && $r['suggested_action'] === 'DEFER_RETRY' && $r['accepted_code'] === null);
$r = IdentityRecomputeHead::compute($ev(), $C0, [$dec(39, 'SET_CODE', 'REVOKED', 10), $reopen, $dec(41, 'SET_CODE', 'ACTIVE', 10, ['value' => 'Y', 'decided_at' => '2026-09-17 08:05:00'])], []);
sprawdz('T-N52(e) recompute: Dc2 po REOPEN -> ACCEPTED Y (Dc przed R; R i tak skonsumowany)', $r['verification_status'] === 'ACCEPTED' && $r['accepted_code'] === 'Y' && $r['accepted_decision_id'] === 41);
$r = IdentityRecomputeHead::compute($ev(), $C0, [$dec(39, 'SET_CODE', 'SUPERSEDED_PENDING_REVIEW', 9, ['value' => 'X', 'superseded_by_evaluation_id' => 10])], []);
sprawdz('P: Dc SUPERSEDED, brak ACTIVE -> REVIEW OPERATOR_DECISION_INVALIDATED / RECONFIRM_OR_REPLACE', $r['verification_status'] === 'REVIEW' && $r['reason_code'] === 'OPERATOR_DECISION_INVALIDATED' && $r['suggested_action'] === 'RECONFIRM_OR_REPLACE');
$r = IdentityRecomputeHead::compute($ev(), $C0, [$dec(39, 'CONFIRM_OWN_ROLE', 'SUPERSEDED_PENDING_REVIEW', 9, ['manufacturer_id' => 7, 'superseded_by_evaluation_id' => 10])], []);
sprawdz('T-N52(c): ROLE SUPERSEDED bez Dc -> REVIEW INVALIDATED (rola); manufacturer z E', $r['verification_status'] === 'REVIEW' && $r['reason_code'] === 'OPERATOR_DECISION_INVALIDATED' && $r['manufacturer_type'] === 'EXTERNAL');
$r = IdentityRecomputeHead::compute($ev(), $C0, [$dec(39, 'CONFIRM_OWN_ROLE', 'SUPERSEDED_PENDING_REVIEW', 9, ['manufacturer_id' => 7, 'superseded_by_evaluation_id' => 10]), $dcSetOwn], []);
sprawdz('T-N52(b): ROLE SUPERSEDED + Dc own=1 -> ACCEPTED, klasa UNKNOWN (OWN_ROLE_UNPROVED), P nie wplywa przy Dc', $r['verification_status'] === 'ACCEPTED' && $r['identity_class'] === 'UNKNOWN' && $r['reason_code'] === 'OWN_ROLE_UNPROVED' && $r['suggested_action'] === 'CONFIRM_OWN_ROLE');
$r = IdentityRecomputeHead::compute($ev(), $C0, [$reopen, $dec(42, 'SET_CODE', 'SUPERSEDED_PENDING_REVIEW', 9, ['value' => 'X', 'superseded_by_evaluation_id' => 10])], []);
sprawdz('kolejnosc R przed P', $r['reason_code'] === 'OPERATOR_REOPEN');
// NOTE G1-7: Dr bez Dc w galezi E -> tabela klas nadpisuje E.*; R/P zachowuja wlasny powod
$r = IdentityRecomputeHead::compute($ev(['reason_code' => 'NO_EXTERNAL_CHECK', 'suggested_action' => 'REQUEST_SUPPLIER_DATA']), $C0, [$drActive], []);
sprawdz('NOTE G1-7: Dr bez Dc, E=REVIEW z wlasnym reason -> CODE_MISSING / SET_CODE (tabela 3.9 nadpisuje E)', $r['reason_code'] === 'CODE_MISSING' && $r['suggested_action'] === 'SET_CODE' && $r['verification_status'] === 'REVIEW');
$r = IdentityRecomputeHead::compute($ev(), $C0, [$drActive, $dec(39, 'SET_CODE', 'REVOKED', 10), $reopen], []);
sprawdz('NOTE G1-7: Dr bez Dc + R -> OPERATOR_REOPEN zostaje', $r['reason_code'] === 'OPERATOR_REOPEN' && $r['suggested_action'] === 'DEFER_RETRY');
$r = IdentityRecomputeHead::compute($ev(), $C0, [$dec(39, 'CONFIRM_OWN_ROLE', 'SUPERSEDED_PENDING_REVIEW', 9, ['manufacturer_id' => 7, 'superseded_by_evaluation_id' => 10])], []);
sprawdz('NOTE G1-7: P (ROLE SUPERSEDED, Dr brak) -> OPERATOR_DECISION_INVALIDATED zostaje', $r['reason_code'] === 'OPERATOR_DECISION_INVALIDATED');

// ABP auto — accepted_* z E, freshness_checked_at z evidence
$evidenceE = [['id' => 5, 'evaluation_id' => 10, 'identity_id' => 1, 'candidate_id' => 1, 'checked_at' => '2026-09-16 12:00:00', 'document_hash' => 'h']];
$r = IdentityRecomputeHead::compute($ev(['result_status' => 'ACCEPTED_BY_POLICY', 'selected_candidate_id' => 1, 'selected_evidence_id' => 5, 'policy_path' => 'P-A1-EXACT', 'reason_code' => null, 'suggested_action' => null, 'retry_after_signal' => null, 'confidence' => '0.98']), $C0, [], $evidenceE);
sprawdz('ABP bez Dc/R/P -> ACCEPTED-auto: code z C, policy_path, evidence, decision NULL, accepted_at = E.finished_at', $r['verification_status'] === 'ACCEPTED' && $r['accepted_code'] === 'TSM-NEG9RC.27-435' && $r['accepted_source_type'] === 'auto' && $r['accepted_policy_path'] === 'P-A1-EXACT' && $r['accepted_evidence_id'] === 5 && $r['accepted_decision_id'] === null && $r['accepted_at'] === '2026-09-17 07:00:00' && $r['confidence'] === '0.98');
sprawdz('ABP: freshness_checked_at = evidence[selected].checked_at', $r['freshness_checked_at'] === '2026-09-16 12:00:00');
sprawdz('ABP bez selected_* -> IdentityInvariantException (I21)', rzuca(fn() => IdentityRecomputeHead::compute($ev(['result_status' => 'ACCEPTED_BY_POLICY']), $C0, [], [])) === 'IdentityInvariantException');
sprawdz('ABP z selected spoza C -> IdentityInvariantException', rzuca(fn() => IdentityRecomputeHead::compute($ev(['result_status' => 'ACCEPTED_BY_POLICY', 'selected_candidate_id' => 99, 'selected_evidence_id' => 5]), $C0, [], $evidenceE)) === 'IdentityInvariantException');
$r = IdentityRecomputeHead::compute($ev(['result_status' => 'ACCEPTED_BY_POLICY', 'selected_candidate_id' => 1, 'selected_evidence_id' => 5]), $C0, [$dec(39, 'SET_CODE', 'SUPERSEDED_PENDING_REVIEW', 9, ['value' => 'X', 'superseded_by_evaluation_id' => 10])], $evidenceE);
sprawdz('I24(a) w recompute: E=ABP przy P -> glowa REVIEW INVALIDATED, nie ACCEPTED (P_after chroni upstream)', $r['verification_status'] === 'REVIEW' && $r['accepted_code'] === null);

// I20 / T-N40: WITHDRAWN ⇔ REJECTED (bez Dc/R/P)
$wd = $ev(['result_status' => 'WITHDRAWN', 'input_snapshot_json' => ['availability' => 'missing'], 'reason_code' => null, 'suggested_action' => null, 'confidence' => null, 'retry_after_signal' => null]);
$r = IdentityRecomputeHead::compute($wd, [], [], []);
sprawdz('I20: E WITHDRAWN bez Dc/R/P -> REJECTED, availability_state=missing, accepted NULL', $r['verification_status'] === 'REJECTED' && $r['availability_state'] === 'missing' && $r['accepted_code'] === null);
sprawdz('E.result_status AUTO_CANDIDATE/UNKNOWN przechodzi 1:1', IdentityRecomputeHead::compute($ev(['result_status' => 'UNKNOWN']), $C0, [], [])['verification_status'] === 'UNKNOWN' && IdentityRecomputeHead::compute($ev(['result_status' => 'AUTO_CANDIDATE']), $C0, [], [])['verification_status'] === 'AUTO_CANDIDATE');

// T-N49 component_codes_json
$r = IdentityRecomputeHead::compute($ev(['component_codes_json' => ['LUNA2000-5-E0', 'LUNA2000-5KW-C0']]), $C0, [$dcAccept], []);
sprawdz('T-N49: component_codes_json = E.* takze przy Dc', $r['component_codes_json'] === ['LUNA2000-5-E0', 'LUNA2000-5KW-C0']);

// T-N53 / totalność / wejścia niepoprawne
sprawdz('T-N53: recompute bez E -> IdentityInvariantException (PENDING poza I7)', rzuca(fn() => IdentityRecomputeHead::compute(null, [], [], [])) === 'IdentityInvariantException');
sprawdz('E FAILED nigdy nie jest E (nawet z poprawnym result_status)', rzuca(fn() => IdentityRecomputeHead::compute($ev(['run_state' => 'FAILED', 'result_status' => 'REVIEW']), $C0, [], [])) === 'IdentityInvariantException');
sprawdz('NOTE G1-8: E WITHDRAWN z resolved_* NULL bez Dr -> IdentityInvariantException (nie pusty enum)', rzuca(fn() => IdentityRecomputeHead::compute($ev(['result_status' => 'WITHDRAWN', 'input_snapshot_json' => ['availability' => 'missing'], 'resolved_manufacturer_type' => null, 'resolved_identity_class' => null]), [], [], [])) === 'IdentityInvariantException');
sprawdz('NOTE G1-8: resolved_identity_class NULL sam -> IdentityInvariantException', rzuca(fn() => IdentityRecomputeHead::compute($ev(['resolved_identity_class' => null]), $C0, [], [])) === 'IdentityInvariantException');
sprawdz('NOTE G1-8: resolved_* NULL przy Dr ACTIVE -> OK (Dr dostarcza manufacturer_*)', IdentityRecomputeHead::compute($ev(['resolved_manufacturer_type' => null, 'resolved_identity_class' => null]), $C0, [$drActive], [])['manufacturer_type'] === 'OWN_PROVED');
sprawdz('snapshot bez availability -> IdentityInvariantException', rzuca(fn() => IdentityRecomputeHead::compute($ev(['input_snapshot_json' => ['name' => 'x']]), [], [], [])) === 'IdentityInvariantException');
sprawdz('snapshot jako string JSON akceptowany', IdentityRecomputeHead::compute($ev(['input_snapshot_json' => '{"availability":"present"}']), $C0, [], [])['availability_state'] === 'present');
sprawdz('I1 fail-closed: ACCEPT_CANDIDATE ACTIVE z value NULL (CHECK ominiety) -> IdentityInvariantException', rzuca(fn() => IdentityRecomputeHead::compute($ev(), $C0, [$dec(50, 'ACCEPT_CANDIDATE', 'ACTIVE', 10, ['value' => null, 'candidate_id' => 1, 'decided_at' => '2026-09-17 08:00:00'])], [])) === 'IdentityInvariantException');
sprawdz('Dc bez decided_at -> IdentityInvariantException (NOT NULL)', rzuca(fn() => IdentityRecomputeHead::compute($ev(), $C0, [$dec(51, 'SET_CODE', 'ACTIVE', 10, ['value' => 'X'])], [])) === 'IdentityInvariantException');

// T-N14 / T-N14b: deterministyczność + diffI7
$a = IdentityRecomputeHead::compute($ev(), $C0, [$dcAccept, $drActive], []);
$b = IdentityRecomputeHead::compute($ev(), $C0, [$drActive, $dcAccept], []);
sprawdz('T-N14: recompute deterministyczny (kolejnosc decyzji bez wplywu)', IdentityRecomputeHead::diffI7($a, $b) === []);
$zapisana = $a + ['revision' => 7, 'projection_status' => 'OK', 'projected_at' => 'x', 'created_at' => 'y', 'updated_at' => 'z', 'id' => 1];
sprawdz('T-N14: kolumny poza I7 (revision, projection_*) ignorowane', IdentityRecomputeHead::diffI7($zapisana, $a) === []);
$zapisana['accepted_code'] = 'RECZNIE-ZMIENIONE';
$zapisana['component_codes_json'] = ['X'];
sprawdz('T-N14/T-N49: reczna zmiana kolumny I7 wykryta', IdentityRecomputeHead::diffI7($zapisana, $a) === ['accepted_code', 'component_codes_json']);
$zBaza = IdentityRecomputeHead::compute($ev(['component_codes_json' => ['LUNA2000-5-E0', 'LUNA2000-5KW-C0']]), $C0, [$dcAccept], []);
$zBazaString = $zBaza;
$zBazaString['component_codes_json'] = '[ "LUNA2000-5-E0", "LUNA2000-5KW-C0" ]';   // tak może oddać baza (LONGTEXT JSON, niekanoniczne odstępy)
sprawdz('diffI7: component_codes_json string JSON z bazy vs tablica z recompute -> 0 rozjazdow', IdentityRecomputeHead::diffI7($zBazaString, $zBaza) === []);
$zBazaString['component_codes_json'] = '["LUNA2000-5KW-C0"]';
sprawdz('diffI7: inna tresc JSON -> rozjazd wykryty', IdentityRecomputeHead::diffI7($zBazaString, $zBaza) === ['component_codes_json']);
sprawdz('diffI7: manufacturer_id "7" (string z bazy) vs 7 (int) -> 0 rozjazdow', $a['manufacturer_id'] === 7 && IdentityRecomputeHead::diffI7(['manufacturer_id' => '7'] + $a, $a) === []);

// recompute na stanie z in-memory readera (spójność interfejsu)
$stF = new InMemoryIdentityState();
$eF = $stF->addEvaluation(['identity_id' => 1, 'result_status' => 'AUTO_CANDIDATE', 'identity_fingerprint' => 'FP-A', 'rules_version' => IdentityRulesVersion::current(), 'registry_hash' => 'REG-1', 'resolved_manufacturer_type' => 'EXTERNAL', 'resolved_manufacturer_id' => 3, 'resolved_identity_class' => 'EXTERNAL_MANUFACTURER_MPN', 'reason_code' => null, 'suggested_action' => 'ACCEPT_CANDIDATE', 'confidence' => '0.90']);
$cF = $stF->addCandidate(['evaluation_id' => $eF, 'identity_id' => 1, 'candidate_key' => 'GW12K-ET-20', 'candidate_code' => 'GW12K-ET-20']);
$evF = $stF->addEvidence(['evaluation_id' => $eF, 'identity_id' => 1, 'candidate_id' => $cF]);
$stF->updateEvaluation($eF, ['selected_candidate_id' => $cF, 'selected_evidence_id' => $evF]);
$hF = IdentityRecomputeHead::compute($stF->lastDoneEvaluation(1), $stF->candidatesOf($eF), $stF->decisionsFor(1), $stF->evidenceOf($eF));
sprawdz('reader in-memory: AUTO_CANDIDATE bez decyzji -> AUTO_CANDIDATE, accepted NULL', $hF['verification_status'] === 'AUTO_CANDIDATE' && $hF['accepted_code'] === null);
$dF = $stF->addDecision(['identity_id' => 1, 'action' => 'ACCEPT_CANDIDATE', 'value' => 'GW12K-ET-20', 'candidate_id' => $cF, 'evidence_id' => $evF, 'decided_on_evaluation_id' => $eF]);
$hF = IdentityRecomputeHead::compute($stF->lastDoneEvaluation(1), $stF->candidatesOf($eF), $stF->decisionsFor(1), $stF->evidenceOf($eF));
sprawdz('reader in-memory: ACCEPT_CANDIDATE -> ACCEPTED-operator', $hF['verification_status'] === 'ACCEPTED' && $hF['accepted_decision_id'] === $dF && $hF['accepted_source_type'] === 'operator');
$stF->addDecision(['identity_id' => 1, 'action' => 'REOPEN', 'status' => 'RECORDED', 'decided_on_evaluation_id' => $eF]);
$stF->setDecisionStatus($dF, 'REVOKED', ['revoked_by_decision_id' => $dF + 1, 'status_reason' => 'OPERATOR_REOPEN']);
$hF = IdentityRecomputeHead::compute($stF->lastDoneEvaluation(1), $stF->candidatesOf($eF), $stF->decisionsFor(1), $stF->evidenceOf($eF));
sprawdz('reader in-memory: REOPEN -> REVIEW OPERATOR_REOPEN (T-N38c: nie ACCEPTED)', $hF['verification_status'] === 'REVIEW' && $hF['reason_code'] === 'OPERATOR_REOPEN');
$triageF = IdentityTriage::decide(glowa(['last_evaluation_id' => $eF] + $hF), ['fingerprint' => 'FP-A', 'availability' => 'present'], kod(), $stF);
sprawdz('reader in-memory: triage po REOPEN -> REVERIFY decision:<id>', $triageF['triage'] === 'REVERIFY' && $triageF['trigger_ref'] === 'decision:' . ($dF + 1));

// ---------------------------------------------------------------------------
// H. CANDIDATE RULES (§7.3 twarde odrzucenia + I5 v3 §6.3, §7.4 desc cap, §7.5 tautologia PDF)
// ---------------------------------------------------------------------------
echo "H. IdentityCandidateRules\n";

$key = fn(string $s): string => IdentityNormalizer::candidateKey($s);

// --- T-N4 package separation + accepted_code walidator (I5) ---
sprawdz('T-N4: "Śruba M8x25 x10" -> CONTAINS_QTY',
    IdentityCandidateRules::hardRejection($key('Śruba M8x25 x10')) === IdentityCandidateRules::REJ_CONTAINS_QTY);
sprawdz('T-N4: accepted_code walidator odrzuca "x10"', IdentityCandidateRules::acceptedCodeValid('x10') === false);
sprawdz('T-N4: accepted_code walidator odrzuca "10 szt"', IdentityCandidateRules::acceptedCodeValid('10 szt') === false);
sprawdz('T-N4: prawidłowy kod "GW12K-ET-20" przechodzi walidator', IdentityCandidateRules::acceptedCodeValid('GW12K-ET-20') === true);
sprawdz('T-N4: prawidłowy kod nie jest twardo odrzucany', IdentityCandidateRules::hardRejection($key('GW12K-ET-20')) === null);

// --- T-N30 I5 tokenowo: token ilości TYLKO na granicy tokenu (v3 §6.3) ---
sprawdz('T-N30: "PX10" nie odrzucane (x nie na granicy)', IdentityCandidateRules::hardRejection($key('PX10')) === null);
sprawdz('T-N30: "MAX10" nie odrzucane', IdentityCandidateRules::hardRejection($key('MAX10')) === null);
sprawdz('T-N30: "SUN-8K-SG01LP1-EU" nie odrzucane (separator "-" nie jest granicą ilości)',
    IdentityCandidateRules::hardRejection($key('SUN-8K-SG01LP1-EU')) === null);
sprawdz('T-N30: "Śruba M8 x10" -> CONTAINS_QTY', IdentityCandidateRules::hardRejection($key('Śruba M8 x10')) === IdentityCandidateRules::REJ_CONTAINS_QTY);
sprawdz('T-N30: "10 szt" -> CONTAINS_QTY', IdentityCandidateRules::hardRejection($key('10 szt')) === IdentityCandidateRules::REJ_CONTAINS_QTY);
sprawdz('T-N30: "10x uchwyt" -> CONTAINS_QTY', IdentityCandidateRules::hardRejection($key('10x uchwyt')) === IdentityCandidateRules::REJ_CONTAINS_QTY);
sprawdz('T-N30: containsQuantityToken po zdjęciu prefiksu też widzi "x10" jako osobny token', IdentityCandidateRules::containsQuantityToken('SG01LP1-EU-x10') === false);
sprawdz('T-N30: "pack" jako osobne słowo -> token ilości', IdentityCandidateRules::containsQuantityToken('MEGA PACK') === true);
sprawdz('T-N30: "BACKPACK" (pack bez granicy słowa) -> NIE', IdentityCandidateRules::containsQuantityToken('BACKPACK') === false);

// --- pozostałe twarde odrzucenia decydowalne z klucza (§7.3) ---
sprawdz('§7.3: "SOLARLI-DEFAULT" -> DEFAULT_PLACEHOLDER', IdentityCandidateRules::hardRejection($key('SOLARLI-DEFAULT')) === IdentityCandidateRules::REJ_DEFAULT_PLACEHOLDER);
sprawdz('§7.3: goły EAN-13 -> EAN', IdentityCandidateRules::hardRejection('5901234123457') === IdentityCandidateRules::REJ_EAN);
sprawdz('§7.3: goły EAN-8 -> EAN', IdentityCandidateRules::hardRejection('12345678') === IdentityCandidateRules::REJ_EAN);
sprawdz('§7.3: 12-cyfrowy ciąg NIE jest gołym EAN (8/13/14)', IdentityCandidateRules::hardRejection('123456789012') === null);
sprawdz('§7.3: sku z sufiksem _\\d{14} -> TIMESTAMP_SUFFIX', IdentityCandidateRules::hardRejection($key('ABC_20260101120000')) === IdentityCandidateRules::REJ_TIMESTAMP_SUFFIX);
sprawdz('§7.3: norma "DIN 4102" -> NORM_DESIGNATION', IdentityCandidateRules::hardRejection($key('DIN 4102')) === IdentityCandidateRules::REJ_NORM_DESIGNATION);
sprawdz('§7.3: norma "IEC60947" -> NORM_DESIGNATION', IdentityCandidateRules::hardRejection($key('IEC60947')) === IdentityCandidateRules::REJ_NORM_DESIGNATION);
sprawdz('§7.3: rozmiar "M8" -> SIZE_ONLY', IdentityCandidateRules::hardRejection($key('M8')) === IdentityCandidateRules::REJ_SIZE_ONLY);
sprawdz('§7.3: rozmiar "M10x25" -> SIZE_ONLY', IdentityCandidateRules::hardRejection($key('M10x25')) === IdentityCandidateRules::REJ_SIZE_ONLY);

// --- T-N17 description cap (§7.4) ---
$candDesc = ['candidate_key' => 'DEYE-SUN-12K', 'candidate_source' => 'description'];
$candName = ['candidate_key' => 'DEYE-SUN-12K', 'candidate_source' => 'local_name'];
$candOther = ['candidate_key' => 'FOX-6K', 'candidate_source' => 'local_name'];
sprawdz('T-N17: kandydat tylko z description -> DESCRIPTION_ONLY_CAP',
    IdentityCandidateRules::descriptionCap($candDesc, [$candDesc, $candOther]) === IdentityCandidateRules::REJ_DESCRIPTION_ONLY_CAP);
sprawdz('T-N17: ten sam klucz też z local_name -> AUTO dozwolony (null)',
    IdentityCandidateRules::descriptionCap($candDesc, [$candDesc, $candName]) === null);
sprawdz('T-N17: kandydat NIE z description -> cap nie dotyczy',
    IdentityCandidateRules::descriptionCap($candName, [$candName]) === null);
sprawdz('T-N17: description + korelacja z local_sku/name_token też zdejmuje cap',
    IdentityCandidateRules::descriptionCap($candDesc, [$candDesc, ['candidate_key' => 'DEYE-SUN-12K', 'candidate_source' => 'name_token']]) === null);

// --- T-N18 tautologia PDF (§7.5) ---
$pdfBare = ['candidate_key' => 'PH18-5376', 'candidate_source' => 'attachment_pdf', 'variant_match_basis' => null];
$pdfBasis = ['candidate_key' => 'PH18-5376', 'candidate_source' => 'attachment_pdf', 'variant_match_basis' => 'power_w'];
$nameCorr = ['candidate_key' => 'PH18-5376', 'candidate_source' => 'local_name'];
sprawdz('T-N18: attachment_pdf bez variant_basis i bez korelacji -> capped (REVIEW)',
    IdentityCandidateRules::pdfTautologyCapped($pdfBare, [$pdfBare]) === true);
sprawdz('T-N18: attachment_pdf z variant_match_basis (power_w) -> AUTO dozwolony (nie capped)',
    IdentityCandidateRules::pdfTautologyCapped($pdfBasis, [$pdfBasis]) === false);
sprawdz('T-N18: attachment_pdf bez basis, ale ten sam klucz z local_name -> nie capped',
    IdentityCandidateRules::pdfTautologyCapped($pdfBare, [$pdfBare, $nameCorr]) === false);
sprawdz('T-N18: kandydat NIE z attachment_pdf -> tautologia nie dotyczy',
    IdentityCandidateRules::pdfTautologyCapped($nameCorr, [$nameCorr]) === false);
sprawdz('T-N18: korelacja z description NIE zdejmuje tautologii (§7.5 = local_name/name_token)',
    IdentityCandidateRules::pdfTautologyCapped($pdfBare, [$pdfBare, ['candidate_key' => 'PH18-5376', 'candidate_source' => 'description']]) === true);

// ---------------------------------------------------------------------------
// I. DECISION RULES (kolejność odmów v4.2.2 §3(ii), REJECT v4.1 §3.10, SET_CODE v4.2 §4, G1-3)
// ---------------------------------------------------------------------------
echo "I. IdentityDecisionRules\n";

// pomocnicze budowniki (kolumny wg planu v1 §3.3)
$cand = fn(int $id, string $keyv, ?string $role = null, string $status = 'PROPOSED', string $src = 'local_name'): array =>
    ['id' => $id, 'evaluation_id' => 10, 'candidate_key' => $keyv, 'designation_role' => $role, 'status' => $status, 'candidate_source' => $src];
$head = fn(array $over = []): array => $over + ['revision' => 3, 'identity_fingerprint' => 'fp1', 'rules_version' => 'r1',
    'verification_status' => 'REVIEW', 'accepted_source_type' => null, 'last_evaluation_id' => 10];
$Eok = ['id' => 10, 'result_status' => 'REVIEW', 'selected_candidate_id' => null];
$req = fn(int $cid): array => ['candidate_id' => $cid];

// --- T-N47 (pełne) bramka ACCEPT: kolejność CANDIDATE_NOT_CURRENT -> COMPONENT_ROLE -> status ---
$Ecands = [$cand(1, 'LUNA2000-5-E0', 'COMPONENT'), $cand(3, 'LUNA2000-15-S0', 'SYSTEM')];
sprawdz('T-N47 ACCEPT: kandydat spoza E (∉ candidatesOfE) -> CANDIDATE_NOT_CURRENT',
    IdentityDecisionRules::refuseAccept($req(99), $head(), $Eok, $Ecands) === IdentityDecisionRules::REFUSE_CANDIDATE_NOT_CURRENT);
sprawdz('T-N47 ACCEPT: kandydat COMPONENT w E -> COMPONENT_ROLE',
    IdentityDecisionRules::refuseAccept($req(1), $head(), $Eok, $Ecands) === IdentityDecisionRules::REFUSE_COMPONENT_ROLE);
sprawdz('T-N47 ACCEPT: kandydat SYSTEM PROPOSED -> przechodzi (null)',
    IdentityDecisionRules::refuseAccept($req(3), $head(), $Eok, $Ecands) === null);
sprawdz('T-N47 ACCEPT: COMPONENT_ROLE także dla klucza COMPONENT z innego kandydata (bramka po kluczu w E)',
    IdentityDecisionRules::refuseAccept($req(3), $head(), $Eok, [$cand(1, 'LUNA2000-15-S0', 'COMPONENT'), $cand(3, 'LUNA2000-15-S0', 'SYSTEM')]) === IdentityDecisionRules::REFUSE_COMPONENT_ROLE);

// status ACCEPT: REJECTED/SUPERSEDED -> CANDIDATE_NOT_PROPOSED; SELECTED bez auto -> CANDIDATE_ACCEPTED
sprawdz('T-N47 ACCEPT: kandydat REJECTED -> CANDIDATE_NOT_PROPOSED',
    IdentityDecisionRules::refuseAccept($req(3), $head(), $Eok, [$cand(3, 'X', 'SYSTEM', 'REJECTED')]) === IdentityDecisionRules::REFUSE_CANDIDATE_NOT_PROPOSED);
sprawdz('T-N47 ACCEPT: kandydat SELECTED przy głowie ACCEPTED-operator -> CANDIDATE_ACCEPTED',
    IdentityDecisionRules::refuseAccept($req(3), $head(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator']),
        ['id' => 10, 'result_status' => 'ACCEPTED', 'selected_candidate_id' => 3], [$cand(3, 'X', 'SYSTEM', 'SELECTED')]) === IdentityDecisionRules::REFUSE_CANDIDATE_ACCEPTED);
sprawdz('T-N47 ACCEPT: potwierdzenie SELECTED pod głową ACCEPTED-auto (c=E.selected) -> przechodzi (null)',
    IdentityDecisionRules::refuseAccept($req(3), $head(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'auto']),
        ['id' => 10, 'result_status' => 'ACCEPTED_BY_POLICY', 'selected_candidate_id' => 3], [$cand(3, 'X', 'SYSTEM', 'SELECTED')]) === null);

// --- T-N47 (pełne) bramka SET_CODE (v4.2 §4) ---
sprawdz('T-N47 SET_CODE: wartość o kluczu kandydata COMPONENT w E -> COMPONENT_ROLE',
    IdentityDecisionRules::refuseSetCode(['value' => 'LUNA2000-5-E0'], $head(), $Eok, $Ecands) === IdentityDecisionRules::REFUSE_COMPONENT_ROLE);
sprawdz('T-N47 SET_CODE: wartość o kluczu kandydata COMPONENT w E — odmiana zapisu (R-D) też -> COMPONENT_ROLE',
    IdentityDecisionRules::refuseSetCode(['value' => 'luna2000 - 5 - e0'], $head(), $Eok, $Ecands) === IdentityDecisionRules::REFUSE_COMPONENT_ROLE);
sprawdz('T-N47 SET_CODE: wartość SYSTEM -> przechodzi (null)',
    IdentityDecisionRules::refuseSetCode(['value' => 'LUNA2000-15-S0'], $head(), $Eok, $Ecands) === null);
sprawdz('T-N47 SET_CODE: wartość spoza kandydatów E -> przechodzi (null)',
    IdentityDecisionRules::refuseSetCode(['value' => 'GW20K-ET'], $head(), $Eok, $Ecands) === null);
sprawdz('T-N47 SET_CODE: ten sam kod COMPONENT tylko w starszej ocenie (nieobecny w E) -> przechodzi (zakres = E)',
    IdentityDecisionRules::refuseSetCode(['value' => 'LUNA2000-5-E0'], $head(), $Eok, [$cand(3, 'LUNA2000-15-S0', 'SYSTEM')]) === null);

// --- kolejność odmów: STALE -> NO_EVALUATION -> WITHDRAWN (v4.2.2 §3(ii)) ---
sprawdz('kolejność: STALE_DECISION (decided_on_revision ≠ head.revision) wyprzedza wszystko',
    IdentityDecisionRules::refuseAccept(['candidate_id' => 1, 'decided_on_revision' => 2], $head(), $Eok, $Ecands) === IdentityDecisionRules::REFUSE_STALE_DECISION);
sprawdz('kolejność: STALE_DECISION po fingerprint',
    IdentityDecisionRules::refuseAccept(['candidate_id' => 3, 'decided_on_fingerprint' => 'inny'], $head(), $Eok, $Ecands) === IdentityDecisionRules::REFUSE_STALE_DECISION);
sprawdz('kolejność: komplet decided_on_* zgodny -> STALE nie zachodzi (przechodzi do bramek dalej)',
    IdentityDecisionRules::refuseAccept(['candidate_id' => 3, 'decided_on_revision' => 3, 'decided_on_fingerprint' => 'fp1', 'decided_on_rules' => 'r1'], $head(), $Eok, $Ecands) === null);
sprawdz('kolejność: NO_EVALUATION przy last_evaluation_id NULL (PENDING)',
    IdentityDecisionRules::refuseAccept($req(3), $head(['last_evaluation_id' => null]), null, $Ecands) === IdentityDecisionRules::REFUSE_NO_EVALUATION);
sprawdz('kolejność: WITHDRAWN gdy ostatnia ocena DONE = WITHDRAWN',
    IdentityDecisionRules::refuseAccept($req(3), $head(), ['id' => 10, 'result_status' => 'WITHDRAWN', 'selected_candidate_id' => null], $Ecands) === IdentityDecisionRules::REFUSE_WITHDRAWN);
sprawdz('kolejność: WITHDRAWN blokuje też SET_CODE i REJECT',
    IdentityDecisionRules::refuseSetCode(['value' => 'GW20K-ET'], $head(), ['id' => 10, 'result_status' => 'WITHDRAWN', 'selected_candidate_id' => null], $Ecands) === IdentityDecisionRules::REFUSE_WITHDRAWN
    && IdentityDecisionRules::refuseReject($req(3), $head(), ['id' => 10, 'result_status' => 'WITHDRAWN', 'selected_candidate_id' => null], $Ecands, []) === IdentityDecisionRules::REFUSE_WITHDRAWN);

// --- T-N51 (część unit) REJECT_CANDIDATE (v4.1 §3.10) ---
$dec = fn(int $id, string $action, string $status, ?int $candId = null): array =>
    ['id' => $id, 'identity_id' => 1, 'action' => $action, 'status' => $status, 'candidate_id' => $candId, 'decided_on_evaluation_id' => 10];
$Erej = [$cand(1, 'A', null, 'PROPOSED'), $cand(2, 'B', null, 'PROPOSED')];
sprawdz('T-N51 REJECT: kandydat Dc.candidate_id (ACCEPT_CANDIDATE ACTIVE) -> CANDIDATE_ACCEPTED',
    IdentityDecisionRules::refuseReject($req(1), $head(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator']), $Eok, $Erej, [$dec(20, 'ACCEPT_CANDIDATE', 'ACTIVE', 1)]) === IdentityDecisionRules::REFUSE_CANDIDATE_ACCEPTED);
sprawdz('T-N51 REJECT: kandydat E.selected przy głowie ACCEPTED-auto -> CANDIDATE_ACCEPTED',
    IdentityDecisionRules::refuseReject($req(1), $head(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'auto']),
        ['id' => 10, 'result_status' => 'ACCEPTED_BY_POLICY', 'selected_candidate_id' => 1], [$cand(1, 'A', null, 'SELECTED'), $cand(2, 'B')], []) === IdentityDecisionRules::REFUSE_CANDIDATE_ACCEPTED);
sprawdz('T-N51 REJECT: kandydat starszej oceny (∉ E) -> CANDIDATE_NOT_CURRENT',
    IdentityDecisionRules::refuseReject($req(77), $head(), $Eok, $Erej, []) === IdentityDecisionRules::REFUSE_CANDIDATE_NOT_CURRENT);
sprawdz('T-N51 REJECT: kandydat PROPOSED niewybrany -> przechodzi (null)',
    IdentityDecisionRules::refuseReject($req(2), $head(), $Eok, $Erej, [$dec(20, 'ACCEPT_CANDIDATE', 'ACTIVE', 1)]) === null);
sprawdz('T-N51 REJECT: c1 SUPERSEDED po SET_CODE -> CANDIDATE_NOT_PROPOSED',
    IdentityDecisionRules::refuseReject($req(1), $head(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator']),
        $Eok, [$cand(1, 'A', null, 'SUPERSEDED'), $cand(2, 'B')], [$dec(20, 'SET_CODE', 'ACTIVE')]) === IdentityDecisionRules::REFUSE_CANDIDATE_NOT_PROPOSED);

// --- G1-3 suggested_action po REJECT (clarify §2) ---
sprawdz('G1-3: 0 PROPOSED po REJECT, brak Dc/R -> REQUEST_SUPPLIER_DATA',
    IdentityDecisionRules::rejectSuggestedAction([$cand(1, 'A', null, 'REJECTED'), $cand(2, 'B', null, 'REJECTED')], [], 10) === IdentityDecisionRules::SUGGESTED_REQUEST_SUPPLIER_DATA);
sprawdz('G1-3: ≥1 PROPOSED pozostały -> null (ścieżka ACCEPT poza helperem)',
    IdentityDecisionRules::rejectSuggestedAction([$cand(1, 'A', null, 'REJECTED'), $cand(2, 'B', null, 'PROPOSED')], [], 10) === null);
sprawdz('G1-3: Dc (CODE ACTIVE) obecne -> null (nie REQUEST_SUPPLIER_DATA)',
    IdentityDecisionRules::rejectSuggestedAction([$cand(1, 'A', null, 'REJECTED')], [$dec(20, 'SET_CODE', 'ACTIVE')], 10) === null);
sprawdz('G1-3: R (REOPEN pending na E) obecne -> null',
    IdentityDecisionRules::rejectSuggestedAction([$cand(1, 'A', null, 'REJECTED')], [$dec(20, 'REOPEN', 'RECORDED', null)], 10) === null);

// ---------------------------------------------------------------------------
// G. NIEZMIENNIKI STATYCZNE MODUŁU
// ---------------------------------------------------------------------------
echo "G. niezmienniki statyczne lib/identity/\n";
$plikiModulu = glob(__DIR__ . '/../lib/identity/*.php') ?: [];
$tresc = '';
foreach ($plikiModulu as $p) {
    $tresc .= php_strip_whitespace($p) . "\n";   // bez komentarzy: kontrola dotyczy KODU, nie opisu
}
sprawdz('modul ma pliki', count($plikiModulu) >= 8, (string) count($plikiModulu));
sprawdz('T-N10 (statycznie): brak nazw dostawcy (Jelonek|Shoper|DB Invest) w lib/identity/', !preg_match('/Jelonek|Shoper|DB Invest/i', $tresc));
sprawdz('T-N39: brak "LIKE \'identity" w module', !str_contains($tresc, "LIKE 'identity"));
sprawdz('E-1: zadne odwolanie do kolumny dimension w kodzie (tylko po action)', !preg_match('/\[\s*[\'"]dimension[\'"]\s*\]|dimension\s*=/', $tresc));
sprawdz('zero DB/sieci/exec w module (PDO, curl, mysqli, fsockopen, stream_socket, exec, require config)', !preg_match('/\bPDO\b|curl_|mysqli|fsockopen|stream_socket|\bexec\s*\(|shell_exec|proc_open|passthru|file_get_contents\s*\(\s*[\'"]http|require[a-z_]*\s*\(?[^;]*config/i', $tresc));
sprawdz('zero konkatenacji stringow w kodzie modulu (obejscie kontroli statycznej)', !preg_match('/[\'"]\s*\.\s*[\'"]/', preg_replace('/\/\*.*?\*\//s', '', $tresc) ?? ''));
sprawdz('brak nazw tabeli product_attributes w logice czystej (kierunek jeden)', !str_contains($tresc, 'product_attributes'));

// ---------------------------------------------------------------------------
echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
