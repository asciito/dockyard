# Empaquetado y publicación

Cómo se construye la app instalable de Dockyard, qué se comprueba antes de darla por buena y cómo se publica una versión. Sirve a quien prepara una versión; para abrir la app mientras la cambias, ver [desarrollo.md](desarrollo.md).

## Qué se construye

| | |
|---|---|
| Sistema | Solo macOS en Apple silicon (arm64), con macOS 15 o posterior. NativePHP no puede fijar la versión mínima en el paquete, así que la app comprueba la versión de macOS al arrancar y se cierra con un aviso en una anterior. |
| PHP | El de [`coyotito-mx/php-bin`](https://github.com/coyotito-mx/php-bin), con `posix` y `pcntl`, que el de NativePHP no trae (ver [desarrollo.md](desarrollo.md#php-con-posix-y-pcntl)). `composer php:fetch` descarga la versión fijada en `composer.json` y comprueba su SHA-256; [NativePHP](../glosario.md#nativephp) la mete en el paquete. Pasar a una versión nueva es cambiar allí la etiqueta y el SHA-256. |
| Instalables | Un DMG y un zip, en `nativephp/electron/dist/`. El zip lleva su `.blockmap` y es el que usa el actualizador; el DMG es para instalar a mano. |
| Firma | **Todavía sin firmar**: en otro Mac, macOS dice que la app está dañada. Ver [Firma y notarización](#firma-y-notarización). |

## Construir

```bash
composer native:build
```

Detén antes `npm run dev` o `composer native:dev`: el build reinstala `node_modules` y, con Vite en marcha, le cambia los archivos por debajo. El comando hace, en orden:

1. **`prebuild`** (`config/nativephp.php`): `composer php:fetch`, `npm ci --ignore-scripts` y `npm run build`, para que el paquete nunca lleve una interfaz vieja.
2. **`native:build mac arm64`**: NativePHP copia la app sin lo que excluye `cleanup_exclude_files`, instala Composer sin las dependencias de desarrollo, quita del `.env` las claves de `cleanup_env_keys` y construye con [Electron](../glosario.md#electron).
3. **`postbuild`**: `resources/dmg/build.sh` cambia el DMG de electron-builder por el de Dockyard ([siguiente apartado](#el-dmg)).
4. **`composer bundle:check`**: comprueba lo que lleva el paquete (siguiente apartado) y dice el tamaño del DMG y del zip.

La app construida queda en `nativephp/electron/dist/mac-arm64/Dockyard.app`. Es la única parte de `nativephp/` que se lee, para comprobar qué lleva el paquete.

## El DMG

NativePHP no deja configurar el DMG que hace electron-builder, así que el `postbuild` lo rehace con [dmgbuild](https://github.com/dmgbuild/dmgbuild) a partir de la app ya construida: una ventana de 540×380 con el fondo de Dockyard, la app a la izquierda y el acceso a Aplicaciones a la derecha. El zip no cambia. Sin `dmgbuild` en el `PATH`, el build falla y dice cómo instalarlo.

Todo está en `resources/dmg/`, que no entra en el paquete:

- `background.svg`: el fondo. Tras cambiarlo, se exporta a `background.png` (540×380) y `background@2x.png` (1080×760); `dmgbuild` junta las dos para las pantallas Retina.
- `settings.py`: el tamaño de la ventana y dónde va cada icono. Si mueves un icono, mueve también la flecha del fondo.
- `build.sh`: borra el DMG de electron-builder y su `.blockmap`, que solo sirve al actualizador, y crea el nuevo con el mismo nombre.

El Finder escribe los nombres de los iconos en negro en modo claro y en blanco en modo oscuro: la franja del fondo bajo los iconos tiene que contrastar con los dos.

## Qué comprueba `bundle:check`

Falla, con la lista de lo que sobra o falta, si:

- en la raíz de la app hay algo que no necesita en ejecución (solo admite `app`, `bootstrap`, `config`, `database`, `lang`, `public`, `resources`, `routes`, `stubs`, `storage`, `vendor`, `artisan`, `composer.json`, `composer.lock`, `LICENSE` y `.env`);
- dentro de una carpeta admitida queda algo que solo usa el desarrollo (`resources/css`, `resources/js`, `database/factories`, la galería de componentes y las clases de `BundleCheck` y `CommandTable`), o un `.DS_Store` o `Thumbs.db` fuera de `vendor/`;
- quedan `public/hot`, bases SQLite o archivos en `storage/` que no sean los de relleno;
- falta `public/build/manifest.json`;
- `vendor/` tiene dependencias de desarrollo;
- el `.env` lleva claves sensibles (`APP_KEY`, `*_TOKEN`, `*_PASSWORD`…), `APP_ENV`, `APP_DEBUG` o `DOCKYARD_*`;
- el PHP del paquete no es, byte a byte, el del zip de `php:fetch`.

Si falla por un archivo nuevo de desarrollo, se añade a `cleanup_exclude_files`; si es algo que la app necesita, a la lista de `App\Console\BundleCheck`. `tests/Feature/Console/BundleExcludesTest.php` exige que toda entrada de la raíz del repo que git no ignora, y todo lo de primer nivel que `.gitignore` ignora, esté en una de las dos listas y solo en una.

## Firma y notarización

La app todavía no se firma. Para firmarla hace falta:

1. Un certificado **«Developer ID Application»** en el llavero de inicio de sesión. Solo lo crea el titular de una cuenta del Apple Developer Program de pago: en Xcode, Settings → Accounts → el equipo de pago (no el «Personal Team») → Manage Certificates → **+**. `security find-identity -v -p codesigning` debe mostrarlo como válido.
2. En el `.env`, que nunca entra en el paquete con estas claves:

   ```dotenv
   NATIVEPHP_APPLE_ID=…
   NATIVEPHP_APPLE_ID_PASS=…   # una contraseña de app de account.apple.com, no la de la cuenta
   NATIVEPHP_APPLE_TEAM_ID=…
   ```

Con eso, `composer native:build` firma la app y la envía a [notarizar](../glosario.md#notarizacion). Sin ellos, el build sale sin firmar y lo dice («skipped macOS application code signing», «skipping notarizing»). En la CI, las mismas credenciales irán como secretos del repositorio.

## Actualizaciones

La app busca versiones nuevas en las versiones publicadas de GitHub (`asciito/dockyard`), con etiquetas `v<versión>` (`config/nativephp.php`, `updater`). Lee de cada versión el zip, su `.blockmap` y `latest-mac.yml`.

Está **apagada** hasta que la app esté firmada: macOS solo deja actualizarse a una app firmada, y encendida sin firma descargaría cada versión para fallar al instalarla. Al firmar, se enciende con `NATIVEPHP_UPDATER_ENABLED=true` en `.env.example` y en tu `.env`: el `.env` del paquete sale de ahí (la CI copia `.env.example`) y lleva esa clave, que `cleanup_env_keys` no quita, así que manda sobre el valor por defecto de `updater.enabled` (`false`). Con el actualizador encendido, el build genera también `latest-mac.yml`.

## Publicar una versión

El repositorio es privado hasta que la app esté completa, así que por ahora las versiones también lo son.

1. Sube la versión en `NATIVEPHP_APP_VERSION`, en `.env.example` y en tu `.env`. NativePHP solo migra la base de su copia cuando cambia la versión.
2. Construye en local, pasa la [lista de comprobación](#lista-de-comprobación-de-una-versión) sobre la app instalada desde el DMG y anota el tamaño en [Tamaños](#tamaños).
3. Fusiona en `main` y crea la etiqueta allí:

   ```bash
   git tag v0.3.0
   git push origin v0.3.0
   ```

4. El flujo `release.yml` comprueba que la etiqueta coincide con `NATIVEPHP_APP_VERSION` de `.env.example`, construye en un runner de macOS 15, pasa `bundle:check` y sube los instalables a una **versión en borrador** de esa etiqueta (unos 4 minutos). Si la versión ya existe, sustituye sus archivos.
5. Revisa el borrador en GitHub y publícalo a mano.

Para probar el build de la CI sin publicar nada, lanza **Release** a mano desde `main` (Actions → Release → Run workflow): construye y guarda los instalables un día como artefacto del flujo.

En un repositorio privado, los minutos de macOS en GitHub Actions cuentan diez veces contra la cuota de la cuenta: lanza los flujos solo cuando haga falta.

## Lista de comprobación de una versión

Se ejecuta sobre la app instalada desde el paquete, no desde el código.

1. La app abre y muestra el asistente en una instalación limpia.
2. `curl` al puerto local de la app desde una terminal devuelve 403.
3. El router arranca; un proyecto se registra, se inicia y abre con HTTPS de confianza.
4. La base está en `~/.dockyard/dockyard.sqlite` y el CLI instalado ve los mismos proyectos que la ventana.
5. Una operación en segundo plano termina y actualiza la ventana.
6. «Salir» desde la barra de menús detiene todo antes de cerrar.
7. Cerrar de golpe (⌘Q) detiene todo gracias al watchdog.
8. Mover la app de carpeta: el CLI avisa de que hay que reinstalarlo.
9. `bundle:check` pasa.
10. La app abre en otro Mac sin el aviso de «app dañada».
11. Los diálogos nativos (elegir carpeta, confirmar, avisos) abren en cada flujo que los usa, y siguen funcionando abiertos más de un minuto: las peticiones de la app no tienen límite de tiempo.
12. Instalar el CLI desde Ajustes pide la contraseña de administrador y deja `dockyard` en el PATH.
13. «Abrir Dockyard al iniciar sesión»: activarlo, cerrar sesión y volver a entrar abre Dockyard sin ventana, en la barra de menús, e inicia lo marcado. Con la app firmada y notarizada, el elemento aparece en Ajustes del Sistema → Ítems de inicio y quitarlo allí apaga la casilla.
14. En un equipo sin Docker: el asistente instala las herramientas y crea la máquina con los recursos elegidos, abriendo la app desde el Finder, sin el `PATH` de una terminal. Tras reiniciar el equipo, abrir Dockyard inicia la máquina sola.
15. En un Mac sin Homebrew, el asistente lo instala y macOS muestra su diálogo de permisos.
16. Con Docker Desktop u OrbStack cerrados, abrir Dockyard los abre e inicia los proyectos y complementos marcados para iniciarse al abrir.
17. Agregar un proyecto con su compose propio no se queda esperando una respuesta en el proceso en segundo plano, y la tarjeta provisional pasa a ser la del proyecto.
18. Agregar una carpeta sin compose que no es Laravel, WordPress ni Vite muestra «Esta carpeta necesita un compose» y no deja pulsar «Agregar proyecto».
19. Una operación lanzada con la ventana detrás avisa al terminar, y pulsar el aviso abre su vista.
20. Con la carpeta de datos dentro de iCloud Drive, Ajustes avisa en «Carpeta de datos».
21. Abrir la app firmada escribe sus cachés en `bootstrap/cache/` del paquete sin romper la firma, y la app abre aunque el usuario no pueda escribir en `/Applications`.

Probar el teardown (puntos 6 y 7) detiene el router real de la máquina: hazlo sabiendo eso, o en una máquina limpia.

## Pendiente de comprobar en la app firmada

Las versiones 0.1.0, 0.2.0 y 0.3.0 se construyeron sin firmar, así que la primera versión firmada pasa la lista completa. Hay puntos que nunca se han comprobado sobre una app empaquetada:

- Los que dependen de la firma: 10, 13 y 21. Con la firma se enciende también el actualizador (ver [Actualizaciones](#actualizaciones)).
- El DMG: la firma y la notarización de electron-builder cubren la app, que `build.sh` copia tal cual dentro del DMG, pero no el DMG que crea `build.sh`. Para que el DMG también vaya firmado y notarizado, `build.sh` tendrá que firmarlo, notarizarlo y graparle el ticket (`xcrun stapler staple`). Con el actualizador encendido, `latest-mac.yml` puede llevar el hash del DMG de electron-builder: hay que comprobarlo y, si lo lleva, actualizarlo.
- Los que solo se han comprobado en desarrollo o con los tests, o nunca: 11, 12 y del 15 al 20. El 16 se comprobó con Colima, no con Docker Desktop ni OrbStack; el 18, con los tests de Livewire y con `dockyard check` sobre carpetas reales; el 20, solo por la ruta, para no subir archivos a iCloud.

Con `native:run`, NativePHP respeta `NATIVEPHP_PHP_BINARY_PATH` y el PHP de la app tiene `posix` y `pcntl`, pero no se ha comprobado si vuelve a extraer el zip cuando este cambia. Con `native:build` sí: `bundle:check` falla si el PHP del paquete no es el del zip.

## Tamaños

En las unidades de 1024 que da `bundle:check`.

| Versión | Firmada | DMG | Zip |
|---|---|---|---|
| 0.1.0 (build del 2026-12-08) | No | 155,3 MB | 153,8 MB |
| 0.2.0 (build del 2026-12-14, DMG de `dmgbuild`) | No | 154,4 MB | 153,8 MB |
| 0.3.0 (build del 2026-12-27) | No | 154,3 MB | 153,9 MB |
