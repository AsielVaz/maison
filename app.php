<?php

declare(strict_types=1);

function app_config(): array
{
    static $config;

    if ($config === null) {
        $localFile = __DIR__ . '/config.local.php';
        $local = is_file($localFile) ? require $localFile : [];

        if (!is_array($local)) {
            throw new RuntimeException('La configuración local debe devolver un arreglo.');
        }

        $config = $local + [
            'db_host' => getenv('MAISON_DB_HOST') ?: '127.0.0.1',
            'db_port' => getenv('MAISON_DB_PORT') ?: '3306',
            'db_name' => getenv('MAISON_DB_NAME') ?: 'lapin',
            'db_user' => getenv('MAISON_DB_USER') ?: 'root',
            'db_password' => (string) getenv('MAISON_DB_PASSWORD'),
            'storage_dir' => getenv('MAISON_STORAGE_DIR') ?: dirname(__DIR__, 2) . '/data/maison-photos',
        ];
    }

    return $config;
}

function db(): PDO
{
    static $connection;

    if ($connection === null) {
        $config = app_config();
        $host = (string) $config['db_host'];
        $database = (string) $config['db_name'];
        $port = filter_var($config['db_port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);

        if ($port === false || !preg_match('/\A[a-z0-9_.:\[\]-]+\z/i', $host) || !preg_match('/\A[a-z0-9_-]+\z/i', $database)) {
            throw new RuntimeException('Revisa el servidor, el puerto y el nombre de la base de datos.');
        }

        $connection = new PDO(
            "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
            (string) $config['db_user'],
            (string) $config['db_password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ],
        );
    }

    return $connection;
}

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function storage_dir(): string
{
    $configured = str_replace('\\', '/', (string) app_config()['storage_dir']);
    $configured = rtrim($configured, '/');
    $name = basename($configured);

    if (!preg_match('~\A(?:[A-Za-z]:)?/~', $configured) || $name === '' || $name === '.' || $name === '..' || str_contains($configured, "\0")) {
        throw new RuntimeException('Configura una ruta absoluta para el archivo privado.');
    }

    $parent = realpath(dirname($configured));
    $directory = realpath($configured);

    if ($directory === false) {
        if ($parent === false || !is_dir($parent) || is_link($configured)) {
            throw new RuntimeException('La carpeta que contiene al archivo privado debe existir.');
        }

        $directory = $parent . '/' . $name;
    }

    $directory = rtrim(str_replace('\\', '/', $directory), '/');
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $publicRoots = [__DIR__];

    if ($documentRoot !== '') {
        $publicRoots[] = realpath($documentRoot) ?: $documentRoot;
    }

    if (strcasecmp(basename(dirname(__DIR__)), 'www') === 0) {
        $publicRoots[] = dirname(__DIR__);
    }

    $windows = PHP_OS_FAMILY === 'Windows';
    $path = $windows ? strtolower($directory) : $directory;

    foreach ($publicRoots as $publicRoot) {
        $root = rtrim(str_replace('\\', '/', $publicRoot), '/');
        $root = $windows ? strtolower($root) : $root;

        if ($path === $root || str_starts_with($path, $root . '/')) {
            throw new RuntimeException('El archivo privado debe estar fuera de la carpeta pública.');
        }
    }

    return $directory;
}

function studio_password_path(): string
{
    return storage_dir() . '/studio-password.hash';
}

function studio_password_hash(): string
{
    $path = studio_password_path();

    if (!is_file($path) || !is_readable($path)) {
        return '';
    }

    $hash = trim((string) file_get_contents($path, false, null, 0, 1024));

    return password_get_info($hash)['algoName'] === 'unknown' ? '' : $hash;
}
