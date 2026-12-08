<?php

declare(strict_types=1);

require_once __DIR__ . '/delivery.php';

delivery_private_headers();
delivery_start_session();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

$token = $_SESSION['delivery_csrf'] ??= bin2hex(random_bytes(32));
$gallery = null;
$photos = [];
$photoCount = 0;
$photoOffset = 0;
$page = $pageCount = 1;
$videos = [];
$error = '';

try {
    if ($method === 'POST') {
        $postedToken = $_POST['csrf'] ?? null;
        if (!is_string($postedToken) || !hash_equals($token, $postedToken)) {
            http_response_code(400);
            $error = 'El formulario caducó. Vuelve a intentarlo.';
        } elseif (($_POST['action'] ?? null) === 'close') {
            $_SESSION = [];
            session_regenerate_id(true);
            header('Location: entrega.php', true, 303);
            exit;
        } elseif (($_POST['action'] ?? null) === 'open') {
            $database = db();
            if (delivery_rate_limited($database)) {
                http_response_code(429);
                $error = 'Hubo varios intentos. Espera unos minutos para volver a intentarlo.';
            } else {
                $matching = delivery_find_code($database, $_POST['code'] ?? null);
                if ($matching !== null && (bool) $matching['active']) {
                    delivery_grant_access($matching);
                    header('Location: entrega.php', true, 303);
                    exit;
                }
                http_response_code(422);
                $error = 'El código no está disponible. Revisa los caracteres o pide un código nuevo al Estudio.';
            }
        } else {
            http_response_code(400);
            $error = 'No se pudo abrir el formulario. Vuelve a intentarlo.';
        }
    }

    if ($error === '') {
        $database = db();
        $gallery = delivery_active_gallery($database);
        if ($gallery !== null) {
            $photoPage = delivery_photo_page($database, (int) $gallery['id'], $_GET['pagina'] ?? 1);
            $photos = $photoPage['photos'];
            $photoCount = $photoPage['total'];
            $page = $photoPage['page'];
            $pageCount = $photoPage['page_count'];
            $photoOffset = ($page - 1) * $photoPage['page_size'];
            $videos = delivery_videos($database, (int) $gallery['id']);
        }
    }
} catch (Throwable $exception) {
    error_log('Maison Lapin entrega: ' . $exception::class);
    http_response_code(503);
    $error = 'La galería no está disponible en este momento. Vuelve a intentarlo más tarde.';
}

