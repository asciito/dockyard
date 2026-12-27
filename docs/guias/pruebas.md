# Pruebas

Cómo se ejecuta la suite de Dockyard, qué merece un test, dónde va cada uno y cómo se escribe uno sin tocar la máquina de quien lo ejecuta. Sirve a quien cambia el código y tiene que dejar los tests en verde, y a quien añade un test nuevo.

Preparar el entorno está en [desarrollo.md](desarrollo.md).

## Principios

- La suite usa [Pest](../glosario.md#pest) 5 y corre **en paralelo y en orden aleatorio** (`phpunit.xml`).
- **Un aviso o una deprecación de PHP hacen fallar el test** (`failOnWarning` y `failOnDeprecation`), aunque sus aserciones pasen: así se ve el código que una versión futura de PHP romperá.
- **Ningún test lanza procesos reales ni peticiones de red.** Un proceso o una petición sin simular lanza una excepción, y normalmente hace fallar el test (un `catch (Throwable)` de la app podría tragársela). Ningún test toca Docker. Las excepciones, a propósito, están en [Los tests con procesos reales](#los-tests-con-procesos-reales).
- **Cada test es independiente:** su propio directorio temporal, su propia base en memoria y nada que dependa del orden.
- El cambio y sus tests van en el mismo commit. Un arreglo empieza por un test que reproduce el fallo.

## Comandos

| Comando | Cuándo |
|---|---|
| `composer test` | Antes de cada commit y en la CI: toda la suite, en paralelo. |
| `composer test:tia` | Mientras trabajas: solo los tests afectados por tus cambios. |
| `composer test:arch` | Solo las [reglas de arquitectura](#reglas-de-arquitectura). |
| `composer test:coverage` | Toda la suite con informe de cobertura. |
| `composer analyse` | [Análisis estático](#análisis-estático). |
| `vendor/bin/pest --filter="nombre"` | Un test concreto. |
| `vendor/bin/pest tests/Feature/Dockyard/LinkTest.php` | Un archivo. |

Los scripts de `composer` borran antes la caché de configuración (`config:clear`), para que una configuración cacheada no se cuele en los tests.

### PCOV

`composer test:tia` y `composer test:coverage` necesitan la extensión [PCOV](../glosario.md#pcov), que `composer.json` exige en `require-dev`. Composer no instala extensiones; lo hace [PIE](../glosario.md#pie), el instalador oficial:

```bash
brew install pie     # una vez
composer pcov        # instala PCOV con PIE si no está cargada (composer setup ya lo hace)
```

Sin PCOV, `--tia` avisa y ejecuta la suite completa.

### Análisis de impacto (`--tia`)

La primera ejecución graba qué archivos toca cada test ([TIA](../glosario.md#tia)); las siguientes solo ejecutan los tests afectados por lo que cambiaste y reutilizan el resultado del resto. Un cambio de formato o de comentarios no ejecuta nada. El estado se guarda en `~/.pest/tia/`, fuera del repo.

Cada equipo graba su propia línea base la primera vez (unos 35 segundos con toda la suite): no se comparte desde la CI. Pest no graba el grafo de una ejecución parcial, y la CI no ejecuta los tests de navegador; ejecutarlos allí solo para grabarla costaría minutos de macOS en cada fusión.

- Úsalo para el trabajo diario, nunca como única comprobación: antes de un commit, `composer test`.
- Tras un cambio grande, `vendor/bin/pest --parallel --tia --fresh` vuelve a grabar desde cero.
- Pest sigue el PHP que se ejecuta, no los archivos que se leen. Si un test lee un archivo que no es PHP (una plantilla de `stubs/`, de `resources/router/`, la documentación…), añade esa dependencia a `pest()->tia()->watch()` en `tests/Pest.php`, que ya tiene las de hoy.

## Qué merece un test

Un test se queda si puede detectar un fallo que ningún otro detecta. Antes de añadir uno, o de quitar uno, pregunta qué se rompería sin él y nadie lo notaría.

**Se queda** cuando:

- Protege algo que borra o detiene: `down`, `unlink`, detener todo, los volúmenes, `--remove-orphans`, el nombre reservado `dockyard`.
- Protege la seguridad: las entradas hostiles, lo que el navegador no puede cambiar, lo que no sale de este Mac.
- Protege la concurrencia y la recuperación: los locks, dos procesos a la vez, una operación que muere a medias.
- Fija un contrato: el CLI (argumentos, salida y código de salida), las reglas de arquitectura, las traducciones, la documentación.
- Reproduce un fallo que ya ocurrió.

**Se va** cuando:

- Repite la implementación: una tabla que vuelve a escribir cómo se concatena una ruta, o qué clase de Tailwind lleva cada variante. Cambia con el código y no detecta nada.
- Prueba el framework: que un cast de Eloquent convierte, que una relación devuelve sus filas, que Livewire rechaza escribir una propiedad `#[Locked]`. Lo que el proyecto decide sí es suyo: una restricción única, qué propiedades están bloqueadas.
- Duplica otra capa. Se queda el test de la capa más baja, con todos sus casos, y un solo caso de extremo a extremo que demuestra que las capas están conectadas.

**Un test lento se reescribe antes de borrarse.** Casi siempre recorre entero algo que no necesita recorrer: una espera que avanza de 50 en 50 ms hasta su plazo, o un rango de puertos desde el principio. Haz que el reloj salte el plazo en la primera espera simulada, o empieza junto al límite. `vendor/bin/pest --profile` lista los más lentos.

De un componente `<dock:…>` se comprueba lo que significa (el elemento, el rol, los atributos ARIA, el estado), no la lista de clases de cada variante.

## Dónde va cada test

La carpeta de un test refleja la de la clase que prueba en `app/`, sea cual sea la profundidad. Cada archivo habla de una sola cosa y no pasa de unas 250 líneas; si crece, se divide por comportamiento.

| Carpeta | Qué va ahí |
|---|---|
| `tests/Unit` | Lógica que no necesita Laravel: el [slug](../glosario.md#slug), los JSON, los ajustes, la lectura del compose y el [override](../glosario.md#override), la detección del [stack](../glosario.md#stack), el Caddyfile, el script del CLI, el compilador de `<dock:…>`, los [tokens](../glosario.md#token-de-diseno) de diseño y los enlaces de la documentación. **No arranca la aplicación:** si un test necesita el contenedor, un facade o `config()`, es de `Feature`. |
| `tests/Feature/Dockyard` | La [fachada](../glosario.md#fachada) `Dockyard`, un archivo por comportamiento (`LinkTest`, `StartStopTest`, `SecureTest`, `TeardownTest`…), y una subcarpeta por cada parte del dominio (`Addons`, `Certificates`, `Cli`, `Database`, `Docker`, `Environment`, `Host`, `Operations`, `Projects`, `Router`, `Runtime`, `Support`). |
| `tests/Feature/Console/Commands` | Un archivo por comando o grupo de comandos: código de salida, mensaje y estado de la [operación](../glosario.md#operacion). |
| `tests/Feature/Livewire` | Un archivo por componente, en la misma carpeta que en `app/Livewire`. |
| `tests/Feature/Desktop` | [Supervisor](../glosario.md#supervisor), salida, ventana principal, oyentes y arranque de la app nativa. Los facades de [NativePHP](../glosario.md#nativephp) se simulan con `shouldReceive` o `spy`. |
| `tests/Feature/Http`, `View`, `Dock`, `Models` | Rutas y middleware, resaltado de código, la biblioteca de componentes `<dock:…>` y los modelos del registro. |
| `tests/Browser` | Solo lo que necesita un navegador real (ver [Tests de navegador](#tests-de-navegador)). |
| `tests/Screenshots` | Las capturas de la documentación; no pertenece a ninguna suite (ver [Capturas de la documentación](#capturas-de-la-documentación)). |
| `tests/Concerns`, `tests/Support` | Los traits con los helpers de `Tests\TestCase` y las clases de apoyo; no son tests (ver [Helpers](#helpers)). |
| `tests/Fixtures` | Archivos esperados: los Caddyfile generados (`caddy/`), el compose de cada complemento (`addons/`), el del router y el Dockerfile de las miniaturas (`router/`); y una [CA local](../glosario.md#ca-local) y un certificado de prueba (`certs/`, sin llaves privadas), una migración que este código no incluye (`migrations/`) y las miniaturas de demostración de las capturas (`thumbnails/`). |

`tests/Feature/Dockyard/HostileInputTest.php` reúne las entradas hostiles (slugs que salen del home, nombres que rompen el Caddyfile o el YAML, rutas con comillas). Una entrada hostil nueva se añade ahí.

## Escribir un test

Los nombres describen el comportamiento, no el método: `it('keeps the old project when the new name is invalid')`.

### Lo que aísla `Tests\TestCase`

Los tests de `tests/Feature` y `tests/Browser` extienden `Tests\TestCase` (lo fija `tests/Pest.php`), que deja la máquina fuera del alcance del test:

- El [home de Dockyard](../glosario.md#home-de-dockyard), los binarios de Docker, Colima y mkcert, Homebrew, la carpeta de apps del Mac y la ruta del CLI apuntan a un directorio temporal propio de cada test, que se borra al terminar. Los binarios no existen: nada puede ejecutarlos aunque un proceso se escapara de los fakes.
- La configuración de Docker del usuario (`~/.docker`, su contexto) se lee de una carpeta desechable, sin variables `DOCKER_*`, y el [LaunchAgent](../glosario.md#launchagent) de abrir al iniciar sesión se escribe en un `~/Library/LaunchAgents` desechable: el Mac que corre los tests no decide nada. La app corre fuera de un `.app`, así que abrir al iniciar sesión no está disponible salvo con `simulatePackagedApp()`.
- La base del registro (la conexión `dockyard`, ver [persistencia.md](../arquitectura/persistencia.md#la-base-del-registro)) está en memoria y migrada al empezar cada test: cada test, y cada proceso del paralelo, tiene la suya. Un test que necesite el archivo del home quita la ruta de memoria (`config(['database.connections.dockyard.database' => null])`) y cierra la conexión con `DB::purge('dockyard')`, como hace `tests/Feature/Dockyard/Database/DockyardDatabaseTest.php`.
- Los modelos del registro tienen [factories](../glosario.md#factory) en `database/factories`: `Project::factory()` (con `withWebService()` si el test necesita el upstream; también sirve con `make()`, sin tocar la base), `ProjectService::factory()->web()`, `Addon::factory()`. No usan Faker, que no está instalado: los valores únicos salen de `Str::random()`, y un test que compara un valor lo fija él mismo.
- Un proceso o una petición HTTP sin simular **lanza una excepción** y normalmente hace fallar el test. Los procesos se simulan siempre con `fakeDocker()`, que responde a cualquier comando de `docker` y `colima`; cualquier otro programa (`security`, mkcert, `brew`, `open`, el `sh` que lanza una operación…) se nombra en su `results`. Las peticiones, con `Http::fake([...])`. Para volver a empezar los fakes dentro de un test, `$this->resetProcessFakes()`.
- `Host` está simulado: no hay consultas DNS, sockets ni lectura de archivos del sistema, cuenta como macOS y su entrada es una terminal, así que los comandos preguntan. Cambia una respuesta con `$this->host->shouldReceive('portInUse')->andReturn(true)`; con `$this->host->shouldReceive('stdinIsTerminal')->andReturn(false)` un comando corre con la entrada entubada, como en un script.
- `RequireNativeProtection` está desactivado, porque los tests no corren bajo NativePHP. `$this->withNativeProtection()` lo vuelve a activar para probar que el [panel](../glosario.md#panel) se niega a responder.
- [Vite](../glosario.md#vite) está desactivado: las vistas no buscan los assets compilados. Los tests de navegador lo activan: `tests/Pest.php` llama a `$this->withVite()` antes de cada uno.

`phpunit.xml` fija además `APP_ENV=testing`, `APP_DEBUG=true` (un test de cómo ve un error el usuario de la app lo apaga con `config(['app.debug' => false])`), la base de Laravel en memoria y unas rutas de `DOCKYARD_*` que no existen, por si algo leyera el entorno antes que la configuración del test.

### Helpers

Todos los de `Tests\TestCase` viven en traits de `tests/Concerns`, agrupados por lo que simulan. `Tests\TestCase` los usa todos; solo `tests/Pest.php` define funciones globales, y `tests/Support` guarda clases de apoyo. Los métodos `protected` de los traits se llaman con `$this->` desde el test.

`Tests\TestCase` también expone las rutas que fija en cada test: `$this->home` (el home de Dockyard) y `$this->dockerBinary` son `protected`, y `$this->userHome`, `$this->homebrewPrefix` y `$this->colimaBinary` son `public`, para que los closures de los `with()` y los helpers globales los lean. Todas están en el directorio temporal del test.

**`FakesDocker`**: Docker y Colima como los ve el test.

| Helper | Qué hace |
|---|---|
| `fakeDocker(['shop' => ['web' => 'running']], results: [...])` | Reinicia los fakes y simula Docker: `ps -a` devuelve esos contenedores y el resto de comandos de `docker` y `colima`, éxito. `results` añade respuestas por patrón, que van antes; otro programa que no esté en `results` lanza una excepción, y normalmente hace fallar el test. |
| `dockerCommand("'ps' '-a'*")`, `colimaCommand()` | El patrón de esos comandos con esos argumentos (por defecto, cualquiera), para `results` o para comprobar lo que corrió. |
| `colimaMachine('Running', memory: 4)` | Respuestas para `results`: `colima list` muestra la máquina de Dockyard en ese estado, con 4 CPU, `memory` GB (4 por defecto) y 100 GB de disco (sin estado: no hay máquina). |
| `fakeColimaAndDocker('Running')` | `fakeDocker()` con `colimaMachine($status, memory: 6)`, que simula una máquina de 6 GB; el `$results` opcional se suma al de `fakeDocker()`. |
| `assertColimaRan(['stop', 'dockyard'])`, `assertColimaDidntRun(['start'])` | Comprueban que colima corrió, o no, con esos argumentos justo después del binario. |
| `isColimaRun($process, ['list'])` | El predicado de `assertColimaRan()` y `assertColimaDidntRun()`: si el proceso ejecuta colima con esos argumentos justo tras su binario. |
| `assertMachineStartedWith(new Resources(6, 8, 150), [$folder])` | Comprueba que colima arrancó la máquina de Dockyard con esos recursos y compartiendo esas carpetas, con escritura. |
| `assertComposeRan('shop', ['up', '-d', '--remove-orphans'], files:, directory:)` | Comprueba que se ejecutó `docker compose -p shop … <args>` con esos argumentos exactos. |
| `assertComposeDidntRun('shop', 'up')` | Lo contrario, para todo el [proyecto de Compose](../glosario.md#proyecto-de-compose) o para un subcomando. |
| `assertCaddyReloaded(1)` | Comprueba cuántas veces se recargó el Caddy del router en su sitio. |
| `publishDockerStatus([...], available: true)` | Publica el estado de Docker como el supervisor y lo mantiene vigente hasta que acaba el test. |
| `readDockerStatusAsTheWindows()` | Hace que `Docker` lea ese estado como en una ventana de la app. |

**`InteractsWithOperations`**: [operaciones](../arquitectura/operaciones.md) en curso, y las que el test lanza.

| Helper | Qué hace |
|---|---|
| `startOperation(OperationKey::project('shop'), OperationLabel::Starting)` | Deja una operación en curso, con el pid del propio test, su log empezado y su lock tomado: lo mismo que deja `Operations::dispatch()` cuando su proceso toma el lock. La etiqueta es opcional, y un tercer argumento nombra el servicio o la base de datos. |
| `endOperationProcess($key)` | Termina el proceso de una operación de `startOperation()` sin que informe, como si lo hubieran matado. |
| `finishedOperation($key, false, new Message('…'), $warnings)` | Una operación que empezó y terminó con ese resultado, y cuyo proceso ya salió. |
| `cancellableOperation($key)` | Una operación en curso, como `startOperation()`, cuyo proceso termina una vez cuando se cancela. |
| `operationLaunches("4242\n")` | Respuestas para `results`: el proceso que lanza cada operación imprime ese pid y no ejecuta nada (o responde lo que devuelva un closure). |
| `fakeMachineAndOperations(failing: [...])` | Colima con la máquina parada, y cada operación lanzada termina al instante, bien salvo las de `failing`; devuelve las claves lanzadas, en orden. |
| `assertOperationLaunched($key, ['dockyard:up', '--', 'shop'])` y `assertOperationNotLaunched($key)` | Comprueban que `Operations::dispatch()` lanzó esa operación con ese comando de artisan exacto (sin `--operation`), o que no lanzó ninguna con esa clave (sin clave: ninguna). |
| `isOperationLaunch($process, $key, $command)` | El predicado de esas aserciones, para `Process::assertRan()` con otras condiciones. |
| `isTeardown($process)` | Si el proceso es el lanzamiento de la operación de teardown. |

**`SimulatesHost`**: este Mac. `$this->host` es el `Host` simulado.

| Helper | Qué hace |
|---|---|
| `$this->host->shouldReceive('portInUse')->andReturn(true)` | Cambia una respuesta de `Host`, que de base no hace consultas DNS, sockets ni lectura de archivos del sistema, cuenta como macOS 26 y lee de una terminal. |
| `setHostEnvironment(['HOME' => '/Users/jane'])` | Las variables de entorno que ve `Host`, solo en este test. |
| `simulateMac(cores: 8, memory: 16, disk: 500, rosetta: true)` | El Mac que ve `Hardware`: núcleos, memoria y disco libre en GB, y si tiene Rosetta. |
| `useDockyardMachine(new Resources(4, 4, 100))` | Deja `config.json` como si la [máquina de Dockyard](../glosario.md#maquina-administrada) existiera: [modo administrado](../glosario.md#modos-del-entorno), con esos recursos y el home del usuario compartido. |
| `installApplications('Visual Studio Code', 'Warp')` | Crea esas apps (sin `.app`) en la carpeta de apps desechable, para el editor, la terminal y el cliente de base de datos que se eligen solos. |
| `simulatePackagedApp()` | La app corre desde `/Applications/Dockyard.app`, así que abrir al iniciar sesión está disponible; devuelve la carpeta de los LaunchAgents. |
| `simulateLaunchAtLogin()` | La app la abrió el elemento de inicio de sesión. |

**`InteractsWithRegistry`**: la base del registro y `config.json`.

| Helper | Qué hace |
|---|---|
| `registryDatabaseOnDisk()` | Pasa la base de la memoria a su archivo en el home de Dockyard, migrada, como la usan la app y el CLI. |
| `registryBackup()` | Una copia del registro como la hace `sqlite3 .backup`, fuera del home de Dockyard; devuelve su ruta. |
| `unreadableRegistryDatabase()` | Pone un archivo que no es una base de datos donde va la del registro. |
| `registryDatabaseFromNewerVersion()` | Deja la base como la dejaría un Dockyard más nuevo, con una migración que este código no trae. |
| `freshInstallation()` | Corre como una instalación nueva, en la que no se completó el asistente de configuración. |

**`InstallsCertificates`**: certificados y la [CA local](../glosario.md#ca-local).

| Helper | Qué hace |
|---|---|
| `installCertificate('shop')` | Copia el certificado de prueba de `tests/Fixtures/certs` como el del proyecto, con una llave de mentira. |
| `installCa()` | Le da a Dockyard una CA local de mentira: certificado y llave. |
| `certificateTools()` | Respuestas para `results`: mkcert y `security` (el llavero de macOS) responden éxito. |
| `mkcertCommand()` | El patrón de los comandos de mkcert con esos argumentos (por defecto, cualquiera). |
| `cancelledTrustDialog()` | Respuestas para `results`: macOS no confía en la CA y el usuario cancela el diálogo. |

**`LinksProjects`**: [proyectos](../glosario.md#proyecto) registrados con `Dockyard::link()`.

| Helper | Qué hace |
|---|---|
| `linked('shop', compose:, files:, https:)` | Crea la carpeta de un proyecto con un compose enrutable y la registra; devuelve el `Project`. |
| `linkedWithGeneratedCompose('docs')` | Registra una carpeta de Vite con el compose que Dockyard genera para ella, sin HTTPS. |

**`InteractsWithNativeApp`**: la app de NativePHP.

| Helper | Qué hace |
|---|---|
| `insideNativeApp()` | Corre como dentro de la app de NativePHP, con las ramas que solo existen ahí (diálogos nativos, selector de archivos). |
| `expectMainWindowOpened()` | Espera que la ventana principal se abra una vez y devuelve la ventana simulada. |

**`CreatesProjects`**, que comparten `Unit` y `Feature` (no necesita el framework):

| Helper | Qué hace |
|---|---|
| `projectFolder('shop', ['composer.json' => '…'])` | Crea una carpeta temporal con esos archivos y devuelve su ruta real; se borra al terminar el test. |
| `routableCompose('web', 80, alias: 'shop')` | Un compose válido que Dockyard sabe enrutar. |
| `mountedCompose()` | Un compose cuyo [servicio](../glosario.md#servicio) `web` monta la carpeta del proyecto. |
| `viteProjectFolder()` | Una carpeta de proyecto Laravel llamada `Shop`, con Vite y un `artisan`. |

**`tests/Pest.php`**: funciones globales, para los componentes de la UI y el Docker del usuario. Cualquier test las puede llamar.

| Helper | Qué hace |
|---|---|
| `renderDock('<dock:button>Guardar</dock:button>', $data)` | Renderiza esa plantilla con Blade y la analiza como el navegador; devuelve el `HTMLDocument`. |
| `inEnglish($messages)` | Los textos en inglés de una lista de `Message`, como los leen el CLI y los logs. |
| `settled($page)` | Lleva a su final las animaciones de una página de navegador, sin esperarlas, para medir el contraste con los colores finales. |
| `userDockerContext($userHome, 'orbstack', 'unix:///Users/jane/.orbstack/run/docker.sock')` | Un `~/.docker` con ese contexto en uso, apuntando a ese socket. |
| `userColima($userHome, 'default', $colimaYaml)` | Un Colima del usuario con ese perfil y ese `colima.yaml`; devuelve el `unix://` de su socket. |
| `installHomebrew($prefix, ['colima'])` | Homebrew en ese prefijo de prueba, con esas fórmulas ya en su Cellar. |
| `installDockerCli($binary)` | Un CLI de docker donde Dockyard está configurado para buscarlo; no hace nada: los tests simulan lo que respondería. |

**`tests/Support/FileOpenCounter`**: `FileOpenCounter::during(fn () => …)` devuelve las rutas de los archivos que abre el código mientras corre, fuera del repositorio. Lo usa `tests/Feature/Livewire/RenderCostTest.php`, que mide lo que cuesta el sondeo de cada pantalla (ver [interfaz.md](../arquitectura/interfaz.md#cuánto-cuesta-un-render)). `tests/Support/Markdown` lo usan los tests de la documentación.

### Los tests con procesos reales

Cuatro tests ejecutan un proceso de verdad, con `Symfony\Component\Process\Process`, que no pasa por el facade `Process` y por eso no lo bloquea `Tests\TestCase`:

- `tests/Unit/Dockyard/Cli/CliScriptTest.php` corre con `sh` el script `dockyard` que genera `CliScript`, con un PHP de mentira que imprime los argumentos que recibe. Lo que prueba es el propio script de shell (cómo reparte opciones y argumentos, el color, los errores), y eso solo se comprueba ejecutándolo.
- El test «the privileged command writes the file with its mode and leaves nothing behind», en `tests/Feature/Dockyard/Host/HostTest.php`, ejecuta con `sh` el comando que `Host::installCli()` pasaría a `osascript`, como el usuario actual y sobre una carpeta temporal: solo faltan los permisos de administrador. Comprueba que el archivo queda con su contenido y su modo y que no sobra ningún temporal.

- El test «the cli script keeps paths with quotes and spaces intact», en `tests/Feature/Dockyard/HostileInputTest.php`, ejecuta con `sh` el script `dockyard` generado, con un `artisan` de mentira, dentro de una carpeta cuyo nombre lleva comillas y espacios: comprueba que el script los conserva intactos.
- `tests/Unit/Githooks/CommitMsgTest.php` corre con `sh` el hook `.githooks/commit-msg` sobre un mensaje escrito en una carpeta temporal, como hace git antes de un commit. Lo que prueba es el propio hook de shell (qué mensajes acepta y cuáles rechaza), y eso solo se comprueba ejecutándolo.

Todos corren en un directorio temporal y no tocan Docker, la red ni el home real. Un test nuevo con un proceso real necesita la misma razón: que lo que se prueba sea el propio programa, no la forma en que Dockyard lo llama.

### Para que el paralelo no se rompa

1. Un test no comparte archivos, puertos ni base de datos con otro.
2. Un test no depende de que otro se haya ejecutado antes.
3. Nada de `sleep` ni del reloj real: usa `Sleep::fake()` y `$this->travel()`, y en el código `now()` en lugar de `time()`.
4. Si hace falta un recurso por proceso, usa `ParallelTesting::token()`.

## Tests de navegador

`tests/Browser` usa el plugin de navegador de Pest con Chromium:

- `Gallery/` abre la [galería](../glosario.md#galeria) de componentes (`/gallery`, solo en los entornos `local` y `testing`): busca problemas de accesibilidad en claro y en oscuro, con modales y avisos abiertos, y prueba el teclado, las capas superpuestas y la barra lateral.
- `Pages/` hace la misma búsqueda sobre las pantallas reales, con proyectos y complementos en estados distintos, y comprueba que el foco va al `h1` al cambiar de vista.
- Los demás archivos (`ProjectShowTest`, `AddonsTest`, `SettingsTest`…) prueban de cada pantalla lo que solo se ve en un navegador: el foco, el desplazamiento, la dirección de la página, los temporizadores o lo que Livewire monta al cambiar de pestaña.

Lo que solo comprueba HTML o el estado de un componente va en `tests/Feature/Livewire`, donde cuesta milisegundos. En paralelo cada proceso toma un archivo entero, así que el más largo marca lo que tarda la suite: reparte los tests por tema en archivos cortos. Espera a la condición que necesita el test, con `eventually()` o una aserción del navegador, nunca un tiempo fijo.

No ejecutes dos veces a la vez los tests de navegador en la misma copia del repositorio: comparten un archivo con el estado del servidor de Playwright y chocan.

Cargan los estilos y scripts reales, así que necesitan los assets compilados y el navegador:

```bash
npm run build                    # tras cambiar CSS o JS de la interfaz
npx playwright install chromium  # una vez
```

Solo se ejecutan en local, con `composer test`: la CI nunca los ejecuta (`composer ci` excluye la suite `Browser`), así que hay que pasarlos antes de subir un cambio de interfaz.

Un componente o un estado nuevo se añade a la galería (`resources/views/livewire/gallery.blade.php` y una vista por sección en `resources/views/livewire/gallery/`) al construirlo. Si un test falla, Pest guarda una captura en `tests/Browser/Screenshots`; `vendor/bin/pest tests/Browser --debug` abre el navegador y se para en el fallo.

## Capturas de la documentación

Las capturas del manual salen de las pantallas reales, con el mismo plugin de navegador. Están en `tests/Screenshots`, una carpeta que no pertenece a ninguna suite: ni `composer test`, ni `composer ci`, ni `--tia` la ejecutan.

```bash
composer docs:screenshots                           # todas, en español y en inglés
composer docs:screenshots -- --filter=settings      # solo las que coinciden
```

El script compila la interfaz y deja cada captura en `docs/imagenes/<nombre>.png` y su par en inglés en `docs/en/images/<nombre>.png`. Repítelo tras cambiar una pantalla que sale en el manual y revisa el resultado antes de hacer commit.

Cómo se hace una:

- **Datos de demostración.** `seedDemoData($locale)` (el *trait* `Tests\Support\Screenshots\DemoData`) registra tres proyectos (`shop`, `blog` y `landing`) y tres complementos en estados distintos, con la CA instalada, aplicaciones de escritorio y miniaturas de `tests/Fixtures/thumbnails`. Fija la hora y el idioma. Las carpetas de los proyectos viven en `~/Code` de un home desechable, así que la pantalla muestra `~/Code/shop`.
- **Tamaño.** La ventana principal se captura a 1240 × 800 y el panel de la barra de menús a 300 × 460, en tema claro.
- **Señalética.** `Annotator::annotate()` dibuja sobre la página un recuadro y un círculo numerado por cada punto que explica el texto. El elemento se busca por selector o por su texto visible, que se escribe con `__()` para que valga en los dos idiomas. Si un elemento no aparece o queda fuera de la ventana, la captura falla. La imagen no lleva más texto que los números: la leyenda va en el documento, en una lista numerada justo debajo de la imagen.
- **Determinismo.** `Annotator::prepare()` espera a que la página se asiente y apaga animaciones, transiciones y el cursor de texto, para que repetir una captura dé la misma imagen.

`tests/Unit/Documentation/ImagesTest.php` comprueba que los dos idiomas tienen las mismas capturas, que cada una sale en una página con su texto alternativo y su leyenda, y que ninguna pasa de 300 KB.

Guarda la página en una variable antes de pasarla a `Annotator`: si solo es un valor temporal, pierde la conexión con el navegador y el test falla con «WebSocket client is not connected».

## Reglas de arquitectura

`tests/Feature/ArchitectureTest.php` convierte en tests algunas reglas del proyecto:

- Nada de funciones de depuración ni obsoletas, ni de funciones fáciles de usar mal, como `exec()` o `eval()` (los *presets* `php` y `security` de Pest).
- Solo el proceso de Docker (`DockerProcess`), `ManagedColima`, `ExternalDocker`, `Homebrew`, `Certificates`, `Operations`, `Host` (con `Keychain` y `PrivilegedInstaller`) y `Hardware` lanzan procesos externos con el facade `Process`.
- La interfaz, la consola y el escritorio solo llegan a los proyectos, los certificados, el router, Compose, Docker y el entorno de contenedores a través de `Dockyard`.
- `env()` solo se lee en `config/`, nunca en `app/`.
- Solo las clases de `App\Dockyard\Docker` usan `DockerProcess` y `ContainerListing`: ejecutan `docker` y leen su lista de contenedores.
- El dominio (`App\Dockyard`) no depende de la interfaz (`App\Livewire`), la consola (`App\Console`), el escritorio (`App\Desktop`), los controladores (`App\Http`), las vistas (`App\View`), los listeners (`App\Listeners`) ni los eventos (`App\Events`).
- Los componentes Livewire, el escritorio, los controladores, `app/View` y los listeners nunca llaman a un método `#[Slow]`: lo lanzan como operación.
- Los componentes Livewire solo toman del dominio `Dockyard`, `Operations`, `Host` y objetos de valor: enums, excepciones, fechas, modelos, clases declaradas `readonly` con propiedades públicas que guardan valores, y unas pocas clases de datos que el test nombra una a una. Cuenta cualquier forma de escribir el nombre: `use`, `\App\Dockyard\…` o una cadena.
- Los componentes Livewire no leen `config('dockyard.…')`: se lo preguntan a `Dockyard` (por ejemplo, `sharedNetwork()`).
- Todos los comandos artisan extienden `DockyardCommand`.

Si un cambio rompe una de estas reglas, lo que cambia es el código, no la regla.

## Análisis estático

`composer analyse` ejecuta [Larastan](../glosario.md#larastan) en nivel 5 sobre `app`, `config`, `routes` y `tests` (`phpstan.neon`). Los pocos errores que siguen sin arreglar están en la línea base, `phpstan-baseline.neon`. Un error nuevo se arregla en el código: la línea base solo encoge.

## La CI

`.github/workflows/ci.yml` se ejecuta con cada `push` a `main`, con cada *pull request* y a mano. Corre en macOS, el único sistema de Dockyard, con PHP 8.5 (el que trae la app) y Node.js LTS, y ejecuta `composer ci`:

1. `composer lint`
2. `composer analyse`
3. La suite completa en paralelo (nunca `--tia`), **sin los tests de navegador** (`--exclude-testsuite=Browser`): no necesita los assets compilados ni Chromium.

`composer ci` reproduce en local lo mismo que la CI. El repositorio es privado hasta que la app esté completa.
