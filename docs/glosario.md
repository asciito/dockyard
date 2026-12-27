# Glosario

Términos propios de Dockyard y términos técnicos que no son de uso común. Un término marcado como **propio** es de Dockyard y no existe fuera de este proyecto. Un término nuevo entra aquí en el mismo commit que lo usa por primera vez.

## Reglas de vocabulario

Tres palabras que se parecen y no se mezclan:

| Se dice | Significa | En código |
|---|---|---|
| **Proyecto** | La carpeta registrada en Dockyard. | `Project`, `$project`, `projects.*`, `ProjectLocator` |
| **Servicio** | Un servicio de Compose dentro del proyecto (un contenedor). | `$service`, `upstream_service`, `--service=`, `dockyard.service`, `services:` |
| **Proyecto de Compose** | El nombre que se pasa a `docker compose -p`. | Siempre con el prefijo: `composeProjectName()`, `$composeProject` |

- «Servicio» nunca designa la carpeta registrada, ni en la interfaz, ni en el CLI, ni en el código.
- Un `$project` a secas es siempre un proyecto de Dockyard. El nombre para `-p` lleva el prefijo `compose`; un alias de red es `$alias`.
- El `name:` de un compose no es un proyecto: en código se llama `composeName`.
- En la interfaz, el proyecto de Compose se muestra como «Nombre en Compose».
- `ServiceProvider` y `config/services.php` son de Laravel y no cuentan.

## Términos propios de Dockyard

