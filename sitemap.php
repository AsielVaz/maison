<?php

declare(strict_types=1);

require_once __DIR__ . '/portfolio.php';

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: no-cache');

const SITEMAP_URL_LIMIT = 50000;

$paths = [''];
try {
    $catalog = portfolio_page();
    if (!$catalog['available']) {
        throw new RuntimeException('Portafolio no disponible.');
    }

    if (!$catalog['is_sample']) {
        $pageCount = min($catalog['page_count'], SITEMAP_URL_LIMIT - 1);
        for ($page = 1; $page <= $pageCount; $page++) {
            $paths[] = pagination_url('galeria.php', $page);
        }

        $projects = db()->prepare('SELECT id FROM photos WHERE published = 1 ORDER BY id DESC LIMIT :limit');
        $projects->bindValue(':limit', SITEMAP_URL_LIMIT - count($paths), PDO::PARAM_INT);
        $projects->execute();
        foreach ($projects->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $paths[] = portfolio_story_url(['key' => 'foto-' . $id]);
        }
    }
} catch (Throwable $exception) {
    http_response_code(503);
    header('Retry-After: 300');
    exit;
}

$baseUrl = app_base_url();
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach ($paths as $path) {
    echo '  <url><loc>', htmlspecialchars($baseUrl . $path, ENT_XML1 | ENT_QUOTES, 'UTF-8'), '</loc></url>', "\n";
}
echo '</urlset>', "\n";
