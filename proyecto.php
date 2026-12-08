<?php

declare(strict_types=1);

require_once __DIR__ . '/portfolio.php';

header('Cache-Control: no-cache');

$catalog = portfolio_catalog();
$requestedKey = $_GET['obra'] ?? '';
$validKey = is_string($requestedKey) && preg_match('/\A[a-z0-9-]{1,100}\z/', $requestedKey) === 1;
$photo = null;
if ($validKey) {
    foreach ($catalog['photos'] as $candidate) {
        if ($candidate['key'] === $requestedKey) {
            $photo = $candidate;
            break;
        }
    }
}

$unavailable = $photo === null && $validKey && str_starts_with($requestedKey, 'foto-') && !$catalog['available'];
if ($photo === null) {
    http_response_code($unavailable ? 503 : 404);
}

$title = $photo['title'] ?? ($unavailable ? 'Obra no disponible' : 'Obra no encontrada');
$fullTitle = $title . ' | Maison Lapin';
$notes = $photo['description'] ?? '';
$plainNotes = trim(preg_replace('/\s+/u', ' ', $notes) ?? '');
$summary = $plainNotes !== ''
    ? mb_strimwidth($plainNotes, 0, 165, '…', 'UTF-8')
    : ($photo !== null ? 'Una obra del portafolio de Maison Lapin en ' . $photo['category'] . '.' : 'Portafolio de fotografía de Maison Lapin.');
