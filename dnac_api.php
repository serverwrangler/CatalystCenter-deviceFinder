<?php
// dnac_api.php
require_once __DIR__ . '/config.php';

/**
 * Get a cached X-Auth-Token (valid ~1 hour) or fetch a new one.
 * Token endpoint: POST /dna/system/api/v1/auth/token (Basic Auth) :contentReference[oaicite:1]{index=1}
 */
function dnac_get_token(): string
{
    // Try cache first
    if (file_exists(DNAC_TOKEN_CACHE_FILE)) {
        $cached = json_decode(file_get_contents(DNAC_TOKEN_CACHE_FILE), true);
        if (is_array($cached) && !empty($cached['token']) && !empty($cached['expires_at'])) {
            // Refresh a bit early (60s) to avoid edge timing
            if (time() < ((int)$cached['expires_at'] - 60)) {
                return $cached['token'];
            }
        }
    }

    if (DNAC_USERNAME === '' || DNAC_PASSWORD === '') {
        throw new RuntimeException('Catalyst Center credentials are not set (DNAC_USERNAME / DNAC_PASSWORD).');
    }

    $url = rtrim(DNAC_BASE_URL, '/') . '/dna/system/api/v1/auth/token';

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            // Basic Auth is supported for this endpoint :contentReference[oaicite:2]{index=2}
            'Authorization: Basic ' . base64_encode(DNAC_USERNAME . ':' . DNAC_PASSWORD),
        ],
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => DNAC_VERIFY_TLS,
        CURLOPT_SSL_VERIFYHOST => DNAC_VERIFY_TLS ? 2 : 0,
    ]);

    $body = curl_exec($curl);
    $err  = curl_error($curl);
    $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($err) {
        throw new RuntimeException("Token request failed: $err");
    }
    if ($code < 200 || $code >= 300) {
        throw new RuntimeException("Token request failed HTTP $code: " . ($body ?: '(empty body)'));
    }

    $json = json_decode($body, true);
    // Catalyst Center commonly returns {"Token":"..."} (case may vary)
    $token = $json['Token'] ?? $json['token'] ?? null;
    if (!$token) {
        throw new RuntimeException('Token response did not include a Token field.');
    }

    // Cache for 1 hour (Cisco commonly indicates token valid for ~60 minutes) :contentReference[oaicite:3]{index=3}
    $cache = [
        'token'      => $token,
        'expires_at' => time() + 3600,
    ];
    @file_put_contents(DNAC_TOKEN_CACHE_FILE, json_encode($cache, JSON_PRETTY_PRINT));

    return $token;
}

/**
 * Call client-detail endpoint by MAC at a given timestamp.
 * Your example: /dna/intent/api/v1/client-detail?macAddress=<macAddress>&timestamp=<timestamp>
 */
function dnac_get_client_detail(string $mac): array
{
    // Timestamp should be epoch milliseconds (commonly used in Catalyst Center client APIs) :contentReference[oaicite:4]{index=4}
    $timestampMs = (string) round(microtime(true) * 1000);

    $token = dnac_get_token();
    $url = rtrim(DNAC_BASE_URL, '/') . '/dna/intent/api/v1/client-detail'
        . '?macAddress=' . rawurlencode($mac)
        . '&timestamp=' . rawurlencode($timestampMs);

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'GET',
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'X-Auth-Token: ' . $token, // required for API calls :contentReference[oaicite:5]{index=5}
        ],
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => DNAC_VERIFY_TLS,
        CURLOPT_SSL_VERIFYHOST => DNAC_VERIFY_TLS ? 2 : 0,
    ]);

    $body = curl_exec($curl);
    $err  = curl_error($curl);
    $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($err) {
        throw new RuntimeException("client-detail request failed: $err");
    }

    // If token expired, refresh once and retry
    if ($code === 401) {
        @unlink(DNAC_TOKEN_CACHE_FILE);
        $token = dnac_get_token();

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => 'GET',
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-Auth-Token: ' . $token,
            ],
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => DNAC_VERIFY_TLS,
            CURLOPT_SSL_VERIFYHOST => DNAC_VERIFY_TLS ? 2 : 0,
        ]);
        $body = curl_exec($curl);
        $err  = curl_error($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($err) {
            throw new RuntimeException("client-detail retry failed: $err");
        }
    }

    if ($code < 200 || $code >= 300) {
        throw new RuntimeException("client-detail failed HTTP $code: " . ($body ?: '(empty body)'));
    }

    $json = json_decode($body, true);
    if ($json === null) {
        throw new RuntimeException('client-detail returned non-JSON response.');
    }
    return $json;
}

/** Normalize MAC input into aa:bb:cc:dd:ee:ff */
function normalize_mac(string $input): string
{
    $s = strtolower(trim($input));
    $s = preg_replace('/[^0-9a-f]/', '', $s); // remove :, -, ., spaces
    if (strlen($s) !== 12) {
        throw new InvalidArgumentException('MAC must contain 12 hex characters.');
    }
    return implode(':', str_split($s, 2));
}
