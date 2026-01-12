<?php
require_once __DIR__ . '/dnac_api.php';
require_once __DIR__ . '/resolver.php';

$result = null;
$error  = null;
$mac_in = '';

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function statusBadgeClass($status) {
    return match (strtoupper((string)$status)) {
        'CONNECTED'    => 'badge-ok',
        'DISCONNECTED' => 'badge-bad',
        default        => 'badge-warn'
    };
}

/**
 * Convert bits-per-second to human readable (Gbps / Mbps / Kbps)
 */
function formatLinkSpeed($bps) {
    if (!is_numeric($bps) || $bps <= 0) {
        return '—';
    }
    if ($bps >= 1_000_000_000) return round($bps / 1_000_000_000, 2) . ' Gbps';
    if ($bps >= 1_000_000)     return round($bps / 1_000_000, 2) . ' Mbps';
    if ($bps >= 1_000)         return round($bps / 1_000, 2) . ' Kbps';
    return $bps . ' bps';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mac_in = $_POST['mac'] ?? ''; // field now accepts MAC or IP
    try {
        $mac = resolve_mac_from_input($mac_in);  // MAC passthrough or IP->MAC via Assurance
        $result = dnac_get_client_detail($mac);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>CampusNetwork - DeviceFinder</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/assets/style.css">
<script src="/assets/app.js" defer></script>
</head>

<body>
<div class="wrap">

  <div class="card">
    <h1>Auburn Campus Network Device Finder Lookup:</h1>

    <!-- app.js hooks submit for validation, so no inline onsubmit needed -->
    <form method="POST">
      <input
        id="mac"
        name="mac"
        placeholder="MAC or IPv4 (aa:bb:cc:dd:ee:ff or x.x.x.x)"
        value="<?= h($mac_in) ?>"
        required
      >
      <button type="submit">Lookup</button>
    </form>

    <div class="sub">
      Accepts MAC (aa:bb:cc:dd:ee:ff, aa-bb-cc-dd-ee-ff, aabb.ccdd.eeff) or IPv4 (131.204.x.x)
    </div>
  </div>

<?php if ($error): ?>
  <div class="card error">
    <strong>Error:</strong> <?= h($error) ?>
  </div>
<?php endif; ?>

<?php if ($result && isset($result['detail'])):
  $d = $result['detail'];

  $status   = $d['connectionStatus'] ?? 'UNKNOWN';
  $mac      = $d['hostMac'] ?? $d['id'] ?? '—';
  $ip       = $d['hostIpV4'] ?? $d['identifier'] ?? '—';
  $vlan     = $d['vlanId'] ?? '—';
  $type     = $d['hostType'] ?? '—';
  $lastSeenMs = $d['lastUpdated'] ?? null; // epoch ms from API
  $location = $d['location'] ?? '—';

  $deviceVendor = $d['deviceVendor'] ?? '—';
  $deviceForm   = $d['deviceForm'] ?? '—';
  $linkSpeed    = formatLinkSpeed($d['linkSpeed'] ?? null);

  $cd0 = $d['connectedDevice'][0] ?? [];
  $switch = $cd0['name'] ?? ($d['clientConnection'] ?? '—');
  $switchType = $cd0['type'] ?? '—';
  $switchPort = $cd0['port'] ?? ($d['port'] ?? '—');
  $portDesc   = $cd0['portDescription'] ?? ($d['portDescription'] ?? '—');
?>

  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
      <div>
        <h1>Client</h1>
        <div class="sub">
          Last seen:
          <span class="mono js-lastseen" data-epoch="<?= h($lastSeenMs) ?>">—</span>
        </div>
      </div>

      <div style="display:flex;gap:8px;align-items:center;">
        <div class="badge <?= h(statusBadgeClass($status)) ?>"><?= h($status) ?></div>
      </div>
    </div>

    <div class="kpis">
      <div class="kpi"><strong>IP:</strong>   <span class="mono" data-copy="IP"><?= h($ip) ?></span></div>
      <div class="kpi"><strong>MAC:</strong>  <span class="mono" data-copy="MAC"><?= h($mac) ?></span></div>
      <div class="kpi"><strong>VLAN:</strong> <span class="mono" data-copy="VLAN"><?= h($vlan) ?></span></div>
      <div class="kpi"><strong>Type:</strong> <?= h($type) ?></div>
    </div>

    <table>
      <tr><th>Device Vendor</th><td data-copy="Device Vendor"><?= h($deviceVendor) ?></td></tr>
      <tr><th>Device Form</th><td data-copy="Device Form"><?= h($deviceForm) ?></td></tr>
      <tr><th>Link Speed</th><td data-copy="Link Speed"><span class="mono"><?= h($linkSpeed) ?></span></td></tr>
      <tr><th>Switch</th><td data-copy="Switch"><?= h($switch) ?> <span class="sub">(<?= h($switchType) ?>)</span></td></tr>
      <tr><th>Switch Port</th><td data-copy="Switch Port"><span class="mono"><?= h($switchPort) ?></span></td></tr>
      <tr><th>Port Description</th><td data-copy="Port Description"><?= h($portDesc) ?></td></tr>
      <tr><th>Location</th><td data-copy="Location"><?= h($location) ?></td></tr>
    </table>

    <div style="margin-top:12px;">
      <button type="button" class="btn-secondary" onclick="copyClientDetails()">
        Copy Device Details
      </button>
    </div>

    <details>
      <summary>Show raw API response</summary>
      <pre><?= h(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
    </details>
  </div>

<?php endif; ?>

</div>
</body>
</html>
