<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityNormalizer.php';
require_once __DIR__ . '/IdentityAdapterException.php';

/**
 * identity_fingerprint (frozen design v1 §5.2; plan v1 §5 FINGERPRINT).
 *
 * sha256 kanonicznego JSON z pól adaptera: name, short_description, description (tekst bez
 * HTML), producer_label, sku, ean, category_ref, attachments[] (url + hash | name),
 * product_page_url, supplier_own_code. Poza fingerprintem: cena, stock, zdjęcia,
 * availability, kolejność pól — dodatkowe klucze w wejściu są IGNOROWANE (T2).
 *
 * Kanonizacja: klucze posortowane, stringi po NFKC + trim + zwinięciu białych znaków,
 * description po usunięciu HTML. attachments[]: tylko klucze url/hash/name, lista
 * posortowana kanonicznie (NOTE G1-1: design nie mówi o kolejności załączników;
 * sortowanie = kolejność z adaptera nie wpływa na hash, zgodnie z duchem "kolejność
 * pól poza fingerprintem").
 *
 * Brak KLUCZA pola -> IdentityAdapterException (ADAPTER_ERROR); wartość null jest
 * dopuszczalna (pole puste to fakt, brak klucza to błąd adaptera). Jedna implementacja
 * dla M2 (backfill) i pipeline'u.
 */
final class IdentityFingerprint
{
    public const FIELDS = [
        'name',
        'short_description',
        'description',
        'producer_label',
        'sku',
        'ean',
        'category_ref',
        'attachments',
        'product_page_url',
        'supplier_own_code',
    ];

    private const ATTACHMENT_KEYS = ['url', 'hash', 'name'];

    /** @param array<string, mixed> $identityFields */
    public static function compute(array $identityFields): string
    {
        return hash('sha256', self::canonicalJson($identityFields));
    }

    /** @param array<string, mixed> $identityFields */
    public static function canonicalJson(array $identityFields): string
    {
        $canonical = [];
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $identityFields)) {
                throw new IdentityAdapterException("IdentityFingerprint: brak pola '{$field}' w identity_fields adaptera");
            }
            $value = $identityFields[$field];
            if ($field === 'attachments') {
                $canonical[$field] = self::canonicalAttachments($value);
            } elseif ($field === 'description') {
                $canonical[$field] = $value === null ? null : self::text(self::stripHtml(self::asString($value, $field)));
            } else {
                $canonical[$field] = $value === null ? null : self::text(self::asString($value, $field));
            }
        }
        ksort($canonical, SORT_STRING);

        return self::encode($canonical);
    }

    /** @return array<int, array<string, ?string>> */
    private static function canonicalAttachments(mixed $attachments): array
    {
        if ($attachments === null) {
            return [];
        }
        if (!is_array($attachments)) {
            throw new IdentityAdapterException('IdentityFingerprint: attachments musi być listą');
        }
        $rows = [];
        foreach ($attachments as $attachment) {
            if (!is_array($attachment)) {
                throw new IdentityAdapterException('IdentityFingerprint: każdy załącznik musi być tablicą {url,hash,name}');
            }
            $row = [];
            foreach (self::ATTACHMENT_KEYS as $key) {
                $v = $attachment[$key] ?? null;
                $row[$key] = $v === null ? null : self::text(self::asString($v, 'attachments.' . $key));
            }
            if ($row['url'] === null && $row['hash'] === null && $row['name'] === null) {
                throw new IdentityAdapterException('IdentityFingerprint: załącznik bez url/hash/name');
            }
            ksort($row, SORT_STRING);
            $rows[] = $row;
        }
        usort($rows, static fn(array $a, array $b): int => strcmp(self::encode($a), self::encode($b)));

        return $rows;
    }

    private static function asString(mixed $value, string $field): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        throw new IdentityAdapterException("IdentityFingerprint: pole '{$field}' musi być stringiem, liczbą albo null");
    }

    private static function text(string $s): string
    {
        return IdentityNormalizer::collapseWhitespace(IdentityNormalizer::nfkc($s));
    }

    private static function stripHtml(string $html): string
    {
        $s = (string) preg_replace('/<[^>]*>/u', ' ', $html);

        return html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function encode(array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if ($json === false) {
            throw new IdentityAdapterException('IdentityFingerprint: json_encode nie powiódł się: ' . json_last_error_msg());
        }

        return $json;
    }
}