$related = $photo !== null ? portfolio_related($catalog['photos'], $photo) : [];
$captureLabel = '';
if (!empty($photo['taken_on'])) {
    $captureDate = DateTimeImmutable::createFromFormat('!Y-m-d', $photo['taken_on']);
    if ($captureDate !== false) {
        $months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $captureLabel = $captureDate->format('j') . ' de ' . $months[(int) $captureDate->format('n') - 1] . ' de ' . $captureDate->format('Y');
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= h($summary) ?>">
    <meta name="theme-color" content="#10110f">
    <?php if ($photo === null || $photo['demo']): ?>
        <meta name="robots" content="noindex, follow">
    <?php endif; ?>
    <title><?= h($fullTitle) ?></title>
    <?php if ($photo !== null): ?>
        <link rel="canonical" href="<?= h(portfolio_absolute_url(portfolio_story_url($photo))) ?>">
        <meta property="og:type" content="article">
        <meta property="og:site_name" content="Maison Lapin">
        <meta property="og:title" content="<?= h($fullTitle) ?>">
        <meta property="og:description" content="<?= h($summary) ?>">
        <meta property="og:url" content="<?= h(portfolio_absolute_url(portfolio_story_url($photo))) ?>">
        <meta property="og:image" content="<?= h(portfolio_absolute_url($photo['web'])) ?>">
        <meta property="og:image:width" content="<?= (int) $photo['web_width'] ?>">
        <meta property="og:image:height" content="<?= (int) $photo['web_height'] ?>">
        <meta property="og:image:alt" content="<?= h($photo['alt_text']) ?>">
    <?php endif; ?>
    <link rel="icon" type="image/svg+xml" href="assets/mark.svg">
    <link rel="preload" href="assets/cormorant.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="assets/fonts.css">
    <link rel="stylesheet" href="assets/site.css">
    <link rel="stylesheet" href="assets/project.css">
</head>
<body class="project-page">
    <a class="project-skip" href="#contenido">Saltar al contenido</a>
    <header class="project-header">
        <div class="project-frame project-header-inner">
            <a href="./" class="project-brand" aria-label="Maison Lapin, inicio" translate="no">
                <img src="assets/mark.svg" width="42" height="42" alt="">
                <span>Maison Lapin</span>
            </a>
            <nav class="project-navigation" aria-label="Principal">
                <a href="./#obra">Portafolio</a>
                <a href="./#contacto">Reservar <span class="project-desktop-label">una sesión</span></a>
            </nav>
        </div>
    </header>

    <main id="contenido" tabindex="-1">
        <?php if ($photo !== null): ?>
            <article aria-labelledby="project-title">
                <header class="project-frame project-heading">
                    <p class="project-category">
                        <span><?= h($photo['category']) ?></span>
                        <?php if ($photo['demo']): ?><span class="project-demo-label">Imagen de demostración</span><?php endif; ?>
                    </p>
                    <h1 id="project-title"><?= h($photo['title']) ?></h1>
                </header>
                <figure class="project-hero">
                    <img src="<?= h($photo['web']) ?>"
                         <?php if (portfolio_srcset($photo) !== ''): ?>srcset="<?= h(portfolio_srcset($photo)) ?>" sizes="100vw"<?php endif; ?>
                         alt="<?= h($photo['alt_text']) ?>"
                         width="<?= (int) $photo['web_width'] ?>" height="<?= (int) $photo['web_height'] ?>" fetchpriority="high">
                </figure>

                <?php if ($notes !== '' || $photo['demo'] || $photo['location'] !== '' || $captureLabel !== ''): ?>
                    <section class="project-notes" aria-labelledby="project-notes-title">
                        <div class="project-frame project-notes-inner">
                            <div>
                                <h2 id="project-notes-title">Ficha de obra</h2>
                            </div>
                            <div class="project-notes-copy">
                                <?php if ($notes !== ''): ?><p class="project-description"><?= h($notes) ?></p><?php endif; ?>
                                <?php if ($photo['location'] !== '' || $captureLabel !== ''): ?>
                                    <dl class="project-data">
                                        <?php if ($photo['location'] !== ''): ?>
                                            <div><dt>Ubicación</dt><dd><?= h($photo['location']) ?></dd></div>
                                        <?php endif; ?>
                                        <?php if ($captureLabel !== ''): ?>
                                            <div><dt>Fecha</dt><dd><time datetime="<?= h($photo['taken_on']) ?>"><?= h($captureLabel) ?></time></dd></div>
                                        <?php endif; ?>
                                    </dl>
                                <?php endif; ?>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>
            </article>

            <?php if ($related !== []): ?>
                <section class="project-related project-frame" aria-labelledby="project-related-title">
                    <h2 id="project-related-title">También en el portafolio</h2>
                    <div class="project-related-grid">
                        <?php foreach ($related as $entry): ?>
                            <a class="project-related-work" href="<?= h(portfolio_story_url($entry)) ?>">
                                <span class="project-related-image">
                                    <img src="<?= h($entry['thumb']) ?>" alt="<?= h($entry['alt_text']) ?>"
                                         width="<?= (int) $entry['thumb_width'] ?>" height="<?= (int) $entry['thumb_height'] ?>"
                                         loading="lazy" decoding="async">
                                </span>
                                <span class="project-related-caption">
                                    <span class="project-related-title"><?= h($entry['title']) ?></span>
                                    <span class="project-related-category"><?= h($entry['category']) ?></span>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        <?php else: ?>
            <section class="project-frame project-error" aria-labelledby="project-title">
                <h1 id="project-title"><?= h($title) ?></h1>
                <p><?= $unavailable ? 'Puedes intentar abrir esta obra más tarde.' : 'Puedes seguir recorriendo la selección del portafolio.' ?></p>
                <a href="./#obra">Volver al portafolio</a>
            </section>
        <?php endif; ?>
    </main>

    <footer class="project-footer">
        <div class="project-frame project-footer-inner">
            <a href="./" class="project-brand" aria-label="Maison Lapin, inicio" translate="no">
                <img src="assets/mark.svg" width="36" height="36" alt="">
                <span>Maison Lapin</span>
            </a>
            <nav class="project-footer-links" aria-label="Volver a la selección">
                <a href="./#proyectos" class="project-back">Volver a proyectos</a>
                <a href="./#obra" class="project-back">Volver al portafolio</a>
            </nav>
        </div>
    </footer>
</body>
</html>
