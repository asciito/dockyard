# HTTPS: CA local, certificados y confianza

Cómo consigue Dockyard que `https://<slug>.localhost` abra sin avisos: la [CA local](../glosario.md#ca-local), los certificados de cada [proyecto](../glosario.md#proyecto) y cómo se pide a macOS que confíe en ellos. Sirve a quien toca [`Certificates`](../../app/Dockyard/Certificates/Certificates.php) o la parte de confianza de [`Host`](../../app/Dockyard/Host/Host.php), y a quien investiga por qué un navegador avisa de un certificado.

Lo que ve y puede cambiar quien usa la app está en el manual: [HTTPS y dominios](../manual/https-y-dominios.md).

Cómo usa [Caddy](../glosario.md#caddy) los certificados (el bloque `tls`, los [certificados on demand](../glosario.md#certificado-on-demand)) está en [router.md](router.md).

## Las piezas

| Pieza | Dónde está | Quién la crea |
|---|---|---|
| La CA local | `~/.dockyard/router/certs/ca/rootCA.pem` y `rootCA-key.pem` | [mkcert](../glosario.md#mkcert), la primera vez que se usa |
| El certificado de un proyecto | `~/.dockyard/router/certs/<slug>.pem` y `<slug>-key.pem`, para `<slug>.localhost` y `*.<slug>.localhost` | mkcert, al iniciar o al activar HTTPS |
| Los certificados *on demand* | En los datos de Caddy (`/data/ca-<…>` dentro del contenedor) | Caddy, con la CA local, cuando llega la primera petición |
| La confianza | El [llavero](../glosario.md#llavero) de inicio de sesión del usuario | macOS, con el diálogo que pide Dockyard |

Todo lo firma la misma CA, así que basta con confiar en ella una vez:

| Nombre | Certificado que recibe |
|---|---|
| `<slug>.localhost` de un proyecto con HTTPS y su certificado emitido | El del proyecto, de mkcert |
| `<slug>.localhost` de un proyecto sin HTTPS forzado | Uno *on demand* de Caddy, si existe la CA |
| `<nombre>.localhost` de la consola de un [complemento](../glosario.md#complemento) | Uno *on demand* (ver [complementos.md](complementos.md#consolas-web)) |
| Cualquier otro `*.localhost` | Uno *on demand*, con la página «proyecto no registrado» |

Sin CA todo se sirve solo por HTTP: no puede haber certificados de proyecto, porque el primero crea la CA.

## mkcert en el equipo

mkcert es el del Mac, instalado con Homebrew; si falta, lo instala el [asistente de primer uso](../glosario.md#asistente), con `nss`. `Certificates` es la única clase que lo lanza:

- **Dónde lo busca.** En `DOCKYARD_MKCERT_BINARY` (`config('dockyard.mkcert_binary')`) o, si no está, en las mismas carpetas que `docker` (`config('dockyard.search_paths')`). Sin mkcert, falla y dice cómo instalarlo (`brew install mkcert nss`).
- **Con qué entorno.** `CAROOT` apunta a `~/.dockyard/router/certs/ca`, así que la CA y los certificados quedan en el home de Dockyard. Emitir no toca ningún almacén de confianza: solo lo hacen `-install` y `-uninstall`, que Dockyard lanza únicamente para Firefox, con `TRUST_STORES=nss` (abajo). Cualquier otro `TRUST_STORES` del entorno se quita. El `PATH` lleva las carpetas de búsqueda, porque la app abierta desde el Finder no tiene el de la terminal y mkcert llama a `certutil` por su nombre.
- **No necesita Docker**: se puede emitir con Docker parado.
- **La CA se crea sola** con el primer certificado. `Certificates::ensureCa()` la crea sin emitir nada útil: pide un certificado para `dockyard.invalid` en una carpeta desechable de `~/.dockyard/tmp/` y la borra. Mientras falta la CA, quien va a crearla toma un candado (`state/_ca.lock`, sin que lo hereden los procesos que lance) y vuelve a mirar si existe al tenerlo: dos proyectos que activan HTTPS a la vez no crean dos raíces, que dejarían el primer certificado firmado por una que ya no está. Si tras dos minutos y medio el candado sigue tomado y la CA no existe, no se crea sin candado: falla con «Otro proceso ya está trabajando en esto».

## Emitir un certificado

`Certificates::issue()` ejecuta:

```
mkcert -cert-file ~/.dockyard/router/certs/<slug>.pem -key-file ~/.dockyard/router/certs/<slug>-key.pem <slug>.localhost *.<slug>.localhost
```

El comodín cubre los [subdominios extra](../glosario.md#subdominio-extra) de `dockyard.host` (ver [compose.md](compose.md#subdominios-extra)).

| Acción | Qué pasa con el certificado |
|---|---|
| Registrar | Nada: solo se guarda si el proyecto fuerza HTTPS (ver [proyectos.md](proyectos.md#https)). |
| Iniciar (`Dockyard::start()`) | Si el proyecto tiene HTTPS, se emite cuando falta, venció o no cubre su dominio (`Certificates::covers()`), antes de escribir el sitio y levantar los contenedores. Si el proyecto ya corría, tras el `up -d` se recrean sus servicios Vite: solo leen el certificado al arrancar y `up -d` no toca uno que ya corre. |
| Activar HTTPS (`Dockyard::secure()`, `dockyard secure`) | Se emite siempre (aunque ya exista) y solo entonces se guarda `https`; se reescriben el [sitio](../glosario.md#sitio) y el [override](../glosario.md#override), también si la emisión falla, así que el sitio nunca apunta a un certificado que no existe, y se recrean el servicio web, si es Laravel, y los servicios [Vite](../glosario.md#vite) (ver abajo). |
| Regenerar (`dockyard secure --regenerate`) | Si el proyecto tiene HTTPS, lo mismo que al activarlo: mkcert escribe encima del certificado, así que si falla se sigue sirviendo el anterior. Sin HTTPS, solo se borra. |
| Desactivar (`Dockyard::unsecure()`, `dockyard secure --off`) | Se guarda `https` apagado, se reescriben el sitio y el override, y se recrean el servicio web, si es Laravel, y Vite. El certificado se queda en disco, sin usar. |
| Quitar el proyecto | Se borra. |

Vite se recrea (`up -d --no-deps --force-recreate`, `ViteServers::restart()`) solo si su contenedor está corriendo: uno detenido recibe el certificado cuando arranca. En un compose generado se nombra también `dockyard-node-modules`, que `--no-deps` dejaría fuera y le da antes el volumen `node_modules` ([override](compose.md#el-override-de-dockyard), punto 7). Si Docker falla al recrearlo, es un [aviso](operaciones.md#avisos), no un fallo: el HTTPS ya está guardado y el siguiente arranque lo arregla.

El servicio web de un proyecto Laravel recibe `HTTPS=on` del [override](compose.md#el-override-de-dockyard) (punto 5) y solo lo lee al crearse, así que `ProjectHttps` también lo recrea si está corriendo, con `up -d --no-deps` y sin `--force-recreate`: al regenerar un certificado nada cambió para él y Compose lo deja como está. Un fallo también es un aviso.

Tras emitir, el sitio se escribe con su bloque `tls` y se recarga Caddy (ver [router.md](router.md#un-sitio-por-proyecto)). El primer certificado también crea la CA: el Caddyfile gana la configuración de la CA y la recarga se convierte en un reinicio de Caddy (ver [router.md](router.md#recargar-y-sincronizar)).

Un proyecto solo se sirve por HTTPS con su certificado si fuerza HTTPS **y** el certificado existe (`Dockyard::isSecured()`); `Dockyard::url()` da la dirección con `https` solo en ese caso. `Certificates::info()` lee el certificado con OpenSSL (dominios, emisor, caducidad) y la vista del proyecto lo muestra.

En la app, activar, regenerar y desactivar son [operaciones](../glosario.md#operacion) en segundo plano de la clave `project:<slug>` (ver [operaciones.md](operaciones.md#claves)).

## Confiar en la CA

```mermaid
sequenceDiagram
    participant D as Dockyard
    participant M as mkcert (en el Mac)
    participant C as dockyard-caddy
    participant S as macOS (security)
    D->>M: shop.localhost y *.shop.localhost
    Note over M: crea la CA si no existe
    M-->>D: certs/shop.pem y shop-key.pem
    D->>D: escribe el sitio con tls y el override
    D->>C: caddy reload (reinicio si la CA es nueva)
    D->>D: recrea el servicio web (Laravel) y los servicios Vite que corren
    D->>S: verify-cert -p ssl
    alt macOS ya confía
        S-->>D: sí: no se pide nada
    else No confía
        D->>S: add-trusted-cert -r trustRoot -p ssl
        S->>S: diálogo de contraseña de macOS
        alt El usuario acepta
            D->>S: verify-cert -p ssl de nuevo
        else Cancela
            S-->>D: la operación termina bien, con un aviso
        end
    end
    D->>M: TRUST_STORES=nss mkcert -install (Firefox)
```

El diagrama sigue a `secure()`. En `start()` y en `secure()` pedir la confianza es el último paso, y solo después de emitir un certificado: `start()` la pide tras el `up -d`, así que un arranque que falla no la pide, y uno que no emitió nada tampoco. Cancelar el diálogo, o que macOS siga sin confiar, no deshace nada: el proyecto queda en marcha o con HTTPS, y la operación termina bien con un [aviso](operaciones.md#avisos) (`LocalCa::askToTrust()`). La app lo muestra en la vista del proyecto y en su fila, con «Abrir Ajustes» para confiar desde ahí.

`Dockyard::trustCa()` se ejecuta tras emitir un certificado (`start()`, `secure()`) y con `dockyard:ca`. Sin CA no hace nada; si macOS ya confía en ella, no lo pide otra vez, pero sí la confianza de Firefox. Con `dockyard ca`, cancelar sí es un fallo: ahí confiar es lo que se pidió.

- **Cómo se confía.** `Host::trustCa()` ejecuta `security add-trusted-cert -r trustRoot -p ssl -k ~/Library/Keychains/login.keychain-db rootCA.pem` **como el usuario**. macOS muestra su propio diálogo de contraseña. La confianza vale solo para servidores TLS (`-p ssl`), no para firmar código ni correo.
- **Por qué no como administrador ni con `mkcert -install`.** Con `osascript … with administrator privileges`, root añade el certificado al llavero pero macOS no le deja fijar la confianza («no user interaction was possible»). `mkcert -install` confía en el llavero del sistema con `sudo`, que sin terminal no puede pedir la contraseña; como root choca con lo mismo.
- **Cómo se comprueba.** `Host::isCaTrusted()` pide a macOS la evaluación real (`security verify-cert -c rootCA.pem -p ssl -L -q`, sin consultar la red): confía si el código de salida es 0. Que el certificado esté en un llavero no basta; sin ajustes de confianza, los navegadores lo rechazan.
- **Si no funciona.** Tras añadirla, se comprueba otra vez. Si macOS sigue sin confiar, o el usuario cancela, el certificado queda emitido y el mensaje dice cómo seguir; los pasos a mano están en el [manual](../manual/https-y-dominios.md#la-ca-local-y-la-confianza).
- **Firefox** usa su propio almacén ([NSS](../glosario.md#nss)): confiar en macOS no le basta. Tras macOS, `Certificates::trustInFirefox()` ejecuta `mkcert -install` con `TRUST_STORES=nss`, que no usa `sudo` y confía en la CA en cada perfil de Firefox del usuario. Sin Firefox no hace nada, y sin `certutil` (de `nss`) mkcert solo dice cómo instalarlo. Si falla, es un aviso: macOS ya confía.

## En Ajustes

La fila de la CA en Ajustes muestra solo su estado: sin crear, de confianza o no. La ruta de `rootCA.pem` y su SHA-1 en mayúsculas, como lo escribe `security` (`Dockyard::caPath()` y `Dockyard::caFingerprint()`), los imprime `dockyard ca` al crearla y al renovarla (`create` y `rotate`). Ajustes, la vista del proyecto y `dockyard:ca` leen la CA y los certificados a través de `Dockyard`, nunca de `Certificates`.

Cada botón de la fila lanza la operación `ca` con una acción de `dockyard:ca`. Qué hace cada uno para el usuario está en el [manual](../manual/https-y-dominios.md#la-ca-local-y-la-confianza).

| Botón | Lanza | Por dentro |
|---|---|---|
| «Crear CA» | `dockyard:ca` | `Dockyard::createCa()`, recarga el router y pide confianza (`--no-trust` se lo salta). |
| «Confiar…» | `dockyard:ca -- trust` | `Host::trustCa()`, que espera al diálogo de contraseña de macOS, y después la confianza de Firefox. |
| «Quitar confianza» | `dockyard:ca -- untrust` | `Host::untrustCa()`: `security remove-trusted-cert`, borra el certificado del llavero de inicio de sesión por su SHA-1 (si no se puede leer, no borra nada) y lo quita de Firefox (`mkcert -uninstall` con `TRUST_STORES=nss`). |
| «Renovar…» | `dockyard:ca -- rotate` | Ver [Renovar o eliminar la CA](#renovar-o-eliminar-la-ca). |
| «Eliminar…» | `dockyard:ca -- remove` | Ver [Renovar o eliminar la CA](#renovar-o-eliminar-la-ca). |

Todas comparten clave, así que no corren a la vez. El diálogo de macOS sale igual desde el proceso en segundo plano: lo abre `security`, no la ventana.

Crear la CA termina recargando el router (`reloadQuietly()`), así que todo nombre sin certificado propio responde por HTTPS al momento: los proyectos sin HTTPS forzado, las consolas de los complementos y el [sitio comodín](../glosario.md#sitio-comodin). Con el router en marcha, Caddy se reinicia, porque cambia su almacenamiento (ver [router.md](router.md#recargar-y-sincronizar)); apagado, solo se escriben sus archivos, que lee al arrancar. Si Caddy rechaza la recarga, es un aviso: la CA ya está creada. El resultado de la operación `ca`, con su aviso, sale en un toast en Ajustes o, con la ventana detrás, como notificación del sistema (ver [operaciones.md](operaciones.md#al-terminar)).

La CA cuenta como creada solo si están el certificado y la clave (`Certificates::caExists()`, que delega en `CaddyConfig::hasCa()`). Con un `rootCA.pem` sin clave, `dockyard ca` lanza mkcert, que falla diciendo que falta: Dockyard no borra el certificado huérfano, en el que macOS puede confiar ya.

Estas comprobaciones se hacen al entrar en Ajustes, con «Volver a comprobar» y cuando termina una operación de la CA, no en cada refresco.

## Renovar o eliminar la CA

Si la llave de la CA se ve comprometida, o simplemente para empezar de cero, se puede sustituir por una nueva o borrar (`Dockyard::rotateCa()` y `removeCa()`, `#[Slow]`, que delegan en `LocalCa`). Las dos borran todos los certificados que firmó la anterior, así que se confirman antes: en la app con un `confirm-modal` y en la terminal con la pregunta de `ConfirmsDestructiveActions` (ver el [manual](../manual/https-y-dominios.md#renovar-o-eliminar-la-ca)).

```mermaid
sequenceDiagram
    participant D as Dockyard
    participant S as macOS y Firefox
    participant M as mkcert
    participant C as Caddy (caddy_data)
    D->>S: quita la confianza en la CA actual
    D->>D: borra rootCA.pem, su clave y certs/*.pem
    D->>M: crea la CA nueva
    loop cada proyecto con HTTPS
        D->>M: emite su certificado
    end
    D->>C: escribe los sitios y recarga (reinicio: la CA cambió)
    D->>D: recrea los servicios Vite que corren
    D->>C: borra /data/ca-* salvo la carpeta de la CA nueva
    D->>S: confía en la CA nueva (diálogo de contraseña)
```

- **Renovar** (`dockyard ca rotate`) sigue el diagrama. Si emitir falla a medias, los sitios se escriben igual (`finally`): sin certificado propio, Caddy firma con la CA que haya. Si macOS no llega a confiar en la nueva, es un aviso: la CA ya cambió y se puede confiar después desde Ajustes o con `dockyard trust`.
- **Eliminar** (`dockyard ca remove`) quita la confianza, borra la CA con sus certificados, escribe los sitios y hace limpiar a Caddy. Los proyectos con HTTPS se sirven por HTTP hasta que se cree una CA nueva (`dockyard ca`, o «Crear CA»), que vuelve a emitir sus certificados al iniciarlos.
- **Lo que Caddy guardó.** Caddy firma con la CA local los nombres sin certificado propio y guarda esos certificados en su volumen `caddy_data`, en una carpeta por CA (`ca-` y los 12 primeros caracteres del SHA-1 de `rootCA.pem`, `CaddyConfig::caStorage()`). Así, una CA nueva nunca reutiliza lo que firmó la anterior. `Router::forgetOldCaStorage()` borra las demás carpetas con un contenedor desechable del stack del router (`compose run --rm --no-deps`), esté el router en marcha o no; sin el volumen no hace nada. Si falla, es un aviso: la CA ya cambió.

## Riesgos conocidos

La llave de la CA está en `~/.dockyard` y sirve para firmar un certificado de confianza para cualquier dominio ante este usuario. Lo que eso supone y por qué se acepta está en el [modelo de seguridad](../manual/seguridad.md#la-llave-de-la-ca-está-en-el-equipo).
