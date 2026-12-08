<?php

declare(strict_types=1);

function ensure_database_schema(PDO $database): void
{
    $schema = $database->query(<<<'SQL'
        SELECT COUNT(*) AS table_count, EXISTS (
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'photos' AND COLUMN_NAME = 'camera'
        ) AS has_camera
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
          AND TABLE_NAME IN (
              'photos',
              'delivery_clients', 'delivery_galleries', 'delivery_photos', 'delivery_videos', 'delivery_attempts',
              'photo_api_tokens', 'photo_api_uploads', 'photo_api_rate'
          )
        SQL)->fetch(PDO::FETCH_ASSOC);
    if ((int) $schema['table_count'] !== 9) {
        install_database_tables($database);
    }
    if (!(bool) $schema['has_camera']) {
        ensure_photo_camera_column($database);
    }
}

function ensure_photo_camera_column(PDO $database): void
{
    $exists = $database->query(<<<'SQL'
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'photos' AND COLUMN_NAME = 'camera'
        SQL)->fetchColumn();
    if ($exists !== false) {
        return;
    }

    try {
        $database->exec("ALTER TABLE photos ADD COLUMN camera VARCHAR(180) NOT NULL DEFAULT ''");
    } catch (PDOException $exception) {
        // Concurrent requests can detect the same missing column before either ALTER completes.
        if ((int) ($exception->errorInfo[1] ?? 0) !== 1060) {
            throw $exception;
        }
    }
}

function install_database_tables(PDO $database): void
{
    require_once __DIR__ . '/delivery.php';
    require_once __DIR__ . '/api_photo_upload.php';

    $database->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS photos (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(160) NOT NULL,
            category VARCHAR(100) NOT NULL DEFAULT '',
            location VARCHAR(180) NOT NULL DEFAULT '',
            taken_on DATE NULL DEFAULT NULL,
            description TEXT NOT NULL,
            alt_text VARCHAR(300) NOT NULL DEFAULT '',
            published TINYINT UNSIGNED NOT NULL DEFAULT 0,
            featured TINYINT UNSIGNED NOT NULL DEFAULT 0,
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
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            camera VARCHAR(180) NOT NULL DEFAULT '',
            INDEX gallery (published, featured, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

    $database->query(<<<'SQL'
        SELECT id, title, category, location, taken_on, description, alt_text, published, featured, filename,
               original_name, original_bytes, width, height, web_width, web_height, web_bytes,
               thumb_width, thumb_height, thumb_bytes, web_ext, thumb_ext, created_at, updated_at
        FROM photos LIMIT 0
        SQL);
    delivery_install_schema($database);
    photo_api_install_uploads($database);
}
