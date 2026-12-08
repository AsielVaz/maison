<?php

declare(strict_types=1);

const DELIVERY_ZIP_U16_MAX = 0xffff;
const DELIVERY_ZIP_U32_MAX = 0xffffffff;
const DELIVERY_ZIP_UTF8 = 0x0800;

function delivery_zip_safe_stem(string $name, string $fallback): string
{
    if (!mb_check_encoding($name, 'UTF-8')) {
        return $fallback;
    }
    $safe = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '-', $name);
    $safe = preg_replace('/[\p{Cc}\p{Cf}]/u', '', $safe) ?? '';
    $safe = trim($safe, " .");
    if ($safe === '') {
        return $fallback;
    }
    if (preg_match('/\A(?:CON|PRN|AUX|NUL|COM[0-9¹²³]|LPT[0-9¹²³]|CONIN\$|CONOUT\$)(?:\.|\z)/iu', $safe)) {
        $safe = 'foto-' . $safe;
    }
    return rtrim(mb_strcut($safe, 0, 190, 'UTF-8'), " .");
}

/** Prepare flat, portable filename entries exclusively from the gallery's stored originals. */
function delivery_zip_manifest(array $photos, string $storage): ?array
{
    $root = realpath($storage);
    if ($root === false) {
        return null;
    }
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $names = [];
    $entries = [];
    $fileinfo = new finfo(FILEINFO_MIME_TYPE);
    $imageExtensions = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'image/avif' => ['avif'],
    ];

    foreach ($photos as $photo) {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $photo['filename'])) {
            return null;
        }
        $folder = $root . '/' . $photo['filename'];
        $path = $folder . '/original';
        $resolved = realpath($path);
        if ($resolved === false || is_link($folder) || is_link($path) || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $resolved = str_replace('\\', '/', $resolved);
        if (PHP_OS_FAMILY === 'Windows' ? strcasecmp($resolved, $path) !== 0 : $resolved !== $path) {
            return null;
        }
        $stat = @stat($path);
        $extensions = $imageExtensions[$fileinfo->file($path)] ?? null;
        if ($stat === false || $stat['size'] < 1 || $stat['size'] !== (int) $photo['original_bytes'] || $extensions === null) {
            return null;
        }

        $original = basename(str_replace('\\', '/', $photo['original_name']));
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!in_array($extension, $extensions, true)) {
            $extension = $extensions[0];
        }
        $stem = delivery_zip_safe_stem(pathinfo($original, PATHINFO_FILENAME), 'fotografia');
        $name = $stem . '.' . $extension;
        for ($serial = 2; isset($names[mb_strtolower($name, 'UTF-8')]); $serial++) {
            $name = $stem . ' (' . $serial . ').' . $extension;
        }
        $names[mb_strtolower($name, 'UTF-8')] = true;
        $entries[] = ['path' => $path, 'name' => $name, 'size' => $stat['size'], 'time' => $stat['mtime']];
    }

    return $entries;
}

