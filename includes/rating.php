<?php
require_once __DIR__ . '/app.php';

function save_rating(int $userId, int $movieId, string $value): void
{
    $score = rating_value($value);
    if ($score === null) {
        throw new InvalidArgumentException('Enter a rating from 1 to 10 with at most one decimal place.');
    }
    sql('INSERT INTO user_ratings (user_id, mov_id, score) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score)',
        'iid', [$userId, $movieId, $score]);
}
