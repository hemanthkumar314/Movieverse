<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/cards.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['acc'])) { redirect('account.php'); }
    foreach (['genre-value' => 'genre', 'search' => 'q', 'lang-value' => 'language'] as $field => $filter) {
        if (isset($_POST[$field])) {
            $value = trim(input($field));
            if ($value === '' || mb_strlen($value) > 150) { fail(400, 'Enter a valid filter.'); }
            redirect('display.php?' . http_build_query([$filter => $value]));
        }
    }
}

$catalog = catalog_index();
[$recentFrom, $today] = release_window(new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')));
$calendar = [];
foreach (require __DIR__ . '/includes/india_releases.php' as $entry) {
    [$title, $language, $date, $slug] = $entry;
    $calendar[] = [
        'title' => $title, 'catalog_title' => $entry[4] ?? $title, 'date' => $date,
        'language' => $language, 'source' => 'https://boxofficeindex.co/film/' . $slug . '/',
        'imdb_id' => $entry[5] ?? null,
    ];
}
foreach (release_calendar() as $entry) {
    $calendar[] = $entry + ['source' => 'https://www.the-numbers.com' . $entry['source_path']];
}

$released = [];
$upcoming = [];
$releaseRows = [];
foreach ($calendar as $entry) {
    $year = (int) substr($entry['date'], 0, 4);
    $key = film_key($entry['catalog_title'] ?? $entry['title'], $year);
    $movie = $catalog['by_id'][$entry['imdb_id'] ?? ''] ?? $catalog['by_title'][$key] ?? [];
    if (isset($movie['tmdb_id'])) { continue; }
    $row = $movie + ['mov_name' => $entry['title'], 'year' => $year, 'language' => ''];
    if (isset($entry['language'])) {
        $row['language'] = $entry['language'];
    }
    $releaseRows[$key] ??= $row + ['release_date' => $entry['date'], 'release_source' => $entry['source']];
}
foreach ($catalog['ordered'] as $movie) {
    if ($movie['synced_release_date'] !== null) {
        $key = film_key($movie['mov_name'], (int) $movie['year']);
        $releaseRows[$key] = $movie + ['release_date' => $movie['synced_release_date']];
    }
}
foreach ($releaseRows as $key => $row) {
    $row['release_label'] = release_label($row['release_date']);
    if ($row['release_date'] > $today) {
        $upcoming[$key] ??= $row;
    } else {
        $released[$key] ??= $row;
    }
}
usort($released, static fn(array $a, array $b): int =>
    [$b['release_date'], $b['imdb'] ?? 0, $b['mov_name']] <=> [$a['release_date'], $a['imdb'] ?? 0, $a['mov_name']]);
usort($upcoming, static fn(array $a, array $b): int =>
    [$a['release_date'], $a['mov_name']] <=> [$b['release_date'], $b['mov_name']]);

$released = movie_rows_with_posters($released);
$upcoming = movie_rows_with_posters($upcoming);
$recent = array_values(array_filter($released, static fn(array $movie): bool => $movie['release_date'] >= $recentFrom));
$languages = ['Telugu', 'Hindi', 'Tamil'];
$featured = [];
foreach ($recent as $movie) {
    $language = $movie['language'];
    $slot = in_array($language, $languages, true) ? $language : 'International';
    $featured[$slot] ??= $movie;
}
$featured = array_values($featured);
$featureKeys = array_fill_keys(array_map(
    static fn(array $movie): string => film_key($movie['mov_name'], (int) $movie['year']), $featured), true);
foreach (array_merge($released, movie_rows_with_posters($catalog['ordered'])) as $movie) {
    if (count($featured) === 4) { break; }
    $key = film_key($movie['mov_name'], (int) $movie['year']);
    if (!isset($featureKeys[$key])) {
        $featured[] = $movie;
        $featureKeys[$key] = true;
    }
}
$topRated = array_slice(movie_rows_with_posters(
    sql('SELECT * FROM movies WHERE imdb >= 8 ORDER BY imdb DESC, year DESC, mov_id DESC')->get_result()
), 0, 7);
$phases = marvel_collection($catalog['by_title']);
$featuredDetails = require __DIR__ . '/includes/featured_films.php';
$notice = $_SESSION['delete'] ?? $_SESSION['update'] ?? '';
unset($_SESSION['delete'], $_SESSION['update'], $_SESSION['rate']);
page_start('Discover', 'home', true);
?>
<main id="main" class="site-shell page-stack">
    <?php if ($notice !== ''): ?><p class="notice" role="status"><?= h($notice) ?></p><?php endif; ?>
    <section class="featured" aria-labelledby="featured-title">
        <div class="section-title">
            <h1 id="featured-title">Featured movies</h1>
            <nav class="chips" aria-label="Discover by language">
                <?php foreach ($languages as $language): ?>
                    <a class="chip" href="display.php?language=<?= h(rawurlencode($language)) ?>"><?= h($language) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <?php if ($featured): ?>
            <div class="featured-carousel" data-movie-carousel>
                <div id="featured-movies">
                    <?php foreach ($featured as $index => $movie): ?>
                        <?php
                        $extra = $featuredDetails[film_key($movie['mov_name'], (int) $movie['year'])] ?? [];
                        $details = array_replace($extra, array_filter($movie, static fn($value) => $value !== null && $value !== ''));
                        $link = movie_card_url($movie);
                        $imdbUrl = !empty($details['imdb_id']) ? 'https://www.imdb.com/title/' . $details['imdb_id'] . '/ratings/' : null;
                        $score = (float) ($details['imdb'] ?? 0);
                        $genre = trim($details['genre'] ?? '');
                        $cast = $details['cast'] ?? implode(', ', array_filter([$movie['actor'] ?? '', $movie['actress'] ?? '']));
                        ?>
                        <article class="surface feature-panel" data-movie-page<?= $index === 0 ? '' : ' hidden' ?>>
                            <a class="poster-art feature-poster" href="<?= h($link) ?>" aria-label="<?= h($movie['mov_name']) ?>">
                                <img src="<?= h($movie['poster']) ?>" alt=""<?= $index === 0 ? '' : ' loading="lazy"' ?> decoding="async">
                            </a>
                            <div class="feature-copy">
                                <h2><a href="<?= h($link) ?>"><?= h($movie['mov_name']) ?></a></h2>
                                <ul class="feature-meta" aria-label="Movie information">
                                    <li><?php if (isset($movie['release_date'])): ?><time datetime="<?= h($movie['release_date']) ?>"><?= h($movie['release_label']) ?></time><?php else: ?><?= h($movie['year']) ?><?php endif; ?></li>
                                    <?php if ($movie['language'] !== ''): ?><li><?= h($movie['language']) ?></li><?php endif; ?>
                                    <?php if (($details['duration'] ?? 0) > 0): ?><li><?= h($details['duration']) ?> min</li><?php endif; ?>
                                    <?php if ($genre !== ''): ?><li><?= h($genre) ?></li><?php endif; ?>
                                    <?php if ($score > 0 || $imdbUrl !== null): ?>
                                        <?php $rating = $score > 0 ? 'IMDb ' . number_format($score, 1) . '/10' : 'IMDb ratings'; ?>
                                        <li class="badge"><?php if ($imdbUrl !== null): ?><a href="<?= h($imdbUrl) ?>"><?= h($rating) ?></a><?php else: ?><?= h($rating) ?><?php endif; ?></li>
                                    <?php endif; ?>
                                </ul>
                                <?php if (!empty($details['description'])): ?><p class="feature-description"><?= h($details['description']) ?></p><?php endif; ?>
                                <?php if (!empty($details['director']) || $cast !== ''): ?>
                                    <dl class="feature-credits">
                                        <?php if (!empty($details['director'])): ?><div><dt>Director</dt><dd><?= h($details['director']) ?></dd></div><?php endif; ?>
                                        <?php if ($cast !== ''): ?><div><dt>Cast</dt><dd><?= h($cast) ?></dd></div><?php endif; ?>
                                    </dl>
                                <?php endif; ?>
                                <div class="actions">
                                    <a class="button button-secondary" href="<?= h($link) ?>"><?= isset($movie['mov_id']) ? 'Movie details' : 'Release details' ?></a>
                                    <?php if (isset($extra['credits_source'])): ?><a class="text-link" href="<?= h($extra['credits_source']) ?>">Official movie info</a><?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php render_movie_pager('featured-movies', 'featured movies', count($featured)); ?>
            </div>
        <?php else: ?>
            <p class="empty-state">No featured movies available.</p>
        <?php endif; ?>
    </section>

    <form class="search-bar" action="display.php" method="get" role="search" aria-label="Catalog search">
        <input type="search" name="q" aria-label="Search by title, cast, or director" placeholder="Search by title, cast, or director" maxlength="150" required>
        <button class="button button-secondary" type="submit">Search</button>
    </form>

    <section aria-labelledby="recent-title">
        <div class="section-title">
            <div><h2 id="recent-title">Recent releases</h2><p class="muted form-hint">Past three months</p></div>
            <a href="display.php">Browse all movies</a>
        </div>
        <?php render_release_pages($recent, 'recent-movies', 'recent releases'); ?>
    </section>

    <section aria-labelledby="upcoming-title">
        <div class="section-title">
            <div><h2 id="upcoming-title">Upcoming releases</h2><p class="muted form-hint">Dates vary by market and may change.</p></div>
            <div class="actions">
                <a href="https://boxofficeindex.co/upcoming/">India schedule</a>
                <a href="https://www.the-numbers.com/movies/release-schedule">North America schedule</a>
            </div>
        </div>
        <?php render_release_pages($upcoming, 'upcoming-movies', 'upcoming releases'); ?>
    </section>

    <section class="home-shelf" aria-labelledby="top-title">
        <div class="section-title"><h2 id="top-title">Top rated on IMDb</h2><a href="display.php?min_score=8&amp;sort=imdb">View films rated 8+</a></div>
        <?php render_movie_cards($topRated); ?>
    </section>

    <section class="surface marvel-shelf" id="marvel" aria-labelledby="marvel-title">
        <div class="section-title">
            <h2 id="marvel-title">MARVEL</h2>
            <a class="button button-secondary" href="marvel.php">See all Marvel movies <span aria-hidden="true">→</span></a>
        </div>
        <ul class="collection-grid">
            <?php foreach (array_intersect_key($phases, array_flip(range(1, 5))) as $phase => $films): ?>
                <?php $film = reset($films); ?>
                <li>
                    <a class="collection-tile" href="marvel.php#phase-<?= $phase ?>">
                        <div class="poster-art"><img src="<?= h($film['poster']) ?>" alt="" loading="lazy" decoding="async"></div>
                        <h3><?= h($film['title']) ?></h3>
                        <p class="muted">Phase <?= $phase ?> · <?= h($film['year']) ?></p>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
</main>
<?php page_end(); ?>
