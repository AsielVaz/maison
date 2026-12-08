<?php
declare(strict_types=1);

if (!isset($contact) || !function_exists('h')) {
    http_response_code(404);
    return;
}

$maisonExperiences = [
    [
        'key' => 'bodas',
        'title' => 'Fotografía de bodas',
        'detail' => 'Los gestos íntimos, las pausas y la energía de un día que cambia de ritmo a cada instante.',
        'image' => 'demo-noces',
        'fallback' => 'portrait',
    ],
    [
        'key' => 'retratos',
        'title' => 'Retratos artísticos',
        'detail' => 'Sesiones individuales que exploran la expresión y la presencia a través de la luz.',
        'image' => 'portrait',
        'fallback' => 'portrait',
    ],
    [
        'key' => 'editorial',
        'title' => 'Fotografía editorial',
        'detail' => 'Series fotográficas para publicaciones, con atención al gesto, el espacio y la secuencia.',
        'image' => 'architecture',
        'fallback' => 'architecture',
    ],
    [
        'key' => 'marca',
        'title' => 'Fotografía de marca',
        'detail' => 'Imágenes de objetos y materiales que reflejan la identidad de una firma.',
        'image' => 'botanical',
        'fallback' => 'botanical',
    ],
    [
        'key' => 'cinema',
        'title' => 'Producción cinematográfica',
        'detail' => 'Piezas audiovisuales breves donde el encuadre, el sonido y el ritmo sostienen la historia.',
        'image' => 'demo-film',
        'fallback' => 'hero',
    ],
    [
        'key' => 'autor',
        'title' => 'Proyectos de autor',
        'detail' => 'Ensayos visuales y colaboraciones que nacen de una pregunta y toman forma en imágenes.',
        'image' => 'hero',
        'fallback' => 'hero',
    ],
];

$printMaisonImage = static function (string $asset, string $fallback, string $sizes, string $alt = ''): void {
    $projectDir = dirname(__DIR__);
    $image = 'assets/' . $asset . '.webp';
    $small = 'assets/' . $asset . '-small.webp';
    $widths = is_file($projectDir . '/' . $image) ? getimagesize($projectDir . '/' . $image) : false;
    if ($widths === false) {
        $image = 'assets/' . $fallback . '.webp';
        $small = 'assets/' . $fallback . '-small.webp';
        $widths = getimagesize($projectDir . '/' . $image);
    }
    if ($widths === false) {
        return;
    }
    $smallWidth = is_file($projectDir . '/' . $small) ? getimagesize($projectDir . '/' . $small) : false;
    ?>
    <img src="<?= h($image) ?>"
         <?php if ($smallWidth !== false && $smallWidth[0] < $widths[0]): ?>
             srcset="<?= h($small) ?> <?= (int) $smallWidth[0] ?>w, <?= h($image) ?> <?= (int) $widths[0] ?>w"
             sizes="<?= h($sizes) ?>"
         <?php endif; ?>
         width="<?= (int) $widths[0] ?>" height="<?= (int) $widths[1] ?>"
         alt="<?= h($alt) ?>" loading="lazy" decoding="async">
    <?php
};
?>

<section class="experiences" id="experiencias" aria-labelledby="experiencias-title">
    <div class="ml-frame">
        <div class="ml-section-header">
            <h2 id="experiencias-title">Experiencias<br>fotográficas</h2>
            <p>Retratos, celebraciones y relatos visuales hechos a la medida de cada historia.</p>
        </div>
        <ul class="ml-experiences-list" role="list">
            <?php foreach ($maisonExperiences as $experience): ?>
                <li class="ml-experience">
                    <figure class="ml-experience-image">
                        <?php $printMaisonImage($experience['image'], $experience['fallback'], '(max-width: 580px) 94vw, (max-width: 920px) 36vw, (max-width: 1600px) 20vw, 340px'); ?>
                    </figure>
                    <div class="ml-experience-copy">
                        <h3><?= h($experience['title']) ?></h3>
                        <p><?= h($experience['detail']) ?></p>
                        <a class="ml-text-link" href="#contacto"
                           data-experience="<?= h($experience['key']) ?>"
                           aria-label="Consultar: <?= h($experience['title']) ?>">Consultar</a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="ml-image-note">Imágenes de demostración</p>
    </div>
