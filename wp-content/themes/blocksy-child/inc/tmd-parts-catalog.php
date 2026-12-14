<?php
/** Independent durable consumer of the public commercial-parts catalog. */
defined('ABSPATH') || exit;
require_once __DIR__ . '/tmd-parts-catalog-contract.php';

const TMD_PARTS_API_URL = 'https://us-central1-inventariomaquinas-t.cloudfunctions.net/listarRepuestosWordpress';
const TMD_PARTS_SNAPSHOT_KEY = 'tmd_parts_snapshot_v1';
const TMD_PARTS_LOCK_KEY = 'tmd_parts_refresh_lock_v1';
const TMD_PARTS_WATERMARK_KEY = 'tmd_parts_watermark_v1';
const TMD_PARTS_REFRESH_HOOK = 'tmd_parts_catalog_refresh';
const TMD_PARTS_LOCK_TTL = 90;
const TMD_PARTS_LAST_ATTEMPT_KEY = 'tmd_parts_last_attempt_v1';
const TMD_PARTS_COOLDOWN_MS = 3000;

function tmd_parts_enabled() {
    return defined('TMD_PARTS_REFRESH_ENABLED') && TMD_PARTS_REFRESH_ENABLED === true;
}
function tmd_parts_public_enabled() {
    return tmd_parts_enabled() && defined('TMD_PARTS_PUBLIC_ENABLED') && TMD_PARTS_PUBLIC_ENABLED === true;
}
function tmd_parts_now_ms() { return (int) floor(microtime(true) * 1000); }

