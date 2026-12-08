<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/image_pipeline.php';
require_once __DIR__ . '/photo_catalog_write.php';

$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/studio.php'));
session_start([
    'use_strict_mode' => 1,
    'use_only_cookies' => 1,
    'cookie_path' => rtrim($basePath, '/') . '/',
    'cookie_httponly' => true,
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'cookie_samesite' => 'Strict',
]);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function studio_redirect(string $location = 'studio.php'): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

function studio_text(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }

    return trim(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $value));
}

function studio_bytes(int $bytes): string
{
    if ($bytes >= 1024 ** 2) {
        return number_format($bytes / (1024 ** 2), 1, ',', ' ') . ' MB';
    }

    return number_format(max(1, $bytes / 1024), 0, ',', ' ') . ' kB';
}

function studio_metadata(): array
{
    $fields = [];
    foreach (PORTFOLIO_PHOTO_TEXT_FIELDS as $name) {
        $fields[$name] = studio_text($_POST, $name);
    }

    $fields['published'] = (int) (($_POST['published'] ?? '') === '1');
    $fields['featured'] = (int) ($fields['published'] && ($_POST['featured'] ?? '') === '1');

    return $fields;
}

function studio_save(PDO $connection, int $id, array $fields): int
{
    $fields = portfolio_validate_photo_fields($fields);
    $image = null;

    try {
        if ($id === 0) {
            $upload = $_FILES['photo'] ?? null;
            if (!is_array($upload)) {
                throw new InvalidArgumentException('Selecciona un archivo de fotografía.');
            }
            $image = store_photo($upload);
        }

        $connection->beginTransaction();
        $id = portfolio_write_photo($connection, $id, $fields, $image);
        $connection->commit();

        return $id;
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        if ($image !== null) {
            discard_photo($image['filename']);
        }
        throw $exception;
    }
}

