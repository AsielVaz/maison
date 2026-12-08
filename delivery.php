<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/image_pipeline.php';
require_once __DIR__ . '/pagination.php';

const DELIVERY_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
const DELIVERY_SESSION = 'MaisonDelivery';
const DELIVERY_ACCESS_SECONDS = 8 * 60 * 60;
const DELIVERY_SECRET_BYTES = 32;

function delivery_install_schema(PDO $database): void
{
    $database->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS delivery_clients (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(160) NOT NULL,
            email VARCHAR(254) NOT NULL DEFAULT '',
            phone VARCHAR(60) NOT NULL DEFAULT '',
            notes TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX client_names (name, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    $database->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS delivery_galleries (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            client_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(160) NOT NULL,
            description TEXT NOT NULL,
            active TINYINT UNSIGNED NOT NULL DEFAULT 0,
            access_version INT UNSIGNED NOT NULL DEFAULT 1,
            code_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
            code_cipher VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX delivery_client (client_id, id),
            FOREIGN KEY (client_id) REFERENCES delivery_clients (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    $database->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS delivery_photos (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            gallery_id BIGINT UNSIGNED NOT NULL,
            filename CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
            original_name VARCHAR(255) NOT NULL,
            original_bytes BIGINT UNSIGNED NOT NULL,
            width INT UNSIGNED NOT NULL,
            height INT UNSIGNED NOT NULL,
            web_width INT UNSIGNED NOT NULL,
            web_height INT UNSIGNED NOT NULL,
            web_bytes BIGINT UNSIGNED NOT NULL,
            thumb_width INT UNSIGNED NOT NULL,
            thumb_height INT UNSIGNED NOT NULL,
            thumb_bytes BIGINT UNSIGNED NOT NULL,
            web_ext VARCHAR(4) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            thumb_ext VARCHAR(4) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX delivered_photos (gallery_id, id),
            FOREIGN KEY (gallery_id) REFERENCES delivery_galleries (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    $database->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS delivery_videos (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            gallery_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(160) NOT NULL,
            drive_id VARCHAR(160) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            resource_key VARCHAR(200) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY delivered_drive_file (gallery_id, drive_id),
            FOREIGN KEY (gallery_id) REFERENCES delivery_galleries (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    $database->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS delivery_attempts (
            origin CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
            bucket INT UNSIGNED NOT NULL,
            attempts INT UNSIGNED NOT NULL,
            INDEX old_buckets (bucket)
        ) ENGINE=InnoDB
        SQL);
}

function delivery_read_key_file(string $path): ?string
{
    if (is_link($path) || (file_exists($path) && !is_file($path))) {
        throw new RuntimeException('Revisa el archivo privado de la clave de entregas.');
    }
    if (!is_file($path)) {
        return null;
    }
    $loaded = @file_get_contents($path, false, null, 0, DELIVERY_SECRET_BYTES + 1);
    if (!is_string($loaded) || strlen($loaded) !== DELIVERY_SECRET_BYTES) {
        throw new RuntimeException('La clave privada de entregas no se pudo leer o tiene un tamaño incorrecto.');
    }
    return $loaded;
}

function delivery_initialize_key(string $directory): string
{
    if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
        throw new RuntimeException('No se pudo crear el directorio privado de las entregas.');
    }
    $directory = storage_dir();
    $lockPath = $directory . '/delivery-key.lock';
    $lock = is_link($lockPath) ? false : @fopen($lockPath, 'cb');
    if ($lock === false) {
        throw new RuntimeException('No se pudo reservar la clave de las entregas.');
    }

    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('No se pudo bloquear la clave de las entregas.');
        }
        $keyPath = $directory . '/delivery.key';
        clearstatcache(true, $keyPath);
        $existing = delivery_read_key_file($keyPath);
        if ($existing !== null) {
            return $existing;
        }
        if (db()->query('SELECT 1 FROM delivery_galleries LIMIT 1')->fetchColumn() !== false) {
            throw new RuntimeException('Falta la clave privada de entregas. Recupérala desde el respaldo.');
        }

        $temporary = @tempnam($directory, 'delivery-key-');
        if ($temporary === false) {
            throw new RuntimeException('No se pudo preparar la clave de las entregas.');
        }
        try {
            $key = random_bytes(DELIVERY_SECRET_BYTES);
            if (!storage_path_is_within($temporary, $directory) || !@chmod($temporary, 0600) ||
                @file_put_contents($temporary, $key) !== DELIVERY_SECRET_BYTES || !@rename($temporary, $keyPath)) {
                throw new RuntimeException('No se pudo guardar la clave de las entregas.');
            }
            return $key;
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    } finally {
        fclose($lock);
    }
}

function delivery_secret(): string
{
    static $secret;
    if ($secret !== null) {
        return $secret;
    }
    if (!extension_loaded('sodium')) {
        throw new RuntimeException('Activa la extensión Sodium de PHP para usar las entregas privadas.');
    }

    $directory = storage_dir();
    $stored = delivery_read_key_file($directory . '/delivery.key');
    $configured = app_config()['delivery_key'] ?? '';
    if ($configured === '') {
        return $secret = $stored ?? delivery_initialize_key($directory);
    }

    $decoded = is_string($configured) ? base64_decode($configured, true) : false;
    if (!is_string($decoded) || strlen($decoded) !== DELIVERY_SECRET_BYTES) {
        throw new RuntimeException('MAISON_DELIVERY_KEY debe contener 32 bytes codificados en Base64.');
    }
    if ($stored !== null && !hash_equals($stored, $decoded)) {
        throw new RuntimeException('MAISON_DELIVERY_KEY no coincide con la clave privada de entregas.');
    }
    return $secret = $decoded;
}

function delivery_key_for(string $purpose): string
{
    return hash_hmac('sha256', 'maison-delivery:' . $purpose, delivery_secret(), true);
}

function delivery_normalize_code(mixed $input): ?string
{
    $code = is_string($input) ? strtoupper(trim($input)) : '';
    return strlen($code) === 10 && strspn($code, DELIVERY_ALPHABET) === 10 ? $code : null;
}

function delivery_code_digest(string $code): string
{
    return hash_hmac('sha256', $code, delivery_key_for('lookup'));
}

function delivery_new_code(): array
{
    $key = delivery_key_for('encryption');
    $code = '';
    for ($position = 0; $position < 10; $position++) {
        $code .= DELIVERY_ALPHABET[random_int(0, strlen(DELIVERY_ALPHABET) - 1)];
    }
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $cipher = sodium_crypto_secretbox($code, $nonce, $key);
    return [delivery_code_digest($code), base64_encode($nonce . $cipher)];
}

function delivery_gallery_code(array $gallery): string
{
    $key = delivery_key_for('encryption');
    $sealed = base64_decode((string) ($gallery['code_cipher'] ?? ''), true);
    $offset = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
    if ($sealed === false || strlen($sealed) !== $offset + SODIUM_CRYPTO_SECRETBOX_MACBYTES + 10) {
        throw new RuntimeException('El código cifrado de esta galería tiene un formato inválido.');
    }
    $code = sodium_crypto_secretbox_open(substr($sealed, $offset), substr($sealed, 0, $offset), $key);
    if ($code === false || delivery_normalize_code($code) !== $code ||
        !hash_equals($gallery['code_digest'], delivery_code_digest($code))) {
        throw new RuntimeException('No se pudo descifrar el código de la galería. Revisa que MAISON_DELIVERY_KEY o delivery.key corresponda a la clave original.');
    }
    return $code;
}

function delivery_gallery(PDO $database, int $id): ?array
{
    $statement = $database->prepare(
        'SELECT gallery.*, client.name AS client_name FROM delivery_galleries AS gallery
         JOIN delivery_clients AS client ON client.id = gallery.client_id WHERE gallery.id = ?'
    );
    $statement->execute([$id]);
    return $statement->fetch() ?: null;
}

function delivery_find_code(PDO $database, mixed $input): ?array
{
    $code = delivery_normalize_code($input);
    if ($code === null) {
        return null;
    }
    $statement = $database->prepare('SELECT id FROM delivery_galleries WHERE code_digest = ?');
    $statement->execute([delivery_code_digest($code)]);
    $id = $statement->fetchColumn();
    if ($id === false) {
        return null;
    }
    $gallery = delivery_gallery($database, (int) $id);
    return $gallery && hash_equals($gallery['code_digest'], delivery_code_digest($code)) ? $gallery : null;
}

/** Retry only a unique-code collision, never a failed client or gallery lookup. */
function delivery_assign_code(PDOStatement $statement, array $values, ?string $previousDigest = null): void
{
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $assignment = delivery_new_code();
        if ($assignment[0] === $previousDigest) {
            continue;
        }
        try {
            $statement->execute([...$assignment, ...$values]);
            return;
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
        }
    }
    throw new RuntimeException('No se pudo asignar un código de acceso. Intenta de nuevo.');
}

function delivery_create_gallery(PDO $database, int $clientId, string $title, string $description): int
{
    $title = trim($title);
    if ($title === '' || mb_strlen($title) > 160 || mb_strlen($description) > 4000) {
        throw new InvalidArgumentException('Usa un título de hasta 160 caracteres y una descripción de hasta 4000.');
    }
    $client = $database->prepare('SELECT 1 FROM delivery_clients WHERE id = ?');
    $client->execute([$clientId]);
    if (!$client->fetchColumn()) {
        throw new InvalidArgumentException('Selecciona un cliente registrado.');
    }
    $statement = $database->prepare(
        'INSERT INTO delivery_galleries (code_digest, code_cipher, client_id, title, description) VALUES (?, ?, ?, ?, ?)'
    );
    delivery_assign_code($statement, [$clientId, $title, $description]);
    return (int) $database->lastInsertId();
}

function delivery_delete_client(PDO $database, int $clientId): bool
{
    return delivery_delete_records($database, $clientId, null);
}

function delivery_delete_gallery(PDO $database, int $clientId, int $galleryId): bool
{
    return delivery_delete_records($database, $clientId, $galleryId);
}

/** Remove the database records before cleaning their files, so a rollback never loses an original. */
function delivery_delete_records(PDO $database, int $clientId, ?int $galleryId): bool
{
    if (!$database->beginTransaction()) {
        throw new RuntimeException('No se pudo iniciar la eliminación.');
    }

    $filenames = [];
    try {
        // Foreign key checks serialize additions to a locked client or gallery.
        $client = $database->prepare('SELECT id FROM delivery_clients WHERE id = ? FOR UPDATE');
        $client->execute([$clientId]);
        if ($client->fetchColumn() === false) {
            throw new InvalidArgumentException('Ese cliente ya no está registrado.');
        }

        $scope = $galleryId === null ? 'client_id = ?' : 'client_id = ? AND id = ?';
        $parameters = $galleryId === null ? [$clientId] : [$clientId, $galleryId];
        $galleries = $database->prepare("SELECT id FROM delivery_galleries WHERE $scope ORDER BY id FOR UPDATE");
        $galleries->execute($parameters);
        $galleryIds = $galleries->fetchAll(PDO::FETCH_COLUMN);
        if ($galleryId !== null && $galleryIds === []) {
            throw new InvalidArgumentException('Esa galería ya no pertenece al cliente.');
        }

        $photos = $database->prepare('SELECT filename FROM delivery_photos WHERE gallery_id = ? FOR UPDATE');
        $removePhotos = $database->prepare('DELETE FROM delivery_photos WHERE gallery_id = ?');
        $removeVideos = $database->prepare('DELETE FROM delivery_videos WHERE gallery_id = ?');
        foreach ($galleryIds as $id) {
            $photos->execute([$id]);
            array_push($filenames, ...$photos->fetchAll(PDO::FETCH_COLUMN));
            $removePhotos->execute([$id]);
            $removeVideos->execute([$id]);
        }

        $database->prepare("DELETE FROM delivery_galleries WHERE $scope")->execute($parameters);
        if ($galleryId === null) {
            $database->prepare('DELETE FROM delivery_clients WHERE id = ?')->execute([$clientId]);
        }
        if (!$database->commit()) {
            throw new RuntimeException('No se pudo completar la eliminación.');
        }
    } catch (Throwable $error) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $error;
    }

    $cleaned = true;
    foreach ($filenames as $filename) {
        if (!discard_photo($filename)) {
            $storageId = preg_match('/\A[a-f0-9]{32}\z/', $filename) ? $filename : 'inválido';
            error_log('Maison Lapin: quedó pendiente la limpieza del archivo privado ' . $storageId . '.');
            $cleaned = false;
        }
    }
    return $cleaned;
}

function delivery_rotate_code(PDO $database, int $id): void
{
    $gallery = delivery_gallery($database, $id);
    if ($gallery === null) {
        throw new InvalidArgumentException('La galería ya no está disponible.');
    }
    $statement = $database->prepare(
        'UPDATE delivery_galleries SET code_digest = ?, code_cipher = ?, access_version = access_version + 1 WHERE id = ?'
    );
    delivery_assign_code($statement, [$id], $gallery['code_digest']);
}

function delivery_set_active(PDO $database, int $id, bool $active): void
{
    $statement = $database->prepare(
        'UPDATE delivery_galleries SET active = ?, access_version = access_version + 1 WHERE id = ? AND active <> ?'
    );
    $statement->execute([(int) $active, $id, (int) $active]);
}

function delivery_store_photo(PDO $database, int $id, array $upload): int
{
    if (delivery_gallery($database, $id) === null) {
        throw new InvalidArgumentException('Selecciona una galería existente.');
    }
    $image = store_photo($upload);
    try {
        return delivery_write_photo($database, $id, $image);
    } catch (Throwable $exception) {
        discard_photo($image['filename']);
        throw $exception;
    }
}

function delivery_write_photo(PDO $database, int $id, array $image): int
{
    $statement = $database->prepare(
        'INSERT INTO delivery_photos
          (gallery_id, filename, original_name, original_bytes, width, height, web_width, web_height,
           web_bytes, thumb_width, thumb_height, thumb_bytes, web_ext, thumb_ext)
         VALUES
          (:gallery_id, :filename, :original_name, :original_bytes, :width, :height, :web_width, :web_height,
           :web_bytes, :thumb_width, :thumb_height, :thumb_bytes, :web_ext, :thumb_ext)'
    );
    $statement->execute(['gallery_id' => $id] + $image);
    return (int) $database->lastInsertId();
}

function delivery_photos(PDO $database, int $id): array
{
    $statement = $database->prepare('SELECT * FROM delivery_photos WHERE gallery_id = ? ORDER BY id');
    $statement->execute([$id]);
    return $statement->fetchAll();
}

function delivery_photo_page(PDO $database, int $galleryId, mixed $requestedPage = 1): array
{
    $count = $database->prepare('SELECT COUNT(*) FROM delivery_photos WHERE gallery_id = ?');
    $count->execute([$galleryId]);
    $page = pagination_bounds($requestedPage, (int) $count->fetchColumn(), 20);
    if ($page['total'] === 0) {
        return $page + ['photos' => []];
    }

    $statement = $database->prepare(
        'SELECT * FROM delivery_photos WHERE gallery_id = ? ORDER BY id ASC LIMIT ? OFFSET ?'
    );
    $statement->bindValue(1, $galleryId, PDO::PARAM_INT);
    $statement->bindValue(2, $page['page_size'], PDO::PARAM_INT);
    $statement->bindValue(3, ($page['page'] - 1) * $page['page_size'], PDO::PARAM_INT);
    $statement->execute();

    return $page + ['photos' => $statement->fetchAll()];
}

function delivery_drive_reference(string $input): ?array
{
    $input = trim($input);
    if (strlen($input) > 2048 || preg_match('/[\x00-\x20\x7f]/', $input) || str_contains($input, '\\')) {
        return null;
    }

    $url = parse_url($input);
    if ($url === false || strtolower($url['scheme'] ?? '') !== 'https' ||
        strtolower($url['host'] ?? '') !== 'drive.google.com' ||
        isset($url['user']) || isset($url['pass']) || ($url['port'] ?? 443) !== 443) {
        return null;
    }

    parse_str($url['query'] ?? '', $query);
    $path = $url['path'] ?? '';
    if (preg_match('~\A/file/(?:u/[0-9]+/)?d/([A-Za-z0-9_-]{1,160})(?:/(?:view|preview|edit))?/?\z~', $path, $matches)) {
        $id = $matches[1];
    } elseif (in_array($path, ['/open', '/uc'], true)) {
        $id = $query['id'] ?? '';
    } else {
        return null;
    }

    $key = $query['resourcekey'] ?? '';
    if (!is_string($id) || !preg_match('/\A[A-Za-z0-9_-]{1,160}\z/', $id) ||
        !is_string($key) || !preg_match('/\A[A-Za-z0-9_-]{0,200}\z/', $key)) {
        return null;
    }
    return ['drive_id' => $id, 'resource_key' => $key];
}

function delivery_video_url(array $video, bool $preview = false): string
{
    $url = 'https://drive.google.com/file/d/' . rawurlencode($video['drive_id']) . ($preview ? '/preview' : '/view');
    if ($video['resource_key'] !== '') {
        $url .= '?resourcekey=' . rawurlencode($video['resource_key']);
    }
    return $url;
}

function delivery_save_video(PDO $database, int $id, string $title, string $url): void
{
    $title = trim($title);
    if ($title === '' || mb_strlen($title) > 160 || str_contains($title, "\n")) {
        throw new InvalidArgumentException('Escribe un título para el video de hasta 160 caracteres.');
    }
    $reference = delivery_drive_reference($url);
    if ($reference === null) {
        throw new InvalidArgumentException('Pega un enlace válido de un video de Google Drive.');
    }

    $statement = $database->prepare(
        'INSERT INTO delivery_videos (gallery_id, title, drive_id, resource_key) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE title = ?, resource_key = ?'
    );
    $statement->execute([$id, $title, $reference['drive_id'], $reference['resource_key'], $title, $reference['resource_key']]);
}

function delivery_remove_video(PDO $database, int $galleryId, int $videoId): void
{
    $statement = $database->prepare('DELETE FROM delivery_videos WHERE gallery_id = ? AND id = ?');
    $statement->execute([$galleryId, $videoId]);
    if ($statement->rowCount() === 0) {
        throw new InvalidArgumentException('Ese video ya no está en la galería.');
    }
}

function delivery_videos(PDO $database, int $id): array
{
    $statement = $database->prepare('SELECT id, title, drive_id, resource_key FROM delivery_videos WHERE gallery_id = ? ORDER BY id');
    $statement->execute([$id]);
    return $statement->fetchAll();
}

function delivery_private_headers(): void
{
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('X-Content-Type-Options: nosniff');
}

function delivery_open_session(?string $name = null): void
{
    if ($name !== null) {
        session_name($name);
    }
    $basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/entrega.php'));
    session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'use_trans_sid' => 0,
        'cookie_path' => rtrim($basePath, '/') . '/',
        'cookie_httponly' => true,
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'cookie_samesite' => 'Strict',
        'cache_limiter' => '',
    ]);
}

function delivery_start_session(): void
{
    delivery_open_session(DELIVERY_SESSION);
}

function delivery_admin_session(): void
{
    delivery_open_session();
}

function delivery_grant_access(array $gallery): void
{
    if ((int) $gallery['active'] !== 1) {
        throw new InvalidArgumentException('La galería no está disponible.');
    }
    session_regenerate_id(true);
    $_SESSION['delivery_grant'] = [
        'id' => (int) $gallery['id'],
        'version' => (int) $gallery['access_version'],
        'expires' => time() + DELIVERY_ACCESS_SECONDS,
    ];
}

function delivery_active_gallery(PDO $database): ?array
{
    $grant = $_SESSION['delivery_grant'] ?? null;
    if (!is_array($grant) || ($grant['expires'] ?? 0) <= time()) {
        unset($_SESSION['delivery_grant']);
        return null;
    }
    $gallery = delivery_gallery($database, (int) ($grant['id'] ?? 0));
    if ($gallery === null || (int) $gallery['active'] !== 1 || (int) $gallery['access_version'] !== ($grant['version'] ?? 0)) {
        unset($_SESSION['delivery_grant']);
        return null;
    }
    return $gallery;
}

/** Use the actual peer IP instead of a client-supplied forwarding header. */
function delivery_rate_limited(PDO $database): bool
{
    $origin = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? 'local', delivery_key_for('attempts'));
    $bucket = intdiv(time(), 600);
    $statement = $database->prepare(
        'INSERT INTO delivery_attempts (origin, bucket, attempts) VALUES (?, ?, 1)
         ON DUPLICATE KEY UPDATE
             attempts = IF(delivery_attempts.bucket = ?, LEAST(delivery_attempts.attempts + 1, 13), 1),
             bucket = ?'
    );
    $statement->execute([$origin, $bucket, $bucket, $bucket]);
    $lookup = $database->prepare('SELECT attempts FROM delivery_attempts WHERE origin = ?');
    $lookup->execute([$origin]);
    $blocked = (int) $lookup->fetchColumn() > 12;
    if (random_int(1, 32) === 1) {
        $clean = $database->prepare('DELETE FROM delivery_attempts WHERE bucket < ? LIMIT 500');
        $clean->execute([$bucket - 144]);
    }
    return $blocked;
}
