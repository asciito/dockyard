# Content

How Dockyard's interface writes: voice and tone, capitalization and punctuation, vocabulary, each type of message and the texts that change with the operating system, in Spanish and in English. The source of truth is the **Dockyard** Design System artifact in Claude ([link](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd)), section “Content”.

Every interface text is an English key with its translation in `lang/es.json`, and a test fails on a hard-coded or untranslated text. How to add a text or a language: [guides/translations.md](../guides/translations.md).

Which language each part uses:

| Part | Language |
|---|---|
| Interface (window, menu bar panel, notifications, [router](../glossary.md#router) error pages) | Spanish or English, depending on the system or on what was chosen in Settings |
| CLI, logs, output of [operations](../glossary.md#operacion), domain exceptions, code comments | English |

The interface does not show a domain message as it is: it translates it ([translations](../guides/translations.md#domain-messages)).

## Voice

Dockyard speaks like a colleague who knows Docker and is in no hurry: **clear, direct and calm**.

- **Clear.** Short sentences, one idea per sentence. Technical terms only when the user needs them (port, certificate, compose); never the internal ones ([override](../glossary.md#override), [teardown](../glossary.md#teardown), [slug](../glossary.md#slug), [upstream](../glossary.md#upstream), [fingerprint](../glossary.md#huella)).
- **Direct.** The important thing first. Active verbs. No filler (“Note that…”, “It looks like…”; «Ten en cuenta que…», «Parece que…»).
- **Calm.** No exclamation marks, no capitals for emphasis, no emojis, no jokes. An error is not a drama: it says what happened and what to do.

**Form of address:** *you* in English; in Spanish, *tú* (not *usted* or *vos*). Neutral Spanish, without regionalisms: «equipo» instead of «computadora» or «ordenador», «archivo» instead of «fichero».

**Without blaming the user.** Describe the situation, not what they did wrong: “That name is already used by another folder”, not “You typed a duplicate name”.

**No “please” or “sorry”.** Instructions are kind by being clear.

## Tone by situation

| Situation | Tone | Example |
|---|---|---|
| Success | Brief, no celebrating | “Started shop” |
| Operation in progress | Gerund and “…” | “Starting…”, “Checking site…” |
| Error | Calm: what happened, why if known, what to do | “Could not start shop: port 5432 is already in use. Stop the other process or change the port in the compose file.” |
| Destructive action | Precise: what is lost and what is not | “The container and its volume are deleted with all the data. This cannot be undone.” |
| Empty state | Invites action | “No projects yet. Add a folder with its compose file to serve it at https://<name>.localhost.” |
| Warning that still applies | Neutral, with the way out | “Docker is not responding. Start Docker Desktop, OrbStack or Colima.” |

## Capitalization and punctuation

- **Capital only at the start** (sentence case), in both languages: “Add project”, «Agregar proyecto»; “Stop all”, «Detener todo». Also in titles, tabs, buttons and menus. macOS English capitalizes every word; here a single rule is used for both languages and both systems.
- Proper and technical names keep their form: Docker, Compose, [Caddy](../glossary.md#caddy), HTTPS, [Vite](../glossary.md#vite), Homebrew, MySQL, `.env`.
- The names of [projects](../glossary.md#proyecto) and [add-ons](../glossary.md#complemento) are written as they are, in lowercase if that is how they are: “Started shop”.
- **No final period** in titles, buttons, labels, badges, tabs, tooltips or one-sentence [toasts](../glossary.md#toast). **With a period** in descriptions, error messages and notices of more than one sentence.
- **Ellipsis** with the “…” character (not three dots) in two cases: what is in progress (“Quitting…”) and what opens another window or asks for more data before acting (“Settings…” and “Add-ons…” in the menu bar panel).
- **Opening marks** in Spanish: «¿Eliminar mysql?».
- **Quotation marks:** the interface hardly ever needs them. If a text is quoted: «» in Spanish and “” in English.
- **Colon** to separate what happened from its cause: “Could not start shop: port 5432 is already in use.”

## Numbers, units and dates

- Decimal figures and dates follow the language: *1.5 s* and «1,5 s»; *Dec 4, 2026, 10:42* and «4 dic. 2026, 10:42». Times are in the computer's time zone; the app stores them in UTC and only changes what is shown (`App\View\LocalTime`).
- **Languages are named in themselves**, in both languages: “English” and “Español”, never “Spanish” or «Inglés». That way each person finds theirs even without understanding the other.
- **Ports, PIDs, versions and image sizes are not formatted:** “port 3306”, never “3,306” or “3.306”.
- Units with a space and no period: “5 s”, “512 MB”, “2 CPU”.
- Changing figures use tabular numbers (`tabular-nums`, [foundations](foundations.md#typography)).

## Vocabulary

One word for each thing, the same across the whole interface. It follows the glossary's [vocabulary rules](../glossary.md#vocabulary-rules).

| Spanish | English | What it is | Don't use |
|---|---|---|---|
| proyecto | project | The folder registered in Dockyard, with its compose file. | service, app, site |
| [service](../glossary.md#servicio) | service | A Compose service inside a project (`app`, `db`, `vite`). | container (when talking about the definition) |
| servicio web | web service | The service the router sends the requests to. | upstream |
| contenedor | container | What is running of a service. | instance |
| complemento | add-on | A database or another shared tool that Dockyard manages. | addon, extension, plugin |
| router | router | Dockyard's containers that distribute the requests. | proxy, «enrutador» |
| sitio | site | What opens in the browser: `https://shop.localhost`. | domain (except when talking about the name) |
| configuración de Caddy | Caddy configuration | A project's Caddy directives. | [site](../glossary.md#sitio) (it is the internal name of the Caddy block, not used in the interface) |
| archivo compose | compose file | The project's `compose.yaml` or `docker-compose.yml`. | YAML, docker file |
| autoridad certificadora local (CA) | local certificate authority (CA) | The CA that signs the development certificates. The first time with the full name; afterwards, “CA”. | — |
| operación | operation | An action that runs in the background. | task, job |
| registro | log | The output of an operation (Activity tab). | — |
| logs | logs | The output of the containers (Logs tab). | «registro» (in Spanish) |
| carpeta | folder | — | directory |
| dominio | domain | The name a project opens with (`shop.localhost`). | URL (except when talking about the full address) |
| puerto | port | A port of the computer or of a container. | — |
| certificado | certificate | The local certificate of a site with HTTPS. | — |
| credencial | credential | User, password or key of an add-on. | — |
| versión | version | The version of an add-on's image. | tag |
| imagen | image | The Docker image of a service or of an add-on. | — |
| volumen | volume | Where Docker keeps the data of a service or of an add-on. | — |
| red | network | The Docker network that projects and add-ons share. | — |
| enrutamiento | routing | Which service and which port receive a project's requests (Routing card of the Overview tab). | upstream |
| miniatura | thumbnail | The screenshot of the site on the project's card. | — |
| barra de menús | menu bar | Dockyard's icon and its panel (`:tray`). | — |
| Ajustes | Settings | The app's settings view. | Preferences, Configuration |
| entorno de contenedores | container runtime | The Docker that Dockyard uses: yours or its machine. | runtime (alone), engine |
| máquina de Dockyard | Dockyard machine | The Colima machine that Dockyard creates for itself in managed mode. | VM, virtual machine, Colima (to talk about it) |
| tu Docker | your own Docker | The user's Docker (Docker Desktop, OrbStack, their Colima…), in external mode. | external Docker |
| carpetas compartidas | shared folders | The computer's folders that the containers see. | mounts, volumes |
| asistente | setup assistant | The first-run screen that checks the computer and installs what is missing. | onboarding, wizard |
| comprobación | check | Each thing about the computer that the assistant, Settings and `dockyard doctor` review. | test, diagnostic |
| herramientas | tools | What Dockyard installs with Homebrew: `colima`, `docker` and its plugins, `mkcert` and `nss`. | dependencies, packages |

### Verbs

| Spanish | English | When | Don't use |
|---|---|---|---|
| Agregar | Add | Register a project or create an add-on. | Register, Create, «Añadir» |
| Crear | Create | Create a database inside an add-on. | Add |
| Iniciar | Start | Bring up a project, an add-on or the router. | Boot, Bring up, Up |
| Detener | Stop | Stop it. Deletes nothing. | Halt, Shut down, Down |
| Reiniciar | Restart | Stop and start. | Resume |
| Detener todo | Stop all | Stop every project, the add-ons and the router. | Teardown, Shut down all |
| Quitar | Remove | Take a project out of Dockyard. The folder is not touched. | Delete, Erase |
| Eliminar | Delete | Erase something along with its data (an add-on, a database). | Remove |
| Reiniciar datos | Reset data | Erase an add-on's volume and start from scratch. | Clean, Purge |
| Confiar | Trust | Have the system trust the [local CA](../glossary.md#ca-local). | Install certificate |
| Renovar | Renew | Replace the local CA with a new one, with new certificates for the projects with HTTPS. | Rotate, Regenerate |
| Aplicar | Apply | Validate and load the custom Caddy configuration. | Save |
| Abrir | Open | Open the site, a folder or a file in another app. | Launch, View |
| Copiar | Copy | Copy to the clipboard. | — |
| Instalar | Install | Install Homebrew or a tool with it; always after [asking for permission](patterns.md#asking-permission-before-installing). | Download, Set up |
| Actualizar herramientas | Update tools | `brew upgrade` of what Dockyard installed. | Upgrade |
| Aplicar | Apply (machine) | Restart the Dockyard machine with its new resources and folders. | Save |

### Statuses and operations

The words of the [status map](foundations.md#status-map) and their operation labels:

| Spanish | English |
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

## Each type of text

### Buttons and actions

- Imperative verb in English and infinitive in Spanish, plus the object if it is needed to understand it out of context: “Start”, “Add project”, “Copy .env”; «Iniciar», «Agregar proyecto», «Copiar .env».
- The accessible name of an icon button always carries the object: “Stop shop” ([accessibility](accessibility.md#names-roles-and-structure)).
- Never “Accept”, “OK” or “Yes” to confirm: the verb of the action.
- “Cancel” / «Cancelar» to abandon; “Close” / «Cerrar» when there is nothing to abandon.

### Titles

- Views: the noun, in plural if it is a list: “Projects”, “Add-ons”, “Settings”.
- Cards: what they contain, in a few words: “Routing”, “Containers”, “Certificate”.
- Confirmation modals: the question with the verb and the name: “Remove shop?”.

### Field labels and hints

- Label: a noun, with no colon at the end: “Name”, “Port”.
- Hint: the format with an example: “Lowercase letters, numbers and hyphens. For example, my-shop.”
- The placeholder, if there is one, is an example of the value, never the label.
- Optional fields carry the “Optional” badge; required ones are not marked ([patterns](patterns.md#forms-and-validation)).

### Errors

Three parts, in this order, and the first two in the same sentence:

1. **What happened**, with the name of what was affected: “Could not start shop”.
2. **Why**, if known, in the user's words: “port 5432 is already in use”.
3. **What to do**, with a verb: “Stop the other process or change the port in the compose file.”

- Under a field, what to do is enough: “Use only letters, numbers and hyphens.”
- The technical detail (exit code, Docker output) does not go in the toast, the callout or the notification: it goes in the operation's log, and the notice offers “View log”. If Dockyard recognises the cause, the notice says what to do (“There is no internet connection, or the server did not answer. Check your connection and try again.”). The exception is [recovering the registry database](patterns.md#recovering-the-registry-database), which shows SQLite's error: there is no log and it is all that explains the damage.
- An error Dockyard did not expect is told with a fixed sentence that points to the app's log, never with its own message: “Dockyard ran into a problem and could not finish. Try again; if it keeps happening, the details are in its log (Settings › Maintenance)”.
- No “Error:”, “Oops” or bare codes. If a code helps to look up the problem, it goes at the end, after what to do.
- Paths are shown with `~` instead of the user's folder (`PathMask`).

### Toasts

- One sentence, no period. Success in the past tense: in English, the past-tense verb: “Started shop”, “Copied .env”, “Deleted mysql”. In Spanish, the past with «se»: «Se inició shop», «Se copió el .env», «Se eliminó mysql».
- The Spanish construction with «se» avoids agreeing with the gender of the name, which in Spanish changes with the variable.
- If it failed: what happened and what to do, like any error.

### System notifications

- Title: the result sentence, no period, like a toast. Success with the past-tense verb (in Spanish, with «se»); failure with “Could not” and the verb (in Spanish, «No se pudo» and the infinitive). With a warning, the success sentence and “, with a warning”.
- Text: the reason for the failure or the warning, with a period. If it ended well, no text.
- The sentences come from the operation's label and name what was affected:

| Operation | Succeeded (Spanish) | Failed (Spanish) | English |
|---|---|---|---|
| Starting | Se inició shop | No se pudo iniciar shop | Started shop / Could not start shop |
| Stopping | Se detuvo shop | No se pudo detener shop | Stopped / Could not stop |
| Restarting | Se reinició shop | No se pudo reiniciar shop | Restarted / Could not restart |
| Starting queue (a service) | Se inició queue de shop | No se pudo iniciar queue de shop | Started queue of shop / Could not start… |
| Stopping queue (a service) | Se detuvo queue de shop | No se pudo detener queue de shop | Stopped queue of shop / Could not stop… |
| Restarting queue (a service) | Se reinició queue de shop | No se pudo reiniciar queue de shop | Restarted queue of shop / Could not restart… |
| Deleting (project) | — | No se pudo quitar shop | Could not remove shop |
| Deleting (add-on) | — | No se pudo eliminar mysql | Could not delete mysql |
| Applying changes | Se aplicaron los cambios en mysql | No se pudieron aplicar los cambios en mysql | Applied the changes to mysql / Could not apply… |
| Resetting data | Se reiniciaron los datos de mysql | No se pudieron reiniciar los datos de mysql | Reset the data of mysql / Could not reset… |
| Creating the database blog | Se creó la base de datos blog en mysql | No se pudo crear la base de datos blog en mysql | Created the database blog in mysql / Could not create… |
| Deleting the database blog | Se eliminó la base de datos blog de mysql | No se pudo eliminar la base de datos blog de mysql | Deleted the database blog of mysql / Could not delete… |
| Issuing the certificate | Se emitió el certificado de shop | No se pudo emitir el certificado de shop | Issued the certificate of shop / Could not issue… |
| Regenerating the certificate | Se regeneró el certificado de shop | No se pudo regenerar el certificado de shop | Regenerated… / Could not regenerate… |
| Turning HTTPS off | Se desactivó HTTPS en shop | No se pudo desactivar HTTPS en shop | Turned HTTPS off on shop / Could not turn… |
| Applying the Caddy configuration | Se aplicó la configuración de Caddy de shop | No se pudo aplicar la configuración de Caddy de shop | Applied the Caddy configuration of shop / Could not apply… |
| Capturing the thumbnail | Se capturó la miniatura de shop | No se pudo capturar la miniatura de shop | Captured the thumbnail of shop / Could not capture… |
| Updating the thumbnails | Se actualizaron las miniaturas | No se pudieron actualizar las miniaturas | Updated the thumbnails / Could not update… |
| Starting the router | Se inició el router | No se pudo iniciar el router | Started the router / Could not start… |
| Stopping the router | Se detuvo el router | No se pudo detener el router | Stopped the router / Could not stop… |
| Applying changes to the router | Se aplicaron los cambios al router | No se pudieron aplicar los cambios al router | Applied the changes to the router / Could not apply… |
| Reloading the Caddy configuration | Se recargó la configuración de Caddy | No se pudo recargar la configuración de Caddy | Reloaded the Caddy configuration / Could not reload… |
| Stopping all | Se detuvo todo | No se pudo detener todo | Stopped everything / Could not stop everything |
| Creating the certificate authority | Se creó la autoridad certificadora | No se pudo crear la autoridad certificadora | Created the certificate authority / Could not create… |
| Trusting the certificate authority | Se confió en la autoridad certificadora | No se pudo confiar en la autoridad certificadora | Trusted the certificate authority / Could not trust… |
| Removing the trust in the certificate authority | Se quitó la confianza en la autoridad certificadora | No se pudo quitar la confianza en la autoridad certificadora | Removed the trust in the certificate authority / Could not remove… |
| Renewing the certificate authority | Se renovó la autoridad certificadora | No se pudo renovar la autoridad certificadora | Renewed the certificate authority / Could not renew… |
| Deleting the certificate authority | Se eliminó la autoridad certificadora | No se pudo eliminar la autoridad certificadora | Deleted the certificate authority / Could not delete… |
| Deleting the leftover volumes | Se eliminaron los volúmenes sin dueño | No se pudieron eliminar los volúmenes sin dueño | Deleted the leftover volumes / Could not delete… |
| Installing the dockyard command | Se instaló el comando dockyard | No se pudo instalar el comando dockyard | Installed the dockyard command / Could not install… |
| Adding | Se agregó shop | No se pudo agregar shop | Added shop / Could not add shop |
| Updating the registration | Se actualizó el registro de shop | No se pudo actualizar el registro de shop | Updated the registration of shop / Could not update… |
| Saving the configuration | Se guardó la configuración de shop | No se pudo guardar la configuración de shop | Saved the configuration of shop / Could not save… |
| Changing the domain | Se cambió el dominio de shop | No se pudo cambiar el dominio de shop | Changed the domain of shop / Could not change… |
| Starting Dockyard | — | No se pudo iniciar todo al abrir Dockyard | Could not start everything when Dockyard opened |

The launch (`launch`) only notifies if something failed or Docker did not answer, and only once: the text names what did not start (“Could not start shop and mysql.”) or states the reason (“Docker did not answer within 2 minutes.”).

The end-of-operation toasts use the same sentences.

### Empty states

- Title: what is missing. Description: what to do and what you get. Action: the verb of the main action.
- “No add-ons yet” / “Create a database or a mail server for your projects.” / [Add add-on]

### Tooltips

- What the control does or an extra piece of data; never information that is only there ([accessibility](accessibility.md#size-text-and-zoom)).
- One short sentence, no period: “Answered 200 at 10:42”.

## Texts per operating system

Dockyard is macOS only. The names that depend on the system (“Finder”, “menu bar”, “⌘Q”) go in as placeholders and are filled in with the macOS ones.

| Concept | Placeholder | Value |
|---|---|---|
| File manager | `:file_manager` | Finder |
| Dockyard's icon outside the window | `:tray` | menu bar / «barra de menús» |
| Quit with the keyboard | `:quit_shortcut` | ⌘Q |
| Modifier keys | — | Symbols: ⌘ ⌥ ⇧ ⌃ |
| Who asks for the password | — | “macOS will ask for your password” |

- “Show in :file_manager”, not “Open in Finder” written by hand.
- Product names of a single system (Docker Desktop, OrbStack, [Keychain](../glossary.md#llavero)) only appear in texts that already depend on the system.
- Sentences have to work with any of the values: “Dockyard is still in the :tray”, not “Dockyard is still at the top right”.

## Spanish and English

- The key of each text is the English sentence and `lang/es.json` holds the translation, as is customary in Laravel. Write first in the language you think in and review both at the same time.
- **Complete sentences, never pieces that are concatenated:** word order changes between languages. Variables go in with placeholders: `__('Started :name', ['name' => $slug])`.
- **Plurals** with `trans_choice`: “1 container”, “3 containers”; never “container(s)”.
- **Spanish takes more room**, between 20 % and 30 %. Design with the Spanish text and review in English, especially in the menu bar panel (300 px) and in buttons.
- Proper and technical names are not translated (Docker, Compose, Caddy, HTTPS), nor is what the user types or copies (paths, commands, service names).
- The English output shown in the interface (logs, operation log) is marked with `lang="en"` ([accessibility](accessibility.md#names-roles-and-structure)).

## Examples

Texts that do not follow these rules and how they end up.

| Not this | This | Why |
|---|---|---|
| “mysql created”, “shop registered” | “Added mysql”, “Added shop” | Success toast in the past tense (in Spanish, with «se») and a single verb for adding (“Add”). |
| “shop deleted from Dockyard” | “Removed shop from Dockyard” | “Remove” does not delete the folder; “Delete” does delete data. |
| «Contraseña cannot be empty.» | «Escribe una contraseña.» (“Enter a password.”) | A single language; the error says what to do. |
| “Changes saved” | (no toast) | A setting that is saved on change only notifies if it has effects you cannot see ([patterns](patterns.md#forms-and-validation)). |
| An English exception message in a callout | The translated message | The interface does not show the domain's text as it is. |
| “Services”, “Add service”, “Register service” | “Projects”, “Add project” | Vocabulary from the [glossary](../glossary.md#vocabulary-rules) and a single verb for adding. |
