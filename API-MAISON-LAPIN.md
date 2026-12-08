# API de fotografías de Maison Lapin

Usa esta API para subir fotografías editadas desde Codex, Claude u otro cliente. Puedes guardar una foto en el portafolio del Estudio o entregarla en una galería privada existente.

**URL base** `https://maisonlapin.art/`

**Carga de fotografías** `POST https://maisonlapin.art/api/v1/fotos.php`

Envía una fotografía por solicitud con `multipart/form-data`. La misma clave de API permite cargar al portafolio y a las galerías privadas. El servidor conserva byte por byte el archivo que le envíes y genera versiones WebP de hasta 2560 y 900 px para el visor y la galería. Si editas una fotografía antes de enviarla, el original descargable será esa exportación. Conserva el archivo fuente por separado.

## Configurar la clave de API

En el archivo `.env` de la instalación que atiende `maisonlapin.art`, define `MAISON_API_KEY` con una clave aleatoria larga. Puedes usar 64 caracteres hexadecimales generados por tu gestor de contraseñas. Para cambiar la clave, sustituye su valor en `.env`. Si también existe como variable del proceso PHP, actualízala ahí porque tiene prioridad.

La petición acepta dos formas de enviar la misma clave.

- Encabezado `X-API-Key`.
- Campo de texto `api_key` en el cuerpo multipart.

Elige una por petición y conserva la URL indicada arriba, sin parámetros de autenticación. Si envías ambas, las dos deben coincidir con la clave configurada. El acceso con tokens Bearer anteriores sigue disponible para la transición mientras `MAISON_API_KEY` esté vacía en el servidor.

Proporciona la misma clave como `MAISON_API_KEY` en el entorno que ejecutará la carga. En PowerShell puedes definirla para la sesión actual y los procesos que inicies desde ella.

```powershell
$claveSegura = Read-Host 'Clave de la API de Maison Lapin' -AsSecureString
try {
    $env:MAISON_API_KEY = [System.Net.NetworkCredential]::new('', $claveSegura).Password
} finally {
    $claveSegura.Dispose()
}
```

Para un encargo de entrega privada, usa el mismo método con el código de 10 caracteres y define `MAISON_GALLERY_CODE` en el entorno del agente. El ejemplo de carga privada de esta guía también permite introducir el código de forma oculta al ejecutarlo.

Mantén la clave y los códigos de galerías fuera del chat, los archivos versionados y los registros. Envía las credenciales únicamente al endpoint autorizado por HTTPS. El agente necesita acceso a internet y a los archivos que va a subir.

## Campos de la solicitud

| Campo | Portafolio | Galería privada |
| --- | --- | --- |
| `photo` | Archivo obligatorio | Archivo obligatorio |
| `destination` | `portfolio` | `private` |
| `title` | Obligatorio | — |
| `category`, `location`, `description`, `alt_text` | Opcionales | — |
| `camera` | Marca y modelo de la cámara, opcional. Hasta 180 caracteres | — |
| `taken_on` | Fecha opcional en formato `YYYY-MM-DD` | — |
| `published` | `0` para guardar un borrador, valor predeterminado. `1` para publicar | — |
| `featured` | `0` por defecto. `1` elige la foto como portada y requiere `published=1` | — |
| `gallery_code` | — | Código vigente de diez caracteres del alfabeto `23456789ABCDEFGHJKLMNPQRSTUVWXYZ`. Acepta minúsculas |
| `api_key` | Clave de API si eliges autenticar por el cuerpo | Clave de API si eliges autenticar por el cuerpo |

Se aceptan JPEG, PNG, WebP y AVIF de hasta 64 MiB y 100 megapíxeles. El lado más largo admite hasta 65 535 px. El límite efectivo depende de PHP y de la memoria del servidor. Para admitir cargas cercanas al tamaño máximo, configura `upload_max_filesize` en al menos 64 MiB y `post_max_size` por encima de ese valor.

Puedes subir fotografías a una galería privada en borrador con su código vigente. La visibilidad para el cliente se controla en **Estudio → Entregas**. Para una entrega envía `photo`, `destination=private` y `gallery_code`, con la clave de API en el encabezado o en `api_key`.

