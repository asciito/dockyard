# Design System de Dockyard

[English](../en/design/README.md)

El [Design System](../glosario.md#design-system) fija cómo se ve y cómo se comporta la interfaz de Dockyard. Su fuente de verdad es el artifact del Design System en Claude, **Dockyard** ([enlace](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd), privado del dueño hasta que lo comparta); el repo lo refleja en dos sitios:

- los [tokens de diseño](../glosario.md#token-de-diseno) de Tailwind en `resources/css/tokens.css`, que usa el código;
- esta carpeta, `docs/diseno/`, que lee una persona.

Toda interfaz nueva parte de aquí. Si falta un componente o un patrón, primero se define en el Design System y después se construye.

La interfaz se arma con una biblioteca propia de componentes Blade, `<dock:…>`, en `resources/views/dock`; [componentes.md](componentes.md) describe su API real.

## Cómo se usa

Antes de escribir una vista, se busca en este orden:

1. **[patrones.md](patrones.md):** si lo que se construye ya tiene un patrón (un formulario, una confirmación, un estado vacío, una [operación](../glosario.md#operacion) en curso), se sigue.
2. **[componentes.md](componentes.md):** el patrón se arma con componentes `<dock:…>` y sus variantes documentadas.
3. **[fundamentos.md](fundamentos.md):** para colocar los componentes, solo tokens semánticos (`bg-surface`, `text-muted`, `gap-2`).
4. **[contenido.md](contenido.md) y [accesibilidad.md](accesibilidad.md):** los textos y los requisitos que se comprueban antes de dar la vista por terminada.

Reglas:

- Las vistas usan **solo tokens semánticos**: nada de colores de la paleta en crudo (`zinc-500`) ni valores arbitrarios (`p-[13px]`).
- Las vistas usan **solo componentes `<dock:…>`**. El atributo `class` de un componente sirve para colocarlo (márgenes, ancho, posición), nunca para cambiar su aspecto.
- Si algo no encaja en lo que existe, **no se resuelve en la vista**: se propone el cambio (abajo) y se construye después.
- La accesibilidad es parte de la especificación del componente, no un repaso al final.

Un test de arquitectura (`tests/Feature/ViewsTest.php`) comprueba las dos primeras reglas en todas las vistas, y otro que todas compilan.

## Proponer un cambio

Un componente, una variante, un patrón o un token nuevo, o un cambio en uno que existe, sigue este flujo:

```mermaid
flowchart TD
    A[Hace falta algo que el<br>Design System no tiene] --> B{¿Lo resuelve una variante<br>o un patrón que ya existe?}
    B -- Sí --> C[Se usa lo que existe]
    B -- No --> D[Propuesta: qué falta, dónde se usa,<br>por qué no sirve lo actual<br>y la especificación]
    D --> E{¿Choca con una regla<br>del Design System?}
    E -- Sí --> F[Se dice qué cambia<br>y qué afecta]
    E -- No --> G[El dueño la revisa<br>y la aprueba]
    F --> G
    G --> H[Un commit: docs/diseno<br>y tokens.css si cambia un token]
    H --> I[Se construye el componente<br>con sus tests]
    I --> J[Claude Code aplica el cambio aprobado<br>al artifact del Design System en Claude]
```

1. **Comprobar lo que existe.** Una variante nueva de un componente es mejor que un componente nuevo, y un componente que ya existe es mejor que ambos.
2. **Escribir la propuesta** con la misma forma que el documento que cambia. Un componente lleva propósito, variantes, tamaños, estados, API en Blade y accesibilidad, como en [componentes.md](componentes.md). Un token lleva su valor en claro y en oscuro, su uso y, si es un color, el contraste con los colores con los que se combina. Los textos siguen [contenido.md](contenido.md).
3. **Comprobar la coherencia.** Si la propuesta contradice una regla de esta carpeta, se dice qué cambia y qué afecta antes de tocar nada.
4. **Aprobar.** El dueño revisa la propuesta y la aprueba. Una vez aprobada, quien trabaja en el cambio (Claude Code) la aplica en el artifact del Design System en Claude, que es la fuente de verdad, a través del conector de artifacts de Claude y siguiendo el `SKILL.md` del propio artifact: solo escribe bajo `project/` y deja `project/design-system.json` para el final. El dueño ya no lleva los cambios a mano. El *pull request* que modifica `docs/diseno/` no se fusiona hasta que el cambio aprobado esté en el artifact.
5. **Reflejarlo en el repo en un solo commit:** `docs/diseno/` y, si cambia un token, `resources/css/tokens.css`. Los tests de `tests/Unit/DesignTokensTest.php` fallan si un token está en un sitio y no en el otro, o si un par de colores documentado no llega a su contraste mínimo.
6. **Construir.** El componente se escribe en `resources/views/dock` con sus tests, y su ficha de [componentes.md](componentes.md) se aplica a su tarjeta del artifact del Design System, ya aprobada, como en el paso 4.

Las erratas y las aclaraciones que no cambian ningún valor ni comportamiento se corrigen directamente en `docs/diseno/`.

En el artifact del Design System en Claude, el `preview.html` de cada componente corre en otro origen y no carga las imágenes subidas (`/_blob/…`), aunque la pestaña de recursos las muestre: una imagen en una vista previa va siempre en línea, como `data:` o SVG.

## Documentos

| Documento | Contenido |
|---|---|
| `README.md` | Este archivo: uso y flujo de cambios. |
| [fundamentos.md](fundamentos.md) | Principios, color, tipografía, espaciado, tamaños, radios, bordes, sombras, movimiento, capas e iconografía. |
| [componentes.md](componentes.md) | Catálogo de componentes con variantes, estados, API en Blade y accesibilidad. |
| [patrones.md](patrones.md) | Ventana principal, barra de menús, navegación, formularios, confirmaciones, estados vacío, cargando y error, operaciones, notificaciones y tablas. |
| [accesibilidad.md](accesibilidad.md) | Objetivo [WCAG](../glosario.md#wcag) 2.2 AA: teclado, foco, nombres, contraste, zoom, movimiento, avisos, y cómo se prueba. |
| [contenido.md](contenido.md) | Voz, tono, mayúsculas, vocabulario, cada tipo de mensaje y textos por sistema operativo, en español e inglés. |
