<?php

declare(strict_types=1);

const MAISON_DEFAULT_BASE_URL = 'https://maisonlapin.art/';

function app_read_env(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException('No se pudo leer el archivo .env.');
    }

    $values = [];
    foreach ($lines as $index => $rawLine) {
        $line = trim($index === 0 && str_starts_with($rawLine, "\xEF\xBB\xBF") ? substr($rawLine, 3) : $rawLine);
        if ($line === '' || $line[0] === '#') {
            continue;
        }

        $error = 'Revisa el formato de .env en la línea ' . ($index + 1) . '.';
        if (!preg_match('/\A([A-Za-z_][A-Za-z0-9_]*)\s*=(.*)\z/', $line, $parts)) {
            throw new RuntimeException($error);
        }
        $value = trim($parts[2]);
        if (str_starts_with($value, '"')) {
            try {
                $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException($error);
            }
        } elseif (str_starts_with($value, "'")) {
            if (strlen($value) < 2 || !str_ends_with($value, "'")) {
                throw new RuntimeException($error);
            }
            $value = substr($value, 1, -1);
        }
        $values[$parts[1]] = $value;
    }
    return $values;
}

function app_config(): array
{
    static $config;

    if ($config === null) {
        $localFile = __DIR__ . '/config.local.php';
        $local = is_file($localFile) ? require $localFile : [];

        if (!is_array($local)) {
            throw new RuntimeException('La configuración local debe devolver un arreglo.');
        }

        $file = app_read_env(__DIR__ . '/.env');
        $defaults = [
            'db_host' => '127.0.0.1',
            'db_port' => '3306',
            'db_name' => 'lapin',
            'db_user' => 'root',
            'db_password' => '',
            'storage_dir' => '',
            'contact_email' => 'hola@maisonlapin.art',
            'base_url' => MAISON_DEFAULT_BASE_URL,
            'studio_password' => '',
            'delivery_key' => '',
            'api_key' => '',
        ];
        $config = $local;
        foreach ($defaults as $key => $default) {
            $name = 'MAISON_' . strtoupper($key);
            $processValue = getenv($name);
            $config[$key] = $processValue !== false ? $processValue : ($file[$name] ?? $local[$key] ?? $default);
        }
    }

    return $config;
}

function app_base_url(): string
{
    try {
        $url = (string) app_config()['base_url'];
    } catch (Throwable) {
        return MAISON_DEFAULT_BASE_URL;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return MAISON_DEFAULT_BASE_URL;
    }
    $parsed = parse_url($url);
    if (strtolower($parsed['scheme'] ?? '') !== 'https' ||
        isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['query']) || isset($parsed['fragment'])) {
        return MAISON_DEFAULT_BASE_URL;
    }
    return rtrim($url, '/') . '/';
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

        $candidate = new PDO(
            "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
            (string) $config['db_user'],
            (string) $config['db_password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ],
        );
        require_once __DIR__ . '/database_schema.php';
        ensure_database_schema($candidate);
        $connection = $candidate;
    }

    return $connection;
}

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function studio_error_details(Throwable $error): string
{
    $details = [];
    do {
        $code = (string) $error->getCode();
        $location = basename($error->getFile()) . ':' . $error->getLine();
        $header = $error::class . ($code !== '' && $code !== '0' ? ' (código ' . $code . ')' : '') . ' · ' . $location;
        $message = $error->getMessage();
        if ($error instanceof PhotoProcessingException) {
            $message .= "\n" . $error->diagnostic();
        }
        $details[] = $header . "\n" . $message;
        $error = $error->getPrevious();
    } while ($error !== null);

    return implode("\n\nCausa anterior\n", $details);
}

function storage_path_is_within(string $path, string $root): bool
{
    $path = rtrim(str_replace('\\', '/', $path), '/');
    $root = rtrim(str_replace('\\', '/', $root), '/');
    if (PHP_OS_FAMILY === 'Windows') {
        $path = strtolower($path);
        $root = strtolower($root);
    }
    return $path === $root || str_starts_with($path, $root . '/');
}

