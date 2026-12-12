# Docker

Qué Docker usa Dockyard: el tuyo o una máquina propia, qué motores sirven, cómo se maneja la máquina de Dockyard, con qué recursos y qué carpetas ve, y cómo cambiar de uno a otro. Sirve a quien elige en el [asistente](../glosario.md#asistente) y a quien quiere cambiar después.

## Los dos modos

El [entorno de contenedores](../glosario.md#entorno-de-contenedores) tiene dos [modos](../glosario.md#modos-del-entorno). Lo eliges en el asistente y lo cambias en Ajustes → «Entorno de contenedores».

| | Con tu Docker (modo externo) | Con la máquina de Dockyard (modo administrado) |
|---|---|---|
| En la interfaz | «Usar mi Docker» | «Que Dockyard use el suyo» |
| Qué Docker usa | El que ya tienes: Docker Desktop, OrbStack, Rancher Desktop o tu Colima | La [máquina de Dockyard](../glosario.md#maquina-administrada): una máquina de [Colima](../glosario.md#colima) propia, que solo usa Dockyard |
| Qué hace Dockyard con él | Lo usa tal cual. No lo instala, no cambia sus recursos y no lo detiene. Al abrirse, lo abre si hay algo que iniciar. | Lo instala con Homebrew, crea la máquina y la inicia, la detiene, cambia sus recursos y la elimina |
| Qué ves en tu terminal | Los contenedores de Dockyard junto a los tuyos, en `docker ps` | Nada de Dockyard: ni en `docker ps`, ni en `colima list`, ni en `docker context ls` |
| Recursos | Los de tu motor; se cambian en él | Los que elijas (ver [Recursos](#recursos)) |

Sin elegir, Dockyard usa tu Docker. Nunca crea una máquina por su cuenta: solo cuando la eliges en el asistente.

**Cuál elegir.** Si ya usas Docker y le da a sus contenedores al menos 2 CPU y 4 GB de memoria, tu Docker es lo más sencillo. La máquina de Dockyard sirve si no tienes Docker, si el tuyo se queda corto o si prefieres que lo de Dockyard no se mezcle con lo tuyo. Tener los dos a la vez funciona, pero cada uno ocupa su memoria y, si el tuyo publica los puertos 80 o 443, el [router](../glosario.md#router) no puede usarlos.

## Motores compatibles

Con tu Docker, Dockyard funciona con cualquier motor que responda al comando `docker` y tenga los complementos **Compose** (2.24.4 o posterior) y **Buildx** (0.17.0 o posterior). Si falta alguno, o es más antiguo, la comprobación «Tu Docker» falla (ver [Las comprobaciones](primer-uso.md#las-comprobaciones)).

Dockyard reconoce estos y sabe abrirlos al arrancar, si no responden y hay algo que iniciar:

| Motor | Qué hace Dockyard al abrirse | Sabe qué carpetas comparte |
|---|---|---|
| Docker Desktop | Abre la app | No |
| OrbStack | Abre la app | No |
| Rancher Desktop | Abre la app | No |
| Tu Colima | Inicia su perfil con `colima start` | Sí |
| Otro (un `DOCKER_HOST` o un [contexto de Docker](../glosario.md#contexto-de-docker) a medida) | Nada: lo espera | No |

Dockyard usa el contexto de Docker activo, el mismo que marca `docker context ls`. Qué hace al abrirse y qué pasa si Docker tarda: [Al abrir Dockyard](uso-diario.md#al-abrir-dockyard).

## La máquina de Dockyard

Una máquina de Colima con el perfil `dockyard` y su estado dentro de `~/.dockyard/colima`, separada de cualquier Colima tuyo. Necesita Colima 0.9.0 o posterior, que instala el asistente.

### Crear

Solo la crea el asistente: lo eliges en el [paso Docker](primer-uso.md#docker), eliges sus recursos y, tras confirmar, Dockyard instala lo que falta y la crea al final. Si ya usas tu Docker, pasa a ella desde Ajustes (ver [Cambiar de modo](#cambiar-de-modo)): sin máquina creada, Ajustes abre el asistente en esos pasos.

### Iniciar, detener y reiniciar

En Ajustes → «Entorno de contenedores», la fila «Máquina de Dockyard» dice su estado («En ejecución.», «Detenida.») y ofrece «Iniciar», o «Reiniciar» y «Detener».

![Tarjeta Entorno de contenedores con la máquina de Dockyard en ejecución, sus recursos y sus carpetas compartidas.](../imagenes/settings-docker.png)

1. **Modo y estado** (dos recuadros). La cabecera dice qué Docker se usa, con «Cambiar…» y «Volver a comprobar»; la fila «Máquina de Dockyard» dice su estado.
2. **Recursos.** «CPU», «Memoria (GB)» y «Disco (GB)», con su rango (ver [Recursos](#recursos)).
3. **«Carpetas compartidas».** `~` con «Siempre» y «Añadir carpeta…» (ver [Carpetas compartidas](#carpetas-compartidas)).
4. **«Reiniciar» y «Detener».** Reinician o detienen la máquina.

- **Detener** se confirma: «Se detienen los proyectos, los complementos y el router, y después la máquina. Al abrir Dockyard se vuelve a iniciar.»
- **Salir de Dockyard no la detiene.** Al salir se detienen los contenedores, pero la máquina sigue en marcha, así que al volver a abrir Dockyard Docker ya responde. A cambio, su memoria sigue ocupada con la app cerrada. Si quieres liberarla, «Detener» antes de salir.
- **Abrir Dockyard la inicia siempre**, también después de reiniciar el Mac o de detenerla a mano.
- **Si se detiene sola** con la app abierta, Dockyard la inicia de nuevo una vez y vuelve a iniciar lo que estaba en marcha. Si no puede, ver [La máquina de Dockyard no arranca](solucion-de-problemas.md#la-máquina-de-dockyard-no-arranca).
- **El comando `dockyard` nunca la inicia.** Con ella detenida, por ejemplo, `dockyard up` falla y dice que abras Dockyard.

### Eliminar

Solo se elimina usando tu Docker: pasa antes a «Usar mi Docker» (ver [Cambiar de modo](#cambiar-de-modo)). Entonces la tarjeta muestra «Máquina de Dockyard: Existe, pero no se usa.» con «Eliminar…». Se confirma, porque se borran sus contenedores, sus imágenes y sus volúmenes, con los datos de los complementos que vivían en ella. No se puede deshacer.

### Desde la terminal

Las órdenes del comando `dockyard` (`up`, `shell`, `logs`…) usan la máquina sin que hagas nada. Si quieres ver sus contenedores con `docker`, apunta a su socket:

```bash
DOCKER_HOST=unix://$HOME/.dockyard/colima/dockyard/docker.sock docker ps
```

### Imágenes para Intel

Si macOS tiene Rosetta instalado, la máquina lo usa para las imágenes que solo existen para Intel, que van casi a velocidad nativa. Sin Rosetta, Colima las emula, mucho más despacio. Dockyard no instala Rosetta; si lo necesitas, instálalo y reinicia la máquina desde Ajustes:

```bash
softwareupdate --install-rosetta
```

## Recursos

Solo con la máquina de Dockyard: los núcleos, la memoria y el disco que tiene. Se eligen en el asistente, antes de crearla, y se cambian en Ajustes → «Entorno de contenedores». Con tu Docker, los recursos se cambian en tu motor; Dockyard solo avisa si tiene menos de 2 CPU o de 4 GB de memoria.

![Paso Recursos del asistente: CPU, memoria y disco de la máquina de Dockyard.](../imagenes/onboarding-resources.png)

1. **«CPU».** Los núcleos de la máquina; debajo, el rango de tu Mac.
2. **«Memoria (GB)».** La memoria de la máquina.
3. **«Disco (GB)».** El disco de la máquina; después solo puede crecer.
4. **El aviso de memoria.** Sale cuando la memoria pasa de la mitad de la del Mac.

| | Propuesto | Mínimo | Máximo |
|---|---|---|---|
| CPU | La mitad de los núcleos del Mac, 2 como poco | 2 | Los núcleos del Mac |
| Memoria (GB) | 4, o el máximo si es menos | 2 | La memoria del Mac menos 2 GB |
| Disco (GB) | 100, o el máximo si es menos | 20 o, en una máquina creada, el que ya tiene | El espacio libre del disco donde está `~/.dockyard` o, si es más, el que ya tiene la máquina |

- **El Mac necesita un mínimo.** Con menos de 2 núcleos, 4 GB de memoria o 20 GB libres de disco, el asistente solo ofrece «Usar mi Docker» y lo explica: «Este Mac no puede usar la máquina de Dockyard: necesita al menos 2 núcleos, 4 GB de memoria y 20 GB libres de disco. Usa tu Docker en su lugar.»
- **Cada campo dice su rango** en tu Mac («Entre 2 y 8.»). Un valor fuera de él marca el campo con «Debe estar entre 2 y 8.» y no deja seguir; uno que no es un número entero, con «Escribe un número entero.».
- **Seguir con lo propuesto vale.** No hace falta entender los campos para terminar.
- **El disco solo crece.** Colima no deja reducirlo: elige pensando en tus imágenes y volúmenes. Para tener uno más pequeño hay que eliminar la máquina y crear otra.
- **Más de la mitad de la memoria del Mac** funciona, pero avisa: «Más de la mitad de la memoria de este Mac: macOS y tus apps tendrán menos mientras la máquina esté en marcha.»

**Cambiarlos.** En Ajustes → «Entorno de contenedores», con la máquina en uso, cambia los campos y pulsa «Aplicar…», que solo se activa si algo cambió. Se confirma, porque la máquina se reinicia con los valores nuevos: los proyectos, los complementos y el router se detienen y vuelven a iniciarse. Si la máquina no arranca con ellos (más memoria de la que el Mac puede dar en ese momento, por ejemplo), vuelve a los anteriores y lo dice.

## Carpetas compartidas

Los contenedores solo ven las carpetas del Mac que comparte el motor. Un proyecto fuera de ellas arrancaría con su carpeta vacía dentro del contenedor, así que Dockyard:

- al **agregarlo**, avisa y lo registra igual: «Docker no ve <carpeta>: no está entre las carpetas que comparte su motor, así que los contenedores la encontrarían vacía. Mueve el proyecto a tu carpeta personal, o comparte esa carpeta en los ajustes del motor.»;
- al **iniciarlo**, se niega con ese mismo motivo.

**Con la máquina de Dockyard**, Ajustes → «Entorno de contenedores» → «Carpetas compartidas» las lista:

- Tu carpeta personal (`~`) se comparte siempre y lleva «Siempre»: no se puede quitar.
- «Añadir carpeta…» comparte otra, por ejemplo un disco externo con proyectos. Una carpeta que ya está dentro de otra de la lista no se añade («<carpeta> ya está compartida.»). «Quitar» deja de compartir una añadida.
- Los cambios se aplican con «Aplicar…», que reinicia la máquina, como los recursos.

**Con tu Docker**, las carpetas se comparten en los ajustes de tu motor. Dockyard solo sabe cuáles comparte un Colima tuyo (las de su configuración o, si no tiene ninguna, tu carpeta personal). Con Docker Desktop, OrbStack o Rancher Desktop no lo sabe, así que no avisa: si un proyecto fuera de tu carpeta personal arranca vacío, compártela en tu motor.

## Cambiar de modo

En Ajustes → «Entorno de contenedores», «Cambiar…» abre «¿Qué Docker usa Dockyard?» con las dos opciones. Elige la otra y pulsa «Cambiar».

- **Antes de cambiar, avisa:** «Se detiene todo lo que corre en el Docker que dejas. Los contenedores y los volúmenes no pasan de un Docker a otro: tus proyectos se vuelven a crear en el nuevo, y los datos de los complementos empiezan vacíos.» Si quieres conservar los datos de un complemento, haz antes una copia (ver [Respaldar](datos-y-respaldo.md#respaldar)).
- **Lo registrado se queda.** Tus proyectos y complementos siguen en Dockyard; al iniciarlos, se crean en el Docker nuevo.
- **A la máquina de Dockyard sin haberla creado**, Ajustes abre el asistente en el paso Docker para elegir sus recursos e instalar lo que falte.
- **A la máquina, ya creada**, Dockyard la inicia. **A tu Docker**, la detiene y la deja creada, sin uso, hasta que la elimines (ver [Eliminar](#eliminar)).
- El modo solo cambia si todo termina bien. Mientras tanto, la tarjeta muestra el registro de lo que hace.

El comando `dockyard` no cambia de modo ni administra la máquina: todo esto se hace desde la app.

Cómo funciona por dentro: [entorno-de-contenedores.md](../arquitectura/entorno-de-contenedores.md).