$isPrivate = $gallery !== null;
$pagePhotoCount = count($photos);
$videoCount = count($videos);
$counts = [];
if ($photoCount > 0) {
    $counts[] = $photoCount === 1 ? '1 fotografía' : $photoCount . ' fotografías';
}
if ($videoCount > 0) {
    $counts[] = $videoCount === 1 ? '1 video' : $videoCount . ' videos';
}
$pageTitle = $isPrivate ? $gallery['title'] : 'Entrega privada';
if ($pageCount > 1) {
    $pageTitle .= ' · Página ' . $page;
}
$pageTitle .= ' — Maison Lapin';
?>
<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#10110f">
    <title><?= h($pageTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/mark.svg">
    <link rel="stylesheet" href="assets/fonts.css">
    <?php if ($error === '' && $pageCount > 1): ?><link rel="stylesheet" href="assets/pagination.css"><?php endif; ?>
    <link rel="stylesheet" href="assets/entrega.css">
    <?php if ($isPrivate && $error === '' && ($pagePhotoCount > 0 || $videoCount > 0)): ?><script src="assets/entrega.js" defer></script><?php endif; ?>
</head>
<body class="<?= $isPrivate ? 'delivery-private' : 'delivery-guest' ?>">
    <a class="delivery-skip" href="#principal">Saltar al contenido</a>
    <header class="delivery-header">
        <div class="delivery-shell delivery-header-inner">
            <a class="delivery-brand" href="./" aria-label="Maison Lapin, inicio">
                <img src="assets/mark.svg" width="43" height="43" alt="">
                <span translate="no">Maison Lapin</span>
            </a>
            <?php if ($isPrivate): ?>
                <form method="post" action="entrega.php">
                    <input type="hidden" name="csrf" value="<?= h($token) ?>">
                    <button class="delivery-text-button" type="submit" name="action" value="close">Cerrar galería</button>
                </form>
            <?php else: ?>
                <a class="delivery-text-button" href="index.php#obra">Volver al portafolio</a>
            <?php endif; ?>
        </div>
    </header>

    <?php if (!$isPrivate): ?>
        <main class="delivery-entry" id="principal" tabindex="-1" aria-labelledby="delivery-title">
            <figure class="delivery-entry-image">
                <img src="assets/demo-maison.webp" srcset="assets/demo-maison-small.webp 840w, assets/demo-maison.webp 1024w"
                     sizes="(min-width: 761px) 54vw, 100vw" width="1024" height="1536" alt="" fetchpriority="high">
                <figcaption>Imagen de demostración</figcaption>
            </figure>
            <div class="delivery-entry-copy">
                <h1 id="delivery-title">Galería privada</h1>
                <p id="delivery-code-hint">Introduce el código de 10 caracteres que compartió contigo el Estudio.</p>
                <form method="post" action="entrega.php" autocomplete="off" class="delivery-entry-form">
                    <input type="hidden" name="csrf" value="<?= h($token) ?>">
                    <label for="delivery-code">Código de acceso</label>
                    <input id="delivery-code" name="code" type="text" inputmode="text" enterkeyhint="go"
                           autocapitalize="characters" spellcheck="false" autocomplete="off"
                           minlength="10" maxlength="10" pattern="[A-Za-z0-9]{10}" required
                           aria-describedby="delivery-code-hint<?= $error !== '' ? ' delivery-code-error' : '' ?>"
                           <?= $error !== '' ? 'aria-invalid="true"' : '' ?>>
                    <?php if ($error !== ''): ?><p id="delivery-code-error" class="delivery-error" role="alert"><?= h($error) ?></p><?php endif; ?>
                    <button class="delivery-primary" type="submit" name="action" value="open">Abrir galería</button>
                </form>
            </div>
        </main>
    <?php else: ?>
        <main id="principal" tabindex="-1">
            <section class="delivery-intro" aria-labelledby="delivery-title">
                <div class="delivery-shell delivery-intro-inner">
                    <div class="delivery-intro-copy">
                        <p class="delivery-label">Entrega privada</p>
                        <h1 id="delivery-title"><?= h($gallery['title']) ?></h1>
                        <?php if ($gallery['description'] !== ''): ?><p class="delivery-description"><?= h($gallery['description']) ?></p><?php endif; ?>
                    </div>
                    <?php if ($error === '' && $counts !== []): ?>
                        <div class="delivery-intro-actions">
                            <p class="delivery-total"><?= h(implode(' · ', $counts)) ?></p>
                            <?php if ($photoCount > 0): ?>
                                <a class="delivery-primary delivery-zip" href="entrega-zip.php">Descargar galería en ZIP</a>
                                <p class="delivery-zip-note">El ZIP incluye las fotografías originales.</p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <?php if ($error !== '' || $photoCount > 0 || $videoCount === 0): ?>
            <section class="delivery-collection" id="fotografias" tabindex="-1" aria-label="<?= $photoCount > 0 ? 'Fotografías de la entrega' : 'Archivos de la entrega' ?>">
                <div class="delivery-shell">
                    <?php if ($error !== ''): ?>
                        <p class="delivery-empty" role="alert"><?= h($error) ?></p>
                    <?php elseif ($photoCount === 0): ?>
                        <p class="delivery-empty">Todavía no hay archivos en esta entrega.</p>
                    <?php elseif ($pagePhotoCount === 0): ?>
                        <p class="delivery-empty">En esta página ya no hay fotografías.</p>
                    <?php else: ?>
                        <?php if ($pageCount > 1): ?>
                            <?php
                            $firstPhoto = $photoOffset + 1;
                            $lastPhoto = $photoOffset + $pagePhotoCount;
                            $range = $firstPhoto === $lastPhoto ? (string) $firstPhoto : $firstPhoto . '–' . $lastPhoto;
                            ?>
                            <div class="delivery-photo-tools">
                                <p class="delivery-photo-range"><?= h($range) ?> de <?= $photoCount ?> fotografías</p>
                                <a href="#gallery-pagination">Ir a la paginación</a>
                            </div>
                        <?php endif; ?>
                        <div class="delivery-grid">
                            <?php foreach ($photos as $index => $photo): ?>
                                <?php
                                $media = 'entrega-archivo.php?id=' . (int) $photo['id'] . '&size=';
                                $thumbnailLoading = $index === 0 ? 'eager' : 'lazy';
                                $filename = $photo['original_name'];
                                $title = 'Fotografía ' . ($photoOffset + $index + 1);
                                ?>
                                <figure class="delivery-photo">
                                    <a class="delivery-photo-open" href="<?= h($media . 'web') ?>" aria-label="<?= h('Ver ' . $title) ?>"
                                       data-title="<?= h($title) ?>" data-filename="<?= h($filename) ?>" data-download="<?= h($media . 'original') ?>"
                                       data-width="<?= (int) $photo['web_width'] ?>" data-height="<?= (int) $photo['web_height'] ?>">
                                        <img class="photo-backdrop" src="<?= h($media . 'thumb') ?>" alt=""
                                             loading="<?= $thumbnailLoading ?>" decoding="async">
                                        <img src="<?= h($media . 'thumb') ?>" width="<?= (int) $photo['thumb_width'] ?>"
                                             height="<?= (int) $photo['thumb_height'] ?>" loading="<?= $thumbnailLoading ?>" decoding="async" alt="">
                                        <span class="delivery-photo-mark" aria-hidden="true">+</span>
                                    </a>
                                    <figcaption class="delivery-photo-caption">
                                        <span><?= h($filename) ?></span>
                                        <a class="delivery-download" href="<?= h($media . 'original') ?>" download
                                           aria-label="<?= h('Descargar original de ' . $title) ?>">Descargar original</a>
                                    </figcaption>
                                </figure>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($error === '' && $pageCount > 1): ?>
                        <?php
                        $paginationPath = 'entrega.php';
                        $paginationQuery = [];
                        $paginationFragment = '#fotografias';
                        require __DIR__ . '/sections/pagination.php';
                        ?>
                    <?php endif; ?>
                </div>
            </section>
            <?php endif; ?>

            <?php if ($error === '' && $videoCount > 0): ?>
                <section class="delivery-videos" aria-labelledby="delivery-videos-title">
                    <div class="delivery-shell">
                        <div class="delivery-videos-heading">
                            <h2 id="delivery-videos-title">Videos</h2>
                            <p>Si Drive solicita acceso, abre el video con la cuenta autorizada.</p>
                        </div>
                        <?php foreach ($videos as $video): ?>
                            <?php $playerId = 'delivery-video-' . (int) $video['id']; ?>
                            <article class="delivery-video" data-preview-url="<?= h(delivery_video_url($video, true)) ?>">
                                <div class="delivery-video-bar">
                                    <h3><?= h($video['title']) ?></h3>
                                    <div class="delivery-video-actions">
                                        <button class="delivery-text-button delivery-video-toggle" type="button"
                                                aria-expanded="false" aria-controls="<?= h($playerId) ?>" hidden>Reproducir aquí</button>
                                        <a class="delivery-text-button delivery-video-link" href="<?= h(delivery_video_url($video)) ?>"
                                           target="_blank" rel="noopener noreferrer">Ver en Drive</a>
                                    </div>
                                </div>
                                <div class="delivery-video-player" id="<?= h($playerId) ?>" hidden></div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </main>

        <?php if ($error === '' && $pagePhotoCount > 0): ?>
            <dialog class="delivery-viewer" aria-labelledby="delivery-viewer-title"
                    <?php if ($pageCount > 1): ?>aria-describedby="delivery-viewer-page"<?php endif; ?>
                    data-photo-offset="<?= $photoOffset ?>" data-photo-total="<?= $photoCount ?>">
                <div class="delivery-viewer-header">
                    <div>
                        <p id="delivery-viewer-title" aria-live="polite"></p>
                        <?php if ($pageCount > 1): ?><p class="delivery-viewer-page" id="delivery-viewer-page">Página <?= $page ?> de <?= $pageCount ?></p><?php endif; ?>
                    </div>
                    <button class="delivery-text-button delivery-viewer-close" type="button" aria-label="Cerrar visor">Cerrar</button>
                </div>
                <div class="delivery-viewer-stage">
                    <img class="delivery-viewer-image" alt="">
                    <p class="delivery-viewer-status" role="status"></p>
                </div>
                <div class="delivery-viewer-footer">
                    <nav class="delivery-viewer-controls" aria-label="Navegación entre fotografías">
                        <button class="delivery-text-button delivery-viewer-previous" type="button" aria-label="Fotografía anterior">Anterior</button>
                        <span class="delivery-viewer-count" aria-hidden="true"></span>
                        <button class="delivery-text-button delivery-viewer-next" type="button" aria-label="Fotografía siguiente">Siguiente</button>
                    </nav>
                    <a class="delivery-viewer-download" download>Descargar original</a>
                </div>
            </dialog>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>
