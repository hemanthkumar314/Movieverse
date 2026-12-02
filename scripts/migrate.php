<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/app.php';
// Check before DDL: an existing installation must resolve duplicate identities.
foreach (['user_details', 'admin_details'] as $table) {
    foreach (['name', 'email'] as $field) {
        if (sql("SELECT $field FROM $table GROUP BY $field HAVING COUNT(*) > 1 LIMIT 1")->get_result()->num_rows) {
            throw new RuntimeException("Resolve duplicate $field values in $table before migrating.");
        }
    }
}
sql('CREATE TABLE IF NOT EXISTS schema_migrations (version varchar(100) PRIMARY KEY, applied_at timestamp DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
foreach (['001_security_and_ratings', '002_movie_reviews_and_catalog_repair', '003_movie_catalog_sources', '004_movie_release_sync', '005_hosted_storage'] as $version) {
    if (sql('SELECT version FROM schema_migrations WHERE version = ?', 's', [$version])->get_result()->num_rows) {
        continue;
    }
    $migration = file_get_contents(__DIR__ . '/../DataBase/migrations/' . $version . '.sql');
    if ($migration === false) { throw new RuntimeException("Migration file is missing: $version"); }
    foreach (explode(';', $migration) as $statement) {
        $statement = trim($statement);
        if ($statement === '') { continue; }
        // DDL commits implicitly. Checking each index/table allows safe retries.
        if (preg_match('/^ALTER TABLE (\w+) ADD UNIQUE KEY (\w+)/', $statement, $match)) {
            $exists = sql('SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
                'ss', [$match[1], $match[2]])->get_result()->num_rows;
            if ($exists) { continue; }
        }
        sql(str_replace('CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', $statement));
    }
    sql('INSERT INTO schema_migrations (version) VALUES (?)', 's', [$version]);
}
// Published plaintext seed credentials must not become valid deployment logins.
$admins = sql('SELECT admin_id, password FROM admin_details')->get_result();
$disabled = 0;
while ($admin = $admins->fetch_assoc()) {
    if (password_get_info($admin['password'])['algoName'] === 'unknown') {
        sql('UPDATE admin_details SET password = ? WHERE admin_id = ?', 'si',
            [password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), (int) $admin['admin_id']]);
        $disabled++;
    }
}
echo "Migrations complete. Legacy plaintext administrator passwords invalidated: $disabled.\n";