/** Bypass object cache for fencing and for visibility decisions. */
function tmd_parts_read_option($key) {
    global $wpdb;
    $value = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key));
    return $wpdb->last_error ? false : $value;
}
function tmd_parts_read_snapshot() {
    $raw = tmd_parts_read_option(TMD_PARTS_SNAPSHOT_KEY);
    if ($raw === false) return null;
    if ($raw === null) return [];
    $snapshot = maybe_unserialize($raw);
    return is_array($snapshot) ? $snapshot : null;
}
function tmd_parts_watermark() {
    $raw = tmd_parts_read_option(TMD_PARTS_WATERMARK_KEY);
    if ($raw === false || ($raw !== null && !preg_match('/^\d{1,16}$/D', (string)$raw))) return null;
    return (int) $raw;
}
function tmd_parts_advance_watermark($version) {
    global $wpdb;
    if (!is_int($version) || $version <= 0) return false;
    return $wpdb->query($wpdb->prepare(
        "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')
         ON DUPLICATE KEY UPDATE option_value = GREATEST(CAST(option_value AS UNSIGNED), CAST(VALUES(option_value) AS UNSIGNED))",
        TMD_PARTS_WATERMARK_KEY, (string)$version
    )) !== false;
}
function tmd_parts_read_visible() {
    if (!tmd_parts_enabled()) return null;
    $snapshot = tmd_parts_read_snapshot();
    $watermark = tmd_parts_watermark();
    if ($snapshot === null || $watermark === null) return null;
    $items = tmd_parts_visible_items($snapshot, tmd_parts_now_ms(), $watermark);
    if ($items === null) return null;
    return ['items'=>$items, 'sourceVersion'=>tmd_parts_utc_millis($snapshot['generatedAt']),
        'validUntil'=>min(tmd_parts_utc_millis($snapshot['generatedAt']), $snapshot['fetchedAt']) + TMD_PARTS_MAX_AGE_MS];
}
function tmd_parts_release_lock($lock) {
    global $wpdb;
    if (!is_array($lock) || empty($lock['token']) || empty($lock['created_at'])) return false;
    $deleted = $wpdb->delete($wpdb->options, ['option_name'=>TMD_PARTS_LOCK_KEY, 'option_value'=>maybe_serialize($lock)], ['%s','%s']);
    if ($deleted !== 1) return false;
    wp_cache_delete(TMD_PARTS_LOCK_KEY, 'options');
    wp_cache_delete('notoptions', 'options');
    return true;
}
function tmd_parts_acquire_lock() {
    $lock = ['token'=>wp_generate_uuid4(), 'created_at'=>time()];
    if (add_option(TMD_PARTS_LOCK_KEY, $lock, '', 'no')) return $lock;
    $raw = tmd_parts_read_option(TMD_PARTS_LOCK_KEY);
    if ($raw === false || $raw === null) return false;
    $previous = maybe_unserialize($raw);
    if (!is_array($previous) || ($previous['created_at'] ?? 0) > time() - TMD_PARTS_LOCK_TTL) return false;
    if (!tmd_parts_release_lock($previous)) return false;
    return add_option(TMD_PARTS_LOCK_KEY, $lock, '', 'no') ? $lock : false;
}
function tmd_parts_commit_snapshot($snapshot, $lock, $previous) {
    global $wpdb;
    // The same atomic CAS and lock fencing as the equipment consumer, with independent keys.
    $result = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} AS snapshot
         INNER JOIN {$wpdb->options} AS lock_row ON lock_row.option_name = %s
         SET snapshot.option_value = %s, snapshot.autoload = 'no'
         WHERE snapshot.option_name = %s
         AND BINARY lock_row.option_value = BINARY %s
         AND BINARY snapshot.option_value = BINARY %s",
        TMD_PARTS_LOCK_KEY, maybe_serialize($snapshot), TMD_PARTS_SNAPSHOT_KEY,
        maybe_serialize($lock), maybe_serialize($previous)
    ));
    if ($result === 0) {
        $result = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
             SELECT %s, %s, 'no' FROM {$wpdb->options} AS lock_row
             WHERE lock_row.option_name = %s AND BINARY lock_row.option_value = BINARY %s",
            TMD_PARTS_SNAPSHOT_KEY, maybe_serialize($snapshot), TMD_PARTS_LOCK_KEY, maybe_serialize($lock)
        ));
    }
    if ($result !== 1) return false;
    wp_cache_delete(TMD_PARTS_SNAPSHOT_KEY, 'options');
    wp_cache_delete('notoptions', 'options');
    wp_cache_delete('alloptions', 'options');
    return true;
}
function tmd_parts_refresh() {
    if (!tmd_parts_enabled()) return false;
    $lock = tmd_parts_acquire_lock();
    if (!$lock) return false;
    try {
        $now = tmd_parts_now_ms();
        $last_attempt = tmd_parts_read_option(TMD_PARTS_LAST_ATTEMPT_KEY);
        if ($last_attempt === false || ($last_attempt !== null && (!is_numeric($last_attempt) || $now - (int)$last_attempt < TMD_PARTS_COOLDOWN_MS))) return false;
        if (!update_option(TMD_PARTS_LAST_ATTEMPT_KEY, $now, false)) return false;
        $response = wp_remote_get(TMD_PARTS_API_URL, [
            'timeout'=>18, 'redirection'=>0, 'limit_response_size'=>8388609,
            'headers'=>['Accept'=>'application/json', 'Cache-Control'=>'no-cache'],
            'user-agent'=>'TecnimontacargasWordPress/1.0; ' . home_url('/'),
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return false;
        $body = wp_remote_retrieve_body($response);
        if (strlen($body) > 8388608) return false;
        $shape = json_decode($body);
        if (!is_object($shape) || !is_array($shape->items ?? null) || count($shape->items) > 2000) return false;
        $received = tmd_parts_now_ms();
        $snapshot = tmd_parts_validate_snapshot(json_decode($body, true), $received, $received);
        if ($snapshot === null || time() >= $lock['created_at'] + TMD_PARTS_LOCK_TTL) return false;
        $previous = tmd_parts_read_snapshot();
        $watermark = tmd_parts_watermark();
        if ($previous === null || $watermark === null) return false;
        $source = tmd_parts_utc_millis($snapshot['generatedAt']);
        $prior = tmd_parts_utc_millis($previous['generatedAt'] ?? null);
        if ($source <= $watermark || ($prior !== null && $source < $prior)) return false;
        if ($source === $prior) return $snapshot['items'] === ($previous['items'] ?? null);
        return tmd_parts_commit_snapshot($snapshot, $lock, $previous);
    } finally {
        tmd_parts_release_lock($lock);
    }
}
/** Confirm the durable source, not merely a successful HTTP fetch. */
function tmd_parts_event_receipt($event) {
    $visible = tmd_parts_read_visible();
    $checked_at = tmd_parts_now_ms();
    if ($visible === null || $visible['sourceVersion'] <= $event['version'] || $checked_at >= $visible['validUntil']) return null;
    return ['eventId'=>$event['eventId'], 'sourceVersion'=>$visible['sourceVersion'],
        'checkedAt'=>$checked_at, 'validUntil'=>$visible['validUntil']];
}
function tmd_parts_apply_event($event) {
    if (!tmd_parts_enabled()) return null;
    if ($event['kind'] === 'change' && !tmd_parts_advance_watermark($event['version'])) return null;
    $receipt = tmd_parts_event_receipt($event);
    if ($receipt !== null) return $receipt;
    return tmd_parts_refresh() ? tmd_parts_event_receipt($event) : null;
}
function tmd_parts_webhook_secret() {
    $secret = defined('TMD_PARTS_WEBHOOK_SECRET') ? TMD_PARTS_WEBHOOK_SECRET : '';
    $equipment = defined('TMD_INVENTORY_WEBHOOK_SECRET') ? TMD_INVENTORY_WEBHOOK_SECRET : '';
    return is_string($secret) && strlen($secret) >= 32 && $secret !== $equipment ? $secret : '';
}
add_action('rest_api_init', static function () {
    register_rest_route('tmd/v1', '/parts-catalog-refresh', [
        'methods'=>'POST',
        'permission_callback'=>static function ($request) {
            if (!tmd_parts_enabled()) return new WP_Error('parts_disabled', 'No disponible.', ['status'=>503]);
            $event = tmd_inventory_verify_refresh_event($request->get_body(), $request->get_header('x-tmd-timestamp'),
                $request->get_header('x-tmd-signature'), tmd_parts_webhook_secret(), time());
            return $event !== null ? true : new WP_Error('parts_denied', 'No autorizado.', ['status'=>403]);
        },
        'callback'=>static function ($request) {
            $receipt = tmd_parts_apply_event(json_decode($request->get_body(), true));
            $response = new WP_REST_Response(['ok'=>$receipt !== null, 'receipt'=>$receipt], $receipt !== null ? 200 : 503);
            $response->header('Cache-Control', 'no-store, private');
            return $response;
        }
    ]);
});
add_filter('cron_schedules', static function ($schedules) {
    $schedules['tmd_parts_15_minutes'] = ['interval'=>900, 'display'=>'Catálogo de repuestos (15 minutos)'];
    return $schedules;
});
function tmd_parts_schedule_refresh() {
    if (!tmd_parts_enabled() || (defined('TMD_PARTS_SCHEDULER_HANDOFF_ENABLED') && TMD_PARTS_SCHEDULER_HANDOFF_ENABLED === true)) {
        if (wp_next_scheduled(TMD_PARTS_REFRESH_HOOK)) wp_clear_scheduled_hook(TMD_PARTS_REFRESH_HOOK);
        return;
    }
    if (!wp_next_scheduled(TMD_PARTS_REFRESH_HOOK)) wp_schedule_event(time() + 60, 'tmd_parts_15_minutes', TMD_PARTS_REFRESH_HOOK);
}
add_action(TMD_PARTS_REFRESH_HOOK, 'tmd_parts_refresh');
add_action('init', 'tmd_parts_schedule_refresh', 5);
add_action('switch_theme', static function () { wp_clear_scheduled_hook(TMD_PARTS_REFRESH_HOOK); });
