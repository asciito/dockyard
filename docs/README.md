# Documentación de Dockyard

[English](en/README.md)

Punto de entrada a toda la documentación: el manual para quien usa la app y, para quien la cambia, la arquitectura, el Design System y las guías de trabajo.

## Secciones

| Sección | Para qué sirve |
|---|---|
| [manual/](manual/README.md) | Cómo se usa Dockyard: instalarlo, el primer uso, proyectos, HTTPS, complementos, el CLI, los ajustes, la personalización, los datos, el día a día, los problemas habituales y la seguridad. |
| [arquitectura/](arquitectura/README.md) | Cómo funciona cada parte por dentro, con diagramas. |
| [diseno/](diseno/README.md) | El Design System: fundamentos, componentes, patrones, accesibilidad y contenido. Toda interfaz nueva parte de aquí. |
| [guias/](guias/README.md) | Cómo se trabaja en el repositorio: preparar el entorno, probar, el estilo del código, las traducciones y el empaquetado. |
| [glosario.md](glosario.md) | Términos propios de Dockyard y términos técnicos poco comunes. |

## Por dónde empezar

1. Si vas a **usar la app**, lee el [manual](manual/README.md) en orden: instalación, primer uso y proyectos bastan para empezar.
2. Si vas a **contribuir**, lee [CONTRIBUTING.md](../CONTRIBUTING.md) y la [guía de desarrollo](guias/desarrollo.md).
3. Si quieres saber **cómo funciona una parte** por dentro, empieza por la [visión general](arquitectura/vision-general.md).
4. Si vas a **tocar la interfaz**, empieza por el [Design System](diseno/README.md).
5. Si un término no te suena, búscalo en el [glosario](glosario.md).

## Quién es dueño de cada dato

El **manual** es dueño de lo observable: comportamiento, valores por defecto, límites, listas, textos de la interfaz y comandos. La **arquitectura** es dueña del cómo: clases, archivos, bloqueos, orden y motivos. Cada documento de arquitectura enlaza a su página del manual y no repite sus valores, límites ni listas.

| Dato | Dueño | Los demás solo enlazan |
|---|---|---|
| Requisitos de Mac y macOS | [manual/instalacion.md](manual/instalacion.md#requisitos) | README, guías de desarrollo y empaquetado, SECURITY |
| Qué instala Homebrew según el modo | [manual/primer-uso.md](manual/primer-uso.md) | README, entorno de contenedores, seguridad |
| Motores compatibles y recursos de la máquina | [manual/docker.md](manual/docker.md) | README, guía de desarrollo, entorno de contenedores, patrones |
| Cada ajuste: texto, clave de `dockyard config`, valor por defecto y rango | [manual/ajustes.md](manual/ajustes.md) | persistencia, ciclo de vida |
| Editores, terminales y clientes de base de datos | [manual/ajustes.md](manual/ajustes.md#aplicaciones) | complementos, proyectos |
| Regla del slug | [glosario](glosario.md#slug) | todos |
| Nombres reservados y qué borra quitar un proyecto | [manual/proyectos.md](manual/proyectos.md) | arquitectura de proyectos |
| Etiquetas `dockyard.*`, override y directivas de Caddy | [manual/personalizacion.md](manual/personalizacion.md) | compose, router, proyectos |
| Comandos del usuario y sus alias | [manual/cli.md](manual/cli.md) | arquitectura del CLI, README |
| Comandos internos y cómo el script llama a artisan | [arquitectura/cli.md](arquitectura/cli.md) | — |
| Árbol completo de `~/.dockyard` y quién escribe cada cosa | [arquitectura/persistencia.md](arquitectura/persistencia.md) | datos y respaldo |
| Respaldo, restauración y piezas fuera del home | [manual/datos-y-respaldo.md](manual/datos-y-respaldo.md) | persistencia, instalación |
| Catálogo de complementos | [manual/complementos.md](manual/complementos.md) | arquitectura de complementos, README |
| Modelo de amenazas y riesgos aceptados | [manual/seguridad.md](manual/seguridad.md) | SECURITY, arquitectura |
| Reglas de ramas y commits | [CONTRIBUTING.md](../CONTRIBUTING.md#commits) | AGENTS.md, el hook de commits |
| Firma, notarización, actualizador y lista de publicación | [guias/empaquetado.md](guias/empaquetado.md) | instalación |

Si un dato cambia, se cambia en su dueño; los demás documentos no necesitan tocarse.

## Reglas de esta carpeta

- Idioma: español en `docs/` y su par en inglés en `docs/en/`, con los nombres de archivo traducidos y la misma estructura (títulos, imágenes, bloques de código, diagramas y tablas). Un cambio actualiza los dos idiomas en el mismo commit; `tests/Unit/Documentation/ParityTest.php` tiene el mapa de pares y comprueba la estructura. El código, los comentarios, el CLI y los mensajes de commit van en inglés.
- Máximo dos niveles de carpetas (`docs/<sección>/<archivo>.md`, y en inglés `docs/en/<section>/<file>.md`). Cada sección tiene un `README.md` que hace de índice.
- Cada documento empieza con dos o tres líneas que dicen qué explica y a quién le sirve, y describe lo que hace la app hoy.
- Las referencias al código son enlaces relativos al archivo, y el texto nombra la clase o el método; sin número de línea, que caduca con cada cambio. Todo enlace relativo y toda ancla tienen que resolver: lo comprueba `tests/Unit/Documentation/LinksTest.php`.
- Los diagramas se escriben en Mermaid dentro del Markdown, para que se vean en el repositorio sin herramientas extra.
- Un cambio de comportamiento actualiza la documentación en el mismo commit.
- Los términos del glosario se enlazan la primera vez que aparecen en cada documento. Un término nuevo se añade al glosario en el mismo commit que lo usa.
- La carpeta `docs/` no va en la app empaquetada.
