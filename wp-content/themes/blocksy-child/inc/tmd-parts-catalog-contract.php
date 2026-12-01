<?php
/** Dedicated public-parts snapshot contract. No reads, cache writes or HTTP hooks here. */
if (!defined('ABSPATH')) exit;

const TMD_PARTS_MAX_AGE_MS = 1800000;

function tmd_parts_utc_millis($value) {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,3})?Z$/D', $value)) return null;
    $seconds = strtotime($value);
    if ($seconds === false || gmdate('Y-m-d\\TH:i:s', $seconds) !== substr($value, 0, 19)) return null;
    preg_match('/\.(\d{1,3})Z$/D', $value, $fraction);
    return $seconds * 1000 + (isset($fraction[1]) ? (int) str_pad($fraction[1], 3, '0') : 0);
}

function tmd_parts_exact_fields($value, $required, $optional = []) {
    return is_array($value) && !array_diff($required, array_keys($value))
        && !array_diff(array_keys($value), array_merge($required, $optional));
}

function tmd_parts_text($value, $max) {
    if (!is_string($value) || trim($value) === '' || preg_match('/[\x00-\x1f\x7f]/', $value)) return false;
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') <= $max : strlen($value) <= $max;
}

function tmd_parts_image_valid($urlValue, $alt) {
    if (!tmd_parts_text($urlValue, 2048) || !tmd_parts_text($alt, 200)) return false;
    $url = parse_url($urlValue);
    return is_array($url) && ($url['scheme'] ?? '') === 'https'
        && !isset($url['user']) && !isset($url['pass'])
        && preg_match('/^(?:[A-Za-z0-9-]+\.)+[A-Za-z]{2,63}$/D', $url['host'] ?? '') === 1;
}

function tmd_parts_media_valid($media) {
    if (!tmd_parts_exact_fields($media, ['imagenPrincipal', 'alt'], ['galeria'])
        || !tmd_parts_image_valid($media['imagenPrincipal'], $media['alt'])) return false;
    if (!array_key_exists('galeria', $media)) return true;
    if (!is_array($media['galeria']) || !array_is_list($media['galeria']) || count($media['galeria']) > 5) return false;
    $seen = [$media['imagenPrincipal'] => true];
    foreach ($media['galeria'] as $entry) {
        if (!tmd_parts_exact_fields($entry, ['url', 'alt']) || !tmd_parts_image_valid($entry['url'], $entry['alt'])
            || isset($seen[$entry['url']])) return false;
        $seen[$entry['url']] = true;
    }
    return true;
}

