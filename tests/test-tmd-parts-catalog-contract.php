<?php
if (PHP_SAPI !== 'cli') exit(1);
define('ABSPATH', __DIR__);
$path = __DIR__ . '/../wp-content/themes/blocksy-child/inc/tmd-parts-catalog-contract.php';
if (!is_file($path)) { fwrite(STDERR, "RED: falta el contrato de repuestos\n"); exit(1); }
require $path;
function parts_assert($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
$now = strtotime('2026-11-29T19:00:00Z') * 1000;
$item = [
    'id' => 'part-1', 'nombre' => 'Sensor', 'descripcion' => 'Sensor de prueba',
    'sku' => 'RPSENSCUPRIN09N001', 'familia' => 'SENS', 'subtipo' => 'PR', 'categoria' => 'electricos-electronicos',
    'fabricante' => 'CU', 'referenciaOEM' => 'TESTREF', 'condicion' => 'nuevo',
    'compatibilidad' => ['Modelo DEMO'], 'media' => ['imagenPrincipal' => 'https://example.test/sensor.webp', 'alt' => 'Sensor'],
    'disponible' => true, 'promocion' => ['porcentaje' => 15, 'fechaFin' => null],
];
$payload = ['generatedAt' => gmdate('Y-m-d\\TH:i:s\\Z', intdiv($now, 1000)), 'items' => [$item]];
$snapshot = tmd_parts_validate_snapshot($payload, $now, $now);
parts_assert($snapshot !== null && count($snapshot['items']) === 1, 'Valid snapshot accepted.');
parts_assert(tmd_parts_visible_items($snapshot, $now)[0]['promocion']['porcentaje'] === 15, 'Fresh offer visible.');
parts_assert(tmd_parts_visible_items($snapshot, $now + 1800000) === null, 'At 30 minutes all stale listings hidden.');
$unavailable = $payload;
$unavailable['items'][0]['disponible'] = false;
$visible = tmd_parts_visible_items(tmd_parts_validate_snapshot($unavailable, $now, $now), $now);
parts_assert($visible[0]['disponible'] === false && !isset($visible[0]['promocion']), 'Unavailable remains visible without discount.');
$expired = $payload;
$expired['items'][0]['promocion']['fechaFin'] = gmdate('Y-m-d\\TH:i:s\\Z', intdiv($now, 1000));
parts_assert(!isset(tmd_parts_visible_items(tmd_parts_validate_snapshot($expired, $now, $now), $now)[0]['promocion']), 'Exclusive expiry.');
$invalid = $payload;
$invalid['items'][0]['precio'] = 100;
parts_assert(tmd_parts_validate_snapshot($invalid, $now, $now) === null, 'Reject private unexpected fields.');
$duplicate = $payload;
$duplicate['items'][] = $item;
parts_assert(tmd_parts_validate_snapshot($duplicate, $now, $now) === null, 'Reject duplicate IDs.');
$empty = $payload;
$empty['items'] = [];
parts_assert(tmd_parts_visible_items(tmd_parts_validate_snapshot($empty, $now, $now), $now) === [], 'Legitimate empty result.');
parts_assert(tmd_parts_validate_snapshot($payload, $now - 1, $now) === null, 'Reject generated time after receipt.');
parts_assert(tmd_parts_visible_items($snapshot, $now, $now) === null, 'Known invalidation prevents old fallback.');
$fraction = $payload;
$fraction['generatedAt'] = '2026-11-29T19:00:00.123Z';
parts_assert(tmd_parts_validate_snapshot($fraction, $now + 124, $now + 124) !== null, 'Accept a real millisecond timestamp.');
parts_assert(tmd_parts_validate_snapshot($fraction, $now + 122, $now + 124) === null, 'Reject source time after receipt even within a second.');
$variants = $payload;
$used = $item;
$used['id'] = 'part-2';
$used['condicion'] = 'usado';
$variants['items'][] = $used;
parts_assert(tmd_parts_validate_snapshot($variants, $now, $now) !== null, 'Distinct conditions can share the SKU.');
$variants['items'][1]['condicion'] = 'nuevo';
parts_assert(tmd_parts_validate_snapshot($variants, $now, $now) === null, 'Duplicate SKU and condition rejected.');
$gallery = $payload;
$gallery['items'][0]['media']['galeria'] = [['url' => 'https://example.test/lateral.jpg', 'alt' => 'Lateral']];
parts_assert(tmd_parts_validate_snapshot($gallery, $now, $now) !== null, 'Accept bounded gallery.');
$invalidGallery = $gallery;
$invalidGallery['items'][0]['media']['galeria'][0]['actorUid'] = 'private';
parts_assert(tmd_parts_validate_snapshot($invalidGallery, $now, $now) === null, 'Reject private gallery fields.');
$invalidGallery = $gallery;
$invalidGallery['items'][0]['media']['galeria'][] = $invalidGallery['items'][0]['media']['galeria'][0];
parts_assert(tmd_parts_validate_snapshot($invalidGallery, $now, $now) === null, 'Reject duplicated gallery images.');
$invalidGallery = $gallery;
$invalidGallery['items'][0]['media']['galeria'][0]['url'] = $item['media']['imagenPrincipal'];
parts_assert(tmd_parts_validate_snapshot($invalidGallery, $now, $now) === null, 'Reject primary repeated in gallery.');
$withAttributes = $payload;
$withAttributes['items'][0]['atributosTecnicos'] = [
    ['etiqueta'=>'Alimentación nominal','valor'=>'24 V'],
    ['etiqueta'=>'Distancia de detección','valor'=>'12.5 mm'],
];
parts_assert(tmd_parts_validate_snapshot($withAttributes, $now, $now) !== null, 'Accept additive, bounded technical attributes.');
foreach ([
    [['etiqueta'=>'Voltaje','valor'=>'24 V','actorUid'=>'private']],
    [['etiqueta'=>'Voltaje','valor'=>'24 V'],['etiqueta'=>'Voltaje','valor'=>'48 V']],
    [['etiqueta'=>'Voltaje','valor'=>24]],
    [['etiqueta'=>'Voltaje','valor'=>str_repeat('x',161)]],
    ['Voltaje'=>'24 V'],
] as $badAttributes) {
    $invalid = $withAttributes;
    $invalid['items'][0]['atributosTecnicos'] = $badAttributes;
    parts_assert(tmd_parts_validate_snapshot($invalid, $now, $now) === null, 'Reject malformed technical attributes.');
}
$readable = $payload;
$readable['items'][0]['fabricanteNombre'] = 'CURTIS';
$readable['items'][0]['familiaNombre'] = 'Sensores';
parts_assert(tmd_parts_validate_snapshot($readable, $now, $now) !== null, 'Accept optional canonical display labels.');
foreach (['fabricanteNombre', 'familiaNombre'] as $field) {
    foreach (['', 12, str_repeat('a',161), "invalid\nlabel"] as $badLabel) {
        $invalid = $readable;
        $invalid['items'][0][$field] = $badLabel;
        parts_assert(tmd_parts_validate_snapshot($invalid, $now, $now) === null, 'Reject invalid display label.');
    }
}
echo "OK: contrato público de repuestos, frescura y retirada\n";
