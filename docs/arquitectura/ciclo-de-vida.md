# Ciclo de vida de la app

Qué pasa desde que se abre Dockyard hasta que se cierra: el arranque, el [supervisor](../glosario.md#supervisor) que mantiene las ventanas al día, las dos formas de salir y el [teardown](../glosario.md#teardown). Sirve a quien toca `NativeAppServiceProvider`, `App\Desktop` o `dockyard:supervise`, y a quien investiga por qué algo sigue corriendo después de cerrar la app.

Lo que ve y puede cambiar quien usa la app está en el manual: [uso diario](../manual/uso-diario.md).

## Arranque

`NativeAppServiceProvider::boot()` ([app/Providers/NativeAppServiceProvider.php](../../app/Providers/NativeAppServiceProvider.php)) corre una vez, cuando [NativePHP](../glosario.md#nativephp) termina de arrancar [Electron](../glosario.md#electron):

Antes de nada **borra una marca de salida** que hubiera quedado de una sesión anterior (`state/_quit.json`, ver [Salir](#salir)): si la app murió a mitad de una salida, el supervisor nuevo no debe cerrarla ni las ventanas mostrarla, aunque luego falle algo del arranque. Después fija el idioma de la interfaz y **comprueba que el Mac tiene macOS 15 o posterior** ([`MinimumMacOS`](../../app/Desktop/MinimumMacOS.php)), la versión mínima de la app. NativePHP no puede fijar la versión mínima del paquete y Electron abre desde macOS 13, así que, con un macOS anterior, un diálogo del sistema dice qué versión necesita y la app se cierra sin hacer nada de lo que sigue. La versión la da `sw_vers` (`Host::macOSVersion()`); si no responde, el arranque sigue.

1. **Pone al día la [base del registro](../glosario.md#base-del-registro)** (`DockyardDatabase::ensureMigrated()`), antes de que la ventana pida ninguna página: la primera vez crea sus tablas y, tras una actualización, ejecuta las [migraciones](../glosario.md#migracion) nuevas. Si falla, lo registra en el log y el arranque sigue, para que la barra de menús pueda salir y hacer el teardown (ver [persistencia.md](persistencia.md#el-esquema-y-las-migraciones)). Antes comprueba que la base se puede leer (`DockyardDatabase::problem()`); si no, no la migra y la ventana abre en la pantalla de recuperación (ver [persistencia.md](persistencia.md#una-base-que-no-se-puede-leer)).
2. **Borra las vistas compiladas** (`view:clear`). `native:run` copia el `storage/` del repo encima del de la app en cada arranque, con fecha nueva, y Blade daría por actual una vista compilada desde una versión anterior.
3. **Crea el menú de la app** y **abre la ventana principal** (`MainWindow::open(force: true)`), salvo que la app se abriera al iniciar sesión: entonces se queda en la barra de menús, sin ventana (ver [Abrir al iniciar sesión](#abrir-al-iniciar-sesión)).
4. **El [panel](../glosario.md#panel) en el navegador.** En desarrollo, si está activado, escribe en el log el enlace para abrir el panel en un navegador (ver [interfaz.md](interfaz.md#solo-las-ventanas-de-la-app)).
5. **Crea el icono de la barra de menús**, que abre el panel (`/menubar`, componente `MenuBar\Panel`) y tiene un menú contextual con «Abrir Dockyard» y «Salir de Dockyard». La app conserva su icono en el Dock.
6. **Da por fallidas las operaciones** cuyo proceso murió con la sesión anterior (`Operations::settleOrphans()`).
7. **Inicia el supervisor**: `ChildProcess::artisan('dockyard:supervise')`, persistente (NativePHP lo vuelve a arrancar si se cae) y con `handlesOwnShutdown: true`. No espera a que NativePHP lo detenga: termina solo cuando la app deja de responder (ver [El supervisor](#el-supervisor)).
8. **Lanza el arranque automático**, la [operación](../glosario.md#operacion) `launch` (`dockyard:launch`), si la base se puede leer, el [asistente de primer uso](../glosario.md#asistente) se completó y hay algo que iniciar (ver [El arranque automático](#el-arranque-automático)). Si no, olvida el resultado de un `launch` de otra sesión, para que la [capa de arranque](#la-capa-de-arranque) no muestre su fallo; no si otro proceso tiene todavía su candado.

### La ventana principal

**El asistente de primer uso.** Mientras el asistente no se ha completado (`onboarding_completed_at` en `config.json`) o el último `launch` dejó una comprobación obligatoria pendiente, el middleware `EnsureOnboardingIsCompleted` lleva cada sección de la ventana a `/setup` ([`Onboarding\Assistant`](../../app/Livewire/Onboarding/Assistant.php), patrón [«Asistente por pasos»](../diseno/patrones.md#asistente-de-primer-uso)). Su estado lo guarda [`Onboarding`](../../app/Dockyard/Environment/Onboarding.php). Al terminarlo, guarda que se completó, lanza `launch` si hay algo que iniciar y vuelve a Proyectos.

[`MainWindow`](../../app/Desktop/MainWindow.php) abre la ventana `main` (1240×800, mínimo 960×640, barra de título oculta, recuerda su posición y tamaño) o, si ya está abierta, la enfoca y, si se le da una dirección, la lleva a ella. Sabe si está abierta por una marca en la caché de Laravel, que borra el oyente `ForgetClosedMainWindow` cuando llega el evento `WindowClosed`. Si la sesión anterior terminó de golpe, la marca de abierta (y la de enfocada) sigue ahí y «Abrir Dockyard» solo enfocaría una ventana que no existe; por eso lo primero que hace `boot()` es borrar ambas.

**Cerrar la ventana no cierra la app.** Dockyard sigue en la barra de menús, como Herd; «Abrir Dockyard» (el menú contextual o el panel) la vuelve a abrir.

## El arranque automático

`launch` ([`Launch`](../../app/Dockyard/Operations/Launch.php), lanzada por [LaunchCommand](../../app/Console/Commands/LaunchCommand.php)) pone en marcha lo que la app necesita al abrirse: Docker, el router y lo marcado para iniciarse al abrir. Es una operación como las demás: tiene su log (`logs/launch.log`), se ve en curso y se puede cancelar.

**Cuándo se lanza** (`Launch::isNeeded()`): si el router arranca al abrir (`start_router_on_launch`), si hay algún [proyecto](../glosario.md#proyecto) o [complemento](../glosario.md#complemento) marcado con [«Iniciar al abrir Dockyard»](../glosario.md#iniciar-al-abrir), o en modo administrado, que inicia la máquina siempre. Sin nada de eso, en modo externo no se lanza.

```mermaid
flowchart TD
    B[NativeAppServiceProvider::boot] --> Q{"¿Base legible y<br>algo que iniciar?"}
    Q -->|No| N[No se lanza nada]
    Q -->|Sí| C{"¿Pasa lo obligatorio?"}
    C -->|No| CF["Falla: la ventana abre<br>el asistente en esa comprobación"]
    C -->|Sí| T{¿Teardown en curso?}
    T -->|Sí| TW[Lo espera, con un límite]
    T -->|No| D
    TW -->|Vence| F
    TW --> D{¿Docker responde?}
    D -->|No| W["Runtimes::wake():<br>lo abre y lo espera, con un límite"]
    W -->|"No se pudo abrir o vence"| F[Falla: no inicia nada]
    W -->|Responde| R
    D -->|Sí| R[Router, si arranca al abrir]
    R --> A[Complementos marcados]
    A --> P[Proyectos marcados]
    P --> X{¿Falló alguno?}
    X -->|Sí| F2["Falla y los nombra:<br>«No se iniciaron shop, mysql.»"]
    X -->|No| OK[Termina bien]
```

1. **Comprueba lo obligatorio** (`EnvironmentChecks::mandatory()`): en modo externo, el binario de Docker con Compose y Buildx; en modo administrado, las herramientas de la máquina y que la máquina exista. Compose, Buildx, Colima y mkcert, además, en su versión mínima (`EnvironmentChecks::MINIMUM_VERSIONS`; cuáles son, en el [manual](../manual/primer-uso.md#qué-se-instala-según-el-modo)): Compose, por las etiquetas `!override` y `!reset` del override; Buildx, la que usa Compose para construir; Colima, por `delete --data`. La versión de una fórmula se lee de la carpeta de Homebrew y la de un complemento de tu Docker, de su `version`; una que no se puede leer no bloquea. Son las [comprobaciones de entorno](../glosario.md#comprobacion-de-entorno) que no esperan a ningún proceso lento. Si una falla, `launch` falla al momento sin iniciar nada y deja esa comprobación pendiente: la ventana abre el asistente en el paso Instalar, aunque ya se hubiera completado, y con la app sin ventana el aviso del sistema la abre ahí. Si pasan, borra una comprobación pendiente de otra vez.
2. **Espera a un teardown en curso** (el de ⌘Q justo antes de volver a abrir), con un límite (ver [Teardown](#teardown)). Si vence sin que termine, falla sin iniciar nada: «No terminó de detenerse todo en :minutes minutos.»
3. **Hace que Docker responda.** Si no responde, lo abre según el entorno en uso y lo espera, como mucho `dockyard.launch.docker_timeout` (cuánto es, en [Uso diario](../manual/uso-diario.md#al-abrir-dockyard)); cómo se abre cada motor está en [entorno-de-contenedores.md](entorno-de-contenedores.md#despertar-docker-al-abrir-la-app). Si no se pudo abrir o no responde a tiempo, falla sin iniciar nada.
4. **Inicia, por grupos y en orden:** el router (operación `router`, «Iniciando el router»), los complementos marcados y, al final, los proyectos marcados, porque un proyecto suele necesitar su base de datos. Cada uno es su propia operación, la misma que lanza su botón «Iniciar», salvo que un proyecto deja detenidos los servicios que el usuario detuvo a mano (`dockyard:resume`, ver [proyectos.md](proyectos.md#detener-un-solo-servicio)): su tarjeta dice «Iniciando…», se puede cancelar, y lo que ya tenía una operación en curso no se lanza dos veces. Los de un grupo se lanzan a la vez y `launch` espera a que terminen todos antes del siguiente grupo.
5. **Uno que falla no para a los demás.** Al final, `launch` falla nombrando lo que no se inició.

**Sus pasos.** Mientras prepara Docker, `launch` publica el paso en el estado de su operación. Nace ya con el primero (`Launch::firstStep()`), escrito al lanzarla, para que una ventana que se pinta antes de que arranque su proceso ya muestre la capa. Después lo cambia (`step`) y lo borra cuando Docker responde. Qué dice cada paso está en el [manual](../manual/uso-diario.md#la-capa-de-arranque). Lo leen la capa de arranque y la cabecera del panel de la barra de menús, sin lanzar procesos.

**El aviso del sistema.** De `launch` solo se anuncia el fallo, y solo si la ventana no está delante (ver [operaciones.md](operaciones.md#al-terminar)). Pulsarlo abre los proyectos.

### La capa de arranque

[`LaunchLayer`](../../app/Livewire/LaunchLayer.php) (patrón [«Arranque»](../diseno/patrones.md#arranque)) es un `modal` `variant="cover"` del layout de la ventana principal, conservado entre páginas con `@persist`:

- **Cubre la ventana** cuando `launch` está preparando Docker (en curso y con un paso) o falló, y Docker no responde. Lo que decide es Docker: si responde, la capa no aparece, que es lo normal porque salir no detiene la máquina de Dockyard. Se quita sola cuando Docker responde; el router y lo marcado siguen iniciándose debajo, con sus estados de siempre.
- **Muestra** el paso de `launch`, o su motivo si falló, y su log. Sus botones y lo que hace cada uno están en el [manual](../manual/uso-diario.md#la-capa-de-arranque): reintentar lanza `launch` de nuevo, y seguir sin Docker deja el aviso `docker-callout` de siempre mientras el arranque sigue en segundo plano.
- Se entera de los cambios por el aviso del supervisor y, de respaldo, sondea cada 5 segundos.

### Abrir al iniciar sesión

Cómo se comporta para el usuario está en el [manual](../manual/uso-diario.md#abrir-al-iniciar-sesión). La casilla «Abrir Dockyard al iniciar sesión» de Preferencias usa [`LoginItem`](../../app/Dockyard/Host/LoginItem.php), a través de `Dockyard` (`canOpenAtLogin()`, `opensAtLogin()`, `openAtLogin()`). NativePHP sabe activar el [elemento de inicio](../glosario.md#elemento-de-inicio) del sistema, pero no decir si la app se abrió así, y sin saberlo no puede abrir sin ventana. Por eso Dockyard usa un [LaunchAgent](../glosario.md#launchagent) propio, que además no exige una app firmada:

- **Activarlo** escribe `~/Library/LaunchAgents/<app_id>.login.plist`, con `RunAtLoad` y solo para la sesión gráfica (`LimitLoadToSessionType: Aqua`), y lo habilita con `launchctl enable`. Al iniciar sesión, el agente abre la app con `open --env DOCKYARD_LAUNCHED_AT_LOGIN=1 -a <app>`, que pone la variable en el entorno de la app. **Desactivarlo** borra el archivo.
- **Lo que dice la casilla:** el archivo existe y `launchctl print-disabled` no lo da por desactivado, que es lo que hace Ajustes del Sistema → Ítems de inicio al apagarlo.
- **Al arrancar,** `Dockyard::launchedAtLogin()` mira la variable: con ella, la app vino del inicio de sesión y no abre la ventana. Llega porque Electron pasa su entorno al PHP que sirve la app (comprobado en el código de NativePHP). Se lee con `getenv()` al crear `LoginItem`, nunca con `config()`: la pone el lanzador en el entorno del proceso y ningún archivo de configuración la tiene. Sigue en el entorno de la app y de lo que lanza hasta que se cierra: solo el arranque la pregunta.
- **Solo en la app instalada.** Fuera de un `.app` (con `native:run`), `isSupported()` es falso y la casilla sale desactivada y lo dice: el agente abriría la app por su ruta, que en desarrollo no existe.

## El supervisor

`dockyard:supervise` ([SuperviseCommand](../../app/Console/Commands/SuperviseCommand.php)) es un proceso hijo de la app que vive mientras ella vive. Cada *tick* (500 ms; `--tick` lo cambia) llama a `Supervisor::tick()` ([app/Desktop/Supervisor.php](../../app/Desktop/Supervisor.php)), que reparte el trabajo entre las clases de [app/Desktop/Supervision/](../../app/Desktop/Supervision) y hace siete cosas:

1. **Publica lo que corre en Docker** en `state/_docker.json` (abajo), para que las ventanas no tengan que preguntárselo.
2. **Inicia de nuevo la máquina de Dockyard** cuando se detiene sin que Dockyard lo haya pedido (ver [Si la máquina de Dockyard se detiene](#si-la-máquina-de-dockyard-se-detiene)), salvo mientras sale.
3. **Comprueba si responden los sitios** de los proyectos en marcha y lo publica en `state/_sites.json` (ver [Los sitios](#los-sitios)).
4. **Difunde los cambios** a las ventanas (abajo) y, tras cada cambio, **anuncia las operaciones que terminaron** con una notificación del sistema si la ventana no está delante (ver [operaciones.md](operaciones.md#al-terminar)).
5. **Lanza la captura de [miniaturas](../glosario.md#miniatura) vencidas**: cada 60 segundos mira si alguna toca y solo entonces lanza la operación (ver [miniaturas.md](miniaturas.md#cuándo-se-captura)).
6. **Limpia la caché de build de la máquina de Dockyard**, una vez al día (ver [entorno-de-contenedores.md](entorno-de-contenedores.md#la-caché-de-build)).
7. **Lleva a cabo una salida pedida desde la barra de menús** (ver [Salir](#salir)).

Un *tick* que falla se registra y el siguiente corre igual: un error no tumba el supervisor. Termine como termine el bucle, el supervisor suelta lo que tiene (`Supervisor::stop()`) antes de salir.

Al arrancar lanza también el [watchdog](#el-watchdog).

**Cuándo termina.** Al arrancar busca el proceso que escucha en el puerto de la API de NativePHP (`nativephp-internal.api_url`), que es el de la app (`Host::listenerOf()`, con `lsof`). Cada 2 segundos comprueba que ese proceso sigue vivo (`Host::isRunning()`, con `posix_kill`); cuando no, sale del bucle. No basta con que el puerto responda: mientras un diálogo nativo está abierto, la app no atiende el puerto y sigue viva. Si no lo encuentra, lo busca de nuevo en las comprobaciones siguientes, hasta cinco veces en total: la app puede no escuchar aún cuando arranca el supervisor. Si no se sabe el proceso (sin `lsof`), no puede saberlo y sigue hasta que lo terminen. También termina limpio con SIGTERM, SIGINT o SIGHUP, que atrapa con `pcntl`, una extensión que trae el PHP propio de la app.

### Sincronización de las ventanas

Lo que muestra Dockyard puede cambiar desde cualquier sitio: otra ventana, el CLI, una operación en segundo plano o el propio Docker. [`ChangeWatcher`](../../app/Desktop/ChangeWatcher.php) lo detecta de dos formas:

- **Base del registro.** Mantiene abierta una conexión propia a `dockyard.sqlite` y le pregunta [`PRAGMA data_version`](../glosario.md#data-version), que cambia cuando otra conexión confirma una escritura: proyectos, servicios y complementos guardados por cualquier proceso, también por el propio supervisor, que escribe con otra conexión. Si la base no se puede leer, no cuenta como cambio y la conexión se vuelve a abrir en la siguiente comprobación. Si el archivo se sustituye (al recuperar el registro), aparece o desaparece, lo nota porque cambia su inodo y lo cuenta como cambio aunque el nuevo no se pueda leer; cierra su conexión y también la que el supervisor usa para leer y escribir, para que las dos se abran sobre el archivo nuevo. Un archivo que falta no lo crea: eso queda para la app o el CLI.
- **Archivos.** Calcula una [huella](../glosario.md#huella) (xxh3) de `config.json`, la CA y todos los archivos de `state/`, `custom/`, `composes/`, los certificados, los sitios y sus directivas aplicadas. Compara el contenido, no la fecha: reescribir un archivo igual no es un cambio. Para no leerlos todos dos veces por segundo, un archivo cuya fecha y tamaño no cambiaron conserva el hash de su última lectura; solo se lee el que cambió. Como la fecha cuenta segundos enteros, un archivo escrito en el mismo segundo en que se leyó se vuelve a leer hasta que ese segundo pasa: podría cambiar otra vez sin que se mueva ni la fecha ni el tamaño. Las miniaturas se comparan solo por fecha y tamaño. Los logs, los [overrides](../glosario.md#override) y el `Caddyfile` no entran.

Lo que cambia en Docker entra por los archivos: el estado de Docker que publica el supervisor (abajo) está en `state/`, así que la huella lo ve. El supervisor lo publica, igual que el resultado de los [sitios](#los-sitios), antes de comparar la huella, y el cambio se difunde en el mismo *tick*.

```mermaid
sequenceDiagram
    participant C as CLI / operación / Docker
    participant D as dockyard.sqlite
    participant H as ~/.dockyard
    participant S as Supervisor (cada 500 ms)
    participant N as NativePHP
    participant V as Ventanas y panel
    C->>D: guarda el proyecto shop (commit)
    C->>H: escribe router/sites/shop.caddy
    S->>D: PRAGMA data_version
    D-->>S: cambió
    S->>H: ¿cambió la huella?
    S->>N: event(new StateChanged)
    N->>V: native:App\Events\StateChanged
    V->>V: cada componente vuelve a renderizar
```

Ante un cambio, el supervisor lanza `App\Events\StateChanged` (`ShouldBroadcastNow`, canal `nativephp`). No hay servidor de *broadcasting* (`BROADCAST_CONNECTION=null`): NativePHP reenvía el evento a todas las ventanas por su cuenta, y cada componente que usa `InteractsWithDesktop` lo escucha como `native:App\Events\StateChanged` y vuelve a renderizar (ver [interfaz.md](interfaz.md#cuándo-se-actualiza)). Sale como mucho un evento por segundo; los cambios que llegan mientras tanto se juntan en el siguiente. Si el envío falla, el cambio sigue pendiente y sale de nuevo pasado ese segundo.

La primera comprobación toma la referencia y avisa una vez a todas las ventanas: una ventana que se abrió antes que el supervisor se habría perdido lo que cambió entre medias (el `launch` que la app acaba de lanzar). Los cambios cuentan desde la segunda.

### El estado de Docker

[`DockerStatusPublisher`](../../app/Desktop/DockerStatusPublisher.php) mantiene al día `state/_docker.json` ([`SharedDockerStatus`](../../app/Dockyard/Docker/SharedDockerStatus.php)): si Docker responde y los contenedores de cada [proyecto de Compose](../glosario.md#proyecto-de-compose), con los mismos campos que da `docker ps`. El guion bajo lo separa de los archivos de las operaciones, como `_quit.json`.

- **Cuándo lista.** Mantiene abierto un `docker events` filtrado a eventos de contenedores (crear, arrancar, morir, destruir, pausar, reanudar, renombrar) y vuelve a listar con `docker ps` al arrancar, con cada evento, cuando `docker events` termina (Docker se cayó) y cuando vuelve a conectarse, cosa que intenta cada 10 segundos. Además lista una vez por minuto: el tiempo en marcha («Up 3 minutes») y el estado de los *healthchecks* cambian sin evento. El proceso de `docker events` guarda todo lo que imprime y Laravel no permite vaciarlo, así que pasados 64 KB lo sustituye por otro y vuelve a listar para cubrir lo que pasó entre los dos.
- **Mientras un contenedor se recrea.** Compose crea primero el nuevo, con el id del viejo delante del nombre (`<id>_shop-web-1`), y le da el suyo cuando el viejo ha terminado, que puede tardar 10 segundos o más. En ese rato los dos son del mismo servicio; el nuevo se deja fuera hasta que el viejo desaparece, para que el servicio no salga dos veces ni el proyecto parezca «Parcial».
- **Sin bloquear.** `docker ps` corre en segundo plano y el supervisor lo recoge en los *ticks* siguientes. Si tarda más de 15 segundos, lo termina y lo cuenta como un fallo: un Docker colgado no retrasa las demás tareas del supervisor. Si Docker respondía, un solo fallo (lo normal al despertar el Mac) no basta: repite el listado a los 10 segundos y solo publica que Docker no responde si ese también falla. Así un tropiezo pasajero no muestra el aviso ni pone en marcha la recuperación de la máquina.
- **Solo si cambia.** Compara con lo que ya dice el archivo y no lo reescribe si es igual: cada escritura refresca todas las ventanas.
- **Cuándo vale.** El supervisor tiene el [candado](../glosario.md#candado-de-archivo) `state/_docker.lock` mientras publica. El sistema lo suelta cuando el proceso termina, de cualquier forma que termine, así que con la app cerrada o el supervisor muerto el archivo queda caducado y quien lo lea pregunta a Docker. Si hay dos supervisores, solo publica el que tiene el candado.

**Lo que estaba en marcha.** Cada vez que Docker responde, guarda además en `state/_last-running.json` los proyectos de Compose con algún contenedor en marcha o que se reinicia en bucle (`SharedDockerStatus::lastRunning()`). Lo usa la recuperación de la máquina.

### Si la máquina de Dockyard se detiene

En modo administrado, cuando el estado publicado pasa de «responde» a «no responde» sin que Dockyard lo haya pedido, el supervisor pide una recuperación (patrón [«Si la máquina se detiene»](../diseno/patrones.md#si-la-máquina-se-detiene)). [`MachineRecovery`](../../app/Dockyard/Runtime/MachineRecovery.php) decide si es una caída (`isDrop()`): la máquina no se detuvo desde Dockyard (no está la marca `state/_machine-stopped` que deja `stop`) y no corre ninguna operación que la detenga o la inicie por su cuenta (`runtime`, `teardown`, `launch` ni `setup`), ni una salida.

- **Un intento por caída.** Lanza la operación `runtime` con la acción interna `recover` («Iniciando de nuevo la máquina de Dockyard»): inicia la máquina y después, cada uno como su operación y en el orden de `launch`, el router y los complementos y proyectos que estaban en marcha según `_last-running.json` (`MachineRecovery::startAgain()`). Los servicios que el usuario detuvo a mano siguen detenidos.
- **Si falla,** el aviso `docker-callout` de las vistas dice el motivo con «Reintentar» y «Ver registro». No hay más intentos automáticos hasta que el usuario reintenta o Docker vuelve a responder.
- **En modo externo** no hay recuperación: el aviso pide al usuario que inicie su Docker.

`startAgain()` lo usan también cambiar los recursos de la máquina y actualizar las herramientas, que la reinician (ver [entorno-de-contenedores.md](entorno-de-contenedores.md)).

**Quién lo lee.** Solo las ventanas: en una petición HTTP, `Docker` recibe `SharedDockerStatus` y `available()` y `containersByComposeProject()` salen del archivo mientras vale. Si está caducado, un `docker ps` responde las dos cosas y la respuesta se guarda durante la petición. `freshContainersByComposeProject()` y `containersByComposeProjectOrFail()` preguntan siempre a Docker, también en las ventanas. El CLI y las [operaciones](operaciones.md) no lo leen: el CLI puede usarse con la app cerrada, y lo que decide una operación no puede esperar a que el supervisor se ponga al día.

### Los sitios

[`SiteCheckSchedule`](../../app/Desktop/Supervision/SiteCheckSchedule.php) comprueba si responden los sitios de los proyectos en marcha y lo publica en `state/_sites.json` ([`SiteChecks`](../../app/Dockyard/Projects/SiteChecks.php)), para que ninguna ventana tenga que pedir un sitio: la app atiende una petición a la vez, y un sitio que tarda en responder retendría cada clic.

- **Cuáles.** Los proyectos con algún contenedor en marcha, o que se reinicia en bucle, según el estado de Docker publicado. Uno que acaba de arrancar se comprueba en el siguiente segundo. El resultado de un proyecto que se detiene o se quita se borra, y el de todos mientras Docker no responde.
- **Cada cuánto.** Cada 30 segundos mientras el sitio responde y cada 5 mientras no. Tras dos minutos seguidos sin responder vuelve a 30 segundos, para no arrancar un PHP cada pocos segundos mientras la app sigue abierta en la barra de menús.
- **Sin bloquear.** Lanza un proceso hijo, `dockyard:probe <slugs>` (`Operations::startArtisan()`), que pide todos los sitios que tocan a la vez (`SitePreview::probeMany()`, con las mismas reglas que una comprobación suelta) e imprime el resultado en JSON. El supervisor lo recoge en los *ticks* siguientes, como el listado de Docker. Solo corre un lote a la vez; si tarda más de 10 segundos, lo termina y sus sitios quedan como «no se pudo comprobar».
- **Solo si cambia.** El archivo se reescribe solo cuando cambia el resultado de un sitio (si responde, el código de estado, si se pudo comprobar), no cuando cambia solo el texto del error, que es distinto en cada intento. Cada entrada guarda desde cuándo vale ese resultado (`since`), no la hora de la última comprobación: así no se refrescan todas las ventanas cada 30 segundos.
- **Cuándo vale.** Como `_docker.json`, solo mientras el supervisor tiene `state/_docker.lock`, y solo comprueba el supervisor que lo tiene. Al arrancar, el archivo de la sesión anterior se limita en el primer vistazo a los proyectos en marcha.

## Salir

Hay dos caminos, y los dos acaban en el teardown salvo que el ajuste `teardown_on_quit` esté desactivado.

```mermaid
sequenceDiagram
    actor U as Usuario
    participant A as App (Electron + PHP)
    participant S as Supervisor
    participant W as Watchdog
    participant T as Operación teardown
    rect rgba(128, 128, 128, 0.1)
    Note over U,T: Salir desde la barra de menús
    U->>A: «Salir» en el panel o «Salir de Dockyard»
    A->>A: Quit::request(): escribe state/_quit.json, «Saliendo…»
    S->>S: ve la marca
    S->>T: dispatch('teardown')
    Note over A: las ventanas muestran el progreso
    T-->>S: successful
    S->>A: App::quit()
    A-->>W: el proceso de la app termina
    Note over W: hay marca de salida: no hace nada
    end
    rect rgba(128, 128, 128, 0.1)
    Note over U,T: ⌘Q, el Dock, cerrar sesión o un fallo
    U->>A: ⌘Q
    A-->>A: se cierra al momento
    A-->>W: el proceso de la app termina
    W->>T: dispatch('teardown')
    Note over T: corre con la app ya cerrada
    end
```

### Desde la barra de menús

El botón «Salir» del panel y «Salir de Dockyard» del menú contextual (evento `QuitClicked`, oyente `RequestQuit`) llaman a [`Quit::request()`](../../app/Desktop/Quit.php):

- Si `teardown_on_quit` está desactivado, o no hay nada que detener (`Dockyard::hasAnythingToTearDown()`: Docker no responde, o no hay [proyectos](../glosario.md#proyecto) ni complementos registrados con contenedores y el router está parado), la app sale al momento.
- Si no, escribe la marca de salida `state/_quit.json` y pone «Saliendo…» junto al icono de la barra de menús. Mientras la marca existe, el panel de la barra de menús y el estado del router de la barra lateral lo indican y desactivan sus botones. La marca guarda cuándo se pidió (`requested_at`) y caduca a los cinco minutos (`Quit::EXPIRES_AFTER_SECONDS`), más de lo que el supervisor espera al teardown y a que la app se cierre: una marca que dejó un supervisor caído ya no cuenta, y salir otra vez la vuelve a escribir. Una marca sin su hora no cuenta.

El supervisor ve la marca en su siguiente *tick* y:

1. lanza la operación `teardown`, que las ventanas muestran en curso;
2. cuando termina bien, llama a `App::quit()`;
3. si el teardown falla, pasa de su plazo o la app no se cierra a tiempo después de pedirlo (`MenuBarQuit::TEARDOWN_TIMEOUT_SECONDS` y `EXIT_TIMEOUT_SECONDS`), **cancela la salida**: borra la marca, quita «Saliendo…» y lo notifica. La app sigue abierta. Lo que ve el usuario está en el [manual](../manual/uso-diario.md#cerrar-y-salir).

### ⌘Q, el Dock, cerrar sesión o un fallo

Estos cierran la app al momento: no hay tiempo de detener nada antes, y un fallo no avisa a ningún proceso de la app. Lo resuelve el [watchdog](../glosario.md#watchdog).

### El watchdog

`Supervisor::guard()` ([AppWatchdog](../../app/Desktop/Supervision/AppWatchdog.php)) lanza, al arrancar el supervisor, un proceso desacoplado con `Operations::detach()` (su propio [grupo de procesos](../glosario.md#grupo-de-procesos), así que sobrevive al cierre de la app; log en `logs/watchdog.log`, que al lanzarlo se recorta a sus últimos 64 KiB, `AppWatchdog::LOG_BYTES`). Es el comando `dockyard:watchdog <pid>` ([WatchdogCommand](../../app/Console/Commands/WatchdogCommand.php)), que:

1. espera a que termine el proceso de la app, el que escucha en el puerto de la API, comprobándolo con `Host::isRunning()` cada segundo (`--tick` lo cambia);
2. llama a `Supervisor::shutdown()`.

Vigila el proceso, nunca el puerto: un diálogo nativo abierto más o menos un minuto y medio basta para que el puerto deje de aceptar conexiones con la app viva. Si no se sabe el proceso (sin `lsof`), el supervisor no lanza watchdog y lo dice en su salida; si lo encuentra en una búsqueda posterior, lo lanza entonces.

Hay un solo watchdog por app. Mientras vigila tiene el [candado](../glosario.md#candado-de-archivo) `state/_watchdog.lock` con el PID de la app dentro. `guard()` no lanza otro si ya lo lanzó o si el candado dice que alguien vigila ya ese proceso (un supervisor que NativePHP volvió a arrancar), y un watchdog que encuentra el candado tomado para el mismo proceso se va sin hacer nada.

`Supervisor::shutdown()` lanza la operación `teardown` en segundo plano, salvo que exista la marca de salida (la salida desde la barra de menús ya lo detuvo todo, o lo está haciendo) o que `teardown_on_quit` esté desactivado. El teardown corre con la app ya cerrada.

Fuera de la app (sin `nativephp-internal.running`) no hay proceso que vigilar: el supervisor tampoco lanza watchdog.

## Teardown

`Dockyard::teardown()` ([app/Dockyard/Dockyard.php](../../app/Dockyard/Dockyard.php)):

1. Cancela un `launch` en curso (`Launch::cancel()`), también con Docker sin responder: es una operación aparte y sobrevive al cierre de la app, así que, si siguiera esperando a Docker, iniciaría el router y lo marcado justo después del teardown. Las operaciones que ya lanzó no se cancelan: lo que inician lo detienen los pasos siguientes.
2. Si Docker no responde, no hace nada más.
3. Reúne los [proyectos de Compose](../glosario.md#proyecto-de-compose) de los proyectos y complementos **registrados** que tienen contenedores, en cualquier estado. Un proyecto de Compose que Dockyard no conoce nunca se toca.
4. Los detiene en paralelo con `Docker::downMany()` (los pasos de `composeDown()`: una sola lista de contenedores por etiqueta y, cada paso para todos a la vez, un proceso por proyecto, `docker stop --timeout 5`, `docker rm --force --volumes` y `compose down --remove-orphans`), para que quepa en el poco tiempo que hay al salir y no queden volúmenes anónimos (ver [compose.md](compose.md#compose-generado)). Si el proceso de un proyecto pasa de su timeout, ese proyecto cuenta como no detenido y los demás, y el router, se siguen deteniendo.
5. Detiene el router (`router down`).

Con la base del registro ilegible, `dockyard:teardown` corre igualmente, pero no puede saber qué proyectos y complementos son de Dockyard: detiene solo el router y deja un [aviso](operaciones.md#avisos) de que los demás siguen en marcha. El supervisor también corre sin la base, así que «Salir» de la barra de menús y el watchdog siguen funcionando.

`dockyard:teardown` informa de cada proyecto de Compose y falla si alguno no se detuvo. No borra volúmenes ni registros: al volver a iniciar un proyecto o un complemento, sigue donde estaba. Al abrir la app, `launch` inicia de nuevo el router y lo marcado con «Iniciar al abrir Dockyard»; lo demás se inicia a mano.

**Reabrir justo después de salir.** Si la app se vuelve a abrir mientras el teardown de ⌘Q sigue en curso, el arranque pararía lo que inicia justo después de iniciarlo. Por eso `launch`, y también `dockyard:router up`, esperan a que termine una operación `teardown` en curso (`TEARDOWN_WAIT_SECONDS`; cuánto es, en [Uso diario](../manual/uso-diario.md#al-abrir-dockyard)).

**La máquina de Dockyard sigue en marcha.** En [modo administrado](../glosario.md#modos-del-entorno), el teardown detiene los contenedores pero no la máquina, para no esperar su arranque cada vez: al volver a abrir la app, Docker ya responde. Se detiene a mano (ver el [manual](../manual/docker.md#iniciar-detener-y-reiniciar) y [entorno-de-contenedores.md](entorno-de-contenedores.md#qué-se-puede-hacer-con-ella)). Qué se detiene al salir, visto por el usuario, está en [Cerrar y salir](../manual/uso-diario.md#cerrar-y-salir).

## Ajustes que intervienen

Sus valores de fábrica están en el [manual](../manual/ajustes.md#preferencias).

| Ajuste | Efecto |
|---|---|
| `start_router_on_launch` | `launch` inicia el router al abrir la app. |
| «Iniciar al abrir Dockyard» de cada proyecto y complemento (`start_on_launch`, en la [base del registro](../glosario.md#base-del-registro)) | `launch` lo inicia al abrir la app. |
| «Abrir Dockyard al iniciar sesión» (el LaunchAgent, no `config.json`) | macOS abre la app al iniciar sesión, sin ventana. |
| `teardown_on_quit` | Detiene todo al salir, por cualquiera de los dos caminos. Desactivado, los proyectos siguen corriendo con la app cerrada. |
| `thumbnail_interval` | Con 0, el supervisor no lanza capturas. |
