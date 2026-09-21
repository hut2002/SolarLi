<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityAdapterException.php';

/**
 * registry_hash — deterministyczna „wersja" AKTYWNEGO rejestru aliasów producentów
 * (frozen design v3 §4.2, l.138: „SHA256 posortowanej listy aktywnych aliasów
 * (manufacturer_id, alias_key, match_kind, supplier_scope) w chwili oceny").
 *
 * Cel: jeżeli wiedza o producentach/aliasach się zmienia, hash się zmienia; triage
 * porównuje head.registry_hash z bieżącym (IdentityTriage 3(g)/5(i)) i kieruje
 * identity do reverify (signal:registry_changed). PORÓWNANIE UŻYWA PEŁNEGO 64-znakowego
 * hasza; substr(0,16) jest tylko etykietą trigger_ref, nigdy podstawą decyzji.
 *
 * Ten moduł jest PURE: INPUT = lista wierszy (rows), OUTPUT = 64-znakowy lowercase
 * SHA-256. Zero DB/PDO/config/sieci/filesystemu/zegara/losowości/globalnego stanu.
 * Moduł NIE pobiera danych — bierze je od wołającego. Wartość „current" (rejestr
 * z LIVE DB) jest z natury DB-backed i należy do przyszłego SQL readera (poza tym
 * taskiem), który zawoła IdentityRegistryHash::compute() na aktywnych wierszach.
 *
 * KONTRAKT (byte-level, przypięty known-vectorem w testach):
 *  - ZAKRES: tylko is_active = 1. Kontrakt B: przyjmujemy pełne wiersze i SAMI
 *    filtrujemy is_active — definicja „aktywny rejestr" żyje w JEDNYM testowanym
 *    miejscu (caller z SELECT * i caller z WHERE is_active=1 dają ten sam hash).
 *  - POLA (dokładnie 4, stała kolejność): manufacturer_id, alias_key, match_kind,
 *    supplier_scope. Wykluczone: id, alias, source, note, created_at, is_active jako
 *    wartość (provenance / surowy tekst / flaga — nie „wiedza dopasowująca").
 *  - manufacturer_id → kanoniczny string dziesiętny bez wiodących zer (bigint unsigned
 *    może przekroczyć PHP_INT_MAX → BEZ rzutowania na int; int 42 i string "42"/"042"
 *    dają identyczny kanon "42", więc wynik jest stabilny między trybami PDO).
 *  - alias_key/match_kind/supplier_scope → VERBATIM UTF-8 (bez NFKC/lowercase/trim).
 *    alias_key jest już znormalizowany na zapisie (M1), match_kind to enum; renormalizacja
 *    tutaj dublowałaby IdentityNormalizer i mogłaby ZAMASKOWAĆ zmianę przechowanych bajtów.
 *  - SERIALIZACJA: każdy rekord = JSON-owa tablica 4 stringów w stałej kolejności;
 *    całość = JSON-owa tablica posortowanych rekordów (json_encode, jak IdentityFingerprint).
 *    Collision-safe: json_encode cytuje stringi i escapuje " \ oraz znaki sterujące,
 *    więc separator w wartości nie koliduje ze strukturą (naiwne field|field ODRZUCONE).
 *  - DUPLIKATY: hash po ZBIORZE DISTINCT rekordów (identyczne kanoniczne rekordy
 *    deduplikowane). Bezpieczne, bo UNIQUE(alias_key, match_kind, supplier_scope) w schema
 *    §3.3 A2 obejmuje WSZYSTKIE wiersze → 4-tuple jest globalnie unikalny wśród aktywnych,
 *    więc dedup nie maskuje realnych danych; chroni tylko przed zdublowaniem wiersza w readerze.
 *    (Zależność od tego UNIQUE — rewidować, gdyby więz się zmienił.)
 *  - SORTOWANIE: byte-wise (strcmp) po kanonicznym JSON rekordu — application-side,
 *    niezależne od DB ORDER BY / collation. Rekordy distinct → porządek ściśle total.
 *  - PUSTY REJESTR: kanoniczne "[]" → sha256("[]") = EMPTY_REGISTRY_HASH (jawnie zdefiniowany).
 *  - UTF-8: json_encode emituje surowe bajty UTF-8; sha256 po bajtach. Niepoprawny UTF-8
 *    → json_encode false → fail-closed IdentityAdapterException.
 *  - OUTPUT: hash('sha256', canonicalJson) → lowercase 64-hex (^[0-9a-f]{64}$),
 *    kształt walidowany przez SqlIdentityBootstrap i kolumnę char(64).
 *
 * Brak wymaganego klucza w wierszu / błędny typ / niejednoznaczne is_active / niepoprawny
 * manufacturer_id → IdentityAdapterException (fail-closed, zero zgadywania). Nadmiarowe
 * klucze są ignorowane (jak IdentityFingerprint).
 */
final class IdentityRegistryHash
{
    /** Logiczne pola rekordu w KANONICZNEJ kolejności (dokładnie te 4, nic więcej). */
    public const RECORD_FIELDS = ['manufacturer_id', 'alias_key', 'match_kind', 'supplier_scope'];

    /** sha256 kanonicznej serializacji pustego rejestru ("[]"). Jawny, deterministyczny. */
    public const EMPTY_REGISTRY_HASH = '4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945';

