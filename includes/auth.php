<?php
require_once __DIR__ . '/app.php';

function register_user(string $name, string $email, string $password, string $confirmation, string $phone): void
{
    if (!preg_match('/^[a-zA-Z0-9_. -]{2,150}$/D', $name) || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 250 || !preg_match('/^[0-9]{10}$/D', $phone)) {
        throw new InvalidArgumentException('Enter a valid username, email, and 10-digit phone number.');
    }
    if (!password_valid($password) || $password !== $confirmation) {
        throw new InvalidArgumentException('Use matching passwords between 12 and 72 characters.');
    }
    $existing = sql('SELECT user_id FROM user_details WHERE name = ? OR email = ?', 'ss', [$name, $email])->get_result();
    if ($existing->num_rows !== 0) {
        throw new InvalidArgumentException('That username or email is already registered.');
    }
    try {
        sql('INSERT INTO user_details (name, email, password, phone) VALUES (?, ?, ?, ?)',
            'ssss', [$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone]);
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1062) {
            throw new InvalidArgumentException('That username or email is already registered.');
        }
        throw $error;
    }
}

function authenticate(string $identifier, string $password, string $role): ?array
{
    if (!in_array($role, ['Admin', 'User'], true)) {
        return null;
    }
    [$table, $key] = account_source($role);
    $result = sql("SELECT * FROM $table WHERE name = ? OR email = ?", 'ss', [$identifier, $identifier])->get_result();
    $user = $result->num_rows === 1 ? $result->fetch_assoc() : null;
    if (!$user || !password_verify($password, $user['password'])) {
        return null;
    }
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        $user['password'] = password_hash($password, PASSWORD_DEFAULT);
        sql("UPDATE $table SET password = ? WHERE $key = ?", 'si', [$user['password'], (int) $user[$key]]);
    }
    return $user;
}

function create_reset_token(int $userId): ?string
{
    db()->begin_transaction();
    try {
        $user = sql('SELECT user_id FROM user_details WHERE user_id = ? FOR UPDATE', 'i', [$userId])->get_result()->fetch_assoc();
        if (!$user) {
            db()->rollback();
            return null;
        }
        $recent = sql('SELECT user_id FROM password_resets WHERE user_id = ? AND created_at > UTC_TIMESTAMP() - INTERVAL 5 MINUTE',
            'i', [$userId])->get_result();
        if ($recent->num_rows > 0) {
            db()->rollback();
            return null;
        }
        $token = bin2hex(random_bytes(32));
        sql('DELETE FROM password_resets WHERE user_id = ?', 'i', [$userId]);
        sql('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL 30 MINUTE)',
            'is', [$userId, hash('sha256', $token)]);
        db()->commit();
        return $token;
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}

function reset_password(string $token, string $password): bool
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token) || !password_valid($password)) {
        return false;
    }
    db()->begin_transaction();
    try {
        $reset = sql('SELECT user_id FROM password_resets WHERE token_hash = ? AND expires_at > UTC_TIMESTAMP() FOR UPDATE',
            's', [hash('sha256', $token)])->get_result()->fetch_assoc();
        if (!$reset) {
            db()->rollback();
            return false;
        }
        sql('UPDATE user_details SET password = ? WHERE user_id = ?', 'si',
            [password_hash($password, PASSWORD_DEFAULT), (int) $reset['user_id']]);
        sql('DELETE FROM password_resets WHERE user_id = ?', 'i', [(int) $reset['user_id']]);
        db()->commit();
        return true;
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}

function password_recovery_configured(): bool
{
    $url = parse_url(rtrim(env_value('APP_URL'), '/'));
    $sender = env_value('RESET_MAIL_FROM');
    return $url && ($url['scheme'] ?? '') === 'https' && !empty($url['host'])
        && !isset($url['query']) && !isset($url['fragment'])
        && !isset($url['user']) && !isset($url['pass'])
        && filter_var($sender, FILTER_VALIDATE_EMAIL) && !preg_match('/[\r\n]/', $sender);
}

function request_password_reset(string $identifier): void
{
    if (!password_recovery_configured()) {
        return;
    }
    $baseUrl = rtrim(env_value('APP_URL'), '/');
    $sender = env_value('RESET_MAIL_FROM');
    $result = sql('SELECT user_id, email FROM user_details WHERE name = ? OR email = ?', 'ss', [$identifier, $identifier])->get_result();
    if ($result->num_rows !== 1) {
        return;
    }
    $user = $result->fetch_assoc();
    if (!filter_var($user['email'], FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $user['email'])) {
        return;
    }
    $token = create_reset_token((int) $user['user_id']);
    if ($token !== null) {
        $link = $baseUrl . '/update.php?token=' . rawurlencode($token);
        if (!@mail($user['email'], 'Reset your Movieverse password',
            "Use this link within 30 minutes to reset your password:\n" . $link . "\nIgnore this message if you did not request it.",
            'From: ' . $sender)) {
            error_log('Movieverse password reset mail could not be delivered.');
        }
    }
}
