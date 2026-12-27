# Compose: reading, override and generated compose file

How Dockyard reads a [project](../glossary.md#proyecto)'s compose file without modifying it, what it adds on top with its [override](../glossary.md#override), how it creates a [generated compose file](../glossary.md#compose-generado) for folders that don't have one, and how the user's customizations are added. It is for whoever touches that part of the code and for whoever wants to know why their project starts with a certain configuration.

What people using the app see and can change is in the manual: [customization](../manual/customization.md).

**Base rule:** the project's file is never modified. Everything Dockyard needs goes in its own files, passed to Compose with `-f`.

## Which files are passed to Compose

```mermaid
flowchart LR
    P["1. Project's compose file, with its overrides<br>(or the generated one)"] --> PO["2. Project override<br>compose.dockyard.yml<br>(only if it exists)"]
    PO --> O["3. Dockyard's override<br>overrides/#lt;slug#gt;.yml"]
    O --> C["4. Custom override<br>custom/#lt;slug#gt;.yml<br>(only if it has content)"]
    C --> R["docker compose -p #lt;Compose project#gt;<br>--project-directory #lt;folder#gt;"]
```

Compose merges the files in that order, so the last one wins. `--project-directory` makes relative paths point to the project folder, also in a generated compose file that lives in `~/.dockyard`. The [Compose project](../glossary.md#proyecto-de-compose) is explained in [projects.md](projects.md#the-compose-project).

The project's files are the ones Compose would load on its own in the folder: the ones `COMPOSE_FILE` lists in its `.env` (separated by `COMPOSE_PATH_SEPARATOR`, `:` if not given) or, if there are none, the first that exists of `compose.yaml`, `compose.yml`, `docker-compose.yml` and `docker-compose.yaml`, followed by the first of `compose.override.yml`, `compose.override.yaml`, `docker-compose.override.yml` and `docker-compose.override.yaml`. When it receives `-f`, Compose stops looking for them, so Dockyard repeats that search: [`ComposeFiles`](../../../app/Dockyard/Compose/ComposeFiles.php) finds the files (`locate()` the main one, `locateAll()` all of them) and reads the variables of the folder's `.env` (`variables()`), the ones substituted in the compose file. A generated compose file is a single file. On top of either goes the [project override](../glossary.md#override-del-proyecto), if the folder has one ([Project override](#project-override)).

`ProjectCompose::composeFiles()` builds the list; only files that exist go in. When stopping (`stop()`), `ProjectRunner::takeDown()` passes no file and no folder: it brings the project down by the name of its [Compose project](../glossary.md#proyecto-de-compose) alone, because Docker finds its containers by their label. Compose then runs from `/var/empty`, a folder that is always empty on macOS, and without `COMPOSE_FILE`, `COMPOSE_PATH_SEPARATOR`, `COMPOSE_ENV_FILES` or `COMPOSE_PROFILES` in its environment: with no files, it would look for a compose file and a `.env` in the folder it is launched from and in every parent (`Docker::compose()`). So a broken compose file, a broken [custom override](../glossary.md#override-personalizado) or a moved folder never prevents stopping it; removing the project (`unlink()`) goes down the same way. Starting, instead, is refused when the folder no longer exists.

## Reading the compose file

Three pieces share the reading. [`ProjectCompose`](../../../app/Dockyard/Projects/ProjectCompose.php) decides which of the project's files are read (the ones above, without Dockyard's) and where the model comes from: the [resolved model](#the-resolved-model) when there is one and, if not, the files, which it hands to the inspector. [`ComposeInspector`](../../../app/Dockyard/Compose/ComposeInspector.php) reads those files with [`ComposeFallbackReader`](../../../app/Dockyard/Compose/ComposeFallbackReader.php), which reads the YAML and merges it like Compose (with the `!override` and `!reset` tags), and analyzes the model, wherever it comes from; without the CLI or without files handed to it, it finds them itself with `ComposeFiles`. It returns a [`ComposeReport`](../../../app/Dockyard/Compose/ComposeReport.php) with, for each service: its ports in the container (`expose` and `ports`), the ports it publishes on the machine, its networks, its aliases and its `dockyard.*` [labels](../glossary.md#etiquetas-dockyard), and with the web service and port it suggests ([The web service and its port](#the-web-service-and-its-port)).

That report is only what the compose file says. `ProjectCompose::inspect()` also applies, with `ProjectServices::configure()`, what the user saved (see [Configuring the services](#configuring-the-services)) and returns a configured report: `ComposeReport::withConfiguration()` sets the subdomains, Vite servers, warnings and host ports that come from there, and `assertConfigured()` stops an unconfigured one from being used where the user's choice is needed.

| Problem | Effect |
|---|---|
| No compose file, invalid YAML, not a mapping, no services | **Error:** it can't be registered or started. `InvalidComposeException` carries the list. |
| A `dockyard.port` label outside 1–65535 | **Error.** |
| A service name outside Compose's pattern or starting with `-` | **Error.** |
| The web service's port isn't known | **Warning:** you have to set `dockyard.port` or choose it by hand. |
| An invalid, repeated or portless `dockyard.host` label | **Warning:** that subdomain isn't routed. |
| A service with `network_mode` that is routed or is Vite | **Warning:** it can't join the shared network, so Caddy can't reach it. It can't be chosen as the web service: registering or changing the upstream to it fails. |

Each `ports:` entry is read by [`PortMapping::parse()`](../../../app/Dockyard/Compose/PortMapping.php), the only reader, used by the inspector and the override. It understands the short form (`8080:80`, `127.0.0.1:8080:80/tcp`, ranges like `8000-8001:80`) and the long one (`target`, `published`, `host_ip`). Before anything else it substitutes variables with the project's `.env`, like Compose, and with their default values: `${FORWARD_DB_PORT:-3306}:3306` publishes 3306, not the range 0–3306. It also stores the address it is published on (`hostIp`, without brackets; `null` for all), which the report gives as `host_ip`.

A port only counts if it is a number from 1 to 65535; a variable without a default value or an odd value is ignored.

### The resolved model

With the Docker CLI, Dockyard reads the compose file the way Compose reads it: [`ComposeResolver`](../../../app/Dockyard/Compose/ComposeResolver.php) runs `docker compose config --format json` with the same `-f`, `-p` and `--project-directory` it is started with, and the inspector reads the [resolved model](../glossary.md#modelo-resuelto) it returns: the merged files, with `include`, `extends`, profiles and the `.env` variables already applied.

- **It is stored** in `projects.compose_model`, only the part Dockyard reads (per service: the image, whether it builds or has an `entrypoint`, `user`, the command only if it is a template's, `ports`, `expose`, the names of its networks without their settings, `network_mode`, the volumes and only the `dockyard.*` labels; and the name of each network and whether each volume is external; never the `environment`, which holds secrets), with a fingerprint of the content of the files and the `.env` (`xxh128`). While the fingerprint doesn't change, the stored one is used and no process is launched, not even when rendering the app. When syncing (`sync`), when registering again and when starting the project it is requested again: the fingerprint doesn't cover the files of `include:`, `extends:` or `env_file:`.
- **Fallback.** If `docker compose config` fails (a required variable is missing, an included file doesn't exist), [`ComposeFallbackReader`](../../../app/Dockyard/Compose/ComposeFallbackReader.php) reads the YAML of the merged files like Compose: mappings recursively, lists joined without repeats and scalar values replaced. The Compose tab says so (“Approximate reading”, with Compose's error), and the error is stored with the fingerprint so the process isn't repeated. Without the Docker CLI the same fallback is used, without a warning.
- What can't be read well without Compose (variables without a default value, `include`, profiles) is exactly what the fallback approximates; with Compose, what the app shows is what starts.

### The `dockyard.*` labels

They are optional: without them Dockyard guesses. What each one does and how it is written is in the [manual](../manual/customization.md#dockyard-labels). The inspector reads them into the `ComposeReport` and they count as source `label`: what the user chooses in the app or with `dockyard service set` wins over them ([Configuring the services](#configuring-the-services)).

**They don't win over an already stored web service.** `dockyard.service` and `dockyard.port` only decide the web service when the project doesn't have one: when registering it again, `Upstream::defaultService()` keeps the previous web service as long as it is still in the compose file, and its port if the service doesn't change (see [projects.md](projects.md#the-web-service-and-the-port)). So changing `dockyard.service` in a registered project doesn't move its domain; it is changed in the Services tab or with `dockyard service set`. The exception is saving a generated compose file, which registers the project again passing the service and port from its labels (see [Generated compose](#generated-compose)). `dockyard.host` and `dockyard.vite` are read again every time the project is published (see [projects.md](projects.md#what-is-stored)).

### The web service and its port

```mermaid
flowchart TD
  subgraph Service
    A{Any service with<br>dockyard.service?} -- Yes --> W[That service]
    A -- No --> B[Services with<br>dockyard.host are set aside]
    B --> C{Is any named web, app, nginx,<br>caddy, apache, httpd, server,<br>frontend, laravel.test, php or api?}
    C -- Yes --> W2[The first from that list]
    C -- No --> D{Does any declare ports?}
    D -- Yes --> W3[The first with ports]
    D -- No --> W4[The first service]
  end
  subgraph Port
    P1{Does it have dockyard.port?} -- Yes --> PP[That port]
    P1 -- No --> P2{Does it declare 80, 8080,<br>8000 or 3000?}
    P2 -- Yes --> PC[The first of those,<br>in that order]
    P2 -- No --> P3{Does it declare any port?}
    P3 -- Yes --> PF[The first]
    P3 -- No --> PS[The typical port<br>of the detected framework]
  end
```

The port comes from a single rule, `ComposeReport::portOf()`, used by the inspector (the suggested port and the port of each `dockyard.host` subdomain) and, through `declaredPort()`, for the port of a given service when nothing else chose one (the default for each service when configuring). A service with `network_mode` is not suggested unless all of them have it. It is a suggestion: when registering, what is passed or what was already stored wins (see [projects.md](projects.md#the-web-service-and-the-port)). The user can choose another from the app, without labels ([Configuring the services](#configuring-the-services)).

### Extra subdomains

A service with `dockyard.host: <label>` (other than the web one) is served at `<label>.<slug>.localhost`. The label has to be a single DNS word (letters, digits and hyphens) and the port is chosen the same way as the web service's, without the framework fallback. If two services ask for the same label, only the first is routed.

## Configuring the services

Each service of the compose file has a row in `project_services` with its configuration and where it comes from (`source`). Each source wins over the next:

1. **The user** (`user`), from the project's Services tab or with `dockyard service set`.
2. **The compose file's** `dockyard.*` **labels** (`label`).
3. **Dockyard's detection** (`detected`).

[`ProjectServices`](../../../app/Dockyard/Projects/ProjectServices.php) keeps the rows up to date with the compose file (`remember()`, which never overwrites a user's choice) and turns them into the routing Dockyard writes (`configure()`): the subdomains, the Vite servers and the host ports. The labels of a service the user configured are ignored; if a label asks for a subdomain a user's choice already uses, it isn't routed and a warning is given.

What the user can choose for a service (web service, subdomain, port and Vite) is in the manual: [Which service gets the domain](../manual/projects.md#which-service-gets-the-domain) and [Give another service a subdomain](../manual/projects.md#give-another-service-a-subdomain).

- **It is validated before saving**, in the request (`Dockyard::assertCanConfigureService()`): the service is in the compose file, the subdomain is valid and free, the port is between 1 and 65535, and a service with `network_mode` isn't routed. Saving runs in the background as a project operation (`dockyard:service set`), because it publishes the project again and reloads Caddy.
- **“Back to the compose file”** (`dockyard service reset`) forgets the choice: the compose file decides again. If it was the web service, the domain goes back to the one the compose file suggests. A service stopped by hand still counts as such.
- **A configured service that disappears from the compose file** is kept with a warning, in case it comes back; “Forget” deletes it.
- The configuration's warnings (not the compose file's) light up the Services tab's `state-dot`.

### Host ports

Two projects that publish the same host port can't run at the same time: Docker doesn't start the second one. How the user sees and solves it is in the [manual](../manual/projects.md#two-projects-with-the-same-port). [`HostPorts`](../../../app/Dockyard/Projects/HostPorts.php) looks for those clashes between the project and the other registered projects and the add-ons. It compares the ports that are really published: without the router's, which the override frees, and with what the user chose. A port taken by another program on the machine doesn't count: only what Dockyard registers counts.

- **For each clash it proposes** the first port, starting from the next one, that no project or add-on publishes and that nothing on the machine listens on (`Host::portInUse()`).
- **Moving the port or no longer publishing it** is stored per service in `project_services.published_ports` (`{"3306": 3307}`, or `null` to not publish it), in the request and without an operation: nothing running changes until the project starts and Dockyard writes the override.
- **Starting fails before touching Docker** if a running project or add-on publishes one of its ports, with the port and the command that solves it (`ProjectRunner::start()`).

## The Dockyard override

[`ComposeOverride`](../../../app/Dockyard/Compose/ComposeOverride.php) generates `~/.dockyard/overrides/<slug>.yml` every time the project is published: when registering it, updating it, starting it and changing its HTTPS. It is always overwritten: it isn't edited by hand. It does the following:

1. **Connects to the [shared network](../glossary.md#red-compartida)** with an alias:
   - the web service, with the [slug](../glossary.md#slug) (`shop`);
   - each service with `dockyard.host`, with `<slug>-<label>` (`shop-vite`), also if it is the web service: then it carries both aliases and Caddy uses the second;
   - each service with `dockyard.vite`, with `<slug>-<service>`.

   An alias of those last two that would exceed 63 characters, the maximum of a DNS label, is trimmed and ends with an 8-character hash ([`NetworkAlias`](../../../app/Dockyard/Compose/NetworkAlias.php)): Caddy wouldn't resolve the long one. The alias is internal; the subdomain doesn't change.

   [Caddy](../glossary.md#caddy) always arrives through those aliases, so it doesn't depend on what the containers are called. The network is declared `external: true`. If the project already declared the `dockyard` network under another key, that key is used. A service with `network_mode` isn't connected: Compose doesn't allow giving it networks.
2. **Keeps the project's network.** If the service didn't declare networks or has `default` among them (the resolved model always lists it that way), `default` is added too: giving it only the shared network, Compose would take it off the project's network and it would stop seeing its database.
3. **Frees the [router](../glossary.md#router)'s ports.** If a service publishes the router's HTTP or HTTPS port on the machine (the ones in [Settings](../manual/settings.md#preferences)), the override rewrites its `ports` list without them with `!override`, or empties it with `!reset []` if none is left. Without this the project wouldn't start: the port is already taken. It also applies the [host ports](#host-ports) the user moved (the entry is rewritten in long form with the new port) or stopped publishing (it is removed).
4. **Gives HTTPS to Vite.** If the project has HTTPS and its certificate exists, each `dockyard.vite` service receives the site's certificate and key (never the CA) read-only, `VITE_DEV_SERVER_CERT` and `VITE_DEV_SERVER_KEY`, `APP_URL=https://<domain>` and `extra_hosts: <domain>:0.0.0.0`. Vite listens on the host of `APP_URL`; pointing it at `0.0.0.0` makes it listen on all interfaces, so the published port reaches it. `laravel-vite-plugin` then writes `public/hot` with `https://<domain>:<port>`, as Laravel Herd does. When HTTPS is enabled or disabled, running Vite services are recreated, because they only read the certificate at startup.
5. **Tells Laravel that the site has HTTPS.** The router ends the HTTPS and reaches the container over HTTP, so Laravel would write its links and forms with `http://`, and browsers warn about them or block them. With HTTPS and its certificate, the web service of a Laravel project gets `HTTPS=on`, the variable a server that does end the HTTPS tells PHP with: there is no need to set up `trustProxies`. It isn't set when the compose file already defines it. PHP only sees it when it runs in the web service: with nginx and PHP-FPM in separate services, the project has to trust the proxy.
6. **Mounts the shell profile in Laravel projects** (those with an `artisan` file): `~/.dockyard/shell/laravel.sh` at `/etc/profile.d/dockyard.sh`, read-only, in each service that mounts the project folder with a [bind mount](../glossary.md#bind-mount). Its source is [resources/shell/laravel.sh](../../../resources/shell/laravel.sh). It provides the `artisan` function, which only runs from the folder that has the `artisan` file; in interactive shells, `ls` and `grep` with color and, in bash, a colored prompt. It is written over the same file and not [atomically](../glossary.md#escritura-atomica), because a container that mounts a single file would keep seeing the old one if it is replaced; it has `0644` permissions so the container's user can read it. Containers get it when they are recreated (`dockyard up`).

7. **Runs Node as your user in a generated compose file.** The Node images start as `root`. Two things then fail: the `node_modules` volume belongs to `root`, and `dockyard npm install`, which runs with the Mac's `uid:gid`, can't write in it (`EACCES`); and `dockyard composer install` fails while Vite runs (`touch(): Utime failed`), because in the folders Colima shares (virtiofs) a file just created belongs, for about a second, to the first user that looks at it, and Vite looks at all of them. So the service gets:
   - `user:` with the `uid:gid` of whoever uses the Mac ([`HostUser`](../../../app/Dockyard/Support/HostUser.php), the same as the [tools](cli.md#tools)) and `HOME=/tmp`, because that user has no folder of its own in the image;
   - `depends_on` on `dockyard-node-modules`, a service that gives the volume to that user with `chown` and ends. `user:` alone isn't enough: a volume that already exists would still belong to `root`. This also repairs earlier projects, without deleting anything, when they start. Its finished container doesn't count for the project's state (`ContainerListing::containers()`);
   - with pnpm or yarn, the same command with the links of `corepack enable` in `/tmp`, because it puts them in a folder of `root`'s, and without the `--` that earlier drafts had before `--host`.

   It is only done where it is known to break nothing ([`NodeServices`](../../../app/Dockyard/Compose/NodeServices.php)): the compose file is generated, the service uses the official `node` image, mounts the `node_modules` volume, keeps the template's command and has no `user`, `build` or `entrypoint`, nor in the [custom override](#custom-override). With another command (`apk add`, a global install) it may need `root`, and it is left as it is. PHP stays as `www-data`: its services don't stop dependencies from being installed.
8. **Makes Vite look at the files** when the engine doesn't tell the containers about the ones that change on the Mac (`reportsFileChanges()`, see [container-environment.md](container-environment.md#external-mode)): without that notice it doesn't reload. The `dockyard.vite` services, also those of a compose file of the user's, and the one of a Vite project with a generated compose file get `CHOKIDAR_USEPOLLING=1` and `CHOKIDAR_INTERVAL=300`. Every 300 ms and not every 100, which is its default, because it looks at `vendor/` too. These variables win over `vite.config`, so they aren't set when that file mentions `usePolling` (`ComposeTemplate::setsPolling()`), nor when the compose file already defines one of them.

What the override doesn't touch stays as in the project's compose file. The app's Compose tab shows the override and which ports it frees.

## Generated compose

For a folder without a compose file, `Dockyard::draftCompose()` prepares a draft from the detected [stack](../glossary.md#stack) (see [projects.md](projects.md#stack-detection)). The app generates it and registers the project without showing it first. What the user sees (what each template starts, how it is edited and rebuilt) is in the [manual](../manual/customization.md#the-generated-compose-file). `dockyard link` does the same without asking ([cli.md](cli.md#subcommands)). Registering the folder again keeps the generated compose file, with whatever was edited in it. It is stored in `~/.dockyard/composes/<slug>.yml` and the project folder isn't touched.

There is only a draft for Laravel, WordPress and Vite. A folder without a compose file that is none of the three isn't registered: `LinkPreview::$needsCompose` marks it, the add dialog explains it and disables the button, and `dockyard link` and `dockyard check` fail with the same reason. With its own compose file it is registered like any other.

[`ComposeTemplate`](../../../app/Dockyard/Compose/ComposeTemplate.php) chooses a template from [stubs/compose](../../../stubs/compose), or the one the user edited in `~/.dockyard/stubs/compose` (see [The published stubs](persistence.md#the-published-stubs)), which starts with the common header of `header.stub`. A draft already saved doesn't change with its template:

| Template | For |
|---|---|
| `wordpress` | WordPress |
| `php` | Laravel without `vite.config.*`: `app`, `queue` and `scheduler` |
| `laravel` | Laravel with `vite.config.*`: the same as `php`, plus a `vite` service |
| `vite` | Vite, with `dev --host 0.0.0.0 --port 5173` (with npm, `dev -- --host …`: pnpm and Yarn 2 or later would hand that `--` over to Vite, which then ignores its options) |

Details that matter:

- **Pinned images, of the project's version.** Each image has an exact version in `config('dockyard.compose_images')` (the [tools](cli.md#tools) pick the same way, with `PinnedImages`, and Composer uses the `-cli-alpine` ones of `config('dockyard.tool_images')`). PHP and Node have one image per series, and the draft uses the one for the series the project asks for (`require.php` of `composer.json`, or the one the packages of `composer.lock` need when it is newer; `.nvmrc`, `.node-version` or `engines.node`). Composer locks packages for the PHP it runs with: dependencies installed with the Mac's PHP 8.5 may ask for 8.4.1 even if `composer.json` says `^8.3`, and on PHP 8.3 the site would answer with a 500 error. If it doesn't ask for one or it isn't in the list, it uses the first, the default. In a Laravel project with Vite each service gets its own: `app` the PHP one and `vite` the Node one. If the project doesn't ask for a Node version, `vite` gets the one for its version of Laravel from `config('dockyard.laravel_node')`: the Node LTS when that version came out, the one its lock file was made with (Laravel 13 → 24; 12 → 22; 11 and 10 asked for 20 and 18, which are no longer listed, so they get the default). A Laravel newer than the table gets the newest row, so each new version of Laravel adds its own. Only series that still receive fixes are listed: a project on PHP 8.1 or Node 20 gets the default and is adjusted by hand if needed. Changing a version only affects new drafts: the saved compose file belongs to the user.
- **`node_modules` in a named volume.** The `vite` and `laravel` templates mount `node_modules` on the Compose project's `node_modules` volume, not in the folder: its native binaries are for Linux and don't work on macOS. Being named, it survives `dockyard down` and everything isn't reinstalled on every start; it is deleted when the project is removed, like the other volumes of a generated compose file. The override makes it your user's (point 7 of [The Dockyard override](#the-dockyard-override)).
- **PHP extensions.** The `php` and `laravel` templates build the image with `build.dockerfile_inline` and add `intl`, `gd` and `imagick` with `install-php-extensions`: the step runs as `root` and the image switches back to `www-data` afterwards. They start from the Alpine variant of `serversideup/php`, which the template asks for by adding `-alpine` to the image in the config: with the extensions it takes about 455 MB, against 1.08 GB on Debian. Alpine comes without `bash`, so the template installs it: `dockyard shell` and the scripts that ask for it work the same. A template edited before, with a bare `{{ php_image }}`, stays on Debian, where its `apt-get` lines work. The `queue` and `scheduler` services repeat that `build` through a YAML anchor (`&php`), so each service has its own image (`<project>-app`, `<project>-queue`, `<project>-scheduler`) with the same layers, and `dockyard up` only builds them if they are missing.
- **Vite in Laravel.** The `vite` service carries `VITE_PORT` and `LARAVEL_SAIL=1`, which `laravel-vite-plugin` needs to listen on all of the container's interfaces, and publishes its port on `127.0.0.1`: the first free one from 15173 (`ComposeTemplate::VITE_PORT`) that no other generated compose file publishes, so several projects with Vite can run at once. Free means nothing listens on it on either `127.0.0.1` or `[::1]` (`Host::portInUse()`). It starts far from 5173, and from the next ones Vite tries when that one is taken, because a Vite on the machine started after the project wouldn't see the port as taken and would grab `[::1]`, which the browser tries first (see [dns.md](dns.md#ipv4-and-ipv6)); and below macOS's ephemeral ports. Already generated compose files keep their port. `laravel-vite-plugin` writes `public/hot` with `http://localhost:<port>`, or with the domain and HTTPS if the project has it (point 4 of the override).
- **Queues and scheduled tasks in Laravel.** The `php` and `laravel` templates have a `queue` service, with `php artisan queue:listen` (or `php artisan horizon` if `composer.json` requires `laravel/horizon`), and a `scheduler` service, with `php artisan schedule:work`. They mount the project folder as `app` does, so they read the same code and the same `.env`. They do not talk to `app`: they share the queue store, and they are the ones that send the mail or write to Redis, so they have to reach the add-ons. The override only attaches to the [shared network](../glossary.md#red-compartida) the services Caddy routes, which is why the template joins them to it and to `default`. Every template declares the network (`networks.dockyard`, with the name in `config('dockyard.network')`), so a service of the [project override](#project-override) can join it the same way. They have `stop_signal: SIGTERM`, so the worker finishes the job in progress, and `healthcheck.disable`, because the health check of the image asks nginx, which does not run there.
- **Labels.** The templates already mark the web service and its port with `dockyard.service` and `dockyard.port`, and the `vite` service with `dockyard.vite`.

**Editing afterwards.** Registering runs Compose, so the Compose tab does not wait for it: `Dockyard::writeCompose()` checks the new compose file in the request and saves it, and `dockyard:link` registers the project again, as an operation, with the service and port its labels mark. A compose file that is not valid is not saved: the previous one stays. If it is registering that refuses it, the new compose file is already saved and the operation says why. Only generated ones are edited: a folder's compose file belongs to the user.

**Who owns what.** With a generated compose file, Dockyard owns the containers and volumes: it uses its own Compose project (see [projects.md](projects.md#the-compose-project)) and when the project is removed it also deletes its volumes. With the folder's compose file, named volumes belong to the user and are never deleted. To recognize them even when the project is gone, the override of a generated compose file labels its named volumes with `dev.dockyard.generated` (`ComposeOverride::GENERATED_VOLUME`; not the external ones). If the project is removed without stopping it (`--keep-running`), its volumes stay and become [leftover volumes](../glossary.md#volumen-sin-dueno): Settings and `dockyard volumes` list them and delete them when no registered project uses their Compose project. A volume without the label never makes it into that list.

**Anonymous volumes are deleted when stopping.** An unnamed `- /app/node_modules` in the compose file, or an image `VOLUME` the compose file doesn't mount, creates one anonymous volume per container. `down` leaves it, and the container created afterwards gets a new one, so every `down` + `up` left one orphaned: Docker only marks it as anonymous (`com.docker.volume.anonymous`), without saying which project it belonged to, and there is no longer a way to know which one to delete. That's why everything Dockyard stops (projects, add-ons, the router and the *teardown*) goes through `Docker::composeDown()`: it finds the containers by their Compose project label (`docker ps -a --filter label=com.docker.compose.project`), stops them with `docker stop --timeout N`, deletes them with `docker rm --force --volumes` (in `rm`, `--volumes` only deletes anonymous ones) and finishes with `down --remove-orphans`, which removes the network. Since they are found by the label and not by the files, those of a service no longer in the compose file or only in the user's customization go too. What the volume held was no longer seen by any new container, so nothing that was in use is lost. Naming them in the override to reuse them was ruled out: after rebuilding the image, the volume would keep the old dependencies.

## Project override

The [project override](../glossary.md#override-del-proyecto) is a `compose.dockyard.yml` in the project folder: it is for adding a service that isn't an [add-on](../glossary.md#complemento), or changing one of the template's, without writing the whole compose file, and it is versioned with the project. Compose never loads it on its own. `compose.dockyard.yaml`, `docker-compose.dockyard.yml` and `docker-compose.dockyard.yaml` work too: the first that exists counts (`ComposeFiles::projectOverride()`). How it is written is in the [manual](../manual/customization.md#project-override).

- **It is part of the project's compose file.** `ComposeFiles::withProjectOverride()` puts it at the end of the list of `ProjectCompose::projectFiles()` and `readFolder()`, and the inspector adds it to the files it finds too (`ComposeInspector::inspect()`). So it goes into the [resolved model](../glossary.md#modelo-resuelto), its fingerprint and the `ComposeReport`: its services get a row in `project_services`, can be the web service or have a subdomain, and Dockyard's override frees the router's ports for them and mounts the shell profile. That's why it goes before Dockyard's override and not after, like the custom one.
- **A compose file not written yet is read with it on top.** The draft being registered and the generated compose file saved in the Compose tab are checked with the project override merged (`ComposeInspector::inspectContents()` and `inspectValidContents()`, with `ComposeFallbackReader::read()` on top of what was already read): what is validated is what starts. If its YAML isn't valid, the error names the file.
- **It isn't a compose file of its own.** `ComposeFiles::locate()` and `locateAll()` don't look for it, so a Laravel, WordPress or Vite folder with only this file is registered with a generated compose file and carries it on top, and `importable()` skips it. With no compose file underneath it isn't passed to Compose.
- **The shared network** is asked for with Compose, without labels: `networks: [default, dockyard]`. Every template declares the network; with the folder's compose file, the compose file itself or the project override declares it. A Vite or WordPress compose file generated by an earlier version doesn't declare it, and Compose refuses it with `undefined network` until it is added.
- **Who owns what** doesn't change: with a generated compose file, the named volumes it declares are labeled with `dev.dockyard.generated` too and deleted when the project is removed. Its `dockyard.*` labels follow the rules of [The labels](#the-dockyard-labels): `dockyard.service` doesn't move the domain of a project already registered.

## Custom override

The custom override, `~/.dockyard/custom/<slug>.yml`, belongs to the user: Dockyard creates it once with a commented template and never writes it again. [`CustomOverride`](../../../app/Dockyard/Compose/CustomOverride.php) manages it. How it is used and its rules are in the [manual](../manual/customization.md#custom-override).

- It goes as the last `-f`, so it wins in the merge.
- It only counts as active if it is a non-empty YAML mapping: the untouched template, which only has comments, isn't passed to Compose. Not when stopping either (see [Which files are passed to Compose](#which-files-are-passed-to-compose)).
- Dockyard doesn't inspect it: the web service, the ports that are freed and what the app shows come from the project's compose file, because the `ComposeReport` is made without Dockyard's files.

To change the site's Caddy configuration, the equivalent is the [custom directives](../glossary.md#directivas-personalizadas), in [router.md](router.md#custom-directives).
