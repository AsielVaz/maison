<?php

declare(strict_types=1);

require_once __DIR__ . '/delivery.php';

delivery_admin_session();
delivery_private_headers();
header('Referrer-Policy: no-referrer');

if (($_SESSION['studio_authenticated'] ?? false) !== true) {
    header('Location: studio.php', true, 303);
    exit;
}

function clients_redirect(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

function clients_int(array $data, string $key): int
{
    if (!isset($data[$key]) || !is_scalar($data[$key])) {
        return 0;
    }
    return filter_var($data[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
}

function clients_text(array $data, string $key): string
{
    $value = $data[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    return trim(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $value));
}

function clients_find(PDO $db, int $id): ?array
{
    $query = $db->prepare('SELECT id, name, email, phone, notes FROM delivery_clients WHERE id = ?');
    $query->execute([$id]);
    return $query->fetch() ?: null;
}

function clients_uploads(array $files, int $limit): array
{
    $names = $files['name'] ?? [];
    if (!is_array($names) || $names === []) {
        throw new InvalidArgumentException('Selecciona al menos una fotografía.');
    }
    if (count($names) > $limit) {
        throw new InvalidArgumentException("Selecciona hasta {$limit} fotografías por subida.");
    }

    $uploads = [];
    foreach ($names as $index => $name) {
        $error = $files['error'][$index] ?? UPLOAD_ERR_NO_FILE;
        if (!is_string($name) || !is_int($error) || $error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $uploads[] = [
            'name' => basename(str_replace('\\', '/', $name)),
            'tmp_name' => $files['tmp_name'][$index] ?? '',
            'size' => $files['size'][$index] ?? 0,
            'error' => $error,
        ];
    }
    if ($uploads === []) {
        throw new InvalidArgumentException('Selecciona al menos una fotografía.');
    }
    return $uploads;
}

$_SESSION['studio_csrf'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['studio_csrf'];
$flash = $_SESSION['clients_flash'] ?? [];
unset($_SESSION['clients_flash']);

$clientId = clients_int($_GET, 'cliente');
$galleryId = clients_int($_GET, 'galeria');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $method === 'POST' ? clients_text($_POST, 'action') : '';
$validCsrf = $method === 'POST' && hash_equals($token, clients_text($_POST, 'csrf'));
$removingRecord = in_array($action, ['delete_client', 'delete_gallery'], true);
$showRemoveForm = ($_GET['eliminar'] ?? null) === '1' || $removingRecord;
$batchLimit = max(1, min(12, (int) ini_get('max_file_uploads')));
$input = [];
$videoTitle = $driveUrl = '';
$client = $gallery = null;
$clients = $galleries = $photos = $videos = [];
$errors = [];
$photoErrors = [];
$videoError = '';
$accessError = '';
$code = '';
$ready = true;

try {
    $database = db();
    $client = $clientId > 0 ? clients_find($database, $clientId) : null;
    $gallery = $galleryId > 0 ? delivery_gallery($database, $galleryId) : null;

    if ((isset($_GET['cliente']) && $client === null) || (isset($_GET['galeria']) && $gallery === null)) {
        http_response_code(404);
        $errors[] = 'No encontramos ese cliente o esa galería. Puedes volver a la lista de clientes.';
    }

    if ($method === 'POST') {
        $postLimit = $_POST === [] && function_exists('ini_parse_quantity')
            ? ini_parse_quantity((string) ini_get('post_max_size')) : 0;
        if ($_POST === [] && $postLimit > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit) {
            http_response_code(413);
            $errors[] = 'La subida supera el límite del servidor. Envía menos fotos por lote.';
        } elseif (!$validCsrf) {
            http_response_code(403);
            $message = 'El formulario caducó. Vuelve a abrir la página e inténtalo de nuevo.';
            if ($gallery !== null && $action === 'delete_photo') {
                $photoErrors[] = $message;
            } else {
                $errors[] = $message;
            }
        } else {
            try {
                switch ($action) {
                    case 'create_client':
                        $input = array_map(static fn(string $key): string => clients_text($_POST, $key), ['name', 'email', 'phone', 'notes']);
                        [$name, $email, $phone, $notes] = $input;
                        if ($name === '' || mb_strlen($name) > 160 || str_contains($name, "\n")) {
                            throw new InvalidArgumentException('Escribe un nombre de hasta 160 caracteres.');
                        }
                        if ($email !== '' && (mb_strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                            throw new InvalidArgumentException('Escribe un correo electrónico válido.');
                        }
                        if (mb_strlen($phone) > 60 || mb_strlen($notes) > 4000 || str_contains($phone, "\n")) {
                            throw new InvalidArgumentException('Reduce el teléfono a 60 caracteres o las notas a 4000.');
                        }
                        $database->prepare('INSERT INTO delivery_clients (name, email, phone, notes) VALUES (?, ?, ?, ?)')
                            ->execute([$name, $email, $phone, $notes]);
                        $_SESSION['clients_flash'] = ['success' => 'Cliente registrado. Ya puedes crearle una galería.'];
                        clients_redirect('clientes.php?cliente=' . (int) $database->lastInsertId());

                    case 'create_gallery':
                        $title = clients_text($_POST, 'title');
                        $description = clients_text($_POST, 'description');
                        $input = [$title, $description];
                        $created = delivery_create_gallery($database, clients_int($_POST, 'client_id'), $title, $description);
                        $_SESSION['clients_flash'] = ['success' => 'Galería creada con un código de acceso.'];
                        clients_redirect('clientes.php?galeria=' . $created);

                    case 'delete_client':
                    case 'delete_gallery':
                        if ($action === 'delete_client') {
                            if ($client === null || isset($_GET['galeria']) || $clientId !== clients_int($_POST, 'client_id')) {
                                throw new InvalidArgumentException('Vuelve a abrir el cliente antes de eliminarlo.');
                            }
                            $cleaned = delivery_delete_client($database, $clientId);
                            $notice = ['success' => 'Se eliminó el cliente.'];
                            $destination = 'clientes.php';
                        } else {
                            $ownerId = (int) ($gallery['client_id'] ?? 0);
                            if ($gallery === null || isset($_GET['cliente']) || $galleryId !== clients_int($_POST, 'gallery_id')
                                || $ownerId !== clients_int($_POST, 'client_id')) {
                                throw new InvalidArgumentException('Vuelve a abrir la galería antes de eliminarla.');
                            }
                            $cleaned = delivery_delete_gallery($database, $ownerId, $galleryId);
                            $notice = ['success' => 'Se eliminó la galería.'];
                            $destination = 'clientes.php?cliente=' . $ownerId;
                        }
                        if (!$cleaned) {
                            $notice['errors'] = ['Quedaron archivos pendientes de limpieza en el almacenamiento privado.'];
                        }
                        $_SESSION['clients_flash'] = $notice;
                        clients_redirect($destination);

                    case 'lookup':
                        $result = delivery_find_code($database, clients_text($_POST, 'code'));
                        if ($result === null) {
                            throw new InvalidArgumentException('No encontramos una galería con ese código. Revisa sus 10 caracteres.');
                        }
                        clients_redirect('clientes.php?galeria=' . (int) $result['id']);

                    case 'upload':
                        if ($gallery === null || $galleryId !== clients_int($_POST, 'gallery_id')) {
                            throw new InvalidArgumentException('Vuelve a abrir la galería antes de subir fotografías.');
                        }
                        $uploads = clients_uploads($_FILES['photos'] ?? [], $batchLimit);
                        $failed = [];
                        $added = 0;
                        foreach ($uploads as $file) {
                            try {
                                delivery_store_photo($database, $galleryId, $file);
                                $added++;
                            } catch (InvalidArgumentException $exception) {
                                $failed[] = $file['name'] . ': ' . $exception->getMessage();
                            } catch (Throwable $exception) {
                                error_log('Maison Lapin delivery upload: ' . $exception::class . ' ' . $exception->getCode());
                                $failed[] = $file['name'] . ": No se pudo guardar el archivo.\n" . studio_error_details($exception);
                            }
                        }
                        $_SESSION['clients_flash'] = [
                            'success' => $added === 1 ? 'Se subió 1 fotografía.' : ($added > 1 ? "Se subieron {$added} fotografías." : ''),
                            'errors' => $failed,
                            'section' => 'fotografias',
                        ];
                        clients_redirect('clientes.php?galeria=' . $galleryId . '#fotografias');

                    case 'delete_photo':
                        if ($gallery === null) {
                            throw new InvalidArgumentException('Vuelve a abrir la galería antes de eliminar fotografías.');
                        }
                        $notice = ['section' => 'fotografias'];
                        try {
                            if ($galleryId !== clients_int($_POST, 'gallery_id')) {
                                throw new InvalidArgumentException('Vuelve a abrir la galería antes de eliminar fotografías.');
                            }
                            $photoId = clients_int($_POST, 'photo_id');
                            if ($photoId === 0) {
                                throw new InvalidArgumentException('Selecciona una fotografía de esta galería.');
                            }
                            $cleaned = delete_stored_photo($database, $photoId, $galleryId);
                            $notice['success'] = 'Se eliminó la fotografía de la galería.';
                            if (!$cleaned) {
                                $notice['errors'] = ['Quedaron archivos pendientes de limpieza en el almacenamiento privado.'];
                            }
                        } catch (InvalidArgumentException $exception) {
                            $notice['errors'] = [$exception->getMessage()];
                        } catch (Throwable $exception) {
                            error_log('Maison Lapin delivery photo delete: ' . $exception::class . ' ' . $exception->getCode());
                            $notice['errors'] = ["No se pudo eliminar la fotografía.\n" . studio_error_details($exception)];
                        }
                        $_SESSION['clients_flash'] = $notice;
                        clients_redirect('clientes.php?galeria=' . $galleryId . '#fotografias');

                    case 'add_video':
                    case 'remove_video':
                        if ($gallery === null || $galleryId !== clients_int($_POST, 'gallery_id')) {
                            throw new InvalidArgumentException('Vuelve a abrir la galería antes de gestionar sus videos.');
                        }
                        if ($action === 'add_video') {
                            $videoTitle = clients_text($_POST, 'video_title');
                            $driveUrl = clients_text($_POST, 'drive_url');
                            delivery_save_video($database, $galleryId, $videoTitle, $driveUrl);
                            $notice = 'Se vinculó el video a la galería.';
                        } else {
                            delivery_remove_video($database, $galleryId, clients_int($_POST, 'video_id'));
                            $notice = 'Se quitó el video de esta galería.';
                        }
                        $_SESSION['clients_flash'] = ['success' => $notice, 'section' => 'videos'];
                        clients_redirect('clientes.php?galeria=' . $galleryId . '#videos');

                    case 'activate':
                    case 'deactivate':
                    case 'rotate':
                        if ($gallery === null || $galleryId !== clients_int($_POST, 'gallery_id')) {
                            throw new InvalidArgumentException('Vuelve a abrir la galería antes de cambiar su acceso.');
                        }
                        if ($action !== 'deactivate') {
                            delivery_gallery_code($gallery);
                        }
                        if ($action === 'rotate') {
                            delivery_rotate_code($database, $galleryId);
                            $notice = 'Se generó un código nuevo. Comparte el nuevo código con tu cliente.';
                        } else {
                            delivery_set_active($database, $galleryId, $action === 'activate');
                            $notice = $action === 'activate' ? 'El acceso para tu cliente está activo.' : 'Se desactivó el acceso a la galería.';
                        }
                        $_SESSION['clients_flash'] = ['success' => $notice];
                        clients_redirect('clientes.php?galeria=' . $galleryId . '#acceso');

                    default:
                        http_response_code(400);
                        $errors[] = 'No pudimos reconocer esa acción.';
                }
            } catch (InvalidArgumentException $exception) {
                http_response_code(422);
                if ($gallery !== null && in_array($action, ['add_video', 'remove_video'], true)) {
                    $videoError = $exception->getMessage();
                } else {
                    $errors[] = $exception->getMessage();
                }
            } catch (Throwable $exception) {
                http_response_code(503);
                error_log('Maison Lapin delivery action ' . $action . ': ' . $exception::class . ' ' . $exception->getCode());
                $message = match ($action) {
                    'create_client' => 'No se pudo registrar el cliente.',
                    'create_gallery' => 'No se pudo crear la galería.',
                    'lookup' => 'No se pudo buscar la galería por código.',
                    'upload' => 'No se pudieron subir las fotografías.',
                    'delete_client', 'delete_gallery' => 'No se pudo completar la eliminación.',
                    'activate', 'deactivate', 'rotate' => 'No se pudo cambiar el acceso a la galería.',
                    'add_video', 'remove_video' => 'No se pudieron guardar los cambios en los videos.',
                    default => 'No se pudo completar la operación.',
                };
                $errors[] = $message . "\n" . studio_error_details($exception);
            }
        }
    } elseif (!in_array($method, ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD, POST');
        http_response_code(405);
        exit;
    }

    if ($gallery !== null) {
        $photos = delivery_photos($database, $galleryId);
        $videos = delivery_videos($database, $galleryId);
        try {
            $code = delivery_gallery_code($gallery);
        } catch (Throwable $exception) {
            error_log('Maison Lapin delivery code display: ' . $exception::class . ' ' . $exception->getCode());
            $accessError = "No se pudo mostrar el código de acceso.\n" . studio_error_details($exception);
        }
    } elseif ($client !== null) {
        $query = $database->prepare(
            'SELECT id, title, active,
                (SELECT COUNT(*) FROM delivery_photos p WHERE p.gallery_id = g.id) AS photo_count,
                (SELECT COUNT(*) FROM delivery_videos v WHERE v.gallery_id = g.id) AS video_count
             FROM delivery_galleries g WHERE client_id = ? ORDER BY id DESC'
        );
        $query->execute([$clientId]);
        $galleries = $query->fetchAll();
    } else {
        $clients = $database->query(
            'SELECT id, name, email, (SELECT COUNT(*) FROM delivery_galleries g WHERE g.client_id = c.id) AS gallery_count
             FROM delivery_clients c ORDER BY name, id DESC'
        )->fetchAll();
    }
} catch (Throwable $exception) {
    error_log('Maison Lapin delivery administration: ' . $exception::class . ' ' . $exception->getCode());
    http_response_code(503);
    $ready = false;
    $errors[] = "No se pudo cargar Clientes y entregas.\n" . studio_error_details($exception);
}

$photoFlash = $ready && $gallery !== null && ($flash['section'] ?? '') === 'fotografias' ? $flash : [];
if ($photoFlash === []) {
    $errors = array_merge($errors, $flash['errors'] ?? []);
}
$photoErrors = array_merge($photoErrors, $photoFlash['errors'] ?? []);
$pageTitle = $gallery['title'] ?? $client['name'] ?? 'Clientes y entregas';
?>
<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title><?= h($pageTitle) ?> | Estudio Maison Lapin</title>
    <link rel="icon" href="assets/mark.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/fonts.css">
    <link rel="stylesheet" href="assets/studio.css">
    <link rel="stylesheet" href="assets/clientes.css">
    <script src="assets/clientes.js" defer></script>
</head>
<body class="studio">
<header class="studio-header">
    <div class="studio-header-inner">
        <a class="studio-brand" href="index.php" translate="no">
            <img src="assets/mark.svg" alt="" width="42" height="42">
            <span>Maison Lapin</span>
        </a>
        <nav aria-label="Navegación del Estudio">
            <a href="studio.php">Portafolio del Estudio</a>
            <a href="clientes.php" aria-current="page">Clientes y entregas</a>
            <form action="studio.php" method="post">
                <input type="hidden" name="csrf" value="<?= h($token) ?>">
                <button type="submit" name="action" value="logout" class="studio-link">Cerrar sesión</button>
            </form>
        </nav>
    </div>
</header>

<main class="studio-content clients-page">
    <?php if ($client !== null || $gallery !== null): ?>
        <nav class="clients-trail" aria-label="Ubicación">
            <a href="clientes.php">Clientes y entregas</a>
            <?php if ($gallery !== null): ?>
                <a href="clientes.php?cliente=<?= (int) $gallery['client_id'] ?>"><?= h($gallery['client_name']) ?></a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

    <div class="studio-intro">
        <h1><?= h($pageTitle) ?></h1>
        <?php if ($gallery !== null && $gallery['description'] !== ''): ?>
            <p><?= nl2br(h($gallery['description'])) ?></p>
        <?php elseif ($client === null && $gallery === null): ?>
            <p>Registra a tus clientes y organiza sus entregas privadas.</p>
        <?php endif; ?>
    </div>

    <?php if (($flash['success'] ?? '') !== '' && ($flash['section'] ?? '') !== 'videos' && $photoFlash === []): ?>
        <p class="studio-notice studio-success" role="status"><?= h($flash['success']) ?></p>
    <?php endif; ?>
    <?php if ($errors !== []): ?>
        <div class="studio-notice studio-error" role="alert">
            <?php if (count($errors) === 1): ?>
                <span class="studio-diagnostic"><?= h($errors[0]) ?></span>
            <?php else: ?>
                <ul><?php foreach ($errors as $error): ?><li class="studio-diagnostic"><?= h($error) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($ready && $gallery !== null): ?>
        <div class="clients-gallery-detail">
            <section id="acceso" class="clients-access" aria-labelledby="access-title">
                <div class="studio-section-head">
                    <h2 id="access-title">Acceso privado</h2>
                    <span class="clients-state<?= $gallery['active'] ? ' clients-state-live' : '' ?>">
                        <?= $gallery['active'] ? 'Activo' : 'Borrador' ?>
                    </span>
                </div>
                <?php if ($accessError !== ''): ?>
                    <p class="studio-notice studio-error studio-diagnostic" role="alert"><?= h($accessError) ?></p>
                <?php else: ?>
                    <p>Comparte el código con tu cliente. Podrá utilizarlo en <a href="entrega.php">Entregas de clientes</a>.</p>
                    <div class="clients-code-row">
                        <code id="delivery-code"><?= h($code) ?></code>
                        <button type="button" class="clients-secondary" data-copy-code hidden>Copiar código</button>
                    </div>
                    <p class="clients-subtle" role="status" data-copy-status></p>
                <?php endif; ?>
                <?php if ($accessError === '' || $gallery['active']): ?>
                    <form method="post" action="clientes.php?galeria=<?= $galleryId ?>#acceso">
                        <input type="hidden" name="csrf" value="<?= h($token) ?>">
                        <input type="hidden" name="action" value="<?= $gallery['active'] ? 'deactivate' : 'activate' ?>">
                        <input type="hidden" name="gallery_id" value="<?= $galleryId ?>">
                        <button class="studio-button" type="submit"><?= $gallery['active'] ? 'Desactivar acceso' : 'Activar acceso' ?></button>
                    </form>
                <?php endif; ?>
                <?php if ($accessError === ''): ?>
                    <details class="clients-rotate">
                        <summary>Cambiar código</summary>
                        <p>El código actual dejará de funcionar y se cerrarán los accesos abiertos a esta galería.</p>
                        <form method="post" action="clientes.php?galeria=<?= $galleryId ?>#acceso">
                            <input type="hidden" name="csrf" value="<?= h($token) ?>">
                            <input type="hidden" name="action" value="rotate">
                            <input type="hidden" name="gallery_id" value="<?= $galleryId ?>">
                            <button class="clients-secondary" type="submit">Generar otro código</button>
                        </form>
                    </details>
                <?php endif; ?>
                <details id="eliminar" class="studio-remove clients-record-remove"<?= $showRemoveForm ? ' open' : '' ?>>
                    <summary>Eliminar galería</summary>
                    <form method="post" action="clientes.php?galeria=<?= $galleryId ?>">
                        <p id="remove-gallery-note">Se borrará «<?= h($gallery['title']) ?>» junto con sus fotografías originales (<?= count($photos) ?>) y enlaces a videos (<?= count($videos) ?>). El código de acceso dejará de funcionar.</p>
                        <input type="hidden" name="csrf" value="<?= h($token) ?>">
                        <input type="hidden" name="action" value="delete_gallery">
                        <input type="hidden" name="client_id" value="<?= (int) $gallery['client_id'] ?>">
                        <input type="hidden" name="gallery_id" value="<?= $galleryId ?>">
                        <button class="studio-remove-submit" type="submit" aria-describedby="remove-gallery-note">Confirmar eliminación</button>
                    </form>
                </details>
            </section>

            <div class="clients-stack">
                <section id="fotografias" aria-labelledby="delivery-photos-title">
                    <div class="studio-section-head">
                        <h2 id="delivery-photos-title">Fotografías</h2>
                        <span class="studio-count"><?= count($photos) === 1 ? '1 fotografía' : count($photos) . ' fotografías' ?></span>
                    </div>
                    <?php if (($photoFlash['success'] ?? '') !== ''): ?>
                        <p class="studio-notice studio-success" role="status"><?= h($photoFlash['success']) ?></p>
                    <?php endif; ?>
                    <?php if ($photoErrors !== []): ?>
                        <div class="studio-notice studio-error" role="alert">
                            <ul><?php foreach ($photoErrors as $error): ?><li class="studio-diagnostic"><?= h($error) ?></li><?php endforeach; ?></ul>
                        </div>
                    <?php endif; ?>
                    <form class="clients-form clients-upload" action="clientes.php?galeria=<?= $galleryId ?>#fotografias" method="post"
                          enctype="multipart/form-data" data-delivery-upload data-limit="<?= $batchLimit ?>">
                        <input type="hidden" name="csrf" value="<?= h($token) ?>">
                        <input type="hidden" name="action" value="upload">
                        <input type="hidden" name="gallery_id" value="<?= $galleryId ?>">
                        <div class="studio-field">
                            <label for="delivery-photos">Seleccionar fotografías</label>
                            <input type="file" id="delivery-photos" name="photos[]" multiple required
                                   accept=".jpg,.jpeg,.png,.webp,.avif,image/jpeg,image/png,image/webp,image/avif"
                                   aria-describedby="delivery-file-limits">
                            <p id="delivery-file-limits" class="clients-subtle">Hasta <?= $batchLimit ?> por lote y 64 MB por foto. JPG, PNG, WebP o AVIF.</p>
                        </div>
                        <button type="submit" class="studio-button">Subir fotografías</button>
                        <p class="clients-subtle" role="status" data-upload-status></p>
                    </form>

                    <?php if ($photos === []): ?>
                        <p class="clients-empty">Todavía no hay fotografías. Puedes añadir las primeras desde aquí.</p>
                    <?php else: ?>
                        <ul class="clients-photos">
                            <?php foreach ($photos as $photo): ?>
                                <?php
                                    $photoId = (int) $photo['id'];
                                    $media = 'entrega-archivo.php?id=' . $photoId . '&estudio=1&size=';
                                ?>
                                <li>
                                    <a class="clients-thumbnail" href="<?= h($media . 'web') ?>" aria-label="Ver <?= h($photo['original_name']) ?>">
                                        <img src="<?= h($media . 'thumb') ?>" alt="" width="<?= (int) $photo['thumb_width'] ?>"
                                             height="<?= (int) $photo['thumb_height'] ?>" loading="lazy" decoding="async">
                                    </a>
                                    <p><?= h($photo['original_name']) ?></p>
                                    <a class="clients-download" href="<?= h($media . 'original') ?>" aria-label="Descargar original de <?= h($photo['original_name']) ?>">Descargar original</a>
                                    <details class="studio-remove">
                                        <summary>Eliminar fotografía<span class="visually-hidden"> <?= h($photo['original_name']) ?></span></summary>
                                        <form method="post" action="clientes.php?galeria=<?= $galleryId ?>#fotografias">
                                            <p id="remove-photo-note-<?= $photoId ?>">Se eliminarán el original y sus versiones de la galería.</p>
                                            <input type="hidden" name="csrf" value="<?= h($token) ?>">
                                            <input type="hidden" name="action" value="delete_photo">
                                            <input type="hidden" name="gallery_id" value="<?= $galleryId ?>">
                                            <input type="hidden" name="photo_id" value="<?= $photoId ?>">
                                            <button class="studio-remove-submit" type="submit" aria-describedby="remove-photo-note-<?= $photoId ?>">Confirmar eliminación</button>
                                        </form>
                                    </details>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section id="videos" aria-labelledby="delivery-videos-title">
                    <div class="studio-section-head">
                        <h2 id="delivery-videos-title">Videos</h2>
                        <span class="studio-count"><?= count($videos) === 1 ? '1 video' : count($videos) . ' videos' ?></span>
                    </div>
                    <?php if (($flash['section'] ?? '') === 'videos'): ?>
                        <p class="studio-notice studio-success" role="status"><?= h($flash['success']) ?></p>
                    <?php endif; ?>
                    <?php if ($videoError !== ''): ?>
                        <p class="studio-notice studio-error" role="alert"><?= h($videoError) ?></p>
                    <?php endif; ?>
                    <form class="clients-form clients-upload" action="clientes.php?galeria=<?= $galleryId ?>#videos" method="post">
                        <input type="hidden" name="csrf" value="<?= h($token) ?>">
                        <input type="hidden" name="action" value="add_video">
                        <input type="hidden" name="gallery_id" value="<?= $galleryId ?>">
                        <div class="studio-field">
                            <label for="video-title">Título del video</label>
                            <input type="text" id="video-title" name="video_title" maxlength="160" value="<?= h($videoTitle) ?>" required>
                        </div>
                        <div class="studio-field">
                            <label for="drive-url">Enlace de Google Drive</label>
                            <input type="url" id="drive-url" name="drive_url" maxlength="2048" value="<?= h($driveUrl) ?>"
                                   aria-describedby="drive-access" required>
                            <p id="drive-access" class="clients-subtle">Concede acceso de visualización en Drive para que tu cliente pueda reproducir el video en la galería.</p>
                        </div>
                        <button type="submit" class="studio-button">Vincular video</button>
                    </form>

                    <?php if ($videos === []): ?>
                        <p class="clients-empty">Todavía no hay videos vinculados.</p>
                    <?php else: ?>
                        <ul class="clients-videos">
                            <?php foreach ($videos as $video): ?>
                                <?php $videoId = (int) $video['id']; ?>
                                <li>
                                    <p><?= h($video['title']) ?></p>
                                    <div class="clients-video-actions">
                                        <a href="<?= h(delivery_video_url($video)) ?>" target="_blank" rel="noopener noreferrer"
                                           aria-label="Ver en Drive: <?= h($video['title']) ?> (abre otra pestaña)">Ver en Drive</a>
                                        <details class="studio-remove">
                                            <summary>Quitar video<span class="visually-hidden"> <?= h($video['title']) ?></span></summary>
                                            <form action="clientes.php?galeria=<?= $galleryId ?>#videos" method="post">
                                                <p id="remove-video-note-<?= $videoId ?>">Se quitará el enlace a «<?= h($video['title']) ?>» de esta galería.</p>
                                                <input type="hidden" name="csrf" value="<?= h($token) ?>">
                                                <input type="hidden" name="action" value="remove_video">
                                                <input type="hidden" name="gallery_id" value="<?= $galleryId ?>">
                                                <input type="hidden" name="video_id" value="<?= $videoId ?>">
                                                <button class="studio-remove-submit" type="submit" aria-describedby="remove-video-note-<?= $videoId ?>">Confirmar eliminación</button>
                                            </form>
                                        </details>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    <?php elseif ($ready && $client !== null): ?>
        <div class="studio-desk">
            <section aria-labelledby="new-gallery-title">
                <div class="studio-section-head"><h2 id="new-gallery-title">Nueva galería</h2></div>
                <form class="clients-form" action="clientes.php?cliente=<?= $clientId ?>" method="post">
                    <input type="hidden" name="csrf" value="<?= h($token) ?>">
                    <input type="hidden" name="action" value="create_gallery">
                    <input type="hidden" name="client_id" value="<?= $clientId ?>">
                    <div class="studio-field">
                        <label for="delivery-title">Título de la galería</label>
                        <input id="delivery-title" name="title" maxlength="160" value="<?= h($input[0] ?? '') ?>" required>
                    </div>
                    <div class="studio-field">
                        <label for="delivery-description">Descripción <span class="clients-optional">(opcional)</span></label>
                        <textarea id="delivery-description" name="description" maxlength="4000" rows="3"><?= h($input[1] ?? '') ?></textarea>
                    </div>
                    <button type="submit" class="studio-button">Crear galería</button>
                </form>
            </section>
            <div class="clients-stack">
                <section aria-labelledby="client-galleries-title">
                    <div class="studio-section-head"><h2 id="client-galleries-title">Galerías de este cliente</h2></div>
                    <?php if ($galleries === []): ?>
                        <p class="clients-empty">Este cliente aún no tiene galerías.</p>
                    <?php else: ?>
                        <ul class="clients-list">
                            <?php foreach ($galleries as $entry): ?>
                                <li>
                                    <a class="clients-list-entry" href="clientes.php?galeria=<?= (int) $entry['id'] ?>">
                                        <span><?= h($entry['title']) ?></span>
                                        <small><?= $entry['active'] ? 'Activa' : 'Borrador' ?> · <?= (int) $entry['photo_count'] ?> fotos</small>
                                    </a>
                                    <a class="clients-list-delete" href="clientes.php?galeria=<?= (int) $entry['id'] ?>&amp;eliminar=1#eliminar"
                                       aria-label="Eliminar galería <?= h($entry['title']) ?>">Eliminar</a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
                <?php if ($client['email'] !== '' || $client['phone'] !== '' || $client['notes'] !== ''): ?>
                    <section aria-labelledby="client-record-title">
                        <div class="studio-section-head"><h2 id="client-record-title">Ficha de cliente</h2></div>
                        <dl class="clients-record">
                            <?php if ($client['email'] !== ''): ?><dt>Correo electrónico</dt><dd><?= h($client['email']) ?></dd><?php endif; ?>
                            <?php if ($client['phone'] !== ''): ?><dt>Teléfono</dt><dd><?= h($client['phone']) ?></dd><?php endif; ?>
                            <?php if ($client['notes'] !== ''): ?><dt>Notas</dt><dd><?= nl2br(h($client['notes'])) ?></dd><?php endif; ?>
                        </dl>
                    </section>
                <?php endif; ?>
                <details id="eliminar" class="studio-remove clients-record-remove"<?= $showRemoveForm ? ' open' : '' ?>>
                    <summary>Eliminar cliente</summary>
                    <form method="post" action="clientes.php?cliente=<?= $clientId ?>">
                        <p id="remove-client-note">
                            Se borrará la ficha de «<?= h($client['name']) ?>».
                            <?php if ($galleries !== []): ?>
                                También se eliminarán sus galerías (<?= count($galleries) ?>), fotografías originales (<?= array_sum(array_column($galleries, 'photo_count')) ?>)
                                y enlaces a videos (<?= array_sum(array_column($galleries, 'video_count')) ?>). Sus códigos de acceso dejarán de funcionar.
                            <?php endif; ?>
                        </p>
                        <input type="hidden" name="csrf" value="<?= h($token) ?>">
                        <input type="hidden" name="action" value="delete_client">
                        <input type="hidden" name="client_id" value="<?= $clientId ?>">
                        <button class="studio-remove-submit" type="submit" aria-describedby="remove-client-note">Confirmar eliminación</button>
                    </form>
                </details>
            </div>
        </div>
    <?php elseif ($ready): ?>
        <div class="studio-desk">
            <section aria-labelledby="client-title">
                <div class="studio-section-head"><h2 id="client-title">Alta de cliente</h2></div>
                <form class="clients-form" method="post" action="clientes.php">
                    <input type="hidden" name="csrf" value="<?= h($token) ?>">
                    <input type="hidden" name="action" value="create_client">
                    <div class="studio-fields">
                        <div class="studio-field studio-span">
                            <label for="client-name">Nombre</label>
                            <input id="client-name" name="name" maxlength="160" value="<?= h($input[0] ?? '') ?>" autocomplete="name" required>
                        </div>
                        <div class="studio-field">
                            <label for="client-email">Correo electrónico <span class="clients-optional">(opcional)</span></label>
                            <input id="client-email" name="email" type="email" maxlength="254" value="<?= h($input[1] ?? '') ?>" autocomplete="email" spellcheck="false">
                        </div>
                        <div class="studio-field">
                            <label for="client-phone">Teléfono <span class="clients-optional">(opcional)</span></label>
                            <input id="client-phone" name="phone" type="tel" maxlength="60" value="<?= h($input[2] ?? '') ?>" autocomplete="tel">
                        </div>
                        <div class="studio-field studio-span">
                            <label for="client-notes">Notas <span class="clients-optional">(opcional)</span></label>
                            <textarea id="client-notes" name="notes" rows="3" maxlength="4000"><?= h($input[3] ?? '') ?></textarea>
                        </div>
                    </div>
                    <button class="studio-button" type="submit">Guardar cliente</button>
                </form>
            </section>
            <div class="clients-stack">
                <section aria-labelledby="lookup-title">
                    <div class="studio-section-head"><h2 id="lookup-title">Buscar por código</h2></div>
                    <form class="clients-form" method="post" action="clientes.php" autocomplete="off">
                        <input type="hidden" name="csrf" value="<?= h($token) ?>">
                        <input type="hidden" name="action" value="lookup">
                        <div class="studio-field">
                            <label for="lookup-code">Código de 10 caracteres</label>
                            <input id="lookup-code" name="code" type="text" minlength="10" maxlength="10" autocapitalize="characters" spellcheck="false" required>
                        </div>
                        <button class="clients-secondary" type="submit">Abrir galería</button>
                    </form>
                </section>
                <section aria-labelledby="clients-list-heading">
                    <div class="studio-section-head">
                        <h2 id="clients-list-heading">Clientes</h2>
                        <span class="studio-count"><?= count($clients) === 1 ? '1 cliente' : count($clients) . ' clientes' ?></span>
                    </div>
                    <?php if ($clients === []): ?>
                        <p class="clients-empty">Aún no hay clientes registrados.</p>
                    <?php else: ?>
                        <ul class="clients-list">
                            <?php foreach ($clients as $entry): ?>
                                <li>
                                    <a class="clients-list-entry" href="clientes.php?cliente=<?= (int) $entry['id'] ?>">
                                        <span><?= h($entry['name']) ?></span>
                                        <small><?= (int) $entry['gallery_count'] ?> <?= (int) $entry['gallery_count'] === 1 ? 'galería' : 'galerías' ?></small>
                                    </a>
                                    <a class="clients-list-delete" href="clientes.php?cliente=<?= (int) $entry['id'] ?>&amp;eliminar=1#eliminar"
                                       aria-label="Eliminar cliente <?= h($entry['name']) ?>">Eliminar</a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    <?php endif; ?>
</main>
<footer class="studio-footer">maisonlapin.art</footer>
</body>
</html>
