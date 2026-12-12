# Política de seguridad

[English](docs/en/SECURITY.md)

## Versiones con soporte

Solo se corrigen la última versión publicada y la rama `main`. La primera, la 0.1.0, todavía no se ha publicado: hasta entonces, solo `main`. Si usas una anterior, comprueba antes que el fallo sigue en la última.

## Cómo avisar de un fallo

Usa el botón **«Report a vulnerability»** de la pestaña **Security** del repositorio en GitHub. El aviso queda privado entre tú y quien mantiene el proyecto.

**No abras un issue público** ni publiques el fallo hasta que haya una corrección.

Incluye, si puedes:

- qué versión o commit usas, y la versión de macOS (Dockyard solo funciona en macOS; ver los [requisitos](docs/manual/instalacion.md#requisitos));
- los pasos para reproducirlo;
- qué consigue alguien que lo aproveche (leer archivos, ejecutar comandos, ganar permisos…).

## Qué pasa después

- Respondemos lo antes posible para confirmar que recibimos el aviso.
- Si el fallo se confirma, preparamos la corrección y publicamos un aviso de seguridad que te da el crédito, salvo que prefieras quedar en el anonimato.

## Qué entra en el alcance

Dockyard maneja piezas sensibles del equipo, así que nos interesan sobre todo los fallos en:

- la autoridad certificadora local y los certificados que emite;
- los pasos que piden permisos de administrador;
- el router (Caddy) y los puertos que publica;
- el CLI `dockyard` y los comandos que lanza;
- las credenciales de los complementos y los archivos de `~/.dockyard`.

Los fallos de las imágenes de Docker o de los proyectos del usuario no son de Dockyard.

Qué protege Dockyard y qué riesgos acepta por diseño (la red compartida entre proyectos, Mailpit sin contraseña, las credenciales de los complementos visibles con `docker inspect`) está en el [modelo de seguridad](docs/manual/seguridad.md). Lo que esa guía da como aceptado no es un fallo, salvo que se pueda llegar más lejos de lo que describe.
