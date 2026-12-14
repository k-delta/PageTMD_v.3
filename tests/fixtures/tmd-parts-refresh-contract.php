<?php
/** CLI-only adapter for the actual PHP receiver; all WordPress and HTTP state is synthetic. */
if (PHP_SAPI !== 'cli') exit(1);
define('TMD_INVENTORY_TEST_HELPERS_ONLY', true);
require dirname(__DIR__) . '/test-tmd-inventory-background-refresh.php';
require dirname(__DIR__, 2) . '/wp-content/themes/blocksy-child/inc/tmd-parts-catalog.php';
define('TMD_PARTS_REFRESH_ENABLED', true);
define('TMD_PARTS_WEBHOOK_SECRET', 'fixture-only-not-a-production-secret');
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
if (is_array($input['snapshot'] ?? null)) $tmd_test_options[TMD_PARTS_SNAPSHOT_KEY] = $input['snapshot'];
$tmd_test_options[TMD_PARTS_WATERMARK_KEY] = (int)($input['watermark'] ?? 0);
$tmd_test_remote_response = [
    'response'=>['code'=>is_array($input['source'] ?? null) ? 200 : 503],
    'body'=>json_encode($input['source'] ?? null),
];
$event = tmd_inventory_verify_refresh_event($input['body'] ?? '', $input['timestamp'] ?? '', $input['signature'] ?? '',
    tmd_parts_webhook_secret(), time());
$receipt = $event === null ? null : tmd_parts_apply_event($event);
$visible = tmd_parts_read_visible();
echo json_encode([
    'ok'=>$receipt !== null, 'receipt'=>$receipt,
    'snapshot'=>$tmd_test_options[TMD_PARTS_SNAPSHOT_KEY] ?? null,
    'watermark'=>tmd_parts_watermark(), 'visible'=>$visible['items'] ?? null,
], JSON_THROW_ON_ERROR);
