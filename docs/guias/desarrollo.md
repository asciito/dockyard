# Desarrollo

Cómo preparar el equipo para trabajar en Dockyard, cómo abrir la app mientras la cambias y qué comandos se usan cada día. Sirve a quien va a contribuir por primera vez y a quien vuelve al proyecto después de un tiempo.

Cómo probar está en [pruebas.md](pruebas.md); el formato del código, en [estilo-de-codigo.md](estilo-de-codigo.md); y si algo falla al desarrollar, en [Problemas al desarrollar](#problemas-al-desarrollar). Los problemas de la app en sí están en la [solución de problemas](../manual/solucion-de-problemas.md) del manual.

## Requisitos

| Herramienta | Para qué |
|---|---|
| PHP 8.5 o superior, con `openssl`, `pcntl`, `posix`, `pdo_sqlite`, `sockets` y `zip` | La app, el CLI y los tests. `php -m` lista las extensiones cargadas. El código usa `pcntl` y `posix` sin comprobar si están, porque la app empaquetada trae un PHP con ellas (ver [PHP con `posix` y `pcntl`](#php-con-posix-y-pcntl)). |
| Composer 2 | Las dependencias de PHP. |
| [PIE](../glosario.md#pie) (`brew install pie`) | Instalar [PCOV](../glosario.md#pcov), que necesitan `--tia` y la cobertura. Solo para desarrollar. |
| Node.js con npm | Compilar la interfaz con [Vite](../glosario.md#vite) y ejecutar [Electron](../glosario.md#electron), que [NativePHP](../glosario.md#nativephp) necesita para `native:run`. La CI usa la versión LTS. |
| Docker con Compose y Buildx: Docker Desktop, OrbStack, Rancher Desktop o [Colima](../glosario.md#colima) | El [router](../glosario.md#router), los [proyectos](../glosario.md#proyecto) y los [complementos](../glosario.md#complemento), en el [modo externo](../glosario.md#modos-del-entorno), el de fábrica: Dockyard usa el Docker que encuentre. |
| Para el [modo administrado](../glosario.md#modos-del-entorno): `brew install colima docker docker-compose docker-buildx` | La [máquina de Dockyard](../glosario.md#maquina-administrada). Solo si la vas a probar: la crea el [asistente](../glosario.md#asistente), que también instala estas fórmulas si faltan. Colima se busca como `docker`; si está en otro sitio, `DOCKYARD_COLIMA_BINARY`. |
| [dmgbuild](https://github.com/dmgbuild/dmgbuild) (`brew install pipx`, luego `pipx install dmgbuild`) | Hacer el DMG de la app con su fondo, al final de `composer native:build`. Solo para construir la app. |
| [mkcert](../glosario.md#mkcert) y `nss` (`brew install mkcert nss`) | Crear la [CA local](../glosario.md#ca-local), emitir los certificados y que Firefox confíe en la CA. Se busca como `docker`; si está en otro sitio, `DOCKYARD_MKCERT_BINARY`. |

Dockyard es solo para macOS: se desarrolla, se prueba y se empaqueta en un Mac que cumpla los [requisitos de la app](../manual/instalacion.md#requisitos), y la CI corre en macOS.

La app no hereda el `PATH` de tu shell: busca el binario `docker` en `/opt/homebrew/bin`, `/usr/local/bin`, `/usr/bin` y dentro de Docker Desktop y OrbStack (`config/dockyard.php`). Si está en otro sitio, ponlo en `DOCKYARD_DOCKER_BINARY` dentro del `.env`.

## Instalación

```bash
git clone <url-del-repositorio> dockyard
cd dockyard
composer setup
php artisan native:install   # si pregunta si sobrescribir NativeAppServiceProvider: NO
```

`composer setup` hace, en este orden:

1. Instala PCOV con PIE si no está cargado (`composer pcov`). Sin PIE, se para y dice cómo instalarlo.
2. `composer install`.
3. Activa el hook que revisa los mensajes de commit (`composer hooks`).
4. Descarga el PHP que usa la app de escritorio (`composer php:fetch`, ver [PHP con `posix` y `pcntl`](#php-con-posix-y-pcntl)).
5. Copia `.env.example` a `.env` si no existe y genera `APP_KEY`.
6. Migra la base de Laravel, que solo guarda la caché y las sesiones (ver [persistencia.md](../arquitectura/persistencia.md#fuera-del-home)).
7. `npm install --ignore-scripts` y `npm run build`.

`native:install` instala lo que NativePHP necesita para abrir la app. Cuando pregunta si sobrescribe `NativeAppServiceProvider`, la respuesta es **no**: ese archivo es de Dockyard (ventana, barra de menús, [supervisor](../glosario.md#supervisor)) y quedaría sustituido por el de ejemplo de NativePHP.

### PHP con `posix` y `pcntl`

La app cuenta con `posix` y `pcntl`, y el PHP que trae NativePHP no las tiene: con él, el [supervisor](../glosario.md#supervisor) no arranca. Por eso `native:run` y `native:build` usan un PHP propio, el que publica [`coyotito-mx/php-bin`](https://github.com/coyotito-mx/php-bin) con las extensiones de NativePHP más esas dos, solo para macOS arm64.

`composer php:fetch` lo descarga de la versión fijada en `composer.json`, comprueba su SHA-256 y lo deja en `bin/mac/arm64/php-8.5.zip` (`bin/` está ignorada por git y fuera de la app empaquetada). `composer setup` lo ejecuta, y también el `prebuild` de `config/nativephp.php`, antes de cada build. Si el SHA-256 no coincide, falla y no sustituye el que había.

NativePHP lo encuentra con `NATIVEPHP_PHP_BINARY_PATH=./`, que ya trae `.env.example`: une ese valor a la raíz del proyecto y le añade `bin/mac/arm64/php-X.Y.zip`, así que una ruta absoluta no sirve. NativePHP no descarga binarios propios por su cuenta; solo lee esa carpeta.

`php-bin` publica cada mes, como la versión de GitHub `desktop-php-<versión>`, el último PHP 8.5 que haya, con su SHA-256 en las notas. Pasar a uno nuevo es cambiar en el script `php:fetch` la etiqueta de la URL y el SHA-256, ejecutarlo y probar la app.

Los [tests de navegador](pruebas.md#tests-de-navegador) necesitan además Chromium, una vez: `npx playwright install chromium`.

Todas las claves de Dockyard en el `.env` son opcionales; sus valores por defecto están en `config/dockyard.php` y `.env.example` las lista comentadas.

## Abrir la app

| Comando | Qué hace |
|---|---|
| `php artisan native:run` | Abre la app de escritorio con la interfaz compilada (`npm run build`). |
| `composer native:dev` | Abre la app y Vite a la vez: los cambios de CSS y JS se ven sin volver a compilar. |
| `npm run dev` | Solo Vite, si la app ya está abierta. |

`php artisan serve` **no sirve** para Dockyard: el [panel](../glosario.md#panel) responde 403 a todo lo que no sirve NativePHP (ver el [modelo de seguridad](../manual/seguridad.md#el-panel)).

### La copia de `storage/`

En cada arranque, `native:run` copia el `storage/` del repo encima del de la app de desarrollo (`~/Library/Application Support/dockyard-dev/storage/`), sin respetar `cleanup_exclude_files` de NativePHP. Eso tiene tres efectos:

- **Vistas compiladas.** Las copias llevan fecha nueva, así que Blade daría por actual una vista compilada desde una versión anterior del código (también las que compilan los tests en paralelo). Por eso la app borra las vistas compiladas al arrancar, en `NativeAppServiceProvider::boot()` (ver [ciclo-de-vida.md](../arquitectura/ciclo-de-vida.md)).
- **Logs.** Los logs del repo sustituyen a los de la app: lo que la app escribió en la sesión anterior se pierde al volver a abrirla. Si necesitas un log, cópialo antes de reiniciar.
- **Lo demás de `storage/`** (sesiones, caché en archivos) también pasa a la app.

En la app empaquetada no pasa: el `storage/` del paquete solo lleva archivos de relleno, y los logs de la carpeta de datos siguen entre arranques.

### Dónde escribe la app de desarrollo

| Qué | Dónde |
|---|---|
| El estado de Dockyard (registro, [sitios](../glosario.md#sitio), certificados, logs de las [operaciones](../glosario.md#operacion)) | El [home de Dockyard](../glosario.md#home-de-dockyard), `~/.dockyard`: el **real**, el mismo que usa el CLI. |
| La base de Laravel (caché y sesiones) | `database/nativephp.sqlite` del repo. Un `php artisan` normal usa `database/database.sqlite`. |
| El log de Laravel | `~/Library/Application Support/dockyard-dev/storage/logs/` |
| El log de cada operación | `~/.dockyard/logs/<operación>.log`, como `project.shop.log` (ver [operaciones.md](../arquitectura/operaciones.md#el-log)) |

### Abrir el panel en un navegador

Con `DOCKYARD_BROWSER_PANEL=true` en el `.env` (y `APP_ENV=local`, el valor de `.env.example`), la app escribe en su log de Laravel, en cada arranque, una línea `Open the panel in a browser: <enlace>`. El enlace lleva un token que cambia en cada arranque; abrirlo deja usar el panel en ese navegador. Mientras está encendido, cualquiera con el enlace entra al panel, así que apágalo al terminar. La app empaquetada nunca lo permite (ver el [modelo de seguridad](../manual/seguridad.md#el-panel)).

### El asistente de primer uso

La app lo muestra mientras no se ha completado en el home que usa (`onboarding_completed_at` en `config.json`). Con un home nuevo (`DOCKYARD_HOME` apuntando a una carpeta vacía) sale al abrir la app; en el de siempre, Ajustes → «Entorno» → «Abrir el asistente» lo reabre en las comprobaciones. Instala de verdad con Homebrew, así que en tu Mac solo hará lo que te falte. `php artisan dockyard:doctor` dice lo mismo que sus comprobaciones sin cambiar nada.

## Probar en la app real

La app de desarrollo y los comandos `php artisan dockyard:*` lanzados desde el repo trabajan sobre tu equipo de verdad:

- Usan el `~/.dockyard` real: registran, arrancan y detienen tus proyectos. También `php artisan tinker`: llamar desde ahí a un método que escribe archivos (`Router::writeFiles()`) reescribe el router real con el código de la rama. Para ver lo que genera algo, usa un test, que tiene su propio home, o antepón `DOCKYARD_HOME=<carpeta temporal>`.
- `DOCKYARD_HOME=<carpeta>` separa el estado, **pero no Docker**. El router es siempre el [proyecto de Compose](../glosario.md#proyecto-de-compose) `dockyard`, y los contenedores, las redes y los volúmenes son los mismos. Una prueba con un home temporal puede detener o recrear el router real: antes de una que pueda cerrar la app o hacer el teardown, mira `docker ps` y que el home temporal no tenga `router/compose.yml`. Si el router real se cae, `php artisan dockyard:router up` con el home de siempre lo recupera.
- Al salir desde la barra de menús, o con ⌘Q, la app hace el [teardown](../glosario.md#teardown) de todo: proyectos, complementos y router. Si no lo quieres mientras desarrollas, desactiva «Detener todo al cerrar Dockyard» en Ajustes.
- Al abrirse, la app inicia el router y lo marcado con «Iniciar al abrir Dockyard» y, si Docker no responde, **abre tu motor de Docker** (ver [ciclo-de-vida.md](../arquitectura/ciclo-de-vida.md#el-arranque-automático)). Desmarca lo que no quieras que arranque solo (`dockyard autostart --off`).
- `dockyard:runtime create` crea una máquina de Colima de verdad, con la memoria y el disco que se le den, y cambia Dockyard al modo administrado hasta que la eliminas con `dockyard:runtime delete`, que borra con ella sus contenedores, imágenes y volúmenes. Su estado va dentro del home de Dockyard: un `DOCKYARD_HOME` temporal no ve la máquina del home real, y crearía otra.
- «Abrir Dockyard al iniciar sesión» sale desactivado con `native:run`: solo funciona con la app instalada.

Un cambio que toca la interfaz o los procesos del sistema se comprueba en la app real, y el *pull request* dice qué se probó.

## Comandos del día a día

| Comando | Qué hace | Más en |
|---|---|---|
| `composer test` | Toda la suite, en paralelo. Antes de cada commit. | [pruebas.md](pruebas.md) |
| `composer test:tia` | Solo los tests afectados por tus cambios. Mientras trabajas. | [pruebas.md](pruebas.md#análisis-de-impacto---tia) |
| `composer analyse` | Análisis estático con [Larastan](../glosario.md#larastan). | [pruebas.md](pruebas.md#análisis-estático) |
| `composer lint` | Comprueba el formato de PHP, JS, CSS y Blade sin cambiar nada. | [estilo-de-codigo.md](estilo-de-codigo.md#herramientas) |
| `composer ci` | Lo que ejecuta la CI: `lint`, `analyse` y la suite sin los tests de navegador. | [pruebas.md](pruebas.md#la-ci) |
| `composer format` | Aplica ese formato. | [estilo-de-codigo.md](estilo-de-codigo.md#herramientas) |
| `npm run build` | Compila la interfaz. Hace falta tras cambiar CSS o JS si no usas Vite, y para los tests de navegador. | |
| `composer hooks` | Activa el hook de commits, si clonaste sin `composer setup`. | [Commits](#commits) |
| `composer php:fetch` | Descarga y comprueba el PHP de la app de escritorio, tras cambiar su versión en `composer.json`. | [PHP con `posix` y `pcntl`](#php-con-posix-y-pcntl) |
| `composer native:build` | Construye la app de escritorio, solo para macOS en Apple silicon; queda en `nativephp/electron/dist`. Antes, el `prebuild` borra los `.DS_Store` del repo, descarga el PHP (`php:fetch`), reinstala `node_modules` desde el lockfile (`npm ci --ignore-scripts`) y compila la interfaz; NativePHP instala Composer en la copia de la app sin las dependencias de desarrollo, y el `vendor/` del repo no cambia. Con `npm run dev` en marcha, detenlo antes. Después, el `postbuild` rehace el DMG con `dmgbuild` ([empaquetado.md](empaquetado.md#el-dmg)). Al terminar ejecuta `bundle:check`. | |
| `composer bundle:check` | Comprueba que el último build solo lleva lo que la app necesita (sin documentación, tests, herramientas de desarrollo, restos de la máquina ni secretos en el `.env`) y que su PHP es el de `php:fetch`; si pasa, dice el tamaño de los instalables. Un archivo local sin seguimiento en la raíz del repo también lo hace fallar: bórralo o sácalo de la carpeta antes del build. | [empaquetado.md](empaquetado.md#qué-comprueba-bundlecheck) |
| `php artisan dockyard:*` | Los comandos del dominio, los mismos que envuelve el CLI `dockyard`. | La tabla de [cli.md](../arquitectura/cli.md#los-comandos) |
| `php artisan docs:commands` | Rehace las tablas de comandos del manual y de la arquitectura (`cli.md`) desde las firmas, tras añadir o cambiar un comando o una opción. | [cli.md](../arquitectura/cli.md#los-comandos-por-dentro) |
| `composer docs:screenshots` | Rehace las capturas del manual, en español y en inglés, tras cambiar una pantalla que sale en él. | [pruebas.md](pruebas.md#capturas-de-la-documentación) |

## Problemas al desarrollar

### Una vista falla tras cambiar de rama o de código

**Cómo se ve.** Un error de Blade que no cuadra con el código, como `Undefined variable` de una variable que ya no existe.

**Por qué.** Una vista compilada desde una versión anterior pasa por actual. `native:run` copia el `storage/` del repo en cada arranque, vistas compiladas incluidas, con fecha nueva. La app borra las vistas compiladas al arrancar, así que en ella no debería pasar; puede pasar en un `php artisan` lanzado desde el repo.

**Qué hacer.** `php artisan view:clear`, y reinicia la app si estaba abierta. Más en [desarrollo.md](#la-copia-de-storage).

### El log de la app está vacío o es antiguo

**Por qué.** Al arrancar, `native:run` sustituye los logs de la app por los del repo.

**Qué hacer.** Copia el log antes de reiniciar la app. Ver [desarrollo.md](#la-copia-de-storage).

### El panel responde 403

**Por qué.** Lo abriste fuera de [NativePHP](../glosario.md#nativephp): con `artisan serve` o un navegador sin el enlace del [modo navegador](../glosario.md#modo-navegador). El [panel](../glosario.md#panel) solo responde a las ventanas de la app (ver el [modelo de seguridad](../manual/seguridad.md#el-panel)).

**Qué hacer.** Abre la app con `php artisan native:run` o `composer native:dev`. Para usarlo en un navegador, activa `DOCKYARD_BROWSER_PANEL` y abre el enlace del log (ver [desarrollo.md](#abrir-el-panel-en-un-navegador)).

### «Unable to locate file in Vite manifest»

**Por qué.** Falta la interfaz compilada, o se compiló antes de añadir ese archivo.

**Qué hacer.** `npm run build`, o abre la app con `composer native:dev` para que [Vite](../glosario.md#vite) la sirva en caliente.

### Un test falla por un proceso o una petición sin simular

**Por qué.** `Tests\TestCase` bloquea todo proceso y toda petición HTTP que el test no haya simulado: es lo que impide que un test toque Docker o la red.

**Qué hacer.** Simula ese proceso con `fakeDocker()` y sus helpers (`certificateTools()`, `operationLaunches()`, `dockerCommand()`, `colimaCommand()`, `mkcertCommand()`) o esa petición con `Http::fake()`. Ver [pruebas.md](pruebas.md#lo-que-aísla-teststestcase).

### `composer setup` se para pidiendo PIE

**Por qué.** Lo primero que hace es instalar [PCOV](../glosario.md#pcov), y eso necesita [PIE](../glosario.md#pie).

**Qué hacer.** `brew install pie` y vuelve a ejecutar `composer setup`.

### Los tests de navegador fallan sin motivo aparente

**Por qué.** Cargan los assets compilados y Chromium: si falta alguno o los assets son de antes del cambio, fallan.

**Qué hacer.** `npm run build` y, una vez, `npx playwright install chromium`. [Pest](../glosario.md#pest) deja una captura del fallo en `tests/Browser/Screenshots`. Ver [pruebas.md](pruebas.md#tests-de-navegador).

## Commits

Las reglas de ramas y commits están en [CONTRIBUTING.md](../../CONTRIBUTING.md#commits). El hook `.githooks/commit-msg` las comprueba al hacer commit; `composer setup` lo activa, y si clonaste antes, `composer hooks`.

## Agentes de IA

Las reglas del repositorio para agentes de IA están en [AGENTS.md](../../AGENTS.md), versionado. Lo que genera [Laravel Boost](https://laravel.com/docs/boost) (las guías del ecosistema, los skills y el servidor MCP) no se versiona: cada clon lo genera una vez, eligiendo su agente:

```bash
php artisan boost:install
```

- `boost.json` y `.mcp.json` se versionan: todos reciben la misma configuración de Boost y los mismos servidores MCP. `CLAUDE.md`, `.claude/skills/` y `.agents/` se generan a partir de ellos y están en `.gitignore`. `composer update` los pone al día con `boost:update`.
- `AGENTS.md` solo tiene las reglas del repositorio. Boost escribe sus guías en `CLAUDE.md` (lo fija `config/boost.php`) y copia dentro de su bloque `.ai/guidelines/dockyard.md`, que importa `AGENTS.md` y dice que sus reglas mandan sobre las guías de Boost.
- El servidor MCP de la documentación de NativePHP (`nativephp-docs`) está en `.mcp.json`.
- No elijas en Boost un agente que escriba en `AGENTS.md`, como Codex: Codex ya lee las reglas en `AGENTS.md` tal cual. Si un bloque de Boost llega a `AGENTS.md`, no se versiona; y nunca escribas sus etiquetas en el texto de `AGENTS.md`: Boost toma la primera por el inicio de su bloque y sobrescribe todo lo que sigue (un test lo comprueba).
