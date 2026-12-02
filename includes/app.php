<?php
declare(strict_types=1);

// Server environment takes precedence over the optional, untracked local file.
$localConfig = PHP_SAPI === 'cli' && getenv('MOVIEVERSE_ENV_FILE')
    ? getenv('MOVIEVERSE_ENV_FILE') : __DIR__ . '/../.env.local';
if (is_file($localConfig)) {
    foreach (read_movieverse_env($localConfig) as $key => $value) {
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
        }
    }
}

function read_movieverse_env(string $path): array
{
    $values = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/', trim($line), $match)) {
            $value = trim($match[2]);
            if (strlen($value) >= 2 && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
                $value = substr($value, 1, -1);
            }
            $values[$match[1]] ??= $value;
        }
    }
    return $values;
}

function env_value(string $name, string $default = ''): string
{
    $value = getenv($name);
    return $value === false ? $default : $value;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
ini_set('zend.exception_ignore_args', '1');
set_exception_handler(function (Throwable $error): void {
    error_log((string) $error);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "The operation failed. See the error above.\n");
        exit(1);
    }
    fail(500, 'The request could not be completed. Please try again later.');
});

function db(): mysqli
{
    static $connection;
    if (!$connection) {
        $connection = connect_movieverse_db(env_value('DB_NAME', env_value('TIDB_DATABASE', 'movieverse')));
    }
    return $connection;
}

function connect_movieverse_db(string $database, array $settings = []): mysqli
{
    $value = static fn(string $name, string $default = ''): string => $settings[$name] ?? env_value($name, $default);
    $connection = mysqli_init();
    $connection->options(MYSQLI_OPT_CONNECT_TIMEOUT, 8);
    $flags = 0;
    if ($value('DB_TLS') === '1' || $value('TIDB_HOST') !== '') {
        $connection->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, true);
        $connection->ssl_set(null, null, $value('DB_SSL_CA') ?: null, null, null);
        $flags = MYSQLI_CLIENT_SSL;
    }
    $connection->real_connect($value('DB_HOST', $value('TIDB_HOST', '127.0.0.1')),
        $value('DB_USER', $value('TIDB_USER', 'root')), $value('DB_PASSWORD', $value('TIDB_PASSWORD')),
        $database, (int) $value('DB_PORT', $value('TIDB_PORT', '3306')), null, $flags);
    $connection->set_charset('utf8mb4');
    return $connection;
}

function sql(string $query, string $types = '', array $values = []): mysqli_stmt
{
    $statement = db()->prepare($query);
    if ($types !== '') {
        $statement->bind_param($types, ...$values);
    }
    $statement->execute();
    return $statement;
}

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function input(string $name, ?array $source = null): string
{
    $value = ($source ?? $_POST)[$name] ?? '';
    return is_string($value) ? $value : '';
}

function redirect(string $location): void
{
    header('Location: ' . $location, true, 303);
    exit;
}

function fail(int $status, string $message): void
{
    http_response_code($status);
    if (PHP_SAPI === 'cli' || headers_sent()) {
        exit(h($message));
    }
    require __DIR__ . '/error_page.php';
    exit;
}

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    if (!defined('MOVIEVERSE_NO_SESSION')) {
        if (env_value('APP_SESSION_STORE') === 'database') {
            require_once __DIR__ . '/database_session.php';
            session_set_save_handler(new DatabaseSession(), true);
        }
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax',
            'secure' => env_value('APP_COOKIE_SECURE') === '1' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'), 'path' => '/']);
        if (!session_start()) { fail(503, 'Unable to open a session. Try again shortly.'); }
    }
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], input('csrf'))) {
        fail(403, 'Your session has expired. Reload the page and try again.');
    }
}

function account_source(string $role): array
{
    if ($role === 'Admin') {
        return ['admin_details', 'admin_id'];
    }
    if ($role === 'User') {
        return ['user_details', 'user_id'];
    }
    throw new InvalidArgumentException('Invalid account role.');
}

