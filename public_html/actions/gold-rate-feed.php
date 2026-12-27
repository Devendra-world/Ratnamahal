<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();
header('Content-Type: application/json; charset=utf-8');

if (!currentAdmin()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Administrator access required.']);
    exit;
}

try {
    $cfg = getGoldRateSettings();
    $syncResult = ['server_sync_ok' => true];

    if ($cfg['mode'] === 'live_online') {
        $syncResult = syncOnlineGoldRatesToDb(false);
        $cfg = getGoldRateSettings();
    }

    $rates = getLatestGoldRates();
    $formattedRates = [];
    foreach ($rates as $r) {
        $formattedRates[] = [
            'purity'        => $r['purity'],
            'rate_per_gram' => (float) $r['rate_per_gram'],
            'formatted'     => formatINR($r['rate_per_gram']),
            'effective_at'  => $r['effective_at'],
            'notes'         => $r['notes'] ?? '',
        ];
    }

    $effectiveAt = !empty($rates[0]['effective_at']) ? (string) $rates[0]['effective_at'] : date('Y-m-d H:i:s');
    echo json_encode([
        'ok'              => true,
        'mode'            => $cfg['mode'],
        'premium_percent' => $cfg['premium_percent'],
        'server_sync_ok'  => (bool) ($syncResult['server_sync_ok'] ?? true),
        'source'          => $cfg['source'],
        'effective_at'    => $effectiveAt,
        'effective_label' => date('d M Y, h:i:s A', strtotime($effectiveAt)),
        'rates'           => $formattedRates,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to load gold rates']);
}
