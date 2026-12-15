#!/usr/bin/env bash
# Disposable WordPress core + MariaDB; never load a site backup or production configuration.
set -euo pipefail
repo="$(cd "$(dirname "$0")/.." && pwd)"
archive="${TMD_TEST_WP_ARCHIVE:?Supply a trusted local WordPress release tar.gz}"
inventory="$(cd "${TMD_TEST_INVENTARIO_ROOT:?Supply the local Inventario checkout}" && pwd)"
test -f "$archive"
test -f "$inventory/node_modules/playwright/index.mjs"
case "$(docker context inspect "$(docker context show)" --format '{{.Endpoints.docker.Host}}')" in
  unix://*) ;;
  *) echo 'Local Docker socket required' >&2; exit 1;;
esac
root=$(mktemp -d /tmp/tmd-catalog-wp.XXXXXX)
name="tmd-catalog-acceptance-$(basename "$root" | tr '[:upper:].' '[:lower:]-')"
db_started=false
web_pid=''
cleanup() {
  if [ -n "$web_pid" ]; then kill "$web_pid" 2>/dev/null || true; wait "$web_pid" 2>/dev/null || true; fi
  if [ "$db_started" = true ]; then docker rm -f -v "$name" >/dev/null 2>&1 || true; fi
  rm -rf "$root"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
tar -xzf "$archive" -C "$root"
test -f "$root/wordpress/wp-includes/version.php"
export MARIADB_ROOT_PASSWORD=$(openssl rand -hex 24)
export TMD_LOCAL_WEBHOOK_SECRET=$(openssl rand -hex 32)
webport=$(python3 - <<'PORT'
import socket
with socket.socket() as s:
    s.bind(('127.0.0.1', 0))
    print(s.getsockname()[1])
PORT
)
docker run --pull never --rm -d --name "$name" -p 127.0.0.1::3306   -e MARIADB_ROOT_PASSWORD -e MARIADB_DATABASE=tmd_catalog_test mariadb:11.4 >/dev/null
db_started=true
export TMD_LOCAL_DB_PORT=$(docker port "$name" 3306/tcp | sed 's/.*://')
export TMD_LOCAL_WP_URL="http://127.0.0.1:$webport"
export TMD_LOCAL_FIXTURE_ROOT="$root"
python3 - <<'BOOTSTRAP'
from pathlib import Path
import json, os
root = Path(os.environ['TMD_LOCAL_FIXTURE_ROOT'])
r = root / 'wordpress'
theme = r / 'wp-content/themes/tmd-acceptance'
(theme / 'assets/css').mkdir(parents=True)
(theme / 'assets/js').mkdir(parents=True)
config = {
    'DB_NAME': 'tmd_catalog_test', 'DB_USER': 'root',
    'DB_PASSWORD': os.environ['MARIADB_ROOT_PASSWORD'], 'DB_HOST': '127.0.0.1:' + os.environ['TMD_LOCAL_DB_PORT'],
    'DB_CHARSET': 'utf8mb4', 'DB_COLLATE': '', 'WP_HOME': os.environ['TMD_LOCAL_WP_URL'],
    'WP_SITEURL': os.environ['TMD_LOCAL_WP_URL'], 'TMD_INVENTORY_WEBHOOK_SECRET': os.environ['TMD_LOCAL_WEBHOOK_SECRET'],
    'TMD_LOCAL_SOURCE_FILE': str(root / 'source.json')
}
s = "<?php\nif (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');\n"
s += ''.join('define(' + repr(k) + ', ' + repr(v) + ');\n' for k, v in config.items())
s += """define('WP_HTTP_BLOCK_EXTERNAL', true);
define('DISABLE_WP_CRON', true);
define('AUTOMATIC_UPDATER_DISABLED', true);
define('WP_AUTO_UPDATE_CORE', false);
define('DISALLOW_FILE_MODS', true);
define('WP_DEBUG', true);
define('WP_DEBUG_DISPLAY', false);
define('TMD_INVENTORY_EVENT_REFRESH_ENABLED', !file_exists(dirname(ABSPATH) . '/refresh-disabled'));
$table_prefix = 'tmd_fixture_';
require_once ABSPATH . 'wp-settings.php';
"""
(r / 'wp-config.php').write_text(s)
(r / 'wp-config.php').chmod(0o600)
(theme / 'style.css').write_text('/*\nTheme Name: TMD Catalog Acceptance Fixture\nVersion: 1.0\n*/\n')
(theme / 'index.php').write_text("""<!DOCTYPE html><html <?php language_attributes(); ?>><head>
<meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?></head><body><main style="max-width:1180px;margin:auto;padding:16px">
<?php while (have_posts()) { the_post(); the_content(); } ?>
</main><?php wp_footer(); ?></body></html>
""")
(theme / 'functions.php').write_text("""<?php
require __DIR__ . '/tmd-inventory-api.php';
// The source is synthetic. All other external HTTP is denied.
add_filter('pre_http_request', static function ($pre, $args, $url) {
    if ($url !== TMD_INVENTORY_API_URL) {
        return new WP_Error('fixture_external_blocked', 'External request blocked');
    }
    $source = json_decode((string) file_get_contents(TMD_LOCAL_SOURCE_FILE), true);
    if (!is_array($source) || ($source['fail'] ?? false)) {
        return new WP_Error('fixture_source_unavailable', 'Synthetic source unavailable');
    }
    return ['headers' => [], 'body' => json_encode($source), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => []];
}, 1, 3);
""")
(root / 'install.php').write_text("""<?php
define('WP_INSTALLING', true);
require __DIR__ . '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
wp_install('Synthetic TMD catalog', 'fixture-admin', 'fixture@example.test', false, '', bin2hex(random_bytes(24)));
switch_theme('tmd-acceptance');
update_option('blog_public', 0);
update_option('permalink_structure', '/%postname%/');
foreach ([49 => ['equipos', '<!-- wp:group {"className":"tmd-catalog-heading-row"} --><div class="wp-block-group tmd-catalog-heading-row"><h2>Equipos disponibles</h2></div><!-- /wp:group -->[tmd_equipment_filters][tmd_equipment_grid]'], 63 => ['energia', '<!-- wp:group {"className":"tmde-heading-row"} --><div class="wp-block-group tmde-heading-row"><h2>Baterías disponibles</h2></div><!-- /wp:group -->[tmd_energy_filters][tmd_energy_grid]']] as $id => $page) {
    $actual = wp_insert_post(['import_id'=>$id, 'post_title'=>$page[0], 'post_name'=>$page[0], 'post_status'=>'publish', 'post_type'=>'page', 'post_content'=>$page[1]], true);
    if ($actual !== $id) throw new RuntimeException('Fixture page not installed');
}
flush_rewrite_rules(false);
echo "WordPress fixtures installed\n";
""")
(r / 'router.php').write_text("""<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file(__DIR__ . $path)) return false;
require __DIR__ . '/index.php';
""")
(root / 'source.json').write_text(json.dumps({'ok': True, 'count': 0, 'items': [], 'generatedAt': ''}))
(root / 'browser.env.json').write_text(json.dumps({'url': config['WP_HOME'], 'secret': config['TMD_INVENTORY_WEBHOOK_SECRET'], 'source': config['TMD_LOCAL_SOURCE_FILE']}))
(root / 'browser.env.json').chmod(0o600)
BOOTSTRAP
theme="$root/wordpress/wp-content/themes/tmd-acceptance"
cp "$repo/wp-content/themes/blocksy-child/inc/tmd-inventory-api.php" "$theme/"
cp "$repo/wp-content/themes/blocksy-child/assets/css/tmd-inventory-api.css" "$theme/assets/css/"
cp "$repo/wp-content/themes/blocksy-child/assets/js/tmd-inventory-api.js" "$theme/assets/js/"
ready=false
for i in $(seq 1 60); do
  if php -r 'try {new PDO("mysql:host=127.0.0.1;port=".getenv("TMD_LOCAL_DB_PORT").";dbname=tmd_catalog_test", "root", getenv("MARIADB_ROOT_PASSWORD"), [PDO::ATTR_TIMEOUT=>1]); exit(0);} catch (Throwable $e){exit(1);}' 2>/dev/null; then ready=true; break; fi
  sleep 1
done
test "$ready" = true
php "$root/install.php"
grep -E '^\$wp_version[[:space:]]*=' "$root/wordpress/wp-includes/version.php"
php -r '$pdo=new PDO("mysql:host=127.0.0.1;port=".getenv("TMD_LOCAL_DB_PORT").";dbname=tmd_catalog_test","root",getenv("MARIADB_ROOT_PASSWORD")); echo $pdo->getAttribute(PDO::ATTR_SERVER_VERSION),PHP_EOL;'
cd "$root/wordpress"
php -S "127.0.0.1:$webport" router.php >"$root/web.log" 2>&1 &
web_pid=$!
ready=false
for i in $(seq 1 30); do
  if curl -q --fail --silent --max-time 2 "$TMD_LOCAL_WP_URL/equipos/" -o /dev/null; then ready=true; break; fi
  sleep 1
done
test "$ready" = true
cd "$inventory"
TMD_TEST_WP_FIXTURE="$root/browser.env.json" TMD_TEST_INVENTARIO_ROOT="$inventory"   node --import tsx "$repo/tests/test-tmd-inventory-wordpress-local.mjs"
