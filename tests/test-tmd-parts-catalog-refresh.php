<?php
if (PHP_SAPI !== 'cli') exit(1);
define('TMD_INVENTORY_TEST_HELPERS_ONLY', true);
require __DIR__ . '/test-tmd-inventory-background-refresh.php';
require __DIR__ . '/../wp-content/themes/blocksy-child/inc/tmd-parts-catalog.php';
function check($condition, $message) { tmd_inventory_test_assert($condition, $message); }
function parts_fixture($time, $items = []) {
    return ['generatedAt' => gmdate('Y-m-d\TH:i:s', intdiv($time, 1000)) . sprintf('.%03dZ', $time % 1000), 'items' => $items];
}
function parts_response($body) { $GLOBALS['tmd_test_remote_response'] = ['response'=>['code'=>200], 'body'=>json_encode($body)]; }
function allow_attempt() { $GLOBALS['tmd_test_options'][TMD_PARTS_LAST_ATTEMPT_KEY] = 0; }
function part($id) {
    return ['id'=>$id,'nombre'=>'Sensor','descripcion'=>'Prueba','sku'=>'RPSENSCUPRIN09N001',
        'familia'=>'SENS','subtipo'=>'PR','categoria'=>'electricos-electronicos','fabricante'=>'CU','referenciaOEM'=>'OEM',
        'condicion'=>'nuevo','compatibilidad'=>['Modelo DEMO'],'media'=>['imagenPrincipal'=>'https://example.test/a.jpg','alt'=>'Sensor'],
        'disponible'=>true,'promocion'=>['porcentaje'=>15,'fechaFin'=>null]];
}
check(!tmd_parts_enabled() && !tmd_parts_public_enabled(), 'Both gates disabled by default');
check(!tmd_parts_refresh() && $tmd_test_remote_calls === 0, 'Disabled refresh makes no HTTP request');
define('TMD_PARTS_REFRESH_ENABLED', true);
tmd_inventory_test_reset();
$now = tmd_parts_now_ms();
$body = parts_fixture($now - 500, [part('a')]);
parts_response($body);
check(tmd_parts_refresh(), 'Fresh source stored');
$first = tmd_parts_read_snapshot();
check(!tmd_parts_refresh() && $tmd_test_remote_calls === 1, 'Cooldown limits repeated upstream reads');
check(tmd_parts_read_visible()['items'][0]['id'] === 'a', 'Read stored visible item');
check($tmd_test_remote_calls === 1 && !isset($tmd_test_options[TMD_INVENTORY_API_FALLBACK_KEY]), 'No visit fetch or equipment overwrite');
check(!tmd_parts_public_enabled(), 'Technical refresh does not activate public catalog');
allow_attempt();
parts_response(['generatedAt'=>$body['generatedAt'],'items'=>(object)[]]);
check(!tmd_parts_refresh() && tmd_parts_read_snapshot() === $first, 'Reject JSON object as empty list');
allow_attempt();
parts_response(parts_fixture($now - 600));
check(!tmd_parts_refresh() && tmd_parts_read_snapshot() === $first, 'Out-of-order source does not overwrite');
allow_attempt();
parts_response($body);
check(tmd_parts_refresh() && tmd_parts_read_snapshot() === $first, 'Equal source replay never refreshes fetchedAt');
$event=['kind'=>'change','version'=>$now-100,'eventId'=>str_repeat('a',64)];
allow_attempt();
check(tmd_parts_apply_event($event) === null, 'Old source cannot acknowledge change');
check(tmd_parts_read_visible() === null, 'Known withdrawal hides previous snapshot immediately');
check(tmd_parts_watermark() === $event['version'], 'Watermark persists despite failure');
allow_attempt();
parts_response(parts_fixture($now-50));
$receipt=tmd_parts_apply_event($event);
check($receipt !== null && $receipt['sourceVersion'] > $event['version'], 'New empty source acknowledges event');
check(tmd_parts_read_visible()['items'] === [], 'Valid empty snapshot replaces previous listings');
check(tmd_parts_advance_watermark($now-200) && tmd_parts_watermark() === $event['version'], 'Older events never lower watermark');
$before=tmd_parts_read_snapshot();
$lock=['token'=>'other','created_at'=>time()];
$tmd_test_options[TMD_PARTS_LOCK_KEY]=$lock;
check(!tmd_parts_refresh() && $tmd_test_options[TMD_PARTS_LOCK_KEY] === $lock, 'Concurrent lock owner preserved');
unset($tmd_test_options[TMD_PARTS_LOCK_KEY]);
allow_attempt();
parts_response(parts_fixture(tmd_parts_now_ms()-1, [part('b')]));
$wpdb->before_snapshot_commit=function() use (&$tmd_test_options,$lock) { $tmd_test_options[TMD_PARTS_LOCK_KEY]=$lock; };
check(!tmd_parts_refresh() && tmd_parts_read_snapshot() === $before, 'Replaced lock owner cannot commit');
unset($tmd_test_options[TMD_PARTS_LOCK_KEY]);
$wpdb->last_error='database failure';
check(tmd_parts_read_visible() === null, 'DB error fails closed');
$wpdb->last_error='';
tmd_parts_schedule_refresh(); tmd_parts_schedule_refresh();
check(count($tmd_test_scheduled) === 1 && $tmd_test_scheduled[0]['hook'] === TMD_PARTS_REFRESH_HOOK && $tmd_test_scheduled[0]['recurrence'] === 'tmd_parts_15_minutes', 'One independent fallback scheduler');
$secret=str_repeat('p',32);
$raw=json_encode($event);
$timestamp=(string)time();
$sig=hash_hmac('sha256',$timestamp.'.'.$raw,$secret);
check(tmd_inventory_verify_refresh_event($raw,$timestamp,$sig,$secret,time()) === $event,'Signed event accepted');
check(tmd_inventory_verify_refresh_event($raw,$timestamp,$sig,str_repeat('e',32),time()) === null,'Other catalog secret rejected');
echo "OK: parts refresh, durable invalidation, replay, locking, fallback and signed events\n";
