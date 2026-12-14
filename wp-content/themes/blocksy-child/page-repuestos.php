<?php
/** Catalog page, independent of WooCommerce and historical content. */
defined('ABSPATH') || exit;
if (!tmd_parts_public_enabled()) {
    status_header(404);
    require get_404_template();
    return;
}
require_once get_stylesheet_directory() . '/inc/tmd-brand-consistency.php';
tmd_use_brand_consistency();
get_header();
echo tmd_parts_page_html(tmd_parts_read_visible(), tmd_parts_query($_GET));
get_footer();
