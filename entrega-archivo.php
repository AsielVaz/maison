<?php

declare(strict_types=1);

require_once __DIR__ . '/delivery.php';

delivery_private_headers();

function delivery_file_unavailable(): never
{
    http_response_code(404);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$size = $_GET['size'] ?? 'web';
if (!$id || !in_array($size, ['thumb', 'web', 'original'], true)) {
    delivery_file_unavailable();
}

try {
    $database = db();
    if (($_GET['estudio'] ?? '') === '1') {
        if (!isset($_COOKIE[session_name()])) {
            delivery_file_unavailable();
        }
        delivery_admin_session();
        $isStudio = ($_SESSION['studio_authenticated'] ?? false) === true;
        session_write_close();
        if (!$isStudio) {
            delivery_file_unavailable();
        }
        $statement = $database->prepare('SELECT * FROM delivery_photos WHERE id = ?');
        $statement->execute([$id]);
    } else {
        if (!isset($_COOKIE[DELIVERY_SESSION])) {
            delivery_file_unavailable();
        }
        delivery_start_session();
        $gallery = delivery_active_gallery($database);
        session_write_close();
        if ($gallery === null) {
            delivery_file_unavailable();
        }
        $statement = $database->prepare('SELECT * FROM delivery_photos WHERE id = ? AND gallery_id = ?');
        $statement->execute([$id, $gallery['id']]);
    }

    $photo = $statement->fetch();
    if (!$photo || !preg_match('/\A[a-f0-9]{32}\z/', $photo['filename'])) {
        delivery_file_unavailable();
    }
    $folder = storage_dir() . '/' . $photo['filename'];

    if ($size === 'original') {
        $path = $folder . '/original';
        if (!is_file($path)) {
            delivery_file_unavailable();
        }
        $mime = 'application/octet-stream';
        $approvedExtensions = [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/webp' => ['webp'],
            'image/avif' => ['avif'],
        ];
        $extensions = $approvedExtensions[(new finfo(FILEINFO_MIME_TYPE))->file($path)] ?? null;
        if ($extensions === null) {
            delivery_file_unavailable();
        }
        $name = $photo['original_name'];
        if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $extensions, true)) {
            $stem = pathinfo($name, PATHINFO_FILENAME);
            $name = ($stem !== '' ? $stem : 'fotografia') . '.' . $extensions[0];
        }
        $plainName = 'fotografia-' . $id . '.' . $extensions[0];
        $disposition = "attachment; filename=\"$plainName\"; filename*=UTF-8''" . rawurlencode($name);
    } else {
        $extension = $photo[$size . '_ext'];
        $mime = ['webp' => 'image/webp', 'jpg' => 'image/jpeg', 'png' => 'image/png'][$extension] ?? null;
        if ($mime === null) {
            delivery_file_unavailable();
        }
        $path = $folder . '/' . $size . '.' . $extension;
        $disposition = 'inline';
    }

    $file = @fopen($path, 'rb');
    if ($file === false) {
        delivery_file_unavailable();
    }
    try {
        $stat = fstat($file);
        if ($stat === false) {
            delivery_file_unavailable();
        }
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . $disposition);
        header('Content-Length: ' . $stat['size']);
        if ($method === 'GET') {
            fpassthru($file);
        }
    } finally {
        fclose($file);
    }
} catch (Throwable $exception) {
    error_log('Maison Lapin: archivo de entrega no disponible (' . $exception->getCode() . ').');
    http_response_code(503);
}
