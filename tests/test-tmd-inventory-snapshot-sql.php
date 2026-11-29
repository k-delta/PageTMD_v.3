<?php
// Run against an isolated, disposable MySQL/MariaDB instance via Unix socket.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$socket = getenv('TMD_TEST_MYSQL_SOCKET');
if (! is_string($socket) || ! str_starts_with($socket, '/tmp/tmd-catalog-db.') || ! file_exists($socket)) {
    fwrite(STDERR, "An isolated TMD test database socket is required.\n");
    exit(1);
}
require __DIR__ . '/test-tmd-inventory-background-refresh.php';

class TmdInventorySqlTestWpdb {
    public $options = 'tmd_test_options';
    public $last_error = '';
    public $before_snapshot_commit = null;

    public function __construct(private PDO $pdo) {}
    public function prepare($sql, ...$args) {
        return [str_replace('%s', '?', $sql), $args];
    }
    public function get_var($prepared) {
        [$sql, $args] = $prepared;
        $statement = $this->pdo->prepare($sql);
        $statement->execute($args);
        $value = $statement->fetchColumn();
        return $value === false ? null : $value;
    }
    public function query($prepared) {
        if ($this->before_snapshot_commit !== null) {
            $callback = $this->before_snapshot_commit;
            $this->before_snapshot_commit = null;
            $callback();
        }
        [$sql, $args] = $prepared;
        $statement = $this->pdo->prepare($sql);
        $statement->execute($args);
        return $statement->rowCount();
    }
}

$pdo = new PDO('mysql:unix_socket=' . $socket . ';dbname=tmd_catalog_test;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
// The server and schema are disposable. A regular table is required because MySQL cannot self-join a temporary table.
$pdo->exec("CREATE TABLE tmd_test_options (
    option_id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
    option_name varchar(191) NOT NULL UNIQUE,
    option_value longtext NOT NULL,
    autoload varchar(20) NOT NULL DEFAULT 'no'
) ENGINE=InnoDB");
$wpdb = new TmdInventorySqlTestWpdb($pdo);
$put = function ($name, $value) use ($pdo) {
    $statement = $pdo->prepare('INSERT INTO tmd_test_options (option_name, option_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE option_value = ?');
    $serialized = (string) maybe_serialize($value);
    $statement->execute([$name, $serialized, $serialized]);
};
$now = time();
$lock = ['token'=>'worker-one','created_at'=>$now];
$put(TMD_INVENTORY_API_LOCK_KEY, $lock);
$old = ['items'=>[tmd_inventory_test_item('old')], 'generatedAt'=>gmdate('Y-m-d\TH:i:s\Z',$now-2),
    'fetchedAt'=>$now-2, 'source'=>'live'];
$new = ['items'=>[tmd_inventory_test_item('new')], 'generatedAt'=>gmdate('Y-m-d\TH:i:s\Z',$now-1),
    'fetchedAt'=>$now-1, 'source'=>'live'];
tmd_inventory_test_assert(tmd_inventory_commit_event_snapshot($old,$lock,[]), 'Real SQL bootstraps the snapshot under the owned lock.');
tmd_inventory_test_assert(tmd_inventory_read_event_snapshot() === $old, 'Real SQL preserves the exact serialized snapshot.');
tmd_inventory_test_assert(tmd_inventory_commit_event_snapshot($new,$lock,$old), 'Real SQL updates the prior snapshot atomically.');
tmd_inventory_test_assert(! tmd_inventory_commit_event_snapshot($old,$lock,$old), 'Stale prior snapshot cannot overwrite the latest state.');
tmd_inventory_test_assert(tmd_inventory_read_event_snapshot() === $new, 'Latest snapshot survives an outdated worker.');
$replacement = ['token'=>'worker-two','created_at'=>$now];
$wpdb->before_snapshot_commit = function () use ($put,$replacement) {
    $put(TMD_INVENTORY_API_LOCK_KEY,$replacement);
};
tmd_inventory_test_assert(! tmd_inventory_commit_event_snapshot($old,$lock,$new), 'A replaced lock owner cannot update the real SQL table.');
tmd_inventory_test_assert(tmd_inventory_read_event_snapshot() === $new, 'Lock replacement preserves the newest snapshot.');
tmd_inventory_test_assert(tmd_inventory_advance_invalidation($now*1000), 'Real SQL creates the invalidation watermark.');
tmd_inventory_test_assert(tmd_inventory_advance_invalidation(($now-5)*1000), 'Real SQL accepts an older event without reducing the watermark.');
tmd_inventory_test_assert(tmd_inventory_invalidation_version() === $now*1000, 'Watermark is monotonic.');
echo "OK: real SQL snapshot bootstrap, compare-and-set, lock fencing and watermark (" . $pdo->getAttribute(PDO::ATTR_SERVER_VERSION) . ")\n";
