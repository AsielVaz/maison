<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

const PHOTO_MAX_BYTES = 64 * 1024 * 1024;
const PHOTO_MAX_PIXELS = 100_000_000;
const PHOTO_MAX_EDGE = 65_535;
const PHOTO_PROFILE_LIMIT = 2 * 1024 * 1024;

final class PhotoProcessingException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly string $operation,
        private readonly string $path,
        private readonly ?string $warning
    ) {
        parent::__construct($message);
    }

    public static function fromLastWarning(string $message, string $operation, string $path): self
    {
        return new self($message, $operation, $path, error_get_last()['message'] ?? null);
    }

    public function diagnostic(): string
    {
        $operation = $this->operation . '(' . $this->path . ')';
        return $this->warning === null ? $operation : $operation . "\n" . $this->warning;
    }
}

/** Store the untouched upload and prepare the two sizes used by the portfolio. */
function store_photo(array $upload): array
{
    $status = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($status !== UPLOAD_ERR_OK) {
        $message = match ($status) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'La fotografía supera el límite de carga del servidor.',
            UPLOAD_ERR_PARTIAL => 'La fotografía llegó incompleta. Intenta subirla de nuevo.',
            UPLOAD_ERR_NO_FILE => 'Selecciona una fotografía para subir.',
            default => 'El servidor no pudo recibir la fotografía. Intenta de nuevo.',
        };
        throw new InvalidArgumentException($message);
    }

    $path = $upload['tmp_name'] ?? '';
    if (!is_string($path) || !is_uploaded_file($path)) {
        throw new InvalidArgumentException('Selecciona un archivo válido para la fotografía.');
    }

    $bytes = filesize($path);
    if ($bytes === false || $bytes === 0 || $bytes > PHOTO_MAX_BYTES) {
        throw new InvalidArgumentException('Selecciona una fotografía de hasta 64 MB.');
    }

    $imageInfo = @getimagesize($path);
    $type = $imageInfo[2] ?? 0;
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $formats = [
        IMAGETYPE_JPEG => ['image/jpeg', 'imagecreatefromjpeg', 6],
        IMAGETYPE_PNG => ['image/png', 'imagecreatefrompng', 12],
        IMAGETYPE_WEBP => ['image/webp', 'imagecreatefromwebp', 10],
        IMAGETYPE_AVIF => ['image/avif', 'imagecreatefromavif', 16],
    ];
    if (!isset($formats[$type]) || $mime !== $formats[$type][0]) {
        throw new InvalidArgumentException('Usa una fotografía JPEG, PNG, WebP o AVIF.');
    }

    [, $decode, $bytesPerPixel] = $formats[$type];
    if (!function_exists($decode)) {
        throw new InvalidArgumentException('Este servidor no admite ese formato. Exporta la fotografía como JPEG o PNG.');
    }

    [$sourceWidth, $sourceHeight] = $imageInfo;
    check_photo_dimensions($sourceWidth, $sourceHeight, $bytesPerPixel);

    $metadata = photo_source_metadata($path, $type, $bytes);
    $orientation = $metadata['orientation'];
    $width = $orientation >= 5 ? $sourceHeight : $sourceWidth;
    $height = $orientation >= 5 ? $sourceWidth : $sourceHeight;

    $source = @$decode($path);
    if (!$source instanceof GdImage) {
        throw new InvalidArgumentException('No se pudo leer la fotografía. Exporta una imagen fija e intenta de nuevo.');
    }

    $name = str_replace('\\', '/', (string) ($upload['name'] ?? 'fotografía'));
    $name = mb_scrub(basename($name), 'UTF-8');
    $name = trim(preg_replace('/[\p{C}]+/u', '', $name) ?? '');
    $originalName = mb_substr($name !== '' ? $name : 'fotografía', 0, 255, 'UTF-8');

    $base = storage_dir();
    if (!is_dir($base)) {
        error_clear_last();
        if (!@mkdir($base, 0700, true)) {
            $warning = error_get_last()['message'] ?? null;
            if (!is_dir($base)) {
                throw new PhotoProcessingException('No se pudo crear el directorio privado de fotografías.', 'mkdir', $base, $warning);
            }
        }
    }
    $filename = bin2hex(random_bytes(16));
    $folder = $base . DIRECTORY_SEPARATOR . $filename;
    error_clear_last();
    if (!@mkdir($folder, 0700)) {
        throw PhotoProcessingException::fromLastWarning('No se pudo reservar un espacio privado para la fotografía.', 'mkdir', $folder);
    }

    $extension = function_exists('imagewebp') ? 'webp' : ($type === IMAGETYPE_JPEG ? 'jpg' : 'png');
    try {
        $web = write_photo_size($source, $orientation, 2560, 92, $extension, $folder . '/web.' . $extension, $metadata['profile']);
        $thumb = write_photo_size($source, $orientation, 900, 87, $extension, $folder . '/thumb.' . $extension, $metadata['profile']);
        $original = $folder . '/original';
        error_clear_last();
        if (!@move_uploaded_file($path, $original)) {
            throw PhotoProcessingException::fromLastWarning('No se pudo conservar el archivo original.', 'move_uploaded_file', $original);
        }
    } catch (Throwable $error) {
        discard_photo($filename);
        throw $error;
    }

    return [
        'filename' => $filename,
        'original_name' => $originalName,
        'original_bytes' => $bytes,
        'width' => $width,
        'height' => $height,
        'web_width' => $web['width'],
        'web_height' => $web['height'],
        'web_bytes' => $web['bytes'],
        'thumb_width' => $thumb['width'],
        'thumb_height' => $thumb['height'],
        'thumb_bytes' => $thumb['bytes'],
        'web_ext' => $extension,
        'thumb_ext' => $extension,
    ];
}

