<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/app.php';
$name = env_value('DB_NAME', 'movieverse');
if (!preg_match('/^[a-zA-Z0-9_]+$/D', $name)) { throw new RuntimeException('Invalid database name.'); }
$server = connect_movieverse_db('');
$server->query("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
if (db()->query('SHOW TABLES')->num_rows !== 0) {
    throw new RuntimeException('Setup requires an empty database. Use scripts/migrate.php for an existing installation.');
}
foreach (['user_details', 'admin_details', 'movies'] as $table) {
    $definition = file_get_contents(__DIR__ . '/../DataBase/' . $table . '.sql');
    if ($table === 'movies' && in_array('--empty-catalog', $argv, true)) {
        $definition = preg_replace('/^INSERT INTO `movies`.*?(?=^--)/ms', '', $definition);
    }
    db()->multi_query($definition);
    do {
        if ($result = db()->store_result()) { $result->free(); }
    } while (db()->more_results() && db()->next_result());
}
require __DIR__ . '/migrate.php';
echo "Fresh database initialized without seeded accounts. Create an administrator with scripts/admin.php.\n";
