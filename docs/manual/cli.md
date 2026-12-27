# El comando `dockyard`

Cómo instalar y usar `dockyard`, el comando que hace desde la terminal lo mismo que la app: registrar [proyectos](../glosario.md#proyecto), iniciarlos y detenerlos, entrar en sus contenedores, administrar [complementos](../glosario.md#complemento) y cambiar los ajustes. Sirve a quien prefiere la terminal o quiere usar Dockyard en sus scripts.

El comando y la app comparten el estado: los dos leen y escriben el [home de Dockyard](../glosario.md#home-de-dockyard), así que lo que haces en uno se ve en el otro. Funciona con la app abierta o cerrada. Su salida está siempre en inglés, elijas el idioma que elijas en la app.

## Instalar el comando

1. Abre **Ajustes**. En la tarjeta [«Entorno»](ajustes.md#entorno), busca la fila «Comando dockyard».
2. Pulsa «Instalar…». Dockyard lo instala en `/usr/local/bin/dockyard`.
3. Si esa carpeta no es tuya, macOS te pide la contraseña de administrador. La pide macOS, no Dockyard.

Comprueba que funciona:

```bash
dockyard help
```

El comando apunta a la app desde la que lo instalaste. Si mueves la app, la actualizas o instalas otra copia, la fila «Comando dockyard» te avisa y ofrece «Reinstalar…». Si la app ya no está donde estaba, el comando falla con «The Dockyard app this command was installed from is no longer there». En los dos casos, reinstálalo desde Ajustes. `dockyard doctor` también lo avisa, sin darlo por error: Dockyard funciona sin el comando.

Para quitarlo, ver [Desinstalar](instalacion.md#desinstalar).

## Sobre qué proyecto actúa

La mayoría de las órdenes actúan sobre el proyecto de la carpeta en la que estás. No hace falta estar en su raíz: vale cualquier subcarpeta. Si hay proyectos uno dentro de otro, gana el más profundo.

| Órdenes | Proyecto |
|---|---|
| `link`, `check` | La carpeta actual (con `link`, también la que indiques) |
| `up`, `down`, `restart`, `rename`, `update`, `service`, `unlink`, `secure`, `unsecure`, `apply`, `cancel`, `autostart`, `snapshot` | El [slug](../glosario.md#slug) que indiques o, si no indicas ninguno, el de la carpeta actual |
| `exec`, `artisan`, `shell`, `compose`, `ps`, `logs` | Solo el de la carpeta actual: no aceptan slug |
| `composer`, `node`, `npm`, `npx`, `tool` | La carpeta actual, registrada o no; si está dentro de un proyecto, el proyecto (ver [Herramientas](#herramientas)) |
| `list`, `router`, `teardown`, `addon`, `db`, `volumes`, `ca`, `trust`, `untrust`, `config`, `doctor` | Ninguno |

Dockyard nunca busca un proyecto por el nombre de la carpeta: una carpeta que se llama igual que un proyecto pero no es la suya no cuenta. Fuera de un proyecto registrado, la orden falla y te pide `dockyard link`.

**En una carpeta con compose que no está registrada**, `up`, `restart`, `exec`, `artisan`, `shell`, `compose`, `ps` y `logs` te preguntan si registrarla con su compose y, si dices que sí, siguen. Solo lo preguntan en una terminal interactiva y sin slug. Las demás órdenes no lo ofrecen.

### Varios a la vez

`up`, `down`, `restart` y `apply` aceptan varios slugs, y `addon up`, `addon down` y `addon restart`, varios complementos:

```bash
dockyard up shop blog             # inicia los dos, desde cualquier carpeta
dockyard addon restart mysql redis
```

Van uno detrás de otro, y cada resultado sale debajo del nombre de lo que toca. Si uno falla, los demás siguen, y la orden termina con código 1. Un nombre repetido cuenta una vez. Las demás órdenes, y las demás acciones de `addon`, actúan sobre uno solo: con nombres de más fallan sin hacer nada.

Cómo funciona por dentro: [arquitectura/cli.md](../arquitectura/cli.md).

## Órdenes

<!-- commands:start -->
| Comando | Qué hace |
|---|---|
| `dockyard link {path?} --name= --service= --port= --https --no-https --force --all` | Registra la carpeta actual, o la que indiques, como proyecto; con `--all`, registra de una vez las subcarpetas que tienen compose propio. |
| `dockyard check {path?} --name=` | Revisa la carpeta actual como lo haría `link` (stack, compose y nombre) sin registrar nada. |
| `dockyard list --json` | Lista los proyectos registrados y su estado. |
| `dockyard up {slug?*}` | Inicia el proyecto, o [varios](#varios-a-la-vez), y, si hace falta, el [router](../glosario.md#router). |
| `dockyard down {slug?*}` | Detiene el proyecto y borra sus contenedores; los volúmenes con nombre se conservan. |
| `dockyard restart {slug?*}` | Detiene el proyecto y lo vuelve a iniciar. |
| `dockyard rename {name} {slug?}` | Cambia el nombre del proyecto y, con él, su slug y su dominio. |
| `dockyard update {slug?} --name= --service= --port=` | Cambia el nombre que se muestra, el servicio web o su puerto, sin tocar el dominio. |
| `dockyard service {action=list} {service?} {slug?} --web --host= --port= --vite --no-vite --publish= --unpublish= --json` | Inicia, detiene o reinicia un solo servicio del proyecto (`start`, `stop`, `restart`), o muestra cómo enruta Dockyard cada uno y lo cambia (`set`) o lo devuelve a lo que dice el compose (`reset`), sin tocar tu compose. |
| `dockyard unlink {slug?} --keep-running --force` | Quita el proyecto de Dockyard y lo detiene; su carpeta no se toca. |
| `dockyard secure {slug?} --off --regenerate` | Activa HTTPS en el proyecto, lo desactiva (`--off`) o le emite un certificado nuevo (`--regenerate`). |
| `dockyard apply {slug?*}` | Valida las [directivas personalizadas](../glosario.md#directivas-personalizadas) de Caddy del proyecto y las aplica solo si Caddy las acepta. |
| `dockyard cancel {slug?} --addon=` | Cancela la [operación](../glosario.md#operacion) en curso de un proyecto o de un complemento; lo que ya hizo no se deshace. |
| `dockyard autostart {slug?} --addon= --off` | Marca un proyecto, o un complemento, para que se [inicie al abrir Dockyard](../glosario.md#iniciar-al-abrir); `--off` lo desmarca. |
| `dockyard snapshot {slug?} --all --stale` | Captura la [miniatura](../glosario.md#miniatura) del sitio, solo si responde. |
| `dockyard exec {cmd?*} --service= --user= --interactive --tty --detach --container-env= --workdir=` | Ejecuta un comando, o abre una shell, en un contenedor del proyecto de la carpeta actual. |
| `dockyard artisan {args?*} --service= --user= --interactive --tty` | Ejecuta `php artisan` en el contenedor web de un proyecto Laravel, en la raíz del proyecto. |
| `dockyard compose {args?*}` | Ejecuta cualquier orden de `docker compose` sobre el proyecto de la carpeta actual, con la configuración que añade Dockyard. |
| `dockyard router {action=status}` | Muestra el estado del router o lo inicia (`up`), lo detiene (`down`), lo recarga (`reload`) o vuelve a escribir su configuración (`sync`). |
| `dockyard addon {action=list} {addon?*} --name= --tag= --port= --start --purge --force --json` | Lista, muestra, crea, inicia, detiene o reinicia complementos, reinicia sus datos o los elimina. |
| `dockyard db {action=list} {addon?} {database?} --user= --password --force --json` | Lista, crea o elimina las [bases de datos](complementos.md#varias-bases-de-datos) de los complementos de MySQL, MariaDB y PostgreSQL. |
| `dockyard teardown` | Detiene todos los proyectos, los complementos y el router ([teardown](../glosario.md#teardown)). |
| `dockyard volumes {action=list} {volume?*} --all --force --json` | Lista los [volúmenes sin dueño](../glosario.md#volumen-sin-dueno) o los borra con sus datos. |
| `dockyard ca {action=create} --no-trust --force` | Crea la [CA local](../glosario.md#ca-local) y pide a macOS y a Firefox que confíen en ella; también `trust`, `untrust`, `rotate` y `remove`. |
| `dockyard config {action=list} {key?} {value?} --json` | Muestra o cambia los ajustes: `list`, `get <clave>` o `set <clave> <valor>`. |
| `dockyard doctor --json` | Comprueba si tu Mac tiene lo que necesita Dockyard, sin cambiar nada. |
| `dockyard tool {tool?} {args?*}` | Ejecuta una [herramienta](#herramientas) en un contenedor que se borra al terminar, en la carpeta actual: `composer`, `node`, `npm`, `npx` o una que defina el proyecto. Sin herramienta, las lista. |
| `dockyard share {action=start} {slug?} --service= --provider= --json` | [Comparte en internet](proyectos.md#compartir-en-internet) un proyecto en marcha con Cloudflare Tunnel o ngrok (`start`), deja de compartirlo (`stop`), muestra su dirección (`status`) o guarda el authtoken de tu cuenta de ngrok (`login`). |
<!-- commands:end -->

Entre llaves van los argumentos: con `?`, opcional; con `*`, admite varios; con `=`, su valor por defecto. Las opciones con `=` llevan un valor (`--name=shop`).

`dockyard help` lista todas las órdenes. Los argumentos y las opciones de una, con su explicación, salen con `dockyard help <orden>` o `dockyard <orden> --help`. Para `exec`, `artisan`, `compose` y las herramientas usa `dockyard help <orden>`: lo que va detrás de esas órdenes pasa al contenedor.

Qué hace cada orden en detalle está en la página de su tema:

- Registrar, nombre, servicios y puertos: [proyectos](proyectos.md).
- HTTPS y la CA local: [HTTPS y dominios](https-y-dominios.md).
- Directivas de Caddy (`apply`): [personalización](personalizacion.md#directivas-de-caddy).
- Complementos (`addon`): [complementos](complementos.md); sus bases de datos (`db`): [varias bases de datos](complementos.md#varias-bases-de-datos).
- Volúmenes sin dueño (`volumes`): [datos y respaldo](datos-y-respaldo.md#volúmenes-sin-dueño).
- Ajustes (`config`): [ajustes](ajustes.md).
- Comprobaciones (`doctor`): [primer uso](primer-uso.md#las-comprobaciones).

### Entrar en los contenedores

```bash
dockyard shell             # una shell en el servicio web
dockyard shell db          # una shell en el servicio db
dockyard exec ls -la       # un comando en el servicio web
dockyard exec -s db mysql  # un comando en otro servicio
dockyard exec -e A=1 env   # con una variable de entorno
dockyard artisan migrate   # php artisan migrate
dockyard logs -f           # los logs de los contenedores, en vivo
```

`exec` y `artisan` leen sus opciones antes del comando: `-s`/`--service` y `-u`/`--user`, y las de `docker exec`. Todo lo que va detrás pasa al contenedor tal cual: `dockyard exec ls -la` pasa `-la` a `ls`. Desde una subcarpeta del proyecto, `exec` y `shell` trabajan en la carpeta equivalente del contenedor, si está montada en él; `artisan`, siempre en la raíz del proyecto. El contenedor tiene que estar en marcha.

| Opción | Qué hace | En |
|---|---|---|
| `-i`, `--interactive` | Mantiene abierta la entrada estándar: el comando lee lo que le llega por una tubería. | `exec`, `artisan` |
| `-t`, `--tty` | Le da una [terminal](../glosario.md#tty) (pseudo-TTY): colores y columnas, sin leer la entrada. | `exec`, `artisan` |
| `-d`, `--detach` | Lo ejecuta en segundo plano y vuelve al momento. No se combina con `-i` ni `-t`. | `exec` |
| `-e`, `--env CLAVE=valor` | Una variable de entorno para el comando; se repite para varias. | `exec` |
| `-w`, `--workdir carpeta` | La carpeta del contenedor donde se ejecuta, en lugar de la equivalente a la actual. | `exec` |

Sin `-i` ni `-t`, `dockyard` decide solo: en una terminal se comporta como `-it` (una shell o `tinker` funcionan) y en una tubería o un script, como `-i`. Con alguna de las dos manda lo que pases, como en `docker exec`. `-it` con la entrada desde una tubería falla: quita `-t`. En la tabla de órdenes, `-e` aparece como `--container-env=`, su nombre en artisan.

### Herramientas

```bash
dockyard composer install     # composer install, sin iniciar el proyecto
dockyard npm ci               # npm ci
dockyard npx vite build       # npx vite build
dockyard node -v              # node -v
```

`composer`, `node`, `npm` y `npx` son [herramientas de utilidad](../glosario.md#herramienta-de-utilidad): se ejecutan en un contenedor aparte que se borra al terminar, como hace Laravel Sail con Composer: no tocan los contenedores del proyecto ni necesitan que esté en marcha. Valen en cualquier carpeta, también en una recién clonada y sin registrar, para instalar las dependencias antes del primer `dockyard up`.

- **La carpeta.** Se monta en `/app` del contenedor y la herramienta trabaja en la carpeta en la que estás. Dentro de un proyecto registrado se monta su raíz, aunque estés en una subcarpeta. Lo que escribe la herramienta es tuyo: corre con tu usuario.
- **La versión.** Composer usa la versión de PHP que pide `require.php` del `composer.json`, o la que necesitan los paquetes de `composer.lock` si es más nueva; Node, `npm` y `npx`, la de `.nvmrc`, `.node-version` o `engines.node` del `package.json` y, en un proyecto Laravel sin ninguna, la de su versión de Laravel. Sin nada, la de fábrica. Las imágenes están fijadas, como las del [compose generado](../glosario.md#compose-generado).
- **Lo que trae la de Composer.** Es Alpine, para que ocupe poco: lleva `sh`, `unzip` y `curl`, pero no `bash`, `patch`, `make` ni `git`. Los paquetes se descargan en zip, así que `composer install` no los necesita, salvo que el proyecto aplique parches, clone un repositorio o llame a un script de `bash`. En ese caso, define tu propio `composer` como [herramienta del proyecto](personalizacion.md#herramientas-del-proyecto), con una imagen que los tenga.
- **La red.** Con el proyecto en marcha, la herramienta llega a sus servicios por su nombre y a los [complementos](complementos.md) por su alias, así que un script de Composer que migra la base funciona.
- **La caché.** Las descargas de Composer y npm se guardan en `~/.dockyard/cache/` entre una ejecución y otra.
- **Lo que ves.** Antes de la salida de la herramienta, una línea dice qué se ejecuta y dónde: `TOOL  composer install  (serversideup/php:8.4.28-cli-alpine)`. La primera vez, la descarga de la imagen (o su construcción, en una herramienta del proyecto) se ve como en `dockyard up`: las últimas líneas mientras trabaja, y una sola al terminar. En una tubería o un script solo sale lo que escribe la herramienta.
- **Sin opciones propias.** Todo lo que va detrás pasa a la herramienta (`dockyard node -e "…"`, `dockyard npm -i`) y la terminal se decide sola, como en `exec` sin `-i` ni `-t`. `dockyard tool <herramienta> …` es lo mismo, nombrando la herramienta.

**Herramientas del proyecto.** Un proyecto puede definir las suyas como servicios de Compose con el perfil `tools`, por ejemplo en su `compose.dockyard.yml` (cómo, en [Personalización](personalizacion.md#herramientas-del-proyecto)). Se ejecutan con `dockyard tool <servicio> …`, solo dentro de ese proyecto, y si se llaman como una del catálogo ganan ellas: un equipo puede fijar su propio Composer en el repositorio. `dockyard tool` sin nada lista las del proyecto y las del catálogo.

## Alias

| Orden | Alias |
|---|---|
| `link` | `register` |
| `unlink` | `forget` |
| `rename` | `mv` |
| `service` | `services` |
| `up` | `start` |
| `down` | `stop` |
| `snapshot` | `thumb` |
| `list` | `ls`, `status` |
| `addon` | `addons` |
| `db` | `databases` |
| `exec` | `x` |
| `artisan` | `art` |
| `compose` | `dc` |
| `help` | `-h`, `--help`, o `dockyard` a secas |

Y estos atajos, que no son órdenes propias:

| Atajo | Equivale a |
|---|---|
| `dockyard unsecure` | `dockyard secure --off` |
| `dockyard trust`, `dockyard untrust` | `dockyard ca trust`, `dockyard ca untrust` |
| `dockyard shell [servicio]` (`sh`) | `dockyard exec` sin comando: abre una shell en ese servicio o en el web |
| `dockyard composer`, `node`, `npm`, `npx` | `dockyard tool composer`, `tool node`, `tool npm`, `tool npx` |
| `dockyard ps`, `dockyard logs` | `dockyard compose ps`, `dockyard compose logs` |

Las acciones de `dockyard addon` tienen también los suyos: `ls` (`list`), `add` (`create`), `start` (`up`), `stop` (`down`) y `rm` (`remove`). Los de `dockyard db` son `ls`, `add` y `rm`, los de `dockyard volumes`, `ls` y `rm`, `dockyard service` acepta `ls` y `dockyard config` acepta `ls`.

## Lo que borra pregunta antes

Estas órdenes borran datos que no se recuperan, así que te dicen qué se pierde y preguntan, con «no» como respuesta por defecto:

- `unlink` de un proyecto con [compose generado](../glosario.md#compose-generado): borra también sus volúmenes e imágenes. Con `--keep-running` no borra nada ni pregunta.
- `addon reset` y `addon remove --purge`.
- `db remove`.
- `volumes remove`.
- `ca rotate` y `ca remove`.

Si contestas que no, no hacen nada. `--force` no pregunta. En un script, sin terminal interactiva, fallan sin hacer nada salvo que pases `--force`.

## Con la app abierta

- **Lo que haces en la terminal se ve en la app al momento**, y al revés. Preferencias se rellena con lo que cambies con `dockyard config`, salvo que estés editando el formulario.
- **Una cosa a la vez.** Si la app está trabajando en un proyecto, un complemento, el router, la autoridad certificadora, las miniaturas o los volúmenes sin dueño (iniciándolos, por ejemplo), o lo está deteniendo todo, una orden que los cambia termina con «Dockyard is already working on…» y no hace nada. Espera a que acabe; si es un proyecto o un complemento, también puedes cancelarla con `dockyard cancel` (`--addon=<nombre>`).
- **El comando no inicia Docker.** Si Docker no responde, `up` falla sin lanzar nada. Con la [máquina de Dockyard](../glosario.md#maquina-administrada), el error te dice que está detenida y que se inicia abriendo Dockyard. Con la app cerrada y Docker en marcha, el comando funciona igual. La máquina solo se administra desde la app (ver [Docker](docker.md)).

## Salida y `--json`

Estas órdenes aceptan `--json` para usarlas en scripts:

| Orden | Con `--json` |
|---|---|
| `list` | Los proyectos y su estado |
| `addon list`, `addon show` | Los complementos, o la conexión y las credenciales de uno, con su administrador y sus bases de datos |
| `db` (`list`) | Las bases de datos y sus usuarios, sin contraseñas |
| `service` (`list`) | Los servicios del proyecto, cómo se enrutan y si los detuviste tú |
| `volumes` (`list`) | Los volúmenes sin dueño |
| `config list`, `config get` | Los ajustes, o uno |
| `doctor` | Las comprobaciones y su resultado, las definiciones de contenedores que editaste y los servicios que ejecutan Node como `root` |

- **Solo JSON en la salida.** Con `--json`, la salida estándar lleva solo el JSON; los avisos y los errores van a la salida de errores, para que un script pueda leerla tal cual.
- **Código de salida.** 0 si todo fue bien; 1 si falló, con un mensaje `ERROR` que dice el motivo. Con [varios nombres](#varios-a-la-vez), 1 si falló alguno. Las opciones se comprueban antes de hacer nada: una combinación inválida (por ejemplo `secure --off --regenerate`, `link --all` con `--https` y `--no-https`, un puerto fuera de rango o una orden sin nada que cambiar) falla enseguida, aunque la app esté trabajando en lo mismo, y sin tocar nada. Una acción desconocida falla y lista las que existen. `doctor` sale con 1 si alguna comprobación falla; los avisos no cuentan. `exec`, `artisan` y `compose` salen con el código del comando que ejecutan.
- **Estados.** `list` y `addon list` dicen `running`, `partial`, `stopped` o, si Docker no responde, `unknown`. En la tabla, una nota dice cuántos servicios se reinician en bucle y cuántos detuviste tú: `partial (1 restarting, 1 stopped by you)`.
- **Pasos lentos.** Mientras Docker o Caddy trabajan, una zona muestra qué está pasando y sus últimas líneas, y al terminar se resume en una línea. Si algo falla, se imprime todo lo que escribió.
- **Colores.** Solo en una terminal. `NO_COLOR` los quita y `FORCE_COLOR` los fuerza. Por una tubería, el texto sale sin códigos de color.
- **Otra carpeta de datos.** Si defines `DOCKYARD_HOME` en la terminal, el comando usa esa carpeta en lugar de la de la app (ver [datos y respaldo](datos-y-respaldo.md)).
