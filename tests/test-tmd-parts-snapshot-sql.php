<?php
// Reuse the isolated SQL harness; no production credentials or network.
require __DIR__ . '/test-tmd-inventory-snapshot-sql.php';
require __DIR__ . '/../wp-content/themes/blocksy-child/inc/tmd-parts-catalog.php';
$partsLock=['token'=>'parts-worker-one','created_at'=>time()];
$put(TMD_PARTS_LOCK_KEY,$partsLock);
$nowMs=tmd_parts_now_ms();
$partsOld=['generatedAt'=>gmdate('Y-m-d\TH:i:s\Z',intdiv($nowMs,1000)-2),'fetchedAt'=>$nowMs-1500,'items'=>[]];
$partsNew=['generatedAt'=>gmdate('Y-m-d\TH:i:s\Z',intdiv($nowMs,1000)-1),'fetchedAt'=>$nowMs-500,'items'=>[]];
tmd_inventory_test_assert(tmd_parts_commit_snapshot($partsOld,$partsLock,[]),'Parts SQL bootstraps independent snapshot');
tmd_inventory_test_assert(tmd_parts_commit_snapshot($partsNew,$partsLock,$partsOld),'Parts SQL atomically updates snapshot');
tmd_inventory_test_assert(!tmd_parts_commit_snapshot($partsOld,$partsLock,$partsOld),'Parts SQL prevents stale prior overwrite');
$wpdb->before_snapshot_commit=function() use ($put) { $put(TMD_PARTS_LOCK_KEY,['token'=>'parts-worker-two','created_at'=>time()]); };
tmd_inventory_test_assert(!tmd_parts_commit_snapshot($partsOld,$partsLock,$partsNew),'Parts SQL rejects replaced lock owner');
tmd_inventory_test_assert(tmd_parts_read_snapshot()===$partsNew,'Newest parts snapshot remains durable');
tmd_inventory_test_assert(tmd_parts_advance_watermark($nowMs) && tmd_parts_advance_watermark($nowMs-1000),'Parts SQL accepts duplicate/out-of-order version');
tmd_inventory_test_assert(tmd_parts_watermark()===$nowMs,'Parts SQL watermark monotonic');
tmd_inventory_test_assert(tmd_inventory_read_event_snapshot()===$new,'Equipment snapshot untouched');
define('TMD_PARTS_REFRESH_ENABLED',true);
tmd_inventory_test_assert(tmd_parts_read_visible()===null,'Real SQL watermark suppresses prior snapshot');
echo "OK: independent real SQL parts CAS, lock fence and monotonic watermark\n";