| Término | Definición |
|---|---|
| <a id="proyecto"></a>**Proyecto** (propio) | Una carpeta registrada en Dockyard, con su compose. Se identifica por su slug y se abre en `https://<slug>.localhost`. |
| <a id="servicio"></a>**Servicio** (propio en este sentido) | Un servicio de Compose dentro de un proyecto, es decir, un contenedor: `app`, `db`, `vite`… Uno de ellos es el **servicio web**, al que apunta el router. |
| <a id="proyecto-de-compose"></a>**Proyecto de Compose** | El nombre que Docker Compose usa para agrupar contenedores, redes y volúmenes (`-p <nombre>`). Normalmente coincide con el slug. En código: `composeProjectName`. |
| <a id="servicio-web"></a>**Servicio web** (propio) | El [servicio](#servicio) del proyecto que recibe `<slug>.localhost`. Hay uno por proyecto; otros servicios pueden tener su propio [subdominio](#subdominio-extra). |
| <a id="slug"></a>**Slug** (propio en su regla) | Identificador del proyecto: minúsculas, dígitos y guiones, máximo 63 caracteres. Es a la vez subdominio, alias de red y nombre de archivos generados. |
| <a id="nombre-visible"></a>**Nombre visible** (propio) | El nombre de un proyecto que ve el usuario. Se puede cambiar sin cambiar el slug. |
| <a id="router"></a>**Router** (propio) | El conjunto de contenedores de Dockyard (proyecto de Compose `dockyard`): Caddy en los puertos 80/443 y las capturas bajo demanda. |
| <a id="stack"></a>**Stack** (propio en este sentido) | El lenguaje y el framework de un proyecto, con sus versiones, que Dockyard reconoce por sus manifiestos (`composer.json`, `package.json`…). Solo reconoce Laravel, WordPress y Vite; el resto es «desconocido». En código: `DetectedStack`. |
| <a id="compose-generado"></a>**Compose generado** (propio) | El compose que Dockyard crea para una carpeta Laravel, WordPress o Vite que no tiene uno, a partir de su stack. Vive en `~/.dockyard/composes/<slug>.yml`, no en la carpeta, y lo edita el usuario. |
| <a id="upstream"></a>**Upstream** | El destino al que el router reenvía una petición: un servicio y un puerto del proyecto. |
| <a id="etiquetas-dockyard"></a>**Etiquetas `dockyard.*`** (propio) | Etiquetas de Compose (`labels`) con las que el compose del proyecto le dice a Dockyard cuál es el servicio web (`dockyard.service`), su puerto (`dockyard.port`), un subdominio extra (`dockyard.host`) o un servidor de Vite (`dockyard.vite`). |
| <a id="subdominio-extra"></a>**Subdominio extra** (propio) | `<etiqueta>.<slug>.localhost`, que lleva a otro servicio del proyecto. Se pide con la etiqueta `dockyard.host`. |
| <a id="modelo-resuelto"></a>**Modelo resuelto** | Lo que devuelve `docker compose config`: los archivos de Compose del proyecto ya fusionados, con los incluidos, los perfiles activos y las variables del `.env` aplicados. Dockyard lo guarda en `projects.compose_model` y lo vuelve a pedir solo cuando cambian los archivos o el `.env`. Sin el CLI de Docker, o si Compose falla, Dockyard lee el compose por su cuenta y la lectura es **aproximada**. En código, `ComposeResolver`. |
| <a id="override"></a>**Override** (propio) | Archivo de Compose que Dockyard genera y aplica encima del compose del proyecto (`-f`), para conectarlo a la red compartida y liberar los puertos del router sin tocar el archivo original. |
| <a id="override-del-proyecto"></a>**Override del proyecto** (propio) | Archivo `compose.dockyard.yml` en la carpeta del proyecto que Dockyard fusiona encima de su compose, el generado o el de la carpeta, para añadir o cambiar servicios sin escribir el compose entero. Va en el repositorio y Dockyard lo lee como parte del compose. |
| <a id="override-personalizado"></a>**Override personalizado** (propio) | Override que escribe el usuario (`custom/<slug>.yml`). Se aplica al final y gana en la fusión. Dockyard nunca lo reescribe. |
| <a id="sitio"></a>**Sitio** (propio) | El bloque de configuración de Caddy de un proyecto (`sites/<slug>.caddy`). En la interfaz, «sitio» es lo que se abre en el navegador (ver [contenido.md](diseno/contenido.md#vocabulario)). |
| <a id="sitio-comodin"></a>**Sitio comodín** (propio) | El sitio que responde a cualquier `*.localhost` sin sitio propio, con la página «proyecto no registrado». |
| <a id="directivas-personalizadas"></a>**Directivas personalizadas** (propio) | Configuración de Caddy que añade el usuario a su sitio (`custom/<slug>.caddy`). Se validan antes de aplicarse. |
| <a id="copia-aplicada"></a>**Copia aplicada** (propio) | La copia de las directivas personalizadas que Caddy lee de verdad (`sites/custom/<slug>.caddy`). Solo se escribe si la validación las acepta. |
| <a id="complemento"></a>**Complemento** (propio) | Servicio auxiliar que administra Dockyard y comparten los proyectos: MySQL, MariaDB, PostgreSQL, Redis, RustFS, Mailpit. En inglés, *add-on*. |
| <a id="consola-web"></a>**Consola web** (propio) | La interfaz web de un complemento (RustFS, Mailpit), que el router sirve en `<nombre>.localhost`. |
| <a id="cliente-de-base-de-datos"></a>**Cliente de base de datos** (propio) | La app del Mac en la que Dockyard abre la conexión de un complemento: [TablePlus](#tableplus), Sequel Ace o Postico 2. Se elige en Ajustes; sin elegir, vale el primero instalado de esa lista, en ese orden. |
| <a id="volumen-sin-dueno"></a>**Volumen sin dueño** (propio) | Un volumen de Docker que creó Dockyard y cuyo dueño ya no está: los datos de un complemento eliminado sin borrarlos, o un volumen con nombre de un proyecto con compose generado que se quitó sin detenerlo (el override los etiqueta `dev.dockyard.generated`). Se ven y se borran en Ajustes o con `dockyard volumes`. En código: `LeftoverVolumes`. |
| <a id="red-compartida"></a>**Red compartida** (propio) | La red Docker externa `dockyard`, en la que el router alcanza a cada proyecto por su alias. |
| <a id="operacion"></a>**Operación** (propio) | Una acción lenta (iniciar, detener, emitir certificado…) que se ejecuta en segundo plano como un proceso aparte, con su estado y su log. |
| <a id="clave-de-operacion"></a>**Clave de operación** (propio) | El identificador de una operación (`OperationKey`): su tipo y, si actúa sobre un proyecto o un complemento, su sujeto (`project:shop`, `addon:mysql`, `thumbnail:shop`, `thumbnails`, `router`, `teardown`, `ca`, `cli`). Sus archivos de estado y log se llaman `project.shop`, `router`…, así que un proyecto llamado `router` no choca con la operación del router. |
| <a id="aviso"></a>**Aviso** (propio en este sentido) | Lo que deja una acción que se hizo, pero no del todo: el proyecto arrancó y macOS sigue sin confiar en la CA, o Caddy rechazó la recarga de un cambio ya guardado. No es un fallo: el CLI lo muestra en amarillo, la operación lo guarda en `warning` y la app lo enseña en un toast o junto al proyecto. En código: `Support\Warnings`. |
| <a id="supervisor"></a>**Supervisor** (propio) | Proceso hijo de la app que cada medio segundo detecta cambios, refresca las ventanas y ejecuta la salida ordenada. |
| <a id="watchdog"></a>**Watchdog** (propio) | Proceso independiente que espera a que la app se cierre para lanzar el teardown: un cierre de golpe o un fallo no avisa a los procesos de la app. |
| <a id="teardown"></a>**Teardown** (propio) | Detener todos los proyectos registrados, los complementos y el router. |
| <a id="huella"></a>**Huella** (propio) | Resumen del contenido de `~/.dockyard` que el supervisor compara para saber si algo cambió. |
| <a id="sonda"></a>**Sonda** (propio) | Petición que Dockyard hace al sitio a través del router para saber si la app responde. En código: `probe()`. |
| <a id="miniatura"></a>**Miniatura** (propio) | Captura del sitio hecha con un navegador dentro de un contenedor. |
| <a id="herramienta-de-utilidad"></a>**Herramienta de utilidad** (propio) | Un comando que `dockyard tool` ejecuta en un contenedor que se borra al terminar, sin tocar los contenedores del proyecto: los del catálogo (`composer`, `node`, `npm`, `npx`, en código `Tool`) o un servicio del proyecto con el perfil `tools` (`ProjectTools`). |
| <a id="home-de-dockyard"></a>**Home de Dockyard** (propio) | La carpeta `~/.dockyard`, donde vive todo el estado. La interfaz la llama «Carpeta de datos». Se cambia con `DOCKYARD_HOME`. |
| <a id="stub"></a>**Stub** (propio en este sentido) | Archivo `.stub` con la definición de un contenedor que usa Dockyard (un complemento, el router, la imagen de las miniaturas o un borrador de compose) y marcadores `{{ nombre }}` que rellena. La app trae los suyos y los publica en `~/.dockyard/stubs`, donde se pueden editar. |
| <a id="base-del-registro"></a>**Base del registro** (propio) | La base SQLite `~/.dockyard/dockyard.sqlite`, con conexión propia (`dockyard`), donde van proyectos, servicios y complementos. La comparten la app, el CLI y las operaciones. |
| <a id="panel"></a>**Panel** (propio) | La interfaz de Dockyard: la app Laravel que NativePHP sirve en un puerto de `127.0.0.1` y que muestran sus ventanas. Solo les responde a ellas. No confundir con el panel de la barra de menús ni con los paneles laterales. |
| <a id="modo-navegador"></a>**Modo navegador** (propio) | Opción solo de desarrollo (`DOCKYARD_BROWSER_PANEL`) que deja abrir el panel en un navegador, con un enlace que cambia en cada arranque. |
| <a id="entorno-de-contenedores"></a>**Entorno de contenedores** (propio) | El Docker que usa Dockyard: el del usuario (modo externo, no lo administra) o una máquina de Colima propia, el perfil `dockyard` (modo administrado). En código, `ContainerRuntime`; ver [entorno-de-contenedores.md](arquitectura/entorno-de-contenedores.md). |
| <a id="comprobacion-de-entorno"></a>**Comprobación de entorno** (propio) | Cada verificación que hacen el asistente de primer uso, Ajustes y `dockyard doctor`: Docker, puertos, CA, DNS… |
| <a id="asistente"></a>**Asistente de primer uso** (propio) | Pantalla que aparece una vez por instalación (`/setup`): comprueba el entorno, elige el modo y, con la máquina de Dockyard, sus recursos, e instala con Homebrew lo que falte, tras pedir permiso. Vuelve a abrirse si, al abrir Dockyard, falla una comprobación obligatoria. |
| <a id="modos-del-entorno"></a>**Modo externo** y **modo administrado** (propio) | De quién es el Docker que usa Dockyard. En modo externo es el del usuario (Docker Desktop, OrbStack, su Colima…): Dockyard lo usa y no lo administra. En modo administrado es una máquina de Colima que Dockyard crea, inicia, detiene y configura. Se guarda en `config.json` (`runtime`); sin elegir, externo. |
| <a id="maquina-administrada"></a>**Máquina administrada** (propio) | La máquina virtual de Colima que Dockyard crea para sí en modo administrado, con el perfil `dockyard` y su estado dentro de `~/.dockyard`. Los comandos `docker` y `colima` del usuario no la ven. En código, `ManagedColima`. |
| <a id="capa-de-arranque"></a>**Capa de arranque** (propio) | Lo que cubre la ventana principal mientras Dockyard pone en marcha Docker al abrirse, con el paso actual. Se quita sola cuando Docker responde. En código, `LaunchLayer`. |
| <a id="iniciar-al-abrir"></a>**Iniciar al abrir Dockyard** (propio) | La marca de un proyecto o un complemento que la operación `launch` inicia cada vez que se abre la app. Columna `start_on_launch`; `dockyard autostart` la pone y la quita. |
| <a id="design-system"></a>**Design System** (propio en su contenido) | El conjunto de reglas de diseño de Dockyard: tokens, componentes, patrones y accesibilidad. Su fuente de verdad está en el artifact del Design System en Claude. |
| <a id="token-de-diseno"></a>**Token de diseño** | Un valor de diseño con nombre (un color, un espaciado, un tamaño de letra) que se usa en lugar del valor en crudo. |
| <a id="galeria"></a>**Galería** (propio) | La página `/gallery`, solo en local y en los tests, que muestra cada componente `<dock:…>` en sus estados. La usan los tests de navegador. |

## Términos técnicos

| Término | Definición | Referencia |
|---|---|---|
| <a id="alias-de-red"></a>**Alias de red** | Nombre extra con el que los demás contenedores de una red de Docker encuentran a un contenedor. | [Docker](https://docs.docker.com/reference/compose-file/services/#aliases) |
| <a id="bind-mount"></a>**Bind mount** | Montar una carpeta o archivo del equipo dentro de un contenedor. | [Docker](https://docs.docker.com/engine/storage/bind-mounts/) |
| <a id="bucket"></a>**Bucket** | Contenedor de objetos de un almacenamiento [S3](#s3), parecido a una carpeta de primer nivel. | [AWS](https://docs.aws.amazon.com/es_es/AmazonS3/latest/userguide/UsingBucket.html) |
| <a id="caddy"></a>**Caddy** | Servidor web y proxy inverso que usa el router. | [caddyserver.com](https://caddyserver.com/docs/) |
| <a id="ca-local"></a>**CA local** | Autoridad certificadora creada en el equipo para firmar certificados de desarrollo. El sistema debe confiar en ella. | [mkcert](https://github.com/FiloSottile/mkcert) |
| <a id="candado-atomico"></a>**Candado atómico** | Marca que solo un proceso puede tener a la vez; los demás esperan a que se suelte o a que caduque. Laravel los da con su caché (`Cache::lock()`). | [Laravel](https://laravel.com/docs/cache#atomic-locks) |
| <a id="candado-de-archivo"></a>**Candado de archivo** | Candado sobre un archivo (`flock`) que tiene un solo proceso a la vez. A diferencia de un [candado atómico](#candado-atomico), no caduca: el sistema lo suelta cuando el proceso termina, de cualquier forma que termine. Dockyard lo usa para saber si una operación sigue viva y si el estado de Docker que publica el supervisor vale. | [PHP](https://www.php.net/manual/es/function.flock.php) |
| <a id="cast"></a>***Cast*** | Conversión que un modelo de Eloquent aplica a una columna al leerla y al guardarla: de JSON a array, de texto a fecha o a un enum de PHP. | [Laravel](https://laravel.com/docs/eloquent-mutators#attribute-casting) |
| <a id="certificado-on-demand"></a>**Certificado *on demand*** | Certificado que Caddy emite en el momento en que llega la primera petición para un dominio. | [Caddy](https://caddyserver.com/docs/automatic-https#on-demand-tls) |
| <a id="colima"></a>**Colima** | Entorno de contenedores para macOS y Linux que ejecuta Docker dentro de una máquina virtual ligera. | [Colima](https://github.com/abiosoft/colima) |
| <a id="contexto-de-docker"></a>**Contexto de Docker** | La configuración del cliente `docker` que dice a qué motor se conecta (Docker Desktop, OrbStack, Colima…). `docker context use` cambia de uno a otro. | [Docker](https://docs.docker.com/engine/manage-resources/contexts/) |
| <a id="conventional-commits"></a>**Conventional Commits** | Formato de mensajes de commit `tipo(ámbito): asunto`. | [conventionalcommits.org](https://www.conventionalcommits.org/es/v1.0.0/) |
| <a id="cuarentena"></a>**Cuarentena** | Marca que macOS pone a lo que se descarga de internet (el atributo `com.apple.quarantine`). Al abrir por primera vez algo en cuarentena, [Gatekeeper](#gatekeeper) lo revisa. | [Apple](https://support.apple.com/es-es/guide/security/sec5599b66df/web) |
| <a id="data-version"></a>**`data_version`** | Número que SQLite da a cada conexión con `PRAGMA data_version` y que cambia cuando otra conexión, de cualquier proceso, confirma una escritura en la base. Las escrituras de la propia conexión no lo cambian. | [SQLite](https://www.sqlite.org/pragma.html#pragma_data_version) |
| <a id="digest"></a>**Digest** | Identificador criptográfico de una imagen de Docker (`sha256:…`) que fija su contenido exacto. Una etiqueta de versión puede cambiar de imagen; un *digest*, no. | [Docker](https://docs.docker.com/reference/cli/docker/image/pull/#pull-an-image-by-digest-immutable-identifier) |
| <a id="dmg"></a>**DMG** | Imagen de disco de macOS. Se abre con doble clic y monta un volumen desde el que se arrastra la app a Aplicaciones. | [Wikipedia](https://es.wikipedia.org/wiki/Apple_Disk_Image) |
| <a id="dns-rebinding"></a>***DNS rebinding*** | Ataque en el que una web hace que su dominio resuelva a `127.0.0.1` para que el navegador hable con servicios del propio equipo como si fueran de esa web. | [Wikipedia](https://en.wikipedia.org/wiki/DNS_rebinding) |
| <a id="dto"></a>**DTO** | Objeto que solo transporta datos entre capas, sin lógica. | [Wikipedia](https://es.wikipedia.org/wiki/Objeto_de_transferencia_de_datos) |
| <a id="electron"></a>**Electron** | Tecnología que NativePHP usa para mostrar la app como aplicación de escritorio. | [electronjs.org](https://www.electronjs.org/docs/latest/) |
| <a id="elemento-de-inicio"></a>**Elemento de inicio** (*login item*) | Lo que el sistema abre solo cuando el usuario inicia sesión. En macOS se ve en Ajustes del Sistema → Ítems de inicio. Dockyard se abre así con un [LaunchAgent](#launchagent) propio. | [Apple](https://support.apple.com/es-es/guide/mac-help/mtusr003/mac) |
| <a id="escritura-atomica"></a>**Escritura atómica** | Escribir en un archivo temporal junto al destino y renombrarlo encima, para que nadie lea nunca un archivo a medias. | [Wikipedia](https://en.wikipedia.org/wiki/Atomicity_(database_systems)) |
| <a id="fachada"></a>**Fachada** | Clase que ofrece una entrada sencilla a un conjunto de clases. Aquí, `App\Dockyard\Dockyard`. No confundir con los *facades* de Laravel. | [Refactoring Guru](https://refactoring.guru/es/design-patterns/facade) |
| <a id="factory"></a>***Factory*** | Clase de Laravel que crea modelos con valores válidos por defecto para los tests; cada test cambia solo lo que le importa. | [Laravel](https://laravel.com/docs/eloquent-factories) |
| <a id="formula-de-homebrew"></a>**Fórmula de Homebrew** | Paquete que Homebrew sabe instalar desde el código o un binario: `colima`, `docker`, `mkcert`… `brew list --formula` dice cuáles hay instaladas. | [Homebrew](https://docs.brew.sh/Formula-Cookbook) |
| <a id="gatekeeper"></a>**Gatekeeper** | La parte de macOS que, antes de abrir una app descargada, comprueba que está firmada por un desarrollador identificado y [notarizada](#notarizacion) por Apple. Si no lo está, no la abre. | [Apple](https://support.apple.com/es-es/guide/security/sec5599b66df/web) |
| <a id="grupo-de-procesos"></a>**Grupo de procesos** | Conjunto de procesos que reciben juntos las señales del sistema. Las operaciones van en uno propio (`set -m`) para sobrevivir al cierre de la app. | [Wikipedia](https://en.wikipedia.org/wiki/Process_group) |
| <a id="homebrew"></a>**Homebrew** | Gestor de paquetes de macOS. Dockyard lo usa para instalar sus herramientas, cada una como una [fórmula](#formula-de-homebrew). | [brew.sh](https://brew.sh/es/) |
| <a id="indice-parcial"></a>**Índice parcial** | Índice de una base de datos que solo incluye las filas que cumplen una condición. Si es único, impide repetir un valor solo entre esas filas. | [SQLite](https://sqlite.org/partialindex.html) |
| <a id="launchagent"></a>**LaunchAgent** | Un archivo `.plist` en `~/Library/LaunchAgents` que dice a `launchd`, el gestor de procesos de macOS, qué lanzar en la sesión del usuario; con `RunAtLoad`, al iniciar sesión. `launchctl` lo activa y lo desactiva. | [Apple](https://developer.apple.com/library/archive/documentation/MacOSX/Conceptual/BPSystemStartup/Chapters/CreatingLaunchdJobs.html) |
| <a id="larastan"></a>**Larastan** | Extensión de PHPStan, el analizador estático de PHP, que conoce las clases y los facades de Laravel. Encuentra errores de tipos sin ejecutar el código. | [GitHub](https://github.com/larastan/larastan) |
| <a id="livewire"></a>**Livewire** | Framework de Laravel para interfaces reactivas escritas en PHP. | [livewire.laravel.com](https://livewire.laravel.com/docs) |
| <a id="llavero"></a>**Llavero** (*Keychain*) | El almacén de certificados y contraseñas de macOS. Dockyard añade la CA local al llavero de inicio de sesión del usuario, con confianza solo para TLS. | [Apple](https://support.apple.com/es-es/guide/keychain-access/welcome/mac) |
| <a id="loopback"></a>**Loopback** | La dirección que apunta al propio equipo: `127.0.0.1` en IPv4 y `::1` en IPv6. Todo `*.localhost` resuelve a ella. | [RFC 6761](https://www.rfc-editor.org/rfc/rfc6761#section-6.3) |
| <a id="migracion"></a>**Migración** | Archivo de Laravel que crea o cambia tablas de una base. Laravel apunta en la tabla `migrations` de esa base las que ya ejecutó. | [Laravel](https://laravel.com/docs/migrations) |
| <a id="mkcert"></a>**mkcert** | Herramienta que crea la CA local y emite certificados. Dockyard usa la del equipo, instalada con Homebrew, y con ella hace que Firefox confíe en la CA. | [mkcert](https://github.com/FiloSottile/mkcert) |
| <a id="nativephp"></a>**NativePHP** | Paquete que empaqueta una app Laravel como aplicación de escritorio. | [nativephp.com](https://nativephp.com/docs/desktop/2) |
| <a id="notarizacion"></a>**Notarización** | Revisión automática de Apple que una app firmada con un certificado «Developer ID Application» recibe antes de distribuirse fuera del App Store. Sin firma ni notarización, macOS dice en otro Mac que la app está dañada y no la abre, y no la deja actualizarse sola. | [Apple](https://developer.apple.com/documentation/security/notarizing-macos-software-before-distribution) |
| <a id="nss"></a>**NSS** | Almacén de certificados propio de Firefox, aparte del de macOS. mkcert confía en la CA también allí si está instalado `nss`. | [Mozilla](https://firefox-source-docs.mozilla.org/security/nss/index.html) |
| <a id="pcov"></a>**PCOV** | Extensión de PHP que mide qué líneas ejecuta cada test. La usan la cobertura y el análisis de impacto de Pest. | [GitHub](https://github.com/krakjoe/pcov) |
| <a id="perfil-de-compose"></a>**Perfil de Compose** | Etiqueta que permite que un servicio solo arranque cuando se pide ese perfil. | [Docker](https://docs.docker.com/compose/how-tos/profiles/) |
| <a id="pest"></a>**Pest** | Framework de tests para PHP construido sobre PHPUnit. | [pestphp.com](https://pestphp.com/docs) |
| <a id="phiki"></a>**Phiki** | Resaltador de sintaxis en PHP que usa las gramáticas de VS Code. | [phiki.dev](https://phiki.dev/) |
| <a id="pie"></a>**PIE** | El instalador oficial de extensiones de PHP, que sustituye a PECL. | [GitHub](https://github.com/php/pie) |
| <a id="playwright"></a>**Playwright** | Biblioteca para controlar un navegador desde código. Dockyard la usa con Chromium para capturar las miniaturas. | [playwright.dev](https://playwright.dev/docs/intro) |
| <a id="rosetta"></a>**Rosetta** | Capa de Apple que ejecuta en Apple silicon programas hechos para Intel. La máquina de Dockyard la usa, si macOS la tiene, con las imágenes que solo existen para Intel. | [Apple](https://support.apple.com/es-es/102527) |
| <a id="s3"></a>**S3** | La API de almacenamiento de archivos de Amazon, que otros servidores imitan. Los archivos se guardan en *buckets*. La implementa el complemento RustFS. | [AWS](https://docs.aws.amazon.com/es_es/AmazonS3/latest/userguide/Welcome.html) |
| <a id="sondeo-periodico"></a>**Sondeo periódico** (*polling*) | Volver a pedir los datos al servidor cada cierto tiempo. En Livewire, `wire:poll`. No confundir con la sonda. | [Livewire](https://livewire.laravel.com/docs/4.x/wire-poll) |
| <a id="scope"></a>***Scope*** | Consulta con nombre de un modelo de Eloquent, que se encadena como cualquier otra condición: `Project::query()->inFolder($path)`. Se declara con el atributo `#[Scope]`. | [Laravel](https://laravel.com/docs/eloquent#local-scopes) |
| <a id="tableplus"></a>**TablePlus** | Cliente gráfico de bases de datos. Es el [cliente de base de datos](#cliente-de-base-de-datos) de fábrica cuando no hay otro instalado. | [tableplus.com](https://tableplus.com/) |
| <a id="tia"></a>**TIA** (*Test Impact Analysis*) | Función de Pest que ejecuta solo los tests afectados por los archivos que cambiaron y reutiliza el resultado del resto. | [Pest](https://pestphp.com/docs/tia) |
| <a id="tld"></a>**TLD** | La última parte de un dominio. Dockyard usa siempre `localhost` (`shop.localhost`); no se puede cambiar. | [Wikipedia](https://es.wikipedia.org/wiki/Dominio_de_nivel_superior) |
| <a id="toast"></a>**Toast** | Aviso breve que aparece en una esquina de la ventana y se va solo. | [Wikipedia](https://en.wikipedia.org/wiki/Pop-up_notification) |
| <a id="transaccion-inmediata"></a>**Transacción inmediata** | Transacción de SQLite que pide el permiso de escritura al empezar (`BEGIN IMMEDIATE`), en lugar de con su primera escritura. Evita que dos transacciones que ya leyeron choquen al querer escribir. | [SQLite](https://www.sqlite.org/lang_transaction.html) |
| <a id="tty"></a>**TTY** (terminal) | Una terminal interactiva. Un comando sabe si su entrada y su salida son una terminal o una tubería, y cambia su comportamiento (colores, preguntas). | [Wikipedia](https://es.wikipedia.org/wiki/Tty_(Unix)) |
| <a id="umask"></a>**umask** | Máscara de permisos que el sistema quita a cada archivo que crea un proceso. | [Wikipedia](https://es.wikipedia.org/wiki/Umask) |
| <a id="value-object"></a>**Objeto de valor** | Objeto pequeño e inmutable que representa un valor con sus reglas (un puerto, una clave de operación). | [Martin Fowler](https://martinfowler.com/bliki/ValueObject.html) |
| <a id="vite"></a>**Vite** | Servidor de desarrollo y empaquetador de JS y CSS. `public/hot` indica a Laravel dónde está escuchando. | [vite.dev](https://vite.dev/guide/) |
| <a id="volumen"></a>**Volumen** | Almacenamiento con nombre que Docker guarda aparte de los contenedores, así que sobrevive a borrarlos. Ahí viven los datos de las bases y de los complementos. | [Docker](https://docs.docker.com/engine/storage/volumes/) |
| <a id="wal"></a>**WAL** | Modo de SQLite que permite leer mientras otro proceso escribe. | [SQLite](https://www.sqlite.org/wal.html) |
| <a id="wcag"></a>**WCAG** | Pautas de accesibilidad para contenido web. El objetivo aquí es el nivel AA. | [W3C](https://www.w3.org/WAI/standards-guidelines/wcag/es) |
