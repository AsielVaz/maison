<?php

declare(strict_types=1);

require_once __DIR__ . '/delivery.php';
require_once __DIR__ . '/delivery_zip.php';

delivery_private_headers();

function delivery_zip_unavailable(): never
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

if (!isset($_COOKIE[DELIVERY_SESSION])) {
    delivery_zip_unavailable();
}

try {
    $database = db();
    delivery_start_session();
    try {
        $gallery = delivery_active_gallery($database);
    } finally {
        session_write_close();
    }
    if ($gallery === null) {
        delivery_zip_unavailable();
    }

    $entries = delivery_zip_manifest(delivery_photos($database, (int) $gallery['id']), storage_dir());
    if (!$entries) {
        delivery_zip_unavailable();
    }
    $archive = delivery_zip_layout($entries);
    $name = delivery_zip_safe_stem($gallery['title'], 'galeria-maison-lapin') . '.zip';

    ini_set('zlib.output_compression', '0');
    header('Content-Type: application/zip');
    header("Content-Disposition: attachment; filename=\"galeria-maison-lapin.zip\"; filename*=UTF-8''" . rawurlencode($name));
    header('Content-Length: ' . $archive['length']);
    if ($method === 'GET') {
        delivery_zip_stream($archive, static function (string $chunk): void {
            if (connection_aborted()) {
                exit;
            }
            echo $chunk;
        });
    }
} catch (Throwable $exception) {
    error_log('Maison Lapin: ZIP de entrega no disponible (' . $exception::class . ').');
    if (!headers_sent()) {
        header_remove('Content-Disposition');
        header_remove('Content-Length');
        header_remove('Content-Type');
        http_response_code(503);
    }
}