function delete_stored_photo(PDO $database, int $photoId, ?int $galleryId = null): bool
{
    if ($galleryId === null) {
        $selectSql = 'SELECT filename FROM photos WHERE id = ? FOR UPDATE';
        $deleteSql = 'DELETE FROM photos WHERE id = ?';
        $parameters = [$photoId];
    } else {
        $selectSql = 'SELECT filename FROM delivery_photos WHERE id = ? AND gallery_id = ? FOR UPDATE';
        $deleteSql = 'DELETE FROM delivery_photos WHERE id = ? AND gallery_id = ?';
        $parameters = [$photoId, $galleryId];
    }

    if (!$database->beginTransaction()) {
        throw new RuntimeException('No se pudo iniciar la eliminación de la fotografía.');
    }
    try {
        $select = $database->prepare($selectSql);
        $select->execute($parameters);
        $filename = $select->fetchColumn();
        if (!is_string($filename)) {
            throw new InvalidArgumentException('No se encontró la fotografía.');
        }

        $delete = $database->prepare($deleteSql);
        $delete->execute($parameters);
        if ($delete->rowCount() !== 1 || !$database->commit()) {
            throw new RuntimeException('No se pudo retirar la fotografía.');
        }
    } catch (Throwable $error) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $error;
    }

    $cleaned = discard_photo($filename);
    if (!$cleaned) {
        $storageId = preg_match('/\A[a-f0-9]{32}\z/', $filename) ? $filename : 'inválido';
        error_log('Maison Lapin: quedaron archivos pendientes al retirar la fotografía ' . $photoId
            . ' (archivo privado: ' . $storageId . ').');
    }
    return $cleaned;
}

function discard_photo(string $filename): bool
{
    if (!preg_match('/\A[a-f0-9]{32}\z/', $filename)) {
        return false;
    }

    clearstatcache(true);
    try {
        $storage = storage_dir();
    } catch (RuntimeException) {
        return false;
    }

    $folder = $storage . '/' . $filename;
    if (is_link($folder)) {
        return false;
    }
    if (!file_exists($folder)) {
        $parent = file_exists($storage) ? $storage : dirname($storage);
        return photo_directory_is_searchable($parent);
    }
    if (!photo_directory_is_searchable($folder) || !photo_path_is_direct($folder)) {
        return false;
    }

    $cleaned = true;
    $photoFiles = [
        'original',
        'web.webp', 'thumb.webp', 'web.jpg', 'thumb.jpg',
        'web.png', 'thumb.png', 'web.avif', 'thumb.avif',
    ];
    foreach ($photoFiles as $name) {
        $path = $folder . '/' . $name;
        if (is_link($path)) {
            $cleaned = false;
        } elseif (file_exists($path) && (!is_file($path) || !photo_path_is_direct($path) || !@unlink($path))) {
            $cleaned = false;
        }
    }
    if ($cleaned) {
        @rmdir($folder);
    }
    return $cleaned;
}

