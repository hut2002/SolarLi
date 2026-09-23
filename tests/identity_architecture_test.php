<?php
declare(strict_types=1);
/**
 * Testy NIEZMIENNIKÓW ARCHITEKTURY production workflow MPN (run B+C) — statyczne, na kodzie (komentarze pominięte):
 *   G  generyczny rdzeń nie zna dostawcy / kategorii / branży (Jelonek, DB Invest, EMS/KG/AERO, 322024, PV) ani adapterów;
 *   AI zero zależności od LLM/AI w runtime (rdzeń, adapter, runner, wrapper, narzędzia kolejki);
 *   AA zero AutoAccept: runner/procesor/kolejka nie emitują ACCEPTED_BY_POLICY, runner nie zna decision writera;
 *   W  weekly wrapper = --apply --limit=100 --profile=jelonek_pv, NIGDY maintenance;
 *   E  runner pisze SQL-em wyłącznie do sys_sync_runs (reszta przez writery); bramka CLI przed konfiguracją.
 *
 * Uruchomienie:  php tests/identity_architecture_test.php   (bez sieci / bazy / config; tylko odczyt plików repo)
 */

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

$root = dirname(__DIR__);

/** Kod bez komentarzy (tokenizer PHP): nazwy, stringi, SQL — to, co faktycznie się wykonuje. */
function kod_bez_komentarzy(string $path): string
{
    $out = '';
    foreach (token_get_all((string) file_get_contents($path)) as $t) {
        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $out .= is_array($t) ? $t[1] : $t;
    }

    return $out;
}

$core = ['lib/identity/IdentityProfile.php', 'lib/identity/IdentityProductProcessor.php', 'lib/identity/runner/IdentityMpnRunner.php',
    'lib/identity/IdentityQueueClass.php', 'lib/identity/repo/SqlIdentityNewProductSelector.php', 'lib/identity/repo/SqlManufacturerAliasReader.php',
    'lib/identity/repo/SqlIdentityQueue.php', 'lib/identity/repo/SqlIdentityEvaluationPublisher.php', 'lib/identity/repo/SqlIdentityBootstrap.php',
    'lib/identity/repo/SqlIdentityDecisionWriter.php', 'lib/identity/repo/SqlIdentityState.php', 'lib/identity/IdentityDecisionPlan.php',
    'lib/identity/IdentityDecisionRules.php', 'lib/identity/IdentityRecomputeHead.php', 'lib/identity/IdentityTriage.php',
    'lib/identity/IdentityPredicates.php', 'lib/identity/IdentityFingerprint.php', 'lib/identity/IdentityRegistryHash.php',
    'lib/identity/IdentityRulesVersion.php', 'lib/identity/evidence/PdfEvidenceAcquirer.php', 'lib/identity/evidence/IdentitySourceHaltedException.php'];
$forbiddenCore = [
    'dostawca Jelonek' => '/jelonek/i', 'DB Invest' => '/db\s*invest/i', 'kategoria 322024' => '/322024/',
    'prefiksy linii dostawcy' => '/\b(EMS|KG|AERO|CARPORT)\b/', 'słownik PV' => '/falownik|fotowolt|klema|panel|magazyn energii/i',
    'marki PV' => '/\b(deye|goodwe|huawei|jinko|trina|longi)\b/i', 'platforma dostawcy' => '/shoper/i',
    'klasy adaptera' => '/JelonekPvIdentityProfile|IdentityClosureClassifier|JelonekShoperIdentityAdapter|ShoperAttachmentPdfSource|OfficialManufacturerPdfSource|ManufacturerRegistry/',
    'require adaptera' => '/adapter\//',
];

echo "== G. generyczny rdzeń vs adapter\n";
foreach ($core as $rel) {
    sprawdz("G0 istnieje {$rel}", is_file("{$root}/{$rel}"));
    $code = kod_bez_komentarzy("{$root}/{$rel}");
    foreach ($forbiddenCore as $what => $re) {
        if (preg_match($re, $code, $m) === 1) {
            sprawdz("G1 {$rel} nie zna: {$what}", false, 'trafienie: ' . $m[0]);
        }
    }
}
sprawdz('G1 (zbiorczo) rdzeń bez wiedzy dostawcy/branży — brak trafień powyżej', true);
sprawdz('G2 klasyfikator PV przeniesiony do warstwy adaptera (nie ma go w rdzeniu)', !is_file("{$root}/lib/identity/IdentityClosureClassifier.php")
    && is_file("{$root}/lib/identity/adapter/IdentityClosureClassifier.php"));
$profile = kod_bez_komentarzy("{$root}/lib/identity/adapter/JelonekPvIdentityProfile.php");
sprawdz('G3 wiedza dostawcy żyje w profilu (etykiety dystrybutorów, prefiksy linii, zakres 322024)', str_contains($profile, "'db invest energy'")
    && str_contains($profile, "'sklep jelonek-dystrybutor'") && str_contains($profile, "'EMS'") && str_contains($profile, "'322024'")
    && str_contains($profile, 'implements IdentityProfile'));
foreach (['scripts/manual/identity_closure_queue.php', 'scripts/manual/identity_manufacturer_dryrun.php'] as $rel) {
    $c = kod_bez_komentarzy("{$root}/{$rel}");
    sprawdz("G4 {$rel}: brak równoległej kopii reguł dostawcy (deleguje do profilu)", !str_contains($c, "'db invest energy'")
        && !str_contains($c, "'KG-DPH'") && !str_contains($c, 'LIFEP[O0]4') && str_contains($c, 'JelonekPvIdentityProfile::'));
}

