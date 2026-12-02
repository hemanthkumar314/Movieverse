<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/rating.php';
require_once __DIR__ . '/includes/discover.php';
require_login();
$isMember = $_SESSION['type'] === 'User';
$userId = $_SESSION['user_id'];
$id = positive_id(isset($_POST['mov-id']) ? input('mov-id') :
    (isset($_POST['mov-value']) ? input('mov-value') : input('id', $_GET)));
$movie = movie($id);
$poster = catalog_poster($movie['mov_name'], (int) $movie['year'], $movie['image']) ?? 'images/poster-placeholder.svg';
$catalogSource = sql('SELECT * FROM movie_catalog_sources WHERE mov_id = ?', 'i', [$id])->get_result()->fetch_assoc();
$releaseSource = sql('SELECT release_date, imdb_id FROM movie_release_sync WHERE mov_id = ?', 'i', [$id])->get_result()->fetch_assoc();
$movieUrl = 'rate.php?id=' . $id;
$ratingError = '';
$reviewError = '';
$reviewDraft = null;

if (isset($_POST['submit']) || isset($_POST['review_action'])) {
    if (!$isMember) { fail(403, 'Only member accounts can rate or review movies.'); }
    if (isset($_POST['submit'])) {
        try {
            save_rating($userId, $id, input('rate'));
            $_SESSION['movie_notice'][$id] = 'Rating saved.';
            redirect($movieUrl);
        } catch (InvalidArgumentException $error) {
            $ratingError = $error->getMessage();
            http_response_code(422);
        }
    } elseif (input('review_action') === 'delete') {
        sql('DELETE FROM movie_reviews WHERE user_id = ? AND mov_id = ?', 'ii', [$userId, $id]);
        $_SESSION['movie_notice'][$id] = 'Review removed.';
        redirect($movieUrl . '#reviews');
    } elseif (input('review_action') === 'save') {
        $reviewDraft = trim(input('review'));
        if ($reviewDraft === '' || !mb_check_encoding($reviewDraft, 'UTF-8') || mb_strlen($reviewDraft) > 1000) {
            $reviewError = 'Enter a written review of 1 to 1,000 characters.';
            http_response_code(422);
        } else {
            sql('INSERT INTO movie_reviews (user_id, mov_id, body) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE body = VALUES(body)',
                'iis', [$userId, $id, $reviewDraft]);
            $_SESSION['movie_notice'][$id] = 'Review saved.';
            redirect($movieUrl . '#reviews');
        }
    } else {
        fail(400, 'Unknown review action.');
    }
}

$notice = $_SESSION['movie_notice'][$id] ?? '';
unset($_SESSION['movie_notice'][$id]);
$summary = sql('SELECT ROUND(AVG(score), 1) AS average_score, COUNT(*) AS votes FROM user_ratings WHERE mov_id = ?',
    'i', [$id])->get_result()->fetch_assoc();
