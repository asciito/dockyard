# Manual de Dockyard

[English](../en/manual/README.md)

Cómo se usa Dockyard, de la instalación al día a día: lo que ves en la app, lo que puedes cambiar y qué hacer cuando algo falla. Sirve a quien usa la app; para saber cómo funciona por dentro, ver la [arquitectura](../arquitectura/README.md).

## Páginas

Se leen en este orden; las tres primeras bastan para servir el primer proyecto.

| Página | Qué explica |
|---|---|
| [instalacion.md](instalacion.md) | Requisitos, descargar e instalar, abrir una app sin firmar, actualizar y desinstalar. |
| [primer-uso.md](primer-uso.md) | El asistente de primer uso, qué instala según el modo y las comprobaciones del Mac. |
| [proyectos.md](proyectos.md) | Agregar, importar, iniciar y quitar proyectos; su dominio, su servicio web, los subdominios y los puertos que chocan. |
| [docker.md](docker.md) | Tu Docker o la máquina de Dockyard: motores compatibles, recursos, carpetas compartidas y cambiar de modo. |
| [https-y-dominios.md](https-y-dominios.md) | Los dominios `.localhost`, HTTPS por proyecto, la CA local, otros equipos de la red y otros puertos. |
| [complementos.md](complementos.md) | Bases de datos, Redis, almacenamiento S3 y correo para tus proyectos: crearlos, conectarlos y sus credenciales. |
| [cli.md](cli.md) | El comando `dockyard`: instalarlo, sus órdenes y sus alias. |
| [ajustes.md](ajustes.md) | Cada ajuste, su valor por defecto y su clave en `dockyard config`, y las aplicaciones que abre Dockyard. |
| [personalizacion.md](personalizacion.md) | El override personalizado, las directivas de Caddy y las etiquetas `dockyard.*`. |
| [datos-y-respaldo.md](datos-y-respaldo.md) | Dónde guarda Dockyard sus datos, cómo respaldarlos y restaurarlos, y los volúmenes sin dueño. |
| [uso-diario.md](uso-diario.md) | Al abrir Dockyard, la barra de menús, los avisos, abrir al iniciar sesión, cerrar y salir. |
| [solucion-de-problemas.md](solucion-de-problemas.md) | Qué hacer cuando Docker, el router, un certificado, un dominio o una operación fallan. |
| [seguridad.md](seguridad.md) | Qué protege Dockyard, de quién, y qué riesgos acepta por diseño. |

Si un término no te suena, búscalo en el [glosario](../glosario.md).
