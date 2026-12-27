# Projects: registration and stack detection

How a folder becomes a Dockyard [project](../glossary.md#proyecto): where its name comes from, what happens if it already exists, how it is renamed and how its [stack](../glossary.md#stack) (language and framework) is recognized. It is for whoever touches the registration or the detector, and for whoever wants to understand why a project ended up with a certain name or port.

What people using the app see and can change is in the manual: [projects](../manual/projects.md).

What happens to the project's compose file when it is registered is in [compose.md](compose.md).

## What is stored

Each project is a row of the `projects` table of the [registry database](persistence.md#the-registry-database), `~/.dockyard/dockyard.sqlite`, which the [`Project`](../../../app/Models/Project.php) model reads and writes:

| Column | What it is |
|---|---|
| `slug` | The project's identity: subdomain, alias on the network and name of its files. Unique. |
| `name` | [Display name](../glossary.md#nombre-visible). It can be changed without changing the [slug](../glossary.md#slug). |
| `path` | The project folder, normalized (see [Finding the project of a folder](#finding-the-project-of-a-folder)). Unique. |
| `compose_source` | Which compose file it runs with: the folder's (`project`) or a [generated compose file](../glossary.md#compose-generado) (`generated`). |
| `compose_project` | The name of the [Compose project](../glossary.md#proyecto-de-compose) when it isn't the slug: in a generated compose file that avoids it, or after renaming the project. |
| `compose_model` | The last reading of its compose file: the [resolved model](../glossary.md#modelo-resuelto), or Compose's error, with the fingerprint of the files it was made with (see [compose.md](compose.md#the-resolved-model)). |
| `https` | Whether the [site](../glossary.md#sitio) forces HTTPS. |
| `created_at`, `updated_at` | Dates. |

The [upstream](../glossary.md#upstream) (the web [service](../glossary.md#servicio) and its port inside the container) is a row of `project_services` marked as web; the model gives it as `webService`. The row also stores who chose that service and port (`source`): the user (`user`), the compose file's `dockyard.*` labels (`label`) or Dockyard's detection (`detected`).

The other services of the compose file also have their row. [`ProjectServices`](../../../app/Dockyard/Projects/ProjectServices.php) brings them up to date every time Dockyard publishes the project (when registering, editing or starting it, or changing its HTTPS) and on every `sync`: it stores the subdomain, the port and whether it is Vite according to its `dockyard.*` labels (source `label`) or what it detects (`detected`), and deletes the rows of services the compose file no longer has. It never overwrites the web row, which the registration resolves, nor those with source `user`, and if the compose file is missing or invalid it changes nothing. It only writes what changed, so reading the same compose file again doesn't notify the windows. The user changes them in the Services tab or with `dockyard service`, and then they have source `user` (see [compose.md](compose.md#configuring-the-services)).

The database rejects a repeated slug or folder even if two processes register at the same time, and the model refuses to save a slug that isn't a valid name or that Dockyard uses for itself: the slug names files inside `~/.dockyard` and the Compose project.

## The slug

The slug comes from the name the user gives or, if they give none, from the folder's name. First the display name is cleaned ([`DisplayName::clean()`](../../../app/Dockyard/Support/DisplayName.php): no line breaks, control characters or backslashes, because it ends up inside generated files). Then [`Slug::make()`](../../../app/Dockyard/Support/Slug.php):

- turns `_` and `.` into hyphens and converts everything to lowercase ASCII;
- keeps only letters, digits and single hyphens;
- cuts it to the maximum length of a DNS label (see the [slug rule](../glossary.md#slug)).

`My Shop_v2` becomes `my-shop-v2`. If nothing is left (a name made only of symbols), registration fails.

**Reserved names** (`Slug::isReserved()`). Which names a project doesn't accept, including those of add-ons, is in the [manual](../manual/projects.md#name-and-domain). They are reserved because a project with those names would share the Compose project of the router or of an [add-on](../glossary.md#complemento); with an add-on, it would also share a name on the [shared network](../glossary.md#red-compartida). [Operation keys](../glossary.md#clave-de-operacion) carry a type, so they don't reserve names. The list and the prefix are in `config/dockyard.php` (`reserved`): a new name is added there, as a slug, and the app, the CLI and the router's “project not registered” page respect it.

## Register

`Dockyard::link()` does the registration. It is called by `dockyard link`, the main window's add dialog and, to register again, the project view.

Before preparing the compose file or asking about the folder's one, `dockyard link` checks the name with `Dockyard::assertCanLink()` (the same name checks `link()` does), and the generated compose warning only shows once the project is registered. The main window's add dialog does the same while typing: a reserved name or one belonging to an add-on shows as an error in the “Name” field and disables “Add project”.

```mermaid
flowchart TD
    A[Folder and optional name] --> B{Does the folder exist?}
    B -- No --> X1[Error]
    B -- Yes --> R{Is the folder already<br>registered?}
    R -- "Yes" --> R1{Would the name change<br>its slug?}
    R1 -- Yes --> X5[Error: use<br>dockyard rename]
    R1 -- No --> E
    R -- No --> C[Slug from the name or the folder]
    C --> D{Reserved or<br>an add-on's?}
    D -- Yes --> X2[Error]
    D -- No --> E{Does the slug already<br>belong to another folder?}
    E -- "Yes, without --force" --> X3[Error: use --name<br>or --force]
    E -- "No, or with --force" --> F[Detect the stack<br>and read the compose file]
    F --> G{Valid compose file?}
    G -- No --> X4[Error with the list<br>of problems]
    G -- Yes --> H[Choose web service and port]
    H --> I{Does it replace<br>another project?}
    I -- Yes --> J[Stop it; if Docker<br>can't, error]
    I -- No --> K
    J --> K[Save in a transaction<br>and delete the replaced one]
    K --> L[Write site and override<br>and reload Caddy]
```

Nothing is saved or written until everything before has passed: invalid data leaves the registry and the containers as they were. The generated compose file isn't written earlier either. If Caddy rejects the configuration at the end, the project stays registered and the rejection arrives as a [warning](operations.md#warnings) (see [router.md](router.md#reloading-and-syncing)).

### The web service and the port

It is chosen in this order:

1. **Service:** the one passed (`--service`). If not, the one the registration already had, if it is still in the compose file. If not, the one the compose file suggests (labels, typical names, the first with ports; see [compose.md](compose.md#the-web-service-and-its-port)).
2. **Port:** the one passed (`--port`). If not, the one it already had, if the service didn't change. If not, the `dockyard.port` label of that service; else a common web port it declares (80, 8080, 8000, 3000), else its first port. If there is none, the typical port of the detected framework and, last of all, 80.

A port has to be between 1 and 65535.

A service or a port that is passed stays as the user's choice. One that is kept keeps who chose it, and one that comes from the compose file counts as from the labels if the service has `dockyard.service` or `dockyard.port`, or as detected if not. Saving a generated compose file passes the service and port it suggests, so they also stay as the user's choice. In the project view, only a service or a port that changes becomes the user's.

### HTTPS

The value passed (`--https` / `--no-https`). If not, the one from the previous registration. If not, the “HTTPS by default” setting (`https_by_default`, see [Settings](../manual/settings.md#preferences)). The certificate is issued when starting or when enabling HTTPS, not when registering.

### The Compose project

With the folder's compose file, the Compose project is the slug: that way a new registration finds the volumes of a previous one with the same name. With a generated compose file, Dockyard owns the containers and volumes and doesn't want to inherit someone else's: if containers, volumes or another registration with that name already exist, it uses `<slug>-1`, `<slug>-2`… In both cases, the name that isn't the slug is stored in the `compose_project` column.

For that it asks Docker. If Docker doesn't respond, it doesn't just take a name as free: it keeps the first one no other registered project uses and leaves a [warning](operations.md#warnings) that it couldn't check for old containers or volumes. A query that can't answer is never read as “there is nothing” (see [overview.md](overview.md#docker)).

A project keeps its Compose project for life: registering the same folder again doesn't change it, and neither does renaming it, so its containers and volumes (databases, for example) stay with it. That's why a renamed project can run as its old slug, and a new registration with that slug, even with its folder's compose file, gets `<slug>-1`: two projects never share a Compose project.

### Registering again, overwriting and renaming

| Case | What happens |
|---|---|
| Same folder | The registration is overwritten and the slug, service, port and HTTPS it had are kept. Without a name, the display name too. A new name that gives the same slug changes only the display name; one that would change the slug is rejected and points to `dockyard rename`: the slug is the project's identity, and changing it changes its domain and its certificate. |
| Another folder with the same slug | Fails, except with `--force` (or “Overwrite” in the app). With `--force` the previous project is removed as with `dockyard unlink`: its containers are stopped (and, with a generated compose file, its volumes are deleted) and its files are deleted. Those volumes and images are deleted after the new registration is saved; if Docker can't delete them, the registration goes ahead with a warning. The new one inherits nothing from it: no service, port, HTTPS, customizations or creation date. |
| Same folder, new slug | Only with an explicit rename, `Dockyard::rename()` (`dockyard rename` or the project view), which changes the display name and the slug at once. What the user sees is in the [manual](../manual/projects.md#change-the-domain). If the project has containers, they are stopped first, because their alias on the network is still the old slug, and they are not started again on their own. If Docker can't stop them, the rename fails without changing anything. The [custom override](../glossary.md#override-personalizado) and the [custom directives](../glossary.md#directivas-personalizadas) move to the new slug, a generated compose file follows it, and the old entry is deleted along with its site, [override](../glossary.md#override), certificate and [thumbnail](../glossary.md#miniatura). If one of them can't be moved, the rename is undone: the project gets its name and files back, and stays stopped. |

The old slug's certificate is deleted with its entry; the new domain's is issued when starting or when enabling HTTPS.

## Update

`Dockyard::update()` changes the display name, the web service, the port or the HTTPS of a registered project, and writes its site and its override again. Changing the name doesn't change the slug. The project view's form uses it.

## Stopping a single service

`Dockyard::startService()`, `stopService()` and `restartService()` act on one service of the project and [`ProjectRunner`](../../../app/Dockyard/Projects/ProjectRunner.php) runs them with Compose:

| Action | Compose | The mark |
|---|---|---|
| Stop | `stop <service>`, with the Compose project name alone: a broken compose file doesn't prevent it. What depends on it keeps running | Sets it, if Compose didn't fail |
| Start | `up -d <service>`, with the checks and steps of starting the project. Compose starts its dependencies too | Clears its own and that of every service left running |
| Restart | `up -d --force-recreate <service>`: applies what changed in the compose file | Like starting |

**The mark** is `project_services.stopped_by_user`. [`ContainerStatus`](../../../app/Dockyard/Support/ContainerStatus.php) leaves the marked services out when deciding between `running` and `partial`, so the project keeps running, also if the stopped one is the web service; with all of them stopped, the project is stopped. It only counts while the service doesn't run. A `docker stop` or a `dockyard compose stop` doesn't set it: the project is left in `partial`.

- **Starting or restarting the whole project** (`start()`) starts every service and clears the marks.
- **A start no one asked for that project** (`resume()`: when Dockyard opens, when the machine is recovered or when it restarts to change its resources or update the tools) leaves them stopped with `--scale <service>=0`, which doesn't create their container and makes Compose not wait for them. If all of them are marked, it starts them: otherwise nothing would start.
- **Applying Caddy directives or changing HTTPS** doesn't start stopped services; a change in an override takes effect on start or restart.
- **Registering the folder again, configuring the service, resetting it or changing the compose file** keeps the mark. It goes away when the compose file no longer has the service.

## Sharing on the internet

`Dockyard::share()` publishes a running project at a single address. [`ProjectSharing`](../../../app/Dockyard/Sharing/ProjectSharing.php) coordinates it:

```
internet → cloudflared or ngrok (on the Mac) → 127.0.0.1:<port> → gateway (nginx) → dockyard-caddy → the project
                                                                                  → the Vite server
```

- **The tunnel** ([`Tunnel`](../../../app/Dockyard/Sharing/Tunnel.php)) is the Homebrew program the first-run assistant installed (sharing never installs anything), launched in the background with a configuration file Dockyard writes, never with the one the program may have on the Mac. The user's settings for that project are added to it ([`CustomTunnel`](../../../app/Dockyard/Sharing/CustomTunnel.php), `custom/<slug>.ngrok.yml` and `custom/<slug>.cloudflared.yml`); they are checked before anything starts and can't change where the tunnel goes or its log. The public address is read from its log. It inherits the lock `state/_share.<slug>.lock` and holds it until it ends: a free lock means there is no tunnel, however it ended.
- **The gateway** ([`ShareGateway`](../../../app/Dockyard/Sharing/ShareGateway.php)) is one nginx container per shared project, in a Compose project of its own (`dockyard-share-<slug>`), which only listens on `127.0.0.1`. It exists because Caddy can't rewrite the body of a response.
- **Its configuration** ([`GatewayConfig`](../../../app/Dockyard/Sharing/GatewayConfig.php)) turns the local addresses in the responses into the public one, sends Vite only its own paths and its WebSocket, and serves each subdomain at `/_dockyard/<subdomain>/`. The app receives the request with its local domain, so its `.env` doesn't change. In Livewire pages it leaves alone the addresses inside a snapshot: it is signed.
- **What travels through the tunnel** leaves the gateway compressed with gzip, except images, fonts and event streams. It keeps the `ETag` of each file with a mark of what it changed in it, so a browser that comes back only downloads what changed, and never keeps the addresses of an earlier share.

Changing HTTPS ends the share, because the gateway reaches the site with the scheme it started with. Stopping, removing and renaming the project, and the teardown, end it too; restarting it doesn't.

## Remove

`Dockyard::unlink()` (`dockyard unlink`) stops the project with `docker compose down` and deletes everything Dockyard has about it in the home, including the state and log of its [operations](operations.md#the-state) (the project's and its thumbnail's): the list of files is in [persistence.md](persistence.md#what-is-deleted-and-when). That way, a new project with the same slug starts clean. What is deleted and what stays, as the user sees it, is in the [manual](../manual/projects.md#remove-a-project).

- With the folder's compose file, the containers, volumes and images belong to the user: they are only stopped.
- With a generated compose file, Dockyard owns its resources: `down --volumes --rmi local`, and the generated compose file is deleted. `--rmi local` only deletes the images Compose built, not the ones the compose file names with `image:` (Vite's Node image, for example), which other projects may use.

Nothing is deleted until Docker has stopped the containers: if it can't, `unlink` fails with its error.

With `--keep-running`, `Dockyard::unlinkWithoutStopping()` deletes the same without stopping the containers. With a generated compose file, its volumes stay in Docker without an owner (see [compose.md](compose.md#generated-compose)).

## Finding the project of a folder

[`ProjectLocator::resolve()`](../../../app/Dockyard/Projects/ProjectLocator.php) accepts a slug or a folder. With a folder, only a project registered in that folder or in a parent folder counts (the deepest one, if there are nested projects). A folder that merely has the same name as a project doesn't count. That's how the CLI resolves the project you are in (see [cli.md](cli.md#how-the-project-is-resolved)).

Folders are compared as the registry stores them, normalized with [`FolderPath::normalize()`](../../../app/Dockyard/Support/FolderPath.php): with symbolic links resolved, without a trailing slash and, on a case-insensitive disk (macOS's, out of the box), with each part written as it is on disk. `realpath()` alone isn't enough: it keeps the case it receives, and `/users/ana/shop` and `/Users/ana/shop` would be two folders. A folder that doesn't exist stays as written, without the trailing slash.

## Stack detection

[`ProjectDetector`](../../../app/Dockyard/Detection/ProjectDetector.php) recognizes a folder's stack by its manifests, without running anything. It returns a [`DetectedStack`](../../../app/Dockyard/Detection/DetectedStack.php): language, framework, framework version, runtime version, Node version, typical port, color and the files that gave it away.

It only recognizes three stacks; what that means for the user is in the [manual](../manual/projects.md#with-its-compose-file-or-a-generated-one). They are tried in this order and the first wins, so a Laravel project with Vite in its `package.json` comes out as Laravel:

| Order | Stack | Recognized by | Version |
|---|---|---|---|
| 1 | Laravel | `laravel/framework` in `require` or `require-dev` of `composer.json` (Statamic requires it too, so it counts as Laravel) | The package's in `composer.lock` or its constraint; the runtime, from `require.php` or, when they ask for a newer one, from the packages of `composer.lock`, and Node, from `.nvmrc`, `.node-version` or `engines.node` |
| 2 | WordPress | `johnpbloch/wordpress` or `roots/wordpress` in `composer.json`, or `wp-config.php`, `wp-config-sample.php` or `wp-content/` | The one in `wp-includes/version.php`, only when recognized by its files (by `composer.json`, none); the runtime, from `require.php` |
| 3 | Vite | `vite` in `dependencies` or `devDependencies` of `package.json`, whether or not it uses Vue, React or Svelte (TypeScript if there is a `tsconfig.json` or the `typescript` dependency) | The `vite` constraint; the runtime, from `.nvmrc`, `.node-version` or `engines.node` |

Any other folder has the “unknown” stack (`Unknown`). It is registered anyway if it has its own compose file; without one, it isn't (see [compose.md](compose.md#generated-compose)).

What the stack is used for:

- **The framework's typical port** is the last resort when choosing the upstream's port.
- **The compose draft** for a folder without one is chosen by the stack, and without one of the three there is no draft (see [compose.md](compose.md#generated-compose)).
- **The interface** shows the language, the framework, its color and its initials.

The stack is stored in the database when the project is registered (`projects.stack`, with the time in `stack_detected_at`). After that, `Dockyard::stack()` reads it from there and only detects it again when something could have changed it:

- a manifest was written in the second of the detection or later (the list is in the detector's `MANIFESTS` constant);
- the folder changed, which is what happens when a manifest is added or removed.

Only file dates are looked at, so the project list doesn't read `composer.lock` on every render. A file with a future date doesn't count until its time comes: if it did, every render would detect again and write to the database, and that write would make the supervisor refresh the windows endlessly. When detecting again only those two columns are written, without saving other pending changes of the model. A project whose folder no longer exists keeps the last stack.

A detector that reads a new file has to add it to `MANIFESTS`; otherwise, changes to that file go unnoticed.
