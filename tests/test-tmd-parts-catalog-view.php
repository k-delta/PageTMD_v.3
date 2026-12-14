<?php
if (PHP_SAPI !== 'cli') exit(1);
define('TMD_INVENTORY_TEST_HELPERS_ONLY', true);
require __DIR__ . '/test-tmd-inventory-background-refresh.php';
require __DIR__ . '/../wp-content/themes/blocksy-child/inc/tmd-parts-catalog.php';
require __DIR__ . '/../wp-content/themes/blocksy-child/inc/tmd-parts-catalog-view.php';
function check($ok,$message) { tmd_inventory_test_assert($ok,$message); }
function fixture($id,$name,$condition='nuevo',$available=true) {
    $item=['id'=>$id,'nombre'=>$name,'descripcion'=>'Descripción de prueba <script>alert(1)</script>',
        'sku'=>'RPSENSCUPRIN09N001','familia'=>'SENS','subtipo'=>'PR','categoria'=>'electricos-electronicos',
        'fabricante'=>'CU','referenciaOEM'=>'OEM-900','condicion'=>$condition,'compatibilidad'=>['Modelo DEMO'],
        'media'=>['imagenPrincipal'=>'https://example.test/part.jpg','alt'=>'Foto "sensor"','galeria'=>[
            ['url'=>'https://example.test/lateral.jpg','alt'=>'Lateral']]],
        'disponible'=>$available];
    if ($available) $item['promocion']=['porcentaje'=>15,'fechaFin'=>null];
    return $item;
}
$now=tmd_parts_now_ms();
$items=[fixture('part-a','Sensor <A>'),fixture('part-b','Sensor usado','usado',false)];
$items[1]['referenciaOEM'] = 'OEM900';
$items[1]['fabricanteNombre'] = 'CURTIS';
$items[1]['familiaNombre'] = 'Sensores';
$items[1]['atributosTecnicos'] = [['etiqueta'=>'Alimentación nominal','valor'=>'24 V'],['etiqueta'=>'Medida','valor'=>'<x> 12 mm']];
$visible=['items'=>$items,'sourceVersion'=>$now-500,'validUntil'=>$now+50000];
$q=tmd_parts_query(['q'=>'OEM-900','condicion'=>'usado','categoria'=>'electricos-electronicos','pagina'=>'2','promocion'=>'0']);
check((tmd_parts_filter_items($items,$q)[0]['id'] ?? null)==='part-b','Search SKU/OEM, category and condition');
check(count(tmd_parts_filter_items($items,tmd_parts_query(['q'=>'Modelo DEMO'])))===2,'Search compatibility');
check(count(tmd_parts_filter_items($items,tmd_parts_query(['q'=>'OEM 900'])))===2,'OEM separator equivalence');
check(count(tmd_parts_filter_items($items,tmd_parts_query(['q'=>'curtis'])))===1,'Search canonical manufacturer name');
check(count(tmd_parts_filter_items($items,tmd_parts_query(['q'=>'sensores'])))===1,'Search canonical family name');
check(count(tmd_parts_filter_items($items,tmd_parts_query(['q'=>'---'])))===0,'Empty normalized identity is not a wildcard');
check(count(tmd_parts_filter_items($items,tmd_parts_query(['q'=>'Sen-sor usado'])))===0,'Do not normalize ordinary search text as an identifier');
check(count(tmd_parts_filter_items($items,tmd_parts_query(['promocion'=>'1'])))===1,'Only active offers pass promotion filter');
check(tmd_parts_query(['pagina'=>'999999999999999999','q'=>['bad'],'categoria'=>'bad'])['pagina']===1,'Malformed query safely defaults');
$html=tmd_parts_page_html($visible,tmd_parts_query([]));
check(str_contains($html,'CURTIS') && str_contains($html,'Sensores') && str_contains($html,'Fabricante (código)'), 'Readable labels and legacy fallback');
check(str_contains($html,'Sensor &lt;A&gt;') && !str_contains($html,'<script>alert(1)</script>'),'Escape public text');
check(str_contains($html,'Consultar disponibilidad') && str_contains($html,'tmd_repuesto=part-b'),'Unavailable remains quotable');
check(substr_count($html,'15% OFF')===1,'Only available offer displayed');
check(str_contains($html,'data-parts-expires-at') && !str_contains($html,'application/json'),'Expiry bound without hydration');
$detail=tmd_parts_page_html($visible,tmd_parts_query(['ficha'=>'part-b','condicion'=>'usado','pagina'=>'2']));
check(str_contains($detail,'tmd_repuesto=part-b') && str_contains($detail,'condicion=usado') && str_contains($detail,'pagina=2'),'Detail identity and back filters');
check(str_contains($detail,'Alimentación nominal') && str_contains($detail,'24 V') && str_contains($detail,'&lt;x&gt; 12 mm'), 'Render bounded technical attributes safely in detail');
check(str_contains($detail,'lateral.jpg') && str_contains($detail,'Modelo DEMO') && !str_contains($detail,'15% OFF'),'Gallery, compatibility and no unavailable discount');
check(str_contains(tmd_parts_page_html($visible,tmd_parts_query(['ficha'=>'withdrawn'])),'no está publicada'),'Known absent detail cannot use fallback');
check(str_contains(tmd_parts_page_html(null,tmd_parts_query([])),'temporalmente'),'Unavailable differs from empty');
check(str_contains(tmd_parts_page_html(['items'=>[],'sourceVersion'=>$now,'validUntil'=>$now+50000],tmd_parts_query([])),'No hay repuestos publicados'),'Valid empty catalog');
check(tmd_parts_find_item($items,'part-b')['condicion']==='usado' && tmd_parts_find_item($items,'missing')===null,'Exact commercial identity, never SKU fallback');
echo "OK: parts filters, detail, availability, expiry markup, safe rendering and quote identity\n";
