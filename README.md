# Dockyard

[English](docs/en/README.md)

Dockyard es una app de escritorio para macOS que sirve tus proyectos de Docker en `https://<proyecto>.localhost`, con HTTPS de confianza y sin tocar su `docker-compose.yml`. Es lo que Laravel Herd hace con PHP, pero con contenedores.

![Lista de proyectos con tres tarjetas: blog detenido, landing y shop en ejecución.](docs/imagenes/projects-list.png)

## Qué hace

- **Router local.** [Caddy](docs/glosario.md#caddy) escucha en los puertos 80 y 443 y reenvía cada dominio al contenedor web de su proyecto.
- **HTTPS de confianza.** Una [autoridad certificadora local](docs/glosario.md#ca-local) emite un certificado por proyecto, y macOS confía en ella.
- **Tu compose queda intacto.** Dockyard lo lee y aplica encima un [override](docs/glosario.md#override) con la red compartida y los puertos del router. Si la carpeta no tiene compose y es un proyecto Laravel, WordPress o Vite, genera uno.
- **[Complementos](docs/manual/complementos.md).** Bases de datos, Redis, almacenamiento S3 y correo de pruebas, accesibles por nombre desde cualquier contenedor.
- **Tu Docker o el suyo.** Usa el [Docker que ya tienes](docs/manual/docker.md) o una máquina propia, que tu terminal no ve, con los recursos que elijas.
- **Asistente de primer uso.** La primera vez comprueba el Mac, te deja elegir qué Docker usar e instala con Homebrew lo que falta, después de pedirte permiso.
- **Barra de menús y CLI.** Arranca y detiene todo desde la barra de menús o con el comando `dockyard`. Al salir, detiene lo que estaba corriendo.

## Requisitos

Un Mac con Apple silicon y una versión reciente de macOS: el detalle está en [Requisitos](docs/manual/instalacion.md#requisitos). Lo demás lo instala el asistente, solo lo que falta ([qué instala](docs/manual/primer-uso.md)).

## Inicio rápido

[Instala la app](docs/manual/instalacion.md), sigue el asistente e instala el comando `dockyard` desde **Ajustes**. Después, dentro de la carpeta de un proyecto:

```bash
dockyard link     # registra la carpeta como proyecto
dockyard up       # levanta sus contenedores
dockyard secure   # activa HTTPS
dockyard list     # lista los proyectos y su estado
dockyard help     # todas las órdenes
```

También puedes hacerlo todo desde la ventana: **Agregar proyecto** y elegir la carpeta.

## Documentación

- [Manual](docs/manual/README.md): todo lo que hace la app y cómo usarla.
- [Toda la documentación](docs/README.md): arquitectura, Design System, guías de trabajo y glosario.

## Contribuir

Lee [CONTRIBUTING.md](CONTRIBUTING.md); el entorno de desarrollo está en la [guía de desarrollo](docs/guias/desarrollo.md). Para avisar de un fallo de seguridad, sigue [SECURITY.md](SECURITY.md).

## Licencia

[MIT](LICENSE).
