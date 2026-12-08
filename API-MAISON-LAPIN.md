# API de fotografías de Maison Lapin

Usa esta API para subir fotografías editadas desde Codex, Claude u otro cliente. Puedes guardar una foto en el portafolio del Estudio o entregarla en una galería privada existente.

`POST http://localhost/maison/api/v1/fotos.php`

Envía una fotografía por solicitud con `multipart/form-data`. Usa `Authorization: Bearer <token>` y un encabezado `Idempotency-Key` con un UUID. El servidor conserva byte por byte el archivo que le envíes y genera versiones WebP de hasta 2560 y 900 px para el visor y la galería. Si editas una fotografía antes de enviarla, el original descargable será esa exportación. Conserva el archivo fuente por separado.

## Crear un token

Desde la carpeta del proyecto con Laragon en marcha, elige el alcance que necesitas. Puedes usar `portfolio`, `private` o `both`. La creación muestra el token una sola vez.

```powershell
$php = 'C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe'
& $php api-token.php create 'Edición de portafolio' portfolio
& $php api-token.php list
# Para revocar un token usa su ID. Sustituye 123 por el ID correspondiente.
# & $php api-token.php revoke 123
```

Proporciona el secreto como `MAISON_API_TOKEN` en el entorno que ejecutará la carga. En PowerShell puedes definirlo para la sesión actual y los procesos que inicies desde ella.

```powershell
$tokenSeguro = Read-Host 'Token de la API de Maison Lapin' -AsSecureString
try {
    $env:MAISON_API_TOKEN = [System.Net.NetworkCredential]::new('', $tokenSeguro).Password
} finally {
    $tokenSeguro.Dispose()
}
```

Para un encargo de entrega privada, usa el mismo método con el código de 10 caracteres y define `MAISON_GALLERY_CODE` en el entorno del agente. El ejemplo de carga privada de esta guía también permite introducir el código de forma oculta al ejecutarlo.

Mantén el token y los códigos de galerías fuera del chat, los archivos del proyecto y los registros. Usa HTTPS fuera del equipo local y la URL del servidor autorizada por el usuario. Si el agente corre en otro equipo o en la nube, su `localhost` apunta a su propio entorno. Ejecuta la carga desde un entorno con acceso al servidor y a los archivos, o proporciona la URL HTTPS de la instalación. Para autorizar las cargas basta el token de esta API.

## Campos de la solicitud

| Campo | Portafolio | Galería privada |
| --- | --- | --- |
| `photo` | Archivo obligatorio | Archivo obligatorio |
| `destination` | `portfolio` | `private` |
| `title` | Obligatorio | — |
| `category`, `location`, `description`, `alt_text` | Opcionales | — |
| `taken_on` | Fecha opcional en formato `YYYY-MM-DD` | — |
| `published` | `0` para guardar un borrador, valor predeterminado. `1` para publicar | — |
| `featured` | `0` por defecto. `1` elige la foto como portada y requiere `published=1` | — |
| `gallery_code` | — | Código vigente de diez caracteres del alfabeto `23456789ABCDEFGHJKLMNPQRSTUVWXYZ`. Acepta minúsculas |

Se aceptan JPEG, PNG, WebP y AVIF de hasta 64 MiB y 100 megapíxeles. El lado más largo admite hasta 65 535 px. El límite efectivo depende de PHP y de la memoria del servidor. Para admitir cargas cercanas al tamaño máximo, configura `upload_max_filesize` en al menos 64 MiB y `post_max_size` por encima de ese valor.

Puedes subir fotografías a una galería privada en borrador con su código vigente. La visibilidad para el cliente se controla en **Estudio → Entregas**. Para una entrega envía únicamente `photo`, `destination` y `gallery_code`.

## Ejemplos con PowerShell

Sustituye las rutas de ejemplo por las exportaciones que quieras enviar. Genera cada UUID una vez, guárdalo antes de enviar y vuelve a usarlo si repites esa misma solicitud con el mismo archivo y campos. Cada carga intencionalmente distinta lleva su propio UUID. La API compara las claves por token.

