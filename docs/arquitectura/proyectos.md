# Proyectos: registro y detección del stack

Cómo una carpeta pasa a ser un [proyecto](../glosario.md#proyecto) de Dockyard: de dónde sale su nombre, qué pasa si ya existe, cómo se renombra y cómo se reconoce su [stack](../glosario.md#stack) (lenguaje y framework). Sirve a quien toca el registro o el detector, y a quien quiere entender por qué un proyecto quedó con cierto nombre o puerto.

Lo que ve y puede cambiar quien usa la app está en el manual: [proyectos](../manual/proyectos.md).

Lo que pasa con el compose del proyecto al registrarlo está en [compose.md](compose.md).

## Qué se guarda

Cada proyecto es una fila de la tabla `projects` de la [base del registro](persistencia.md#la-base-del-registro), `~/.dockyard/dockyard.sqlite`, que el modelo [`Project`](../../app/Models/Project.php) lee y escribe:

| Columna | Qué es |
|---|---|
| `slug` | Identidad del proyecto: subdominio, alias en la red y nombre de sus archivos. Única. |
| `name` | [Nombre visible](../glosario.md#nombre-visible). Se puede cambiar sin cambiar el [slug](../glosario.md#slug). |
| `path` | Carpeta del proyecto, normalizada (ver [Encontrar el proyecto de una carpeta](#encontrar-el-proyecto-de-una-carpeta)). Única. |
| `compose_source` | Con qué compose corre: el de la carpeta (`project`) o un [compose generado](../glosario.md#compose-generado) (`generated`). |
| `compose_project` | El nombre del [proyecto de Compose](../glosario.md#proyecto-de-compose) cuando no es el slug: en un compose generado que lo evita, o tras renombrar el proyecto. |
| `compose_model` | La última lectura de su compose: el [modelo resuelto](../glosario.md#modelo-resuelto), o el error de Compose, con la huella de los archivos con que se hizo (ver [compose.md](compose.md#el-modelo-resuelto)). |
| `https` | Si el [sitio](../glosario.md#sitio) fuerza HTTPS. |
| `created_at`, `updated_at` | Fechas. |

El [upstream](../glosario.md#upstream) (el [servicio](../glosario.md#servicio) web y su puerto dentro del contenedor) es una fila de `project_services` marcada como web; el modelo la da como `webService`. La fila guarda también quién eligió ese servicio y puerto (`source`): el usuario (`user`), las etiquetas `dockyard.*` del compose (`label`) o la detección de Dockyard (`detected`).

Los demás servicios del compose también tienen su fila. [`ProjectServices`](../../app/Dockyard/Projects/ProjectServices.php) las pone al día cada vez que Dockyard publica el proyecto (al registrarlo, editarlo, iniciarlo o cambiar su HTTPS) y en cada `sync`: guarda el subdominio, el puerto y si es Vite según sus etiquetas `dockyard.*` (origen `label`) o lo que detecta (`detected`), y borra las de los servicios que el compose ya no tiene. Nunca pisa la fila web, que resuelve el registro, ni las de origen `user`, y si el compose falta o no es válido no cambia nada. Solo escribe lo que cambió, así que leer el mismo compose otra vez no avisa a las ventanas. El usuario las cambia en la pestaña Servicios o con `dockyard service`, y entonces son de origen `user` (ver [compose.md](compose.md#configurar-los-servicios)).

La base rechaza un slug o una carpeta repetidos aunque dos procesos registren a la vez, y el modelo se niega a guardar un slug que no sea un nombre válido o que Dockyard use para sí: el slug nombra archivos dentro de `~/.dockyard` y el proyecto de Compose.

## El slug

El slug sale del nombre que da el usuario o, si no da ninguno, del nombre de la carpeta. Primero se limpia el nombre visible ([`DisplayName::clean()`](../../app/Dockyard/Support/DisplayName.php): sin saltos de línea, caracteres de control ni barras invertidas, porque termina dentro de archivos generados). Después [`Slug::make()`](../../app/Dockyard/Support/Slug.php):

- cambia `_` y `.` por guiones y pasa todo a ASCII en minúsculas;
- deja solo letras, dígitos y guiones sueltos;
- lo corta al largo máximo de una etiqueta DNS (ver la [regla del slug](../glosario.md#slug)).

`Mi Tienda_v2` queda como `mi-tienda-v2`. Si no queda nada (un nombre solo con símbolos), el registro falla.

**Nombres reservados** (`Slug::isReserved()`). Qué nombres no admite un proyecto, también los de los complementos, está en el [manual](../manual/proyectos.md#nombre-y-dominio). Se reservan porque un proyecto con esos nombres compartiría el proyecto de Compose del router o el de un [complemento](../glosario.md#complemento); con un complemento, además, compartiría nombre en la [red compartida](../glosario.md#red-compartida). Las [claves de operación](../glosario.md#clave-de-operacion) llevan tipo, así que no reservan nombres. La lista y el prefijo están en `config/dockyard.php` (`reserved`): un nombre nuevo se añade ahí, como slug, y lo respetan la app, el CLI y la página «proyecto no registrado» del router.

## Registrar

`Dockyard::link()` hace el registro. Lo llaman `dockyard link`, el alta de la ventana principal y, para volver a registrar, la vista del proyecto.

Antes de preparar el compose o preguntar por el de la carpeta, `dockyard link` comprueba el nombre con `Dockyard::assertCanLink()` (las mismas comprobaciones de nombre que hace `link()`), y el aviso de compose generado sale solo cuando el proyecto ya quedó registrado. El alta de la ventana principal hace lo mismo mientras se escribe: un nombre reservado o de un complemento aparece como error en el campo «Nombre» y desactiva «Agregar proyecto».

```mermaid
flowchart TD
    A[Carpeta y nombre opcional] --> B{¿Existe la carpeta?}
    B -- No --> X1[Error]
    B -- Sí --> R{¿La carpeta ya<br>está registrada?}
    R -- "Sí" --> R1{¿El nombre cambiaría<br>su slug?}
    R1 -- Sí --> X5[Error: usa<br>dockyard rename]
    R1 -- No --> E
    R -- No --> C[Slug desde el nombre o la carpeta]
    C --> D{¿Reservado o<br>de un complemento?}
    D -- Sí --> X2[Error]
    D -- No --> E{¿El slug ya es<br>de otra carpeta?}
    E -- "Sí, sin --force" --> X3[Error: usa --name<br>o --force]
    E -- "No, o con --force" --> F[Detectar el stack<br>y leer el compose]
    F --> G{¿Compose válido?}
    G -- No --> X4[Error con la lista<br>de problemas]
    G -- Sí --> H[Elegir servicio web y puerto]
    H --> I{¿Reemplaza a<br>otro proyecto?}
    I -- Sí --> J[Detenerlo; si Docker<br>no puede, error]
    I -- No --> K
    J --> K[Guardar en una transacción<br>y borrar el reemplazado]
    K --> L[Escribir sitio y override<br>y recargar Caddy]
```

Nada se guarda ni se escribe hasta que todo lo anterior pasó: un dato inválido deja el registro y los contenedores como estaban. El compose generado tampoco se escribe antes. Si Caddy rechaza la configuración al final, el proyecto queda registrado y el rechazo llega como [aviso](operaciones.md#avisos) (ver [router.md](router.md#recargar-y-sincronizar)).

### El servicio web y el puerto

Se elige en este orden:

1. **Servicio:** el que se pasa (`--service`). Si no, el que ya tenía el registro, si sigue en el compose. Si no, el que sugiere el compose (etiquetas, nombres típicos, el primero con puertos; ver [compose.md](compose.md#el-servicio-web-y-su-puerto)).
2. **Puerto:** el que se pasa (`--port`). Si no, el que ya tenía, si el servicio no cambió. Si no, la etiqueta `dockyard.port` de ese servicio; si no, un puerto web común que declara (80, 8080, 8000, 3000) y, si no, su primer puerto. Si no hay ninguno, el puerto típico del framework detectado y, al final, el 80.

Un puerto tiene que estar entre 1 y 65535.

Un servicio o un puerto que se pasa queda como elección del usuario. Uno que se conserva mantiene quién lo eligió, y uno que sale del compose cuenta como de las etiquetas si el servicio tiene `dockyard.service` o `dockyard.port`, o como detectado si no. Guardar compose generado pasa el servicio y el puerto que sugiere, así que también quedan como elección del usuario. En la vista del proyecto, solo un servicio o un puerto que cambia pasa a ser del usuario.

### HTTPS

El valor que se pasa (`--https` / `--no-https`). Si no, el del registro anterior. Si no, el ajuste «HTTPS por defecto» (`https_by_default`, ver [Ajustes](../manual/ajustes.md#preferencias)). El certificado se emite al iniciar o al activar HTTPS, no al registrar.

### El proyecto de Compose

Con el compose de la carpeta, el proyecto de Compose es el slug: así un registro nuevo encuentra los volúmenes de uno anterior con el mismo nombre. Con un compose generado, Dockyard es dueño de los contenedores y volúmenes y no quiere heredar los de otro: si ya existen contenedores, volúmenes u otro registro con ese nombre, usa `<slug>-1`, `<slug>-2`… En los dos casos, el nombre que no es el slug se guarda en la columna `compose_project`.

Para eso pregunta a Docker. Si Docker no responde, no da un nombre por libre sin más: se queda con el primero que no usa otro proyecto registrado y deja un [aviso](operaciones.md#avisos) de que no pudo comprobar contenedores ni volúmenes viejos. Una consulta que no puede responder nunca se lee como «no hay nada» (ver [vision-general.md](vision-general.md#docker)).

Un proyecto conserva su proyecto de Compose toda la vida: volver a registrar la misma carpeta no lo cambia, y renombrarla tampoco, así que sus contenedores y volúmenes (las bases de datos, por ejemplo) siguen con ella. Por eso un proyecto renombrado puede correr como su slug antiguo, y un registro nuevo con ese slug, aun con el compose de su carpeta, recibe `<slug>-1`: dos proyectos nunca comparten proyecto de Compose.

### Volver a registrar, sobrescribir y renombrar

| Caso | Qué pasa |
|---|---|
| Misma carpeta | Se sobrescribe el registro y se conservan el slug, el servicio, el puerto y el HTTPS que tenía. Sin nombre, también el nombre visible. Un nombre nuevo que da el mismo slug cambia solo el nombre visible; uno que cambiaría el slug se rechaza y remite a `dockyard rename`: el slug es la identidad del proyecto, y cambiarlo cambia su dominio y su certificado. |
| Otra carpeta con el mismo slug | Falla, salvo con `--force` (o «Sobrescribir» en la app). Con `--force` el proyecto anterior se quita como con `dockyard unlink`: se detienen sus contenedores (y, con compose generado, se borran sus volúmenes) y se borran sus archivos. Esos volúmenes e imágenes se borran después de guardar el registro nuevo; si Docker no logra borrarlos, el registro sigue adelante con un aviso. El nuevo no hereda nada de él: ni servicio, puerto, HTTPS, personalizaciones ni fecha de alta. |
| Misma carpeta, slug nuevo | Solo con un renombrado explícito, `Dockyard::rename()` (`dockyard rename` o la vista del proyecto), que cambia el nombre visible y el slug a la vez. Lo que ve el usuario está en el [manual](../manual/proyectos.md#cambiar-el-dominio). Si el proyecto tiene contenedores, se detienen antes, porque su alias en la red sigue siendo el slug viejo, y no se vuelven a iniciar solos. Si Docker no logra detenerlos, el renombrado falla sin cambiar nada. El [override personalizado](../glosario.md#override-personalizado) y las [directivas personalizadas](../glosario.md#directivas-personalizadas) se mueven al slug nuevo, un compose generado lo sigue, y la entrada vieja se borra con su sitio, [override](../glosario.md#override), certificado y [miniatura](../glosario.md#miniatura). Si alguno no se puede mover, el renombrado se deshace: el proyecto recupera su nombre y sus archivos, y queda detenido. |

El certificado del slug viejo se borra con su entrada; el del dominio nuevo se emite al iniciar o al activar HTTPS.

## Actualizar

`Dockyard::update()` cambia el nombre visible, el servicio web, el puerto o el HTTPS de un proyecto registrado, y vuelve a escribir su sitio y su override. Cambiar el nombre no cambia el slug. Lo usa el formulario de la vista del proyecto.

## Detener un solo servicio

`Dockyard::startService()`, `stopService()` y `restartService()` actúan sobre un servicio del proyecto y [`ProjectRunner`](../../app/Dockyard/Projects/ProjectRunner.php) los ejecuta con Compose:

| Acción | Compose | La marca |
|---|---|---|
| Detener | `stop <servicio>`, solo con el nombre del proyecto de Compose: un compose roto no lo impide. Lo que depende de él sigue en marcha | La pone, si Compose no falló |
| Iniciar | `up -d <servicio>`, con las comprobaciones y los pasos de iniciar el proyecto. Compose inicia también sus dependencias | Quita la suya y la de todo servicio que quedó en marcha |
| Reiniciar | `up -d --force-recreate <servicio>`: aplica lo que cambió en el compose | Como iniciar |

**La marca** es `project_services.stopped_by_user`. [`ContainerStatus`](../../app/Dockyard/Support/ContainerStatus.php) deja fuera los servicios marcados al decidir entre `running` y `partial`, así que el proyecto sigue en marcha, también si el detenido es el servicio web; con todos detenidos, el proyecto está detenido. Solo cuenta mientras el servicio no corre. Un `docker stop` o un `dockyard compose stop` no la ponen: el proyecto queda en `partial`.

- **Iniciar o reiniciar el proyecto entero** (`start()`) inicia todos los servicios y borra las marcas.
- **Un inicio que nadie pidió para ese proyecto** (`resume()`: al abrir Dockyard, al recuperar la máquina o al reiniciarla para cambiar sus recursos o actualizar las herramientas) los deja detenidos con `--scale <servicio>=0`, que no crea su contenedor y hace que Compose no lo espere. Si están marcados todos, los inicia: si no, no arrancaría nada.
- **Aplicar directivas de Caddy o cambiar HTTPS** no inicia servicios detenidos; un cambio en un override se aplica al iniciar o reiniciar.
- **Registrar otra vez la carpeta, configurar el servicio, restablecerlo o cambiar el compose** conserva la marca. Desaparece cuando el compose ya no tiene el servicio.

## Compartir en internet

`Dockyard::share()` publica un proyecto en marcha en una sola dirección. Lo coordina [`ProjectSharing`](../../app/Dockyard/Sharing/ProjectSharing.php):

```
internet → cloudflared o ngrok (en el Mac) → 127.0.0.1:<puerto> → pasarela (nginx) → dockyard-caddy → el proyecto
                                                                                   → el servidor de Vite
```

- **El túnel** ([`Tunnel`](../../app/Dockyard/Sharing/Tunnel.php)) es el programa de Homebrew que instaló el asistente de primer uso (compartir nunca instala nada), lanzado en segundo plano con un archivo de configuración que escribe Dockyard, nunca con el que el programa tenga en el Mac. A él se suman los ajustes del usuario para ese proyecto ([`CustomTunnel`](../../app/Dockyard/Sharing/CustomTunnel.php), `custom/<slug>.ngrok.yml` y `custom/<slug>.cloudflared.yml`), que se comprueban antes de iniciar nada y no pueden cambiar a dónde va el túnel ni su log. La dirección pública se lee de su log. Hereda el candado `state/_share.<slug>.lock` y lo tiene hasta que termina: un candado libre significa que no hay túnel, acabe como acabe.
- **La pasarela** ([`ShareGateway`](../../app/Dockyard/Sharing/ShareGateway.php)) es un contenedor de nginx por proyecto compartido, en su propio proyecto de Compose (`dockyard-share-<slug>`), que solo escucha en `127.0.0.1`. Existe porque Caddy no puede reescribir el cuerpo de una respuesta.
- **Su configuración** ([`GatewayConfig`](../../app/Dockyard/Sharing/GatewayConfig.php)) cambia en las respuestas las direcciones locales por la pública, manda a Vite solo sus rutas y su WebSocket, y sirve cada subdominio en `/_dockyard/<subdominio>/`. La app recibe la petición con su dominio local, así que no hay que cambiar su `.env`. En las páginas de Livewire no toca las direcciones que van dentro de un snapshot: está firmado.
- **Lo que viaja por el túnel** sale de la pasarela comprimido con gzip, salvo las imágenes, las fuentes y los flujos de eventos. Conserva el `ETag` de cada archivo con una marca de lo que cambió en él, así que un navegador que vuelve solo descarga lo que cambió, y nunca se queda con las direcciones de otra vez que se compartió.

Cambiar el HTTPS termina lo compartido, porque la pasarela llega al sitio con el esquema con que se inició. También lo terminan detener, quitar y renombrar el proyecto, y el teardown; reiniciarlo, no.

## Quitar

`Dockyard::unlink()` (`dockyard unlink`) detiene el proyecto con `docker compose down` y borra todo lo que Dockyard tiene de él en el home, también el estado y el log de sus [operaciones](operaciones.md#el-estado) (las del proyecto y las de su miniatura): la lista de archivos está en [persistencia.md](persistencia.md#qué-se-borra-y-cuándo). Así, un proyecto nuevo con el mismo slug empieza limpio. Qué se borra y qué se queda, visto por el usuario, está en el [manual](../manual/proyectos.md#quitar-un-proyecto).

- Con el compose de la carpeta, los contenedores, volúmenes e imágenes son del usuario: solo se detienen.
- Con un compose generado, Dockyard es dueño de sus recursos: `down --volumes --rmi local`, y se borra el compose generado. `--rmi local` solo borra las imágenes que Compose construyó, no las que el compose nombra con `image:` (la de Node de Vite, por ejemplo), que otros proyectos pueden usar.

Nada se borra hasta que Docker detuvo los contenedores: si no lo logra, `unlink` falla con su error.

Con `--keep-running`, `Dockyard::unlinkWithoutStopping()` borra lo mismo sin detener los contenedores. Con un compose generado, sus volúmenes se quedan en Docker sin dueño (ver [compose.md](compose.md#compose-generado)).

## Encontrar el proyecto de una carpeta

[`ProjectLocator::resolve()`](../../app/Dockyard/Projects/ProjectLocator.php) acepta un slug o una carpeta. Con una carpeta, solo cuenta un proyecto registrado en esa carpeta o en una carpeta padre (el más profundo, si hay proyectos anidados). Una carpeta que solo se llama igual que un proyecto no cuenta. Así resuelve el CLI el proyecto en el que estás (ver [cli.md](cli.md#cómo-se-resuelve-el-proyecto)).

Las carpetas se comparan como las guarda el registro, normalizadas con [`FolderPath::normalize()`](../../app/Dockyard/Support/FolderPath.php): con los enlaces simbólicos resueltos, sin barra final y, en un disco que no distingue mayúsculas (el de macOS, de fábrica), con cada parte escrita como está en el disco. `realpath()` solo no basta: conserva las mayúsculas que recibe, y `/users/ana/tienda` y `/Users/ana/tienda` serían dos carpetas. Una carpeta que no existe se queda como se escribió, sin la barra final.

## Detección del stack

[`ProjectDetector`](../../app/Dockyard/Detection/ProjectDetector.php) reconoce el stack de una carpeta por sus manifiestos, sin ejecutar nada. Devuelve un [`DetectedStack`](../../app/Dockyard/Detection/DetectedStack.php): lenguaje, framework, versión del framework, versión del runtime, versión de Node, puerto típico, color y los archivos que lo delataron.

Solo reconoce tres stacks; qué supone para el usuario está en el [manual](../manual/proyectos.md#con-su-compose-o-con-uno-generado). Se prueban en este orden y gana el primero, así que un proyecto Laravel con Vite en su `package.json` sale como Laravel:

| Orden | Stack | Se reconoce por | Versión |
|---|---|---|---|
| 1 | Laravel | `laravel/framework` en `require` o `require-dev` de `composer.json` (Statamic también lo pide, así que cuenta como Laravel) | La del paquete en `composer.lock` o su restricción; el runtime, de `require.php` o, si piden uno más nuevo, de los paquetes de `composer.lock`, y el Node, de `.nvmrc`, `.node-version` o `engines.node` |
| 2 | WordPress | `johnpbloch/wordpress` o `roots/wordpress` en `composer.json`, o `wp-config.php`, `wp-config-sample.php` o `wp-content/` | La de `wp-includes/version.php`, solo si se reconoce por sus archivos (por `composer.json`, ninguna); el runtime, de `require.php` |
| 3 | Vite | `vite` en `dependencies` o `devDependencies` de `package.json`, use o no Vue, React o Svelte (TypeScript si hay `tsconfig.json` o la dependencia `typescript`) | La restricción de `vite`; el runtime, de `.nvmrc`, `.node-version` o `engines.node` |

Cualquier otra carpeta tiene el stack «desconocido» (`Unknown`). Se registra igual si tiene compose propio; sin él, no (ver [compose.md](compose.md#compose-generado)).

Para qué se usa el stack:

- **El puerto típico** del framework es el último recurso al elegir el puerto del upstream.
- **El borrador de compose** para una carpeta sin él se elige por el stack, y sin uno de los tres no hay borrador (ver [compose.md](compose.md#compose-generado)).
- **La interfaz** muestra el lenguaje, el framework, su color y sus iniciales.

El stack se guarda en la base al registrar el proyecto (`projects.stack`, con la hora en `stack_detected_at`). Después, `Dockyard::stack()` lo lee de ahí y solo lo vuelve a detectar cuando algo pudo cambiarlo:

- un manifiesto se escribió en el segundo de la detección o después (la lista está en la constante `MANIFESTS` del detector);
- la carpeta cambió, que es lo que pasa al añadir o quitar un manifiesto.

Solo se miran fechas de archivos, así que la lista de proyectos no lee `composer.lock` en cada render. Un archivo con fecha futura no cuenta hasta que llega su hora: si contara, cada render volvería a detectar y a escribir en la base, y esa escritura haría que el supervisor refrescara las ventanas sin parar. Al volver a detectar se escriben solo esas dos columnas, sin guardar otros cambios pendientes del modelo. Un proyecto cuya carpeta ya no existe conserva el último stack.

Un detector que lea un archivo nuevo tiene que añadirlo a `MANIFESTS`; si no, los cambios de ese archivo no se notan.
