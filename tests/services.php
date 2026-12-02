<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rating.php';
function check(bool $condition, string $name): void {
    if (!$condition) { throw new RuntimeException('FAIL: ' . $name); }
    echo 'PASS: ' . $name . "\n";
}
$password = 'Example-test-password-123';
register_user('Service User', 'service@example.test', $password, $password, '0000000000');
$user = authenticate('service@example.test', $password, 'User');
check($user !== null && authenticate('Service User', $password, 'User') !== null, 'Hashed login by username and email');
check(authenticate("' OR 1=1 --", $password, 'User') === null, 'Login SQL injection rejected');
check(authenticate('Service User', 'incorrect', 'User') === null, 'Wrong password rejected');
try { register_user('Another Name', 'service@example.test', $password, $password, '0000000000'); check(false, 'Duplicate identity'); }
catch (InvalidArgumentException $error) { check(true, 'Duplicate email rejected'); }
try { register_user('Short Password', 'short@example.test', 'short', 'short', '0000000000'); check(false, 'Password length'); }
catch (InvalidArgumentException $error) { check(true, 'Short password rejected'); }
$id = (int) $user['user_id'];
$movieId = (int) sql('SELECT mov_id FROM movies ORDER BY mov_id LIMIT 1')->get_result()->fetch_assoc()['mov_id'];
$before = movie($movieId);
save_rating($id, $movieId, '8.5');
save_rating($id, $movieId, '6');
$rating = sql('SELECT COUNT(*) AS votes, AVG(score) AS average_score FROM user_ratings WHERE mov_id = ?', 'i', [$movieId])->get_result()->fetch_assoc();
check((int) $rating['votes'] === 1 && (float) $rating['average_score'] === 6.0, 'Repeat rating replaces one vote');
check(movie($movieId)['rating'] === $before['rating'] && movie($movieId)['imdb'] === $before['imdb'], 'Age classification and IMDb preserved');
foreach (['0', '11', 'NaN', '8.55', '1e1', '-1'] as $invalid) {
    try { save_rating($id, $movieId, $invalid); check(false, 'Invalid score ' . $invalid); }
    catch (InvalidArgumentException $error) { check(true, 'Invalid score rejected: ' . $invalid); }
}
$token = create_reset_token($id);
$stored = sql('SELECT token_hash FROM password_resets WHERE user_id = ?', 'i', [$id])->get_result()->fetch_assoc();
check($token !== null && $stored['token_hash'] === hash('sha256', $token) && $stored['token_hash'] !== $token, 'Reset tokens stored as hashes');
check(create_reset_token($id) === null, 'Reset request cooldown');
check(!reset_password(str_repeat('0', 64), $password), 'Invalid reset token rejected');
check(!reset_password($token, 'short'), 'Reset password policy enforced');
check(reset_password($token, 'Replacement-password-456'), 'Valid token changes password');
check(!reset_password($token, $password), 'Reset token cannot be reused');
check(authenticate('service@example.test', $password, 'User') === null
    && authenticate('service@example.test', 'Replacement-password-456', 'User') !== null, 'Only replacement password works');
$expired = create_reset_token($id);
sql('UPDATE password_resets SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE user_id = ?', 'i', [$id]);
check(!reset_password($expired, $password), 'Expired reset token rejected');
check(movie_image('https://example.test/image.jpg') === 'images/poster-placeholder.svg'
    && movie_image('images/trance.jpg') === 'images/poster-placeholder.svg', 'Unsafe and missing poster paths use fallback');
check(strpos(h('<script>alert(1)</script>'), '<script>') === false, 'HTML output escaped');
echo "Service regression checks complete.\n";
