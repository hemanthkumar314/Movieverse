<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/cards.php';
require_login();
$search = mb_substr(trim(input('q', $_GET)), 0, 150);
$language = input('language', $_GET);
$genre = input('genre', $_GET);
$year = input('year', $_GET);
$sort = input('sort', $_GET);
$minScore = input('min_score', $_GET);
$scores = ['6' => '6+', '7' => '7+', '8' => '8+', '9' => '9+'];
$minScore = isset($scores[$minScore]) ? $minScore : '';
$sorts = [
    'newest' => ['Newest first', 'year DESC, mov_id DESC'],
    'imdb' => ['Highest IMDb score', 'imdb DESC, mov_id DESC'],
    'title' => ['Title A–Z', 'mov_name ASC, mov_id ASC'],
    'boxoffice' => ['Highest worldwide gross', 'worldwide_gross_usd DESC, year DESC, mov_id DESC'],
];
$sort = isset($sorts[$sort]) ? $sort : 'newest';

$languages = [];
$genres = [];
$years = [];
foreach (sql('SELECT DISTINCT language, genre, year FROM movies')->get_result() as $movie) {
    $years[$movie['year']] = (string) $movie['year'];
    if ($movie['language'] !== '') {
        $languages[$movie['language']] = $movie['language'];
    }
    foreach (preg_split('~[,/]~', $movie['genre']) as $label) {
        $label = trim($label);
        if ($label !== '') {
            $genres[mb_strtolower($label)] = $label;
        }
    }
}
natcasesort($languages);
natcasesort($genres);
krsort($years, SORT_NUMERIC);
$language = $languages[$language] ?? '';
$genre = $genres[mb_strtolower($genre)] ?? '';
$year = $years[$year] ?? '';

$conditions = [];
$parameters = [];
if ($search !== '') {
    $term = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    $conditions[] = "(mov_name LIKE ? ESCAPE '!' OR actor LIKE ? ESCAPE '!' OR actress LIKE ? ESCAPE '!' OR director LIKE ? ESCAPE '!')";
    array_push($parameters, $term, $term, $term, $term);
}
if ($language !== '') {
    $conditions[] = 'language = ?';
    $parameters[] = $language;
}
if ($genre !== '') {
    $conditions[] = 'genre REGEXP ?';
    $parameters[] = '(^|[,/])[[:space:]]*' . preg_quote($genre) . '[[:space:]]*([,/]|$)';
}
if ($minScore !== '') {
    $conditions[] = 'imdb >= ?';
    $parameters[] = $minScore;
}
if ($year !== '') {
    $conditions[] = 'year = ?';
    $parameters[] = $year;
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$result = movie_rows_with_posters(sql('SELECT movies.*, movie_catalog_sources.worldwide_gross_usd FROM movies
    LEFT JOIN movie_catalog_sources USING (mov_id)' . $where . ' ORDER BY ' . $sorts[$sort][1],
    str_repeat('s', count($parameters)), $parameters)->get_result());

$filters = array_filter(['q' => $search, 'genre' => $genre, 'language' => $language, 'year' => $year,
    'min_score' => $minScore, 'sort' => $sort === 'newest' ? '' : $sort], fn($value) => $value !== '');
$filterLabels = ['q' => 'Search', 'genre' => 'Genre', 'language' => 'Language', 'year' => 'Year', 'min_score' => 'IMDb', 'sort' => 'Sort'];
$filterValues = ['q' => $search, 'genre' => $genre, 'language' => $language, 'year' => $year,
    'min_score' => $scores[$minScore] ?? '', 'sort' => $sorts[$sort][0]];
$quickGenres = ['action', 'comedy', 'drama', 'romance', 'thriller'];
page_start('Browse movies', 'browse', true);
?>
<main id="main" class="site-shell page-stack">
<header class="catalog-head">
    <h1>Browse movies</h1>
</header>
<form class="surface catalog-filters" action="display.php" method="get" aria-label="Movie filters">
    <label class="field catalog-search">Search
        <input type="search" name="q" maxlength="150" value="<?= h($search) ?>" placeholder="Title, cast, or director">
    </label>
    <label class="field">Language
        <select name="language">
            <option value="">All languages</option>
            <?php foreach ($languages as $label): ?>
                <option value="<?= h($label) ?>"<?= $language === $label ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">Genre
        <select name="genre">
            <option value="">All genres</option>
            <?php foreach ($genres as $label): ?>
                <option value="<?= h($label) ?>"<?= $genre === $label ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">Release year
        <select name="year">
            <option value="">All years</option>
            <?php foreach ($years as $label): ?>
                <option value="<?= h($label) ?>"<?= $year === $label ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">Minimum IMDb
        <select name="min_score">
            <option value="">Any score</option>
            <?php foreach ($scores as $key => $label): ?>
                <option value="<?= h($key) ?>"<?= $minScore === (string) $key ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">Sort by
        <select name="sort">
            <?php foreach ($sorts as $key => [$label]): ?>
                <option value="<?= h($key) ?>"<?= $sort === $key ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <div class="actions">
        <button class="button" type="submit">Apply filters</button>
        <?php if ($filters): ?><a class="text-link" href="display.php">Clear all</a><?php endif; ?>
    </div>
</form>
<nav class="chips" aria-label="Quick genre filters">
    <?php foreach ($quickGenres as $key): ?>
        <?php if (!isset($genres[$key])) { continue; } ?>
        <?php
        $label = $genres[$key];
        $selected = $genre === $label;
        $next = $selected ? array_diff_key($filters, ['genre' => true]) : array_replace($filters, ['genre' => $label]);
        ?>
        <a class="chip<?= $selected ? ' chip-active' : '' ?>" href="<?= h('display.php?' . http_build_query($next)) ?>"
            <?= $selected ? 'aria-current="true" aria-label="Remove ' . h($label) . ' genre filter"' : '' ?>><?= h($label) ?></a>
    <?php endforeach; ?>
</nav>
<section aria-labelledby="results-heading"><div class="filter-summary">
    <h2 id="results-heading"><?= count($result) ?> <?= count($result) === 1 ? 'movie' : 'movies' ?></h2>
    <?php if ($filters): ?>
        <ul class="chips" aria-label="Applied filters">
            <?php foreach ($filters as $key => $value): ?>
                <?php $remaining = array_diff_key($filters, [$key => true]); ?>
                <li><a class="chip chip-active" href="<?= h('display.php?' . http_build_query($remaining)) ?>"
                    aria-label="Remove <?= h($filterLabels[$key]) ?> filter <?= h($filterValues[$key]) ?>">
                    <?= h($filterLabels[$key]) ?>: <?= h($filterValues[$key]) ?> <span aria-hidden="true">×</span>
                </a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    </div>
<?php if (!$result): ?>
        <p class="empty-state">No movies match these filters. <a href="display.php">Clear filters</a></p>
    <?php else: ?>
        <?php render_movie_cards($result); ?>
    <?php endif; ?>
</section>
</main>
<?php page_end(); ?>