</section>

<section class="maison-story" id="maison" aria-labelledby="la-maison-title">
    <div class="ml-frame ml-maison-grid">
        <figure class="ml-maison-photo">
            <?php $printMaisonImage('demo-maison', 'architecture', '(max-width: 760px) 94vw, (max-width: 1600px) 48vw, 720px'); ?>
            <figcaption class="ml-image-note">Imagen de demostración</figcaption>
        </figure>
        <div class="ml-maison-copy">
            <h2 id="la-maison-title">La Maison</h2>
            <p class="ml-maison-lead">Mirar despacio cambia lo que vemos.</p>
            <p>Maison Lapin es un estudio independiente de fotografía de autor en Guadalajara, Jalisco. Su mirada se detiene en los gestos que pasan inadvertidos y en cómo la luz transforma un rostro, un material o un lugar.</p>
            <blockquote>«La luz cambia. La forma de mirar permanece.»</blockquote>
            <small class="ml-image-note">Fotógrafo autodidacta</small>
        </div>
    </div>
</section>

<section class="ml-interlude" aria-labelledby="interlude-title">
    <?php $printMaisonImage('demo-film', 'hero', '100vw'); ?>
    <div class="ml-frame ml-interlude-inner">
        <h2 id="interlude-title">Hay instantes que merecen permanecer.</h2>
        <p class="ml-interlude-note">Imagen de demostración</p>
    </div>
</section>

<section class="booking" id="contacto" tabindex="-1" aria-labelledby="contacto-title">
    <div class="ml-frame ml-booking-grid">
        <div class="ml-booking-copy">
            <h2 id="contacto-title">Cada historia comienza con una conversación.</h2>
            <?php if ($contact !== ''): ?>
                <p>Cuéntame qué tienes en mente. Si lo prefieres, escríbeme por correo.</p>
                <a class="ml-text-link ml-contact-email" href="mailto:<?= h($contact) ?>"><?= h($contact) ?></a>
            <?php else: ?>
                <p>Por ahora no hay un correo de contacto configurado.</p>
            <?php endif; ?>
        </div>
        <?php if ($contact !== ''): ?>
            <form class="ml-contact-form" action="mailto:<?= h($contact) ?>" method="post" enctype="text/plain"
                  aria-describedby="ml-form-note" data-maison-contact>
                <div class="ml-form-field">
                    <label for="ml-name">Nombre</label>
                    <input id="ml-name" name="Nombre" autocomplete="name" maxlength="100" required>
                </div>
                <div class="ml-form-field">
                    <label for="ml-email">Correo electrónico</label>
                    <input id="ml-email" name="Correo electrónico" type="email" autocomplete="email" maxlength="200" required>
                </div>
                <div class="ml-form-field">
                    <label for="ml-experience">Tipo de experiencia</label>
                    <select id="ml-experience" name="Tipo de experiencia" required>
                        <option value="" selected disabled>Selecciona una opción</option>
                        <?php foreach ($maisonExperiences as $experience): ?>
                            <option value="<?= h($experience['key']) ?>"><?= h($experience['title']) ?></option>
                        <?php endforeach; ?>
                        <option value="otra">Otra consulta</option>
                    </select>
                </div>
                <div class="ml-form-field">
                    <label for="ml-date">Fecha aproximada <span>(opcional)</span></label>
                    <input id="ml-date" name="Fecha aproximada" type="date">
                </div>
                <div class="ml-form-field ml-form-wide">
                    <label for="ml-place">Ubicación del proyecto</label>
                    <input id="ml-place" name="Ubicación del proyecto" maxlength="150" required>
                </div>
                <div class="ml-form-field ml-form-wide">
                    <label for="ml-message">Mensaje</label>
                    <textarea id="ml-message" name="Mensaje" rows="4" maxlength="1600" required></textarea>
                </div>
                <div class="ml-form-actions ml-form-wide">
                    <button class="ml-contact-button" type="submit">Preparar consulta</button>
                    <p id="ml-form-note">Se abrirá tu aplicación de correo para revisar y enviar el mensaje.</p>
                    <p role="status" data-contact-status hidden>Si el correo no se abre, usa la dirección de contacto para escribir directamente.</p>
                </div>
            </form>
        <?php endif; ?>
    </div>
</section>
