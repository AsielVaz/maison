<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/delivery.php';
require_once __DIR__ . '/api_photo_upload.php';

$options = array_slice($argv, 1);
$validOptions = ['--rotate-password', '--password-stdin', '--help'];

if (array_diff($options, $validOptions) || in_array('--help', $options, true)) {
    fwrite(STDOUT, "Uso: php setup.php [--rotate-password] [--password-stdin]\n");
    exit((int) (bool) array_diff($options, $validOptions));
}

$rotatePassword = in_array('--rotate-password', $options, true);
$readPassword = in_array('--password-stdin', $options, true);

try {
    $database = db();
    $directory = storage_dir();

    if (!is_dir($directory) && !@mkdir($directory, 0750) && !is_dir($directory)) {
        throw new RuntimeException('No se pudo crear la carpeta del archivo privado.');
    }

    if (!is_writable($directory)) {
        throw new RuntimeException('PHP necesita permiso de escritura en el archivo privado.');
    }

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
            INDEX gallery (published, featured, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

    $database->query(<<<'SQL'
        SELECT id, title, category, location, taken_on, description, alt_text, published, featured, filename,
               original_name, original_bytes, width, height, web_width, web_height, web_bytes,
               thumb_width, thumb_height, thumb_bytes, web_ext, thumb_ext, created_at, updated_at
        FROM photos LIMIT 0
        SQL);
    delivery_install($database);
    photo_api_install_uploads($database);

    $path = studio_password_path();
    $lock = @fopen($directory . '/studio-password.lock', 'c');

    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('No se pudo reservar el archivo de credenciales.');
    }

    try {
        if (studio_password_hash() !== '' && !$rotatePassword) {
            if ($readPassword) {
                throw new RuntimeException('Para cambiar la contraseña existente, añade --rotate-password.');
            }

            fwrite(STDOUT, "La base de datos y el acceso al estudio están listos.\n");
        } else {
            $configuredPassword = (string) app_config()['studio_password'];
            $generated = !$readPassword && $configuredPassword === '';
            if ($readPassword) {
                $password = rtrim((string) fgets(STDIN, 1024), "\r\n");
            } elseif ($generated) {
                $password = strtr(base64_encode(random_bytes(18)), '+/', '-_');
            } else {
                $password = $configuredPassword;
            }

            if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
                throw new RuntimeException('Usa una contraseña de entre 12 y 72 bytes.');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT) . "\n";
            $temporary = @tempnam($directory, 'credential-');

            if ($temporary === false) {
                throw new RuntimeException('No se pudo crear el archivo de credenciales.');
            }

            try {
                if (@file_put_contents($temporary, $hash) !== strlen($hash) || !@chmod($temporary, 0640) || !@rename($temporary, $path)) {
                    throw new RuntimeException('No se pudo guardar la contraseña del estudio.');
                }
            } finally {
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }

            fwrite(STDOUT, "La base de datos y el acceso al estudio están listos.\n");

            if ($generated) {
                fwrite(STDOUT, "Contraseña del estudio (se muestra una sola vez): {$password}\n");
            }
        }
    } finally {
        fclose($lock);
    }
} catch (PDOException $exception) {
    $message = match ($exception->errorInfo[1] ?? 0) {
        1044, 1045 => 'MySQL rechazó la conexión o el usuario no tiene acceso a la base.',
        1049 => 'La base de datos indicada en la configuración no existe.',
        1054 => 'La tabla photos existente tiene una estructura incompatible.',
        2002, 2003 => 'No se pudo conectar con MySQL. Comprueba que esté en ejecución.',
        default => 'No se pudo preparar la base de datos de Maison Lapin. Código: ' . $exception->getCode(),
    };

    fwrite(STDERR, $message . "\n");
    exit(1);
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
