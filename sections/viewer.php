<?php
if (!function_exists('h')) {
    http_response_code(404);
    return;
}
?>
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
