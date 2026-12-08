<?php
if (!isset($page, $pageCount, $paginationPath, $paginationQuery)) {
    http_response_code(404);
    return;
}
if ($pageCount <= 1) {
    return;
}
$paginationFragment ??= '';
$nearbyPages = range(max(1, $page - 1), min($pageCount, $page + 1));
$pageLinks = $pageCount <= 5 ? range(1, $pageCount) : array_values(array_unique([1, ...$nearbyPages, $pageCount]));
$pageLink = static fn(int $number): string => pagination_url($paginationPath, $number, $paginationQuery, $paginationFragment);
?>
<div class="gallery-pagination">
    <nav class="gallery-page-links" id="gallery-pagination" aria-label="Paginación de la galería" tabindex="-1">
        <?php if ($page > 1): ?>
            <a class="gallery-direction" rel="prev" href="<?= h($pageLink($page - 1)) ?>" aria-label="Página anterior">
                <span aria-hidden="true">←</span><span class="gallery-direction-text">Anterior</span>
            </a>
        <?php endif; ?>
        <ol class="gallery-page-numbers">
            <?php $previousNumber = 0; ?>
            <?php foreach ($pageLinks as $number): ?>
                <?php if ($number > $previousNumber + 1): ?>
                    <li class="gallery-page-gap" aria-hidden="true">…</li>
                <?php endif; ?>
                <li>
                    <?php if ($number === $page): ?>
                        <span class="gallery-page-number" aria-current="page"><span class="pagination-sr-only">Página </span><?= $number ?></span>
                    <?php else: ?>
                        <a class="gallery-page-number" href="<?= h($pageLink($number)) ?>" aria-label="Página <?= $number ?>"><?= $number ?></a>
                    <?php endif; ?>
                </li>
                <?php $previousNumber = $number; ?>
            <?php endforeach; ?>
        </ol>
        <?php if ($page < $pageCount): ?>
            <a class="gallery-direction" rel="next" href="<?= h($pageLink($page + 1)) ?>" aria-label="Página siguiente">
                <span class="gallery-direction-text">Siguiente</span><span aria-hidden="true">→</span>
            </a>
        <?php endif; ?>
    </nav>
    <form class="gallery-jump" action="<?= h($paginationPath . $paginationFragment) ?>" method="get">
        <?php foreach ($paginationQuery as $name => $value): ?>
            <input type="hidden" name="<?= h($name) ?>" value="<?= h($value) ?>">
        <?php endforeach; ?>
        <label for="gallery-page-number">Ir a la página</label>
        <input id="gallery-page-number" type="number" name="pagina" min="1" max="<?= $pageCount ?>" value="<?= $page ?>" inputmode="numeric" required>
        <button type="submit" class="gallery-form-button">Ir</button>
    </form>
</div>
