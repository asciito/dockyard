# Modelo de seguridad

Qué protege Dockyard, de quién se defiende y qué riesgos acepta a sabiendas. Para quien usa la app y quiere saber qué expone en su Mac y en su red, y qué puede hacer para reducirlo. Para avisar de un fallo, ver el final.

## Punto de partida

Dockyard es una herramienta de desarrollo local. Maneja piezas delicadas del equipo:

- una [CA local](../glosario.md#ca-local) en la que confía el sistema;
- un [router](../glosario.md#router) ([Caddy](../glosario.md#caddy)) en los puertos 80 y 443;
- Docker, que ejecuta los compose que registras;
- dos pasos con la contraseña de administrador: instalar el comando `dockyard` e instalar Homebrew, si falta;
- las credenciales de los [complementos](../glosario.md#complemento).

### En qué confía

| Confía en | Por qué |
|---|---|
| Tú y los procesos que corren con tu cuenta | Ya pueden hacer todo lo que hace Dockyard. Dockyard no intenta defenderse de ellos, salvo para que no **ganen** más de lo que tienen: permisos de administrador o salir de las carpetas de Dockyard. |
| El compose de cada [proyecto](../glosario.md#proyecto) que registras | Registrar un proyecto e iniciarlo es ejecutar su código con Docker. Un compose puede montar cualquier carpeta tuya. Dockyard no lo revisa por seguridad: tú decides qué registras. |
| Tu [override personalizado](../glosario.md#override-personalizado) y tus [directivas personalizadas](../glosario.md#directivas-personalizadas) | Los escribes tú. Las directivas se validan para no romper el router, no para filtrarlas. |
| Docker, [Colima](../glosario.md#colima) y las imágenes que usa Dockyard | Son la base. Sus versiones están fijadas para que no cambien sin una versión nueva de Dockyard (ver [Cadena de suministro](#cadena-de-suministro)). |

### De quién se defiende

| Quién | Qué podría intentar |
|---|---|
| Otro equipo de la misma red (la Wi-Fi de una cafetería, una oficina) | Llegar a tus apps en desarrollo, a Mailpit o a la consola de RustFS. |
| Una página web abierta en tu navegador | Hablar con el [panel](../glosario.md#panel) de Dockyard en `127.0.0.1` (también con *DNS rebinding*) para leer credenciales o registrar un compose suyo. |
| Otro usuario del mismo Mac | Leer `~/.dockyard` (composes, registros, credenciales) o dejar preparados archivos que Dockyard lea después. |
| Un contenedor de un proyecto | Salir hacia el equipo: robar secretos de Dockyard, hacer que abra un archivo o una dirección, o tirar la app con un compose hostil. |
| Un archivo de estado manipulado | Un archivo de `~/.dockyard` con valores que salgan de sus carpetas, inyecten configuración o lleguen a un comando con permisos de administrador. |
| Quien publique una imagen o un binario alterado | Cambiar lo que corre sin que nadie lo note. |

## Defensas

### La red

- El router escucha en los puertos 80 y 443 solo de `127.0.0.1` y `[::1]`: nadie más de tu red llega a él. El ajuste «Exponer en la red local» lo abre a todas las interfaces y está apagado de fábrica (ver [ajustes](ajustes.md)). Con Colima, el puerto se abre en todas las interfaces, pero Colima mismo rechaza las conexiones que no vienen del propio Mac ([loopback](../glosario.md#loopback)).
- Los complementos y el [servicio](../glosario.md#servicio) de [Vite](../glosario.md#vite) de los [composes generados](../glosario.md#compose-generado) publican sus puertos solo en `127.0.0.1`.
- Caddy no se fía de las cabeceras `X-Forwarded-*` de nadie.
- La API de administración de Caddy no sale de su contenedor.

### El panel

El panel es la app que se ve en las ventanas de Dockyard. Escucha en un puerto de `127.0.0.1` y solo responde a esas ventanas:

- Cada petición tiene que llevar una cookie con un secreto que cambia en cada arranque y que solo reciben las ventanas de la app. Sin ella, responde 403. Si algo sirve la app fuera de [NativePHP](../glosario.md#nativephp), también responde 403.
- Una página con *DNS rebinding* no tiene esa cookie: el navegador solo la envía a `localhost`.
- Las direcciones del panel solo aceptan nombres con letras minúsculas, dígitos y guiones, y una vista no deja cambiar desde el navegador el proyecto que muestra.

**Abrir el panel en un navegador** solo es posible al desarrollar Dockyard, y solo si se activa a propósito (ver [desarrollo](../guias/desarrollo.md)). La app que instalas no puede: arranca siempre en producción y sin depuración, y su paquete no lleva ninguna variable que lo active. Una comprobación del empaquetado falla si las lleva.

### Lo que la ventana puede abrir

- Las acciones de la ventana reciben un nombre de proyecto o de complemento, nunca una dirección: la dirección se arma en la app. Dockyard solo abre por su cuenta direcciones `http` o `https` de `localhost` y `*.localhost`, y las páginas de descarga de los clientes de base de datos y del authtoken de ngrok, que son direcciones `https` fijas; y la dirección pública de un proyecto compartido, que lee de su propio estado.
- El editor, la terminal y el cliente de base de datos salen de una lista cerrada (ver [Aplicaciones](ajustes.md#aplicaciones)). Un valor fuera de la lista vuelve al predeterminado.
- Los valores que llegan al JavaScript de la página se escapan siempre, para que un nombre o un compose no puedan inyectar código.
- El código que la app muestra resaltado (composes, configuración) se colorea en tu Mac con [Phiki](../glosario.md#phiki): nada sale del equipo.

### El estado en `~/.dockyard`

- Las carpetas son `0700` y los archivos `0600`: solo tu usuario los lee. Cada archivo nace ya con ese permiso, sin un momento en que otro usuario pueda abrirlo. La excepción es `shell/laravel.sh` (`0644`): lo leen los usuarios de los contenedores y no lleva secretos.
- Si Dockyard no encuentra tu carpeta de usuario, falla. Nunca usa en su lugar una carpeta compartida como `/tmp`, donde otro usuario podría crearla antes.
- Todo lo que lee se valida:
  - un registro con un nombre inválido, reservado o que no casa con su archivo se ignora;
  - los nombres de las [operaciones](../glosario.md#operacion) se validan antes de usarse como nombre de archivo;
  - lo que escribes tú y llega a un comando va donde no se puede leer como una opción.
- Los nombres que usa Dockyard están reservados (ver [proyectos](proyectos.md)): un proyecto no puede ocupar el [proyecto de Compose](../glosario.md#proyecto-de-compose) del router ni el de un complemento.
- El [nombre visible](../glosario.md#nombre-visible) de un proyecto se limpia al registrarlo y al editarlo: sin caracteres de control ni `\`. Así no rompe la configuración del router ni la de Compose.
- La clave de cifrado de la app es propia de cada instalación: se crea la primera vez que la abres, en `~/.dockyard/app.key` (`0600`), y no viaja en el paquete. Tampoco queda en él después: Dockyard no guarda su configuración en caché, porque esa caché acabaría dentro del paquete, legible por cualquier usuario del Mac.

### Docker y los proyectos

- Docker recibe solo una lista cerrada de variables de entorno (`PATH`, `HOME`, `USER`, `DOCKER_*`, `COMPOSE_*`, `BUILDKIT_*`, `BUILDX_*`, `LC_*` y pocas más). Ningún secreto de Dockyard llega a un compose, aunque el compose lo pida por su nombre.
- El compose de tu proyecto nunca se modifica: Dockyard añade su propio [override](../glosario.md#override).
- Los puertos de un compose solo se leen entre 1 y 65535: un rango enorme no agota la memoria de la app.
- La [sonda](../glosario.md#sonda) que mira si tu sitio responde no sigue redirecciones: una app no puede usarla para que Dockyard pida otras direcciones.
- El contenedor que captura las [miniaturas](../glosario.md#miniatura) corre sin privilegios, sin capacidades, en solo lectura y sin montar nada del Mac. Entrega la imagen por su salida y la app la escribe.
- Ningún contenedor de Dockyard monta el socket de Docker.

### Certificados

- Caddy solo firma certificados [*on demand*](../glosario.md#certificado-on-demand) para `localhost`, `*.localhost` y `*.*.localhost`. Un nombre como `google.com` no recibe nada.
- Todo se sirve en `.localhost`: no hay un [TLD](../glosario.md#tld) que elegir ni un servidor DNS, así que nada puede secuestrar la resolución de un dominio real.
- La confianza en la CA se limita a TLS, y la pide macOS **como tu usuario**, con su propio diálogo.
- Vite recibe solo el certificado y la llave de su sitio, nunca la CA.

### Permisos de administrador

- **Instalar el comando `dockyard`** pide la contraseña de administrador. El contenido del script viaja dentro del propio comando privilegiado, y es el administrador quien lo escribe en un temporal propio: ningún proceso de tu usuario puede cambiarlo mientras el diálogo de contraseña está abierto.
- **Instalar Homebrew,** si falta, descarga el paquete `Homebrew.pkg` de su última versión publicada en GitHub y lo compara con la suma SHA-256 que da GitHub; si GitHub no da ninguna, no lo descarga ni lo instala. Lo guarda en `~/.dockyard/tmp/`, que solo tu usuario puede leer, y no en la carpeta temporal del sistema. Después, con tu contraseña, comprueba que Apple lo [notarizó](../glosario.md#notarizacion) y lo instala. El administrador lo copia antes a un temporal propio, así que el archivo que se instala es el que se comprobó.
- Ningún proceso externo se lanza con texto concatenado en una shell. Donde hace falta una (el comando privilegiado, las operaciones en segundo plano), cada valor va escapado.

### Cadena de suministro

- **La app todavía no está firmada ni [notarizada](../glosario.md#notarizacion).** macOS no puede comprobar que el DMG es el que publicó su autor ni que Apple lo revisó, y por eso pide quitar la [cuarentena](../glosario.md#cuarentena) a mano ([Abrir una app sin firmar](instalacion.md#abrir-una-app-sin-firmar)). Descárgala solo de las versiones del repositorio en GitHub. Cuando esté firmada y notarizada, esa comprobación la hará macOS.
- Las imágenes que usa Dockyard tienen versión exacta en `config/dockyard.php`: las del router (Caddy y la base de la imagen de las miniaturas), una por serie de cada complemento, las de los composes generados y las de las [herramientas](cli.md#herramientas).
- **Lo que instala Dockyard sale de una lista fija:** `colima`, `docker`, `docker-compose`, `docker-buildx`, `mkcert` y `nss`, de Homebrew. Ningún texto tuyo ni de un proyecto llega a `brew`. Solo se instala después de que confirmes el plan, que lo lista, en el asistente o en Ajustes, y solo lo hace la app: el comando `dockyard` no instala nada. `brew` corre como tu usuario.
- **Actualizar solo toca lo suyo.** Dockyard recuerda qué fórmulas instaló él (`~/.dockyard/homebrew.json`), y «Actualizar herramientas…» solo actualiza esas: lo que instalaste por tu cuenta no cambia. La única excepción es una fórmula más antigua de lo que necesita Dockyard: su comprobación falla y el plan, que confirmas tú, la nombra con «Actualizar con Homebrew a la versión que necesita Dockyard: …».
- [mkcert](../glosario.md#mkcert) no se descarga: es el de tu Mac, instalado con Homebrew. Emitir un certificado no toca ningún almacén de confianza; solo confiar en la CA para Firefox lo hace, y solo en el de Firefox.
- El contenedor de miniaturas instala sus dependencias desde un archivo de versiones fijas y sin ejecutar sus scripts de instalación.
- Se fija por versión, no por *digest*, para poder actualizar con una versión nueva de Dockyard.

## Lo que queda por diseño

Son riesgos conocidos y aceptados. Se documentan para que nadie los descubra por sorpresa.

### La red compartida es plana

Todos los contenedores conectados a la [red compartida](../glosario.md#red-compartida) `dockyard` se ven entre sí: el servicio web de cada proyecto, los complementos y el router. Un contenedor de un proyecto puede conectarse a la base de datos de otro proyecto si conoce sus credenciales, y al servicio web de otro proyecto sin pasar por el router. Es lo que permite compartir complementos entre proyectos. Si un proyecto no es de confianza, no lo registres mientras haya datos delicados en los complementos.

### Un proyecto compartido es público

Mientras [compartes un proyecto](proyectos.md#compartir-en-internet), cualquiera con su dirección entra en él, sin contraseña de Dockyard, y ve lo que enseña en modo de desarrollo: páginas de error con código y variables. El tráfico pasa por Cloudflare o ngrok, que lo ven descifrado. La pasarela solo deja pasar el sitio, los subdominios que elegiste y las rutas propias de Vite; niega las que leen archivos de fuera del proyecto (`/@fs/`). No abre el panel, ni los complementos, ni otros proyectos.

El authtoken de ngrok se guarda en `~/.dockyard/ngrok.json` y, mientras compartes, en la configuración del túnel, los dos con permisos `0600`.

### Mailpit no tiene autenticación

Ni su SMTP ni su interfaz web piden contraseña. Cualquier contenedor de la red compartida, y cualquier proceso del Mac, lee los correos que capturó. Con «Exponer en la red local» encendido, también cualquiera de tu red llega a su interfaz por el router. No envíes a Mailpit correos con datos reales.

### Las credenciales de los complementos se ven

- Se guardan en claro en la [base del registro](../glosario.md#base-del-registro), `dockyard.sqlite` (`0600`), y en el compose de cada complemento, `addons/<nombre>/compose.yml` (`0600`). No se cifran: Compose las necesita en claro en ese compose, así que cifrarlas en la base no protegería nada más.
- Las bases de datos y RustFS las reciben como variables de entorno, y Redis como argumento. Quien pueda usar Docker las ve con `docker inspect`.
- Abrir un complemento en el cliente de base de datos pasa a macOS una dirección con la contraseña: se ve en la lista de procesos (`ps`) mientras se abre.
- Las contraseñas de los usuarios que creas para las [bases de datos](complementos.md#varias-bases-de-datos) de un complemento se guardan igual, en claro en la base del registro. Al crearlos viajan por la entrada estándar, no como argumentos ni en el log de la operación.

Son credenciales de desarrollo, aleatorias para cada complemento y publicadas solo en `127.0.0.1`.

### La llave de la CA está en el equipo

- `~/.dockyard/router/certs/ca/rootCA-key.pem` la pueden leer los procesos de tu usuario. Con ella se puede firmar un certificado en el que tu Mac confíe **para cualquier dominio**: la CA de mkcert no admite limitarla a `.localhost`.
- El contenedor de Caddy la monta en solo lectura, porque firma con ella los certificados *on demand*.
- Si crees que la llave se filtró, renueva la CA o elimínala (ver [La CA local y la confianza](https-y-dominios.md#la-ca-local-y-la-confianza)): macOS y Firefox dejan de confiar en ella y se borra con todos los certificados que firmó.

### Docker equivale a mucho poder

Quien puede usar Docker puede montar en un contenedor cualquier carpeta que Docker comparta con su máquina virtual. Dockyard no cambia esto: solo usa el Docker que ya tienes, o la máquina que crea para ti.

### Limitaciones de NativePHP

- NativePHP, el marco sobre el que está hecha la app, guarda el secreto del arranque en una cookie que el JavaScript de la página puede leer. Con ese secreto también se habla con su API. No se puede cambiar sin modificar NativePHP; por eso importan las defensas contra código inyectado de [Lo que la ventana puede abrir](#lo-que-la-ventana-puede-abrir).
- Ese secreto no se escribe en disco: como Dockyard no guarda su configuración en caché, otro usuario del Mac no puede leerlo dentro del paquete de la app.

## Qué puedes hacer tú

- Deja apagado «Exponer en la red local» salvo cuando necesites probar desde otro dispositivo, sobre todo en redes públicas.
- Registra solo proyectos en los que confíes: iniciarlos es ejecutar su código.
- No pongas datos reales en los complementos ni envíes correos reales a Mailpit.
- Guarda los respaldos de `~/.dockyard` donde solo tú puedas leerlos: llevan credenciales en claro (ver [Respaldar](datos-y-respaldo.md#respaldar)).
- Si dejas de usar Dockyard, quita la confianza en la CA (ver [Desinstalar](instalacion.md#desinstalar)).

## Cómo avisar de un fallo

Por el canal privado que describe [SECURITY.md](../../SECURITY.md): el botón «Report a vulnerability» de la pestaña Security del repositorio. No abras un issue público.
