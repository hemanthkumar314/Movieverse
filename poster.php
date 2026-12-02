<?php
define('MOVIEVERSE_NO_SESSION', true);
require_once __DIR__ . '/includes/app.php';

$name = input('name', $_GET);
if (env_value('APP_POSTER_STORE') !== 'database'
    || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{48})[.](jpg|png|webp)$/D', $name)) {
    http_response_code(404);
    exit;
}
$image = sql('SELECT mime, data FROM movieverse_posters WHERE filename = ?', 's', [$name])->get_result()->fetch_assoc();
if ($image === null || !in_array($image['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $image['mime']);
header('Cache-Control: public, max-age=604800, immutable');
echo $image['data'];