function storage_public_roots(): array
{
    $roots = [__DIR__];
    $webRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if ($webRoot !== '') {
        $roots[] = realpath($webRoot) ?: $webRoot;
    }

    // El instalador por CLI puede ejecutarse sin DOCUMENT_ROOT.
    $immediateParent = dirname(__DIR__);
    for ($parent = $immediateParent; dirname($parent) !== $parent; $parent = dirname($parent)) {
        $name = strtolower(basename($parent));
        if (in_array($name, ['public_html', 'httpdocs', 'htdocs', 'wwwroot', 'html'], true) ||
            ($parent === $immediateParent && $name === 'www')) {
            $roots[] = $parent;
            break;
        }
    }
    return $roots;
}

function storage_default_dir(array $publicRoots): string
{
    $legacy = dirname(__DIR__, 2) . '/data/maison-photos';
    if (is_dir($legacy) || (PHP_OS_FAMILY === 'Windows' && is_dir(dirname($legacy)))) {
        return $legacy;
    }

    $root = __DIR__;
    foreach ($publicRoots as $candidate) {
        if (storage_path_is_within($root, $candidate)) {
            $root = $candidate;
        }
    }
    return dirname($root) . '/maison-photos';
}

function storage_protect_project_img(string $directory): void
{
    if (PHP_SAPI !== 'cli' &&
        !preg_match('/Apache|LiteSpeed/i', $_SERVER['SERVER_SOFTWARE'] ?? '')) {
        throw new RuntimeException('Para guardar dentro de img, usa Apache o LiteSpeed con .htaccess activo.');
    }
    if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
        throw new RuntimeException('No se pudo crear la carpeta privada img.');
    }

    $guard = $directory . '/.htaccess';
    $policy = 'Require all denied';
    if (is_link($guard) || (file_exists($guard) && !is_file($guard))) {
        throw new RuntimeException('Revisa la protección .htaccess de la carpeta img.');
    }
    $existing = is_file($guard) ? @file_get_contents($guard) : null;
    if (is_string($existing) && trim($existing) === $policy) {
        return;
    }
    if ($existing !== null && $existing !== '') {
        throw new RuntimeException('Configura .htaccess dentro de img con Require all denied.');
    }

    $file = @fopen($guard, 'c+b');
    if ($file === false) {
        throw new RuntimeException('No se pudo proteger la carpeta img con .htaccess.');
    }
    try {
        if (!flock($file, LOCK_EX)) {
            throw new RuntimeException('No se pudo asegurar la protección de la carpeta img.');
        }
        $current = stream_get_contents($file);
        if ($current === '' && fwrite($file, $policy . "\n") === strlen($policy) + 1 && fflush($file)) {
            return;
        }
        if (!is_string($current) || trim($current) !== $policy) {
            throw new RuntimeException('Configura .htaccess dentro de img con Require all denied.');
        }
    } finally {
        fclose($file);
    }
}

function storage_dir(): string
{
    $publicRoots = storage_public_roots();
    $configured = (string) app_config()['storage_dir'];
    if (trim($configured) === '') {
        $configured = storage_default_dir($publicRoots);
    } elseif (trim($configured) === 'img') {
        $configured = __DIR__ . '/img';
    }
    $configured = rtrim(str_replace('\\', '/', $configured), '/');
    $name = basename($configured);

    $absolute = PHP_OS_FAMILY === 'Windows' ? '~\A(?:[A-Za-z]:)?/~' : '~\A/~';
    if (!preg_match($absolute, $configured) || $name === '' || $name === '.' || $name === '..' || str_contains($configured, "\0")) {
        throw new RuntimeException('MAISON_STORAGE_DIR debe ser img o una ruta absoluta del servidor.');
    }

    $parent = realpath(dirname($configured));
    $directory = realpath($configured);

    if ($directory === false) {
        if ($parent === false || !is_dir($parent) || is_link($configured)) {
            throw new RuntimeException('La carpeta que contiene a MAISON_STORAGE_DIR debe existir y PHP debe poder acceder a ella.');
        }

        $directory = $parent . '/' . $name;
    }

    $directory = rtrim(str_replace('\\', '/', $directory), '/');
    foreach ($publicRoots as $publicRoot) {
        if (storage_path_is_within($directory, $publicRoot)) {
            if (strcasecmp(basename($directory), 'img') !== 0 || !storage_path_is_within($directory, __DIR__)) {
                throw new RuntimeException('Usa una carpeta img protegida dentro del proyecto o una ruta fuera de la carpeta pública.');
            }
            storage_protect_project_img($directory);
            break;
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