function photo_directory_is_searchable(string $path): bool
{
    return is_dir($path) && is_readable($path) && (PHP_OS_FAMILY === 'Windows' || is_executable($path));
}

function photo_path_is_direct(string $path): bool
{
    $resolved = realpath($path);
    return $resolved !== false && storage_path_is_within($resolved, $path) && storage_path_is_within($path, $resolved);
}

function check_photo_dimensions(int $width, int $height, int $decoderBytesPerPixel): void
{
    if ($width < 1 || $height < 1 || $width * $height > PHOTO_MAX_PIXELS) {
        throw new InvalidArgumentException('La resolución máxima es de 100 megapíxeles.');
    }
    if (max($width, $height) > PHOTO_MAX_EDGE) {
        throw new InvalidArgumentException('El lado más largo admite hasta 65 535 píxeles.');
    }

    $limit = ini_parse_quantity((string) ini_get('memory_limit'));
    $estimatedMemory = $width * $height * $decoderBytesPerPixel + 72 * 1024 * 1024;
    if ($limit > 0 && $estimatedMemory > $limit - memory_get_usage(true)) {
        throw new InvalidArgumentException('Este archivo requiere más memoria de la disponible. Sube una versión con menor resolución o exporta un JPEG de alta calidad.');
    }
}

function write_photo_size(
    GdImage $source,
    int $orientation,
    int $maxEdge,
    int $quality,
    string $extension,
    string $path,
    ?string $profile
): array {
    $width = imagesx($source);
    $height = imagesy($source);
    $ratio = min(1, $maxEdge / max($width, $height));
    $targetWidth = max(1, (int) round($width * $ratio));
    $targetHeight = max(1, (int) round($height * $ratio));
    error_clear_last();
    $frame = @imagecreatetruecolor($targetWidth, $targetHeight);
    if ($frame === false) {
        throw PhotoProcessingException::fromLastWarning('No se pudo preparar la versión optimizada.', 'imagecreatetruecolor', $path);
    }

    imagealphablending($frame, false);
    imagesavealpha($frame, true);
    error_clear_last();
    if (!@imagecopyresampled($frame, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height)) {
        throw PhotoProcessingException::fromLastWarning('No se pudo redimensionar la fotografía.', 'imagecopyresampled', $path);
    }

    $frame = orient_photo_image($frame, $orientation);
    error_clear_last();
    $written = match ($extension) {
        'jpg' => @imagejpeg($frame, $path, min(100, $quality + 2)),
        'png' => @imagepng($frame, $path, 6),
        default => @imagewebp($frame, $path, $quality),
    };
    // GD can return true even when it could not write a valid file.
    $encodingWarning = error_get_last()['message'] ?? null;
    error_clear_last();
    $info = $written ? @getimagesize($path) : false;
    if ($info === false || $info[0] !== imagesx($frame) || $info[1] !== imagesy($frame)) {
        throw new PhotoProcessingException(
            'El codificador no generó una imagen válida.',
            'Codificar y validar la versión ' . strtoupper($extension),
            $path,
            $encodingWarning ?? (error_get_last()['message'] ?? null)
        );
    }

    if ($extension === 'webp' && $profile !== null) {
        add_webp_color_profile($path, $profile, $info[0], $info[1]);
    }
    clearstatcache(true, $path);
    error_clear_last();
    $bytes = @filesize($path);
    if ($bytes === false || $bytes < 1) {
        throw PhotoProcessingException::fromLastWarning('No se pudo guardar la imagen optimizada.', 'filesize', $path);
    }
    return ['width' => $info[0], 'height' => $info[1], 'bytes' => $bytes];
}

function orient_photo_image(GdImage $frame, int $orientation): GdImage
{
    if (in_array($orientation, [2, 5, 7], true)) {
        imageflip($frame, IMG_FLIP_HORIZONTAL);
    } elseif ($orientation === 4) {
        imageflip($frame, IMG_FLIP_VERTICAL);
    }
    $angle = match ($orientation) {
        3 => 180,
        5, 8 => 90,
        6, 7 => 270,
        default => 0,
    };
    if ($angle === 0) {
        return $frame;
    }

    $transparent = imagecolorallocatealpha($frame, 0, 0, 0, 127);
    $rotated = imagerotate($frame, $angle, $transparent);
    if ($rotated === false) {
        throw new RuntimeException('No se pudo corregir la orientación de la fotografía.');
    }
    imagesavealpha($rotated, true);
    return $rotated;
}

