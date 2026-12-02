<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$signup = input('mode', $_GET) === 'signup';
$errorMessage = '';
$notice = !empty($_SESSION['pass_updated']) ? 'Your password has been updated. Sign in to continue.' : '';
unset($_SESSION['pass_updated']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = input('form_type');
    $signup = $form === 'signup';
    if ($signup) {
        try {
            register_user(trim(input('logname')), strtolower(trim(input('logemail'))), input('logpass'),
                input('logpass1'), trim(input('logphone')));
            $notice = 'Your account is ready. Sign in to get started.';
            $signup = false;
        } catch (InvalidArgumentException $error) {
            $errorMessage = $error->getMessage();
        }
    } elseif ($form === 'login') {
        $role = input('logtype');
        $user = authenticate(trim(input('loguser')), input('logpass'), $role);
        if ($user) {
            sign_in($user, $role);
            redirect('welcome.php');
        }
        $errorMessage = 'Invalid credentials. Check your username or email, password, and account type.';
    } else {
        fail(400, 'Invalid form.');
    }
}
page_start($signup ? 'Create account' : 'Sign in');
?>
<main id="main" class="site-shell page-stack">
    <div class="auth-grid">
        <div class="auth-art" aria-hidden="true">
            <img src="images/interstellar.jpg" alt="">
            <p>Find your next film.</p>
        </div>
        <section class="auth-panel surface" aria-labelledby="auth-title">
            <nav class="auth-tabs" aria-label="Account access">
                <a href="index.php"<?= $signup ? '' : ' aria-current="page"' ?>>Sign in</a>
                <a href="index.php?mode=signup"<?= $signup ? ' aria-current="page"' : '' ?>>Create account</a>
            </nav>
            <h1 id="auth-title"><?= $signup ? 'Create an account' : 'Sign in' ?></h1>
            <?php if ($notice !== ''): ?><p class="notice" role="status"><?= h($notice) ?></p><?php endif; ?>
            <?php if ($errorMessage !== ''): ?><p class="notice notice-error" role="alert"><?= h($errorMessage) ?></p><?php endif; ?>
            <form action="index.php" method="post" class="form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="form_type" value="<?= $signup ? 'signup' : 'login' ?>">
                <?php if ($signup): ?>
                    <label class="field">Username
                        <input name="logname" value="<?= h(input('logname')) ?>" autocomplete="username" minlength="2" maxlength="150"
                            aria-describedby="username-hint" required>
                    </label>
                    <p class="form-hint" id="username-hint">Use letters, digits, spaces, periods, underscores, or hyphens.</p>
                    <label class="field">Email
                        <input type="email" name="logemail" value="<?= h(input('logemail')) ?>" autocomplete="email" maxlength="250" required>
                    </label>
                    <label class="field">Phone
                        <input type="tel" name="logphone" value="<?= h(input('logphone')) ?>" autocomplete="tel-national" inputmode="numeric"
                            pattern="[0-9]{10}" maxlength="10" aria-describedby="phone-hint" required>
                    </label>
                    <p class="form-hint" id="phone-hint">Enter 10 digits.</p>
                    <?php password_field('signup-password', 'logpass', 'Password', 'new-password'); ?>
                    <?php password_field('confirm-password', 'logpass1', 'Confirm password', 'new-password'); ?>
                    <p class="form-hint">Use 12 to 72 characters.</p>
                    <button class="button" type="submit">Create account</button>
                <?php else: ?>
                    <label class="field">Username or email
                        <input name="loguser" value="<?= h(input('loguser')) ?>" autocomplete="username" required>
                    </label>
                    <?php password_field('login-password', 'logpass', 'Password', 'current-password'); ?>
                    <label class="field">Account type
                        <select name="logtype">
                            <option value="User">Member</option>
                            <option value="Admin"<?= input('logtype') === 'Admin' ? ' selected' : '' ?>>Administrator</option>
                        </select>
                    </label>
                    <button class="button" type="submit">Sign in</button>
                    <a class="text-link" href="forget.php">Forgot your password?</a>
                <?php endif; ?>
            </form>
        </section>
    </div>
</main>
<?php page_end(); ?>
