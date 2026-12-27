# Patrones

Cómo se combinan los [componentes](componentes.md) para resolver lo que se repite en Dockyard: la estructura de las dos ventanas, la navegación, los formularios, las confirmaciones, los estados vacío, cargando y error, las [operaciones](../glosario.md#operacion) en segundo plano, las notificaciones y las tablas. La fuente de verdad es el artifact del Design System **Dockyard** en Claude ([enlace](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd)), sección «Patrones».

Los textos de ejemplo siguen el vocabulario del glosario ([proyecto](../glosario.md#proyecto), [servicio](../glosario.md#servicio), [complemento](../glosario.md#complemento)); las reglas de redacción van en [contenido.md](contenido.md).

## Ventana principal

```
┌─────────────────────────────────────────────────────────────┐
│ ● ● ●                  shop · Dockyard                      │
├──────────────(‹)────────────────────────────────────────────┤
│ ◆ Dockyard    │ Proyectos › shop                            │
│ ▣ Proyectos   │ [SH] shop  ● En ejecución   [Reiniciar|…]   │
│ ◫ Complementos│      https://shop.localhost · Laravel 12    │
│ ⚙ Ajustes     │ General  Compose  Logs  Actividad  Caddy    │
│               │ ─────────────────────────────────────────── │
│               │ contenido (tarjetas)                        │
│ ┌───────────┐ │                                             │
│ │ ● Router  │ │                                    [toasts] │
│ └───────────┘ │                                             │
└───────────────┴─────────────────────────────────────────────┘
```

- `app-shell` con `sidebar` a la izquierda y la vista en `<main>`. La ventana abre a 1240×800 y se diseña para el mínimo, 960×640.
- Cada vista empieza con un `page-header`: el único `h1`, sus acciones y, si tiene, sus pestañas. En el detalle de un proyecto la cabecera es fija (`sticky`), con el monograma `lg`, el estado y la accesibilidad del sitio.
- El contenido va en tarjetas (`card`) con `space-6` entre ellas. A partir de `lg`, el detalle usa dos columnas: dos tercios para lo principal y un tercio para la [miniatura](../glosario.md#miniatura) y los datos.
- La ventana lleva la barra de título del sistema, con los botones de macOS y el título de la vista («shop · Dockyard»). macOS la dibuja y la arrastra: la página no tiene zonas de arrastre (`-webkit-app-region`), que [Electron](../glosario.md#electron) deja donde estaban hasta que la ventana se vuelve a maquetar y se quedarían con los clics de lo que pasa por debajo.
- La barra lateral se pliega y se abre con su botón flotante, un círculo con un chevron que nunca se va con el desplazamiento ([`sidebar`](componentes.md#sidebar)). Desde `lg` va montado en el borde de la barra lateral y la pliega a sus iconos o la despliega. Por debajo de `lg` la barra lateral se oculta, el botón queda en la esquina superior izquierda de la ventana y la abre sobre el contenido, hasta el pie; abierta, el botón va en su borde y la cierra.
- El estado del [router](../glosario.md#router) vive al pie de la barra lateral: tarjeta con `state-dot` `lg` (con una onda breve al activarse), «Router» y su detalle, y un botón de icono para iniciar o detener. Plegada, solo el punto con tooltip.
- Cerrar la ventana no detiene nada: Dockyard sigue en la barra de menús.

## Panel de la barra de menús

```
┌ menu-width ───────────────────────┐
│ Dockyard            Router activo │
│ ──────────────────────────────── │
│ PROYECTOS                         │
│ ● shop                     ■  ›  │  ← fila resaltada: fondo accent
│ ● blog · Iniciando…              │
│ COMPLEMENTOS                      │
│ ● mysql · MySQL :3306         ↗ ■ │
│ ──────────────────────────────── │
│ Detener el router                 │
│ Detener todo                      │
│ ──────────────────────────────── │
│ Complementos…                     │
│ Ajustes…                          │
│ ──────────────────────────────── │
│ Salir                detiene todo │
└───────────────────────────────────┘
```

- Es un menú, no una página: `menubar-shell` con densidad compacta, sin tarjetas, sin títulos grandes y sin [toasts](../glosario.md#toast).
- Un fallo o un aviso de algo lanzado desde el panel sale en un [`menubar.notice`](componentes.md#menubar-shell-y-menubarrow) arriba de la lista, en lugar del toast: uno a la vez, hasta cerrarlo o hasta que el panel se cierra. El panel crece para mostrarlo.
- Orden fijo: cabecera (abre la app, con el estado del router a la derecha), proyectos, complementos, acciones globales, accesos a la app y «Salir». Secciones separadas por `menubar.separator`.
- Cada proyecto y complemento es una fila con su `state-dot`. Pulsar la fila abre el sitio (proyecto) o el complemento en la app. Las acciones de fila (iniciar o detener, abrir la [consola web](../glosario.md#consola-web), ver detalles) aparecen al resaltar la fila y siempre se alcanzan con el teclado.
- Lo que se reinicia en bucle lo dice en su fila: «· 1 se reinicia en bucle» en un proyecto; en un complemento, «· Se reinicia en bucle» en lugar de su tipo y su puerto.
- Una operación en curso sustituye las acciones: la fila muestra «· <operación>…» y el punto late.
- Lo que abre la ventana principal termina en «…» («Ajustes…»), como en macOS.
- Sin Docker, las acciones que lo necesitan desaparecen y la cabecera dice «Docker no responde». Mientras el [arranque](#arranque) despierta Docker, dice su paso («Iniciando la máquina de Dockyard…»).
- Si la base del registro no se puede leer, solo quedan la cabecera, «Abrir Dockyard…» y «Salir» (ver [recuperar la base del registro](#recuperar-la-base-del-registro)).
- La lista desplaza a partir de 320 px de alto; el panel crece con el contenido entre 120 y 640 px.
- «Salir» indica a la derecha si detendrá todo; mientras sale, la fila dice «Deteniendo todo y saliendo…» y queda deshabilitada.

## Navegación

- **Barra lateral** para las secciones (Proyectos, Complementos, Ajustes). El elemento actual lleva `accent-soft` y `aria-current="page"`.
- **Breadcrumbs** solo en vistas de segundo nivel (el detalle de un proyecto), dentro del `page-header`.
- **Pestañas** para las partes de una misma cosa (General, Servicios, Compose, Logs, Actividad, [Caddy](../glosario.md#caddy)). La pestaña activa va en la URL (`?tab=logs`) para que el botón atrás y recargar la respeten. Una pestaña puede llevar un `state-dot` `sm` para avisar sin tener que abrirla: aviso en Compose si el archivo tiene problemas, aviso en Servicios si un servicio configurado ya no está en el compose o no puede unirse a la red compartida (un choque de puertos no lo enciende: averiguarlo lee el compose de todos los proyectos y el `state-dot` se pinta en cada sondeo), latido en Actividad si hay una operación en curso.
- **Panel lateral** (`modal` `flyout`) para crear o gestionar algo sin perder la lista de fondo: agregar un proyecto, agregar o gestionar un complemento. Si dentro hay pestañas, van en la cabecera fija del panel y al cambiar de pestaña el contenido vuelve arriba.
- Al quitar un proyecto que se está viendo (desde la app, el CLI o la barra de menús), el detalle vuelve a la lista y avisa con un toast.

## Formularios y validación

- Cada control va en un `field` con su etiqueta visible. Nada de marcadores de posición como etiqueta.
- Los campos obligatorios no se marcan; los opcionales llevan el badge «Opcional». En Dockyard casi todo es obligatorio.
- Los valores técnicos (rutas, [slugs](../glosario.md#slug), puertos, nombres de contenedor) van en `input` con `mono`. Los fijos se muestran como prefijo o sufijo del `input.group` (`https://` … `.localhost`).
- **Cuándo se valida:** al enviar. Los campos que cambian otros (elegir la carpeta, el servicio [upstream](../glosario.md#upstream)) se validan al cambiar (`wire:model.live`) para mostrar la previsualización al momento. No se muestran errores mientras se escribe.
- **Cómo se muestra un error:** bajo su campo, con icono y texto que dice qué hacer («Usa solo letras, números y guiones»). Si el error no es de un campo (el compose no es válido, el nombre ya existe en otra carpeta), un `callout` `danger` encima de los botones, con la acción para resolverlo («Sobrescribir»).
- **Al enviar con errores:** el foco va al primer campo inválido.
- **Botones:** la acción principal es `primary` y va a la derecha; «Cancelar» es `ghost` y va a su izquierda. El botón de enviar muestra el estado cargando y el formulario no se puede enviar dos veces.
- **Ajustes que se guardan al cambiar** (interruptores, apariencia, idioma): sin botón de guardar; un toast confirma solo si el cambio tiene efectos que no se ven (reiniciar el router).
- **Idioma:** en Ajustes, una tarjeta como la de Apariencia, con «Idioma» y «Por defecto sigue el idioma del sistema.» en la cabecera y, en sus acciones, un `radio.group` `segmented` `sm`: «Español», «English» y «Sistema» (`computer-desktop`). Cada idioma se nombra en sí mismo y lleva su `lang`. Al cambiarlo, Ajustes se vuelve a cargar entero en el idioma nuevo, barra lateral incluida, sin moverse del punto en que estaba; el panel de la barra de menús lo sigue en su siguiente actualización.
- **Previsualización:** antes de registrar un proyecto se muestra lo detectado (monograma, framework, servicio y puerto) con `detail-list`; el usuario confirma o corrige.
  - **Sin compose** no hay aviso ni paso previo: «Agregar proyecto» genera uno en `~/.dockyard/composes` y la línea del framework dice «compose generado por Dockyard». Se revisa después en la pestaña Compose.
  - **Sin compose y sin borrador** (la carpeta no es Laravel, WordPress ni Vite), un `callout` `danger` «Esta carpeta necesita un compose» dice que Dockyard solo genera uno para esos tres y que hay que agregarle uno; el botón queda desactivado.
  - **Con compose propio** en una carpeta que no está registrada, un `callout` `warning` («Esta carpeta ya tiene compose») dice que Dockyard lo usará tal cual y qué le aplica el override; el botón sigue activo y, al pulsarlo, se [confirma](#confirmar-lo-que-se-acepta-a-sabiendas) antes de registrar.
  - **Al confirmar**, el diálogo se cierra y el proyecto se agrega en segundo plano ([Operación en curso](#operación-en-curso), punto 10).

### Importar una carpeta

Para registrar de una vez los proyectos de una carpeta (`~/Code`, por ejemplo): cada subcarpeta con compose propio es un proyecto. Las que no tienen compose se agregan una a una con «Agregar proyecto», que genera el suyo si son Laravel, WordPress o Vite.

```
┌ modal flyout ─────────────────────────────────────────┐
│ Importar carpeta                                      │
│ Registra de una vez las subcarpetas con compose.      │
│                                                       │
│ Carpeta                                               │
│ [/Users/ana/Code                       ] [Examinar…]  │
│                                                       │
│ Subcarpetas con compose · 2 de 3 elegidas             │
│ [✓] blog                                              │
│     Laravel 12 · compose.yaml · blog.localhost        │
│ [✓] shop                                              │
│     Vite 6 · docker-compose.yml · shop.localhost      │
│ [ ] wiki   [Ya registrado]                            │
│     Ya es el proyecto wiki.                           │
│                                                       │
│ Dockyard usará el compose de cada una tal cual.       │
│                         [Cancelar] [Importar 2]       │
└───────────────────────────────────────────────────────┘
```

- **Dónde:** «Importar carpeta» (`icon="arrow-down-tray"`, sin variante) en las acciones de la cabecera de Proyectos, a la izquierda de «Agregar proyecto».
- **Diálogo:** `modal` `flyout` «Importar carpeta», con «Registra de una vez las subcarpetas con compose.». El `field` «Carpeta» es el de «Agregar proyecto» (`input` `mono` y «Examinar…», con los mismos errores; enviado vacío: «Elige la carpeta con tus proyectos.»), y la lista se rehace al cambiarla, con «Buscando proyectos…» mientras tanto.
- **Lista:** un `fieldset` «Subcarpetas con compose · <n> de <total> elegidas» con un `field` `inline` y su `checkbox` por subcarpeta, por orden alfabético. Etiqueta, el nombre de la carpeta; descripción, «<framework> · <archivo de compose> · <dominio>». Empiezan elegidas todas las que se pueden importar.
- **Las que no se pueden importar** tienen la casilla desactivada, el motivo en el `badge` de la etiqueta y qué hacer en la descripción: «Ya registrado» («Ya es el proyecto <slug>.»), «Nombre en uso» («Otra carpeta, un complemento o Dockyard usan <slug>. Agrégala con otro nombre.») y «Compose no válido» (su primer error).
- **Sin subcarpetas con compose:** `empty-state` «Ninguna subcarpeta tiene compose», con «Agrega las carpetas sin compose una a una con «Agregar proyecto»: Dockyard genera el suyo.».
- **Pie:** sobre los botones, `small` `muted` «Dockyard usará el compose de cada una tal cual, sin cambiarlo.»: elegirlas es la confirmación del compose propio, así que no se pregunta otra vez. «Cancelar» (`ghost`) e «Importar <n>» (`primary`), desactivado si no hay ninguna elegida.
- **Al importar**, el diálogo se cierra y cada proyecto se agrega en segundo plano como su propia operación, con su tarjeta provisional ([Operación en curso](#operación-en-curso), punto 10).
- **CLI:** `dockyard link --all [carpeta]` (sin carpeta, la actual) lista lo mismo y, en una terminal, deja elegir con todas marcadas; sin terminal registra todas las que se pueden importar.

## Entorno de contenedores

Qué Docker usa Dockyard ([modos del entorno](../glosario.md#modos-del-entorno)) y, en modo administrado, la [máquina de Dockyard](../glosario.md#maquina-administrada), con sus recursos y sus carpetas compartidas. Es una tarjeta de Ajustes, bajo «Entorno», hecha con componentes que ya existen.

```
┌ card ──────────────────────────────────────────────────────┐
│ Entorno de contenedores                     [Cambiar…]     │
│ Dockyard usa su propia máquina de Colima.                  │
│────────────────────────────────────────────────────────────│
│ ✓ Máquina de Dockyard             [⟳ Reiniciar][■ Detener] │
│   En ejecución.                                            │
│────────────────────────────────────────────────────────────│
│ CPU            Memoria (GB)        Disco (GB)              │
│ [ 4 ]          [ 4 ]               [ 100 ]                 │
│ Entre 2 y 8.   Entre 2 y 14.       Entre 100 y 460.        │
│                                                            │
│ Carpetas compartidas                                       │
│ ~                                       Siempre            │
│ /Volumes/Proyectos                      [Quitar]           │
│ [+ Añadir carpeta…]                                        │
│                                                [Aplicar…]  │
└────────────────────────────────────────────────────────────┘
```

- **Cabecera.** `card.header` «Entorno de contenedores», con la descripción del modo: en modo externo, «Dockyard usa tu Docker (Docker Desktop, OrbStack, Colima…) y no lo administra.»; en modo administrado, «Dockyard usa su propia máquina de Colima.». En sus acciones, «Cambiar…» ([cambiar de modo](#cambiar-de-modo)) y, en modo administrado, «Volver a comprobar».
- **Modo externo:** la cabecera y, si queda una máquina de Dockyard creada, un `check-row` `missing` «Máquina de Dockyard» («Existe, pero no se usa.») con «Eliminar…» (`danger`, `sm`).
- **Modo administrado:** un `check-row` «Máquina de Dockyard» y, debajo, sus recursos y sus carpetas compartidas.
  - **Estados del `check-row`:** `ok` «En ejecución.»; `missing` «Detenida.» («Detenida desde Dockyard. Al abrir Dockyard se vuelve a iniciar.» si la detuvo el usuario); `error` «No existe: se eliminó fuera de Dockyard.» o «Colima no respondió.»; `warning` con la etiqueta de la operación en curso («Iniciando la máquina de Dockyard…»).
  - **Acciones:** `lifecycle-buttons` `sm` con el estado de la máquina (`running` o `stopped`): «Iniciar», o «Reiniciar» y «Detener». No se pintan mientras corre una operación de la máquina ni si no existe o Colima no respondió.
  - **«Detener» se confirma** ([confirmación](#confirmación-de-acciones-destructivas)): «¿Detener la máquina de Dockyard?», «Se detienen los proyectos, los complementos y el router, y después la máquina. Al abrir Dockyard se vuelve a iniciar.», botón «Detener». «Iniciar» y «Reiniciar» no se confirman.
  - **Recursos:** el bloque de [recursos de la máquina](#recursos-de-la-máquina) con los valores que tiene (los da Colima si responde; si no, los guardados). El mínimo del disco es el que ya tiene.
  - **Carpetas compartidas:** una lista, una carpeta por fila en `code-inline` (la carpeta del usuario como `~`). La carpeta del usuario y la de datos de Dockyard llevan «Siempre» en `text` `small` `muted` en lugar de acción: no se pueden quitar. Las demás llevan «Quitar» (`ghost`, `sm`, con el nombre accesible «Quitar <carpeta>»). Debajo, «Añadir carpeta…» (`sm`, `plus`) abre el diálogo de carpetas del sistema; una carpeta que ya está dentro de otra de la lista no se añade, y un toast `info` lo dice.
  - **Aplicar:** «Aplicar…» (`primary`, a la derecha) solo se activa cuando algo cambió. Se confirma: «¿Aplicar los cambios a la máquina?», «La máquina se reinicia con los valores nuevos: los proyectos, los complementos y el router se detienen y vuelven a iniciarse.», botón «Aplicar». Corre como la operación de la máquina, con su [`live-log`](componentes.md#live-log) bajo la tarjeta. Si la máquina no arranca con los valores nuevos, vuelve a los anteriores y el fallo lo dice.
  - **Fallo:** `operation-failure` bajo el `check-row`, como en la tarjeta «Entorno».
- **Lo que se ve sale de comprobaciones, no del render:** el estado de la máquina se pregunta a Colima al abrir Ajustes, con «Volver a comprobar» y cuando termina una operación de la máquina.

### Cambiar de modo

«Cambiar…» abre un `modal` con el mismo `radio.group` `cards` de [elegir el modo](#elegir-el-modo), con el modo actual elegido, y «Cancelar» y «Cambiar» (`primary`, activo cuando se elige el otro).

- **A la máquina de Dockyard sin máquina creada:** abre el asistente en el paso Docker con esa opción elegida, que sigue con los recursos y la instalación.
- **En los demás casos** se confirma en el mismo `modal`, con un `callout` `warning`: «Se detiene todo lo que corre en el Docker que dejas. Los contenedores y los volúmenes no pasan de un Docker a otro: tus proyectos se vuelven a crear en el nuevo, y los datos de los complementos empiezan vacíos.» Corre como la operación de la máquina; el modo se guarda solo si termina bien.
- **Eliminar la máquina** (modo externo con una máquina creada) se confirma con `confirm-modal` `danger`: «¿Eliminar la máquina de Dockyard?», «Se borran sus contenedores, sus imágenes y sus volúmenes, con los datos de los complementos que vivían en ella. No se puede deshacer.», botón «Eliminar».

### Si la máquina se detiene

Con la app abierta y la máquina de Dockyard en uso, si Docker deja de responder sin que Dockyard lo haya pedido, la app la vuelve a iniciar sola, una vez por caída: mientras la app está abierta, la máquina sigue en marcha.

- **Mientras la inicia:** el [`docker-callout`](componentes.md#docker-callout) de las vistas dice «La máquina de Dockyard se detuvo» con «Dockyard la está iniciando de nuevo.» y el botón en estado cargando, «Iniciando…». No hay [capa de arranque](#arranque): la ventana sigue en uso.
- **Al volver:** el aviso desaparece, y el router y lo que estaba en marcha se inician de nuevo con sus estados de siempre.
- **Si no puede:** el aviso dice «La máquina de Dockyard no responde» con el motivo y dos acciones: «Reintentar» (`primary`) y «Ver registro», que lleva a esta tarjeta de Ajustes, donde se ve el registro de la operación. Dockyard no lo vuelve a intentar solo hasta que el usuario reintenta o Docker vuelve a responder.
- **Detenida a propósito** («Detener» de esta tarjeta): no se inicia sola; el aviso ofrece «Iniciar».
- **Con el Docker del usuario:** nada cambia; el aviso pide que lo inicie.

## Iniciar al abrir Dockyard

Cada proyecto y cada complemento se puede marcar para que Dockyard lo inicie al abrirse. Es un ajuste que se guarda al cambiarlo, así que es un `switch` ([formularios](#formularios-y-validación)), apagado de fábrica.

```
Proyecto, pestaña General (columna derecha, bajo HTTPS)
┌ card ──────────────────────────────────────┐
│ Iniciar al abrir Dockyard            [◯━]  │
│ Se inicia al abrir Dockyard, después del   │
│ router y de los complementos marcados.     │
└────────────────────────────────────────────┘

Complemento, sección Ajustes (encima del formulario)
Iniciar al abrir Dockyard                [◯━]
Se inicia al abrir Dockyard, antes que los proyectos marcados.
────────────────────────────────────────────
Nombre (host en la red) …
```

- **En el proyecto:** una `card` con solo su `card.header`: título «Iniciar al abrir Dockyard», la descripción y el `switch` en sus acciones, como la tarjeta HTTPS. Va justo debajo de ella.
- **En el complemento:** un `field` `layout="inline"` con el `switch`, arriba de la sección y separado del formulario por un `separator`: el formulario se guarda con su botón y el `switch` no.
- **Sin toast:** el `switch` ya dice cómo quedó. Si no se pudo guardar, toast `danger` y el `switch` vuelve a su valor.
- **Siempre disponible:** solo escribe el registro, sin Docker ni operación; no se desactiva mientras corre una operación ni con Docker parado.
- **Accesibilidad:** la del `switch`; su nombre es el título de la tarjeta o la etiqueta del `field`.

### Abrir Dockyard al iniciar sesión

Una casilla más de Preferencias, la primera de la lista de casillas, que se guarda con su botón como las demás: «Abrir Dockyard al iniciar sesión», con la descripción «Se abre en la :tray, sin ventana, e inicia lo que marcaste.».

- **Dice lo que dice macOS:** el estado lo guarda el sistema, no Dockyard. Si el usuario quita a Dockyard en Ajustes del Sistema → Ítems de inicio, la casilla sale desmarcada la próxima vez que se pinta Preferencias.
- **Fuera de la app instalada** (al desarrollar), la casilla sale desactivada y la descripción añade por qué: «Solo funciona con la app instalada, no al desarrollarla.».
- **Si macOS lo rechaza** al guardar, el toast `danger` de Preferencias lo dice y la casilla vuelve a lo que dice el sistema.

## Arranque

Lo que ve el usuario mientras la operación de arranque (`launch`) pone en marcha Docker al abrir Dockyard. Una capa cubre toda la ventana principal y dice el paso actual; se quita sola cuando Docker responde.

```
┌─────────────────────────────────────────────────────────────┐
│ ● ● ●                                                       │
│                                                             │
│                          ◌ (loading)                        │
│                    Iniciando Dockyard                       │
│            Iniciando la máquina de Dockyard…                │
│                                                             │
│           [Seguir sin Docker]   [Ver registro]              │
│                                                             │
└─────────────────────────────────────────────────────────────┘

Si falla:
│                        ⚠ (exclamation-triangle)             │
│                 No se pudo iniciar Docker                   │
│  ┌ callout danger ─────────────────────────────────────┐    │
│  │ La máquina de Dockyard no existe: se eliminó fuera  │    │
│  │ de Dockyard.                                        │    │
│  └─────────────────────────────────────────────────────┘    │
│      [Seguir sin Docker]  [Ver registro]  [Reintentar]      │
```

- **Dónde:** sobre todo el contenido de la ventana, debajo de la barra de título del sistema, con fondo `canvas`: un `modal` `variant="cover"`, que nunca se cierra con Escape. La ventana se sigue moviendo desde la barra de título. En el [panel de la barra de menús](#panel-de-la-barra-de-menús) no hay capa: la cabecera dice el paso en lugar de «Docker no responde».
- **Cuándo aparece:** al abrir la ventana, si `launch` está en uno de sus pasos de entorno (esperar a que termine de detenerse todo, despertar Docker o esperar a que responda) y Docker todavía no responde. **Manda Docker, no el paso:** si Docker ya responde, no aparece, aunque el paso publicado se haya quedado atrás.
- **Contenido:** centrado y de ancho `panel-sm`. El icono `loading` `outline` en `accent`, un `heading` «Iniciando Dockyard» y, debajo, el paso actual en `text` `muted`:

  | Paso | Texto |
  |---|---|
  | Esperar un teardown en curso | «Esperando a que termine de detenerse todo…» |
  | Despertar la máquina de Dockyard | «Iniciando la máquina de Dockyard…» |
  | Despertar el Docker del usuario | «Abriendo Docker Desktop…» (o OrbStack, Colima, Rancher Desktop) |
  | Esperar a Docker | «Esperando a Docker…» |

- **Acciones:** «Seguir sin Docker» (`ghost`) y «Ver registro» (`default`, con `aria-expanded`), que despliega dentro de la capa el registro de `launch` en `code` modo log (`scroll-to-end`, `max-height` `sm`). No hay «Cancelar»: el arranque sigue en segundo plano aunque se quite la capa.
- **Cuándo se quita:** cuando Docker responde. El router, los complementos y los proyectos marcados siguen iniciándose debajo, con sus estados de siempre.
- **Si falla:** el icono pasa a `exclamation-triangle` en `danger`, el título a «No se pudo iniciar Docker» y el paso a un `callout` `danger` con el motivo. Se añade «Reintentar» (`primary`, a la derecha), que lanza `launch` de nuevo y vuelve al estado de arriba. Si lo que falta es algo obligatorio, no hay capa: la ventana abre el asistente en esa comprobación ([comprobar al abrir](#comprobar-al-abrir)).
- **«Seguir sin Docker»** quita la capa hasta que se vuelva a abrir la ventana y deja el [error general](#estados-vacío-cargando-y-error) de siempre (`docker-callout`). Sin esa salida, un Docker que tarda 2 minutos dejaría la app sin poder usarse.
- **Solo en el arranque:** no aparece al pulsar «Iniciar» o «Reiniciar» la máquina en Ajustes, ni cuando la app recupera la máquina con la ventana en uso ([si la máquina se detiene](#si-la-máquina-se-detiene)); ahí siguen el aviso y el registro.
- **Accesibilidad:** la capa es un `role="dialog"` con `aria-modal="true"`, nombrada por su título; lo de debajo queda `inert`, así que el foco no se escapa. Al aparecer, el foco va a «Seguir sin Docker»; al quitarse, al `h1` de la vista. El paso está en una región `status` `polite` que existe desde que se pinta la capa, y el fallo en un `callout` con `live` (`assertive`: bloquea lo que el usuario quería hacer). El icono `loading` deja de girar con «reducir movimiento»; el texto del paso dice lo mismo.

## Asistente de primer uso

La pantalla que aparece la primera vez que se abre Dockyard ([asistente](../glosario.md#asistente)): comprueba el equipo, deja elegir qué Docker usar y con qué recursos, pide permiso e instala lo que falta mientras muestra lo que hace. El usuario no abre una terminal.

### Asistente por pasos

```
┌──────────────────────────────────────────────────────────────────────┐
│ ● ● ●   Dockyard                                                     │
├──────────────────────────────────────────────────────────────────────┤
│                                                                      │
│   PASO 2 DE 5          ¿Qué Docker usa Dockyard?            (h1)     │
│   (✓) Docker           Dockyard encontró Docker en este Mac… (muted) │
│   ┌──────────────┐                                                   │
│   │(2) Recursos  │     [ contenido del paso ]                        │
│   └──────────────┘                                                   │
│   (3) Compartir                                                      │
│   (4) Instalar                                                       │
│   (5) Comprobaciones   [Atrás]                     [Continuar]       │
└──────────────────────────────────────────────────────────────────────┘
```

- **Dónde:** una ruta propia de la ventana principal, con `app-shell` **sin barra lateral**, como [recuperar la base del registro](#recuperar-la-base-del-registro). Mientras el asistente no se ha completado, cualquier ruta de la ventana lleva a él; al completarlo, vuelve a Proyectos. El panel de la barra de menús sigue igual.
- **Avance:** un [`stepper`](componentes.md#stepper) `sticky` con los pasos que verá este usuario: no se va con el desplazamiento. El conjunto va centrado en la ventana. Desde `lg`, en una columna del ancho de la barra lateral (`sidebar-width`) junto al paso, de `panel-md`; por debajo, compacto encima de él y del mismo ancho, `panel-md`. Los botones del paso («Atrás», «Continuar»…) van en una barra fija al pie de la ventana, sobre `canvas` con borde superior `subtle`, alineados con la columna del paso: no se van con el desplazamiento. Los pasos hechos llevan de vuelta a ellos.
- **Columna del paso:** de ancho `panel-md`, con `space-6` entre bloques: el título del paso como único `h1` (`heading` `level` 1, tamaño `title`) y su explicación en `text` `muted`, y debajo su contenido.
- **Acciones** al pie, en una fila: la de volver a la izquierda (`ghost`), la de seguir a la derecha (`primary`). La de seguir está desactivada mientras falta una respuesta. Volver nunca deshace nada: solo cambia de paso.
- **Al cambiar de paso** el foco va al `h1` del paso nuevo, como al cambiar de vista. Lo ya respondido se conserva al volver atrás (3.3.7 de [accesibilidad](accesibilidad.md)).
- **Pasos**, en orden: Bienvenida, Docker, Recursos (solo con la máquina de Dockyard), Compartir, Instalar y Comprobaciones. La bienvenida no lleva `stepper`: es un `empty-state` (`sparkles`, `h1`) centrado en la ventana, en horizontal y en vertical, con «Empezar». Si no falta nada, Instalar queda en el `stepper` como «Omitido» y el asistente pasa a las comprobaciones.

| Paso | Título | Explicación |
|---|---|---|
| Bienvenida | «Te damos la bienvenida a Dockyard» | «Dockyard comprueba que este Mac tiene lo que necesita e instala lo que falte. No tienes que abrir una terminal.» Acción: «Empezar» |
| Docker | «¿Qué Docker usa Dockyard?» | Según lo que encontró (ver [elegir el modo](#elegir-el-modo)). |
| Recursos | «Recursos de la máquina» | «La máquina todavía no existe: elige con qué se crea. Después se cambian en Ajustes.» |
| Compartir | «¿Vas a compartir proyectos en internet?» | «Elige qué instala Dockyard para dar a un proyecto una dirección pública. Es opcional, y puedes volver a este paso desde Ajustes.» Un `fieldset` «Túneles» con un `checkbox` por túnel; el que ya está instalado, marcado y desactivado. |
| Instalar | «Falta algo» | «Dockyard puede instalarlo con Homebrew.» |
| Comprobaciones | «Casi listo» | «Lo que queda no impide usar Dockyard: puedes resolverlo ahora o después, en Ajustes.» Acción: «Terminar» |

- **Comprobando:** al pulsar «Empezar» y tras instalar, Dockyard comprueba el equipo. Mientras tanto, el contenido del paso es una línea con el icono `loading` y «Comprobando este Mac…» en una región `status`; las acciones esperan desactivadas. Comprobar no bloquea la ventana: corre en su propia petición.
- **Una vez por instalación.** «Terminar» guarda que el asistente se completó, vuelve a Proyectos e inicia lo que Dockyard inicia al abrirse ([arranque](#arranque)). Ajustes lo vuelve a abrir con «Abrir el asistente»; reabierto, con el modo que ya se usa, empieza por lo que falta (el paso Instalar) y solo pasa a «Casi listo» si no falta nada (el modo se cambia en [entorno de contenedores](#entorno-de-contenedores)).
- **Abierto en una comprobación.** Si al abrir Dockyard falta algo obligatorio ([comprobar al abrir](#comprobar-al-abrir)), la ventana abre el asistente directamente en el paso Instalar, con esa comprobación, aunque ya se hubiera completado.

### Elegir el modo

El paso Docker. Un `radio.group` `variant="cards"` con la leyenda «Docker que usa Dockyard» y dos opciones:

```
┌ card ───────────────────────────────┐ ┌ card ───────────────────────────────┐
│ ▣ (computer-desktop) Usar mi Docker │ │ ▣ (server-stack) Que Dockyard use   │
│ Docker Desktop, OrbStack o tu       │ │ el suyo                             │
│ Colima, tal cual. Dockyard solo     │ │ Una máquina de Colima propia, que   │
│ instala mkcert.                     │ │ solo usa Dockyard. Se instala con   │
│ 8 CPU y 8 GB.                       │ │ Homebrew.                           │
└─────────────────────────────────────┘ └─────────────────────────────────────┘
```

| Lo que encuentra | Opciones | Elegida | Texto bajo el título |
|---|---|---|---|
| Un Docker utilizable | Las dos | «Usar mi Docker» | «Dockyard encontró Docker en este Mac. Puedes usarlo o dejar que Dockyard tenga el suyo.» La descripción de «Usar mi Docker» acaba con sus núcleos y su memoria («8 CPU y 8 GB.»). |
| Un Docker que se queda corto (menos de 2 CPU o de 4 GB) | Las dos | «Usar mi Docker» | Lo mismo, y un `callout` `warning` bajo las opciones: el aviso de la comprobación «Recursos de tu Docker», que recomienda la máquina de Dockyard. |
| `docker` que no responde | Las dos | Ninguna | «Hay Docker en este Mac, pero no responde. Inícialo y elige «Usar mi Docker», o deja que Dockyard use el suyo.» |
| Ningún Docker | Solo «Que Dockyard use el suyo» | Esa | «No hay Docker en este Mac: Dockyard usará su propia máquina.» |
| Un Mac que no llega al mínimo de la máquina | Solo «Usar mi Docker» | Esa | Un `callout` `info` con el motivo («Este Mac no puede usar la máquina de Dockyard: necesita al menos…»). |

- **Dos motores.** Si hay un Docker del usuario y se elige la máquina de Dockyard, un `callout` `warning` lo dice antes de seguir: «Tendrás dos Docker a la vez: cada uno ocupa su memoria, y si el tuyo usa los puertos 80 o 443, el router no podrá usarlos.»
- **Acciones:** «Atrás» y «Continuar», desactivada sin opción elegida. Con la máquina de Dockyard, «Continuar» lleva a los recursos; con el Docker del usuario, a Compartir.

### Recursos de la máquina

Los tres valores con los que se crea o se reconfigura la máquina de Dockyard. El mismo bloque en el asistente y en Ajustes; los límites salen siempre de `Resources`, nunca de la vista. Los valores propuestos, los mínimos y los topes están en el [manual](../manual/docker.md#recursos); los números del boceto son un ejemplo.

```
CPU                           Memoria (GB)                  Disco (GB)
[ 4      ]                    [ 4      ]                    [ 100    ]
Entre 2 y 8.                  Entre 2 y 14.                 Entre 20 y 460. Después
                                                            solo se podrá aumentar.
┌ callout warning ─────────────────────────────────────────────────────────┐
│ Más de la mitad de la memoria de este Mac: macOS y tus apps tendrán      │
│ menos mientras la máquina esté en marcha.                                │
└──────────────────────────────────────────────────────────────────────────┘
```

- **Campos:** tres `field` con `input type="number"`, en una fila de tres columnas desde `sm`: «CPU», «Memoria (GB)» y «Disco (GB)». Llegan con el valor propuesto (o, en Ajustes, el actual). Su `description` dice el mínimo y el tope de este Mac: «Entre 2 y 8.»; la del disco añade «Después solo se podrá aumentar.». En Ajustes el mínimo del disco es el que ya tiene.
- **Aviso de memoria:** con más de la mitad de la memoria del equipo, un `callout` `warning` bajo los campos, que aparece mientras se escribe (`wire:model.live` con espera).
- **Validar:** al seguir (asistente) o al aplicar (Ajustes). Un valor fuera de su rango marca su campo con un error corto, porque el campo ya dice qué es: «Debe estar entre 2 y 14.». No avanza. El CLI, sin campo al lado, da la frase completa («La memoria (GB) de la máquina de Dockyard debe estar entre 2 y 14 en este Mac.»). Los campos no impiden escribir fuera del rango: el error lo explica.
- **Continuar con lo propuesto es válido:** nadie necesita entender los campos para terminar.

### Pedir permiso antes de instalar

Nada se instala sin que el usuario vea antes qué y con qué. El paso Instalar muestra lo que falta y «Instalar…» abre la confirmación con la lista exacta.

```
Falta algo                                   ┌ modal panel-md ──────────────────────────┐
✗ Homebrew                                   │ ¿Instalar lo que falta?                  │
  Dockyard instala sus herramientas con      │ Dockyard hará esto, en este orden:       │
  Homebrew, que no está instalado.           │ 1. Instalar Homebrew con su paquete      │
✗ Herramientas de la máquina de Dockyard     │    oficial. macOS pide la contraseña de  │
  Sin instalar con Homebrew: colima, …       │    administrador.                        │
                                             │ 2. Instalar con Homebrew: colima, …      │
[Cambiar de Docker]          [Instalar…]     │ 3. Crear la máquina de Dockyard con 4    │
                                             │    CPU, 4 GB de memoria y 100 GB de      │
                                             │    disco, e iniciarla.                   │
                                             │ La contraseña, si hace falta, la pide    │
                                             │ macOS, no Dockyard.                      │
                                             │                    [Cancelar] [Instalar] │
                                             └──────────────────────────────────────────┘
```

- **Lo que falta:** un `check-row` por cada comprobación obligatoria que falla, con su explicación. Las que no se arreglan instalando lo dicen: el Docker del usuario sin Compose o que no responde ofrece «Volver a comprobar» en su fila.
- **Acciones del paso:** «Cambiar de Docker» (`ghost`, vuelve a [elegir el modo](#elegir-el-modo)) e «Instalar…» (`primary`), que solo aparece si hay algo que Dockyard puede instalar.
- **La confirmación:** `modal` con el título «¿Instalar lo que falta?», «Dockyard hará esto, en este orden:» y una lista ordenada con la frase de cada paso del plan (`InstallStep`), y al pie del texto «La contraseña, si hace falta, la pide macOS, no Dockyard.». Botones «Cancelar» y «Instalar» (`primary`). Cancelar vuelve al paso sin tocar nada.
- **Instalando:** al aceptar, el paso pasa a «Instalando» con el paso actual («Paso 2 de 3: Instalar con Homebrew: colima, …») en una región `status` y, debajo, el [`live-log`](componentes.md#live-log) de la operación `setup`. «Cancelar instalación» (`ghost`) se confirma: «¿Cancelar la instalación?», «Lo que ya se instaló se queda. Puedes volver a intentarlo cuando quieras.», «Cancelar instalación» y «Dejar que termine». Crear la máquina es el último paso.
- **Si falla:** título «No se pudo instalar», el motivo en `operation-failure` y el registro debajo, con «Atrás» (`ghost`, al paso Instalar) y «Reintentar» (`primary`, vuelve a instalar solo lo que sigue faltando). Si se canceló, lo mismo con un `callout` `info` «Se canceló la instalación».
- **Al terminar bien:** vuelve a comprobar y sigue a las comprobaciones.
- **En Ajustes:** «Instalar…» de una comprobación abre la misma confirmación, con el plan del modo en uso, y el registro se ve en la tarjeta «Entorno».

### Comprobaciones

El último paso: todas las comprobaciones que aplican al modo, en `check-row` con sus acciones, las mismas que en Ajustes ([entorno](#entorno)). Las que pasan también se listan, con su `ok`. «Terminar» completa el asistente aunque alguna siga en aviso o falle, como «Docker en marcha».

### Comprobar al abrir

Al abrirse, Dockyard comprueba lo obligatorio antes de iniciar nada. Si algo falla, el arranque no espera a Docker: falla al momento y la ventana abre el asistente en el paso Instalar, con esa comprobación. Si la app se abrió sin ventana (al iniciar sesión), la notificación del fallo la abre ahí. La [capa de arranque](#arranque) no aparece en ese caso: el asistente ya dice qué falta y cómo arreglarlo.

## Entorno

La tarjeta «Entorno» de Ajustes: las [comprobaciones de entorno](../glosario.md#comprobacion-de-entorno), las mismas que el asistente y `dockyard doctor`, con lo que arregla cada una.

- **Filas:** un `check-row` por comprobación que aplica al modo en uso, en el orden de `CheckId`, y además el router y la carpeta de datos, que no son comprobaciones del equipo. Estado: `ok` si pasa, `warning` con un aviso, `error` si falla; las que no aplican no se muestran.
- **Acciones de cada fila,** según lo que Dockyard puede hacer: «Instalar…» (Homebrew y fórmulas: la [confirmación](#pedir-permiso-antes-de-instalar)), «Actualizar…» (`primary` con `arrow-path`, para una fórmula más antigua de lo que necesita Dockyard: la misma confirmación, con el plan que la actualiza), «Iniciar» (la máquina detenida), «Crear la máquina…» (abre el asistente en sus pasos), «Usar la máquina de Dockyard…» (abre el diálogo de [cambiar de modo](#cambiar-de-modo) con esa opción elegida: sin máquina creada, lleva al asistente), «Cambiar puertos» (lleva a Preferencias), «Crear CA», «Confiar…» e «Instalar…» del comando `dockyard`, o «Reinstalar…» si el instalado no es el de esta app (apunta a una app movida, a otra copia o es de otra versión).
- **La CA local, cuando existe:** además de «Confiar…» o «Quitar confianza», «Renovar…» (`sm` `ghost`, icono `arrow-path`) y «Eliminar…» (`sm` `danger-ghost`, icono `trash`). Las dos se confirman con un `confirm-modal` `danger`, porque borran la CA con todos los certificados que firmó:
  - «¿Renovar la autoridad certificadora?», «Una CA local nueva sustituye a la actual: macOS y Firefox dejan de confiar en ella y se elimina con todos los certificados que firmó. Los proyectos con HTTPS reciben certificados nuevos y macOS pide tu contraseña para confiar en la nueva CA.», «Renovar».
  - «¿Eliminar la autoridad certificadora?», «macOS y Firefox dejan de confiar en la CA local y se elimina con todos los certificados que firmó. Los proyectos con HTTPS se sirven por HTTP hasta que crees una nueva. No se puede deshacer.», «Eliminar».
  - Al confirmar corren en segundo plano, como la operación de la CA («Renovando la autoridad certificadora»), y la fila lo dice mientras tanto.
- **Cabecera:** «Volver a comprobar», «Actualizar herramientas…» y «Abrir el asistente». «Actualizar herramientas…» solo sale si Dockyard instaló alguna fórmula; actualiza con Homebrew solo esas y se confirma: «¿Actualizar las herramientas de Dockyard?», «Homebrew actualiza :formulae. Con la máquina de Dockyard, puede reiniciarse: lo que esté en marcha se detiene y vuelve a iniciarse.», «Actualizar».
- **Mientras instala o actualiza:** el [`live-log`](componentes.md#live-log) de la operación `setup` bajo las filas, y el fallo, si lo hay, en `operation-failure`.
- **Registro del router:** con Docker respondiendo, la fila del router lleva «Registro» (`sm` `ghost`, icono `document-text`), que abre un `modal` `flyout` «Registro del router» con el log de Caddy en vivo, como los [logs de los contenedores](#logs-de-los-contenedores). Solo se lee mientras el panel está abierto. Es el registro al que remite la página de error del router.

## Volúmenes sin dueño

Una tarjeta de Ajustes, bajo Mantenimiento, con los [volúmenes sin dueño](../glosario.md#volumen-sin-dueno): los que dejaron en Docker los complementos eliminados sin borrar sus datos y los proyectos con compose generado que se quitaron sin detenerlos.

- **Carga aparte:** listarlos pregunta a Docker, así que la tarjeta carga cuando llega a la vista, tras un `skeleton`. Vuelve a preguntar con «Volver a comprobar» (`sm`, icono `arrow-path`, en la cabecera), al terminar un borrado y cuando Docker empieza o deja de responder, no en cada sondeo.
- **Tabla:** «Volumen» (el nombre, `strong`, monoespaciado), «Lo dejó» («El complemento mysql», «El proyecto shop») y, al final, «Eliminar…» (`sm` `danger-ghost`, con el nombre del volumen en su nombre accesible). Con más de uno, la cabecera lleva «Eliminar todos…» (`sm` `danger-ghost`, icono `trash`).
- **Confirmar con el nombre de cada volumen:** `confirm-modal` `danger`. Uno: «¿Eliminar el volumen shop_node_modules?», «Se borra con todos sus datos. No se puede deshacer.». Varios: «¿Eliminar 3 volúmenes?», «Se borran con todos sus datos: a, b, c. No se puede deshacer.». Botón «Eliminar».
- **Al confirmar** se borran en segundo plano, como [operación](#operación-en-curso) «Eliminando los volúmenes sin dueño»; mientras corre, los botones se desactivan, y un fallo (un volumen que un contenedor aún usa) se ve en `operation-failure` dentro de la tarjeta.
- **Vacío:** «No hay volúmenes sin dueño.». **Sin Docker:** «Docker no responde, así que no se pueden listar los volúmenes.».
- Solo se listan volúmenes que Dockyard sabe suyos: los demás volúmenes del usuario nunca aparecen.

## Bases de datos de un complemento

La sección «Bases de datos» del panel de MySQL, MariaDB y PostgreSQL, entre «Conexión» y «Ajustes». Con ella, el panel tiene cuatro pestañas; si no caben, desplazan en horizontal.

- **Tabla:** «Base de datos» (`strong`, monoespaciado, con el `badge` «Inicial» en la que trae el complemento), «Usuario» y las acciones de la fila: botones `sm` `square` con su nombre accesible y su `tooltip`, `key` (su conexión), `table-cells` (abrir en el cliente) y `trash` (`danger-ghost`). La inicial no lleva `trash`.
- **Conexión de una base:** un `modal` sobre el panel con el mismo contenido que la sección Conexión.
- **Crear:** «Crear base de datos» (`sm`, icono `plus`) abre un `modal` `sm` con «Nombre» y «Usuario» (opcional; el del complemento es el `placeholder`). El error va en su campo. Al aceptar se cierra y sigue como [operación](#operación-en-curso).
- **Eliminar** se [confirma](#confirmación-de-acciones-destructivas) y dice si el usuario se va con ella: «¿Eliminar la base de datos blog?», «Se borra con todos sus datos y con su usuario blog, que ninguna otra base de datos usa. No se puede deshacer.».
- **Administrador:** debajo, tras un `separator`, con sus datos ocultos como las demás contraseñas y «Abrir en TablePlus». Va aquí y no en Conexión porque es para administrar el servidor, no para conectar una app. En PostgreSQL solo una frase: es el usuario del complemento.
- **Sin poder cambiar nada** (detenido, con una operación en curso o sin Docker), los botones se desactivan y un texto bajo la cabecera dice por qué. La conexión se puede ver siempre.

## Confirmación de acciones destructivas

Se confirma lo que **no se puede deshacer** o **corta algo en marcha**: quitar un proyecto, eliminar un complemento, reiniciar sus datos, eliminar una de sus bases de datos, detener todo, detener la máquina de Dockyard, aplicar cambios a la máquina, cambiar de modo, eliminar la máquina, renovar o eliminar la CA local, eliminar volúmenes sin dueño, cancelar una instalación y actualizar las herramientas. No se confirma lo que se revierte con un clic (detener un proyecto, cambiar un ajuste).

```
┌ panel-sm ─────────────────────────────────┐
│ ¿Eliminar mysql?                          │
│ Se borran el contenedor y su volumen con  │
│ todos los datos. No se puede deshacer.    │
│                                           │
│                    [Cancelar] [Eliminar]  │
└───────────────────────────────────────────┘
```

- `confirm-modal` con `variant="danger"`.
- **Título:** la pregunta con el verbo y el nombre: «¿Eliminar mysql?».
- **Descripción:** qué se pierde y qué no se toca, en ese orden: «Se borran sus datos. La carpeta del proyecto no se toca».
- **Botón de confirmar:** el mismo verbo del título («Eliminar»), nunca «Aceptar» ni «Sí».
- **Foco inicial en «Cancelar».** Escape y clic fuera cancelan.
- La acción empieza al confirmar y sigue como [operación en curso](#operación-en-curso); el modal se cierra al momento, sin esperar a que termine.
- **En el panel de la barra de menús**, que es un menú y no aloja modales, confirma el diálogo del sistema, con la misma pregunta, la misma descripción y el mismo verbo en el botón; «Cancelar» es el botón por defecto y Escape cancela. Así se confirma «Detener todo» desde la barra de menús.

Quitar un proyecto se confirma con una opción, como [las confirmaciones con contenido](componentes.md#confirm-modal): la casilla «Dejar los contenedores en marcha» (`dockyard unlink --keep-running`) quita el proyecto del registro sin detenerlo. La descripción del diálogo dice lo que se borra siempre; la de la casilla, lo que pasa si no se marca (se detienen los contenedores y, con un compose generado, se borran sus volúmenes).

### Confirmar lo que se acepta a sabiendas

Algunas acciones no destruyen nada, pero el usuario tiene que saber qué va a pasar antes de seguir: abrir las credenciales de un complemento en el cliente de base de datos, o registrar un proyecto con el compose que ya tenía su carpeta. Usan el mismo `confirm-modal` con `variant="default"` (botón `primary`) y las mismas reglas de título, botón y foco. La descripción dice qué va a pasar y qué no se toca: «Dockyard usará tu `docker-compose.yml` tal cual, sin generar uno. No lo modifica».

### Confirmar con un dato

Algunas acciones necesitan un dato para confirmarse: cambiar el dominio de un proyecto pide su nombre nuevo. El dato se escribe en el mismo diálogo que confirma, así el usuario ve qué cambia mientras lo escribe.

```
┌ panel-sm ─────────────────────────────────┐
│ ¿Cambiar el dominio de shop?              │
│ shop.localhost deja de responder y el     │
│ certificado se emite de nuevo al iniciar. │
│ La carpeta y su compose no se tocan.      │
│                                           │
│ Nombre nuevo                              │
│ [tienda                              ]    │
│ Quedará en tienda.localhost               │
│                                           │
│            [Cancelar] [Cambiar dominio]   │
└───────────────────────────────────────────┘
```

- Se arma con `modal` (`role="alertdialog"`), como [las confirmaciones con contenido](componentes.md#confirm-modal): el campo en un `form` con `wire:submit`, y en el `footer` «Cancelar» (`ghost`) y el botón de la acción, con un `wire:click` a la misma acción para que muestre que carga.
- **Variante:** botón `primary` si nada se pierde sin remedio (cambiar el dominio se puede deshacer cambiándolo otra vez); `danger` si sí.
- **Título y botón** siguen las reglas de arriba: la pregunta con el verbo y el nombre; el botón, el mismo verbo.
- **Foco inicial en el campo**, no en «Cancelar»: el usuario abrió el diálogo para escribir. Enter confirma, igual que el botón.
- **La `description` del campo dice el resultado** mientras se escribe («Quedará en tienda.localhost»).
- **Un error deja el diálogo abierto** con lo escrito y el mensaje en el campo. El diálogo se cierra cuando la acción sale bien.

## Estados vacío, cargando y error

| Estado | Cuándo | Cómo |
|---|---|---|
| **Vacío** | Una lista sin elementos todavía (proyectos, complementos) | `empty-state` con icono, título que dice qué falta, descripción que dice qué hacer y la acción principal. Si la lista está vacía por un filtro, el texto lo dice y ofrece quitarlo. |
| **Vacío dentro de una tarjeta** | Una parte sin datos (sin contenedores, log vacío) | Una línea de `text` `muted` dentro de la tarjeta que dice por qué y qué hacer: «No hay contenedores. Inicia el proyecto para crearlos». |
| **Cargando la primera vez** | Datos que tardan (miniatura, comprobación del sitio) | `skeleton` con la forma de lo que viene, o un `badge` con `loading` y el texto de lo que se hace («Verificando sitio…»). Nunca una pantalla en blanco. |
| **Actualizando** | Un [sondeo](../glosario.md#sondeo-periodico) o un *push* trae datos nuevos | Sin indicador: el contenido cambia en su sitio sin mover lo demás. |
| **Error de una parte** | Falla algo de una tarjeta (no se pudieron leer los logs) | `callout` `danger` dentro de la tarjeta, con qué pasó y «Reintentar». Mientras falla, la parte deja de sondear; «Reintentar» vuelve a leer. El resto de la vista sigue funcionando. Si la parte es un `badge` (la comprobación del sitio), un `badge` `neutral` dice que no se pudo comprobar, con el motivo en su `tooltip`, y se vuelve a intentar al ritmo del sondeo de reserva. |
| **Fallo inesperado** | Una acción o una petición de la ventana falla sin que Dockyard lo espere | Un toast `danger` con una frase fija que remite al registro de la app, nunca el error en sí ni el diálogo de error. Si es un sondeo, avisa una vez y no se repite hasta que vuelva a funcionar. Si Dockyard no contesta, un toast `info`, «Esperando a que Dockyard responda…»; si a los 5 segundos sigue igual, pasa a `danger`, «Dockyard no responde». Se cierra solo cuando vuelve. Así, cerrar la app no enseña un error. Una página que no se puede mostrar enseña la [pantalla de error](#pantalla-de-error). |
| **Error general** | Docker no responde | `callout` `warning` arriba de la vista que dice qué pasa y cómo resolverlo («Inicia Docker Desktop, OrbStack o Colima»). En modo administrado dice que la máquina de Dockyard no responde y ofrece «Iniciar» ([`docker-callout`](componentes.md#docker-callout)). Las acciones que necesitan Docker desaparecen; lo demás se puede ver. |
| **Falló la última operación** | Una operación terminó con error | Ver [operación en curso](#operación-en-curso). |
| **La última operación terminó con un aviso** | Una operación funcionó, pero hay algo que el usuario debe saber (no confió en la CA) | Ver [operación en curso](#operación-en-curso). |
| **La base del registro no se puede leer** | `dockyard.sqlite` está dañada o no es una base | Ver [recuperar la base del registro](#recuperar-la-base-del-registro). |

## Recuperar la base del registro

Si la [base del registro](../glosario.md#base-del-registro) no se puede leer, ninguna sección funciona: todas leen proyectos o complementos. La ventana deja de mostrarlas y enseña una sola pantalla que dice qué pasa y ofrece las dos salidas.

```
┌──────────────────────────────────────────────┐
│ ● ● ●   Dockyard                             │
├──────────────────────────────────────────────┤
│              ⛁ (circle-stack)                │
│    No se puede leer la base de Dockyard      │
│  Tus proyectos y complementos están en       │
│  ~/.dockyard/dockyard.sqlite y ese archivo   │
│  está dañado o no es una base de datos.      │
│                                              │
│  [Empezar de cero…]  [Restaurar una copia…]  │
│                                              │
│  ┌ callout danger ─────────────────────────┐ │
│  │ file is not a database                  │ │
│  └─────────────────────────────────────────┘ │
│  En los dos casos, la base dañada se guarda  │
│  junto a la original con la fecha en el      │
│  nombre. Tus carpetas, sus contenedores y    │
│  los volúmenes no se tocan.                  │
└──────────────────────────────────────────────┘
```

- `app-shell` **sin barra lateral**: navegar no serviría de nada. Cualquier ruta de la ventana lleva a esta pantalla mientras la base no se pueda leer, y esta pantalla vuelve a Proyectos en cuanto se puede.
- `empty-state` con `level` 1 (es el único `h1`), icono `circle-stack`, el título y una descripción que dice dónde está la base. En su slot, las dos acciones: «Restaurar una copia…» (`primary`, abre el selector de archivos del sistema) y «Empezar de cero…» (`default`).
- Debajo, un `callout` `danger` con el error de SQLite tal cual, seleccionable, y una línea de `text` `muted` que dice qué se conserva.
- **«Empezar de cero…»** se confirma ([acciones destructivas](#confirmación-de-acciones-destructivas)): «¿Empezar con un registro vacío?», «Dockyard olvida tus proyectos y complementos. La base dañada se guarda junto a la original; tus carpetas, sus contenedores y los volúmenes no se tocan, pero los contenedores que sigan en marcha quedan fuera de Detener todo», botón «Empezar de cero».
- **«Restaurar una copia…»** no se confirma: la base dañada no se borra y la copia elegida no se modifica. Si la copia no sirve (no es una base de Dockyard, está dañada o es de una versión más nueva), un toast `danger` lo dice y la pantalla sigue igual.
- Al salir bien cualquiera de las dos, la ventana vuelve a Proyectos con un toast `success` que dice dónde quedó la base dañada. Los sitios y los composes de los complementos se rehacen desde la base nueva.
- En el [panel de la barra de menús](#panel-de-la-barra-de-menús) solo quedan la cabecera, con «No se puede leer la base» a la derecha, «Abrir Dockyard…» y «Salir».

## Pantalla de error

Si una página no se puede mostrar (no existe, falla al leerla o se abre fuera de la app), la ventana enseña una pantalla de Dockyard, nunca la página de error de Laravel.

```
┌──────────────────────────────────────────────┐
│ ● ● ●   Dockyard                             │
├──────────────────────────────────────────────┤
│           ⚠ (exclamation-triangle)           │
│     Dockyard no pudo mostrar esta página     │
│  Inténtalo de nuevo. Si se repite, el        │
│  detalle está en el registro de Dockyard,    │
│  en Ajustes › Mantenimiento.                 │
│                                              │
│      [Volver a Proyectos]  [Reintentar]      │
└──────────────────────────────────────────────┘
```

- `app-shell` **sin barra lateral**, como [recuperar la base del registro](#recuperar-la-base-del-registro): la página puede fallar antes de saber qué mostrar en ella.
- `empty-state` con `level` 1, el icono, el título y la descripción del caso; en su slot, las acciones. Son enlaces normales: la pantalla no depende de Livewire, que puede ser lo que falló.
- No muestra el error ni su código: va al registro de la app.

| Caso | Icono | Título | Descripción | Acciones |
|---|---|---|---|---|
| No existe (404) | `magnifying-glass` | «Esta página no existe» | «Puede que el proyecto se haya quitado o que el complemento se haya eliminado.» | «Volver a Proyectos» (`primary`) |
| Falló (500 y otros) | `exclamation-triangle` | «Dockyard no pudo mostrar esta página» | «Inténtalo de nuevo. Si se repite, el detalle está en el registro de Dockyard, en Ajustes › Mantenimiento.» | «Volver a Proyectos» (`primary`) y «Reintentar» (`default`, recarga) |
| Fuera de la app (403) | `lock-closed` | «Dockyard solo se abre desde su app» | «Abre Dockyard desde Aplicaciones o desde su icono en la barra de menús.» | Ninguna: cualquier enlace llevaría a la misma pantalla |

## Operación en curso

Las acciones lentas (iniciar, detener, reiniciar, HTTPS, router, detener todo) corren en segundo plano. La interfaz nunca se bloquea mientras tanto.

1. **Al pulsar**, el botón muestra el estado cargando solo mientras se lanza la operación (una fracción de segundo).
2. **Mientras corre**, gana la operación: `status` muestra «<operación>…» en `accent` con el icono que gira, el `state-dot` late, la pestaña Actividad lleva un punto que late y las acciones del ciclo de vida de ese proyecto desaparecen (no se puede lanzar otra encima). En la tabla de contenedores se quedan en su fila, deshabilitadas, y el icono del botón de la que está en curso gira. Lo demás de la app sigue disponible.
3. **El log** de la operación se ve en la pestaña Actividad: mientras corre, con [`live-log`](componentes.md#live-log), que sigue el final; al terminar, con `code` en modo log (`scroll-to-end`).
4. **Al terminar bien**, el estado vuelve a su badge y, si la operación la lanzó el usuario desde esta ventana, un toast `success` lo confirma («Se inició shop»).
5. **Al fallar**, un toast `danger` avisa y en la vista del proyecto aparece un `callout` `danger` «La última operación falló» con la frase del fallo y, si Dockyard reconoce la causa, qué hacer («Revisa tu conexión e inténtalo de nuevo»), y el botón «Ver registro» (abre Actividad). La salida de Docker no sale en el toast ni en el callout: solo en el registro. El callout se queda hasta la siguiente operación.
6. **Al terminar con un aviso** (funcionó, pero queda algo por resolver, como confiar en la CA), el estado vuelve a su badge como al terminar bien, un toast `warning` avisa y en la vista del proyecto aparece un `callout` `warning` «La última operación terminó con un aviso» con el aviso y el botón «Ver registro». Si lo que falta se resuelve en otra vista y sigue pendiente, una segunda acción lleva a ella («Abrir Ajustes» mientras macOS no confía en la CA). Se queda hasta la siguiente operación.
7. **Operaciones de toda la app** (router, detener todo, salir) se ven en la barra lateral, en el panel de la barra de menús y en Ajustes a la vez, con el mismo texto.
8. **Cancelar.** Mientras corre una operación de un proyecto o de un complemento, la cabecera de su tarjeta Actividad (en la pestaña Actividad del proyecto; en el complemento, en su sección «Registro») lleva «Cancelar operación» (`button` `sm` `ghost`, icono `x-mark`) junto al badge «En curso». Corta algo en marcha, así que se [confirma](#confirmación-de-acciones-destructivas) con `confirm-modal` `danger`: «¿Cancelar la operación en curso de shop?», «Dockyard detiene «Iniciando» donde vaya. Lo que ya hizo se queda como está: puede haber contenedores en marcha o a medio crear. Después puedes volver a iniciar o detener shop.», botón «Cancelar operación» y, para cerrar sin hacer nada, «Dejar que termine» (no «Cancelar», que se confundiría con la acción). Al cancelar:
   - un toast `info` lo confirma («Se canceló Iniciando en shop») y el estado vuelve a su badge: si quedaron contenedores a medias, el mapa de estados ya dice «Parcial»;
   - la tarjeta Actividad dice «Iniciando · cancelada hace 1 min», con un badge `neutral` «Cancelada» donde estaba «En curso», y el registro termina con la línea de la hora y `Cancelled`;
   - no hay `callout`: no queda nada que resolver, y una operación cancelada no «falló».

   «Cancelada» es un resultado de la operación, no un estado del [mapa de estados](fundamentos.md#mapa-de-estados). Las operaciones de toda la app no se cancelan desde la interfaz: detener todo tiene que terminar al salir, y confiar en la CA o instalar el CLI esperan a un diálogo del sistema que ya tiene su «Cancelar».

9. **Con la ventana detrás.** Si la operación la lanzó el usuario desde la app y, al terminar, la ventana principal no está delante (o está cerrada), una notificación del sistema da el resultado. Las lanzadas desde el CLI, las canceladas y las capturas automáticas de miniaturas no avisan; tampoco quitar un proyecto o eliminar un complemento cuando sale bien, porque ya no queda nada que abrir. El título es la frase del resultado ([contenido](contenido.md#notificaciones-del-sistema)) y el texto, qué hacer o el aviso, nunca la salida de un comando:

   | Resultado | Título | Texto |
   |---|---|---|
   | Terminó bien | «Se inició shop» | — |
   | Terminó con un aviso | «Se inició shop, con un aviso» | El aviso |
   | Falló | «No se pudo iniciar shop» | Qué hacer, si Dockyard reconoce la causa; si no, nada |

   Al pulsarla se abre la ventana donde se ve el resultado: la pestaña Actividad del proyecto, el panel del complemento o Ajustes (router, CA, comando `dockyard`). Con la ventana delante no hay notificación: el resultado ya se ve en ella.

10. **Lo que aún no existe.** Agregar un proyecto o un complemento también corre en segundo plano. El diálogo comprueba antes lo que no necesita Docker (nombre, carpeta, compose, «Sobrescribir», la [confirmación del compose propio](#confirmar-lo-que-se-acepta-a-sabiendas)) y muestra sus errores en él, como cualquier [formulario](#formularios-y-validación). Pasada esa comprobación, el diálogo se cierra, un toast `info` dice «Agregando shop…» y la lista muestra al momento una tarjeta provisional:

    ```
    ┌ card ─────────────────────────┐   ┌ card ─────────────────────────┐
    │ ┌───────────────────────────┐ │   │ ┌───────────────────────────┐ │
    │ │        [SH]               │ │   │ │        [SH]               │ │
    │ └───────────────────────────┘ │   │ └───────────────────────────┘ │
    │ shop          ◌ Agregando…    │   │ shop               ✕ Falló    │
    │ shop.localhost                │   │ No se pudo agregar shop: el   │
    │                               │   │ puerto 8080 ya está en uso.   │
    │                               │   │   [Ver registro] [Descartar]  │
    └───────────────────────────────┘   └───────────────────────────────┘
    ```

    - **Mientras corre:** monograma, nombre, dominio y `status` con la operación («Agregando…»). Sin acciones y sin enlace: aún no hay página que abrir.
    - **Al terminar bien**, la tarjeta pasa a ser la del proyecto o el complemento, con sus acciones. No se navega solo a su página: el usuario puede estar ya en otra cosa.
    - **Al fallar**, la tarjeta se queda con `status` `failed` («Falló»), la frase del fallo y, si se reconoce la causa, qué hacer, en texto pequeño, y dos acciones `sm`: «Ver registro» (abre un `modal` con el registro en `code` modo log) y «Descartar» (`ghost`, quita la tarjeta). No hay `callout`: no hay página donde ponerlo.
    - «Iniciar al agregar» un complemento sigue en la misma operación.

    Lo que actúa sobre algo que ya existe sigue los puntos 1 a 9 sin cambios: «Volver a analizar» («Actualizando registro…»), guardar la configuración de un proyecto («Guardando configuración…») y [cambiar su dominio](#confirmar-con-un-dato) («Cambiando dominio…»). Al cambiar el dominio, si el usuario sigue en la página, esta pasa sola a la dirección nueva con un toast `success` («shop ahora está en tienda.localhost»); si falla, el `callout` de la última operación sale en la página con el nombre de antes.

No se anuncia al lector cada cambio que llega por sondeo; sí el resultado de lo que lanzó el usuario (por el toast).

## Logs de los contenedores

La pestaña Logs de un proyecto, la sección Logs del panel de un complemento y el [registro del router](#entorno) en Ajustes siguen la salida de sus contenedores mientras están abiertas, con [`live-log`](componentes.md#live-log) en estado `live`.

- **Qué se ve:** las últimas 300 líneas de `docker compose logs` (el límite: las más antiguas se van según llegan las nuevas), ordenadas por su hora entre todos los contenedores, así que lo nuevo siempre queda al final. La descripción de la tarjeta lo dice: «Las últimas 300 líneas de docker compose logs, en vivo mientras esta pestaña está abierta».
- **Cómo llega:** el componente sondea cada 2 s, solo mientras el log se ve, y cada sondeo vuelve a leer las últimas líneas con un proceso corto que termina solo. Cambiar de pestaña o cerrar la ventana no deja ningún proceso de `docker` en marcha.
- **Pausa:** «Pausar», o subir a mano, deja de leer: el texto se queda quieto para leerlo o copiarlo. «Seguir», o volver abajo del todo, vuelve a leer y baja al final.
- No hay botón «Actualizar»: el log ya está al día mientras se sigue.
- **Cargando:** la primera lectura espera tras un `skeleton` del alto del log.
- **El registro del router se lee como texto, no como JSON.** Caddy escribe una línea JSON por evento; el registro muestra cada una como `[hora] NIVEL  origen  mensaje  campo=valor …`:

  ```
  [11:51:51] INFO   tls.obtain  certificate obtained successfully  identifier=shop.localhost
  [11:52:03] ERROR  http.log.error  dial tcp: connect: connection refused  request="GET shop.localhost/" status=502
  ```

  - La hora, en la zona horaria del equipo, como en el log de una operación; el nivel en mayúsculas y alineado, con el color de su nivel.
  - De la petición, solo el método, el host y la ruta. `err_id` y `err_trace` no se muestran: no ayudan a entender el error. Un valor con espacios va entre comillas; uno anidado, como JSON en una línea.
  - Una línea que no es JSON (un aviso al arrancar el contenedor) se muestra tal cual.
  - En la terminal, `docker logs dockyard-caddy` sigue dando el JSON de Caddy.

## Notificaciones

| Canal | Cuándo | Ejemplos |
|---|---|---|
| `toast` | Resultado de algo que el usuario acaba de hacer en esta ventana | «Se inició shop», «Se copió el .env», «No se pudo confiar en la autoridad certificadora» |
| `toast` `danger` | Un fallo de la propia app, aunque no lo lanzara el usuario (un sondeo) | «Dockyard tuvo un problema y no pudo terminar», «Dockyard no responde» |
| `callout` | Algo que sigue siendo cierto mientras no se resuelva | Compose con problemas, Docker no responde, la última operación falló |
| Notificación nativa del sistema | Algo importante cuando la ventana no está delante | Salir falló y la app sigue abierta; terminó una operación que lanzó el usuario ([Operación en curso](#operación-en-curso), punto 9) |
| Nada | Cambios que llegan solos (otro proceso, el CLI) | La lista se actualiza en su sitio |

- Un toast dice qué pasó en una frase; si falló, también qué hacer. Los de éxito se van solos a los 5 s; los de error se quedan hasta cerrarlos.
- No se repite el mismo aviso por dos canales en la misma ventana, salvo el fallo o el aviso de una operación (toast para enterarse, callout para resolverlo).
- Las rutas de los mensajes pasan por `PathMask` (la carpeta del usuario se ve como `~`).
- Un fallo que se repite (un sondeo que falla cada vez) se avisa una vez: su toast lleva una `key` y sustituye al anterior en lugar de apilarse.

## Tablas y listas

- **Tabla** (`table`) cuando hay varias columnas que se comparan (contenedores con imagen, estado y puertos). **Lista de filas** (`check-row`, `detail-list`) cuando cada fila es una cosa con su explicación.
- Las tablas van dentro de una tarjeta con `card.body flush`, alineadas con el relleno de la tarjeta.
- La primera columna identifica la fila (`variant="strong"`); el estado va con `state-dot` y su palabra; las cifras a la derecha con números tabulares; las acciones de fila, al final, con botones `ghost` `sm` o de icono con su nombre.
- La lista de proyectos usa tarjetas con miniatura en rejilla, no una tabla: es la vista principal y se reconoce cada proyecto por su aspecto (ver [Lista de proyectos](#lista-de-proyectos)).
- Sin paginación: las listas de Dockyard son cortas. Si una crece (logs), se limita su alto y desplaza.

### Lista de proyectos

```
┌ card ─────────────────────────┐  ┌ card ──────────────────────────┐
│ ┌───────────────────────────┐ │  │ ┌────────────────────────────┐ │
│ │ miniatura 16/10           │ │  │ │        [SH] (sin captura)  │ │
│ └───────────────────────────┘ │  │ └────────────────────────────┘ │
│ shop          ● En ejecución  │  │ blog              ○ Detenido   │
│ Laravel 12 · ~/Code/shop      │  │ Vite 6 · ~/Code/blog           │
│ Dirección   🔒 shop.localhost │  │ Dirección   🔓 blog.localhost  │
│ Contenedores            2/4   │  │ Contenedores               —   │
│                     [↻] [■]   │  │                          [▶]   │
└───────────────────────────────┘  └────────────────────────────────┘
```

- Rejilla de `card` con `space-4` entre tarjetas. Las columnas dependen del ancho del contenido, no de la ventana (consulta de contenedor): una, dos desde 672 px (`@2xl`), tres desde 896 px (`@4xl`) y cuatro desde 1280 px (`@7xl`). Así la ventana mínima (960×640) ya muestra tres.
- **Arriba, la [miniatura](../glosario.md#miniatura)** a todo el ancho de la tarjeta, en `aspect-thumbnail`, recortada por arriba (`object-top`) y separada del cuerpo por una línea `subtle`. Sin captura, el `monogram` `lg` del stack centrado sobre `surface-sunken`. Pulsarla abre el detalle.
- **Cuerpo:** el nombre (`heading`, enlace al detalle) y, debajo, el framework con su versión y la carpeta (`small`, `muted`, en una línea que se corta); a la derecha, `status`. Si la carpeta ya no existe, un `badge` `danger` «Carpeta no encontrada».
- **Datos** en un `<dl>` de dos filas como el de los complementos: «Dirección», con el candado y el dominio como enlace que abre el sitio, y «Contenedores», `2/4` (los que corren y los del proyecto, «2 de 4 en ejecución» para los lectores; «—» si no tiene), con la nota «· 1 detenido por ti» si el usuario detuvo alguno a mano o «· 1 se reinicia en bucle». La tarjeta de un complemento solo lleva la fila «Contenedor» para decir «Se reinicia en bucle».
- Si la última operación falló, `small` `danger` «Falló: …» cortado, con el mensaje entero en un `tooltip`. Si terminó con un aviso, igual en `warning`: «Aviso: …».
- **Acciones** al pie, a la derecha: iniciar, o reiniciar y detener, con botones de icono `ghost` `sm` y su nombre («Iniciar shop»). Mientras hay una operación en curso no se muestran; el `status` dice qué se hace.

#### Acciones en grupo

Iniciar, reiniciar o detener varios proyectos a la vez, eligiéndolos en la lista.

```
[🔍 Buscar…] [Todos · 4|En ejecución · 2|Detenidos · 2]      [☑ Seleccionar todos] 2 seleccionados [▶ Iniciar] [↻ Reiniciar] [■ Detener]

┌ card ─────────────────────────┐
│ ┌ miniatura ────────────────┐ │
│ └───────────────────────────┘ │
│ ☑ shop        ● En ejecución  │
```

- **Elegir:** cada tarjeta lleva un `checkbox` delante del nombre, con «Seleccionar shop» como nombre accesible. Solo con Docker respondiendo: sin él no hay nada que iniciar.
- **Seleccionar todos:** al final de la barra de herramientas, un `checkbox` con la etiqueta «Seleccionar todos» elige o deja todos los proyectos que se ven; con solo algunos elegidos, queda indeterminado. Lo que la búsqueda o el filtro ocultan sale de la selección: nunca se actúa sobre lo que no se ve.
- **Barra de la selección:** con algo elegido, tras «Seleccionar todos», el recuento en `small` («2 seleccionados», anunciado con `aria-live="polite"`) y «Iniciar» (icono `play`), «Reiniciar» (`arrow-path`) y «Detener» (`stop`), botones `sm`. Cada uno actúa sobre los elegidos a los que se aplica, como los botones de la tarjeta: «Iniciar», sobre los detenidos; «Reiniciar» y «Detener», sobre los demás. Un botón que no se aplica a ninguno se desactiva, y los que ya tienen una operación en curso se saltan.
- **Al pulsar:** cada proyecto se lanza como su propia [operación](#operación-en-curso), así que cada tarjeta dice qué se hace y avisa al terminar. Un solo toast lo anuncia («Iniciando shop, blog…») y la selección se vacía. Si un comando de la terminal tiene tomado alguno, su fallo sale en un toast `danger`, como desde la tarjeta. No se confirma: se revierte con otro clic, como en la tarjeta.

## Servicios de un proyecto

La pestaña «Servicios» del detalle de un proyecto, entre «General» y «Compose». Dice qué hace Dockyard con cada [servicio](../glosario.md#servicio) del compose y deja cambiarlo sin tocar el archivo: lo que elige el usuario gana a las [etiquetas `dockyard.*`](../glosario.md#etiquetas-dockyard), y estas a lo que detecta Dockyard. Se arma con componentes que ya existen.

```
┌ card ──────────────────────────────────────────────────────────────┐
│ Servicios                                                          │
│ Lo que eliges aquí gana a las etiquetas dockyard.* del compose…    │
│────────────────────────────────────────────────────────────────────│
│ Servicio  Dirección                Puerto  Origen                   │
│ app       shop.localhost             8080  [Tuyo]      [Configurar] │
│ vite      vite.shop.localhost        5173  [Etiqueta]  [Configurar] │
│           Vite                                                      │
│ db        —                             —  [Detectado] [Configurar] │
│ admin     ⚠ Ya no está en el compose       [Tuyo]      [Olvidar]    │
└────────────────────────────────────────────────────────────────────┘
┌ card ──────────────────────────────────────────────────────────────┐
│ Puertos del equipo                                                 │
│ Dos proyectos no pueden publicar el mismo puerto a la vez.         │
│────────────────────────────────────────────────────────────────────│
│ ⚠ 3306 en db                         [Usar el 3307] [Dejar de…]    │
│   blog (db) también lo publica.                                    │
│ ✓ 6379 en redis → 6380                                [Deshacer]   │
│   Se aplica en el override; el compose no cambia.                  │
└────────────────────────────────────────────────────────────────────┘
```

- **Tarjeta «Servicios».** `card.header` «Servicios» con «Lo que eliges aquí gana a las etiquetas `dockyard.*` del compose y a lo que detecta Dockyard. El compose no se toca.». En el cuerpo (`flush`), un `table` «Servicios» con una fila por servicio del compose, en su orden:
  - **Servicio** (`strong`, `mono`).
  - **Dirección:** el dominio del proyecto en el servicio web, `<subdominio>.<dominio>` en uno con [subdominio extra](../glosario.md#subdominio-extra), «—» en los demás. Un servidor de Vite lleva debajo el `badge` `info` «Vite».
  - **Puerto** (`align="end"`, `mono`): el del contenedor al que llega el router; «—» si no se enruta.
  - **Origen:** `badge` `accent` «Tuyo» (lo eligió el usuario), `info` «Etiqueta» o `neutral` «Detectado».
  - **Acción:** «Configurar» (`ghost`, `sm`, nombre accesible «Configurar <servicio>»), que abre su diálogo.
  - **Servicios que ya no están.** Un servicio que el usuario configuró y desapareció del compose sigue en la tabla, al final, con un `badge` `warning` «Ya no está en el compose» en Dirección y «Olvidar» (`ghost`, `sm`) como acción, que borra su configuración sin confirmar: no cambia nada que esté en marcha. Si vuelve al compose, recupera lo que se eligió.
  - **Un servicio con `network_mode`** no puede unirse a la [red compartida](../glosario.md#red-compartida): su dirección es «—», el diálogo dice por qué y no deja elegirlo como servicio web ni darle subdominio.
- **Diálogo «Configurar <servicio>».** `modal` `dialog`, con «Cambia cómo llega el router a este servicio. Se aplica al guardar, sin tocar el compose.»:
  - `field` `inline` con `checkbox` «Servicio web», descripción «El dominio del proyecto (<dominio>) apunta a este servicio.». El servicio web actual lo tiene marcado y no se puede desmarcar: se cambia marcando otro.
  - `field` «Subdominio» con el badge «Opcional»: `input.group` `mono` con el sufijo `.<dominio>`. Desactivado en el servicio web. Se valida al guardar: una sola etiqueta DNS, que no use otro servicio.
  - `field` «Puerto» con `input` `mono`, descripción «El puerto del contenedor al que llega el router.». Propone el detectado.
  - `field` `inline` con `checkbox` «Servidor de Vite», descripción «Dockyard le da el certificado del sitio y lo alcanza para las miniaturas.».
  - **Pie:** a la izquierda, si el origen es «Tuyo», «Volver a lo del compose» (`ghost`), que borra la elección; a la derecha, «Cancelar» (`ghost`) y «Guardar» (`primary`). Guardar cierra el diálogo y corre en segundo plano como la operación del proyecto («Guardando la configuración…», [Operación en curso](#operación-en-curso)): reescribe el override y el sitio y recarga Caddy. Si el proyecto está en marcha, el toast final recuerda que los cambios del override se aplican al reiniciarlo.
- **Tarjeta «Puertos del equipo».** Solo aparece si algún puerto que publica el proyecto choca con el de otro proyecto registrado o de un complemento, o si ya hay una elección guardada. `card.header` «Puertos del equipo» con «Dos proyectos no pueden publicar el mismo puerto del equipo a la vez.». Una lista de `check-row`:
  - **Choque:** `warning`, título «<puerto> en <servicio>», descripción con quién más lo publica («blog (db) también lo publica.»). Acciones: «Usar el <libre>» (`sm`, el primer puerto que no usa nadie desde el siguiente) y «Dejar de publicar» (`ghost`, `sm`). Se guardan en la petición, sin confirmar: no cambian nada en marcha.
  - **Elección guardada:** `ok`, título «<puerto> en <servicio> → <nuevo>» o «<puerto> en <servicio>: sin publicar», descripción «Se aplica en el override al iniciar; el compose no cambia.». Acción «Deshacer» (`ghost`, `sm`).
  - **Al iniciar** con un choque sin resolver frente a algo que está en marcha, la operación falla con un mensaje que nombra el puerto y lleva a esta pestaña.
- **CLI.** Lo mismo se hace con `dockyard service`: `list`, `set <servicio>` (`--web`, `--host=`, `--port=`, `--vite`, `--publish=<puerto>:<nuevo>`, `--unpublish=<puerto>`) y `reset <servicio>`.

## Copiar

Lo que el usuario tiene que pegar en otro sitio (comandos, `.env`, credenciales, snippets de compose) lleva botón de copiar: en `code` (barra superior), en `detail-row` (`copy`) o en `copy-field`. Al copiar, el botón dice «Copiado» 1,5 s y no hace falta toast. Se copia siempre el valor real, aunque se muestre enmascarado con `~`.

Un valor largo en una columna estrecha, como la dirección pública de un proyecto compartido, va en un [`copy-field`](componentes.md#copy-field), que no lo parte en varias líneas.
