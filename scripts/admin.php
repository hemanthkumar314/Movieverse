<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/app.php';
// Password arrives over stdin, never as an argument or in program output.
$name = trim($argv[1] ?? '');
$email = strtolower(trim($argv[2] ?? ''));
if (!preg_match('/^[a-zA-Z0-9_. -]{2,150}$/D', $name) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 250) {
    throw new InvalidArgumentException('Usage: php scripts/admin.php USERNAME EMAIL (provide a 12-72 character password on stdin).');
}
$password = rtrim(fgets(STDIN) ?: '', "\r\n");
if (!password_valid($password)) { throw new InvalidArgumentException('Password must be 12-72 characters.'); }
$existing = sql('SELECT admin_id, name, email FROM admin_details WHERE name = ? OR email = ?', 'ss', [$name, $email])->get_result();
if ($existing->num_rows) {
    $admin = $existing->fetch_assoc();
    if ($existing->num_rows !== 1 || strcasecmp($admin['name'], $name) || strcasecmp($admin['email'], $email)) {
        throw new RuntimeException('That username or email belongs to a different administrator.');
    }
    sql('UPDATE admin_details SET password = ? WHERE admin_id = ?', 'si', [password_hash($password, PASSWORD_DEFAULT), (int) $admin['admin_id']]);
} else {
    sql('INSERT INTO admin_details (name, email, password, phone) VALUES (?, ?, ?, ?)', 'ssss', [$name, $email, password_hash($password, PASSWORD_DEFAULT), '']);
}
echo "Administrator password saved securely.\n";
