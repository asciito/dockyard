# Solución de problemas

Qué hacer cuando algo no funciona: Docker que no responde, puertos ocupados, certificados en los que el navegador no confía, dominios que no abren y [operaciones](../glosario.md#operacion) que no terminan.

Cada caso dice cómo se ve, por qué pasa y qué hacer, y enlaza a la página del manual que explica esa parte. Si además quieres saber cómo funciona por dentro, el enlace a [arquitectura](../arquitectura/README.md) va al final.

## Dónde mirar primero

| Qué | Dónde |
|---|---|
| El estado del entorno: Docker, Homebrew y las herramientas, la [máquina de Dockyard](../glosario.md#maquina-administrada), los puertos, el [router](../glosario.md#router), la [CA local](../glosario.md#ca-local), los nombres `.localhost`, el comando `dockyard` y la carpeta de datos | **Ajustes**, tarjeta «Entorno»: las [comprobaciones de entorno](../glosario.md#comprobacion-de-entorno), cada una con qué falla y lo que lo arregla (ver [Las comprobaciones](primer-uso.md#las-comprobaciones)). Desde la terminal, `dockyard doctor`, que solo lee. |
| Lo que hizo la última acción lenta de un [proyecto](../glosario.md#proyecto) (iniciar, detener, emitir un certificado) | La pestaña **Actividad** del proyecto, o `~/.dockyard/logs/project.<slug>.log` (ver [Cuando termina una operación](uso-diario.md#cuando-termina-una-operación)). |
| Lo que dicen los contenedores del proyecto | La pestaña **Logs** del proyecto, en vivo mientras está abierta, o `dockyard ps` y `dockyard logs` dentro de su carpeta (ver [Órdenes](cli.md#órdenes)). |
| Lo que dice el router ([Caddy](../glosario.md#caddy)) | **Ajustes**, «Registro» en la fila «Router (Caddy)»: el registro de Caddy en vivo. Desde la terminal, `docker logs dockyard-caddy`. |
| El registro de la app | **Ajustes**, «Registro de Dockyard» en la tarjeta «Mantenimiento», que abre su carpeta: `~/Library/Application Support/Dockyard/storage/logs/`. |

## Docker no responde

**Cómo se ve.** «Docker no responde» en la barra lateral, en la barra de menús y en las páginas de proyectos, de cada proyecto y de [complementos](../glosario.md#complemento). En Ajustes, la fila «Docker en marcha» en rojo con el error.

**Por qué.** Con la app abierta, Dockyard pregunta a Docker cada vez que algo cambia y al menos una vez por minuto, y espera su respuesta 15 segundos como mucho. Falla si el motor no está arrancado, si el [contexto de Docker](../glosario.md#contexto-de-docker) apunta a un motor apagado o si no encuentra el comando `docker`.

**Qué hacer.**

1. Arranca tu motor: abre Docker Desktop, OrbStack o Rancher Desktop, o ejecuta `colima start`. La app vuelve a comprobarlo sola, y al abrirse lo abre ella si tiene algo que iniciar (ver [Al abrir Dockyard](uso-diario.md#al-abrir-dockyard)).
2. Si sigue fallando, mira qué contexto usa Docker: `docker context show` lo dice, `docker context ls` lista los que hay y `docker context use <nombre>` cambia al bueno (con [Colima](../glosario.md#colima), `colima`).
3. Si el error es «No se encontró el comando docker», la app no encontró el binario. No hereda el `PATH` de tu terminal: lo busca en `/opt/homebrew/bin`, `/usr/local/bin`, `/usr/bin` y dentro de Docker Desktop y OrbStack. Instala Docker en uno de esos sitios.

**En [modo administrado](../glosario.md#modos-del-entorno)** el aviso dice «La máquina de Dockyard no responde» y ofrece «Iniciar»: la máquina se detuvo desde Ajustes o al reiniciar el Mac. Púlsalo o vuelve a abrir Dockyard, que la inicia siempre. Si se detuvo sola con la app abierta, Dockyard la inicia de nuevo (ver [La máquina de Dockyard no arranca](#la-máquina-de-dockyard-no-arranca)). El comando `dockyard` no la inicia nunca: con ella detenida, `dockyard up` falla y lo dice.

Los modos y los motores compatibles están en [Docker](docker.md). Cómo funciona por dentro: [arquitectura/entorno-de-contenedores.md](../arquitectura/entorno-de-contenedores.md).

## Docker no se abrió o no respondió a tiempo

**Cómo se ve.** Al abrir Dockyard, la [capa de arranque](../glosario.md#capa-de-arranque) cubre la ventana con «No se pudo iniciar Docker» y el motivo: «No se pudo abrir Docker Desktop. Ábrelo tú y Dockyard seguirá.» (u OrbStack, Rancher Desktop…), «Docker no respondió en 2 minutos.» o el error de Colima. Con la ventana cerrada, una notificación: «No se pudo iniciar todo al abrir Dockyard».

**Por qué.** Al abrirse, si Docker no responde, Dockyard abre tu motor y lo espera hasta 2 minutos antes de iniciar el router y lo marcado. Falla si la app del motor no está instalada o no se deja abrir, si `colima start` falla, o si el motor tarda más (la primera vez tras una actualización, o con poca memoria libre). Un motor que Dockyard no reconoce (un `DOCKER_HOST` o un contexto a medida) no se abre: solo se espera.

**Qué hacer.**

1. «Ver registro» en la capa muestra lo que pasó, también lo que escribió Colima; está en `~/.dockyard/logs/launch.log`.
2. Abre tu motor a mano y pulsa «Reintentar», o «Seguir sin Docker» para usar la app mientras tanto: el aviso de Docker se queda hasta que responda.

**Si falló otra cosa** («No se iniciaron shop, mysql.»), Docker sí respondió: lo que no arrancó tiene su propio fallo en su tarjeta y en su registro. Los demás se iniciaron igual.

Qué hace Dockyard al abrirse: [Al abrir Dockyard](uso-diario.md#al-abrir-dockyard); cómo es la capa mientras espera, en [La capa de arranque](uso-diario.md#la-capa-de-arranque). Cómo funciona por dentro: [arquitectura/ciclo-de-vida.md](../arquitectura/ciclo-de-vida.md#el-arranque-automático).

## El asistente aparece al abrir Dockyard

**Cómo se ve.** Dockyard abre el asistente en «Falta algo», aunque ya lo terminaste otra vez.

**Por qué.** Al abrirse, antes de iniciar nada, Dockyard comprueba lo que no puede faltar: con tu Docker, el comando `docker` con Compose y Buildx; con la máquina de Dockyard, sus herramientas y que la máquina exista. Si algo falla (desinstalaste Docker, actualizaste Homebrew y quitó una fórmula, borraste la máquina con `colima delete`, tu Docker trae un Compose o un Buildx más antiguo de lo que necesita Dockyard), no inicia nada y abre el asistente en esa comprobación.

**Qué hacer.** Sigue el asistente: «Instalar…» instala lo que falta, actualiza la herramienta demasiado antigua y, con la máquina de Dockyard, la vuelve a crear. Con tu Docker, una versión antigua se arregla actualizándolo o pasando a la máquina de Dockyard. Si prefieres arreglarlo a mano, «Volver a comprobar» lo ve.

Qué se comprueba y qué hace Dockyard si falla: [Las comprobaciones](primer-uso.md#las-comprobaciones).

## No se pudo instalar

**Cómo se ve.** El asistente, o la tarjeta «Entorno» de Ajustes, dice «No se pudo instalar» con el motivo, debajo del registro de la instalación.

**Por qué.** Dockyard instala con Homebrew una lista fija de fórmulas y, si falta, Homebrew mismo (ver [Cadena de suministro](seguridad.md#cadena-de-suministro)). Falla sin conexión a internet, si cancelas la contraseña de administrador al instalar Homebrew, si macOS no confía en su paquete o si `brew` falla (un Homebrew a medio actualizar, permisos de su carpeta, espacio en disco).

**Qué hacer.**

1. Lee el registro: está en el asistente y en `~/.dockyard/logs/setup.log`. El error de `brew` suele decir qué pasa.
2. «Reintentar» solo hace lo que sigue faltando: lo que ya se instaló no se repite.
3. Si `brew` está roto, prueba `brew doctor` en la terminal, arréglalo y vuelve a comprobar.
4. Lo que instaló Dockyard se puede actualizar luego desde Ajustes → «Entorno» → «Actualizar herramientas…». Solo actualiza lo que instaló él.

Qué instala Dockyard según el modo: [Primer uso](primer-uso.md).

## La máquina de Dockyard no arranca

**Cómo se ve.** Con la app abierta, el aviso dice «La máquina de Dockyard se detuvo» y, si no pudo iniciarla, «La máquina de Dockyard no responde» con el motivo, «Reintentar» y «Ver registro». En Ajustes, la fila «Máquina de Dockyard» en rojo.

**Por qué.** Si la máquina se detiene sin que se lo pidas (el Mac se quedó sin memoria, Colima falló), Dockyard la inicia de nuevo una vez y vuelve a iniciar el router y lo que estaba en marcha. Si falla, no lo intenta más hasta que pulses «Reintentar». Suele fallar por falta de memoria libre, o porque la máquina se eliminó fuera de Dockyard.

**Qué hacer.**

1. «Ver registro» lleva a Ajustes, donde está el registro de la operación (`~/.dockyard/logs/runtime.log`), con lo que escribió Colima.
2. Cierra apps que ocupen memoria y pulsa «Reintentar».
3. Si dice que la máquina no existe, ábrela de nuevo con el asistente (Ajustes → «Abrir el asistente»), que la vuelve a crear.

La máquina y qué se puede hacer con ella: [Docker](docker.md). Cómo funciona por dentro: [arquitectura/ciclo-de-vida.md](../arquitectura/ciclo-de-vida.md#si-la-máquina-de-dockyard-se-detiene).

## La máquina no acepta los recursos nuevos

**Cómo se ve.** Al pulsar «Aplicar…» en Ajustes → «Entorno de contenedores», la operación falla con «Colima no pudo iniciar la máquina de Dockyard con los valores nuevos, así que volvió a los anteriores».

**Por qué.** Aplicar reinicia la máquina: los proyectos, los complementos y el router se detienen y vuelven a iniciarse. Si no arranca con los valores nuevos (más memoria de la que el Mac puede dar en ese momento, por ejemplo), Dockyard vuelve a los anteriores y los ajustes no cambian. Si tampoco arranca con los anteriores, el fallo dice «ni de nuevo con los anteriores, así que está detenida».

**Qué hacer.** Pide menos memoria o cierra otras apps y vuelve a aplicar. Si la máquina quedó detenida, iníciala desde Ajustes. Una carpeta que no se puede compartir (falta, o tiene `:`) se rechaza con «La máquina de Dockyard no puede compartir…» antes de detener nada: quítala de la lista y vuelve a aplicar. Una que ya se compartía y está en un disco desconectado no bloquea el cambio. El disco solo puede crecer: Colima no deja reducirlo. Los rangos de cada campo: [Recursos](docker.md#recursos).

## Un proyecto en un disco externo no se inicia

**Cómo se ve.** Iniciar el proyecto falla con «Docker no ve …: no está entre las carpetas que comparte su motor, así que los contenedores la encontrarían vacía.».

**Por qué.** Docker solo ve las carpetas que su motor comparte. Tu carpeta personal y la de Dockyard se comparten siempre; un disco externo, no.

**Qué hacer.** Mueve el proyecto a tu carpeta personal o comparte esa carpeta: con la máquina de Dockyard, en Ajustes → «Entorno de contenedores» → «Añadir carpeta…»; con tu Docker, en los ajustes de tu motor (ver [Docker](docker.md)).

## Dockyard no se abre al iniciar sesión

**Cómo se ve.** «Abrir Dockyard al iniciar sesión» está marcado en Ajustes, pero al iniciar sesión Dockyard no aparece en la barra de menús. O se abre con la ventana, como si lo hubieras abierto a mano.

**Por qué.** Lo abre un [LaunchAgent](../glosario.md#launchagent) propio, `~/Library/LaunchAgents/mx.aydev.dockyard.login.plist`, que apunta a la app donde estaba al marcar la casilla. No la abre si lo desactivaste en Ajustes del Sistema → General → Ítems de inicio, si la app cambió de sitio después, o si macOS lo bloqueó. Se abre con la ventana si el archivo se editó a mano.

**Qué hacer.**

1. Mira en Ajustes del Sistema → General → Ítems de inicio que Dockyard esté permitido.
2. Desmarca y vuelve a marcar la casilla en Ajustes de Dockyard: reescribe el agente con la ruta actual de la app.
3. `launchctl print-disabled gui/$(id -u)` dice si macOS lo tiene desactivado (`disabled` o `true` junto a su nombre).

Cómo se activa: [Abrir al iniciar sesión](uso-diario.md#abrir-al-iniciar-sesión).

## El router no arranca

**Cómo se ve.** Al iniciar el router o un proyecto, la operación falla con «No se pudo iniciar el router» seguido del mensaje de Docker (en la terminal, «The router could not be started»). Ajustes lo muestra bajo la fila «Router (Caddy)»; si Caddy llegó a arrancar y se cayó, «Registro», en esa fila, muestra por qué.

**Por qué.** Casi siempre, otro programa ocupa el puerto 80 o el 443 del equipo: otro servidor web (el nginx de Laravel Herd o Valet, Apache) u otro contenedor que publica esos puertos. El mensaje de Docker suele hablar de un puerto ocupado (`address already in use` o `port is already allocated`).

**Qué hacer.**

1. Mira quién escucha en el puerto:

    ```bash
    sudo lsof -nP -iTCP:80 -sTCP:LISTEN
    sudo lsof -nP -iTCP:443 -sTCP:LISTEN
    docker ps --filter publish=80 --filter publish=443
    ```

2. Detén ese programa o ese contenedor y vuelve a iniciar el router (Ajustes → «Iniciar», o `dockyard router up`).
3. Si los dos tienen que convivir, cambia los puertos del router en Ajustes → Preferencias («Puerto HTTP» y «Puerto HTTPS»; ver [ajustes](ajustes.md)). Las direcciones llevarán el puerto: `https://shop.localhost:8443`.

Los puertos que publica el compose de un proyecto registrado no cuentan: Dockyard los quita al levantarlo. Un compose lanzado fuera de Dockyard, en cambio, sí puede ocuparlos.

Cómo funciona por dentro: [arquitectura/router.md](../arquitectura/router.md#el-stack).

## El navegador avisa del certificado

**Cómo se ve.** «La conexión no es privada» o parecido al abrir `https://<proyecto>.localhost`.

Mira la fila «Autoridad certificadora local» de Ajustes → «Entorno»:

| Ajustes dice | Qué hacer |
|---|---|
| «Aún no se ha creado. Se crea con el primer certificado.» | Activa HTTPS en un proyecto o pulsa «Crear CA». Después, «Recargar» en la fila del router (ver abajo). |
| «Creada, pero macOS aún no confía en ella.» | Pulsa «Confiar…» y acepta el diálogo de contraseña de macOS. Si lo cancelaste antes, el certificado quedó emitido y solo falta este paso. |
| Que macOS confía, y aun así avisa | Mira las causas de abajo. |

Otras causas:

- **Firefox** usa su propio almacén de certificados ([NSS](../glosario.md#nss)). «Confiar…» confía en la CA también ahí si está instalado `certutil` (la fórmula `nss` de Homebrew); si no, la operación termina con un aviso. Instálalo desde Ajustes → «Entorno», pulsa «Confiar…» otra vez y reinicia Firefox.
- **Acabas de crear la CA y el router no la tomó.** Crearla recarga el router. Si Caddy rechazó esa recarga, nada que no tenga su propio certificado responde por HTTPS (los proyectos sin HTTPS forzado, las consolas de los complementos, el [sitio comodín](../glosario.md#sitio-comodin)): el aviso sale en la terminal con `dockyard ca`, pero Ajustes aún no lo muestra. Pulsa «Recargar» en Ajustes o ejecuta `dockyard router reload` para ver el error.
- **Solo fallan los recursos de [Vite](../glosario.md#vite)**, con un error de TLS y la página bien. Otro servidor del Mac escucha en `[::1]` en el puerto de Vite del proyecto (un `npm run dev` fuera de Docker) y el navegador habla con él. Al iniciar el proyecto, Dockyard lo avisa con el puerto. Detén ese servidor o cambia el puerto de Vite en el compose; los composes generados ya usan uno a partir del 15173 (por qué: [arquitectura/dns.md](../arquitectura/dns.md#ipv4-e-ipv6)).
- **macOS no acepta la confianza.** Si tras «Confiar…» sigue sin confiar, hazlo a mano: en Acceso a Llaveros, busca «mkcert development CA» en el [llavero](../glosario.md#llavero) de inicio de sesión, abre «Confiar» y elige «Confiar siempre» para SSL.
- **Quieres empezar de cero, o la llave de la CA pudo filtrarse.** Renueva la CA desde Ajustes («Renovar…») o con `dockyard ca rotate`, y reinicia el navegador si tenía los sitios abiertos.

Cómo se crea, se confía, se renueva y se elimina la CA: [La CA local y la confianza](https-y-dominios.md#la-ca-local-y-la-confianza). Cómo funciona por dentro: [arquitectura/https.md](../arquitectura/https.md#confiar-en-la-ca).

## Una carpeta sin compose no se puede agregar

**Cómo se ve.** El diálogo de agregar dice «Esta carpeta necesita un compose» y no deja pulsar «Agregar proyecto»; `dockyard link` y `dockyard check` fallan con «This folder has no compose file, and Dockyard only generates one for Laravel, WordPress and Vite projects. Add a compose file to it.».

**Por qué.** Dockyard solo genera un compose para proyectos Laravel, WordPress y Vite, y no reconoce la carpeta como ninguno de los tres.

**Qué hacer.** Agrega un `compose.yaml` a la carpeta y vuelve a elegirla: Dockyard lo usa tal cual. Si es un proyecto Laravel o Vite, comprueba que `composer.json` pide `laravel/framework` o que `package.json` tiene `vite` entre sus dependencias.

Cómo se agrega un proyecto: [Agregar un proyecto](proyectos.md#agregar-un-proyecto).

## El dominio no abre lo que esperas

### «Proyecto no registrado»

**Por qué.** El router no tiene un [sitio](../glosario.md#sitio) para ese nombre.

**Qué hacer.** Comprueba el nombre exacto con `dockyard list`: el dominio es el [slug](../glosario.md#slug), que puede no coincidir con el nombre de la carpeta. Si el proyecto aparece y aun así no abre, `dockyard router sync` vuelve a escribir los sitios desde el registro.

Si la página dice «Nombre reservado», ese nombre lo usa Dockyard y ningún proyecto puede tenerlo: registra el proyecto con otro (`dockyard link --name=…`; ver [proyectos](proyectos.md)).

### Una página de error de Dockyard (502, 503 o 504)

**Por qué.** El router no consigue respuesta del [servicio](../glosario.md#servicio) web del proyecto. La página muestra adónde intentó llegar (el [upstream](../glosario.md#upstream)). Si la página de error es de tu app, el router no tiene nada que ver: la respuesta pasa tal cual.

**Qué hacer.**

1. ¿Está iniciado el proyecto? `dockyard ps` en su carpeta. Si acaba de arrancar, el router reintenta durante 5 segundos; espera y recarga.
2. ¿Escucha la app en el puerto registrado? El servicio y el puerto están en el detalle del proyecto; si el contenedor escucha en otro, cámbialo ahí (ver [proyectos](proyectos.md)).
3. ¿Lo levantaste fuera de Dockyard? Un `docker compose up` a mano no aplica el [override](../glosario.md#override) de Dockyard, así que el servicio no entra en la [red compartida](../glosario.md#red-compartida) y el router no lo encuentra. Usa `dockyard up`, o `dockyard compose …` para cualquier otro subcomando: los dos aplican el override.
4. Mira `dockyard logs` por si la app falla al arrancar.

Cómo funciona por dentro: [arquitectura/router.md](../arquitectura/router.md#páginas-de-error).

### `*.localhost` no resuelve

**Cómo se ve.** Ajustes marca con un aviso la fila «Nombres .localhost».

**Por qué.** macOS resuelve cualquier `*.localhost` a `127.0.0.1` por su cuenta, sin DNS. Si no lo hace, algo cambió la resolución del sistema (un resolvedor o un perfil de red a medida). Dockyard no la toca ni necesita `/etc/hosts`.

Los dominios que usa Dockyard: [HTTPS y dominios](https-y-dominios.md). Cómo funciona por dentro: [arquitectura/dns.md](../arquitectura/dns.md).

### Un contenedor no llega a un complemento

**Por qué.** Solo los servicios que Dockyard conecta a la red compartida alcanzan a los complementos: el servicio web y los que llevan `dockyard.host` o `dockyard.vite`. Una cola o un *worker* no.

**Qué hacer.** Añade la red al servicio en el [override personalizado](../glosario.md#override-personalizado) (ver [Override personalizado](personalizacion.md#override-personalizado)). El host, el puerto y las credenciales están en el panel del complemento o en `dockyard addon show <nombre>` (ver [Conectar un proyecto](complementos.md#conectar-un-proyecto)).

## npm o Composer no tienen permiso

**Por qué.** `dockyard npm` y `dockyard composer` escriben con tu usuario. Si un contenedor corre como `root` y mira la misma carpeta, como hace Vite, npm falla con `EACCES` al escribir en `node_modules` y Composer con `touch(): Utime failed` o «Permission denied» en `vendor/`.

**Qué hacer.** `dockyard doctor` dice qué servicios corren así.

- **El compose lo generó Dockyard:** reinicia el proyecto (`dockyard restart <nombre>`). Al iniciarlo, Dockyard ejecuta Node con tu usuario y te da el volumen `node_modules`, sin borrar nada. Si cambiaste la orden del servicio de Node, ponle `user:` (ver [El compose generado](personalizacion.md#el-compose-generado)).
- **El compose es tuyo:** Dockyard no cambia el usuario de tus servicios. Añade `user: "<uid>:<gid>"` y la variable `HOME: /tmp` al que corre como `root`, con lo que dan `id -u` e `id -g` en tu Mac. Un volumen de `node_modules` que ya existe sigue siendo de `root`: dáselo a tu usuario con `docker run --rm -v <volumen>:/v alpine chown -R <uid>:<gid> /v`.
- **Acabas de borrar `vendor/` en el Mac:** el contenedor puede tardar un segundo en verlo, y Composer dice «does not exist and could not be created». Vuelve a ejecutarlo.

## Vite no recarga al editar

**Por qué.** Colima no avisa a los contenedores de los archivos que cambias en el Mac. Dockyard hace que Vite los revise él mismo, en los composes que genera y en los servicios de los tuyos con la etiqueta `dockyard.vite`.

**Qué hacer.**

- Reinicia el proyecto (`dockyard restart <nombre>`), para que Vite reciba el cambio.
- Si el compose es tuyo, pon la etiqueta `dockyard.vite: "true"` al servicio de Vite, o añade tú `CHOKIDAR_USEPOLLING: "1"` y `CHOKIDAR_INTERVAL: "300"` a sus variables.
- Si tu `vite.config` menciona `usePolling`, decide él: comprueba que lo activa.

Para que gaste menos CPU, ignora `vendor/` (ver [El compose generado](personalizacion.md#el-compose-generado)).

## Docker guarda volúmenes que ya no usas

**Por qué.** Eliminar un complemento sin «Borrar también los datos» deja su volumen, a propósito, y quitar un proyecto con compose generado sin detenerlo deja los suyos.

**Qué hacer.** Bórralos desde Ajustes → «Volúmenes sin dueño» o con `dockyard volumes remove` (ver [Volúmenes sin dueño](datos-y-respaldo.md#volúmenes-sin-dueño)). Solo aparecen volúmenes que Dockyard sabe suyos; los demás se borran con `docker volume rm`.

## Docker ocupa mucho disco

**Por qué.** Docker conserva las imágenes que ya no se usan, por ejemplo las de una versión anterior de Dockyard, y la caché de cada build. Dockyard borra solo lo que sabe suyo: la imagen anterior de las miniaturas al construir la nueva y, en [la máquina de Dockyard](docker.md#la-máquina-de-dockyard), la caché de build que nadie usó en una semana. En tu Docker no toca la caché, porque también es la de tus otros proyectos.

**Qué hacer.** Mira qué ocupa y borra lo que no uses. La caché se vuelve a crear en el siguiente build, que tardará más:

```bash
docker system df                        # cuánto ocupa cada cosa
docker builder prune --filter until=168h  # la caché de build que no se usa desde hace una semana
docker image ls                         # las imágenes; se quitan con docker image rm
```

Tras actualizar a una versión con imágenes más pequeñas, las que sobran son las de Composer sin `-alpine` (`serversideup/php:8.4.28-cli`, por ejemplo), y la base de la imagen anterior de las miniaturas, que está en la caché de build. Si usas la máquina de Dockyard, pon delante de cada orden su [`DOCKER_HOST`](docker.md#desde-la-terminal).

## Una operación no termina

**Cómo se ve.** Un proyecto o un complemento sigue «en curso» y sus botones no responden: mientras una operación está en curso, no se puede lanzar otra sobre lo mismo.

**Por qué.** El proceso sigue trabajando (una imagen grande que se descarga, por ejemplo) o se quedó esperando algo. Si muere sin avisar, la app lo nota al momento (a los 15 segundos, si murió al arrancar) y la da por fallida con «La operación se detuvo de forma inesperada. Revisa el registro.»: una operación «en curso» tiene su proceso vivo.

**Qué hacer.**

1. Mira su registro (la pestaña Actividad del proyecto, la sección «Registro» del complemento, o `~/.dockyard/logs/<operación>.log`, por ejemplo `project.shop.log`): si avanza, está trabajando.
2. Si no avanza, cancélala (ver [Cancelar una operación](uso-diario.md#cancelar-una-operación)). Lo que ya hizo no se deshace: vuelve a lanzar la acción.

Cómo funciona por dentro: [arquitectura/operaciones.md](../arquitectura/operaciones.md).

## El comando `dockyard` no funciona

**Cómo se ve.** `dockyard: command not found`; el comando dice «The Dockyard app this command was installed from is no longer there»; o Ajustes, en la fila «Comando dockyard», dice que el comando apunta a un Dockyard que ya no está, que ejecuta otra copia de Dockyard o que es de otra versión.

**Qué hacer.** En Ajustes, fila «Comando dockyard», pulsa «Instalar…» o «Reinstalar…». Lo instala en `/usr/local/bin/dockyard` y pide la contraseña de administrador. El comando apunta a una instalación concreta de la app: si la mueves, la actualizas o cambias de copia, vuelve a instalarlo. Más en [Instalar el comando](cli.md#instalar-el-comando).

## La base del registro da error

Proyectos, servicios y complementos están en `~/.dockyard/dockyard.sqlite`, la [base del registro](../glosario.md#base-del-registro). Cuatro errores vienen de ella (en la terminal salen en inglés, como aquí; en la app, en español):

| Mensaje | Por qué | Qué hacer |
|---|---|---|
| «Dockyard cannot read its database» | El archivo no abre o está dañado (un disco que falla, una copia a medias, un archivo que no es una base). | Abre la app: muestra una pantalla para restaurar una copia o empezar con un registro vacío, y aparta la base dañada sin borrarla (ver [Recuperar el registro](datos-y-respaldo.md#recuperar-el-registro)). Mientras tanto, la app puede salir y detener el router, pero no los proyectos ni los complementos: detenlos con `docker compose down` si hace falta. |
| «This copy of Dockyard is older than its database» | La base la actualizó un Dockyard más reciente que el que ejecuta el comando. Pasa si el comando `dockyard` apunta a una copia antigua de la app o si volviste a una versión anterior. | Actualiza Dockyard o reinstala el comando desde Ajustes. Para volver de verdad a una versión anterior hace falta un respaldo de la base de antes de actualizar (ver [Restaurar](datos-y-respaldo.md#restaurar)). |
| «Another Dockyard process is still updating the database» | Otro proceso lleva más de 30 segundos actualizando la base, o murió a mitad. | Vuelve a probar en un momento: el candado caduca solo al minuto. |
| `database is locked` | Otro proceso tuvo la base ocupada escribiendo más de 5 segundos. No debería pasar; casi siempre es una carpeta de datos en un volumen de red o en una carpeta sincronizada. | Usa una carpeta de un disco local (ver [Carpeta en iCloud o en red](datos-y-respaldo.md#carpeta-en-icloud-o-en-red)). Si pasa en disco local, mira el registro de la app ([Dónde mirar primero](#dónde-mirar-primero)). |