/** Plan ZIP offsets with the same lengths used by the streaming writer. See PKWARE APPNOTE sections 4.3 and 4.5.3. */
function delivery_zip_layout(array $entries): array
{
    if (PHP_INT_SIZE < 8) {
        throw new RuntimeException('El archivo ZIP requiere PHP de 64 bits.');
    }

    $offset = 0;
    $centralSize = 0;
    $largeArchive = false;
    foreach ($entries as &$entry) {
        $entry['offset'] = $offset;
        $entry['large_size'] = $entry['size'] >= DELIVERY_ZIP_U32_MAX;
        $entry['large_offset'] = $offset >= DELIVERY_ZIP_U32_MAX;

        $sizeFields = $entry['large_size'] ? pack('PP', $entry['size'], $entry['size']) : '';
        $offsetField = $entry['large_offset'] ? pack('P', $offset) : '';
        $centralPayload = $sizeFields . $offsetField;
        $entry['local_extra'] = $sizeFields === '' ? '' : pack('vv', 1, strlen($sizeFields)) . $sizeFields;
        $entry['central_extra'] = $centralPayload === '' ? '' : pack('vv', 1, strlen($centralPayload)) . $centralPayload;
        $entry['version'] = $entry['central_extra'] === '' ? 20 : 45;
        $largeArchive = $largeArchive || $entry['version'] === 45;

        $nameLength = strlen($entry['name']);
        $offset += 30 + $nameLength + strlen($entry['local_extra']) + $entry['size'];
        $centralSize += 46 + $nameLength + strlen($entry['central_extra']);
    }
    unset($entry);

    $count = count($entries);
    $largeArchive = $largeArchive || $count >= DELIVERY_ZIP_U16_MAX
        || $offset >= DELIVERY_ZIP_U32_MAX || $centralSize >= DELIVERY_ZIP_U32_MAX;
    $tail = $largeArchive
        ? pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $count, $count, $centralSize, $offset)
          . pack('VVPV', 0x07064b50, 0, $offset + $centralSize, 1)
        : '';
    $tail .= pack(
        'VvvvvVVv', 0x06054b50, 0, 0,
        min($count, DELIVERY_ZIP_U16_MAX), min($count, DELIVERY_ZIP_U16_MAX),
        min($centralSize, DELIVERY_ZIP_U32_MAX), min($offset, DELIVERY_ZIP_U32_MAX), 0
    );

    return ['entries' => $entries, 'tail' => $tail, 'length' => $offset + $centralSize + strlen($tail)];
}

function delivery_zip_dos_time(int $timestamp): array
{
    $bits = getdate($timestamp);
    if ($bits['year'] < 1980 || $bits['year'] > 2107) {
        return [0, 0x21];
    }
    $time = ($bits['hours'] << 11) | ($bits['minutes'] << 5) | intdiv($bits['seconds'], 2);
    $date = (($bits['year'] - 1980) << 9) | ($bits['mon'] << 5) | $bits['mday'];
    return [$time, $date];
}

function delivery_zip_stream(array $archive, callable $write): void
{
    $directory = [];
    foreach ($archive['entries'] as $entry) {
        @set_time_limit(120);
        $file = @fopen($entry['path'], 'rb');
        if ($file === false) {
            throw new RuntimeException('Un original dejó de estar disponible.');
        }
        try {
            $size = $entry['size'];
            $stat = fstat($file);
            $hash = hash_init('crc32b');
            if ($stat === false || $stat['size'] !== $size || $stat['mtime'] !== $entry['time']
                || hash_update_stream($hash, $file, $size) !== $size || !rewind($file)) {
                throw new RuntimeException('Un original cambió durante la descarga.');
            }

            $crc = (int) hexdec(hash_final($hash));
            [$time, $date] = delivery_zip_dos_time($entry['time']);
            $name = $entry['name'];
            $storedSize = min($size, DELIVERY_ZIP_U32_MAX);
            $write(pack(
                'VvvvvvVVVvv', 0x04034b50, $entry['version'], DELIVERY_ZIP_UTF8, 0, $time, $date,
                $crc, $storedSize, $storedSize, strlen($name), strlen($entry['local_extra'])
            ) . $name . $entry['local_extra']);

            $remaining = $size;
            while ($remaining > 0) {
                $chunk = fread($file, min($remaining, 1024 * 1024));
                if ($chunk === '' || $chunk === false) {
                    throw new RuntimeException('No se pudo leer el original completo.');
                }
                $write($chunk);
                $remaining -= strlen($chunk);
            }
            $directory[] = pack(
                'VvvvvvvVVVvvvvvVV', 0x02014b50, $entry['version'], $entry['version'], DELIVERY_ZIP_UTF8, 0, $time, $date,
                $crc, $storedSize, $storedSize, strlen($name), strlen($entry['central_extra']),
                0, 0, 0, 0x20, min($entry['offset'], DELIVERY_ZIP_U32_MAX)
            ) . $name . $entry['central_extra'];
        } finally {
            fclose($file);
        }
    }
    foreach ($directory as $record) {
        $write($record);
    }
    $write($archive['tail']);
}
