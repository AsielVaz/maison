<?php

declare(strict_types=1);

require_once __DIR__ . '/portfolio.php';

header('Cache-Control: no-cache');

$catalog = portfolio_catalog();
$photos = $catalog['photos'];
$isSample = $catalog['is_sample'];
$featured = portfolio_featured($catalog);

try {
    $contact = app_config()['contact_email'] ?? 'hola@maisonlapin.art';
} catch (Throwable $exception) {
    $contact = '';
}
$contact = is_string($contact) && filter_var($contact, FILTER_VALIDATE_EMAIL) ? $contact : '';

$cover = $photos[0] ?? [
    'web' => 'assets/hero.webp', 'thumb' => 'assets/hero-small.webp', 'web_width' => 1536, 'web_height' => 1024,
    'thumb_width' => 880, 'alt_text' => 'La costa entre la niebla y el mar.', 'title' => 'La orilla quieta', 'demo' => true,
];

if ($isSample && is_file(__DIR__ . '/assets/demo-couverture.webp')) {
    $coverDimensions = getimagesize(__DIR__ . '/assets/demo-couverture.webp');
    if ($coverDimensions !== false) {
        $cover = [
            'web' => 'assets/demo-couverture.webp', 'thumb' => 'assets/demo-couverture-small.webp',
            'web_width' => $coverDimensions[0], 'web_height' => $coverDimensions[1], 'thumb_width' => 840,
            'alt_text' => 'Una figura de espaldas contempla la niebla desde el arco de una galería oscura.',
            'title' => 'Entre la piedra y la niebla', 'demo' => true,
        ];
    }
}

$categories = array_values(array_unique(array_column($photos, 'category')));
natcasesort($categories);
$activeCategory = $_GET['categoria'] ?? '';
$activeCategory = is_string($activeCategory) && in_array($activeCategory, $categories, true) ? $activeCategory : '';
$selection = $activeCategory === '' ? $photos : array_values(array_filter($photos, static fn(array $photo): bool => $photo['category'] === $activeCategory));
$collectionCount = count($selection);
$description = 'Maison Lapin. Fotografía de autor, bodas, retratos y narrativa cinematográfica.';
$navigation = ['#inicio' => 'Inicio', '#obra' => 'Portafolio', '#proyectos' => 'Proyectos', '#experiencias' => 'Experiencias', '#maison' => 'La Maison',
    '#contacto' => 'Contacto', 'entrega.php' => 'Galerías privadas'];
