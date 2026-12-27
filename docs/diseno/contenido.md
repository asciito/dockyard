# Contenido

Cómo escribe la interfaz de Dockyard: voz y tono, mayúsculas y puntuación, vocabulario, cada tipo de mensaje y los textos que cambian con el sistema operativo, en español y en inglés. La fuente de verdad es el artifact del Design System **Dockyard** en Claude ([enlace](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd)), sección «Contenido».

Cada texto de la interfaz es una clave en inglés con su traducción en `lang/es.json`, y un test falla con un texto escrito a mano o sin traducir. Cómo se añade un texto o un idioma: [guias/traducciones.md](../guias/traducciones.md).

Qué idioma usa cada parte:

| Parte | Idioma |
|---|---|
| Interfaz (ventana, panel de la barra de menús, notificaciones, páginas de error del [router](../glosario.md#router)) | Español o inglés, según el sistema o lo elegido en Ajustes |
| CLI, logs, salida de las [operaciones](../glosario.md#operacion), excepciones del dominio, comentarios del código | Inglés |

La interfaz no muestra un mensaje del dominio tal cual: lo traduce ([traducciones](../guias/traducciones.md#mensajes-del-dominio)).

## Voz

Dockyard habla como un colega que sabe de Docker y no tiene prisa: **claro, directo y tranquilo**.

- **Claro.** Frases cortas, una idea por frase. Términos técnicos solo cuando el usuario los necesita (puerto, certificado, compose); nunca los internos ([override](../glosario.md#override), [teardown](../glosario.md#teardown), [slug](../glosario.md#slug), [upstream](../glosario.md#upstream), [huella](../glosario.md#huella)).
- **Directo.** Primero lo importante. Verbos activos. Nada de relleno («Ten en cuenta que…», «Parece que…»).
- **Tranquilo.** Sin signos de exclamación, sin mayúsculas para enfatizar, sin emojis, sin bromas. Un error no es un drama: dice qué pasó y qué hacer.

**Tratamiento:** de tú en español (no de usted ni de vos); *you* en inglés. Español neutro, sin regionalismos: «equipo» en lugar de «computadora» u «ordenador», «archivo» en lugar de «fichero».

**Sin culpar al usuario.** Se describe la situación, no lo que hizo mal: «Ese nombre ya lo usa otra carpeta», no «Escribiste un nombre repetido».

**Sin «por favor» ni «lo sentimos».** Las instrucciones son amables por ser claras.

## Tono según la situación

| Situación | Tono | Ejemplo |
|---|---|---|
| Éxito | Breve, sin celebrar | «Se inició shop» |
| Operación en curso | Gerundio y «…» | «Iniciando…», «Verificando sitio…» |
| Error | Calmado: qué pasó, por qué si se sabe, qué hacer | «No se pudo iniciar shop: el puerto 5432 ya está en uso. Detén el otro proceso o cambia el puerto en el compose.» |
| Acción destructiva | Preciso: qué se pierde y qué no | «Se borran el contenedor y su volumen con todos los datos. No se puede deshacer.» |
| Estado vacío | Invita a actuar | «Aún no hay proyectos. Agrega una carpeta con su compose para servirla en https://<nombre>.localhost.» |
| Aviso que sigue vigente | Neutro, con la salida | «Docker no responde. Inicia Docker Desktop, OrbStack o Colima.» |

## Mayúsculas y puntuación

- **Mayúscula solo al inicio**, en los dos idiomas: «Agregar proyecto», *Add project*; «Detener todo», *Stop all*. También en títulos, pestañas, botones y menús. El inglés de macOS usa mayúsculas en cada palabra; aquí se usa una sola regla para los dos idiomas y los dos sistemas.
- Los nombres propios y técnicos conservan su forma: Docker, Compose, [Caddy](../glosario.md#caddy), HTTPS, [Vite](../glosario.md#vite), Homebrew, MySQL, `.env`.
- Los nombres de [proyectos](../glosario.md#proyecto) y [complementos](../glosario.md#complemento) se escriben tal cual, en minúsculas si así son: «Se inició shop».
- **Sin punto final** en títulos, botones, etiquetas, badges, pestañas, tooltips ni [toasts](../glosario.md#toast) de una frase. **Con punto** en descripciones, mensajes de error y avisos de más de una frase.
- **Puntos suspensivos** con el carácter «…» (no tres puntos) en dos casos: lo que está en curso («Saliendo…») y lo que abre otra ventana o pide más datos antes de actuar («Ajustes…» y «Complementos…» en el panel de la barra de menús).
- **Signos de apertura** en español: «¿Eliminar mysql?».
- **Comillas:** en la interfaz casi nunca hacen falta. Si se cita un texto: «» en español y “” en inglés.
- **Dos puntos** para separar lo que pasó de su causa: «No se pudo iniciar shop: el puerto 5432 ya está en uso.»

## Números, unidades y fechas

- Las cifras con decimales y las fechas siguen el idioma: «1,5 s» y *1.5 s*; «4 dic. 2026, 10:42» y *Dec 4, 2026, 10:42*. Las horas van en la zona horaria del equipo; la app las guarda en UTC y solo cambia lo que se muestra (`App\View\LocalTime`).
- **Los idiomas se nombran en sí mismos**, en los dos idiomas: «Español» y «English», nunca «Inglés» ni *Spanish*. Así cada uno encuentra el suyo aunque no entienda el otro.
- **Puertos, PID, versiones y tamaños de imagen no se formatean:** «puerto 3306», nunca «3.306» ni «3,306».
- Unidades con espacio y sin punto: «5 s», «512 MB», «2 CPU».
- Las cifras que cambian usan números tabulares (`tabular-nums`, [fundamentos](fundamentos.md#tipografía)).

## Vocabulario

Una palabra para cada cosa, la misma en toda la interfaz. Sigue las [reglas de vocabulario](../glosario.md#reglas-de-vocabulario) del glosario.

| Español | Inglés | Qué es | No usar |
|---|---|---|---|
| proyecto | project | La carpeta registrada en Dockyard, con su compose. | servicio, app, sitio |
| [servicio](../glosario.md#servicio) | service | Un servicio de Compose dentro de un proyecto (`app`, `db`, `vite`). | contenedor (cuando se habla de la definición) |
| servicio web | web service | El servicio al que el router envía las peticiones. | upstream |
| contenedor | container | Lo que está corriendo de un servicio. | instancia |
| complemento | add-on | Una base de datos u otra herramienta compartida que administra Dockyard. | addon, extensión, plugin |
| router | router | Los contenedores de Dockyard que reparten las peticiones. | proxy, enrutador |
| sitio | site | Lo que se abre en el navegador: `https://shop.localhost`. | dominio (salvo al hablar del nombre) |
| configuración de Caddy | Caddy configuration | Las directivas de Caddy de un proyecto. | [sitio](../glosario.md#sitio) (es el nombre interno del bloque de Caddy, no se usa en la interfaz) |
| archivo compose | compose file | El `compose.yaml` o `docker-compose.yml` del proyecto. | YAML, docker file |
| autoridad certificadora local (CA) | local certificate authority (CA) | La CA que firma los certificados de desarrollo. La primera vez con el nombre completo; después, «CA». | — |
| operación | operation | Una acción que corre en segundo plano. | tarea, trabajo, job |
| registro | log | La salida de una operación (pestaña Actividad). | — |
| logs | logs | La salida de los contenedores (pestaña Logs). | registro |
| carpeta | folder | — | directorio |
| dominio | domain | El nombre con el que se abre un proyecto (`shop.localhost`). | URL (salvo al hablar de la dirección completa) |
| puerto | port | Un puerto del equipo o de un contenedor. | — |
| certificado | certificate | El certificado local de un sitio con HTTPS. | — |
| credencial | credential | Usuario, contraseña o clave de un complemento. | — |
| versión | version | La versión de la imagen de un complemento. | tag |
| imagen | image | La imagen de Docker de un servicio o de un complemento. | — |
| volumen | volume | Donde Docker guarda los datos de un servicio o de un complemento. | — |
| red | network | La red de Docker que comparten los proyectos y los complementos. | — |
| enrutamiento | routing | Qué servicio y qué puerto reciben las peticiones de un proyecto (tarjeta Enrutamiento de la pestaña General). | upstream |
| miniatura | thumbnail | La captura del sitio en la tarjeta del proyecto. | — |
| barra de menús | menu bar | El icono de Dockyard y su panel (`:tray`). | — |
| Ajustes | Settings | La vista de ajustes de la app. | Preferencias, Configuración |
| entorno de contenedores | container runtime | El Docker que usa Dockyard: el tuyo o su máquina. | runtime, motor |
| máquina de Dockyard | Dockyard machine | La máquina de Colima que Dockyard crea para sí en modo administrado. | VM, máquina virtual, Colima (para hablar de ella) |
| tu Docker | your own Docker | El Docker del usuario (Docker Desktop, OrbStack, su Colima…), en modo externo. | Docker externo |
| carpetas compartidas | shared folders | Las carpetas del equipo que ven los contenedores. | montajes, volúmenes |
| asistente | setup assistant | La pantalla de primer uso que comprueba el equipo e instala lo que falta. | onboarding, wizard |
| comprobación | check | Cada cosa que el asistente, Ajustes y `dockyard doctor` revisan del equipo. | test, diagnóstico |
| herramientas | tools | Lo que Dockyard instala con Homebrew: `colima`, `docker` y sus plugins, `mkcert` y `nss`. | dependencias, paquetes |

### Verbos

| Español | Inglés | Cuándo | No usar |
|---|---|---|---|
| Agregar | Add | Registrar un proyecto o crear un complemento. | Registrar, Crear, Añadir |
| Crear | Create | Crear una base de datos dentro de un complemento. | Agregar |
| Iniciar | Start | Levantar un proyecto, un complemento o el router. | Arrancar, Levantar, Up |
| Detener | Stop | Pararlo. No borra nada. | Parar, Apagar, Down |
| Reiniciar | Restart | Detener e iniciar. | Reanudar |
| Detener todo | Stop all | Detener todos los proyectos, los complementos y el router. | Teardown, Apagar todo |
| Quitar | Remove | Sacar un proyecto de Dockyard. La carpeta no se toca. | Eliminar, Borrar |
| Eliminar | Delete | Borrar algo con sus datos (un complemento, una base de datos). | Quitar |
| Reiniciar datos | Reset data | Borrar el volumen de un complemento y empezar de cero. | Limpiar, Purgar |
| Confiar | Trust | Que el sistema confíe en la [CA local](../glosario.md#ca-local). | Instalar certificado |
| Renovar | Renew | Sustituir la CA local por una nueva, con certificados nuevos para los proyectos con HTTPS. | Rotar, Regenerar |
| Aplicar | Apply | Validar y cargar la configuración de Caddy personalizada. | Guardar |
| Abrir | Open | Abrir el sitio, una carpeta o un archivo en otra app. | Lanzar, Ver |
| Copiar | Copy | Copiar al portapapeles. | — |
| Instalar | Install | Instalar Homebrew o una herramienta con él; siempre tras [pedir permiso](patrones.md#pedir-permiso-antes-de-instalar). | Descargar, Configurar |
| Actualizar herramientas | Update tools | `brew upgrade` de lo que instaló Dockyard. | Upgrade |
| Aplicar | Apply (machine) | Reiniciar la máquina de Dockyard con sus recursos y carpetas nuevos. | Guardar |

### Estados y operaciones

Las palabras del [mapa de estados](fundamentos.md#mapa-de-estados) y sus etiquetas de operación:

| Español | Inglés |
|---|---|
| En ejecución | Running |
| Parcial | Partially running |
| Detenido | Stopped |
| Se reinicia en bucle | Keeps restarting |
| En pausa | Paused |
| Falló | Failed |
| Sin respuesta | Not responding |
| Docker no disponible | Docker unavailable |
| Iniciando… | Starting… |
| Deteniendo… | Stopping… |
| Reiniciando… | Restarting… |
| Emitiendo certificado… | Issuing certificate… |
| Deteniendo todo… | Stopping all… |
| Saliendo… | Quitting… |
| Agregando… | Adding… |
| Actualizando registro… | Updating the registration… |
| Guardando configuración… | Saving the configuration… |
| Cambiando dominio… | Changing the domain… |
| Creando la máquina de Dockyard… | Creating the Dockyard machine… |
| Iniciando la máquina de Dockyard… | Starting the Dockyard machine… |
| Deteniendo la máquina de Dockyard… | Stopping the Dockyard machine… |
| Reiniciando la máquina de Dockyard… | Restarting the Dockyard machine… |
| Eliminando la máquina de Dockyard… | Deleting the Dockyard machine… |
| Iniciando Dockyard… | Starting Dockyard… |
| Esperando a que termine de detenerse todo… | Waiting for everything to stop… |
| Abriendo Docker Desktop… | Opening Docker Desktop… |
| Esperando a Docker… | Waiting for Docker… |
| Instalando lo que necesita Dockyard… | Installing what Dockyard needs… |
| Actualizando las herramientas… | Updating the tools… |
| Aplicando cambios a la máquina de Dockyard… | Applying changes to the Dockyard machine… |
| Cambiando de Docker… | Changing Docker… |
| Iniciando de nuevo la máquina de Dockyard… | Starting the Dockyard machine again… |
| Comprobando este Mac… | Checking this Mac… |
| Cancelada | Cancelled |
| Cancelar operación | Cancel operation |
| Dejar que termine | Let it finish |

## Cada tipo de texto

### Botones y acciones

- Verbo en infinitivo en español e imperativo en inglés, más el objeto si hace falta para entenderlo fuera de contexto: «Iniciar», «Agregar proyecto», «Copiar .env»; *Start*, *Add project*, *Copy .env*.
- El nombre accesible de un botón de icono lleva siempre el objeto: «Detener shop» ([accesibilidad](accesibilidad.md#nombres-roles-y-estructura)).
- Nunca «Aceptar», «OK» ni «Sí» para confirmar: el verbo de la acción.
- «Cancelar» / *Cancel* para abandonar; «Cerrar» / *Close* cuando no hay nada que abandonar.

### Títulos

- Vistas: el sustantivo, en plural si es una lista: «Proyectos», «Complementos», «Ajustes».
- Tarjetas: lo que contienen, en pocas palabras: «Enrutamiento», «Contenedores», «Certificado».
- Modales de confirmación: la pregunta con el verbo y el nombre: «¿Quitar shop?».

### Etiquetas y ayudas de campo

- Etiqueta: un sustantivo, sin dos puntos al final: «Nombre», «Puerto».
- Ayuda: el formato con un ejemplo: «Minúsculas, números y guiones. Por ejemplo, mi-tienda.»
- El marcador de posición, si lo hay, es un ejemplo del valor, nunca la etiqueta.
- Lo opcional lleva el badge «Opcional»; lo obligatorio no se marca ([patrones](patrones.md#formularios-y-validación)).

### Errores

Tres partes, en este orden, y las dos primeras en la misma frase:

1. **Qué pasó**, con el nombre de lo afectado: «No se pudo iniciar shop».
2. **Por qué**, si se sabe, en palabras del usuario: «el puerto 5432 ya está en uso».
3. **Qué hacer**, con un verbo: «Detén el otro proceso o cambia el puerto en el compose.»

- Bajo un campo, basta con qué hacer: «Usa solo letras, números y guiones.»
- El detalle técnico (código de salida, salida de Docker) no va en el toast, en el callout ni en la notificación: va en el registro de la operación, y el aviso ofrece «Ver registro». Si Dockyard reconoce la causa, el aviso dice qué hacer («No hay conexión a internet o el servidor no respondió. Revisa tu conexión e inténtalo de nuevo.»). La excepción es [recuperar la base del registro](patrones.md#recuperar-la-base-del-registro), que muestra el error de SQLite: no hay registro y es lo único que explica el daño.
- Un error que Dockyard no esperaba se dice con una frase fija que remite al registro de la app, nunca con su propio mensaje: «Dockyard tuvo un problema y no pudo terminar. Inténtalo de nuevo; si se repite, el detalle está en su registro (Ajustes › Mantenimiento)».
- Nada de «Error:», «Oops» ni códigos sueltos. Si un código ayuda a buscar el problema, va al final, después de qué hacer.
- Las rutas se muestran con `~` en lugar de la carpeta del usuario (`PathMask`).

### Toasts

- Una frase, sin punto. Éxito en pasado con «se»: «Se inició shop», «Se copió el .env», «Se eliminó mysql». En inglés, el verbo en pasado: *Started shop*, *Copied .env*, *Deleted mysql*.
- La construcción con «se» evita concordar con el género del nombre, que en español cambia según la variable.
- Si falló: qué pasó y qué hacer, como cualquier error.

### Notificaciones del sistema

- Título: la frase del resultado, sin punto, como un toast. Éxito con «se» y el verbo en pasado; fallo con «No se pudo» y el infinitivo. Con un aviso, la frase de éxito y «, con un aviso».
- Texto: el motivo del fallo o el aviso, con punto. Si terminó bien, sin texto.
- Las frases salen de la etiqueta de la operación y nombran lo afectado:

| Operación | Terminó bien | Falló | Inglés |
|---|---|---|---|
| Iniciando | Se inició shop | No se pudo iniciar shop | Started shop / Could not start shop |
| Deteniendo | Se detuvo shop | No se pudo detener shop | Stopped / Could not stop |
| Reiniciando | Se reinició shop | No se pudo reiniciar shop | Restarted / Could not restart |
| Iniciando queue (un servicio) | Se inició queue de shop | No se pudo iniciar queue de shop | Started queue of shop / Could not start… |
| Deteniendo queue (un servicio) | Se detuvo queue de shop | No se pudo detener queue de shop | Stopped queue of shop / Could not stop… |
| Reiniciando queue (un servicio) | Se reinició queue de shop | No se pudo reiniciar queue de shop | Restarted queue of shop / Could not restart… |
| Eliminando (proyecto) | — | No se pudo quitar shop | Could not remove shop |
| Eliminando (complemento) | — | No se pudo eliminar mysql | Could not delete mysql |
| Aplicando cambios | Se aplicaron los cambios en mysql | No se pudieron aplicar los cambios en mysql | Applied the changes to mysql / Could not apply… |
| Reiniciando datos | Se reiniciaron los datos de mysql | No se pudieron reiniciar los datos de mysql | Reset the data of mysql / Could not reset… |
| Creando la base de datos blog | Se creó la base de datos blog en mysql | No se pudo crear la base de datos blog en mysql | Created the database blog in mysql / Could not create… |
| Eliminando la base de datos blog | Se eliminó la base de datos blog de mysql | No se pudo eliminar la base de datos blog de mysql | Deleted the database blog of mysql / Could not delete… |
| Emitiendo certificado | Se emitió el certificado de shop | No se pudo emitir el certificado de shop | Issued the certificate of shop / Could not issue… |
| Regenerando certificado | Se regeneró el certificado de shop | No se pudo regenerar el certificado de shop | Regenerated… / Could not regenerate… |
| Desactivando HTTPS | Se desactivó HTTPS en shop | No se pudo desactivar HTTPS en shop | Turned HTTPS off on shop / Could not turn… |
| Aplicando configuración de Caddy | Se aplicó la configuración de Caddy de shop | No se pudo aplicar la configuración de Caddy de shop | Applied the Caddy configuration of shop / Could not apply… |
| Capturando miniatura | Se capturó la miniatura de shop | No se pudo capturar la miniatura de shop | Captured the thumbnail of shop / Could not capture… |
| Actualizando miniaturas | Se actualizaron las miniaturas | No se pudieron actualizar las miniaturas | Updated the thumbnails / Could not update… |
| Iniciando el router | Se inició el router | No se pudo iniciar el router | Started the router / Could not start… |
| Deteniendo el router | Se detuvo el router | No se pudo detener el router | Stopped the router / Could not stop… |
| Aplicando cambios al router | Se aplicaron los cambios al router | No se pudieron aplicar los cambios al router | Applied the changes to the router / Could not apply… |
| Recargando la configuración de Caddy | Se recargó la configuración de Caddy | No se pudo recargar la configuración de Caddy | Reloaded the Caddy configuration / Could not reload… |
| Deteniendo todo | Se detuvo todo | No se pudo detener todo | Stopped everything / Could not stop everything |
| Creando la autoridad certificadora | Se creó la autoridad certificadora | No se pudo crear la autoridad certificadora | Created the certificate authority / Could not create… |
| Confiando en la autoridad certificadora | Se confió en la autoridad certificadora | No se pudo confiar en la autoridad certificadora | Trusted the certificate authority / Could not trust… |
| Quitando la confianza en la autoridad certificadora | Se quitó la confianza en la autoridad certificadora | No se pudo quitar la confianza en la autoridad certificadora | Removed the trust in the certificate authority / Could not remove… |
| Renovando la autoridad certificadora | Se renovó la autoridad certificadora | No se pudo renovar la autoridad certificadora | Renewed the certificate authority / Could not renew… |
| Eliminando la autoridad certificadora | Se eliminó la autoridad certificadora | No se pudo eliminar la autoridad certificadora | Deleted the certificate authority / Could not delete… |
| Eliminando los volúmenes sin dueño | Se eliminaron los volúmenes sin dueño | No se pudieron eliminar los volúmenes sin dueño | Deleted the leftover volumes / Could not delete… |
| Instalando el comando dockyard | Se instaló el comando dockyard | No se pudo instalar el comando dockyard | Installed the dockyard command / Could not install… |
| Agregando | Se agregó shop | No se pudo agregar shop | Added shop / Could not add shop |
| Actualizando registro | Se actualizó el registro de shop | No se pudo actualizar el registro de shop | Updated the registration of shop / Could not update… |
| Guardando configuración | Se guardó la configuración de shop | No se pudo guardar la configuración de shop | Saved the configuration of shop / Could not save… |
| Cambiando dominio | Se cambió el dominio de shop | No se pudo cambiar el dominio de shop | Changed the domain of shop / Could not change… |
| Iniciando Dockyard | — | No se pudo iniciar todo al abrir Dockyard | Could not start everything when Dockyard opened |

El arranque (`launch`) solo avisa si algo falló o Docker no respondió, y una sola vez: el texto nombra lo que no se inició («No se iniciaron shop y mysql.») o dice el motivo («Docker no respondió en 2 minutos.»).

Los toasts de fin de operación usan las mismas frases.

### Estados vacíos

- Título: qué falta. Descripción: qué hacer y qué se consigue. Acción: el verbo de la acción principal.
- «Aún no hay complementos» / «Crea una base de datos o un servidor de correo para tus proyectos.» / [Agregar complemento]

### Tooltips

- Lo que hace el control o un dato de más; nunca información que solo esté ahí ([accesibilidad](accesibilidad.md#tamaño-texto-y-zoom)).
- Una frase corta, sin punto: «Respondió 200 a las 10:42».

## Textos por sistema operativo

Dockyard es solo para macOS. Los nombres que dependen del sistema («Finder», «barra de menús», «⌘Q») van como marcadores y se rellenan con los de macOS.

| Concepto | Marcador | Valor |
|---|---|---|
| Gestor de archivos | `:file_manager` | Finder |
| Icono de Dockyard fuera de la ventana | `:tray` | barra de menús / *menu bar* |
| Salir con el teclado | `:quit_shortcut` | ⌘Q |
| Teclas modificadoras | — | Símbolos: ⌘ ⌥ ⇧ ⌃ |
| Quién pide la contraseña | — | «macOS te pedirá tu contraseña» |

- «Mostrar en :file_manager», no «Abrir en Finder» escrito a mano.
- Los nombres de producto de un solo sistema (Docker Desktop, OrbStack, [Llavero](../glosario.md#llavero)) solo aparecen en textos que ya dependen del sistema.
- Las frases tienen que funcionar con cualquiera de los valores: «Dockyard sigue en la :tray», no «Dockyard sigue arriba a la derecha».

## Español e inglés

- La clave de cada texto es la frase en inglés y `lang/es.json` tiene la traducción, como es costumbre en Laravel. Se escribe primero en el idioma en que se piensa y se revisan los dos a la vez.
- **Frases completas, nunca trozos que se concatenan:** el orden de las palabras cambia entre idiomas. Las variables van con marcadores: `__('Started :name', ['name' => $slug])`.
- **Plurales** con `trans_choice`: «1 contenedor», «3 contenedores»; nunca «contenedor(es)».
- **El español ocupa más**, entre un 20 % y un 30 %. Se diseña con el texto en español y se revisa en inglés, sobre todo en el panel de la barra de menús (300 px) y en los botones.
- No se traducen los nombres propios ni técnicos (Docker, Compose, Caddy, HTTPS), ni lo que el usuario escribe o copia (rutas, comandos, nombres de servicio).
- La salida en inglés que se muestra en la interfaz (logs, registro de operaciones) se marca con `lang="en"` ([accesibilidad](accesibilidad.md#nombres-roles-y-estructura)).

## Ejemplos

Textos que no siguen estas reglas y cómo quedan.

| Así no | Así sí | Por qué |
|---|---|---|
| «mysql creado», «shop registrado» | «Se agregó mysql», «Se agregó shop» | Toast de éxito con «se» y un solo verbo para dar de alta («Agregar»). |
| «shop eliminado de Dockyard» | «Se quitó shop de Dockyard» | «Quitar» no borra la carpeta; «eliminar» sí borra datos. |
| «Contraseña cannot be empty.» | «Escribe una contraseña.» | Un solo idioma; el error dice qué hacer. |
| «Cambios guardados» | (sin toast) | Un ajuste que se guarda al cambiar solo avisa si tiene efectos que no se ven ([patrones](patrones.md#formularios-y-validación)). |
| Mensaje de excepción en inglés en un callout | El mensaje traducido | La interfaz no muestra el texto del dominio tal cual. |
| «Servicios», «Agregar servicio», «Registrar servicio» | «Proyectos», «Agregar proyecto» | Vocabulario del [glosario](../glosario.md#reglas-de-vocabulario) y un solo verbo para dar de alta. |
