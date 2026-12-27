# Fundamentos

Los valores base del [Design System](../glosario.md#design-system) de Dockyard: color, tipografía, espaciado, tamaños, radios, sombras, movimiento y capas. La fuente de verdad es el artifact del Design System **Dockyard** en Claude ([enlace](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd)); este documento lo refleja [token](../glosario.md#token-de-diseno) a token. Un cambio empieza allí y se copia aquí y en `resources/css/tokens.css` en el mismo commit.

Las vistas usan **solo** estos tokens, a través de las utilidades de Tailwind que generan (columna «En Tailwind»). Nada de colores de la paleta en crudo (`zinc-500`) ni valores arbitrarios (`p-[13px]`).

## Principios

1. **Nativa primero.** Fuente del sistema, densidad de escritorio, barra de título del sistema y la apariencia del sistema.
2. **El estado se entiende de un vistazo y nunca solo por el color.** Cada estado lleva una palabra; sus marcas tienen forma o texto propio.
3. **Calma.** Neutros fríos y un único acento azul, reservado a la acción principal y al estado.
4. **Accesible por defecto.** Contraste AA en los dos temas, teclado, foco visible y respeto a «reducir movimiento».
5. **Roles, no colores.** Tokens semánticos en las vistas, nunca la paleta.

## Cómo se nombran en Tailwind

`resources/css/tokens.css` declara cada token en el espacio de nombres de Tailwind v4 que le corresponde, dentro de `@theme`. El tema oscuro sobrescribe los colores y las sombras bajo la clase `.dark`.

| Familia | Variable | Utilidades |
|---|---|---|
| Color | `--color-<nombre>` | `bg-canvas`, `text-muted`, `border-subtle`, `ring-focus`, `fill-success`… |
| Estilo de texto | `--text-<nombre>` con `--line-height`, `--font-weight` y `--letter-spacing` | `text-body`, `text-caption` |
| Familia tipográfica | `--font-sans`, `--font-mono` | `font-sans`, `font-mono` |
| Espaciado | `--spacing: 4px` (la base) | `p-4`, `gap-2`, `mt-0.5`: el paso N mide N × 4 px |
| Tamaño | `--spacing-<nombre>` | `h-control-md`, `size-icon-sm`, `w-menu-width` |
| Proporción | `--aspect-<nombre>` | `aspect-thumbnail` |
| Radio | `--radius-<nombre>` | `rounded-lg`, `rounded-menu` |
| Sombra | `--shadow-<nombre>` | `shadow-xs` |
| Curva | `--ease-<nombre>` | `ease-standard` |
| Duración, capa y opacidad | variables sin espacio de nombres en Tailwind | `duration-(--duration-fast)`, `z-(--z-popover)`, `opacity-(--opacity-disabled)` |

Un token se llama igual en el artifact del Design System, en este documento y en `tokens.css`, salvo el prefijo de la familia de Tailwind.

## Color

Dos temas: **claro** y **oscuro**. La app sigue la apariencia del sistema y se puede fijar desde Ajustes.


### Superficies

| Token | Claro | Oscuro | Uso |
|---|---|---|---|
| `canvas` | `oklch(0.985 0 0)` | `oklch(0.21 0.006 285.885)` | Fondo de la ventana principal y de la barra lateral. Lleva texto `ink` y `muted`. |
| `surface` | `#ffffff` | `oklch(0.245 0.006 286)` | Tarjetas, tablas y paneles sobre `canvas`. Lleva texto `ink` y `muted`. |
| `surface-raised` | `#ffffff` | `oklch(0.274 0.006 286.033)` | Lo que flota: modales, paneles laterales, menús, [toasts](../glosario.md#toast) y tooltips. En oscuro es más claro que `surface` para que la elevación se vea sin sombra. |
| `surface-sunken` | `oklch(0.967 0.001 286.375)` | `oklch(0.185 0.005 286)` | Pozos: bloques de código, logs, campos de solo lectura y la zona vacía de una [miniatura](../glosario.md#miniatura). |
| `hover` | `oklch(0.94 0.004 286.32)` | `oklch(0.3 0.007 286)` | Fondo de una fila, un elemento de navegación o un botón fantasma al pasar el puntero. No marca selección: eso es `accent-soft`. |
| `backdrop` | `rgb(0 0 0 / 0.4)` | `rgb(0 0 0 / 0.6)` | Fondo oscurecido detrás de un modal y de la barra lateral desplegada sobre el contenido. Nunca lleva texto. |

### Bordes

| Token | Claro | Oscuro | Uso |
|---|---|---|---|
| `subtle` | `oklch(0.92 0.004 286.32)` | `oklch(0.32 0.008 286)` | Borde por defecto (`border-subtle`): tarjetas, separadores, divisores de tabla y cabeceras fijas. Decorativo: no necesita contraste. |
| `strong` | `oklch(0.65 0.015 286)` | `oklch(0.58 0.015 286)` | Borde de los controles que se identifican por su borde (campos, casillas, interruptor apagado). 3:1 sobre `canvas`, `surface` y `surface-raised` en ambos temas. |

### Texto

| Token | Claro | Oscuro | Uso |
|---|---|---|---|
| `ink` | `oklch(0.21 0.006 285.885)` | `oklch(0.967 0.001 286.375)` | Texto principal y títulos, sobre cualquier superficie. |
| `muted` | `oklch(0.52 0.016 285.938)` | `oklch(0.705 0.015 286.067)` | Texto secundario: descripciones, metadatos, marcadores de posición y cabeceras de tabla. 4.5:1 sobre todas las superficies y `hover`. |
| `faint` | `oklch(0.705 0.015 286.067)` | `oklch(0.552 0.016 285.938)` | Solo texto deshabilitado e iconos decorativos. No llega a 4.5:1: nunca para información. |

### Acento y foco

| Token | Claro | Oscuro | Uso |
|---|---|---|---|
| `accent` | `oklch(0.54 0.21 265)` | `oklch(0.54 0.21 265)` | Azul de Dockyard (oklch, tono 265). Relleno de la acción principal, la navegación actual, interruptores encendidos y pestañas activas. Lleva texto `on-accent`. |
| `accent-hover` | `oklch(0.47 0.2 265)` | `oklch(0.47 0.2 265)` | `accent` al pasar el puntero o al pulsar. Lleva texto `on-accent`. |
| `accent-ink` | `oklch(0.54 0.21 265)` | `oklch(0.72 0.14 265)` | El acento como texto o icono: enlaces, elemento de navegación actual, texto sobre `accent-soft`. |
| `accent-soft` | `oklch(0.97 0.02 265)` | `oklch(0.3 0.08 265)` | Fondo teñido de acento: elemento seleccionado, badge de [operación](../glosario.md#operacion) en curso. Lleva texto `accent-ink`. |
| `on-accent` | `#ffffff` | `#ffffff` | Texto e iconos sobre `accent` y `accent-hover`. |
| `focus` | `oklch(0.54 0.21 265)` | `oklch(0.72 0.14 265)` | Anillo de foco de teclado: 2 px sólidos con 2 px de separación. 3:1 sobre todas las superficies. |

### Estados

| Token | Claro | Oscuro | Uso |
|---|---|---|---|
| `neutral` | `oklch(0.6 0.016 286)` | `oklch(0.58 0.015 286)` | Marca del estado detenido o desconocido (punto, icono). Siempre con su texto al lado. |
| `busy` | `{accent}` | `{accent-ink}` | Marca del estado en curso (punto que late). Es el acento: «en curso» ya no usa un azul propio. |
| `success` | `oklch(0.627 0.194 149.214)` | `oklch(0.723 0.219 149.579)` | Marca de en ejecución o correcto (punto, icono de comprobación). Siempre con texto o forma propia: no se distingue de `danger` solo por color. |
| `success-ink` | `oklch(0.51 0.15 150.069)` | `oklch(0.792 0.209 151.711)` | Texto de éxito sobre `surface`, `surface-raised` y `success-soft`; cadenas y pasos terminados en los bloques de código. |
| `success-soft` | `oklch(0.982 0.018 155.826)` | `oklch(0.28 0.05 150)` | Fondo de badges y avisos de éxito. Lleva texto `success-ink`. |
| `warning` | `oklch(0.666 0.179 58.318)` | `oklch(0.769 0.188 70.08)` | Marca de parcial, aviso o pendiente (punto, icono de triángulo). |
| `warning-ink` | `oklch(0.555 0.163 48.998)` | `oklch(0.828 0.189 84.429)` | Texto de aviso sobre `surface`, `surface-raised` y `warning-soft`. |
| `warning-soft` | `oklch(0.987 0.022 95.277)` | `oklch(0.29 0.05 70)` | Fondo de badges y avisos de aviso. Lleva texto `warning-ink`. |
| `danger` | `oklch(0.577 0.245 27.325)` | `oklch(0.577 0.245 27.325)` | Marca de error y relleno de la acción destructiva. Lleva texto `on-danger`. |
| `danger-hover` | `oklch(0.505 0.213 27.518)` | `oklch(0.505 0.213 27.518)` | `danger` al pasar el puntero o al pulsar. Lleva texto `on-danger`. |
| `danger-ink` | `oklch(0.505 0.213 27.518)` | `oklch(0.704 0.191 22.216)` | Texto de error y de la acción destructiva sin relleno, sobre `surface`, `surface-raised` y `danger-soft`. |
| `danger-soft` | `oklch(0.971 0.013 17.38)` | `oklch(0.29 0.06 25)` | Fondo de avisos de error y del hover de una acción destructiva fantasma. Lleva texto `danger-ink`. |
| `on-danger` | `#ffffff` | `#ffffff` | Texto e iconos sobre `danger` y `danger-hover`. |
| `info` | `oklch(0.588 0.158 241.966)` | `oklch(0.685 0.169 237.323)` | Marca informativa (icono de información). |
| `info-ink` | `oklch(0.5 0.134 242.749)` | `oklch(0.746 0.16 232.661)` | Texto informativo sobre `surface`, `surface-raised` y `info-soft`. |
| `info-soft` | `oklch(0.977 0.013 236.62)` | `oklch(0.29 0.05 240)` | Fondo de avisos informativos. Lleva texto `info-ink`. |

### Contraste comprobado

Cada par de texto cumple 4,5:1 y cada borde de control, anillo de foco o marca de estado cumple 3:1 ([WCAG](../glosario.md#wcag) 2.2 AA), en los dos temas. `busy` es un alias: `accent` en claro y `accent-ink` en oscuro.

| Primer plano | Fondo | Mínimo | Claro | Oscuro |
|---|---|---|---|---|
| `ink` | `canvas` | 4,5:1 | 16,98 | 16,11 |
| `ink` | `surface` | 4,5:1 | 17,73 | 14,76 |
| `ink` | `surface-raised` | 4,5:1 | 17,73 | 13,53 |
| `ink` | `surface-sunken` | 4,5:1 | 16,11 | 16,94 |
| `ink` | `hover` | 4,5:1 | 14,86 | 12,41 |
| `muted` | `canvas` | 4,5:1 | 5,29 | 6,74 |
| `muted` | `surface` | 4,5:1 | 5,53 | 6,18 |
| `muted` | `surface-raised` | 4,5:1 | 5,53 | 5,66 |
| `muted` | `surface-sunken` | 4,5:1 | 5,02 | 7,09 |
| `muted` | `hover` | 4,5:1 | 4,63 | 5,19 |
| `accent-ink` | `canvas` | 4,5:1 | 5,09 | 7,05 |
| `accent-ink` | `surface` | 4,5:1 | 5,32 | 6,46 |
| `accent-ink` | `surface-raised` | 4,5:1 | 5,32 | 5,92 |
| `accent-ink` | `accent-soft` | 4,5:1 | 4,86 | 5,48 |
| `on-accent` | `accent` | 4,5:1 | 5,32 | 5,32 |
| `on-accent` | `accent-hover` | 4,5:1 | 7,20 | 7,20 |
| `on-danger` | `danger` | 4,5:1 | 4,76 | 4,76 |
| `on-danger` | `danger-hover` | 4,5:1 | 6,42 | 6,42 |
| `success-ink` | `surface` | 4,5:1 | 5,32 | 9,15 |
| `success-ink` | `surface-raised` | 4,5:1 | 5,32 | 8,39 |
| `success-ink` | `surface-sunken` | 4,5:1 | 4,83 | 10,50 |
| `success-ink` | `success-soft` | 4,5:1 | 5,08 | 8,07 |
| `warning-ink` | `surface` | 4,5:1 | 5,05 | 9,46 |
| `warning-ink` | `surface-raised` | 4,5:1 | 5,05 | 8,67 |
| `warning-ink` | `warning-soft` | 4,5:1 | 4,87 | 8,29 |
| `danger-ink` | `surface` | 4,5:1 | 6,42 | 5,62 |
| `danger-ink` | `surface-raised` | 4,5:1 | 6,42 | 5,15 |
| `danger-ink` | `danger-soft` | 4,5:1 | 5,88 | 5,00 |
| `info-ink` | `surface` | 4,5:1 | 5,85 | 7,44 |
| `info-ink` | `surface-raised` | 4,5:1 | 5,85 | 6,82 |
| `info-ink` | `info-soft` | 4,5:1 | 5,49 | 6,43 |
| `strong` | `canvas` | 3:1 | 3,11 | 4,13 |
| `strong` | `surface` | 3:1 | 3,24 | 3,78 |
| `strong` | `surface-raised` | 3:1 | 3,24 | 3,47 |
| `focus` | `canvas` | 3:1 | 5,09 | 7,05 |
| `focus` | `surface` | 3:1 | 5,32 | 6,46 |
| `focus` | `surface-raised` | 3:1 | 5,32 | 5,92 |
| `focus` | `surface-sunken` | 3:1 | 4,83 | 7,42 |
| `accent` | `canvas` | 3:1 | 5,09 | 3,33 |
| `accent` | `surface` | 3:1 | 5,32 | 3,05 |
| `neutral` | `canvas` | 3:1 | 3,79 | 4,13 |
| `neutral` | `surface` | 3:1 | 3,96 | 3,78 |
| `neutral` | `surface-raised` | 3:1 | 3,96 | 3,47 |
| `success` | `canvas` | 3:1 | 3,08 | 7,98 |
| `success` | `surface` | 3:1 | 3,22 | 7,31 |
| `success` | `surface-raised` | 3:1 | 3,22 | 6,70 |
| `warning` | `canvas` | 3:1 | 3,06 | 8,26 |
| `warning` | `surface` | 3:1 | 3,19 | 7,57 |
| `warning` | `surface-raised` | 3:1 | 3,19 | 6,94 |
| `danger` | `canvas` | 3:1 | 4,56 | 3,72 |
| `danger` | `surface` | 3:1 | 4,76 | 3,41 |
| `danger` | `surface-raised` | 3:1 | 4,76 | 3,13 |
| `info` | `canvas` | 3:1 | 3,85 | 6,53 |
| `info` | `surface` | 3:1 | 4,02 | 5,99 |
| `info` | `surface-raised` | 3:1 | 4,02 | 5,49 |

`faint` no aparece: es solo para lo deshabilitado y lo decorativo, que WCAG no exige.

### Hover sobre cada superficie

`hover` se pinta sobre `canvas` (barra lateral), `surface` y `surface-raised` (filas, botones fantasma y secundarios, tarjetas del catálogo) y `surface-sunken` (la opción sin elegir de un control segmentado). Para que el puntero se note, `hover` debe contrastar al menos 1,08:1 con cada una. No es un requisito de WCAG: es el mínimo de este Design System.

| Hover | Sobre | Mínimo | Claro | Oscuro |
|---|---|---|---|---|
| `hover` | `canvas` | 1,08:1 | 1,14 | 1,30 |
| `hover` | `surface` | 1,08:1 | 1,19 | 1,19 |
| `hover` | `surface-raised` | 1,08:1 | 1,19 | 1,09 |
| `hover` | `surface-sunken` | 1,08:1 | 1,08 | 1,37 |

### Mapa de estados

Un solo mapa para badges, puntos e iconos: ningún otro sitio decide qué color lleva un estado.

| Estado | Palabra | Marca | Badge |
|---|---|---|---|
| En ejecución | «En ejecución» | `success` | `success-soft` + `success-ink` |
| Parcial | «Parcial» | `warning` | `warning-soft` + `warning-ink` |
| Operación en curso | etiqueta de la operación + «…» | `busy`, latiendo | `accent-soft` + `accent-ink` |
| Error | «Falló», «Sin respuesta» | `danger` | `danger-soft` + `danger-ink` |
| Detenido | «Detenido» | `neutral` | `surface-sunken` + `muted` |
| Docker no disponible | «Docker no disponible» | `neutral` | `surface-sunken` + `muted` |

Una operación en curso tiene prioridad sobre el estado. Un proyecto con servicios que el usuario detuvo a mano sigue «En ejecución», y una nota `muted` junto al estado dice cuántos: «1 detenido por ti». Un contenedor que falla y Docker vuelve a iniciar una y otra vez deja su proyecto o complemento en «Parcial», y la misma nota lo dice: «1 se reinicia en bucle» en un proyecto, «Se reinicia en bucle» en un complemento, que solo tiene uno. Con las dos, primero esa: «1 se reinicia en bucle · 1 detenido por ti». Éxito y error se distinguen por su palabra y su icono (`check-circle` frente a `x-circle`), no por el tono.

### Colores de marca (monogramas)

Los colores de framework y de [complemento](../glosario.md#complemento) (`ProjectDetector`, `AddonType`) no son tokens: son de cada marca y no se cambian. El monograma los usa así:

- Color plano, sin el degradado actual.
- Texto blanco si llega a 4,5:1.
- Si no llega y el color es claro (luminosidad oklch de 0,65 o más), texto `ink` del tema claro. Pasa hoy con un color, JavaScript `#d4b106`.
- Si no, el fondo se oscurece en oklch, con el mismo tono, lo justo para que el blanco llegue. Pasa hoy con 4 colores: PHP `#777bb4`, Laravel `#ff2d20` → `#ec0501`, [Vite](../glosario.md#vite) `#646cff` y MariaDB `#c0765a`.
- El nombre del framework acompaña siempre al monograma o va en su nombre accesible.

### Bloques de código

Los bloques de código y los logs usan `surface-sunken` con borde `subtle`, y siguen la apariencia: el resaltado ([Phiki](../glosario.md#phiki), local y sin servicios externos, y `LogHighlighter` para los logs) pinta con tokens, sin colores propios.

| Qué | Token |
|---|---|
| Texto | `ink` |
| Cadenas, valores del `.env` | `success-ink` |
| Claves de YAML, directivas del Caddyfile, comandos | `accent-ink` |
| Números, booleanos, `null`, opciones de shell | `warning-ink` |
| Variables, anclas de YAML | `info-ink` |
| Comentarios, puntuación, números de línea | `muted` |
| Logs: error, aviso, info | `danger-ink`, `warning-ink`, `accent-ink`, en negrita |
| Logs: paso terminado («Started»), detenido, contenedor, hora | `success-ink` en negrita, `warning-ink`, `info-ink`, `muted` |

## Tipografía

No se cargan fuentes: se usa la del sistema.

| Familia | Pila |
|---|---|
| `sans` | `-apple-system, BlinkMacSystemFont, "SF Pro Text", ui-sans-serif, system-ui, sans-serif` |
| `mono` | `ui-monospace, "SF Mono", SFMono-Regular, Menlo, monospace` |

| Estilo | Familia | Tamaño / interlineado | Peso | Uso |
|---|---|---|---|---|
| `display` | `sans` | 24px / 32px | 600, espaciado -0.01em | Título de página (h1), uno por vista. |
| `title` | `sans` | 16px / 24px | 600 | Título de tarjeta, de modal y de panel lateral. |
| `heading` | `sans` | 14px / 20px | 500 | Título de fila, etiqueta de campo, encabezado de tabla. |
| `body` | `sans` | 14px / 20px | 400 | Texto por defecto de la ventana principal. |
| `small` | `sans` | 13px / 18px | 400 | Descripciones bajo un título y todo el panel de la barra de menús (densidad compacta). |
| `caption` | `sans` | 12px / 16px | 400 | Metadatos, badges, ayudas de campo y pies de tabla. |
| `micro` | `sans` | 11px / 14px | 600 | Iniciales de los monogramas, etiquetas en mayúsculas de los bloques de código y títulos de sección del panel de la barra de menús. Nunca para frases. |
| `code` | `mono` | 12px / 20px | 400 | Bloques de código y logs. |
| `code-inline` | `mono` | 13px / 20px | 400 | Rutas, puertos, [slugs](../glosario.md#slug) y comandos dentro de una frase o una tabla. |

Las cifras que cambian (puertos, contadores, tiempos) usan `tabular-nums`.

## Espaciado

Escala de 4 px. Las vistas usan solo estos pasos; en Tailwind, el paso `space-N` es la utilidad con N (`p-4`, `gap-1.5`).

| Token | Valor | Uso |
|---|---|---|
| `space-0.5` | 2px | Separación mínima entre un título y su descripción. |
| `space-1` | 4px | Entre un icono y su texto en controles compactos; separación entre filas del menú. |
| `space-1.5` | 6px | Separación entre un punto de estado y su texto. |
| `space-2` | 8px | Entre controles de un grupo; relleno de la barra de menús. |
| `space-2.5` | 10px | Relleno horizontal de las filas del menú. |
| `space-3` | 12px | Entre el contenido de una fila; entre filas de comprobación. |
| `space-4` | 16px | Relleno de bloques de código y de avisos; entre campos de un formulario. |
| `space-5` | 20px | Relleno de las tarjetas compactas. |
| `space-6` | 24px | Relleno de tarjetas y modales; entre tarjetas. |
| `space-8` | 32px | Relleno de la vista principal en pantallas anchas; entre secciones; lleva el botón flotante de la barra lateral cerrada al borde de la ventana. |
| `space-10` | 40px | Sin uso fijo. |
| `space-12` | 48px | Separación de los estados vacíos. |
| `space-20` | 80px | Hueco al pie del asistente, sobre su barra de acciones fija. |

### Densidades

| Densidad | Dónde | Cómo |
|---|---|---|
| Normal | Ventana principal | Controles `control-md` en formularios y `control-sm` en acciones de tarjetas y filas; tarjetas con `space-6` de relleno y `space-6` entre ellas. |
| Compacta | Solo el panel de la barra de menús | Filas de `menu-row` con texto `small`, relleno `space-2.5`, radio `radius-menu`, y resaltado `accent` con texto `on-accent`, como un menú de macOS. |

## Tamaños

| Token | Valor | Uso |
|---|---|---|
| `control-xs` | 24px | Alto de botones xs (copiar en un bloque de código). |
| `control-sm` | 32px | Alto de botones y campos sm: acciones de tarjeta y de fila. |
| `control-md` | 40px | Alto de botones y campos por defecto: formularios y acción principal. |
| `icon-micro` | 16px | Iconos dentro de botones, filas y badges. |
| `icon-sm` | 20px | Iconos de las filas de comprobación y de los avisos. |
| `icon-md` | 24px | Iconos sueltos y de los estados vacíos. |
| `dot-sm` | 6px | Punto de estado dentro de un badge. |
| `dot-md` | 8px | Punto de estado en listas y tablas. |
| `dot-lg` | 10px | Punto de estado del [router](../glosario.md#router) en la barra lateral. |
| `monogram-sm` | 28px | Monograma de complemento en listas compactas. |
| `monogram-md` | 36px | Monograma en listas y en la previsualización del alta. |
| `monogram-lg` | 48px | Monograma en la cabecera del detalle. |
| `menu-row` | 24px | Alto de una fila del panel de la barra de menús. Es el mínimo de WCAG 2.2 para un objetivo pulsable. |
| `menu-width` | 300px | Ancho del panel de la barra de menús; su alto sigue al contenido entre 120 y 640 px. |
| `panel-sm` | 448px | Ancho de los modales de confirmación desde md. |
| `panel-md` | 576px | Ancho de los paneles laterales (alta de [proyecto](../glosario.md#proyecto), complemento) desde md. |
| `window-min-width` | 960px | Ancho mínimo de la ventana principal; abre a 1240 px. |
| `window-min-height` | 640px | Alto mínimo de la ventana principal; abre a 800 px. |
| `sidebar-width` | 240px | Ancho de la barra lateral desplegada. |
| `sidebar-collapsed-width` | 56px | Ancho de la barra lateral plegada (solo iconos). |
| `content-max-width` | 1152px | Ancho máximo del contenido de una vista, centrado. |
| `tooltip-max-width` | 280px | Ancho máximo de un tooltip. |

`window-min-width` y `window-min-height` los aplica `MainWindow` ([NativePHP](../glosario.md#nativephp)), no el CSS; están aquí para diseñar al mínimo.

## Proporciones

| Token | Valor | Uso |
|---|---|---|
| `aspect-thumbnail` | 16 / 10 | Miniaturas de los sitios: la captura mide 1280×800. |

## Radios

| Token | Valor | Uso |
|---|---|---|
| `radius-sm` | 4px | Botones de acción dentro de una fila del menú; badges compactos. |
| `radius-menu` | 5px | Filas resaltadas del panel de la barra de menús, como un menú de macOS. |
| `radius-md` | 6px | Monograma pequeño; controles pequeños (botón xs). |
| `radius-lg` | 8px | Controles (botones, campos), monograma mediano, bloques de código y miniaturas. |
| `radius-xl` | 12px | Tarjetas, modales, paneles laterales y monograma grande. |
| `radius-full` | 9999px | Puntos de estado, badges e interruptores. |

## Bordes

Siempre de 1 px: `subtle` para separar y `strong` para los controles que se reconocen por su borde. El foco es un anillo de 2 px en `focus` con 2 px de separación.

## Sombras

| Token | Claro | Oscuro | Uso |
|---|---|---|---|
| `shadow-xs` | `0 1px 2px 0 rgb(0 0 0 / 0.05)` | `0 1px 2px 0 rgb(0 0 0 / 0.3)` | Tarjetas sueltas, monogramas y la cabecera fija al despegarse. |
| `shadow-md` | `0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1)` | `0 4px 6px -1px rgb(0 0 0 / 0.4), 0 2px 4px -2px rgb(0 0 0 / 0.4)` | Menús desplegables, tooltips y toasts. |
| `shadow-lg` | `0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1)` | `0 10px 15px -3px rgb(0 0 0 / 0.5), 0 4px 6px -4px rgb(0 0 0 / 0.5)` | Modales y paneles laterales. |

En oscuro la elevación se ve sobre todo por la superficie (`surface-raised` más clara que `surface`); la sombra acompaña.

## Movimiento

| Token | Valor | Uso |
|---|---|---|
| `duration-fast` | `120ms` | Hover, pulsado y cambios de color. |
| `duration-base` | `200ms` | Abrir y cerrar menús, tooltips y toasts. |
| `duration-slow` | `300ms` | Modales y paneles laterales. |
| `ease-standard` | `cubic-bezier(0.2, 0, 0, 1)` | Entradas y cambios de tamaño. |
| `ease-exit` | `cubic-bezier(0.4, 0, 1, 1)` | Salidas: lo que se cierra acelera al irse. |

- Solo se animan solas dos cosas: el latido del punto `busy` mientras hay una operación en curso, y la onda del punto del router, que se emite tres veces (1 s cada una) cuando el router pasa a activo y después se detiene. Nada decorativo se mueve más de 5 s (WCAG 2.2.2).
- Con `prefers-reduced-motion: reduce`, las transiciones pasan a 0 ms salvo los fundidos de opacidad, y el latido y la onda se detienen: el punto queda fijo.

## Capas

| Token | Valor | Uso |
|---|---|---|
| `z-sticky` | 10 | Cabeceras fijas dentro de un panel. |
| `z-header` | 20 | Cabecera fija de la vista. |
| `z-sidebar` | 30 | Barra lateral y su botón flotante: por encima de la cabecera fija de la vista y, por debajo de lg, desplegada sobre el contenido. |
| `z-popover` | 60 | Menús desplegables y tooltips, también dentro de un modal. |

## Opacidad

| Token | Valor | Uso |
|---|---|---|
| `opacity-disabled` | 0.5 | Controles deshabilitados. |

## Iconografía

- Heroicons en SVG en línea: `micro` (16 px, sólido) en botones, filas y badges; `mini` (20 px) y `outline` (24 px) sueltos. El icono toma el color del texto que acompaña.
- Un icono solo, sin texto, lleva nombre accesible y tooltip.
- Sin emojis.

## Logotipo

Una ballena hecha de piezas en varios azules, en 3D. Los originales y el script que genera todos los iconos están en [docs/diseno/logotipo/](logotipo/); también en el artifact del Design System (`assets/Logos/`).

| Versión | Archivo | Cuándo |
|---|---|---|
| Ballena | [logotipo/ballena.png](logotipo/ballena.png) | El original, sobre transparente: materiales y origen de los demás. |
| Ballena y nombre | [logotipo/ballena-y-nombre.png](logotipo/ballena-y-nombre.png) | Materiales con fondo claro: la ballena sobre «Dockyard». |
| Icono de la app | [public/icon.png](../../public/icon.png) e `icon.icns` | Dock, Finder y el DMG. La ballena sobre un cuadrado redondeado de macOS blanco hueso (`#f4f5f8`, con un degradado suave), en la retícula de Apple: 824 px de 1024. |
| Ballena pequeña | [resources/images/logo-small.png](../../resources/images/logo-small.png) | Junto al nombre en la barra lateral, a 28 px de ancho, también plegada. |
| Favicon | [public/favicon.ico](../../public/favicon.ico) | Pestañas del navegador, de 16 a 256 px. |
| Silueta | [resources/images/menuBarIconTemplate.png](../../resources/images/menuBarIconTemplate.png) y `@2x` | Barra de menús de macOS (imagen *template*): la ballena en negro con el ojo calado, 26 × 18 pt. |

- La ballena no se recolorea, gira, recorta ni se le añaden sombras propias. Sus colores son fijos y se ven igual sobre `canvas` claro y oscuro. Solo la silueta toma el color que le da macOS.
- Fuera del icono de la app, la ballena va sola, sin cuadrado.
- Junto al nombre: la ballena a la izquierda y «Dockyard» en `heading`, separados por `space-1`. En la barra lateral, la ballena queda centrada sobre los iconos de la navegación y el nombre empieza donde su texto.
- Para cambiar un icono se cambia el original y se vuelve a ejecutar el script: `swift docs/diseno/logotipo/iconos.swift docs/diseno/logotipo/ballena.png <carpeta>`; el `icon.icns` sale de su `icon.iconset` con `iconutil -c icns`.
