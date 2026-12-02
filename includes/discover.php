<?php
require_once __DIR__ . '/app.php';

function catalog_index(): array
{
    $ids = [];
    $titles = [];
    $ordered = sql('SELECT movies.*, COALESCE(sources.imdb_id, synced.imdb_id) AS imdb_id,
        synced.tmdb_id, synced.release_date AS synced_release_date FROM movies
        LEFT JOIN movie_catalog_sources sources USING (mov_id)
        LEFT JOIN movie_release_sync synced USING (mov_id)
        ORDER BY year DESC, mov_id DESC')->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($ordered as $movie) {
        if ($movie['imdb_id'] !== null) {
            $ids[$movie['imdb_id']] = $movie;
        }
        $titles[film_key($movie['mov_name'], (int) $movie['year'])] ??= $movie;
    }
    return ['by_id' => $ids, 'by_title' => $titles, 'ordered' => $ordered];
}

function film_key(string $title, int $year): string
{
    $title = str_replace('&', ' and ', mb_strtolower($title));
    return $year . ':' . preg_replace('/[^\p{L}\p{N}]+/u', '', $title);
}

function release_window(DateTimeImmutable $today): array
{
    $month = $today->modify('first day of this month')->modify('-3 months');
    $start = $month->setDate((int) $month->format('Y'), (int) $month->format('m'),
        min((int) $today->format('d'), (int) $month->format('t')));
    return [$start->format('Y-m-d'), $today->format('Y-m-d')];
}

function release_calendar(): array
{
    return json_decode(file_get_contents(__DIR__ . '/../DataBase/release_calendar.json'), true, 512, JSON_THROW_ON_ERROR);
}

function release_label(string $date): string
{
    return (new DateTimeImmutable($date))->format('M j, Y');
}

function catalog_poster(string $title, int $year, string $stored = ''): ?string
{
    $poster = movie_image($stored);
    if ($poster !== 'images/poster-placeholder.svg') {
        return $poster;
    }
    static $art = null;
    if ($art === null) {
        $art = [];
        $path = __DIR__ . '/../DataBase/poster_catalog.json';
        foreach (is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [] as $record) {
            $art[film_key($record['title'], $record['year'])] = $record['image'];
        }
    }
    $poster = movie_image($art[film_key($title, $year)] ?? '');
    return $poster === 'images/poster-placeholder.svg' ? null : $poster;
}

function marvel_collection(array $catalog): array
{
    $phases = [];
    foreach (require __DIR__ . '/marvel_films.php' as $phase => $films) {
        foreach ($films as $index => [$title, $year, $synopsis]) {
            $movie = $catalog[film_key($title, $year)] ?? null;
            $poster = catalog_poster($title, $year, $movie['image'] ?? '');
            if ($poster !== null) {
                $phases[$phase][$index + 1] = compact('title', 'year', 'synopsis', 'poster', 'movie');
            }
        }
    }
    return $phases;
}