function require_login(bool $admin = false): array
{
    $id = $_SESSION['user_id'] ?? null;
    $role = $_SESSION['type'] ?? '';
    if (!is_int($id) || !in_array($role, ['Admin', 'User'], true)) {
        redirect('index.php');
    }
    [$table, $key] = account_source($role);
    $user = sql("SELECT * FROM $table WHERE $key = ?", 'i', [$id])->get_result()->fetch_assoc();
    if (!$user || !hash_equals(hash('sha256', $user['password']), $_SESSION['auth_stamp'] ?? '')) {
        $_SESSION = [];
        redirect('index.php');
    }
    if ($admin && $role !== 'Admin') {
        fail(403, 'Administrator access is required.');
    }
    return $user;
}

function sign_in(array $user, string $role): void
{
    [, $key] = account_source($role);
    session_regenerate_id(true);
    $_SESSION = ['user_id' => (int) $user[$key], 'username' => $user['name'], 'type' => $role,
        'auth_stamp' => hash('sha256', $user['password'])];
}

function positive_id(string $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        fail(400, 'Invalid movie.');
    }
    return $id;
}

function movie(int $id): array
{
    $movie = sql('SELECT * FROM movies WHERE mov_id = ?', 'i', [$id])->get_result()->fetch_assoc();
    if (!$movie) {
        fail(404, 'Movie not found.');
    }
    return $movie;
}

function movie_image(string $path): string
{
    if (!preg_match('~^(images|uploads)/([a-zA-Z0-9_&. -]+\.(?i:jpe?g|png|webp|gif))$~D', $path, $match)) {
        return 'images/poster-placeholder.svg';
    }
    if ($match[1] === 'images') {
        static $images;
        if ($images === null) {
            $images = [];
            foreach (scandir(__DIR__ . '/../images') as $filename) {
                $images[strtolower($filename)][] = $filename;
            }
        }
        $matches = $images[strtolower($match[2])] ?? [];
        if (!in_array($match[2], $matches, true) && count($matches) === 1) {
            $path = 'images/' . $matches[0];
        }
    }
    if ($match[1] === 'uploads' && env_value('APP_POSTER_STORE') === 'database') {
        static $posters;
        $posters ??= array_fill_keys(array_column(sql('SELECT filename FROM movieverse_posters')->get_result()->fetch_all(MYSQLI_ASSOC), 'filename'), true);
        return isset($posters[$match[2]]) ? $path : 'images/poster-placeholder.svg';
    }
    return is_file(__DIR__ . '/../' . $path) ? $path : 'images/poster-placeholder.svg';
}

function rating_value(string $value): ?float
{
    if (!preg_match('/^(?:[1-9](?:\.[0-9])?|10(?:\.0)?)$/D', $value)) {
        return null;
    }
    return (float) $value;
}

function password_valid(string $password): bool
{
    return strlen($password) >= 12 && strlen($password) <= 72;
}

function save_poster(array $upload): string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'] ?? '')) {
        throw new InvalidArgumentException('Choose an image that uploaded successfully.');
    }
    if (filesize($upload['tmp_name']) > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('The poster must be no larger than 5 MB.');
    }
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    if (!isset($extensions[$mime]) || @getimagesize($upload['tmp_name']) === false) {
        throw new InvalidArgumentException('Choose a JPEG, PNG, or WebP image.');
    }
    $filename = bin2hex(random_bytes(24)) . '.' . $extensions[$mime];
    if (env_value('APP_POSTER_STORE') === 'database') {
        store_database_poster($filename, $mime, file_get_contents($upload['tmp_name']));
        return 'uploads/' . $filename;
    }
    $directory = __DIR__ . '/../uploads';
    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        throw new RuntimeException('Unable to create upload storage.');
    }
    $path = 'uploads/' . $filename;
    if (!move_uploaded_file($upload['tmp_name'], __DIR__ . '/../' . $path)) {
        throw new RuntimeException('Unable to store uploaded image.');
    }
    return $path;
}

function store_database_poster(string $filename, string $mime, string $data): void
{
    sql('INSERT INTO movieverse_posters (filename, mime, data) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE filename = VALUES(filename)', 'sss', [$filename, $mime, $data]);
}

function discard_new_poster(string $path): void
{
    if (env_value('APP_POSTER_STORE') === 'database') {
        sql('DELETE FROM movieverse_posters WHERE filename = ?', 's', [basename($path)]);
    } else {
        unlink(__DIR__ . '/../' . $path);
    }
}
