<?php
// CLI-only bridge for cross-repository tests. No live HTTP or WordPress DB.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('TMD_INVENTORY_TEST_HELPERS_ONLY', true);
define('TMD_INVENTORY_EVENT_REFRESH_ENABLED', true);
require dirname(__DIR__) . '/test-tmd-inventory-background-refresh.php';

$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$now = time();
if (is_array($input['snapshot'] ?? null)) {
    $tmd_test_options[TMD_INVENTORY_API_FALLBACK_KEY] = $input['snapshot'];
}
$tmd_test_options[TMD_INVENTORY_INVALIDATION_KEY] = (int) ($input['watermark'] ?? 0);
$tmd_test_remote_response = is_array($input['source'] ?? null)
    ? ['response' => ['code' => 200], 'body' => json_encode($input['source'])]
    : new WP_Error();
$event = tmd_inventory_verify_refresh_event(
    $input['body'], $input['timestamp'], $input['signature'],
    'fixture-only-not-a-production-secret', $now
);
$receipt = $event === null ? null : tmd_inventory_apply_refresh_event($event);
$visible = [];
foreach (['montacargas', 'bateria'] as $type) {
    foreach (tmd_inventory_api_items_by_type($type) as $item) {
        if (isset($item['promocion'])) {
            $visible[$item['id']] = $item['promocion']['porcentaje'];
        }
    }
}
echo json_encode([
    'ok' => $receipt !== null,
    'receipt' => $receipt,
    'snapshot' => tmd_inventory_read_event_snapshot(),
    'watermark' => tmd_inventory_invalidation_version(),
    'visible' => (object) $visible,
], JSON_THROW_ON_ERROR);
