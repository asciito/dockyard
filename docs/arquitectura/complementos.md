# Complementos

Cómo funcionan los [complementos](../glosario.md#complemento): las bases de datos, la caché, el almacenamiento [S3](../glosario.md#s3) y el capturador de correo que Dockyard administra y que comparten todos los [proyectos](../glosario.md#proyecto). Explica el catálogo, cómo se crea y se nombra cada instancia, su red, sus puertos y sus credenciales. Sirve a quien toca [app/Dockyard/Addons](../../app/Dockyard/Addons) y a quien quiere conectar un proyecto a uno.

Lo que ve y puede cambiar quien usa la app está en el manual: [complementos](../manual/complementos.md).

## El catálogo

[`AddonType`](../../app/Dockyard/Addons/AddonType.php) describe cada tipo: su imagen, sus puertos, qué credenciales tiene y qué variables necesita una app para conectarse. Cómo corre su contenedor está en su [stub](../glosario.md#stub), en [stubs/addons](../../stubs/addons). Los puertos, las versiones y las credenciales de cada tipo están en el [catálogo del manual](../manual/complementos.md#el-catálogo).

| Tipo | Imagen | Datos |
|---|---|---|
| MySQL | `mysql` | `/var/lib/mysql` |
| MariaDB | `mariadb` | `/var/lib/mysql` |
| PostgreSQL | `postgres` (Alpine) | `/var/lib/postgresql/data` |
| Redis | `redis` (Alpine) | `/data` |
| RustFS | `rustfs/rustfs` | `/data` |
| Mailpit | `axllent/mailpit` | `/data` |

Particularidades:

- **Redis** arranca con `--appendonly yes` (guarda los datos en disco) y `--requirepass` con su contraseña.
- **RustFS** sustituye a MinIO, cuyas imágenes ya no se pueden descargar. Trata cada carpeta de `/data` como un bucket, así que su `entrypoint` crea la del bucket configurado y luego ejecuta el de la imagen. Su consola solo responde bajo `/rustfs/console/` (`AddonType::webPath()`).
- **Mailpit** guarda los correos en `/data/mailpit.db`. No tiene autenticación (ver el [modelo de seguridad](../manual/seguridad.md#mailpit-no-tiene-autenticación)).

### Versiones

Cada tipo ofrece versiones exactas, una por serie, en `config('dockyard.addon_versions')` (la versión de parche, no la serie), para que la imagen no cambie por su cuenta. La primera es la predeterminada. Subir una versión en la configuración no mueve los complementos que ya existen: la nueva aparece en la lista para elegirla.

Cambiar la versión de un complemento cambia su imagen y se aplica al reiniciarlo, conservando el volumen. El aviso de cada tipo sale de `AddonType::versionHint()`. La lista de versiones y lo que supone cambiar de una a otra están en el [manual](../manual/complementos.md#cambiar-el-nombre-la-versión-o-los-puertos).

## Una instancia

Cada complemento creado es una fila de la tabla `addons` de la [base del registro](../glosario.md#base-del-registro), con su modelo [`Addon`](../../app/Models/Addon.php), y tiene dos nombres:

- **La clave** (`key`), fija desde que se crea. Da nombre a todo lo suyo: el [proyecto de Compose](../glosario.md#proyecto-de-compose) `dockyard-addon-<clave>`, el volumen de datos `dockyard-addon-<clave>-data`, su carpeta en `~/.dockyard/addons/` y su [clave de operación](../glosario.md#clave-de-operacion) (`addon:<clave>`). El modelo no se guarda con una clave que no sea un slug válido o que esté reservada.
- **El nombre**, que se puede cambiar. Es su [alias de red](../glosario.md#alias-de-red) en la [red compartida](../glosario.md#red-compartida) y el dominio de su consola (`<nombre>.localhost`).

### Crear

[`AddonLifecycle::create()`](../../app/Dockyard/Addons/AddonLifecycle.php) (en la app, «Agregar complemento»; en la terminal, `dockyard addon create <tipo>`). [`AddonAllocator`](../../app/Dockyard/Addons/AddonAllocator.php) elige el nombre, la clave y los puertos libres, y [`AddonRules`](../../app/Dockyard/Addons/AddonRules.php) comprueba lo que da el usuario:

1. **El nombre** es el que se da o, si no, uno a partir del tipo. Se limpia como un [slug](../glosario.md#slug) y se compara con los nombres reservados, los complementos y los proyectos: los dos son nombres en la misma red (ver [proyectos.md](proyectos.md#el-slug)). Las reglas están en el [manual](../manual/complementos.md#crear-un-complemento).
2. **La clave** parte del nombre, pero no puede coincidir con otro complemento ni con un volumen o contenedores que dejó uno eliminado. Si coincide, se usa `<nombre>-1`, `<nombre>-2`… Así una base de datos nueva nunca arranca sobre datos viejos con credenciales que no creó.
3. **Los puertos del equipo**, uno por puerto del contenedor: el que se pida, si está libre, o el primero libre a partir del puerto del contenedor y hasta el 65535. Para saber si nada escucha en él en el Mac, se prueba en `127.0.0.1` y en `[::1]`. Qué puertos se aceptan está en el [manual](../manual/complementos.md#crear-un-complemento).
4. **Las credenciales** que falten toman valores por defecto (ver el [manual](../manual/complementos.md#credenciales)).
5. Se guarda en la base y se escribe su compose. La base no repite clave ni nombre: si otro proceso tomó el mismo nombre desde la comprobación, la creación falla y pide repetirla. Desde la terminal no arranca salvo con `--start`; en la app, la casilla «Iniciar al agregar» viene marcada.

Para el paso 2 hay que preguntar a Docker. Si no responde, la creación falla y pide arrancarlo: no puede dar una clave por libre sin saber qué volúmenes hay, y con Docker caído el complemento tampoco podría iniciarse.

En la app, la creación es una [operación](operaciones.md#claves) en segundo plano: el diálogo comprueba antes, dentro de la petición, lo que no necesita a Docker (`Dockyard::assertCanCreateAddon()`: el nombre, la versión y el puerto) y muestra ahí su error; luego lanza `dockyard:addon create`. Como la clave no se sabe hasta que Docker responde, la operación va por el nombre (`addon:<nombre>`), y mientras el complemento no existe la página muestra una tarjeta provisional (ver [operaciones.md](operaciones.md#lo-que-aún-no-existe)).

### Reglas de las credenciales

`AddonRules` valida cada campo. Lo que admite cada uno está en el [manual](../manual/complementos.md#credenciales). Las contraseñas no admiten `$` porque Compose lo interpreta, ni espacios, comillas o barras invertidas porque rompen las URLs y la shell. Las claves de RustFS tienen un mínimo de longitud porque, con menos, RustFS no arranca.

## Su compose

[`AddonCompose::write()`](../../app/Dockyard/Addons/AddonCompose.php) genera `~/.dockyard/addons/<clave>/compose.yml` a partir del stub de su tipo cada vez que el complemento se crea, se edita, se inicia o se sincroniza. Se sobrescribe siempre: se edita desde la app, no a mano; lo que se puede editar es el stub (ver [Los stubs publicados](persistencia.md#los-stubs-publicados)). Tiene un solo [servicio](../glosario.md#servicio):

- la imagen de la versión elegida y `restart: "no"`, para que nada reviva tras el [teardown](../glosario.md#teardown);
- el `entrypoint`, el comando y las variables de entorno del tipo;
- los puertos publicados **solo en `127.0.0.1`**;
- el volumen de datos con nombre (`dockyard-addon-<clave>-data`) en la carpeta de datos del tipo;
- la red compartida con el nombre del complemento como alias.

El stub puede prescindir de `{{ image }}`, para usar otra imagen; los demás marcadores son obligatorios, porque sin uno de ellos el complemento no sería lo que dice la app. Con un stub que no se puede usar no se crea, edita, reinicia ni restablece ningún complemento de ese tipo, y no se cambia ni se detiene nada; `sync` salta los suyos con un aviso. Detenerlos y eliminarlos no usa el stub.

La base y el compose llevan las credenciales en claro (Compose las necesita así, y cifrarlas solo en la base no protegería nada), así que los dos tienen permisos `0600`. Lo que eso supone está en el [modelo de seguridad](../manual/seguridad.md#las-credenciales-de-los-complementos-se-ven).

## Conectarse

[`AddonConnection`](../../app/Dockyard/Addons/AddonConnection.php) da las dos formas de llegar al complemento que la sección «Conexión» del panel muestra: `connection()` desde otros contenedores y `connectionFromMac()` desde el Mac. Cada una es un `ConnectionDetails` con el host, el puerto, la URL de conexión y las variables del `.env`, que `dotenv()` da ya como líneas del archivo. `dockyard addon show` imprime los mismos `ConnectionDetails` y los del administrador y de cada base de datos. Lo que ve el usuario (hosts, puertos, el bloque `.env` y los clientes que abren cada tipo) está en el manual: [Conectar un proyecto](../manual/complementos.md#conectar-un-proyecto) y [Abrir en un cliente de base de datos](../manual/complementos.md#abrir-en-un-cliente-de-base-de-datos).

Cualquier contenedor conectado a la red `dockyard` llega con `<nombre>:<puerto>`, esté registrado en Dockyard o no. De un proyecto registrado, el [override](../glosario.md#override) solo conecta a esa red el servicio web y los servicios con `dockyard.host` o `dockyard.vite` (ver [compose.md](compose.md#el-override-de-dockyard)); otro servicio que necesite el complemento (una cola, un *worker*) tiene que añadirla en el [override personalizado](../glosario.md#override-personalizado), junto con `default` si no declaraba redes, para no salir de la red del proyecto.

Las variables del bloque `.env` salen de `AddonType::dotenv()`, con los nombres de Laravel; la app lo resalta en local, como todo el código. Qué campos muestra cada tipo y cuáles se ocultan hasta que se piden lo deciden `AddonType::connectionFields()`, `AddonType::url()` y `AddonType::isSecret()`.

El botón del [cliente de base de datos](../glosario.md#cliente-de-base-de-datos) arma la URL de conexión desde el Mac con las credenciales (`AddonConnection::clientUrl()`) y `Dockyard::openInDatabaseClient()` la abre con `open -a <cliente>`; devuelve `false` si el cliente no está instalado, y la app ofrece entonces su página de descarga. Qué tipos abre cada cliente lo dice `DatabaseClient::scheme()`: sin esquema para un tipo, no hay botón.

### Como administrador y en cada base de datos

`connection()`, `connectionFromMac()`, `clientUrl()` y `Dockyard::openInDatabaseClient()` aceptan un [`DatabaseLogin`](../../app/Dockyard/Addons/DatabaseLogin.php) (base, usuario y contraseña) para entrar con otro usuario que el del complemento. Lo dan `AddonType::administrator()` (`root` en MySQL y MariaDB; en PostgreSQL, el usuario del complemento, que es superusuario) y `AddonDatabase::login()`. La sección «Bases de datos» del panel los usa para la conexión de cada base y para abrir el cliente (ver [interfaz.md](interfaz.md)).

## Las bases de datos de un complemento

[`AddonDatabases`](../../app/Dockyard/Addons/AddonDatabases.php) crea y elimina bases de datos dentro de un complemento, y [`DatabaseServer`](../../app/Dockyard/Addons/DatabaseServer.php) ejecuta el SQL de cada motor como administrador, con el cliente de la propia imagen (`docker compose exec`). El complemento tiene que estar en marcha. La app lo pide como una [operación](operaciones.md) del complemento (`OperationRequest::databaseCommand()`), que ejecuta `dockyard db`: sin entrada estándar, la contraseña de un usuario nuevo siempre es generada. Lo que ve el usuario está en el [manual](../manual/complementos.md#varias-bases-de-datos).

| Paso | MySQL y MariaDB | PostgreSQL |
|---|---|---|
| Usuario, si es nuevo | `CREATE USER 'u'@'%' IDENTIFIED BY …` | `CREATE ROLE "u" LOGIN PASSWORD …` |
| Base | ``CREATE DATABASE `b` `` | `CREATE DATABASE "b" OWNER "u"` |
| Permisos | ``GRANT ALL PRIVILEGES ON `b`.* TO 'u'@'%'`` | `REVOKE ALL ON DATABASE "b" FROM PUBLIC` |
| Eliminar | `DROP DATABASE`, y `DROP USER` o `REVOKE` | `DROP DATABASE … WITH (FORCE)` y `DROP ROLE` |

- **Los nombres** pasan por `AddonRules` antes de ejecutar nada y, aun así, van entre las comillas de su motor. En el `GRANT` se escapa `_`, que MySQL y MariaDB leen como comodín: sin eso, los permisos sobre `my_shop` valdrían también para `my1shop`.
- **Las contraseñas** van por la entrada estándar: la del administrador en la primera línea, que la shell del contenedor pasa al cliente en una variable de entorno, y la del usuario dentro del SQL. Nunca son un argumento. Del error se queda solo la línea que dice el motivo, con las contraseñas tapadas, porque el cliente de MariaDB repite la sentencia entera. PostgreSQL la escribiría en el log del contenedor al fallar, así que la sesión lo desactiva antes de crear el usuario.
- **Se conecta a `127.0.0.1`**, no al socket: mientras la imagen prepara los datos, el servidor temporal solo escucha en el socket, y una base creada ahí podría perderse. Si aún no escucha, el error pide reintentar.
- **Si un paso falla**, se deshace lo que creó esa llamada, en orden inverso, o se dice qué quedó. La fila se guarda al final. Un cliente que no responde en 60 segundos se da por fallido y el error avisa de que pudo hacerse.
- **Eliminar se puede repetir.** Todo se borra con `IF EXISTS` y la fila se va al final, así que una eliminación a medias se termina volviendo a pedirla. MySQL y MariaDB conservan los permisos de una base borrada, por eso se retiran.

La tabla `addon_databases` guarda lo que Dockyard creó. La base inicial no está en ella: `AddonDatabases::all()` la añade desde las credenciales. Si el usuario es el del complemento, la fila no guarda contraseña y sigue la del complemento. Reiniciar los datos borra las filas en cuanto el volumen ya no existe, aunque después no vuelva a iniciar; eliminar el complemento las borra con él, también cuando su volumen se conserva; cambiarle el nombre no las toca.

Las credenciales que se cambian después de crear los datos dejan de valer dentro. MySQL y MariaDB rechazan entonces al administrador y el error lo dice. PostgreSQL acepta cualquier contraseña desde `127.0.0.1`, así que solo se nota si cambió el usuario.

## Consolas web

RustFS (consola) y Mailpit (web) tienen interfaz web, y el router la sirve en `<nombre>.localhost`. Su [sitio](../glosario.md#sitio) es `~/.dockyard/router/sites/_addon.<clave>.caddy` (`CaddyConfig::writeProxy()`): un `reverse_proxy` a `<nombre>:<puerto web>` que responde siempre por HTTP y, si existe la [CA local](../glosario.md#ca-local), también por HTTPS con [certificados on demand](../glosario.md#certificado-on-demand) (ver [https.md](https.md#las-piezas)). Si el sitio cambia, se recarga [Caddy](../glosario.md#caddy).

`AddonConnection::webUrl()` da la dirección que abre la app: `https` si hay CA, con el puerto del router si no es el estándar, y la ruta de la consola (`/rustfs/console/` en RustFS).

## Ciclo de vida

| Acción | Qué hace |
|---|---|
| Iniciar | Reescribe el compose, crea la red `dockyard` si falta y ejecuta `docker compose up -d --remove-orphans`. No necesita el router, salvo para la consola. |
| Detener | `Docker::composeDown()`: `docker compose down --remove-orphans`, borrando antes su contenedor con sus volúmenes anónimos (ver [compose.md](compose.md#compose-generado)). |
| Reiniciar | Detener e iniciar. |
| Editar | Cambia el nombre, la versión, los puertos o las credenciales y reescribe el compose. Si estaba corriendo, la app lo reinicia («Aplicando cambios»). |
| Reiniciar datos | `down --volumes` y vuelve a iniciar con un volumen vacío. |
| Eliminar | `down`, borra su sitio, su registro, su compose y el estado y el log de su [operación](operaciones.md#el-estado), y recarga Caddy si tenía consola. El volumen de datos se conserva (`removeAddon()`) salvo con `--purge` («Borrar también los datos» en la app), que usa `purgeAddon()`. Si Docker no logra detenerlo, falla y el complemento sigue como estaba; con Docker apagado se elimina igualmente. |

Editar las credenciales solo reescribe el compose: la imagen las aplica al crear los datos, así que en una base con datos no cambian dentro (ver el [manual](../manual/complementos.md#credenciales)).

En la app, iniciar, detener, reiniciar, reiniciar datos y eliminar son [operaciones](../glosario.md#operacion) en segundo plano, con la clave `addon:<clave>`; se pueden cancelar (ver [operaciones.md](operaciones.md#cancelar)). El teardown también detiene los complementos (ver [ciclo-de-vida.md](ciclo-de-vida.md#teardown)). `Dockyard::sync()` reescribe el compose y el sitio de todos (`AddonCompose::sync()`) y borra los sitios que ya no tienen complemento.

En el CLI, lo que borra datos pregunta antes (ver el [manual](../manual/cli.md#lo-que-borra-pregunta-antes)).

**Los datos de un complemento eliminado.** Sin `--purge`, su volumen se queda en Docker, a propósito: los datos se pueden recuperar creando otro igual. Esos volúmenes son [volúmenes sin dueño](../glosario.md#volumen-sin-dueno): [`LeftoverVolumes`](../../app/Dockyard/Docker/LeftoverVolumes.php) los reconoce por la etiqueta de su proyecto de Compose (`dockyard-addon-<clave>`) cuando esa clave ya no está registrada, y Ajustes («Volúmenes sin dueño») y `dockyard volumes` los listan y los borran, como la operación `volumes`. Nunca listan un volumen que no reconocen.

## Dónde cambia el código

[`Addons`](../../app/Dockyard/Addons/Addons.php) es la entrada y solo delega: `AddonLifecycle` crea, edita, inicia, detiene y elimina; `AddonCompose` escribe el compose y el sitio y ejecuta `docker compose`; `AddonAllocator` elige nombres, claves y puertos libres; `AddonRules` dice qué valores se aceptan; `AddonConnection`, cómo conectarse, y `AddonDatabases` crea y elimina las bases de datos de dentro. Los nombres `dockyard-addon-*` y el del sitio salen solo del modelo `Addon`, que también tiene las consultas (`findByKey()`, `findByName()`, `allByName()`): no hay una clase de registro aparte. La interfaz y los comandos no usan `Addons`: llegan a los complementos por `Dockyard` (`createAddon()`, `addonStatus()`…, en el trait [`ManagesAddons`](../../app/Dockyard/Concerns/ManagesAddons.php)).

Un complemento cuenta en los choques de puertos de los proyectos ([compose.md](compose.md#puertos-del-equipo)): lo que se mueve es el puerto del proyecto, nunca el del complemento.

Los comandos de la terminal (`dockyard addon …`) están en la [tabla de comandos](cli.md#los-comandos).