$authenticated = ($_SESSION['studio_authenticated'] ?? false) === true;
$_SESSION['studio_csrf'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['studio_csrf'];
$flash = $_SESSION['studio_flash'] ?? '';
$flashError = $_SESSION['studio_flash_error'] ?? '';
unset($_SESSION['studio_flash'], $_SESSION['studio_flash_error']);

$errors = $flashError === '' ? [] : [$flashError];
$records = [];
$categories = [];
$selected = null;
$values = [];
$pageSize = 16;
$pageNumber = max(1, filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1);
$pageCount = 1;
$photoCount = 0;
$editId = max(0, filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0);
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$canEdit = false;
$configuredPassword = '';
$passwordHash = '';

if (!$authenticated) {
    try {
        $passwordFromEnv = (string) app_config()['studio_password'];
        if ($passwordFromEnv === '') {
            $passwordHash = studio_password_hash();
        } elseif (strlen($passwordFromEnv) < 12 || strlen($passwordFromEnv) > 72 || str_contains($passwordFromEnv, "\0")) {
            $errors[] = 'Configura MAISON_STUDIO_PASSWORD con un valor de 12 a 72 bytes.';
        } else {
            $configuredPassword = $passwordFromEnv;
        }
    } catch (Throwable $exception) {
        error_log('Maison Lapin studio configuration: ' . $exception::class);
    }
}
$loginAvailable = $configuredPassword !== '' || $passwordHash !== '';

$action = '';
if ($isPost) {
    $submittedToken = studio_text($_POST, 'csrf');
    $phpPostLimit = ini_parse_quantity((string) ini_get('post_max_size'));
    if (!$_POST && $phpPostLimit > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $phpPostLimit) {
        http_response_code(413);
        $errors[] = 'El archivo supera el límite de carga del servidor. Verifica que pese hasta 64 MB.';
    } elseif (!hash_equals($token, $submittedToken)) {
        http_response_code(400);
        $errors[] = 'La sesión de este formulario cambió. Vuelve a intentarlo.';
    } else {
        $action = studio_text($_POST, 'action');
    }
}

if ($action === 'login' && !$authenticated && $loginAvailable) {
    $password = $_POST['password'] ?? '';
    if (time() < ($_SESSION['studio_retry_after'] ?? 0)) {
        $errors[] = 'Espera un momento antes de volver a intentarlo.';
    } elseif (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0") ||
        !($configuredPassword !== '' ? hash_equals($configuredPassword, $password) : password_verify($password, $passwordHash))) {
        $_SESSION['studio_retry_after'] = time() + 2;
        $errors[] = 'La contraseña no coincide.';
    } else {
        session_regenerate_id(true);
        $_SESSION = [
            'studio_authenticated' => true,
            'studio_csrf' => bin2hex(random_bytes(32)),
        ];
        studio_redirect();
    }
}

if ($action === 'logout' && $authenticated) {
    $_SESSION = [];
    session_regenerate_id(true);
    studio_redirect();
}

if ($authenticated) {
    try {
        $connection = db();
        if ($action === 'save') {
            $submittedId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $values = studio_metadata();
            try {
                if (!is_int($submittedId) || $submittedId < 0) {
                    throw new InvalidArgumentException('Abre de nuevo la fotografía para editarla.');
                }
                $editId = $submittedId;
                $savedId = studio_save($connection, $editId, $values);
                $_SESSION['studio_csrf'] = bin2hex(random_bytes(32));
                $_SESSION['studio_flash'] = $values['published']
                    ? 'La fotografía está publicada en el portafolio.'
                    : 'La fotografía se guardó como borrador.';
                studio_redirect('studio.php?edit=' . $savedId . '#editor');
            } catch (InvalidArgumentException $exception) {
                http_response_code(422);
                $errors[] = $exception->getMessage();
            } catch (Throwable $exception) {
                http_response_code(500);
                error_log('Maison Lapin studio save failed: ' . $exception::class . ' ' . $exception->getCode());
                $errors[] = "No se pudo guardar la fotografía.\n" . studio_error_details($exception);
            }
        }
        if ($action === 'delete_photo') {
            $submittedId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            try {
                if (!is_int($submittedId) || $submittedId !== $editId) {
                    throw new InvalidArgumentException('Vuelve a abrir la fotografía antes de eliminarla.');
                }
                $filesRemoved = delete_stored_photo($connection, $submittedId);
                if ($filesRemoved) {
                    $_SESSION['studio_flash'] = 'La fotografía se eliminó del portafolio.';
                } else {
                    $_SESSION['studio_flash_error'] = 'La fotografía se retiró del portafolio. Quedaron archivos pendientes en el almacenamiento.';
                }
                studio_redirect('studio.php?page=' . $pageNumber . '#editor');
            } catch (InvalidArgumentException $exception) {
                http_response_code(422);
                $errors[] = $exception->getMessage();
            } catch (Throwable $exception) {
                http_response_code(500);
                error_log('Maison Lapin studio delete failed: ' . $exception::class . ' ' . $exception->getCode());
                $errors[] = "No se pudo eliminar la fotografía.\n" . studio_error_details($exception);
            }
        }

        if ($editId > 0) {
            $find = $connection->prepare('SELECT * FROM photos WHERE id = ?');
            $find->execute([$editId]);
            $selected = $find->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($selected === null) {
                http_response_code(404);
                $errors[] = 'La fotografía solicitada no está en el archivo.';
            }
        }

        $photoCount = (int) $connection->query('SELECT COUNT(*) FROM photos')->fetchColumn();
        $pageCount = max(1, (int) ceil($photoCount / $pageSize));
        $pageNumber = min($pageNumber, $pageCount);
        $list = $connection->prepare('SELECT * FROM photos ORDER BY created_at DESC, id DESC LIMIT :size OFFSET :offset');
        $list->bindValue('size', $pageSize, PDO::PARAM_INT);
        $list->bindValue('offset', ($pageNumber - 1) * $pageSize, PDO::PARAM_INT);
        $list->execute();
        $records = $list->fetchAll(PDO::FETCH_ASSOC);
        $categories = $connection->query("SELECT DISTINCT category FROM photos WHERE category <> '' ORDER BY category")
            ->fetchAll(PDO::FETCH_COLUMN);
        $canEdit = true;
    } catch (Throwable $exception) {
        http_response_code(503);
        error_log('Maison Lapin studio unavailable: ' . $exception::class . ' ' . $exception->getCode());
        $errors[] = match ($action) {
            'save' => "No se pudo acceder al archivo para guardar la fotografía.\n" . studio_error_details($exception),
            'delete_photo' => "No se pudo acceder al archivo para eliminar la fotografía.\n" . studio_error_details($exception),
            default => 'El archivo no está disponible. Revisa que MySQL esté activo y vuelve a cargar la página.',
        };
    }
}

$values += $selected ?? [];
$isEditing = $selected !== null;
$formPublished = (bool) ($values['published'] ?? false);
$formFeatured = (bool) ($values['featured'] ?? false);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Estudio privado | Maison Lapin</title>
    <link rel="icon" href="assets/mark.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/fonts.css">
    <link rel="stylesheet" href="assets/studio.css">
    <script src="assets/studio.js" defer></script>
</head>
<body class="studio">
<header class="studio-header">
    <div class="studio-header-inner">
        <a class="studio-brand" href="index.php">
            <img src="assets/mark.svg" alt="" width="42" height="42">
            <span>Maison Lapin</span>
        </a>
        <nav aria-label="Navegación del estudio">
            <a href="index.php">Ver portafolio</a>
            <?php if ($authenticated): ?>
                <a href="clientes.php">Entregas</a>
                <form action="studio.php" method="post">
                    <input type="hidden" name="csrf" value="<?= h($token) ?>">
                    <button type="submit" name="action" value="logout" class="studio-link">Cerrar sesión</button>
                </form>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="studio-content<?= $authenticated ? '' : ' studio-content-login' ?>">
    <?php if (!$authenticated): ?>
        <section class="studio-login" aria-labelledby="studio-title">
            <h1 id="studio-title">Estudio privado</h1>
            <p>Accede para organizar y publicar tu trabajo.</p>

            <?php foreach ($errors as $error): ?>
                <p class="studio-notice studio-error" role="alert"><?= h($error) ?></p>
            <?php endforeach; ?>

            <?php if ($loginAvailable): ?>
                <form action="studio.php" method="post" class="studio-login-form">
                    <input type="hidden" name="csrf" value="<?= h($token) ?>">
                    <label for="studio-password">Contraseña</label>
                    <input id="studio-password" name="password" type="password" autocomplete="current-password" required>
                    <button class="studio-button" type="submit" name="action" value="login">Entrar al estudio</button>
                </form>
            <?php else: ?>
                <p class="studio-notice" role="status">Define <code>MAISON_STUDIO_PASSWORD</code> en el archivo <code>.env</code> para habilitar el acceso.</p>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <div class="studio-intro">
            <h1>Estudio privado</h1>
            <p>Prepara tus fotografías y elige cuáles aparecen en el portafolio.</p>
        </div>

        <?php if ($canEdit): ?>
            <div class="studio-desk">
                <section id="editor" class="studio-editor" aria-labelledby="editor-title">
                    <div class="studio-section-head">
                        <h2 id="editor-title"><?= $isEditing ? 'Editar fotografía' : 'Nueva fotografía' ?></h2>
                        <?php if ($isEditing): ?><a href="studio.php#editor">Subir otra</a><?php endif; ?>
                    </div>

                    <?php if ($flash !== ''): ?>
                        <p class="studio-notice studio-success" role="status"><?= h($flash) ?></p>
                    <?php endif; ?>
                    <?php foreach ($errors as $error): ?>
                        <p class="studio-notice studio-error studio-diagnostic" role="alert"><?= h($error) ?></p>
                    <?php endforeach; ?>

                    <?php if ($isEditing): ?>
                        <figure class="studio-current">
                            <img src="photo.php?id=<?= (int) $selected['id'] ?>&amp;size=thumb"
                                 alt="<?= h($selected['alt_text'] ?: $selected['title']) ?>">
                            <figcaption>
                                <span>Original · <?= studio_bytes((int) $selected['original_bytes']) ?></span>
                                <span><?= h(strtoupper($selected['web_ext'])) ?> · <?= studio_bytes((int) $selected['web_bytes']) ?> · <?= (int) $selected['web_width'] ?> × <?= (int) $selected['web_height'] ?> px</span>
                            </figcaption>
                        </figure>
                        <details class="studio-remove">
                            <summary>Eliminar fotografía</summary>
                            <form action="studio.php?edit=<?= (int) $selected['id'] ?>&amp;page=<?= $pageNumber ?>#editor" method="post">
                                <input type="hidden" name="csrf" value="<?= h($token) ?>">
                                <input type="hidden" name="action" value="delete_photo">
                                <input type="hidden" name="id" value="<?= (int) $selected['id'] ?>">
                                <p>Se borrarán «<?= h($selected['title']) ?>» y sus archivos, incluido el original.</p>
                                <button class="studio-remove-submit" type="submit">Confirmar eliminación</button>
                            </form>
                        </details>
                    <?php endif; ?>

                    <form action="studio.php<?= $isEditing ? '?edit=' . (int) $selected['id'] : '' ?>#editor" method="post"
                          enctype="multipart/form-data" class="studio-edit-form" data-photo-form>
                        <input type="hidden" name="csrf" value="<?= h($token) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="id" value="<?= $isEditing ? (int) $selected['id'] : 0 ?>">

                        <?php if (!$isEditing): ?>
                            <div class="studio-upload" data-drop-area>
                                <input id="studio-photo" type="file" name="photo" class="visually-hidden"
                                       accept=".jpg,.jpeg,.png,.webp,.avif,image/jpeg,image/png,image/webp,image/avif"
                                       aria-describedby="file-spec" required data-photo-input>
                                <label for="studio-photo" class="studio-upload-label">
                                    <span class="studio-upload-icon" aria-hidden="true">＋</span>
                                    <span class="studio-upload-action">Seleccionar fotografía</span>
                                    <span class="studio-upload-instruction">También puedes arrastrar el archivo aquí.</span>
                                    <img alt="" class="studio-upload-preview" data-preview hidden>
                                </label>
                                <p id="file-spec" class="studio-upload-spec">JPG, PNG, WebP o AVIF. Límite de 64 MB por archivo.</p>
                                <p class="studio-file-feedback" data-file-feedback aria-live="polite" hidden></p>
                            </div>
                        <?php endif; ?>

                        <div class="studio-fields">
                            <div class="studio-field studio-span">
                                <label for="studio-photo-title">Título</label>
                                <input id="studio-photo-title" name="title" maxlength="160" value="<?= h($values['title'] ?? '') ?>" required>
                            </div>
                            <div class="studio-field">
                                <label for="studio-category">Categoría</label>
                                <input id="studio-category" name="category" list="studio-categories" maxlength="100" value="<?= h($values['category'] ?? '') ?>">
                                <datalist id="studio-categories">
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?= h($category) ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                            </div>
                            <div class="studio-field">
                                <label for="studio-location">Lugar de captura</label>
                                <input id="studio-location" name="location" maxlength="180" value="<?= h($values['location'] ?? '') ?>">
                            </div>
                            <div class="studio-field">
                                <label for="studio-date">Fecha de captura</label>
                                <input id="studio-date" type="date" name="taken_on" min="1000-01-01" max="9999-12-31" value="<?= h($values['taken_on'] ?? '') ?>">
                            </div>
                            <div class="studio-field">
                                <label for="studio-camera">Cámara (opcional)</label>
                                <input id="studio-camera" name="camera" maxlength="180" value="<?= h($values['camera'] ?? '') ?>">
                            </div>
                            <div class="studio-field studio-span">
                                <label for="studio-alt">Texto alternativo</label>
                                <input id="studio-alt" name="alt_text" maxlength="300" value="<?= h($values['alt_text'] ?? '') ?>" placeholder="Describe lo que se ve en la imagen">
                            </div>
                            <div class="studio-field studio-span">
                                <label for="studio-description">Descripción</label>
                                <textarea id="studio-description" name="description" maxlength="4000" rows="3"><?= h($values['description'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <fieldset class="studio-visibility">
                            <legend>Visibilidad</legend>
                            <div class="studio-radios">
                                <label><input type="radio" name="published" value="0" <?= $formPublished ? '' : 'checked' ?>> Borrador</label>
                                <label><input type="radio" name="published" value="1" <?= $formPublished ? 'checked' : '' ?>> Publicar en el portafolio</label>
                            </div>
                            <label class="studio-feature">
                                <input type="checkbox" name="featured" value="1" <?= $formFeatured ? 'checked' : '' ?> data-featured>
                                Mostrar como foto de portada
                            </label>
                            <p class="studio-help">La portada muestra una fotografía publicada a la vez.</p>
                        </fieldset>

                        <button class="studio-button" type="submit" data-save><?= $isEditing ? 'Guardar cambios' : 'Guardar fotografía' ?></button>
                        <p class="studio-help" data-saving role="status" hidden>Preparando la fotografía. Mantén esta ventana abierta.</p>
                    </form>
                </section>

                <section class="studio-library" aria-labelledby="library-title">
                    <div class="studio-section-head">
                        <h2 id="library-title">Archivo</h2>
                        <span class="studio-count"><?= $photoCount ?> <?= $photoCount === 1 ? 'fotografía' : 'fotografías' ?></span>
                    </div>

                    <?php if (!$records): ?>
                        <p class="studio-empty">Tu archivo está vacío. Añade una fotografía para preparar el portafolio.</p>
                    <?php else: ?>
                        <ul class="studio-library-list">
                            <?php foreach ($records as $record): ?>
                                <li>
                                    <a class="studio-library-entry" href="studio.php?edit=<?= (int) $record['id'] ?>&amp;page=<?= $pageNumber ?>#editor"
                                       <?= $isEditing && $editId === (int) $record['id'] ? 'aria-current="page"' : '' ?>>
                                        <img loading="lazy" src="photo.php?id=<?= (int) $record['id'] ?>&amp;size=thumb" alt="" width="78" height="64">
                                        <span class="studio-entry-copy">
                                            <strong><?= h($record['title']) ?></strong>
                                            <span><?= h(implode(' / ', array_filter([$record['category'], $record['location']], static fn ($value) => $value !== ''))) ?></span>
                                        </span>
                                        <span class="studio-entry-status<?= $record['published'] ? ' studio-status-live' : '' ?>">
                                            <?= $record['featured'] ? 'Portada' : ($record['published'] ? 'Publicada' : 'Borrador') ?>
                                        </span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($pageCount > 1): ?>
                            <nav class="studio-pagination" aria-label="Páginas del archivo">
                                <?php if ($pageNumber > 1): ?><a href="studio.php?page=<?= $pageNumber - 1 ?>#library-title">Anterior</a><?php endif; ?>
                                <span>Página <?= $pageNumber ?> de <?= $pageCount ?></span>
                                <?php if ($pageNumber < $pageCount): ?><a href="studio.php?page=<?= $pageNumber + 1 ?>#library-title">Siguiente</a><?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            </div>
        <?php else: ?>
            <?php foreach ($errors as $error): ?>
                <p class="studio-notice studio-error studio-diagnostic" role="alert"><?= h($error) ?></p>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>
</main>

<footer class="studio-footer"><small>maisonlapin.art</small></footer>
</body>
</html>
