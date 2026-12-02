<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/discover.php';
require_login();

$phases = marvel_collection(catalog_index()['by_title']);
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$dates = array_column(release_calendar(), 'date', 'title');

if (isset($_GET['phase']) || isset($_GET['film'])) {
    $phase = filter_var(input('phase', $_GET), FILTER_VALIDATE_INT);
    $position = filter_var(input('film', $_GET), FILTER_VALIDATE_INT);
    $film = $phases[$phase][$position] ?? null;
    if ($film === null) {
        fail(404, 'Marvel movie not found.');
    }
    $movie = $film['movie'];
    $scheduled = $dates[$film['title']] ?? null;
    page_start($film['title'], 'home', true);
    ?>
    <main id="main" class="site-shell page-stack">
        <a class="text-link" href="marvel.php#phase-<?= $phase ?>">Back to Phase <?= $phase ?></a>
        <article class="surface movie-hero">
            <img class="movie-poster" src="<?= h($film['poster']) ?>" alt="">
            <div class="movie-copy">
                <p class="muted">Marvel · Phase <?= $phase ?></p>
                <h1><?= h($film['title']) ?></h1>
                <p class="muted">
                    <?php if ($scheduled !== null && $scheduled > $today): ?>
                        Scheduled <time datetime="<?= h($scheduled) ?>"><?= h(release_label($scheduled)) ?></time>
                    <?php else: ?>
                        <?= h($film['year']) ?>
                    <?php endif; ?>
                    <?php if (!empty($movie['duration'])): ?> · <?= h($movie['duration']) ?> min<?php endif; ?>
                    <?php if (!empty($movie['director'])): ?> · Directed by <?= h($movie['director']) ?><?php endif; ?>
                </p>
                <p><?= h($film['synopsis']) ?></p>
                <?php if ($movie !== null): ?>
                    <a class="button button-secondary" href="rate.php?id=<?= h($movie['mov_id']) ?>">View ratings and reviews</a>
                <?php endif; ?>
            </div>
        </article>
    </main>
    <?php
    page_end();
    return;
}

page_start('Marvel movies', 'home', true);
?>
<main id="main" class="site-shell page-stack">
    <header class="collection-header">
        <a class="text-link" href="welcome.php#marvel">Back to Discover</a>
        <h1>Marvel movies</h1>
        <p class="muted">The Marvel Cinematic Universe in theatrical release order.</p>
        <a class="text-link" href="https://www.disneyplus.com/en-gb/explore/articles/marvel-movies-in-order">Disney+ viewing guide</a>
    </header>
    <div class="phase-layout">
        <aside class="phase-sidebar">
            <nav class="surface phase-nav" aria-label="Marvel phases">
                <?php foreach ($phases as $phase => $films): ?>
                    <a href="#phase-<?= $phase ?>">Phase <?= $phase ?></a>
                <?php endforeach; ?>
            </nav>
        </aside>
        <div class="phase-content">
            <?php foreach ($phases as $phase => $films): ?>
                <section id="phase-<?= $phase ?>" aria-labelledby="phase-heading-<?= $phase ?>">
                    <div class="section-title"><h2 id="phase-heading-<?= $phase ?>">Phase <?= $phase ?></h2></div>
                    <ul class="collection-grid">
                        <?php foreach ($films as $position => $film): ?>
                            <?php $scheduled = $dates[$film['title']] ?? null; ?>
                            <li>
                                <a class="collection-tile" href="marvel.php?phase=<?= $phase ?>&amp;film=<?= $position ?>">
                                    <div class="poster-art"><img src="<?= h($film['poster']) ?>" alt="" loading="lazy" decoding="async"></div>
                                    <h3><?= h($film['title']) ?></h3>
                                    <p class="muted"><?= $scheduled !== null && $scheduled > $today ? 'Scheduled ' . h(release_label($scheduled)) : h($film['year']) ?></p>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        </div>
    </div>
</main>
<?php page_end(); ?>
