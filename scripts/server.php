<?php
// Router for the PHP development server: php -S 127.0.0.1:8088 scripts/server.php
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
$relative = ltrim($path, '/');
if (getenv('APP_POSTER_STORE') === 'database' && preg_match('~^uploads/((?:[a-f0-9]{32}|[a-f0-9]{48})[.](?:jpg|png|webp))$~D', $relative, $poster)) {
    $_GET['name'] = $poster[1];
    require __DIR__ . '/../poster.php';
    return true;
}
$root = realpath(__DIR__ . '/..');
$target = realpath($root . '/' . ($relative === '' ? 'index.php' : $relative));
if (preg_match('~(^|/)[.]|\\\\~', $relative) || !$target || !is_file($target)
    || strpos(str_replace('\\', '/', $target), str_replace('\\', '/', $root) . '/') !== 0) {
    http_response_code(404);
    exit('Not found.');
}
$publicPages = ['index.php', 'welcome.php', 'display.php', 'genre.php', 'account.php', 'marvel.php',
    'edit.php', 'mov_update.php', 'rate.php', 'forget.php', 'update.php', 'logout.php', 'backend.php'];
if (!in_array($relative, $publicPages, true)
    && !preg_match('~^(?:css/[a-zA-Z0-9_.-]+\.css|fonts/(?:dm-sans|manrope)\.woff2|(?:data|account-menu)\.js|images/[a-zA-Z0-9_&. -]+\.(?:jpe?g|png|webp|gif|svg|mp4)|uploads/[a-f0-9]+\.(?:jpg|png|webp))$~i', $relative)) {
    http_response_code(404);
    exit('Not found.');
}
return false;
