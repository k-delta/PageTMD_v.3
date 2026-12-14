<?php
// Synthetic HTML fixture. Never load WordPress, production configuration or the network.
if (PHP_SAPI !== 'cli') exit(1);
define('TMD_INVENTORY_TEST_HELPERS_ONLY', true);
require dirname(__DIR__) . '/test-tmd-inventory-background-refresh.php';
require dirname(__DIR__,2) . '/wp-content/themes/blocksy-child/inc/tmd-parts-catalog.php';
require dirname(__DIR__,2) . '/wp-content/themes/blocksy-child/inc/tmd-parts-catalog-view.php';
parse_str($argv[1] ?? '', $_GET);
define('OBJECT','OBJECT');
if (!isset($_GET['disabled'])) {
    define('TMD_PARTS_REFRESH_ENABLED',true);
    define('TMD_PARTS_PUBLIC_ENABLED',true);
}
function get_page_by_path($path,$output,$type) {
    return isset($_GET['no_page']) ? null : (object)['post_status'=>'publish','post_parent'=>0];
}
function get_stylesheet_directory() { return dirname(__DIR__,2) . '/wp-content/themes/blocksy-child'; }
function get_stylesheet_directory_uri() { return home_url('/theme'); }
function is_user_logged_in() { return false; }
function sanitize_title($value) { return strtolower(preg_replace('/[^a-zA-Z0-9]+/','-',$value)); }
$now = tmd_parts_now_ms();
$items=[];
for ($i=1;$i<=14;$i++) {
    $item=['id'=>sprintf('part-%02d',$i),'nombre'=>sprintf('Sensor de prueba %02d',$i),'descripcion'=>'Datos sintéticos para validar la interfaz.',
        'sku'=>'RPSENSCUPRIN09N'.sprintf('%03d',$i===2?1:$i),'familia'=>'SENS','subtipo'=>'PR','categoria'=>'electricos-electronicos',
        'fabricante'=>'CU','fabricanteNombre'=>'CURTIS','familiaNombre'=>'Sensores','referenciaOEM'=>'OEMDEMO','condicion'=>$i===2?'usado':'nuevo','compatibilidad'=>['Modelo DEMO'],
        'atributosTecnicos'=>[['etiqueta'=>'Alimentación nominal','valor'=>'24 V'],['etiqueta'=>'Distancia de detección','valor'=>'12.5 mm']],
        'media'=>['imagenPrincipal'=>'https://example.test/photo.svg','alt'=>'Imagen sintética','galeria'=>[['url'=>'https://example.test/side.svg','alt'=>'Vista lateral sintética']]],
        'disponible'=>$i!==2];
    if ($i===1) $item['promocion']=['porcentaje'=>15,'fechaFin'=>null];
    $items[]=$item;
}
$snapshot=tmd_parts_validate_snapshot(['generatedAt'=>gmdate('Y-m-d\TH:i:s\Z',intdiv($now,1000)),'items'=>$items],$now,$now);
if (!$snapshot) exit(2);
$visible=['items'=>tmd_parts_visible_items($snapshot,$now),'sourceVersion'=>tmd_parts_utc_millis($snapshot['generatedAt']),'validUntil'=>$now+1800000-1000];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Prueba sintética de repuestos</title>
<link rel="stylesheet" href="/theme/assets/css/tmd-mega-menu.css">
<link rel="stylesheet" href="/theme/assets/css/tmd-mobile-menu.css">
<link rel="stylesheet" href="/theme/assets/css/tmd-inventory-api.css">
<link rel="stylesheet" href="/theme/assets/css/tmd-parts-catalog.css">
<style>body{margin:0;font:16px system-ui,sans-serif}*{box-sizing:border-box}button,input,select{font:inherit}</style>
</head><body><?php require get_stylesheet_directory() . '/template-parts/tmd-header.php'; ?>
<?php if (tmd_parts_public_enabled() && !isset($_GET['no_page'])) echo tmd_parts_page_html($visible,tmd_parts_query($_GET)); else echo '<main><h1>Catálogo no publicado</h1></main>'; ?>
<script src="/theme/assets/js/tmd-mega-menu.js"></script><script src="/theme/assets/js/tmd-parts-catalog.js"></script>
</body></html>
