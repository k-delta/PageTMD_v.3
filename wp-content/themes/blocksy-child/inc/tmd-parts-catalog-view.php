<?php
/** Server-rendered catalog and quotation context. No synchronous source requests. */
defined('ABSPATH') || exit;

function tmd_parts_categories() {
    return [
        'electricos-electronicos'=>'Eléctricos y electrónicos',
        'mecanicos-motrices'=>'Mecánicos y motrices',
        'hidraulicos-sellos-filtracion'=>'Hidráulicos, sellos y filtración',
        'ruedas-llantas'=>'Ruedas y llantas',
        'seguridad-accesorios'=>'Seguridad y accesorios',
    ];
}
function tmd_parts_conditions() {
    return ['nuevo'=>'Nuevo', 'usado'=>'Usado', 'reacondicionado'=>'Reacondicionado'];
}
function tmd_parts_query($input) {
    $read = static function ($key, $max) use ($input) {
        $value = $input[$key] ?? '';
        return is_string($value) && strlen($value) <= $max ? sanitize_text_field(wp_unslash($value)) : '';
    };
    $page = $read('pagina', 6);
    $family = $read('familia', 4);
    $category = $read('categoria', 50);
    $condition = $read('condicion', 20);
    $id = $read('ficha', 128);
    return [
        'q'=>$read('q', 160),
        'categoria'=>array_key_exists($category, tmd_parts_categories()) ? $category : '',
        'familia'=>preg_match('/^[A-Z0-9]{4}$/D', $family) ? $family : '',
        'condicion'=>array_key_exists($condition, tmd_parts_conditions()) ? $condition : '',
        'promocion'=>$read('promocion', 1) === '1' ? '1' : '',
        'pagina'=>preg_match('/^[1-9][0-9]{0,5}$/D', $page) ? (int)$page : 1,
        'ficha'=>preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $id) ? $id : '',
    ];
}
function tmd_parts_search_text($value) {
    $value = remove_accents($value);
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}
function tmd_parts_filter_items($items, $query) {
    $needle = tmd_parts_search_text($query['q']);
    $filtered = array_values(array_filter($items, static function ($item) use ($query, $needle) {
        if (($query['categoria'] && $item['categoria'] !== $query['categoria'])
            || ($query['familia'] && $item['familia'] !== $query['familia'])
            || ($query['condicion'] && $item['condicion'] !== $query['condicion'])
            || ($query['promocion'] && (!$item['disponible'] || !isset($item['promocion'])))) return false;
        if ($needle === '') return true;
        if (str_contains(tmd_parts_search_text(implode(' ', [
            $item['nombre'], $item['sku'], $item['referenciaOEM'], $item['fabricante'],
            $item['fabricanteNombre'] ?? '', $item['familia'], $item['familiaNombre'] ?? '',
            $item['descripcion'], ...$item['compatibilidad'],
        ])), $needle)) return true;
        // Match the SKU registry's separator-insensitive OEM identity, not arbitrary commercial text.
        $compact = static fn($value) => preg_replace('/[\s-]+/u', '', tmd_parts_search_text($value)) ?? '';
        $identity = $compact($needle);
        return $identity !== '' && (str_contains($compact($item['referenciaOEM']), $identity)
            || str_contains($compact($item['sku']), $identity));
    }));
    usort($filtered, static fn($a,$b) => strcmp(tmd_parts_search_text($a['nombre']), tmd_parts_search_text($b['nombre'])) ?: strcmp($a['id'], $b['id']));
    return $filtered;
}
function tmd_parts_find_item($items, $id) {
    if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $id)) return null;
    foreach ($items as $item) if ($item['id'] === $id) return $item;
    return null;
}
function tmd_parts_catalog_url($query = [], $overrides = []) {
    $args = array_filter(array_replace($query, $overrides), static fn($value) => $value !== '' && $value !== null && $value !== 1);
    return $args ? add_query_arg($args, home_url('/repuestos/')) : home_url('/repuestos/');
}
function tmd_parts_quote_url($item) {
    return add_query_arg(['tmd_repuesto'=>$item['id']], home_url('/nosotros/contacto/'));
}
function tmd_parts_render_select($name, $label, $options, $value) {
    echo '<label class="tmd-api-filter"><span>' . esc_html($label) . '</span><select name="' . esc_attr($name) . '"><option value="">Todos</option>';
    foreach ($options as $key=>$text) echo '<option value="' . esc_attr($key) . '"' . selected($value,$key,false) . '>' . esc_html($text) . '</option>';
    echo '</select></label>';
}
function tmd_parts_render_filters($items, $query) {
    $families = [];
    foreach ($items as $item) {
        $code = $item['familia'];
        $families[$code] = $item['familiaNombre'] ?? ($families[$code] ?? $code);
    }
    // Preserve a filter from a prior navigation even after that family disappears.
    if ($query['familia'] && !isset($families[$query['familia']])) $families[$query['familia']] = $query['familia'];
    ksort($families);
    echo '<form class="tmd-parts-filters tmd-api-filters" method="get" action="' . esc_url(home_url('/repuestos/')) . '">';
    echo '<label class="tmd-api-filter tmd-parts-search"><span>Buscar por referencia o compatibilidad</span><input name="q" maxlength="160" type="search" value="' . esc_attr($query['q']) . '" placeholder="Nombre, SKU, OEM o modelo"></label>';
    tmd_parts_render_select('categoria','Categoría',tmd_parts_categories(),$query['categoria']);
    tmd_parts_render_select('familia','Familia SKU',$families,$query['familia']);
    tmd_parts_render_select('condicion','Condición',tmd_parts_conditions(),$query['condicion']);
    tmd_parts_render_select('promocion','Promoción',['1'=>'En promoción'],$query['promocion']);
    echo '<div class="tmd-parts-filter-actions"><button type="submit">Buscar</button><a href="' . esc_url(home_url('/repuestos/')) . '">Limpiar filtros</a></div></form>';
}
function tmd_parts_render_promotion($item, $valid_until) {
    if (!$item['disponible'] || !isset($item['promocion'])) return;
    $expiry = $item['promocion']['fechaFin'];
    $until = $expiry === null ? $valid_until : min($valid_until, tmd_parts_utc_millis($expiry));
    if ($until <= tmd_parts_now_ms()) return;
    echo '<span class="tmd-api-promotion" data-parts-promotion-until="' . esc_attr((string)$until) . '">PROMOCIÓN ' . esc_html((string)$item['promocion']['porcentaje']) . '% OFF</span>';
}
function tmd_parts_render_specs($item) {
    $specs = ['SKU'=>$item['sku'], 'Referencia OEM'=>$item['referenciaOEM'],
        'Familia'=>$item['familiaNombre'] ?? $item['familia']];
    $specs[isset($item['fabricanteNombre']) ? 'Fabricante' : 'Fabricante (código)'] = $item['fabricanteNombre'] ?? $item['fabricante'];
    echo '<dl class="tmd-parts-specs">';
    foreach ($specs as $label=>$value) echo '<div><dt>' . esc_html($label) . '</dt><dd>' . esc_html($value) . '</dd></div>';
    echo '</dl>';
}
function tmd_parts_render_card($item, $query, $valid_until) {
    $detail = tmd_parts_catalog_url($query, ['ficha'=>$item['id']]);
    echo '<article class="tmd-parts-card tmd-api-card"><a class="tmd-parts-image" href="' . esc_url($detail) . '"><img loading="lazy" decoding="async" src="' . esc_url($item['media']['imagenPrincipal']) . '" alt="' . esc_attr($item['media']['alt']) . '"></a><div class="tmd-parts-card-body">';
    echo '<p class="tmd-parts-category">' . esc_html(tmd_parts_categories()[$item['categoria']]) . '</p><h3><a href="' . esc_url($detail) . '">' . esc_html($item['nombre']) . '</a></h3>';
    echo '<p class="tmd-parts-state">' . esc_html(tmd_parts_conditions()[$item['condicion']]) . ' · ' . esc_html($item['disponible'] ? 'Disponible para consulta' : 'Consultar disponibilidad') . '</p>';
    tmd_parts_render_promotion($item, $valid_until);
    tmd_parts_render_specs($item);
    echo '<div class="tmd-api-actions"><a class="is-primary" href="' . esc_url($detail) . '">Ver ficha</a><a href="' . esc_url(tmd_parts_quote_url($item)) . '">Cotizar</a></div></div></article>';
}
function tmd_parts_render_detail($item, $query, $valid_until) {
    echo '<article class="tmd-parts-detail"><a class="tmd-api-back" href="' . esc_url(tmd_parts_catalog_url($query,['ficha'=>''])) . '">Volver al catálogo</a><div class="tmd-parts-detail-grid"><div class="tmd-parts-detail-media">';
    echo '<img class="tmd-parts-main-photo" src="' . esc_url($item['media']['imagenPrincipal']) . '" alt="' . esc_attr($item['media']['alt']) . '">';
    if (!empty($item['media']['galeria'])) {
        echo '<div class="tmd-parts-gallery">';
        foreach ($item['media']['galeria'] as $image) echo '<img loading="lazy" decoding="async" src="' . esc_url($image['url']) . '" alt="' . esc_attr($image['alt']) . '">';
        echo '</div>';
    }
    echo '</div><div><p class="tmd-parts-category">' . esc_html(tmd_parts_categories()[$item['categoria']]) . '</p><h2>' . esc_html($item['nombre']) . '</h2>';
    echo '<p class="tmd-parts-state">' . esc_html(tmd_parts_conditions()[$item['condicion']]) . ' · ' . esc_html($item['disponible'] ? 'Disponible para consulta' : 'Consultar disponibilidad') . '</p>';
    tmd_parts_render_promotion($item,$valid_until);
    echo '<p>' . esc_html($item['descripcion']) . '</p>';
    tmd_parts_render_specs($item);
    if (!empty($item['atributosTecnicos'])) {
        echo '<h3>Especificaciones técnicas</h3><dl class="tmd-parts-specs">';
        foreach ($item['atributosTecnicos'] as $attribute) echo '<div><dt>' . esc_html($attribute['etiqueta']) . '</dt><dd>' . esc_html($attribute['valor']) . '</dd></div>';
        echo '</dl>';
    }
    if ($item['compatibilidad']) {
        echo '<h3>Compatibilidad verificada</h3><ul>';
        foreach ($item['compatibilidad'] as $value) echo '<li>' . esc_html($value) . '</li>';
        echo '</ul>';
    }
    echo '<a class="tmd-api-quote" href="' . esc_url(tmd_parts_quote_url($item)) . '">Cotizar</a></div></div></article>';
}
function tmd_parts_page_html($visible, $query) {
    ob_start();
    echo '<section class="tmd-parts-catalog"><header class="tmd-parts-heading"><h1>Repuestos para montacargas</h1><p>Consulta referencias, compatibilidad y disponibilidad comercial. Solicita una cotización del repuesto que necesitas.</p></header>';
    if ($visible === null || $visible['validUntil'] <= tmd_parts_now_ms()) {
        echo '<p class="tmd-api-message" role="status">El catálogo no está disponible temporalmente. Inténtalo de nuevo más tarde.</p></section>';
        return ob_get_clean();
    }
    $items = $visible['items'];
    $until = $visible['validUntil'];
    echo '<div data-parts-content data-parts-expires-at="' . esc_attr((string)$until) . '" data-parts-server-now="' . esc_attr((string)tmd_parts_now_ms()) . '" data-parts-promo-only="' . esc_attr($query['promocion'] ? '1' : '0') . '">';
    if ($query['ficha']) {
        $item = tmd_parts_find_item($items, $query['ficha']);
        if ($item === null) echo '<p class="tmd-api-message">Esta ficha no está publicada. <a href="' . esc_url(tmd_parts_catalog_url($query,['ficha'=>''])) . '">Volver al catálogo</a>.</p>';
        else tmd_parts_render_detail($item, $query, $until);
    } else {
        tmd_parts_render_filters($items,$query);
        $filtered = tmd_parts_filter_items($items,$query);
        $count = count($filtered);
        $pages = max(1,(int)ceil($count/12));
        $page = min($query['pagina'],$pages);
        $query['pagina'] = $page;
        echo '<p class="tmd-parts-count" role="status">' . esc_html((string)$count) . ' repuestos encontrados</p>';
        if (!$count) echo '<p class="tmd-api-message">' . esc_html($items ? 'No encontramos resultados con estos filtros.' : 'No hay repuestos publicados en este momento.') . '</p>';
        else {
            echo '<div class="tmd-api-grid">';
            foreach (array_slice($filtered,($page-1)*12,12) as $item) tmd_parts_render_card($item,$query,$until);
            echo '</div>';
            if ($pages > 1) {
                echo '<nav class="tmd-api-pagination" aria-label="Páginas del catálogo">';
                if ($page > 1) echo '<a href="' . esc_url(tmd_parts_catalog_url($query,['pagina'=>$page-1])) . '">Anterior</a>';
                echo '<span aria-current="page">Página ' . esc_html((string)$page) . ' de ' . esc_html((string)$pages) . '</span>';
                if ($page < $pages) echo '<a href="' . esc_url(tmd_parts_catalog_url($query,['pagina'=>$page+1])) . '">Siguiente</a>';
                echo '</nav>';
            }
        }
    }
    echo '</div><p class="tmd-api-message" data-parts-expired hidden role="status">La información del catálogo requiere actualización. <a href="' . esc_url(tmd_parts_catalog_url($query)) . '">Actualizar catálogo</a>.</p></section>';
    return ob_get_clean();
}

