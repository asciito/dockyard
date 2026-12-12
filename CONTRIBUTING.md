# Cómo contribuir

[English](docs/en/CONTRIBUTING.md)

Gracias por querer ayudar. Esta página reúne las reglas para proponer un cambio y enlaza las guías, que tienen el detalle.

## Preparar el entorno

Sigue [docs/guias/desarrollo.md](docs/guias/desarrollo.md): requisitos, `composer setup`, cómo abrir la app mientras la cambias y qué cuidar al probar en tu equipo. `composer setup` también activa el hook que revisa los mensajes de commit; si clonaste antes, actívalo con `composer hooks`.

## Ramas

Cada unidad de trabajo va en su propia rama, que sale de `main` y se llama `tipo/nombre-corto`, con el mismo tipo que sus commits: `fix/compose-env-ports`, `docs/product-manual`. Una rama ya integrada en `main` se borra.

## Antes de abrir un cambio

```bash
composer format   # aplica Pint, ESLint y Prettier
composer lint     # comprueba el formato sin cambiar nada
composer analyse  # análisis estático (Larastan)
composer test     # toda la suite, en paralelo, con los tests de navegador
composer ci       # lo mismo que la CI: lint, analyse y la suite sin los tests de navegador
```

`composer test` necesita la interfaz construida (`npm run build`). Cada cambio lleva sus tests, en el mismo commit, y el arreglo de un fallo empieza por un test que lo reproduce. Cómo se escriben y dónde va cada uno: [docs/guias/pruebas.md](docs/guias/pruebas.md). Las reglas de legibilidad y dónde va cada cosa en el código: [docs/guias/estilo-de-codigo.md](docs/guias/estilo-de-codigo.md).

## Interfaz

Toda interfaz nueva parte del [Design System](docs/diseno/README.md): patrones, componentes `<dock:…>` y solo tokens semánticos. Si te falta un componente, una variante o un token, no lo resuelvas en la vista: propónlo con el flujo de [Proponer un cambio](docs/diseno/README.md#proponer-un-cambio). El *pull request* que cambia `docs/diseno/` (y `resources/css/tokens.css`, si toca un token) se fusiona cuando el cambio aprobado está en el artifact del Design System en Claude.

Ningún texto visible se escribe directamente en una vista: va por `__()`, con la clave en inglés. Cómo se traduce: [docs/guias/traducciones.md](docs/guias/traducciones.md).

## Documentación

La documentación está en español en `docs/` y en inglés en `docs/en/`, con la misma estructura. Un cambio que la toca actualiza los dos idiomas en el mismo commit. Un término nuevo, propio de Dockyard o poco común, entra en el [glosario](docs/glosario.md) en el commit que lo usa por primera vez.

## Commits

[Conventional Commits](https://www.conventionalcommits.org/es/v1.0.0/), en inglés:

```
tipo(ámbito): asunto en imperativo, en minúsculas y sin punto final

Cuerpo opcional: por qué se hace, en pocas líneas y en lenguaje llano.
```

| Regla | Detalle |
|---|---|
| Asunto | Máximo 72 caracteres. Dice qué cambia para quien usa o mantiene la app. |
| Cuerpo | Solo si el asunto no basta. Máximo 5 líneas de 72 columnas. Explica el porqué, no repite el diff, y se entiende sin conocer el código. |
| Contenido | El cambio y sus tests van juntos; no hay commits «añadir tests» aparte. |
| Firma | Todos los commits van firmados (GPG o SSH). Si la firma falla, no la saltes: arréglala antes de seguir. |
| Atribución | Ninguna. Ni `Co-Authored-By` de una IA ni líneas «Generated with …», tampoco en la descripción del *pull request*. |
| Idioma | Inglés. |
| Emojis | No. |

**Tipos:** `feat`, `fix`, `refactor`, `perf`, `test`, `docs`, `style`, `build`, `ci`, `chore`.

**Ámbitos:** `compose`, `router`, `certs`, `dns`, `addons`, `cli`, `ui`, `design`, `desktop`, `docker`, `ops`, `db`, `platform`, `i18n`, `security`, `thumbnails`. El ámbito es opcional; se omite cuando el cambio es transversal.

Ejemplos:

```
fix(compose): keep database ports that use env defaults

Ports like ${FORWARD_DB_PORT:-3306}:3306 were read as the range
0-3306, so Dockyard removed them as if they clashed with the router.
```

```
refactor(ui): split the project page into tab components
```

El hook `.githooks/commit-msg` rechaza los mensajes que no cumplen el formato o que llevan atribución de IA. Los mensajes que escribe git (fusiones, *revert*, `fixup!`) pasan sin revisar.

## Si algo no funciona

[La solución de problemas](docs/manual/solucion-de-problemas.md) del manual cubre Docker, los puertos y los certificados; los problemas habituales al desarrollar están en [desarrollo.md](docs/guias/desarrollo.md#problemas-al-desarrollar). Para avisar de un fallo de seguridad, sigue [SECURITY.md](SECURITY.md); no lo abras como *issue* público.
