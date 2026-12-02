<?php
require_once __DIR__ . '/app.php';

function page_start(string $title, string $active = '', bool $signedIn = false): void
{
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#11110f">
    <link rel="stylesheet" href="css/site.css">
    <title><?= h($title) ?> · MovieVerse</title>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
    <div class="site-shell nav-inner">
        <a class="brand" href="<?= $signedIn ? 'welcome.php' : 'index.php' ?>">
            <span class="brand-mark" aria-hidden="true">▶</span> Movie<span>Verse</span>
        </a>
        <?php if ($signedIn): ?>
            <nav class="site-nav" aria-label="Main navigation">
                <a href="welcome.php"<?= $active === 'home' ? ' aria-current="page"' : '' ?>>Discover</a>
                <a href="display.php"<?= $active === 'browse' ? ' aria-current="page"' : '' ?>>Browse</a>
            </nav>
            <?php require __DIR__ . '/account_menu.php'; ?>
        <?php else: ?>
            <a class="nav-signin" href="index.php">Sign in</a>
        <?php endif; ?>
    </div>
</header>
    <?php
}

function page_end(): void
{
    ?>
<?php if (isset($_SESSION['user_id'])): ?>
    <footer class="site-shell movie-credits" aria-label="Data credits">
        <a href="https://www.themoviedb.org"><img src="images/tmdb-logo.svg" width="44" alt="TMDB"></a>
        <p>This product uses the TMDB API but is not endorsed or certified by TMDB.</p>
    </footer>
<?php endif; ?>
<script src="data.js" defer></script>
</body>
</html>
    <?php
}

function password_field(string $id, string $name, string $label, string $autocomplete): void
{
    ?>
<div class="field">
    <label for="<?= h($id) ?>"><?= h($label) ?></label>
    <div class="password-field">
        <input id="<?= h($id) ?>" type="password" name="<?= h($name) ?>" autocomplete="<?= h($autocomplete) ?>"
            <?= $autocomplete === 'new-password' ? 'minlength="12" maxlength="72"' : '' ?> required>
        <button type="button" data-password-toggle aria-controls="<?= h($id) ?>" aria-label="Show <?= h(strtolower($label)) ?>"
            aria-pressed="false" hidden>Show</button>
    </div>
</div>
    <?php
}
