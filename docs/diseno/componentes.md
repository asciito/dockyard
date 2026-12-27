# Componentes

El catálogo de componentes `<dock:…>` del [Design System](../glosario.md#design-system): para qué sirve cada uno, sus variantes, tamaños y estados, su API en Blade y lo que exige de accesibilidad. La fuente de verdad es el artifact del Design System **Dockyard** en Claude ([enlace](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd)), donde cada componente tiene su tarjeta con una vista previa en claro y en oscuro.

Este archivo describe la API real: si el código y este archivo no coinciden, es un error de uno de los dos. Los colores, tamaños y radios que se nombran son los [tokens](../glosario.md#token-de-diseno) de [fundamentos.md](fundamentos.md).

Cómo se combinan los componentes en pantallas completas (formularios, confirmaciones, estados vacíos, [operaciones](../glosario.md#operacion)…) está en [patrones.md](patrones.md).

**Dónde viven.** Los componentes anónimos están en `resources/views/dock` y los de clase en `App\View\Components\Dock`; los registra `DockServiceProvider`. Su comportamiento en el navegador (Alpine) está en `resources/js/dock`, un archivo por componente, y sus animaciones y los estilos que Tailwind no trae (el anillo de foco `focus-ring`, los números de línea del código) en `resources/css/dock.css`. Los colores de cada tono y la altura de cada tamaño de control se deciden en un solo sitio: `Tone` y `ControlSize`. En local, la ruta `/gallery` muestra todos los componentes en sus estados: es la página que recorren los tests de accesibilidad en navegador (`tests/Browser`), en claro y en oscuro.

## Reglas comunes

Valen para todos los componentes; cada ficha solo dice lo que cambia.

**Nombres.** Los componentes se escriben como etiquetas del espacio de nombres `dock`: `<dock:button>`, y sus partes con punto, `<dock:card.header>`. Las props con nombre compuesto van en kebab-case (`icon-trailing`). Por dentro son componentes de Blade normales: un precompilador traduce `<dock:card.header>` a `<x-dock::card.header>`, así que funcionan los slots (`<x-slot:actions>`), `$attributes` y `wire:*` como en cualquier componente. Las props booleanas se escriben solas (`<dock:button square>`) o enlazadas (`:sticky="$fija"`).

**Valores no válidos.** Una prop con un valor que no está en su tabla (`variant="dangerous"`) o una prop obligatoria que falta o llega como `null` lanzan `InvalidArgumentException` al renderizar el componente, con un mensaje que lista los valores válidos o nombra la prop que falta («A fieldset needs [legend]»). Lo mismo las piezas fuera de su contenedor (un `radio` fuera de `radio.group`, un `tab` fuera de `tab.group`). Así un error de uso rompe el test de la página que lo usa en lugar de pintar algo a medias.

**Tamaños.** Los controles tienen tres alturas: `xs` (`control-xs`, 24 px), `sm` (`control-sm`, 32 px) y `md` (`control-md`, 40 px, por defecto). En la ventana principal, `md` va en formularios y en la acción principal; `sm`, en acciones de tarjetas, filas y cabeceras. `xs` solo existe en el botón.

**Atributos.** `class` y `style` van al elemento raíz. Los demás atributos (`wire:model`, `wire:click`, `name`, `type`, `x-*`…) van al control nativo (el `<input>`, el `<button>`). Cada ficha dice cuál es ese control cuando la raíz es un envoltorio (`table`, `breadcrumbs.item`, `sidebar.item`, `menubar.row`). Un valor que va dentro de una expresión JS (`wire:click`, `x-on:click`…) se escribe con `{{ Js::from($valor) }}` en un componente `<dock:…>` y con `@js($valor)` en un elemento HTML: Blade no compila directivas dentro de las etiquetas de componente, y `{{ }}` escapa HTML pero no JS. `class` sirve solo para colocar el componente: márgenes, ancho, posición en una rejilla o en un flex, `hidden`. Nunca para cambiar color, tipografía, relleno o radio: si hace falta otra apariencia, es una variante nueva y se define aquí primero.

**Estados de interacción.** Todos los controles los resuelven igual:

| Estado | Cómo se ve |
|---|---|
| Hover | Fondo `hover` (o el `*-hover` de su relleno), en `duration-fast`. |
| Foco de teclado | Anillo de 2 px en `focus` con 2 px de separación (`focus-visible`). Nunca se quita sin poner otro. |
| Pulsado | Igual que hover. |
| Deshabilitado | `opacity-disabled` y cursor por defecto. Usa el atributo `disabled` nativo: deja de recibir foco y de responder. |
| Cargando | Ver «Botón». Solo los botones tienen estado cargando; un formulario lo muestra en su botón de enviar. |
| Inválido | Borde `danger` y mensaje de error asociado (ver «Campo»). |

**Medidas propias de un componente.** Lo que solo existe dentro de un componente (la pista del interruptor, el ancho de una columna de claves) se fija en su ficha, siempre en la escala de 4 px. Las vistas no lo repiten: usan el componente.

**Iconos dentro de componentes.** Se pasan por nombre de Heroicon (`icon="play"`) y se pintan en `micro` (16 px) con el color del texto. Son decorativos: el texto del componente ya dice lo mismo.

**Accesibilidad.** Cada ficha dice el patrón que sigue. En todos: elementos nativos antes que ARIA, nombre accesible en todo lo que se puede pulsar, el estado nunca solo por el color, y respeto a «reducir movimiento». Los detalles y cómo se prueba van en [accesibilidad.md](accesibilidad.md).

## Índice

| Grupo | Componentes |
|---|---|
| [Texto](#texto) | `heading`, `text`, `link`, `separator` |
| [Iconos](#iconos) | `icon` |
| [Acciones](#acciones) | `button`, `button.group`, `lifecycle-buttons` |
| [Formularios](#formularios) | `field`, `label`, `description`, `error`, `fieldset`, `input`, `input.group`, `textarea`, `select`, `switch`, `checkbox`, `radio.group`, `radio` |
| [Contenedores](#contenedores) | `card`, `clickable-card`, `callout`, `badge`, `skeleton`, `detail-list`, `detail-row`, `copy-field`, `empty-state` |
| [Estado y dominio](#estado-y-dominio) | `status`, `state-dot`, `check-row`, `operation-failure`, `docker-callout`, `monogram`, `code`, `live-log` |
| [Datos](#datos) | `table` |
| [Navegación](#navegación) | `tab.group`, `tabs`, `tab`, `tab.panel`, `breadcrumbs`, `stepper`, `sidebar` |
| [Superposiciones](#superposiciones) | `modal`, `confirm-modal`, `tooltip`, `toast` |
| [Estructura](#estructura) | `app-shell`, `page-header`, `menubar-shell`, `menubar.row` |

Las partes (`card.header`, `input.group.prefix`, `sidebar.item`, `menubar.section`…) se documentan en la ficha de su componente.

---

## Texto

### `heading`

Títulos. Separa el **nivel** (la estructura del documento) del **tamaño** (cómo se ve).

| Prop | Valores | Por defecto |
|---|---|---|
| `level` | `1` a `4` | `2` |
| `size` | `display`, `title`, `heading` | `display` si `level` es 1; `title` si es 2; `heading` si es 3 o 4 |

Color `ink`. Una vista tiene un solo `level="1"`, en su `page-header`.

```blade
<dock:heading level="1">Proyectos</dock:heading>
<dock:heading level="3" size="heading">Contenedores</dock:heading>
```

**Accesibilidad:** `<h1>`…`<h4>` reales; los niveles no se saltan dentro de una vista.

### `text`

Párrafos y texto suelto.

| Prop | Valores | Por defecto |
|---|---|---|
| `size` | `body`, `small`, `caption` | `body` |
| `tone` | `muted`, `ink`, `danger`, `success`, `warning` | `muted` |
| `mono` | booleano: estilo `code-inline` para rutas, puertos, [slugs](../glosario.md#slug) y comandos | `false` |
| `as` | `p`, `span`, `div` | `p` |

Los tonos de estado usan su `*-ink`, nunca la marca. Con `mono`, el tamaño es siempre el de `code-inline` y `size` no cuenta.

```blade
<dock:text>Se crea con credenciales propias.</dock:text>
<dock:text size="small" mono>~/Code/shop</dock:text>
```

### `link`

Enlaces dentro de un texto o sueltos.

| Prop | Valores | Por defecto |
|---|---|---|
| `variant` | `default` (`accent-ink`, siempre subrayado; el subrayado engrosa al pasar el puntero), `subtle` (`muted`, pasa a `ink` al pasar el puntero), `inherit` (el color del texto que lo rodea, para un nombre que es enlace: el título de una tarjeta) | `default` |
| `href` | URL; sin `href` se renderiza un `<button type="button">` (para `wire:click`) | — |
| `external` | booleano: añade el icono `arrow-top-right-on-square` y el texto oculto «(se abre fuera de Dockyard)» | `false` |

```blade
<dock:link wire:click="openSite({{ Js::from($project->slug) }})" variant="subtle" external>{{ $url }}</dock:link>
```

**Accesibilidad:** `<a>` si navega, `<button>` si ejecuta una acción. Se distingue del texto por algo más que el color: subrayado en `default`, o porque está solo y tiene forma de enlace en `subtle`. `inherit` solo va en un título, donde el nombre ya se lee como el destino de la tarjeta.

### `separator`

Línea de 1 px en `subtle`.

| Prop | Valores | Por defecto |
|---|---|---|
| `orientation` | `horizontal`, `vertical` | `horizontal` |
| `label` | texto centrado sobre la línea (opcional) | — |

**Accesibilidad:** `<hr>` cuando separa secciones; `aria-hidden` cuando es solo decoración entre elementos de una fila.

---

## Iconos

### `icon`

Heroicons en SVG en línea, desde un conjunto local con solo los iconos que se usan (sin red ni paquete de terceros en tiempo de ejecución).

| Prop | Valores | Por defecto |
|---|---|---|
| `name` | nombre de Heroicon (`play`, `check-circle`…) o `loading` | — |
| `variant` | `micro` (16 px, sólido), `mini` (20 px, sólido), `outline` (24 px, trazo) | `micro` |
| `label` | nombre accesible, si el icono significa algo por sí solo | — |

El color es el del texto (`currentColor`). Tamaños: `icon-micro`, `icon-sm` e `icon-md`. `loading` es un círculo que gira; con «reducir movimiento» queda quieto, y siempre va con un texto que dice qué se está haciendo.

Los SVG están en `resources/icons/heroicons/{micro,mini,outline}` (y `loading` en `resources/icons/loading.svg`). Un icono que no está ahí lanza un error: para usar uno nuevo se copia su SVG de Heroicons a la carpeta de su variante. El `<svg>` lleva `data-icon` con su nombre.

```blade
<dock:icon name="lock-closed" />
<dock:icon name="exclamation-triangle" variant="mini" label="Aviso" />
```

**Accesibilidad:** sin `label`, `aria-hidden="true"`. Con `label`, `role="img"` y `aria-label`. Un icono que es lo único dentro de un botón no lleva `label`: el nombre va en el botón.

---

## Acciones

### `button`

Toda acción que se pulsa.

| Prop | Valores | Por defecto |
|---|---|---|
| `variant` | `primary`, `secondary`, `ghost`, `danger`, `danger-ghost`, `menu` | `secondary` |
| `size` | `xs`, `sm`, `md` | `md` |
| `icon` | Heroicon antes del texto | — |
| `icon-trailing` | Heroicon después del texto | — |
| `square` | booleano: solo icono, ancho igual al alto; exige `label` | `false` |
| `label` | nombre accesible y tooltip de un botón `square` | — |
| `href` | renderiza un `<a>` con aspecto de botón | — |
| `type` | `button`, `submit` | `button` |
| `loading` | `auto` (con `wire:click` o como `submit` de un `wire:submit`), `true`, `false` | `auto` |

| Variante | Relleno | Texto | Cuándo |
|---|---|---|---|
| `primary` | `accent` → `accent-hover` | `on-accent` | La acción principal de la vista o del modal. Una sola por vista. |
| `secondary` | `surface` con borde `subtle` y `shadow-xs` | `ink` | Las demás acciones. |
| `ghost` | sin relleno → `hover` | `ink` | Acciones de poco peso: cancelar, acciones de fila, barras de herramientas. |
| `danger` | `danger` → `danger-hover` | `on-danger` | Confirmar una acción destructiva (en `confirm-modal`). |
| `danger-ghost` | sin relleno → `danger-soft` | `danger-ink` | Abrir una acción destructiva desde una lista o tarjeta («Eliminar»). |
| `menu` | sin relleno → `on-accent` al 20 % | `muted`; en una fila resaltada, `on-accent` | Solo acciones de fila del panel de la barra de menús (`menubar.row`). Exige `square` (y por tanto `label`); el tamaño es siempre `xs` (24 px) y el radio `radius-sm`, sea cual sea `size`. Son `menuitem` del menú (`tabindex="-1"`: el menú mueve el foco) y su anillo de foco es `on-accent`. |

| Tamaño | Alto | Texto | Radio | Relleno horizontal |
|---|---|---|---|---|
| `xs` | `control-xs` | `caption` | `radius-md` | `space-2` |
| `sm` | `control-sm` | `small` (peso 500) | `radius-lg` | `space-3` |
| `md` | `control-md` | `body` (peso 500) | `radius-lg` | `space-4` |

**Cargando:** el botón queda deshabilitado, conserva su ancho y lleva `aria-busy="true"`, pero no baja su opacidad: el texto y el spinner dicen lo que pasa y tienen que leerse con el contraste normal. Si tiene icono, el icono se sustituye por `loading` y el texto sigue visible. Si no tiene icono, el spinner se centra sobre el texto, que se vuelve transparente (`opacity-0`, no `invisible`: así el texto sigue siendo el nombre accesible del botón). Cuándo:

| `loading` | Se muestra cargando |
|---|---|
| `auto` con `wire:click` | Mientras corre la petición de esa acción: el botón recibe `wire:loading.attr="disabled"` y `wire:target` con la expresión de su `wire:click`. Un `wire:target` escrito en la vista gana. |
| `auto` con `type="submit"` | Mientras corre el `wire:submit` de su formulario ([Livewire](../glosario.md#livewire) ya deshabilita el botón). |
| `auto` sin ninguno de los dos | Nunca. |
| `true` | Siempre: la vista dice que está cargando (deshabilitado y `aria-busy`). |
| `false` | Nunca. |

Un botón con `href` nunca muestra el estado cargando. `resources/js/dock/button.js` copia el estado de Livewire a `aria-busy`.

Un botón `square` muestra su `label` en un tooltip (es su único texto, así que hace falta también a la vista); ese tooltip está oculto a los lectores, que ya leen el `aria-label`.

```blade
<dock:button variant="primary" icon="play" wire:click="start">Iniciar</dock:button>
<dock:button size="sm" variant="ghost" square icon="arrow-path" label="Reiniciar" wire:click="restart" />
<dock:button variant="danger-ghost" size="sm" icon="trash" wire:click="confirmRemove({{ Js::from($id) }})">Eliminar</dock:button>
```

**Accesibilidad:** `<button>` nativo (o `<a>` con `href`). Un botón `square` lleva `aria-label` y tooltip con el mismo texto. El área mínima es de 24×24 px (`xs`). Deshabilitado con `disabled` nativo; si hay que explicar por qué, el motivo va en texto cerca, no solo en un tooltip.

### `button.group`

Botones relacionados pegados entre sí (Reiniciar | Detener). Solo con variante `secondary`, todos del mismo tamaño. Comparten borde: radios solo en los extremos.

```blade
<dock:button.group label="Ciclo de vida">
    <dock:button icon="arrow-path" wire:click="restart">Reiniciar</dock:button>
    <dock:button icon="stop" wire:click="stop">Detener</dock:button>
</dock:button.group>
```

**Accesibilidad:** `role="group"` con `aria-label` (prop `label`, obligatoria). Cada botón sigue en el orden de tabulación; el que tiene el foco pasa delante para que su anillo no quede tapado por el vecino.

### `lifecycle-buttons`

Iniciar, o reiniciar y detener, un proyecto, uno de sus servicios o un complemento. Une las acciones del ciclo de vida de la cabecera del detalle, del panel de un complemento, de las tarjetas y de las filas de la tabla de contenedores.

| Prop | Valores | Por defecto |
|---|---|---|
| `state` | el estado del proyecto o complemento: `running`, `partial`, `stopped`, `unknown` | — |
| `size` | `sm`, `md` | `md` |
| `compact` | booleano: botones de icono, para las tarjetas y las filas de una tabla | `false` |
| `name` | el nombre del proyecto, servicio o complemento; obligatorio con `compact` | — |
| `target` | el argumento de las acciones (el slug o la clave), cuando el componente Livewire lleva varios | — |
| `disabled` | booleano, con `compact`: los botones se quedan en su sitio, deshabilitados | `false` |
| `running` | la acción en curso, con `compact`: `start`, `restart`, `stop`. Su botón se muestra [cargando](#button) y no cambia hasta que termina | — |

Detenido, «Iniciar» (`primary`, icono `play`). En cualquier otro estado, `button.group` «Ciclo de vida» con «Reiniciar» (`arrow-path`) y «Detener» (`stop`). Con `compact`, botones `ghost` `sm` cuadrados con el nombre de lo que hacen («Iniciar shop», «Reiniciar shop», «Detener shop»). Llaman a `start`, `restart` y `stop` del componente Livewire, con `target` como argumento si lo hay.

Si se ofrecen o no (Docker responde y no hay una operación en curso, [operación en curso](patrones.md#operación-en-curso), punto 2) lo decide la página: cuando no, no se pinta. En las filas de una tabla, durante una operación se quedan con `disabled`, para que la tabla no se vacíe ni cambie de ancho, y `running` marca el botón de la que está en curso.

```blade
<dock:lifecycle-buttons :state="$state" />
<dock:lifecycle-buttons :state="$state" size="sm" />
<dock:lifecycle-buttons :state="$card['state']" compact :name="$project->name" :target="$project->slug" />
<dock:lifecycle-buttons :state="$container['dot']" compact :name="$service" :target="$service" :disabled="$working" running="restart" />
```

**Accesibilidad:** la de `button` y `button.group`. Los botones de icono llevan el nombre del proyecto en su nombre accesible, porque en una lista de tarjetas «Iniciar» solo no dice cuál.

---

## Formularios

Todos los controles de formulario comparten: alto `control-md` (o `control-sm` con `size="sm"`), fondo `surface`, borde `strong`, radio `radius-lg`, texto `body` en `ink`, marcador de posición en `muted`. De solo lectura: fondo `surface-sunken` y borde `subtle`. Inválido: borde `danger`.

### `field`, `label`, `description`, `error`

`field` es la unidad de un formulario: etiqueta, control, descripción y error, ya conectados entre sí. Las partes sueltas existen para los casos que `field` no cubre.

| Prop de `field` | Valores | Por defecto |
|---|---|---|
| `label` | texto de la etiqueta (`heading`); obligatoria | — |
| `description` | ayuda bajo la etiqueta (`small`, `muted`) | — |
| `badge` | marca junto a la etiqueta: «Opcional» | — |
| `name` | clave del error en `$errors`; si hay error, lo muestra y marca el control | el `wire:model` del control (con sus modificadores), o su `name` |
| `layout` | `stacked` (etiqueta arriba), `inline` (control a la izquierda de la etiqueta: casillas e interruptores) | `stacked` |

El error se pinta en `caption`, `danger-ink`, con el icono `x-circle` delante: bajo el control en `stacked` y bajo la descripción en `inline`. Separación: `space-0.5` entre etiqueta y descripción, `space-1.5` entre ellas y el control, y entre el control y el error; `space-4` entre campos (lo pone la vista). En `inline`, el control va en una caja de 20 px de alto para alinearse con la primera línea de la etiqueta. En `stacked`, la etiqueta con su descripción y el control con su error son dos filas de una *subgrid*: en una rejilla de campos, los controles de una misma fila quedan a la misma altura aunque una descripción ocupe más líneas que otra.

El `id` del control sale de su `wire:model` (`dock-<propiedad>`), de su `x-model` o de su `name`, para que no cambie entre renders de Livewire; dentro de un componente de Livewire lleva también el id del componente (`dock-<componente>-<propiedad>`), para que dos componentes de una página que enlazan la misma propiedad no repitan ids, y las casillas que comparten enlace (las de una lista) añaden un hash de su `value` (`dock-<componente>-<propiedad>-<hash>`). Si no tiene enlace es aleatorio, y la vista siempre puede poner el suyo. Los de la descripción y el error son `<id>-description` e `<id>-error`.

Las partes sueltas, para cuando no hay `field`:

| Parte | Props | Qué es |
|---|---|---|
| `label` | `badge`; `for` como atributo | `<label>` en `heading` |
| `description` | — (necesita un `id` para `aria-describedby`) | `<p>` en `small`, `muted` |
| `error` | `message` | El mensaje con su icono; sin error no pinta nada |

```blade
<dock:field label="Nombre" description="Se usa como subdominio." badge="Opcional">
    <dock:input wire:model="name" />
</dock:field>
```

**Accesibilidad:** `field` genera un `id` y conecta `<label for>`, `aria-describedby` (descripción y error) y `aria-invalid="true"` si hay error. El error lleva `id` propio para que el lector lo lea al llegar al campo. Tras enviar con errores, el foco va al primer campo inválido ([patrones](patrones.md#formularios-y-validación)).

### `fieldset`

Agrupa campos relacionados bajo un título (prop `legend`, obligatoria, en `heading`), con `space-4` entre ellos. `radio.group` es su propio `<fieldset>`.

```blade
<dock:fieldset legend="Puertos">…</dock:fieldset>
```

**Accesibilidad:** `<fieldset>` y `<legend>` nativos.

### `input` e `input.group`

Campo de texto de una línea.

| Prop | Valores | Por defecto |
|---|---|---|
| `type` | `text`, `number`, `password`, `url`, `search` | `text` |
| `size` | `sm`, `md` | `md` |
| `icon` | Heroicon dentro del campo, a la izquierda | — |
| `mono` | booleano: texto en `code-inline` (rutas, slugs, puertos) | `false` |
| `readonly` | booleano nativo: fondo `surface-sunken` | `false` |

`input.group` une un campo (`input` o `select`) con prefijos o sufijos de texto fijo (`input.group.prefix`, `input.group.suffix`: `https://`, `.localhost`, `:`) o con un botón. No tiene props: el borde, el anillo de foco y el borde de error son del grupo, que toma el alto del `size` de su campo. Los prefijos y sufijos van en `surface-sunken`, texto `muted`, separados del campo por un borde `strong`. Un `dock:button` dentro del grupo pierde su borde y su sombra salvo la línea que lo separa del campo, y el último toma la esquina redondeada del grupo.

```blade
<dock:input.group>
    <dock:input.group.prefix>https://</dock:input.group.prefix>
    <dock:input wire:model="name" mono />
    <dock:input.group.suffix>.localhost</dock:input.group.suffix>
</dock:input.group>
```

**Valores secretos.** Una contraseña que se puede mostrar es un grupo con el campo `password` y un botón `ghost` cuadrado con el icono `eye`, el nombre «Mostrar <campo>» y `aria-pressed`:

```blade
<dock:input.group x-data="{ shown: false }">
    <dock:input wire:model="password" type="password" x-bind:type="shown ? 'text' : 'password'" mono />
    <dock:button square variant="ghost" icon="eye" label="Mostrar contraseña"
        aria-pressed="false" x-bind:aria-pressed="shown" x-on:click="shown = !shown" />
</dock:input.group>
```

**Accesibilidad:** `<input>` nativo. El prefijo y el sufijo forman parte de la descripción (`aria-describedby`), para que el lector diga «https:// … .localhost»: el grupo escribe al final un resumen oculto con todos (`<id>-affixes`) y el campo apunta a él, porque el sufijo se pinta después del campo.

### `textarea`

Texto de varias líneas. Props `rows` (por defecto 4) y `mono`; `readonly` es el atributo nativo, como en `input`. Un solo tamaño (sin `size`). Solo crece en vertical (`resize-y`). El valor inicial, si no hay `wire:model`, va en el slot.

**Accesibilidad:** `<textarea>` nativo.

### `select`

Lista desplegable con el `<select>` nativo del sistema, con el icono `chevron-up-down` a la derecha. Prop `placeholder` (primera opción vacía y deshabilitada, en `muted` mientras está elegida). Las opciones son `<option>` nativas en el slot. Puede ir dentro de un `input.group`.

```blade
<dock:select wire:model.live="service" placeholder="Elige un servicio">
    @foreach ($services as $service)
        <option value="{{ $service }}">{{ $service }}</option>
    @endforeach
</dock:select>
```

**Accesibilidad:** el `<select>` nativo ya cumple: teclado, lector y el menú del sistema.

### `switch`

Encendido o apagado, con efecto inmediato (un ajuste que se guarda al cambiarlo). Para algo que se confirma después con un botón se usa `checkbox`.

| Parte | Apagado | Encendido |
|---|---|---|
| Pista (36×20 px, `radius-full`) | `surface-sunken` con borde `strong` | `accent` |
| Botón (16 px) | `surface-raised` con `shadow-xs` | `on-accent` |

El botón se desliza en `duration-fast` con `ease-standard`; con «reducir movimiento», salta.

```blade
<dock:field label="Detener todo al salir" layout="inline">
    <dock:switch wire:model.live="teardownOnQuit" />
</dock:field>
```

**Accesibilidad:** `<input type="checkbox" role="switch">`: el lector dice «activado» o «desactivado», y Espacio lo cambia. La etiqueta viene de `field`.

### `checkbox`

Casilla de 16 px, `radius-sm`, borde `strong`; marcada, fondo `accent` con el icono `check` en `on-accent`. Admite el estado indeterminado (`indeterminate`).

**Accesibilidad:** `<input type="checkbox">` nativo.

### `radio.group` y `radio`

Elegir una opción entre varias.

| Prop de `radio.group` | Valores | Por defecto |
|---|---|---|
| `label` | título del grupo (`legend`); obligatoria | — |
| `variant` | `default`, `segmented`, `cards` | `default` |
| `size` | `sm`, `md` (solo cuenta en `segmented`) | `md` |

El `wire:model` (o `x-model`) y el `name` del grupo pasan a cada radio; los demás atributos se quedan en el `<fieldset>`. Sin `name`, el nombre sale del `wire:model`.

| Prop de `radio` | Uso |
|---|---|
| `value` | valor de la opción; obligatoria |
| `label` | texto de la opción; obligatoria |
| `description` | segunda línea (`default` y `cards`) |
| `icon` | Heroicon (`segmented` y `cards`) |
| `lang` | idioma de la etiqueta cuando no es el de la interfaz (`en` en «English»); va en el texto que nombra el radio |

| Variante | Aspecto | Cuándo |
|---|---|---|
| `default` | Círculo de 16 px con borde `strong`; elegido, anillo `accent` con punto. Lista vertical, `space-3` entre opciones. | Pocas opciones con descripción. |
| `segmented` | Botones pegados sobre `surface-sunken`; el elegido, en `surface` con `shadow-xs` y texto `ink`. Como el control segmentado de macOS. | Dos a cuatro opciones cortas: apariencia (claro, oscuro, sistema), filtros. |
| `cards` | Tarjetas con borde `subtle` en rejilla (dos columnas desde `sm`); la elegida, borde `accent` de 2 px (borde y anillo) y fondo `accent-soft`. | Elegir un tipo con su descripción (tipo de [complemento](../glosario.md#complemento)). |

En `segmented`, la leyenda solo la oye el lector de pantalla: el control va en barras y cabeceras, donde el contexto ya se ve. En las otras dos variantes es visible.

```blade
<dock:radio.group label="Apariencia" variant="segmented" wire:model.live="appearance">
    <dock:radio value="light" icon="sun" label="Claro" />
    <dock:radio value="dark" icon="moon" label="Oscuro" />
    <dock:radio value="system" icon="computer-desktop" label="Sistema" />
</dock:radio.group>
```

**Accesibilidad:** `<fieldset>` con `<legend>` y `<input type="radio">` nativos con el mismo `name`: las flechas mueven la selección y Tab entra y sale del grupo. La opción elegida no se distingue solo por el color: cambia el relleno (punto, superficie o borde más grueso).

---

## Contenedores

### `card`

Agrupa contenido relacionado sobre `surface`, con borde `subtle` y radio `radius-xl`.

| Prop | Valores | Por defecto |
|---|---|---|
| `density` | `normal` (relleno `space-6`), `compact` (relleno `space-5`) | `normal` |

| Parte | Contenido |
|---|---|
| `card.header` | Props `title` (encabezado en tamaño `title`), `level` (por defecto 2) y `description` (`small`, `muted`); el slot por defecto va bajo la descripción y el slot `actions`, a la derecha. |
| `card.body` | El contenido. Si es una tabla o una lista con divisores, `flush` quita el relleno lateral. |
| `card.footer` | Borde superior `subtle`, fondo `surface-sunken` y acciones alineadas a la derecha. |

Las partes leen la `density` de su tarjeta (`@aware`): no se repite en ellas.

```blade
<dock:card>
    <dock:card.header title="Contenedores" description="Proyecto de Compose: shop">
        <x-slot:actions>
            <dock:button size="sm" icon="arrow-path" wire:click="refresh">Actualizar</dock:button>
        </x-slot:actions>
    </dock:card.header>
    <dock:card.body>…</dock:card.body>
</dock:card>
```

**Accesibilidad:** `<section>` con `aria-labelledby` apuntando al título de su cabecera. Una tarjeta sin `card.header` no lleva nombre. Una cabecera sin `title` no nombra la tarjeta, que se queda sin nombre: la cabecera de una tarjeta lleva `title`.

### `clickable-card`

Una tarjeta entera que se pulsa: una opción de un catálogo o una captura que abre el sitio. Borde `subtle`, radio `radius-lg`, fondo `surface` y relleno `space-3`; al pasar el puntero, fondo `hover`.

| Prop | Valores | Por defecto |
|---|---|---|
| `href` | URL; sin `href` se renderiza un `<button type="button">` (para `wire:click`) | — |
| `flush` | booleano: sin relleno y sobre `surface-sunken`, para una imagen que llena la tarjeta | `false` |

```blade
<dock:clickable-card wire:click="choose({{ Js::from($type->value) }})" class="flex items-center gap-3">…</dock:clickable-card>
```

**Accesibilidad:** `<a>` si navega, `<button>` si ejecuta una acción, con el anillo de foco `focus-ring`. Su contenido es su nombre accesible: si es una imagen, la imagen lleva `alt`, o la tarjeta, `title`. No lleva otros controles dentro.

### `callout`

Un aviso dentro de la página: algo que hay que saber o hacer.

| Prop | Valores | Por defecto |
|---|---|---|
| `variant` | `info`, `success`, `warning`, `danger` | `info` |
| `heading` | título del aviso (`heading`) | — |
| `icon` | Heroicon; por defecto, el de la variante | `information-circle`, `check-circle`, `exclamation-triangle`, `x-circle` |
| `live` | `polite`, `assertive` o nada | nada |

Fondo `*-soft`, texto `*-ink`, icono en `icon-sm` del color de la marca (`info`, `success`…), radio `radius-lg`, relleno `space-4`. Slot `actions` debajo del texto, con botones `sm`.

```blade
<dock:callout variant="danger" heading="La última operación falló">
    {{ $message }}
    <x-slot:actions>
        <dock:button size="sm" wire:click="$set('tab', 'activity')">Ver registro</dock:button>
    </x-slot:actions>
</dock:callout>
```

**Accesibilidad:** el icono y el título dicen el tipo de aviso, no solo el color. Un aviso presente al cargar la página no lleva rol. Uno que aparece como respuesta a algo lleva `live`: `polite` (`role="status"`) en general, `assertive` (`role="alert"`) solo si bloquea lo que el usuario intentaba hacer.

### `badge`

Una etiqueta corta de estado o de categoría.

| Prop | Valores | Por defecto |
|---|---|---|
| `tone` | `neutral`, `accent`, `success`, `warning`, `danger`, `info` | `neutral` |
| `size` | `sm` (alto 20 px), `md` (alto 24 px) | `sm` |
| `icon` | Heroicon o `loading` | — |
| `dot` | booleano: punto `dot-sm` en el color de la marca del tono | `false` |

Fondo `*-soft` y texto `*-ink` (en `neutral`, `surface-sunken` y `muted`), texto `caption` con peso 500, `radius-full`, relleno horizontal `space-2`.

```blade
<dock:badge tone="warning" dot>Parcial</dock:badge>
```

**Accesibilidad:** siempre con texto; el punto y el color acompañan.

### `skeleton`

Hueco gris que ocupa el sitio de algo que está cargando (la [miniatura](../glosario.md#miniatura) de un [proyecto](../glosario.md#proyecto)). Fondo `surface-sunken`, radio `radius-lg` y un brillo que pasa en 1,5 s; con «reducir movimiento», sin brillo. No tiene props: el tamaño lo pone la vista con `class` (ancho y proporción del contenido que espera).

**Accesibilidad:** `aria-hidden="true"`; el contenedor que espera lleva `aria-busy="true"`.

### `detail-list` y `detail-row`

Pares clave–valor: puertos, rutas, credenciales.

| Prop | Uso |
|---|---|
| `columns` (`detail-list`) | `1` (por defecto) o `2`: dos pares por fila desde 400 px de ancho de la lista, para pares cortos (las credenciales de un complemento) |
| `label` | la clave (`small`, `muted`) |
| `mono` | el valor en `code-inline` |
| `copy` | texto que copia un botón `xs` `ghost` cuadrado (`clipboard-document`) al final de la fila; a su izquierda aparece «Copiado» (`caption`, `success-ink`) durante 1,5 s |

Filas separadas por `subtle` con `space-3` de relleno vertical, clave a la izquierda (160 px) y valor a la derecha; por debajo de 640 px de ancho de la lista (consulta de contenedor), la clave va encima. Los valores largos parten en cualquier carácter.

**En dos columnas** (`columns="2"`) la clave siempre va encima del valor, las columnas se separan con `space-6` y las líneas separan filas, no pares. Si el número de pares es impar, el último ocupa la fila entera. Por debajo de 400 px de ancho de la lista vuelve a una columna.

**Valores secretos.** Una contraseña o una URL con credenciales se muestran como «••••••••» (con el texto oculto «Oculto» para los lectores) junto a un botón `xs` `ghost` cuadrado con el icono `eye`, el nombre «Mostrar <clave>» y `aria-pressed`, que muestra el valor. `copy` siempre lleva el valor real. Es el mismo patrón que la contraseña en un `input.group`:

```blade
<dock:detail-row label="Contraseña" mono :copy="$password">
    <span x-data="{ shown: false }" class="inline-flex items-center gap-2">
        <span x-show="shown" x-cloak>{{ $password }}</span>
        <span x-show="!shown"><span aria-hidden="true">••••••••</span><span class="sr-only">Oculto</span></span>
        <dock:button size="xs" variant="ghost" square icon="eye" label="Mostrar Contraseña"
            aria-pressed="false" x-bind:aria-pressed="shown" x-on:click="shown = !shown" />
    </span>
</dock:detail-row>
```

```blade
<dock:detail-list>
    <dock:detail-row label="Carpeta" mono :copy="$path">{{ $maskedPath }}</dock:detail-row>
    <dock:detail-row label="Puerto" mono>8080</dock:detail-row>
</dock:detail-list>
```

```blade
<dock:detail-list columns="2">
    <dock:detail-row label="Host" mono copy="mysql">mysql</dock:detail-row>
    <dock:detail-row label="Puerto" mono copy="3306">3306</dock:detail-row>
    <dock:detail-row label="Base de datos" mono copy="dockyard">dockyard</dock:detail-row>
</dock:detail-list>
```

**Accesibilidad:** `<dl>`, `<dt>` y `<dd>`. El botón de copiar se llama «Copiar <clave>», y el cambio a «Copiado» se anuncia en una región `aria-live="polite"`.

### `copy-field`

Un valor largo que se lleva a otro sitio, en una columna estrecha: la dirección pública de un proyecto compartido. No se parte en varias líneas, como haría en `detail-row`.

| Prop | Uso |
|---|---|
| `label` | qué es el valor (`small`, `muted`), encima del campo; obligatoria |
| `value` | el valor real, que se muestra y se copia |
| slot | una acción sobre el valor, al final de la línea del `label`: un `link` «Abrir» |

Un solo tamaño: un campo de solo lectura `control-sm`, `surface-sunken` con borde `subtle` y radio `radius-lg`, con el valor en `code-inline` cortado con «…» y, dentro del campo, un botón `xs` `ghost` cuadrado (`clipboard-document`, `muted`) que pasa a `check` (`success-ink`) durante 1,5 s al copiar. Al enfocar el campo se selecciona el valor entero.

```blade
<dock:copy-field label="Dirección" :value="$url">
    <dock:link external wire:click="open" aria-label="Abrir shop en el navegador">Abrir</dock:link>
</dock:copy-field>
```

**Accesibilidad:** `<label>` e `<input readonly>` nativos. El botón se llama «Copiar <label>», y el cambio a «Copiado» se anuncia en una región `aria-live="polite"`. El anillo de foco es del campo entero.

### `empty-state`

Lo que se ve cuando una lista no tiene nada todavía.

| Prop | Uso |
|---|---|
| `icon` | Heroicon en `outline` (`icon-md`), color `muted` |
| `title` | qué falta («Aún no hay proyectos»), en `title` |
| `description` | qué hacer, en `body`, `muted` |

Slot por defecto: la acción (un botón `primary`). Centrado, con `space-12` de relleno vertical, dentro de un `card` o directamente en la vista.

```blade
<dock:empty-state icon="squares-2x2" title="Aún no hay proyectos" description="Agrega una carpeta con su docker-compose.yml.">
    <dock:button variant="primary" icon="plus" wire:click="$set('adding', true)">Agregar proyecto</dock:button>
</dock:empty-state>
```

**Accesibilidad:** el título es un encabezado del nivel que toque en la vista (prop `level`, por defecto 2).

---

## Estado y dominio

Componentes propios de Dockyard. Todos leen el [mapa de estados](fundamentos.md#mapa-de-estados): ningún otro sitio decide qué color lleva un estado.

### `status`

El estado de un proyecto o complemento como badge.

| Prop | Valores |
|---|---|
| `state` | `running`, `partial`, `stopped`, `unknown`, `failed` |
| `operation` | etiqueta de la operación en curso («Iniciando»), o nada |

Con `operation`, gana la operación: badge `accent` con icono `loading` y el texto «<operación>…». La operación puede nombrar un servicio o una base de datos («Reiniciando queue»), así que se corta con «…» cuando no cabe y lleva el texto entero en `title`; en una fila, junto al nombre, la vista le pone un ancho máximo (`max-w-2/3` en las tarjetas). Si no, el badge del mapa, con su punto y su palabra («En ejecución», «Parcial», «Detenido», «Docker no disponible», «Falló»).

```blade
<dock:status :state="$state" :operation="$operationLabel" />
```

**Accesibilidad:** la palabra dice el estado. No es una región viva: los cambios por [sondeo](../glosario.md#sondeo-periodico) no se anuncian uno a uno (ver [operación en curso](patrones.md#operación-en-curso)).

### `state-dot`

El punto de estado solo, para filas densas (barra de menús, listas de contenedores).

| Prop | Valores | Por defecto |
|---|---|---|
| `state` | como `status`, más `busy` | — |
| `size` | `sm` (`dot-sm`), `md` (`dot-md`), `lg` (`dot-lg`) | `md` |
| `ping` | booleano: onda alrededor del punto al pasar a activo (solo el [router](../glosario.md#router)) | `false` |
| `label` | nombre del punto cuando no hay texto al lado («Router: en ejecución») | — |

`busy` late (opacidad de 1 a 0,4 en 1,5 s) mientras dura la operación; `ping` emite tres ondas de 1 s cuando el estado es `running` y el punto queda fijo. Con «reducir movimiento», los dos quedan fijos. El punto lleva `data-state` con su estado.

**Avisos que no son un estado.** Un aviso junto a algo que no es un proyecto ni un complemento (la pestaña Compose cuando el compose tiene problemas) usa `state="partial"`, que tiene el color de aviso, con un `label` que dice qué pasa: `<dock:state-dot state="partial" size="sm" label=", el compose tiene problemas" />`. También la fila de un contenedor que ni corre ni está detenido: «Se reinicia en bucle», «En pausa». No hay un estado «aviso» propio: el mapa de estados es de proyectos y complementos.

**Accesibilidad:** siempre al lado de un texto que diga el estado, y entonces es decorativo (`aria-hidden`). Si no lo hay (barra lateral plegada), se le da `label`: lleva `role="img"` con ese `aria-label`. El punto no trae tooltip: si hace falta, quien lo usa lo envuelve en un [`tooltip`](#tooltip) con el mismo texto (el estado del router en la barra lateral plegada).

### `check-row`

Una comprobación del sistema: Docker, router, CA, DNS, comando `dockyard`. La usan Ajustes y el [asistente de primer uso](../glosario.md#asistente). Las [comprobaciones de entorno](../glosario.md#comprobacion-de-entorno) eligen su `state` así: pasa, `ok`; aviso, `warning`; falla, `error`. Las que no aplican al modo no se pintan.

| Prop | Valores |
|---|---|
| `state` | `ok` (`check-circle`, `success`), `warning` (`exclamation-triangle`, `warning`), `error` (`x-circle`, `danger`), `missing` (`x-circle`, `neutral`), `checking` (`loading`, `busy`) |
| `title` | qué se comprueba (`heading`) |
| `description` | el resultado o el motivo (`small`, `muted`) |

Icono `mini` (`icon-sm`) a la izquierda, texto en medio, acciones (slot) a la derecha con botones `sm`; por debajo de 640 px las acciones bajan bajo el texto. Filas con `space-3` de relleno vertical y divisor `subtle` (la primera sin él). `state` y `title` son obligatorias. El título es texto en `heading`, no un encabezado.

```blade
<dock:check-row state="warning" title="Autoridad certificadora local" description="Creada, pero macOS aún no confía en ella.">
    <dock:button size="sm" wire:click="trust">Confiar</dock:button>
</dock:check-row>
```

**Accesibilidad:** el icono lleva `label` con el estado («Correcto», «Aviso», «Error», «Falta», «Comprobando»), porque el título no lo dice.

### `operation-failure`

Por qué falló la última operación, o el aviso con el que terminó ([operación en curso](patrones.md#operación-en-curso), puntos 5 y 6). Une los avisos de fallo del detalle de un proyecto, del panel de un complemento y de Ajustes, y la línea «Falló: …» de las tarjetas.

| Prop | Valores | Por defecto |
|---|---|---|
| `message` | la frase del fallo y, si Dockyard reconoce la causa, qué hacer (`notice()`); nunca la salida de un comando, que queda en el registro; obligatoria | — |
| `variant` | `danger` (falló), `warning` (terminó con un aviso) | `danger` |
| `compact` | booleano: una línea, para las tarjetas | `false` |
| `live` | como en `callout` | nada |

- **Normal:** `callout` de la variante con el título «La última operación falló» o «La última operación terminó con un aviso» y el mensaje entero, seleccionable y con sus saltos de línea. El slot `actions` pasa al del `callout` («Ver registro», «Abrir Ajustes»).
- **`compact`:** `text` `small` del tono de la variante, en una línea que se corta: «Falló: …» o «Aviso: …» con los primeros 60 caracteres, y el mensaje entero en un `tooltip`.
- **«Ver registro»:** todo `operation-failure` lo lleva en `actions` (o, en `compact`, junto a él), porque la salida del comando solo está en el registro.

La carpeta personal se muestra como `~` ([`PathMask`](../arquitectura/interfaz.md)), en las dos formas.

```blade
<dock:operation-failure :message="$operation->message">
    <x-slot:actions>
        <dock:button size="sm" wire:click="$set('tab', 'activity')">Ver registro</dock:button>
    </x-slot:actions>
</dock:operation-failure>

<dock:operation-failure variant="warning" compact :message="$operation->warning" />
```

**Accesibilidad:** la del `callout`; el título dice que es un fallo o un aviso, no solo el color. En `compact`, la palabra «Falló» o «Aviso» lo dice, y el `tooltip` se alcanza con el teclado.

### `docker-callout`

El aviso de que Docker no responde, arriba de las vistas que lo necesitan (Proyectos, la vista de un proyecto, Complementos) ([error general](patrones.md#estados-vacío-cargando-y-error)).

| Prop | Uso | Por defecto |
|---|---|---|
| `machine` | booleano: Dockyard usa su propia máquina ([modo administrado](../glosario.md#modos-del-entorno)) | `false` |
| `starting` | booleano: la máquina se está iniciando; con `machine` | `false` |
| `recovering` | booleano: Dockyard la está iniciando sola tras una caída ([si la máquina se detiene](patrones.md#si-la-máquina-se-detiene)); con `machine` | `false` |
| `failure` | el motivo por el que no se pudo iniciar; con `machine` | nada |

Sin `machine`: `callout` `warning` «Docker no responde» con «Inicia Docker Desktop, OrbStack o Colima. Dockyard reintentará automáticamente.».

Con `machine`, según el caso:

| Caso | Título | Texto | Acciones |
|---|---|---|---|
| Detenida | «La máquina de Dockyard no responde» | «Iníciala para usar tus proyectos y complementos.» | «Iniciar» (`sm`, `primary`, `play`) |
| `starting` | Igual | Igual | «Iniciando…», en estado cargando |
| `recovering` | «La máquina de Dockyard se detuvo» | «Dockyard la está iniciando de nuevo.» | «Iniciando…», en estado cargando |
| `failure` | «La máquina de Dockyard no responde» | El motivo, sin la salida del comando, seleccionable | «Reintentar» (`sm`, `primary`, `arrow-path`) y «Ver registro» (`sm`), que lleva a [entorno de contenedores](patrones.md#entorno-de-contenedores) en Ajustes |

«Iniciar» y «Reintentar» llaman a `startMachine` del componente Livewire.

```blade
@unless ($dockerAvailable)
    <dock:docker-callout />
@endunless

@unless ($dockerAvailable)
    <dock:docker-callout :machine="$managedRuntime" :starting="$machineStarting" :recovering="$recovering" :failure="$failure" />
@endunless
```

**Accesibilidad:** la del `callout`. No es una región viva: está ahí desde que se carga la vista, y al volver Docker desaparece sin anunciarse. El paso a `failure` sí se anuncia (`live` `polite`): cambia lo que el usuario puede hacer.

### `monogram`

Las iniciales de un framework o de un complemento sobre el color de su marca. Une `stack-badge`, `addon-badge` y el monograma hecho a mano del alta.

| Prop | Valores | Por defecto |
|---|---|---|
| `color` | color de la marca (hexadecimal de `ProjectDetector` o `AddonType`); obligatoria salvo con `neutral` | — |
| `initials` | una a tres letras; obligatoria | — |
| `label` | nombre del framework o complemento; obligatoria | — |
| `size` | `sm` (`monogram-sm`, `radius-md`), `md` (`monogram-md`, `radius-lg`), `lg` (`monogram-lg`, `radius-xl`) | `md` |
| `decorative` | booleano: el nombre ya está escrito al lado | `false` |
| `neutral` | booleano: gris neutro en lugar de un color de marca, para lo que aún no la tiene (un proyecto o complemento que se está añadiendo) | `false` |

Color plano y texto `micro`: blanco si llega a 4,5:1; si no, `ink` del tema claro en los colores claros, y en los demás el fondo se oscurece en oklch hasta que el blanco llegue ([colores de marca](fundamentos.md#colores-de-marca-monogramas)). Ese cálculo lo hace PHP (`App\View\BrandColor`), no la vista. Anillo interior de 1 px en negro al 10 % y `shadow-xs`.

```blade
<dock:monogram :color="$stack->color" :initials="$stack->initials()" :label="$stack->label()" size="lg" />
```

**Accesibilidad:** `role="img"` con `aria-label` = `label`, salvo que el nombre ya esté escrito al lado (`decorative`: entonces `aria-hidden`).

### `code`

Bloque de código o de log, resaltado en local (`App\View\Highlighting\CodeHighlighter`: [Phiki](../glosario.md#phiki) para YAML, shell y el Caddyfile, con la gramática de nginx; `LogHighlighter` para los logs; uno propio para el `.env`), con barra superior y botón de copiar. Nada sale del equipo: el código puede llevar secretos.

| Prop | Uso | Por defecto |
|---|---|---|
| `code` | el texto; obligatoria | — |
| `language` | `yaml`, `dotenv`, `caddyfile`, `log`, `shell`, `text` | `text` |
| `label` | texto de la barra superior (`micro`, mayúsculas, `muted`) | el del lenguaje: «YAML», «.env», «Caddyfile», «Registro», «Shell», «Texto» |
| `copy` | booleano: botón «Copiar» `xs` `ghost` en la barra | `true` |
| `max-height` | alto máximo antes de desplazar: `sm` (256 px), `md` (320 px), `lg` (480 px, logs que llenan la pestaña) | sin límite |
| `scroll-to-end` | booleano: empieza abajo (logs) | `false` |

El slot `tools` pone más controles en la barra superior, antes de «Copiar» (lo usa [`live-log`](#live-log)).

Fondo `surface-sunken`, borde `subtle`, radio `radius-lg`, texto `code` con relleno `space-4`. Los colores del resaltado son tokens (`var(--color-…)`), así que siguen la apariencia; el reparto está en [fundamentos](fundamentos.md#bloques-de-código). YAML, el Caddyfile y shell numeran sus líneas. Lo que se muestra pasa por `PathMask` (la carpeta del usuario se ve como `~`) y lleva las tabulaciones como espacios, de 4 en 4: el número de línea ocupa el principio de la línea y una tabulación al inicio sangraría menos que las siguientes. Copiar toma el texto original, con sus tabulaciones, sin números de línea ni saltos de línea al final, y el botón muestra `check` y «Copiado» durante 1,5 s, solo si el portapapeles aceptó el texto. El texto que se copia se lee del propio bloque, así que la página lleva el código una sola vez; el original solo va aparte cuando `PathMask` o las tabulaciones cambiaron algo.

**Accesibilidad:** el `<pre>` es una región con nombre (`role="region"`, `aria-label` = `label`) y lleva `tabindex="0"` solo mientras desplaza, para poder recorrerlo con teclado. «Copiado» se anuncia con `aria-live="polite"`. Un log lleva `lang="en"` en su `<code>`, porque está en inglés.

### `live-log`

La salida de una [operación](../glosario.md#operacion) mientras corre: la instalación del asistente, la máquina de Dockyard en Ajustes, la pestaña Actividad. También un log que no termina, como el de los contenedores (estado `live`). Sigue el final a medida que llega, se puede pausar y copiar, y anuncia el fin.

| Prop | Uso | Por defecto |
|---|---|---|
| `log` | el final del registro, como lo lee `Operations::log()` (desde el final del archivo: nunca entero); obligatoria | — |
| `status` | `running`, `live`, `succeeded`, `failed`, `cancelled` | `running` |
| `label` | nombre de la región | «Registro» |
| `max-height` | como en `code` | `md` |

```
┌ REGISTRO ──────────────── ◌ En curso   [Pausar] [Copiar] ┐
│ ==> Installing colima                                       │
│ ==> Pouring colima--0.10.3.arm64_sequoia.bottle.tar.gz      │
│ 🍺  /opt/homebrew/Cellar/colima/0.10.3: 12 files            │
└─────────────────────────────────────────────────────────────┘
```

- **Cuerpo:** un `code` `language="log"` con su barra, su resaltado y su «Copiar», más dos piezas en la barra: un `badge` con el estado (`accent` con `loading` «En curso», `success` «Terminó», `danger` «Falló», `neutral` «Cancelada») y, mientras corre, «Pausar» (`xs` `ghost`), que pasa a «Seguir» mientras está en pausa.
- **Seguir el final:** cada vez que llega texto nuevo (el componente Livewire que lo contiene sondea), baja al final. «Pausar» deja de bajar: el texto sigue llegando, pero la vista no salta. Subir a mano también pausa; volver abajo del todo, o «Seguir», reanuda y baja.
- **Al terminar** desaparece «Pausar»: ya no llega nada.
- **En vivo (`live`):** un log que no termina (los [logs de los contenedores](patrones.md#logs-de-los-contenedores)). El `badge` es `accent` con el icono `signal`, «En vivo», y mientras está en pausa pasa a `neutral` «En pausa»; «Pausar» no desaparece y no hay fin que anunciar. Cada cambio entre seguir y pausar se avisa con el evento `dock-live-log-follow` (`{ following }`), para que el componente que lo contiene deje de leer mientras está en pausa y el texto no se mueva.
- **Vacío:** mientras la operación no ha escrito nada, en lugar del bloque, una franja con el mismo fondo, «Esperando la salida…» (en `live`, «Aún no hay registros.») en `text` `small` y el `badge`.
- No lee archivos: la vista le pasa el texto. Así lo reutilizan Actividad, Ajustes y el asistente con sus propias operaciones.

```blade
<dock:live-log :log="$log" :status="$status" />
```

**Accesibilidad:** el bloque es la región del `code` (`role="region"`, con el `label`). El texto que llega no se anuncia línea a línea: sería ruido. Una región `status` `polite`, vacía mientras corre, anuncia el fin una sola vez: «La operación terminó.», «La operación falló.» o «La operación se canceló.». «Pausar» es un botón normal cuyo texto, y con él su nombre, dice lo que hará («Pausar» o «Seguir»). Bajar al final no se anima.

---

## Datos

### `table`

Tablas de datos: contenedores, puertos, variables.

| Parte | Props |
|---|---|
| `table` | `label` (obligatorio: nombre accesible, se usa como `<caption>` oculto). `class` y `style` van al contenedor que desplaza; el resto, a la `<table>` |
| `table.columns` y `table.column` | `align` (`start`, `end`) |
| `table.rows` y `table.row` | — |
| `table.cell` | `align` (`start`, `end`: números tabulares), `variant` (`default`: texto `muted`; `strong`: texto `ink` y peso 500, la celda que nombra la fila) |

Cabeceras en `caption` con peso 500 y `muted`, sin partir; celdas en `body`; filas separadas por `subtle`, relleno `space-3`. La primera y la última celda no tienen relleno lateral, para alinearse con el contenido de alrededor; en un `card.body flush` toman el de la tarjeta. Tampoco hay relleno sobre las cabeceras ni bajo la última fila: la tabla empieza y acaba donde su contenido, y en una tarjeta el margen de arriba y el de abajo son el de la tarjeta. El contenedor que desplaza recorta lo que sale de él, así que llega 4 px más allá de la tabla, sin moverla, para que se vea entero el anillo de foco de un botón en el borde o en la última fila; la vista no añade nada. Las cifras van alineadas a la derecha (`align="end"`). Las filas no cambian de fondo al pasar el puntero: no son pulsables.

```blade
<dock:table label="Contenedores">
    <dock:table.columns>
        <dock:table.column>Servicio</dock:table.column>
        <dock:table.column align="end">Puertos</dock:table.column>
    </dock:table.columns>
    <dock:table.rows>…</dock:table.rows>
</dock:table>
```

**Accesibilidad:** `<table>` nativa con `<caption>`, `<thead>`, `<th scope="col">`. Una fila pulsable tiene un enlace o botón real en su primera celda; no se hace pulsable el `<tr>` por JavaScript solo. En anchos pequeños la tabla desplaza en horizontal dentro de su contenedor; solo mientras desplaza, el contenedor es una región con nombre y `tabindex="0"`, para no añadir una parada de tabulación a las tablas que caben. En un `card.body flush`, la primera y la última celda toman el relleno de la tarjeta.

---

## Navegación

### `tabs`

Pestañas dentro de una vista (detalle de un proyecto, panel de un complemento).

| Parte | Props |
|---|---|
| `tab.group` | `wire:model` (o `x-model`) con el nombre de la pestaña activa. Envuelve la lista y todos los paneles, estén donde estén en la vista (las pestañas en el `page-header` o en la cabecera de un `flyout`, los paneles debajo). Si el valor no nombra ninguna pestaña, se muestra la primera |
| `tabs` | `variant` (`default`: línea bajo la activa; `segmented`: como `radio.group` segmentado, para paneles laterales); `size` (`sm`, `md`); `label` (opcional, nombre accesible de la lista) |
| `tab` | `name` (obligatorio y único en el grupo), `icon`, slot con el texto y, si hace falta, un `state-dot` o un `badge` |
| `tab.panel` | `name` (obligatorio). Se pinta oculto y Alpine muestra el de la pestaña activa, así que un render de Livewire no cambia el panel a la vista |

En `default`: texto `muted`, la activa en `ink` con una línea de 2 px en `accent` debajo; hover en `ink`. En las dos variantes, si no caben, desplazan en horizontal dentro de la lista, que recorta lo que sale: por eso el anillo de foco va por dentro de la pestaña (`focus-ring-inset`). `segmented` tiene el alto del tamaño, sin sitio para una barra de desplazamiento, así que no la muestra.

```blade
<dock:tab.group wire:model.live="tab">
    <dock:tabs>
        <dock:tab name="overview" icon="squares-2x2">General</dock:tab>
        <dock:tab name="activity" icon="clock">Actividad <dock:state-dot state="busy" size="sm" label=", operación en curso" /></dock:tab>
    </dock:tabs>
    <dock:tab.panel name="overview">…</dock:tab.panel>
</dock:tab.group>
```

En un `flyout`, con las pestañas en la cabecera fija y los paneles en el cuerpo que desplaza, cambiar de pestaña devuelve el cuerpo arriba.

**Uso:** el grupo es un ámbito de Alpine que envuelve toda la vista: sus nombres internos empiezan por `tab` (`selectedTab`, `isTabSelected`…), así que la vista no usa variables de Alpine con esos nombres. Con `x-model`, la variable no puede llamarse `selectedTab`. Los ids de pestañas y paneles salen del `id` del grupo o, si no tiene, de su enlace (`wire:model`, `x-model` o `name`) como los de los controles, y no cambian entre renders de Livewire (el foco se queda en la pestaña).

**Accesibilidad:** patrón de pestañas de WAI-ARIA: `role="tablist"`, `tab` con `aria-selected` y `aria-controls`, `tabpanel` con `aria-labelledby`. Foco itinerante: solo la pestaña activa está en el orden de tabulación; ← y → cambian de pestaña (activación automática), Inicio y Fin van a los extremos, y la lista desplaza hasta que la pestaña se ve entera. Un punto dentro de una pestaña lleva texto oculto («, operación en curso»).

### `breadcrumbs`

La ruta hasta la vista actual (Proyectos › shop). Separador `chevron-right` en `faint`; los anteriores son enlaces `subtle`; el último, texto `ink`.

```blade
<dock:breadcrumbs>
    <dock:breadcrumbs.item :href="route('projects.index')">Proyectos</dock:breadcrumbs.item>
    <dock:breadcrumbs.item>{{ $project->name }}</dock:breadcrumbs.item>
</dock:breadcrumbs>
```

**Accesibilidad:** `<nav aria-label="Ruta">` con una lista ordenada; el último lleva `aria-current="page"`; los separadores, `aria-hidden`.

### `stepper`

El avance de un flujo por pasos: dónde está el usuario, qué hizo y qué le queda. Hoy lo usa el [asistente de primer uso](patrones.md#asistente-por-pasos).

| Prop | Uso | Por defecto |
|---|---|---|
| `steps` | lista de pasos, cada uno `key`, `label` y `state`: `current`, `completed`, `skipped` o `pending`; obligatoria | — |
| `action` | método de Livewire al que llama un paso hecho u omitido, con su `key` (`revisit('docker')`); sin él, los pasos no son botones | — |
| `label` | nombre de la navegación | «Progreso» |
| `sticky` | se queda a la vista mientras la página se desplaza | `false` |

```
Desde lg (columna junto al paso)        Por debajo de lg (encima del paso)

PASO 2 DE 4              (caption)      Paso 2 de 4 · Recursos      Ver los 4 pasos
(✓)─ Docker                             ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
 │   Hecho                              (barra fina, una pieza por paso)
┌───────────────────────┐
│(2) Recursos           │
│    Paso actual        │
└───────────────────────┘
(3)  Instalar
 │   Pendiente
(4)  Comprobaciones
     Pendiente
```

- **Lista** (desde `lg`): «Paso n de N» en `text` `caption` `muted`; debajo, una lista ordenada con un círculo por paso unido al siguiente por una línea `strong`. El círculo lleva el número, o `check` si está hecho. Junto a él, el nombre (`text` `small` `ink`, `font-medium`) y su estado en `text` `caption` `muted`: «Paso actual», «Hecho», «Omitido» o «Pendiente».
- **Estados del círculo:** `current` en `accent` con texto `on-accent`; `completed` en `accent-soft` con `check` en `accent-ink`; `skipped` con borde discontinuo `strong` y texto `muted`; `pending` con borde `strong` sobre `surface`. El paso actual va además en una superficie `surface-raised` con borde `subtle` y `radius-lg`: nunca se distingue solo por el color.
- **Compacta** (por debajo de `lg`): una sola línea en `text` `small`, «Paso n de N · » y el nombre del paso actual en `ink`, con el enlace «Ver los N pasos» a la derecha («Ocultar los pasos» abierto), que despliega la misma lista. Debajo, una barra fina (4 px, `radius-full`) con una pieza por paso: `accent` las hechas y la actual, `accent-soft` las omitidas, `strong` las pendientes. Es decorativa (`aria-hidden`): la información está en el texto. Ocupa poco alto a propósito: va encima del paso.
- **Fija** (`sticky`): por debajo de `lg`, pegada arriba de la ventana, del ancho de su columna (no del de la ventana), sobre `canvas` y con borde inferior `subtle`; desde `lg`, en su columna, a `space-8` de arriba de la ventana. El paso se desplaza debajo; el avance siempre se ve.
- **Volver a un paso:** con `action`, los pasos hechos u omitidos son botones que llaman a la acción; el actual y los pendientes no. Volver nunca deshace nada: el flujo solo cambia de paso.
- **Sin paso actual** (todo hecho), el caption dice «Todo listo».

```blade
<dock:stepper :steps="$steps" action="revisit" />
```

**Accesibilidad:** `nav` con el `label`, y una `ol`: el orden es parte del significado. El paso actual lleva `aria-current="step"`. El número del círculo y la barra compacta son decorativos; el estado se lee en texto. «Ver los N pasos» es un botón con `aria-expanded` y `aria-controls` hacia la lista.

### `sidebar`

La barra lateral de la ventana principal: logotipo, navegación y estado del router.

| Parte | Props |
|---|---|
| `sidebar` | `collapsible`; va en el slot `sidebar` de `app-shell`. Su contenido deja `space-3` arriba; el botón flotante queda a la altura de la marca |
| `sidebar.brand` | `href` (obligatorio; ballena pequeña de 28 px de ancho, centrada sobre los iconos de la navegación, + «Dockyard» en `heading`, separados por `space-1` para que empiece donde el texto de las secciones; plegada, solo la ballena). `class` y `style` van a la fila, el resto (`wire:navigate`) al enlace |
| `sidebar.nav` | `label` (obligatorio: nombre del `<nav>`) |
| `sidebar.item` | `href` e `icon` (obligatorios), `current`; `class` y `style` van al `<li>`, el resto (`wire:navigate`) al enlace |
| `sidebar.spacer` | — |

Fondo `canvas`, borde derecho `subtle`, ancho `sidebar-width`; plegada, `sidebar-collapsed-width` con solo iconos. Va de arriba abajo de la ventana, debajo de la barra de título del sistema, plegada o no. Elemento: alto `control-sm`, radio `radius-lg`, icono `mini` y texto `body`; hover `hover`; el actual, fondo `accent-soft` y texto `accent-ink`. Por debajo de `lg` se oculta y se abre sobre el contenido (`z-sidebar`, con fondo `backdrop`), hasta el pie. Abierta así, marca el `<body>` con `data-dock-sidebar-open` y la página de detrás no desplaza; al cerrarla sigue donde estaba.

**Botón flotante:** un círculo de `control-xs`, fondo `surface-raised`, borde `subtle`, `shadow-md`, icono `micro` en `muted` (en `ink` con hover `hover`) y el anillo de foco. Lo pone la propia barra lateral, centrado sobre su borde derecho y a `space-4` de arriba, a la altura de la marca (plegada, queda a ras de la ballena sin taparla), y va con ella: fija por debajo de `lg` y `sticky` desde `lg`, así que nunca se va con el desplazamiento. Va por encima de la cabecera fija de la vista (`z-sidebar`). Desde `lg`, con `collapsible`, «Plegar barra lateral» (`chevron-left`) o «Desplegar barra lateral» (`chevron-right`), según esté; sin `collapsible`, no hay botón desde `lg`. Por debajo de `lg`, con la barra cerrada, queda en la esquina superior izquierda de la ventana (a `space-2` del borde) con `chevron-right` y la abre; abierta, vuelve a su borde con `chevron-left` y la cierra. La cabecera de la vista (`page-header`) deja `space-12` a la izquierda por debajo de `lg` para que el botón no tape su contenido; lo demás pasa por debajo al desplazar.

**Uso:** se pliega y se despliega desde su botón flotante. Plegada o no se guarda por equipo (`dockyard.sidebar.collapsed` en el almacenamiento local) y se marca en `<html>` antes de pintar (`data-dock-sidebar-collapsed`), así que la ventana no la dibuja dos veces. Lo que depende de ello (las partes de la barra, lo que va a su pie, como el estado del router, y su botón flotante) se adapta con la variante `lg:sidebar-collapsed:` (y `lg:not-sidebar-collapsed:`), que solo cuenta si la ventana tiene una barra `collapsible`; `lg:not-sidebar-collapsible:` oculta lo que sin ella no sirve.

**Accesibilidad:** la barra es un `<aside aria-label="Barra lateral">`, así que la marca y lo que va al pie (el estado del router) quedan dentro de un punto de referencia; las secciones van en un `<nav>` con nombre y una lista, y el elemento actual lleva `aria-current="page"`. Plegada, cada elemento conserva su texto para los lectores de pantalla (oculto a la vista) y lo muestra en un tooltip. Plegar y desplegar son dos botones flotantes, «Plegar barra lateral» y «Desplegar barra lateral», cada uno con su `aria-expanded`; al pulsar uno, el foco pasa al otro. Por debajo de `lg` son «Abrir barra lateral», en la esquina, y «Cerrar barra lateral», en su borde, con su `aria-expanded`; van dentro de la barra lateral, así que con ella abierta el de cerrar sigue al alcance del teclado, y al cerrarla el foco vuelve al de abrir. Abierta sobre el contenido en pantallas pequeñas, se comporta como un modal (foco dentro, Escape cierra). Todos llevan tooltip.

---

## Superposiciones

### `modal`

Una ventana sobre la vista: confirmaciones, formularios cortos y paneles laterales.

| Prop | Valores | Por defecto |
|---|---|---|
| `wire:model` o `x-model` | booleano que abre y cierra | — |
| `variant` | `dialog` (centrado, ancho `panel-sm`), `flyout` (panel lateral a la derecha, ancho `panel-md`, alto completo con margen `space-2`), `cover` (toda la ventana sobre `canvas`, contenido centrado de ancho `panel-sm`; solo para la [capa de arranque](patrones.md#arranque)) | `dialog` |
| `size` | ancho de `dialog`: `sm` (`panel-sm`) o `md` (`panel-md`, para un contenido que no cabe en `sm`, como dos `radio` `cards` lado a lado) | `sm` |
| `title` | título (`title`) | — |
| `description` | texto bajo el título | — |

Fondo `surface-raised`, radio `radius-xl`, `shadow-lg`, relleno `space-6`. Como `<dialog>` abierto con `showModal()`, va en la capa superior del navegador, por encima de todo, con el fondo `backdrop` en su `::backdrop`: no usa capas de `z-index`. Entra con un fundido y un desplazamiento de 8 px (hacia arriba en `dialog`, desde la derecha en `flyout`; `duration-slow`, `ease-standard`); sale con `ease-exit`. Con «reducir movimiento», solo el fundido; `cover` solo se funde, sin radio ni sombra, y tapa todo el contenido de la ventana, debajo de la barra de título del sistema: nunca se cierra con Escape ni tiene botón de cerrar. Mientras hay un modal abierto la página de detrás no desplaza, y el desplazamiento del modal no pasa a la página al llegar a su final; al cerrarlo, la página sigue donde estaba. Slot `footer` con las acciones alineadas a la derecha: la principal a la derecha del todo. En `flyout`, la cabecera (título y pestañas) queda fija arriba y solo desplaza el cuerpo. El título es un `h2` en tamaño `title`; el botón de cerrar (`ghost` `sm` cuadrado, «Cerrar») va arriba a la derecha.

**Accesibilidad:** `<dialog>` nativo abierto con `showModal()`: foco atrapado, Escape cierra y el resto de la página queda inerte. Al abrir, el foco va al elemento con `autofocus`, si lo hay; si no, al primer control (sin contar el botón de cerrar), y si no hay controles, al título. Al cerrar, vuelve a lo que lo abrió. `aria-labelledby` = título, `aria-describedby` = descripción. Con `variant="cover"`, Escape no cierra y no hay botón de cerrar: solo para lo que no se puede abandonar a medias.

**Uso:** lo que va dentro del modal lo cierra con `x-on:click="close()"` (por ejemplo, «Cancelar»). Las confirmaciones que necesitan una opción o un dato se arman con `modal` (ver [`confirm-modal`](#confirm-modal) y el patrón [«Confirmar con un dato»](patrones.md#confirmar-con-un-dato)). El slot `header` va bajo el título, en la cabecera fija (las pestañas de un `flyout`). Con `x-model`, la variable de la vista no puede llamarse `isOpen`, que es el estado interno del modal. Los ids del título y la descripción salen del `id` del modal o, si no tiene, de su `wire:model` (o `x-model`) como los de los controles, así que no cambian entre renders; Livewire no toca los atributos del `<dialog>` (`wire:ignore.self`).

### `confirm-modal`

Un `modal` de tipo `dialog` ya armado para confirmar una acción (ver [patrón](patrones.md#confirmación-de-acciones-destructivas)).

| Prop | Uso | Por defecto |
|---|---|---|
| `title` | la pregunta: «¿Eliminar shop?»; obligatoria | — |
| `description` | qué pasará y qué no se puede deshacer | — |
| `confirm` | texto del botón: el verbo de la acción («Eliminar»); obligatoria | — |
| `cancel` | texto del botón de cancelar | «Cancelar» |
| `variant` | `danger` (botón `danger`), `default` (botón `primary`) | `danger` |
| `action` | llamada de Livewire que ejecuta al confirmar, con sus argumentos si los tiene (`unlink('shop')`); obligatoria | — |

```blade
<dock:confirm-modal wire:model="confirmingUnlink" title="¿Quitar shop de Dockyard?"
    description="Se detienen sus contenedores y se borran su sitio y su certificado. La carpeta no se toca."
    confirm="Quitar" action="unlink" />
```

Los atributos (`wire:model`) van al `modal`, y el modal sigue esa propiedad: la acción lo cierra poniéndola en `false` cuando termina bien. Si falla, o avisa del fallo y la deja en `true`, sigue abierto.

Si la acción misma es cancelar algo, `cancel` cambia para que no haya dos «Cancelar»: «Dejar que termine» al [cancelar una operación](patrones.md#operación-en-curso).

**Accesibilidad:** la de `modal`, con `role="alertdialog"`. El foco inicial va a «Cancelar» (`autofocus`), no a la acción destructiva. El botón de confirmar muestra el estado cargando mientras corre `action`.

**Confirmar con opciones o con un dato.** `confirm-modal` no admite contenido. Una confirmación que necesita una opción (eliminar un complemento y «Borrar también los datos») o un dato ([cambiar el dominio de un proyecto](patrones.md#confirmar-con-un-dato), con el foco en el campo) se arma con `modal` igual que la arma `confirm-modal`: `role="alertdialog"`, la opción en el cuerpo, y en el `footer` «Cancelar» (`ghost`, `autofocus`, `x-on:click="close()"`) y el botón de la acción (`danger`):

```blade
<dock:modal wire:model="confirmingRemove" role="alertdialog" title="¿Eliminar mysql?" description="…">
    <dock:field label="Borrar también los datos" layout="inline">
        <dock:checkbox wire:model="purge" />
    </dock:field>
    <x-slot:footer>
        <dock:button variant="ghost" autofocus x-on:click="close()">Cancelar</dock:button>
        <dock:button variant="danger" icon="trash" wire:click="remove">Eliminar</dock:button>
    </x-slot:footer>
</dock:modal>
```

### `tooltip`

Texto breve que explica un control al pasar el puntero o al enfocarlo.

| Prop | Valores | Por defecto |
|---|---|---|
| `content` | el texto; obligatoria | — |
| `position` | `top`, `right`, `bottom`, `left` | `top` |

Fondo `surface-raised` con texto `ink` (en claro, `ink` con texto `canvas` para que destaque sobre blanco), texto `caption`, radio `radius-md`, `shadow-md`, ancho máximo `tooltip-max-width`. Es un *popover* manual, así que va en la capa superior del navegador, por encima de tarjetas, zonas que desplazan y modales abiertos. Aparece tras 500 ms de hover o al instante con el foco de teclado; desaparece al salir (con 100 ms de gracia para pasar el puntero a la burbuja), al perder el foco, al pulsar o con Escape. Si no cabe en su lado, pasa al contrario. El tooltip envuelve su elemento en un `<span>`; `class` va a ese envoltorio.

```blade
<dock:tooltip content="Respondió 200 a las 10:42">
    <dock:badge tone="success" icon="signal">Sitio accesible</dock:badge>
</dock:tooltip>
```

**Accesibilidad:** `role="tooltip"` enlazado con `aria-describedby` al primer elemento del slot, que debe poder recibir foco; si no puede (un badge), el envoltorio toma `tabindex="0"` y la descripción. Se decide en el servidor, porque Livewire borraría los atributos puestos desde JavaScript. Escape cierra primero el tooltip; un segundo Escape llega al modal de alrededor. Nunca lleva información que solo esté ahí: lo esencial se escribe en la página. Cumple [WCAG](../glosario.md#wcag) 1.4.13: se puede cerrar con Escape, se puede pasar el puntero por encima sin que desaparezca, y no se va solo.

### `toast`

Aviso temporal del resultado de algo que hizo el usuario, o de un fallo de la propia app ([notificaciones](patrones.md#notificaciones)). Se dispara desde un componente Livewire con `InteractsWithDesktop::notify(string $text, string $variant = 'success', ?string $heading = null, ?int $duration = null)`, que construye un `App\View\Toast` y despacha el evento `dock-toast`. El texto pasa por `PathMask`. Un valor de `variant` que no existe lanza un error.

| Dato | Valores |
|---|---|
| `variant` | `success`, `warning`, `danger`, `info` |
| `heading` | opcional |
| `text` | el mensaje |
| `duration` | ms; `0` = no se cierra solo. Por defecto, 5000; en `danger`, 0 |
| `key` | opcional: un toast con la misma `key` sustituye al que está, en su sitio, en lugar de apilarse. El script de la ventana también lo cierra por su `key` (cuando Dockyard vuelve a responder) |

Abajo a la derecha, apilados (como máximo tres; el más antiguo se va), con 320 px de ancho (`w-80`), en la capa superior. La región se escribe una vez en el layout (`<dock:toast />`), se conserva con `wire:navigate` y se muestra por encima de un modal abierto. Fondo `surface-raised`, borde `subtle`, radio `radius-lg`, `shadow-md`, icono `mini` del color de la marca, botón de cerrar `xs` `ghost`. Entra deslizándose 16 px desde la derecha (`duration-base`, `ease-standard`) y sale con un fundido (`duration-fast`, `ease-exit`); con «reducir movimiento», solo fundido. El botón de cerrar se llama «Cerrar aviso».

```php
$this->notify('Se inició shop.');                                  // success
$this->notify('No se pudo iniciar shop.', variant: 'danger');
```

**Accesibilidad:** un contenedor fijo, región con nombre («Avisos», `role="region"`) para que los [toasts](../glosario.md#toast) queden en un punto de referencia, con `aria-live="polite"` (y otro `assertive` para `danger`) que existe desde que carga la página, para que el lector anuncie cada toast («<título>. <texto>»; un mismo mensaje repetido se vuelve a anunciar). El temporizador se pausa con el puntero encima o con el foco dentro (WCAG 2.2.1). El toast no recibe el foco ni lo roba.

---

## Estructura

### `app-shell`

El esqueleto de la ventana principal: barra lateral, contenido y la región de toasts, debajo de la barra de título del sistema. Ver el [patrón de la ventana principal](patrones.md#ventana-principal).

| Slot o prop | Uso |
|---|---|
| `sidebar` | la barra lateral: un `dock:sidebar` con sus partes. Sin él, la vista ocupa todo el ancho ([recuperar la base del registro](patrones.md#recuperar-la-base-del-registro)) |
| `title` | título de la ventana, que muestra la barra de título del sistema («shop · Dockyard») |
| slot por defecto | la vista |

Pinta la ventana en `canvas`. La barra de título es la del sistema: la dibuja y la arrastra macOS, y la página no tiene zonas de arrastre. La barra lateral trae su propio botón flotante (ver [`sidebar`](#sidebar)). El contenido tiene un ancho máximo `content-max-width`, centrado, con relleno `space-6` (`space-8` desde `lg`). Aplica la apariencia (claro, oscuro, sistema) antes de pintar, sin parpadeo. Es el documento entero (`<html>`, `<head>` con los estilos y `<body>`), y la página desplaza como documento. Un componente que necesita volver a cargar la ventana entera (cambiar el idioma) lanza el evento `dock-reload`: la ventana se recarga y vuelve al mismo punto del desplazamiento.

```blade
{{-- layouts/app.blade.php --}}
<dock:app-shell :title="$title ?? null">
    <x-slot:sidebar>
        <dock:sidebar collapsible>
            <dock:sidebar.brand :href="route('projects.index')" wire:navigate />
            <dock:sidebar.nav label="Secciones">
                <dock:sidebar.item :href="route('projects.index')" icon="squares-2x2" :current="request()->routeIs('projects.*')" wire:navigate>Proyectos</dock:sidebar.item>
            </dock:sidebar.nav>
            <dock:sidebar.spacer />
            <livewire:router-status />
        </dock:sidebar>
    </x-slot:sidebar>
    {{ $slot }}
</dock:app-shell>
```

**Apariencia:** se guarda por equipo en el almacenamiento local, compartido por las dos ventanas, que se siguen entre sí al cambiarla; con «sistema» siguen al sistema. La pone `@dockAppearance` en el `<head>` (también en la página de la barra de menús) y las vistas la cambian con el store de Alpine `$store.appearance.mode` (`light`, `dark`, `system`):

```blade
<dock:radio.group label="Apariencia" variant="segmented" size="sm" x-model="$store.appearance.mode">…</dock:radio.group>
```

**Accesibilidad:** `<html lang="es">`; la barra lateral es un `<aside>` con sus `<nav>` dentro y la vista va en `<main id="dock-main">`; un enlace «Saltar al contenido» oculto que aparece con el foco. Los botones de la barra lateral se describen en [`sidebar`](#sidebar).

### `page-header`

La cabecera de una vista: ruta, título, estado y acciones; opcionalmente fija con sus pestañas.

| Prop o slot | Uso |
|---|---|
| `title` | el `h1` de la vista; obligatoria |
| `breadcrumbs` (slot) | `dock:breadcrumbs`, encima del título |
| `leading` (slot) | antes del título: un `monogram` `lg` |
| `meta` (slot) | junto al título: badges de estado |
| `description` (slot) | debajo: URL, framework, versión |
| `actions` (slot) | a la derecha, con botones `md` |
| `tabs` (slot) | `dock:tabs`, al pie de la cabecera |
| `sticky` | booleano: queda fija al desplazar |

Con `sticky`, queda fija arriba de la ventana y al despegarse gana fondo `canvas`, borde inferior `subtle` y `shadow-xs` (`z-header`); `resources/js/dock/page-header.js` lo detecta y lo marca con `data-stuck`. Si las acciones no dejan sitio al título (la ventana mínima al 200 %), bajan a una línea propia debajo de él. El componente llega solo a los bordes del relleno de `app-shell`: las vistas no copian ese relleno con márgenes negativos. Por debajo de `lg`, en una ventana con barra lateral, deja `space-12` a la izquierda para el botón flotante de la barra lateral. Va lo primero de la vista y deja `space-6` debajo. El `h1` lleva `tabindex="-1"`: al cambiar de vista sin recargar (`wire:navigate`), `resources/js/dock/shell.js` le pasa el foco ([accesibilidad](accesibilidad.md#foco)).

```blade
<dock:page-header :title="$project->name" sticky>
    <x-slot:breadcrumbs>…</x-slot:breadcrumbs>
    <x-slot:leading><dock:monogram … size="lg" /></x-slot:leading>
    <x-slot:meta><dock:status :state="$state" /></x-slot:meta>
    <x-slot:description>https://shop.localhost · Laravel 12</x-slot:description>
    <x-slot:actions>…</x-slot:actions>
    <x-slot:tabs><dock:tabs>…</dock:tabs></x-slot:tabs>
</dock:page-header>
```

**Accesibilidad:** `<header>` dentro de `<main>`; el título es el único `h1`.

### `menubar-shell` y `menubar.row`

El panel de la barra de menús: una lista de filas compactas que imita un menú de macOS (densidad compacta de [fundamentos](fundamentos.md#densidades)). Ver el [patrón](patrones.md#panel-de-la-barra-de-menús).

| Parte | Props |
|---|---|
| `menubar-shell` | — (ancho `menu-width`, relleno `space-1.5`). Es la raíz del componente Livewire del panel y le pasa su alto a `fit(height)`, que lo envía a [NativePHP](../glosario.md#nativephp). Es el `role="menu"` («Dockyard») |
| `menubar.section` | `title` (obligatorio, `micro`, `muted`; único en el panel, porque de él sale el id que nombra el grupo). Es un `role="group"` |
| `menubar.separator` | — (línea `subtle` con margen `space-2.5` a los lados y `space-1` arriba y abajo) |
| `menubar.notice` | Sin props: lo pone `menubar-shell` y muestra los toasts `danger` y `warning` que se envían en el panel (los `success` e `info` no). Va arriba de la lista: fondo `warning-soft` o `danger-soft`, texto `small` del tono `*-ink`, icono `mini` de la variante, radio `radius-menu`, relleno `space-2.5`, y un botón de cerrar `xs` `ghost` «Cerrar aviso», como el del toast (uno `menu` sería un elemento del menú). Uno a la vez; el nuevo sustituye al anterior. Es un `role="alert"` y está fuera del `role="menu"`, así que el foco itinerante no pasa por él; el botón de cerrar sí se alcanza con Tab |
| `menubar.row` | `state` (un `state-dot` delante), `meta` (texto `muted`: tras «·» si hay `state`, a la derecha si no), `disabled`; slot `actions` con botones `menu` que aparecen al resaltar la fila. `class`, `style` y `wire:key` van a la fila, el resto (`wire:click`) a su botón |

Fila: alto `menu-row`, texto `small`, relleno `space-2.5`, radio `radius-menu`. Resaltada (hover o foco): fondo `accent` y texto `on-accent`; `meta` y acciones pasan a `on-accent`, sin transparencia (al 80 % quedaría en 4:1). Acciones de fila: 24 px (`control-xs`), radio `radius-sm`, ocultas hasta resaltar la fila (pero siempre presentes para el teclado).

```blade
<dock:menubar-shell>
    <dock:menubar.section title="Proyectos">
        <dock:menubar.row state="running" wire:click="openSite('shop')">
            shop
            <x-slot:actions>
                <dock:button variant="menu" square icon="stop" label="Detener shop" wire:click="toggle('shop')" />
            </x-slot:actions>
        </dock:menubar.row>
    </dock:menubar.section>
    <dock:menubar.separator />
    <dock:menubar.row meta="detiene todo" wire:click="quit">Salir</dock:menubar.row>
</dock:menubar-shell>
```

**Accesibilidad:** `role="menu"` con `menuitem` por fila (y por acción); el menú es una sola parada de tabulación (foco itinerante). ↑ y ↓ mueven el resaltado entre filas, saltando las deshabilitadas; Inicio y Fin van a los extremos, Intro activa, → entra en las acciones de la fila y ← vuelve. El resaltado sigue al foco y al puntero. Las acciones son visibles con el foco, no solo con el puntero. El punto de estado lleva texto oculto con el estado («shop, En ejecución»); en una fila resaltada lleva un anillo `on-accent` para que se vea sobre el acento.
