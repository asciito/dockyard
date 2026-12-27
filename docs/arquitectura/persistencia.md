# Persistencia

Qué guarda Dockyard, dónde, con qué permisos y cómo lo escribe. Sirve a quien añade un dato o un archivo de estado, toca la base del registro o su esquema, quiere respaldar su instalación o investiga un archivo que no cuadra con lo que muestra la app.

Lo que ve y puede cambiar quien usa la app está en el manual: [datos y respaldo](../manual/datos-y-respaldo.md).

## Qué va dónde

Todo el estado de Dockyard vive dentro del [home de Dockyard](../glosario.md#home-de-dockyard), `~/.dockyard`. La app, el CLI, las [operaciones](../glosario.md#operacion), el [supervisor](../glosario.md#supervisor) y el [watchdog](../glosario.md#watchdog) leen y escriben lo mismo, así que todo funciona con la app abierta o cerrada. Hay dos clases de estado:

| Dato | Dónde | Por qué ahí |
|---|---|---|
| [Proyectos](../glosario.md#proyecto), sus [servicios](../glosario.md#servicio) y los [complementos](../glosario.md#complemento) | La [base del registro](../glosario.md#base-del-registro), `dockyard.sqlite` | Necesitan consultas, nombres que no se repitan y escrituras de varios procesos a la vez sin pisarse. |
| Ajustes | `config.json` | Se pueden editar a mano y no dependen de la base para arrancar. |
| Estado y logs de las operaciones | `state/` y `logs/` | Los escriben procesos sueltos con mucha frecuencia; un log crece línea a línea. |
| Sitios de [Caddy](../glosario.md#caddy), [overrides](../glosario.md#override), certificados, [composes generados](../glosario.md#compose-generado) y de complementos, personalizaciones | Archivos | Docker y Caddy los leen como archivos. |

La app también usa la base SQLite que le da [NativePHP](../glosario.md#nativephp), pero solo para la caché y las sesiones de Laravel, que son estado del framework: nada del dominio está ahí (ver [Por qué una base propia](#por-qué-una-base-propia-y-no-la-de-nativephp) y [Fuera del home](#fuera-del-home)).

## Dónde está el home

[`HomeDirectory`](../../app/Dockyard/Support/HomeDirectory.php) es la única clase que lo resuelve:

1. `DOCKYARD_HOME` (configuración `dockyard.home`), si está definido. Tiene que ser una ruta absoluta; si no, falla.
2. Si no, `<carpeta del usuario>/.dockyard`. La carpeta del usuario sale de `HOME` o, si el proceso no lo tiene (`artisan serve` lo quita), de la cuenta del sistema, cuando hay `posix`.
3. Sin ninguna de las dos, falla. Nunca cae a una carpeta compartida como `/tmp`: otro usuario del equipo podría crear el home antes y decidir el registro, los overrides y los [sitios](../glosario.md#sitio) de Caddy.

Todos los procesos ven el mismo home: el script `dockyard` exporta el `DOCKYARD_HOME` que tenía la app al instalarlo, salvo que la terminal ya defina otro (ver [cli.md](cli.md#el-script)), y cada operación recibe `DOCKYARD_HOME` y `HOME` de forma explícita (ver [operaciones.md](operaciones.md#cómo-se-lanza)). Los tests usan un home temporal por test.

[`Paths`](../../app/Dockyard/Support/Paths.php) da nombre a cada archivo del home, también a la base: ningún otro código arma esas rutas a mano. `Paths::ensure()` crea las carpetas que faltan.

## Qué hay dentro

```
~/.dockyard/
  dockyard.sqlite                la base del registro: proyectos, sus servicios, complementos y sus bases de datos
  dockyard.sqlite-wal, -shm      los crea SQLite mientras hay conexiones abiertas (modo WAL)
  dockyard.damaged-<fecha>.sqlite una base ilegible apartada al recuperar el registro
  locks/                         candados compartidos por la app y el CLI (el de migrar la base)
  config.json                    ajustes
  app.key                        clave de cifrado de esta instalación
  addons/<clave>/compose.yml     el compose de un complemento, con sus credenciales
  state/<operación>.json         estado de una operación (project.shop, router…)
  state/<operación>.lock         candado que tiene el proceso de una operación mientras corre
  state/_quit.json               marca de salida desde la barra de menús
  state/_docker.json             lo que corre en Docker, según el supervisor
  state/_docker.lock             candado que tiene el supervisor mientras ese archivo vale
  state/_sites.json              si responden los sitios de los proyectos en marcha, según el supervisor
  state/_last-running.json       los proyectos de Compose que corrían la última vez que Docker respondió
  state/_setup-needed.json       la comprobación obligatoria que falló al iniciar: el asistente se abre en ella
  state/_watchdog.lock           candado que tiene el watchdog mientras vigila la app, con su PID
  state/_ca.lock                 candado de quien crea la CA local, para que los demás esperen
  state/_router-start.lock       candado de un proyecto que inicia el router, para que los demás esperen
  state/_settings.lock           candado de quien guarda config.json, para que los demás esperen
  state/_share.<slug>.json       cómo se comparte un proyecto en internet, y en qué dirección
  state/_share.<slug>.lock       candado que tiene el túnel de un proyecto compartido mientras corre, con su PID
  state/_stubs.json              la huella de cada stub tal como lo publicó Dockyard
  state/_stubs.lock              candado de quien publica los stubs, para que los demás esperen
  state/_machine-stopped         la máquina de Dockyard se detuvo a propósito
  logs/<operación>.log           log de una operación
  logs/watchdog.log              salida del watchdog
  router/
    compose.yml, Caddyfile       el stack del router
    snapshot.Dockerfile
    snapshot/                    package.json, lockfile y snapshot.mjs (de resources/router/snapshot): se copian en la imagen de capturas
    errors/                      plantillas de las páginas de error
    sites/<slug>.caddy           el sitio de un proyecto
    sites/_addon.<clave>.caddy   el sitio de la consola de un complemento
    sites/custom/<slug>.caddy    copia aplicada de las directivas del usuario
    certs/<slug>.pem, <slug>-key.pem
    certs/ca/                    la CA local (CAROOT de mkcert)
    thumbnails/<slug>.jpg        miniaturas (y un .<slug>.lock por proyecto)
  overrides/<slug>.yml           el override de Dockyard
  custom/<slug>.yml              el override del usuario
  custom/<slug>.caddy            las directivas de Caddy del usuario
  custom/<slug>.ngrok.yml        los ajustes del usuario para el túnel de ngrok (y .cloudflared.yml)
  composes/<slug>.yml            compose generado
  shares/<slug>/                 la pasarela de un proyecto compartido, y la configuración y el log de su túnel
  ngrok.json                     el authtoken de ngrok que dio el usuario
  stubs/<área>/<nombre>.stub     las definiciones de los contenedores, para que el usuario las edite
  shell/laravel.sh               perfil de shell para proyectos Laravel (de resources/shell)
  colima/                        COLIMA_HOME de la máquina de Dockyard (modo administrado)
    _lima/                       su LIMA_HOME: el disco y la configuración de la máquina
    dockyard/docker.sock         el socket de su Docker
  docker/                        DOCKER_CONFIG de docker y Colima en modo administrado
  homebrew.json                  las fórmulas de Homebrew que instaló Dockyard
  cache/<familia>/               caché de las herramientas (`php`: Composer; `node`: npm), entre ejecuciones
  tmp/                           archivos que solo viven mientras dura un paso
```

| Archivo | Lo escribe | Cómo | ¿Se reconstruye? | Se explica en |
|---|---|---|---|---|
| `dockyard.sqlite` | Lo crea `DockyardDatabase::connect()` la primera vez que un proceso abre la conexión; después escribe SQLite, a través de Laravel | En transacciones de SQLite | No | [La base del registro](#la-base-del-registro) |
| `locks/` | El almacén de archivos de la caché de Laravel, al tomar el candado de migración | Un archivo por candado, con su dueño dentro | Sí, al tomar el candado | [El candado de migración](#el-candado-de-migración) |
| `config.json` | `Settings::update()`, desde Ajustes y `dockyard config` | Atómico | No; si falta o está dañado, valen los valores de fábrica (el dañado se guarda como `config.json.damaged`, o `config.json.damaged-2` y siguientes si ya hay uno) | [Ajustes](#ajustes) |
| `app.key` | `AppKey::load()`, la primera vez que arranca la app o el CLI sin `APP_KEY` (siempre en la app empaquetada) | Temporal y enlace: si dos procesos la crean a la vez, gana el primero y los dos usan esa | Se crea otra si falta | [seguridad.md](../manual/seguridad.md) |
| `addons/<clave>/compose.yml` | `AddonCompose::write()` | Atómico | Sí, desde la base, con `sync` | [complementos.md](complementos.md) |
| `state/<operación>.json` | `Operations` y el comando de la operación | Atómico | No hace falta | [operaciones.md](operaciones.md#el-estado) |
| `state/<operación>.lock` | `FileLock`, al tomar el candado de una operación | El PID del proceso que lo tomó (`claim()`); vacío si lo tomó otro, como `hold()`. Además cuenta el `flock` | No hace falta | [operaciones.md](operaciones.md#el-candado) |
| `state/_quit.json` | `Quit::request()` | Atómico | No hace falta | [ciclo-de-vida.md](ciclo-de-vida.md#salir) |
| `state/_docker.json` y `_docker.lock` | `SharedDockerStatus`, desde el supervisor, solo si cambia | Atómico; el candado, vacío | Sí, al arrancar la app | [ciclo-de-vida.md](ciclo-de-vida.md#el-estado-de-docker) |
| `state/_sites.json` | `SiteChecks`, desde el supervisor, solo si cambia | Atómico | Sí, en el siguiente segundo | [ciclo-de-vida.md](ciclo-de-vida.md#los-sitios) |
| `state/_last-running.json` | `SharedDockerStatus`, desde el supervisor, solo si cambia | Atómico; la lista de los proyectos de Compose con algún contenedor en marcha | No: es lo que usa la recuperación de la máquina | [ciclo-de-vida.md](ciclo-de-vida.md#el-estado-de-docker) |
| `state/_setup-needed.json` | `Onboarding::needsAttention()`, al iniciar y encontrar fallando una comprobación obligatoria; `clearPending()` lo borra | Atómico; `{"check": "<comprobación>"}` | Sí, en el siguiente inicio si la comprobación sigue fallando | [primer-uso.md](../manual/primer-uso.md) |
| `state/_watchdog.lock` | `dockyard:watchdog`, mientras vigila la app | El PID de la app que vigila. Además cuenta el `flock` | No hace falta | [ciclo-de-vida.md](ciclo-de-vida.md#el-watchdog) |
| `state/_ca.lock` | `Certificates`, mientras falta la CA | Vacío; solo cuenta el `flock` | No hace falta | [https.md](https.md#mkcert-en-el-equipo) |
| `state/_router-start.lock` | `Router::ensureRunning()` | Vacío; solo cuenta el `flock` | No hace falta | [router.md](router.md#arrancar-y-detener) |
| `state/_settings.lock` | `Settings`, al guardar | Vacío; solo cuenta el `flock` | No hace falta | [Leer y escribir a la vez](#leer-y-escribir-a-la-vez) |
| `state/_share.<slug>.json` y `.lock` | `ProjectSharing::share()`, con el túnel ya abierto | Atómico; el candado, el PID del túnel, que lo tiene hasta que termina | No hace falta: se vuelve a compartir | [proyectos.md](proyectos.md#compartir-en-internet) |
| `state/_stubs.json` y `_stubs.lock` | `Stubs::publish()`, solo si cambia | Atómico; el candado, vacío | Sí, pero un stub distinto del de la app cuenta entonces como editado | [Los stubs publicados](#los-stubs-publicados) |
| `state/_machine-stopped` | `ManagedColima::stop()`; la borran `start`, `create` y `delete` | Vacío | No hace falta | [entorno-de-contenedores.md](entorno-de-contenedores.md#qué-se-puede-hacer-con-ella) |
| `logs/*.log` | `Operations` y el `>>` del shell | Añadiendo al final | No hace falta | [operaciones.md](operaciones.md#el-log) |
| `router/compose.yml`, `Caddyfile`, Dockerfiles, `snapshot/`, `errors/` | `Router::writeFiles()`, solo los que cambian | Atómico, salvo el `Caddyfile`, en el mismo archivo | Sí, con `sync` o `router up` | [router.md](router.md) |
| `router/sites/*.caddy` | `CaddyConfig`, solo si cambia | Atómico | Sí, desde la base, con `sync` | [router.md](router.md#un-sitio-por-proyecto) |
| `router/sites/custom/<slug>.caddy` | `CustomSite`, al aplicar | Atómico | Sí, con `dockyard apply` | [router.md](router.md#directivas-personalizadas) |
| `router/certs/` | El [mkcert](../glosario.md#mkcert) del Mac (no corre en un contenedor), lanzado por `Certificates` | Con los permisos que pone mkcert | Los de los proyectos, sí (`secure --regenerate`); la CA no: una nueva hay que volver a confiarla | [https.md](https.md) |
| `router/thumbnails/<slug>.jpg` | `Router::snapshots()` | Atómico | Sí, con `snapshot` | [miniaturas.md](miniaturas.md#la-captura) |
| `overrides/<slug>.yml` | `Dockyard`, cada vez que publica el proyecto (registrar, actualizar, iniciar, HTTPS) | Atómico | Sí, al iniciar el proyecto | [compose.md](compose.md#el-override-de-dockyard) |
| `custom/<slug>.yml`, `custom/<slug>.caddy`, `custom/<slug>.ngrok.yml`, `custom/<slug>.cloudflared.yml` | El usuario, en su editor. Dockyard solo los crea con una plantilla si faltan, los mueve al renombrar y los borra al quitar el proyecto | — | No | [compose.md](compose.md#override-personalizado), [router.md](router.md#directivas-personalizadas) |
| `composes/<slug>.yml` | `Dockyard`, al registrar una carpeta sin compose y al guardar desde la pestaña Compose, después de validar el YAML | Atómico | No: el usuario lo puede haber editado | [compose.md](compose.md#compose-generado) |
| `shares/<slug>/` | `ShareGateway` y `Tunnel`, al compartir; se borra al dejar de hacerlo | Atómico, `0600` | Sí, al volver a compartir | [proyectos.md](proyectos.md#compartir-en-internet) |
| `ngrok.json` | `NgrokToken::save()`, desde el diálogo de compartir y `dockyard share login` | Atómico, `0600` | No: se vuelve a pedir | [seguridad.md](../manual/seguridad.md#un-proyecto-compartido-es-público) |
| `stubs/` | `Stubs::publish()`, los que faltan y los que cambiaron sin que el usuario los editara; el usuario, en su editor | Atómico | Los originales, sí; los editados, no | [Los stubs publicados](#los-stubs-publicados) |
| `shell/laravel.sh` | `Dockyard`, solo si cambia | En el mismo archivo, `0644` | Sí, al publicar un proyecto Laravel | [compose.md](compose.md#el-override-de-dockyard) |
| `colima/` | Colima y Lima, lanzados por `ManagedColima` | Lo deciden ellos | No: la máquina tiene dentro los contenedores, las imágenes y los volúmenes; solo se borra eliminándola | [entorno-de-contenedores.md](entorno-de-contenedores.md#modo-administrado) |
| `docker/config.json` | `ManagedColima`, que solo añade `cliPluginsExtraDirs`; Colima, su contexto | Atómico, lo de Dockyard | Sí, al iniciar la máquina | [entorno-de-contenedores.md](entorno-de-contenedores.md#modo-administrado) |
| `homebrew.json` | `Homebrew`, tras cada `brew install`, también si falla a medias | Atómico | No | — |
| `cache/<familia>/` | Composer y npm, dentro del contenedor de una herramienta, con el usuario del Mac | Lo deciden ellos | Sí: es solo caché, se vuelve a descargar | [cli.md](cli.md#herramientas) |
| `tmp/` | `Homebrew`, el paquete descargado mientras se instala; `Certificates`, el certificado desechable con que mkcert crea la CA. Cada uno borra el suyo al terminar | El paquete, `0600`; todo, en carpetas `0700` | No hace falta | [seguridad.md](../manual/seguridad.md#permisos-de-administrador), [https.md](https.md#mkcert-en-el-equipo) |

Los nombres de archivo salen siempre de un [slug](../glosario.md#slug) o una clave validados: una entrada no puede apuntar fuera de su carpeta. Los modelos se niegan a guardar en la base un slug o una clave que no sean válidos o que estén reservados (ver [proyectos.md](proyectos.md#qué-se-guarda) y [complementos.md](complementos.md#una-instancia)).

`sync` es `Dockyard::sync()`, que lanzan `dockyard router up`, `dockyard router sync` y Ajustes: escribe los archivos del router, vuelve a leer el compose de cada proyecto y guarda sus servicios, reescribe los sitios y los composes de los complementos, borra los sitios sin dueño y recarga Caddy (ver [router.md](router.md)). La columna «¿Se reconstruye?» importa al [respaldar](#cómo-se-respalda): lo que dice «No» es lo que hay que guardar, salvo `colima/`.

### Ajustes

[`Settings`](../../app/Dockyard/Settings.php) mezcla los valores de fábrica (`config('dockyard.defaults')`) con los de `config.json`. Solo cuentan las claves que existen de fábrica; una clave desconocida se ignora. `update()` valida cada valor, convierte las opciones de sí o no en booleanos y vuelve a escribir el archivo entero. Lo llaman Preferencias y `dockyard config`, y todos los procesos leen el mismo archivo. Cada clave, su valor de fábrica y lo que admite están en el [manual](../manual/ajustes.md).

Dos claves no son de Preferencias ni de `dockyard config`: `runtime` (`external` de fábrica, ver [entorno-de-contenedores.md](entorno-de-contenedores.md#los-dos-modos)) y `machine` (`null` hasta crear la máquina; después, `cpu`, `memory` y `disk` en GB y `mounts`). `update()` no las cambia: solo crear o eliminar la máquina (`useMachine()`, `forgetMachine()`).

«Abrir Dockyard al iniciar sesión» no está en `config.json`: lo que cuenta es el LaunchAgent (ver [Fuera del home](#fuera-del-home)).

## La base del registro

Proyectos, sus servicios y complementos viven en una base SQLite propia, `~/.dockyard/dockyard.sqlite`. Empieza vacía en cada instalación nueva: no se importa nada de versiones anteriores.

[`DockyardDatabase`](../../app/Dockyard/Database/DockyardDatabase.php) hace dos cosas, y solo esas: **abre la conexión** y **mantiene el esquema al día**. Todo lo demás lo hace Laravel, como con cualquier otra conexión: las consultas de Eloquent y del query builder, las transacciones, los eventos, el registro de consultas y la reconexión. El código de `DockyardDatabase` no se ejecuta en cada consulta.

### Por qué una base propia y no la de NativePHP

NativePHP ya le da a la app una base SQLite, pero la elige él. Cuando la app corre dentro de [Electron](../glosario.md#electron), obliga a la conexión por defecto de Laravel a usar su archivo: `database/nativephp.sqlite` en desarrollo y uno dentro de la carpeta de datos de la app en la app empaquetada. Fuera de Electron no interviene, y un `php artisan` normal usa la base por defecto de `.env`, `database/database.sqlite`.

El CLI es justo eso: el script `dockyard` ejecuta el PHP y el `artisan` de la app fuera de Electron (ver [cli.md](cli.md#el-script)). Con la conexión por defecto, la app y el CLI verían bases distintas. La conexión `dockyard` no depende de quién la abre: su ruta sale del home de Dockyard, y todos los procesos ven el mismo home.

```mermaid
flowchart LR
    app["La app, dentro de Electron<br>(peticiones del panel y de la barra de menús)"]
    cli["El CLI dockyard<br>(php artisan, fuera de Electron)"]
    nat[("Base de NativePHP<br>nativephp.sqlite o la carpeta de datos de la app<br>caché y sesiones")]
    def[("database/database.sqlite<br>caché del CLI")]
    reg[("~/.dockyard/dockyard.sqlite<br>base del registro")]
    app -. conexión por defecto .-> nat
    cli -. conexión por defecto .-> def
    app == conexión dockyard ==> reg
    cli == conexión dockyard ==> reg
```

El supervisor y las operaciones abren la conexión `dockyard` igual que la app y el CLI. Lo que ven en la conexión por defecto depende de si heredan el entorno de NativePHP; para el registro da igual.

Aunque el CLI pudiera apuntar a la base de NativePHP (el script podría exportar su ruta), usarla para el registro traería estos problemas:

| Problema | Por qué |
|---|---|
| **Comparte archivo con la caché y las sesiones** | NativePHP escribe ahí sin parar: en un equipo en uso se contaron 4 539 filas de eventos nativos en la caché. Esas escrituras compiten con las del registro. Y el supervisor detecta los cambios del registro con `PRAGMA data_version`, que cambia con cualquier escritura en el archivo: cada escritura de caché parecería un cambio del registro. |
| **El archivo no es nuestro** | NativePHP decide dónde está y lo migra él: al arrancar la app empaquetada si cambió la versión, y en desarrollo con `native:migrate`. En desarrollo vive dentro del repo. |
| **`DOCKYARD_HOME` no lo movería** | Un home temporal (en los tests, o al probar la app real) dejaría de aislar el registro. |
| **El registro se separaría del resto del estado** | Los sitios, los overrides, los certificados y los composes generados están en `~/.dockyard` y se nombran por el slug de cada proyecto. Con la base en el mismo home, todo se mueve, se respalda y se borra junto. Con la base en la carpeta de datos de la app, borrar `~/.dockyard` dejaría proyectos registrados sin sus archivos. |
| **Una ruta distinta en cada sistema** | `~/.dockyard` es una ruta fija; la carpeta de datos de la app depende del sistema y del identificador de la app. |

### Las tablas

Cuatro tablas, cada una con su modelo de Eloquent en `app/Models`, que se conecta a la base del registro con el atributo `#[Connection('dockyard')]`:

```mermaid
erDiagram
    projects ||--o{ project_services : tiene
    projects {
        string slug UK "identidad: subdominio, alias y archivos"
        string name "nombre visible"
        string path UK "carpeta, normalizada"
        string compose_source "project o generated"
        string compose_project "nombre para -p, si no es el slug"
        json compose_model "última lectura del compose, con su huella"
        boolean https
        json stack "lenguaje, framework y versión"
        datetime stack_detected_at
    }
    project_services {
        integer project_id FK
        string name "servicio del compose"
        boolean is_web "al que apunta el dominio"
        string host "subdominio extra"
        integer port "dentro del contenedor"
        boolean is_vite
        json published_ports "puertos del equipo liberados o cambiados"
        string source "detected, label o user"
        boolean stopped_by_user "detenido a mano"
    }
    addons {
        string key UK "identificador en Docker y archivos"
        string name UK "alias en la red"
        string type
        string version
        json ports
        json credentials "en claro"
    }
    addons ||--o{ addon_databases : tiene
    addon_databases {
        integer addon_id FK
        string name "base de datos en el servidor"
        string username "quien tiene los permisos"
        string password "en claro; nula si es el usuario del complemento"
    }
```

Las cuatro llevan además `id`, `created_at` y `updated_at`.

| Tabla | Modelo | Qué guarda | Qué no se repite | Más detalle |
|---|---|---|---|---|
| `projects` | [`Project`](../../app/Models/Project.php) | Un proyecto: su identidad, su carpeta, con qué compose corre (`ComposeSource`), su [proyecto de Compose](../glosario.md#proyecto-de-compose) si no es el slug, HTTPS, si se inicia al abrir Dockyard (`start_on_launch`) y el [stack](../glosario.md#stack) detectado con su hora. | `slug` y `path` | [proyectos.md](proyectos.md#qué-se-guarda), [detección del stack](proyectos.md#detección-del-stack) |
| `project_services` | [`ProjectService`](../../app/Models/ProjectService.php) | Lo que Dockyard sabe de cada servicio del compose: si es el servicio web y en qué puerto escucha, un subdominio extra, si es Vite, los puertos del equipo que liberó o cambió y de dónde sale esa configuración (`ServiceSource`: el usuario, las etiquetas `dockyard.*` o la detección, en ese orden de prioridad), y si el usuario lo detuvo a mano. Se borra con su proyecto. | El nombre dentro de un proyecto; un solo servicio web por proyecto | [proyectos.md](proyectos.md#qué-se-guarda) |
| `addons` | [`Addon`](../../app/Models/Addon.php) | Un complemento: clave, nombre en la red, tipo, versión, puertos, credenciales en claro y si se inicia al abrir Dockyard (`start_on_launch`). | `key` y `name` | [complementos.md](complementos.md#una-instancia) |
| `addon_databases` | [`AddonDatabase`](../../app/Models/AddonDatabase.php) | Una base de datos que Dockyard creó dentro de un complemento, con su usuario y, si también lo creó Dockyard, su contraseña en claro. Se borra con su complemento y al reiniciar sus datos. | El nombre dentro de un complemento | [complementos.md](complementos.md#las-bases-de-datos-de-un-complemento) |

Lo que no se repite lo garantiza la base con índices únicos, así que tampoco dos procesos a la vez pueden registrar el mismo proyecto ni crear dos complementos con el mismo nombre. El de un solo servicio web es un [índice parcial](../glosario.md#indice-parcial) (`WHERE is_web = 1`), escrito en SQL porque el constructor de esquemas de Laravel no los tiene. Dos reglas no caben en un índice y las aplica el código: un nombre no se repite entre proyectos y complementos, y la carpeta se guarda normalizada (con [`FolderPath`](../../app/Dockyard/Support/FolderPath.php), ver [proyectos.md](proyectos.md#encontrar-el-proyecto-de-una-carpeta)).

Los servicios se guardan cada vez que Dockyard publica un proyecto y en cada `sync`, sin pisar nunca la fila web ni las que eligió el usuario (ver [proyectos.md](proyectos.md#qué-se-guarda)). El usuario los cambia en la pestaña Servicios o con `dockyard service` (filas de origen `user`).

**Las consultas van en el modelo**, sin una capa de repositorio encima de Eloquent: métodos con nombre (`Project::findBySlug()`, `findBySlugOrFail()`, `isRegistered()`, `allByName()`, `Addon::findByKey()`, `findByName()`) y [*scopes*](../glosario.md#scope) (`sortedByName`, `inFolder`, `containingFolder`). Guardar un proyecto y su servicio web va en una transacción, que se confirma antes de escribir sus archivos y recargar Caddy.

Los modelos declaran sus [*casts*](../glosario.md#cast) en la propiedad `$casts` y no en el método `casts()`: [Larastan](../glosario.md#larastan) solo lee la propiedad, y con el método vería las columnas JSON, de fecha y de enum como texto.

### Cómo se abre la conexión

La conexión se llama `dockyard` (`DockyardDatabase::CONNECTION`) y su configuración está en [config/database.php](../../config/database.php), sin ruta. [`AppServiceProvider`](../../app/Providers/AppServiceProvider.php) registra con `DB::extend()` cómo se abre: en lugar de crearla él mismo, Laravel llama a `DockyardDatabase::connect()`.

```mermaid
sequenceDiagram
    participant C as Código<br>(un modelo, DB::connection)
    participant M as DatabaseManager<br>(Laravel)
    participant D as DockyardDatabase
    participant F as ConnectionFactory<br>(Laravel)
    C->>M: connection('dockyard')
    alt primera vez en este proceso
        M->>D: connect(configuración, 'dockyard')
        D->>D: sin ruta en la configuración:<br>Paths::database(), en el home de Dockyard
        D->>D: PrivateFile::create(): crea el archivo<br>vacío en 0600 si no existe
        D->>F: make(configuración, 'dockyard')
        F-->>D: conexión SQLite, con los PRAGMA<br>de la configuración aplicados
        D-->>M: la conexión
    end
    M-->>C: la misma conexión mientras dure el proceso
```

- **Se resuelve al abrirse, no al arrancar.** La ruta sale del home vigente cuando algo pide la conexión por primera vez. Así sigue al home aunque los tests lo cambien después de arrancar la app.
- **Una vez por proceso.** Cada petición de la app arranca Laravel de cero y abre su conexión; lo mismo cada comando del CLI y cada operación. El supervisor mantiene la suya mientras vive. Solo se vuelve a pasar por `connect()` tras un `DB::purge('dockyard')` (lo usan los tests) o si Laravel se reconecta.
- **El archivo se crea antes.** El conector SQLite de Laravel falla si el archivo no existe, y Laravel solo lo crea cuando `migrate` lo pregunta en una terminal, sin permisos privados. La base guarda las credenciales de los complementos en claro, así que nace en `0600`.
- **Solo esa conexión.** La conexión por defecto y la que fuerza NativePHP no cambian.

### La configuración

| Clave | Valor | Para qué |
|---|---|---|
| `database` | vacío | `connect()` pone la ruta del home al abrir. Los tests ponen `:memory:` (ver [En los tests](#en-los-tests)). |
| `foreign_key_constraints` | `true` | SQLite trae las claves foráneas apagadas; con ellas, la base no acepta un servicio de un proyecto que no existe, y borrar un proyecto borra sus servicios. |
| `journal_mode` | `wal` | Modo [WAL](../glosario.md#wal): quien lee no espera a quien escribe. SQLite crea `-wal` y `-shm` junto a la base mientras hay conexiones abiertas. |
| `synchronous` | `normal` | El valor recomendado con WAL: menos esperas al disco. Tras un corte de luz se puede perder la última transacción confirmada, pero la base no se corrompe. |
| `busy_timeout` | `5000` | Si otra conexión está escribiendo, espera hasta 5 segundos en vez de fallar al momento. |
| `transaction_mode` | `IMMEDIATE` | Cada transacción pide el permiso de escritura al empezar: una [transacción inmediata](../glosario.md#transaccion-inmediata). |

Son claves estándar de Laravel para SQLite: no hay código propio que las aplique.

### Varios procesos a la vez

Puede haber muchas conexiones abiertas a la vez al mismo archivo: cada petición de la app, cada comando del CLI, cada operación y el supervisor. SQLite deja leer a todas a la vez, pero **escribir solo a una**. No hace falta un candado propio para eso: el permiso de escritura es de SQLite, y dura lo que dura cada transacción, milisegundos.

```mermaid
sequenceDiagram
    participant A as Proceso A<br>(una petición de la app)
    participant S as dockyard.sqlite
    participant B as Proceso B<br>(un comando del CLI)
    A->>S: BEGIN IMMEDIATE<br>(toma el permiso de escritura)
    B->>S: SELECT …
    S-->>B: lee sin esperar (WAL)
    B->>S: BEGIN IMMEDIATE
    Note over B,S: espera, hasta 5 s (busy_timeout)
    A->>S: INSERT … y COMMIT
    S-->>B: permiso de escritura
    B->>S: UPDATE … y COMMIT
```

**Por qué transacciones inmediatas.** Con el modo por defecto de SQLite (`DEFERRED`), una transacción empieza leyendo y pide el permiso de escritura con su primera escritura. Si dos transacciones leen a la vez y luego las dos quieren escribir, SQLite hace fallar a una al momento, sin esperar el `busy_timeout`: esperar no serviría, porque cada una retiene lo que la otra necesita. Con `IMMEDIATE`, las dos piden el permiso al empezar y la segunda simplemente espera su turno.

Si la espera pasa de 5 segundos, empezar la transacción falla con `database is locked`. Laravel lo lanza como `PDOException`, no como `QueryException`, porque falla el `BEGIN`, no una consulta.

Dos reglas para quien escribe en la base:

- **Nunca una transacción abierta durante una llamada a [Docker](vision-general.md#docker).** Se guarda, se confirma y después se actúa. Una transacción que esperara a Docker retendría el permiso de escritura durante segundos, y los demás procesos esperarían o fallarían.
- **Disco local.** WAL necesita que todos los procesos compartan memoria con `-shm`, y eso no funciona en un volumen de red. Ajustes avisa si el home está en una carpeta de red o sincronizada (ver [Un home fuera de disco local](#un-home-fuera-de-disco-local)).

### Cómo se ven los cambios

La app no guarda el registro en memoria: cada render lo vuelve a leer (una consulta por proyectos y otra por complementos). Lo que hace falta es saber **cuándo** volver a pintar, porque el cambio puede venir de otro proceso: el CLI, una operación u otra ventana.

El supervisor mantiene abierta una segunda conexión a `dockyard.sqlite`, distinta de la que usa para leer y escribir, y le pregunta [`PRAGMA data_version`](../glosario.md#data-version) en cada comprobación. Ese número cambia cuando **otra** conexión confirma una escritura, así que cuentan las de todos los procesos, también las del propio supervisor. Si cambia, avisa a las ventanas. No hay tablas de eventos ni disparadores: es una consulta que no lee ninguna tabla. Los detalles, con el resto de lo que vigila, en [ciclo-de-vida.md](ciclo-de-vida.md#sincronización-de-las-ventanas).

Por eso importa **escribir solo lo que cambió**: cada escritura en la base refresca todas las ventanas. Guardar los servicios de un compose que no cambió no escribe nada, y volver a detectar el stack solo escribe si un manifiesto cambió de verdad (ver [proyectos.md](proyectos.md#detección-del-stack)).

### El esquema y las migraciones

Las tablas se crean con [migraciones](../glosario.md#migracion) de Laravel en `database/migrations/dockyard/`, una por tabla, más las que cambian datos ya guardados: la que olvida las lecturas del compose guardadas enteras (con el `environment` de cada servicio), para que cada proyecto vuelva a preguntar a Compose y se guarde solo lo que Dockyard lee, seguida de un `VACUUM` fuera de transacción para que el archivo no conserve esos bytes, y la que quita la columna `compose_file`, que nada leía. Van en su propia carpeta porque NativePHP y un `php artisan migrate` normal solo leen `database/migrations`: así nunca las ejecutan sobre otra base ni las apuntan como hechas en otro sitio.

**Por qué hay que migrar.** La base nace como un archivo vacío, y alguien tiene que crear las tablas: la primera vez que algo usa Dockyard en el equipo y, después, cuando una versión nueva cambie el esquema. NativePHP no lo hace: solo migra su propia base. Y el CLI puede ejecutarse antes de que la app haya arrancado nunca, o después de una actualización sin abrir la app. Por eso cada punto de entrada llama a `DockyardDatabase::ensureMigrated()`:

| Dónde | Cuándo | Si falla |
|---|---|---|
| [`NativeAppServiceProvider::boot()`](../../app/Providers/NativeAppServiceProvider.php) | Lo primero al arrancar la app, antes de abrir la ventana (ver [ciclo-de-vida.md](ciclo-de-vida.md#arranque)), y solo si la base se puede leer | Se registra en el log y el arranque sigue: la barra de menús tiene que poder salir y hacer el teardown. Lo que use la base fallará. |
| [`DockyardCommand::execute()`](../../app/Console/Commands/DockyardCommand.php) | Antes de cada comando `dockyard:*`: los del CLI y las operaciones | El comando muestra el error y sale con código de error; si lo lanzó la app (`--operation`), la operación queda como fallida con ese mensaje. El supervisor y `dockyard:teardown` siguen sin la base (`needsRegistry()`): la app tiene que poder salir y detener el router pase lo que pase. |

Las peticiones del panel no migran: cuando llegan, el arranque ya lo hizo. Antes de migrar, los dos puntos de entrada comprueban que la base se puede leer (ver [Una base que no se puede leer](#una-base-que-no-se-puede-leer)).

Como el script `dockyard` ejecuta el `artisan` de la app, el CLI trae las mismas migraciones que la app. Solo se desfasan si el script apunta a una copia antigua de la app (por ejemplo, tras moverla sin reinstalar el CLI) o si se vuelve a una versión anterior.

```mermaid
flowchart TD
    A[ensureMigrated] --> B{¿La base tiene migraciones<br>que este código no trae?}
    B -- Sí --> X[Error: este Dockyard es más<br>antiguo que su base]
    B -- No --> C{¿Falta alguna<br>por ejecutar?}
    C -- No --> Z[Nada que hacer]
    C -- Sí --> D{¿Base en memoria?}
    D -- Sí, en los tests --> M1[migrate]
    D -- No --> L[Esperar el candado de migración,<br>hasta 30 s]
    L -- No llega --> Y[Error: otro proceso<br>sigue actualizando la base]
    L -- Lo tiene --> E{¿Sigue faltando algo?<br>Otro proceso pudo migrar mientras tanto}
    E -- No --> R[Soltar el candado]
    E -- Sí --> M2[migrate] --> R
```

**La comprobación.** La hace el `Migrator` de Laravel, sin contador propio: compara los archivos de `database/migrations/dockyard/` (`getMigrationFiles()`) con las migraciones que la tabla `migrations` de la propia base apunta como ejecutadas (`getRan()`). Son dos consultas pequeñas y una lectura de la carpeta, así que se puede hacer en cada comando. Una migración ejecutada que el código no conoce significa que la migró un Dockyard más nuevo: el comando se niega con «This copy of Dockyard is older than its database. Update Dockyard, or reinstall the `dockyard` command from Dockyard's settings.»

**Migrar** es `migrate --database=dockyard --path=database/migrations/dockyard --realpath --force`, el comando de Laravel. Si termina con error, `ensureMigrated()` lanza «Could not update the Dockyard database» con su salida.

En la práctica se migra en dos momentos: la primera vez que un proceso abre una base vacía y la primera vez tras una actualización que traiga migraciones nuevas.

**Cómo evoluciona el esquema.** Hasta la primera versión publicada, un cambio de esquema edita las migraciones originales en lugar de añadir otras, y quien desarrolla borra su base: no hay instalaciones que conservar. Desde la primera versión publicada, cada cambio es una migración nueva que no se edita después, y tiene que poder aplicarse sobre una base con datos:

- Añadir una columna: con valor por defecto o que admita vacío, porque las filas existentes no la tienen.
- Cambiar o quitar una columna: en SQLite puede obligar a rehacer la tabla. Después hay que comprobar que siguen sus índices, también el parcial del servicio web, que Laravel no crea (lo cubre el test «a project has one web service at most»).
- Un dato que se pueda calcular (el stack, los servicios detectados) no necesita migrarse: basta con dejarlo vacío y que Dockyard lo vuelva a leer.

Un Dockyard antiguo se niega a usar una base que ya migró uno más nuevo, así que volver a una versión anterior exige restaurar un respaldo de antes de actualizar (ver [Cómo se respalda](#cómo-se-respalda)).

### El candado de migración

SQLite y las transacciones ya protegen los datos. El candado evita otra cosa: que dos procesos migren a la vez y uno falle. Sin él, si la app y un `dockyard link` arrancan justo cuando falta una migración, los dos deciden migrar. SQLite los pone en fila, pero el segundo ya había decidido qué ejecutar: al llegarle el turno, vuelve a crear una tabla que el primero acaba de crear y falla con `table … already exists`. La base queda bien, pero el usuario ve un error en su primer comando.

Con el candado, el segundo espera, vuelve a comprobar y sigue sin error:

```mermaid
sequenceDiagram
    participant A as La app (arranque)
    participant L as Candado<br>(~/.dockyard/locks)
    participant S as dockyard.sqlite
    participant B as dockyard link
    A->>S: ¿falta algo? Sí
    B->>S: ¿falta algo? Sí
    A->>L: tomar
    L-->>A: concedido
    B->>L: tomar
    Note over B,L: espera, hasta 30 s
    A->>S: ¿sigue faltando? Sí: migrate
    A->>L: soltar
    L-->>B: concedido
    B->>S: ¿sigue faltando? No
    B->>L: soltar
    Note over B: sigue con su comando
```

**Dónde vive.** Es un [candado atómico](../glosario.md#candado-atomico) de la caché de Laravel (`FileStore::lock()`), con la clave `registry-migration`, en un almacén de archivos dentro de `~/.dockyard/locks/` (`DockyardDatabase::migrationLock()`). No sirven las otras opciones de Laravel:

- **`Cache::lock()` o `migrate --isolated`** usan el almacén de caché por defecto, que guarda en la base por defecto: la de NativePHP en la app y `database/database.sqlite` en el CLI. Cada uno vería su propio candado.
- **Un almacén `database` sobre la conexión `dockyard`** guardaría el candado en la propia base, pero necesita la tabla `cache_locks`, que no existe hasta migrar. Y el candado es justo para migrar.

**Cuánto dura.** Quien espera, espera hasta 30 segundos y después falla con «Another Dockyard process is still updating the database. Try again in a moment.» El candado caduca a los 60 segundos aunque nadie lo suelte: si el proceso que migraba muere a mitad, los demás pueden seguir después de ese tiempo. Migrar las tablas del registro tarda milisegundos.

**Cuándo importa.** Solo en esos dos momentos en que se migra, y solo si dos procesos arrancan a la vez. Dentro de la app no pasa: el arranque migra antes de lanzar el supervisor y las operaciones. Una base en memoria no toma candado: nadie más puede verla.

### En los tests

Cada test tiene su base del registro en memoria (`:memory:`), migrada al prepararse en `Tests\TestCase`: cada test, y cada proceso del paralelo, tiene la suya y no deja nada en disco. Los tests de la propia base (la conexión, `ensureMigrated()` con dos procesos, el rechazo de un esquema más nuevo) y los de `data_version` usan el archivo del home temporal del test: una segunda conexión a `:memory:` abriría otra base vacía. Los de migraciones usan unas de prueba en `tests/Fixtures/migrations`. Cada modelo tiene su [factory](../glosario.md#factory) en `database/factories`. Cómo se hace: [guias/pruebas.md](../guias/pruebas.md#lo-que-aísla-teststestcase).

## Cómo se respalda

Dockyard no hace copias por su cuenta. Respaldar una instalación es guardar lo que no se puede reconstruir: lo que dice «No» en la columna «¿Se reconstruye?» de [Qué hay dentro](#qué-hay-dentro). Los pasos para respaldar y restaurar están en el manual: [Respaldar](../manual/datos-y-respaldo.md#respaldar) y [Restaurar](../manual/datos-y-respaldo.md#restaurar).

**La base no se copia como un archivo cualquiera mientras algo la tiene abierta.** En modo WAL, las últimas escrituras confirmadas pueden estar todavía en `dockyard.sqlite-wal` y no en `dockyard.sqlite`. Copiar solo el primero pierde esas escrituras, y copiar los dos mientras otro proceso escribe puede dar una pareja que no casa. Por eso el manual da dos formas: con la app abierta, `.backup` de `sqlite3`, que hace una copia consistente aunque otros procesos escriban; con todo cerrado, una copia de la carpeta, porque al cerrarse la última conexión SQLite pasa el WAL a la base y borra `-wal` y `-shm`. Por lo mismo, una copia de Time Machine o de una carpeta sincronizada hecha con la app abierta puede quedarse sin las últimas escrituras.

El `sqlite3` que trae macOS deja `-wal` vacío y `-shm` al salir, aunque no quede nada por pasar a la base: es una opción de la compilación de Apple y no afecta a la copia.

**En modo administrado, copiar el home entero incluye `colima/`:** el disco de la máquina de Dockyard, de varios GB, que cambia mientras la máquina está en marcha. No se reconstruye, pero tampoco se respalda copiándolo: el manual lo excluye, y si se pierde, el asistente vuelve a crear la máquina.

**Al restaurar a mano**, los `-wal` y `-shm` de la base que se sustituye se borran antes, porque SQLite los aplicaría sobre la copia, y después `sync` reescribe desde la base los sitios y los composes de los complementos. Los overrides se reescriben al iniciar cada proyecto. Con la base ilegible, la pantalla de recuperación lo hace por su cuenta (ver [Una base que no se puede leer](#una-base-que-no-se-puede-leer)).

Una copia de un Dockyard anterior se migra sola al abrirla. Una de un Dockyard más nuevo se rechaza (ver [El esquema y las migraciones](#el-esquema-y-las-migraciones)). Los datos de los complementos están en volúmenes de Docker, no en el home.

## Una base que no se puede leer

Si `dockyard.sqlite` no abre o está dañada (un disco que falla, una copia a medias, un archivo que no es una base), Dockyard no sigue como si nada: todo lo que lee el registro fallaría sin explicar por qué.

**Cómo se detecta.** `DockyardDatabase::problem()` abre la base y ejecuta `PRAGMA quick_check(1)`: un archivo que no es una base abre bien y solo falla en la primera consulta. Lo comprueban:

| Dónde | Qué pasa con la base ilegible |
|---|---|
| El arranque de la app | No migra ni inicia el router (el router, al arrancar, rehace los sitios desde la base). Sí lanza el supervisor, para que la app pueda salir. |
| Cada página de la ventana (middleware `EnsureRegistryIsReadable`) y el panel de la barra de menús | La ventana lleva a `/recovery`; el panel muestra una línea que remite a ella. |
| Cada comando `dockyard:*` | Falla con «Dockyard cannot read its database […]. Open the Dockyard app to restore a backup or start with an empty one.». El supervisor y el teardown siguen: el teardown detiene el router y deja un [aviso](operaciones.md#avisos) de que los proyectos y complementos siguen en marcha, porque sin la base no sabe cuáles son. |

**La pantalla de recuperación** (`App\Livewire\RegistryRecovery`, patrón [«Recuperar la base del registro»](../diseno/patrones.md#recuperar-la-base-del-registro)) ofrece dos salidas; lo que ve el usuario, con sus textos, está en el [manual](../manual/datos-y-respaldo.md#recuperar-el-registro). Las dos las hace [`Database\RegistryRecovery`](../../app/Dockyard/Database/RegistryRecovery.php):

- **Restaurar una copia.** Se copia dentro del home y se comprueba ahí, sin tocar el original: que abre, que pasa el `quick_check`, que tiene las tablas de Dockyard y que no trae migraciones que este código no conoce. Una copia que no cumple se rechaza sin cambiar nada.
- **Empezar de cero:** una base vacía.

En los dos casos, la base ilegible y sus `-wal`, `-shm` y `-journal` se apartan como `dockyard.damaged-<fecha>.sqlite`, nunca se borran: puede quedar algo que rescatar. La fecha va en la hora local del equipo, que `Host::timezone()` lee de `TZ` o de `/etc/localtime`, porque la app corre en UTC. Después se migra la base nueva y se ejecuta `sync`, que rehace los sitios y los composes de los complementos. La pantalla de recuperación solo cambia la base en la petición (`Dockyard::restoreRegistryFile()` o `startRegistryFileOver()`) y lanza `dockyard router sync` como operación, que avisa si falla. El supervisor reconoce el archivo nuevo por su inodo y vuelve a conectarse, así que las ventanas siguen enteradas de los cambios.

## Un home fuera de disco local

WAL necesita que todos los procesos vean la misma memoria compartida (`-shm`), y eso solo funciona en un disco local. En un volumen de red, o en una carpeta que sincroniza un servicio en la nube, la base se puede dañar o quedarse bloqueada.

Ajustes lo avisa; qué ve el usuario y qué servicios se reconocen está en el [manual](../manual/datos-y-respaldo.md#carpeta-en-icloud-o-en-red). Cómo se detecta:

- **Volumen de red:** `Host::isOnNetworkVolume()` pregunta a `df` y `mount`: un volumen sin la marca `local` es de red.
- **Carpeta sincronizada:** para el sistema son locales, así que [`SyncedFolder`](../../app/Dockyard/Support/SyncedFolder.php) las reconoce por la ruta: `~/Library/Mobile Documents/` (iCloud Drive), `~/Library/CloudStorage/` y, en cualquier punto de la ruta, una carpeta con el nombre de un servicio. Por eso no reconoce una carpeta sincronizada que conserva sus rutas de siempre.

## Permisos

El registro, los composes, los overrides, las credenciales y los logs llevan a menudo secretos, así que el home es solo del usuario:

- **Carpetas en `0700`**, creadas por `Paths::ensure()` y `PrivateFile`.
- **Archivos en `0600`.** Todos se escriben con [`PrivateFile::put()`](../../app/Dockyard/Support/PrivateFile.php), que restringe el [`umask`](../glosario.md#umask) a `0077` solo mientras escribe: el archivo nace con su permiso final, sin un momento en que otro usuario pueda abrirlo. Un `umask` para todo el proceso lo heredarían el editor y los demás programas que lanza Dockyard, y todo lo que el usuario creara desde ellos saldría privado.
- **Un archivo que ya existe conserva sus permisos.** `PrivateFile::put()` solo los fija al crearlo.
- **La base del registro** nace en `0600` con `PrivateFile::create()`, que crea un archivo vacío con el mismo `umask` restringido y no toca uno que ya existe. SQLite da a `-wal` y `-shm` los permisos de la base.
- **La excepción es `shell/laravel.sh` (`0644`):** lo leen los usuarios de los contenedores y no lleva secretos.
- **Los certificados** los escribe mkcert, que corre en el Mac y no en un contenedor, con sus propios permisos; los protege la carpeta `certs/` en `0700`.
- **Los `.lock` de las operaciones y de las miniaturas** se crean vacíos con `PrivateFile::create()` al tomar el candado (`flock`).
- **Los candados de `locks/`** los escribe la caché de Laravel con sus permisos normales: solo guardan un identificador de su dueño, y la carpeta es `0700`.

## Los stubs publicados

Las definiciones de los contenedores que usa Dockyard son [stubs](../glosario.md#stub): archivos `.stub` en [stubs/](../../stubs), con marcadores `{{ nombre }}`. [`Stubs`](../../app/Dockyard/Support/Stubs.php) los publica en `~/.dockyard/stubs` con las mismas carpetas y los lee: usa el publicado si existe y el de la app si no.

| Carpeta | Qué define | Quién lo usa |
|---|---|---|
| `addons/` | El compose de cada tipo de complemento | [`AddonCompose`](complementos.md#su-compose) |
| `compose/` | Los borradores para carpetas sin compose | [`ComposeTemplate`](compose.md#compose-generado) |
| `router/` | El compose del router y el Dockerfile de la imagen de las miniaturas | [`RouterStack`](router.md#el-stack) |

**Cuándo se publican.** Al abrir la app (`NativeAppServiceProvider::boot()`) y antes de cada comando `dockyard:*` (`DockyardCommand::execute()`), como la base del registro: el CLI puede correr antes que la app, o tras una actualización sin haberla abierto. Sin nada que hacer, `Stubs::publish()` solo lee los stubs, que son pocos y pequeños. Si algo falta o cambió, toma `state/_stubs.lock` y vuelve a mirar, así que dos procesos a la vez no se pisan. Si no se puede publicar, se anota en el log y Dockyard sigue con los suyos.

**Qué se actualiza.** `state/_stubs.json` guarda el hash de cada stub tal como se publicó:

- el que falta se publica, también si el usuario lo borró: así se vuelve al original;
- el que conserva ese hash no se ha tocado y se sustituye por el de la versión nueva;
- cualquier otro lo editó el usuario y no se toca nunca. Sin el manifiesto, uno distinto del de la app cuenta como editado. `dockyard doctor` lista los editados.

Un stub editado sigue con la imagen que tenía aunque la versión nueva la cambie: los marcadores que usaba conservan su sentido. Por eso `RouterStack` aún da valor a `{{ playwright_image }}`, que ya no aparece en el Dockerfile de las miniaturas.

**Rellenar un stub.** `render()` cambia los marcadores en una sola pasada, así que un valor que parezca un marcador se queda como está. Quien llama entrega cada valor ya seguro para su sitio: en los complementos, un escalar de YAML completo, con comillas si las necesita. Un stub que no se puede leer, al que le falta un marcador obligatorio, que tiene uno desconocido o que no da un compose válido lanza una `DockyardException` con su ruta y cómo volver al original. Ocurre antes de escribir nada. El error del YAML cita el stub, no los valores, que pueden ser contraseñas.

## Escrituras atómicas

Una [escritura atómica](../glosario.md#escritura-atomica) escribe en un archivo temporal junto al destino (`<archivo>.<aleatorio>.tmp`) y lo renombra encima: quien lee, sea la app, el CLI o el supervisor, ve el archivo viejo o el nuevo, nunca uno a medias. Lo hace `PrivateFile::replace()`, y `JsonFile::write()` lo usa siempre. La base no necesita esto: SQLite ya hace atómica cada transacción.

**Es atómico todo lo que Dockyard genera:** los JSON (ajustes, operaciones, marca de salida), las miniaturas, los sitios y las directivas aplicadas, los overrides, los composes generados y de complementos y los archivos del [router](../glosario.md#router). Así Caddy o Compose nunca leen uno a medias. Si el renombrado falla, `replace()` borra el temporal y lanza un error. El archivo nuevo es siempre `0600`.

Dos archivos se escriben sobre el mismo archivo a propósito, con `PrivateFile::put()`: `router/Caddyfile` y `shell/laravel.sh`. Un contenedor los monta uno a uno, y un contenedor que monta un solo archivo sigue viendo el viejo si se sustituye por otro.

**Un JSON dañado se aparta.** `JsonFile::read()` devuelve el valor por defecto si el archivo no existe, también si otro proceso lo borra mientras se lee. Si existe pero no es un objeto o una lista JSON, también, pero antes lo renombra a `<archivo>.damaged` (`<archivo>.damaged-2` y siguientes si ya hay uno apartado; cada nombre se reserva creándolo en exclusiva, así que dos procesos que apartan a la vez nunca eligen el mismo), lo registra en el log y deja un aviso en `Warnings`: un comando lo muestra al terminar y lo guarda en su operación. Así el siguiente guardado, por ejemplo de Ajustes, no pisa lo que tenía, y el usuario puede recuperarlo. Si ya están ocupados todos los nombres hasta `<archivo>.damaged-100`, el archivo se queda donde está y solo se registra en el log. `JsonFile::write()` falla antes de tocar el archivo si los datos no se pueden codificar.

**Escribir solo si cambia.** Los sitios, los archivos del router y el perfil de shell se comparan con lo que ya hay antes de escribir. Así no cambian la [huella](../glosario.md#huella) que vigila el supervisor ni provocan recargas de Caddy sin motivo.

## Leer y escribir a la vez

En la base, SQLite ordena las escrituras (ver [Varios procesos a la vez](#varios-procesos-a-la-vez)). Un cambio guarda solo las columnas que cambian, así que la app y el CLI pueden tocar a la vez campos distintos del mismo proyecto. Si dos procesos registran el mismo slug o la misma carpeta, la base rechaza el segundo y `link()` lo explica; lo mismo con dos complementos que toman el mismo nombre.

En los archivos no hay tanto cuidado. Los ajustes sí tienen candado: `Settings` lee `config.json`, cambia sus claves y lo vuelve a escribir con `state/_settings.lock` tomado (sin que lo hereden los procesos que lance), así que un guardado de Ajustes y una operación que cambia el modo a la vez no deshacen la clave del otro. Si el candado sigue tomado a los 2 segundos, quien lo tiene está atascado: el guardado sigue sin él y lo anota como aviso en el log. Con el candado, el guardado vuelve a comprobar que `http_port` y `https_port` no sean el mismo puerto con lo que `config.json` tiene en ese momento, por si otro proceso guardó el otro puerto entre tanto. Los otros candados de archivo son el de las miniaturas (`flock` por proyecto, ver [miniaturas.md](miniaturas.md#la-captura)), el de iniciar el router (ver [router.md](router.md#arrancar-y-detener)), el de crear la CA local (ver [https.md](https.md#mkcert-en-el-equipo)), el de la creación de `app.key` y el de migrar la base del registro (ver [El candado de migración](#el-candado-de-migración)).

Nada se guarda en memoria entre peticiones: cada render vuelve a leer el registro, los ajustes y el estado de las operaciones. Dentro de un proceso, `Settings` guarda lo que leyó mientras `config.json` sea el mismo archivo (mismo inodo, tamaño y fecha): cada guardado lo sustituye por uno nuevo, así que un proceso largo como el supervisor ve lo que guardan los demás. Los logs se leen desde el final (ver [operaciones.md](operaciones.md#el-log)).

## Qué se borra y cuándo

- **Quitar un proyecto** (`Dockyard::unlink()`) borra su fila y, con ella, las de sus servicios; además, su sitio, su [copia aplicada](../glosario.md#copia-aplicada) y sus directivas, su override, su [override personalizado](../glosario.md#override-personalizado), su compose generado, sus certificados, su miniatura y su candado, y el estado y el log de sus operaciones y de las de su miniatura; si estaba compartido, deja de estarlo. Lo mismo desde la app que desde el CLI: en el home solo quedan los archivos de los candados de sus operaciones, que otro proceso puede tener tomados (ver [operaciones.md](operaciones.md#el-candado)). Los volúmenes y las imágenes de Docker solo se borran si Dockyard generó su compose (ver [proyectos.md](proyectos.md#quitar)).
- **Renombrar** borra lo del slug viejo, también el estado y el log de sus operaciones, y mueve el override personalizado, las directivas, el compose generado y la miniatura al nuevo.
- **Eliminar un complemento** borra su fila de la base, su compose, su sitio y el estado y el log de su operación; su volumen de datos solo con «Borrar también los datos» (`--purge`).
- **Una base ilegible** nunca se borra: al recuperar el registro se aparta con la fecha en el nombre (ver [Una base que no se puede leer](#una-base-que-no-se-puede-leer)). Tampoco un JSON dañado, que se aparta como `<archivo>.damaged` sin pisar uno apartado antes.
- **Solo `logs/watchdog.log` se recorta.** Cada operación reescribe su log al lanzarse, así que no crece; el del watchdog crece un poco en cada arranque de la app, y al lanzar el watchdog se recorta a sus últimas líneas (64 KiB).
- **La base no se compacta.** Las filas borradas dejan un hueco que SQLite reutiliza en las escrituras siguientes.

## Fuera del home

Dónde está cada pieza que Dockyard deja fuera del home lo dice el [manual](../manual/datos-y-respaldo.md#fuera-de-la-carpeta). Aquí, quién la escribe:

| Qué | Quién |
|---|---|
| Caché y sesiones de Laravel | Laravel, en la conexión por defecto, que no es la de la base del registro (ver [Por qué una base propia](#por-qué-una-base-propia-y-no-la-de-nativephp)). El script `dockyard` hace que el CLI use la misma que la app (ver [cli.md](cli.md#el-script)). Lo único de Dockyard que va ahí es la marca de que la ventana principal está abierta (`MainWindow`), que solo usa la app. |
| Log de Laravel | Laravel, en la carpeta de datos de la app; también el del CLI, que recibe esa carpeta del script. Con `native:run`, ver [desarrollo](../guias/desarrollo.md). |
| Apariencia y tamaño de la ventana | Las ventanas, en el almacenamiento de Electron (ver [interfaz.md](interfaz.md#apariencia)) |
| Volúmenes de Docker, la red `dockyard` y las imágenes que construye Dockyard | Docker; en [modo administrado](../glosario.md#modos-del-entorno), dentro de la máquina de Dockyard (`colima/`) |
| La confianza en la CA | macOS (ver [https.md](https.md#confiar-en-la-ca)) |
| El script `dockyard` | `Host::installCli()` (ver [cli.md](cli.md#instalarlo)) |
| El LaunchAgent que abre Dockyard al iniciar sesión | `LoginItem`; si está desactivado, lo dice `launchctl print-disabled` (ver [ciclo-de-vida.md](ciclo-de-vida.md#abrir-al-iniciar-sesión)) |