## Ejemplos con PowerShell

Sustituye las rutas de ejemplo por las exportaciones que quieras enviar. Ambos comandos leen los secretos por la entrada estándar de `curl.exe`. El primer ejemplo usa el encabezado y el segundo usa el campo del formulario. Cualquiera de las dos opciones funciona en ambos destinos.

### Guardar un borrador en el portafolio con X-API-Key

```powershell
$url = 'https://maisonlapin.art/api/v1/fotos.php'
$archivo = 'C:/Fotos/cauce-editada.jpg'
$claveApi = $env:MAISON_API_KEY
if ([string]::IsNullOrWhiteSpace($claveApi) -or $claveApi -match '[\r\n]') {
    throw 'Configura MAISON_API_KEY en esta sesión.'
}
$claveCurl = $claveApi.Replace('\', '\\').Replace('"', '\"')

$argumentos = @(
    '--config', '-'
    '--silent', '--show-error'
    '--write-out', '%{stderr}\nHTTP %{http_code}\n'
    '--form', "photo=@$archivo"
    '--form-string', 'destination=portfolio'
    '--form-string', 'title=Luz sobre el cauce'
    '--form-string', 'category=Paisaje'
    '--form-string', 'camera=Canon EOS R6 Mark II'
    '--form-string', 'description=El río al final de la tarde.'
    '--form-string', 'alt_text=Reflejos de luz en un río entre rocas.'
    '--form-string', 'published=0'
    $url
)
('header = "X-API-Key: {0}"' -f $claveCurl) | curl.exe @argumentos
```

### Subir a una galería privada con api_key

```powershell
$url = 'https://maisonlapin.art/api/v1/fotos.php'
$archivo = 'C:/Fotos/entrega-editada.jpg'
$claveApi = $env:MAISON_API_KEY
if ([string]::IsNullOrWhiteSpace($claveApi) -or $claveApi -match '[\r\n]') {
    throw 'Configura MAISON_API_KEY en esta sesión.'
}
$claveCurl = $claveApi.Replace('\', '\\').Replace('"', '\"')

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
        '--form', "photo=@$archivo"
        '--form-string', 'destination=private'
        $url
    )
    @(
        ('form-string = "api_key={0}"' -f $claveCurl)
        ('form-string = "gallery_code={0}"' -f $codigo)
    ) | curl.exe @argumentos
} finally {
    Remove-Variable codigo -ErrorAction SilentlyContinue
    $codigoSeguro.Dispose()
}
```

## Respuestas y reintentos

Una carga nueva devuelve HTTP `201`. En entregas privadas se omiten `published` y `featured`. Si incluyes el encabezado opcional `Idempotency-Key` con un UUID, puedes repetir la misma solicitud con ese UUID y los mismos datos. Una repetición exitosa devuelve HTTP `200`, el mismo `photo.id` y `replayed: true`. Usa un UUID distinto para cada carga intencionalmente nueva.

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
| `401` | Comprueba que envías la clave configurada en el servidor. Si enviaste dos formas de autenticación, comprueba ambas. |
| `403` | Usa la URL HTTPS de la API. |
| `404` | Revisa el código de la galería privada en el Estudio. |
| `409` | El UUID ya se usó con otro archivo o campos. Recupera la solicitud original. Usa un UUID distinto solo para una carga nueva deliberada. |
| `413` | Revisa el tamaño del archivo y los límites de carga del servidor. |
| `415` | Envía el cuerpo como `multipart/form-data`. |
| `422` | Corrige los datos según el mensaje. Usa únicamente los campos del destino elegido. |
| `429` | Espera el tiempo indicado en `Retry-After`. La clave admite 30 solicitudes por minuto. |
| `503` | Reintenta tras una pausa breve si puedes reutilizar el mismo UUID y los mismos datos. Si omitiste el UUID, comprueba primero el resultado en el Estudio. |

Cada solicitud correcta enviada sin UUID crea una foto, incluso cuando el archivo ya se cargó. Si se pierde la respuesta, repite con el mismo UUID cuando lo hayas usado. Si omitiste el encabezado, comprueba el resultado en el Estudio antes de repetir. Acepta la carga como verificada cuando recibas `ok: true` e identifica la foto por su `id`.

