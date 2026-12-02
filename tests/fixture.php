<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/auth.php';
switch ($argv[1] ?? '') {
    case 'seed':
        sql('INSERT INTO admin_details (name,email,password,phone) VALUES (?,?,?,?)', 'ssss',
            ['Test Admin', 'admin@example.test', password_hash('Admin-test-password-123', PASSWORD_DEFAULT), '']);
        sql('INSERT INTO admin_details (name,email,password,phone) VALUES (?,?,?,?)', 'ssss',
            ['Legacy Admin', 'legacy@example.test', 'exposed-legacy-password', '']);
        $movie = sql('SELECT * FROM movies ORDER BY mov_id LIMIT 1')->get_result()->fetch_assoc();
        $movie['mov_name'] = '<script>alert(1)</script>';
        sql('UPDATE movies SET mov_name=? WHERE mov_id=?', 'si', [$movie['mov_name'], (int) $movie['mov_id']]);
        echo json_encode($movie);
        break;
    case 'snapshot':
        $movie = movie((int) $argv[2]);
        $rating = sql('SELECT COUNT(*) AS votes, ROUND(AVG(score),1) AS score FROM user_ratings WHERE mov_id=?', 'i', [(int)$argv[2]])->get_result()->fetch_assoc();
        echo json_encode(['movie' => $movie, 'rating' => $rating]);
        break;
    case 'token':
        $user = sql('SELECT user_id FROM user_details WHERE email=?', 's', ['http@example.test'])->get_result()->fetch_assoc();
        sql('DELETE FROM password_resets WHERE user_id=?', 'i', [(int)$user['user_id']]);
        echo create_reset_token((int)$user['user_id']);
        break;
    case 'legacy':
        if (authenticate('Legacy Admin', 'exposed-legacy-password', 'Admin') !== null) { throw new RuntimeException('Legacy password still accepted.'); }
        $row = sql('SELECT password FROM admin_details WHERE name=?', 's', ['Legacy Admin'])->get_result()->fetch_assoc();
        if (password_get_info($row['password'])['algoName'] === 'unknown') { throw new RuntimeException('Plaintext password not invalidated.'); }
        echo 'Legacy plaintext login invalidated.';
        break;
    case 'cleanup':
        $name = env_value('DB_NAME');
        if (!preg_match('/^movieverse_test_[a-f0-9]+$/D', $name)) { throw new RuntimeException('Refusing to drop a non-test database.'); }
        db()->query("DROP DATABASE IF EXISTS `$name`");
        break;
    default: throw new RuntimeException('Unknown fixture action.');
}
