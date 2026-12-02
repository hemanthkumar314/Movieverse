<?php
declare(strict_types=1);

require_once __DIR__ . '/discover.php';

function tmdb_request(string $url, array $headers, int $limit): string
{
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $curl = curl_init($url);
        $body = '';
        curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body, $limit): int {
                if (strlen($body) + strlen($chunk) > $limit) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curlCode = curl_errno($curl);
        curl_close($curl);
        if ($ok && $status === 200) {
            return $body;
        }
        $transient = $status === 0 || $status === 408 || $status === 429 || $status >= 500;
        if (!$transient || $attempt === 3) {
            throw new RuntimeException("TMDB request failed (HTTP $status, cURL $curlCode).", $status);
        }
        sleep($status === 429 ? 5 * $attempt : $attempt);
    }
}

function tmdb_poster(string $path): string
{
    $relative = 'uploads/' . substr(hash('sha256', 'tmdb:' . $path), 0, 32) . '.jpg';
    if (env_value('APP_POSTER_STORE') === 'database' && movie_image($relative) === $relative) {
        return $relative;
    }
    $target = __DIR__ . '/../' . $relative;
    if (is_file($target)) {
        return $relative;
    }
    $bytes = tmdb_request('https://image.tmdb.org/t/p/w500' . $path, ['Accept: image/jpeg'], 2_000_000);
    $image = @getimagesizefromstring($bytes);
    if ($image === false || $image[2] !== IMAGETYPE_JPEG || $image[0] < 100 || $image[1] <= $image[0]) {
        throw new RuntimeException('TMDB returned an invalid poster.');
    }
    if (env_value('APP_POSTER_STORE') === 'database') {
        store_database_poster(basename($relative), 'image/jpeg', $bytes);
        return $relative;
    }
    $temp = tempnam(dirname($target), '.tmdb-');
    if ($temp === false) {
        throw new RuntimeException('Cannot create a temporary poster file.');
    }
    try {
        if (file_put_contents($temp, $bytes) !== strlen($bytes) || !chmod($temp, 0644) || !rename($temp, $target)) {
            throw new RuntimeException('Cannot save the TMDB poster.');
        }
    } finally {
        if (is_file($temp)) {
            unlink($temp);
        }
    }
    return $relative;
}

function tmdb_movie_ids(callable $api, string $start, string $today, string $tomorrow, string $end): array
{
    $ids = [];
    foreach (['', 'te', 'ta', 'hi'] as $language) {
        foreach ([[$start, $today], [$tomorrow, $end]] as [$from, $to]) {
            $query = [
                'include_adult' => 'false', 'include_video' => 'false', 'sort_by' => 'popularity.desc',
                'primary_release_date.gte' => $from, 'primary_release_date.lte' => $to,
            ];
            if ($language !== '') {
                $query['with_original_language'] = $language;
            }
            for ($page = 1; $page <= 2; $page++) {
                $response = $api('/discover/movie', $query + ['page' => $page]);
                if (!is_array($response['results'] ?? null)) {
                    throw new RuntimeException('TMDB returned an invalid discovery response.');
                }
                foreach ($response['results'] as $result) {
                    $id = (int) ($result['id'] ?? 0);
                    if ($id > 0) {
                        $ids[$id] = true;
                    }
                }
                if ($page >= (int) ($response['total_pages'] ?? 0)) {
                    break;
                }
            }
        }
    }
    return $ids;
}