/** The real WordPress page must exist before its navigation is activated. */
function tmd_parts_menu_enabled() {
    if (!tmd_parts_public_enabled()) return false;
    $page = get_page_by_path('repuestos', OBJECT, 'page');
    return $page && $page->post_status === 'publish' && (int)$page->post_parent === 0;
}
function tmd_parts_quote_context($id) {
    if (!tmd_parts_public_enabled()) return null;
    $visible = tmd_parts_read_visible();
    return $visible === null ? null : tmd_parts_find_item($visible['items'], $id);
}
function tmd_parts_quote_label($item) {
    return $item['nombre'] . ' · ' . tmd_parts_conditions()[$item['condicion']] . ' · SKU ' . $item['sku'] . ' · Ficha ' . $item['id'];
}
function tmd_parts_nocache() {
    if (!is_page('repuestos') && !(is_page(57) && isset($_GET['tmd_repuesto']))) return;
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    do_action('litespeed_control_set_nocache', 'Parts catalog freshness');
    nocache_headers();
    header('Cache-Control: no-store, private, max-age=0, must-revalidate', true);
    if (is_page('repuestos') && !tmd_parts_public_enabled()) {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
    }
}
add_action('template_redirect', 'tmd_parts_nocache', 0);
add_filter('template_include', static function ($template) {
    return is_page('repuestos') && tmd_parts_public_enabled()
        ? get_stylesheet_directory() . '/page-repuestos.php' : $template;
});
add_action('wp_enqueue_scripts', static function () {
    if (!is_page('repuestos') || !tmd_parts_public_enabled()) return;
    foreach (['tmd-inventory-api','tmd-parts-catalog'] as $handle) {
        $relative = '/assets/css/' . $handle . '.css';
        wp_enqueue_style($handle, get_stylesheet_directory_uri() . $relative, [], filemtime(get_stylesheet_directory() . $relative));
    }
    $relative = '/assets/js/tmd-parts-catalog.js';
    wp_enqueue_script('tmd-parts-catalog', get_stylesheet_directory_uri() . $relative, [], filemtime(get_stylesheet_directory() . $relative), true);
});
add_filter('script_loader_tag', static function ($tag,$handle) {
    return $handle === 'tmd-parts-catalog' ? str_replace('<script ', '<script data-no-optimize="1" data-no-defer="1" ', $tag) : $tag;
},10,2);

