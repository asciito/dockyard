# Compose: lectura, override y compose generado

Cómo Dockyard lee el compose de un [proyecto](../glosario.md#proyecto) sin modificarlo, qué añade encima con su [override](../glosario.md#override), cómo genera un [compose generado](../glosario.md#compose-generado) para las carpetas que no tienen y cómo se suman las personalizaciones del usuario. Sirve a quien toca esa parte del código y a quien quiere saber por qué su proyecto arranca con cierta configuración.

Lo que ve y puede cambiar quien usa la app está en el manual: [personalización](../manual/personalizacion.md).

**Regla de base:** el archivo del proyecto nunca se modifica. Todo lo que Dockyard necesita va en archivos propios que se pasan a Compose con `-f`.

## Qué archivos se pasan a Compose

```mermaid
flowchart LR
    P["1. Compose del proyecto, con sus overrides<br>(o el generado)"] --> PO["2. Override del proyecto<br>compose.dockyard.yml<br>(solo si existe)"]
    PO --> O["3. Override de Dockyard<br>overrides/#lt;slug#gt;.yml"]
    O --> C["4. Override personalizado<br>custom/#lt;slug#gt;.yml<br>(solo si tiene contenido)"]
    C --> R["docker compose -p #lt;proyecto de Compose#gt;<br>--project-directory #lt;carpeta#gt;"]
```

Compose fusiona los archivos en ese orden, así que el último gana. `--project-directory` hace que las rutas relativas apunten a la carpeta del proyecto, también en un compose generado que vive en `~/.dockyard`. El [proyecto de Compose](../glosario.md#proyecto-de-compose) se explica en [proyectos.md](proyectos.md#el-proyecto-de-compose).

Los archivos del proyecto son los que Compose cargaría por su cuenta en la carpeta: los que lista `COMPOSE_FILE` en su `.env` (separados por `COMPOSE_PATH_SEPARATOR`, `:` si no se da) o, si no hay, el primero que exista de `compose.yaml`, `compose.yml`, `docker-compose.yml` y `docker-compose.yaml`, seguido del primero de `compose.override.yml`, `compose.override.yaml`, `docker-compose.override.yml` y `docker-compose.override.yaml`. Al recibir `-f`, Compose deja de buscarlos, así que Dockyard repite esa búsqueda: [`ComposeFiles`](../../app/Dockyard/Compose/ComposeFiles.php) encuentra los archivos (`locate()` el principal, `locateAll()` todos) y lee las variables del `.env` de la carpeta (`variables()`), las que se sustituyen en el compose. Un compose generado es un solo archivo. Encima de cualquiera de los dos va el [override del proyecto](../glosario.md#override-del-proyecto), si la carpeta lo tiene ([Override del proyecto](#override-del-proyecto)).

`ProjectCompose::composeFiles()` arma la lista; solo entran los archivos que existen. Al detener (`stop()`), `ProjectRunner::takeDown()` no pasa ningún archivo ni la carpeta: baja el proyecto solo por el nombre de su [proyecto de Compose](../glosario.md#proyecto-de-compose), porque Docker encuentra sus contenedores por la etiqueta. Compose se ejecuta entonces desde `/var/empty`, una carpeta siempre vacía en macOS, y sin `COMPOSE_FILE`, `COMPOSE_PATH_SEPARATOR`, `COMPOSE_ENV_FILES` ni `COMPOSE_PROFILES` en el entorno: sin archivos, buscaría un compose y un `.env` en la carpeta desde la que se lanza y en todas las superiores (`Docker::compose()`). Así, un compose roto, un [override personalizado](../glosario.md#override-personalizado) roto o una carpeta movida nunca impiden detenerlo; quitar el proyecto (`unlink()`) baja por el mismo camino. Arrancar, en cambio, se niega si la carpeta ya no existe.

## Leer el compose

Tres piezas se reparten la lectura. [`ProjectCompose`](../../app/Dockyard/Projects/ProjectCompose.php) decide qué archivos del proyecto se leen (los de arriba, sin los de Dockyard) y de dónde sale el modelo: el [modelo resuelto](#el-modelo-resuelto) cuando lo hay y, si no, los archivos, que entrega al inspector. [`ComposeInspector`](../../app/Dockyard/Compose/ComposeInspector.php) lee esos archivos con [`ComposeFallbackReader`](../../app/Dockyard/Compose/ComposeFallbackReader.php), que lee el YAML y lo fusiona como Compose (con las etiquetas `!override` y `!reset`), y analiza el modelo, venga de donde venga; sin CLI o sin archivos que le den, los busca él con `ComposeFiles`. Devuelve un [`ComposeReport`](../../app/Dockyard/Compose/ComposeReport.php) con, por cada servicio: sus puertos en el contenedor (`expose` y `ports`), los puertos que publica en el equipo, sus redes, sus alias y sus [etiquetas](../glosario.md#etiquetas-dockyard) `dockyard.*`, y con el servicio web y el puerto que sugiere ([El servicio web y su puerto](#el-servicio-web-y-su-puerto)).

Ese informe es solo lo que dice el compose. `ProjectCompose::inspect()` le aplica además, con `ProjectServices::configure()`, lo que el usuario guardó (ver [Configurar los servicios](#configurar-los-servicios)) y devuelve un informe configurado: `ComposeReport::withConfiguration()` pone los subdominios, los servidores de Vite, los avisos y los puertos del equipo que salen de ahí, y `assertConfigured()` impide usar uno sin configurar donde se necesita la elección del usuario.

| Problema | Efecto |
|---|---|
| No hay compose, el YAML no es válido, no es un mapeo, no hay servicios | **Error:** no se puede registrar ni iniciar. `InvalidComposeException` lleva la lista. |
| Una etiqueta `dockyard.port` fuera de 1–65535 | **Error.** |
| Un nombre de servicio fuera del patrón de Compose o que empieza por `-` | **Error.** |
| No se sabe el puerto del servicio web | **Aviso:** hay que poner `dockyard.port` o elegirlo a mano. |
| Una etiqueta `dockyard.host` inválida, repetida o sin puerto | **Aviso:** ese subdominio no se enruta. |
| Un servicio con `network_mode` que se enruta o es Vite | **Aviso:** no puede unirse a la red compartida, así que Caddy no lo alcanza. No se puede elegir como servicio web: registrar o cambiar el upstream a él falla. |

Cada entrada de `ports:` la lee [`PortMapping::parse()`](../../app/Dockyard/Compose/PortMapping.php), el único lector, que usan el inspector y el override. Entiende la forma corta (`8080:80`, `127.0.0.1:8080:80/tcp`, rangos como `8000-8001:80`) y la larga (`target`, `published`, `host_ip`). Antes de nada sustituye las variables con el `.env` del proyecto, como Compose, y con sus valores por defecto: `${FORWARD_DB_PORT:-3306}:3306` publica el 3306, no el rango 0–3306. Guarda también la dirección en la que se publica (`hostIp`, sin corchetes; `null` para todas), que el informe da como `host_ip`.

Un puerto solo cuenta si es un número de 1 a 65535; una variable sin valor por defecto o un valor raro se ignora.

### El modelo resuelto

Con el CLI de Docker, Dockyard lee el compose como lo lee Compose: [`ComposeResolver`](../../app/Dockyard/Compose/ComposeResolver.php) ejecuta `docker compose config --format json` con los mismos `-f`, `-p` y `--project-directory` con que se arranca, y el inspector lee el [modelo resuelto](../glosario.md#modelo-resuelto) que devuelve: los archivos fusionados, con `include`, `extends`, los perfiles y las variables del `.env` ya aplicados.

- **Se guarda** en `projects.compose_model` solo la parte que Dockyard lee (por servicio: la imagen, si se construye o tiene `entrypoint`, `user`, la orden solo si es la de una plantilla, `ports`, `expose`, los nombres de sus redes sin sus ajustes, `network_mode`, los volúmenes y solo las etiquetas `dockyard.*`; y el nombre de cada red y si cada volumen es externo; nunca el `environment`, que lleva secretos), con una huella del contenido de los archivos y del `.env` (`xxh128`). Mientras la huella no cambia se usa lo guardado y no se lanza ningún proceso, tampoco al pintar la app. Al sincronizar (`sync`), al volver a registrar y al arrancar el proyecto se pide otra vez: la huella no cubre los archivos de `include:`, `extends:` ni `env_file:`.
- **Respaldo.** Si `docker compose config` falla (falta una variable obligatoria, un archivo incluido no existe), [`ComposeFallbackReader`](../../app/Dockyard/Compose/ComposeFallbackReader.php) lee el YAML de los archivos fusionados como Compose: mapeos de forma recursiva, listas unidas sin repetir y valores sueltos reemplazados. La pestaña Compose lo dice («Lectura aproximada», con el error de Compose), y el error se guarda con la huella para no repetir el proceso. Sin el CLI de Docker se usa el mismo respaldo, sin aviso.
- Lo que no se puede leer bien sin Compose (variables sin valor por defecto, `include`, perfiles) es justo lo que el respaldo aproxima; con Compose, lo que ve la app es lo que arranca.

### Las etiquetas `dockyard.*`

Son opcionales: sin ellas Dockyard adivina. Qué hace cada una y cómo se escribe está en el [manual](../manual/personalizacion.md#etiquetas-dockyard). El inspector las lee en el `ComposeReport` y cuentan como origen `label`: lo que el usuario elige en la app o con `dockyard service set` gana sobre ellas ([Configurar los servicios](#configurar-los-servicios)).

**No ganan a un servicio web ya guardado.** `dockyard.service` y `dockyard.port` solo deciden el servicio web cuando el proyecto no tiene uno: al volver a registrarlo, `Upstream::defaultService()` conserva el servicio web anterior mientras siga en el compose, y su puerto si el servicio no cambia (ver [proyectos.md](proyectos.md#el-servicio-web-y-el-puerto)). Así, cambiar `dockyard.service` en un proyecto registrado no mueve su dominio; se cambia en la pestaña Servicios o con `dockyard service set`. La excepción es guardar un compose generado, que vuelve a registrar el proyecto pasando el servicio y el puerto de sus etiquetas (ver [Compose generado](#compose-generado)). `dockyard.host` y `dockyard.vite` sí se vuelven a leer cada vez que se publica el proyecto (ver [proyectos.md](proyectos.md#qué-se-guarda)).

### El servicio web y su puerto

```mermaid
flowchart TD
  subgraph Servicio
    A{¿Algún servicio con<br>dockyard.service?} -- Sí --> W[Ese servicio]
    A -- No --> B[Se apartan los servicios<br>con dockyard.host]
    B --> C{¿Alguno se llama web, app, nginx,<br>caddy, apache, httpd, server,<br>frontend, laravel.test, php o api?}
    C -- Sí --> W2[El primero de esa lista]
    C -- No --> D{¿Alguno declara puertos?}
    D -- Sí --> W3[El primero con puertos]
    D -- No --> W4[El primer servicio]
  end
  subgraph Puerto
    P1{¿Tiene dockyard.port?} -- Sí --> PP[Ese puerto]
    P1 -- No --> P2{¿Declara 80, 8080,<br>8000 o 3000?}
    P2 -- Sí --> PC[El primero de esos,<br>en ese orden]
    P2 -- No --> P3{¿Declara algún puerto?}
    P3 -- Sí --> PF[El primero]
    P3 -- No --> PS[El puerto típico<br>del framework detectado]
  end
```

El puerto sale de una sola regla, `ComposeReport::portOf()`, que usa el inspector (el puerto sugerido y el de cada subdominio `dockyard.host`) y, mediante `declaredPort()`, el puerto de un servicio concreto cuando nada más lo eligió (el predeterminado de cada servicio al configurar). Un servicio con `network_mode` no se sugiere salvo que todos lo tengan. Es una sugerencia: al registrar, lo que se pasa o lo que ya estaba guardado gana (ver [proyectos.md](proyectos.md#el-servicio-web-y-el-puerto)). El usuario puede elegir otro desde la app, sin etiquetas ([Configurar los servicios](#configurar-los-servicios)).

### Subdominios extra

Un servicio con `dockyard.host: <etiqueta>` (que no sea el web) se sirve en `<etiqueta>.<slug>.localhost`. La etiqueta tiene que ser una sola palabra DNS (letras, dígitos y guiones) y el puerto sale igual que el del servicio web, sin el respaldo del framework. Si dos servicios piden la misma etiqueta, solo se enruta el primero.

## Configurar los servicios

Cada servicio del compose tiene una fila en `project_services` con su configuración y de dónde sale (`source`). Cada origen gana al siguiente:

1. **El usuario** (`user`), desde la pestaña Servicios del proyecto o con `dockyard service set`.
2. **Las etiquetas** `dockyard.*` del compose (`label`).
3. **La detección** de Dockyard (`detected`).

[`ProjectServices`](../../app/Dockyard/Projects/ProjectServices.php) mantiene las filas al día con el compose (`remember()`, que nunca pisa una elección del usuario) y las convierte en el enrutado que escribe Dockyard (`configure()`): los subdominios, los servidores de Vite y los puertos del equipo. Lo de las etiquetas de un servicio que el usuario configuró se ignora; si una etiqueta pide un subdominio que ya usa una elección del usuario, no se enruta y se avisa.

Lo que el usuario puede elegir de un servicio (servicio web, subdominio, puerto y Vite) está en el manual: [Qué servicio recibe el dominio](../manual/proyectos.md#qué-servicio-recibe-el-dominio) y [Dar subdominio a otro servicio](../manual/proyectos.md#dar-subdominio-a-otro-servicio).

- **Se valida antes de guardar**, en la petición (`Dockyard::assertCanConfigureService()`): el servicio está en el compose, el subdominio es válido y libre, el puerto está entre 1 y 65535, y un servicio con `network_mode` no se enruta. Guardar corre en segundo plano como operación del proyecto (`dockyard:service set`), porque vuelve a publicarlo y recarga Caddy.
- **«Volver a lo del compose»** (`dockyard service reset`) olvida la elección: decide otra vez el compose. Si era el servicio web, el dominio vuelve al que sugiere el compose. Un servicio detenido a mano sigue contando como tal.
- **Un servicio configurado que desaparece del compose** se conserva con un aviso, por si vuelve; «Olvidar» lo borra.
- Los avisos de la configuración (no los del compose) encienden el `state-dot` de la pestaña Servicios.

### Puertos del equipo

Dos proyectos que publican el mismo puerto del equipo no pueden correr a la vez: Docker no arranca el segundo. Cómo lo ve y lo resuelve el usuario está en el [manual](../manual/proyectos.md#dos-proyectos-con-el-mismo-puerto). [`HostPorts`](../../app/Dockyard/Projects/HostPorts.php) busca esos choques entre el proyecto y los demás proyectos registrados y los complementos. Compara los puertos que se publican de verdad: sin los del router, que el override libera, y con lo que eligió el usuario. Un puerto que ocupa otro programa del equipo no entra: solo cuenta lo que Dockyard registra.

- **Por cada choque propone** el primer puerto desde el siguiente que no publique ningún proyecto ni complemento y en el que no escuche nada del equipo (`Host::portInUse()`).
- **Mover el puerto o dejar de publicarlo** se guarda por servicio en `project_services.published_ports` (`{"3306": 3307}`, o `null` para no publicarlo), en la petición y sin operación: no cambia nada en marcha hasta que el proyecto se inicia y Dockyard escribe el override.
- **Iniciar falla antes de tocar Docker** si un proyecto o complemento que está en marcha publica uno de sus puertos, con el puerto y la orden que lo resuelve (`ProjectRunner::start()`).

## El override de Dockyard

[`ComposeOverride`](../../app/Dockyard/Compose/ComposeOverride.php) genera `~/.dockyard/overrides/<slug>.yml` cada vez que se publica el proyecto: al registrarlo, al actualizarlo, al iniciarlo y al cambiar su HTTPS. Se sobrescribe siempre: no se edita a mano. Hace lo siguiente:

1. **Conecta a la [red compartida](../glosario.md#red-compartida)** con un alias:
   - el servicio web, con el [slug](../glosario.md#slug) (`shop`);
   - cada servicio con `dockyard.host`, con `<slug>-<etiqueta>` (`shop-vite`), también si es el servicio web: entonces lleva los dos alias y Caddy usa el segundo;
   - cada servicio con `dockyard.vite`, con `<slug>-<servicio>`.

   Un alias de esos dos últimos que pasaría de 63 caracteres, el máximo de una etiqueta DNS, se recorta y termina con un hash de 8 caracteres ([`NetworkAlias`](../../app/Dockyard/Compose/NetworkAlias.php)): Caddy no resolvería el largo. El alias es interno; el subdominio no cambia.

   [Caddy](../glosario.md#caddy) siempre llega por esos alias, así que no depende de cómo se llamen los contenedores. La red se declara `external: true`. Si el proyecto ya declaraba la red `dockyard` con otra clave, se usa esa clave. Un servicio con `network_mode` no se conecta: Compose no deja darle redes.
2. **Mantiene la red del proyecto.** Si el servicio no declaraba redes o tiene `default` entre ellas (el modelo resuelto la lista siempre así), se le añade también `default`: al darle solo la red compartida, Compose lo sacaría de la red del proyecto y dejaría de ver a su base de datos.
3. **Libera los puertos del [router](../glosario.md#router).** Si un servicio publica en el equipo el puerto HTTP o HTTPS del router (los de [Ajustes](../manual/ajustes.md#preferencias)), el override reescribe su lista de `ports` sin ellos con `!override`, o la vacía con `!reset []` si no queda ninguno. Sin esto el proyecto no arrancaría: el puerto ya está ocupado. También aplica los [puertos del equipo](#puertos-del-equipo) que el usuario movió (la entrada se reescribe en forma larga con el puerto nuevo) o dejó de publicar (se quita).
4. **Da HTTPS a Vite.** Si el proyecto tiene HTTPS y su certificado existe, cada servicio `dockyard.vite` recibe el certificado y la llave del sitio (nunca la CA) en solo lectura, `VITE_DEV_SERVER_CERT` y `VITE_DEV_SERVER_KEY`, `APP_URL=https://<dominio>` y `extra_hosts: <dominio>:0.0.0.0`. Vite escucha en el host de `APP_URL`; apuntarlo a `0.0.0.0` lo hace escuchar en todas las interfaces, así que el puerto publicado le llega. `laravel-vite-plugin` escribe entonces `public/hot` con `https://<dominio>:<puerto>`, como hace Laravel Herd. Al activar o desactivar HTTPS se recrean los servicios Vite que estén corriendo, porque solo leen el certificado al arrancar.
5. **Dice a Laravel que el sitio tiene HTTPS.** El router termina el HTTPS y llega al contenedor por HTTP, así que Laravel escribiría sus enlaces y formularios con `http://`, y los navegadores avisan de ellos o los bloquean. Con HTTPS y su certificado, el servicio web de un proyecto Laravel recibe `HTTPS=on`, la variable con la que un servidor que sí termina el HTTPS se lo dice a PHP: no hace falta configurar `trustProxies`. No se pone si el compose ya la define. Solo la ve PHP si corre en el servicio web: con nginx y PHP-FPM en servicios distintos, el proyecto tiene que confiar en el proxy.
6. **Monta el perfil de shell en proyectos Laravel** (los que tienen archivo `artisan`): `~/.dockyard/shell/laravel.sh` en `/etc/profile.d/dockyard.sh`, en solo lectura, en cada servicio que monta la carpeta del proyecto con un [bind mount](../glosario.md#bind-mount). Su fuente es [resources/shell/laravel.sh](../../resources/shell/laravel.sh). Da la función `artisan`, que solo corre desde la carpeta que tiene el archivo `artisan`; en shells interactivas, `ls` y `grep` con color y, en bash, un prompt con color. Se escribe sobre el mismo archivo y no [de forma atómica](../glosario.md#escritura-atomica), porque un contenedor que monta un solo archivo seguiría viendo el viejo si se sustituye; tiene permisos `0644` para que lo lea el usuario del contenedor. Lo reciben los contenedores al recrearse (`dockyard up`).

7. **Ejecuta Node con tu usuario en un compose generado.** Las imágenes de Node arrancan como `root`. Dos cosas fallan entonces: el volumen `node_modules` queda de `root` y `dockyard npm install`, que corre con el `uid:gid` del Mac, no puede escribir en él (`EACCES`); y `dockyard composer install` falla mientras corre Vite (`touch(): Utime failed`), porque en las carpetas que comparte Colima (virtiofs) un archivo recién creado es, durante alrededor de un segundo, del primer usuario que lo mira, y Vite mira todos. Por eso el servicio recibe:
   - `user:` con el `uid:gid` de quien usa el Mac ([`HostUser`](../../app/Dockyard/Support/HostUser.php), el mismo de las [herramientas](cli.md#herramientas)) y `HOME=/tmp`, porque ese usuario no tiene carpeta propia en la imagen;
   - `depends_on` de `dockyard-node-modules`, un servicio que da el volumen a ese usuario con `chown` y termina. `user:` solo no basta: un volumen que ya existe seguiría siendo de `root`. Así se reparan también los proyectos anteriores, sin borrar nada, al iniciarlos. Su contenedor terminado no cuenta para el estado del proyecto (`ContainerListing::containers()`);
   - con pnpm o yarn, la misma orden con los enlaces de `corepack enable` en `/tmp`, porque los pone en una carpeta de `root`, y sin el `--` que llevaban los borradores anteriores antes de `--host`.

   Solo se hace donde se sabe que no rompe nada ([`NodeServices`](../../app/Dockyard/Compose/NodeServices.php)): el compose es generado, el servicio usa la imagen oficial `node`, monta el volumen `node_modules`, conserva la orden de la plantilla y no tiene `user`, `build` ni `entrypoint`, tampoco en el [override personalizado](#override-personalizado). Con otra orden (`apk add`, una instalación global) puede necesitar `root`, y se deja como está. PHP sigue como `www-data`: sus servicios no impiden instalar dependencias.
8. **Hace que Vite revise los archivos** si el motor no avisa a los contenedores de los que cambian en el Mac (`reportsFileChanges()`, ver [entorno-de-contenedores.md](entorno-de-contenedores.md#modo-externo)): sin ese aviso no recarga. Los servicios `dockyard.vite`, también los de un compose del usuario, y el de un proyecto Vite con compose generado reciben `CHOKIDAR_USEPOLLING=1` y `CHOKIDAR_INTERVAL=300`. Cada 300 ms y no cada 100, lo que hace por defecto, porque también revisa `vendor/`. Estas variables ganan a `vite.config`, por eso no se ponen si ese archivo menciona `usePolling` (`ComposeTemplate::setsPolling()`), ni si el compose ya define una de ellas.

Lo que el override no toca se queda como en el compose del proyecto. La pestaña Compose de la app muestra el override y qué puertos libera.

## Compose generado

Para una carpeta sin compose, `Dockyard::draftCompose()` prepara un borrador a partir del [stack](../glosario.md#stack) detectado (ver [proyectos.md](proyectos.md#detección-del-stack)). La app lo genera y registra el proyecto sin mostrarlo antes. Lo que ve el usuario (qué levanta cada plantilla, cómo se edita y se reconstruye) está en el [manual](../manual/personalizacion.md#el-compose-generado). `dockyard link` hace lo mismo sin preguntar ([cli.md](cli.md#órdenes)). Volver a registrar la carpeta conserva el compose generado, con lo que se le haya editado. Se guarda en `~/.dockyard/composes/<slug>.yml` y la carpeta del proyecto no se toca.

Solo hay borrador para Laravel, WordPress y Vite. Una carpeta sin compose que no es ninguno de los tres no se registra: `LinkPreview::$needsCompose` lo marca, el diálogo de agregar lo explica y deshabilita el botón, y `dockyard link` y `dockyard check` fallan con el mismo motivo. Con compose propio se registra como cualquier otra.

[`ComposeTemplate`](../../app/Dockyard/Compose/ComposeTemplate.php) elige una plantilla de [stubs/compose](../../stubs/compose), o la que el usuario editó en `~/.dockyard/stubs/compose` (ver [Los stubs publicados](persistencia.md#los-stubs-publicados)), que empieza con la cabecera común de `header.stub`. Un borrador ya guardado no cambia con su plantilla:

| Plantilla | Para |
|---|---|
| `wordpress` | WordPress |
| `php` | Laravel sin `vite.config.*`: `app`, `queue` y `scheduler` |
| `laravel` | Laravel con `vite.config.*`: lo mismo que `php`, más un servicio `vite` |
| `vite` | Vite, con `dev --host 0.0.0.0 --port 5173` (con npm, `dev -- --host …`: pnpm y Yarn 2 o posterior pasarían ese `--` a Vite, que entonces ignora sus opciones) |

Detalles que importan:

- **Imágenes fijas, de la versión del proyecto.** Cada imagen tiene versión exacta en `config('dockyard.compose_images')` (las [herramientas](cli.md#herramientas) eligen igual, con `PinnedImages`, y Composer usa las `-cli-alpine` de `config('dockyard.tool_images')`). PHP y Node tienen una imagen por serie, y el borrador usa la de la serie que pide el proyecto (`require.php` de `composer.json`, o la que necesitan los paquetes de `composer.lock` si es más nueva; `.nvmrc`, `.node-version` o `engines.node`). Composer fija los paquetes para el PHP con el que corre: unas dependencias instaladas con el PHP 8.5 del Mac pueden pedir 8.4.1 aunque `composer.json` diga `^8.3`, y con PHP 8.3 el sitio daría un error 500. Si no la pide o no está en la lista, usa la primera, la predeterminada. En un Laravel con Vite cada servicio recibe la suya: `app` la de PHP y `vite` la de Node. Si el proyecto no pide una versión de Node, `vite` recibe la de su versión de Laravel según `config('dockyard.laravel_node')`: la LTS de Node de cuando salió esa versión, con la que se hizo su lockfile (Laravel 13 → 24; 12 → 22; 11 y 10 pedían 20 y 18, que ya no se listan, así que reciben la predeterminada). Un Laravel más nuevo que la tabla recibe la de la fila más nueva, así que cada versión nueva de Laravel añade la suya. Solo se listan series que siguen recibiendo correcciones: un proyecto en PHP 8.1 o Node 20 recibe la predeterminada y se ajusta a mano si hace falta. Cambiar una versión solo afecta a los borradores nuevos: el compose guardado es del usuario.
- **`node_modules` en un volumen con nombre.** Las plantillas `vite` y `laravel` montan `node_modules` en el volumen `node_modules` del proyecto de Compose, no en la carpeta: sus binarios nativos son de Linux y no sirven en macOS. Al ser con nombre, sobrevive a `dockyard down` y no se reinstala todo en cada arranque; se borra al quitar el proyecto, como los demás volúmenes de un compose generado. El override hace que sea de tu usuario (punto 7 de [El override de Dockyard](#el-override-de-dockyard)).
- **Extensiones de PHP.** Las plantillas `php` y `laravel` construyen la imagen con `build.dockerfile_inline` y añaden `intl`, `gd` e `imagick` con `install-php-extensions`: el paso corre como `root` y la imagen vuelve después a `www-data`. Parten de la variante Alpine de `serversideup/php`, que la plantilla pide al añadir `-alpine` a la imagen de la configuración: con las extensiones ocupa unos 455 MB, frente a 1,08 GB en Debian. Alpine no trae `bash`, así que la plantilla lo instala: `dockyard shell` y los scripts que lo piden funcionan igual. Una plantilla editada antes, que pone `{{ php_image }}` a secas, sigue en Debian, donde valen sus líneas con `apt-get`. Los servicios `queue` y `scheduler` repiten ese `build` con un ancla de YAML (`&php`), así que cada servicio tiene su imagen (`<proyecto>-app`, `<proyecto>-queue`, `<proyecto>-scheduler`) con las mismas capas, y `dockyard up` solo las construye si faltan.
- **Vite en Laravel.** El servicio `vite` lleva `VITE_PORT` y `LARAVEL_SAIL=1`, que `laravel-vite-plugin` necesita para escuchar en todas las interfaces del contenedor, y publica su puerto en `127.0.0.1`: el primero libre desde el 15173 (`ComposeTemplate::VITE_PORT`) que no publique otro compose generado, para poder tener varios proyectos con Vite a la vez. Libre quiere decir que nada escucha en él ni en `127.0.0.1` ni en `[::1]` (`Host::portInUse()`). Empieza lejos del 5173, y de los siguientes que Vite prueba cuando ese está ocupado, porque un Vite del equipo que arranque después del proyecto no vería el puerto tomado y se quedaría con el `[::1]`, donde el navegador prueba primero (ver [dns.md](dns.md#ipv4-e-ipv6)); y por debajo de los puertos efímeros de macOS. Los composes ya generados conservan su puerto. `laravel-vite-plugin` escribe `public/hot` con `http://localhost:<puerto>`, o con el dominio y HTTPS si el proyecto lo tiene (punto 4 del override).
- **Colas y tareas programadas en Laravel.** Las plantillas `php` y `laravel` llevan un servicio `queue`, con `php artisan queue:listen` (o `php artisan horizon` si `composer.json` pide `laravel/horizon`), y un servicio `scheduler`, con `php artisan schedule:work`. Montan la carpeta del proyecto como `app`, así que leen el mismo código y el mismo `.env`. No se hablan con `app`: comparten el almacén de la cola, y son ellos quienes envían el correo o escriben en Redis, así que tienen que alcanzar los complementos. El override solo conecta a la [red compartida](../glosario.md#red-compartida) los servicios que Caddy enruta, por eso la plantilla los une a ella y a `default`. Todas las plantillas declaran la red (`networks.dockyard`, con el nombre de `config('dockyard.network')`), para que un servicio del [override del proyecto](#override-del-proyecto) pueda unirse a ella igual. Llevan `stop_signal: SIGTERM`, para que el worker termine el job en curso, y `healthcheck.disable`, porque la comprobación de la imagen pregunta a nginx, que ahí no corre.
- **Etiquetas.** Las plantillas ya marcan el servicio web y su puerto con `dockyard.service` y `dockyard.port`, y el servicio `vite` con `dockyard.vite`.

**Editar después.** Registrar lanza Compose, así que la pestaña Compose no lo espera: `Dockyard::writeCompose()` comprueba el compose nuevo en la petición y lo guarda, y `dockyard:link` vuelve a registrar el proyecto, como operación, con el servicio y el puerto que marquen sus etiquetas. Un compose que no es válido no se guarda: se queda el que había. Si es el registro el que lo rechaza, el compose nuevo ya está guardado y la operación dice por qué. Solo se editan los generados: el compose de una carpeta es del usuario.

**Quién es dueño de qué.** Con un compose generado, Dockyard es dueño de los contenedores y volúmenes: usa un proyecto de Compose propio (ver [proyectos.md](proyectos.md#el-proyecto-de-compose)) y al quitar el proyecto borra también sus volúmenes. Con el compose de la carpeta, los volúmenes con nombre son del usuario y nunca se borran. Para reconocerlos aunque el proyecto ya no esté, el override de un compose generado etiqueta sus volúmenes con nombre con `dev.dockyard.generated` (`ComposeOverride::GENERATED_VOLUME`; no los externos). Si se quita el proyecto sin detenerlo (`--keep-running`), sus volúmenes se quedan y pasan a ser [volúmenes sin dueño](../glosario.md#volumen-sin-dueno): Ajustes y `dockyard volumes` los listan y los borran cuando ningún proyecto registrado usa su proyecto de Compose. Un volumen sin la etiqueta nunca entra en esa lista.

**Los volúmenes anónimos se borran al detener.** Un `- /app/node_modules` sin nombre en el compose, o un `VOLUME` de la imagen que el compose no monta, crea un volumen anónimo por contenedor. `down` lo deja, y el contenedor que se cree después estrena otro, así que cada `down` + `up` dejaba uno huérfano: Docker solo lo marca como anónimo (`com.docker.volume.anonymous`), sin decir de qué proyecto era, y ya no se puede saber cuál borrar. Por eso todo lo que Dockyard detiene (proyectos, complementos, el router y el *teardown*) pasa por `Docker::composeDown()`: busca los contenedores por la etiqueta de su proyecto de Compose (`docker ps -a --filter label=com.docker.compose.project`), los detiene con `docker stop --timeout N`, los borra con `docker rm --force --volumes` (en `rm`, `--volumes` borra solo los anónimos) y termina con `down --remove-orphans`, que quita la red. Al buscarlos por la etiqueta y no por los archivos, caen también los de un servicio que ya no está en el compose o que solo está en la personalización del usuario. Lo que el volumen guardaba ya no lo veía ningún contenedor nuevo, así que no se pierde nada que se usara. Nombrarlos en el override para reutilizarlos se descartó: tras reconstruir la imagen, el volumen seguiría con las dependencias viejas.

## Override del proyecto

El [override del proyecto](../glosario.md#override-del-proyecto) es un `compose.dockyard.yml` en la carpeta del proyecto: sirve para añadir un servicio que no es un [complemento](../glosario.md#complemento), o cambiar uno de la plantilla, sin escribir el compose entero, y se versiona con el proyecto. Compose nunca lo carga por su cuenta. Vale también `compose.dockyard.yaml`, `docker-compose.dockyard.yml` o `docker-compose.dockyard.yaml`: cuenta el primero que exista (`ComposeFiles::projectOverride()`). Cómo se escribe está en el [manual](../manual/personalizacion.md#override-del-proyecto).

- **Es parte del compose del proyecto.** `ComposeFiles::withProjectOverride()` lo pone al final de la lista de `ProjectCompose::projectFiles()` y `readFolder()`, y el inspector lo añade también a los archivos que busca (`ComposeInspector::inspect()`). Así entra en el [modelo resuelto](../glosario.md#modelo-resuelto), en su huella y en el `ComposeReport`: sus servicios tienen fila en `project_services`, pueden ser el servicio web o tener subdominio, y el override de Dockyard les libera los puertos del router y les monta el perfil de shell. Por eso va antes del override de Dockyard y no después, como el personalizado.
- **Un compose aún sin escribir se lee con él encima.** El borrador que se registra y el compose generado que se guarda en la pestaña Compose se comprueban con el override del proyecto fusionado (`ComposeInspector::inspectContents()` e `inspectValidContents()`, con `ComposeFallbackReader::read()` sobre lo ya leído): lo que se valida es lo que arranca. Si su YAML no es válido, el error nombra el archivo.
- **No es un compose propio.** `ComposeFiles::locate()` y `locateAll()` no lo buscan, así que una carpeta Laravel, WordPress o Vite con solo este archivo se registra con compose generado y lo lleva encima, y `importable()` la salta. Sin compose debajo no se pasa a Compose.
- **La red compartida** se pide con Compose, sin etiquetas: `networks: [default, dockyard]`. Toda plantilla declara la red; con el compose de la carpeta, la declara el propio compose o el override del proyecto. Un compose de Vite o WordPress generado por una versión anterior no la declara, y Compose lo rechaza con `undefined network` hasta que se añade.
- **Quién es dueño de qué** no cambia: con compose generado, los volúmenes con nombre que declara también se etiquetan con `dev.dockyard.generated` y se borran al quitar el proyecto. Sus etiquetas `dockyard.*` siguen las reglas de [Las etiquetas](#las-etiquetas-dockyard): `dockyard.service` no mueve el dominio de un proyecto ya registrado.

## Override personalizado

El override personalizado, `~/.dockyard/custom/<slug>.yml`, es del usuario: Dockyard lo crea una vez con una plantilla comentada y nunca lo vuelve a escribir. [`CustomOverride`](../../app/Dockyard/Compose/CustomOverride.php) lo gestiona. Cómo se usa y sus reglas están en el [manual](../manual/personalizacion.md#override-personalizado).

- Va como último `-f`, así que gana en la fusión.
- Solo cuenta como activo si es un mapeo YAML no vacío: la plantilla sin tocar, que solo tiene comentarios, no se pasa a Compose. Al detener tampoco (ver [Qué archivos se pasan a Compose](#qué-archivos-se-pasan-a-compose)).
- Dockyard no lo inspecciona: el servicio web, los puertos que se liberan y lo que muestra la app salen del compose del proyecto, porque el `ComposeReport` se hace sin los archivos de Dockyard.

Para cambiar la configuración de Caddy del sitio, el equivalente son las [directivas personalizadas](../glosario.md#directivas-personalizadas), en [router.md](router.md#directivas-personalizadas).
