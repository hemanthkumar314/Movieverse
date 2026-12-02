<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/tmdb_sync.php';

if (!preg_match('/^movieverse_test_[a-f0-9]{12}$/D', env_value('DB_NAME'))) {
    throw new RuntimeException('Run this test through tests/integration.cjs.');
}

function check_sync(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
$year = (int) $today->format('Y');
$upcomingDate = $today->modify('+16 days')->format('Y-m-d');
$recentDate = $today->modify('-1 day')->format('Y-m-d');
sql("INSERT INTO movies (mov_name, description, actor, actress, director, image, year, rating, duration, imdb, genre, language)
    VALUES ('Sync Fixture Manual', 'Keep this description', '', '', '', '', ?, '', 100, 8, 'Drama', 'Tamil')", 'i', [$year]);
$manualId = db()->insert_id;
$films = [
    800000001 => ['title' => 'Sync Fixture Manual', 'release_date' => $today->format('Y-m-d')],
    800000002 => ['title' => 'Sync Fixture New', 'release_date' => $upcomingDate, 'poster_path' => '/Fixture.jpg',
        'original_language' => 'te', 'external_ids' => ['imdb_id' => 'tt700000002'], 'vote_average' => 9.8],
    800000003 => ['title' => 'Sync Fixture Without Art', 'release_date' => $upcomingDate],
];
$discoverIds = array_keys($films);
$languages = [];
$api = static function (string $path, array $query) use (&$films, &$discoverIds, &$languages): array {
    if ($path === '/discover/movie') {
        $languages[$query['with_original_language'] ?? 'worldwide'] = true;
        return ['total_pages' => 1, 'results' => array_map(static fn (int $id): array => ['id' => $id], $discoverIds)];
    }
    $id = (int) basename($path);
    return $films[$id] + ['id' => $id, 'adult' => false];
};
$posterFile = glob(__DIR__ . '/../images/poster-*.webp')[0] ?? null;
check_sync($posterFile !== null, 'A real poster fixture is required.');
$poster = static fn (string $path): string => 'images/' . basename($posterFile);
$dryRun = sync_tmdb_catalog($api, $poster, $today, true);
check_sync($dryRun === ['added' => 1, 'refreshed' => 1, 'skipped' => 1, 'poster_errors' => 0, 'details_errors' => 0], 'Dry run counts');
check_sync(!(int) sql('SELECT COUNT(*) FROM movie_release_sync')->get_result()->fetch_row()[0], 'Dry run writes nothing');
check_sync(array_keys($languages) === ['worldwide', 'te', 'ta', 'hi'], 'All language searches ran');

check_sync(sync_tmdb_catalog($api, $poster, $today, false) === $dryRun, 'First sync adds and links the expected rows');
$new = sql('SELECT m.*, s.release_date FROM movies m JOIN movie_release_sync s USING (mov_id) WHERE s.tmdb_id = 800000002')->get_result()->fetch_assoc();
check_sync($new['release_date'] === $upcomingDate && $new['language'] === 'Telugu' && (float) $new['imdb'] === 0.0, 'Upcoming date, original language and IMDb preserved');
$admin = sql('SELECT admin_id, password FROM admin_details ORDER BY admin_id LIMIT 1')->get_result()->fetch_assoc();
$_SESSION = ['user_id' => (int) $admin['admin_id'], 'type' => 'Admin', 'auth_stamp' => hash('sha256', $admin['password'])];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = 'welcome.php';
function discover_shelves(): array
{
    ob_start();
    require __DIR__ . '/../welcome.php';
    ob_end_clean();
    return [array_column($recent, 'mov_name'), array_column($upcoming, 'mov_name')];
}
[$recent, $upcoming] = discover_shelves();
check_sync(in_array('Sync Fixture New', $upcoming, true) && !in_array('Sync Fixture New', $recent, true), 'New film appears in Upcoming');
$discoverIds = [];
$films[800000002]['release_date'] = $recentDate;
$repeat = sync_tmdb_catalog($api, $poster, $today, false);
check_sync($repeat === ['added' => 0, 'refreshed' => 2, 'skipped' => 0, 'poster_errors' => 0, 'details_errors' => 0], 'Existing records refresh even outside search results');
$catalog = catalog_index();
$updated = $catalog['by_id']['tt700000002'];
check_sync($updated['mov_id'] === $new['mov_id'] && $updated['synced_release_date'] === $recentDate, 'Stable movie ID and refreshed date');
$manual = $catalog['by_title'][$year . ':syncfixturemanual'];
check_sync($manual['mov_id'] === $manualId && $manual['description'] === 'Keep this description' && (float) $manual['imdb'] === 8.0, 'Manual catalog data survives sync');
[$recent, $upcoming] = discover_shelves();
check_sync(in_array('Sync Fixture New', $recent, true) && !in_array('Sync Fixture New', $upcoming, true), 'Released film moves from Upcoming to Recent');
echo "Movie sync dry run, language coverage, poster filtering, deduplication and release refresh passed.\n";