/** Reuse the existing contact form and resolve the public commercial ID server-side. */
add_filter('wpcf7_form_tag', static function ($tag) {
    if (!is_page(57) || !$tag instanceof WPCF7_FormTag || !isset($_GET['tmd_repuesto'])
        || isset($_GET['equipo']) || isset($_GET['tmd_cotizacion_energia']) || isset($_GET['energia'])) return $tag;
    static $resolved = false, $item = null;
    if (!$resolved) {
        $resolved = true;
        $id = is_string($_GET['tmd_repuesto']) ? wp_unslash($_GET['tmd_repuesto']) : '';
        $item = tmd_parts_quote_context($id);
    }
    if ($item === null) return $tag;
    $label = tmd_parts_quote_label($item);
    $values = ['tmd_tipo_cotizacion'=>'Repuesto', 'tmd_cotizacion'=>$label,
        'tmd_url_origen'=>tmd_parts_catalog_url([],['ficha'=>$item['id']])];
    if (isset($values[$tag->name])) {
        $tag->values = [$values[$tag->name]];
        $tag->raw_values = $tag->values;
    } elseif ($tag->name === 'service') {
        $index = array_search('Repuestos', $tag->values, true);
        if ($index !== false) {
            $tag->options = array_values(array_filter($tag->options, static fn($option)=>!str_starts_with($option,'default:')));
            $tag->options[] = 'default:' . ($index+1);
        }
    } elseif ($tag->name === 'message') {
        $message = 'Hola, quiero cotizar el siguiente repuesto: ' . $label;
        $tag->options = array_values(array_filter($tag->options, static fn($option)=>!in_array($option,['placeholder','watermark'],true)));
        $tag->values = [$message];
        $tag->raw_values = [$message];
        $tag->content = $message;
    }
    return $tag;
},21);
