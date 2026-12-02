<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
if (isset($_GET['token'])) {
    $token = input('token', $_GET);
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
        fail(400, 'Invalid reset link.');
    }
    $_SESSION['reset_token'] = $token;
    redirect('update.php');
}
$resetMode = isset($_SESSION['reset_token']);
$user = $resetMode ? null : require_login();
$errorMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = input('logpass');
    if (!password_valid($password) || $password !== input('logpass1')) {
        $errorMessage = 'Use matching passwords between 12 and 72 characters.';
    } elseif ($resetMode) {
        if (reset_password($_SESSION['reset_token'], $password)) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['pass_updated'] = true;
            redirect('index.php');
        }
        unset($_SESSION['reset_token']);
        fail(400, 'That reset link is invalid or expired. Request a new link.');
    } elseif (!password_verify(input('current_password'), $user['password'])) {
        $errorMessage = 'Your current password is incorrect.';
    } else {
        [$table, $key] = account_source($_SESSION['type']);
        sql("UPDATE $table SET password = ? WHERE $key = ?", 'si', [password_hash($password, PASSWORD_DEFAULT), $_SESSION['user_id']]);
        if ($_SESSION['type'] === 'User') {
            sql('DELETE FROM password_resets WHERE user_id = ?', 'i', [$_SESSION['user_id']]);
        }
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['pass_updated'] = true;
        redirect('index.php');
    }
}
page_start($resetMode ? 'Reset password' : 'Change password', '', !$resetMode);
?>
<main id="main" class="site-shell page-stack">
    <section class="surface form-stack narrow" aria-labelledby="password-title">
        <h1 id="password-title"><?= $resetMode ? 'Reset your password' : 'Change your password' ?></h1>
        <?php if ($errorMessage !== ''): ?><p class="notice notice-error" role="alert"><?= h($errorMessage) ?></p><?php endif; ?>
        <form action="update.php" method="post" class="form-stack">
            <?= csrf_field() ?>
            <?php if (!$resetMode): ?>
                <?php password_field('current-password', 'current_password', 'Current password', 'current-password'); ?>
            <?php endif; ?>
            <?php password_field('new-password', 'logpass', 'New password', 'new-password'); ?>
            <?php password_field('confirm-password', 'logpass1', 'Confirm password', 'new-password'); ?>
            <p class="form-hint">Use 12 to 72 characters for your new password.</p>
            <div class="actions">
                <button class="button" type="submit">Save password</button>
                <a class="text-link" href="<?= $resetMode ? 'index.php' : 'account.php' ?>">Cancel</a>
            </div>
        </form>
    </section>
</main>
<?php page_end(); ?>
