# Interfaz

Cómo está hecha la interfaz por dentro: qué páginas y componentes [Livewire](../glosario.md#livewire) hay, cómo se enteran de los cambios, cómo hablan con el sistema y quién puede abrirlas. Sirve a quien añade una pantalla o una acción, o investiga por qué una ventana no se actualiza.

Cómo se ve y se comporta cada pieza (colores, componentes, patrones, accesibilidad) está en el [Design System](../diseno/README.md); aquí solo se explica el código.

Lo que ve y puede cambiar quien usa la app está en el manual: [manual de uso](../manual/README.md).

## Piezas

Livewire 4 con componentes de clase en [app/Livewire](../../app/Livewire), Tailwind v4 y la biblioteca propia de componentes `<dock:…>` (por dentro, `<x-dock::…>`), sin Flux ni otra biblioteca de terceros. Cada página es un componente con su ruta en [routes/web.php](../../routes/web.php) y su vista en `resources/views/livewire`:

| Ruta | Componente | Qué muestra |
|---|---|---|
| `/` (`projects.index`) | `Projects\Index` | La lista de [proyectos](../glosario.md#proyecto): una tarjeta por proyecto y por cada uno que se está agregando, con buscador (`?q=`) y filtro por estado (`?filter=`; uno desconocido muestra todos). El alta es un componente aparte (ver abajo). |
| `/projects/{slug}` (`projects.show`) | `Projects\Show` | El detalle de un proyecto: cabecera, avisos de la última operación y pestañas (la activa va en la dirección, `?tab=`): General, Compose, Logs de los contenedores, Actividad y [Caddy](../glosario.md#caddy). Cada pestaña es un componente aparte (ver abajo). |
| `/addons` (`addons.index`) | `Addons\Index` | Los [complementos](../glosario.md#complemento): una tarjeta por complemento y por cada uno que se está agregando, o el catálogo si no hay ninguno. El alta, el panel lateral de cada uno (`?addon=`, `?panel=`) y abrirlo en el cliente de base de datos son componentes aparte (ver abajo). |
| `/settings` (`settings`) | `Settings` | Ajustes: el entorno, las preferencias, la apariencia y el mantenimiento. La página no guarda estado ni sondea; cada parte, salvo la apariencia, es un componente aparte (ver abajo). |
| `/menubar` (`menubar`) | `MenuBar\Panel` | El panel que se abre desde el icono de la barra de menús. |
| `/recovery` (`registry.recovery`) | `RegistryRecovery` | La pantalla para recuperar una base del registro que no se puede leer: restaurar una copia o empezar de cero (ver [persistencia.md](persistencia.md#una-base-que-no-se-puede-leer)). Va sin barra lateral. |
| `/gallery` (`gallery`) | `Gallery` | Todos los componentes `<dock:…>` en todos sus estados. Solo existe en local y en los tests. |
| `/thumbnails/{slug}` | `ThumbnailController` | La [miniatura](../glosario.md#miniatura) de un proyecto (ver [miniaturas.md](miniaturas.md#mostrar-la-miniatura)). |

Dentro de las páginas hay más componentes:

- **Las pestañas del detalle de un proyecto**: `Projects\Show\Overview` (General), `Show\Services` (Servicios: cómo enruta Dockyard cada servicio y de dónde sale, con un diálogo para cambiarlo sin tocar el compose), `Show\Compose`, `Show\Activity` y `Show\Caddy`, más `ContainerLogs` en Logs. Heredan de `Projects\Show\Tab`, que lleva el slug bloqueado, lee el proyecto una vez por petición y sondea por su cuenta. La página monta solo la pestaña a la vista; las demás muestran un `skeleton` hasta que se eligen y llega su componente. La página les pasa `busy` (`#[Reactive]`): si el proyecto tiene una operación en curso, las acciones que lanzarían otra desaparecen en cualquier pestaña. Una pestaña que lanza una operación manda `project-operation-started` y la cabecera la muestra al momento. El formulario de General se vuelve a montar cuando cambia lo que edita (nombre, servicio web o puerto), también desde otra ventana o el CLI. «Cambiar dominio…» es de la página: General abre su diálogo con `$parent.openRename()`. Quitar el proyecto es de General y cancelar la operación, de Actividad. Los botones de cada servicio, en la tabla de contenedores, también son de General: el nombre del servicio llega del navegador, así que solo lanza la operación si ese servicio tiene fila en la tabla.
- **El alta de proyectos**: `Projects\Create`, el diálogo que se abre con el evento `add-project`: elegir carpeta, previsualizar lo que se detecta y registrar. Si la carpeta no tiene compose, se genera al registrar; si tiene uno propio, se avisa y se pide confirmación. Todo lo que decide (el slug, si la carpeta ya está registrada, si el nombre choca con otro) lo calcula de nuevo en el servidor a partir de la carpeta y el nombre, con `Dockyard::preview()`; la vista previa no viaja al navegador ni vuelve de él. La carpeta tiene que ser una ruta absoluta (una relativa se leería desde la carpeta de la app) y el nombre, de 255 caracteres como máximo. Al lanzar el registro manda `project-changed` y la lista muestra al momento la tarjeta provisional.
- **Las piezas de Complementos**: `Addons\Create`, el diálogo de alta, que se abre con el evento `add-addon` (con el tipo elegido en el catálogo); `Addons\Manage`, el panel lateral, que la página monta solo para el complemento de `?addon=` y quita cuando se cierra (`addon-panel-closed`); y `Addons\OpenInClient`, que pide confirmación y abre la conexión en el cliente de base de datos elegido en Ajustes desde la tarjeta o desde el panel (evento `open-in-client`), con diálogos nativos dentro de la app. El evento lleva la clave del complemento y, si hace falta, el nombre de una base de datos o `administrator: true`, nunca credenciales: el componente las busca en el registro al preguntar y otra vez al abrir, y un nombre que no está en él no abre nada. El panel lleva la cabecera (estado, ciclo de vida, el cliente de base de datos, consola, eliminar), la confirmación de cancelar la operación y la sección Registro; sus secciones Conexión, Bases de datos (solo en MySQL, MariaDB y PostgreSQL) y Ajustes son `Manage\Connection`, `Manage\Databases` y `Manage\Settings`, que heredan de `Addons\Manage\Section` (la clave bloqueada, `busy` reactivo) y se montan solo a la vista, como las pestañas del detalle. Quien cambia un complemento o lanza una operación sobre él manda `addon-changed`, y la página y el panel lo muestran al momento. Conexión no sondea: nada de lo que muestra cambia con el panel abierto salvo desde Ajustes, y se vuelve a montar al elegirla. Bases de datos la reutiliza en un diálogo para la conexión de cada base (`database`, bloqueado). Las contraseñas solo están en el HTML que pinta la vista, nunca en una propiedad pública ni en el *snapshot*.

- **`RouterStatus`**, en la barra lateral de todas las páginas: si Docker responde, si el router corre y un botón para iniciarlo o detenerlo.
- **La insignia del sitio**, en la cabecera del detalle: si el sitio responde, según la última [sonda](../glosario.md#sonda) que publicó el supervisor (ver [miniaturas.md](miniaturas.md#en-la-vista-del-proyecto)). No es un componente: la pinta `Projects\Show` con [`App\View\SiteBadge`](../../app/View/SiteBadge.php), sin pedir el sitio.
- **Las partes de Ajustes**: `Settings\Environment`, las comprobaciones del entorno (Docker, [router](../glosario.md#router), CA, DNS, directorio de datos y CLI) con las acciones de cada una; `Settings\ContainerRuntime`, el [entorno de contenedores](../glosario.md#entorno-de-contenedores) y, en modo administrado, la máquina de Dockyard con sus recursos, «Iniciar», «Reiniciar» y «Detener» (que confirma); `Settings\Preferences`, el formulario, que no sondea, así que nada lo vuelve a pintar mientras se escribe; y `Settings\Maintenance`, «Detener todo» con su confirmación. La apariencia se guarda en el navegador y la pinta la propia página. Si guardar las preferencias lanza una operación (cambian los puertos o la exposición en la red), `Preferences` manda `router-operation-started` y Entorno la muestra al momento en la fila del router.
- **`ContainerLogs`**, en la pestaña de logs de un proyecto y en el panel de un complemento: los últimos logs de sus contenedores. `docker compose logs` puede tardar hasta 30 segundos, así que es `#[Lazy]` (carga cuando se muestra su pestaña) e `#[Isolate]`: la página y sus sondeos nunca lo esperan. Si no puede leerlos, «Reintentar» (`follow()`) vuelve a leerlos.

Cada componente lleva un PHPDoc que dice qué muestra y de qué se encarga, y sus acciones que no son obvias, el suyo.

### Reglas de un componente

Lo que hay que mantener al añadir una pantalla o una acción:

- **Una responsabilidad por componente.** Una página grande se reparte en piezas que se montan solo a la vista, sobre una base común cuando comparten algo (`Projects\Show\Tab`, `Addons\Manage\Section`). El tamaño no es la regla: lo es que cualquiera lo pueda retomar.
- **Las vistas no deciden nada.** Reciben los datos ya preparados (etiquetas, tonos, qué botones van) y, fuera de la biblioteca `dock`, no llevan `@php`, `match`, ternarios anidados en atributos ni `{!! !!}` (`tests/Feature/ViewsTest.php` lo comprueba). Una frase con código dentro la arma el componente con `App\View\InlineCode`, que escapa cada valor, y los botones que dependen del estado llegan como `App\View\ActionButton`. Lo que se repite es un componente `<dock:…>` (por ejemplo `lifecycle-buttons`, `operation-failure` y `docker-callout`), definido antes en el [Design System](../diseno/componentes.md).
- **Nada que vuelva del navegador decide.** Las propiedades públicas que identifican algo (`slug`, `addon`) llevan `#[Locked]`; las entradas del usuario se validan en el componente antes de llegar al dominio, y lo que se calcula a partir de ellas (la vista previa del alta, por ejemplo) se calcula de nuevo en cada petición en lugar de guardarse en el componente. Un valor desconocido en la dirección (`?tab=`, `?panel=`, `?filter=`) cae en el de por defecto.
- **El Alpine que no es trivial va en `resources/js/dock`**, como `Alpine.data()` con nombre (`dockCopy`, `dockCode`, `dockTabGroup`…); en la vista solo quedan estados de una línea, como mostrar una contraseña.

Con la base del registro ilegible, el middleware `EnsureRegistryIsReadable` lleva cualquier otra página a `/recovery`, y el panel de la barra de menús lo dice en una línea.

**Toda la lógica pasa por la [fachada](../glosario.md#fachada).** Los componentes leen y actúan a través de `App\Dockyard\Dockyard`, sin tocar sus colaboradores. Fuera de ella solo usan `Operations` y `Host` (abrir una URL o Finder); el editor, la terminal, el cliente de base de datos, la CA, los certificados, el entorno de contenedores y abrir al iniciar sesión pasan por la fachada. Las acciones lentas se lanzan como [operaciones](../glosario.md#operacion) (ver [operaciones.md](operaciones.md)).

### Layouts y componentes `<dock:…>`

- `layouts/app.blade.php`: `<dock:app-shell>` con la barra lateral plegable (Proyectos, Complementos, Ajustes y `RouterStatus`), la región de avisos y `OperationOutcomes`, que muestra el resultado de cada operación lanzada desde la ventana. Este va dentro de `@persist`: sigue en pie al cambiar de página. Los enlaces usan `wire:navigate`: cambiar de página no recarga la ventana, y el foco va al `h1` de la vista nueva.
- `layouts/menubar.blade.php`: el del panel de la barra de menús. Dentro de la app su fondo es transparente, para que se vea el efecto de los menús de macOS (`vibrancy('menu')`, que fija `NativeAppServiceProvider`); en un navegador, sólido.
- Los componentes anónimos están en `resources/views/dock` y los de clase en `App\View\Components\Dock`; `DockServiceProvider` los registra y traduce `<dock:x>` a `<x-dock::x>`. Su API, en [componentes.md](../diseno/componentes.md).
- Los colores salen solo de los [tokens](../glosario.md#token-de-diseno) de `resources/css/tokens.css`.

## Cuándo se actualiza

Una ventana muestra estado que cambia fuera de ella: otras ventanas, el CLI, las operaciones y el propio Docker. Hay tres mecanismos, del más rápido al de respaldo.

### Por aviso del supervisor

Todo componente que usa el *trait* `InteractsWithDesktop` escucha `native:App\Events\StateChanged` (`refreshState()`, vacío) y vuelve a renderizar cuando llega. El [supervisor](../glosario.md#supervisor) lo difunde a todas las ventanas en menos de un segundo después de un cambio (ver [ciclo-de-vida.md](ciclo-de-vida.md#sincronización-de-las-ventanas)).

Varios componentes hacen algo más en cada petición, venga del aviso, del sondeo o de una acción (`hydrate()`):

- `Projects\Show` vuelve a la lista si el proyecto ya no está registrado (se quitó desde otra ventana o desde el CLI), y sus pestañas dejan de pintarse (`Projects\Show\Tab`).
- `Projects\Show` lleva al slug nuevo cuando termina «Cambiar dominio» (ver [operaciones.md](operaciones.md#cómo-lo-ve-la-interfaz)).
- `Addons\Manage` cierra el panel si el complemento ya no existe, y sus secciones (`Addons\Manage\Section`) dejan de pintarse.
- `Projects\Index` quita de la selección los proyectos que ya no están a la vista (paró, se quitó o Docker dejó de responder).
- `Settings\Environment`, `Settings\ContainerRuntime` y `Settings\LeftoverVolumes` vuelven a comprobar lo que muestran cuando Docker empieza o deja de responder, o cuando terminó una operación que lo cambia.
- `LaunchLayer` sigue el estado del arranque, y `Onboarding\Assistant` se pone al día con las operaciones que terminaron desde la última petición.
- `OperationOutcomes` avisa de las operaciones que terminaron desde la última petición.

El aviso solo existe dentro de la app: en un navegador no llega nada.

### Por sondeo periódico

De respaldo, cada componente se vuelve a renderizar con `wire:poll` ([sondeo periódico](../glosario.md#sondeo-periodico)). Dentro de la app, los avisos del supervisor traen cada cambio, así que el sondeo solo cubre uno que se pierda: cada 30 segundos. La excepción es el log de una operación en curso, porque el supervisor no vigila los logs: mientras se ve, la pantalla sondea a su ritmo de trabajo. En un navegador no llega ningún aviso y el sondeo es todo lo que hay. Lo decide `InteractsWithDesktop::pollInterval()`.

| Componente | En la app | En la app, con el log de una operación en curso a la vista | En un navegador: normal / con trabajo en curso |
|---|---|---|---|
| `Projects\Index` | 30 s | 2 s (el registro de un proyecto que se está agregando) | 8 s / 2 s |
| `Projects\Show` y sus pestañas General, Servicios, Compose y Caddy | 30 s | — | 6 s / 1,5 s |
| `Projects\Show\Activity` | 30 s | 1,5 s | 6 s / 1,5 s |
| `Addons\Index` | 30 s | 2 s (el registro de uno que se está agregando) | 8 s / 2 s |
| `Addons\Manage` y sus secciones Bases de datos y Ajustes | 30 s | 2 s (el panel, en su sección Registro) | 8 s / 2 s |
| `Settings\Environment` y `Settings\Maintenance` | 30 s | — | 15 s / 2 s |
| `MenuBar\Panel` | 30 s | — | 10 s / 2 s (también mientras sale) |
| `RouterStatus` | 30 s | — | 5 s |
| `ContainerLogs` (los logs de un proyecto, de un complemento o del router) | 2 s mientras se ve y no está en pausa (`wire:poll.visible`) | — | igual |

`ContainerLogs` no cambia dentro de la app: los logs de los contenedores no están en la huella del supervisor. Cada sondeo lee de nuevo las últimas líneas (`ContainerLogs::LINES`; cuántas, en el [manual](../manual/proyectos.md#la-vista-del-proyecto)) con `docker compose logs --tail` (o `docker logs --tail` para el router), un proceso que termina solo. Compose lee todos los contenedores a la vez y escribe lo que le llega primero, así que cada lectura los pone en otro orden: `ComposeLogs::inTimeOrder()` ordena las líneas por su hora (los errores de Compose, que no la llevan, quedan al final) y alinea la barra tras el nombre de contenedor más largo, porque Compose rellena cada línea distinto, para que el log no salte entre contenedores en cada sondeo; no hay `logs -f` que pueda quedar colgado al cambiar de pestaña o cerrar la ventana. En pausa (el usuario se desplazó hacia arriba en el `live-log`), el sondeo no vuelve a leer ni a renderizar. Se carga perezoso (`#[Lazy]`) y aislado (`#[Isolate]`), para no retrasar la pestaña ni sumarse a las peticiones de otros componentes.

`wire:poll` se queda con el intervalo con el que empezó: si el atributo cambia, el intervalo anterior sigue en marcha junto al nuevo, así que una pantalla que pasa de 8 a 2 segundos ya no vuelve a 8. Tampoco basta un `wire:key` en el elemento raíz del componente. Por eso quien cambia de ritmo sondea desde un elemento propio, oculto, con un `wire:key` por intervalo: al cambiar, Livewire lo crea de nuevo y el intervalo anterior desaparece con él. Se comprobó en un navegador, con el plugin de navegador de Pest. `RouterStatus` sondea desde su raíz: su intervalo solo depende de si es la app, que no cambia.

### Al enfocar el panel

El panel de la barra de menús se vuelve a renderizar cada vez que su ventana recibe el foco (`x-on:focus.window="$wire.$refresh()"`), es decir, cada vez que se abre.

### Cuánto cuesta un render

Cada render lee los archivos que necesita. Con varias ventanas abiertas y el sondeo, eso suma, y más si cada render preguntara a Docker: un `docker version` y un `docker ps` por pantalla, que con Docker colgado dejarían la ventana esperando hasta el límite de PHP (un error 500 a los 30 segundos).

Por eso las ventanas no preguntan a Docker: si responde y qué corre salen de `state/_docker.json`, que publica el supervisor (ver [ciclo-de-vida.md](ciclo-de-vida.md#el-estado-de-docker)). Si el archivo está caducado (la app cerrada, el supervisor muerto), un solo `docker ps` responde las dos cosas durante la petición.

`tests/Feature/Livewire/RenderCostTest.php` mide lo que hace un sondeo de cada pantalla (`refreshState`, como una petición nueva) con dos proyectos (uno con HTTPS y una operación terminada), dos complementos, la CA y `config.json`, y Docker con el router, un proyecto y un complemento en marcha, publicado por el supervisor. Medida actual:

| Pantalla | Procesos | Archivos abiertos | Consultas a la base | Comprobaciones del sistema | Peticiones HTTP |
|---|---|---|---|---|---|
| Proyectos | 0 | 4 | 3 | 0 | 0 |
| Detalle de un proyecto: la cabecera | 0 | 7 | 4 | 0 | 0 |
| Detalle: pestaña General | 0 | 5 | 4 | 0 | 0 |
| Detalle: pestaña Servicios | 0 | 4 | 7 | 0 | 0 |
| Detalle: pestaña Compose | 0 | 3 | 3 | 0 | 0 |
| Detalle: pestaña Actividad | 0 | 2 | 1 | 0 | 0 |
| Detalle: pestaña Caddy | 0 | 3 | 1 | 0 | 0 |
| Complementos | 0 | 3 | 1 | 0 | 0 |
| Panel de un complemento: la cabecera y Registro | 0 | 2 | 1 | 0 | 0 |
| Panel: sección Conexión | 0 | 0 | 1 | 0 | 0 |
| Panel: sección Bases de datos | 0 | 2 | 2 | 0 | 0 |
| Panel: sección Ajustes | 0 | 2 | 1 | 0 | 0 |
| Ajustes: Entorno | 0 | 2 | 0 | 0 | 0 |
| Ajustes: Entorno de contenedores | 0 | 1 | 0 | 0 | 0 |
| Ajustes: Mantenimiento | 0 | 2 | 0 | 0 | 0 |
| Ajustes: Volúmenes sin dueño | 0 | 2 | 0 | 0 | 0 |
| Panel de la barra de menús | 0 | 4 | 5 | 0 | 0 |
| Estado del router (barra lateral) | 0 | 2 | 0 | 0 | 0 |
| Capa de arranque, tras un arranque que salió bien | 0 | 1 | 0 | 0 | 0 |

- **El estado de un proyecto** cuesta una consulta en cada pantalla que lo muestra: los servicios que el usuario detuvo a mano. Las listas la hacen una vez para todos los proyectos.
- **Archivos abiertos:** leer el estado de Docker abre dos (`_docker.lock` para saber si vale y `_docker.json`), en lugar de lanzar dos procesos. Cada apertura de un archivo del home o de un proyecto, también la segunda del mismo archivo; `config.json` se abre una vez por petición, porque `Settings` guarda lo que leyó mientras el archivo no cambie. No cuenta los listados con `glob()` ni la base SQLite.
- **Comprobaciones del sistema:** las llamadas a `Host` que en la app consultan el DNS, abren un socket o leen archivos del sistema; en los tests están simuladas.
- **Consultas a la base:** el test sondea un minuto después de registrar los proyectos, como en la app. En el mismo segundo, `ProjectDetector::changedSince()` daría los archivos por cambiados y volvería a detectar el stack, con dos `update` de más.
- **Entorno, en Ajustes,** comprueba el entorno (Docker, la confianza en la CA, el DNS, el comando `dockyard` y dónde está el home) al entrar, al pulsar «Volver a comprobar» y cuando cambia algo de lo que depende: Docker empieza o deja de responder, o termina una operación de la CA o del comando. Lo que encontró se guarda en el componente (`$environment`, bloqueado); un sondeo solo lo vuelve a pintar. Si Docker no respondió al comprobar, no le pregunta por el router: la fila «Router (Caddy)» queda en «Falta» y sin botones. Entorno de contenedores pregunta a Colima por la máquina al entrar, al pulsar «Volver a comprobar» y cuando termina una operación de la máquina, igual que Entorno; un sondeo solo lee `config.json` (el modo): los recursos y las carpetas se guardan en el componente con lo demás que encontró. Mantenimiento lee el estado de Docker para saber si «Detener todo» se puede pulsar; las dos partes suman 4 archivos por aviso, y Preferencias no sondea. Volúmenes sin dueño pregunta a Docker por los volúmenes al entrar, al pulsar «Volver a comprobar», cuando termina un borrado y cuando Docker empieza o deja de responder; lo que encontró se guarda en el componente (`$volumes`, bloqueado), y un sondeo solo lee el estado de Docker y el de la operación `volumes`.
- **El detalle** suma la cabecera y la pestaña a la vista: con General, 13 archivos y 8 consultas por aviso. La cabecera lee además la comprobación de los sitios (`_sites.json`, y otra vez `_docker.lock` para saber si vale). Cada lectura del compose lee además los ajustes de los servicios (`project_services`), para aplicar lo que eligió el usuario: una consulta más por componente. Con el CLI de Docker, en lugar de leer el compose se calcula la huella de sus archivos y del `.env` y se usa el [modelo resuelto](../glosario.md#modelo-resuelto) guardado: los mismos archivos, sin procesos mientras no cambian. Cada pestaña es un componente que solo se monta a la vista; la cabecera y la pestaña leen el proyecto cada una por su cuenta.
- **Complementos** hace una sola consulta: el alta es un componente aparte. El alta y el diálogo del cliente de base de datos no leen nada mientras están cerrados; la página y el panel leen qué cliente se eligió al montarse, no en cada sondeo. Con el panel abierto se suman el panel y su sección a la vista: con Conexión, 5 archivos y 3 consultas por aviso.
- **Proyectos** tiene el alta en un componente aparte, que no lee nada mientras está cerrado.
- **La capa de arranque** está en el layout de la ventana y sondea cada 5 segundos en todas las páginas. Lo normal es que solo lea el estado de `launch`; solo mientras ese arranque prepara Docker, o si falló, lee además el estado de Docker para decidir si cubre la ventana (ver [ciclo-de-vida.md](ciclo-de-vida.md#la-capa-de-arranque)).
- Una pantalla que se ve dentro de otra suma su coste: Proyectos, el detalle, Complementos y Ajustes llevan el estado del router en la barra lateral y la capa de arranque.

El test compara cada sondeo con esta tabla y comprueba aparte que, con el estado caducado, Proyectos lanza solo `docker ps`: un cambio que mueva una cifra la actualiza en los dos sitios.

Lo que la tabla no mide se midió el 2026-12-06, con una copia de un home real (un proyecto, el router en marcha y las miniaturas desactivadas) y `DOCKYARD_DOCKER_BINARY` apuntando a un `docker` falso que anota cada llamada:

| Medida | Resultado |
|---|---|
| CPU del supervisor en reposo, 5 minutos con Docker en marcha (sin contar sus hijos) | 0,81 s (0,27 %) |
| Cargar Proyectos, el detalle, Complementos y la barra de menús con Docker detenido | 0,02 a 0,10 s, con el aviso y sin procesos (hasta 0,15 s y un `docker ps` con el estado caducado) |
| Lo mismo con Docker colgado | 0,02 a 0,3 s, con el aviso y sin procesos |
| Entrar en Ajustes, Docker detenido / colgado | 0,06 s / 0,06 s |

- **CPU:** una sola medida, con `ps` al principio y al final. La huella no vuelve a leer los archivos que no cambiaron: con 10 proyectos, cada comprobación no lee ninguno y tarda 0,40 ms.
- **Pantallas:** la medida es el tiempo de la petición con `curl`, contra `php -S` como sirve NativePHP las ventanas y con el supervisor publicando.
- **Ajustes** es la única pantalla que pregunta a Docker (al entrar y al volver a comprobar), y no lo hace si el estado dice que Docker no responde.

## Avisos y errores

`InteractsWithDesktop` da a cada componente:

- **`notify($texto, $variante)`**: muestra un aviso (*[toast](../glosario.md#toast)*) en la ventana. Despacha el evento `dock-toast` ([`App\View\Toast`](../../app/View/Toast.php)) que recoge la región `<dock:toast />` del layout. Variantes: `success`, `warning`, `danger` e `info`. Los de `danger` se quedan hasta que se cierran; los demás se van a los 5 segundos.
- **`attempt($callback, $éxito)`**: ejecuta una acción y convierte los errores en un aviso `danger` en lugar de una página de error. El texto sale de [`App\View\Failure`](../../app/View/Failure.php): un compose inválido muestra sus errores; un `DockyardException`, su resumen en el idioma de la interfaz sin la salida del comando, con qué hacer si se reconoce la causa (`notice()`, ver [traducciones](../guias/traducciones.md#mensajes-del-dominio)); cualquier otro error, una frase que remite al registro de la app, nunca su propio mensaje. Lo que el aviso deja fuera (el error inesperado, la salida del comando) se escribe en el log de Laravel. Con `app.debug` activo, un error inesperado se lanza tal cual, para ver su traza. Los [avisos](operaciones.md#avisos) que dejó el dominio salen cada uno en un toast `warning`, en lugar del de éxito: la acción se hizo, pero no todo surtió efecto.
- **`operate($clave, $etiqueta, $comando)`**: lanza una operación y muestra un aviso `info` con la etiqueta; al terminar, `OperationOutcomes` muestra su resultado (ver [operaciones.md](operaciones.md#al-terminar)). Si no lanza nada porque ya estaba en curso, no avisa; devuelve si la lanzó.
- **`toast($toast)`**: muestra un `App\View\Toast` ya armado, como el resultado de una operación.

Una acción que falla fuera de `attempt()` tampoco abre el diálogo de error de Livewire: [`App\Livewire\ActionFailures`](../../app/Livewire/ActionFailures.php) escucha el evento `exception` de Livewire, muestra el mismo aviso `danger` que `attempt()` y deja que el componente se pinte como siempre. Solo cubre las acciones que lanzó el usuario: un sondeo, una carga diferida o una vista que falla siguen hasta la respuesta de la petición. Los errores de validación y los HTTP conservan su manejo, y con `app.debug` activo un error inesperado se lanza tal cual.

El fallo de una operación nunca muestra la salida del comando: el aviso dice qué pasó y lleva «Ver registro». En Ajustes y en las tarjetas provisionales de Proyectos y Complementos, [`ShowsOperationLogs`](../../app/Livewire/Concerns/ShowsOperationLogs.php) abre ese registro en un diálogo, con la carpeta personal como `~`; cada componente lista las operaciones que muestra y cualquier otra clave se ignora.

La petición que aun así falla (una vista, un sondeo, una carga diferida) no responde con la página de error de Laravel: [`App\Http\FailureRenderer`](../../app/Http/FailureRenderer.php), registrado en `bootstrap/app.php`, responde a las peticiones de Livewire (cabecera `X-Livewire`) con un JSON `{"message": …}` con el texto de `Failure` y estado 500. Los errores HTTP conservan su respuesta, y con `app.debug` activo queda la página con la traza.

En la ventana, [`resources/js/dock/requests.js`](../../resources/js/dock/requests.js) intercepta las peticiones de Livewire (`Livewire.interceptRequest`) y nunca deja abrir su diálogo de error: el `message` del JSON sale en un toast `danger`; otra respuesta fallida, una frase fija; un 404 recarga la página para mostrar la pantalla de error; si no hay respuesta, un toast `info`, «Esperando a que Dockyard responda…», que pasa a `danger`, «Dockyard no responde», si a los 5 segundos sigue sin haberla, y que se cierra en cuanto Dockyard contesta. La espera es por ⌘Q: el servidor de la app termina un instante antes que la ventana, y cerrar no es un error. Un 419 no recarga: aquí casi siempre es un error, no una sesión caducada. Cada toast lleva una clave, así que un sondeo que sigue fallando avisa una sola vez. Con `app.debug` activo (`data-dock-debug` en la región de toasts) queda el diálogo con la traza.

`ContainerLogs`, que sondea por su cuenta, muestra su propio fallo en su sitio, sin pasar por la petición: captura el error al leer y enseña un `callout` `danger` «No se pudieron leer los logs» con «Reintentar» y sin `wire:poll`. El error va al registro de la app y, con `app.debug` activo, se lanza tal cual. La insignia del sitio no tiene fallo propio: si la comprobación misma falla, el supervisor lo publica y la insignia dice «No se pudo verificar el sitio» (`neutral`).

El panel de la barra de menús no tiene región de toasts (mide menos que uno): [`menubar.notice`](../../resources/views/dock/menubar/notice.blade.php), que pone `menubar-shell` fuera de su `role="menu"`, muestra los toasts `danger` y `warning` que se envían en el panel, uno a la vez, hasta cerrarlo o hasta que el panel pierde el foco. Lleva las frases de `requests.js`, así que una petición que falla en el panel también acaba ahí; la espera, que es `info`, no se muestra en él.

Una página que no se puede mostrar enseña la [pantalla de error](../diseno/patrones.md#pantalla-de-error) de `resources/views/errors/`: `404`, `403`, `4xx` y `5xx`, sobre `errors/page`; `4xx` y `5xx` muestran lo mismo, `errors/unexpected`. Laravel busca primero la vista del código exacto y tiene las suyas para 401, 402, 419, 429, 500 y 503, así que esos códigos tienen un archivo propio que incluye `4xx` o `5xx`. Son estáticas, con enlaces normales y sin `wire:*`, porque Livewire puede ser lo que falló.

## Hablar con el sistema

Las acciones que salen de la ventana (abrir el navegador, Finder, el editor, una terminal, el selector de carpetas) usan los *facades* de [NativePHP](../glosario.md#nativephp) (`Shell`, `Dialog`) dentro de la app, y `Host` fuera de ella. `runningInNativeApp()` lo decide con `nativephp-internal.running`. Fuera de la app, el selector de carpetas no existe: el alta pide escribir la ruta.

**Abrir direcciones**, para que ni una página ni un proyecto hagan que la app abra lo que quieran:

- Las acciones públicas reciben un [slug](../glosario.md#slug) o un id (`openSite($slug)`, `openAddonConsole($id)`) y la dirección se arma en el servidor. El navegador nunca manda una dirección.
- `openUrl()` es protegido y solo abre `http` o `https` de `localhost` o `*.localhost` (`LocalDomain::isUrl()`).
- `openWebsite()` solo abre direcciones `https` fijas del código (la descarga del cliente de base de datos).
- El editor, la terminal y el cliente de base de datos son de una lista cerrada (`Editor`, `Terminal` y `DatabaseClient`, en `App\Dockyard\Host`); un valor fuera de ella cuenta como no elegido, y entonces vale la primera app instalada de la lista.
- Los argumentos de `wire:click` van con `{{ Js::from(…) }}` en los componentes `<dock:…>` y con `@js(…)` en HTML normal, nunca interpolados a mano dentro de una expresión JavaScript.

**Rutas.** Todo lo que se muestra pasa por `App\View\PathMask::mask()`, que cambia la carpeta del usuario por `~`: rutas, código de los visores, mensajes de operaciones y avisos. Los valores con los que se actúa (Finder, editor, formularios) y el botón de copiar conservan la ruta real.

## El panel de la barra de menús

`MenuBar\Panel` es una página más, en una ventana pequeña que abre el icono de la barra de menús (ver [ciclo-de-vida.md](ciclo-de-vida.md#arranque)):

- Muestra el router, los proyectos y los complementos con un botón para iniciar o detener cada uno, «Detener todo» y «Salir».
- «Detener todo» se confirma con el diálogo del sistema ([`Desktop\ConfirmDialog`](../../app/Desktop/ConfirmDialog.php)), con la misma pregunta y descripción que el modal de Ajustes (las de `Dockyard::teardownConfirmation()`): el panel es un menú y no aloja modales.
- Su ventana sigue el alto del contenido: el componente `<dock:menubar-shell>` mide el panel y llama a `fit($alto)`, que la ajusta con `MenuBar::resize()` entre 120 y 640 píxeles de alto y 300 de ancho.
- Abrir un proyecto, un complemento o una sección abre (o enfoca) la ventana principal en esa página y esconde el panel.

## Apariencia

Claro, oscuro o según el sistema. [`App\View\Appearance`](../../app/View/Appearance.php) guarda la elección en el almacenamiento local del navegador (`dockyard.appearance`), que comparten todas las ventanas de la app. `@dockAppearance`, en la cabecera de cada layout, pone la clase `.dark` antes de pintar, así que no hay parpadeo al abrir una ventana. `app.css` ata a esa clase la variante `dark:` de Tailwind (`@custom-variant dark`), en lugar de la preferencia del sistema.

## Solo las ventanas de la app

El panel controla Docker y enseña credenciales, así que solo responde a las ventanas de la app. `bootstrap/app.php` pone [`RequireNativeProtection`](../../app/Http/Middleware/RequireNativeProtection.php) delante de todas las rutas:

- **Sin NativePHP** (`artisan serve`, un servidor PHP cualquiera) responde 403 a todo. También responde 403 cuando NativePHP corre pero no hay secreto del arranque, sea lo que sea lo que decida el middleware de NativePHP.
- **Con NativePHP** ejecuta `PreventRegularBrowserAccess` de NativePHP, que pide la cookie `_php_native` con el secreto del arranque que [Electron](../glosario.md#electron) da a sus ventanas. NativePHP 2.5 intenta registrar ese middleware él mismo, pero lo añade a un kernel que no atiende peticiones; por eso lo llama este middleware.
- **En desarrollo**, con `DOCKYARD_BROWSER_PANEL=true` y `APP_ENV=local`, `native:run` escribe en el log un enlace con un token que cambia en cada arranque ([`App\Desktop\BrowserPanel`](../../app/Desktop/BrowserPanel.php)). Abrirlo en un navegador cambia el token por una cookie y deja usar el [panel](../glosario.md#panel) ahí. La app empaquetada nunca lo permite: el bundle no lleva las claves `DOCKYARD_*` del `.env` y corre en producción.

En un navegador no llegan los avisos del supervisor ni funcionan los diálogos nativos: el panel se actualiza solo por sondeo.

En los tests, `Tests\TestCase` desactiva el middleware (los tests no corren bajo NativePHP); `withNativeProtection()` lo vuelve a activar.
