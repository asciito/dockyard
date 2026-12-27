# Visión general

Qué es Dockyard por dentro: sus piezas, cómo se hablan y por dónde pasa una petición desde el navegador hasta el contenedor. Es el punto de partida para quien va a cambiar el código; el resto de documentos de [arquitectura](README.md) entra en cada pieza.

Lo que ve y puede cambiar quien usa la app está en el manual: [manual de uso](../manual/README.md).

## Qué hace

Dockyard sirve cada [proyecto](../glosario.md#proyecto) (una carpeta con su propio compose) en `https://<slug>.localhost`. Para eso:

1. Un [router](../glosario.md#router) ([Caddy](../glosario.md#caddy)) escucha en los puertos HTTP y HTTPS del equipo que dicen los [ajustes](../manual/ajustes.md#preferencias).
2. Cada proyecto se conecta a una [red compartida](../glosario.md#red-compartida) de Docker, `dockyard`, con su [slug](../glosario.md#slug) como [alias de red](../glosario.md#alias-de-red).
3. El router reenvía `<slug>.localhost` a ese alias.

El compose del proyecto nunca se modifica: lo que hace falta para enrutarlo va en un [override](../glosario.md#override) que Dockyard genera aparte (ver [compose.md](compose.md)).

## Recorrido de una petición

```mermaid
flowchart LR
    B["Navegador<br>https://shop.localhost"] -->|"*.localhost → 127.0.0.1<br>(el sistema, sin DNS)"| C
    subgraph Docker
        C["dockyard-caddy<br>puertos HTTP y HTTPS"] -->|"red dockyard<br>alias shop"| W["Servicio web<br>del proyecto shop"]
        W --- D["Otros servicios<br>(base de datos, colas…)"]
    end
```

1. El sistema resuelve cualquier `*.localhost` a `127.0.0.1` por su cuenta: no hay servidor DNS ni archivo de resolución (ver [dns.md](dns.md)).
2. El contenedor `dockyard-caddy` recibe la petición. Su [sitio](../glosario.md#sitio) `shop.caddy` dice adónde va: `reverse_proxy shop:80`. Si el proyecto tiene HTTPS, usa su certificado (ver [router.md](router.md)).
3. En la red `dockyard`, `shop` es el alias del [servicio](../glosario.md#servicio) web del proyecto, que el override le da. El puerto es el [upstream](../glosario.md#upstream) registrado.
4. Si el contenedor está apagado o falla, la respuesta la da Caddy con una página de error propia y la cabecera `X-Dockyard-Error`. Si responde la app, su respuesta pasa tal cual, aunque sea un error.

## Piezas

```mermaid
flowchart TD
    UI["Ventanas<br>(Livewire)"] --> F
    CLI["CLI dockyard<br>(comandos artisan)"] --> F
    SUP["Supervisor"] --> F
    F["App\Dockyard\Dockyard<br>(fachada)"] --> PRJ["ProjectLinker<br>ProjectRenamer<br>ProjectRemover<br>ProjectCompose<br>ProjectPublisher<br>ProjectRunner<br>ProjectHttps<br>ViteServers<br>ProjectTerminal<br>SitePreview"]
    F --> REG["Project (modelo)<br>ProjectLocator<br>Settings"]
    PRJ --> REG
    PRJ --> CMP
    PRJ --> RT
    PRJ --> CRT
    PRJ --> DK
    F --> CMP["ComposeFiles<br>ComposeFallbackReader<br>ComposeInspector<br>ComposeOverride<br>ComposeTemplate<br>CustomOverride"]
    F --> RT["Router<br>RouterStack<br>ErrorPages<br>CaddyConfig<br>CustomSite"]
    F --> CRT["LocalCa<br>Certificates"]
    F --> ADD["Addons"]
    F --> DET["ProjectDetector"]
    F --> HOST["Host<br>LoginItem"]
    F --> LCH["Launch"]
    LCH --> CR
    RT --> DK["Docker"]
    CRT --> RT
    CRT --> PRJ
    ADD --> DK
    F --> DK
    DK --> CR["Runtimes<br>ExternalDocker<br>ManagedColima"]
    REG --> FS[("~/.dockyard")]
    CMP --> FS
    RT --> FS
    DK --> D[("Docker Engine")]
    CR --> D
    HOST --> OS[("macOS")]
```

| Pieza | Qué hace | Dónde se explica |
|---|---|---|
| [`Dockyard`](../../app/Dockyard/Dockyard.php) | La [fachada](../glosario.md#fachada): registrar, iniciar, detener, reiniciar, HTTPS, estado, sincronizar, [teardown](../glosario.md#teardown); también `pullWarnings()`, que entrega y olvida los avisos que `Warnings` juntó. La interfaz, el CLI y el [supervisor](../glosario.md#supervisor) solo hablan con ella. | Este documento |
| Las clases de [app/Dockyard/Projects](../../app/Dockyard/Projects) | El trabajo sobre un proyecto, una responsabilidad cada una: registrarlo (`ProjectLinker`), renombrarlo (`ProjectRenamer`), quitarlo (`ProjectRemover`), saber con qué compose corre (`ProjectCompose`), escribir su sitio y su override (`ProjectPublisher`), iniciarlo y detenerlo (`ProjectRunner`), su HTTPS (`ProjectHttps`), recrear sus servidores Vite (`ViteServers`), los comandos en sus contenedores (`ProjectTerminal`) y la sonda y la miniatura (`SitePreview`). | [proyectos.md](proyectos.md), [https.md](https.md), [cli.md](cli.md), [miniaturas.md](miniaturas.md) |
| El modelo [`Project`](../../app/Models/Project.php), [`ProjectLocator`](../../app/Dockyard/Projects/ProjectLocator.php) y [`ProjectDetector`](../../app/Dockyard/Detection/ProjectDetector.php) | Guardar proyectos en la base del registro y buscarlos por slug; encontrar el de una carpeta; detectar si es Laravel, WordPress o Vite. | [proyectos.md](proyectos.md), [persistencia.md](persistencia.md#la-base-del-registro) |
| [`ComposeFiles`](../../app/Dockyard/Compose/ComposeFiles.php), [`ComposeFallbackReader`](../../app/Dockyard/Compose/ComposeFallbackReader.php), [`ComposeInspector`](../../app/Dockyard/Compose/ComposeInspector.php), [`ComposeOverride`](../../app/Dockyard/Compose/ComposeOverride.php), [`ComposeTemplate`](../../app/Dockyard/Compose/ComposeTemplate.php), [`CustomOverride`](../../app/Dockyard/Compose/CustomOverride.php) | Encontrar los archivos de Compose de la carpeta, leerlos sin Compose, elegir el servicio web, generar el override, generar un compose para carpetas Laravel, WordPress o Vite sin él, y el override del usuario. | [compose.md](compose.md) |
| [`Router`](../../app/Dockyard/Router/Router.php), [`RouterStack`](../../app/Dockyard/Router/RouterStack.php), [`ErrorPages`](../../app/Dockyard/Router/ErrorPages.php), [`CaddyConfig`](../../app/Dockyard/Router/CaddyConfig.php) y [`CustomSite`](../../app/Dockyard/Router/CustomSite.php) | El router, su stack, sus páginas de error, la configuración de Caddy y las directivas del usuario. | [router.md](router.md) |
| [`LocalCa`](../../app/Dockyard/Certificates/LocalCa.php) y [`Certificates`](../../app/Dockyard/Certificates/Certificates.php) | La [CA local](../glosario.md#ca-local) (crearla, la confianza de macOS y Firefox, renovarla y borrarla) y los certificados. | [https.md](https.md) |
| [`Addons`](../../app/Dockyard/Addons/Addons.php) | Los [complementos](../glosario.md#complemento): MySQL, PostgreSQL, Redis… Es la entrada y delega en clases pequeñas (`AddonLifecycle`, `AddonCompose`, `AddonAllocator`, `AddonRules`, `AddonConnection`). | [complementos.md](complementos.md) |
| [`Docker`](../../app/Dockyard/Docker/Docker.php) | La única puerta a Docker (abajo). | Este documento |
| [`Runtimes`](../../app/Dockyard/Runtime/Runtimes.php), [`ExternalDocker`](../../app/Dockyard/Runtime/ExternalDocker.php) y [`ManagedColima`](../../app/Dockyard/Runtime/ManagedColima.php) | El [entorno de contenedores](../glosario.md#entorno-de-contenedores): el Docker del usuario o la máquina de Dockyard, a cuál habla `Docker` y cómo se despierta. | [entorno-de-contenedores.md](entorno-de-contenedores.md) |
| [`Launch`](../../app/Dockyard/Operations/Launch.php) | El arranque automático: despierta Docker e inicia el router y lo marcado. | [ciclo-de-vida.md](ciclo-de-vida.md#el-arranque-automático) |
| [`Host`](../../app/Dockyard/Host/Host.php) | La integración con macOS (abajo). | Este documento |
| Los traits de [Concerns](../../app/Dockyard/Concerns) | Reparten por tema los métodos de la fachada; casi todos solo delegan, con alguna rama pequeña propia. `launchFirstStep()` (en `ManagesRuntime`) dice con qué paso empieza un arranque. `Host` tiene además el trait `RunsMacOSCommands`, que corre un comando de macOS con límite de tiempo. | — |
| [`Paths`](../../app/Dockyard/Support/Paths.php), [`JsonFile`](../../app/Dockyard/Support/JsonFile.php), [`FileLock`](../../app/Dockyard/Support/FileLock.php), [`PrivateFile`](../../app/Dockyard/Support/PrivateFile.php), [`AppKey`](../../app/Dockyard/Support/AppKey.php), [`OptionalFile`](../../app/Dockyard/Support/OptionalFile.php), [`Stubs`](../../app/Dockyard/Support/Stubs.php) | El disco del home: dónde está cada cosa, lectura y escritura de sus JSON, candados con `flock`, permisos privados, la clave de la instalación y leer un archivo que otro proceso puede borrar mientras se lee (`OptionalFile`), y las definiciones de los contenedores que se publican en él (`Stubs`). Ver [persistencia.md](persistencia.md). | — |
| [`Slug`](../../app/Dockyard/Support/Slug.php), [`LocalDomain`](../../app/Dockyard/Support/LocalDomain.php), [`DisplayName`](../../app/Dockyard/Support/DisplayName.php), [`FolderPath`](../../app/Dockyard/Support/FolderPath.php), [`FreeName`](../../app/Dockyard/Support/FreeName.php), [`HomeDirectory`](../../app/Dockyard/Support/HomeDirectory.php) | Los nombres: el slug, el dominio `.localhost`, el nombre que da la persona, la ruta de una carpeta, el primer nombre libre y la carpeta del usuario. | — |
| [`Message`](../../app/Dockyard/Support/Message.php), [`KnownCause`](../../app/Dockyard/Support/KnownCause.php), [`Warnings`](../../app/Dockyard/Support/Warnings.php) | Lo que se le dice al usuario: un mensaje en inglés con parámetros, las causas de fallo reconocidas en lo que imprimió un comando y los problemas que no impidieron lo pedido. | — |
| [`DockyardDatabase`](../../app/Dockyard/Database/DockyardDatabase.php), [`RegistryRecovery`](../../app/Dockyard/Database/RegistryRecovery.php) | La base del registro (conexión y migraciones) y la salida de una base ilegible. Ver [persistencia.md](persistencia.md). | — |
| [`SharedDockerStatus`](../../app/Dockyard/Docker/SharedDockerStatus.php), [`HumanStatus`](../../app/Dockyard/Docker/HumanStatus.php), [`LeftoverVolumes`](../../app/Dockyard/Docker/LeftoverVolumes.php) | Lo que corre en Docker según el supervisor (`state/_docker.json`, `state/_last-running.json`), el estado de un contenedor como lo lee una persona y los volúmenes sin dueño. | — |
| [`SiteChecks`](../../app/Dockyard/Projects/SiteChecks.php), [`HostPorts`](../../app/Dockyard/Projects/HostPorts.php), [`ProjectServices`](../../app/Dockyard/Projects/ProjectServices.php), [`Upstream`](../../app/Dockyard/Projects/Upstream.php) | Si responden los sitios en marcha, los puertos del Mac que se publican, los ajustes de cada servicio y adónde envía el router las peticiones de un proyecto. | — |
| [`ComposeResolver`](../../app/Dockyard/Compose/ComposeResolver.php), [`BindMount`](../../app/Dockyard/Compose/BindMount.php), [`PortMapping`](../../app/Dockyard/Compose/PortMapping.php), [`NetworkAlias`](../../app/Dockyard/Compose/NetworkAlias.php) | El modelo de un compose según Compose mismo (`docker compose config`) y sus partes: una carpeta montada, una entrada de `ports:` y el alias de red de un servicio. | — |
| [`OperationStore`](../../app/Dockyard/Operations/OperationStore.php), [`OperationLog`](../../app/Dockyard/Operations/OperationLog.php), [`OperationRequest`](../../app/Dockyard/Operations/OperationRequest.php), [`OperationKey`](../../app/Dockyard/Operations/OperationKey.php), [`OperationLabel`](../../app/Dockyard/Operations/OperationLabel.php), [`OperationState`](../../app/Dockyard/Operations/OperationState.php), [`OperationType`](../../app/Dockyard/Operations/OperationType.php), [`Slow`](../../app/Dockyard/Operations/Slow.php) | El estado y el log de las operaciones, lo que se pide lanzar y la marca `#[Slow]` de los métodos que no pueden correr en una petición. Ver [operaciones.md](operaciones.md). | — |
| [`EnvironmentChecks`](../../app/Dockyard/Environment/EnvironmentChecks.php), [`Onboarding`](../../app/Dockyard/Environment/Onboarding.php), [`DependencyInstaller`](../../app/Dockyard/Environment/DependencyInstaller.php) | Las comprobaciones de que el Mac tiene lo necesario, cuándo la ventana muestra el asistente (`state/_setup-needed.json`) y la instalación de lo que falta. Ver [primer uso](../manual/primer-uso.md). | — |
| [`ContainerRuntime`](../../app/Dockyard/Runtime/ContainerRuntime.php), [`MachineRecovery`](../../app/Dockyard/Runtime/MachineRecovery.php), [`RuntimeChanges`](../../app/Dockyard/Runtime/RuntimeChanges.php), [`ColimaBinary`](../../app/Dockyard/Runtime/ColimaBinary.php), [`DockerContext`](../../app/Dockyard/Runtime/DockerContext.php), [`DockerEngine`](../../app/Dockyard/Runtime/DockerEngine.php), [`Resources`](../../app/Dockyard/Runtime/Resources.php), [`MachineState`](../../app/Dockyard/Runtime/MachineState.php), [`MachineStatus`](../../app/Dockyard/Runtime/MachineStatus.php) | El contrato de los dos entornos, la recuperación de la máquina cuando Docker deja de responder, los cambios que detienen lo que corre y lo que se sabe de Colima y del Docker del usuario. Ver [entorno-de-contenedores.md](entorno-de-contenedores.md). | — |
| [`Settings`](../../app/Dockyard/Settings.php), [`Locale`](../../app/Dockyard/Locale.php), [`DatabaseClient`](../../app/Dockyard/Host/DatabaseClient.php), [`Editor`](../../app/Dockyard/Host/Editor.php), [`Terminal`](../../app/Dockyard/Host/Terminal.php), [`DesktopApplication`](../../app/Dockyard/Host/DesktopApplication.php) | Los ajustes (`config.json`) y las opciones que eligen: idioma, cliente de base de datos, editor, terminal y la app del Mac de cada uno. | — |
| [`CliScript`](../../app/Dockyard/Cli/CliScript.php), [`InstalledCli`](../../app/Dockyard/Cli/InstalledCli.php) | El script `dockyard` que se instala en el `PATH` y el ya instalado, leído de vuelta. Ver [cli.md](cli.md). | — |
| [`BinaryFinder`](../../app/Dockyard/Support/BinaryFinder.php), [`Bytes`](../../app/Dockyard/Support/Bytes.php), [`CaddyReload`](../../app/Dockyard/Support/CaddyReload.php), [`ComposeSource`](../../app/Dockyard/Support/ComposeSource.php), [`ServiceSource`](../../app/Dockyard/Support/ServiceSource.php), [`ServiceChoice`](../../app/Dockyard/Support/ServiceChoice.php), [`ConnectionDetails`](../../app/Dockyard/Support/ConnectionDetails.php), [`SyncSummary`](../../app/Dockyard/Support/SyncSummary.php), [`SyncedFolder`](../../app/Dockyard/Support/SyncedFolder.php), [`TerminalMode`](../../app/Dockyard/Support/TerminalMode.php), [`ProgressWriter`](../../app/Dockyard/Support/ProgressWriter.php) | Utilidades y objetos de valor sueltos: buscar un programa por nombre (`BinaryFinder`), las unidades de bytes (`Bytes`), qué hizo la recarga del router (`CaddyReload`), quién escribió un compose (`ComposeSource`), de dónde sale la configuración de un servicio (`ServiceSource`) y lo que eligió el usuario para uno (`ServiceChoice`), cómo se llega a un complemento (`ConnectionDetails`), lo que cubrió una sincronización del router (`SyncSummary`), las carpetas que sincroniza la nube (`SyncedFolder`), cómo habla un comando con la terminal (`TerminalMode`) y el progreso hacia un callback opcional (`ProgressWriter`). | — |
| [`Check`](../../app/Dockyard/Environment/Check.php), [`CheckId`](../../app/Dockyard/Environment/CheckId.php), [`CheckStatus`](../../app/Dockyard/Environment/CheckStatus.php), [`CheckFix`](../../app/Dockyard/Environment/CheckFix.php), [`InstallStep`](../../app/Dockyard/Environment/InstallStep.php) | El resultado de cada comprobación del entorno (`Check`), cuáles son (`CheckId`), qué encontró (`CheckStatus`), qué puede hacer Dockyard al respecto (`CheckFix`) y un paso del plan de instalación (`InstallStep`). | — |
| [`DetectedStack`](../../app/Dockyard/Detection/DetectedStack.php), [`Framework`](../../app/Dockyard/Detection/Framework.php), [`Language`](../../app/Dockyard/Detection/Language.php) | Lo que `ProjectDetector` devuelve: el lenguaje y el framework de una carpeta con sus etiquetas, color y puerto (`DetectedStack`) y los valores que reconoce (`Framework`, `Language`). | — |
| [`AddonType`](../../app/Dockyard/Addons/AddonType.php) | Los tipos de complemento (bases de datos, caché, almacenamiento S3, correo) con su imagen, puertos y credenciales. | — |
| [`RuntimeMode`](../../app/Dockyard/Runtime/RuntimeMode.php) | De quién es el Docker que usa Dockyard (`config.json`, `runtime`). | — |
| [`DockyardException`](../../app/Dockyard/Exceptions/DockyardException.php), [`InvalidComposeException`](../../app/Dockyard/Exceptions/InvalidComposeException.php), [`PortUnavailableException`](../../app/Dockyard/Exceptions/PortUnavailableException.php) | Los problemas que el usuario puede resolver (`DockyardException`) y dos con clase propia: un compose con errores que impiden enrutar el proyecto (`InvalidComposeException`) y un puerto de complemento que no se puede publicar (`PortUnavailableException`), para que un formulario muestre la razón en el campo. | — |

`Dockyard` no hace el trabajo: cada método delega en una clase pequeña (`ProjectLinker`, `ProjectPublisher`, `ProjectRunner`…) o en uno de sus colaboradores, que son privados. Las dependencias van en una sola dirección: `ProjectLinker` usa `ProjectCompose`, `ProjectPublisher` y `ProjectRemover`; `ProjectRenamer`, `ProjectLinker` y `ProjectRemover`; `ProjectRemover`, `ProjectRunner`; `ProjectRunner`, el publicador, `ViteServers` y `LocalCa`; `ProjectHttps`, `ViteServers` y `LocalCa`; `LocalCa`, el publicador y `ViteServers`; ninguna depende de `Dockyard`. [Dockyard.php](../../app/Dockyard/Dockyard.php) lleva el registro, el arranque y HTTPS; el resto de su API está repartido por área en los traits de [app/Dockyard/Concerns](../../app/Dockyard/Concerns): compose, personalizaciones, comandos en contenedores, sitios, complementos, router, ajustes, Docker y el entorno de contenedores (`ManagesRuntime`). Una regla de arquitectura comprueba que nada fuera de `App\Dockyard` usa las clases de `Projects`, `Certificates`, `Router`, `Compose`, `Docker` ni las del entorno de contenedores.

### Cómo se lee el código

Cada clase lleva un PHPDoc que dice de qué se encarga, y cada método que no es obvio, qué hace y cuándo lanza una excepción. Los problemas que el usuario puede resolver se lanzan como `DockyardException`, con una plantilla en inglés y sus parámetros: el CLI muestra el inglés y la interfaz, su traducción (ver [traducciones](../guias/traducciones.md#mensajes-del-dominio)). Los métodos que reciben un `$output` le mandan su progreso, un trozo de texto cada vez (ver `ProgressWriter`).

Los arrays llevan su forma. Las que se repiten en varios archivos tienen nombre (`@phpstan-type`) en la clase que las produce, y los demás la importan con `@phpstan-import-type`:

| Forma | Dónde se define | Qué es |
|---|---|---|
| `ServiceSummary`, `Route` | [`ComposeReport`](../../app/Dockyard/Compose/ComposeReport.php) | Lo que el inspector saca de cada servicio del compose, y cada subdominio extra. |
| `Container` | [`Docker`](../../app/Dockyard/Docker/Docker.php) | Una fila de `docker ps`. |
| `SettingValues` | [`Settings`](../../app/Dockyard/Settings.php) | Los ajustes del usuario. |

`composer analyse` corre en nivel 5, que no exige estas formas; están para quien lee el código y para que el análisis compruebe los usos.

El estado de un proyecto o de un complemento no es un array: `status()` y `addonStatus()` devuelven un [`ContainerStatus`](../../app/Dockyard/Support/ContainerStatus.php), con sus contenedores y un [`RunState`](../../app/Dockyard/Support/RunState.php) (`running`, `partial`, `stopped` o `unknown` cuando Docker no responde). Un servicio que el usuario detuvo a mano no cuenta para decidir entre `running` y `partial` (ver [proyectos.md](proyectos.md#detener-un-solo-servicio)). Un contenedor que se reinicia en bucle (`restarting` en Docker) no corre, pero tampoco está detenido: el proyecto queda en `partial`, así que se puede detener, y para lo que se inicia de nuevo tras una caída, la comprobación de los sitios y los puertos en uso cuenta como en marcha. Las ventanas no tienen que suponer nada si Docker no está: el dominio ya devuelve `unknown`. La palabra y los colores de cada estado están en el mapa de estados del Design System (`App\View\Components\Dock\State`).

Lo que se ve de una carpeta antes de registrarla (nombre, slug, stack, compose y conflictos) lo devuelve `Dockyard::preview()` en un [`LinkPreview`](../../app/Dockyard/Support/LinkPreview.php); lo usan el alta de la app, `dockyard:check` y `dockyard:link`.

## Dónde vive el estado

Todo está dentro del [home de Dockyard](../glosario.md#home-de-dockyard), `~/.dockyard`: los proyectos y los complementos, en la [base del registro](../glosario.md#base-del-registro) (`dockyard.sqlite`), y el resto, en archivos. La app y el CLI leen y escriben los mismos, así que funcionan con la app abierta o cerrada. El detalle, en [persistencia.md](persistencia.md).

## Quién llama a la fachada

- **Las ventanas** (componentes [Livewire](../glosario.md#livewire) en `app/Livewire`). Las acciones lentas (agregar, iniciar, detener, HTTPS) se lanzan como [operaciones](../glosario.md#operacion) en segundo plano: un `php artisan dockyard:…` aparte (ver [operaciones.md](operaciones.md)). Ninguna corre dentro de la petición: un test de arquitectura lo comprueba (ver [operaciones.md](operaciones.md#la-regla)). Los componentes solo toman del dominio `Dockyard`, `Operations`, `Host` y objetos de valor (enums, excepciones, modelos, clases `readonly` de datos); un test de arquitectura lo comprueba (ver [pruebas.md](../guias/pruebas.md)).
- **El CLI `dockyard`**: un script que llama a los comandos `dockyard:*` de [app/Console/Commands](../../app/Console/Commands). La tabla de comandos y el script están en [cli.md](cli.md).
- **El supervisor**: un proceso hijo de la app que sincroniza las ventanas y ejecuta la salida (ver [ciclo-de-vida.md](ciclo-de-vida.md)).

## Docker

[`Docker`](../../app/Dockyard/Docker/Docker.php) envuelve el CLI `docker`. Todo comando de Docker pasa por aquí, y todo proceso pasa por el facade `Process` de Laravel, para poder simularlo en los tests. Por dentro se reparte el trabajo: [`DockerProcess`](../../app/Dockyard/Docker/DockerProcess.php) lanza los procesos (el binario, el entorno y los tiempos de espera) y [`ContainerListing`](../../app/Dockyard/Docker/ContainerListing.php) lee los listados de contenedores y volúmenes y guarda el estado; nadie fuera de `Docker` los usa.

- **Localiza el binario.** La app de escritorio no hereda el `PATH` de la terminal, así que busca `docker` en las rutas de `config('dockyard.search_paths')` (Homebrew, `/usr/local/bin`, Docker Desktop, OrbStack) y luego en el `PATH`. `DOCKYARD_DOCKER_BINARY` fija uno concreto. Esas rutas van además delante del `PATH` que recibe `docker`: sin ellas no encontraría sus plugins de Compose ni sus ayudantes de credenciales.
- **Filtra el entorno.** Compose lee las variables `${…}` del compose del entorno antes que del `.env` del proyecto. Por eso Docker solo recibe una lista cerrada (`PATH`, `HOME`, `USER`, `LANG`, `TERM`, `SSH_AUTH_SOCK`… y las que empiezan por `DOCKER_`, `COMPOSE_`, `BUILDKIT_`, `BUILDX_` y `LC_`): nada del `.env` de Dockyard ni de [NativePHP](../glosario.md#nativephp) llega a los contenedores.
- **Habla con el entorno en uso.** A cada orden le añade las variables del [entorno de contenedores](../glosario.md#entorno-de-contenedores) (`Runtimes::current()->dockerEnvironment()`): nada en modo externo, el socket de la máquina de Dockyard en modo administrado (ver [entorno-de-contenedores.md](entorno-de-contenedores.md)). `ensureAvailable()`, antes de iniciar un proyecto, falla con el mensaje del modo.
- **Salida sin colores**, salvo en una terminal: va a logs y a la interfaz.
- **Los contenedores de un solo uso no son del proyecto.** El listado de contenedores (`ContainerListing`) deja fuera los que Compose marca con `com.docker.compose.oneoff=True`, los de `compose run`, como una [herramienta del proyecto](cli.md#herramientas) en marcha: no salen en la app ni cambian el estado del proyecto. Detener el proyecto sí los borra, porque `composeDown()` y `downMany()` los incluyen.
- **`compose()`** arma `docker compose -p <proyecto de Compose> -f … --project-directory <carpeta>`. El [proyecto de Compose](../glosario.md#proyecto-de-compose) es el slug salvo en algunos [composes generados](../glosario.md#compose-generado) (ver [proyectos.md](proyectos.md)).
- **Dos contratos para las consultas.** Las que muestran qué corre (`containersByComposeProject()`, que guarda la respuesta en memoria durante la petición; `freshContainersByComposeProject()`, que vuelve a preguntar; `available()`) leen «nada» cuando Docker no responde: la interfaz enseña los proyectos detenidos. Las que deciden si un nombre está libre (`containersByComposeProjectOrFail()`, `volumes()`, `volumesOf()`) lanzan `DockyardException` con el error de Docker, porque «vacío» daría por libre un nombre con volúmenes viejos. Quien las usa decide: `link()` con compose generado sigue con un [aviso](operaciones.md#avisos) (ver [proyectos.md](proyectos.md#el-proyecto-de-compose)); crear un complemento falla y pide arrancar Docker (ver [complementos.md](complementos.md#crear)).
- **En las ventanas, lo que publica el supervisor.** Dentro de una petición HTTP, `available()` y `containersByComposeProject()` leen el estado que publica el supervisor en `state/_docker.json` y no lanzan procesos; si está caducado, un `docker ps` responde las dos cosas. Los comandos y las operaciones preguntan siempre a Docker (ver [ciclo-de-vida.md](ciclo-de-vida.md#el-estado-de-docker)).
- **Tiempos de espera.** Se miden con el reloj de pared, así que un proceso congelado mientras el Mac duerme «vence» al despertar. `run()` convierte el tiempo agotado en una `DockyardException`, y las consultas de solo lectura (`version`, `context show`, `ps`, `volume ls`, `network inspect`) pasan por `query()`, que las reintenta una vez si vencen. Solo se reintenta un tiempo agotado, y solo lo que se puede repetir sin efectos: un CLI de Docker que no existe falla a la primera.
- **`downMany()`** detiene varios proyectos de Compose en paralelo; lo usa el teardown.

Los nombres que Docker ve salen de [config/dockyard.php](../../config/dockyard.php): la red compartida (`network`, `dockyard` salvo que `DOCKYARD_NETWORK` diga otra), el proyecto de Compose del router (`router_compose_project`) y su contenedor de Caddy (`containers.caddy`, `dockyard-caddy`). Ese archivo fija también las imágenes y versiones (`images`, `compose_images`, `addon_versions`), las rutas de búsqueda de `docker`, mkcert y Colima (`search_paths`) y del editor (`editor_paths`), las carpetas donde se buscan las apps del Mac (`application_paths`), la ruta del CLI y los ajustes por defecto; cada uno se explica en el documento de su parte.

El nombre de proyecto de Compose `dockyard` es solo del router: usarlo para otra cosa haría que un `--remove-orphans` borrara sus contenedores. Por eso está reservado (ver [proyectos.md](proyectos.md)).

## Integración con el sistema

[`Host`](../../app/Dockyard/Host/Host.php) reúne lo que depende de macOS:

- confiar en la CA local con `security` y comprobar que macOS confía de verdad (`security verify-cert`);
- instalar el CLI en `/usr/local/bin`, con el diálogo de administrador de macOS si la carpeta lo pide;
- abrir carpetas, el editor, la terminal, el cliente de base de datos y, al arrancar, la app del motor de Docker (`open -ga`);
- comprobar si un puerto está ocupado y si un dominio resuelve;
- leer y activar el LaunchAgent que abre Dockyard al iniciar sesión (`launchctl`), que escribe [`LoginItem`](../../app/Dockyard/Host/LoginItem.php).

El resto de la app solo habla con `Host`, que pasa tres partes a clases propias: la confianza en la CA a [`Keychain`](../../app/Dockyard/Host/Keychain.php), las señales a los procesos (si uno sigue vivo, terminar una operación con su grupo) a [`ProcessSignals`](../../app/Dockyard/Host/ProcessSignals.php), y lo que pide permisos de administrador (el CLI y los paquetes de macOS) a [`PrivilegedInstaller`](../../app/Dockyard/Host/PrivilegedInstaller.php).

[`Hardware`](../../app/Dockyard/Host/Hardware.php) dice cuántos núcleos, memoria y disco libre tiene el Mac y si tiene Rosetta, y [`Homebrew`](../../app/Dockyard/Host/Homebrew.php) instala Homebrew y sus fórmulas (Colima, mkcert…).

En los tests, `Host` siempre está simulado.

Dockyard es solo para macOS, en Apple silicon con macOS 15 o posterior: `Host` no tiene ramas para otros sistemas.