## Prompt para copiar en Codex o Claude

Completa los campos entre corchetes y proporciona la clave por el entorno de ejecución.

````text
Edita y sube a Maison Lapin únicamente las fotografías que autorizo en este encargo.

Archivos fuente: [ruta o lista de archivos]
Edición solicitada: [ajustes, proporción y estilo]
Destino: [portfolio o private]
Ficha de portafolio: [título por foto y datos confirmados]
Publicar o destacar en portada: [solo si lo autorizo expresamente]
Galería privada: [usar el código disponible en la variable MAISON_GALLERY_CODE]
URL base de todas las APIs: https://maisonlapin.art/
Endpoint para ambos destinos: https://maisonlapin.art/api/v1/fotos.php

1. Revisa los archivos fuente. Aplica los ajustes solicitados en copias, conserva los
   fuentes y exporta versiones revisables de alta calidad. Verifica visualmente las
   exportaciones cuando tu entorno lo permita. Envía los archivos exportados. Maison
   Lapin guarda cada exportación recibida byte por byte y genera las versiones web.
   Se aceptan JPEG, PNG, WebP y AVIF hasta 64 MiB y 100 MP, sujetos a los límites
   de PHP y a la memoria del servidor.

2. Usa POST multipart/form-data con un archivo en el campo photo por solicitud.
   Lee MAISON_API_KEY del entorno. Envía esa clave en el encabezado X-API-Key
   o en el campo multipart api_key. Elige una forma por solicitud y usa la URL
   indicada arriba sin parámetros de autenticación.
   Confirma que el destino coincide con mi encargo y envía destination.
   Para portfolio, incluye title y, cuando correspondan, category, location,
   camera, description, alt_text y taken_on (YYYY-MM-DD). Redacta el texto
   alternativo describiendo lo que se ve. Completa el lugar, la fecha y la cámara
   con datos confirmados. En camera escribe la marca y el modelo en hasta 180
   caracteres. Si no tienes el dato, omite camera.
   Envía published=0 por defecto. Usa published=1 solo con mi autorización
   explícita. Usa featured=1 solo si también autoricé cambiar la portada y la
   publicación. Para private, envía destination=private, photo y gallery_code,
   además de la autenticación. El código vigente tiene 10 caracteres del alfabeto
   23456789ABCDEFGHJKLMNPQRSTUVWXYZ y se admite en minúsculas.
   Si falta un destino o dato obligatorio, pide solo el dato necesario.

3. El encabezado Idempotency-Key es opcional. Para reintentos automáticos, genera
   un UUID por carga y conserva su asociación con el archivo y el destino.
   Reutiliza el mismo UUID, archivo, campos y clave si reintentas. Respeta
   Retry-After y el límite de 30 solicitudes por minuto. Si recibes 409, revisa
   el UUID y los datos. Si se pierde la respuesta y omitiste el UUID, verifica
   el resultado en el Estudio antes de repetir la carga.

4. En PowerShell puedes usar curl.exe con --config - para recibir la clave y,
   si aplica, el código por stdin. Para la clave envía una línea de configuración
   header = "X-API-Key: VALOR" o form-string = "api_key=VALOR". Para el código
   envía form-string = "gallery_code=VALOR". Usa --form para adjuntar el archivo
   y --form-string para los campos de texto. Mantén la clave y el código fuera
   de los argumentos del proceso, los mensajes y los registros. Envía ambos
   secretos únicamente a maisonlapin.art por HTTPS.

5. Ejecuta las cargas autorizadas si el entorno puede conectar con el servidor
   y tiene acceso a los archivos y a la clave. Comprueba cada respuesta JSON.
   HTTP 201 con ok=true indica una carga nueva y HTTP 200 con ok=true y
   replayed=true confirma una carga anterior. Entrega un resumen por archivo
   con el destino, el identificador photo.id y el estado. Si alguna carga queda
   pendiente, explica el motivo y conserva el UUID si lo usaste.
````
