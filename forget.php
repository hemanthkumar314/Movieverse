<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
$available = password_recovery_configured();
$requested = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($requested) {
    request_password_reset(trim(input('loguser')));
}
page_start('Recover account');
?>
<main id="main" class="site-shell page-stack">
    <section class="surface form-stack narrow" aria-labelledby="recovery-title">
        <h1 id="recovery-title">Reset your password</h1>
        <?php if ($requested): ?>
            <p class="notice" role="status">If an eligible account exists and recovery is available, a reset link will be sent to its email address.</p>
        <?php endif; ?>
        <?php if ($available): ?>
            <p class="muted">Enter the username or email for your member account.</p>
            <form class="form-stack" action="forget.php" method="post">
                <?= csrf_field() ?>
                <label class="field">Username or email
                    <input name="loguser" autocomplete="username" required>
                </label>
                <div><button class="button" type="submit">Send reset link</button></div>
            </form>
        <?php else: ?>
            <p class="muted">Email recovery is unavailable on this installation. Contact your MovieVerse administrator for help.</p>
        <?php endif; ?>
        <a class="text-link" href="index.php">← Back to sign in</a>
    </section>
</main>
<?php page_end(); ?>
