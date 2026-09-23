<?php
declare(strict_types=1);

/**
 * Klasyfikacja dokumentu zwróconego przez PdfEvidenceSource: BŁĄD PRZEJŚCIOWY (retry w kolejnym przebiegu) vs STAŁY
 * (publikacja z próbą UNAVAILABLE). Słownik statusów należy do warstwy evidence (PdfHttpFetcher, PdftotextExtractor,
 * źródła) — rdzeń pyta wyłącznie isTransient().
 *
 *   dokument z tekstem                       nigdy przejściowy
 *   pusty tekst + brak statusu pobrania      przejściowy (fail-closed: nie wiadomo, czemu brak tekstu)
 *   pobranie TRANSIENT_FETCH                 przejściowy (sieć, timeout, 429 / WAF / 403 / 503, host zatrzymany)
 *   HTTP_NOT_200 z kodem 5xx albo bez kodu   przejściowy; 4xx (poza 403/429 obsłużonymi wyżej) = stały
 *   pobranie OK + ekstrakcja TRANSIENT_EXTRACT albo brak statusu ekstrakcji
 *                                            przejściowy (pdftotext niedostępny / timeout / brak pliku tymczasowego)
 *   reszta (nie-PDF, za duży, redirect, niezgodny rozmiar, host spoza allowlisty, IP niepubliczne, skan bez tekstu)
 *                                            stały
 */
final class DocumentFetchOutcome
{
    public const TRANSIENT_FETCH = ['TIMEOUT', 'CURL_ERROR', 'DNS_FAILED', 'RATE_LIMITED', 'BLOCKED_HTML', 'FORBIDDEN',
        'SERVICE_UNAVAILABLE', 'HOST_HALTED', 'CURL_SETOPT_FAILED', 'UNKNOWN'];

    public const TRANSIENT_EXTRACT = ['TIMEOUT', 'TMP_FAILED', 'SPAWN_FAILED'];

    /** @param array<string, mixed> $doc */
    public static function isTransient(array $doc): bool
    {
        if (trim((string) ($doc['text'] ?? '')) !== '') {
            return false;
        }
        $fetch = $doc['fetch_status'] ?? null;
        if (!is_string($fetch) || $fetch === '') {
            return true;
        }
        if (in_array($fetch, self::TRANSIENT_FETCH, true)) {
            return true;
        }
        if ($fetch === 'HTTP_NOT_200') {
            $http = (int) ($doc['http_code'] ?? 0);

            return $http === 0 || $http >= 500;
        }
        if ($fetch === 'OK') {
            $extract = $doc['extract_status'] ?? null;

            return !is_string($extract) || in_array($extract, self::TRANSIENT_EXTRACT, true);
        }

        return false;
    }

    /** Statusy pobrania świadczące o niedostępności HOSTA (sieć / serwer), nie o treści dokumentu. */
    public const HOST_FAILURE_FETCH = ['TIMEOUT', 'CURL_ERROR', 'DNS_FAILED', 'UNKNOWN', 'CURL_SETOPT_FAILED'];

    /**
     * Czy nieudane pobranie liczy się do serii błędów HOSTA (zatrzymanie źródła po MAX_CONSECUTIVE_FAILURES).
     * Błędy dokumentu (404 i inne 4xx, nie-PDF, za duży, redirect, niezgodny rozmiar) NIE są awarią hosta — host
     * odpowiedział; inaczej 3 martwe linki zatrzymałyby źródło w każdym przebiegu i wszystkie kolejne produkty
     * dostawałyby wiecznie RETRY (review kodu B+C, REQUIRED 2).
     */
    public static function isHostFailure(string $fetchStatus, mixed $httpCode): bool
    {
        if (in_array($fetchStatus, self::HOST_FAILURE_FETCH, true)) {
            return true;
        }
        $http = (int) ($httpCode ?? 0);

        return $fetchStatus === 'HTTP_NOT_200' && ($http === 0 || $http >= 500);
    }

    /** Etykieta statusu dokumentu do statystyk przebiegu (bez treści). @param array<string, mixed> $doc */
    public static function label(array $doc): string
    {
        $fetch = is_string($doc['fetch_status'] ?? null) && $doc['fetch_status'] !== '' ? $doc['fetch_status'] : 'NO_STATUS';
        if ($fetch === 'OK') {
            $extract = is_string($doc['extract_status'] ?? null) ? $doc['extract_status'] : 'NO_STATUS';

            return trim((string) ($doc['text'] ?? '')) !== '' ? 'OK' : 'EMPTY_TEXT_' . $extract;
        }

        return $fetch;
    }
}
