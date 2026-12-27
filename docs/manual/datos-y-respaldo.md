# Datos y respaldo

Dónde guarda Dockyard lo tuyo, qué deja fuera de su carpeta y cómo respaldarlo y restaurarlo. Sirve a quien quiere guardar una copia de su instalación, llevarla a otro Mac o recuperarse de una base dañada.

## La carpeta de datos

Todo lo que Dockyard sabe de tus [proyectos](../glosario.md#proyecto) y [complementos](../glosario.md#complemento) vive en una carpeta: el [home de Dockyard](../glosario.md#home-de-dockyard), `~/.dockyard`. La app y el comando `dockyard` leen y escriben la misma, así que lo que cambias en uno lo ve el otro, con la app abierta o cerrada.

A grandes rasgos, dentro hay:

| Qué | Dónde |
|---|---|
| Los proyectos, sus [servicios](../glosario.md#servicio) y los complementos, con sus credenciales | `dockyard.sqlite`, la [base del registro](../glosario.md#base-del-registro) |
| Los ajustes | `config.json` |
| Los [composes generados](../glosario.md#compose-generado) | `composes/` |
| Tus personalizaciones: el [override personalizado](../glosario.md#override-personalizado), las [directivas de Caddy](../glosario.md#directivas-personalizadas) y los [ajustes del túnel](personalizacion.md#ajustes-del-túnel) de cada proyecto | `custom/` |
| Las [definiciones de los contenedores](personalizacion.md#las-definiciones-de-los-contenedores), que puedes editar | `stubs/` |
| La [CA local](../glosario.md#ca-local) y los certificados | `router/certs/` |
| Lo que Dockyard genera para el [router](../glosario.md#router), los overrides y los complementos | `router/`, `overrides/`, `addons/` |
| El estado y el registro de cada [operación](../glosario.md#operacion) | `state/` y `logs/` |
| En [modo administrado](../glosario.md#modos-del-entorno), la [máquina de Dockyard](../glosario.md#maquina-administrada): su disco, con las imágenes, los contenedores y los volúmenes | `colima/` |
| Las fórmulas de Homebrew que instaló Dockyard | `homebrew.json` |
| Archivos que solo viven mientras dura un paso: el paquete de Homebrew que se instala o el certificado desechable con que se crea la CA | `tmp/` |

La carpeta y lo que contiene son solo tuyos (`0700` las carpetas, `0600` los archivos): llevan credenciales en claro. Lo que Dockyard genera (`router/`, `overrides/`) se sobrescribe; lo tuyo va en `custom/` (ver [personalización](personalizacion.md)).

Cómo funciona por dentro, con el árbol completo y quién escribe cada archivo: [arquitectura/persistencia.md](../arquitectura/persistencia.md#qué-hay-dentro).

### Usar otra carpeta

Dockyard usa otra carpeta si la variable `DOCKYARD_HOME` está en el entorno con el que se abre. Tiene que ser una ruta absoluta:

```bash
open --env DOCKYARD_HOME=/Volumes/Datos/dockyard -a Dockyard
```

- Vale solo para esa vez: abierto desde el Finder, el Dock o al iniciar sesión, Dockyard usa `~/.dockyard`.
- El comando `dockyard` usa la carpeta que tenía la app al instalarlo. Si cambias de carpeta, vuelve a instalarlo desde Ajustes (ver [el comando dockyard](cli.md#instalar-el-comando)). Una `DOCKYARD_HOME` definida en la terminal gana sobre esa.
- Una carpeta nueva empieza vacía: el asistente vuelve a salir y, en modo administrado, no ve la máquina de la otra carpeta.

## Fuera de la carpeta

Algunas piezas no están en `~/.dockyard`. No hace falta respaldarlas, pero conviene saber que existen, por ejemplo al [desinstalar](instalacion.md#desinstalar):

| Qué | Dónde |
|---|---|
| La caché y las sesiones de la app, su registro (`storage/logs/`), la apariencia y el tamaño de la ventana | `~/Library/Application Support/Dockyard` |
| El [LaunchAgent](../glosario.md#launchagent) que abre Dockyard al iniciar sesión, si lo activaste | `~/Library/LaunchAgents/mx.aydev.dockyard.login.plist` |
| El comando `dockyard` | `/usr/local/bin/dockyard` |
| La confianza en la CA local | El [llavero](../glosario.md#llavero) de inicio de sesión y, si usas Firefox, su almacén de certificados |
| Los volúmenes de Docker: los datos de los complementos (`dockyard-addon-<clave>-data`), los de tus proyectos y los certificados que Caddy guarda (`dockyard_caddy_data`) | Tu Docker. En modo administrado, dentro de la máquina de Dockyard (`~/.dockyard/colima/`) |
| La red `dockyard` y las imágenes que construye Dockyard | Tu Docker, o la máquina de Dockyard |
| Las herramientas que instaló Dockyard (`colima`, `docker`, `mkcert`…) | Homebrew. La lista está en `~/.dockyard/homebrew.json` |

Tus carpetas de proyecto nunca están dentro de `~/.dockyard`: Dockyard solo guarda su ruta.

## Respaldar

Dockyard no hace copias por su cuenta. Lo que hay que guardar es lo que no se puede reconstruir:

- la base del registro, `dockyard.sqlite`;
- los ajustes, `config.json`;
- los composes generados, `composes/`;
- tus personalizaciones, `custom/`, y `stubs/` si editaste alguna definición;
- la CA local, `router/certs/ca/`.

Lo demás (los sitios del router, los overrides, los composes de los complementos, los registros) Dockyard lo vuelve a escribir desde la base, y `cache/` es la caché de las [herramientas](cli.md#herramientas), que se vuelve a descargar. Lo más sencillo es copiar la carpeta entera, salvo `colima/` y `cache/`.

**No copies la base como un archivo cualquiera con la app abierta.** Las últimas escrituras pueden estar aún en `dockyard.sqlite-wal` y no en `dockyard.sqlite` (la base usa [WAL](../glosario.md#wal)). Una copia a medias de los dos puede no casar. Hay dos formas seguras.

**Con la app abierta,** pide la copia de la base a `sqlite3`, que viene con macOS, y copia el resto aparte:

```bash
mkdir -m 700 -p ~/Respaldos/dockyard
rsync -a --exclude colima --exclude cache --exclude 'dockyard.sqlite*' ~/.dockyard/ ~/Respaldos/dockyard/
sqlite3 ~/.dockyard/dockyard.sqlite ".backup '$HOME/Respaldos/dockyard/dockyard.sqlite'"
```

**Con todo cerrado,** sal de Dockyard desde la barra de menús, espera a que se cierre y comprueba que no queda ningún comando `dockyard` en marcha. Al cerrarse, la base recoge las escrituras pendientes y basta con copiar la carpeta:

```bash
rsync -a --exclude colima --exclude cache ~/.dockyard/ ~/Respaldos/dockyard/
```

Ten en cuenta:

- **Time Machine y las carpetas sincronizadas** copian por su cuenta, también con la app abierta, y pueden quedarse sin las últimas escrituras. Para una copia fiable, usa una de las dos formas de arriba.
- **El respaldo lleva credenciales en claro.** Guárdalo donde solo tú puedas leerlo.
- **`colima/` no se respalda así.** Es el disco de la máquina de Dockyard, de varios GB, y cambia mientras está en marcha. Si se pierde, el asistente vuelve a crear la máquina.
- **Los datos de los complementos no están en la carpeta,** sino en volúmenes de Docker. Respáldalos con la herramienta de cada motor, por ejemplo `mysqldump` o `pg_dump`, con el host, el puerto y las credenciales que da `dockyard addon show <nombre>` (ver [complementos](complementos.md#conectar-un-proyecto)).

Cómo funciona por dentro: [arquitectura/persistencia.md](../arquitectura/persistencia.md#cómo-se-respalda).

## Restaurar

Si la base no se puede leer, la app ofrece restaurar una copia ella misma (ver [Recuperar el registro](#recuperar-el-registro)). Si se lee, o quieres volver a un respaldo completo, hazlo a mano:

1. Sal de Dockyard desde la barra de menús y espera a que se cierre. Comprueba que no queda ningún comando `dockyard` en marcha.
2. Borra `dockyard.sqlite-wal` y `dockyard.sqlite-shm`, si existen: son de la base que vas a sustituir, y SQLite los aplicaría sobre la copia.
3. Pon el respaldo en su sitio y deja la base solo para ti:

    ```bash
    rm -f ~/.dockyard/dockyard.sqlite-wal ~/.dockyard/dockyard.sqlite-shm
    rsync -a ~/Respaldos/dockyard/ ~/.dockyard/
    chmod 600 ~/.dockyard/dockyard.sqlite
    ```

4. Abre Dockyard y ejecuta `dockyard router sync`: reescribe los sitios del router y los composes de los complementos desde la base. Los overrides de cada proyecto se reescriben al iniciarlo.

Una copia de un Dockyard anterior se actualiza sola al abrirla. Una de un Dockyard más reciente no se usa: actualiza Dockyard antes.

**En otro Mac,** además:

- tus carpetas de proyecto tienen que estar en las mismas rutas;
- vuelve a confiar en la CA desde Ajustes («Confiar…»): la confianza vive en el llavero de cada Mac, no en la carpeta (ver [La CA local y la confianza](https-y-dominios.md#la-ca-local-y-la-confianza));
- en modo administrado, el asistente crea la máquina de nuevo;
- los datos de los complementos vuelven desde tus volcados.

## Recuperar el registro

Si `dockyard.sqlite` no se puede leer (un disco que falla, una copia a medias, un archivo que no es una base), la ventana solo muestra una pantalla: «No se puede leer la base de Dockyard», con el error de SQLite debajo. Mientras tanto:

- El panel de la barra de menús dice «No se puede leer la base» y solo ofrece «Abrir Dockyard…» y «Salir».
- Los comandos `dockyard` fallan con «Dockyard cannot read its database».
- Salir detiene el router, pero no los proyectos ni los complementos: sin la base, Dockyard no sabe cuáles son. Si hace falta, detenlos con `docker compose down`.

La pantalla ofrece dos salidas:

- **«Restaurar una copia…»** abre el selector de archivos para que elijas un respaldo de `dockyard.sqlite`. Dockyard comprueba la copia antes de usarla y no la modifica. Si no sirve, lo dice y no cambia nada: «La copia está dañada: …», «El archivo no es una base de datos de Dockyard.» o «La copia viene de un Dockyard más reciente. Actualiza Dockyard para restaurarla.».
- **«Empezar de cero…»** crea un registro vacío, tras confirmar «¿Empezar con un registro vacío?». Dockyard olvida tus proyectos y complementos. Tus carpetas, sus contenedores y los volúmenes no se tocan, pero los contenedores que sigan en marcha quedan fuera de «Detener todo», y los volúmenes de los complementos pasan a ser [volúmenes sin dueño](#volúmenes-sin-dueño).

En los dos casos, la base dañada no se borra: se guarda junto a la original como `dockyard.damaged-<fecha>.sqlite`, por si queda algo que rescatar. Al terminar, la ventana vuelve a Proyectos, dice dónde quedó la base dañada y Dockyard rehace los sitios y los composes de los complementos.

Cómo funciona por dentro: [arquitectura/persistencia.md](../arquitectura/persistencia.md#una-base-que-no-se-puede-leer).

## Carpeta en iCloud o en red

La base del registro necesita un disco local: en un volumen de red, o en una carpeta que sincroniza un servicio en la nube, se puede dañar o quedarse bloqueada.

Ajustes lo vigila en la fila «Carpeta de datos» de la tarjeta «Entorno»:

- «En disco local: ~/.dockyard.» si todo está bien.
- Un aviso si la carpeta está en un volumen de red: «… está en un volumen de red. La base de Dockyard puede dañarse ahí.».
- Un aviso si la sincroniza iCloud Drive, Dropbox, OneDrive, Google Drive, Box o pCloud: «… está en una carpeta que sincroniza iCloud Drive. La base de Dockyard puede dañarse ahí.».

Las carpetas Escritorio y Documentos de iCloud no se reconocen, porque conservan sus rutas de siempre: no pongas ahí la carpeta de datos.

`~/.dockyard` está en tu carpeta de usuario, que no se sincroniza, así que el aviso solo sale si usas [otra carpeta](#usar-otra-carpeta). Para quitarlo, abre Dockyard sin `DOCKYARD_HOME` o con una carpeta de un disco local.

Cómo funciona por dentro: [arquitectura/persistencia.md](../arquitectura/persistencia.md#un-home-fuera-de-disco-local).

## Volúmenes sin dueño

Un [volumen sin dueño](../glosario.md#volumen-sin-dueno) es uno que creó Dockyard y cuyo dueño ya no está:

- el volumen de datos de un complemento que eliminaste sin «Borrar también los datos»;
- los volúmenes de un proyecto con compose generado que quitaste sin detenerlo («Dejar los contenedores en marcha»);
- los de los complementos, después de «Empezar de cero» en la [recuperación del registro](#recuperar-el-registro).

Dockyard los deja a propósito: pueden tener datos que quieras recuperar. Ocupan espacio hasta que los borras.

**En la app:** Ajustes → «Volúmenes sin dueño». La tabla dice el nombre de cada volumen y quién lo dejó («El complemento mysql», «El proyecto shop»). «Eliminar…» borra uno y «Eliminar todos…», todos; los dos piden confirmación y no se pueden deshacer. Si un contenedor aún usa el volumen, el borrado falla y la tarjeta lo dice.

![Tarjetas Mantenimiento y Volúmenes sin dueño, con dos volúmenes que dejaron un proyecto y un complemento.](../imagenes/settings-maintenance.png)

1. **La tabla de «Volúmenes sin dueño».** «Volumen» y quién lo dejó («Lo dejó»).
2. **«Eliminar…».** Borra el volumen de esa fila; «Eliminar todos…», en la cabecera, los borra todos.
3. **«Detener todo».** En «Mantenimiento», detiene todos los proyectos, los complementos y el router (ver [Ajustes](ajustes.md#mantenimiento)).

**En la terminal:**

```bash
dockyard volumes                          # los lista
dockyard volumes remove shop_node_modules # borra uno, tras preguntar
dockyard volumes remove --all             # borra todos
```

`--force` borra sin preguntar.

Solo aparecen volúmenes que Dockyard sabe suyos. Los demás volúmenes de tu Docker nunca se ofrecen: bórralos con `docker volume rm`.
