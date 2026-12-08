<?php
declare(strict_types=1);

if (!function_exists('h')) {
    http_response_code(404);
    return;
}
?>
<footer class="ml-footer">
    <div class="ml-frame">
        <div class="ml-footer-main">
            <a class="ml-footer-brand" href="#inicio">
                <img src="assets/mark.svg" width="50" height="50" alt="">
                <span translate="no">Maison Lapin</span>
            </a>
            <nav aria-label="Navegación secundaria">
                <a href="galeria.php">Galería completa</a>
                <a href="#proyectos">Proyectos</a>
                <a href="#experiencias">Experiencias</a>
                <a href="#maison">La Maison</a>
                <a href="#contacto">Contacto</a>
                <a href="entrega.php">Galerías privadas</a>
            </nav>
            <a class="ml-footer-top" href="#inicio">Volver al inicio</a>
        </div>
        <div class="ml-footer-base">
            <small>maisonlapin.art</small>
            <a href="studio.php">Estudio privado</a>
        </div>
    </div>
</footer>
