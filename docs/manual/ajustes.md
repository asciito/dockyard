# Ajustes

Qué hay en la pantalla **Ajustes**, tarjeta a tarjeta y en el orden en que aparecen: qué hace cada opción, su valor por defecto y su clave de `dockyard config`, si la tiene. Al final, qué editores, terminales y clientes de base de datos puede abrir Dockyard. Sirve a quien quiere ajustar Dockyard a su gusto, desde la app o desde la terminal.

Los ajustes se guardan en `config.json`, dentro del [home de Dockyard](../glosario.md#home-de-dockyard) (ver [datos y respaldo](datos-y-respaldo.md)). La app y el comando `dockyard` comparten ese archivo: lo que cambias en uno se ve en el otro al momento.

## Entorno

Lo que Dockyard necesita para enrutar `*.localhost` a tus contenedores. Cada fila es una [comprobación de entorno](../glosario.md#comprobacion-de-entorno) con su estado y, si algo falta, el botón que lo arregla. Qué revisa cada una y qué hacer si falla está en [Las comprobaciones](primer-uso.md#las-comprobaciones).

![Tarjeta Entorno con las comprobaciones del sistema, la autoridad certificadora local y el comando dockyard.](../imagenes/settings-environment.png)

1. **Las comprobaciones.** Una fila por comprobación, con su estado.
2. **«Autoridad certificadora local».** Con «Quitar confianza», «Renovar…» y «Eliminar…»; «Confiar…» no sale porque macOS ya confía en ella.
3. **«Comando dockyard».** Con «Instalar…» mientras no está instalado.
4. **«Abrir el asistente».** Vuelve a abrir el asistente de primer uso.

| Texto en la interfaz | Qué hace |
|---|---|
| Volver a comprobar | Repite todas las comprobaciones. |
| Actualizar herramientas… | Actualiza con Homebrew las herramientas que instaló Dockyard. Solo aparece si hay alguna que actualizar. Con la [máquina de Dockyard](../glosario.md#maquina-administrada), lo que corre en ella se detiene y vuelve a iniciar. |
| Abrir el asistente | Abre el [asistente](../glosario.md#asistente) de primer uso (ver [primer uso](primer-uso.md)). |
| Puertos del router → Cambiar puertos | Lleva a los puertos de [Preferencias](#preferencias). |
| Autoridad certificadora local | «Crear CA», «Confiar…», «Quitar confianza», «Renovar…» y «Eliminar…» la [CA local](../glosario.md#ca-local) (ver [HTTPS y dominios](https-y-dominios.md#la-ca-local-y-la-confianza)). |
| Comando dockyard | «Instalar…» o «Reinstalar…» el comando de la terminal (ver [CLI](cli.md#instalar-el-comando)). |
| Router ([Caddy](../glosario.md#caddy)) | Su estado, con «Registro», «Recargar», «Detener» o «Iniciar». |
| Carpeta de datos | Dónde está. «Mostrar» la abre en Finder, con `config.json` seleccionado. Avisa si está en una carpeta que sincroniza iCloud u otro servicio, o en un volumen de red. |

## Entorno de contenedores

Qué Docker usa Dockyard: el tuyo o su propia máquina de [Colima](../glosario.md#colima). Los dos modos, los recursos de la máquina y sus carpetas compartidas están explicados en [Docker](docker.md); cómo se ve la tarjeta con la máquina en uso, en [Iniciar, detener y reiniciar](docker.md#iniciar-detener-y-reiniciar).

| Texto en la interfaz | Clave de `dockyard config` | Por defecto | Efecto |
|---|---|---|---|
| Cambiar… (¿Qué Docker usa Dockyard?) | — | Usar mi Docker | «Usar mi Docker» o «Que Dockyard use el suyo». Lo que corre en el Docker que dejas se detiene, y los datos de los [complementos](../glosario.md#complemento) no pasan al otro. |
| Máquina de Dockyard | — | — | Solo con la máquina de Dockyard: su estado y los botones para iniciarla, detenerla o reiniciarla. Si existe pero no la usas, «Eliminar…». |
| CPU, Memoria (GB), Disco (GB) | — | Los propuestos para tu Mac | Los recursos de la máquina, cada uno entre su mínimo y su máximo (ver [Recursos](docker.md#recursos)). |
| Carpetas compartidas | — | — | Las carpetas de tu Mac que ve la máquina. «Añadir carpeta…» suma otra. |
| Aplicar… | — | — | Reinicia la máquina con los valores nuevos: los [proyectos](../glosario.md#proyecto), los complementos y el router se detienen y vuelven a iniciar. |

Esta tarjeta solo se cambia desde la app: el comando `dockyard` no administra el entorno de contenedores.

## Preferencias

Se guardan con «Guardar cambios».

![Tarjeta Preferencias con los puertos del router, las apps para abrir proyectos, las miniaturas y las opciones de inicio y cierre.](../imagenes/settings-general.png)

1. **«Puerto HTTP» y «Puerto HTTPS».** Los puertos del router.
2. **Las apps** (tres recuadros). «Editor», «Terminal» y «Cliente de base de datos».
3. **«Miniaturas de los sitios».** Cada cuántos minutos se vuelve a capturar un sitio.
4. **Las casillas.** «Abrir Dockyard al iniciar sesión», «Iniciar el router al abrir Dockyard», «Detener todo al cerrar Dockyard», «HTTPS por defecto» y «Exponer en la red local».

| Texto en la interfaz | Clave de `dockyard config` | Por defecto | Efecto |
|---|---|---|---|
| Puerto HTTP | `http_port` | 80 | Puerto en el que el [router](../glosario.md#router) sirve los sitios por HTTP. De 1 a 65535 y distinto del de HTTPS. |
| Puerto HTTPS | `https_port` | 443 | Puerto en el que el router sirve los sitios por HTTPS. De 1 a 65535 y distinto del de HTTP. |
| Editor | `editor` | El primero instalado | Abre la carpeta del proyecto y los archivos de configuración personalizados (ver [Aplicaciones](#aplicaciones)). |
| Terminal | `terminal` | El primero instalado | Abre la carpeta del proyecto (ver [Aplicaciones](#aplicaciones)). |
| Cliente de base de datos | `database_client` | El primero instalado | Abre la conexión de los complementos de bases de datos (ver [Aplicaciones](#aplicaciones)). |
| Miniaturas de los sitios | `thumbnail_interval` | 10 | Cada cuántos minutos se vuelve a capturar la [miniatura](../glosario.md#miniatura) de un sitio que responde. De 0 a 1440; 0 las desactiva. |
| Abrir Dockyard al iniciar sesión | — | Desactivado | Dockyard se abre al iniciar sesión, en la barra de menús y sin ventana, e inicia lo que marcaste. Solo funciona con la app instalada. Lo guarda macOS, no `config.json` (ver [uso diario](uso-diario.md)). |
| Iniciar el router al abrir Dockyard | `start_router_on_launch` | Activado | Levanta Caddy al abrir la app. |
| Detener todo al cerrar Dockyard | `teardown_on_quit` | Activado | Al salir, detiene cada proyecto, complemento y el router. Desactivado, siguen corriendo con la app cerrada. Cerrar la ventana no detiene nada (ver [Cerrar y salir](uso-diario.md#cerrar-y-salir)). |
| HTTPS por defecto | `https_by_default` | Activado | Los proyectos nuevos se registran con certificado local. |
| Exponer en la red local | `expose_to_network` | Desactivado | Otros dispositivos de tu red llegan a los sitios por la IP de este Mac. Desactivado, los sitios solo responden en este Mac (ver [HTTPS y dominios](https-y-dominios.md)). |

- **Cambiar un puerto o «Exponer en la red local»** vuelve a publicar todos los sitios en segundo plano y, si el router está en marcha, lo reinicia.
- **Editor, terminal y cliente.** Cada lista muestra la app que se usa ahora, elegida o detectada. Al guardar, esa elección queda fija: si después instalas otra, Dockyard sigue usando la guardada.

## Apariencia

![Tarjetas Apariencia e Idioma.](../imagenes/settings-appearance.png)

1. **«Apariencia».** «Claro», «Oscuro» o «Sistema».
2. **«Idioma».** «Español», «English» o «Sistema» (ver [Idioma](#idioma)).

| Texto en la interfaz | Clave de `dockyard config` | Por defecto | Efecto |
|---|---|---|---|
| Claro, Oscuro o Sistema | — | Sistema | El modo de color de las ventanas. Con «Sistema», sigue el de macOS. Se aplica al momento, a la ventana y a la barra de menús, y se guarda en este Mac, no en `config.json`. |

## Idioma

| Texto en la interfaz | Clave de `dockyard config` | Por defecto | Efecto |
|---|---|---|---|
| Español, English o Sistema | `locale` (`es`, `en` o `auto`) | Sistema (`auto`) | El idioma de la interfaz. Con «Sistema», el de macOS si es español o inglés; si no, español. Se guarda al elegirlo y la ventana se recarga en el idioma nuevo. |

El comando `dockyard` y los registros siguen en inglés, elijas el idioma que elijas.

## Mantenimiento

| Texto en la interfaz | Qué hace |
|---|---|
| Detener todos los proyectos y complementos → Detener todo | Detiene cada proyecto registrado y cada complemento, y luego el router. Pregunta antes. No está disponible si Docker no responde. Es lo mismo que `dockyard teardown`. |
| Registro de Dockyard → Mostrar | Abre en Finder la carpeta donde la app anota lo que falla sin esperarlo (`laravel.log`). Sirve para reportar un problema. |

## Volúmenes sin dueño

Los datos que dejaron en Docker los complementos y los proyectos con [compose generado](../glosario.md#compose-generado) al quitarlos sin borrarlos. La tabla dice cada [volumen sin dueño](../glosario.md#volumen-sin-dueno) y quién lo dejó; «Eliminar…» borra uno y «Eliminar todos…», todos. Los dos preguntan antes. La tabla se actualiza al terminar un borrado; si quitaste volúmenes desde la terminal, «Volver a comprobar» la pone al día. Cuándo conviene borrarlos, cómo recuperarlos y cómo se ve la tabla, en [datos y respaldo](datos-y-respaldo.md#volúmenes-sin-dueño).

## Desde la terminal

`dockyard config` muestra y cambia los mismos ajustes que la columna «Clave de `dockyard config`»:

```bash
dockyard config                         # todos, con su valor
dockyard config get http_port           # uno
dockyard config set http_port 8080      # cambiarlo
dockyard config set editor zed
dockyard config set teardown_on_quit off
dockyard config list --json
```

- Los ajustes de sí o no aceptan `true` o `false`, `on` u `off`, `yes` o `no`, y `1` o `0`.
- Los valores se comprueban igual que en la app: un puerto fuera de rango o un editor que no está en la lista se rechazan y no se guarda nada.
- `editor`, `terminal` y `database_client` muestran `(the first installed)` mientras no elijas ninguno. Desde la terminal no se vuelve a ese valor una vez elegido.
- Cambiar un puerto o `expose_to_network` vuelve a publicar los sitios, como en la app. Si el router no acepta el cambio, el ajuste queda guardado pero `dockyard config set` termina con error (código 1); si la app está trabajando en el router, falla sin guardar nada.
- Lo que solo cambia la app no está: el entorno de contenedores, la máquina, el asistente, la apariencia y «Abrir Dockyard al iniciar sesión».

## Aplicaciones

Dockyard abre tres tipos de apps de tu Mac: el editor, la terminal y el [cliente de base de datos](../glosario.md#cliente-de-base-de-datos). Cada lista es cerrada: solo se puede elegir una de estas.

| Tipo | Apps, en orden (valor para `dockyard config`) |
|---|---|
| Editor | Visual Studio Code (`code`), Cursor (`cursor`), Windsurf (`windsurf`), Zed (`zed`), Sublime Text (`subl`), PhpStorm (`phpstorm`) |
| Terminal | iTerm2 (`iterm`), Ghostty (`ghostty`), Warp (`warp`), Terminal (`terminal`) |
| Cliente de base de datos | TablePlus (`tableplus`), Sequel Ace (`sequel-ace`), Postico 2 (`postico`) |

- **Si no eliges ninguna**, gana la primera de la lista que esté instalada. Dockyard la busca en `~/Applications`, `/Applications`, `/Applications/Setapp`, `/Applications/Utilities` y `/System/Applications/Utilities`.
- **Si no hay ninguna instalada**, usa Visual Studio Code, Terminal y TablePlus.
- **Si la app elegida no está instalada**, Dockyard te lo dice al intentar abrirla y te pide elegir otra en Ajustes. Con el cliente de base de datos, te ofrece además descargarlo de su sitio oficial.
- **El editor** se abre con su comando (`code`, `zed`…) si lo tienes instalado; si no, con su app.
- **Cada cliente abre unos tipos de complemento**: TablePlus, MySQL, MariaDB, PostgreSQL y Redis; Sequel Ace, MySQL y MariaDB; Postico 2, PostgreSQL (ver [complementos](complementos.md#abrir-en-un-cliente-de-base-de-datos)).
