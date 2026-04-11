<?php
declare(strict_types=1);

final class WooApi
{
    private string $baseUrl;
    private string $ck;
    private string $cs;

    public function __construct(string $baseUrl, string $consumerKey, string $consumerSecret)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->ck = $consumerKey;
        $this->cs = $consumerSecret;
    }

    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query);
    }

    private function request(string $method, string $path, array $query = []): array
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        if (!empty($query)) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('curl_init failed');
        }

        $auth = base64_encode($this->ck . ':' . $this->cs);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Basic ' . $auth,
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT        => 30,
        ]);

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('cURL error: ' . $err);
        }

        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode($raw, true);

        return [
            'http_code' => $httpCode,
            'raw'       => $raw,
            'json'      => $decoded,
        ];
    }
}
