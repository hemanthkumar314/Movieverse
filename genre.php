<?php
require_once __DIR__ . '/includes/app.php';
require_login();
$genre = trim(input('genre', $_GET));
if ($genre === '') {
    $genre = trim($_SESSION['genre-value'] ?? '');
}
redirect($genre === '' ? 'display.php' : 'display.php?' . http_build_query(['genre' => $genre]));
