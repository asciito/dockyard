# Accesibilidad

Lo que la interfaz de Dockyard exige de accesibilidad y cómo se comprueba. La meta es **[WCAG](../glosario.md#wcag) 2.2 nivel AA** en todo lo que ve el usuario: la interfaz es siempre accesible. La fuente de verdad es el artifact del Design System **Dockyard** en Claude ([enlace](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd)), sección «Accesibilidad».

Las cumplen los componentes, las pantallas y el [asistente de primer uso](../glosario.md#asistente). Cada ficha de [componentes.md](componentes.md) dice el patrón que sigue; aquí van las reglas comunes, lo que no es de un solo componente y las pruebas.

## Alcance

| Superficie | Se aplica | Notas |
|---|---|---|
| Ventana principal | Todo este documento | |
| Panel de la barra de menús | Todo este documento | Tiene reglas propias de teclado (ver [abajo](#panel-de-la-barra-de-menús)). |
| Páginas de error del [router](../glosario.md#router) | Contraste, estructura, idioma y movimiento | Las sirve [Caddy](../glosario.md#caddy) fuera de la app: no usan los componentes ni [Livewire](../glosario.md#livewire). |
| Diálogos y notificaciones del sistema | No | Los dibuja macOS. Dockyard solo escribe sus textos ([contenido.md](contenido.md)). |
| CLI `dockyard` | Solo una regla | La salida no depende del color: cada estado se escribe con su palabra. Sin terminal no hay colores ANSI. |

La app corre en [Electron](../glosario.md#electron): Chromium expone el árbol de accesibilidad a VoiceOver. Por eso las reglas son las de la web, y las pruebas se hacen con los lectores de pantalla de cada sistema.

## Principios

1. **Lo nativo antes que ARIA.** `<button>`, `<a>`, `<dialog>`, `<input>`, `<select>`, `<table>`, `<fieldset>`. ARIA solo se usa cuando no hay elemento nativo (pestañas, menú, interruptor).
2. **La accesibilidad es parte del componente.** Una vista que usa los componentes `<dock:…>` sin clases sueltas hereda casi todo. Lo que queda en la vista (textos, orden, nombres) se revisa con la lista de [cómo se prueba](#cómo-se-prueba).
3. **El estado nunca solo por el color.** Viene de los [principios de diseño](fundamentos.md#principios) y se repite aquí porque es el fallo más fácil de cometer en Dockyard, que muestra estados en todas partes.

## Teclado

- **Todo se puede hacer con teclado** (2.1.1), sin quedar atrapado en ningún sitio (2.1.2). Los modales retienen el foco a propósito, pero Escape los cierra.
- **El orden de tabulación sigue el orden visual** (2.4.3). No se usa `tabindex` positivo; `tabindex="0"` solo en lo que no recibe foco de forma nativa y lo necesita (un bloque de código que desplaza, una tabla ancha).
- **Lo que aparece al pasar el puntero también aparece con el foco.** Las acciones de fila ocultas (barra de menús, listas) están siempre en el orden de tabulación y se muestran al enfocarlas.
- **Saltar al contenido** (2.4.1): `app-shell` tiene un enlace oculto que aparece con el foco y lleva a `<main>`.
- **Atajos de la app** siempre con modificador (⌘). No hay atajos de una sola tecla (2.1.4).

Teclas que se esperan en cada patrón:

| Patrón | Teclas |
|---|---|
| Botón, enlace | Tab para llegar; Intro (y Espacio en el botón) para activar. |
| Interruptor, casilla | Espacio cambia el valor. |
| Grupo de opciones | Tab entra y sale del grupo; las flechas cambian la opción. |
| Pestañas | Solo la activa está en el orden de tabulación; ← y → cambian de pestaña; Inicio y Fin van a los extremos. |
| Modal y panel lateral | Escape cierra (salvo `variant="cover"`); Tab recorre solo el modal. |
| Tooltip | Aparece con el foco; Escape lo oculta sin mover el foco. |
| Panel de la barra de menús | ↑ y ↓ mueven el resaltado; Inicio y Fin; Intro activa; → entra en las acciones de la fila y ← vuelve. |

## Foco

- **Siempre visible** (2.4.7): anillo de 2 px en `focus` con 2 px de separación, con `focus-visible`. Cumple 3:1 sobre todas las superficies ([fundamentos](fundamentos.md#contraste-comprobado)). Nunca se quita sin poner otro.
- **Nunca tapado** (2.4.11): la cabecera fija de una vista reserva su alto con `scroll-padding-top`, para que el control enfocado no quede debajo al tabular. La región de [toasts](../glosario.md#toast) deja libre el pie de los modales y paneles, donde van sus acciones.
- **A dónde va el foco:**

| Cuando… | El foco va a… |
|---|---|
| Se abre un modal o panel lateral | Su primer control, o el título si no tiene controles. En `confirm-modal`, a «Cancelar». |
| Se cierra un modal | Lo que lo abrió. Si ya no existe (se quitó el [proyecto](../glosario.md#proyecto)), al `h1` de la vista. |
| Se envía un formulario con errores | El primer campo inválido. |
| Se cambia de vista sin recargar | El `h1` de la vista nueva, y el título de la ventana cambia. |
| Se quita un elemento de una lista | El elemento siguiente; si era el último, el anterior; si la lista queda vacía, la acción principal del estado vacío. |
| Llega un refresco ([sondeo](../glosario.md#sondeo-periodico) o *push*) | No se mueve. El refresco tampoco cambia el desplazamiento. |

Un refresco de Livewire no debe recrear el elemento que tiene el foco: cada elemento que se repite lleva `wire:key` estable.

## Nombres, roles y estructura

- **Todo lo que se puede pulsar tiene nombre accesible** (4.1.2). Un botón de solo icono lleva `aria-label` y tooltip con el mismo texto, con verbo y objeto: «Detener shop», no «Detener» ni «Stop».
- **El [nombre visible](../glosario.md#nombre-visible) está dentro del nombre accesible** (2.5.3): si el botón dice «Copiar», su nombre empieza por «Copiar» («Copiar .env»), para que el control por voz funcione diciendo lo que se ve.
- **Regiones:** `<nav>` (barra lateral, con nombre), `<main>` y, dentro, `<header>` con el `page-header`. Un solo `h1` por vista; los niveles no se saltan (1.3.1, 2.4.6).
- **Título de la ventana** (2.4.2): «<vista> · Dockyard»; en el detalle, el nombre del proyecto: «shop · Dockyard».
- **Idioma** (3.1.1 y 3.1.2): `<html lang>` es el idioma de la interfaz (`es` o `en`). Los logs y la salida de las [operaciones](../glosario.md#operacion) están en inglés: su bloque lleva `lang="en"` para que el lector no los pronuncie como español. Lo mismo un texto suelto en el otro idioma, como «English» en el selector de idioma (`radio` con `lang`).
- **Relaciones en el marcado, no solo en pantalla** (1.3.1): etiquetas con `for`, descripciones y errores con `aria-describedby`, listas de datos con `<dl>`, tablas con `<th scope>` y `<caption>`.
- **Imágenes:** la [miniatura](../glosario.md#miniatura) de un proyecto lleva `alt` («Captura de shop»), salvo en la lista de proyectos: allí repite el enlace del nombre, así que su enlace queda fuera del orden de tabulación y de los lectores (`tabindex="-1"`, `aria-hidden`) y la imagen lleva `alt=""`; los iconos decorativos, `aria-hidden`; el logotipo junto al nombre «Dockyard», `alt=""`.

## Color y contraste

- **Texto, 4,5:1; marcas y bordes de control, 3:1** (1.4.3 y 1.4.11), en claro y en oscuro. Los pares de [tokens](../glosario.md#token-de-diseno) están comprobados en [fundamentos](fundamentos.md#contraste-comprobado) y un test (`tests/Unit/DesignTokensTest.php`) lo vuelve a comprobar en cada cambio de tokens.
- **Un par nuevo de texto y fondo se añade a esa tabla antes de usarse.** Si no está en la tabla, no se usa.
- **Sin texto translúcido.** Bajar la opacidad del texto cambia su contraste sin que lo vea el test. Por eso en una fila resaltada del panel de la barra de menús el texto secundario es `on-accent` entero: al 80 % quedaba en 4:1. `opacity-disabled` y `faint` solo valen para lo deshabilitado y lo decorativo, que WCAG no mide.
- **El color nunca va solo** (1.4.1):

| Dónde | Qué acompaña al color |
|---|---|
| Estado de un proyecto, [complemento](../glosario.md#complemento) o contenedor | La palabra del [mapa de estados](fundamentos.md#mapa-de-estados). Si no cabe (barra lateral plegada), nombre accesible y tooltip. |
| Éxito y error | Icono distinto (`check-circle`, `x-circle`) además de la palabra. |
| Campo con error | Icono y mensaje bajo el campo. |
| Enlace dentro de un texto | Subrayado. |
| Pestaña con aviso o con operación en curso | Texto oculto («, operación en curso»). |
| Opción elegida en un grupo | Cambia el relleno o el grosor del borde, no solo el tono. |

- **Colores de marca:** los monogramas siguen la regla de [fundamentos](fundamentos.md#colores-de-marca-monogramas) (blanco o `ink`, oscureciendo el fondo si hace falta) y siempre llevan el nombre del framework.

## Tamaño, texto y zoom

- **Objetivos de al menos 24×24 px** (2.5.8). Por eso el botón `xs` mide 24 px y las filas y acciones del panel de la barra de menús también (`menu-row`). Una casilla de 16 px cumple porque su etiqueta también la activa.
- **Zoom hasta el 200 %** (1.4.4) con ⌘+ y ⌘−. Con la ventana mínima (960×640) al 200 %, la vista mide 480×320 px CSS, así que todo se diseña para seguir funcionando hasta 480 px de ancho: la barra lateral se oculta por debajo de `lg`, las listas de datos apilan la clave encima del valor y las tablas desplazan en horizontal dentro de su tarjeta.
- **Espaciado de texto** (1.4.12): ninguna altura fija corta el texto si el interlineado sube a 1,5. Las alturas fijas (controles, filas del menú) dejan sitio para una línea con ese interlineado.
- **Contenido al pasar el puntero o enfocar** (1.4.13): el tooltip se cierra con Escape, se puede pasar el puntero por encima sin que desaparezca y no se va solo.

## Movimiento y tiempo

- **«Reducir movimiento» se respeta siempre:** con `prefers-reduced-motion: reduce`, las transiciones pasan a 0 ms salvo los fundidos de opacidad, y el latido y la onda se detienen ([fundamentos](fundamentos.md#movimiento)).
- **Nada decorativo se mueve más de 5 s** (2.2.2). La onda del punto del router se emite tres veces al activarse y se detiene.
- **Indicadores de progreso:** el latido del punto `busy` y el icono `loading` duran lo que dura la operación. Se consideran esenciales, porque son la señal de que hay trabajo en curso, y van siempre con el texto de la operación («Iniciando…»), que dice lo mismo sin movimiento.
- **Nada parpadea** más de tres veces por segundo (2.3.1).
- **Sin límites de tiempo para el usuario** (2.2.1). Los toasts de éxito se van a los 5 s, pero su temporizador se pausa con el puntero o el foco encima, y lo que dicen se puede ver también en la vista (el estado, la pestaña Actividad). Los de error se quedan hasta cerrarlos.

## Formularios

- Etiqueta visible en cada control (3.3.2); el marcador de posición nunca la sustituye.
- Los errores se identifican con texto, junto al campo (3.3.1), y dicen cómo corregirlo (3.3.3). Redacción en [contenido.md](contenido.md#errores).
- Las acciones que no se pueden deshacer piden confirmación ([patrones](patrones.md#confirmación-de-acciones-destructivas)).
- No se pide dos veces el mismo dato en un mismo proceso (3.3.7): el alta de un proyecto propone lo detectado y el asistente recuerda lo ya respondido.
- Dockyard no pide contraseñas en su interfaz (3.3.8). Cuando hacen falta permisos de administrador, los pide el diálogo del sistema.

## Avisos de estado

- **Se anuncia** (4.1.3) el resultado de lo que el usuario lanzó desde esa ventana (toast), un error que aparece como respuesta a algo (`callout` con `live`) y «Copiado».
- **No se anuncia** lo que cambia solo (sondeos, *push* de otro proceso, el CLI). El lector lo encuentra al llegar, pero no interrumpe.
- Las regiones vivas existen desde que carga la página; si se crearan al mostrar el mensaje, el lector no lo anunciaría.
- `danger` usa `assertive` solo si bloquea lo que el usuario intentaba hacer; lo demás, `polite`.

## Puntero

- Nada exige arrastrar (2.5.7) ni gestos de varios dedos (2.5.1). Mover la ventana es cosa del sistema.
- Las acciones se ejecutan al soltar, no al pulsar (2.5.2): se cumple usando `<button>` y `click`.

## Panel de la barra de menús

Es un menú, no una página, y se usa con teclado como un menú de macOS:

- `role="menu"` con un `menuitem` por fila. Al abrirse, el resaltado va a la primera fila.
- Las acciones de la fila (iniciar o detener, abrir la consola) están siempre en el árbol de accesibilidad, con nombre («Detener shop»), aunque solo se vean al resaltar la fila.
- El punto de estado lleva texto oculto con el estado; una operación en curso se lee en la fila («shop, Iniciando…»).
- La ventana del panel es un documento aunque su contenido sea un menú: lleva `<main>` y un `h1` oculto, «Dockyard».
- Escape cierra el panel (por verificar, ver [abajo](#puntos-por-verificar)).

## Páginas de error del router

Las sirve Caddy cuando un proyecto está apagado o el dominio no está registrado. Como no usan la app:

- Copian los valores de los tokens (ya comprobados) y siguen `prefers-color-scheme`.
- `<html lang>` en el idioma elegido, `<title>` que dice el error, un `h1` y el texto de qué hacer.
- Sin animaciones.

## Cómo se prueba

Las pruebas automáticas encuentran una parte de los fallos. El resto se ve usando la app con teclado y con lector de pantalla, así que el repaso manual es obligatorio.

| Qué | Cómo | Cuándo |
|---|---|---|
| Contraste de los tokens | `DesignTokensTest` compara cada par documentado en claro y en oscuro. | En cada cambio de `tokens.css` (ya existe). |
| Marcado de cada componente | Test de render: roles, `aria-*`, asociación de etiquetas, nombres y variantes. | Con cada componente. |
| [Galería](../glosario.md#galeria) de componentes | `tests/Browser/Gallery/AccessibilityTest.php` y `OverlaysAccessibilityTest.php`: tests de navegador de [Pest](../glosario.md#pest) sobre la galería (`/gallery`, solo en local y en los tests) con todos los componentes y estados, en claro y en oscuro (`inDarkMode()`), también con un modal, un panel lateral y avisos abiertos, con `assertNoAccessibilityIssues(2)`: fallan con problemas de nivel moderado o superior. | Al cambiar un componente. |
| Pantallas reales | `tests/Browser/Pages/`: el mismo test sobre las cinco pantallas, con proyectos y complementos en estados distintos (Proyectos, también con el alta abierta; el detalle en cada pestaña; Complementos, también con su panel en cada sección; Ajustes, y la barra de menús), en claro y en oscuro. También los primeros pasos del asistente, y que el foco va al `h1` al cambiar de vista. | Al cambiar una pantalla. |
| Teclado | Tests de navegador que recorren con teclas (`keys()`) los patrones con lógica propia: modal (foco al abrir, Escape, vuelta del foco), pestañas, grupo de opciones y panel de la barra de menús. Están en `tests/Browser/Gallery/KeyboardTest.php`. | Al cambiar uno de esos patrones. |
| Repaso manual | La lista de abajo. | Cada cambio que toca interfaz, antes del commit. |

`assertNoAccessibilityIssues()` es del plugin de navegador de Pest, que usa [Playwright](../glosario.md#playwright).

### Repaso manual

1. **Solo teclado:** recorrer la vista con Tab y Mayús+Tab. Se ve siempre dónde está el foco, el orden tiene sentido y se puede hacer todo.
2. **VoiceOver** (⌘F5 en macOS): recorrer con VO+→ y abrir el rotor (VO+U). Cada control dice qué es y qué hace, los encabezados reflejan la estructura y los estados se leen con su palabra.
3. **Zoom al 200 %** con la ventana al mínimo: nada se corta ni se solapa.
4. **Claro y oscuro.**
5. **Reducir movimiento** (Ajustes del Sistema → Accesibilidad → Pantalla): no se mueve nada salvo los fundidos.
6. **Textos:** cada botón de icono tiene nombre y tooltip, y ningún estado depende solo del color.

## Excepciones

Hoy no hay ninguna. Si un caso no puede cumplir un criterio, se anota aquí con el criterio, dónde, por qué y cómo se resolverá, y lo aprueba el dueño.

Resueltas al definir estas reglas (2026-12-04): en el panel de la barra de menús, el texto secundario de una fila resaltada (4:1 → `on-accent` entero, 5,32:1) y el tamaño de las filas y sus acciones (22 y 20 px → 24 px, criterio 2.5.8); y la onda del router, que se repetía sin fin (criterio 2.2.2).

## Puntos por verificar

Se comprueban en la app real:

- Que el menú de la app de [NativePHP](../glosario.md#nativephp) trae el zoom (⌘+, ⌘−, ⌘0). Si no, se añade.
- Que el panel de la barra de menús recibe el foco al abrirse y que la página puede cerrarlo con Escape.
- Que VoiceOver lee bien `role="menu"` dentro del panel, que es una ventana web sin barra de título.
