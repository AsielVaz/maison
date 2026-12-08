<?php

declare(strict_types=1);

require_once __DIR__ . '/api_tokens.php';
require_once __DIR__ . '/delivery.php';
require_once __DIR__ . '/photo_catalog_write.php';

const PHOTO_API_PER_MINUTE = 30;

final class PhotoApiRequestError extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}

function photo_api_install_uploads(PDO $database): void
{
    photo_api_install_tokens($database);
    $database->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS photo_api_uploads (
            token_id BIGINT UNSIGNED NOT NULL,
            request_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            receipt TEXT DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (token_id, request_key),
            FOREIGN KEY (token_id) REFERENCES photo_api_tokens(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    $database->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS photo_api_rate (
            token_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
            minute_bucket INT UNSIGNED NOT NULL,
            attempts TINYINT UNSIGNED NOT NULL,
            FOREIGN KEY (token_id) REFERENCES photo_api_tokens(id) ON DELETE CASCADE
        ) ENGINE=InnoDB
        SQL);
}

function photo_api_rate_limited(PDO $database, int $tokenId, int $now): bool
{
    $bucket = intdiv($now, 60);
    $statement = $database->prepare(
        'INSERT INTO photo_api_rate (token_id, minute_bucket, attempts) VALUES (?, ?, 1)
         ON DUPLICATE KEY UPDATE
             attempts = IF(minute_bucket = ?, LEAST(attempts + 1, ?), 1), minute_bucket = ?'
    );
    $statement->execute([$tokenId, $bucket, $bucket, PHOTO_API_PER_MINUTE + 1, $bucket]);
    $lookup = $database->prepare('SELECT attempts FROM photo_api_rate WHERE token_id = ? AND minute_bucket = ?');
    $lookup->execute([$tokenId, $bucket]);
    return (int) $lookup->fetchColumn() > PHOTO_API_PER_MINUTE;
}

function photo_api_upload_file(array $files): array
{
    $upload = $files['photo'] ?? null;
    if (count($files) !== 1 || !is_array($upload) || !is_int($upload['error'] ?? null)) {
        throw new InvalidArgumentException('Envía una fotografía en el campo photo.');
    }
    if (in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new PhotoApiRequestError(413, 'upload_too_large', 'La fotografía supera el límite de carga del servidor.');
    }
    if (in_array($upload['error'], [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION], true)) {
        throw new PhotoApiRequestError(503, 'unavailable', 'El servidor no pudo recibir la fotografía. Intenta más tarde.');
    }
    if ($upload['error'] !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
        throw new InvalidArgumentException('La fotografía no llegó completa. Envía de nuevo el archivo.');
    }
    $bytes = filesize($upload['tmp_name']);
    if ($bytes === false || $bytes < 1) {
        throw new InvalidArgumentException('El archivo de fotografía está vacío.');
    }
    if ($bytes > PHOTO_MAX_BYTES) {
        throw new PhotoApiRequestError(413, 'upload_too_large', 'Selecciona una fotografía de hasta 64 MB.');
    }
    return $upload;
}

function photo_api_fields(array $post, string $destination): array
{
    $extra = $destination === 'private' ? ['gallery_code'] : [...PORTFOLIO_PHOTO_TEXT_FIELDS, 'published', 'featured'];
    if (array_diff(array_keys($post), ['destination', ...$extra])) {
        throw new InvalidArgumentException('Revisa los campos permitidos para este destino.');
    }
    foreach ($post as $value) {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            throw new InvalidArgumentException('Envía los campos como texto UTF-8.');
        }
    }

    if ($destination === 'private') {
        $code = delivery_normalize_code($post['gallery_code'] ?? null);
        if ($code === null) {
            throw new InvalidArgumentException('Proporciona un código de galería válido de 10 caracteres.');
        }
        return ['gallery_code' => $code];
    }

    $fields = [];
    foreach (PORTFOLIO_PHOTO_TEXT_FIELDS as $name) {
        $fields[$name] = trim(str_replace(["\r\n", "\r"], "\n", $post[$name] ?? ''));
    }
    foreach (['published', 'featured'] as $name) {
        $value = $post[$name] ?? '0';
        if (!in_array($value, ['0', '1'], true)) {
            throw new InvalidArgumentException('Los campos published y featured aceptan 0 o 1.');
        }
        $fields[$name] = (int) $value;
    }
    if ($fields['featured'] && !$fields['published']) {
        throw new InvalidArgumentException('Para destacar una fotografía, envía published=1.');
    }
    return portfolio_validate_photo_fields($fields);
}

