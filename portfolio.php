<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';

function portfolio_catalog(): array
{
    static $catalog;
    if ($catalog !== null) {
        return $catalog;
    }

    $available = true;
    try {
        $photos = db()->query(
            'SELECT id, title, category, location, taken_on, description, alt_text, featured,
                    web_width, web_height, thumb_width, thumb_height
             FROM photos WHERE published = 1 ORDER BY featured DESC, id DESC'
        )->fetchAll();
    } catch (Throwable $exception) {
        error_log('Maison Lapin: archivo no disponible (' . $exception->getCode() . ').');
        $available = false;
        $photos = [];
    }

    if ($photos === []) {
        return $catalog = ['photos' => portfolio_samples(), 'is_sample' => true, 'available' => $available];
    }

    foreach ($photos as &$photo) {
        $id = (string) $photo['id'];
        $photo['key'] = 'foto-' . $id;
        $photo['demo'] = false;
        $photo['featured'] = (bool) $photo['featured'];
        $photo['web'] = 'photo.php?id=' . $id . '&size=web';
        $photo['thumb'] = 'photo.php?id=' . $id . '&size=thumb';
        $photo['alt_text'] = $photo['alt_text'] === '' ? $photo['title'] : $photo['alt_text'];
        $photo['category'] = $photo['category'] === '' ? 'Sin categoría' : $photo['category'];
    }
    unset($photo);

    return $catalog = ['photos' => $photos, 'is_sample' => false, 'available' => $available];
}

function portfolio_samples(): array
{
    $samples = [
        [
            'hero', 'la-orilla-quieta', 'La orilla quieta', 'Fotografía artística',
            'Un acantilado oscuro sobre el mar, entre olas y niebla.',
            'El acantilado apenas se distingue de la niebla. La espuma dibuja líneas breves al pie de la roca y marca el ritmo del paisaje.',
        ],
        [
            'portrait', 'a-media-voz', 'A media voz', 'Retratos',
            'El perfil de una mujer, iluminado por una ventana lateral.',
            'La luz de una ventana recorre el perfil y deja el resto en sombra. El gesto apenas se insinúa.',
        ],
        [
            'architecture', 'un-lugar-para-la-luz', 'Un lugar para la luz', 'Arquitectura',
            'Un vano profundo en un muro de concreto, atravesado por una sombra diagonal.',
            'Una diagonal de sombra corta el muro. El vano y la textura del concreto revelan la profundidad que la luz da a una forma sencilla.',
        ],
        [
            'botanical', 'materia-viva', 'Materia viva', 'Naturaleza',
            'Una cala blanca de tallo curvo sobre un fondo oscuro.',
            'El tallo se curva bajo la flor. Sobre el fondo oscuro, la cala deja ver los pliegues y el peso de su forma.',
        ],
        [
            'demo-noces', 'antes-del-si', 'Antes del sí', 'Bodas',
            'Una escena nupcial de luz suave y tonos contenidos.',
            'La escena se concentra en la luz y en la cercanía de las figuras. Es un estudio visual sobre la pausa que precede a un gesto.',
        ],
        [
            'demo-film', 'el-pulso-de-la-sombra', 'El pulso de la sombra', 'Cinematografía',
            'Una escena cinematográfica donde la luz recorta las sombras.',
            'La luz delimita un espacio y deja parte de la escena fuera de campo. La imagen detiene un instante que parece a punto de continuar.',
        ],
    ];

    $photos = [];
    foreach ($samples as [$asset, $key, $title, $category, $alt, $description]) {
        $web = "assets/{$asset}.webp";
        $thumb = "assets/{$asset}-small.webp";
        $webSize = @getimagesize(__DIR__ . '/' . $web);
        $thumbSize = @getimagesize(__DIR__ . '/' . $thumb);
        if ($webSize === false || $thumbSize === false) {
            continue;
        }

        $photos[] = [
            'id' => null, 'key' => $key, 'demo' => true, 'featured' => $asset === 'hero',
            'title' => $title, 'category' => $category, 'alt_text' => $alt, 'description' => $description,
            'location' => '', 'taken_on' => null, 'web' => $web, 'thumb' => $thumb,
            'web_width' => $webSize[0], 'web_height' => $webSize[1],
            'thumb_width' => $thumbSize[0], 'thumb_height' => $thumbSize[1],
        ];
    }

    return $photos;
}

function portfolio_story_url(array $photo): string
{
    return 'proyecto.php?obra=' . rawurlencode($photo['key']);
}

function portfolio_featured(array $catalog): array
{
    if (!$catalog['is_sample']) {
        return array_slice($catalog['photos'], 0, 2);
    }

    return array_values(array_filter(
        $catalog['photos'],
        static fn(array $photo): bool => in_array($photo['key'], ['la-orilla-quieta', 'un-lugar-para-la-luz'], true)
    ));
}

function portfolio_related(array $photos, array $current): array
{
    $sameCategory = [];
    $otherWorks = [];
    foreach ($photos as $photo) {
        if ($photo['key'] === $current['key']) {
            continue;
        }
        if ($photo['category'] === $current['category']) {
            $sameCategory[] = $photo;
        } else {
            $otherWorks[] = $photo;
        }
    }

    return array_slice(array_merge($sameCategory, $otherWorks), 0, 2);
}

function portfolio_srcset(array $photo): string
{
    if ((int) $photo['thumb_width'] >= (int) $photo['web_width']) {
        return '';
    }

    return $photo['thumb'] . ' ' . (int) $photo['thumb_width'] . 'w, ' . $photo['web'] . ' ' . (int) $photo['web_width'] . 'w';
}

function portfolio_absolute_url(string $path): string
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?\z/i', $host) === 1) {
        $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
        $directory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        return $scheme . '://' . $host . rtrim($directory, '/') . '/' . ltrim($path, '/');
    }

    return 'https://maisonlapin.art/' . ltrim($path, '/');
}
