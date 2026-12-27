# Complementos

Qué [complementos](../glosario.md#complemento) ofrece Dockyard (bases de datos, caché, almacenamiento [S3](../glosario.md#s3) y un capturador de correo), cómo se crean y cómo conectas tus [proyectos](../glosario.md#proyecto) a ellos. Sirve a quien usa la app o el comando `dockyard`.

Cada complemento es un contenedor propio, con sus credenciales, su puerto y sus datos. Todos están en la [red compartida](../glosario.md#red-compartida) `dockyard`, así que cualquier proyecto los alcanza por su nombre. Puedes tener varios del mismo tipo. La página **Complementos** muestra cada uno en su tarjeta:

![Lista de complementos: cache (Redis, detenido), mail (Mailpit) y main-db (PostgreSQL) en ejecución.](../imagenes/addons-list.png)

1. **«Agregar complemento».** Abre el diálogo para crear uno (ver [Crear un complemento](#crear-un-complemento)).
2. **El estado.** Aquí, «En ejecución».
3. **Reiniciar y detener.** Un complemento detenido muestra el botón para iniciarlo.
4. **«TablePlus».** Abre la conexión en tu cliente de base de datos (ver [Abrir en un cliente de base de datos](#abrir-en-un-cliente-de-base-de-datos)).

## El catálogo

| Tipo | Para qué | Versiones (la primera, por defecto) | Puertos | Credenciales |
|---|---|---|---|---|
| MySQL (`mysql`) | Base de datos relacional | 8.4.13, 9.7.4, 8.0.46 | 3306 | Base de datos, usuario, contraseña y contraseña de root |
| MariaDB (`mariadb`) | Base de datos compatible con MySQL | 11.8.10, 10.11.20 | 3306 | Base de datos, usuario, contraseña y contraseña de root |
| PostgreSQL (`postgres`) | Base de datos relacional avanzada | 17.12, 16.16, 15.20 | 5432 | Base de datos, usuario y contraseña |
| Redis (`redis`) | Caché, colas y sesiones | 7.4.12, 8.12.0 | 6379 | Contraseña |
| RustFS (S3) (`rustfs`) | Almacenamiento compatible con S3 | 1.0.7 | 9000 (API S3) y 9001 (consola) | *Access key*, *secret key* y bucket |
| Mailpit (`mailpit`) | Captura los correos que envían tus apps | v1.34.1 | 1025 (SMTP) y 8025 (web) | Ninguna |

Entre paréntesis va el tipo tal como lo escribes en la terminal. Los puertos son los del contenedor; en tu Mac, cada complemento publica los suyos (ver [Desde tu Mac](#desde-tu-mac)).

- **Redis** guarda sus datos en disco y pide contraseña.
- **RustFS** crea el bucket configurado al iniciar.
- **Mailpit** no tiene contraseña: cualquiera que llegue a su web ve los correos (ver [seguridad](seguridad.md#mailpit-no-tiene-autenticación)).

Cómo funciona por dentro: [arquitectura/complementos.md](../arquitectura/complementos.md).

## Crear un complemento

En la app, **Complementos → Agregar complemento**. Si aún no tienes ninguno, la página muestra el catálogo: pulsa un tipo para abrir el diálogo con él elegido.

![Diálogo Agregar complemento con el tipo, el nombre, la versión y el puerto.](../imagenes/addons-create.png)

1. **«Tipo».** MySQL, MariaDB, PostgreSQL, Redis, RustFS (S3) o Mailpit.
2. **«Nombre».** Opcional; es su host en la red.
3. **«Versión».** Una de la lista del tipo.
4. **«Puerto en tu Mac».** Donde lo alcanzan los programas de tu Mac. RustFS y Mailpit, que publican dos puertos, dicen cuál es: «Puerto en tu Mac (S3 API)», «Puerto en tu Mac (SMTP)».

| Campo | Qué pones |
|---|---|
| Tipo | Uno del catálogo. |
| Nombre (opcional) | Su host en la red. Sin nombre toma el del tipo (`mysql`) o, si está usado, `mysql-1`, `mysql-2`… |
| Versión | Una de la lista. |
| Puerto en tu Mac | El puerto principal en `127.0.0.1`. Viene propuesto el primero libre a partir del del contenedor (3306, 3307…). |
| Iniciar al agregar | Marcado de fábrica: lo inicia nada más crearlo. |

El nombre sigue la regla del [slug](../glosario.md#slug) y no puede coincidir con otro complemento ni con un proyecto: los dos son nombres en la misma red. Tampoco puede ser un nombre reservado (ver [proyectos](proyectos.md)). El puerto no puede ser uno del [router](../glosario.md#router), ni el de otro complemento, ni uno en el que ya escuche algo de tu Mac.

La creación es una [operación](../glosario.md#operacion) en segundo plano. Mientras dura, la página muestra una tarjeta provisional; si falla, la tarjeta dice por qué y ofrece «Ver registro» y «Descartar».

Docker tiene que estar en marcha: Dockyard comprueba que el complemento nuevo no vaya a arrancar sobre los datos de uno que eliminaste. Aunque repitas el nombre de uno eliminado cuyo volumen sigue en Docker, el nuevo usa un volumen propio y empieza vacío.

En la terminal:

```bash
dockyard addon create mysql                          # nombre, versión y puerto por defecto
dockyard addon create postgres --name=pg --tag=16.16 --port=5433 --start
```

Desde la terminal no se inicia salvo con `--start`. `--tag` acepta cualquier etiqueta de la imagen, no solo las de la lista. `--port` fija solo el puerto principal; el de la consola de RustFS y la web de Mailpit se eligen solos.

## Credenciales

Al crearlo, Dockyard rellena las credenciales: `dockyard` como base de datos, usuario y bucket, y contraseñas aleatorias de 24 letras y dígitos. Las cambias en la pestaña **Ajustes** del complemento.

| Campo | Admite |
|---|---|
| Base de datos | Letras, dígitos y `_`, hasta 64 |
| Usuario | Letras, dígitos, `.`, `-` y `_`, hasta 64 |
| Bucket | De 3 a 63 minúsculas, dígitos, `.` o `-` |
| Contraseñas | Hasta 128 caracteres, sin espacios, comillas, `$` ni barras invertidas |

RustFS pide además al menos 3 caracteres en la *access key* y 8 en la *secret key*.

**Cambiar las credenciales de una base de datos con datos no las cambia dentro.** MySQL, MariaDB y PostgreSQL crean el usuario y la contraseña solo cuando inician con los datos vacíos. Si ya tiene datos, usa «Reiniciar datos» (lo borra todo) o cámbialas con SQL.

Las credenciales se guardan en claro en tu Mac (ver [seguridad](seguridad.md#las-credenciales-de-los-complementos-se-ven)).

## Conectar un proyecto

Pulsa el nombre del complemento o «Conexión» en su tarjeta. La pestaña **Conexión** tiene dos vistas: «Desde contenedores» y «Desde tu Mac». Cada una muestra el host, el puerto, las credenciales, la consola web si la hay y la URL de conexión, cada valor con su botón para copiarlo. Las contraseñas y la URL se ocultan hasta que pulsas el ojo. La contraseña de root de MySQL y MariaDB no sale aquí, porque no es para conectar una app: está en [**Bases de datos**](#el-administrador).

Debajo va el bloque `.env` listo para pegar, con los nombres de variables de Laravel.

![Panel de conexión de main-db con las pestañas Desde contenedores y Desde tu Mac, los datos de conexión y el bloque .env.](../imagenes/addon-connection.png)

1. **«Desde contenedores» y «Desde tu Mac».** Cambian entre las dos formas de conectarse.
2. **El bloque `.env`.** Con «Copiar» para llevarlo entero.
3. **Los datos de conexión.** «Host», «Puerto», «Base de datos», «Usuario», «Contraseña» y «URL de conexión», cada uno con su botón para copiarlo.
4. **«TablePlus».** En la cabecera del panel, abre la conexión en tu cliente de base de datos.

### Desde contenedores

El host es el nombre del complemento y el puerto, el del contenedor. Por ejemplo, un MySQL llamado `mysql`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=dockyard
DB_USERNAME=dockyard
DB_PASSWORD=la-contraseña-del-complemento
```

Cualquier contenedor de la red `dockyard` llega así, sea o no de un proyecto registrado. De un proyecto registrado, Dockyard conecta a esa red el servicio web y los que tienen subdominio o son un servidor de Vite. Otro servicio que necesite el complemento (una cola, un *worker*) tiene que unirse a la red en el [override personalizado](../glosario.md#override-personalizado) (ver [personalización](personalizacion.md#override-personalizado)).

Para un proyecto que no está registrado en Dockyard, la vista te da lo que tienes que añadir a su compose:

```yaml
services:
  app:
    networks: [default, dockyard]

networks:
  dockyard:
    external: true
```

### Desde tu Mac

Para un [cliente de base de datos](../glosario.md#cliente-de-base-de-datos), `artisan` fuera de Docker o cualquier programa de tu Mac. El host es `127.0.0.1` y el puerto, el publicado (el que ves en la tarjeta). Los complementos solo escuchan en `127.0.0.1`: otros equipos de tu red no llegan a ellos.

### Qué variables trae el bloque

| Tipo | Variables |
|---|---|
| MySQL, MariaDB, PostgreSQL | `DB_CONNECTION` (`mysql`, `mariadb` o `pgsql`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |
| Redis | `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD` |
| RustFS | `FILESYSTEM_DISK=s3`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION=us-east-1`, `AWS_BUCKET`, `AWS_ENDPOINT` y `AWS_USE_PATH_STYLE_ENDPOINT=true` |
| Mailpit | `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT` |

RustFS y Mailpit no tienen URL de conexión.

### Desde la terminal

```bash
dockyard addon show mysql          # credenciales, consola y conexión desde los contenedores y desde el Mac
dockyard addon show mysql --json   # lo mismo, en JSON
dockyard addon list                # todos, con su versión, sus puertos y su estado
```

`addon show` da lo mismo que la pestaña Conexión: las dos formas de conectarse, cada una con su host, su puerto, su URL y su bloque `.env`. En una base de datos da además cómo entrar como administrador y en cada una de sus [bases de datos](#varias-bases-de-datos), con el usuario, la contraseña y las dos URL.

### El administrador

El administrador tiene todos los permisos sobre todas las bases de datos del complemento. En MySQL y MariaDB es `root`, con su propia contraseña. En PostgreSQL es el usuario del complemento (`dockyard`), que la imagen crea como superusuario. Úsalo para administrar el servidor, no para conectar una app.

Está al final de la pestaña **Bases de datos**: en MySQL y MariaDB, con su contraseña y su URL desde tu Mac, ocultas hasta que pulsas el ojo, y un botón que abre tu [cliente de base de datos](#abrir-en-un-cliente-de-base-de-datos) como `root`. La contraseña se cambia en **Ajustes**, con el límite de todas las [credenciales](#credenciales). En la terminal sale con `dockyard addon show`.

## Varias bases de datos

Un complemento de MySQL, MariaDB o PostgreSQL empieza con una base de datos. Puedes crear más dentro, una por proyecto por ejemplo, sin otro contenedor. Están en la pestaña **Bases de datos** del complemento. Crear y eliminar piden que esté en marcha; ver las credenciales, no.

![Bases de datos del complemento mysql: la inicial, blog y shop con sus usuarios, y el administrador root con su contraseña oculta.](../imagenes/addon-databases.png)

1. **«Crear base de datos».** Pide el nombre y el usuario. Vacío, el usuario es el del complemento; uno nuevo recibe una contraseña generada.
2. **Cada base de datos.** Con su usuario. «Inicial» es la que trae el complemento.
3. **Sus acciones.** La llave muestra su conexión, con el mismo contenido que la pestaña **Conexión**; la tabla la abre en tu cliente de base de datos, y la papelera la elimina con sus datos, después de preguntar.
4. **[El administrador](#el-administrador).** Con el botón que abre tu cliente con sus credenciales.

En la terminal:

```bash
dockyard db create mysql shop               # la base shop, para el usuario del complemento
dockyard db create mysql blog --user=blog   # la base blog, para el usuario blog
dockyard db list mysql                      # las bases y sus usuarios; sin nombre, las de todos
dockyard db remove mysql blog               # borra la base con sus datos; pregunta antes
dockyard addon show mysql                   # la contraseña y las URL de cada una
```

- **El usuario** recibe todos los permisos sobre esa base y sobre ninguna otra. Si no das uno (`--user` en la terminal) es el del complemento, que conserva su contraseña. Si es nuevo, Dockyard lo crea con una contraseña aleatoria; con `--password` te pide una en la terminal, sin mostrarla; en la app siempre es generada. Si ya lo creó Dockyard para otra base, solo suma los permisos y conserva su contraseña.
- **Los nombres** siguen las reglas de las [credenciales](#credenciales), con el límite de cada motor: 64 caracteres para una base y 32 para un usuario en MySQL, 64 para los dos en MariaDB y 63 en PostgreSQL.
- **Nada se sobrescribe.** Si la base ya existe, o el usuario existe y no lo creó Dockyard, falla sin cambiar nada. Si un paso falla a medias, deshace lo que hizo o dice qué quedó.
- **Al eliminar una base** se borra también su usuario si lo creó Dockyard y no lo usa otra. La pregunta dice si el usuario se va con ella. PostgreSQL desconecta antes a quien esté dentro. La base con la que empieza el complemento no se elimina así: va con los datos de todo el complemento. Las que creaste con SQL no aparecen en la lista ni se eliminan desde Dockyard.
- **Si cambiaste las credenciales** en Ajustes después de crear los datos, el servidor conserva las primeras y Dockyard no puede entrar como administrador: crear o eliminar falla y lo dice. Vuelve a poner las primeras o reinicia los datos.

## Consolas web

RustFS y Mailpit tienen [consola web](../glosario.md#consola-web) en `<nombre>.localhost`: la de RustFS en `/rustfs/console/`. Con el complemento en marcha, ábrela con «Abrir» en la tarjeta o con «Consola» o «Web» en el panel. Va por HTTPS si existe la [CA local](../glosario.md#ca-local) (ver [HTTPS y dominios](https-y-dominios.md#la-ca-local-y-la-confianza)); si no, por HTTP.

La consola pasa por el router: el complemento funciona sin él, pero su consola no.

## Abrir en un cliente de base de datos

Las tarjetas y el panel de las bases de datos llevan un botón con el nombre de tu cliente. Lo pulsas, confirmas y el cliente se abre ya conectado desde tu Mac, con las credenciales del complemento. En la pestaña **Bases de datos** puedes abrir cada base con su usuario o, en MySQL y MariaDB, entrar [como administrador](#el-administrador). Solo funciona con el complemento en marcha.

| Cliente | Abre |
|---|---|
| [TablePlus](../glosario.md#tableplus) | MySQL, MariaDB, PostgreSQL y Redis |
| Sequel Ace | MySQL y MariaDB |
| Postico 2 | PostgreSQL |

Si tu cliente no abre ese tipo, el botón no aparece. Si no está instalado, Dockyard te ofrece descargarlo de su sitio oficial. Qué cliente se usa y cuál gana si no eliges ninguno está en [Ajustes](ajustes.md#aplicaciones).

## Iniciar y detener

Cada tarjeta y el panel tienen los botones para iniciar, detener y reiniciar. Cada acción corre en segundo plano y su salida queda en la pestaña **Registro**, en «Actividad», junto al registro del contenedor. Desde ahí puedes cancelar una acción en curso.

- **[Iniciar al abrir Dockyard](../glosario.md#iniciar-al-abrir)**, en la pestaña Ajustes, hace que el complemento se inicie al abrir la app, antes que los proyectos marcados (ver [uso diario](uso-diario.md#al-abrir-dockyard)).
- Al salir de Dockyard con «Detener todo al cerrar Dockyard» activado, los complementos se detienen con todo lo demás (ver [uso diario](uso-diario.md#cerrar-y-salir)).
- Detener un complemento borra su contenedor, pero no sus datos.
- Si su contenedor falla y Docker lo vuelve a iniciar cada vez, el complemento queda en «Parcial» y dice «Se reinicia en bucle». La pestaña **Registro** muestra por qué falla, y puedes detenerlo mientras lo arreglas.

En la terminal:

```bash
dockyard addon up mysql          # o start
dockyard addon down mysql        # o stop
dockyard addon restart mysql
dockyard addon up mysql redis    # varios, también con down y restart
dockyard autostart --addon=mysql        # iniciarlo al abrir Dockyard
dockyard autostart --addon=mysql --off  # dejar de hacerlo
```

## Cambiar el nombre, la versión o los puertos

En la pestaña **Ajustes** del complemento cambias el nombre (su host en la red), la versión, los puertos y las credenciales. Si está en marcha, el botón es «Guardar y reiniciar»: Dockyard lo reinicia para aplicar los cambios.

![Ajustes del complemento main-db: puerto, iniciar al abrir Dockyard y eliminar.](../imagenes/addon-settings.png)

1. **«Puerto en tu Mac».** El puerto publicado en `127.0.0.1`.
2. **«Iniciar al abrir Dockyard».** Lo inicia al abrir la app, antes que los proyectos marcados.
3. **«Eliminar».** En la cabecera del panel (ver [Reiniciar los datos y eliminar](#reiniciar-los-datos-y-eliminar)).

- **El nombre** cambia su host en la red y el dominio de su consola. Actualiza el `.env` de los proyectos que lo usan.
- **La versión** cambia la imagen y conserva los datos, con un aviso según el tipo: PostgreSQL no abre datos de otra versión mayor (reinicia los datos o exporta e importa); en MySQL y MariaDB, subir de versión actualiza los datos sin vuelta atrás y bajar puede impedir que inicie. En Redis, RustFS y Mailpit los datos valen entre versiones.
- **Los puertos** siguen las mismas reglas que al crearlo.

## Reiniciar los datos y eliminar

**Reiniciar datos**, al final de la pestaña Ajustes, borra el volumen del complemento con todo lo que tiene, también las [bases de datos](#varias-bases-de-datos) que creaste dentro y sus usuarios, y lo vuelve a iniciar vacío, con las credenciales que tiene en Dockyard. Pregunta antes. No se puede deshacer.

**Eliminar**, en el panel, lo detiene y borra su contenedor, su puerto y su configuración. Los proyectos que lo usan dejan de alcanzarlo, y Dockyard olvida sus credenciales, también las de sus bases de datos. El diálogo tiene la casilla «Borrar también los datos»:

- **Sin marcar**, el volumen se queda en Docker. Pasa a ser un [volumen sin dueño](../glosario.md#volumen-sin-dueno): lo ves y lo borras en Ajustes (ver [datos y respaldo](datos-y-respaldo.md#volúmenes-sin-dueño)).
- **Marcada**, el volumen se borra con todo lo que tiene.

Si Docker no logra detenerlo, no se elimina nada y el complemento sigue como estaba. Con Docker apagado se elimina igualmente.

En la terminal:

```bash
dockyard addon reset mysql            # pregunta antes
dockyard addon remove mysql           # o rm; conserva el volumen
dockyard addon remove mysql --purge   # borra también los datos; pregunta antes
```

`--force` no pregunta (ver [CLI](cli.md#lo-que-borra-pregunta-antes)).

## Límites

- **Desde la terminal no se editan.** El nombre, la versión, los puertos y las credenciales solo se cambian en la app. `dockyard addon` crea, inicia, detiene, reinicia, reinicia los datos y elimina, y `dockyard db` crea y elimina [bases de datos](#varias-bases-de-datos).
- **Solo en tu Mac.** Los puertos se publican en `127.0.0.1`. «Exponer en la red local» no los alcanza: solo afecta a los sitios.
- **Su configuración la escribe Dockyard.** No admite un override personalizado ni archivos de configuración propios del motor (`my.cnf`, `postgresql.conf`…). Lo que cambies a mano en su compose se pierde.
- **Las credenciales no cambian dentro de una base con datos** (ver [Credenciales](#credenciales)).
- **En un choque de puertos, se mueve el proyecto.** Si un proyecto publica el mismo puerto que un complemento, Dockyard propone mover el del proyecto, nunca el del complemento (ver [proyectos](proyectos.md)).
- **Al cambiar de entorno de contenedores, los datos no viajan.** Los complementos se vuelven a crear vacíos en el Docker nuevo (ver [Docker](docker.md)).