/** Read only the metadata useful for display. GPS and other EXIF data stay with the original. */
function photo_source_metadata(string $path, int $type, int $bytes): array
{
    error_clear_last();
    $stream = @fopen($path, 'rb');
    if ($stream === false) {
        throw PhotoProcessingException::fromLastWarning('No se pudo leer el archivo temporal.', 'fopen', $path);
    }
    try {
        [$exif, $profile] = match ($type) {
            IMAGETYPE_JPEG => read_jpeg_photo_metadata($stream, $bytes),
            IMAGETYPE_PNG, IMAGETYPE_WEBP => read_chunked_photo_metadata($stream, $type, $bytes),
            default => [null, null],
        };
    } finally {
        fclose($stream);
    }

    return [
        'orientation' => $exif === null ? 1 : photo_exif_orientation($exif),
        'profile' => valid_photo_color_profile($profile) ? $profile : null,
    ];
}

function read_jpeg_photo_metadata($stream, int $bytes): array
{
    fseek($stream, 2);
    $exif = null;
    $segments = [];
    $totalSegments = null;
    $profileBytes = 0;
    while (ftell($stream) < $bytes && fgetc($stream) === "\xff") {
        do {
            $marker = fgetc($stream);
        } while ($marker === "\xff");
        if ($marker === false || $marker === "\xda" || $marker === "\xd9") {
            break;
        }
        $header = fread($stream, 2);
        if (!is_string($header) || strlen($header) !== 2) {
            break;
        }
        $length = unpack('n', $header)[1] - 2;
        if ($length < 0 || $length > $bytes - ftell($stream)) {
            break;
        }
        if ($length < 6 || !in_array($marker, ["\xe1", "\xe2"], true)) {
            fseek($stream, $length, SEEK_CUR);
            continue;
        }
        $segment = fread($stream, $length);
        if (!is_string($segment) || strlen($segment) !== $length) {
            break;
        }
        if ($marker === "\xe1" && str_starts_with($segment, "Exif\0\0")) {
            $exif ??= substr($segment, 6);
        }
        if ($marker === "\xe2" && $length > 14 && str_starts_with($segment, "ICC_PROFILE\0")) {
            $index = ord($segment[12]);
            $count = ord($segment[13]);
            $totalSegments ??= $count;
            if ($index > 0 && $index <= $count && $count === $totalSegments && !isset($segments[$index])) {
                $profileBytes += $length - 14;
                if ($profileBytes <= PHOTO_PROFILE_LIMIT) {
                    $segments[$index] = substr($segment, 14);
                }
            }
        }
    }
    if ($totalSegments !== null && count($segments) === $totalSegments) {
        ksort($segments);
        return [$exif, implode('', $segments)];
    }
    return [$exif, null];
}

function read_chunked_photo_metadata($stream, int $type, int $bytes): array
{
    $isPng = $type === IMAGETYPE_PNG;
    fseek($stream, $isPng ? 8 : 12);
    $exif = null;
    $profile = null;
    while (ftell($stream) <= $bytes - 8) {
        $header = fread($stream, 8);
        if (!is_string($header) || strlen($header) !== 8) {
            break;
        }
        if ($isPng) {
            $length = unpack('N', substr($header, 0, 4))[1];
            $chunk = substr($header, 4, 4);
            $trailer = 4;
        } else {
            $length = unpack('V', substr($header, 4, 4))[1];
            $chunk = substr($header, 0, 4);
            $trailer = $length % 2;
        }
        if ($length + $trailer > $bytes - ftell($stream)) {
            break;
        }
        if (in_array($chunk, ['acTL', 'ANIM'], true)) {
            throw new InvalidArgumentException('Usa una fotografía fija. El archivo contiene una animación.');
        }
        if ($length > 0 && $length <= PHOTO_PROFILE_LIMIT && in_array($chunk, ['eXIf', 'EXIF', 'iCCP', 'ICCP'], true)) {
            $data = fread($stream, $length);
            if (!is_string($data) || strlen($data) !== $length) {
                break;
            }
            if ($chunk === 'eXIf' || $chunk === 'EXIF') {
                $exif = str_starts_with($data, "Exif\0\0") ? substr($data, 6) : $data;
            } elseif ($chunk === 'ICCP') {
                $profile = $data;
            } else {
                $separator = strpos($data, "\0");
                if ($separator !== false && $separator + 2 < $length && $data[$separator + 1] === "\0") {
                    $decoded = @gzuncompress(substr($data, $separator + 2), PHOTO_PROFILE_LIMIT);
                    $profile = is_string($decoded) ? $decoded : null;
                }
            }
            fseek($stream, $trailer, SEEK_CUR);
        } else {
            fseek($stream, $length + $trailer, SEEK_CUR);
        }
    }
    return [$exif, $profile];
}

