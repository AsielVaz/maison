<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/pagination.php';

const PORTFOLIO_READ_FIELDS = 'id, title, category, location, camera, taken_on, description, alt_text, featured,
    web_width, web_height, thumb_width, thumb_height';
const PORTFOLIO_CATEGORY_LABEL_SQL = "COALESCE(NULLIF(CAST(category AS BINARY), ''), 'Sin categoría')";

function portfolio_page(mixed $requestedPage = 1, mixed $requestedCategory = '', int $pageSize = 20): array
{
    $pageSize = max(1, $pageSize);
    $available = true;
    try {
        $database = db();
        $counts = portfolio_category_counts($database);
        if ($counts !== []) {
            $page = portfolio_page_details($counts, $requestedPage, $requestedCategory, $pageSize);
            $filter = $page['category'] === '' ? '' : ' AND ' . PORTFOLIO_CATEGORY_LABEL_SQL . ' = CAST(:category AS BINARY)';
            $statement = $database->prepare(
                'SELECT ' . PORTFOLIO_READ_FIELDS . ' FROM photos WHERE published = 1' . $filter
                . ' ORDER BY featured DESC, id DESC LIMIT :page_size OFFSET :page_offset'
            );
            if ($page['category'] !== '') {
                $statement->bindValue(':category', $page['category'], PDO::PARAM_STR);
            }
            $statement->bindValue(':page_size', $pageSize, PDO::PARAM_INT);
            $statement->bindValue(':page_offset', ($page['page'] - 1) * $pageSize, PDO::PARAM_INT);
            $statement->execute();

            return $page + [
                'photos' => array_map('portfolio_public_photo', $statement->fetchAll()),
                'is_sample' => false,
                'available' => true,
            ];
        }
    } catch (Throwable $exception) {
        error_log('Maison Lapin: archivo no disponible (' . $exception->getCode() . ').');
        $available = false;
    }

    $samples = portfolio_samples();
    $counts = array_count_values(array_column($samples, 'category'));
    $page = portfolio_page_details($counts, $requestedPage, $requestedCategory, $pageSize);
    if ($page['category'] !== '') {
        $samples = array_values(array_filter($samples, static fn(array $photo): bool => $photo['category'] === $page['category']));
    }

    return $page + [
        'photos' => array_slice($samples, ($page['page'] - 1) * $pageSize, $pageSize),
        'is_sample' => true,
        'available' => $available,
    ];
}

function portfolio_category_counts(PDO $database): array
{
    static $counts;
    if ($counts === null) {
        $rows = $database->query(
            'SELECT ' . PORTFOLIO_CATEGORY_LABEL_SQL . ' AS category_label, COUNT(*) AS photo_count
             FROM photos WHERE published = 1 GROUP BY category_label ORDER BY category_label'
        )->fetchAll();
        $counts = array_column($rows, 'photo_count', 'category_label');
    }
    return $counts;
}

function portfolio_page_details(array $counts, mixed $requestedPage, mixed $requestedCategory, int $pageSize): array
{
    $categories = array_map('strval', array_keys($counts));
    natcasesort($categories);
    $category = is_string($requestedCategory) && isset($counts[$requestedCategory]) ? $requestedCategory : '';
    $allTotal = (int) array_sum($counts);
    $total = $category === '' ? $allTotal : (int) $counts[$category];
    return [
        'categories' => array_values($categories),
        'category' => $category,
        'all_total' => $allTotal,
    ] + pagination_bounds($requestedPage, $total, $pageSize);
}

function portfolio_public_photo(array $photo): array
{
    $id = (string) $photo['id'];
    $photo['key'] = 'foto-' . $id;
    $photo['demo'] = false;
    $photo['featured'] = (bool) $photo['featured'];
    $photo['web'] = 'photo.php?id=' . $id . '&size=web';
    $photo['thumb'] = 'photo.php?id=' . $id . '&size=thumb';
    $photo['alt_text'] = $photo['alt_text'] === '' ? $photo['title'] : $photo['alt_text'];
    $photo['category'] = $photo['category'] === '' ? 'Sin categoría' : $photo['category'];
    return $photo;
}

function portfolio_project(mixed $key): array
{
    $project = ['photo' => null, 'related' => [], 'unavailable' => false];
    if (!is_string($key) || preg_match('/\A[a-z0-9-]{1,100}\z/', $key) !== 1) {
        return $project;
    }

    $isPhoto = str_starts_with($key, 'foto-');
    try {
        if ($isPhoto) {
            $id = substr($key, 5);
            if (preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
                || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
                return $project;
            }

            $database = db();
            $lookup = $database->prepare(
                'SELECT ' . PORTFOLIO_READ_FIELDS . ' FROM photos WHERE published = 1 AND id = CAST(? AS UNSIGNED)'
            );
            $lookup->execute([$id]);
            $current = $lookup->fetch();
            if ($current === false) {
                return $project;
            }

            $photo = $project['photo'] = portfolio_public_photo($current);
            $related = $database->prepare(
                'SELECT ' . PORTFOLIO_READ_FIELDS . ' FROM photos WHERE published = 1 AND id <> CAST(:id AS UNSIGNED)
                 ORDER BY (' . PORTFOLIO_CATEGORY_LABEL_SQL . ' = CAST(:category AS BINARY)) DESC, featured DESC, id DESC LIMIT 2'
            );
            $related->execute(['id' => $id, 'category' => $photo['category']]);
            $project['related'] = array_map('portfolio_public_photo', $related->fetchAll());
            return $project;
        }

        if (db()->query('SELECT 1 FROM photos WHERE published = 1 LIMIT 1')->fetchColumn() !== false) {
            return $project;
        }
    } catch (Throwable $exception) {
        error_log('Maison Lapin: obra no disponible (' . $exception->getCode() . ').');
        if ($isPhoto) {
            $project['unavailable'] = $project['photo'] === null;
            return $project;
        }
    }

    $samples = portfolio_samples();
    foreach ($samples as $sample) {
        if ($sample['key'] === $key) {
            $project['photo'] = $sample;
            $project['related'] = portfolio_related($samples, $sample);
            break;
        }
    }
    return $project;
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
            'location' => '', 'camera' => '', 'taken_on' => null, 'web' => $web, 'thumb' => $thumb,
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

    return app_base_url() . ltrim($path, '/');
}
