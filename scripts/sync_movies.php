<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/tmdb_sync.php';

$dryRun = array_slice($argv, 1) === ['--dry-run'];
if ($argc > 1 && !$dryRun) {
    fwrite(STDERR, "Usage: php scripts/sync_movies.php [--dry-run]\n");
    exit(2);
}
$token = env_value('TMDB_ACCESS_TOKEN');
if (!preg_match('/^[a-zA-Z0-9_.-]+$/D', $token)) {
    fwrite(STDERR, "Set TMDB_ACCESS_TOKEN in .env.local or the server environment. Use the API Read Access Token.\n");
    exit(2);
}

$lock = 'movie-catalog-' . substr(hash('sha256', env_value('DB_NAME', 'movieverse')), 0, 32);
if ((int) sql('SELECT GET_LOCK(?, 0) AS acquired', 's', [$lock])->get_result()->fetch_assoc()['acquired'] !== 1) {
    echo "A movie sync is already running.\n";
    exit;
}
try {
    $api = static function (string $path, array $query) use ($token): array {
        $url = 'https://api.themoviedb.org/3' . $path . '?' . http_build_query($query + ['language' => 'en-US']);
        $body = tmdb_request($url, ['Authorization: Bearer ' . $token, 'Accept: application/json'], 5_000_000);
        return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    };
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
    $counts = sync_tmdb_catalog($api, 'tmdb_poster', $today, $dryRun);
    printf("%s %s: %d added, %d refreshed, %d skipped, %d poster errors, %d details errors.\n", $today->format('Y-m-d'),
        $dryRun ? 'dry run' : 'sync', $counts['added'], $counts['refreshed'], $counts['skipped'], $counts['poster_errors'], $counts['details_errors']);
} finally {
    sql('SELECT RELEASE_LOCK(?)', 's', [$lock]);
}
exit($counts['poster_errors'] + $counts['details_errors'] > 0 ? 1 : 0);
