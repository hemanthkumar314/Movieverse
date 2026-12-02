<?php
require_once __DIR__ . '/layout.php';
$signedIn = isset($_SESSION['user_id']);
$heading = [
    400 => 'Check your request',
    403 => 'Access denied',
    404 => 'Page not found',
    405 => 'Action unavailable',
    500 => 'Something went wrong',
][$status] ?? 'Request unsuccessful';
page_start($heading, '', $signedIn);
?>
<main id="main" class="site-shell page-stack">
    <section class="surface form-stack narrow" aria-labelledby="error-title">
        <h1 id="error-title"><?= h($heading) ?></h1>
        <p class="muted"><?= h($message) ?></p>
        <div><a class="button button-secondary" href="<?= $signedIn ? 'welcome.php' : 'index.php' ?>">
            <?= $signedIn ? 'Back to Discover' : 'Back to sign in' ?>
        </a></div>
    </section>
</main>
<?php page_end(); ?>
