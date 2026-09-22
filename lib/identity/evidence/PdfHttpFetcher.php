<?php
declare(strict_types=1);

/**
 * Wąski, READ-ONLY pobieracz dokumentu PDF dla PdfEvidenceSource (wymagania z PdfEvidenceSource.php):
 *
 *   SCHEMAT   wyłącznie https (CURLOPT_PROTOCOLS); URL bez userinfo, portu innego niż 443, query i fragmentu.
 *   HOST      dokładne dopasowanie do allowlisty (bez wildcardów, bez subdomen) — fail-closed.
 *   SSRF      nazwa rozwiązywana PRZED połączeniem; KAŻDY adres musi być publiczny (odrzucone: prywatne,
 *             zarezerwowane, loopback, link-local, metadata, IPv6 ULA / link-local / mapped); połączenie
 *             przypięte do sprawdzonego adresu (CURLOPT_RESOLVE) — bez ponownego rozwiązania nazwy (DNS rebinding).
 *   REDIRECT  żadnych (CURLOPT_FOLLOWLOCATION=false); 3xx = błąd REDIRECT. Final URL == źródłowy.
 *   LIMITY    timeout połączenia i całkowity; limit bajtów przerywa transfer w trakcie (nie tylko Content-Length).
 *   TYP       o PDF decydują bajty %PDF- (nie Content-Type ani rozszerzenie).
 *   HASH      sha256 pobranych bajtów (lowercase hex).
 *   GET ONLY  bez body, bez ciasteczek, bez nagłówków auth — tu nie trafia żaden sekret.
 *
 * Wynik nigdy nie rzuca przy błędzie sieci/treści: status != OK + kod (bez treści odpowiedzi, bez adresów IP).
 * Wyjątek tylko przy błędzie programisty (zła allowlista/limity).
 */
final class PdfHttpFetcher
{
    public const OK = 'OK';

    private const USER_AGENT = 'SolarliIntegrator/1.0 (+https://test.solarli.pl)';

    /** @var array<string, true> */
    private array $allowedHosts = [];

    /** @var callable(string): array<int, string> */
    private $resolver;