$existing = null;
$ownReview = null;
if ($isMember) {
    $existing = sql('SELECT score FROM user_ratings WHERE user_id = ? AND mov_id = ?', 'ii', [$userId, $id])->get_result()->fetch_assoc();
    $ownReview = sql('SELECT body FROM movie_reviews WHERE user_id = ? AND mov_id = ?', 'ii', [$userId, $id])->get_result()->fetch_assoc();
}
$reviewCount = (int) sql('SELECT COUNT(*) FROM movie_reviews WHERE mov_id = ?', 'i', [$id])->get_result()->fetch_row()[0];
$pageSize = 12;
$pageCount = max(1, (int) ceil($reviewCount / $pageSize));
$requestedPage = filter_var(input('reviews_page', $_GET), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$reviewPage = min($pageCount, $requestedPage ?: 1);
$reviews = sql('SELECT r.body, r.updated_at, u.name, v.score FROM movie_reviews r
    JOIN user_details u ON u.user_id = r.user_id
    LEFT JOIN user_ratings v ON v.user_id = r.user_id AND v.mov_id = r.mov_id
    WHERE r.mov_id = ? ORDER BY r.updated_at DESC, r.user_id DESC LIMIT ? OFFSET ?',
    'iii', [$id, $pageSize, ($reviewPage - 1) * $pageSize])->get_result();

page_start($movie['mov_name'], 'browse', true);
?>
<main id="main" class="site-shell page-stack">
    <a class="text-link" href="display.php">← Browse movies</a>
    <?php if ($notice !== ''): ?><p class="notice" role="status"><?= h($notice) ?></p><?php endif; ?>
    <section class="movie-hero surface" aria-labelledby="movie-title">
        <img class="movie-poster" src="<?= h($poster) ?>" alt="">
        <div class="movie-copy">
            <?php if ($movie['genre'] !== ''): ?><p class="kicker"><?= h($movie['genre']) ?></p><?php endif; ?>
            <h1 id="movie-title"><?= h($movie['mov_name']) ?></h1>
            <?php
            $metadata = array_filter([$movie['year'], $movie['duration'] > 0 ? $movie['duration'] . ' min' : '',
                $movie['language'], $movie['rating']]);
            $cast = array_filter([$movie['actor'], $movie['actress']]);
            ?>
            <p class="muted"><?= h(implode(' · ', $metadata)) ?></p>
            <?php if (!empty($releaseSource['release_date'])): ?>
                <p class="muted">Release date <time datetime="<?= h($releaseSource['release_date']) ?>"><?= h(release_label($releaseSource['release_date'])) ?></time></p>
            <?php endif; ?>
            <div class="actions">
                <?php if ($movie['imdb'] > 0): ?>
                    <span class="badge">IMDb <?= h($movie['imdb']) ?></span>
                <?php elseif (!empty($releaseSource['imdb_id'])): ?>
                    <a class="badge" href="https://www.imdb.com/title/<?= h($releaseSource['imdb_id']) ?>/ratings/">IMDb ratings</a>
                <?php endif; ?>
                <span class="badge"><?= $summary['votes'] ? 'Community ' . h($summary['average_score']) . '/10' : 'No community ratings yet' ?></span>
                <?php if ($summary['votes']): ?><span class="muted"><?= h($summary['votes']) ?> <?= (int) $summary['votes'] === 1 ? 'vote' : 'votes' ?></span><?php endif; ?>
            </div>
            <?php if ($movie['description'] !== ''): ?><p><?= h($movie['description']) ?></p><?php endif; ?>
            <?php if ($cast): ?><p><strong>Cast</strong> <?= h(implode(', ', $cast)) ?></p><?php endif; ?>
            <?php if ($movie['director'] !== ''): ?><p><strong>Director</strong> <?= h($movie['director']) ?></p><?php endif; ?>
            <?php if ($catalogSource): ?>
                <p><strong>Worldwide box office</strong> US$<?= h(number_format((int) $catalogSource['worldwide_gross_usd'])) ?>
                    · #<?= h($catalogSource['worldwide_rank']) ?> for <?= h($movie['year']) ?></p>
                <p class="form-hint">
                    <a href="https://www.boxofficemojo.com<?= h($catalogSource['box_office_path']) ?>">Box Office Mojo</a>
                    · <?= h(number_format((int) $catalogSource['imdb_votes'])) ?> IMDb votes
                    · Catalog snapshot <?= h($catalogSource['snapshot_date']) ?>
                </p>
                <p class="form-hint">Information courtesy of <a href="https://www.imdb.com/title/<?= h($catalogSource['imdb_id']) ?>/">IMDb</a> (https://www.imdb.com). Used with permission.</p>
            <?php endif; ?>
            <?php if (!$isMember): ?>
                <form action="edit.php" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="mov-value" value="<?= h($id) ?>">
                    <button class="button button-secondary" type="submit">Manage movie</button>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <div class="<?= $isMember ? 'review-grid' : '' ?>">
        <section class="surface" id="reviews" aria-labelledby="reviews-title">
            <div class="section-title">
                <h2 id="reviews-title">Community reviews <span class="muted">(<?= $reviewCount ?>)</span></h2>
                <?php if ($isMember): ?><a href="#write-heading"><?= $ownReview ? 'Edit your review' : 'Write a review' ?></a><?php endif; ?>
            </div>
            <div class="review-list">
                <?php foreach ($reviews as $review): ?>
                    <article class="review-entry">
                        <header>
                            <h3><?= h($review['name']) ?></h3>
                            <?php if ($review['score'] !== null): ?><span class="badge"><?= h($review['score']) ?>/10</span><?php endif; ?>
                            <time datetime="<?= h(substr($review['updated_at'], 0, 10)) ?>"><?= h(date('M j, Y', strtotime($review['updated_at']))) ?></time>
                        </header>
                        <p><?= h($review['body']) ?></p>
                    </article>
                <?php endforeach; ?>
                <?php if (!$reviewCount): ?><p class="empty-state">No written reviews yet.</p><?php endif; ?>
                <?php if ($pageCount > 1): ?>
                    <nav class="actions" aria-label="Review pages">
                        <?php if ($reviewPage > 1): ?><a class="text-link" href="<?= h($movieUrl . '&reviews_page=' . ($reviewPage - 1)) ?>#reviews">Previous</a><?php endif; ?>
                        <span class="muted">Page <?= $reviewPage ?> of <?= $pageCount ?></span>
                        <?php if ($reviewPage < $pageCount): ?><a class="text-link" href="<?= h($movieUrl . '&reviews_page=' . ($reviewPage + 1)) ?>#reviews">Next</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>
        </section>
        <?php if ($isMember): ?>
            <div>
                <section class="surface" aria-labelledby="rating-heading">
                    <form class="form-stack" action="<?= h($movieUrl) ?>" method="post">
                        <h2 id="rating-heading">Your rating</h2>
                        <?php if ($ratingError !== ''): ?><p class="notice notice-error" role="alert"><?= h($ratingError) ?></p><?php endif; ?>
                        <?= csrf_field() ?>
                        <label class="field rating-field">Score (1 to 10)
                            <input type="number" name="rate" min="1" max="10" step="0.1" value="<?= h($existing['score'] ?? '') ?>" required>
                        </label>
                        <div><button class="button button-secondary" type="submit" name="submit">Save rating</button></div>
                    </form>
                </section>
                <section class="surface form-stack" aria-labelledby="write-heading">
                    <h2 id="write-heading"><?= $ownReview ? 'Edit your review' : 'Write a review' ?></h2>
                    <?php if ($reviewError !== ''): ?><p class="notice notice-error" role="alert"><?= h($reviewError) ?></p><?php endif; ?>
                    <form class="form-stack" action="<?= h($movieUrl) ?>" method="post">
                        <?= csrf_field() ?>
                        <label class="field">Your review
                            <textarea name="review" rows="5" maxlength="1000" aria-describedby="review-hint" required><?= h($reviewDraft ?? $ownReview['body'] ?? '') ?></textarea>
                        </label>
                        <p class="form-hint" id="review-hint">Up to 1,000 characters. Other members can see your username and review.</p>
                        <div><button class="button" type="submit" name="review_action" value="save">Save review</button></div>
                    </form>
                    <?php if ($ownReview): ?>
                        <form action="<?= h($movieUrl) ?>" method="post">
                            <?= csrf_field() ?>
                            <button class="button button-danger" type="submit" name="review_action" value="delete">Remove review</button>
                        </form>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php page_end(); ?>
