<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/app.php';

$file = $argv[1] ?? '';
$targetConfig = $file !== '' && is_file($file) ? read_movieverse_env($file) : [];
if (!$targetConfig || empty($targetConfig['DB_HOST']) || empty($targetConfig['DB_USER'])
    || empty($targetConfig['DB_PASSWORD']) || empty($targetConfig['DB_NAME']) || empty($targetConfig['DB_PORT'])
    || ($targetConfig['DB_TLS'] ?? '') !== '1') {
    throw new RuntimeException('Supply a hosted DB environment file with TLS enabled.');
}
$source = db();
$target = connect_movieverse_db($targetConfig['DB_NAME'], $targetConfig);
if ((int) $target->query('SELECT COUNT(*) FROM movies')->fetch_row()[0] > 0) {
    throw new RuntimeException('The hosted movie catalog must be empty before the first seed.');
}
$tables = [
    'movies' => ['mov_id', 'mov_name', 'description', 'actor', 'actress', 'director', 'image', 'year', 'rating', 'duration', 'imdb', 'genre', 'language'],
    'movie_catalog_sources' => ['mov_id', 'imdb_id', 'imdb_votes', 'box_office_path', 'worldwide_gross_usd', 'worldwide_rank', 'snapshot_date'],
    'movie_release_sync' => ['mov_id', 'tmdb_id', 'imdb_id', 'release_date', 'synced_at'],
];
$source->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);
$target->begin_transaction();
try {
    $posters = [];
    foreach ($tables as $table => $columns) {
        $fields = implode(', ', array_map(static fn(string $name): string => "`$name`", $columns));
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $insert = $target->prepare("INSERT INTO $table ($fields) VALUES ($placeholders)");
        $count = 0;
        foreach ($source->query("SELECT $fields FROM $table")->fetch_all(MYSQLI_ASSOC) as $row) {
            $insert->execute(array_values($row));
            if ($table === 'movies' && preg_match('~^uploads/((?:[a-f0-9]{32}|[a-f0-9]{48})[.](jpg|png|webp))$~D', $row['image'], $match)) {
                $posters[$match[1]] = $match[2];
            }
            $count++;
        }
        echo "$table: $count rows prepared.\n";
    }
    $insert = $target->prepare('INSERT INTO movieverse_posters (filename, mime, data) VALUES (?, ?, ?)');
    $mimes = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    foreach ($posters as $name => $extension) {
        $path = __DIR__ . '/../uploads/' . $name;
        if (!is_file($path) || filesize($path) > 5 * 1024 * 1024
            || (new finfo(FILEINFO_MIME_TYPE))->file($path) !== $mimes[$extension] || !@getimagesize($path)) {
            throw new RuntimeException("Catalog poster is missing or invalid: $name");
        }
        $insert->execute([$name, $mimes[$extension], file_get_contents($path)]);
    }
    $target->commit();
    $source->commit();
    echo 'Hosted movie catalog seeded with ' . count($posters) . " uploaded posters.\n";
} catch (Throwable $error) {
    $target->rollback();
    $source->rollback();
    throw $error;
}