echo "== AI. brak zależności od AI / LLM w runtime\n";
$runtime = array_merge(glob("{$root}/lib/identity/*.php") ?: [], glob("{$root}/lib/identity/*/*.php") ?: [],
    ["{$root}/cron/identity_mpn_run.php", "{$root}/scripts/manual/identity_queue_export.php", "{$root}/scripts/manual/identity_queue_apply.php"]);
$aiRe = '/anthropic|openai|claude|gemini|\bllm\b|chatgpt|gpt-\d|mistral|ollama|api\.x\.ai|bedrock|vertex/i';
$hits = [];
foreach ($runtime as $path) {
    if (preg_match($aiRe, kod_bez_komentarzy($path), $m) === 1) {
        $hits[] = basename($path) . ':' . $m[0];
    }
}
sprawdz('AI1 zero odwołań do API/SDK AI w kodzie runtime (' . count($runtime) . ' plików)', $hits === [], implode(', ', $hits));
$sh = (string) file_get_contents("{$root}/scripts/cron/identity_mpn_weekly_apply.sh");
sprawdz('AI2 wrapper weekly bez AI', preg_match($aiRe, $sh) !== 1);

echo "== AA. zero AutoAccept\n";
foreach (['lib/identity/runner/IdentityMpnRunner.php', 'lib/identity/IdentityProductProcessor.php', 'lib/identity/repo/SqlIdentityQueue.php',
    'lib/identity/adapter/JelonekPvIdentityProfile.php', 'lib/identity/IdentityQueueClass.php'] as $rel) {
    sprawdz("AA1 {$rel} nie emituje ACCEPTED_BY_POLICY", !str_contains(kod_bez_komentarzy("{$root}/{$rel}"), 'ACCEPTED_BY_POLICY'));
}
$runner = kod_bez_komentarzy("{$root}/lib/identity/runner/IdentityMpnRunner.php");
sprawdz('AA2 runner nie zna SqlIdentityDecisionWriter (decyzje wyłącznie narzędziem operatora)', !str_contains($runner, 'DecisionWriter'));
sprawdz('AA3 publisher nadal: result_status wyłącznie REVIEW | UNKNOWN', preg_match("/\\\$resultStatus = \\\$proposed > 0 \\? self::RESULT_REVIEW : self::RESULT_UNKNOWN;/",
    kod_bez_komentarzy("{$root}/lib/identity/repo/SqlIdentityEvaluationPublisher.php")) === 1);

echo "== W. weekly wrapper\n";
sprawdz('W1 wrapper: exec runnera z --apply --limit=100 --profile=jelonek_pv', str_contains($sh, 'LIMIT=100') && str_contains($sh, 'PROFILE=jelonek_pv')
    && str_contains($sh, 'exec "$PHP_BIN" "$SKRYPT" --apply --limit="$LIMIT" --profile="$PROFILE"'));
$shCode = implode("\n", array_filter(explode("\n", $sh), static fn(string $l): bool => !str_starts_with(ltrim($l), '#')));
sprawdz('W2 wrapper NIGDY nie uruchamia maintenance ani product-ids', !str_contains($shCode, 'maintenance') && !str_contains($shCode, 'product-ids'));

echo "== E. zapisy i bramka CLI\n";
preg_match_all('/\b(INSERT\s+INTO|UPDATE)\s+([a-z_]+)/i', $runner, $m);
sprawdz('E1 runner: bezpośredni SQL zapisu wyłącznie do sys_sync_runs', $m[2] !== [] && array_unique(array_map('strtolower', $m[2])) === ['sys_sync_runs'], json_encode($m[2]));
$proc = kod_bez_komentarzy("{$root}/lib/identity/IdentityProductProcessor.php");
sprawdz('E2 procesor: zero SQL i zero PDO', preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\b|PDO/', $proc) !== 1);
$entry = (string) file_get_contents("{$root}/cron/identity_mpn_run.php");
$gate = strpos($entry, "if (PHP_SAPI !== 'cli')");
$cfg = strpos($entry, "require __DIR__ . '/../config");
sprawdz('E3 cron entry: bramka CLI przed pierwszym odczytem konfiguracji', $gate !== false && $cfg !== false && $gate < $cfg);
sprawdz('E4 cron entry nie zależy od scripts/manual (deploy = tylko cron/ + lib/ + wrapper)', !str_contains(kod_bez_komentarzy("{$root}/cron/identity_mpn_run.php"), 'scripts/manual'));
foreach (['scripts/manual/identity_queue_export.php', 'scripts/manual/identity_queue_apply.php'] as $rel) {
    $c = (string) file_get_contents("{$root}/{$rel}");
    sprawdz("E5 {$rel}: bramka CLI przed konfiguracją", strpos($c, "if (PHP_SAPI !== 'cli')") < strpos($c, "require __DIR__ . '/../../config"));
}
$example = (string) file_get_contents("{$root}/config.example.php");
sprawdz('E6 config.example.php dokumentuje identity.pdftotext_bin i identity.storefront_host', str_contains($example, "'identity' => [")
    && str_contains($example, "'pdftotext_bin'") && str_contains($example, "'storefront_host'"));

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
