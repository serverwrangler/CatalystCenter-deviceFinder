<?php
// resolver.php
require_once __DIR__ . '/dnac_api.php';
require_once __DIR__ . '/assurance_host_api.php';

/**
 * Returns true if $s is valid IPv4.
 */
function is_ipv4(string $s): bool
{
    return filter_var($s, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
}

/**
 * Returns true if string looks like a MAC in common formats.
 * (We still normalize & validate using normalize_mac().)
 */
function looks_like_mac(string $s): bool
{
    $x = strtolower(trim($s));
    $x = preg_replace('/[^0-9a-f]/', '', $x);
    return (bool)preg_match('/^[0-9a-f]{12}$/', $x);
}

/**
 * Lookup a MAC address by IP using Assurance /api/assurance/v1/host.
 * Picks the most recent match for the exact IP when possible.
 */
function dnac_lookup_mac_by_ip(string $ip, int $minutesBack = 180, array $devTypes = ['WIRED','WIRELESS']): string
{
    [$startMs, $endMs] = dnac_time_window_last_minutes($minutesBack);

    $payload = dnac_assurance_host_payload_by_identifier(
        $ip,
        $startMs,
        $endMs,
        limit: 10,
        offset: 0,
        devTypes: $devTypes,
        typeIdList: [] // keep empty unless you must constrain
    );

    $resp = dnac_assurance_host_post($payload);
    $hosts = $resp['response'] ?? [];

    if (!is_array($hosts) || count($hosts) === 0) {
        throw new RuntimeException("No host found for IP $ip in last $minutesBack minutes.");
    }

    // Prefer exact IP match and newest lastUpdated
    $best = null;
    foreach ($hosts as $h) {
        if (!is_array($h)) continue;

        $hostIp = $h['hostIpV4'] ?? $h['identifier'] ?? '';
        if ($hostIp !== $ip) continue;

        $mac = $h['hostMac'] ?? $h['id'] ?? '';
        if ($mac === '') continue;

        if ($best === null) {
            $best = $h;
            continue;
        }

        $bestLast = (int)($best['lastUpdated'] ?? 0);
        $thisLast = (int)($h['lastUpdated'] ?? 0);
        if ($thisLast > $bestLast) {
            $best = $h;
        }
    }

    // Fallback: first row containing hostMac
    if ($best === null) {
        foreach ($hosts as $h) {
            if (!is_array($h)) continue;
            $mac = $h['hostMac'] ?? $h['id'] ?? '';
            if ($mac !== '') {
                $best = $h;
                break;
            }
        }
    }

    if ($best === null) {
        throw new RuntimeException("Host results returned, but no MAC address found for IP $ip.");
    }

    $mac = $best['hostMac'] ?? $best['id'] ?? '';
    return normalize_mac($mac);
}

/**
 * Main resolver: accepts MAC or IPv4.
 * - If MAC: returns normalized MAC
 * - If IP: uses Assurance API to find MAC, returns normalized MAC
 */
function resolve_mac_from_input(string $input): string
{
    $s = trim($input);
    if ($s === '') {
        throw new InvalidArgumentException('Please enter a MAC address or IPv4 address.');
    }

    if (is_ipv4($s)) {
        return dnac_lookup_mac_by_ip($s);
    }

    if (looks_like_mac($s)) {
        return normalize_mac($s);
    }

    throw new InvalidArgumentException('Enter a valid MAC address or IPv4 address.');
}
