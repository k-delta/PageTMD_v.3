<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('TMD_INVENTORY_TEST_HELPERS_ONLY', true);
require __DIR__ . '/test-tmd-inventory-background-refresh.php';
$tmd_page = 'home';
$tmd_nocache = 0;
$tmd_litespeed = 0;
function is_page($ids) {
    return in_array($GLOBALS['tmd_page'], (array) $ids, true);
}
function nocache_headers() { ++$GLOBALS['tmd_nocache']; }
function do_action($hook, ...$args) {
    if ($hook === 'litespeed_control_set_nocache') {
        ++$GLOBALS['tmd_litespeed'];
    }
}

tmd_inventory_catalog_nocache();
tmd_inventory_test_assert(! defined('DONOTCACHEPAGE') && $tmd_nocache === 0 && $tmd_litespeed === 0, 'Unrelated pages keep their existing caching policy.');
foreach ([49, 63, 'equipos', 'energia'] as $page) {
    $tmd_page = $page;
    tmd_inventory_catalog_nocache();
}
tmd_inventory_test_assert(DONOTCACHEPAGE === true && $tmd_nocache === 4 && $tmd_litespeed === 4, 'Both catalog pages and their detail queries opt out of page cache.');

tmd_inventory_test_reset();
tmd_inventory_api_schedule_refresh();
tmd_inventory_api_schedule_refresh();
tmd_inventory_test_assert(count($tmd_test_scheduled) === 1 && $tmd_test_scheduled[0]['recurrence'] === 'hourly', 'Legacy mode preserves exactly one hourly refresh.');
define('TMD_INVENTORY_EVENT_REFRESH_ENABLED', true);
tmd_inventory_api_schedule_refresh();
tmd_inventory_test_assert(count($tmd_test_scheduled) === 1, 'Technical synchronization retains the hourly safety net until handoff.');
define('TMD_INVENTORY_SCHEDULER_HANDOFF_ENABLED', true);
tmd_inventory_api_schedule_refresh();
tmd_inventory_api_schedule_refresh();
tmd_inventory_test_assert(count($tmd_test_scheduled) === 0, 'Explicit handoff clears the previous hourly cron without recreating it.');
tmd_inventory_test_assert(count($tmd_test_schedule_calls) === 1, 'Event mode does not schedule extra WordPress work.');
echo "OK: targeted LiteSpeed no-cache and scheduler handoff\n";
