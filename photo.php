<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';

function photo_not_found(): never
{
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'HEAD') {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$size = $_GET['size'] ?? 'web';
if (!$id || !in_array($size, ['thumb', 'web'], true)) {
    photo_not_found();
}

try {
    $query = db()->prepare('SELECT published, filename, thumb_ext, web_ext FROM photos WHERE id = ?');
    $query->execute([$id]);
    $photo = $query->fetch();
    if (!$photo) {
        photo_not_found();
    }

    if (!(bool) $photo['published']) {
        if (!isset($_COOKIE[session_name()])) {
            photo_not_found();
        }
        session_start(['read_and_close' => true, 'use_strict_mode' => true, 'cache_limiter' => '']);
        if (($_SESSION['studio_authenticated'] ?? false) !== true) {
            photo_not_found();
        }
    }

    $extension = $photo[$size . '_ext'];
    $mime = ['webp' => 'image/webp', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'avif' => 'image/avif'][$extension] ?? null;
    if ($mime === null || !preg_match('/\A[a-f0-9]{32}\z/', $photo['filename'])) {
        photo_not_found();
    }

    $path = storage_dir() . '/' . $photo['filename'] . '/' . $size . '.' . $extension;
    if (!is_file($path) || !is_readable($path)) {
        photo_not_found();
    }

    header('Content-Type: ' . $mime);
    if ((bool) $photo['published']) {
        $etag = '"' . $photo['filename'] . '-' . $size . '"';
        header('Cache-Control: public, no-cache');
        header('ETag: ' . $etag);
        $ifNoneMatch = array_map('trim', explode(',', $_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        if (in_array($etag, $ifNoneMatch, true) || in_array('W/' . $etag, $ifNoneMatch, true)) {
            http_response_code(304);
            exit;
        }
    } else {
        header('Cache-Control: private, no-store');
    }

    header('Content-Length: ' . filesize($path));
    if ($method === 'GET') {
        readfile($path);
    }
} catch (Throwable $exception) {
    error_log('Maison Lapin: servicio de fotografías no disponible (' . $exception->getCode() . ').');
    http_response_code(503);
    header('Cache-Control: no-store');
}
