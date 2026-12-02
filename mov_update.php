<?php
require_once __DIR__ . '/includes/layout.php';
require_login(true);
$id = positive_id(input('mov-id'));
$movie = movie($id);
$imported = sql('SELECT mov_id FROM movie_catalog_sources WHERE mov_id = ? UNION SELECT mov_id FROM movie_release_sync WHERE mov_id = ?',
    'ii', [$id, $id])->get_result()->num_rows > 0;
$metadataRequired = $imported ? '' : ' required';
$errorMessage = '';
$classifications = ['U', 'U/A', 'A', 'S', 'UA7+', 'UA13+', 'UA16+'];
$submitted = isset($_POST['submit']);
if ($submitted) {
    $newPoster = null;
    try {
        $textLimits = ['mov_name' => 100, 'description' => 800, 'actor' => 100, 'actress' => 100,
            'director' => 100, 'genre' => 35, 'language' => 20];
        foreach ($textLimits as $field => $limit) {
            $movie[$field] = trim(input($field));
            if (($movie[$field] === '' && (!$imported || $field === 'mov_name')) || mb_strlen($movie[$field]) > $limit) {
                throw new InvalidArgumentException('Complete each field within its maximum length.');
            }
        }
        $year = filter_var(input('year'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1888, 'max_range' => 2100]]);
        $durationInput = input('duration');
        $duration = $imported && $durationInput === '' ? 0
            : filter_var($durationInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1440]]);
        $imdb = filter_var(input('imdb'), FILTER_VALIDATE_FLOAT);
        $classification = input('rating');
        if ($year === false || $duration === false || $imdb === false || !is_finite($imdb) || $imdb < 0 || $imdb > 10
            || (!($imported && $classification === '') && !in_array($classification, $classifications, true))) {
            throw new InvalidArgumentException('Check the year, runtime, IMDb score, and age classification.');
        }
        if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $newPoster = save_poster($_FILES['image']);
        }
        sql('UPDATE movies SET mov_name=?, description=?, actor=?, actress=?, director=?, image=?, year=?, rating=?, duration=?, imdb=?, genre=?, language=? WHERE mov_id=?',
            'ssssssisidssi', [$movie['mov_name'], $movie['description'], $movie['actor'], $movie['actress'], $movie['director'],
                $newPoster ?? $movie['image'], $year, $classification, $duration, $imdb, $movie['genre'], $movie['language'], $id]);
        $_SESSION['update'] = 'Updated successfully';
        redirect('welcome.php');
    } catch (Throwable $error) {
        if ($newPoster !== null) { discard_new_poster($newPoster); }
        if (!$error instanceof InvalidArgumentException) { throw $error; }
        $errorMessage = $error->getMessage();
        http_response_code(422);
    }
}
page_start('Edit movie', '', true);
?>
<main id="main" class="site-shell page-stack">
    <section class="surface form-stack edit-width" aria-labelledby="edit-title">
        <p class="kicker">Edit movie</p>
        <h1 id="edit-title"><?= h($movie['mov_name']) ?></h1>
        <?php if ($errorMessage !== ''): ?><p class="notice notice-error" role="alert"><?= h($errorMessage) ?></p><?php endif; ?>
        <form class="form-stack" action="mov_update.php" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="mov-id" value="<?= h($id) ?>">
            <div class="field-grid">
                <label class="field">Movie name<input name="mov_name" value="<?= h($movie['mov_name']) ?>" maxlength="100" required></label>
                <label class="field">Actor<input name="actor" value="<?= h($movie['actor']) ?>" maxlength="100"<?= $metadataRequired ?>></label>
                <label class="field">Actress<input name="actress" value="<?= h($movie['actress']) ?>" maxlength="100"<?= $metadataRequired ?>></label>
                <label class="field">Director<input name="director" value="<?= h($movie['director']) ?>" maxlength="100"<?= $metadataRequired ?>></label>
                <label class="field">Year<input name="year" type="number" min="1888" max="2100" value="<?= h($submitted ? input('year') : $movie['year']) ?>" required></label>
                <label class="field">Age classification
                    <?php $selectedRating = $submitted ? input('rating') : $movie['rating']; ?>
                    <select name="rating"<?= $metadataRequired ?>>
                        <option value=""><?= $imported ? 'Not provided' : 'Choose a classification' ?></option>
                        <?php foreach ($classifications as $classification): ?>
                            <option<?= $classification === $selectedRating ? ' selected' : '' ?>><?= h($classification) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field">Duration (minutes)<input name="duration" type="number" min="1" max="1440" value="<?= h($submitted ? input('duration') : ($movie['duration'] ?: '')) ?>"<?= $metadataRequired ?>></label>
                <label class="field">IMDb score<input name="imdb" type="number" min="0" max="10" step="any" value="<?= h($submitted ? input('imdb') : $movie['imdb']) ?>" required></label>
                <label class="field">Genre<input name="genre" value="<?= h($movie['genre']) ?>" maxlength="35"<?= $metadataRequired ?>></label>
                <label class="field">Language<input name="language" value="<?= h($movie['language']) ?>" maxlength="20"<?= $metadataRequired ?>></label>
                <label class="field full-width">Description
                    <textarea name="description" rows="5" maxlength="800"<?= $metadataRequired ?>><?= h($movie['description']) ?></textarea>
                </label>
                <div class="field full-width">
                    <label for="image">New poster (optional)</label>
                    <input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-describedby="poster-help">
                    <p id="poster-help" class="form-hint">JPEG, PNG, or WebP up to 5 MB. Leave blank to keep the current image.</p>
                </div>
            </div>
            <div class="actions">
                <button class="button" type="submit" name="submit">Save changes</button>
                <a class="text-link" href="rate.php?id=<?= h($id) ?>">Cancel</a>
            </div>
        </form>
    </section>
</main>
<?php page_end(); ?>