function photo_exif_orientation(string $tiff): int
{
    if (strlen($tiff) < 8) {
        return 1;
    }
    $byteOrder = substr($tiff, 0, 2);
    if ($byteOrder !== 'II' && $byteOrder !== 'MM') {
        return 1;
    }
    $short = $byteOrder === 'II' ? 'v' : 'n';
    $long = $byteOrder === 'II' ? 'V' : 'N';
    $header = unpack($short . 'magic/' . $long . 'offset', $tiff, 2);
    $offset = $header['offset'];
    if ($header['magic'] !== 42 || $offset < 8 || $offset + 2 > strlen($tiff)) {
        return 1;
    }
    $count = unpack($short, $tiff, $offset)[1];
    for ($index = 0, $entry = $offset + 2; $index < $count && $entry + 12 <= strlen($tiff); $index++, $entry += 12) {
        $tag = unpack($short . 'id/' . $short . 'type/' . $long . 'count/' . $short . 'value', $tiff, $entry);
        if ($tag['id'] === 0x0112 && $tag['type'] === 3 && $tag['count'] === 1) {
            return $tag['value'] >= 1 && $tag['value'] <= 8 ? $tag['value'] : 1;
        }
    }
    return 1;
}

function valid_photo_color_profile(?string $profile): bool
{
    return $profile !== null
        && strlen($profile) >= 132
        && strlen($profile) <= PHOTO_PROFILE_LIMIT
        && unpack('N', $profile)[1] === strlen($profile)
        && substr($profile, 16, 4) === 'RGB '
        && substr($profile, 36, 4) === 'acsp';
}

/** GD drops source profiles. Attach an RGB ICC profile without re-encoding WebP pixels. */
function add_webp_color_profile(string $path, string $profile, int $width, int $height): void
{
    error_clear_last();
    $file = @file_get_contents($path);
    if ($file === false || substr($file, 0, 4) !== 'RIFF' || substr($file, 8, 4) !== 'WEBP') {
        throw PhotoProcessingException::fromLastWarning('No se pudo leer la versión WebP.', 'file_get_contents', $path);
    }
    $chunks = substr($file, 12);
    if (str_starts_with($chunks, 'VP8X')) {
        $extended = substr($chunks, 0, 18);
        $extended[8] = chr(ord($extended[8]) | 0x20);
        $chunks = substr($chunks, 18);
    } else {
        $alpha = str_starts_with($chunks, 'VP8L') && (ord($chunks[12]) & 0x10) ? 0x10 : 0;
        $extended = 'VP8X' . pack('V', 10) . chr(0x20 | $alpha) . "\0\0\0"
            . substr(pack('V', $width - 1), 0, 3) . substr(pack('V', $height - 1), 0, 3);
    }
    $iccChunk = 'ICCP' . pack('V', strlen($profile)) . $profile;
    if (strlen($profile) % 2 !== 0) {
        $iccChunk .= "\0";
    }
    $body = 'WEBP' . $extended . $iccChunk . $chunks;
    $content = 'RIFF' . pack('V', strlen($body)) . $body;
    error_clear_last();
    if (@file_put_contents($path, $content, LOCK_EX) !== strlen($content)) {
        throw PhotoProcessingException::fromLastWarning('No se pudo conservar el perfil de color.', 'file_put_contents', $path);
    }
}
