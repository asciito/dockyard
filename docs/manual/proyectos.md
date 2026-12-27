# Proyectos

Cómo llevar un [proyecto](../glosario.md#proyecto) a Dockyard y dejarlo respondiendo en `https://<proyecto>.localhost`: agregarlo, elegir qué [servicio](../glosario.md#servicio) recibe el dominio, dar subdominio a otros, resolver los puertos que chocan, iniciarlo y quitarlo. Es para quien usa la app. Nada de esto modifica el compose de tu carpeta.

## Agregar un proyecto

Un proyecto es una carpeta. Dockyard la registra con un nombre, del que sale su dominio, y la sirve a través del [router](../glosario.md#router). Los proyectos registrados se ven en **Proyectos**, cada uno en su tarjeta:

![Lista de proyectos con tres tarjetas: blog detenido, landing y shop en ejecución.](../imagenes/projects-list.png)

1. **Navegación.** «Proyectos», «Complementos» y «Ajustes».
2. **«Agregar proyecto».** Abre el diálogo para registrar una carpeta.
3. **El dominio.** `shop.localhost`; el candado cerrado indica HTTPS.
4. **Acciones de la tarjeta.** Reiniciar y detener el proyecto, o iniciarlo si está detenido.
5. **Estado del router.** Al pie de la barra lateral, con el botón para detenerlo o iniciarlo.

**Desde la app:** en **Proyectos**, pulsa «Agregar proyecto» y elige la carpeta con «Examinar…» o escribe su ruta completa. Mientras eliges, el diálogo muestra lo que Dockyard encontró: el framework y su versión, el compose que usará, el dominio y el servicio que lo recibirá. El campo «Nombre» es opcional; por defecto, el nombre de la carpeta. El diálogo no pregunta por HTTPS: se activa después, en el proyecto, y los proyectos nuevos lo traen según «HTTPS por defecto» en [Ajustes](ajustes.md#preferencias).

![Diálogo Agregar proyecto con la carpeta elegida y lo que Dockyard detecta en ella.](../imagenes/projects-add.png)

1. **«Carpeta del proyecto».** La ruta, escrita o elegida con «Examinar…».
2. **Lo detectado.** El framework y su versión, el lenguaje y el compose que usará.
3. **Servicio web.** El servicio y el puerto que reciben el dominio (`→ web:80`).
4. **El dominio.** Donde responderá el proyecto (`api.localhost`).
5. **«Agregar proyecto».** Registra el proyecto.

Al pulsar «Agregar proyecto», el proyecto se registra en segundo plano y aparece en la lista con una tarjeta provisional. Si falla, la tarjeta lo dice: «Ver registro» muestra la salida y «Descartar» la quita.

**Desde la terminal:** dentro de la carpeta, `dockyard link`.

```bash
cd ~/Code/tienda
dockyard link                      # tienda.localhost
dockyard link --name="Mi tienda"   # mi-tienda.localhost
```

`dockyard check` hace las mismas comprobaciones sin registrar nada. Y en un proyecto recién clonado que tiene compose, `dockyard up` pregunta si registrarlo antes de iniciarlo. Las demás opciones de `dockyard link` están en [el comando dockyard](cli.md#órdenes).

### Con su compose o con uno generado

- **Si la carpeta tiene compose**, Dockyard lo usa tal cual. Lee también lo que Compose cargaría por su cuenta: `compose.override.yml` y la variable `COMPOSE_FILE` del `.env`. La primera vez pregunta antes («¿Agregar … con su compose?») y no lo modifica: le aplica encima su [override](../glosario.md#override), que lo conecta a la [red compartida](../glosario.md#red-compartida) de Dockyard y libera los puertos del router.
- **Si no tiene compose**, Dockyard genera uno cuando reconoce el proyecto como Laravel, WordPress o Vite, con la imagen de la versión que pide (`composer.json`, `.nvmrc`…). Es un [compose generado](../glosario.md#compose-generado): vive en `~/.dockyard/composes`, no en tu carpeta, y se edita en la pestaña Compose. Qué levanta cada uno está en [Personalización](personalizacion.md).
- **Para añadir o cambiar servicios sin escribir el compose entero**, pon un `compose.dockyard.yml` en la carpeta: es el [override del proyecto](../glosario.md#override-del-proyecto), y Dockyard lo fusiona encima del compose, el generado o el tuyo. Una carpeta Laravel, WordPress o Vite con solo ese archivo se agrega con compose generado. Ver [Personalización](personalizacion.md#override-del-proyecto).
- **Cualquier otra carpeta sin compose se rechaza.** El diálogo muestra «Esta carpeta necesita un compose» y no deja pulsar «Agregar proyecto»; `dockyard link` falla con el mismo motivo. Agrega un compose a la carpeta y vuelve a elegirla.

Dockyard reconoce el [stack](../glosario.md#stack) por sus archivos, sin ejecutar nada, y lo prueba en este orden:

| Stack | Se reconoce por |
|---|---|
| Laravel | `laravel/framework` en `composer.json` (Statamic también cuenta) |
| WordPress | `johnpbloch/wordpress` o `roots/wordpress` en `composer.json`, o `wp-config.php`, `wp-config-sample.php` o `wp-content/` |
| Vite | `vite` en las dependencias de `package.json`, con Vue, React, Svelte o nada |

Gana el primero: un proyecto Laravel que usa Vite sale como Laravel. La vista del proyecto dice qué archivos lo delataron, en «Detectado por».

Cómo funciona por dentro: [arquitectura/proyectos.md](../arquitectura/proyectos.md) y [arquitectura/compose.md](../arquitectura/compose.md).

## Importar una carpeta

Para registrar de una vez varios proyectos que viven juntos (`~/Code`), pulsa «Importar carpeta» en **Proyectos** y elige la carpeta. Dockyard mira sus subcarpetas, solo un nivel, y lista las que tienen compose propio, todas marcadas. Desmarca las que no quieras y pulsa «Importar» (el botón dice cuántas). Elegirlas es la confirmación de su compose: no pregunta una por una.

Una subcarpeta sale sin marcar, con el motivo, si ya está registrada («Ya registrado»), si su nombre lo usa otra carpeta, un complemento o Dockyard («Nombre en uso») o si su compose no es válido («Compose no válido»). Las carpetas sin compose no aparecen: agrégalas una a una con «Agregar proyecto», que les genera el suyo.

En la terminal:

```bash
dockyard link --all ~/Code
```

Pregunta cuáles registrar, con todas marcadas, y sigue con las demás si una falla.

## Nombre y dominio

El nombre del proyecto da su [slug](../glosario.md#slug), y el slug es su dominio: «Mi Tienda_v2» responde en `mi-tienda-v2.localhost`. Lo que se escribe en la interfaz es el [nombre visible](../glosario.md#nombre-visible); el slug sale de él.

**Nombres reservados.** Ningún proyecto puede llamarse `dockyard` ni `localhost`, ni empezar por `dockyard-`: son del router y de los [complementos](../glosario.md#complemento). Tampoco puede llamarse como un complemento que ya existe, porque comparten nombres en la red. El diálogo lo dice en el campo «Nombre» («Ese nombre lo usa Dockyard. Elige otro nombre.» o «Ese nombre lo usa un complemento. Elige otro nombre.») y no deja agregarlo.

**Un nombre que ya es de otra carpeta.** El diálogo avisa y ofrece «Sobrescribir»; en la terminal, `--force`. Sobrescribir quita el proyecto anterior como si lo quitaras tú (ver [Quitar un proyecto](#quitar-un-proyecto)): se detienen sus contenedores y, si su compose era generado, se borran sus volúmenes. El nuevo no hereda nada de él.

**Volver a agregar la misma carpeta** actualiza su registro y conserva su dominio, su servicio web, su puerto y su HTTPS. Un nombre que cambiaría el dominio se rechaza: para eso está «Cambiar dominio».

### Cambiar el nombre visible

En la pestaña General, tarjeta «Enrutamiento», cambia «Nombre visible» y pulsa «Guardar». El dominio no cambia. En la terminal, `dockyard update --name="Tienda nueva"`.

### Cambiar el dominio

En la pestaña General, tarjeta «Dominio», pulsa «Cambiar dominio…» y escribe el nombre nuevo; el diálogo muestra en qué dominio quedará. En la terminal, `dockyard rename "Tienda nueva"` dentro de la carpeta.

- El dominio anterior deja de responder.
- Si el proyecto está en marcha, se detiene y no vuelve a iniciarse solo: inícialo y responderá en el dominio nuevo.
- Con HTTPS, el certificado del dominio nuevo se emite al iniciar.
- La carpeta, su compose y sus volúmenes no se tocan: el proyecto sigue con sus datos. Tus personalizaciones (el [override personalizado](../glosario.md#override-personalizado) y las [directivas personalizadas](../glosario.md#directivas-personalizadas)) pasan al nombre nuevo. La miniatura se borra y se vuelve a capturar cuando el sitio responde.

## La vista del proyecto

Pulsa un proyecto en la lista para abrir su vista. La cabecera muestra su estado, si el sitio responde mientras está en marcha («Sitio accesible», «La app responde 500», «Sin respuesta»; Dockyard lo comprueba en segundo plano, y el tooltip dice desde cuándo), su dirección y los botones para iniciarlo (o reiniciarlo), detenerlo y abrirlo en el navegador («Abrir»). Si Docker no responde, los botones para iniciarlo y detenerlo desaparecen («Abrir» se queda) y, bajo la cabecera, el aviso «Docker no responde» dice cómo resolverlo; si Dockyard usa su propia máquina, dice «La máquina de Dockyard no responde» y ofrece «Iniciar» (ver [Docker no responde](solucion-de-problemas.md#docker-no-responde)). Debajo, seis pestañas:

| Pestaña | Qué tiene |
|---|---|
| **General** | Los contenedores, su estado y los botones para iniciar, reiniciar o detener cada servicio; «Enrutamiento», con el nombre visible, el servicio web y el puerto del contenedor; «Vista previa», con la miniatura; [«Compartir en internet»](#compartir-en-internet); HTTPS y su certificado; «Iniciar al abrir Dockyard»; «Proyecto», con el compose, qué archivos lo delataron y cuándo se agregó, y botones para abrir la carpeta en Finder, en el editor o en la terminal; «Dominio» y «Quitar proyecto». |
| **Servicios** | Cada servicio del compose, con su dirección, su puerto y quién decidió cada cosa («Origen»), y «Configurar» para cambiarlo. Si hay choques de puertos, la tarjeta «Puertos del equipo». |
| **Compose** | La validación del compose, el override de Dockyard, tu override personalizado y, si es generado, el compose para editarlo. |
| **Logs** | Las últimas 300 líneas de los contenedores, en vivo mientras la pestaña está abierta. |
| **Actividad** | La salida de la última [operación](../glosario.md#operacion) del proyecto (iniciar, detener, emitir certificados…) y «Cancelar operación» mientras corre. |
| **Caddy** | La configuración del sitio que genera Dockyard para [Caddy](../glosario.md#caddy), el servidor del router, y tus directivas, con «Aplicar». |

Un punto junto a Servicios o Compose avisa de que algo necesita atención.

![Pestaña General del proyecto shop, con su dominio, los botones para reiniciarlo o detenerlo y las tarjetas HTTPS e Iniciar al abrir Dockyard.](../imagenes/project-overview.png)

1. **Pestañas.** «General», «Servicios», «Compose», «Logs», «Actividad» y «Caddy».
2. **El dominio.** El candado indica HTTPS; pulsarlo abre el sitio.
3. **«Reiniciar» y «Detener».** Un proyecto detenido muestra «Iniciar».
4. **«HTTPS».** El interruptor, «Emisor», «Expira», los dominios del certificado y «Regenerar certificado» (ver [HTTPS en cada proyecto](https-y-dominios.md#https-en-cada-proyecto)).
5. **«Iniciar al abrir Dockyard».** Ver [Iniciar al abrir Dockyard](#iniciar-al-abrir-dockyard).

Más abajo, la tarjeta «Proyecto» dice de dónde sale el proyecto y abre su carpeta:

![Tarjeta Proyecto de shop: el compose, cómo se detectó y los botones para abrir la carpeta.](../imagenes/project-overview-folder.png)

1. **«Compose», «Detectado por» y «Agregado».** El compose que usa, qué archivos delataron su stack y cuándo se agregó.
2. **«Finder», «Editor» y «Terminal».** Abren la carpeta del proyecto en esas apps (ver [Aplicaciones](ajustes.md#aplicaciones)).

HTTPS y el certificado se explican en [HTTPS y dominios](https-y-dominios.md); el override personalizado y las directivas, en [Personalización](personalizacion.md).

## Iniciar y detener

- **Iniciar** («Iniciar», o `dockyard up`) levanta el router si no está en marcha, emite el certificado si el proyecto tiene HTTPS y le falta, y crea los contenedores.
- **Detener** («Detener», o `dockyard down`) detiene los contenedores y los borra. Los volúmenes con nombre se quedan, así que la base de datos sigue ahí al volver a iniciar.
- **Reiniciar** («Reiniciar», o `dockyard restart`) hace las dos cosas.

Todo esto corre en segundo plano: la tarjeta y la cabecera dicen «Iniciando…» o «Deteniendo…» y la pestaña Actividad muestra la salida. En la lista puedes marcar varios proyectos y usar «Iniciar», «Reiniciar» o «Detener» para todos a la vez.

### Detener un solo servicio

En la pestaña General, cada fila de la tabla «Contenedores» tiene los botones de su servicio: reiniciar y detener si está en marcha, iniciar si está detenido. Mientras corre una operación del proyecto no se pueden pulsar, y el icono del que pulsaste gira hasta que termina. Si Docker no responde, no aparecen. Un proyecto que detuviste entero no tiene contenedores ni filas: inícialo con «Iniciar», en la cabecera.

En la terminal, dentro de la carpeta:

```bash
dockyard service stop queue      # detiene solo queue
dockyard service start queue     # lo inicia, con los servicios de los que depende
dockyard service restart queue   # crea su contenedor de nuevo
```

El proyecto sigue «En ejecución», con una nota al lado: «1 detenido por ti»; en la tabla de contenedores, el servicio dice «Detenido por ti». Lo que depende de él sigue en marcha, y si es el servicio web, el dominio deja de responder y la cabecera no lo cuenta como un fallo. Dockyard lo recuerda: al volver a abrir la app o recuperar la máquina, sigue detenido. Iniciar o reiniciar el proyecto entero lo inicia otra vez.

Un servicio que se detiene de otra forma, con `docker stop` o porque falló, deja el proyecto en «Parcial».

Si un contenedor falla y Docker lo vuelve a iniciar cada vez, el proyecto también queda en «Parcial», con la nota «1 se reinicia en bucle», y en la tabla el servicio dice «Se reinicia en bucle». Sus logs dicen por qué falla. Puedes detenerlo desde su fila mientras lo arreglas.

### Iniciar al abrir Dockyard

El interruptor «[Iniciar al abrir Dockyard](../glosario.md#iniciar-al-abrir)», en la pestaña General, inicia el proyecto cada vez que abres la app, después del router y de los complementos marcados. En la terminal, `dockyard autostart` lo activa y `dockyard autostart --off` lo quita. Qué pasa al abrir la app está en [Uso diario](uso-diario.md#al-abrir-dockyard).

## Qué servicio recibe el dominio

Dockyard elige el servicio web por su cuenta: el que se llama como un servidor web (`web`, `app`, `nginx`…) o el primero que declara un puerto. Mira cuál eligió en la pestaña **Servicios**: la columna «Dirección» dice dónde responde cada uno y «Origen», quién lo decidió («Tuyo», «Etiqueta» o «Detectado»).

![Pestaña Servicios de shop, con el servicio web, un servidor de Vite en su propio subdominio y la base de datos.](../imagenes/project-services.png)

1. **El servicio web.** `web` recibe `shop.localhost` en el puerto 80; Dockyard lo eligió («Detectado»).
2. **Un subdominio extra.** `vite.shop.localhost`; su «Origen» es «Etiqueta» porque sale de las [etiquetas `dockyard.*`](personalizacion.md#etiquetas-dockyard).
3. **«Puerto».** El del contenedor al que llega el router, no un puerto publicado en el Mac.
4. **La marca «Vite».** El servicio es un servidor de Vite.

Para cambiarlo:

1. En **Servicios**, pulsa «Configurar» en el servicio que quieres.
2. Marca «Servicio web» y revisa el puerto: es el del contenedor, no el del equipo.
3. Pulsa «Guardar». Dockyard vuelve a publicar el proyecto en segundo plano; si está en marcha, reinícialo para que el cambio llegue a sus contenedores.

Solo hay un servicio web: elegir otro le quita el dominio al anterior. En la terminal, dentro de la carpeta: `dockyard service set app --web --port=8080`. `dockyard service` lista cómo está cada servicio.

## Dar subdominio a otro servicio

Un panel de administración, un servidor de [Vite](../glosario.md#vite) o una herramienta de correo pueden tener su propia dirección, un [subdominio extra](../glosario.md#subdominio-extra): `admin.<proyecto>.localhost`.

1. En **Servicios**, «Configurar» en ese servicio.
2. Escribe el subdominio (`admin`) y, si hace falta, el puerto del contenedor. Tiene que ser una sola palabra de letras, dígitos y guiones que no use otro servicio.
3. Si es un servidor de Vite, marca «Servidor de Vite»: recibe el certificado del sitio para servir por HTTPS y la miniatura sale con sus estilos.

En la terminal: `dockyard service set panel --host=admin`.

Cualquier otro subdominio del proyecto (`lo-que-sea.<proyecto>.localhost`) lleva al servicio web.

Un servicio con `network_mode` no puede recibir dominio ni subdominio: no se une a la red de Dockyard, así que el router no lo alcanza. El diálogo lo dice al configurarlo.

## Deshacer una elección

Lo que eliges en la app gana a todo lo demás. «Volver a lo del compose», en el diálogo del servicio, lo olvida y deja decidir otra vez al compose. En la terminal, `dockyard service reset <servicio>`.

Si un servicio que configuraste desaparece del compose, Dockyard guarda lo que elegiste por si vuelve y lo marca con «Ya no está en el compose»; «Olvidar» lo borra.

Para dejar estas elecciones escritas en el compose, de modo que todo el equipo las tenga al clonar, están las [etiquetas `dockyard.*`](personalizacion.md#etiquetas-dockyard).

## Compartir en internet

Da al proyecto una dirección pública por la que se usa completo: el sitio, sus estilos y scripts de Vite con la recarga en caliente y los servicios con subdominio, todo en la misma dirección. Las bases de datos, Redis o las colas no se comparten ni hace falta: los servicios llegan a ellas dentro de Docker.

![Diálogo para compartir el proyecto shop: los servicios que se comparten y quién abre el túnel.](../imagenes/project-share.png)

1. **«Servicios que se comparten».** El servicio web siempre; los demás, los que marques. En una dirección cabe un solo servidor de Vite.
2. **«Túnel».** Quién da la dirección pública (ver la tabla). Solo sale con los dos instalados; con uno, se usa ese.
3. **«Abrir en el editor».** Los [ajustes del túnel](personalizacion.md#ajustes-del-túnel) de este proyecto, si necesitas alguno.

Con el proyecto en marcha, pulsa «Compartir…» en la tarjeta «Compartir en internet» de la pestaña **General**. Cuando el túnel está abierto, la tarjeta muestra la dirección para copiarla o abrirla, y «Dejar de compartir».

En la terminal, desde la carpeta del proyecto:

```bash
dockyard share                 # pregunta qué servicios y qué túnel
dockyard share --service=web --service=vite --provider=ngrok
dockyard share status          # la dirección
dockyard share stop
dockyard share login           # guarda el authtoken de ngrok
```

| | Cloudflare Tunnel | ngrok |
|---|---|---|
| Cuenta | No hace falta | Sí; pide su authtoken la primera vez |
| Dirección | Una nueva cada vez | Una nueva cada vez, o la fija de tu cuenta que pongas en los [ajustes del túnel](personalizacion.md#ajustes-del-túnel) |
| Límites del plan gratuito | 200 peticiones a la vez, sin Server-Sent Events | 1 GB y 20 000 peticiones al mes, y una página de aviso en la primera visita |

Qué túneles hay en tu Mac se decide en el paso [Compartir](primer-uso.md#compartir) del asistente, que los instala con Homebrew. Sin ninguno, la tarjeta ofrece «Elegir un túnel…», que lo abre. Si ya usas ngrok en este Mac, toma su authtoken de la configuración de ngrok, sin cambiarla.

**Cualquiera con la dirección puede entrar**, y el proyecto corre en modo de desarrollo: enseña sus errores en detalle. Deja de compartirlo al terminar. También deja de estar compartido al detenerlo, quitarlo, cambiar su dominio o su HTTPS, y con el teardown; reiniciarlo lo mantiene. Si cambias sus servicios o sus puertos, vuelve a compartirlo.

Lo que no llega a la dirección pública:

- Un subdominio que la app usa y que ningún servicio tiene en Dockyard, como `app.shop.localhost` en una app con varios dominios propios.
- Los archivos que la app enlaza en la consola o el S3 de un complemento.
- Un servicio al que la página llama por su puerto del equipo (`localhost:8080`): [dale un subdominio](#dar-subdominio-a-otro-servicio).

## Dos proyectos con el mismo puerto

Dos proyectos que publican el mismo puerto del equipo (por ejemplo, MySQL en el 3306) no pueden correr a la vez. Dockyard lo detecta entre los proyectos registrados y los complementos:

1. En **Servicios** aparece la tarjeta «Puertos del equipo» con cada choque y quién más publica el puerto.
2. «Usar el 3307» publica el servicio en el primer puerto libre; «Dejar de publicar» lo quita, si no necesitas llegar a él desde el equipo. Los demás contenedores del proyecto siguen llegando a él por su nombre.
3. El cambio se aplica al iniciar el proyecto. Tu compose no cambia: lo aplica el override de Dockyard. «Deshacer» vuelve al puerto del compose.

En la terminal: `dockyard service set db --publish=3306:3307` o `--unpublish=3306`. No se puede mover un puerto que el compose publica dentro de un rango (`8000-8005:8000-8005`) ni uno del router, ni llevarlo a un puerto del router o a uno que el proyecto ya publica. Si intentas iniciar un proyecto mientras otro en marcha publica el mismo puerto, el inicio falla y te dice la orden que lo resuelve.

Recuerda cambiar el puerto también donde lo uses desde el equipo: el cliente de base de datos o el `.env` de una app que corre fuera de Docker.

## Miniaturas

La tarjeta de cada proyecto en la lista y la «Vista previa» de la pestaña General muestran una [miniatura](../glosario.md#miniatura) del sitio: una captura de cómo se ve en el navegador. Mientras no hay ninguna, la tarjeta muestra las iniciales del framework.

- Solo se captura un sitio que responde: con los contenedores en marcha y la app contestando, aunque sea con un error suyo.
- Se renueva sola mientras el sitio responde. Cada cuánto lo dice el ajuste «Miniaturas de los sitios»; con 0 no hay capturas automáticas (ver [Ajustes](ajustes.md)).
- «Capturar ahora», el botón de la cámara en «Vista previa», captura al momento. En la terminal, `dockyard snapshot` (o `dockyard thumb`).
- Si una captura falla, el motivo aparece bajo la vista previa y se conserva la anterior.
- La captura se hace con un navegador dentro de un contenedor: la primera vez Docker tiene que preparar su imagen y tarda más.

Cómo funciona por dentro: [arquitectura/miniaturas.md](../arquitectura/miniaturas.md).

## Quitar un proyecto

En la pestaña General, tarjeta «Quitar proyecto», pulsa «Quitar de Dockyard» y confirma. En la terminal, `dockyard unlink` (o `dockyard forget`) dentro de la carpeta.

**Lo que se borra:** el registro del proyecto, su sitio en el router, su override, su certificado, su miniatura, tus personalizaciones (el override personalizado y las directivas de Caddy) y el historial de sus operaciones. En Dockyard no queda nada suyo: un proyecto nuevo con el mismo nombre empieza limpio.

**Lo que no se toca:** tu carpeta, con su código y su compose.

**Los contenedores y los datos** dependen de quién escribió el compose:

| El proyecto usa | Al quitarlo |
|---|---|
| Su compose | Se detienen los contenedores. Sus volúmenes y sus imágenes son tuyos y se quedan: si vuelves a agregar la carpeta, el proyecto sigue con sus datos. |
| Un compose generado | Se detienen los contenedores y se borran sus volúmenes, las imágenes que construyó y el compose generado. En la terminal pregunta antes (`--force` se lo salta). |

La casilla «Dejar los contenedores en marcha» (en la terminal, `--keep-running`) quita el proyecto sin detener nada. Si su compose era generado, sus volúmenes se quedan en Docker como [volúmenes sin dueño](../glosario.md#volumen-sin-dueno): Ajustes y `dockyard volumes` los listan para borrarlos (ver [Volúmenes sin dueño](datos-y-respaldo.md#volúmenes-sin-dueño)).

Si Docker no logra detener los contenedores, quitar el proyecto falla con su error y el proyecto sigue registrado, con todo lo suyo. Con Docker apagado no hay nada que detener y el proyecto se quita igualmente.

## Límites

- **Solo `.localhost`.** Cada proyecto responde en `<nombre>.localhost` y en los subdominios de sus servicios. No hay alias de dominio arbitrarios (`tienda.test`, un segundo dominio para el mismo proyecto) ni se puede cambiar el `.localhost` (ver [HTTPS y dominios](https-y-dominios.md)).
- **Un servicio web por proyecto.** Los demás llegan por subdominio.
- **Compose generado solo para Laravel, WordPress y Vite.** Cualquier otro proyecto necesita su propio compose.
- **Importar mira un solo nivel** de subcarpetas, y solo las que tienen compose.
- **Los choques de puertos se detectan entre proyectos y complementos.** Un puerto que ocupa otro programa del Mac solo se ve al iniciar, en el error de Docker.
- **Lo que pones en el override personalizado no se refleja en la app:** el servicio web, los puertos y lo que muestran las pestañas salen del compose del proyecto.

## Si algo no responde

- **El dominio abre la página equivocada:** revisa en **Servicios** qué servicio es el web y su puerto.
- **«Lectura aproximada» en la pestaña Compose:** Compose no pudo leer tu compose (suele faltar una variable del `.env`) y Dockyard lo leyó por su cuenta. Arregla el error que muestra y lo vuelve a leer solo; «Volver a analizar» lo fuerza.
- Lo demás (Docker que no responde, certificados, dominios que no abren) está en [solución de problemas](solucion-de-problemas.md).
