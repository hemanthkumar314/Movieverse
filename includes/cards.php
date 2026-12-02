<?php
require_once __DIR__ . '/discover.php';

function movie_rows_with_posters(iterable $movies): array
{
    $visible = [];
    foreach ($movies as $row) {
        $poster = $row['poster'] ?? catalog_poster($row['mov_name'], (int) $row['year'], $row['image'] ?? '');
        if ($poster !== null) {
            $row['poster'] = $poster;
            $visible[] = $row;
        }
    }
    return $visible;
}

function movie_card_url(array $movie): string
{
    return isset($movie['mov_id']) ? 'rate.php?id=' . $movie['mov_id'] : $movie['release_source'];
}

function render_movie_pager(string $id, string $label, int $pages): void
{
    if ($pages < 2) {
        return;
    }
    ?>
    <div class="movie-pager" data-movie-pager hidden>
        <button class="button button-secondary" type="button" data-movie-prev aria-controls="<?= h($id) ?>" aria-label="<?= h('Previous ' . $label) ?>">←</button>
        <span data-movie-count role="status" aria-label="<?= h(ucfirst($label) . ' page') ?>">1 / <?= $pages ?></span>
        <button class="button button-secondary" type="button" data-movie-next aria-controls="<?= h($id) ?>" aria-label="<?= h('Next ' . $label) ?>">→</button>
    </div>
    <?php
}

function render_release_pages(array $movies, string $id, string $label): void
{
    $pages = array_chunk($movies, 6);
    if (count($pages) < 2) {
        echo '<div class="release-pages">';
        render_movie_cards($movies);
        echo '</div>';
        return;
    }
    ?>
    <div data-movie-carousel>
        <?php render_movie_pager($id, $label, count($pages)); ?>
        <div id="<?= h($id) ?>" class="release-pages">
            <?php foreach ($pages as $page): ?>
                <div data-movie-page><?php render_movie_cards($page); ?></div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

function render_movie_cards(iterable $movies): void
{
    $movies = movie_rows_with_posters($movies);
    if (!$movies) {
        echo '<p class="empty-state">No movies found.</p>';
        return;
    }
    ?>
    <div class="poster-grid">
    <?php foreach ($movies as $row): ?>
        <article class="poster-card">
            <a href="<?= h(movie_card_url($row)) ?>">
                <div class="poster-art">
                    <img src="<?= h($row['poster']) ?>" alt="" loading="lazy" decoding="async">
                    <?php if (isset($row['imdb']) && $row['imdb'] > 0): ?>
                        <span class="poster-score" aria-label="IMDb score <?= h($row['imdb']) ?>">★ <?= h($row['imdb']) ?></span>
                    <?php endif; ?>
                </div>
                <h3><?= h($row['mov_name']) ?></h3>
                <p><?php if (isset($row['release_date'])): ?>
                    <time datetime="<?= h($row['release_date']) ?>"><?= h($row['release_label']) ?></time><?php if ($row['language'] !== ''): ?> <span aria-hidden="true">·</span> <?= h($row['language']) ?><?php endif; ?>
                <?php else: ?>
                    <?= h($row['year']) ?><?php if ($row['language'] !== ''): ?> <span aria-hidden="true">·</span> <?= h($row['language']) ?><?php endif; ?>
                <?php endif; ?></p>
            </a>
        </article>
    <?php endforeach; ?>
    </div>
    <?php
}
