<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/api_photo_upload.php';

ini_set('display_errors', '0');
delivery_private_headers();
header('Content-Type: application/json; charset=utf-8');

function photo_api_reply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

function photo_api_fail(int $status, string $code, string $message): never
{
    photo_api_reply($status, ['ok' => false, 'error' => ['code' => $code, 'message' => $message]]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    photo_api_fail(405, 'method_not_allowed', 'Usa POST para subir fotografías.');
}

$loopback = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)
    && preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?\z/i', $_SERVER['HTTP_HOST'] ?? '');
if (!$loopback && (empty($_SERVER['HTTPS']) || strtolower($_SERVER['HTTPS']) === 'off')) {
    photo_api_fail(403, 'https_required', 'Usa HTTPS para conectarte desde otro equipo.');
}

try {
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $token = null;
    if (preg_match('/\A(?i:Bearer) (mlp_[a-f0-9]{64})\z/', $authorization, $match)) {
        $database = db();
        $token = photo_api_token($database, $match[1]);
    }
    if ($token === null) {
        header('WWW-Authenticate: Bearer realm="Maison Lapin"');
        photo_api_fail(401, 'unauthorized', 'Proporciona un token Bearer vigente de Maison Lapin.');
    }

    $now = time();
    if (photo_api_rate_limited($database, $token['id'], $now)) {
        header('Retry-After: ' . (60 - $now % 60));
        photo_api_fail(429, 'rate_limited', 'Espera antes de enviar más fotografías.');
    }

    $requestKey = strtolower($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '');
    if (!preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $requestKey)) {
        throw new InvalidArgumentException('Envía un UUID en el encabezado Idempotency-Key.');
    }
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0])) !== 'multipart/form-data') {
        photo_api_fail(415, 'unsupported_media_type', 'Envía multipart/form-data con un archivo.');
    }
    $bodyBytes = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    $postLimit = ini_parse_quantity((string) ini_get('post_max_size'));
    if (($postLimit > 0 && $bodyBytes > $postLimit) || $bodyBytes > PHOTO_MAX_BYTES + 65536) {
        photo_api_fail(413, 'upload_too_large', 'La solicitud supera el límite de carga.');
    }

    $destination = $_POST['destination'] ?? '';
    if (!in_array($destination, ['portfolio', 'private'], true)) {
        throw new InvalidArgumentException('El destino debe ser portfolio o private.');
    }
    if ($token['scope'] !== 'both' && $token['scope'] !== $destination) {
        photo_api_fail(403, 'forbidden_scope', 'Este token no tiene permiso para subir al destino solicitado.');
    }

    $fields = photo_api_fields($_POST, $destination);
    $upload = photo_api_upload_file($_FILES);
    $result = photo_api_save($database, $token['id'], $requestKey, $destination, $fields, $upload);
    photo_api_reply($result['replayed'] ? 200 : 201, ['ok' => true] + $result);
} catch (PhotoApiRequestError $exception) {
    photo_api_fail($exception->status, $exception->errorCode, $exception->getMessage());
} catch (InvalidArgumentException $exception) {
    photo_api_fail(422, 'invalid_input', $exception->getMessage());
} catch (Throwable $exception) {
    error_log('Maison Lapin API upload: ' . $exception::class . ' ' . $exception->getCode());
    photo_api_fail(503, 'unavailable', 'La carga no está disponible en este momento. Intenta más tarde.');
}
