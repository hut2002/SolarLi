<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityNormalizer.php';
require_once __DIR__ . '/IdentityCandidateRules.php';
require_once __DIR__ . '/IdentityRulesVersion.php';
require_once __DIR__ . '/IdentityFingerprint.php';
require_once __DIR__ . '/IdentityAdapterException.php';

/**
 * Deterministyczny ekstraktor KANDYDATÓW kodu producenta z lokalnych pól tożsamości
 * (frozen design v1 §7.1 normalizacja, §7.3 twarde odrzucenia; plan v1 §3.3 A5 candidates).
 *
 * Kandydat != MPN. Ten moduł NICZEGO nie akceptuje: zwraca listę propozycji z provenance
 * (candidate_source + raw_value) i z wynikiem ISTNIEJĄCYCH reguł IdentityCandidateRules
 * (rejection_reason). Zaakceptowany kod powstaje wyłącznie przez decyzję operatora
 * (SqlIdentityDecisionWriter) albo przyszłą policy z evidence — nigdy tutaj.
 * SKU dostawcy jest kandydatem jak każdy inny i przechodzi te same reguły (TIMESTAMP_SUFFIX,
 * EAN, DEFAULT_PLACEHOLDER, CONTAINS_QTY, ...). Żadnego automatycznego zaufania do sku.
 *
 * PURE: zero DB / sieci / zegara / losowości / globalnego stanu; ten sam input -> ten sam output
 * (także po zmianie kolejności tokenów w nazwie). Wejście = DOKŁADNIE identity_fields adaptera
 * (IdentityFingerprint::FIELDS); brak klucza -> IdentityAdapterException (błąd adaptera, nie zgadywanie).
 *
 * ŹRÓDŁA (podzbiór enum candidates.candidate_source, schema §3.3 A5):
 *   local_sku   <- identity_fields.sku (cały string; jeden kandydat)
 *   name_token  <- tokeny identity_fields.name wyglądające na kod (litera + cyfra)
 * POZA ZAKRESEM (celowo): description (§7.4 cap), attachment_pdf (brak discovery), name_pattern
 * (brak zamrożonej gramatyki), local_name (cała nazwa to nie kod). Dokładanie źródeł = nowa wersja
 * generatora (IdentityRulesVersion::CANDIDATE_RULES), nie cicha zmiana.
 *
 * GRAMATYKA TOKENU (ekstrakcja, NIE reguła odrzucenia — reguły żyją wyłącznie w IdentityCandidateRules):
 *   name -> NFKC + zwinięcie białych znaków (IdentityNormalizer::nfkc/collapseWhitespace) -> podział po
 *   białych znakach i [ , ; ( ) [ ] ] -> zdjęcie skrajnych znaków . , ; : ! ? " ' -> token jest kandydatem,
 *   gdy zawiera >= 1 literę i >= 1 cyfrę, a jego candidate_key NIE jest samą wartością z jednostką
 *   (^\d+([.,]\d+)?[A-Z]{1,3}$ — np. 10KW, 5V, 435W: liczba z jednostką to parametr, nie kod).
 *   Wewnętrzne '-', '.', '/', '_', '(...)' zachowane (klucz liczy IdentityNormalizer::candidateKey).
 * DŁUGOŚCI (kolumny varchar(64)): candidate_code i candidate_key mierzone mb_strlen; local_sku 1..64,
 *   name_token 3..64; poza zakresem -> pominięty (nie kandydat), bez wyjątku.
 * DEDUP po (candidate_source, candidate_key) = UNIQUE uq_cand_eval_key; ten sam klucz z local_sku
 *   i name_token to DWA kandydaci (korelacja „mocna nazwa" §7.4 liczy się między źródłami po kluczu).
 * PORZĄDEK: rank źródła (local_sku, name_token), potem strcmp(candidate_key) — stabilny, niezależny
 *   od kolejności tokenów w nazwie.
 */
final class IdentityCandidateExtractor
{
    public const SOURCE_LOCAL_SKU = 'local_sku';
    public const SOURCE_NAME_TOKEN = 'name_token';

    /** Kolejność źródeł w wyniku (rank). */
    private const SOURCE_RANK = [self::SOURCE_LOCAL_SKU => 0, self::SOURCE_NAME_TOKEN => 1];

    private const SKU_MIN_LEN = 1;
    private const TOKEN_MIN_LEN = 3;
    private const MAX_LEN = 64;