function sync_tmdb_catalog(callable $api, callable $poster, DateTimeImmutable $today, bool $dryRun): array
{
    [$start, $date] = release_window($today);
    $end = $today->modify('+180 days')->format('Y-m-d');
    $tomorrow = $today->modify('+1 day')->format('Y-m-d');
    $catalog = catalog_index();
    $ids = tmdb_movie_ids($api, $start, $date, $tomorrow, $end);
    $tracked = [];
    foreach ($catalog['ordered'] as $row) {
        if ($row['tmdb_id'] !== null) {
            $id = (int) $row['tmdb_id'];
            $tracked[$id] = $row;
            // Refresh previously tracked dates even when popularity shifts or dates are postponed.
            if ($row['synced_release_date'] === null || $row['synced_release_date'] >= $start) {
                $ids[$id] = true;
            }
        }
    }
    $counts = ['added' => 0, 'refreshed' => 0, 'skipped' => 0, 'poster_errors' => 0, 'details_errors' => 0];
    foreach (array_keys($ids) as $id) {
        try {
            $film = $api('/movie/' . $id, ['append_to_response' => 'credits,external_ids']);
        } catch (RuntimeException $error) {
            $status = $error->getCode();
            if ($status === 0 || $status === 408 || $status === 429 || $status >= 500) {
                fwrite(STDERR, "Details for TMDB movie $id: " . $error->getMessage() . "\n");
                $counts['details_errors']++;
            } elseif ($status !== 404) {
                throw $error;
            }
            $counts['skipped']++;
            continue;
        }
        if ((int) ($film['id'] ?? 0) !== $id || !is_string($film['title'] ?? null)) {
            throw new RuntimeException("Invalid TMDB details for movie $id.");
        }
        if (!empty($film['adult'])) {
            $counts['skipped']++;
            continue;
        }
        $release = $film['release_date'] ?? '';
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $release, $parts)
            || $parts[1] < 1888 || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $release = null;
        }
        $title = mb_substr(trim($film['title']), 0, 100);
        $imdb = $film['external_ids']['imdb_id'] ?? $film['imdb_id'] ?? '';
        $imdb = preg_match('/^tt\d{7,15}$/D', $imdb) ? $imdb : null;
        $year = (int) substr($release ?? '', 0, 4);
        $key = film_key($title, $year);
        $originalKey = film_key(mb_substr($film['original_title'] ?? $title, 0, 100), $year);
        $movie = $tracked[$id] ?? $catalog['by_id'][$imdb ?? '']
            ?? $catalog['by_title'][$key] ?? $catalog['by_title'][$originalKey] ?? null;
        if (($movie !== null && (($movie['tmdb_id'] !== null && (int) $movie['tmdb_id'] !== $id)
                || ($imdb !== null && $movie['imdb_id'] !== null && $movie['imdb_id'] !== $imdb)))
            || ($movie === null && ($title === '' || $release === null || $release < $start || $release > $end))) {
            $counts['skipped']++;
            continue;
        }
        $image = $movie['image'] ?? '';
        $hasPoster = catalog_poster($movie['mov_name'] ?? $title, (int) ($movie['year'] ?? $year), $image) !== null;
        $path = $film['poster_path'] ?? '';
        if (!$hasPoster && preg_match('~^/[a-zA-Z0-9_-]+\.jpg$~D', $path)) {
            try {
                $image = $dryRun ? 'prospective-poster' : $poster($path);
                $hasPoster = $image !== '';
            } catch (RuntimeException $error) {
                if ($error->getCode() !== 404) {
                    fwrite(STDERR, "Poster for TMDB movie $id: " . $error->getMessage() . "\n");
                    $counts['poster_errors']++;
                }
            }
        }
        if ($movie === null && !$hasPoster) {
            $counts['skipped']++;
            continue;
        }
        $counts[$movie === null ? 'added' : 'refreshed']++;
        $movie = $dryRun
            ? array_replace(['mov_name' => $title, 'year' => $year], $movie ?? [], ['tmdb_id' => $id, 'imdb_id' => $imdb ?? $movie['imdb_id'] ?? null])
            : save_tmdb_movie($film, $movie, $id, $imdb, $release, $title, $year, $image);
        $catalog['by_title'][film_key($movie['mov_name'], (int) $movie['year'])] = $movie;
        if ($movie['imdb_id'] !== null) {
            $catalog['by_id'][$movie['imdb_id']] = $movie;
        }
    }
    return $counts;
}

function save_tmdb_movie(array $film, ?array $movie, int $id, ?string $imdb, ?string $release, string $title, int $year, string $image): array
{
    db()->begin_transaction();
    try {
        if ($movie === null) {
            $languages = ['en' => 'English', 'te' => 'Telugu', 'ta' => 'Tamil', 'hi' => 'Hindi',
                'ml' => 'Malayalam', 'kn' => 'Kannada', 'ja' => 'Japanese', 'ko' => 'Korean',
                'es' => 'Spanish', 'fr' => 'French', 'zh' => 'Chinese'];
            $language = $languages[$film['original_language'] ?? ''] ?? ($film['original_language'] ?? '');
            $cast = [[], []];
            foreach ($film['credits']['cast'] ?? [] as $person) {
                $cast[($person['gender'] ?? 0) === 1 ? 1 : 0][] = $person['name'];
            }
            $directors = array_filter($film['credits']['crew'] ?? [], static fn(array $person): bool => ($person['job'] ?? '') === 'Director');
            $names = static fn(array $people): string => mb_substr(implode(', ', array_slice($people, 0, 3)), 0, 100);
            $genres = implode(', ', array_column($film['genres'] ?? [], 'name'));
            sql("INSERT INTO movies (mov_name, description, actor, actress, director, image, year, rating, duration, imdb, genre, language)
                VALUES (?, ?, ?, ?, ?, ?, ?, '', ?, 0, ?, ?)", 'ssssssiiss', [
                $title, mb_substr($film['overview'] ?? '', 0, 800), $names($cast[0]), $names($cast[1]),
                $names(array_column($directors, 'name')), $image, $year, max(0, (int) ($film['runtime'] ?? 0)),
                mb_substr($genres, 0, 35), mb_substr($language, 0, 20),
            ]);
            $movie = ['mov_id' => db()->insert_id, 'mov_name' => $title, 'year' => $year, 'image' => $image];
        } elseif ($image !== $movie['image']) {
            sql('UPDATE movies SET image = ? WHERE mov_id = ? AND image = ?', 'sis', [$image, $movie['mov_id'], $movie['image']]);
            $movie['image'] = $image;
        }
        // Match by TMDB ID first. A conflicting IMDb or movie ID must fail rather than overwrite a different row.
        if (!empty($movie['tmdb_id'])) {
            sql('UPDATE movie_release_sync SET release_date = ?, imdb_id = COALESCE(?, imdb_id),
                synced_at = CURRENT_TIMESTAMP WHERE tmdb_id = ? AND mov_id = ?', 'ssii', [$release, $imdb, $id, $movie['mov_id']]);
        } else {
            sql('INSERT INTO movie_release_sync (mov_id, tmdb_id, imdb_id, release_date) VALUES (?, ?, ?, ?)',
                'iiss', [$movie['mov_id'], $id, $imdb, $release]);
        }
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
    $movie['tmdb_id'] = $id;
    $movie['imdb_id'] = $imdb ?? $movie['imdb_id'] ?? null;
    return $movie;
}