### Guardar un borrador en el portafolio

```powershell
$url = 'http://localhost/maison/api/v1/fotos.php'
$archivo = 'C:/Fotos/cauce-editada.jpg'
$clave = [guid]::NewGuid().ToString()
if ($env:MAISON_API_TOKEN -cnotmatch '^mlp_[a-f0-9]{64}$') {
    throw 'Configura MAISON_API_TOKEN en esta sesión.'
}

$argumentos = @(
    '--config', '-'
    '--silent', '--show-error'
    '--write-out', '%{stderr}\nHTTP %{http_code}\n'
    '--header', "Idempotency-Key: $clave"
    '--form', "photo=@$archivo"
    '--form-string', 'destination=portfolio'
    '--form-string', 'title=Luz sobre el cauce'
    '--form-string', 'category=Paisaje'
    '--form-string', 'description=El río al final de la tarde.'
    '--form-string', 'alt_text=Reflejos de luz en un río entre rocas.'
    '--form-string', 'published=0'
    $url
)
('header = "Authorization: Bearer {0}"' -f $env:MAISON_API_TOKEN) | curl.exe @argumentos
```

### Subir a una galería privada

```powershell
$url = 'http://localhost/maison/api/v1/fotos.php'
$archivo = 'C:/Fotos/entrega-editada.jpg'
$clave = [guid]::NewGuid().ToString()
if ($env:MAISON_API_TOKEN -cnotmatch '^mlp_[a-f0-9]{64}$') {
    throw 'Configura MAISON_API_TOKEN en esta sesión.'
}

$codigoSeguro = Read-Host 'Código vigente de la galería autorizada' -AsSecureString
try {
    $codigo = [System.Net.NetworkCredential]::new('', $codigoSeguro).Password.Trim()
    if ($codigo -notmatch '^[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{10}$') {
        throw 'El código debe tener 10 caracteres válidos.'
    }

    $argumentos = @(
        '--config', '-'
        '--silent', '--show-error'
        '--write-out', '%{stderr}\nHTTP %{http_code}\n'
        '--header', "Idempotency-Key: $clave"
        '--form', "photo=@$archivo"
        '--form-string', 'destination=private'
        $url
    )
    @(
        ('header = "Authorization: Bearer {0}"' -f $env:MAISON_API_TOKEN)
        ('form-string = "gallery_code={0}"' -f $codigo)
    ) | curl.exe @argumentos
} finally {
    Remove-Variable codigo -ErrorAction SilentlyContinue
    $codigoSeguro.Dispose()
}
```

## Respuestas y reintentos

Una carga nueva devuelve HTTP `201`. Una repetición idempotente exitosa devuelve HTTP `200`, el mismo `photo.id` y `replayed: true`. El identificador corresponde al destino informado. En entregas privadas se omiten `published` y `featured`.

```json
{
  "ok": true,
  "photo": {
    "id": 42,
    "destination": "portfolio",
    "original_name": "cauce-editada.jpg",
    "original_bytes": 4831921,
    "width": 6000,
    "height": 4000,
    "published": false,
    "featured": false
  },
  "replayed": false
}
```

En los errores que responde la API, el cuerpo JSON incluye `ok: false` y `error.code` y `error.message`. Lee el estado HTTP junto con el cuerpo.

| HTTP | Qué hacer |
| --- | --- |
| `401` | Verifica que el token exista y siga vigente. |
| `403` | Comprueba que el token cubra el destino indicado y usa HTTPS si te conectas desde otro equipo. |
| `404` | Revisa el código de la galería privada en el Estudio. |
| `409` | El UUID ya se usó con otro archivo o campos. Recupera la solicitud original. Usa un UUID distinto solo para una carga nueva deliberada. |
| `413` | Revisa el tamaño del archivo y los límites de carga del servidor. |
| `415` | Envía el cuerpo como `multipart/form-data`. |
| `422` | Corrige los datos según el mensaje. Usa únicamente los campos del destino elegido. |
| `429` | Espera el tiempo indicado en `Retry-After`. El límite es de 30 solicitudes por minuto por token. |
| `503` | Reintenta tras una pausa breve con el mismo archivo, los mismos campos y el mismo UUID. |