    /** Sama liczba z jednostką na candidate_key (upper): 10KW, 5V, 435W, 2.5MM — parametr, nie kod. */
    private const UNIT_VALUE_PATTERN = '/^\d+([.,]\d+)?[A-Z]{1,3}$/';

    /**
     * @param array<string, mixed> $identityFields identity_fields adaptera (IdentityFingerprint::FIELDS)
     * @return array<int, array{candidate_source: string, candidate_code: string, candidate_key: string,
     *         raw_value: string, rejection_reason: ?string, generator_version: string, designation_role: null}>
     */
    public static function extract(array $identityFields): array
    {
        foreach (IdentityFingerprint::FIELDS as $field) {
            if (!array_key_exists($field, $identityFields)) {
                throw new IdentityAdapterException("IdentityCandidateExtractor: brak pola '{$field}' w identity_fields adaptera");
            }
        }

        /** @var array<string, array<string, mixed>> $bySourceKey */
        $bySourceKey = [];

        $sku = self::asText($identityFields['sku']);
        if ($sku !== null) {
            self::add($bySourceKey, self::SOURCE_LOCAL_SKU, $sku, self::SKU_MIN_LEN);
        }

        $name = self::asText($identityFields['name']);
        if ($name !== null) {
            foreach (self::tokens($name) as $token) {
                self::add($bySourceKey, self::SOURCE_NAME_TOKEN, $token, self::TOKEN_MIN_LEN);
            }
        }

        $out = array_values($bySourceKey);
        usort($out, static function (array $a, array $b): int {
            $r = self::SOURCE_RANK[$a['candidate_source']] <=> self::SOURCE_RANK[$b['candidate_source']];

            return $r !== 0 ? $r : strcmp($a['candidate_key'], $b['candidate_key']);
        });

        return $out;
    }

    /**
     * Tokeny nazwy według gramatyki z nagłówka; kolejność wejściowa nieistotna (wynik sortowany wyżej).
     * @return array<int, string>
     */
    public static function tokens(string $name): array
    {
        $normalized = IdentityNormalizer::collapseWhitespace(IdentityNormalizer::nfkc($name));
        $parts = preg_split('/[\s,;()\[\]]+/u', $normalized);
        if ($parts === false) {
            throw new \RuntimeException('IdentityCandidateExtractor: preg_split nie powiodło się (' . preg_last_error_msg() . ')');
        }
        $tokens = [];
        foreach ($parts as $part) {
            $token = trim($part, ".,;:!?\"'");
            if ($token === '') {
                continue;
            }
            if (preg_match('/\p{L}/u', $token) !== 1 || preg_match('/\p{N}/u', $token) !== 1) {
                continue;
            }
            $tokens[] = $token;
        }

        return $tokens;
    }

    /**
     * Dodaj kandydata do mapy (pierwszy wygrywa przy duplikacie klucza w tym samym źródle).
     * @param array<string, array<string, mixed>> $bySourceKey
     */
    private static function add(array &$bySourceKey, string $source, string $raw, int $minLen): void
    {
        $code = IdentityNormalizer::displayForm($raw);
        $key = IdentityNormalizer::candidateKey($raw);
        $codeLen = mb_strlen($code, 'UTF-8');
        $keyLen = mb_strlen($key, 'UTF-8');
        if ($codeLen < $minLen || $codeLen > self::MAX_LEN || $keyLen < $minLen || $keyLen > self::MAX_LEN) {
            return;
        }
        if ($source === self::SOURCE_NAME_TOKEN && preg_match(self::UNIT_VALUE_PATTERN, $key) === 1) {
            return;
        }
        $mapKey = $source . '|' . $key;
        if (isset($bySourceKey[$mapKey])) {
            return;
        }
        $bySourceKey[$mapKey] = [
            'candidate_source' => $source,
            'candidate_code' => $code,
            'candidate_key' => $key,
            'raw_value' => $raw,
            'rejection_reason' => IdentityCandidateRules::hardRejection($key),
            'generator_version' => IdentityRulesVersion::generatorVersion(),
            'designation_role' => null,
        ];
    }

    /** Tekst niepusty po zwinięciu białych znaków albo null (liczby dopuszczalne jak w fingerprincie). */
    private static function asText(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $s = IdentityNormalizer::collapseWhitespace($value);

        return $s === '' ? null : $s;
    }
}