    /**
     * @param array<int, string> $allowedHosts dokładne nazwy hostów (lowercase)
     * @param callable(string): array<int, string>|null $resolver host -> lista adresów IP (wstrzykiwalne w testach)
     */
    public function __construct(
        array $allowedHosts,
        private readonly int $maxBytes = 20 * 1024 * 1024,
        private readonly int $connectTimeoutSec = 10,
        private readonly int $timeoutSec = 60,
        ?callable $resolver = null
    ) {
        if ($allowedHosts === [] || $maxBytes < 1024 || $connectTimeoutSec < 1 || $timeoutSec < 1) {
            throw new InvalidArgumentException('PdfHttpFetcher: pusta allowlista albo niepoprawne limity');
        }
        foreach ($allowedHosts as $h) {
            if (!is_string($h) || preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $h) !== 1) {
                throw new InvalidArgumentException('PdfHttpFetcher: host allowlisty musi być pełną nazwą DNS (lowercase)');
            }
            $this->allowedHosts[$h] = true;
        }
        $this->resolver = $resolver ?? static function (string $host): array {
            $ips = [];
            foreach ([DNS_A, DNS_AAAA] as $type) {
                $recs = @dns_get_record($host, $type);
                foreach (is_array($recs) ? $recs : [] as $r) {
                    $ip = $r['ip'] ?? $r['ipv6'] ?? null;
                    if (is_string($ip)) {
                        $ips[] = $ip;
                    }
                }
            }

            return $ips;
        };
    }

    /**
     * Walidacja URL bez sieci. Zwraca [host, null] albo [null, kod błędu].
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function checkUrl(string $url): array
    {
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https') {
            return [null, 'SCHEME_NOT_HTTPS'];
        }
        if (isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])) {
            return [null, 'URL_PARTS_FORBIDDEN'];
        }
        if (isset($p['port']) && (int) $p['port'] !== 443) {
            return [null, 'PORT_FORBIDDEN'];
        }
        $host = strtolower((string) ($p['host'] ?? ''));
        if (!isset($this->allowedHosts[$host])) {
            return [null, 'HOST_NOT_ALLOWED'];
        }
        // Ścieżka: znaki niezastrzeżone + ( ) + , oraz POPRAWNE percent-encoding (oficjalne URL-e producentów mają
        // np. „(5-25)k" i zakodowane znaki UTF-8). Zakodowane . / \ (%2e %2f %5c) i '..' = odmowa (traversal).
        $path = (string) ($p['path'] ?? '');
        if (preg_match('#^/(?:[A-Za-z0-9._~/()+,-]|%[0-9A-Fa-f]{2})*\z#', $path) !== 1 || str_contains($path, '..')
            || preg_match('/%(2e|2f|5c|00|25)/i', $path) === 1) { // %25 = podwójne kodowanie
            return [null, 'PATH_INVALID'];
        }

        return [$host, null];
    }

    /** Czy adres IP jest publiczny (nie prywatny / zarezerwowany / loopback / link-local / ULA / mapped). */
    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            // Na bajtach (inet_pton), nie na tekście — forma nieskompresowana / z wiodącymi zerami też łapana.
            $b = inet_pton($ip);
            if ($b === false || strlen($b) !== 16) {
                return false;
            }
            $hex = bin2hex($b);
            foreach ([
                '00000000000000000000ffff', // IPv4-mapped ::ffff:0:0/96
                '000000000000000000000000', // IPv4-compat / :: / ::1 (::/96)
                '0064ff9b',                 // NAT64 64:ff9b::/96 (i 64:ff9b:1::/48 prefiksem)
                '2002',                     // 6to4 2002::/16
                '20010000',                 // Teredo 2001::/32
            ] as $prefix) {
                if (str_starts_with($hex, $prefix)) {
                    return false;
                }
            }
            $first = hexdec(substr($hex, 0, 2));
            $second = hexdec(substr($hex, 2, 2));
            // ULA fc00::/7, multicast ff00::/8, link-local fe80::/10, site-local fec0::/10
            if (($first & 0xfe) === 0xfc || $first === 0xff || ($first === 0xfe && ($second & 0x80) === 0x80)) {
                return false;
            }

            return true;
        }
        // IPv4 poza zakresami PHP: 100.64/10 (CGNAT), 0/8, 192.0.0/24, 198.18/15, >= 224/4
        $n = ip2long($ip);
        foreach ([['100.64.0.0', 10], ['0.0.0.0', 8], ['192.0.0.0', 24], ['198.18.0.0', 15], ['224.0.0.0', 4]] as [$net, $bits]) {
            $mask = -1 << (32 - $bits);
            if (($n & $mask) === (ip2long($net) & $mask)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{status: string, http_code: ?int, bytes: ?string, sha256: ?string, size: int, content_type: ?string}
     */
    public function fetch(string $url): array
    {
        $res = static fn(string $status, ?int $http = null, ?string $bytes = null, ?string $ct = null): array => [
            'status' => $status, 'http_code' => $http, 'bytes' => $bytes,
            'sha256' => $bytes !== null ? hash('sha256', $bytes) : null, 'size' => $bytes !== null ? strlen($bytes) : 0,
            'content_type' => $ct,
        ];
        [$host, $err] = $this->checkUrl($url);
        if ($err !== null) {
            return $res($err);
        }
        $ips = ($this->resolver)($host);
        if ($ips === []) {
            return $res('DNS_FAILED');
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return $res('IP_NOT_PUBLIC');
            }
        }
        $pin = $ips[0];
        $pinEntry = $host . ':443:' . (str_contains($pin, ':') ? '[' . $pin . ']' : $pin);

        $buf = '';
        $tooBig = false;
        $max = $this->maxBytes;
        $ch = curl_init($url);
        $opts = [
            CURLOPT_HTTPGET => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => [$pinEntry],
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeoutSec,
            CURLOPT_TIMEOUT => $this->timeoutSec,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: application/pdf'],
            CURLOPT_WRITEFUNCTION => static function ($c, string $data) use (&$buf, &$tooBig, $max): int {
                if (strlen($buf) + strlen($data) > $max) {
                    $tooBig = true;

                    return 0; // przerwanie transferu
                }
                $buf .= $data;

                return strlen($data);
            },
        ];
        // Opcja bezpieczeństwa, której nie dało się ustawić, nie może zniknąć po cichu.
        if (curl_setopt_array($ch, $opts) !== true) {
            curl_close($ch);

            return $res('CURL_SETOPT_FAILED');
        }
        curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctRaw = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $ct = is_string($ctRaw) ? substr($ctRaw, 0, 100) : null;
        $errno = curl_errno($ch);
        curl_close($ch);

        if ($tooBig) {
            return $res('TOO_LARGE', $http ?: null);
        }
        if ($errno !== 0) {
            return $res($errno === CURLE_OPERATION_TIMEDOUT ? 'TIMEOUT' : 'CURL_ERROR', $http ?: null);
        }
        if ($http === 429) {
            return $res('RATE_LIMITED', $http);
        }
        $isPdf = str_starts_with($buf, '%PDF-');
        // Strona blokady WAF bywa 200, 403 albo 503 + HTML; frazy szukane tylko w odpowiedzi, która NIE jest PDF
        // (w samym PDF mogą być treścią dokumentu).
        if (!$isPdf && (stripos($buf, 'You have been blocked') !== false || stripos($buf, 'Zostałeś zablokowany') !== false)) {
            return $res('BLOCKED_HTML', $http);
        }
        if ($http === 403) {
            return $res('FORBIDDEN', $http); // 403 bez rozpoznanej strony WAF — źródło i tak traktuje jak blokadę
        }
        if ($http === 503) {
            return $res('SERVICE_UNAVAILABLE', $http); // przeciążenie / wyzwanie WAF — źródło zatrzymuje host
        }
        if ($http >= 300 && $http < 400) {
            return $res('REDIRECT', $http);
        }
        if ($http !== 200) {
            return $res('HTTP_NOT_200', $http);
        }
        if (!$isPdf) {
            return $res('NOT_PDF_MAGIC', $http, null, $ct);
        }

        return $res(self::OK, $http, $buf, $ct);
    }
}
