<?php

declare(strict_types=1);

const PORTFOLIO_PHOTO_TEXT_FIELDS = ['title', 'category', 'location', 'taken_on', 'alt_text', 'description', 'camera'];

function portfolio_validate_photo_fields(array $fields): array
{
    $fields += ['camera' => ''];
    if ($fields['title'] === '') {
        throw new InvalidArgumentException('Escribe un título para la fotografía.');
    }

    foreach ([
        'title' => [160, 'El título'],
        'category' => [100, 'La categoría'],
        'location' => [180, 'El lugar'],
        'camera' => [180, 'La información de la cámara'],
        'alt_text' => [300, 'El texto alternativo'],
        'description' => [4000, 'La descripción'],
    ] as $name => [$limit, $label]) {
        if (mb_strlen($fields[$name]) > $limit) {
            throw new InvalidArgumentException("$label admite hasta $limit caracteres.");
        }
    }

    $date = $fields['taken_on'];
    if ($date !== '') {
        $capture = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$capture || $capture->format('Y-m-d') !== $date || $date < '1000-01-01' || strlen($date) !== 10) {
            throw new InvalidArgumentException('Revisa la fecha de captura.');
        }
    }
    $fields['taken_on'] = $date === '' ? null : $date;

    return $fields;
}

/** Save catalog metadata and the file record inside the caller's transaction. */
function portfolio_write_photo(PDO $database, int $id, array $fields, ?array $image): int
{
    if ($id > 0) {
        $exists = $database->prepare('SELECT id FROM photos WHERE id = ? FOR UPDATE');
        $exists->execute([$id]);
        if (!$exists->fetchColumn()) {
            throw new InvalidArgumentException('La fotografía que intentas editar ya no está en el archivo.');
        }
    }

    if ($fields['featured']) {
        $clearCover = $database->prepare('UPDATE photos SET featured = 0 WHERE featured = 1 AND id <> ?');
        $clearCover->execute([$id]);
    }

    if ($image !== null) {
        $insert = $database->prepare(
            'INSERT INTO photos
            (title, category, location, taken_on, camera, alt_text, description, published, featured,
             filename, original_name, original_bytes, width, height, web_width, web_height,
             web_bytes, thumb_width, thumb_height, thumb_bytes, web_ext, thumb_ext)
            VALUES (:title, :category, :location, :taken_on, :camera, :alt_text, :description, :published, :featured,
                    :filename, :original_name, :original_bytes, :width, :height, :web_width, :web_height,
                    :web_bytes, :thumb_width, :thumb_height, :thumb_bytes, :web_ext, :thumb_ext)'
        );
        $insert->execute($fields + $image);
        return (int) $database->lastInsertId();
    }

    $update = $database->prepare(
        'UPDATE photos SET title = :title, category = :category, location = :location,
         taken_on = :taken_on, camera = :camera, alt_text = :alt_text, description = :description,
         published = :published, featured = :featured WHERE id = :id'
    );
    $update->execute($fields + ['id' => $id]);
    return $id;
}
