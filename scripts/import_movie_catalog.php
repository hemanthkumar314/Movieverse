<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/app.php';

if ($argc < 2 || $argc > 3 || ($argc === 3 && $argv[2] !== '--apply') || !is_file($argv[1])) {
    fwrite(STDERR, "Usage: php scripts/import_movie_catalog.php SNAPSHOT.json [--apply]\n");
    exit(2);
}
$snapshot = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$asOf = $snapshot['snapshot_date'] ?? '';
$releaseYear = $snapshot['release_year'] ?? null;
$films = $snapshot['films'] ?? [];
$date = is_string($asOf) ? DateTimeImmutable::createFromFormat('!Y-m-d', $asOf) : false;
if (!$date || $date->format('Y-m-d') !== $asOf || !is_int($releaseYear) || $releaseYear < 1888
    || $releaseYear > (int) $date->format('Y') || !is_array($films) || $films === []) {
    throw new InvalidArgumentException('Snapshot needs a valid date, release year and list of films.');
}

foreach ($films as $film) {
    if (!is_array($film)) {
        throw new InvalidArgumentException('Each film must be an object.');
    }
    foreach (['title' => 100, 'genre' => 35, 'director' => 100] as $field => $limit) {
        $value = $film[$field] ?? null;
        if (!is_string($value) || mb_strlen($value) > $limit || ($field === 'title' && trim($value) === '')) {
            throw new InvalidArgumentException("Invalid film field: $field.");
        }
    }
    if (!preg_match('~^tt[0-9]{7,15}$~D', $film['imdb_id'] ?? '')
        || !preg_match('~^/(?:releasegroup/gr|title/tt)[0-9]+/$~D', $film['mojo_path'] ?? '')
        || !is_int($film['imdb_votes'] ?? null) || $film['imdb_votes'] < 1 || $film['imdb_votes'] > 4294967295
        || !is_numeric($film['imdb_score'] ?? null) || $film['imdb_score'] < 1 || $film['imdb_score'] > 10
        || !is_int($film['gross_usd'] ?? null) || $film['gross_usd'] < 1
        || !is_int($film['rank'] ?? null) || $film['rank'] < 1 || $film['rank'] > 65535
        || !is_int($film['runtime'] ?? null) || $film['runtime'] < 0 || $film['runtime'] > 1440) {
        throw new InvalidArgumentException('Invalid rating, runtime or box-office source data for ' . $film['title'] . '.');
    }
}

$apply = $argc === 3;
$lock = 'movie-catalog-' . substr(hash('sha256', env_value('DB_NAME', 'movieverse')), 0, 32);
if ($apply && (int) sql('SELECT GET_LOCK(?, 5)', 's', [$lock])->get_result()->fetch_row()[0] !== 1) {
    throw new RuntimeException('Another catalog import is running.');
}

try {
    db()->begin_transaction();
    $existingTitles = [];
    foreach (sql('SELECT mov_name FROM movies WHERE year=?', 'i', [$releaseYear])->get_result() as $row) {
        $existingTitles[catalog_title_key($row['mov_name'])] = true;
    }
    $existingIds = array_fill_keys(array_column(
        sql('SELECT imdb_id FROM movie_catalog_sources
            UNION SELECT imdb_id FROM movie_release_sync WHERE imdb_id IS NOT NULL')->get_result()->fetch_all(MYSQLI_ASSOC), 'imdb_id'), true);
    $new = 0;
    $skipped = 0;
    foreach ($films as $film) {
        $titleKey = catalog_title_key($film['title']);
        if (isset($existingTitles[$titleKey]) || isset($existingIds[$film['imdb_id']])) {
            $skipped++;
            continue;
        }
        if ($apply) {
            sql("INSERT INTO movies (mov_name, description, actor, actress, director, image, year, rating, duration, imdb, genre, language)
                VALUES (?, '', '', '', ?, 'images/poster-placeholder.svg', ?, '', ?, ?, ?, '')",
                'ssiids', [$film['title'], $film['director'], $releaseYear, $film['runtime'], $film['imdb_score'], $film['genre']]);
            $id = db()->insert_id;
            sql('INSERT INTO movie_catalog_sources
                (mov_id, imdb_id, box_office_path, worldwide_gross_usd, worldwide_rank, imdb_votes, snapshot_date)
                VALUES (?, ?, ?, ?, ?, ?, ?)',
                'issiiis', [$id, $film['imdb_id'], $film['mojo_path'], $film['gross_usd'], $film['rank'], $film['imdb_votes'], $asOf]);
        }
        $existingTitles[$titleKey] = true;
        $existingIds[$film['imdb_id']] = true;
        $new++;
    }
    db()->commit();
    printf("%s: %d new films, %d duplicates skipped.\n", $apply ? 'Imported' : 'Dry run', $new, $skipped);
} catch (Throwable $error) {
    db()->rollback();
    throw $error;
} finally {
    if ($apply) {
        sql('SELECT RELEASE_LOCK(?)', 's', [$lock]);
    }
}

function catalog_title_key(string $title): string
{
    return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($title));
}
