<?php

declare(strict_types=1);

require_once __DIR__ . '/portfolio.php';

header('Cache-Control: no-cache');

$catalog = portfolio_page($_GET['pagina'] ?? 1, $_GET['categoria'] ?? '');
$pageSize = $catalog['page_size'];
$selection = $catalog['photos'];
$showWorkBackdrop = true;
$collectionCount = count($selection);
$page = $catalog['page'];
$pageCount = $catalog['page_count'];
$category = $catalog['category'];
$paginationPath = 'galeria.php';
$paginationQuery = $category === '' ? [] : ['categoria' => $category];
$available = $catalog['available'];
$description = 'Explora el portafolio de Maison Lapin, estudio de fotografía de autor en Guadalajara, Jalisco. Bodas, retratos, editoriales y narrativa cinematográfica.';
$title = ($category === '' ? 'Galería de fotografía' : $category)
    . ($page === 1 ? '' : ', página ' . $page) . ' | Maison Lapin';
$canonical = portfolio_absolute_url(pagination_url($paginationPath, $page, $paginationQuery));
$cover = $selection[0] ?? null;
if (!$available) {
    http_response_code(503);
}

$photoRange = '0 fotografías';
if ($collectionCount === 1 && $catalog['total'] === 1) {
    $photoRange = '1 fotografía';
} elseif ($collectionCount > 0) {
    $first = ($page - 1) * $pageSize + 1;
    $last = $first + $collectionCount - 1;
    $photoRange = ($first === $last ? (string) $first : $first . '–' . $last) . ' de ' . $catalog['total'] . ' fotografías';
}

?>
<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= h($description) ?>">
    <meta name="theme-color" content="#10110f">
    <?php if (!$available || $catalog['is_sample']): ?>
        <meta name="robots" content="noindex, follow">
    <?php endif; ?>
    <title><?= h($title) ?></title>
    <link rel="canonical" href="<?= h($canonical) ?>">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_MX">
    <meta property="og:site_name" content="Maison Lapin">
    <meta property="og:title" content="<?= h($title) ?>">
    <meta property="og:description" content="<?= h($description) ?>">
    <meta property="og:url" content="<?= h($canonical) ?>">
    <?php if ($cover !== null): ?>
        <meta property="og:image" content="<?= h(portfolio_absolute_url($cover['web'])) ?>">
        <meta property="og:image:width" content="<?= (int) $cover['web_width'] ?>">
        <meta property="og:image:height" content="<?= (int) $cover['web_height'] ?>">
        <meta property="og:image:alt" content="<?= h($cover['alt_text']) ?>">
    <?php endif; ?>
    <link rel="icon" type="image/svg+xml" href="assets/mark.svg">
    <link rel="preload" href="assets/cormorant.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="assets/fonts.css">
    <link rel="stylesheet" href="assets/site.css">
    <link rel="stylesheet" href="assets/viewer.css">
    <link rel="stylesheet" href="assets/galeria.css">
    <link rel="stylesheet" href="assets/pagination.css">
    <script src="assets/site.js" defer></script>
</head>
<body class="gallery-page">
    <a class="skip-link" href="#contenido">Saltar a la galería</a>
    <header class="gallery-header">
        <div class="site-shell gallery-header-inner">
            <a class="wordmark" href="./" aria-label="Maison Lapin, inicio">
                <img src="assets/mark.svg" width="42" height="42" alt="">
                <span translate="no">Maison Lapin</span>
            </a>
            <nav aria-label="Principal">
                <a class="gallery-back" href="./#obra"><span aria-hidden="true">←</span> Portafolio</a>
            </nav>
        </div>
    </header>

    <main class="portfolio gallery-main" id="contenido" tabindex="-1" aria-labelledby="gallery-title">
        <div class="site-shell">
            <header class="gallery-heading">
                <h1 id="gallery-title">Galería completa</h1>
                <?php if ($catalog['is_sample'] && $selection !== []): ?>
                    <p class="gallery-sample">Obras de demostración</p>
                <?php endif; ?>
            </header>

            <?php if (!$available): ?>
                <p class="gallery-notice" role="status">La galería publicada no está disponible temporalmente.</p>
            <?php endif; ?>

            <?php if ($selection !== [] || ($available && $catalog['categories'] !== [])): ?>
                <div class="gallery-tools">
                    <?php if ($available && $catalog['categories'] !== []): ?>
                        <form class="gallery-filter" action="galeria.php" method="get">
                            <label for="gallery-category">Categoría</label>
                            <select id="gallery-category" name="categoria">
                                <option value="">Todas las categorías</option>
                                <?php foreach ($catalog['categories'] as $option): ?>
                                    <option value="<?= h($option) ?>"<?= $category === $option ? ' selected' : '' ?>><?= h($option) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="gallery-form-button">Filtrar</button>
                        </form>
                    <?php endif; ?>
                    <div class="gallery-results">
                        <p class="gallery-result-count"><?= h($photoRange) ?></p>
                        <?php if ($pageCount > 1): ?><a href="#gallery-pagination">Ir a la paginación</a><?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($selection !== []): ?>
                <section aria-labelledby="gallery-works-title">
                    <h2 class="screen-reader" id="gallery-works-title">Fotografías</h2>
                    <?php require __DIR__ . '/sections/portfolio-works.php'; ?>
                </section>
            <?php elseif ($available): ?>
                <p class="gallery-notice"><?= $category === '' ? 'Todavía no hay fotografías publicadas.' : 'Todavía no hay fotografías en esta categoría.' ?></p>
            <?php endif; ?>

            <?php require __DIR__ . '/sections/pagination.php'; ?>
        </div>
    </main>

    <footer class="gallery-footer">
        <div class="site-shell gallery-footer-inner">
            <p translate="no">Maison Lapin</p>
            <nav aria-label="Secundaria">
                <a href="./#proyectos">Proyectos</a>
                <a href="entrega.php">Galerías privadas</a>
            </nav>
        </div>
    </footer>

    <?php if ($selection !== []): ?>
        <?php require __DIR__ . '/sections/viewer.php'; ?>
    <?php endif; ?>
</body>
</html>
