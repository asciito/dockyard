# Arquitectura

[English](../en/architecture/README.md)

Cómo funciona cada parte de Dockyard por dentro, con diagramas donde el texto no basta. Sirve a quien va a cambiar el código o retoma el proyecto después de un tiempo y no quiere leerlo entero.

Cada documento describe **lo que hace el código hoy**.

## Documentos

Se leen en este orden: la visión general presenta las piezas y el resto entra en cada una.

| Documento | Qué explica |
|---|---|
| [vision-general.md](vision-general.md) | Qué es Dockyard, sus piezas y cómo se hablan; el recorrido de una petición del navegador al contenedor; la capa sobre Docker y la integración con el sistema. |
| [proyectos.md](proyectos.md) | El registro de un proyecto (slug, nombres reservados, sobrescritura, renombrado) y la detección de su stack. |
| [router.md](router.md) | El router: Caddy, los sitios, las páginas de error, la validación y la recarga. |
| [compose.md](compose.md) | Cómo se lee el compose del proyecto, el override, el compose generado y las personalizaciones. |
| [https.md](https.md) | La CA local, la emisión de certificados y la confianza del sistema. |
| [dns.md](dns.md) | Cómo se resuelve `*.localhost` sin servidor DNS. |
| [complementos.md](complementos.md) | El catálogo de complementos, su red y sus credenciales. |
| [miniaturas.md](miniaturas.md) | La sonda que comprueba si el sitio responde y la captura de miniaturas. |
| [operaciones.md](operaciones.md) | Las acciones en segundo plano: cómo se lanzan, su estado y sus logs. |
| [ciclo-de-vida.md](ciclo-de-vida.md) | Arranque, arranque automático y capa de arranque, abrir al iniciar sesión, supervisor, sincronización de ventanas, salida y teardown. |
| [cli.md](cli.md) | El script `dockyard` y cómo resuelve el proyecto desde la carpeta actual. También la tabla de comandos `dockyard:*`. |
| [interfaz.md](interfaz.md) | Los componentes Livewire y la actualización en vivo. |
| [persistencia.md](persistencia.md) | Qué va en la base y qué en disco, con qué permisos; la base del registro, por qué es propia, cómo se abre, se comparte entre procesos y evoluciona su esquema, y cómo se respalda. |
| [entorno-de-contenedores.md](entorno-de-contenedores.md) | El Docker del usuario o la máquina de Colima de Dockyard, sus recursos y carpetas compartidas, y cómo se abre Docker al arrancar. |

## Qué no está aquí

- Qué ve y qué puede cambiar quien usa la app (valores por defecto, límites, listas, textos de la interfaz, comandos): el [manual](../manual/README.md). Cada documento de aquí enlaza a su página del manual en lugar de repetir esos datos.
- Cómo se ve y se comporta la interfaz: el [Design System](../diseno/README.md).
- Cómo se trabaja en el repo (instalar, probar, formatear): las [guías](../guias/README.md). El modelo de seguridad: el [manual](../manual/seguridad.md).
