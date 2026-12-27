# Primer uso

Qué hace el [asistente](../glosario.md#asistente) que aparece la primera vez que abres Dockyard, qué instala según el Docker que elijas y qué significa cada comprobación. Sirve a quien acaba de [instalar](instalacion.md) Dockyard y a quien quiere saber por qué una comprobación sale en rojo o en amarillo.

## Qué hace el asistente

La primera vez que abres Dockyard, la ventana muestra el asistente «Preparar Dockyard» en lugar de tus proyectos. En unos pocos pasos:

- comprueba qué Docker tiene el Mac y te deja elegir cuál usa Dockyard;
- si eliges la máquina de Dockyard, te deja decir con qué recursos se crea;
- te enseña la lista exacta de lo que falta y lo instala con Homebrew cuando lo aceptas;
- comprueba el resto: puertos, nombres `.localhost`, la [CA local](../glosario.md#ca-local) y el comando `dockyard`.

No tienes que abrir una terminal. Nada se instala sin que lo confirmes, y la contraseña de administrador, cuando hace falta, la pide macOS, no Dockyard. Mientras no lo terminas, la ventana siempre lleva al asistente; la barra de menús funciona como siempre.

## Paso a paso

Un indicador de pasos al lado (o encima, en una ventana estrecha) dice dónde estás. Los pasos ya hechos llevan de vuelta a ellos, y volver atrás no deshace nada.

### Bienvenida

«Te damos la bienvenida a Dockyard». Pulsa «Empezar»: Dockyard comprueba el Mac («Comprobando este Mac…»).

![Bienvenida del asistente de configuración con el botón Empezar.](../imagenes/onboarding-welcome.png)

1. **«Empezar».** Comprueba el Mac y pasa al primer paso.

### Docker

«¿Qué Docker usa Dockyard?». Dos opciones, según lo que encontró:

![Paso Docker del asistente: “¿Qué Docker usa Dockyard?” con sus dos opciones.](../imagenes/onboarding-docker.png)

1. **Indicador de pasos.** «Paso 1 de 4»: Docker, Compartir, Instalar y Comprobaciones, con el estado de cada uno.
2. **«Usar mi Docker».** Elegida de antemano cuando tu Docker responde; su descripción dice sus CPU y su memoria.
3. **«Que Dockyard use el suyo».** La máquina de Dockyard.
4. **«Continuar».** Pasa al paso siguiente con la opción elegida.

- **«Usar mi Docker»**: Docker Desktop, OrbStack, Rancher Desktop o tu Colima, tal cual. Dockyard solo instala mkcert.
- **«Que Dockyard use el suyo»**: una máquina de [Colima](../glosario.md#colima) propia, que solo usa Dockyard. Se instala con Homebrew.

| Lo que encuentra | Qué ofrece |
|---|---|
| Un Docker que responde y tiene Compose y Buildx | Las dos, con «Usar mi Docker» elegida. Dice sus núcleos y su memoria y, si tiene menos de 2 CPU o de 4 GB, avisa de que se queda corto para un proyecto con su base de datos. |
| Docker, pero no responde | Las dos, sin ninguna elegida: inícialo y elige «Usar mi Docker», o deja que Dockyard use el suyo. |
| Ningún Docker | Solo la máquina de Dockyard. |
| Un Mac que no llega al mínimo de la máquina | Solo «Usar mi Docker», con el motivo. |

Si tienes Docker y eliges la máquina de Dockyard, el asistente avisa: «Tendrás dos Docker a la vez: cada uno ocupa su memoria, y si el tuyo usa los puertos 80 o 443, el router no podrá usarlos.»

Qué es cada modo, qué motores sirven y cómo cambiar de modo después: [Docker](docker.md).

### Recursos

Solo con la máquina de Dockyard. «Recursos de la máquina»: CPU, memoria y disco, con el valor propuesto ya puesto y el rango de tu Mac bajo cada campo. Puedes seguir con lo propuesto. Los valores, los límites y cómo cambiarlos después están en [Recursos](docker.md#recursos).

### Compartir

«¿Vas a compartir proyectos en internet?». Elige qué túneles instala Dockyard para [compartir un proyecto](proyectos.md#compartir-en-internet): Cloudflare Tunnel, ngrok, los dos o ninguno. Es opcional.

![Paso Compartir del asistente: Cloudflare Tunnel y ngrok, para elegir uno, los dos o ninguno.](../imagenes/onboarding-sharing.png)

1. **«Túneles».** Uno que ya está en tu Mac sale marcado, con «Ya está instalado.»
2. **«Continuar».** Pasa a Instalar con lo que elegiste. Sin marcar ninguno también sigue.

Con uno instalado, Dockyard comparte siempre con ese; con los dos, lo eliges cada vez que compartes.

### Instalar

«Falta algo» lista, en rojo, lo que hace falta y no está. Si no falta nada, el paso queda como «Omitido» y el asistente pasa a las comprobaciones.

![Paso Instalar del asistente: lo que falta, con el botón Instalar….](../imagenes/onboarding-install.png)

1. **Lo que falta.** Lo que Dockyard instalará; aquí, Homebrew, mkcert y el túnel elegido.
2. **«Instalar…».** Enseña el plan y pide confirmación antes de instalar nada.
3. **«Cambiar de Docker».** Vuelve al paso Docker.

1. «Instalar…» abre «¿Instalar lo que falta?» con lo que hará Dockyard, en orden. Por ejemplo:
   1. «Instalar Homebrew con su paquete oficial. macOS pide la contraseña de administrador.»
   2. «Instalar con Homebrew: colima, docker, docker-compose, docker-buildx, mkcert, nss.»
   3. «Crear la máquina de Dockyard con 4 CPU, 4 GB de memoria y 100 GB de disco, e iniciarla.»
2. «Instalar» lo pone en marcha. El paso pasa a «Instalando», con el paso actual («Paso 2 de 3: …») y el registro en vivo debajo. Los túneles van al final: si uno falla, lo demás ya está instalado.
3. «Cancelar instalación» lo detiene después de confirmarlo. Lo que ya se instaló se queda.
4. Si algo falla, el paso dice «No se pudo instalar» con el motivo. «Reintentar» instala solo lo que sigue faltando; «Atrás» vuelve a la lista. Qué mirar: [No se pudo instalar](solucion-de-problemas.md#no-se-pudo-instalar).

Lo que Dockyard no puede instalar por ti, como un Docker tuyo sin Compose, lleva «Volver a comprobar» en su fila: arréglalo y púlsalo. «Cambiar de Docker» vuelve al paso Docker.

### Comprobaciones

«Casi listo» lista todas las comprobaciones que aplican a tu modo, también las que pasan. Lo que queda en amarillo no impide usar Dockyard: puedes resolverlo con los botones de cada fila («Crear CA», «Confiar…», «Instalar…» del comando `dockyard`) o más tarde, en Ajustes.

Esta captura es del asistente abierto de nuevo, sin nada que instalar: por eso el indicador marca Instalar como «Omitido».

![Último paso del asistente, con las comprobaciones: todas correctas salvo el comando dockyard.](../imagenes/onboarding-checks.png)

1. **Una comprobación que pasa.** «Autoridad certificadora local», en verde.
2. **Un aviso con su arreglo.** «Comando dockyard», en amarillo, con «Instalar…».
3. **«Terminar».** Cierra el asistente.

«Terminar» guarda que el asistente se completó, abre tus proyectos e inicia el [router](../glosario.md#router) y lo que marcaste para iniciarse al abrir Dockyard. El asistente no vuelve a aparecer solo, salvo que al abrir Dockyard falte algo imprescindible (ver [Las comprobaciones](#las-comprobaciones)).

## Qué se instala según el modo

Dockyard instala con Homebrew solo lo que falta, de una lista fija de [fórmulas](../glosario.md#formula-de-homebrew):

| Modo | Qué instala Dockyard |
|---|---|
| Con tu Docker | Homebrew, si no está, y `mkcert` y `nss` para los certificados |
| Con la máquina de Dockyard | Homebrew, si no está, `colima`, `docker`, `docker-compose`, `docker-buildx`, `mkcert` y `nss`, y crea la máquina con los recursos que elijas |
| Con cualquiera, si los eliges en el paso [Compartir](#compartir) | `cloudflared`, `ngrok` o los dos |

- **Homebrew** se instala con el paquete oficial de su última versión. macOS lo instala solo si Apple lo notarizó, después de pedir la contraseña de administrador.
- **[mkcert](../glosario.md#mkcert)** emite los certificados; **[nss](../glosario.md#nss)** hace que Firefox confíe en la CA local.
- **Con tu Docker**, Dockyard no instala, actualiza ni reconfigura tu Docker.
- **Versiones mínimas.** Dockyard necesita Compose 2.24.4, Buildx 0.17.0, Colima 0.9.0 y mkcert 1.4.4 o posteriores. Si una fórmula de la lista es más antigua, el plan la actualiza, aunque la instalaras tú, y lo dice antes de que aceptes: «Actualizar con Homebrew a la versión que necesita Dockyard: …». Si es tu Docker el que trae un Compose o un Buildx antiguo, Dockyard no lo toca: actualízalo tú o usa la máquina de Dockyard.
- **Actualizar después.** Dockyard apunta en `~/.dockyard/homebrew.json` las fórmulas que instaló él. Ajustes → «Entorno» → «Actualizar herramientas…» actualiza solo esas; lo que instalaste por tu cuenta no cambia. Con la máquina de Dockyard, actualizar Colima puede reiniciarla: lo que esté en marcha se detiene y vuelve a iniciarse.

Para quitarlo todo, ver [Desinstalar](instalacion.md#desinstalar).

## Las comprobaciones

Las [comprobaciones de entorno](../glosario.md#comprobacion-de-entorno) son las mismas en el asistente, en Ajustes → «Entorno» y en `dockyard doctor`, en este orden. Cada una aplica a un modo o a los dos ([modos del entorno](../glosario.md#modos-del-entorno)); las que no aplican no se muestran.

| Comprobación | Modo | Qué se espera | Si no se cumple |
|---|---|---|---|
| Tu Docker | Tu Docker | El comando `docker`, con Compose y Buildx en la versión mínima | Falla. Instala o actualiza tu Docker, o pasa a la máquina de Dockyard. |
| Recursos de tu Docker | Tu Docker | Al menos 2 CPU y 4 GB de memoria para los contenedores | Aviso, con la opción de pasar a la máquina de Dockyard. Se sabe cuando Docker responde. |
| Homebrew | Los dos | Instalado | Falla. Dockyard lo instala con su paquete oficial; macOS pide la contraseña. |
| Herramientas de la máquina de Dockyard | Máquina de Dockyard | `colima`, `docker`, `docker-compose` y `docker-buildx`, instalados con Homebrew y al día | Falla. Dockyard las instala o las actualiza. |
| mkcert | Los dos | `mkcert` y `nss`, instalados con Homebrew | Falla. Dockyard los instala o los actualiza. |
| Máquina de Dockyard | Máquina de Dockyard | Creada; dice sus CPU, memoria y disco | Falla. Dockyard la crea con los recursos elegidos. |
| Docker en marcha | Los dos | Tu Docker responde, o la máquina de Dockyard está en marcha | Con tu Docker, inícialo tú. Con la máquina, Dockyard la inicia o, si no existe, la crea. |
| Puertos del router | Los dos | 80 y 443 (o los que elegiste) libres, o usados por el router | Aviso, con el programa que ocupa cada puerto y su PID. Usa otros puertos en Ajustes → «Preferencias» («Cambiar puertos» en la tarjeta «Entorno»). |
| Nombres .localhost | Los dos | El sistema resuelve `*.localhost` a `127.0.0.1`, sin tocar `/etc/hosts` | Aviso. Dockyard no puede arreglarlo: ver [`*.localhost` no resuelve](solucion-de-problemas.md#localhost-no-resuelve). |
| Autoridad certificadora local | Los dos | Creada y de confianza para macOS | Aviso. «Crear CA» la crea; «Confiar…» pide a macOS que confíe, con su propio diálogo. Ver [La CA local y la confianza](https-y-dominios.md#la-ca-local-y-la-confianza). |
| Comando dockyard | Los dos | Instalado en `/usr/local/bin/dockyard` y de esta app | Aviso. «Instalar…» lo instala; «Reinstalar…» lo sustituye si es de otra versión o apunta a una app movida. Ver [Instalar el comando](cli.md#instalar-el-comando). |

**Qué impide seguir.** Las que fallan (en rojo) se arreglan en el paso Instalar, y el asistente no sigue hasta que pasan: tu Docker, Homebrew, las herramientas, mkcert y la máquina. «Docker en marcha» se ve en el último paso y no impide terminar. Los avisos (en amarillo) nunca impiden nada.

**Al abrir Dockyard**, antes de iniciar nada, se repiten las imprescindibles: con tu Docker, «Tu Docker»; con la máquina de Dockyard, sus herramientas y que la máquina exista. Si alguna falla, Dockyard no inicia nada y abre el asistente en esa comprobación, aunque ya lo hubieras terminado (ver [El asistente aparece al abrir Dockyard](solucion-de-problemas.md#el-asistente-aparece-al-abrir-dockyard)).

## Volver a abrir el asistente

Ajustes → «Entorno» → «Abrir el asistente». Abierto de nuevo, no pregunta el modo: empieza por lo que falte y, si no falta nada, va directo a «Casi listo». Para instalar un túnel, pulsa «Compartir» en el indicador de pasos. El modo se cambia en Ajustes (ver [Cambiar de modo](docker.md#cambiar-de-modo)).

También se abre solo en dos casos: cuando al abrir Dockyard falta algo imprescindible, y cuando pasas a la máquina de Dockyard desde Ajustes sin haberla creado («Crear la máquina…» o «Cambiar…»), para elegir sus recursos e instalar lo que haga falta.

## `dockyard doctor`

Desde la terminal, `dockyard doctor` hace las mismas comprobaciones, con los mismos estados:

```bash
dockyard doctor
dockyard doctor --json
```

- Dice el modo, el estado de la máquina de Dockyard si la usas y cada comprobación con su marca: `✓` pasa, `!` aviso, `✗` falla, `–` no aplica. Como todo el CLI, en inglés.
- **Solo lee.** Si algo falla, termina con «Dockyard lacks something it needs. Open Dockyard to fix it: Settings → Environment.»: instalar y crear la máquina solo se hace desde la app.
- **Código de salida:** 1 si alguna comprobación falla; 0 si todo pasa o solo hay avisos. Útil en un script.
- `--json` da lo mismo en JSON: `mode`, `machine`, `ready`, la lista `checks`, `edited_stubs` y `node_as_root`.
- Si editaste alguna [definición de los contenedores](personalizacion.md#las-definiciones-de-los-contenedores), dice cuáles: Dockyard no las actualiza.
- Si un servicio de tus proyectos ejecuta Node como `root` en la carpeta del proyecto, dice cuál: npm y Composer pueden [quedarse sin permiso](solucion-de-problemas.md#npm-o-composer-no-tienen-permiso).

Más órdenes del CLI: [CLI](cli.md#órdenes).

Cómo funcionan por dentro la comprobación al abrir y la recuperación de la máquina: [ciclo-de-vida.md](../arquitectura/ciclo-de-vida.md).
