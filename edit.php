<?php
require_once __DIR__ . '/includes/layout.php';
require_login(true);
$id = positive_id(input('mov-value'));
$movie = movie($id);
if (input('action') === 'delete') {
    sql('DELETE FROM movies WHERE mov_id = ?', 'i', [$id]);
    $_SESSION['delete'] = 'Deleted successfully';
    redirect('welcome.php');
}
page_start('Manage movie', '', true);
?>
<main id="main" class="site-shell page-stack">
    <section class="surface form-stack narrow" aria-labelledby="manage-title">
        <p class="kicker">Manage movie</p>
        <h1 id="manage-title"><?= h($movie['mov_name']) ?></h1>
        <form action="mov_update.php" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="mov-id" value="<?= h($id) ?>">
            <button class="button" type="submit">Edit details</button>
        </form>
        <details class="danger-panel">
            <summary>Delete movie</summary>
            <form action="edit.php" method="post" class="form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="mov-value" value="<?= h($id) ?>">
                <input type="hidden" name="action" value="delete">
                <p>This permanently deletes the movie and its ratings and reviews.</p>
                <div><button class="button button-danger" type="submit">Permanently delete movie</button></div>
            </form>
        </details>
        <a class="text-link" href="rate.php?id=<?= h($id) ?>">← Back to movie</a>
    </section>
</main>
<?php page_end(); ?>
