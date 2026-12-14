<?php
function is_page($page = ''): bool { return $page === ($GLOBALS['contact_rail_page'] ?? null); }
function home_url(string $path): string { return 'https://example.test' . $path; }
function esc_url(string $url): string { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }

ob_start();
require dirname(__DIR__) . '/wp-content/themes/blocksy-child/template-parts/tmd-contact-rail.php';
$html = (string) ob_get_clean();
$css = file_get_contents(dirname(__DIR__) . '/wp-content/themes/blocksy-child/assets/css/tmd-contact-rail.css');
preg_match_all('/<a\b([^>]*)>/s', $html, $anchor_matches);
$floating_button_attributes = '';
foreach ($anchor_matches[1] as $attributes) {
    if (
        preg_match('/(?:^|\s)class="([^"]*)"/', $attributes, $class_match)
        && in_array('tmd-whatsapp-float', preg_split('/\s+/', trim($class_match[1])), true)
    ) {
        $floating_button_attributes = $attributes;
        break;
    }
}

function contact_rail_assert(bool $condition, string $message): void
{
    if (! $condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

function contact_rail_has_attribute(string $attributes, string $name, string $value): bool
{
    $pattern = '/(?:^|\s)' . preg_quote($name, '/') . '="' . preg_quote($value, '/') . '"/';

    return 1 === preg_match($pattern, $attributes);
}

contact_rail_assert(
    '' !== $floating_button_attributes
        && contact_rail_has_attribute($floating_button_attributes, 'href', 'https://wa.me/573168770708')
        && contact_rail_has_attribute($floating_button_attributes, 'aria-label', 'Contactar por WhatsApp')
        && contact_rail_has_attribute($floating_button_attributes, 'target', '_blank')
        && contact_rail_has_attribute($floating_button_attributes, 'rel', 'noopener noreferrer'),
    'El acceso flotante global redirige al WhatsApp solicitado y conserva su nombre accesible.'
);
contact_rail_assert(
    is_string($css)
        && false !== strpos($css, '.tmd-whatsapp-float {')
        && false !== strpos($css, 'position: fixed;')
        && false !== strpos($css, 'right: 24px;')
        && false !== strpos($css, 'bottom: 24px;')
        && false !== strpos($css, 'background: #25d366;'),
    'El botón usa estilos globales y permanece disponible también en móvil.'
);
foreach ([
    'baterias-para-montacargas' => ['battery_interest', 'duration', ['', 'Compra de baterías', 'Alquiler de baterías']],
    'alquiler-montacargas-electricos' => ['duration', 'battery_interest', ['', 'Mínimo 15 días', '1 mes', '3 meses', '6 meses', '1 año', 'Más de 1 año']],
] as $page => [$field, $other_field, $expected_options]) {
    $GLOBALS['contact_rail_page'] = $page;
    ob_start();
    require dirname(__DIR__) . '/wp-content/themes/blocksy-child/template-parts/tmd-contact-rail.php';
    $page_html = (string) ob_get_clean();
    preg_match('/<select name="' . $field . '">(.*?)<\/select>/s', $page_html, $select);
    preg_match_all('/<option value="([^"]*)">/', $select[1] ?? '', $options);
    contact_rail_assert(
        $expected_options === $options[1] && false === strpos($page_html, 'name="' . $other_field . '"'),
        'El modal muestra el selector opcional correspondiente en ' . $page . '.'
    );
    preg_match('/<input\b([^>]*\bname="battery_specs"[^>]*)>/', $page_html, $battery_specs);
    if ('baterias-para-montacargas' === $page) {
        contact_rail_assert(
            isset($battery_specs[1])
                && contact_rail_has_attribute($battery_specs[1], 'type', 'text')
                && ! preg_match('/\brequired\b/', $battery_specs[1])
                && false !== strpos($page_html, 'Voltaje y capacidad de la batería actual'),
            'El modal de baterías solicita el voltaje y la capacidad como dato opcional.'
        );
    } else {
        contact_rail_assert([] === $battery_specs, 'El modal de alquiler no solicita datos de la batería.');
    }
}
fwrite(STDOUT, "OK: botón flotante y modal de WhatsApp global.\n");
