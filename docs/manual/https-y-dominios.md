# HTTPS y dominios

Qué direcciones da Dockyard a tus proyectos, cómo se llega a ellas desde el Mac, desde los contenedores y desde otros equipos, y cómo consigue que `https://<proyecto>.localhost` abra sin avisos. Es para quien usa la app y quiere entender o cambiar cómo se sirven sus sitios.

## Los dominios `.localhost`

Todo se sirve bajo `.localhost`, un [TLD](../glosario.md#tld) reservado para el propio equipo: macOS y los navegadores resuelven cualquier `*.localhost` a la dirección de [loopback](../glosario.md#loopback) por su cuenta. Por eso Dockyard no necesita servidor DNS, ni tocar `/etc/hosts` o `/etc/resolver`, ni permisos de administrador para los dominios. El TLD no se puede cambiar: no hay `.test` ni `.local`.

| Dirección | Adónde lleva |
|---|---|
| `<proyecto>.localhost` | El [servicio](../glosario.md#servicio) web del [proyecto](../glosario.md#proyecto). |
| `<subdominio>.<proyecto>.localhost` | El servicio al que diste ese subdominio (un [subdominio extra](../glosario.md#subdominio-extra)). |
| Cualquier otro `*.<proyecto>.localhost` | También el servicio web. |
| `<nombre>.localhost` | La [consola web](../glosario.md#consola-web) de un [complemento](../glosario.md#complemento), si tiene (ver [Complementos](complementos.md)). |
| Cualquier otro `*.localhost` | La página «proyecto no registrado» del [router](../glosario.md#router), que explica cómo registrarlo. |

Un proyecto y un complemento no pueden llamarse igual, porque comparten estos nombres. Por la misma razón, un proyecto no puede llamarse `<otro proyecto>-<subdominio>` si ese otro proyecto tiene ese subdominio, ni `<otro proyecto>-<servicio>` si ese servicio es su servidor Vite: es el nombre de ese servicio en la [red compartida](../glosario.md#red-compartida). También se rechaza el subdominio o el servidor Vite que daría a un servicio uno de esos nombres cuando ya lo usa otro proyecto o un complemento. El nombre y el dominio de un proyecto, y cómo cambiarlos, están en [Proyectos](proyectos.md). El sitio que el router genera para cada proyecto se ve en su pestaña Caddy (ver [Directivas de Caddy](personalizacion.md#directivas-de-caddy)).

Ajustes comprueba que el Mac resuelve `*.localhost` en la tarjeta «Entorno», fila «Nombres .localhost». Si avisa, mira [solución de problemas](solucion-de-problemas.md).

Cómo funciona por dentro: [arquitectura/dns.md](../arquitectura/dns.md).

## Desde dentro de los contenedores

Dentro de un contenedor, `tienda.localhost` no lleva al router: según la imagen, no resuelve o apunta al propio contenedor. Entre contenedores se usan los [alias de red](../glosario.md#alias-de-red) de la red de Dockyard:

| Para llegar a | Usa |
|---|---|
| El servicio web de `tienda` | `tienda`, con el puerto del contenedor |
| Su servicio con el subdominio `admin` | `tienda-admin` |
| Un complemento | Su nombre (ver [Complementos](complementos.md#conectar-un-proyecto)) |

Estas conexiones van directas al contenedor, sin pasar por el router: por HTTP y al puerto del contenedor, no al 80 ni al 443.

## Desde otros equipos

De fábrica, el router solo escucha en el propio Mac: nadie más en tu red llega a tus proyectos. El ajuste «Exponer en la red local» (`expose_to_network`, en la tarjeta «Preferencias» de [Ajustes](ajustes.md)) lo hace escuchar en todas las interfaces. Al guardarlo, Dockyard vuelve a crear el router si está en marcha.

El otro equipo resuelve `tienda.localhost` a sí mismo, así que tiene que conectarse a la IP de tu Mac diciendo a qué proyecto va. Con `curl`, por ejemplo:

```bash
curl --resolve tienda.localhost:80:192.168.1.20 http://tienda.localhost
curl -k --resolve tienda.localhost:443:192.168.1.20 https://tienda.localhost
```

El otro equipo no confía en tu CA local, así que por HTTPS avisará del certificado (de ahí el `-k`). Mientras el ajuste está activo, cualquiera en tu red puede llegar a tus proyectos: lee el [modelo de seguridad](seguridad.md) antes de activarlo en una red que no controlas.

## HTTPS en cada proyecto

Cada proyecto tiene su interruptor HTTPS en la pestaña General. Los proyectos nuevos se registran con él activado o no según el ajuste «HTTPS por defecto» (ver [Ajustes](ajustes.md)); en la terminal, `dockyard link --https` o `--no-https` deciden al agregarlo.

**Al activarlo** (el interruptor, o `dockyard secure`), Dockyard emite un certificado para `<proyecto>.localhost` y `*.<proyecto>.localhost`, que cubre también sus subdominios. Desde entonces, `http://` redirige a `https://`. La tarjeta muestra el emisor, cuándo expira y los dominios que cubre.

- Si el certificado aún no existe, el proyecto se sirve por HTTP hasta que se emita («El certificado se emitirá al iniciar el proyecto. Mientras tanto se sirve por HTTP.»). «Emitir ahora» no espera a iniciarlo.
- Al iniciar el proyecto, el certificado se emite de nuevo si falta, venció o no cubre su dominio.
- «Regenerar certificado» (`dockyard secure --regenerate`) emite uno nuevo aunque el actual sirva.
- Los servicios marcados como servidor de [Vite](../glosario.md#vite) reciben el certificado del sitio y se reinician si estaban en marcha, para servir por HTTPS.
- En un proyecto Laravel, el servicio web también se vuelve a crear si estaba en marcha: así sabe que el sitio tiene HTTPS y escribe sus enlaces y formularios con `https://`, sin configurar `trustProxies`. Si nginx y PHP-FPM están en servicios distintos, configúralo en el proyecto.

**Al desactivarlo** (el interruptor, o `dockyard unsecure`), deja de redirigir a HTTPS. El certificado se queda en disco, sin usar.

Un proyecto sin HTTPS forzado también responde por `https://`, con un [certificado *on demand*](../glosario.md#certificado-on-demand) firmado por la misma CA local, en cuanto la CA existe. Lo mismo vale para las consolas de los complementos y para la página «proyecto no registrado».

Si macOS todavía no confía en la CA, el proyecto queda en marcha o con HTTPS igualmente: la operación termina con un [aviso](../glosario.md#aviso) y un botón «Abrir Ajustes» para confiar desde allí.

Cómo funciona por dentro: [arquitectura/https.md](../arquitectura/https.md).

## La CA local y la confianza

Todos los certificados los firma una sola [CA local](../glosario.md#ca-local), creada en tu Mac con [mkcert](../glosario.md#mkcert) y guardada en tu carpeta de datos. Basta con confiar en ella una vez para que todos los sitios abran sin avisos.

**Crearla.** Se crea sola con el primer certificado. También puedes crearla antes: en Ajustes, tarjeta «Entorno», fila «Autoridad certificadora local», pulsa «Crear CA»; en la terminal, `dockyard ca`. Mientras no existe, todo se sirve solo por HTTP.

**Confiar en ella.** Tras crearla, Dockyard pide a macOS que confíe en ella y macOS muestra su propio diálogo de contraseña: la pide macOS, no Dockyard. La confianza se guarda en tu [llavero](../glosario.md#llavero) de inicio de sesión, solo para tu usuario y solo para servidores TLS: no vale para firmar código ni correo. Si cancelas el diálogo, los navegadores avisarán hasta que confíes desde Ajustes («Confiar…») o con `dockyard trust`. Reinicia el navegador si tenía los sitios abiertos.

**Firefox** usa su propio almacén de certificados ([NSS](../glosario.md#nss)), así que confiar en macOS no le basta. Después de macOS, Dockyard confía en la CA en cada perfil de Firefox de tu usuario. Necesita la herramienta `certutil` del paquete `nss` de Homebrew; sin Firefox no hace nada.

La fila «Autoridad certificadora local» de [Ajustes](ajustes.md#entorno) dice en qué punto está:

| Estado | Qué hacer |
|---|---|
| «Aún no se ha creado. Se crea con el primer certificado.» | Nada, o «Crear CA». |
| «Creada, pero macOS aún no confía en ella: los navegadores mostrarán advertencias.» | «Confiar…», o `dockyard trust`. |
| «macOS confía en ella para tu usuario (llavero de inicio de sesión). Firefox usa su propio almacén.» | Nada. |

Si macOS sigue sin confiar después del diálogo, hazlo a mano: abre Acceso a Llaveros, busca «mkcert development CA» y pon «Al utilizar este certificado» en «Confiar siempre».

**Retirar la confianza.** «Quitar confianza» en Ajustes (o `dockyard untrust`) quita la CA del llavero de inicio de sesión y de Firefox. La CA y los certificados siguen en disco; los navegadores volverán a avisar.

La llave de la CA vive en tu Mac y podría firmar un certificado para cualquier dominio; qué supone eso está en el [modelo de seguridad](seguridad.md#la-llave-de-la-ca-está-en-el-equipo). Al desinstalar Dockyard, quítale la confianza (ver [Instalación](instalacion.md#desinstalar)).

## Renovar o eliminar la CA

Si crees que la llave de la CA se ha visto comprometida, o quieres empezar de cero, en la misma fila de Ajustes tienes:

- **«Renovar…»** (`dockyard ca rotate`): una CA nueva sustituye a la actual. macOS y Firefox dejan de confiar en la anterior, que se borra con todos los certificados que firmó; los proyectos con HTTPS reciben certificados nuevos, y macOS pide tu contraseña para confiar en la nueva.
- **«Eliminar…»** (`dockyard ca remove`): macOS y Firefox dejan de confiar en la CA, y se borra con todos sus certificados. Los proyectos con HTTPS se sirven por HTTP hasta que crees una nueva; al iniciarlos después, reciben certificados de la nueva. No se puede deshacer.

Las dos piden confirmación. En la terminal, `--force` se la salta; sin terminal y sin `--force`, fallan sin cambiar nada.

## Otros puertos

El router escucha en los puertos 80 (HTTP) y 443 (HTTPS). Si otro programa del Mac ya los usa (otro servidor web, otra herramienta de desarrollo), Ajustes lo dice en la fila «Puertos del router», con el programa que los ocupa, y el router no podrá arrancar.

Puedes cerrar ese programa o mover el router a otros puertos: «Puerto HTTP» y «Puerto HTTPS» en la tarjeta «Preferencias» de [Ajustes](ajustes.md), o `dockyard config set http_port 8080` y `dockyard config set https_port 8443`. Los dos tienen que ser distintos.

- Al guardar, Dockyard vuelve a escribir los sitios y, si el router está en marcha, lo vuelve a crear.
- Las direcciones llevan el puerto: `https://tienda.localhost:8443`. La app y el comando `dockyard` ya las muestran así.
- Si un proyecto publica en el Mac los puertos del router, Dockyard le quita esa publicación al iniciarlo, sin tocar su compose. La pestaña Compose lo muestra como «Puertos liberados en …».
