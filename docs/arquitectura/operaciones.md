# Operaciones en segundo plano

Cómo lanza Dockyard las acciones lentas (iniciar un [proyecto](../glosario.md#proyecto), emitir un certificado, detenerlo todo) sin bloquear la ventana, dónde guarda su estado y su log, cómo sabe si siguen vivas y cómo los lee la interfaz. Sirve a quien añade una acción lenta o investiga una [operación](../glosario.md#operacion) que se quedó «en curso».

Lo que ve y puede cambiar quien usa la app está en el manual: [uso diario](../manual/uso-diario.md).

## Por qué

Un `docker compose up` puede tardar minutos: descarga imágenes y construye. Si corriera dentro de la petición de [Livewire](../glosario.md#livewire), la ventana se quedaría congelada todo ese tiempo. Por eso cada acción lenta se ejecuta en un proceso aparte, un `php artisan dockyard:…` desacoplado de la app, y la interfaz solo lee lo que ese proceso va dejando en disco. No hay colas de Laravel: por eso `nativephp.queue_workers` está vacío y la app no arranca ningún *worker*.

Las piezas viven en [app/Dockyard/Operations/](../../app/Dockyard/Operations/):

| Pieza | Qué es |
|---|---|
| [`Operations`](../../app/Dockyard/Operations/Operations.php) | Lanza los procesos, dice si siguen vivos y es lo único que los demás usan: guarda el estado y el log con las dos piezas siguientes. |
| [`OperationStore`](../../app/Dockyard/Operations/OperationStore.php) | Lee, escribe y borra los archivos de estado tal como están, sin mirar si el proceso vive. Recuerda las operaciones que este proceso olvidó, para no reescribir su resultado. |
| [`OperationLog`](../../app/Dockyard/Operations/OperationLog.php) | Empieza, alarga, lee desde el final y borra el log de cada operación (ver [El log](#el-log)). |
| [`OperationKey`](../../app/Dockyard/Operations/OperationKey.php) y [`OperationType`](../../app/Dockyard/Operations/OperationType.php) | La [clave](../glosario.md#clave-de-operacion) de una operación: su tipo y, si lo tiene, su sujeto. |
| [`OperationLabel`](../../app/Dockyard/Operations/OperationLabel.php) | El catálogo de etiquetas («Iniciando», «Emitiendo certificado»…) y de las frases con su resultado. |
| [`OperationState`](../../app/Dockyard/Operations/OperationState.php) | Lo que se sabe de una operación, leído de su archivo de estado. |
| [`Slow`](../../app/Dockyard/Operations/Slow.php) | El atributo que marca los métodos de `Dockyard` que pueden tardar minutos (ver [La regla](#la-regla)). |

Los comandos los escribe [`DockyardCommand`](../../app/Console/Commands/DockyardCommand.php), la base de todos los `dockyard:*`.

## Claves

Cada operación tiene una clave. Solo puede haber una operación en curso por clave: un proyecto no se inicia mientras se detiene.

| Clave | Comando | Quién la lanza |
|---|---|---|
| `project:<slug>` | `dockyard:up`, `down`, `restart`, `resume`, `service`, `secure` (también con `--off` o `--regenerate`), `apply`, `update`, `rename`, `unlink` y `link`, con `-- <slug>` o `-- <carpeta>` | La lista de proyectos (también varios a la vez, con sus [acciones en grupo](../diseno/patrones.md#acciones-en-grupo): una operación por proyecto), su vista de detalle y el panel de la barra de menús |
| `thumbnail:<slug>` | `dockyard:snapshot -- <slug>` | «Capturar ahora», en la vista del proyecto (ver [miniaturas.md](miniaturas.md#cuándo-se-captura)) |
| `thumbnails` | `dockyard:snapshot --all --stale` | El [supervisor](../glosario.md#supervisor), solo cuando alguna miniatura toca |
| `addon:<clave>` | `dockyard:addon -- up`, `down`, `restart`, `reset` o `remove <clave>`; `dockyard:db [--user=] -- create` o `remove <clave> <base>` | La página de [complementos](../glosario.md#complemento) y el panel de la barra de menús |
| `addon:<nombre>` | `dockyard:addon --name= --tag= [--port=] [--start] -- create <tipo>` | «Agregar complemento» en la página de complementos. La clave del complemento no se conoce hasta que Docker responde, así que la operación va por su nombre |
| `router` | `dockyard:router up`, `down` o `sync` | Ajustes, la barra lateral, el panel de la barra de menús y el arranque de la app |
| `teardown` | `dockyard:teardown` | Ajustes, el panel de la barra de menús, el supervisor y el [watchdog](../glosario.md#watchdog) (ver [ciclo-de-vida.md](ciclo-de-vida.md#salir)) |
| `ca` | `dockyard:ca`, `dockyard:ca -- trust`, `untrust`, `rotate` o `remove` | «Crear CA», «Confiar…», «Quitar confianza», «Renovar…» y «Eliminar…» en Ajustes (ver [https.md](https.md#en-ajustes)) |
| `volumes` | `dockyard:volumes remove -- <volumen>…` | «Eliminar…» y «Eliminar todos…» en «Volúmenes sin dueño», en Ajustes (ver [complementos.md](complementos.md#ciclo-de-vida)) |
| `cli` | `dockyard:install-cli` | «Instalar» en Ajustes (ver [cli.md](cli.md#instalarlo)) |
| `runtime` | `dockyard:runtime start`, `stop`, `restart`, `recover`, `configure`, `use` o `delete` | La tarjeta «Entorno de contenedores» de Ajustes y el aviso de Docker en modo administrado (ver [entorno-de-contenedores.md](entorno-de-contenedores.md#qué-se-puede-hacer-con-ella)) |
| `launch` | `dockyard:launch` | El arranque de la app y «Reintentar» en la capa de arranque. Lanza a su vez las operaciones `router`, `addon:<clave>` y `project:<slug>` de lo que inicia (ver [ciclo-de-vida.md](ciclo-de-vida.md#el-arranque-automático)) |

- **Tipo y sujeto.** `project`, `addon` y `thumbnail` llevan sujeto; el resto no. El sujeto tiene que ser un [slug](../glosario.md#slug) y no puede faltar ni sobrar: `OperationKey` lanza una excepción antes de tocar el disco, así que una clave nunca es una ruta.
- **El nombre de sus archivos** (`fileName()`) cambia los dos puntos por un punto: `project.shop`, `router`. Así un proyecto llamado `router` no choca con la operación del router.
- **Leer una clave** de un texto o de un nombre de archivo: `OperationKey::parse()`, `tryParse()` y `fromFileName()`. Lo que no se entiende se ignora.

## Etiquetas

`OperationLabel` es un enum con una frase en inglés por operación («Starting», «Issuing the certificate»…). Esa frase es lo que se guarda en el estado y la clave con la que se traduce al mostrarla, con `lang/es.json`. `translated()` devuelve la traducción. Una operación sobre un solo servicio de un proyecto o una sola base de datos de un complemento guarda además su nombre (`target`), y `translated()` lo nombra: «Deteniendo queue», «Creando la base de datos blog».

`outcome()` da la frase del resultado, con el sujeto: «Se inició shop», «No se pudo iniciar shop», «Se detuvo queue de shop». Sin `target`, como en un estado que escribió una versión anterior, dice «un servicio» o «una base de datos». La usa la notificación del sistema (ver [Al terminar](#al-terminar)). Las frases están en [contenido.md](../diseno/contenido.md#notificaciones-del-sistema).

## Cómo se lanza

```mermaid
sequenceDiagram
    participant V as Ventana (Livewire)
    participant O as Operations
    participant D as ~/.dockyard
    participant P as php artisan dockyard:up
    V->>O: operate(project:shop, Starting, ['dockyard:up', '--', 'shop'])
    O->>D: toma state/project.shop.lock un momento
    O->>D: logs/project.shop.log con una línea: [12:00:00] Starting
    O->>D: state/project.shop.json: running, label, started_at, notify
    O->>P: sh -c con set -m y nohup (desacoplado)
    O->>D: suelta el candado
    V-->>V: toast «Iniciando shop…»
    P->>D: claim(): toma el candado y guarda su PID
    P->>D: su salida se añade al log
    P->>D: finish(): successful y message
    P->>D: al salir, el sistema suelta el candado
```

1. **`InteractsWithDesktop::operate()`** ([app/Livewire/Concerns/InteractsWithDesktop.php](../../app/Livewire/Concerns/InteractsWithDesktop.php)) llama a `Operations::dispatch()` con `notify: true`, que dice si lanzó el proceso. Si lo lanzó, muestra un toast con la etiqueta y, si se le pasa, el sujeto («Agregando shop…»), y avisa a `OperationOutcomes` para que dé el resultado al terminar (ver [Al terminar](#al-terminar)). Si no lanzó nada porque la operación ya estaba en curso, no dice nada: la vista ya la muestra. Si lo impidió un comando de la terminal, muestra el fallo que escribió `dispatch()` en un toast `danger`. Iniciar, parar o reiniciar un proyecto, un complemento o el router pasa por `controlProject()`, `controlAddon()` y `controlRouter()`, que piden el comando a [`OperationRequest`](../../app/Dockyard/Operations/OperationRequest.php): es el único sitio que dice qué comando ejecuta cada una de esas operaciones, y de ahí lo toman también el arranque de Dockyard y la recuperación de la máquina. Iniciar, detener o reiniciar un solo servicio es una operación de su proyecto: su comando lo da `serviceCommand()`, con las etiquetas `StartingService`, `StoppingService` y `RestartingService`.
2. **`dispatch()`** toma el [candado](#el-candado) de la clave mientras escribe, para que dos lanzamientos a la vez no arranquen dos procesos. Si no lo consigue, no lanza nada: las operaciones no se encolan.
   - Si la operación ya está en curso, la deja como está.
   - Si el candado lo tiene un proceso que no es una operación (un comando escrito en la terminal), escribe la operación como fallida con el mensaje `Operations::busy()`, para que la interfaz diga por qué no pasó nada.
3. Si lo consigue, reescribe el log con una sola línea (la hora y la etiqueta; el log de la vez anterior se pierde), escribe el estado en curso y lanza el proceso con **`detach()`**: `sh -c 'set -m; nohup "$@" >>"$log" 2>&1 </dev/null & echo $!'`.
   - `set -m` le da su propio [grupo de procesos](../glosario.md#grupo-de-procesos). Al salir con ⌘Q el sistema manda la señal a todo el grupo de la app, y la operación no está en él: por eso el [teardown](../glosario.md#teardown) que lanza el watchdog termina aunque la app ya se haya cerrado. También es lo que permite [cancelarla](#cancelar) con todo lo que lanzó.
   - `nohup` y `</dev/null` lo separan de la terminal y de la entrada de la app.
   - El log se crea antes con `PrivateFile` (`0600`); si lo creara el `>>` del shell, saldría con el `umask` normal, legible por otros usuarios.
   - El proceso recibe `DOCKYARD_HOME` y `HOME` de forma explícita, además del entorno de la app: algunos servidores, como `artisan serve`, quitan `HOME`, y sin él no encontraría el registro ni el [contexto de Docker](../glosario.md#contexto-de-docker).
   - Si el shell no devuelve un PID, el proceso no arrancó: `dispatch()` deja la operación como fallida («The background process could not be started.») y devuelve `false`, igual que cuando no lanza nada.
4. **La opción `--operation=<clave>`** va justo después del nombre del comando. Así los argumentos pueden terminar en `--`, y un valor que empiece por guion se lee como argumento, no como opción.
5. **`DockyardCommand::execute()`**, al ver `--operation`, toma el candado de la operación con `Operations::claim()` (espera hasta 5 segundos a que `dispatch()` lo suelte) y guarda su PID en el estado y en el archivo del candado. Lo tiene hasta que termina. Si otro proceso lo tiene, el comando termina ahí y deja la operación como fallida con `busy()` (`Operations::refuse()`), salvo que el estado diga «en curso» con un PID: ese es el proceso que sí la tomó, y el estado es suyo.
6. Después pone al día la [base del registro](../glosario.md#base-del-registro) (ver [persistencia.md](persistencia.md#el-esquema-y-las-migraciones)). Si no puede, el comando termina y deja la operación como fallida con el motivo.
7. **`DockyardCommand::perform()`** ejecuta el trabajo e informa del resultado con `Operations::finish()`: `successful`, un mensaje (el que devuelve el trabajo o, si falla, el de la excepción) y los [avisos](#avisos) que dejó el dominio. Traduce los errores esperados (`DockyardException`, `InvalidComposeException`) a un mensaje limpio y deja que Laravel registre los inesperados.

La salida del comando va al log tal cual. `Docker` quita los colores y el progreso animado de Compose fuera de una terminal (ver [vision-general.md](vision-general.md#docker)), así que el log es texto plano.

### Lo que se queda en la petición

Lo que se valida sin tocar Docker se comprueba dentro de la petición, antes de lanzar nada, para que el error salga en el diálogo que lo pidió:

| Acción | Qué comprueba antes |
|---|---|
| Agregar un proyecto | La carpeta y su compose (`Dockyard::preview()`), y si hay que confirmar «Sobrescribir» o el compose propio |
| «Cambiar dominio» | El nombre nuevo (`Dockyard::assertCanRename()`) |
| Agregar un complemento | El nombre, la versión y el puerto (`Dockyard::assertCanCreateAddon()`) |
| Guardar General (nombre, servicio web y puerto) | Las reglas del formulario |
| Guardar un servicio (pestaña Servicios) | El puerto y el anfitrión elegidos (`Dockyard::assertCanConfigureService()`) |

Si la comprobación falla, el diálogo sigue abierto con el error y no se lanza nada. El comando lo vuelve a comprobar todo al correr: entre una cosa y otra pudo cambiar algo.

Siguen dentro de la petición las acciones que no tocan Docker ni esperan al usuario: guardar Ajustes, guardar el compose o los cambios de un complemento (que, si hace falta, lanzan después su operación), abrir un archivo en el editor y recuperar la base del registro.

### La regla

Los métodos de `Dockyard` que pueden tardar minutos llevan el atributo `#[Slow]`: Docker descargando o construyendo, o un diálogo del sistema esperando al usuario. Un test de arquitectura ([tests/Feature/ArchitectureTest.php](../../tests/Feature/ArchitectureTest.php)) comprueba que ni los componentes Livewire, ni el escritorio, ni los controladores, ni `app/View`, ni los listeners los llaman: la interfaz lanza el comando que lo hace como operación.

## El estado

`~/.dockyard/state/<archivo>.json`, escrito de forma [atómica](../glosario.md#escritura-atomica) con `JsonFile`:

| Campo | Qué es |
|---|---|
| `running` | Si se escribió como en curso |
| `label` | La etiqueta, la frase en inglés de `OperationLabel` |
| `started_at`, `finished_at` | Fechas en el formato exacto `Y-m-d\TH:i:sP` (por ejemplo `2026-12-10T10:44:44+00:00`), el que escribe `toIso8601String()`; otro formato se lee como si no hubiera fecha |
| `pid` | El PID del proceso, que guarda `claim()` al tomar el candado |
| `notify` | Si se lanzó desde la app y hay que anunciar su resultado (ver [Al terminar](#al-terminar)) |
| `successful`, `message` | El resultado, cuando termina. El mensaje se guarda como plantilla en inglés con sus parámetros (`Support\Message`), así que la interfaz lo lee en su idioma al mostrarlo y el CLI, en inglés (ver [traducciones](../guias/traducciones.md#mensajes-del-dominio)) |
| `cancelled` | Si se canceló; una cancelada no salió bien ni mal |
| `warnings` | Los [avisos](#avisos) de una operación que terminó bien, como el mensaje: una plantilla por aviso |
| `target` | El servicio o la base de datos sobre la que actúa, cuando es una sola (`dispatch(target:)`) |
| `step` | El paso en el que está, como plantilla, mientras corre; solo lo usa `launch`, que lo recibe al lanzarse (`dispatch(step:)`) y lo cambia con `Operations::step()`; se borra al terminar |

`OperationState::fromArray()` deja fuera lo que no entiende: un archivo dañado se lee como si no hubiera operación.

```mermaid
stateDiagram-v2
    [*] --> EnCurso: dispatch()
    [*] --> Fallida: dispatch() con el candado en manos del CLI
    [*] --> Fallida: dispatch() sin poder arrancar el proceso
    EnCurso --> Correcta: finish(true)
    EnCurso --> Fallida: finish(false)
    EnCurso --> Fallida: el candado quedó libre sin informe
    EnCurso --> Cancelada: cancel()
    Correcta --> EnCurso: dispatch()
    Fallida --> EnCurso: dispatch()
    Cancelada --> EnCurso: dispatch()
    Correcta --> [*]: forget()
    Fallida --> [*]: forget()
    Cancelada --> [*]: forget()
```

### El candado

`~/.dockyard/state/<archivo>.lock` es un [candado de archivo](../glosario.md#candado-de-archivo) (`FileLock`, con `flock`). El proceso de la operación lo tiene mientras corre, y el sistema lo suelta cuando termina, de cualquier forma que termine. Por eso dice si una operación sigue viva mejor que un PID, que el sistema puede dar después a otro proceso.

El candado se toma **no heredado** (close-on-exec): los procesos que lanza la operación, `docker compose` o un demonio, no reciben el archivo abierto, así que ninguno puede conservar el candado cuando el proceso de PHP muere. `claim()` y `hold()` lo toman así. Además, `claim()` escribe el PID del proceso en el archivo del candado, y solo mientras alguien tiene el candado se puede leer ese PID; al tomarlo otro proceso, el archivo empieza vacío.

- **`state()`** lee el estado. Si dice «en curso» y el candado está libre, el proceso murió sin informar: devuelve la operación como fallida («The operation stopped unexpectedly. Check the log.»). **Leer nunca registra un resultado**; un estado dañado solo se aparta como `.damaged`.
- **Al arrancar.** Un proceso recién lanzado aún no tiene el candado. Mientras el estado no tiene PID y empezó hace menos de 15 segundos (`STARTUP_SECONDS`), un candado libre no significa que haya muerto.
- **Un estado «en curso» huérfano** lo escribe como fallido `hold()` al tomar el candado (el CLI), sin esperar a que nadie lo lea; en `dispatch()` el estado nuevo lo reemplaza enseguida.
- **`settleOrphans()`** escribe como fallidas las que murieron sin informar, por ejemplo porque el Mac se reinició. Lo llama `NativeAppServiceProvider` al arrancar la app.
- **`hold()`** toma el candado para actuar sobre el sujeto sin una operación: lo usa el CLI (ver [Desde el CLI](#desde-el-cli)). Devuelve null si la operación está en curso o si otro proceso lo tiene.
- **`claim()`** lo toma para el proceso que ejecuta la operación (ver [Cómo se lanza](#cómo-se-lanza), paso 5).

El candado no necesita extensiones; [cancelar](#cancelar) sí: manda las señales con `posix`. El PHP que trae [NativePHP](../glosario.md#nativephp) no la tiene, así que la app empaquetada lleva uno propio con `posix` y `pcntl` (ver [empaquetado](../guias/empaquetado.md)).

### Otras lecturas

- **`states()`** devuelve el estado de todas las operaciones que hay en disco, por clave. Lo usan las tarjetas provisionales (ver [Lo que aún no existe](#lo-que-aún-no-existe)) y el aviso del supervisor.
- **`forget()`** borra el estado y el log. El archivo del candado se queda: otro proceso puede tenerlo tomado, y si el archivo desapareciera, un tercero crearía uno nuevo y tomaría un segundo candado de la misma operación mientras la primera sigue. Lo usa el dominio al quitar un proyecto (sus operaciones y las de su miniatura), al cambiarle el dominio (las del slug viejo), al sobrescribir uno con `--force` (todas; solo las de su miniatura cuando el registro corre como la operación del mismo slug, que es la de la app: olvidarla le quitaría su resultado y sus avisos) y al eliminar un complemento, desde la app o desde el CLI: en el home solo queda el archivo de su candado (ver [persistencia.md](persistencia.md#qué-se-borra-y-cuándo)). Si quien olvida es la propia operación (quitar un proyecto), `finish()` ya no escribe: no vuelve a crear lo que acaba de borrar.
- **`wait()`** espera a que una operación termine, mirando cada medio segundo. Lo usan `dockyard:router up` y `launch` para esperar a un teardown en curso (ver [ciclo-de-vida.md](ciclo-de-vida.md#teardown)), y `launch` para esperar a cada operación que lanza.

## Cancelar

Una operación de un proyecto o de un complemento se puede cancelar desde la app (patrón [«Operación en curso»](../diseno/patrones.md#operación-en-curso), punto 8) y con `dockyard:cancel {slug?} --addon=`. Dónde está el botón y qué ve el usuario está en el [manual](../manual/uso-diario.md#cancelar-una-operación).

`Operations::cancel()`:

1. Solo actúa si la operación está en curso, tiene PID y su candado lo tiene el proceso de ese PID (el que guardó `claim()` en el archivo del candado). Así nunca toca un PID que el sistema dio a otro proceso, aunque otro proceso tenga ahora el candado. Quien toma el candado con `hold()` (también `dispatch()`) y encuentra una operación en curso cuyo proceso murió la deja como fallida.
2. `Host::terminate()` manda `SIGTERM` al grupo de procesos de la operación, con lo que lanzó (`docker compose`, por ejemplo), y `SIGKILL` a todo el grupo si a los 5 segundos queda en él algún proceso, aunque el que lo encabeza ya haya terminado.
3. Si la operación terminó sola justo antes, su resultado se queda. Si no, la escribe como cancelada y añade al log una última línea, «Cancelled».

Lo que la operación ya hizo no se deshace: un proyecto puede quedar con la mitad de sus contenedores arrancados.

## Al terminar

Qué se le anuncia al usuario, y dónde, está en el [manual](../manual/uso-diario.md#cuando-termina-una-operación). Cada vista muestra el resultado de sus operaciones (ver [Cómo lo ve la interfaz](#cómo-lo-ve-la-interfaz)). La ventana que lanzó la operación lo dice además con un toast `success`, `danger` o `warning` (patrón [«Operación en curso»](../diseno/patrones.md#operación-en-curso), puntos 4 a 6):

- [`OperationOutcomes`](../../app/Livewire/OperationOutcomes.php) es un componente del layout de la ventana principal, dentro de `@persist`: sigue vivo al cambiar de página con `wire:navigate`. `operate()` le manda el evento `operation-started` con la clave, y él la guarda en `$watching`.
- En cada aviso del supervisor (o en su sondeo, solo mientras sigue alguna) mira las claves que sigue: la que ya no está en curso sale de la lista y, si tiene resultado, muestra su toast. Al recibir una clave la mira enseguida, por si la operación ya terminó antes de que llegara.
- Las canceladas y las que olvidaron su estado no muestran nada: la cancelación ya dio su toast `info`, y lo que se quitó ya no existe. El panel de la barra de menús no tiene toasts (es un menú), así que lo que lanza no se sigue.
- El texto sale de [`App\View\OperationOutcome`](../../app/View/OperationOutcome.php), el mismo que usa la notificación del sistema: la frase de `outcome()` y, si falló o terminó con un aviso, el motivo o el aviso.

Si la operación se lanzó desde la app (`notify`) y la ventana principal no está delante, el supervisor la anuncia además con una notificación del sistema ([`OperationNotifier`](../../app/Desktop/OperationNotifier.php), patrón [«Operación en curso»](../diseno/patrones.md#operación-en-curso), punto 9):

- En cada vuelta, después de mirar la [huella](../glosario.md#huella), recorre `states()` y anuncia las operaciones con `notify` que terminaron con un resultado después de que el supervisor arrancara. Cada ejecución se anuncia una vez (por clave y hora de inicio).
- No anuncia nada si la ventana está delante: `MainWindow::isInFront()` lo sabe por los eventos `WindowFocused` y `WindowBlurred`, que `TrackMainWindowFocus` guarda en la caché.
- El título y el texto salen de `OperationOutcome`, como los del toast.
- Pulsar la notificación lanza `OperationNotificationClicked`, y `OpenOperationResult` abre su vista: la Actividad del proyecto, el proyecto (una miniatura), los complementos con el suyo abierto, o Ajustes.

Las lanzadas desde la terminal no escriben estado (ver [Desde el CLI](#desde-el-cli)), y las canceladas y las que olvidaron su estado (quitar un proyecto, cambiar su dominio, eliminar un complemento) no tienen resultado que anunciar. De `launch` solo se anuncia el fallo: si todo arrancó, no hay nada que decir.

## Avisos

Una operación puede terminar bien **con un [aviso](../glosario.md#aviso)**: lo que se pidió está hecho, pero algo a su alrededor no salió. Por ejemplo, el proyecto arrancó y el usuario canceló el diálogo de confianza en la CA, o Caddy rechazó la recarga de un cambio ya guardado.

[`Support\Warnings`](../../app/Dockyard/Support/Warnings.php) los recoge. Es un servicio con alcance de petición o de comando (`scoped`), así que un aviso nunca pasa a la siguiente. El dominio deja ahí lo que no debe hacer fallar la acción, y lo recoge quien la lanzó:

| Quién | Qué hace con los avisos |
|---|---|
| `DockyardCommand::perform()` | Los muestra en amarillo al terminar y los guarda en `warning` del estado si el comando es una operación. |
| `InteractsWithDesktop::attempt()` | Muestra cada uno en un toast `warning` en lugar del de éxito (ver [interfaz.md](interfaz.md#avisos-y-errores)). |
| La vista del proyecto y su fila en la lista | Muestran el `warning` de la última operación como muestran un fallo, en `warning` (patrón [«Operación en curso»](../diseno/patrones.md#operación-en-curso), punto 6), con «Abrir Ajustes» mientras macOS no confíe en la CA. |

Quién deja avisos hoy:

- `start()` y `secure()`, si macOS no confía en la CA tras el diálogo (ver [https.md](https.md#confiar-en-la-ca));
- `start()`, si otro proceso responde en `[::1]` en el puerto de un servicio Vite (ver [dns.md](dns.md#ipv4-e-ipv6));
- `Router::reloadQuietly()`, si Caddy rechaza la configuración (ver [router.md](router.md#recargar-y-sincronizar));
- recrear los servicios Vite tras emitir un certificado o cambiar el HTTPS, si Docker falla;
- `link()` con compose generado, si Docker no responde al buscar un proyecto de Compose libre (ver [proyectos.md](proyectos.md#el-proyecto-de-compose));
- `JsonFile::read()`, al apartar un JSON dañado (ver [persistencia.md](persistencia.md#escrituras-atómicas));
- recuperar la base del registro, si después no se pueden reescribir los sitios y los composes de los complementos;
- el teardown con la base ilegible, que detiene el router pero no puede saber qué proyectos y complementos parar (ver [persistencia.md](persistencia.md#una-base-que-no-se-puede-leer)).

## El log

`~/.dockyard/logs/<archivo>.log`: la línea con la hora y la etiqueta, y después la salida y los errores del comando. Cada lanzamiento lo reescribe, así que solo guarda la última ejecución.

`Operations::log()` devuelve las últimas líneas (la interfaz pide 200), que lee `OperationLog`. Lee el archivo hacia atrás, de 64 KB en 64 KB, hasta tenerlas: un log de varios megas (una descarga de imágenes, un build) cuesta lo mismo que uno corto en cada sondeo. La pestaña **Actividad** del detalle de un proyecto, el panel de cada complemento y el diálogo «Ver registro» de una tarjeta provisional lo muestran con `<dock:code>`, junto con la etiqueta y la fecha de la operación.

`logs/watchdog.log` también vive ahí, pero no es una operación: es la salida del watchdog, que `detach()` lanza sin estado (ver [ciclo-de-vida.md](ciclo-de-vida.md#el-watchdog)).

## Cómo lo ve la interfaz

Cada componente lee el estado de las operaciones que le tocan en cada render (`Operations::state()`) y, si alguna está en curso, muestra su etiqueta y desactiva sus botones. Se entera de los cambios por dos caminos:

- **Por aviso:** el estado está en la huella que vigila el supervisor, así que un cambio llega a todas las ventanas como `StateChanged` en menos de un segundo (ver [ciclo-de-vida.md](ciclo-de-vida.md#sincronización-de-las-ventanas)). Los logs no están en la huella: una línea nueva se ve con el siguiente cambio de estado o con el [sondeo periódico](../glosario.md#sondeo-periodico).
- **Por sondeo:** de respaldo, cada pocos segundos (ver [interfaz.md](interfaz.md#cuándo-se-actualiza)).

Un fallo se cuenta sin la salida del comando, que queda en el log: `OperationState::failure()` da el resumen y, si Dockyard reconoce la causa, qué hacer (`Message::notice()`); `failureHint()` da lo que se añade a una frase que ya dice que falló (el toast del resultado, la notificación, la tarjeta provisional): el motivo si es una frase de Dockyard, solo qué hacer si vino de un comando, o nada. Un error que Dockyard no esperaba se guarda como «Dockyard tuvo un problema inesperado», con el error como detalle.

Cuando termina una operación que cambia de sitio lo que se ve, la vista lo sigue: tras «Cambiar dominio», `Projects\Show` lleva a la dirección del slug nuevo; tras quitar un proyecto, vuelve a la lista.

### Lo que aún no existe

Agregar un proyecto o un complemento lanza la operación antes de que exista lo que se agrega. Mientras tanto, la lista muestra una **tarjeta provisional** (patrón [«Operación en curso»](../diseno/patrones.md#operación-en-curso), punto 10):

- `Projects\Index` y `Addons\Index` la construyen con `states()`, a través de [`ShowsPendingAdds`](../../app/Livewire/Concerns/ShowsPendingAdds.php): las operaciones «Agregando» en curso o fallidas cuyo sujeto aún no está en el registro. Una de complemento se oculta en cuanto existe uno con ese nombre o esa clave.
- En curso, la tarjeta dice «Agregando…».
- Si falla, se queda con el motivo, «Ver registro», que abre su log, y «Descartar», que olvida la operación (`forget()`).
- Si sale bien, el proyecto o el complemento ya existe y la tarjeta da paso a la suya.

## Desde el CLI

Los comandos del CLI corren en primer plano, sin `--operation`: no escriben estado ni log, y su salida va a la terminal. La app no los ve como operaciones en curso; ve sus efectos (el registro que cambia, los contenedores que arrancan) por la misma huella y por `docker events`.

Todo comando que cambia algo toma el candado de sus operaciones con `DockyardCommand::hold()` y lo tiene hasta terminar o, con varios objetivos (`up shop blog`), hasta pasar al siguiente:

| Comando | Candado |
|---|---|
| `up`, `down`, `restart`, `resume`, `service` (salvo `list`), `secure`, `apply`, `update`, `unlink` | `project:<slug>` (`holdProject()`) |
| `link` | `project:<slug>` con el slug que tendrá el proyecto, el mismo que usa el alta en la app |
| `rename` | `project:<slug>` del slug viejo y, si el dominio cambia, también el del nuevo |
| `addon up`, `down`, `restart`, `reset`, `remove`; `db create`, `remove` | `addon:<clave>` |
| `addon create` | `addon:<nombre>`: la clave no se sabe hasta crearlo, como en la app |
| `volumes remove` | `volumes` |
| `router up`, `down`, `reload`, `sync`; `config set` de un ajuste del router | `router` |
| `ca` (todas sus acciones) | `ca` |
| `teardown` | `teardown` |
| `dockyard:runtime`, salvo `status` | `runtime` |
| `snapshot <proyecto>` | `thumbnail:<slug>` |
| `snapshot --all` | `thumbnails` |

- Si la app tiene una operación en curso sobre lo mismo, el comando termina con «Dockyard is already working on shop. Try again when it finishes.» y no hace nada.
- Si es la app la que intenta lanzar una operación mientras el comando corre, la operación queda fallida con `busy()`, y la vista lo dice.
- Lanzados por la app (`--operation`), ya tienen el candado de esa operación (`claim()`) y no lo toman otra vez; los demás, sí. Por eso `rename` lanzado desde la app también toma el del slug nuevo: así nadie registra ese dominio mientras se mueve. Una operación es de un solo objetivo: con varios, el comando no hace nada y la deja fallida.
- Los que preguntan antes (`link` con compose propio, `unlink`, `addon reset`, `addon remove --purge`, `db remove`, `volumes remove`, `ca rotate` y `ca remove`) toman el candado después de la respuesta, para no dejar a la app esperando mientras el usuario lee.
