<?php
// assurance_host_api.php
require_once __DIR__ . '/dnac_api.php';

/**
 * Generic POST to Assurance host endpoint.
 * POST /api/assurance/v1/host
 */
function dnac_assurance_host_post(array $payload): array
{
    $token = dnac_get_token();
    $url = rtrim(DNAC_BASE_URL, '/') . '/api/assurance/v1/host';

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Auth-Token: ' . $token,
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => DNAC_VERIFY_TLS,
        CURLOPT_SSL_VERIFYHOST => DNAC_VERIFY_TLS ? 2 : 0,
    ]);

    $body = curl_exec($curl);
    $err  = curl_error($curl);
    $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($err) {
        throw new RuntimeException("assurance host POST failed: $err");
    }

    // If token expired, refresh once and retry (same pattern as client-detail)
    if ($code === 401) {
        @unlink(DNAC_TOKEN_CACHE_FILE);
        $token = dnac_get_token();

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Auth-Token: ' . $token,
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => DNAC_VERIFY_TLS,
            CURLOPT_SSL_VERIFYHOST => DNAC_VERIFY_TLS ? 2 : 0,
        ]);

        $body = curl_exec($curl);
        $err  = curl_error($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($err) {
            throw new RuntimeException("assurance host POST retry failed: $err");
        }
    }

    if ($code < 200 || $code >= 300) {
        throw new RuntimeException("assurance host POST failed HTTP $code: " . ($body ?: '(empty body)'));
    }

    $json = json_decode($body, true);
    if ($json === null) {
        throw new RuntimeException('assurance host POST returned non-JSON response.');
    }
    return $json;
}

/**
 * Build payload for searching by HOST_IDENTIFIER (IP/MAC/etc).
 * Uses a time window in epoch ms.
 */
function dnac_assurance_host_payload_by_identifier(
    string $identifier,
    int $startMs,
    int $endMs,
    int $limit = 10,
    int $offset = 0,
    array $devTypes = ['WIRED'],
    array $typeIdList = []
): array {
    return [
        'startTime' => $startMs,
        'endTime' => $endMs,
        'limit' => $limit,
        'offset' => $offset,
        'filters' => [
            'devType' => $devTypes,
            'scoreType' => [],
            'kpi' => [
                [
                    'kpiAttr' => 'LAST_UPDATED',
                    'condition' => [
                        ['name' => 'decr', 'value' => []]
                    ]
                ],
                [
                    'kpiAttr' => 'HOST_IDENTIFIER',
                    'condition' => [
                        ['name' => 'like', 'value' => [$identifier]]
                    ]
                ],
            ],
            'typeIdList' => $typeIdList,
        ],
        'currentTime' => (int) round(microtime(true) * 1000),
        'timeAPITime' => $endMs,
    ];
}

/** Convenience time window helper */
function dnac_time_window_last_minutes(int $minutesBack = 60): array
{
    $now = (int) round(microtime(true) * 1000);
    return [$now - ($minutesBack * 60 * 1000), $now];
}