?>
<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= h($description) ?>">
    <meta name="theme-color" content="#10110f">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_MX">
    <meta property="og:site_name" content="Maison Lapin">
    <meta property="og:title" content="Maison Lapin · Fotografía de autor">
    <meta property="og:description" content="<?= h($description) ?>">
    <meta property="og:url" content="<?= h(portfolio_absolute_url('')) ?>">
    <meta property="og:image" content="<?= h(portfolio_absolute_url($cover['web'])) ?>">
    <meta property="og:image:alt" content="<?= h($cover['alt_text']) ?>">
    <title>Maison Lapin — Fotografía de autor</title>
    <link rel="canonical" href="<?= h(portfolio_absolute_url('')) ?>">
    <link rel="icon" type="image/svg+xml" href="assets/mark.svg">
    <link rel="preload" href="assets/cormorant.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="assets/fonts.css">
    <link rel="stylesheet" href="assets/site.css">
    <link rel="stylesheet" href="assets/maison-sections.css">
    <link rel="stylesheet" href="assets/viewer.css">
    <script src="assets/site.js" defer></script>
    <script src="assets/maison-contact.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#obra">Saltar al portafolio</a>
    <header class="site-header">
        <div class="site-shell header-layout">
            <a class="wordmark" href="#inicio" aria-label="Maison Lapin, inicio">
                <img src="assets/mark.svg" width="44" height="44" alt="">
                <span translate="no">Maison Lapin</span>
            </a>
            <nav class="site-nav" aria-label="Principal">
                <?php foreach ($navigation as $target => $label): ?>
                    <a href="<?= h($target) ?>"><?= h($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <a class="header-reserve edition-button" href="#contacto">Reservar una sesión</a>
            <button class="menu-trigger" type="button" aria-haspopup="dialog" aria-controls="site-menu" aria-expanded="false" hidden>
                Menú <span class="menu-lines" aria-hidden="true"></span>
            </button>
        </div>
    </header>

    <dialog class="site-menu" id="site-menu" aria-labelledby="menu-title">
        <div class="site-shell menu-body">
            <div class="menu-bar">
                <p id="menu-title" class="wordmark" translate="no"><img src="assets/mark.svg" width="44" height="44" alt="">Maison Lapin</p>
                <button class="menu-close" type="button">Cerrar <span class="menu-x" aria-hidden="true"></span></button>
            </div>
            <nav class="menu-links" aria-label="Principal móvil">
                <?php foreach ($navigation as $target => $label): ?>
                    <a href="<?= h($target) ?>"><?= h($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <a class="edition-button menu-reserve" href="#contacto">Reservar una sesión</a>
        </div>
    </dialog>

    <main>
        <section class="opening" id="inicio" tabindex="-1" aria-labelledby="opening-title">
            <img class="opening-image<?= $cover['web'] === 'assets/demo-couverture.webp' ? ' opening-image-demo' : '' ?>" src="<?= h($cover['web']) ?>"
                 <?php if ($cover['web_width'] > $cover['thumb_width']): ?>
                     srcset="<?= h($cover['thumb']) ?> <?= (int) $cover['thumb_width'] ?>w, <?= h($cover['web']) ?> <?= (int) $cover['web_width'] ?>w"
                     sizes="<?= $cover['web'] === 'assets/demo-couverture.webp' ? '(max-aspect-ratio: 4/3) max(100vw, 122svh), 100vw' : '100vw' ?>"
                 <?php endif; ?>
                 width="<?= (int) $cover['web_width'] ?>" height="<?= (int) $cover['web_height'] ?>"
                 alt="<?= h($cover['alt_text']) ?>" fetchpriority="high">
            <div class="site-shell opening-inner">
                <div class="opening-copy">
                    <p class="opening-label">Fotografía de autor y narrativa cinematográfica</p>
                    <h1 id="opening-title" translate="no"><span>Maison</span> <span>Lapin</span></h1>
                    <p class="opening-line">Lo efímero, convertido en eterno.</p>
                    <div class="opening-actions">
                        <a class="edition-button edition-button-light" href="#obra">Explorar portafolio</a>
                        <a class="edition-link" href="#contacto">Reservar una experiencia</a>
                    </div>
                </div>
                <div class="opening-footer">
                    <a class="opening-scroll" href="#manifiesto">Descubrir</a>
                    <p class="opening-credit"><?= h($cover['title']) ?><?php if ($cover['demo']): ?><span>Imagen de demostración</span><?php endif; ?></p>
                </div>
            </div>
        </section>

        <section class="statement" id="manifiesto" tabindex="-1" aria-labelledby="statement-title">
            <div class="site-shell statement-grid">
                <h2 class="gallery-label" id="statement-title">Manifiesto</h2>
                <div>
                    <p class="statement-quote">Fotografiamos aquello que permanece cuando el momento ha terminado.</p>
                    <p class="statement-note">Maison Lapin mira los gestos, la luz y los lugares con la misma atención. De ahí nacen retratos, relatos de boda, editoriales y piezas cinematográficas.</p>
                </div>
            </div>
        </section>

        <section class="portfolio" id="obra" tabindex="-1" aria-labelledby="portfolio-title">
            <div class="site-shell">
                <div class="portfolio-intro">
                    <h2 class="edition-title" id="portfolio-title">Portafolio</h2>
                    <?php if ($isSample): ?><p class="portfolio-note">Obras de demostración</p><?php endif; ?>
                </div>
                <nav class="filters" aria-label="Categorías del portafolio">
                    <a href="./#obra" data-filter=""<?= $activeCategory === '' ? ' aria-current="true"' : '' ?>>Todas</a>
                    <?php foreach ($categories as $category): ?>
                        <a href="?categoria=<?= rawurlencode($category) ?>#obra" data-filter="<?= h($category) ?>"<?= $activeCategory === $category ? ' aria-current="true"' : '' ?>><?= h($category) ?></a>
                    <?php endforeach; ?>
                </nav>
                <p class="screen-reader gallery-status" role="status"></p>
                <div class="works" data-count="<?= $collectionCount ?>">
                    <?php if ($selection === []): ?><p class="portfolio-note">Las obras aparecerán cuando se publiquen en el Estudio.</p><?php endif; ?>
                    <?php foreach ($selection as $index => $photo): ?>
                        <?php $captionId = 'obra-' . $index; ?>
                        <article class="work">
                            <a class="work-link" href="<?= h($photo['web']) ?>"
                               aria-labelledby="<?= h($captionId) ?>-titulo <?= h($captionId) ?>-datos"
                               data-title="<?= h($photo['title']) ?>" data-alt="<?= h($photo['alt_text']) ?>"
                               data-category="<?= h($photo['category']) ?>" data-location="<?= h($photo['location']) ?>"
                               data-width="<?= (int) $photo['web_width'] ?>" data-height="<?= (int) $photo['web_height'] ?>"
                               data-date="<?= h($photo['taken_on']) ?>" data-description="<?= h($photo['description']) ?>"
                               data-story="<?= h(portfolio_story_url($photo)) ?>">
                                <span class="work-image" style="--art-ratio: <?= max(1, (int) $photo['web_width']) ?> / <?= max(1, (int) $photo['web_height']) ?>">
                                    <img src="<?= h($photo['thumb']) ?>" width="<?= (int) $photo['thumb_width'] ?>"
                                         height="<?= (int) $photo['thumb_height'] ?>" alt="<?= h($photo['alt_text']) ?>"
                                         loading="lazy" decoding="async">
                                    <span class="work-expand" aria-hidden="true">+</span>
                                </span>
                                <div class="work-caption">
                                    <h3 id="<?= h($captionId) ?>-titulo"><?= h($photo['title']) ?></h3>
                                    <span id="<?= h($captionId) ?>-datos"><?= h($photo['category']) ?><?= $photo['location'] !== '' ? ' / ' . h($photo['location']) : '' ?></span>
                                </div>
                            </a>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="story-index" id="proyectos" tabindex="-1" aria-labelledby="proyectos-title">
            <div class="site-shell" id="historias">
                <div class="story-index-intro">
                    <h2 class="edition-title" id="proyectos-title">Proyectos</h2>
                    <?php if ($isSample && $featured !== []): ?><p class="portfolio-note">Proyectos de demostración</p><?php endif; ?>
                </div>
                <?php if ($featured === []): ?>
                    <p class="portfolio-note story-empty">Los proyectos aparecerán al publicar fotografías en el Estudio.</p>
                <?php endif; ?>
                <?php foreach ($featured as $index => $photo): ?>
                    <?php
                    $projectId = 'proyecto-' . ($index + 1);
                    $srcset = portfolio_srcset($photo);
                    $notes = trim(preg_replace('/\s+/u', ' ', $photo['description']) ?? '');
                    if ($notes === '' && $photo['alt_text'] !== $photo['title']) {
                        $notes = $photo['alt_text'];
                    }
                    if ($notes === '') {
                        $notes = $photo['location'] !== '' ? 'Fotografía en ' . $photo['location'] . '.' : 'Fotografía del portafolio de Maison Lapin.';
                    }
                    ?>
                    <article class="story-row" aria-labelledby="<?= $projectId ?>-titulo">
                        <a class="story-link" href="<?= h(portfolio_story_url($photo)) ?>">
                            <div class="story-image">
                                <img src="<?= h($photo['thumb']) ?>"
                                     <?php if ($srcset !== ''): ?>srcset="<?= h($srcset) ?>" sizes="(max-width: 740px) 88vw, min(55vw, 62rem)"<?php endif; ?>
                                     width="<?= (int) $photo['web_width'] ?>" height="<?= (int) $photo['web_height'] ?>"
                                     alt="<?= h($photo['alt_text']) ?>" loading="lazy" decoding="async">
                            </div>
                            <div class="story-copy">
                                <p class="gallery-label"><?= h($photo['category']) ?></p>
                                <h3 id="<?= $projectId ?>-titulo"><?= h($photo['title']) ?></h3>
                                <p class="story-description"><?= h(mb_strimwidth($notes, 0, 260, '…', 'UTF-8')) ?></p>
                                <span class="edition-link story-cta">Ver proyecto <span aria-hidden="true">→</span></span>
                            </div>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <?php require __DIR__ . '/sections/maison.php'; ?>
    </main>

    <?php require __DIR__ . '/sections/footer.php'; ?>

    <dialog class="viewer" aria-labelledby="viewer-title">
        <div class="viewer-inner">
            <div class="viewer-bar">
                <span class="viewer-brand" translate="no"><img src="assets/mark.svg" width="33" height="33" alt="">Maison Lapin</span>
                <div class="viewer-actions">
                    <button class="viewer-fullscreen viewer-button" type="button" aria-pressed="false">
                        <span class="viewer-size-label">Pantalla completa</span>
                    </button>
                    <button class="viewer-close viewer-button" type="button" aria-label="Cerrar fotografía">
                        Cerrar <span class="viewer-x" aria-hidden="true"></span>
                    </button>
                </div>
            </div>
            <div class="viewer-exhibit">
                <div class="viewer-stage">
                    <img class="viewer-image" alt="">
                    <p class="viewer-status" role="status" hidden></p>
                </div>
                <div class="viewer-caption">
                    <div class="viewer-details">
                        <p class="viewer-category" hidden></p>
                        <h2 id="viewer-title" aria-live="polite"></h2>
                        <p class="viewer-meta" hidden></p>
                        <p class="viewer-description" hidden></p>
                    </div>
                    <div class="viewer-tools">
                        <nav class="viewer-controls" aria-label="Navegación entre fotografías" hidden>
                            <button class="viewer-previous viewer-button" type="button" aria-label="Fotografía anterior">
                                <span class="viewer-chevron" aria-hidden="true"></span> Anterior
                            </button>
                            <span class="viewer-count"></span>
                            <button class="viewer-next viewer-button" type="button" aria-label="Siguiente fotografía">
                                Siguiente <span class="viewer-chevron" aria-hidden="true"></span>
                            </button>
                        </nav>
                        <a class="viewer-story edition-link" href="./#proyectos">Ver historia</a>
                    </div>
                </div>
            </div>
        </div>
    </dialog>
</body>
</html>
