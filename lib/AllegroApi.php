<?php
declare(strict_types=1);

final class AllegroApi
{
    private string $apiBase;
    private string $authBase;
    private string $clientId;
    private string $clientSecret;
    private string $accept;
    private string $lang;

    public function __construct(array $cfg)
    {
        $this->apiBase      = rtrim((string)($cfg['api_base'] ?? ''), '/');
        $this->authBase     = rtrim((string)($cfg['auth_base'] ?? ''), '/');
        $this->clientId     = (string)($cfg['client_id'] ?? '');
        $this->clientSecret = (string)($cfg['client_secret'] ?? '');
        $this->accept       = (string)($cfg['accept'] ?? 'application/vnd.allegro.public.v1+json');
        $this->lang         = (string)($cfg['lang'] ?? 'pl-PL');

        if ($this->apiBase === '' || $this->authBase === '' || $this->clientId === '' || $this->clientSecret === '') {
            throw new RuntimeException('Allegro config missing (api_base/auth_base/client_id/client_secret).');
        }
    }

    /** Device auth start: returns user_code, device_code, verification_uri, expires_in, interval */
    public function deviceAuthStart(): array
    {
        // czasem Allegro lepiej ³yka client_id w query
        $url = $this->authBase . '/device?client_id=' . rawurlencode($this->clientId);

        // a w body i tak wyœlemy (jak w tutorialu)
        return $this->oauthRequest($url, [
            'client_id' => $this->clientId,
        ]);
    }


    /** Device auth token: polls until approved; returns access_token, refresh_token, expires_in, token_type, scope */
    public function deviceAuthToken(string $deviceCode): array
    {
        $url = $this->authBase . '/token';

        return $this->oauthRequest($url, [
            'grant_type'  => 'urn:ietf:params:oauth:grant-type:device_code',
            'device_code' => $deviceCode,
        ]);
    }

    /** Refresh token -> new access token (+ possibly new refresh token) */
    public function refresh(string $refreshToken): array
    {
        $url = $this->authBase . '/token';

        return $this->oauthRequest($url, [
            'grant_type'    => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);
    }

    /** Example API call */
    public function apiGet(string $accessToken, string $path, array $query = []): array
    {
        $url = $this->apiBase . '/' . ltrim($path, '/');
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        return $this->httpJson('GET', $url, [
            'Authorization: Bearer ' . $accessToken,
            'Accept: ' . $this->accept,
            'Accept-Language: ' . $this->lang,
        ]);
    }

    private function oauthRequest(string $url, array $form): array
    {
        // OAuth: Basic base64(client_id:client_secret)
        $basic = base64_encode($this->clientId . ':' . $this->clientSecret);

        return $this->httpForm('POST', $url, $form, [
            'Authorization: Basic ' . $basic,
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
        ]);
    }

    private function httpForm(string $method, string $url, array $form, array $headers): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('curl_init failed');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => http_build_query($form),
            CURLOPT_TIMEOUT        => 30,
        ]);

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('cURL error: ' . $err);
        }

        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = json_decode($raw, true);

        return ['http_code' => $http, 'raw' => $raw, 'json' => $json];
    }

    private function httpJson(string $method, string $url, array $headers, ?array $body = null): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('curl_init failed');
        }

        $finalHeaders = $headers;
        $payload = null;

        if ($body !== null) {
            $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $finalHeaders[] = 'Content-Type: application/json';
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $finalHeaders,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('cURL error: ' . $err);
        }

        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = json_decode($raw, true);

        return ['http_code' => $http, 'raw' => $raw, 'json' => $json];
    }
}
