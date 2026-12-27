# Uso diario

Qué pasa cada día con Dockyard: al abrirlo, mientras vive en la barra de menús, cuando termina algo que lanzaste y al salir. Para quien ya pasó el [primer uso](primer-uso.md) y quiere saber qué hace la app sola y qué se queda en marcha.

## Al abrir Dockyard

Al abrirse, Dockyard muestra su ventana y pone su icono en la barra de menús y en el Dock. Si lo abrió macOS al iniciar sesión, se queda solo en la barra de menús (ver [Abrir al iniciar sesión](#abrir-al-iniciar-sesión)).

Después pone en marcha, en segundo plano y en este orden:

1. **Docker.** Si no responde, Dockyard abre tu motor (Docker Desktop, OrbStack, Rancher Desktop, o `colima start` con tu Colima) y lo espera hasta 2 minutos. Un motor que no reconoce, como un `DOCKER_HOST` a medida, no lo abre: solo lo espera. En [modo administrado](../glosario.md#modos-del-entorno), inicia la [máquina de Dockyard](../glosario.md#maquina-administrada) si estaba detenida.
2. **El [router](../glosario.md#router),** si está activado «Iniciar el router al abrir Dockyard» en Ajustes → Preferencias (lo está de fábrica; ver [ajustes](ajustes.md)).
3. **Los [complementos](../glosario.md#complemento) marcados** con [«Iniciar al abrir Dockyard»](../glosario.md#iniciar-al-abrir).
4. **Los [proyectos](../glosario.md#proyecto) marcados,** al final, porque suelen necesitar su base de datos.

Cada uno se inicia como si pulsaras su botón «Iniciar»: su tarjeta dice «Iniciando…» y lo puedes cancelar. Los servicios que [detuviste tú](proyectos.md#detener-un-solo-servicio) siguen detenidos. Uno que falla no para a los demás.

Si no hay nada que iniciar (el router no arranca al abrir, no hay nada marcado y usas tu propio Docker), Dockyard no hace nada de esto.

**Marcar qué se inicia.** Cada proyecto lleva «Iniciar al abrir Dockyard» en su pestaña General, y cada complemento, en su sección Ajustes. Está apagado de fábrica y se guarda al cambiarlo. Desde la terminal:

```bash
dockyard autostart              # el proyecto de la carpeta actual
dockyard autostart --addon=mysql
dockyard autostart shop --off   # deja de iniciarlo
```

**Antes de iniciar nada,** Dockyard comprueba lo que no puede faltar: el comando `docker` con Compose y Buildx o, en modo administrado, las herramientas de la máquina y que la máquina exista. Si algo falta, no inicia nada y abre el asistente en esa comprobación (ver [El asistente aparece al abrir Dockyard](solucion-de-problemas.md#el-asistente-aparece-al-abrir-dockyard)).

**Si lo vuelves a abrir justo después de salir,** espera hasta 2 minutos a que termine de detenerse todo antes de iniciar nada. Si no termina, no inicia nada y falla: «No terminó de detenerse todo en 2 minutos.»

Cómo funciona por dentro: [arquitectura/ciclo-de-vida.md](../arquitectura/ciclo-de-vida.md#el-arranque-automático).

### La capa de arranque

Mientras Docker no responde, la [capa de arranque](../glosario.md#capa-de-arranque) cubre la ventana con «Iniciando Dockyard» y el paso en que va:

| Paso | Texto |
|---|---|
| Esperar a que termine de salir la sesión anterior | «Esperando a que termine de detenerse todo…» |
| Abrir tu motor | «Abriendo Docker Desktop…» (u OrbStack, Colima, Rancher Desktop) |
| Iniciar la máquina de Dockyard | «Iniciando la máquina de Dockyard…» |
| Esperar a que Docker responda | «Esperando a Docker…» |

![Capa de arranque sobre la ventana: “Iniciando Dockyard”, esperando a Docker.](../imagenes/launch-layer.png)

1. **El paso actual.** Aquí, «Esperando a Docker…».
2. **«Seguir sin Docker».** Quita la capa y deja el arranque en segundo plano.

Se quita sola en cuanto Docker responde; el router y lo marcado siguen iniciándose debajo, cada uno con su estado. Lo normal es no verla: en modo administrado la máquina sigue en marcha al salir, así que Docker ya responde al volver a abrir.

- **«Ver registro»** despliega lo que va haciendo el arranque, también lo que escribe Colima. Está en `~/.dockyard/logs/launch.log`.
- **«Seguir sin Docker»** quita la capa hasta que vuelvas a abrir la ventana. El arranque sigue en segundo plano, y las vistas muestran el aviso «Docker no responde» hasta que responda.
- **Si falla,** el título pasa a «No se pudo iniciar Docker», con el motivo (por ejemplo, «Docker no respondió en 2 minutos.») y «Reintentar», que vuelve a empezar. Qué hacer: [Docker no se abrió o no respondió a tiempo](solucion-de-problemas.md#docker-no-se-abrió-o-no-respondió-a-tiempo).

Solo aparece al abrir: al iniciar o reiniciar la máquina desde Ajustes, el progreso se ve en el aviso de Docker y en su registro.

## La barra de menús

Cerrar la ventana no cierra Dockyard: sigue en la barra de menús. Pulsar su icono abre un panel:

- **Cabecera.** «Dockyard», que abre la ventana, y a la derecha el estado: «Router activo», «Router detenido», «Docker no responde» o el paso del arranque.
- **Proyectos.** Una fila por proyecto, con su estado. Pulsar la fila abre su sitio en el navegador. Al pasar por encima aparecen «Iniciar» o «Detener» y «›», que abre el proyecto en la ventana.
- **Complementos.** Una fila por complemento, con su tipo y su puerto. Pulsar la fila lo abre en la ventana; sus acciones abren su [consola web](../glosario.md#consola-web) en el navegador, si tiene, y lo inician o lo detienen.
- **Acciones de toda la app.** «Iniciar el router» o «Detener el router», y «Detener todo», que pide confirmación con un diálogo del sistema.
- **Accesos.** «Complementos…» y «Ajustes…» abren la ventana en esa sección.
- **«Salir».** A la derecha dice «detiene todo» si salir va a detener lo que esté en marcha (ver [Cerrar y salir](#cerrar-y-salir)).

![Panel de la barra de menús con el estado del router, los proyectos y los complementos.](../imagenes/menubar-panel.png)

1. **«Detener el router».** Lo detiene; con el router detenido, dice «Iniciar el router».
2. **Acciones rápidas de un proyecto.** Aparecen al pasar por encima: detener shop y «›», que abre sus detalles en la ventana.
3. **«Dockyard».** Abre la ventana; a la derecha, el estado («Router activo»).
4. **«Salir».** Con «detiene todo», porque salir detendrá lo que está en marcha.

Mientras una [operación](../glosario.md#operacion) está en curso, su fila dice qué hace («· Iniciando…») en lugar de sus acciones. Sin Docker, las acciones que lo necesitan desaparecen.

El clic secundario sobre el icono abre un menú corto: «Abrir Dockyard» y «Salir de Dockyard».

## Cuando termina una operación

Las acciones lentas (iniciar, detener, emitir un certificado, el router) corren en segundo plano: la app sigue respondiendo mientras tanto. Cuando terminan, te enteras así:

- **Con la ventana delante,** un mensaje breve en la esquina: «Se inició shop», o «No se pudo iniciar shop» con el motivo. Los de éxito se van solos; los de error se quedan hasta que los cierras.
- **En la vista del proyecto,** si falló, «La última operación falló» con el motivo y «Ver registro», hasta la siguiente operación. Si funcionó pero queda algo por resolver (un [aviso](../glosario.md#aviso), como que macOS aún no confía en la CA), «La última operación terminó con un aviso».
- **Con la ventana detrás o cerrada,** una notificación de macOS:

  | Resultado | Título | Texto |
  |---|---|---|
  | Terminó bien | «Se inició shop» | — |
  | Terminó con un aviso | «Se inició shop, con un aviso» | El aviso |
  | Falló | «No se pudo iniciar shop» | El motivo |

  Al pulsarla se abre la vista donde se ve el resultado: la pestaña Actividad del proyecto, el complemento o Ajustes.

No avisan las operaciones que lanzaste desde la terminal, las que cancelaste, las capturas automáticas de [miniaturas](../glosario.md#miniatura), ni quitar un proyecto o eliminar un complemento cuando sale bien. Del arranque solo se avisa si algo falló: «No se pudo iniciar todo al abrir Dockyard», que al pulsarla abre Proyectos.

El registro de cada operación está en la pestaña Actividad del proyecto, en la sección «Registro» del complemento y en `~/.dockyard/logs/`. Guarda solo la última ejecución.

Cómo funciona por dentro: [arquitectura/operaciones.md](../arquitectura/operaciones.md#al-terminar).

## Cancelar una operación

Mientras corre una operación de un proyecto o de un complemento, la tarjeta Actividad lleva «Cancelar operación»: en el proyecto, en su pestaña Actividad; en el complemento, en su sección «Registro». Pide confirmación: «¿Cancelar la operación en curso de shop?». «Dejar que termine» cierra el diálogo sin hacer nada.

![Pestaña Actividad de shop mientras arranca, con el registro de la operación en vivo.](../imagenes/project-activity.png)

1. **La operación en curso.** Qué hace y desde cuándo («Iniciando · hace 12 segundos»), con «En curso».
2. **El registro en vivo.** «Registro de shop», con «Pausar» y «Copiar».
3. **«Cancelar operación».** Pide confirmación antes de cancelar.

Desde la terminal:

```bash
dockyard cancel                # la del proyecto de la carpeta actual
dockyard cancel shop
dockyard cancel --addon=mysql
```

Lo que la operación ya hizo no se deshace: un proyecto puede quedar con la mitad de sus contenedores en marcha, y su estado lo dice («Parcial»). Vuelve a iniciarlo o detenlo después.

Las operaciones de toda la app (el router, «Detener todo», salir) no se cancelan: detener todo tiene que terminar al salir. Confiar en la CA e instalar el comando `dockyard` esperan a un diálogo de macOS que ya tiene su «Cancelar».

Si una operación parece no terminar nunca, mira [Una operación no termina](solucion-de-problemas.md#una-operación-no-termina).

Cómo funciona por dentro: [arquitectura/operaciones.md](../arquitectura/operaciones.md#cancelar).

## Abrir al iniciar sesión

Con «Abrir Dockyard al iniciar sesión» marcado en Ajustes → Preferencias, macOS abre Dockyard al iniciar sesión, sin ventana: se queda en la barra de menús e inicia lo marcado, como en [Al abrir Dockyard](#al-abrir-dockyard). Está desmarcado de fábrica y se guarda con «Guardar cambios».

- La casilla dice lo que dice macOS: si quitas Dockyard en Ajustes del Sistema → General → Ítems de inicio, sale desmarcada.
- Solo funciona con la app instalada. Si la mueves de carpeta, desmarca y vuelve a marcar la casilla.

Si no se abre, mira [Dockyard no se abre al iniciar sesión](solucion-de-problemas.md#dockyard-no-se-abre-al-iniciar-sesión).

## Cerrar y salir

Cerrar la ventana no detiene nada: Dockyard sigue en la barra de menús. Salir sí, salvo que lo desactives.

**Salir desde la barra de menús** («Salir» en el panel o «Salir de Dockyard» en su menú) detiene todo antes de cerrar la app:

1. El icono dice «Saliendo…» y la fila «Salir», «Deteniendo todo y saliendo…». Las ventanas muestran el progreso.
2. Cuando todo se ha detenido, la app se cierra.
3. Si algo falla, si detener todo tarda más de 3 minutos o si la app no se cierra después, la salida se cancela: Dockyard sigue abierto y una notificación «Dockyard sigue abierto» dice por qué. Puedes volver a salir.

Si no hay nada en marcha, la app se cierra al momento.

**⌘Q, salir desde el Dock, cerrar sesión o un fallo** cierran la app al momento. Lo que estaba en marcha se detiene después, en segundo plano, con la app ya cerrada.

**Qué se detiene.** El [teardown](../glosario.md#teardown) ejecuta `docker compose down` en cada proyecto y cada complemento registrados que tengan contenedores, y detiene el router. También cancela un arranque que siguiera en curso.

- No borra nada: ni volúmenes, ni el registro, ni tus carpetas. Al volver a iniciar un proyecto o un complemento, sigue donde estaba.
- Lo que no es de Dockyard (un `docker compose up` que lanzaste tú en otra carpeta, otros contenedores) no se toca.
- Si Docker no responde, no hace nada.
- **La máquina de Dockyard sigue en marcha.** En modo administrado se detienen los contenedores, pero no la máquina: así, al volver a abrir, Docker ya responde. Para detenerla, ve a Ajustes → «Entorno de contenedores» (ver [Docker](docker.md)).

Al volver a abrir Dockyard solo se inician el router y lo marcado; lo demás, a mano.

**Que no se detenga nada al salir.** Desmarca «Detener todo al cerrar Dockyard» en Ajustes → Preferencias. Así, al salir por cualquier camino, tus proyectos siguen en marcha con la app cerrada.

**Detener todo sin salir.** «Detener todo» en el panel de la barra de menús o en Ajustes → «Mantenimiento», y `dockyard teardown` en la terminal, hacen lo mismo con la app abierta. En la app, antes confirman: «¿Detener todo?»; el comando no pregunta.

Cómo funciona por dentro: [arquitectura/ciclo-de-vida.md](../arquitectura/ciclo-de-vida.md#salir).
