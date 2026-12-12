# DNS: cómo se resuelve `*.localhost`

Por qué Dockyard no tiene servidor DNS ni toca la configuración de resolución del sistema, qué nombres sirve y qué pasa con esos nombres dentro de los contenedores. Sirve a quien toca [`LocalDomain`](../../app/Dockyard/Support/LocalDomain.php) y a quien investiga por qué un dominio no abre.

Lo que ve y puede cambiar quien usa la app está en el manual: [HTTPS y dominios](../manual/https-y-dominios.md).

## Solo `.localhost`

Todo se sirve en `.localhost` y el [TLD](../glosario.md#tld) no se puede cambiar. Ese dominio está reservado para el propio equipo: macOS y los navegadores resuelven cualquier `*.localhost` a la dirección de [loopback](../glosario.md#loopback) por su cuenta. Por eso Dockyard no necesita:

- un servidor DNS ni un contenedor que lo haga;
- archivos de resolución (`/etc/resolver`) ni entradas en `/etc/hosts`;
- permisos de administrador para nada de esto.

[`LocalDomain`](../../app/Dockyard/Support/LocalDomain.php) reúne lo que depende del dominio:

- `LocalDomain::TLD` vale `localhost`, y `LocalDomain::for()` arma el nombre: `shop` → `shop.localhost`.
- `LocalDomain::isUrl()` dice si una dirección es `http` o `https` de `localhost` o de un subdominio suyo, sin usuario ni contraseña. Son las únicas que la app abre por su cuenta (ver el [modelo de seguridad](../manual/seguridad.md#lo-que-la-ventana-puede-abrir)).

## Los nombres

Qué nombre lleva a qué está en el [manual](../manual/https-y-dominios.md#los-dominios-localhost). Por dentro, cada nombre es un [sitio](../glosario.md#sitio) de Caddy:

- `<slug>.localhost` y su comodín, el sitio del [proyecto](../glosario.md#proyecto), que lleva al [servicio](../glosario.md#servicio) web salvo los subdominios de `dockyard.host` (ver [compose.md](compose.md#subdominios-extra));
- `<nombre>.localhost`, el de la [consola web](../glosario.md#consola-web) de un [complemento](../glosario.md#complemento) (ver [complementos.md](complementos.md#consolas-web));
- cualquier otro `*.localhost`, el [sitio comodín](../glosario.md#sitio-comodin) del [router](../glosario.md#router), con la página «proyecto no registrado».

Proyectos y complementos comparten los nombres `<x>.localhost` y los alias de la [red compartida](../glosario.md#red-compartida), así que un nombre no puede ser de los dos a la vez (ver [proyectos.md](proyectos.md#el-slug)).

Si los puertos del router no son los de fábrica, las direcciones llevan el puerto: `Dockyard::url()` lo añade.

## IPv4 e IPv6

Los navegadores pueden resolver `*.localhost` a `127.0.0.1` y a `::1`. El router publica sus puertos en las dos direcciones (ver [router.md](router.md#el-stack)), así que cualquiera de ellas llega. Con [Colima](../glosario.md#colima) solo se reenvía al Mac el IPv4; si una dirección falla, el navegador prueba con la otra.

Eso solo vale cuando nadie responde en la otra dirección. El puerto de [Vite](../glosario.md#vite) se publica en `127.0.0.1` y, con Colima, el `[::1]` del Mac no se abre aunque se publique. Si otro proceso del equipo escucha en `[::1]` con el mismo puerto (un `npm run dev` fuera de Docker, o el Vite de Dockyard con `composer native:dev`), el navegador prueba `::1` primero, se conecta a ese proceso y, con HTTPS, falla con un error de TLS. Dockyard lo evita de tres maneras:

- `Host::portInUse()` prueba `127.0.0.1` y `[::1]`, así que el puerto de Vite de un compose generado, y los de los complementos, saltan uno tomado en cualquiera de las dos;
- el puerto de Vite de un compose generado empieza en el 15173, lejos del 5173 que toma cualquier Vite del equipo (ver [compose.md](compose.md#compose-generado));
- tras el `up -d`, `start()` deja un [aviso](operaciones.md#avisos), sin fallar, por cada puerto que un servicio `dockyard.vite` publica solo en `127.0.0.1` y en cuyo `[::1]` responde algo.

Un puerto publicado en todas las direcciones no se comprueba: con Docker Desktop, quien responde en `[::1]` sería el propio Docker y el aviso saltaría siempre. Con Colima, ese caso queda sin aviso.

## Comprobarlo

`Host::resolves()` comprueba que `dockyard-check.localhost` resuelve a `127.0.0.1` (con `gethostbyname`, solo IPv4). Es la [comprobación de entorno](../glosario.md#comprobacion-de-entorno) `CheckId::Dns`, que Ajustes muestra en la fila «Nombres .localhost»; si no resuelve, la marca con un aviso.

Ajustes la hace al entrar y al pulsar «Volver a comprobar», no en cada refresco (ver [interfaz.md](interfaz.md#cuánto-cuesta-un-render)). El [asistente de primer uso](../glosario.md#asistente) también la muestra.

## Dentro de los contenedores

Desde un contenedor, `shop.localhost` no llega al router: según la imagen, o no resuelve o apunta al propio contenedor. Entre contenedores se usan los [alias de red](../glosario.md#alias-de-red) de la red compartida: `shop` para el servicio web, `shop-<etiqueta>` para un [subdominio extra](../glosario.md#subdominio-extra) y el nombre del complemento para un complemento (ver [compose.md](compose.md#el-override-de-dockyard)).

Dockyard lo tiene en cuenta en dos sitios:

- **[Vite](../glosario.md#vite)** recibe `extra_hosts: <dominio>:0.0.0.0` cuando el proyecto tiene HTTPS: escucha en el host de `APP_URL`, y así escucha en todas las interfaces (ver [compose.md](compose.md#el-override-de-dockyard)).
- **La captura de [miniaturas](../glosario.md#miniatura)**: Chromium resuelve `*.localhost` a su propio loopback, así que el script reenvía esos puertos al router (ver [miniaturas.md](miniaturas.md#la-captura)).

## Otros equipos de la red

Con `expose_to_network`, el router escucha en todas las interfaces, pero otro equipo resuelve `shop.localhost` a sí mismo: tiene que conectarse a la IP del Mac indicando `shop.localhost` en la cabecera `Host`, porque Caddy elige el sitio por ese nombre. Cómo hacerlo está en el [manual](../manual/https-y-dominios.md#desde-otros-equipos).
