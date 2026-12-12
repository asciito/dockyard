# Instalación

Qué Mac necesitas, cómo instalar Dockyard, cómo abrirlo mientras la app no esté firmada, cómo pasar a una versión nueva y cómo quitarlo del todo. Sirve a quien va a usar Dockyard por primera vez o quiere dejar el Mac como estaba.

## Requisitos

- **Un Mac con Apple silicon** (M1 o posterior). Dockyard no funciona en un Mac con Intel: el instalable es solo para arm64.
- **macOS 15 o posterior.** En un macOS anterior, Dockyard dice «Dockyard necesita macOS 15 o posterior» y «Actualiza macOS en Ajustes del Sistema → General → Actualización de software y vuelve a abrir Dockyard.», y se cierra sin hacer nada más.
- **Docker, si ya lo tienes, o nada.** Dockyard usa tu Docker o crea una máquina propia; qué motores sirven y qué pide la máquina de Dockyard al Mac está en [Docker](docker.md).
- **Conexión a internet y tu contraseña de administrador** la primera vez: el [asistente](../glosario.md#asistente) descarga con Homebrew lo que falta, y macOS pide la contraseña para instalar Homebrew, si no lo tienes, y el comando `dockyard`. Qué se instala en cada caso está en [Primer uso](primer-uso.md#qué-se-instala-según-el-modo).

No hace falta instalar nada antes: ni Homebrew, ni Docker, ni [mkcert](../glosario.md#mkcert).

## Descargar e instalar

1. Descarga el [DMG](../glosario.md#dmg) de la última versión desde la [página de versiones del repositorio](https://github.com/asciito/dockyard/releases). Se llama `Dockyard-<versión>-arm64.dmg`; por ejemplo, `Dockyard-0.1.0-arm64.dmg`.
2. Ábrelo y arrastra **Dockyard** a la carpeta **Aplicaciones**.
3. Quita la marca de cuarentena, como explica [Abrir una app sin firmar](#abrir-una-app-sin-firmar). Mientras la app no esté firmada, sin este paso macOS no la abre.
4. Abre Dockyard desde Aplicaciones. La primera vez se abre el asistente: sigue [Primer uso](primer-uso.md).

Deja la app en Aplicaciones. El comando `dockyard` y la opción de abrir Dockyard al iniciar sesión apuntan a la app donde está; si la mueves después, hay que volver a instalar el comando (ver [Actualizar](#actualizar)).

## Abrir una app sin firmar

Dockyard 0.1.0 todavía no está firmado con un certificado de desarrollador de Apple ni pasó la [notarización](../glosario.md#notarizacion). macOS marca con la [cuarentena](../glosario.md#cuarentena) todo lo que descargas, y [Gatekeeper](../glosario.md#gatekeeper) revisa las apps con esa marca al abrirlas. Con una app sin firma, el aviso dice que la app «está dañada y no se puede abrir» y ofrece moverla a la Papelera. La app no está dañada: es lo que macOS dice de una app que no puede verificar.

En versiones anteriores de macOS, Control-clic → **Abrir** dejaba abrirla igualmente. macOS 15 quitó ese atajo. Lo que funciona es quitar la marca de cuarentena a la app, desde la Terminal:

```bash
xattr -dr com.apple.quarantine /Applications/Dockyard.app
```

- `xattr` cambia los atributos extendidos de un archivo. `-d com.apple.quarantine` borra el atributo de la cuarentena y `-r` lo hace con todo lo que hay dentro de la app.
- Solo afecta a Dockyard: Gatekeeper sigue revisando lo demás. Pero a Dockyard ya no lo revisa, así que hazlo solo con un DMG descargado de la página de versiones del repositorio.
- Hay que repetirlo con cada versión nueva: la copia nueva llega con su propia marca.

Esta sección desaparecerá cuando la app esté firmada y notarizada: entonces macOS la abrirá a la primera, como cualquier otra.

## Actualizar

Dockyard todavía no busca versiones nuevas: el actualizador está apagado hasta que la app esté firmada, porque macOS solo deja actualizarse sola a una app firmada. Para pasar a una versión nueva, reemplaza la app a mano:

1. Sal de Dockyard con **Salir** en la barra de menús, que detiene antes lo que está en marcha (ver [Cerrar y salir](uso-diario.md#cerrar-y-salir)).
2. Descarga el DMG nuevo y arrastra **Dockyard** a **Aplicaciones**. Cuando macOS pregunte, elige **Reemplazar**.
3. Vuelve a quitar la marca de cuarentena con el comando de [Abrir una app sin firmar](#abrir-una-app-sin-firmar).
4. Abre Dockyard.

**Tus datos se quedan.** Los proyectos, los [complementos](../glosario.md#complemento) y los ajustes viven en `~/.dockyard`, no dentro de la app. La [base del registro](../glosario.md#base-del-registro) se pone al día sola la primera vez que la usa la versión nueva, ya sea la app o el comando `dockyard`.

**El comando `dockyard`.** Si el comando instalado ya no coincide con el de la versión nueva, Ajustes → «Entorno», fila «Comando dockyard», dice «El comando de /usr/local/bin/dockyard es de otra versión de Dockyard. Reinstálalo para ponerlo al día.» y ofrece «Reinstalar…». `dockyard doctor` avisa de lo mismo. Si moviste o renombraste la app, el comando falla con «The Dockyard app this command was installed from is no longer there.»: reinstálalo igual. Cómo se instala: [CLI](cli.md#instalar-el-comando).

**No vuelvas a una versión anterior.** Una vez que la versión nueva puso al día la base del registro, una copia más antigua no sabe usarla: el comando `dockyard` se niega con «This copy of Dockyard is older than its database.».

## Desinstalar

Dockyard deja piezas fuera de la app: la carpeta `~/.dockyard`, la confianza en su [CA local](../glosario.md#ca-local), el comando `dockyard`, el [elemento de inicio](../glosario.md#elemento-de-inicio), lo que creó en Docker y las [fórmulas de Homebrew](../glosario.md#formula-de-homebrew) que instaló. Para dejar el Mac como estaba, sigue este orden: las tres primeras cosas se hacen desde la propia app, y la lista de fórmulas está dentro de `~/.dockyard`.

Si crees que volverás, guarda antes una copia de tus datos: [Respaldar](datos-y-respaldo.md#respaldar).

### 1. Desde Dockyard, antes de salir

1. **Que no se abra al iniciar sesión.** En Ajustes → «Preferencias», desmarca «Abrir Dockyard al iniciar sesión» y pulsa «Guardar cambios». Así se borra el [LaunchAgent](../glosario.md#launchagent) que lo abre.
2. **Quitar la confianza en la CA.** En Ajustes → «Entorno», fila «Autoridad certificadora local», pulsa «Eliminar…» y confirma. macOS y Firefox dejan de confiar en ella y se borra con los certificados que firmó. Más en [La CA local y la confianza](https-y-dominios.md#la-ca-local-y-la-confianza).
3. **Eliminar la máquina de Dockyard**, si la usas ([modo administrado](../glosario.md#modos-del-entorno)). Salir de Dockyard no la detiene, así que no basta con borrar su carpeta. En Ajustes → «Entorno de contenedores»:
   1. «Cambiar…», elige «Usar mi Docker» y pulsa «Cambiar». No hace falta que tengas otro Docker.
   2. La tarjeta muestra «Máquina de Dockyard: Existe, pero no se usa.». Pulsa «Eliminar…» y confirma. Se borran sus contenedores, imágenes y volúmenes, con los datos de los complementos.

### 2. Salir

Pulsa **Salir** en la barra de menús. Detiene los proyectos, los complementos y el [router](../glosario.md#router) antes de cerrar la app (ver [Cerrar y salir](uso-diario.md#cerrar-y-salir)).

### 3. Lo que queda en tu Docker

Solo si usabas tu propio Docker (modo externo). Con la máquina de Dockyard, todo esto se borró con ella.

Al salir, con «Detener todo al cerrar Dockyard» activado (viene así), Dockyard quita los contenedores, pero deja los volúmenes con datos y la [red compartida](../glosario.md#red-compartida). Bórralos si no los quieres:

```bash
docker volume rm dockyard_caddy_data dockyard_caddy_config   # lo que guardó el router: certificados y configuración
docker volume ls --filter name=dockyard-addon-   # los datos de cada complemento
docker volume rm dockyard-addon-<clave>-data     # uno por complemento: borra su base de datos
docker network rm dockyard
```

Los volúmenes de tus proyectos llevan el nombre de cada proyecto (`docker volume ls` los lista). Las imágenes que descargó o construyó Dockyard se ven con `docker image ls` y se quitan con `docker image rm`.

### 4. Las fórmulas de Homebrew

Dockyard apunta en `~/.dockyard/homebrew.json` las fórmulas que instaló él, y solo esas. Míralas antes de borrar la carpeta:

```bash
cat ~/.dockyard/homebrew.json
brew uninstall <fórmulas>
```

Quita solo las que no uses para otra cosa: `docker` o `mkcert`, por ejemplo, pueden servirte sin Dockyard. Dockyard no apunta si instaló Homebrew; si quieres quitarlo también, sigue las instrucciones de Homebrew.

### 5. El comando `dockyard`

```bash
sudo rm /usr/local/bin/dockyard
```

### 6. La app

Arrastra `Dockyard` de Aplicaciones a la Papelera.

### 7. Las carpetas de datos

```bash
rm -rf ~/.dockyard
rm -rf ~/Library/Application\ Support/Dockyard
```

- `~/.dockyard` es el [home de Dockyard](../glosario.md#home-de-dockyard): la base del registro, la CA con su llave, los certificados, los logs y, si la creaste, la máquina de Dockyard.
- `~/Library/Application Support/Dockyard` es la carpeta de datos de la app: la caché, el log de la app y la apariencia y el tamaño de la ventana.

Si en el paso 1 no pudiste desmarcar el inicio de sesión, borra también su LaunchAgent:

```bash
rm ~/Library/LaunchAgents/mx.aydev.dockyard.login.plist
```

Y si no pudiste eliminar la CA desde la app, abre Acceso a Llaveros, busca «mkcert» en el llavero de inicio de sesión y elimina ese certificado.

Qué guarda Dockyard en cada sitio, por dentro: [persistencia.md](../arquitectura/persistencia.md#fuera-del-home).
