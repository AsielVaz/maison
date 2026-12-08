<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/api_tokens.php';

function photo_api_cli_help(): string
{
    return <<<'HELP'
        Tokens de escritura para la API de Maison Lapin.

        php api-token.php create "<nombre>" <portfolio|private|both>
        php api-token.php list
        php api-token.php revoke <id>

        portfolio   Acceso al portafolio público.
        private     Acceso a las entregas privadas.
        both        Acceso a las dos áreas.

        El secreto se muestra únicamente al crearlo. Guárdalo en un lugar seguro.
        HELP;
}

$command = $argv[1] ?? 'help';
$argumentCount = count($argv);
if (in_array($command, ['help', '--help', '-h'], true) && $argumentCount <= 2) {
    fwrite(STDOUT, photo_api_cli_help() . PHP_EOL);
    exit;
}

try {
    switch ($command) {
        case 'create':
            if ($argumentCount !== 4) {
                throw new InvalidArgumentException('Indica un nombre y un alcance.');
            }
            $token = photo_api_create_token(db(), $argv[2], $argv[3]);
            fwrite(STDOUT, 'Token creado con ID ' . $token['id'] . '.' . PHP_EOL);
            fwrite(STDOUT, $token['token'] . PHP_EOL);
            break;

        case 'list':
            if ($argumentCount !== 2) {
                throw new InvalidArgumentException('El comando list no acepta argumentos.');
            }
            $tokens = photo_api_list_tokens(db());
            if ($tokens === []) {
                fwrite(STDOUT, 'Todavía no hay tokens para la API.' . PHP_EOL);
                break;
            }
            fwrite(STDOUT, "ID\tNombre\tAlcance\tCreado\tRevocado" . PHP_EOL);
            foreach ($tokens as $token) {
                fwrite(STDOUT, implode("\t", [
                    $token['id'],
                    $token['name'],
                    $token['scope'],
                    $token['created_at'],
                    $token['revoked_at'] ?? '—',
                ]) . PHP_EOL);
            }
            break;

        case 'revoke':
            $id = $argumentCount === 3 ? filter_var($argv[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($id === false) {
                throw new InvalidArgumentException('Indica el ID numérico del token.');
            }
            if (!photo_api_revoke_token(db(), $id)) {
                fwrite(STDERR, 'No se encontró un token activo con ese ID.' . PHP_EOL);
                exit(1);
            }
            fwrite(STDOUT, 'Token revocado.' . PHP_EOL);
            break;

        default:
            throw new InvalidArgumentException('Comando desconocido.');
    }
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL . PHP_EOL . photo_api_cli_help() . PHP_EOL);
    exit(1);
} catch (PDOException $exception) {
    $message = (int) ($exception->errorInfo[1] ?? 0) === 1146
        ? 'Revisa la base de datos de .env y los permisos para crear las tablas de la API.'
        : 'No se pudo completar la operación. Revisa la conexión a MySQL.';
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'No se pudo completar la operación de forma segura.' . PHP_EOL);
    exit(1);
}
