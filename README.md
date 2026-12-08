# Maison Lapin

Casa de fotografía de autor, bodas, retratos, editoriales y narrativa cinematográfica. El portafolio público comparte el archivo con un Estudio privado.

- Portafolio local en [localhost/maison](http://localhost/maison/).
- Estudio privado en [localhost/maison/studio.php](http://localhost/maison/studio.php).
- PHP 8.3 con PDO MySQL, GD con WebP, Fileinfo y Mbstring. MySQL utiliza la base existente `lapin`.

## Puesta en marcha

1. Inicia Apache y MySQL en Laragon.
2. En una instalación nueva, copia `.env.example` como `.env` en la raíz del proyecto. Configura las credenciales de MySQL, `MAISON_STORAGE_DIR`, `MAISON_BASE_URL` y `MAISON_CONTACT_EMAIL`. Apache bloquea el acceso web a estos archivos y Git excluye el `.env` real.
3. Ejecuta `setup.php` solo desde la consola. Prepara las tablas e inicializa el acceso al Estudio. Puedes dejar `MAISON_STORAGE_DIR` vacía para usar la ubicación privada predeterminada, o configurarla con una ruta absoluta fuera de la raíz pública. Su carpeta contenedora debe existir y ser accesible para PHP.

```powershell
& 'C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe' setup.php
```

En la instalación local, la carpeta privada es `C:/laragon/data/maison-photos`. Puedes definir la contraseña del Estudio con `MAISON_STUDIO_PASSWORD` en `.env`. Si ya existe un acceso, aplica el valor nuevo con `php setup.php --rotate-password`. Deja la variable vacía para que el instalador genere una contraseña y la muestre una sola vez. La opción `--password-stdin` toma la contraseña de la entrada estándar.

En un hosting con la web en `/home/mi-cuenta/public_html`, el valor vacío usa `/home/mi-cuenta/maison-photos` en una instalación nueva. Si ya tienes fotos o entregas, conserva la ruta del archivo privado existente y usa el nombre real de tu cuenta del servidor.

PHP carga las variables del proceso, después `.env`, después `config.local.php` si está presente y finalmente los valores predeterminados. Usa una asignación por línea y pon los comentarios `#` en líneas propias. Las comillas simples conservan el texto literal. Las comillas dobles admiten escapes JSON, como `\\` para una barra invertida. El Estudio verifica la contraseña con el hash que guarda `setup.php` en la carpeta privada. Los campos comentados de token y código en la plantilla sirven de referencia para el entorno del agente que hará la carga.

## Fotografías

El Estudio admite JPEG, PNG, WebP y AVIF hasta 64 MiB y 100 megapíxeles, según la memoria disponible. Usa `upload_max_filesize` de 64 MiB o más y `post_max_size` mayor que ese valor para cargar el archivo y su ficha.

Cada subida conserva el original byte por byte y genera WebP de hasta 2560 px para el visor y 900 px para la galería. Ambas versiones conservan la proporción y usan compresión con pérdida. El procesamiento respeta la transparencia, la orientación EXIF y los perfiles ICC RGB compatibles de JPEG, PNG y WebP. La ficha pública usa los datos ingresados en el Estudio.

Puedes guardar borradores, publicarlos y elegir cuál ocupará la portada. Las muestras del portafolio se sustituyen automáticamente al publicar la primera foto. Las ilustraciones fotográficas para presentar el estudio y sus servicios están identificadas como demostración.

## API de carga

La URL base de producción es `https://maisonlapin.art/`. `POST https://maisonlapin.art/api/v1/fotos.php` recibe fotografías para el portafolio o para una entrega privada cuando el sitio está publicado en la raíz del dominio. Ejecuta `setup.php` en esa instalación para preparar las tablas y usa `api-token.php` desde la consola para crear y revocar accesos de escritura. La [guía de la API y el prompt para Codex o Claude](API-MAISON-LAPIN.md) incluyen los campos, ejemplos de carga y recuperación de reintentos.

## Reservaciones y fichas de obra

El formulario valida los campos localmente y abre un borrador en la aplicación de correo del visitante. El visitante revisa y envía el mensaje. El sitio no almacena la consulta ni la envía desde el servidor. Puedes cambiar el correo con `MAISON_CONTACT_EMAIL` en `.env`.

La sección **Proyectos** muestra una selección de fotografías publicadas con su título y descripción del Estudio. Cada imagen lleva a su ficha en `proyecto.php?obra=<clave>`, donde también se muestran otras obras del portafolio cuando existen. Mientras el catálogo está vacío, la sección muestra proyectos identificados como demostración. El dominio canónico es `maisonlapin.art`. En localhost se usa la dirección local.

## Entregas privadas

En **Estudio → Entregas**, registra al cliente y crea una o varias galerías para él. Cada galería empieza como borrador y recibe un código aleatorio de 10 caracteres. Sube sus fotografías en lotes de hasta 12, sujeto a los límites de PHP, y activa el acceso cuando esté lista. Puedes volver a la ficha desde la lista de clientes o introducir el código en **Buscar por código**.

Comparte la dirección del [acceso a galerías privadas](http://localhost/maison/entrega.php) y el código por un canal privado. El cliente puede abrir el visor, descargar cada original o elegir **Descargar galería en ZIP** para guardar todos los originales juntos. El código funciona solo para esa galería, se introduce en el formulario y puede renovarse. Desactivar el acceso o renovar el código revoca las sesiones de esa galería. Para enviar una entrega a un cliente fuera de tu equipo, usa la URL del sitio servido por HTTPS.

En la ficha de una entrega, usa **Videos** para vincular un archivo de Google Drive con su título. La galería ofrece un reproductor en la misma página y un acceso directo a Drive. El cliente necesita permiso de visualización en Drive y puede tener que iniciar sesión si compartiste el archivo con su cuenta. Los videos se mantienen en Drive. El ZIP contiene los archivos originales de las fotografías.

`setup.php` prepara las tablas de entrega y crea `delivery.key` en el directorio privado. PHP requiere Sodium para cifrar los códigos. Guarda esa clave con el respaldo privado de las galerías: se necesita para consultar y validar los códigos existentes. Los archivos se sirven mediante `entrega-archivo.php` y se conservan fuera del directorio público, separados del portafolio por sus registros de acceso.

## Reconstrucción local

La portada, el manifiesto, el portafolio y los proyectos se ensamblan en `index.php`. `portfolio.php` comparte la lectura del catálogo con `proyecto.php`. Experiencias, La Maison, transición y contacto están en `sections/maison.php`; el pie está en `sections/footer.php`. Los estilos están divididos en `assets/site.css`, `assets/viewer.css`, `assets/project.css` y `assets/maison-sections.css`. La navegación, los filtros y el visor se añaden con `assets/site.js`, y la preparación de consultas vive en `assets/maison-contact.js`.

Respaldo de los archivos del sitio anterior en `C:/Users/asiel/.codex/backups/maison-reconstruccion-20261208-110939`. La configuración local con credenciales se excluyó del respaldo porque se conservó en su ubicación original. El logotipo, las fotografías originales de muestra, el Estudio, el procesamiento de imágenes y la base de datos fueron preservados.

### Revisión y evidencias

- [Portadas antes y después a cinco resoluciones](C:/Users/asiel/.codex/visualizations/2026/12/08/01a25672-eab5-7ad2-b09c-407d80d2114d/maison-reconstruccion/portadas-cinco-resoluciones.png). Hay capturas de página completa y sus secciones en `C:/Users/asiel/.codex/visualizations/2026/12/08/01a25672-eab5-7ad2-b09c-407d80d2114d/maison-reconstruccion/antes` y `C:/Users/asiel/.codex/visualizations/2026/12/08/01a25672-eab5-7ad2-b09c-407d80d2114d/maison-reconstruccion/despues`.
- [Recorrido de escritorio](C:/Users/asiel/.codex/visualizations/2026/12/08/01a25672-eab5-7ad2-b09c-407d80d2114d/maison-reconstruccion/recorrido-escritorio.png), [recorrido móvil](C:/Users/asiel/.codex/visualizations/2026/12/08/01a25672-eab5-7ad2-b09c-407d80d2114d/maison-reconstruccion/recorrido-movil.png) y [ficha individual](C:/Users/asiel/.codex/visualizations/2026/12/08/01a25672-eab5-7ad2-b09c-407d80d2114d/maison-reconstruccion/proyectos/obra-1440x900.png).
- [Auditoría funcional y axe](C:/Users/asiel/.codex/visualizations/2026/12/08/01a25672-eab5-7ad2-b09c-407d80d2114d/maison-reconstruccion/despues/verificacion.json) y [rendimiento móvil simulado](C:/Users/asiel/.codex/visualizations/2026/12/08/01a25672-eab5-7ad2-b09c-407d80d2114d/maison-reconstruccion/despues/lighthouse/resumen.json). La revisión fue en Chromium y con las dimensiones solicitadas. Una auditoría automática no sustituye una revisión con lectores de pantalla ni una prueba en dispositivos físicos.
- Se utilizó Frontend Skill para la composición, ImageGen integrado para las muestras, Playwright y Chrome DevTools por MCP y por automatización local para comprobar el sitio, axe para accesibilidad y Lighthouse para rendimiento. Context7 MCP devolvió documentación de MDN sobre el diálogo nativo. Figma estaba en el catálogo instalado del equipo, pero este chat no tenía herramientas autorizadas de Figma; la revisión se hizo en el navegador.

Lighthouse, en tres corridas locales de móvil simulado, registró una mediana de rendimiento de 100/100 y de LCP de 1.38 s, frente a 99/100 y 2.10 s en la versión anterior. La transferencia de la navegación medida pasó de aproximadamente 343 KB a 622 KB con las nuevas imágenes y secciones. El navegador de pruebas no autorizó la API de pantalla completa; el modo ampliado de respaldo sí pasó en móvil y escritorio.

La dirección visual tomó como referencias la fotografía protagonista de las [campañas de Saint Laurent](https://www.ysl.com/en-en/collections/women-winter-24-campaign) y el ritmo de exposición de [Leica Galleries](https://leica-camera.com/en-US/leica-galleries/overview). Las fotografías, la composición y la identidad de la página se prepararon para Maison Lapin.

Autocrítica editorial, escala interna de 1 a 10. Dirección artística 9, originalidad 8, exclusividad 9, composición 9, tipografía 9, galería 9 y fotografía 9. Microinteracciones 8, navegación 9, móvil 9, accesibilidad 8, rendimiento 9 y coherencia 9. Las cifras son criterio de revisión, no mediciones. Las áreas para una segunda etapa son validar la accesibilidad con tecnologías de asistencia y sustituir las muestras por obra propia a medida que se publique.

## Recursos provisionales

El sello vectorial con fondo transparente está en `assets/mark.svg`. El sello de referencia (`assets/mark.webp`) y las imágenes de muestra se generaron con ImageGen integrado. Las cuatro fotografías existentes se conservan en `assets/hero.webp`, `assets/portrait.webp`, `assets/architecture.webp` y `assets/botanical.webp`. Cada muestra nueva y preexistente tiene una variante `-small.webp`. Cormorant Garamond y Manrope se sirven localmente con licencias SIL OFL.

<details>
<summary>Prompts de las imágenes generadas</summary>

- Use case: photorealistic-natural. Asset: wide 3:2 cover photograph for a fine-art photography portfolio in Spanish, composed with a nearly 2:1 safe middle crop. A monumental Pacific sea cliff with layered black volcanic basalt and dry bronze grass projects from right side along a steep incline toward the lower center into a moody slate-blue sea with long soft white surf lines. Farther distant headlands disappear into pale storm fog near center top. Looking obliquely across the cliffs from a nearby slope, not from the sky. Give the left half a quiet open ocean sinking to deep grey at bottom left, to support real white page text over it, keep focal headland dominant on the right. Rich analog film grain and dark shadows, detailed ochre highlights from a brief beam of cool late light. Spacious, sober and highly crafted gallery-grade landscape photograph, film still from an expedition, realistic erosion and waves. No humans, buildings, letters, watermarks, borders or UI.
- Use case: photorealistic-natural. Asset: 3:2 landscape framed portrait photo in a contemporary fine-art photography portfolio. A woman with dark hair swept back in a black wool high-neck garment, sitting still in three-quarter profile facing left. Delicately lit cheekbone and eye, stone grey-brown studio ground. Closer medium crop, leave breathing room above her head and to the left, centered on face and expressive profile. Large window sidelight with natural shadow falloff, restrained grayscale sepia and subtle 35mm texture. Authentic skin texture, classic photography master print. No text, no watermark, no jewelry.
- Use case: photorealistic-natural. Asset: 3:2 gallery photograph of architecture in a contemporary fine-art photography portfolio. An intimate monumental modernist structure of sand-colored board-formed concrete in a dry Mexican courtyard, a single tall deeply inset arched opening and a diagonal hard shadow cutting the facade from late sunlight, restrained warm shades of beige, rust and bone. Geometric clarity, tactile surface, spare composition, subtle film grain, no people, no text, no watermarks, no borders.
- Use case: photorealistic-natural. Asset: 3:2 fine-art still-life photograph for a contemporary photography portfolio. An isolated broad twisted calla lily in pale ivory with a long curved stem, side-lit in a dark almost black olive-green room. Macro texture and soft falloff, luminous ivory rim and deep velvet shadows. Quiet dramatic 35mm still life, shot like a large fine-art print. No vase, no text, no watermarks, no borders.
- Use case: logo-brand. Asset: generic interim stamp symbol for a fine art photo house. Square pure flat background exact color #151411, one tiny centered raised long-eared rabbit head suggested very abstractly by a clean thin antique brass #c3a77a engraving outline, composed of just a few continuous lines, facing to the right inside one fine circular ring. Emblem fills roughly 74% of canvas. Extremely reduced, an elegant artist's studio seal that stays recognizable at favicon size. No letters, no typography, no shading, no 3D mockup, no gradients, no added motifs.
- `assets/demo-couverture.webp` y `assets/demo-couverture-small.webp`. Use case: photorealistic-natural. Asset: 3:2 wide cinematic cover photograph for a private photography house. Scene: a dark limestone gallery interior beside an enormous open arch overlooking fog on a distant hillside; the stone floor reflects one band of cold dawn light. One lone woman wearing a long soft charcoal coat stands on the far right third, seen from behind, facing the opening; subtle wind moves her hair. Composition: tactile dark, very quiet negative space across the left 54 percent for website lettering, deep architectural layers and atmospheric soft light on the right, keep the figure and arch visible in near 16:9 and in mobile center-right crop. Real analog 35 mm film grain and deep near-black shadows, desaturated bone, slate and olive tones, authentic fine-art photograph, very subtle warmth in limestone. No words, borders, graphics, logo, brands or watermark.
- `assets/demo-noces.webp` y `assets/demo-noces-small.webp`. Use case: photorealistic-natural. Asset: 3:2 wide wedding editorial sample for a private photography studio. Two adults in beautifully simple black and ivory wedding clothes walk through the stone cloister of a small historic building at dusk, viewed quietly from behind with relaxed closely spaced silhouettes. Architecture and their natural movement are the focus; textured fabric, diagonals of worn limestone, honest camera grain, deep desaturated taupe and bone, balanced fields of shadow and available light, intimate photographer's perspective. Photorealistic and candid, no identifying real client, no text, borders, logos, watermark or signage.
- `assets/demo-film.webp` y `assets/demo-film-small.webp`. Use case: photorealistic-natural. Asset: 3:2 wide cinematic demo still suitable for panoramic crop. An empty road curves through a dark cypress-lined hillside at the blue hour, isolated pale headlights visible a long way down it through soft fog, subtle moist reflections on natural asphalt, windswept leaves. Deliberate wide establishing frame, slender road leading from lower center into mist; stable horizon, non-clipped highlights, deep desaturated green and blue charcoal with thin warm headlight accents, analogue 35mm motion-picture texture. No prominent vehicle, no text, no border, no graphic overlays, logos or watermarks.
- `assets/demo-maison.webp` y `assets/demo-maison-small.webp`. Use case: photorealistic-natural. Asset: portrait-oriented 2:3 studio editorial sample. A worktable in a darkroom studio, one unbranded mechanical film camera and several small loose silver gelatin print proofs on an old dark wooden table; one beam of reflected side light draws the camera metal and the natural edge of the paper. Visually sparse still life, off-center materials, authentic fingerprints, grain and surfaces, grey olive and muted bronze with black shadows. Mood: thoughtful, observational, fine-art photography, focused on the process rather than a person. No letters, readable text, borders, logos, brands or watermark.

</details>
