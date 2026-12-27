# Router

Cómo funciona el [router](../glosario.md#router): el stack de contenedores, la configuración de [Caddy](../glosario.md#caddy), un [sitio](../glosario.md#sitio) por [proyecto](../glosario.md#proyecto), las páginas de error, la recarga y las [directivas personalizadas](../glosario.md#directivas-personalizadas). Sirve a quien toca [`Router`](../../app/Dockyard/Router/Router.php), [`RouterStack`](../../app/Dockyard/Router/RouterStack.php), [`ErrorPages`](../../app/Dockyard/Router/ErrorPages.php) o [`CaddyConfig`](../../app/Dockyard/Router/CaddyConfig.php), y a quien investiga por qué un dominio no responde.

Lo que ve y puede cambiar quien usa la app está en el manual: [Directivas de Caddy](../manual/personalizacion.md#directivas-de-caddy) y [HTTPS y dominios](../manual/https-y-dominios.md).

Los certificados de cada proyecto y la [CA local](../glosario.md#ca-local) se explican en [https.md](https.md); aquí solo se ve cómo los usa Caddy.

## El stack

El router es el [proyecto de Compose](../glosario.md#proyecto-de-compose) `dockyard`, con el compose que Dockyard genera en `~/.dockyard/router/compose.yml`. Ese nombre es solo del router: ningún proyecto ni [complemento](../glosario.md#complemento) lo puede usar (ver [proyectos.md](proyectos.md#el-slug)).

| [Servicio](../glosario.md#servicio) | Cuándo corre | Qué hace |
|---|---|---|
| `caddy` (contenedor `dockyard-caddy`) | Siempre que el router está arriba | Recibe las peticiones en los puertos HTTP y HTTPS de Ajustes y las reenvía a cada proyecto por la [red compartida](../glosario.md#red-compartida). |
| `snapshot` | Bajo demanda, con `run --rm` ([perfil](../glosario.md#perfil-de-compose) `tools`) | Captura las [miniaturas](../glosario.md#miniatura) con [Playwright](../glosario.md#playwright) (ver [miniaturas.md](miniaturas.md#el-contenedor)). |

Detalles del servicio `caddy`:

- **Puertos.** Los de Ajustes (`http_port` y `https_port`), publicados solo en `127.0.0.1` y `[::1]`: nadie más en la red local llega a los proyectos. Con `expose_to_network`, en todas las interfaces. Sus valores de fábrica están en [Ajustes](../manual/ajustes.md#preferencias), y lo que supone exponerlos, en [Desde otros equipos](../manual/https-y-dominios.md#desde-otros-equipos). Con [Colima](../glosario.md#colima), el reenvío al Mac solo lleva IPv4.
- **Montajes.** El `Caddyfile`, `sites/`, `errors/` y `certs/` en solo lectura; los datos de Caddy en dos volúmenes (`caddy_data`, `caddy_config`).
- **Imagen fija** en `config('dockyard.images')`, igual que la de `snapshot`, para que no cambie por su cuenta.
- **`restart: "no"`**: Docker no lo revive después del [teardown](../glosario.md#teardown).
- **No confía en cabeceras `X-Forwarded-*`** de nadie: el Caddyfile no declara `trusted_proxies`.

`Router::writeFiles()` vuelve a escribir los archivos del stack (el compose, el `Caddyfile`, el Dockerfile de `snapshot`, el script de captura y las plantillas de error) antes de cada acción, y solo toca los que cambiaron. `Router` arranca, detiene, recarga y valida; lo que genera viene de `RouterStack` (el compose y el Dockerfile, de los [stubs](persistencia.md#los-stubs-publicados) de `stubs/router`, y la imagen de `snapshot`), de `CaddyConfig` (el `Caddyfile`) y de `ErrorPages` (las páginas de error). Todo se genera antes de escribir el primer archivo: un stub que no se puede usar deja los que había. Un cambio en el stub del compose llega al contenedor con el siguiente `router up`, y uno en el del Dockerfile, con la siguiente captura.

### La imagen de snapshot

`snapshot` no usa una imagen publicada: se construye con su Dockerfile (`dockyard/snapshot:local`). Solo se construye cuando hace falta, no en cada uso, porque incluso con todo en caché el build pregunta al registro por la imagen base. Antes de usarla, `RouterStack::ensureSnapshotImage()` hace lo siguiente:

1. Calcula el hash de lo que entra en la imagen: su Dockerfile y los archivos que copia (el script de captura y el `package.json` con su lockfile).
2. Lee la etiqueta `dev.dockyard.inputs` de la imagen con `docker image inspect`, un comando local que tarda unos 50 ms. El compose del stack pone esa etiqueta en cada build (`build.labels`).
3. Si la imagen falta o su etiqueta es otra, la construye con `docker compose --profile tools build snapshot`, en un paso aparte para que el progreso llegue al log.
4. Tras un build que salió bien, borra la imagen que sustituyó: `docker image prune --force --filter label=dev.dockyard.inputs`. Al reconstruir, la anterior se queda sin nombre pero sigue en el disco. Solo caen las que no tienen nombre, no usa ningún contenedor y llevan esa etiqueta, que solo pone Dockyard. Si no se puede borrar, se anota en el log y la captura sigue.

La imagen guarda su propio origen, así que también se reconstruye si alguien la borró, si la construyó otra versión de Dockyard o si Docker cambió de contexto. No se deja que Compose construya en el `run` una imagen que falta: con su política por defecto, antes intentaría descargarla de Docker Hub por su nombre.

La imagen base no queda como imagen: BuildKit la descarga a su caché, que Dockyard solo limpia en su propia máquina (ver [entorno-de-contenedores.md](entorno-de-contenedores.md#la-caché-de-build)).

### Arrancar y detener

- `Router::up()` escribe los archivos, crea la red `dockyard` si no existe y ejecuta `docker compose up -d --remove-orphans caddy`. `caddy` usa una imagen publicada, así que no hay nada que construir.
- `dockyard router up` (o `dockyard:router up`) además espera a que termine un teardown en curso (ver [ciclo-de-vida.md](ciclo-de-vida.md#teardown)), para que reabrir la app justo después de cerrarla no se quede sin router, y luego sincroniza (abajo).
- Iniciar un proyecto levanta el router si no está corriendo (`Router::ensureRunning()`). Varios proyectos que se inician a la vez (las acciones en grupo de la lista) lo harían cada uno y chocarían: un candado (`state/_router-start.lock`) deja que lo inicie el primero, y los demás esperan y lo encuentran en marcha. Si tras cinco minutos el candado sigue tomado y el router no corre, el proyecto no lo inicia sin candado: falla con «Otro proceso ya está trabajando en esto».
- `Router::down()` detiene el stack con `Docker::composeDown()` (`docker compose down`, sin dejar volúmenes anónimos).

## El Caddyfile

`CaddyConfig::main()` genera `~/.dockyard/router/Caddyfile`. Tiene cuatro partes:

1. **Opciones globales.** La API de administración solo en `localhost:2019`, dentro del contenedor. `auto_https disable_redirects`: Caddy no redirige a HTTPS por su cuenta; cada sitio decide.
2. **La CA**, solo si existe. Caddy usa la raíz de mkcert como su CA `local` (también como intermedia) y guarda sus datos en `/data/ca-<huella>`, una carpeta por CA. `skip_install_trust`: Caddy no intenta instalar la CA en el contenedor.
3. **`import /etc/caddy/sites/*.caddy`**: un archivo por proyecto y por consola de complemento.
4. **El [sitio comodín](../glosario.md#sitio-comodin)** para cualquier host sin sitio propio: responde 404 con la página «proyecto no registrado». Con la CA creada, también responde HTTPS en `localhost`, `*.localhost` y `*.*.localhost` con [certificados on demand](../glosario.md#certificado-on-demand) firmados por la CA local; a ningún otro nombre le firma nada.

El punto 4 existe porque Chromium fuerza HTTPS en `*.localhost`: sin él, un proyecto sin HTTPS forzado o un dominio mal escrito darían «conexión rechazada» en el 443 en vez de una página clara.

## Un sitio por proyecto

`CaddyConfig::site()` genera `~/.dockyard/router/sites/<slug>.caddy` con un bloque para `<slug>.localhost` y `*.<slug>.localhost`, y uno más por cada [subdominio extra](../glosario.md#subdominio-extra) (`dockyard.host`, ver [compose.md](compose.md#subdominios-extra)). Un host exacto gana al comodín.

| El proyecto | HTTP | HTTPS |
|---|---|---|
| Sin HTTPS forzado | Responde | Responde con un certificado on demand, si existe la CA |
| Con HTTPS y su certificado emitido | Redirige a HTTPS (`308`, que conserva lo que envía un formulario) | Responde con el certificado del proyecto (`/certs/<slug>.pem`) |
| Con HTTPS pero sin certificado todavía | Se trata como «sin HTTPS forzado» hasta que se emita | |

**El bloque `tls` solo se escribe si el certificado existe**: un `tls` que apunta a un archivo que no existe invalida toda la configuración de Caddy, no solo ese sitio.

Cada bloque hace lo mismo:

- guarda el nombre del proyecto y el [upstream](../glosario.md#upstream) en variables, para las páginas de error;
- importa las directivas personalizadas, si hay una [copia aplicada](../glosario.md#copia-aplicada) (abajo);
- `reverse_proxy <alias>:<puerto>` con `lb_try_duration 5s`: si el contenedor está arrancando, Caddy reintenta hasta 5 segundos antes de dar error. Sin upstream configurado, responde 502;
- `handle_errors` con la página de error.

Las [consolas web](../glosario.md#consola-web) de los complementos tienen un sitio parecido, `_addon.<clave>.caddy`, que responde en HTTP y, si existe la CA, también en HTTPS (ver [complementos.md](complementos.md#consolas-web)).

Los nombres que vienen del usuario (el del proyecto, su ruta) se limpian antes de escribirse: no pueden cerrar una comilla, abrir un marcador de Caddy ni empezar una línea nueva.

## Páginas de error

Las plantillas están en [resources/router/errors](../../resources/router/errors) y se copian a `~/.dockyard/router/errors`. Caddy las rellena con su motor de plantillas.

- `not-registered.html`: el host no tiene sitio. Explica cómo registrar el proyecto desde la app o desde la terminal. Si el nombre está reservado, dice que no se puede usar y lista los nombres reservados en vez de sugerir cómo registrarlo. Caddy no puede preguntar a Dockyard, así que `ErrorPages` escribe la lista de `config/dockyard.php` (`reserved`) dentro de la plantilla al copiarla.
- `error.html`: el error lo da el router, no la app. Con 502, 503 o 504 explica que el proyecto no responde (por ejemplo, está apagado) y muestra el upstream.

La página remite al registro del router, que está en Ajustes: «Registro», en su fila, abre las últimas líneas del log de Caddy en vivo mientras el panel está abierto (`Dockyard::routerLogs()`, `docker logs --tail`). Caddy escribe una línea JSON por evento; la app la muestra como texto, con la hora del equipo, el nivel, el origen, el mensaje y los campos como `campo=valor` ([`CaddyLog`](../../app/View/CaddyLog.php), formato en [patrones.md](../diseno/patrones.md#logs-de-los-contenedores)). `docker logs dockyard-caddy` sigue dando el JSON.

Solo se ven los errores que produce Caddy. Si la app responde, aunque sea con su propia página de error, la respuesta pasa intacta. Para distinguirlo, cada error del router lleva la cabecera **`X-Dockyard-Error`** con el código: así sabe la [sonda](../glosario.md#sonda) si respondió la app o el router (ver [miniaturas.md](miniaturas.md#la-sonda)).

## Recargar y sincronizar

`Router::reload()` aplica la configuración con el router en marcha:

1. Vuelve a escribir los archivos del stack.
2. Si quien la pide no cambió ningún sitio (`reload(sitesChanged: false)`) y el Caddyfile sigue igual, no hace nada más: Caddy ya tiene esa configuración, y así no cuesta ni el `docker ps` del paso siguiente.
3. Si el router no corre, no hace nada más: Caddy leerá los archivos al arrancar.
4. Si la CA cambió (cambia la línea `storage` del Caddyfile), **reinicia** el contenedor: una recarga seguiría sirviendo los certificados que Caddy tiene en memoria, firmados por la CA anterior.
5. Si no, ejecuta `caddy reload` dentro del contenedor. Caddy valida la configuración nueva antes de cambiarla: si la rechaza, sigue con la anterior y Dockyard lanza el error.

Registrar, actualizar, iniciar o quitar un proyecto, crear la CA y `sync` escriben lo suyo y recargan «en silencio» (`Router::reloadQuietly()`). Publicar un proyecto (`ProjectPublisher::publish()`) y `sync` solo recargan si un sitio cambió: el escritor de sitios dice si el archivo cambió, y una consola de complemento ya se recargaba así. La excepción es un certificado emitido de nuevo: conserva el nombre de sus archivos, así que el sitio no cambia, pero Caddy sigue sirviendo el anterior hasta recargar; por eso `secure` e iniciar un proyecto que renovó el suyo recargan siempre. Si Caddy rechaza la configuración, el cambio ya está guardado, así que la acción no falla. Caddy sigue con la configuración anterior, el error se registra en el log de la app y queda como [aviso](operaciones.md#avisos): el CLI lo muestra al terminar, la operación lo guarda y, en una acción de la ventana, sale en un toast `warning`.

Un sitio no deja de funcionar porque su compose no se pueda leer un momento (un YAML guardado a medias, un archivo que se movió): `ProjectPublisher::writeSite()` deja intacto el sitio que ya existe, igual que el override, y solo lo escribe si el proyecto aún no tiene. Antes se reescribía «sin upstream» y el proyecto daba 502 hasta el siguiente arreglo.

`Dockyard::sync()` reconstruye todo desde el registro: vuelve a escribir el sitio de cada proyecto y de cada complemento, borra los sitios que ya no tienen dueño y escribe los archivos del stack (una sola vez, dentro de la recarga), y recarga solo si algo de eso cambió. Se ejecuta con `dockyard router up`, con `dockyard router sync` y desde Ajustes («Recargar», o al cambiar los puertos o «Exponer en la red local»; en ese caso también se recrea el router). Si nada cambió, tampoco «Recargar» toca Caddy: ya sirve esa configuración. `dockyard router reload` recarga siempre.

## Directivas personalizadas

Las directivas del usuario van en `~/.dockyard/custom/<slug>.caddy`. Dockyard crea el archivo una vez con una plantilla comentada y no lo vuelve a escribir. Cómo se escriben y se aplican está en el [manual](../manual/personalizacion.md#directivas-de-caddy).

Ese archivo es la **fuente**. Caddy no lo lee: lee una **copia aplicada** en `sites/custom/<slug>.caddy`, y solo una copia que pasó la validación. El sitio la importa antes de `reverse_proxy` en cada bloque del proyecto (no en el de la redirección a HTTPS), y solo si existe, igual que el `tls`.

Aplicarlas es [`CustomSite::apply()`](../../app/Dockyard/Router/CustomSite.php), una [operación](../glosario.md#operacion) en segundo plano:

```mermaid
sequenceDiagram
    participant D as Dockyard
    participant T as router/sites-#lt;id#gt;
    participant F as router/sites
    participant V as Caddy desechable
    participant R as dockyard-caddy
    alt La fuente no tiene directivas
        D->>F: borra la copia aplicada y reescribe el sitio sin import
        D->>R: caddy reload
    else Tiene directivas
        D->>T: copia sites/ y pone ahí la fuente y el sitio que la importa
        D->>V: docker run --rm caddy validate con la copia (misma imagen, solo lectura)
        alt Caddy la rechaza
            V-->>D: error
            D->>T: borra la copia
            Note over F,R: sites/ no cambió: nada carga la versión rota
        else Caddy la acepta
            D->>F: instala la copia aplicada y el sitio
            D->>T: borra la copia
            D->>R: caddy reload
        end
    end
```

Lo que Caddy lee no cambia hasta que la validación pasa: se valida una copia de `sites/` (`Paths::stagedSites()`, dentro de la carpeta del router para que Docker la monte) con el sitio del proyecto ya importando las directivas, y la copia se borra al terminar. Así, otra recarga o un `router up` en esos segundos nunca cargan la versión rota. La validación (`Router::validate()`) usa un contenedor de Caddy desechable con la misma imagen fijada, así que no depende de que el router esté corriendo. Necesita Docker.

Aplicar se niega mientras el compose del proyecto no se pueda leer: el sitio se reescribe con o sin su `import`, y sin compose no se sabe a qué servicio apunta.

La app marca el archivo como **pendiente** cuando la fuente difiere de la copia aplicada, sin contar comentarios ni líneas en blanco. La plantilla sin tocar cuenta como vacía. Los visores de la app muestran ambos archivos como texto plano.

Para cambiar la configuración de Compose en lugar de la de Caddy, el equivalente es el [override personalizado](compose.md#override-personalizado).
