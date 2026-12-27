# CLI `dockyard`

Cómo funciona el comando `dockyard` de la terminal: qué es el script que se instala, cómo traduce cada orden a un comando artisan y cómo sabe sobre qué [proyecto](../glosario.md#proyecto) actuar desde la carpeta actual. Sirve a quien toca [CliScript](../../app/Dockyard/Cli/CliScript.php) o los comandos de [app/Console/Commands](../../app/Console/Commands), y a quien no entiende por qué `dockyard` no encuentra un proyecto.

Lo que ve y puede cambiar quien usa la app está en el manual: [el comando `dockyard`](../manual/cli.md).

Las órdenes de usuario están en el [manual](../manual/cli.md#órdenes); aquí, [los comandos internos](#los-comandos) y cómo el script llama a artisan.

## Los comandos

Los comandos artisan que el script `dockyard` no ejecuta: solo los lanza la app. Los que sí ejecuta, con sus argumentos y opciones, están en la tabla del [manual](../manual/cli.md#órdenes).

<!-- commands:start -->
| Comando | Qué hace |
|---|---|
| `dockyard:supervise --tick=500` | Interno: proceso hijo de NativePHP que sincroniza las ventanas y ejecuta la salida desde la barra de menús; al arrancar lanza el *watchdog* (`dockyard:watchdog`); `--tick` son los milisegundos entre comprobaciones |
| `dockyard:install-cli --path= --print` | Instala el script `dockyard` (por defecto en `/usr/local/bin`) |
| `dockyard:runtime {action=status} --cpus= --memory= --disk= --mount= --mode=` | Interno: sin orden en el script `dockyard`; la app lo lanza como la operación `runtime`. `status` (sin acción) dice el modo del entorno de contenedores, las carpetas compartidas y, en modo administrado, el estado y los recursos de la máquina de Dockyard; `create` la crea (con los recursos propuestos para el equipo si no se dan), la inicia y pasa a usarla; `start`, `stop` (detiene antes proyectos, complementos y router), `restart`, `recover` (la inicia tras una caída y vuelve a iniciar lo que estaba en marcha), `configure` (la reinicia con otros recursos y carpetas compartidas, `--mount` por carpeta, sin ninguno conserva las que comparte; si no arranca, vuelve a los anteriores), `use --mode=` (cambia de modo, deteniendo antes lo que corre en el Docker que se deja) y `delete` (con sus contenedores, imágenes y volúmenes; vuelve al Docker del usuario) |
| `dockyard:watchdog {pid} --tick=1000` | Interno: el *watchdog* que lanza `dockyard:supervise` como proceso aparte. Vigila el proceso de la app (no su puerto, que un diálogo nativo abierto deja sin responder) y, cuando termina sin pasar por la salida de la barra de menús (⌘Q, un fallo), hace el teardown; `--tick` son los milisegundos entre comprobaciones |
| `dockyard:launch` | Interno: sin orden en el script `dockyard`; la app lo lanza como la operación `launch` al abrirse. Espera un teardown en curso, despierta Docker y lo espera (`dockyard.launch.docker_timeout`), inicia el router si arranca al abrir y lanza los complementos y después los proyectos marcados, cada uno como su propia operación; falla si Docker no responde o si algo marcado no se inició |
| `dockyard:setup --mode= --cpus= --memory= --disk= --tunnel= --upgrade` | Interno: sin orden en el script `dockyard`; el asistente de primer uso lo lanza como la operación `setup`. Instala con Homebrew lo que le falta al equipo para el modo dado (`external` o `managed`): Homebrew si falta, la lista fija de fórmulas y, en modo administrado, al final crea la máquina con los recursos dados (los propuestos para los que falten) o la inicia si está detenida. Con `--tunnel=cloudflare` o `--tunnel=ngrok` instala además, lo último, ese túnel para compartir proyectos. Se puede repetir: solo hace lo que sigue faltando. Con `--upgrade`, en lugar de instalar, actualiza solo las fórmulas que instaló Dockyard; si entre ellas está Colima y la máquina de Dockyard está en marcha, la detiene antes, con lo que corre en ella, y lo vuelve a iniciar después |
| `dockyard:probe {slugs?*}` | Interno: el supervisor lo lanza como proceso hijo para comprobar a la vez si responden los sitios de los proyectos en marcha, sin esperarlos él (ver [ciclo-de-vida.md](ciclo-de-vida.md#los-sitios)); imprime el resultado de cada sitio en JSON, por slug |
| `dockyard:resume {slug?}` | Interno: sin orden en el script `dockyard`; `launch` y la recuperación de la máquina lo lanzan como la operación `project:<slug>`. Inicia el proyecto como `dockyard:up`, sin los servicios que el usuario detuvo a mano (ver [proyectos.md](proyectos.md#detener-un-solo-servicio)) |
<!-- commands:end -->

La primera columna de las dos tablas se genera desde las firmas con `php artisan docs:commands` (ver [abajo](#los-comandos-por-dentro)) y no se edita a mano; «Qué hace» sí, y un comando nuevo aparece con su descripción en inglés hasta que se escriba la suya. Un test falla si alguna tabla no coincide con las firmas.

Con `{slug?}` o `{slug?*}` omitido, el proyecto se resuelve desde el directorio actual (`--cwd`, que el CLI pasa automáticamente). La tabla omite dos opciones internas: `--cwd=` y `--operation=<key>`, con la que un comando lanzado en segundo plano reporta su resultado.

## El script

`dockyard` es un script `sh` que genera `CliScript::render()`. No es un programa aparte: cada orden termina en un `php artisan dockyard:…` de la propia app, con su PHP y su `artisan`. Por eso el CLI funciona con la app abierta o cerrada y ve el mismo estado: los dos leen y escriben el [home de Dockyard](../glosario.md#home-de-dockyard) (ver [persistencia.md](persistencia.md)).

El script lleva estos valores fijados al instalarlo:

| Variable | Valor | Por qué |
|---|---|---|
| `PHP_BIN` | `PHP_BINARY` de la app | La app empaquetada trae su propio PHP, que no está en el `PATH`. |
| `ARTISAN` | `base_path('artisan')` | El `artisan` de la app, dentro del bundle. |
| `DOCKYARD_HOME` | El home que usa la app, salvo que la terminal ya tenga uno definido y no vacío | Para que el CLI vea el mismo estado aunque la app use un home distinto del de fábrica. El de la terminal gana para poder apuntar el CLI a otro home sin reinstalarlo, como al probar con uno temporal. |
| `LARAVEL_STORAGE_PATH` | `storage_path()` de la app | En la app empaquetada, NativePHP da a sus procesos una carpeta de datos (`~/Library/Application Support/Dockyard`), pero no al CLI. Sin ella el CLI escribiría su log dentro del paquete. |
| `DB_CONNECTION` y `DB_DATABASE` | `sqlite` y el archivo de la conexión por defecto de la app | La base de Laravel de la app (caché y sesiones, no el registro): el CLI comparte con ella la caché, donde la app guarda el idioma del sistema. |

Estos tres últimos se fijan siempre, aunque la terminal tenga otros: un `DB_DATABASE` exportado para otro proyecto no debe llegar a Dockyard. Por lo mismo, antes de llamar a `artisan` el script borra `APP_ENV`, `APP_DEBUG`, `CACHE_STORE`, `APP_NAME`, `CACHE_PREFIX`, `DB_CACHE_CONNECTION`, `DB_CACHE_TABLE`, `APP_LOCALE`, `LOG_CHANNEL` y `LOG_LEVEL`, para que tomen el mismo valor que en la app y no el de una terminal preparada para otro proyecto: el del `.env` de la app o, si no lo trae, el valor por defecto de `config/`. En el repositorio, el `.env` fija `APP_ENV` y `APP_DEBUG`; en la app empaquetada no los trae, así que quedan en `production` y `false`, los mismos que NativePHP da a la app. Un `APP_ENV`, el `.env` que se carga; `APP_NAME`, `CACHE_PREFIX` o los `DB_CACHE_*`, la caché que el CLI comparte con la app (el CLI no vería lo que la app guarda); `APP_LOCALE`, el idioma de reserva, y los `LOG_*`, dónde y cuánto se registra. Todos van entre comillas simples escapadas: una ruta con espacios o comillas no rompe el script. Si la app cambia de sitio, las rutas dejan de valer y hay que reinstalar el CLI desde Ajustes: antes de cualquier orden, el script comprueba que su PHP y su `artisan` siguen ahí y, si no, sale con 1 y lo dice («The Dockyard app this command was installed from is no longer there…»).

`run()` usa `exec`: el proceso de PHP sustituye al del script, así que el código de salida de `dockyard` es el del comando.

Como cada orden arranca el Laravel de la app, cada una pasa por [`DockyardCommand`](../../app/Console/Commands/DockyardCommand.php), que antes de ejecutarla pone al día la [base del registro](../glosario.md#base-del-registro). El CLI puede ser lo primero que use Dockyard en el equipo, o ejecutarse tras una actualización sin abrir la app, y en los dos casos crea o actualiza las tablas él mismo. Si no puede, la orden falla con el motivo. El detalle, en [persistencia.md](persistencia.md#el-esquema-y-las-migraciones).

### Instalarlo

La fila «Comando dockyard» de Ajustes y `dockyard:install-cli` llaman a `Host::installCli()` con el script y la ruta `config('dockyard.cli_path')`, o `DOCKYARD_CLI_PATH`. No va en `/usr/bin` porque SIP lo protege en macOS. Dónde queda y cuándo pide contraseña está en el [manual](../manual/cli.md#instalar-el-comando).

- Si la carpeta y el archivo se pueden escribir, lo escribe directamente con permisos `0755`.
- Si no, usa `osascript … with administrator privileges`, que muestra el diálogo de contraseña de macOS. El contenido viaja dentro del propio comando privilegiado (en base64) y root lo escribe en un temporal junto al destino antes de moverlo: no hay ningún archivo intermedio que otro proceso del usuario pueda cambiar mientras el diálogo está abierto (ver el [modelo de seguridad](../manual/seguridad.md)).

`dockyard:install-cli --print` muestra el script sin instalarlo.

### Saber si está al día

La comprobación «Comando dockyard» (la del asistente, Ajustes y `dockyard doctor`) genera el script de la app que la ejecuta y lo compara con el instalado (`Host::isCliInstalled()`). Si no coinciden, [`InstalledCli`](../../app/Dockyard/Cli/InstalledCli.php) lee del instalado su `PHP_BIN` y su `ARTISAN` para decir por qué, y la fila ofrece «Reinstalar…» (`CheckFix::ReinstallCli`):

| Lo instalado | Qué dice |
|---|---|
| No es un script de Dockyard (no tiene esas variables) | Que hay otra cosa en esa ruta y que reinstalar la sustituye |
| Su PHP o su `artisan` ya no existen | Que apunta a un Dockyard que ya no está en su sitio (el `.app` que lo contenía): se movió o se borró, y el comando falla |
| Su `artisan` es el de otra copia de Dockyard | Qué copia ejecuta (su `.app`, o la carpeta de `artisan` fuera de un paquete, en desarrollo) |
| Su `artisan` es el de esta app | Que es de otra versión: la app se actualizó y la plantilla cambió |

Es un aviso, no un fallo: Dockyard funciona sin el CLI, así que `dockyard doctor` sigue saliendo con 0. Cuando la app se mueve, `doctor` no llega a ejecutarse desde el comando instalado; lo avisa el propio script.

## Órdenes

Cada orden del script y el comando artisan que ejecuta. Sus alias están en el [manual](../manual/cli.md#alias) y el proyecto sobre el que actúa cada una, en [Sobre qué proyecto actúa](../manual/cli.md#sobre-qué-proyecto-actúa).

| Orden | Ejecuta |
|---|---|
| `link` | `dockyard:link --cwd="$PWD" …` |
| `check` | `dockyard:check "$PWD" …` |
| `unlink`, `rename`, `update`, `service`, `up`, `down`, `restart`, `secure`, `apply`, `cancel`, `autostart`, `snapshot` | `dockyard:<orden> --cwd="$PWD" …` |
| `unsecure` | `dockyard:secure --cwd="$PWD" --off …` |
| `exec`, `artisan` | `dockyard:exec` o `dockyard:artisan --cwd="$PWD" --service= --user= [--interactive] [--tty] [--detach] [--container-env=…] [--workdir=] -- …` |
| `shell [servicio]` | `dockyard:exec --cwd="$PWD" --service=<servicio>` |
| `compose`, `ps`, `logs` | `dockyard:compose --cwd="$PWD" -- …` (`ps` y `logs` añaden su subcomando) |
| `composer`, `node`, `npm`, `npx`, `tool [herramienta]` | `dockyard:tool --cwd="$PWD" -- [herramienta] …` |
| `list`, `router`, `teardown`, `addon`, `db`, `volumes`, `ca`, `config`, `doctor` | `dockyard:<orden> …` |
| `trust`, `untrust` | `dockyard:ca trust …` o `dockyard:ca untrust …` |
| `help` o nada | La ayuda del script |

Una orden desconocida sale con error y remite a `dockyard help`. `dockyard:install-cli`, `dockyard:supervise`, `dockyard:watchdog`, `dockyard:probe`, `dockyard:runtime`, `dockyard:launch` y `dockyard:setup` no tienen orden en el script. Por eso están en la [tabla de esta página](#los-comandos) y no en la del manual: `docs:commands` reparte los `dockyard:*` según el script los ejecute o no.

**El CLI no administra el entorno de contenedores.** `dockyard:runtime`, que crea, inicia, detiene y elimina la [máquina de Dockyard](../glosario.md#maquina-administrada), solo lo lanza la app, como operación (ver [entorno-de-contenedores.md](entorno-de-contenedores.md#qué-se-puede-hacer-con-ella)). Ninguna orden inicia Docker: si no responde, `up` falla sin lanzar nada y, en [modo administrado](../glosario.md#modos-del-entorno), el error dice que la máquina está detenida y que se inicia abriendo Dockyard. Con la app cerrada y la máquina en marcha, el CLI funciona igual.

**`autostart` solo escribe el registro.** Marca un proyecto, o un complemento con `--addon=`, para que la app lo inicie al abrirse; `--off` lo desmarca. No inicia nada ni toma el candado de una operación (ver [ciclo-de-vida.md](ciclo-de-vida.md#el-arranque-automático)).

**`exec` y `artisan` leen sus opciones antes del comando:** `-s`/`--service` y `-u`/`--user`, y las de `docker exec`: `-i`/`--interactive`, `-t`/`--tty` (también juntas, `-it` o `-ti`), `-d`/`--detach`, `-e`/`--env` y `-w`/`--workdir`; las que llevan valor, aparte o con `=`. El script deja de buscar opciones en el primer argumento que no lo es, o tras `--`, así que `dockyard exec ls -la` pasa `-la` a `ls` y no al script. `-e` se traduce a `--container-env=`, porque `--env` es una opción global de artisan (el entorno de Laravel). `artisan` no tiene `-d`, `-e` ni `-w`: artisan las rechaza como opciones desconocidas.

**`link` y el compose** (igual que la app): una carpeta sin compose se registra con uno [generado](../glosario.md#compose-generado), sin preguntar. Una carpeta con compose propio que no está registrada avisa y pregunta con `confirm` de Laravel Prompts antes de registrarla; sin terminal (con `--no-interaction` o con la entrada entubada, como en un script) la registra sin preguntar. Lo decide `DockyardCommand::hasTerminal()`, que también usan las órdenes que piden confirmación antes de borrar datos: sin terminal, fallan salvo con `--force`. Una carpeta ya registrada no pregunta y conserva el compose que Dockyard le generó.

**Una carpeta sin registrar.** Qué órdenes ofrecen registrarla, y cuándo, está en el [manual](../manual/cli.md#sobre-qué-proyecto-actúa). Lo decide `DockyardCommand::offersToLink()`. La pregunta es un `confirm` que hace de confirmación del compose, y la orden sigue con el proyecto ya registrado. Solo mira la carpeta actual, no las de arriba, y no se hace en un comando lanzado por la app. Las órdenes que detienen o quitan algo no lo ofrecen: no tiene sentido con algo que no está registrado.

**`link --all [carpeta]`** registra de una vez las subcarpetas con compose propio, como «Importar carpeta» en la app ([patrones.md](../diseno/patrones.md#importar-una-carpeta)). Lista las que no se pueden registrar con el motivo (ya registrada, nombre en uso o compose no válido) y, en una terminal, deja elegir con `multiselect` de Laravel Prompts, con todas marcadas; elegirlas es la confirmación de su compose. Sin terminal las registra todas. Cada una toma su candado y se registra como con `link`; si alguna falla, sigue con las demás y termina con error nombrándolas. No acepta `--name`, `--service`, `--port` ni `--force`, que son de un solo proyecto.

**`dockyard:setup` es de la app.** El [asistente de primer uso](../glosario.md#asistente) y Ajustes lo lanzan como la operación `setup` para instalar con Homebrew lo que falta, y con `--upgrade` para actualizar las fórmulas que instaló Dockyard (ver [seguridad.md](../manual/seguridad.md#cadena-de-suministro)). `dockyard setup` es una orden desconocida.

**`doctor` solo lee**. Muestra el modo, el estado de la máquina en modo administrado y las mismas [comprobaciones de entorno](../glosario.md#comprobacion-de-entorno) que el asistente de primer uso y Ajustes, cada una con su explicación. Sale con código 1 si alguna comprobación queda fallida (`Check::blocks()`, es decir, `CheckStatus::Failed`), y remite a abrir Dockyard para repararla; los avisos no cambian el código. `--json` da lo mismo en JSON. Después lista los [stubs](persistencia.md#los-stubs-publicados) que editó el usuario, solo si hay alguno; no son una comprobación, así que el asistente y Ajustes no los muestran. Igual hace con los servicios que ejecutan Node como `root` en la carpeta de su proyecto y que el [override](compose.md#el-override-de-dockyard) deja así, porque el compose es del usuario o cambió la orden (`Dockyard::projectsWithNodeAsRoot()`, `node_as_root` en JSON): mientras corren, `dockyard npm` y `dockyard composer` pueden quedarse sin permiso. Lee los compose de nuevo sin guardar la lectura y, si la base del registro no se puede leer, no lista ninguno. No instala, no inicia ni escribe nada.

**`config` es Preferencias desde la terminal.** Qué ajustes muestra y qué valores acepta está en el [manual](../manual/ajustes.md#desde-la-terminal). `set` los cambia con las mismas reglas que la app (`Settings::update()`). Cambiar un puerto o exponer el router vuelve a publicar los sitios como en la app: `router up` si el router está en marcha, `router sync` si no. La ventana lo refleja al momento: Preferencias se rellena de nuevo con el aviso del supervisor, salvo que el usuario esté editando el formulario.

**`ca` y `trust`.** `dockyard ca` crea la CA local y pide confiar en ella; `trust` y `untrust` cambian solo la confianza; `rotate` y `remove` la sustituyen o la borran con todos sus certificados, y preguntan antes (ver [https.md](https.md#renovar-o-eliminar-la-ca)).

**`addon show <nombre>`** imprime los mismos `ConnectionDetails` que el panel del complemento y, en una base de datos, el administrador y las bases creadas dentro (ver [complementos.md](complementos.md#conectarse)). Es la única orden que imprime las contraseñas de los complementos. Qué muestra está en el [manual](../manual/complementos.md#desde-la-terminal).

**`db`** lista, crea y elimina las bases de datos de un complemento (ver [complementos.md](complementos.md#las-bases-de-datos-de-un-complemento)). Una contraseña propia no se da como opción, porque quedaría en la lista de procesos y en el historial de la shell: `--password` la pide en la terminal, y lanzado por la app, sin terminal, falla.

**`volumes`** lista y borra los [volúmenes sin dueño](../glosario.md#volumen-sin-dueno) (ver el [manual](../manual/datos-y-respaldo.md#volúmenes-sin-dueño)). Solo borra volúmenes de esa lista: nunca uno que Dockyard no reconoce como suyo (ver [complementos.md](complementos.md#ciclo-de-vida) y [compose.md](compose.md)).

**`check` revisa lo mismo que `link`.** Usa la misma vista previa que el alta de la app (`Dockyard::preview()`): falla si la carpeta no existe, si el compose no se puede enrutar (con la misma sugerencia de `dockyard link` que el resto de comandos cuando no hay compose) y, con el compose válido, con el mensaje de `link` si el nombre está reservado, lo usa otra carpeta o un complemento, o cambiaría el dominio de una carpeta ya registrada. **`list` y `addon list` muestran `unknown`** cuando Docker no responde, en lugar de `stopped`.

**Lo que borra datos pregunta antes.** Qué órdenes preguntan y cómo se evita la pregunta está en el [manual](../manual/cli.md#lo-que-borra-pregunta-antes). La pregunta es un `confirm` de Laravel Prompts. Sin terminal interactiva y sin `--force` fallan sin hacer nada: no hay a quién preguntar. Lanzados por la app (`--operation`) no preguntan, porque la app ya lo confirmó en su diálogo (`ConfirmsDestructiveActions`).

**Con la app a la vez.** Toda orden que cambia un proyecto o un complemento (`link`, `rename`, `update`, `service` salvo `list`, `unlink`, `up`, `down`, `restart`, `secure`, `unsecure`, `apply`, y `addon` y `db` salvo `list`) toma el mismo candado que las operaciones de la app sobre lo mismo: si la app está trabajando en ello, la orden termina con un error y no hace nada. Lo que ve el usuario está en el [manual](../manual/cli.md#con-la-app-abierta); el candado, en [operaciones.md](operaciones.md#desde-el-cli).

**Colores.** La ayuda, los errores del propio script y los estados de `list`, `addon list` y `router status` salen en color en una terminal, como el resto de la salida de artisan: en la ayuda, como en la de artisan, los títulos y los grupos en amarillo y las órdenes en verde; un error del script (una orden desconocida, `-s` sin valor) con la misma etiqueta `ERROR` en rojo que los comandos, en la salida de errores; los estados con los colores del [mapa de estados](../diseno/fundamentos.md#mapa-de-estados) (`running` verde, `partial` amarillo, `stopped` y `unknown` grises; en `router status`, los estados de Docker: `running` verde, `restarting` y `paused` amarillos, `dead` rojo y el resto gris). El script decide con `colors()`: solo si la salida es una terminal, `NO_COLOR` no está definido y `TERM` no es `dumb`, o siempre con `FORCE_COLOR`. Artisan decide lo suyo por su cuenta, con las mismas variables. Lo que ve el usuario está en el [manual](../manual/cli.md#salida-y---json).

**Los pasos lentos se ven en una zona que se redibuja.** Lo que escriben Docker, Caddy o Playwright mientras trabajan (`up`, `down`, `restart`, `service start`, `stop` y `restart`, `secure`, `apply`, `snapshot`, `router up` y `down`, `ca`, `teardown`, `volumes remove`, `addon` salvo `list`, `show` y `create` sin `--start`, y `tool` mientras descarga o construye la imagen) no se acumula en la terminal (ver el [manual](../manual/cli.md#salida-y---json)). La zona muestra las últimas cinco líneas, recortadas al ancho de la terminal, y al terminar se pliega a una línea que se queda, tras la que el comando dice su resultado. Todo comando que termina bien dice qué hizo, aunque no haya nada que mostrar. `router sync` dice además qué cubrió: cuántos proyectos y complementos, en qué idioma escribió las páginas de error y qué hizo Caddy (recargó, no había cambios, el router está apagado y lo cargará al iniciar, o rechazó la configuración y sigue con la anterior). Si el paso falla, se imprime todo lo que escribió antes del error, para no perder el motivo. La zona es una sección de Symfony Console ([`LiveTail`](../../app/Console/LiveTail.php)) y la abre `DockyardCommand::streaming()`, por donde pasa cada llamada lenta. Solo en una terminal: por una tubería, con `NO_COLOR`, con `-v` o lanzado por la app (`--operation`, cuya salida es el log de la operación) cada línea se escribe tal como llega.

**La ayuda tiene la forma de `php artisan list`** (cómo se pide, en el [manual](../manual/cli.md#órdenes)). `dockyard help` muestra el uso, la opción `-h, --help` y las órdenes en seis grupos (proyectos, contenedores, herramientas, router y complementos, certificados y ajustes, y este Mac), una por línea, con sus alias entre corchetes y su descripción. Esa lista se escribe a mano en `CliScript`: agrupa órdenes y alias que no son comandos (`unsecure`, `shell`, `ps`), y cambiarla hace que Ajustes vea el CLI instalado como desactualizado. Los argumentos y las opciones de cada orden no van en ella sino en `dockyard help <orden>` y `dockyard <orden> --help`, que muestran la ayuda de artisan del comando que hay detrás (`dockyard help logs` es la de `dockyard:compose`): sale de la firma, así que nunca se queda atrás, y nombra el comando artisan (`dockyard:unlink`) y también las opciones internas, que su descripción marca como `Internal`.

## Cómo se resuelve el proyecto

Qué proyecto toma cada orden, visto desde la terminal, está en el [manual](../manual/cli.md#sobre-qué-proyecto-actúa). Aquí, cómo se decide.

```mermaid
flowchart TD
    A[Orden de dockyard] --> B{¿Qué orden?}
    B -- "link, check" --> P["Usa la carpeta dada o $PWD<br>como la que se registra o se revisa"]
    B -- "list, router, teardown, addon, db" --> N[No necesita proyecto]
    B -- "composer, node, npm, npx, tool" --> T["La carpeta actual; si está en un<br>proyecto registrado, monta su raíz"]
    B -- "up, down, secure, unlink…" --> S{¿Se dio un slug?}
    S -- Sí --> F{¿Está registrado?}
    F -- Sí --> OK[Ese proyecto]
    F -- No --> E1["Error: Project [slug]<br>is not registered"]
    S -- No --> C
    B -- "exec, artisan, shell,<br>compose, ps, logs" --> C{"¿$PWD es la carpeta de un proyecto<br>registrado, o está dentro de ella?"}
    C -- Sí --> D[El proyecto más profundo<br>que la contiene]
    C -- No --> E2["Error: no hay proyecto<br>para esta carpeta:<br>ejecuta dockyard link"]
```

- **Con slug**, `ProjectLocator::resolve()` busca ese proyecto y falla si no está registrado.
- **Sin slug**, `ProjectLocator::containing()` busca el proyecto registrado cuya carpeta es la actual o una de sus carpetas padre. Si hay proyectos anidados, gana el más profundo. Las rutas se comparan normalizadas: con los enlaces simbólicos resueltos y, en macOS, con las mayúsculas que tienen en el disco.
- **Nunca por nombre.** Una carpeta que solo se llama igual que un proyecto no cuenta, y `exec`, `artisan`, `shell`, `compose`, `ps` y `logs` ni siquiera aceptan un slug: solo actúan dentro de una carpeta registrada (`DockyardCommand::projectAtCwd()`). Así, un comando que entra en un contenedor no puede caer en el proyecto equivocado por un nombre parecido.
- **Las herramientas no exigen proyecto.** `composer`, `node`, `npm`, `npx` y `tool` usan `ProjectLocator::containing()` solo para saber qué montar y si el proyecto define herramientas: la raíz del proyecto que contiene la carpeta o, si no hay, la carpeta misma. No ofrecen registrarla.

El script pasa siempre `$PWD` en `--cwd`, justo detrás del nombre del comando y antes de lo que escribió el usuario: un `--` suyo no puede convertirlo en un argumento. Sin `--cwd` (un `php artisan dockyard:up` a mano), los comandos usan la carpeta del proceso. El registro se explica en [proyectos.md](proyectos.md#encontrar-el-proyecto-de-una-carpeta).

## Entrar en los contenedores

`exec`, `artisan`, `shell`, `compose`, `ps` y `logs` no son [operaciones](../glosario.md#operacion): corren en primer plano, conectados a la terminal.

### `exec` y `shell`

`Dockyard::exec()` (lo hace [`ProjectTerminal`](../../app/Dockyard/Projects/ProjectTerminal.php), como `artisan` y `compose`):

1. **Elige el [servicio](../glosario.md#servicio):** el de `--service`, si no el [upstream](../glosario.md#upstream) registrado, si no el que sugiere el compose. Falla si no existe en el compose (y dice cuáles hay) o si su contenedor no está corriendo (y propone `dockyard up`).
2. **Traduce la carpeta.** Desde una subcarpeta del proyecto, busca el [bind mount](../glosario.md#bind-mount) más profundo del servicio que la contiene (`ComposeReport::bindMounts()`) y ejecuta el comando en la carpeta equivalente del contenedor (`--workdir`); un `-w` dado gana sobre ella. Las rutas relativas del compose se leen desde la carpeta del proyecto y `~` se expande; los volúmenes con nombre no cuentan. Si ningún montaje la contiene, el comando corre en la carpeta por defecto del contenedor.
3. **Ejecuta** `docker compose -p … -f … exec [banderas de terminal] [--env …] [--user] [--workdir] <servicio> <comando>`, con los mismos archivos `-f` que `up`, [override](../glosario.md#override) incluido (ver [compose.md](compose.md#qué-archivos-se-pasan-a-compose)).

Sin comando (`dockyard shell`, o `dockyard exec` a secas) abre una shell: `bash --rcfile /etc/profile.d/dockyard.sh` si el contenedor tiene `bash` y el perfil está montado (los proyectos Laravel, ver [compose.md](compose.md#el-override-de-dockyard)); si no, `bash` a secas; y sin `bash`, `sh` con `ENV` apuntando al perfil. No es una shell de login: el `/etc/profile` de Debian reiniciaría el `PATH` de la imagen.

### `artisan`

`Dockyard::artisan()` falla si la carpeta registrada no tiene archivo `artisan`. Si lo tiene, ejecuta `php artisan …` con `exec`, siempre en la carpeta raíz del proyecto dentro del contenedor, aunque se llame desde una subcarpeta.

### `compose`, `ps` y `logs`

`Dockyard::composeCommand()` ejecuta cualquier subcomando de `docker compose` (`ps` si no se da ninguno) sobre el [proyecto de Compose](../glosario.md#proyecto-de-compose) del proyecto, con sus archivos `-f` y `--project-directory`. `ps` y `logs` son atajos.

### Herramientas

`composer`, `node`, `npm` y `npx` (y `tool <herramienta>`) llaman a `Dockyard::tool()`, que lo delega en [`ToolRunner`](../../app/Dockyard/Tools/ToolRunner.php). No es `docker compose exec`: es un `docker run --rm` aparte, que no toca los contenedores del proyecto ni necesita que corran, y vale en cualquier carpeta. Tampoco es una operación ni toma candado.

```
docker run --rm [-i] [-t] --user <uid>:<gid>
  --volume <raíz>:/app [--volume <proyecto>_node_modules:/app/node_modules]
  --workdir /app/<subcarpeta>
  --volume ~/.dockyard/cache/<familia>:/cache --env HOME=/cache --env COMPOSER_HOME=/cache/composer --env npm_config_cache=/cache/npm
  [--network <red compartida>] [--network <proyecto>_default]
  <imagen> <herramienta> <argumentos>
```

- **Herramientas.** El enum [`Tool`](../../app/Dockyard/Tools/Tool.php): `composer` corre en la familia `php`; `node`, `npm` y `npx`, en la `node`.
- **Imagen.** `composer`, en la variante `-cli-alpine` (177 MB; la de Debian, 821 MB) de las imágenes de PHP de `config('dockyard.tool_images.php')`, de la serie que piden `require.php` y los paquetes de `composer.lock` (`ProjectDetector::phpVersion()`); las de Node, en las de `config('dockyard.compose_images.node')`, de la serie de `ProjectDetector::nodeVersion()` o, en un Laravel sin ella, la de `laravel_node`. Sin versión, la primera de la lista. La elección es la misma que la del compose generado (`PinnedImages`, ver [compose.md](compose.md)).
- **Raíz.** La del proyecto registrado que contiene la carpeta, o la carpeta. `--workdir` conserva la subcarpeta.
- **Usuario.** El `uid:gid` del usuario (`posix`), para que lo que escribe la herramienta sea suyo; sin la extensión, el de la imagen.
- **`node_modules`.** En un proyecto con [compose generado](../glosario.md#compose-generado), `node_modules` vive en el volumen `<proyecto de Compose>_node_modules`, con binarios de Linux (ver [compose.md](compose.md)). Si ese volumen existe, las herramientas de Node lo montan sobre el de la carpeta: lo que instalan es lo que ve Vite, y no quedan binarios de Linux en la carpeta del Mac.
- **Red.** La red compartida, si existe, para llegar a los complementos por su alias; y la red `default` del proyecto de Compose, si el proyecto corre y existe, para llegar a sus servicios. Nunca crea redes.
- **Caché.** Una carpeta por familia en el home de Dockyard (`Paths::toolCache()`), que se crea la primera vez. Va en el home porque la máquina de Dockyard lo comparte siempre, y no en un volumen con nombre porque uno nuevo es de `root` y la herramienta no corre como `root`.
- **Terminal.** Las herramientas no tienen opciones propias: `-i`, `-e` o `--version` son de la herramienta. El modo es siempre el detectado (`Attached` o `Piped`), con las banderas de `TerminalMode::runFlags()`.
- **Fallos.** Si la carpeta no existe o Docker no responde (`Docker::ensureAvailable()`), falla sin lanzar nada. Una herramienta desconocida falla con la lista de las que hay.
- **La imagen, antes.** Si la imagen no está en Docker (`Docker::imageExists()`), se descarga primero con `docker pull`, como un paso aparte que se ve en la zona que se redibuja, igual que `up`. Así el progreso de la descarga no se mezcla con la salida de la herramienta.
- **Qué se ejecuta.** Justo antes de lanzarla, `dockyard tool` escribe una línea con el comando y dónde corre (la imagen, o el servicio y el proyecto): `TOOL  composer install  (serversideup/php:8.4.28-cli-alpine)`. Va a la salida de errores y solo en una terminal, así que en una tubería o un script solo sale la salida de la herramienta.

**Herramientas del proyecto.** Dentro de un proyecto registrado, [`ProjectTools`](../../app/Dockyard/Tools/ProjectTools.php) pregunta a Compose por los servicios con el perfil `tools` (`docker compose --profile tools config --format json`, con los mismos `-f` que `up`, [override del proyecto](../glosario.md#override-del-proyecto) y personalizado incluidos). Si el nombre es uno de ellos, gana al del catálogo y se ejecuta con:

```
docker compose -p … -f … --progress quiet --profile tools run --rm [banderas de terminal] [--user <uid>:<gid>] <servicio> <argumentos>
```

- **Usuario.** El `user:` del servicio si lo tiene; si no, el del Mac.
- **Banderas de terminal.** Las mismas que `exec` (`TerminalMode::composeFlags()`): `compose run` acepta `-T` e `--interactive=false` igual que `compose exec`.
- **Sin detección.** La imagen, los montajes y la carpeta de trabajo son los del servicio.
- **La imagen, antes.** Si no está en Docker (la del servicio o, si la construye, `<proyecto de Compose>-<servicio>`), `compose build` o `compose pull` la prepara primero, en la zona que se redibuja como `up`. Con la imagen lista, `run` lleva `--progress quiet`: el «Container … Created» de Compose no aporta nada.
- **La línea de antes** muestra lo que decide `compose run`: el `entrypoint` del servicio seguido de los argumentos o, sin argumentos, de su `command`. Si el servicio no define ninguno de los dos, muestra el `CMD` de la imagen (`Docker::imageCommand()`), como `wp shell` en `wordpress:cli`. El `entrypoint` propio de la imagen no se muestra: suele ser un script envoltorio (`docker-entrypoint.sh`) que no dice qué se ejecuta.
- **Si Compose no lee los archivos**, `dockyard tool` lo avisa (`Warnings`, en la salida de errores para no mezclarse con la de la herramienta) y sigue con el catálogo.
- **`dockyard tool` sin nombre** lista las del proyecto y después las del catálogo que el proyecto no redefine.
- Fuera de un proyecto no se pregunta a Compose: solo hay catálogo.

### Con terminal y sin ella

[`TerminalMode`](../../app/Dockyard/Support/TerminalMode.php) dice si el comando lee la entrada estándar y si tiene una [terminal](../glosario.md#tty) (pseudo-TTY), lo mismo que `-i` y `-t` en `docker exec`. `DockyardCommand::terminalMode()` lo elige con las opciones `--interactive`, `--tty` y `--detach` del comando; sin ninguna, `Attached` cuando la entrada y la salida estándar son terminales y `Piped` en otro caso. `compose` no tiene esas opciones y siempre decide así.

| Modo | Se pide con | Proceso | `docker compose exec` | Colores de Compose |
|---|---|---|---|---|
| `Attached` | `-it`, o nada en una terminal | `Process::tty()`: el comando toma la terminal | Sin banderas, con `TERM=xterm-256color` (si la terminal del equipo tiene `TERM`) y el `COLORTERM` del equipo | Sí: `Docker::terminalEnv()` no fija `COMPOSE_ANSI=never` ni `COMPOSE_PROGRESS=plain` |
| `Piped` | `-i`, o nada en una tubería o un script | Se le pasa la entrada estándar y la salida se reenvía línea a línea | `-T` | No: `Docker::env()` los fija |
| `TtyOnly` | `-t` | `Process::tty()` si la salida es una terminal; si no, la salida se reenvía, sin entrada | `--interactive=false` (Compose la acepta aunque su ayuda no la liste), con `TERM` y `COLORTERM` | Sí |
| `Detached` | `-d` | Sin entrada; Compose vuelve al lanzar el comando | `-d` | No |

Dos combinaciones fallan antes de lanzar nada, con un mensaje propio: `-d` junto a `-i` o `-t`, y `-it` cuando la entrada estándar no es una terminal (lo que en Docker es «the input device is not a TTY»).

`TERM` se fija en `xterm-256color` porque las imágenes rara vez conocen la terminal del equipo (por ejemplo, `xterm-ghostty`), pero todas conocen esa.

## Los comandos por dentro

Todos los comandos `dockyard:*` heredan de [`DockyardCommand`](../../app/Console/Commands/DockyardCommand.php) (un test de arquitectura lo exige). Antes de `handle()`, la base toma el candado de la operación si la app lanzó el comando (`--operation=`) y pone al día la base del registro. Después ofrece lo común: el proyecto (`project()`, `holdProject()`, `projectAtCwd()`), el candado de lo que el comando cambia (`hold()`), el complemento por clave o nombre (`findAddon()`) y el modo de terminal.

- **Un comando recibe lo que usa como parámetros de `handle()`** (`Dockyard`, `Operations`, `Host`…), y sus métodos privados lo reciben de él. La base solo resuelve lo que necesitan sus propios pasos. Las clases de `app/Desktop` siguen el mismo criterio con su constructor: `MainWindow` es un servicio que se inyecta, como `Quit`.
- **Todo pasa por `perform()`**, también `check` y `list`: el trabajo va en una función, y cualquier excepción termina en un mensaje de error y código 1, nunca en una traza. Un fallo que no es una `DockyardException` se registra además en el log (`showFailure()`). Si el comando es una operación, `perform()` informa también del resultado. Lo que devuelve el trabajo es su resumen: un `Summary` (como «Nothing was deleted» cuando el usuario dice que no) lo imprime `perform()` como última línea; un texto o un `Message` solo queda en el resultado, porque el comando ya lo contó a su manera.
- **La acción lenta sobre un proyecto o un complemento se escribe una vez, en `changeHeld()`:** lo toma con su candado, hace el trabajo en la zona que se redibuja (`streaming()`) y devuelve el resumen que espera `perform()`. El comando solo da el texto de estado (`Starting :name`), el trabajo y cómo cuenta el resultado. `up`, `down`, `restart` y `apply` la ejecutan con `performOnProject()`, sobre cada proyecto del comando; `addon up`, `down` y `restart`, desde su acción.
- **Con varios objetivos, `performOnEach()` ejecuta `perform()` una vez por cada uno**, en orden: escribe antes el nombre del objetivo, suelta su candado antes de pasar al siguiente (`releaseHeldLocks()`), sigue aunque uno falle y devuelve el peor código de salida. Con uno solo no escribe el nombre. Quien la llama quita los repetidos: `slugs()` los iguales; `addon`, también la clave y el nombre del mismo complemento. Con `--operation=` se niega si hay más de uno, porque la app sigue una sola operación, y la deja fallida.
- **Con `--json`, la salida es solo JSON.** Cada comando lo imprime con `json()`, de la clase base, y nada más; los avisos y los errores de la clase base (`perform()`, `showFailure()`, el bloqueo ocupado y el registro ilegible) van entonces a la salida de errores (`wantsJson()`).
- **`exec`, `artisan` y `compose` heredan de [`PassthroughCommand`](../../app/Console/Commands/PassthroughCommand.php):** buscan el proyecto de la carpeta actual, lanzan el proceso en la terminal y terminan con su código de salida. Solo si Dockyard no puede lanzarlo fallan con un mensaje propio, el mismo que daría `perform()`. `tool` hace lo mismo sin heredar de ella, porque no exige proyecto.
- **Los comandos con acción la eligen con `dispatchAction()`** (`router`, `addon`, `db`, `ca`, `config`, `service`, `volumes` y `runtime`): cada acción, con sus alias (`list|ls`), da la etiqueta y el trabajo de `perform()` y, si admite varios objetivos, también su lista (`addon up`, `down` y `restart`); las demás acciones de `addon` rechazan los nombres de más. Una acción desconocida falla con la lista de las que valen, sacada de esas mismas claves. Sin acción, `router` y `runtime` muestran el estado, `ca` crea la CA y el resto lista.
- **Las opciones se comprueban antes de hacer nada:** un puerto (`--port` de `link`, `update`, `service set` y `addon create`) tiene que ser un número entre 1 y 65535, y `link` rechaza `--https` junto a `--no-https`.
- **Cada argumento y cada opción tienen descripción** en su firma, también las internas (`--cwd`, `--operation`), así que `--help` las explica; un test lo comprueba en todos los comandos.
- **Los parámetros compartidos se declaran una vez, en la base:** un comando no escribe `{slug?}`, `{slug?*}` (en `$sharedParameters`, `slugs`: varios proyectos), `--cwd=` ni `--operation=` en su firma, sino que los nombra en `$sharedParameters`, y `DockyardCommand` los añade detrás de los suyos, con la misma descripción en todos.
- **La base se reparte en tres *traits* de `app/Console/Commands/Concerns`:** `HoldsOperations` (el candado de la operación, `hold()` y el resultado que se informa a la app), `ResolvesProjects` (el proyecto y el complemento sobre los que actúa) y `WritesOutput` (los errores, `--json`, los colores de estado y `streaming()`). `DockyardCommand` se queda con los parámetros compartidos y los pasos: `execute()`, `perform()`, `performOnEach()`, `performOnProject()`, `changeHeld()` y `dispatchAction()`.
- **Cada comando lleva un PHPDoc de clase** que dice qué hace y lo que no se ve en su firma (qué candado toma, cuándo pregunta, qué no deshace).
- **Las tablas de comandos se generan desde las firmas.** `php artisan docs:commands` (`App\Console\CommandTable`, en `routes/console.php`; no existe en la app empaquetada) reparte los `dockyard:*`: los que el script `dockyard` ejecuta van a la tabla del [manual](../manual/cli.md#órdenes), escritos como se teclean (`dockyard up`), y el resto a la de [esta página](#los-comandos). En cada una reescribe la primera columna de cada fila con el comando, sus argumentos y sus opciones, sin las internas, y conserva «Qué hace», que se escribe a mano. Un comando nuevo entra con su descripción en inglés hasta que se escriba la suya, y uno que ya no existe sale. `docs:commands --check` falla si alguna tabla no coincide con las firmas, y un test lo ejecuta (`CommandTableTest`).
