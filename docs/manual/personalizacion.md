# Personalización

Cómo ajustar lo que Dockyard hace con un [proyecto](../glosario.md#proyecto) más allá de los botones de la app: las etiquetas en tu compose, tu propio override de Compose, tus directivas de Caddy y el compose que genera Dockyard. Es para quien necesita algo que la interfaz no cubre, o quiere dejar la configuración escrita para todo el equipo.

| Quieres cambiar | Dónde |
|---|---|
| Qué servicio recibe el dominio, subdominios, servidores de Vite, compartido con el equipo | [Etiquetas `dockyard.*`](#etiquetas-dockyard), en tu compose |
| Servicios extra o cambiar los de la plantilla, compartido con el equipo | [Override del proyecto](#override-del-proyecto), `compose.dockyard.yml` en tu carpeta |
| Variables, volúmenes o servicios extra, solo en tu Mac | [Override personalizado](#override-personalizado), `~/.dockyard/custom/<slug>.yml` |
| Cabeceras, compresión, autenticación, rutas del sitio | [Directivas de Caddy](#directivas-de-caddy), `~/.dockyard/custom/<slug>.caddy` |
| Dirección propia, contraseña u otras opciones del túnel al compartir el proyecto | [Ajustes del túnel](#ajustes-del-túnel), `~/.dockyard/custom/<slug>.ngrok.yml` o `<slug>.cloudflared.yml` |
| El compose de un proyecto que no tenía | [El compose generado](#el-compose-generado), en la pestaña Compose |
| La imagen o la configuración de los complementos, del router o de las miniaturas, en todo Dockyard | [Las definiciones de los contenedores](#las-definiciones-de-los-contenedores), en `~/.dockyard/stubs` |

Lo más habitual (servicio web, subdominios, puertos) se hace sin tocar archivos, desde la pestaña Servicios: ver [Proyectos](proyectos.md).

## Etiquetas `dockyard.*`

Las [etiquetas `dockyard.*`](../glosario.md#etiquetas-dockyard) son etiquetas de Compose (`labels:`) que le dicen a Dockyard cómo enrutar un [servicio](../glosario.md#servicio). No hacen falta: sin ellas Dockyard adivina, y todo se puede elegir en la app. Sirven para dejar la configuración escrita en el compose, de modo que la tenga cualquiera que clone el proyecto.

| Etiqueta | Qué hace |
|---|---|
| `dockyard.service: "true"` | Este es el servicio web: recibe `<proyecto>.localhost`. |
| `dockyard.port: "8000"` | El puerto del servicio dentro del contenedor, de 1 a 65535. |
| `dockyard.host: vite` | Le da su propio [subdominio](../glosario.md#subdominio-extra): `vite.<proyecto>.localhost`. Una sola palabra de letras, dígitos y guiones. |
| `dockyard.vite: "true"` | El servicio es un servidor de desarrollo de [Vite](../glosario.md#vite): recibe el certificado del sitio y la [miniatura](../glosario.md#miniatura) llega a él, así que sale con sus estilos. |

```yaml
services:
  app:
    labels:
      dockyard.service: "true"   # recibe el dominio
      dockyard.port: "8080"      # puerto del contenedor
  vite:
    labels:
      dockyard.host: vite        # vite.<proyecto>.localhost
      dockyard.vite: "true"      # servidor de Vite
```

**Quién gana.** Lo que eliges en la app (o con `dockyard service set`) gana a las etiquetas, y las etiquetas a lo que detecta Dockyard. En la pestaña Servicios, la columna «Origen» dice cuál manda en cada servicio: «Tuyo», «Etiqueta» o «Detectado». Las etiquetas de un servicio que configuraste en la app se ignoran hasta que pulsas «Volver a lo del compose».

**Cuándo se leen.** `dockyard.service` y `dockyard.port` deciden el servicio web al registrar el proyecto; en uno ya registrado, cámbialo en la pestaña Servicios. Los subdominios y los servidores de Vite se vuelven a leer cada vez que el proyecto se inicia.

**Si algo está mal**, la pestaña Compose lo dice:

- Un `dockyard.port` fuera de 1–65535 es un error: el proyecto no se puede registrar ni iniciar.
- Un nombre de servicio con caracteres que no sean letras, dígitos, puntos, guiones bajos o guiones, o que empiece por `-`, es un error: el proyecto no se puede registrar ni iniciar.
- Un `dockyard.host` inválido, repetido o en un servicio sin puerto es una recomendación: ese subdominio no se enruta. Si dos servicios piden el mismo, solo se enruta el primero.
- Si Dockyard no sabe el puerto del servicio web, recomienda poner `dockyard.port` o elegirlo en la app.

Cómo funciona por dentro: [arquitectura/compose.md](../arquitectura/compose.md).

## Override del proyecto

El [override del proyecto](../glosario.md#override-del-proyecto) es un `compose.dockyard.yml` en la carpeta del proyecto que Dockyard fusiona encima de su compose: el generado o el tuyo. Sirve para añadir un servicio que no existe como [complemento](../glosario.md#complemento) (Meilisearch, Soketi…) o cambiar uno de la plantilla sin escribir el compose entero. Va en tu repositorio, así que lo tiene todo el equipo.

```yaml
services:
  # Un servicio nuevo, en la red del proyecto y en la compartida.
  meilisearch:
    image: getmeili/meilisearch:v1.12
    volumes:
      - meili:/meili_data
    networks:
      - default    # ve a app, queue…
      - dockyard   # ve a los complementos
    labels:
      dockyard.host: search   # search.<proyecto>.localhost
  # Cambia un servicio de la plantilla.
  app:
    environment:
      SCOUT_DRIVER: meilisearch
      MEILISEARCH_HOST: http://meilisearch:7700
  # Quita uno.
  scheduler: !reset null

volumes:
  meili:
```

Lo que conviene saber:

- **Vale con cualquier compose.** Si la carpeta no tiene compose, se aplica encima del que genera Dockyard; si lo tiene, encima del suyo. Una carpeta Laravel, WordPress o Vite con solo este archivo se agrega con compose generado.
- **Se fusiona como cualquier archivo de Compose:** los mapas se juntan clave a clave, las listas se suman y los valores sueltos se reemplazan. `!override` sustituye una lista o un mapa, y `!reset` lo quita: `scheduler: !reset null` quita el servicio, y `build: !reset null` con un `image:` cambia la imagen que construía la plantilla.
- **La red.** Un servicio nuevo ya ve a los del proyecto por su nombre (`app`, `queue`…). Para llegar a los complementos, únelo a `dockyard` y a `default`, como en el ejemplo: sin `default` deja de ver a los del proyecto. Los composes generados ya declaran la red `dockyard`; con tu propio compose, declárala en él con `name: dockyard` y `external: true`.
- **Dockyard lo lee.** Sus servicios salen en la pestaña Servicios, pueden recibir subdominio con `dockyard.host` y se les liberan los puertos del [router](../glosario.md#router), como a los del compose (salvo los del perfil `tools`, que son [herramientas](#herramientas-del-proyecto)).
- **Reinicia el proyecto** para aplicarlo. Si el YAML no es válido, el proyecto no se registra ni se inicia, y el error nombra el archivo.
- **Con compose generado, sus volúmenes son de Dockyard:** se borran al quitar el proyecto, como los del compose generado.
- Las rutas relativas parten de la carpeta del proyecto.
- También vale con los nombres `compose.dockyard.yaml`, `docker-compose.dockyard.yml` o `docker-compose.dockyard.yaml`; se usa el primero que exista.

### Herramientas del proyecto

Un servicio con el perfil `tools` es una [herramienta de utilidad](../glosario.md#herramienta-de-utilidad) del proyecto: `dockyard up` no lo inicia, y `dockyard tool <servicio>` lo ejecuta en un contenedor que se borra al terminar.

```yaml
services:
  pint:
    image: serversideup/php:8.4.28-cli
    profiles: ["tools"]
    volumes:
      - ./:/app
    working_dir: /app
    entrypoint: ["vendor/bin/pint"]
```

```bash
dockyard tool pint --test    # vendor/bin/pint --test
dockyard tool                # las del proyecto y las del catálogo
```

- **El nombre es el del servicio.** Si coincide con uno del catálogo (`composer`, `node`, `npm`, `npx`), gana el del proyecto.
- **El perfil `tools` es de Dockyard.** Todo servicio con ese perfil se trata como herramienta: no lo uses para otra cosa. Y no lo actives por defecto (`COMPOSE_PROFILES=tools` en el `.env` del proyecto): `dockyard up` iniciaría entonces las herramientas como servicios.
- **Dónde.** En el compose del proyecto, en `compose.dockyard.yml` para compartirla con el equipo, o en tu [override personalizado](#override-personalizado) si es solo tuya.
- **Lo defines tú:** la imagen (con versión exacta), los montajes y la carpeta de trabajo. Dockyard no detecta versiones ni monta la carpeta por ti, a diferencia de las del catálogo.
- **El usuario.** Corre con tu usuario, salvo que el servicio tenga `user:`.
- **La red.** Ve a los servicios del proyecto por su nombre; para los complementos, únela a `dockyard` y a `default`, como cualquier servicio.
- **No sale en la pestaña Servicios** ni recibe dominio: no se inicia con el proyecto.
- Si el compose no es válido, `dockyard tool` avisa y ofrece solo el catálogo.

Cómo funciona por dentro: [arquitectura/compose.md](../arquitectura/compose.md#override-del-proyecto) y [arquitectura/cli.md](../arquitectura/cli.md#herramientas).

## Override personalizado

El [override personalizado](../glosario.md#override-personalizado) es un archivo de Compose tuyo que Dockyard aplica encima de todo lo demás. Sirve para lo que no quieres meter en el compose del proyecto: una variable solo para tu Mac, un volumen extra, un servicio más.

Vive en `~/.dockyard/custom/<slug>.yml`. Para crearlo, en la pestaña Compose, tarjeta «Override personalizado», pulsa «Abrir en el editor»: Dockyard lo crea la primera vez con una plantilla comentada y lo abre en tu editor. Después nunca lo vuelve a escribir.

![Pestaña Compose de shop: la validación, el override que genera Dockyard y el override personalizado.](../imagenes/project-compose.png)

1. **De dónde sale el compose.** Aquí, `~/Code/shop/compose.yaml`.
2. **«Override personalizado».** Su estado («Activo») y «Abrir en el editor».
3. **La validación.** «Archivo de Compose», «Red compartida dockyard» y «Override personalizado», cada uno con su estado.

```yaml
services:
  app:
    environment:
      MAIL_HOST: mailpit
    volumes:
      - ./storage/custom:/var/www/custom
```

Compose junta los archivos en este orden, y el último gana:

1. El compose del proyecto, con sus propios overrides (o el compose generado).
2. El override del proyecto, si la carpeta lo tiene.
3. El [override](../glosario.md#override) de Dockyard.
4. Tu override personalizado.

Lo que conviene saber:

- **Reinicia el proyecto** para aplicarlo.
- **Solo cuenta si tiene contenido.** Mientras solo tenga comentarios, como la plantilla, se ignora. La tarjeta lo dice con su etiqueta: «Sin crear», «Sin cambios», «Activo» o «Error de YAML».
- **Si el YAML no es válido, el proyecto no se inicia**, y la validación de la pestaña Compose muestra el error. Detener el proyecto funciona igual, aunque esté roto.
- Las rutas relativas parten de la carpeta del proyecto.
- Puedes usar `!override` para sustituir una lista o un mapa en vez de sumarlo, y `!reset` para quitarlo.
- No publiques los puertos del [router](../glosario.md#router) (80 y 443, o los que pusiste en Ajustes).
- Dockyard no lo lee: el servicio web, los puertos y lo que muestran las pestañas salen del compose del proyecto, no de aquí. Si necesitas que lo lea, usa el [override del proyecto](#override-del-proyecto).
- Sigue al proyecto si le cambias el dominio, y se borra al quitarlo.

## Directivas de Caddy

Las [directivas personalizadas](../glosario.md#directivas-personalizadas) cambian cómo [Caddy](../glosario.md#caddy), el servidor del router, sirve el sitio del proyecto: cabeceras, compresión, límites, autenticación, rutas hacia otro contenedor.

Viven en `~/.dockyard/custom/<slug>.caddy`. Para crearlas, en la pestaña Caddy, tarjeta «Configuración personalizada», pulsa «Abrir en el editor»: Dockyard crea el archivo la primera vez con una plantilla comentada y ejemplos. Después nunca lo vuelve a escribir.

```caddyfile
header X-Frame-Options DENY
encode zstd gzip
request_body {
	max_size 100MB
}
basic_auth {
	admin <hash de: docker exec dockyard-caddy caddy hash-password>
}
```

Se añaden a cada bloque del sitio (el dominio del proyecto y sus subdominios), antes de que Caddy pase la petición al contenedor.

**Aplicarlas.** Guardar el archivo no cambia nada todavía: la tarjeta pasa a «Cambios sin aplicar». Pulsa «Aplicar» en la pestaña Caddy, o ejecuta `dockyard apply` en la carpeta del proyecto. Dockyard las valida con Caddy antes de cargarlas:

- Si Caddy las acepta, las carga y la tarjeta pasa a «Aplicada».
- Si las rechaza, la pestaña Actividad muestra el error y sigue activa la última versión que funcionó. El sitio no se cae.

![Pestaña Caddy de shop: el sitio que genera Dockyard y unas directivas propias pendientes de aplicar.](../imagenes/project-routing.png)

1. **El sitio que genera Dockyard.** En «Configuración de Caddy»; la línea `reverse_proxy` lleva las peticiones al contenedor.
2. **Tus directivas.** El contenido de «Configuración personalizada».
3. **«Aplicar».** Se puede pulsar mientras la tarjeta dice «Cambios sin aplicar».

Lo que conviene saber:

- Validar necesita Docker. «Aplicar» solo se puede pulsar cuando hay cambios sin aplicar y Docker responde.
- No se aplican mientras el compose del proyecto no se pueda leer.
- Los comentarios y las líneas en blanco no cuentan como cambios. Un archivo solo con comentarios no añade nada («Sin directivas»).
- Siguen al proyecto si le cambias el dominio, y se borran al quitarlo.

Para cambiar la configuración de los contenedores en vez de la del sitio, usa el [override personalizado](#override-personalizado).

Cómo funciona por dentro: [arquitectura/router.md](../arquitectura/router.md).

## El compose generado

Si agregas una carpeta Laravel, WordPress o Vite sin compose, Dockyard genera uno: el [compose generado](../glosario.md#compose-generado). Vive en `~/.dockyard/composes/<slug>.yml` y se ejecuta con la carpeta del proyecto como directorio, así que las rutas relativas apuntan a tu proyecto. Tu carpeta no se toca.

| Proyecto | Qué levanta |
|---|---|
| Laravel | PHP con nginx (`serversideup/php`, sobre Alpine), con `public/` como raíz y las extensiones `intl`, `gd` e `imagick`. También un servicio `queue`, que ejecuta los jobs de la cola (Horizon si el proyecto lo usa), y un servicio `scheduler`, que lanza las tareas programadas. Si tiene `vite.config.*`, también un servicio `vite` con Node. |
| WordPress | La imagen oficial de WordPress con Apache. Sus variables apuntan a un [complemento](../glosario.md#complemento) `mysql` con credenciales de ejemplo: crea un complemento MySQL o MariaDB y copia allí sus credenciales (ver [Complementos](complementos.md#conectar-un-proyecto)). |
| Vite | Node con el gestor de paquetes del proyecto (npm, pnpm o yarn), que instala las dependencias y arranca `dev`. |

- **Imágenes de la versión del proyecto.** La imagen de PHP o de Node es la de la serie que pide el proyecto (`require.php` de `composer.json`, o la que necesitan los paquetes de `composer.lock` si es más nueva; `.nvmrc`, `.node-version` o `engines.node`), si es una de las que aún reciben correcciones. Si no la pide, o pide una más antigua, recibe la predeterminada; cámbiala a mano si hace falta. En un Laravel con Vite, el servicio `vite` que no pide una versión de Node recibe la de su versión de Laravel: Node 24 para Laravel 13 y Node 22 para las anteriores.
- **`node_modules` vive en un volumen**, no en tu carpeta: los binarios de Linux no sirven en macOS. Sobrevive a detener el proyecto, así que no se reinstala todo en cada arranque.
- **Node corre con tu usuario**, no como `root`, para que `dockyard npm` y `dockyard composer` puedan escribir con el proyecto en marcha. Dockyard lo hace desde su override mientras no cambies la orden (`command`) del servicio. Si la cambias, corre como `root`: añádele `user: "<uid>:<gid>"` con lo que dan `id -u` e `id -g` en tu Mac, salvo que tu orden necesite `root`.
- **La recarga en caliente con Colima.** Colima no avisa a los contenedores de lo que editas en el Mac, así que Dockyard hace que Vite revise los archivos cada 300 ms (`CHOKIDAR_USEPOLLING` y `CHOKIDAR_INTERVAL`), a cambio de CPU: medio núcleo en un Laravel recién creado, casi todo por `vendor/`. Añade `'**/vendor/**'` a `server.watch.ignored` en tu `vite.config` y se queda en un 1 %. No lo hace si tu `vite.config` ya dice `usePolling`, si pones una de esas variables en el compose generado o si tu Colima tiene `mountInotify: true`. Para otro intervalo, pon las dos variables en el servicio.
- **Vite en Laravel** publica su puerto solo en el Mac, en el primero libre desde el 15173, para que varios proyectos con Vite convivan. Con HTTPS, sirve en `https://<proyecto>.localhost:<puerto>` con el certificado del sitio.
- **Más extensiones de PHP:** añádelas a la línea `RUN install-php-extensions` del compose y reconstruye con `dockyard compose up -d --build`. Los programas se instalan con `apk add --no-cache`, en la línea de `bash`.
- **Si necesitas Debian** (un programa que no está en Alpine, o un binario hecho para glibc), quita `-alpine` de la línea `FROM` y la línea de `apk`, y reconstruye. Ocupa más del doble. Los composes que Dockyard generó antes siguen en Debian: para que ocupen menos, haz el cambio contrario.
- **Las etiquetas ya vienen puestas:** el servicio web con `dockyard.service` y `dockyard.port`, y el de Vite con `dockyard.vite`.

**Editarlo.** En la pestaña Compose, tarjeta «Compose generado», edita el texto y pulsa «Guardar compose» («Descartar cambios» lo deja como estaba). Dockyard comprueba que es YAML válido, vuelve a registrar el proyecto con el servicio y el puerto que marcan sus etiquetas y te pide reiniciarlo para aplicarlo. Solo los composes generados se editan desde la app; el de una carpeta se edita en la carpeta.

**Sus datos son de Dockyard.** Al quitar un proyecto con compose generado se borran también sus volúmenes (ver [Quitar un proyecto](proyectos.md#quitar-un-proyecto)). Volver a agregar la carpeta conserva el compose generado, con lo que le hayas cambiado.

## Ajustes del túnel

Lo que un proyecto necesita de ngrok o de Cloudflare Tunnel cuando lo [compartes en internet](proyectos.md#compartir-en-internet), sin cambiarlo para los demás. Es opcional: sin estos archivos, compartir funciona igual.

Cada túnel tiene el suyo por proyecto: `~/.dockyard/custom/<slug>.ngrok.yml` y `~/.dockyard/custom/<slug>.cloudflared.yml`. Para crearlo, en el diálogo «Compartir…», con el túnel elegido, pulsa «Abrir en el editor»: Dockyard lo crea la primera vez con una plantilla comentada. Después nunca lo vuelve a escribir. También puedes crearlo tú.

El de ngrok usa el formato de su [archivo de configuración](https://ngrok.com/docs/agent/config/v3). Por ejemplo, una dirección de tu cuenta y una contraseña para entrar:

```yaml
endpoints:
  - url: https://example.ngrok.app
    traffic_policy:
      on_http_request:
        - actions:
            - type: basic-auth
              config:
                credentials:
                  - "usuario:contraseña"
```

Qué opciones puedes usar depende de tu plan de ngrok. Con `agent.authtoken`, el proyecto usa otra cuenta.

El de Cloudflare lleva las opciones de `cloudflared tunnel` sin los guiones, como `protocol: http2` para una red que bloquea QUIC.

- **Se aplican al compartir.** Si el proyecto ya está compartido, deja de compartirlo y vuelve a compartirlo.
- **Lo que decide Dockyard no se puede cambiar:** el nombre del endpoint, a dónde lleva y el log de ngrok; y en Cloudflare, `url` y `loglevel`. Si el archivo lo intenta o no es válido, Dockyard lo dice y no comparte nada.
- **Un solo endpoint por proyecto.** Todos sus servicios salen por esa dirección.
- **Cloudflare, sin dominio propio.** Dockyard solo abre túneles rápidos, sin cuenta: `tunnel`, `hostname` e `ingress` no se admiten. Para una dirección propia, usa ngrok.

## Las definiciones de los contenedores

No hace falta tocarlas para usar Dockyard. Son los [stubs](../glosario.md#stub) con los que crea sus contenedores, en `~/.dockyard/stubs`, por si quieres cambiar qué lleva una imagen o cómo corre un servicio:

| Archivos | Qué definen | Tu cambio se aplica |
|---|---|---|
| `addons/<tipo>.stub` | El compose de los [complementos](complementos.md) de ese tipo | Al reiniciar el complemento |
| `router/compose.stub` | El compose del router | Con `dockyard router up`, o al volver a abrir Dockyard |
| `router/snapshot.Dockerfile.stub` | La imagen que hace las miniaturas | En la siguiente miniatura, que antes construye la imagen |
| `compose/*.stub` | Los borradores para carpetas sin compose | En los proyectos que registres después; [los que ya tienes](#el-compose-generado) no cambian |

- **Los marcadores.** Dockyard rellena lo que va entre llaves, como `{{ password }}`. En los complementos y en el compose del router tienen que seguir todos, salvo los de la imagen (`{{ image }}`, `{{ caddy_image }}`): cámbialos por otra imagen si quieres. No pongas comillas alrededor de un marcador que no las tenga: su valor ya las trae si las necesita.
- **Las actualizaciones.** Una versión nueva de Dockyard actualiza los que no has tocado y respeta los que editaste, que ya no reciben sus cambios: siguen también con la imagen que tenían, aunque la nueva ocupe menos. `dockyard doctor` dice cuáles son.
- **Volver al original.** Borra el archivo: Dockyard usa el suyo y lo vuelve a dejar ahí.
- **Si algo está mal** (un marcador que falta, un YAML que no es válido), lo que use ese archivo no arranca y el error dice cuál es. Lo que ya estaba en marcha sigue igual.

## Lo que no se edita a mano

Dockyard vuelve a escribir estos archivos cada vez que los necesita, así que cualquier cambio a mano se pierde:

| Archivos | Qué son |
|---|---|
| `~/.dockyard/router/` | La configuración del router: su compose, el `Caddyfile`, un sitio por proyecto en `sites/`, los certificados en `certs/`, las páginas de error y las miniaturas. |
| `~/.dockyard/overrides/` | El override de Dockyard de cada proyecto, que lo conecta a la [red compartida](../glosario.md#red-compartida) y libera los puertos del router. |

Puedes leerlos: la pestaña Compose muestra el override («Override de Dockyard») y la pestaña Caddy, el sitio («Configuración de Caddy»). Para cambiar algo, usa lo de esta página: tus archivos de `~/.dockyard/custom/`, el compose generado y los stubs que edites son los únicos que Dockyard nunca pisa. Qué más hay en la carpeta de datos está en [Datos y respaldo](datos-y-respaldo.md).