function photo_api_save(PDO $database, int $tokenId, ?string $requestKey, string $destination, array $fields, array $upload): array
{
    $digest = $requestKey === null ? null : hash_file('sha256', $upload['tmp_name']);
    if ($digest === false) {
        throw new RuntimeException('No se pudo verificar el archivo recibido.');
    }
    $image = null;
    $committing = false;

    $database->beginTransaction();
    try {
        $galleryId = null;
        if ($destination === 'private') {
            // Keep the destination bound to the submitted code until the receipt commits.
            $gallery = delivery_find_code($database, $fields['gallery_code'], true);
            if ($gallery === null) {
                throw new PhotoApiRequestError(404, 'gallery_not_found', 'La galería no está disponible con ese código.');
            }
            $galleryId = (int) $gallery['id'];
            // Legacy receipts use the stored digest, never the access code.
            $fields = ['gallery_digest' => $gallery['code_digest']];
        }

        if ($requestKey !== null) {
            $fingerprintFields = $fields;
            // An empty optional camera field must match receipts created before it was added.
            if ($destination === 'portfolio' && ($fingerprintFields['camera'] ?? '') === '') {
                unset($fingerprintFields['camera']);
            }
            $fingerprint = hash('sha256', json_encode(
                [$destination, $fingerprintFields, mb_scrub($upload['name'], 'UTF-8'), $digest],
                JSON_THROW_ON_ERROR
            ));
            $reserve = $database->prepare(
                'INSERT INTO photo_api_uploads (token_id, request_key, fingerprint) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE request_key = request_key'
            );
            $reserve->execute([$tokenId, $requestKey, $fingerprint]);
            $lookup = $database->prepare(
                'SELECT fingerprint, receipt FROM photo_api_uploads WHERE token_id = ? AND request_key = ? FOR UPDATE'
            );
            $lookup->execute([$tokenId, $requestKey]);
            $record = $lookup->fetch();
            if (!hash_equals($record['fingerprint'], $fingerprint)) {
                throw new PhotoApiRequestError(409, 'idempotency_conflict', 'Esta clave ya se usó con otro archivo o con otros datos.');
            }
            if ($record['receipt'] !== null) {
                $photo = json_decode($record['receipt'], true, 512, JSON_THROW_ON_ERROR);
                $database->rollBack();
                return ['photo' => $photo, 'replayed' => true];
            }
        }

        $image = store_photo($upload);
        $id = $galleryId !== null
            ? delivery_write_photo($database, $galleryId, $image)
            : portfolio_write_photo($database, 0, $fields, $image);
        $photo = ['id' => $id, 'destination' => $destination] + array_intersect_key($image, array_flip([
            'original_name', 'original_bytes', 'width', 'height',
        ]));
        if ($destination === 'portfolio') {
            $photo['published'] = (bool) $fields['published'];
            $photo['featured'] = (bool) $fields['featured'];
        }
        if ($requestKey !== null) {
            $save = $database->prepare('UPDATE photo_api_uploads SET receipt = ? WHERE token_id = ? AND request_key = ?');
            $save->execute([json_encode($photo, JSON_THROW_ON_ERROR), $tokenId, $requestKey]);
        }

        $committing = true;
        $database->commit();
        return ['photo' => $photo, 'replayed' => false];
    } catch (Throwable $exception) {
        $rolledBack = $database->inTransaction() && $database->rollBack();
        // Preserve an original when a lost commit response leaves its database outcome unknown.
        if ($image !== null && (!$committing || $rolledBack)) {
            discard_photo($image['filename']);
        }
        throw $exception;
    }
}