function tmd_parts_item_valid($item) {
    $required = ['id', 'nombre', 'descripcion', 'sku', 'familia', 'subtipo', 'categoria', 'fabricante',
        'referenciaOEM', 'condicion', 'compatibilidad', 'media', 'disponible'];
    if (!tmd_parts_exact_fields($item, $required, ['promocion', 'atributosTecnicos', 'fabricanteNombre', 'familiaNombre'])) return false;
    if (!is_string($item['id']) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $item['id'])
        || !is_string($item['sku']) || !preg_match('/^RP[A-Z0-9]{13}[0-9]{3}$/D', $item['sku'])
        || substr($item['sku'], -3) === '000'
        || !is_string($item['familia']) || !preg_match('/^[A-Z0-9]{4}$/D', $item['familia'])
        || !is_string($item['subtipo']) || !preg_match('/^[A-Z0-9]{2}$/D', $item['subtipo'])
        || !is_string($item['fabricante']) || !preg_match('/^[A-Z0-9]{2}$/D', $item['fabricante'])
        || substr($item['sku'], 2, 4) !== $item['familia']
        || substr($item['sku'], 6, 2) !== $item['fabricante']
        || substr($item['sku'], 8, 2) !== $item['subtipo']
        || !in_array($item['categoria'], ['electricos-electronicos', 'mecanicos-motrices',
            'hidraulicos-sellos-filtracion', 'ruedas-llantas', 'seguridad-accesorios'], true)
        || !in_array($item['condicion'], ['nuevo', 'usado', 'reacondicionado'], true)
        || !tmd_parts_text($item['nombre'], 160) || !tmd_parts_text($item['descripcion'], 3000)
        || !tmd_parts_text($item['referenciaOEM'], 150) || !is_bool($item['disponible'])
        || !is_array($item['compatibilidad']) || !array_is_list($item['compatibilidad'])
        || count($item['compatibilidad']) > 50 || !tmd_parts_media_valid($item['media'])) return false;
    foreach ($item['compatibilidad'] as $entry) if (!tmd_parts_text($entry, 160)) return false;
    foreach (['fabricanteNombre', 'familiaNombre'] as $field) {
        if (array_key_exists($field, $item) && !tmd_parts_text($item[$field], 160)) return false;
    }
    if (array_key_exists('atributosTecnicos', $item)) {
        $attributes = $item['atributosTecnicos'];
        if (!is_array($attributes) || !array_is_list($attributes) || count($attributes) > 12) return false;
        $labels = [];
        foreach ($attributes as $attribute) {
            if (!tmd_parts_exact_fields($attribute, ['etiqueta','valor'])
                || !tmd_parts_text($attribute['etiqueta'], 80) || !tmd_parts_text($attribute['valor'], 160)
                || isset($labels[$attribute['etiqueta']])) return false;
            $labels[$attribute['etiqueta']] = true;
        }
    }
    if (array_key_exists('promocion', $item)) {
        $offer = $item['promocion'];
        if (!tmd_parts_exact_fields($offer, ['porcentaje', 'fechaFin'])
            || !is_int($offer['porcentaje']) || $offer['porcentaje'] < 1 || $offer['porcentaje'] > 99
            || ($offer['fechaFin'] !== null && tmd_parts_utc_millis($offer['fechaFin']) === null)) return false;
    }
    return true;
}

/** All numeric clock values are UTC epoch milliseconds. Invalid responses never rejuvenate a snapshot. */
function tmd_parts_validate_snapshot($payload, $received, $now) {
    if (!tmd_parts_exact_fields($payload, ['generatedAt', 'items'])
        || !is_int($received) || !is_int($now) || $received <= 0 || $received > $now
        || !is_array($payload['items']) || !array_is_list($payload['items'])) return null;
    $origin = tmd_parts_utc_millis($payload['generatedAt']);
    if ($origin === null || $origin <= 0 || $origin > $received
        || $now >= min($origin, $received) + TMD_PARTS_MAX_AGE_MS) return null;
    $seen = [];
    $offers = [];
    foreach ($payload['items'] as $item) {
        if (!tmd_parts_item_valid($item) || isset($seen[$item['id']])) return null;
        $key = $item['sku'] . ':' . $item['condicion'];
        if (isset($offers[$key])) return null;
        $seen[$item['id']] = true;
        $offers[$key] = true;
    }
    return ['generatedAt' => $payload['generatedAt'], 'fetchedAt' => $received, 'items' => $payload['items']];
}

/** null means unavailable/stale, [] is a valid empty catalog. */
function tmd_parts_visible_items($snapshot, $now, $invalidation_version = 0) {
    if (!tmd_parts_exact_fields($snapshot, ['generatedAt', 'fetchedAt', 'items'])
        || !is_int($invalidation_version) || $invalidation_version < 0) return null;
    $valid = tmd_parts_validate_snapshot(['generatedAt' => $snapshot['generatedAt'], 'items' => $snapshot['items']],
        $snapshot['fetchedAt'], $now);
    if ($valid === null || tmd_parts_utc_millis($snapshot['generatedAt']) <= $invalidation_version) return null;
    $items = $valid['items'];
    foreach ($items as &$item) {
        if (!isset($item['promocion'])) continue;
        $end = $item['promocion']['fechaFin'];
        if (!$item['disponible'] || ($end !== null && tmd_parts_utc_millis($end) <= $now)) unset($item['promocion']);
    }
    unset($item);
    return $items;
}