    /**
     * registry_hash aktywnego rejestru.
     *
     * @param array<int, array<string, mixed>> $rows wiersze manufacturer_aliases (mogą zawierać
     *        nieaktywne — filtrujemy is_active=1). Każdy wiersz musi mieć klucz is_active, a każdy
     *        AKTYWNY wiersz dodatkowo 4 pola z RECORD_FIELDS.
     * @return string 64-znakowy lowercase hex sha256
     */
    public static function compute(array $rows): string
    {
        return hash('sha256', self::canonicalJson($rows));
    }

    /**
     * Kanoniczna serializacja (do known-vector testu i diagnostyki): JSON-owa tablica
     * posortowanych, zdeduplikowanych rekordów aktywnych aliasów.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public static function canonicalJson(array $rows): string
    {
        /** @var array<string, array<int, string>> $byEncoded encoded record => record (dedup po encoded) */
        $byEncoded = [];
        foreach ($rows as $i => $row) {
            if (!is_array($row)) {
                throw new IdentityAdapterException("IdentityRegistryHash: wiersz [{$i}] nie jest tablicą");
            }
            if (!array_key_exists('is_active', $row)) {
                throw new IdentityAdapterException("IdentityRegistryHash: wiersz [{$i}] bez klucza is_active");
            }
            if (!self::isActive($row['is_active'], $i)) {
                continue;
            }
            $record = self::record($row, $i);
            $encoded = self::encode($record);
            // dedup: identyczne rekordy = ta sama wiedza; klucz zawsze zaczyna się od '[' (nie-numeryczny)
            $byEncoded[$encoded] = $record;
        }

        $encodedKeys = array_keys($byEncoded);
        usort($encodedKeys, 'strcmp');

        $sorted = [];
        foreach ($encodedKeys as $key) {
            $sorted[] = $byEncoded[$key];
        }

        return self::encode($sorted);
    }

    /**
     * Ścisła interpretacja is_active (bez truthiness): 1/'1'/true = aktywny,
     * 0/'0'/false = nieaktywny; cokolwiek innego → fail-closed.
     */
    private static function isActive(mixed $value, int $i): bool
    {
        if ($value === 1 || $value === '1' || $value === true) {
            return true;
        }
        if ($value === 0 || $value === '0' || $value === false) {
            return false;
        }
        $shown = is_scalar($value) ? (string) $value : gettype($value);
        throw new IdentityAdapterException("IdentityRegistryHash: wiersz [{$i}] ma niejednoznaczne is_active ('{$shown}')");
    }

    /**
     * Zbuduj kanoniczny rekord [manufacturer_id, alias_key, match_kind, supplier_scope]
     * jako listę 4 stringów w stałej kolejności RECORD_FIELDS.
     *
     * @param array<string, mixed> $row
     * @return array<int, string>
     */
    private static function record(array $row, int $i): array
    {
        foreach (self::RECORD_FIELDS as $field) {
            if (!array_key_exists($field, $row)) {
                throw new IdentityAdapterException("IdentityRegistryHash: wiersz [{$i}] (aktywny) bez pola '{$field}'");
            }
        }

        return [
            self::canonicalManufacturerId($row['manufacturer_id'], $i),
            self::requireString($row['alias_key'], 'alias_key', $i),
            self::requireString($row['match_kind'], 'match_kind', $i),
            self::requireString($row['supplier_scope'], 'supplier_scope', $i),
        ];
    }

    /**
     * manufacturer_id → kanoniczny string dziesiętny bez wiodących zer. Akceptuje
     * nieujemny int albo string samych cyfr; inaczej fail-closed. Bez rzutowania na int
     * (bigint unsigned może przekroczyć PHP_INT_MAX).
     */
    private static function canonicalManufacturerId(mixed $value, int $i): string
    {
        if (is_int($value)) {
            if ($value < 0) {
                throw new IdentityAdapterException("IdentityRegistryHash: wiersz [{$i}] manufacturer_id ujemny ({$value})");
            }

            return (string) $value;
        }
        if (is_string($value) && preg_match('/^\d+\z/', $value) === 1) {
            $stripped = ltrim($value, '0');

            return $stripped === '' ? '0' : $stripped;
        }
        $shown = is_scalar($value) ? (string) $value : gettype($value);
        throw new IdentityAdapterException("IdentityRegistryHash: wiersz [{$i}] manufacturer_id nie jest nieujemną liczbą całkowitą ('{$shown}')");
    }

    /** Pole tekstowe brane VERBATIM; wymagany typ string (puste '' dozwolone dla supplier_scope). */
    private static function requireString(mixed $value, string $field, int $i): string
    {
        if (!is_string($value)) {
            $shown = gettype($value);
            throw new IdentityAdapterException("IdentityRegistryHash: wiersz [{$i}] pole '{$field}' musi być stringiem ({$shown})");
        }

        return $value;
    }

    /**
     * json_encode zgodny z idiomem IdentityFingerprint (JSON_UNESCAPED_UNICODE |
     * JSON_UNESCAPED_SLASHES). JSON_PRESERVE_ZERO_FRACTION pominięty świadomie —
     * wszystkie wartości są stringami, więc jest bez znaczenia. Fail-closed przy błędzie
     * (np. niepoprawny UTF-8).
     *
     * @param array<int, mixed> $data
     */
    private static function encode(array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new IdentityAdapterException('IdentityRegistryHash: json_encode nie powiódł się: ' . json_last_error_msg());
        }

        return $json;
    }
}
