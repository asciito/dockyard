# Entorno de contenedores

Qué Docker usa Dockyard y cómo lo pone en marcha: el del usuario o una máquina de [Colima](../glosario.md#colima) propia, con sus recursos y sus carpetas compartidas, y cómo se abre Docker cuando la app arranca y no responde. Sirve a quien toca [app/Dockyard/Runtime](../../app/Dockyard/Runtime) o `dockyard:runtime`, y a quien investiga por qué Dockyard no ve un Docker que sí funciona en la terminal.

Lo que ve y puede cambiar el usuario (los modos, los motores compatibles, los recursos, las carpetas compartidas y cómo cambiar de modo) está en el manual: [docker.md](../manual/docker.md).

## Los dos modos

El [entorno de contenedores](../glosario.md#entorno-de-contenedores) es lo único de Dockyard que tiene dos versiones; como Dockyard solo funciona en macOS, nada más cambia según el sistema. Las dos cumplen el contrato [`ContainerRuntime`](../../app/Dockyard/Runtime/ContainerRuntime.php):

| | [Modo externo](../glosario.md#modos-del-entorno) | [Modo administrado](../glosario.md#modos-del-entorno) |
|---|---|---|
| Qué Docker usa | El del usuario: Docker Desktop, OrbStack, Rancher Desktop o un Colima suyo. | La [máquina de Dockyard](../glosario.md#maquina-administrada): un Colima con el perfil `dockyard`. |
| Clase | [`ExternalDocker`](../../app/Dockyard/Runtime/ExternalDocker.php) | [`ManagedColima`](../../app/Dockyard/Runtime/ManagedColima.php) |
| Qué hace Dockyard con él | Lo usa. No lo instala, no lo detiene y no cambia sus recursos. Solo lo abre al arrancar la app, si hay algo que iniciar. | Lo crea, lo inicia, lo detiene, lo reinicia y lo elimina. |
| Cómo llega `docker` a él | Como lo encuentra el CLI `docker` del usuario: su contexto, su `DOCKER_HOST`. | Con `DOCKER_HOST` apuntando al socket de la máquina y el `DOCKER_CONFIG` de Dockyard, sin el `DOCKER_CONTEXT` del usuario. |
| Qué ve el usuario en su terminal | Los contenedores de Dockyard, junto a los suyos. | Nada de Dockyard: ni en `docker ps`, ni en `colima list`, ni en `docker context ls`. |

**Quién decide el modo.** `config.json`, clave `runtime`: `external` o `managed`. Sin elegir vale `external`. Solo lo cambian `create` (pasa a `managed`), `use` (el que se pida) y `delete` (vuelve a `external`); el formulario de Ajustes no lo toca. Dockyard nunca crea una máquina por su cuenta: el modo se elige en el [asistente de primer uso](../glosario.md#asistente), que instala lo que falta y crea la máquina, y se cambia en Ajustes.

**Quién lo pregunta.** [`Runtimes`](../../app/Dockyard/Runtime/Runtimes.php) da el entorno en uso (`current()`) leyendo `config.json` cada vez, porque crear o eliminar la máquina cambia el modo con el supervisor en marcha. [`Docker`](../../app/Dockyard/Docker/Docker.php) le pide en cada orden las variables de `dockerEnvironment()` y las añade al entorno que ya filtra (ver [vision-general.md](vision-general.md#docker)). Una variable a `false` se quita del entorno que hereda el proceso. Así pasa igual en la app, en las operaciones y en el CLI.

```mermaid
flowchart LR
    D[Docker] -->|"dockerEnvironment()"| R[Runtimes::current]
    R -->|"runtime: external"| E[ExternalDocker]
    R -->|"runtime: managed"| M[ManagedColima]
    E --> U["El Docker del usuario<br>(su contexto)"]
    M --> S["~/.dockyard/colima/dockyard/docker.sock"]
```

## Modo externo

`ExternalDocker` no administra nada. Lo que sabe del Docker del usuario sale de su configuración, sin lanzar procesos, gracias a [`DockerContext`](../../app/Dockyard/Runtime/DockerContext.php), que lee el `~/.docker/config.json` del usuario (o el de su `DOCKER_CONFIG`), su `DOCKER_CONTEXT` y su `DOCKER_HOST`:

- **Si se puede usar** (`isUsable()`): responde y tiene los plugins de Compose y Buildx. Encontrar uno nunca cambia el modo guardado.
- **Cuánto tiene** (`capacity()`): los núcleos y la memoria que da a sus contenedores, de `docker info`. Lo usará el asistente para proponer un modo.
- **Qué motor es** (`DockerContext::engine()`): por la carpeta del socket del contexto en uso (`~/.docker/run` es Docker Desktop, `~/.orbstack` OrbStack, `~/.rd` Rancher Desktop y la carpeta de un perfil de Colima, Colima) y, si no, por el nombre del contexto (`desktop-linux`, `orbstack`, `rancher-desktop`). Un `/var/run/docker.sock` a secas puede ser de cualquiera: no se reconoce.
- **Qué carpetas comparte** (`sharedFolders()`): solo se sabe de un Colima del usuario, por los `mounts` de su `colima.yaml` (sin ninguno, Colima monta el home). Docker Desktop, OrbStack y Rancher Desktop guardan la suya donde Dockyard no la lee, así que su respuesta es «no se sabe» y no hay aviso.
- **Si avisa de los archivos que cambian en el Mac** (`reportsFileChanges()`): un Colima del usuario, solo con `mountInotify: true` en su `colima.yaml`, que de fábrica está apagado. De los demás motores se da por hecho. Sin ese aviso, el [override](compose.md#el-override-de-dockyard) hace que Vite revise los archivos (punto 6). La máquina de Dockyard se crea sin `--mount-inotify`, así que tampoco avisa.

`isUsable()` y `capacity()` preguntan con un `Docker` propio, siempre sobre el Docker del usuario y sin el estado que publica el supervisor: el `Docker` compartido sigue el modo en uso, y en modo administrado respondería la máquina de Dockyard.

## Modo administrado

La máquina de Dockyard es un Colima con el perfil `dockyard` y su estado dentro del [home de Dockyard](../glosario.md#home-de-dockyard). Cada llamada a `colima` lleva:

| Variable | Valor | Por qué |
|---|---|---|
| `COLIMA_HOME` | `~/.dockyard/colima` | La separa de los Colima del usuario. |
| `LIMA_HOME` | `~/.dockyard/colima/_lima` | Sin ella, `colima list` sigue viendo las máquinas del usuario aunque cambie `COLIMA_HOME`. |
| `DOCKER_CONFIG` | `~/.dockyard/docker` | El contexto que añade Colima no llega al `~/.docker` del usuario. Lleva `cliPluginsExtraDirs` con la carpeta donde Homebrew deja Compose y Buildx, que `docker` no mira por su cuenta. |
| `DOCKER_HOST`, `DOCKER_CONTEXT` | Quitados | Los del usuario apuntarían `docker` a otro motor. |
| `PATH` | Las rutas de búsqueda (`dockyard.search_paths`) y las del sistema | La app abierta desde el Finder no tiene el `PATH` de la shell, y Colima llama a `limactl` y a `docker` por su nombre. |

El binario de Colima lo busca [`ColimaBinary`](../../app/Dockyard/Runtime/ColimaBinary.php): `DOCKYARD_COLIMA_BINARY` (`dockyard.machine.colima_binary`) o las rutas de búsqueda, como `docker`.

### Cómo se crea

`colima start dockyard` con estas opciones, confirmadas con `colima start --help` de Colima 0.10.3. Se pasan en cada inicio, también las que no pueden cambiar una vez creada la máquina (el tipo de máquina y el de montaje):

| Opción | Valor | Por qué |
|---|---|---|
| `--runtime` | `docker` | Es el único motor que usa Dockyard. |
| `--arch` | `aarch64` | Dockyard solo funciona en Apple silicon. |
| `--vm-type`, `--mount-type` | `vz`, `virtiofs` | La virtualización de Apple y su montaje, los rápidos. Con macOS 15 están siempre. |
| `--vz-rosetta` | Solo si macOS ya tiene Rosetta (`Hardware::hasRosetta()`), y se decide en cada inicio | Una imagen solo para Intel va casi a velocidad nativa con Rosetta; sin ella, Colima la emula. Dockyard no instala Rosetta. |
| `--cpus`, `--memory`, `--disk` | Los [recursos](#recursos) | Los de fábrica de Colima (2 CPU y 2 GB) se quedan cortos para un proyecto con su base de datos. |
| `--mount <carpeta>:w` | El home del usuario y, si está fuera de él, el home de Dockyard (`DOCKYARD_HOME`) | Con `--mount`, Colima deja de montar el home, así que va en la lista. Sin el home de Dockyard, el router no vería sus propios archivos. |
| `--activate=false`, `--ssh-config=false` | | De fábrica, Colima se pone como el contexto activo de Docker y añade la máquina a `~/.ssh/config`. Dockyard no toca ninguno de los dos. |

`docker` llega a la máquina por su socket, `~/.dockyard/colima/dockyard/docker.sock`, que `ManagedColima::dockerEnvironment()` pasa en `DOCKER_HOST`.

### Qué se puede hacer con ella

Todas las acciones pasan por el comando interno `dockyard:runtime {action}` ([RuntimeCommand](../../app/Console/Commands/RuntimeCommand.php)) y corren como la [operación](operaciones.md) `runtime`: una a la vez, con su log, y se pueden cancelar. En `Dockyard`, son los métodos de [ManagesRuntime](../../app/Dockyard/Concerns/ManagesRuntime.php), marcados como lentos.

| Acción | Qué hace |
|---|---|
| `status` (sin acción) | El modo, las carpetas compartidas y, en modo administrado, el estado y los recursos de la máquina (`colima list --json`). Solo lee. |
| `create` | Comprueba los recursos, crea la máquina y la inicia. Solo entonces guarda `runtime: managed`, los recursos y las carpetas en `config.json`. Si Colima falla o no termina a tiempo, no guarda nada y elimina lo que dejó a medias. Solo sigue cuando Colima dice que no hay máquina: si no responde (`colima list` falla o no termina a tiempo), la máquina puede existir con imágenes, volúmenes y bases de los complementos, así que falla sin iniciar ni eliminar nada, y el plan del asistente no incluye crearla mientras Colima esté instalado con Homebrew. |
| `start` | Inicia la máquina con los valores de `config.json`. Colima vuelve cuando su Docker responde. Falla si la máquina se eliminó fuera de Dockyard. |
| `stop` | Detiene antes proyectos, [complementos](../glosario.md#complemento) y [router](../glosario.md#router) (el [teardown](ciclo-de-vida.md#teardown)), después la máquina, y deja la marca `state/_machine-stopped`. |
| `restart` | `stop` y `start`. |
| `recover` | Inicia la máquina tras una caída y vuelve a iniciar lo que estaba en marcha (ver [ciclo-de-vida.md](ciclo-de-vida.md#si-la-máquina-de-dockyard-se-detiene)). |
| `configure` | Cambia los [recursos](#recursos) y las carpetas compartidas (`--mount`, una por carpeta; las fijas van siempre; sin ningún `--mount` conserva las que comparte, así que la app envía las fijas para dejar solo esas). Una carpeta que no sea una ruta completa o que tenga `:`, o una nueva que no exista (una que ya comparte puede estar en un disco desconectado), se rechaza antes del teardown: nada se detiene. Anota lo que está en marcha, hace el teardown, detiene la máquina y la inicia con los valores nuevos; solo entonces los guarda. Si no arranca con ellos, o `colima start` no termina a tiempo, la inicia con los anteriores y falla diciendo si volvió o si quedó detenida porque tampoco arrancó con ellos; tras un tiempo agotado, el fallo lo incluye. En todos los casos quita la marca `state/_machine-stopped`. Vuelva o no, inicia de nuevo lo anotado (`MachineRecovery::startAgain()`). |
| `use --mode=` | Cambia de modo: hace el teardown en el Docker que se deja, detiene la máquina al dejarla o la inicia al volver a ella, y solo entonces guarda el modo. Pasar a una máquina que no existe se rechaza: la crea el asistente. |
| `delete` | Elimina la máquina con sus contenedores, imágenes y volúmenes, olvida sus valores y vuelve al modo externo. En modo externo elimina la que quedó creada sin uso. |

- **Sin orden en el CLI.** `dockyard runtime` es una orden desconocida: el entorno solo se administra desde la app. Ninguna orden del CLI inicia Docker ni la máquina.
- **Salir no la detiene:** los dos caminos de salida hacen el teardown de siempre y no llaman a `stop`. Qué supone para el usuario, y cómo se maneja desde Ajustes, está en [docker.md](../manual/docker.md#la-máquina-de-dockyard).
- **Detenida a propósito.** La marca de `stop` dice que no se cayó, para que el supervisor no la recupere; la borran `start` y `create`.

### Recursos

El objeto de valor [`Resources`](../../app/Dockyard/Runtime/Resources.php) guarda la CPU, la memoria y el disco (en GB) y los valida; [`Hardware`](../../app/Dockyard/Host/Hardware.php) dice cuánto tiene el Mac (`sysctl` para los núcleos y la memoria, `disk_free_space()` para el disco libre del volumen del home de Dockyard).

Los valores propuestos, los mínimos y los topes, y lo que pasa en un Mac que no llega, están en [docker.md](../manual/docker.md#recursos). `Resources::proposed()` calcula los propuestos, `Resources::assertEnough()` rechaza un Mac que no llega a los mínimos y el constructor rechaza un disco menor que el actual, porque Colima no deja reducirlo.

- **Lo que se quiere y lo que hay.** Lo que se quiere está en `config.json` (`machine.cpu`, `machine.memory`, `machine.disk`, `machine.mounts`) y `start` se lo pasa a Colima en cada inicio; lo que hay se lee de `colima list`. En una máquina ya creada se cambian con `configure`.
- **Carpetas fijas.** El home del usuario y, si está fuera de él, el de Dockyard se comparten siempre (`ManagedColima::fixedFolders()`): `configure` los añade aunque no se pidan, y Ajustes no deja quitarlos.

### La caché de build

Docker guarda lo que descarga y lo que resulta de cada paso de un build para no repetirlo, y en una máquina con 100 GB de disco lo deja crecer hasta unos 74. En la máquina de Dockyard, el supervisor borra lo que ningún build usó en los últimos siete días: [`BuildCacheSchedule`](../../app/Desktop/Supervision/BuildCacheSchedule.php) lanza `docker buildx prune --builder default --force --filter until=168h` (`Dockyard::startCleaningBuildCache()`).

- **Cuándo.** Una vez al día y nunca antes de diez minutos desde que se abre la app, para no competir con lo que se inicia entonces. Con Docker sin responder, espera a que vuelva.
- **Sin bloquear.** Es un proceso aparte que el supervisor recoge en un *tick* posterior. Si falla, queda en el log y se intenta al día siguiente.
- **Qué se pierde.** Nada que esté en marcha: las imágenes y los volúmenes no se tocan. Un proyecto que no se construye en una semana tarda más en su siguiente build.
- **Solo en modo administrado.** En el Docker del usuario la caché es también la de sus propios builds y no se puede separar, así que Dockyard no la limpia nunca. Cómo hacerlo a mano está en el [manual](../manual/solucion-de-problemas.md#docker-ocupa-mucho-disco).

## Carpetas que Docker no ve

Un proyecto fuera de las carpetas que comparte el motor arrancaría con la carpeta vacía dentro del contenedor. `Runtimes::sees()` compara la carpeta con `sharedFolders()`, con las rutas normalizadas; si el entorno no dice qué comparte, devuelve que sí la ve. Qué hacen registrar e iniciar con una carpeta que no ve está en [docker.md](../manual/docker.md#carpetas-compartidas).

## Docker sin responder

`Docker::ensureAvailable()` comprueba que Docker responde antes de iniciar un proyecto, y su error depende del modo (`notAnswering()`): en modo externo, que se arranque Docker Desktop, OrbStack o Colima; en modo administrado, que la máquina de Dockyard está detenida y que se inicia abriendo la app. En las ventanas, el aviso `docker-callout` dice lo mismo y, en modo administrado, ofrece «Iniciar».

## Despertar Docker al abrir la app

Cuando la app arranca y Docker no responde, la operación `launch` lo despierta antes de iniciar nada (el arranque completo está en [ciclo-de-vida.md](ciclo-de-vida.md#el-arranque-automático)). `Runtimes::wake()`:

1. Si Docker ya responde, no hace nada.
2. Avisa del paso (`wakingMessage()`: «Abriendo Docker Desktop…», «Iniciando la máquina de Dockyard…») y llama a `wake()` del entorno en uso.
3. Avisa de «Esperando a Docker…» y espera con `Docker::waitUntilAvailable()`, que pregunta cada 2 segundos, como mucho `dockyard.launch.docker_timeout`. Si vence, falla: «Docker no respondió en :minutes minutos.» (cuánto es y cómo se ve, en [Uso diario](../manual/uso-diario.md#al-abrir-dockyard)). Con Colima, el del usuario o el de Dockyard, `colima start` ya vuelve cuando Docker responde, con su propio límite.

Qué hace `wake()` según el motor:

| Motor | Cómo se abre | Vuelve |
|---|---|---|
| Docker Desktop | `open -ga Docker` (`Host::openInBackground()`) | Al momento: espera Dockyard |
| OrbStack | `open -ga OrbStack` | Al momento |
| Rancher Desktop | `open -ga "Rancher Desktop"` | Al momento |
| Un Colima del usuario | `colima start <perfil>`, con su `COLIMA_HOME` y sin el `LIMA_HOME` de Dockyard | Cuando su Docker responde |
| Uno que no se reconoce | Nada: solo se espera | — |
| La máquina de Dockyard | `ManagedColima::start()` | Cuando su Docker responde |

Las apps se abren con `open -ga` y no con su CLI (`docker desktop start`, `orb start`, `rdctl start`) porque la app abierta desde el Finder no tiene su CLI en el `PATH` y `open` vuelve al momento; la espera con límite es de Dockyard. Si no se pudo lanzar (la app no está, falta el binario de Colima, la máquina no existe, el comando falla), `wake()` falla al momento, sin esperar, con el motivo.

Ninguna otra cosa despierta Docker: ni un botón, ni el CLI. La excepción es la máquina de Dockyard que se detiene con la app abierta: el supervisor la recupera una vez por caída (ver [ciclo-de-vida.md](ciclo-de-vida.md#si-la-máquina-de-dockyard-se-detiene)).

## Cómo se prueba

Sin lanzar procesos reales (ver [pruebas.md](../guias/pruebas.md)):

- `TestCase` apunta Colima y mkcert a binarios que no existen y lee la configuración de Docker del usuario de una carpeta desechable, así que el Mac que corre los tests no decide nada. `userDockerContext()` y `userColima()` (en `tests/Pest.php`) crean el contexto de Docker y el Colima del usuario que un test necesite.
- `simulateMac()` da el Mac que se quiera a `Hardware`, y `useDockyardMachine()` deja `config.json` como si la máquina ya existiera.
- Los tests de `tests/Feature/Dockyard/Runtime` cubren las opciones de Colima, los recursos, el modo, cambiar la máquina y el modo, la recuperación y `wake()` con cada motor.
