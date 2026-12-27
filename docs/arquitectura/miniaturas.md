# Sonda y miniaturas

Cómo sabe Dockyard si el sitio de un [proyecto](../glosario.md#proyecto) responde (la [sonda](../glosario.md#sonda)) y cómo captura su [miniatura](../glosario.md#miniatura) con un navegador dentro de un contenedor. Sirve a quien toca `Dockyard::probe()`, `Dockyard::snapshot()`, `Dockyard::snapshotMany()` o el [servicio](../glosario.md#servicio) `snapshot` del [router](../glosario.md#router), y a quien investiga por qué una miniatura no se actualiza o sale sin estilos.

Lo que ve y puede cambiar quien usa la app está en el manual: [Miniaturas](../manual/proyectos.md#miniaturas) y [Ajustes](../manual/ajustes.md).

## La sonda

`Dockyard::probe()` ([`SitePreview`](../../app/Dockyard/Projects/SitePreview.php), como las miniaturas) pide la dirección del proyecto (`Dockyard::url()`) desde el Mac, a través del router, igual que el navegador. Devuelve si el sitio es accesible, el código HTTP y, si no lo es, el motivo.

| Respuesta | ¿Accesible? |
|---|---|
| La conexión falla (router apagado, nada en el puerto…) | No |
| Responde el router: trae la cabecera `X-Dockyard-Error` (502 con el contenedor apagado, por ejemplo) | No |
| Cualquier otra, aunque sea un 404 o un 500 de la app | Sí: respondió la app |

Los errores del router llevan esa cabecera precisamente para esto (ver [router.md](router.md#páginas-de-error)).

- **No verifica TLS.** La confianza en la [CA local](../glosario.md#ca-local) se comprueba aparte, en Ajustes (ver [https.md](https.md#confiar-en-la-ca)).
- **No sigue redirecciones.** Una redirección ya es la app respondiendo; seguirla permitiría que un proyecto hiciera que Dockyard pidiera cualquier dirección del Mac o de la red.
- **Espera poco:** 2 segundos para conectar y 5 en total.

### En la vista del proyecto

La ventana no sondea: la sonda es lenta (hasta 5 segundos) y la app atiende una petición a la vez, así que retendría cada clic. El supervisor comprueba los sitios de los proyectos en marcha y publica el resultado en `state/_sites.json` (cuándo y cada cuánto, en [ciclo-de-vida.md](ciclo-de-vida.md#los-sitios)); `Dockyard::probe()` lleva `#[Slow]`, así que una prueba de arquitectura impide llamarla desde Livewire.

La cabecera del detalle (`Projects\Show`) muestra ese resultado en una insignia ([`App\View\SiteBadge`](../../app/View/SiteBadge.php)): accesible, accesible pero con un error de la app, sin respuesta, no se pudo verificar o comprobándose (sus textos, en el [manual](../manual/proyectos.md#la-vista-del-proyecto)).

- Es Blade, sin `wire:poll` propio: se vuelve a pintar con la página cuando el archivo cambia (el evento `StateChanged`, ver [ciclo-de-vida.md](ciclo-de-vida.md#sincronización-de-las-ventanas)).
- Su tooltip dice desde cuándo vale el resultado (con el día, si no es de hoy) y cada cuánto se vuelve a comprobar.
- Solo aparece con algún contenedor en marcha: un proyecto detenido no lleva insignia. En marcha y sin resultado todavía, dice «Verificando sitio…».
- Solo lee: no captura miniaturas. Las vencidas las lanza el supervisor (ver [Cuándo se captura](#cuándo-se-captura)).

## Cuándo se captura

El ajuste «Miniaturas de los sitios» (`thumbnail_interval`, en minutos; su rango y su valor de fábrica, en el [manual](../manual/ajustes.md#preferencias)) dice cuándo una miniatura está vencida. `Dockyard::thumbnailIsStale()` la da por vencida si no existe o es más antigua que el intervalo; con 0 nunca lo está y no hay capturas automáticas.

| Quién | Cuándo | Qué lanza |
|---|---|---|
| El [supervisor](../glosario.md#supervisor) | Cada 60 segundos, si el intervalo no es 0 y a algún proyecto en marcha le toca la miniatura | La [operación](../glosario.md#operacion) `thumbnails`: `dockyard:snapshot --all --stale` |
| «Capturar ahora», en la vista del proyecto | A mano | La operación `thumbnail:<slug>`: `dockyard:snapshot -- <slug>`, que captura aunque no esté vencida |

Una operación no se lanza si ya hay otra con la misma clave en marcha (ver [operaciones.md](operaciones.md#claves)).

El supervisor no pregunta a Docker ni a los sitios: con Docker colgado, eso detendría su ciclo, que publica el estado y atiende la salida. Tampoco lanza nada si no hay nada que capturar: una operación reescribe su estado, y eso refrescaría todas las ventanas para nada. Cada minuto, `ThumbnailSchedule::tick()`:

1. no hace nada si el intervalo es 0, si lanzó la operación hace menos de un intervalo (así un sitio que no se deja capturar no lanza una captura cada minuto) o si la operación `thumbnails` sigue en curso;
2. mira si algún proyecto con contenedores corriendo tiene la miniatura vencida. Qué corre lo lee del estado publicado, con `Dockyard::publishedRunningComposeProjects()`, que no cuenta ninguno si Docker no responde; la miniatura, con `Dockyard::thumbnailIsStale()`, que solo lee el registro y los archivos;
3. si alguno la tiene, lanza la operación, que decide qué proyectos captura.

`dockyard:snapshot --all` recorre los proyectos registrados y se salta, sin fallar, los que no tienen la miniatura vencida (con `--stale`), los que no tienen contenedores corriendo y los que no responden. Los demás los captura `Dockyard::snapshotMany()` en una sola ejecución del navegador. Una captura que falla no impide las demás: se guardan las que salieron y la operación falla nombrando las otras. Con un proyecto concreto, falla si el sitio no responde.

## La captura

```mermaid
sequenceDiagram
    participant D as Dockyard (en el Mac)
    participant R as dockyard-caddy
    participant A as Servicio web
    participant S as Contenedor snapshot
    D->>R: sonda: GET https://shop.localhost
    R->>A: reverse_proxy
    A-->>D: respuesta sin X-Dockyard-Error
    D->>D: flock de thumbnails/.shop.lock
    D->>D: docker image inspect: ¿imagen al día?
    opt Falta o cambió su Dockerfile
        D->>S: compose build snapshot
    end
    D->>S: compose run --rm snapshot: el trabajo en JSON (router, 80:80, 443:443, sitios)
    Note over S: abre el 80 y el 443 en su loopback<br>y los reenvía al router
    loop Cada sitio, con un contexto limpio
        Note over S: abre sus reenvíos de Vite
        S->>R: Chromium abre https://shop.localhost
        R->>A: reverse_proxy
        A-->>S: la página y sus recursos
        S-->>D: una línea JSON: la imagen en base64 o el error
    end
    D->>D: comprueba que cada imagen es un JPEG y la guarda en thumbnails/<slug>.jpg
```

1. **`Dockyard::snapshot()`** sondea primero y falla si el sitio no responde. `snapshot --all` sondea al elegir los proyectos y llama a `Dockyard::snapshotMany()`, que no vuelve a sondear.
2. **`SitePreview::snapshotMany()`** toma un candado por proyecto (`flock` sobre `~/.dockyard/router/thumbnails/.<slug>.lock`) sin esperar. Si ya hay una captura de ese proyecto en marcha, lo deja fuera: no se encolan.
3. **`Router::snapshots()`** vuelve a escribir los archivos del router. Construye la imagen solo si falta o si cambió lo que entra en ella (ver [router.md](router.md#la-imagen-de-snapshot)).
4. Ejecuta `docker compose --profile tools run --rm -T snapshot node /opt/snapshot/snapshot.mjs '<trabajo>'`. El trabajo es un JSON con el contenedor del router, sus reenvíos (`<puerto HTTP>:80` y `<puerto HTTPS>:443`) y, por cada sitio, su nombre, su dirección y sus reenvíos de Vite. El límite es de 2 minutos más uno por sitio.
5. [snapshot.mjs](../../resources/router/snapshot/snapshot.mjs) abre los reenvíos del router y lanza Chromium una vez. Cada sitio va en su propio contexto, sin cookies de los anteriores, con sus reenvíos de Vite abiertos solo mientras dura su captura: dos proyectos pueden usar el mismo puerto. Por cada sitio escribe una línea JSON por la salida estándar, con la imagen en base64 o con el error. Sus mensajes van a la salida de errores, que acaba en el log.
6. Dockyard comprueba que cada imagen es un JPEG y la guarda con `PrivateFile::replace()` ([de forma atómica](../glosario.md#escritura-atomica) y con `0600`) en `~/.dockyard/router/thumbnails/<slug>.jpg`. Un sitio sin imagen conserva su miniatura anterior.

Medido el 2026-12-06 con cuatro sitios servidos por un nginx: un contenedor por sitio tardaba 5,3 s; una sola ejecución para los cuatro, 2,9 s.

### Por qué los reenvíos

Chromium resuelve cualquier `*.localhost` a su propio [loopback](../glosario.md#loopback), sin preguntar al sistema (ver [dns.md](dns.md#dentro-de-los-contenedores)). Dentro del contenedor eso no es el router. Por eso el script abre, en el loopback del contenedor, el puerto HTTP y el HTTPS que usa el router en el Mac (80 y 443 salvo que se cambien en Ajustes) y reenvía cada conexión a `dockyard-caddy` por la [red compartida](../glosario.md#red-compartida). Así, todas las peticiones de la página, también las de recursos en otros subdominios, pasan por [Caddy](../glosario.md#caddy) igual que en el navegador del usuario.

**[Vite](../glosario.md#vite).** Si el proyecto tiene servicios `dockyard.vite`, `public/hot` apunta los recursos a un puerto publicado (`localhost:5173`, o `https://shop.localhost:5173` con HTTPS). `ComposeOverride::viteForwards()` añade un reenvío por cada puerto que publican (`5173:shop-vite:5173`), hacia su alias en la red compartida (ver [compose.md](compose.md#el-override-de-dockyard)). Sin él, la miniatura saldría sin estilos.

### El navegador

- Ventana de 1280×800 a escala 1, esquema de color claro.
- Acepta cualquier certificado: la confianza en la CA no es asunto de la captura.
- Espera al evento `load` (hasta 20 segundos) y luego a que la red quede en calma (hasta 5 más).
- JPEG con calidad 80.

### El contenedor

El servicio `snapshot` del router ([perfil](../glosario.md#perfil-de-compose) `tools`, ver [router.md](router.md#el-stack)):

- **Imagen fija y pequeña:** Node sobre Debian (`node` en `config('dockyard.images')`) y `playwright-core`, instalado con `npm ci --ignore-scripts` desde [resources/router/snapshot/package-lock.json](../../resources/router/snapshot/package-lock.json): se comprueban las sumas del lockfile y no se ejecuta ningún script de instalación. Ocupa 960 MB; la imagen de [Playwright](../glosario.md#playwright) que se usaba antes, con tres navegadores, 3,65 GB.
- **El navegador lo instala Playwright** (`playwright-core install --with-deps --only-shell chromium`): solo el Chromium sin ventana de su versión, con las bibliotecas y las fuentes que esa versión necesita, también las de emojis y las de chino, japonés y coreano. Así la versión se fija en un solo sitio, el `package.json`, y al subirla no hay que revisar una lista de paquetes. De esa lista se quita Xvfb, que solo sirve a navegadores con ventana y ocupa 280 MB con Mesa. El navegador viene de `cdn.playwright.dev` por HTTPS, sin una suma en el lockfile, y las bibliotecas, de los repositorios de Debian.
- **No es Alpine:** Playwright no publica Chromium para Alpine, y con el de la distribución salía más grande y sin esas fuentes.
- **El script se copia en la imagen** con permisos `0644`, en vez de montarse: los archivos de Dockyard son `0600` y el usuario del contenedor no podría leer uno montado allí donde el motor de Docker comparte las carpetas con su dueño y sus permisos (el `virtiofs` de Colima).
- **Sin privilegios:** corre como `pwuser`, sin capacidades, con `no-new-privileges` y con el sistema de archivos en solo lectura salvo `/tmp` (en memoria, donde Chromium guarda su perfil). Un ajuste del kernel del contenedor le deja escuchar en el 80 y el 443 sin ser root.
- **No monta nada con escritura**: por eso la imagen sale por la salida estándar y la guarda Dockyard.

## Mostrar la miniatura

La ruta `thumbnails.show` (`/thumbnails/<slug>`, [`ThumbnailController`](../../app/Http/Controllers/ThumbnailController.php)) sirve el JPEG con una caché larga. Las vistas añaden a la dirección la fecha del archivo, así que una captura nueva cambia la dirección y no se ve la antigua. La muestran la lista de proyectos y su vista de detalle.

La miniatura se borra al quitar el proyecto y al renombrarlo.
