<?php
require_once __DIR__ . '/includes/layout.php';
$user = require_login();
$role = $_SESSION['type'] === 'Admin' ? 'Administrator' : 'Member';
$words = preg_split('/\s+/u', trim($user['name']), -1, PREG_SPLIT_NO_EMPTY);
$initials = '';
foreach (array_slice($words ?: [], 0, 2) as $word) {
    $initials .= mb_substr($word, 0, 1);
}
$initials = mb_strtoupper($initials === '' ? '?' : $initials);
page_start('Account', '', true);
?>
<main id="main" class="site-shell page-stack">
    <h1>Your account</h1>
    <div class="account-grid">
        <section class="surface account-card" aria-labelledby="profile-heading">
            <span class="profile-avatar" aria-hidden="true"><?= h($initials) ?></span>
            <h2 id="profile-heading"><?= h($user['name']) ?></h2>
            <p><span class="badge"><?= h($role) ?></span></p>
        </section>
        <div class="form-stack">
            <section class="surface account-card" aria-labelledby="contact-heading">
                <h2 id="contact-heading">Contact details</h2>
                <dl class="contact-details">
                    <div><dt>Email address</dt><dd><?= h($user['email']) ?></dd></div>
                    <div><dt>Phone number</dt><dd><?= h($user['phone'] ?: 'Not provided') ?></dd></div>
                </dl>
            </section>
            <section class="surface account-card" aria-labelledby="security-heading">
                <h2 id="security-heading">Security</h2>
                <div><a class="button button-secondary" href="update.php">Change password</a></div>
            </section>
        </div>
    </div>
</main>
<?php page_end(); ?>
