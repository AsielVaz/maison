<?php
if (!isset($selection, $collectionCount)) {
    http_response_code(404);
    return;
}
?>
<div class="works" data-count="<?= $collectionCount ?>">
    <?php if ($selection === []): ?><p class="portfolio-note">Las obras aparecerán cuando se publiquen en el Estudio.</p><?php endif; ?>
    <?php foreach ($selection as $index => $photo): ?>
        <?php $captionId = 'obra-' . $index; ?>
        <article class="work">
            <a class="work-link" href="<?= h($photo['web']) ?>"
               aria-labelledby="<?= h($captionId) ?>-titulo <?= h($captionId) ?>-datos"
               data-title="<?= h($photo['title']) ?>" data-alt="<?= h($photo['alt_text']) ?>"
               data-category="<?= h($photo['category']) ?>" data-location="<?= h($photo['location']) ?>"
               data-camera="<?= h($photo['camera']) ?>"
               data-width="<?= (int) $photo['web_width'] ?>" data-height="<?= (int) $photo['web_height'] ?>"
               data-date="<?= h($photo['taken_on']) ?>" data-description="<?= h($photo['description']) ?>"
               data-story="<?= h(portfolio_story_url($photo)) ?>">
                <span class="work-image" style="--art-ratio: <?= max(1, (int) $photo['web_width']) ?> / <?= max(1, (int) $photo['web_height']) ?>">
                    <?php if ($showWorkBackdrop ?? false): ?>
                        <img class="photo-backdrop" src="<?= h($photo['thumb']) ?>" alt="" loading="lazy" decoding="async">
                    <?php endif; ?>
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