Si pierdes la respuesta por un corte de red, reintenta con el mismo UUID. Acepta la carga como verificada cuando recibas `ok: true` e identifica la foto por su `id`.

## Prompt para copiar en Codex o Claude

Completa los campos entre corchetes y proporciona el token por el entorno de ejecución.

````text
Edita y sube a Maison Lapin únicamente las fotografías que autorizo en este encargo.

Archivos fuente: [ruta o lista de archivos]
Edición solicitada: [ajustes, proporción y estilo]
Destino: [portfolio o private]
Ficha de portafolio: [título por foto y datos confirmados]
Publicar o destacar en portada: [solo si lo autorizo expresamente]
Galería privada: [usar el código disponible en la variable MAISON_GALLERY_CODE]
URL autorizada: [http://localhost/maison/api/v1/fotos.php o endpoint HTTPS de mi instalación]

1. Revisa los archivos fuente. Aplica los ajustes solicitados en copias, conserva los
   fuentes y exporta versiones revisables de alta calidad. Verifica visualmente las
   exportaciones cuando tu entorno lo permita. Envía los archivos exportados. Maison
   Lapin guarda cada exportación recibida byte por byte y genera las versiones web.
   Se aceptan JPEG, PNG, WebP y AVIF hasta 64 MiB y 100 MP, sujetos a los límites
   de PHP y a la memoria del servidor.

2. Usa POST multipart/form-data con un archivo en el campo photo por solicitud.
   Lee MAISON_API_TOKEN del entorno y autentica con Authorization: Bearer <token>.
   Confirma que el destino coincide con mi encargo y envía destination.
   Para portfolio, incluye title y, cuando correspondan, category, location,
   description, alt_text y taken_on (YYYY-MM-DD). Redacta el texto alternativo
   describiendo lo que se ve. Completa el lugar y la fecha con datos confirmados.
   Envía published=0 por defecto. Usa published=1 solo con mi autorización
   explícita. Usa featured=1 solo si también autoricé cambiar la portada y la
   publicación. Para private, envía únicamente destination=private, photo y
   gallery_code. El código vigente tiene 10 caracteres del alfabeto
   23456789ABCDEFGHJKLMNPQRSTUVWXYZ y se admite en minúsculas.
   Si falta un destino o dato obligatorio, pide solo el dato necesario.

3. Genera un UUID de Idempotency-Key por carga y guarda su asociación con el
   archivo y el destino antes de enviarla. Conserva el mismo UUID, archivo, campos
   y token si reintentas una carga tras un corte, un 429 o un 503. Respeta
   Retry-After si aparece y limita los intentos. Si recibes 409, revisa el
   registro y los datos antes de intentar otra alta.

4. En PowerShell puedes usar curl.exe con --config - para recibir el encabezado
   de autorización y, si aplica, el código por stdin. Usa --form para adjuntar
   el archivo y --form-string para los demás campos. Mantén el token y el código
   fuera de los argumentos del proceso, los mensajes y los registros. Usa HTTP
   solo para localhost y HTTPS para una instalación remota autorizada.

5. Ejecuta las cargas autorizadas si el entorno puede conectar con el servidor
   y tiene acceso a los archivos y al token. Comprueba cada respuesta JSON.
   HTTP 201 con ok=true indica una carga nueva y HTTP 200 con ok=true y
   replayed=true confirma una carga anterior. Entrega un resumen por archivo
   con el destino, el identificador photo.id y el estado. Si alguna carga queda
   pendiente, explica el motivo y conserva su UUID para reintentarla.
````
