# Overview

What Dockyard is inside: its pieces, how they talk to each other and the path a request takes from the browser to the container. It is the starting point for whoever is going to change the code; the rest of the [architecture](README.md) documents go into each piece.

What people using the app see and can change is in the manual: [user manual](../manual/README.md).

## What it does

Dockyard serves each [project](../glossary.md#proyecto) (a folder with its own compose file) at `https://<slug>.localhost`. To do that:

1. A [router](../glossary.md#router) ([Caddy](../glossary.md#caddy)) listens on the machine's HTTP and HTTPS ports set in [Settings](../manual/settings.md#preferences).
2. Each project connects to a Docker [shared network](../glossary.md#red-compartida), `dockyard`, with its [slug](../glossary.md#slug) as its [network alias](../glossary.md#alias-de-red).
3. The router forwards `<slug>.localhost` to that alias.

The project's compose file is never modified: what is needed to route it goes in an [override](../glossary.md#override) that Dockyard generates separately (see [compose.md](compose.md)).

## Path of a request

```mermaid
flowchart LR
    B["Browser<br>https://shop.localhost"] -->|"*.localhost → 127.0.0.1<br>(the system, no DNS)"| C
    subgraph Docker
        C["dockyard-caddy<br>HTTP and HTTPS ports"] -->|"dockyard network<br>alias shop"| W["Web service<br>of the shop project"]
        W --- D["Other services<br>(database, queues…)"]
    end
```

1. The system resolves any `*.localhost` to `127.0.0.1` on its own: there is no DNS server or resolver file (see [dns.md](dns.md)).
2. The `dockyard-caddy` container receives the request. Its [site](../glossary.md#sitio) `shop.caddy` says where it goes: `reverse_proxy shop:80`. If the project has HTTPS, it uses its certificate (see [router.md](router.md)).
3. On the `dockyard` network, `shop` is the alias of the project's web [service](../glossary.md#servicio), given to it by the override. The port is the registered [upstream](../glossary.md#upstream).
4. If the container is stopped or fails, Caddy answers with its own error page and the `X-Dockyard-Error` header. If the app answers, its response passes through as is, even if it is an error.

## Pieces

```mermaid
flowchart TD
    UI["Windows<br>(Livewire)"] --> F
    CLI["dockyard CLI<br>(artisan commands)"] --> F
    SUP["Supervisor"] --> F
    F["App\Dockyard\Dockyard<br>(facade)"] --> PRJ["ProjectLinker<br>ProjectRenamer<br>ProjectRemover<br>ProjectCompose<br>ProjectPublisher<br>ProjectRunner<br>ProjectHttps<br>ViteServers<br>ProjectTerminal<br>SitePreview"]
    F --> REG["Project (model)<br>ProjectLocator<br>Settings"]
    PRJ --> REG
    PRJ --> CMP
    PRJ --> RT
    PRJ --> CRT
    PRJ --> DK
    F --> CMP["ComposeFiles<br>ComposeFallbackReader<br>ComposeInspector<br>ComposeOverride<br>ComposeTemplate<br>CustomOverride"]
    F --> RT["Router<br>RouterStack<br>ErrorPages<br>CaddyConfig<br>CustomSite"]
    F --> CRT["LocalCa<br>Certificates"]
    F --> ADD["Addons"]
    F --> DET["ProjectDetector"]
    F --> HOST["Host<br>LoginItem"]
    F --> LCH["Launch"]
    LCH --> CR
    RT --> DK["Docker"]
    CRT --> RT
    CRT --> PRJ
    ADD --> DK
    F --> DK
    DK --> CR["Runtimes<br>ExternalDocker<br>ManagedColima"]
    REG --> FS[("~/.dockyard")]
    CMP --> FS
    RT --> FS
    DK --> D[("Docker Engine")]
    CR --> D
    HOST --> OS[("macOS")]
```

| Piece | What it does | Where it is explained |
|---|---|---|
| [`Dockyard`](../../../app/Dockyard/Dockyard.php) | The [facade](../glossary.md#fachada): register, start, stop, restart, HTTPS, status, sync, [teardown](../glossary.md#teardown); also `pullWarnings()`, which hands over and forgets the warnings `Warnings` collected. The interface, the CLI and the [supervisor](../glossary.md#supervisor) only talk to it. | This document |
| The classes in [app/Dockyard/Projects](../../../app/Dockyard/Projects) | The work on a project, one responsibility each: registering it (`ProjectLinker`), renaming it (`ProjectRenamer`), removing it (`ProjectRemover`), knowing which compose file it runs with (`ProjectCompose`), writing its site and its override (`ProjectPublisher`), starting and stopping it (`ProjectRunner`), its HTTPS (`ProjectHttps`), recreating its Vite servers (`ViteServers`), commands in its containers (`ProjectTerminal`) and the probe and the thumbnail (`SitePreview`). | [projects.md](projects.md), [https.md](https.md), [cli.md](cli.md), [thumbnails.md](thumbnails.md) |
| The [`Project`](../../../app/Models/Project.php) model, [`ProjectLocator`](../../../app/Dockyard/Projects/ProjectLocator.php) and [`ProjectDetector`](../../../app/Dockyard/Detection/ProjectDetector.php) | Storing projects in the registry database and finding them by slug; finding the one for a folder; detecting whether it is Laravel, WordPress or Vite. | [projects.md](projects.md), [persistence.md](persistence.md#the-registry-database) |
| [`ComposeFiles`](../../../app/Dockyard/Compose/ComposeFiles.php), [`ComposeFallbackReader`](../../../app/Dockyard/Compose/ComposeFallbackReader.php), [`ComposeInspector`](../../../app/Dockyard/Compose/ComposeInspector.php), [`ComposeOverride`](../../../app/Dockyard/Compose/ComposeOverride.php), [`ComposeTemplate`](../../../app/Dockyard/Compose/ComposeTemplate.php), [`CustomOverride`](../../../app/Dockyard/Compose/CustomOverride.php) | Finding the folder's Compose files, reading them without Compose, choosing the web service, generating the override, generating a compose file for Laravel, WordPress or Vite folders without one, and the user's override. | [compose.md](compose.md) |
| [`Router`](../../../app/Dockyard/Router/Router.php), [`RouterStack`](../../../app/Dockyard/Router/RouterStack.php), [`ErrorPages`](../../../app/Dockyard/Router/ErrorPages.php), [`CaddyConfig`](../../../app/Dockyard/Router/CaddyConfig.php) and [`CustomSite`](../../../app/Dockyard/Router/CustomSite.php) | The router, its stack, its error pages, Caddy's configuration and the user's directives. | [router.md](router.md) |
| [`LocalCa`](../../../app/Dockyard/Certificates/LocalCa.php) and [`Certificates`](../../../app/Dockyard/Certificates/Certificates.php) | The [local CA](../glossary.md#ca-local) (creating it, the trust of macOS and Firefox, renewing it and deleting it) and the certificates. | [https.md](https.md) |
| [`Addons`](../../../app/Dockyard/Addons/Addons.php) | The [add-ons](../glossary.md#complemento): MySQL, PostgreSQL, Redis… It is the entry point and delegates to small classes (`AddonLifecycle`, `AddonCompose`, `AddonAllocator`, `AddonRules`, `AddonConnection`). | [add-ons.md](add-ons.md) |
| [`Docker`](../../../app/Dockyard/Docker/Docker.php) | The only door to Docker (below). | This document |
| [`Runtimes`](../../../app/Dockyard/Runtime/Runtimes.php), [`ExternalDocker`](../../../app/Dockyard/Runtime/ExternalDocker.php) and [`ManagedColima`](../../../app/Dockyard/Runtime/ManagedColima.php) | The [container environment](../glossary.md#entorno-de-contenedores): the user's Docker or Dockyard's machine, which one `Docker` talks to and how it is woken up. | [container-environment.md](container-environment.md) |
| [`Launch`](../../../app/Dockyard/Operations/Launch.php) | The automatic start: wakes Docker up and starts the router and whatever is marked. | [lifecycle.md](lifecycle.md#automatic-startup) |
| [`Host`](../../../app/Dockyard/Host/Host.php) | The integration with macOS (below). | This document |
| The traits in [Concerns](../../../app/Dockyard/Concerns) | Split the facade's methods by topic; almost all only delegate, with the odd small branch of their own. `launchFirstStep()` (in `ManagesRuntime`) says which step a launch starts in. `Host` also has the `RunsMacOSCommands` trait, which runs a macOS command with a time limit. | — |
| [`Paths`](../../../app/Dockyard/Support/Paths.php), [`JsonFile`](../../../app/Dockyard/Support/JsonFile.php), [`FileLock`](../../../app/Dockyard/Support/FileLock.php), [`PrivateFile`](../../../app/Dockyard/Support/PrivateFile.php), [`AppKey`](../../../app/Dockyard/Support/AppKey.php), [`OptionalFile`](../../../app/Dockyard/Support/OptionalFile.php), [`Stubs`](../../../app/Dockyard/Support/Stubs.php) | The disk of the home: where each thing is, reading and writing its JSON, `flock` locks, private permissions, the installation key and reading a file another process may delete while it is read (`OptionalFile`), and the container definitions published in it (`Stubs`). See [persistence.md](persistence.md). | — |
| [`Slug`](../../../app/Dockyard/Support/Slug.php), [`LocalDomain`](../../../app/Dockyard/Support/LocalDomain.php), [`DisplayName`](../../../app/Dockyard/Support/DisplayName.php), [`FolderPath`](../../../app/Dockyard/Support/FolderPath.php), [`FreeName`](../../../app/Dockyard/Support/FreeName.php), [`HomeDirectory`](../../../app/Dockyard/Support/HomeDirectory.php) | The names: the slug, the `.localhost` domain, the name a person gives, a folder's path, the first free name and the user's folder. | — |
| [`Message`](../../../app/Dockyard/Support/Message.php), [`KnownCause`](../../../app/Dockyard/Support/KnownCause.php), [`Warnings`](../../../app/Dockyard/Support/Warnings.php) | What the user is told: an English message with parameters, the failure causes recognised in what a command printed, and the problems that did not stop what was asked. | — |
| [`DockyardDatabase`](../../../app/Dockyard/Database/DockyardDatabase.php), [`RegistryRecovery`](../../../app/Dockyard/Database/RegistryRecovery.php) | The registry database (connection and migrations) and the way out of an unreadable one. See [persistence.md](persistence.md). | — |
| [`SharedDockerStatus`](../../../app/Dockyard/Docker/SharedDockerStatus.php), [`HumanStatus`](../../../app/Dockyard/Docker/HumanStatus.php), [`LeftoverVolumes`](../../../app/Dockyard/Docker/LeftoverVolumes.php) | What runs in Docker according to the supervisor (`state/_docker.json`, `state/_last-running.json`), a container's status as people read it, and the volumes with no owner. | — |
| [`SiteChecks`](../../../app/Dockyard/Projects/SiteChecks.php), [`HostPorts`](../../../app/Dockyard/Projects/HostPorts.php), [`ProjectServices`](../../../app/Dockyard/Projects/ProjectServices.php), [`Upstream`](../../../app/Dockyard/Projects/Upstream.php) | Whether the running sites answer, the Mac's published ports, each service's settings and where the router sends a project's requests. | — |
| [`ComposeResolver`](../../../app/Dockyard/Compose/ComposeResolver.php), [`BindMount`](../../../app/Dockyard/Compose/BindMount.php), [`PortMapping`](../../../app/Dockyard/Compose/PortMapping.php), [`NetworkAlias`](../../../app/Dockyard/Compose/NetworkAlias.php) | A compose's model according to Compose itself (`docker compose config`) and its parts: a mounted folder, a `ports:` entry and a service's network alias. | — |
| [`OperationStore`](../../../app/Dockyard/Operations/OperationStore.php), [`OperationLog`](../../../app/Dockyard/Operations/OperationLog.php), [`OperationRequest`](../../../app/Dockyard/Operations/OperationRequest.php), [`OperationKey`](../../../app/Dockyard/Operations/OperationKey.php), [`OperationLabel`](../../../app/Dockyard/Operations/OperationLabel.php), [`OperationState`](../../../app/Dockyard/Operations/OperationState.php), [`OperationType`](../../../app/Dockyard/Operations/OperationType.php), [`Slow`](../../../app/Dockyard/Operations/Slow.php) | The state and log of the operations, what is asked to start, and the `#[Slow]` mark of the methods that cannot run in a request. See [operations.md](operations.md). | — |
| [`EnvironmentChecks`](../../../app/Dockyard/Environment/EnvironmentChecks.php), [`Onboarding`](../../../app/Dockyard/Environment/Onboarding.php), [`DependencyInstaller`](../../../app/Dockyard/Environment/DependencyInstaller.php) | The checks that the Mac has what is needed, when the window shows the assistant (`state/_setup-needed.json`) and the installation of what is missing. See [first run](../manual/first-run.md). | — |
| [`ContainerRuntime`](../../../app/Dockyard/Runtime/ContainerRuntime.php), [`MachineRecovery`](../../../app/Dockyard/Runtime/MachineRecovery.php), [`RuntimeChanges`](../../../app/Dockyard/Runtime/RuntimeChanges.php), [`ColimaBinary`](../../../app/Dockyard/Runtime/ColimaBinary.php), [`DockerContext`](../../../app/Dockyard/Runtime/DockerContext.php), [`DockerEngine`](../../../app/Dockyard/Runtime/DockerEngine.php), [`Resources`](../../../app/Dockyard/Runtime/Resources.php), [`MachineState`](../../../app/Dockyard/Runtime/MachineState.php), [`MachineStatus`](../../../app/Dockyard/Runtime/MachineStatus.php) | The contract of the two environments, the machine recovery when Docker stops answering, the changes that stop what runs, and what is known of Colima and the user's Docker. See [container-environment.md](container-environment.md). | — |
| [`Settings`](../../../app/Dockyard/Settings.php), [`Locale`](../../../app/Dockyard/Locale.php), [`DatabaseClient`](../../../app/Dockyard/Host/DatabaseClient.php), [`Editor`](../../../app/Dockyard/Host/Editor.php), [`Terminal`](../../../app/Dockyard/Host/Terminal.php), [`DesktopApplication`](../../../app/Dockyard/Host/DesktopApplication.php) | The settings (`config.json`) and the options they choose: language, database client, editor, terminal and each one's Mac app. | — |
| [`CliScript`](../../../app/Dockyard/Cli/CliScript.php), [`InstalledCli`](../../../app/Dockyard/Cli/InstalledCli.php) | The `dockyard` script installed in the `PATH` and the one already installed, read back. See [cli.md](cli.md). | — |
| [`BinaryFinder`](../../../app/Dockyard/Support/BinaryFinder.php), [`Bytes`](../../../app/Dockyard/Support/Bytes.php), [`CaddyReload`](../../../app/Dockyard/Support/CaddyReload.php), [`ComposeSource`](../../../app/Dockyard/Support/ComposeSource.php), [`ServiceSource`](../../../app/Dockyard/Support/ServiceSource.php), [`ServiceChoice`](../../../app/Dockyard/Support/ServiceChoice.php), [`ConnectionDetails`](../../../app/Dockyard/Support/ConnectionDetails.php), [`SyncSummary`](../../../app/Dockyard/Support/SyncSummary.php), [`SyncedFolder`](../../../app/Dockyard/Support/SyncedFolder.php), [`TerminalMode`](../../../app/Dockyard/Support/TerminalMode.php), [`ProgressWriter`](../../../app/Dockyard/Support/ProgressWriter.php) | Loose helpers and value objects: finding a program by name (`BinaryFinder`), byte units (`Bytes`), what a router reload did (`CaddyReload`), who wrote a compose file (`ComposeSource`), where a service's configuration comes from (`ServiceSource`) and what the user chose for one (`ServiceChoice`), how an add-on is reached (`ConnectionDetails`), what a router sync covered (`SyncSummary`), the folders a cloud service syncs (`SyncedFolder`), how a command talks to the terminal (`TerminalMode`) and progress to an optional callback (`ProgressWriter`). | — |
| [`Check`](../../../app/Dockyard/Environment/Check.php), [`CheckId`](../../../app/Dockyard/Environment/CheckId.php), [`CheckStatus`](../../../app/Dockyard/Environment/CheckStatus.php), [`CheckFix`](../../../app/Dockyard/Environment/CheckFix.php), [`InstallStep`](../../../app/Dockyard/Environment/InstallStep.php) | The result of each environment check (`Check`), which checks exist (`CheckId`), what one found (`CheckStatus`), what Dockyard can do about it (`CheckFix`) and one step of the installation plan (`InstallStep`). | — |
| [`DetectedStack`](../../../app/Dockyard/Detection/DetectedStack.php), [`Framework`](../../../app/Dockyard/Detection/Framework.php), [`Language`](../../../app/Dockyard/Detection/Language.php) | What `ProjectDetector` returns: a folder's language and framework with their labels, color and port (`DetectedStack`) and the values it recognizes (`Framework`, `Language`). | — |
| [`AddonType`](../../../app/Dockyard/Addons/AddonType.php) | The kinds of add-on (databases, cache, S3 storage, mail) with their image, ports and credentials. | — |
| [`RuntimeMode`](../../../app/Dockyard/Runtime/RuntimeMode.php) | Whose Docker Dockyard uses (`config.json`, `runtime`). | — |
| [`DockyardException`](../../../app/Dockyard/Exceptions/DockyardException.php), [`InvalidComposeException`](../../../app/Dockyard/Exceptions/InvalidComposeException.php), [`PortUnavailableException`](../../../app/Dockyard/Exceptions/PortUnavailableException.php) | Problems the user can solve (`DockyardException`) and two with their own class: a compose file with errors that keep the project from being routed (`InvalidComposeException`) and an add-on port that cannot be published (`PortUnavailableException`), so a form shows the reason on the field. | — |

`Dockyard` doesn't do the work: each method delegates to a small class (`ProjectLinker`, `ProjectPublisher`, `ProjectRunner`…) or to one of its collaborators, which are private. Dependencies go in one direction only: `ProjectLinker` uses `ProjectCompose`, `ProjectPublisher` and `ProjectRemover`; `ProjectRenamer` uses `ProjectLinker` and `ProjectRemover`; `ProjectRemover` uses `ProjectRunner`; `ProjectRunner` uses the publisher, `ViteServers` and `LocalCa`; `ProjectHttps` uses `ViteServers` and `LocalCa`; `LocalCa` uses the publisher and `ViteServers`; none depends on `Dockyard`. [Dockyard.php](../../../app/Dockyard/Dockyard.php) holds registration, starting and HTTPS; the rest of its API is split by area into the traits of [app/Dockyard/Concerns](../../../app/Dockyard/Concerns): compose, customizations, commands in containers, sites, add-ons, router, settings, Docker and the container environment (`ManagesRuntime`). An architecture rule checks that nothing outside `App\Dockyard` uses the classes of `Projects`, `Certificates`, `Router`, `Compose`, `Docker` or those of the container environment.

### How to read the code

Each class has a PHPDoc that says what it is in charge of, and each method that isn't obvious says what it does and when it throws an exception. Problems the user can solve are thrown as `DockyardException`, with an English template and its parameters: the CLI shows the English and the interface its translation (see [translations](../guides/translations.md#domain-messages)). Methods that receive an `$output` send it their progress, one chunk of text at a time (see `ProgressWriter`).

Arrays carry their shape. The ones repeated across several files have a name (`@phpstan-type`) in the class that produces them, and the others import it with `@phpstan-import-type`:

| Shape | Where it is defined | What it is |
|---|---|---|
| `ServiceSummary`, `Route` | [`ComposeReport`](../../../app/Dockyard/Compose/ComposeReport.php) | What the inspector gets from each service of the compose file, and each extra subdomain. |
| `Container` | [`Docker`](../../../app/Dockyard/Docker/Docker.php) | A row of `docker ps`. |
| `SettingValues` | [`Settings`](../../../app/Dockyard/Settings.php) | The user's settings. |

`composer analyse` runs at level 5, which doesn't require these shapes; they are there for whoever reads the code and so the analysis checks how they are used.

The state of a project or an add-on is not an array: `status()` and `addonStatus()` return a [`ContainerStatus`](../../../app/Dockyard/Support/ContainerStatus.php), with its containers and a [`RunState`](../../../app/Dockyard/Support/RunState.php) (`running`, `partial`, `stopped`, or `unknown` when Docker doesn't respond). A service the user stopped by hand doesn't count when deciding between `running` and `partial` (see [projects.md](projects.md#stopping-a-single-service)). A container that keeps restarting (`restarting` in Docker) doesn't run, but it isn't stopped either: the project is left in `partial`, so it can be stopped, and it counts as running for what starts again after a drop, the site checks and the ports in use. The windows don't have to assume anything if Docker isn't there: the domain already returns `unknown`. The word and colors of each state are in the Design System's state map (`App\View\Components\Dock\State`).

What is shown about a folder before registering it (name, slug, stack, compose file and conflicts) is returned by `Dockyard::preview()` in a [`LinkPreview`](../../../app/Dockyard/Support/LinkPreview.php); it is used by the app's add dialog, `dockyard:check` and `dockyard:link`.

## Where the state lives

Everything is inside the [Dockyard home](../glossary.md#home-de-dockyard), `~/.dockyard`: projects and add-ons in the [registry database](../glossary.md#base-del-registro) (`dockyard.sqlite`), and the rest in files. The app and the CLI read and write the same ones, so they work with the app open or closed. The details are in [persistence.md](persistence.md).

## Who calls the facade

- **The windows** ([Livewire](../glossary.md#livewire) components in `app/Livewire`). Slow actions (add, start, stop, HTTPS) are launched as background [operations](../glossary.md#operacion): a separate `php artisan dockyard:…` (see [operations.md](operations.md)). None runs inside the request: an architecture test checks it (see [operations.md](operations.md#the-rule)). They only take from the domain `Dockyard`, `Operations`, `Host` and value objects (enums, exceptions, models, `readonly` data classes); an architecture test checks it (see [testing.md](../guides/testing.md)).
- **The `dockyard` CLI**: a script that calls the `dockyard:*` commands in [app/Console/Commands](../../../app/Console/Commands). The command table and the script are in [cli.md](cli.md).
- **The supervisor**: a child process of the app that syncs the windows and runs the quit (see [lifecycle.md](lifecycle.md)).

## Docker

[`Docker`](../../../app/Dockyard/Docker/Docker.php) wraps the `docker` CLI. Every Docker command goes through here, and every process goes through Laravel's `Process` facade, so it can be faked in tests. Inside, the work is split: [`DockerProcess`](../../../app/Dockyard/Docker/DockerProcess.php) launches the processes (the binary, the environment and the timeouts) and [`ContainerListing`](../../../app/Dockyard/Docker/ContainerListing.php) reads the container and volume listings and keeps the status; nothing outside `Docker` uses them.

- **It locates the binary.** The desktop app doesn't inherit the terminal's `PATH`, so it looks for `docker` in the paths of `config('dockyard.search_paths')` (Homebrew, `/usr/local/bin`, Docker Desktop, OrbStack) and then in the `PATH`. `DOCKYARD_DOCKER_BINARY` pins a specific one. Those paths also go in front of the `PATH` that `docker` receives: without them it wouldn't find its Compose plugins or its credential helpers.
- **It filters the environment.** Compose reads the `${…}` variables of the compose file from the environment before the project's `.env`. That's why Docker only receives a closed list (`PATH`, `HOME`, `USER`, `LANG`, `TERM`, `SSH_AUTH_SOCK`… and those starting with `DOCKER_`, `COMPOSE_`, `BUILDKIT_`, `BUILDX_` and `LC_`): nothing from Dockyard's or [NativePHP](../glossary.md#nativephp)'s `.env` reaches the containers.
- **It talks to the environment in use.** To every command it adds the variables of the [container environment](../glossary.md#entorno-de-contenedores) (`Runtimes::current()->dockerEnvironment()`): nothing in external mode, the socket of Dockyard's machine in managed mode (see [container-environment.md](container-environment.md)). `ensureAvailable()`, before starting a project, fails with the mode's message.
- **Output without colors**, except in a terminal: it goes to logs and to the interface.
- **One-off containers aren't the project's.** The container listing (`ContainerListing`) leaves out those Compose labels `com.docker.compose.oneoff=True`, the ones of `compose run`, such as a running [project tool](cli.md#tools): they don't show in the app or change the project's state. Stopping the project does remove them, because `composeDown()` and `downMany()` include them.
- **`compose()`** builds `docker compose -p <Compose project> -f … --project-directory <folder>`. The [Compose project](../glossary.md#proyecto-de-compose) is the slug, except in some [generated compose files](../glossary.md#compose-generado) (see [projects.md](projects.md)).
- **Two contracts for queries.** The ones that show what is running (`containersByComposeProject()`, which keeps the answer in memory during the request; `freshContainersByComposeProject()`, which asks again; `available()`) read “nothing” when Docker doesn't respond: the interface shows the projects as stopped. The ones that decide whether a name is free (`containersByComposeProjectOrFail()`, `volumes()`, `volumesOf()`) throw `DockyardException` with Docker's error, because “empty” would take a name with old volumes as free. The caller decides: `link()` with a generated compose file goes on with a [warning](operations.md#warnings) (see [projects.md](projects.md#the-compose-project)); creating an add-on fails and asks to start Docker (see [add-ons.md](add-ons.md#create)).
- **In the windows, what the supervisor publishes.** Inside an HTTP request, `available()` and `containersByComposeProject()` read the state the supervisor publishes in `state/_docker.json` and don't launch processes; if it is stale, one `docker ps` answers both. Commands and operations always ask Docker (see [lifecycle.md](lifecycle.md#the-docker-state)).
- **Timeouts.** They are measured with the wall clock, so a process frozen while the Mac sleeps “times out” on waking. `run()` turns the timeout into a `DockyardException`, and read-only queries (`version`, `context show`, `ps`, `volume ls`, `network inspect`) go through `query()`, which retries them once if they time out. Only a timeout is retried, and only what can be repeated without side effects: a Docker CLI that doesn't exist fails the first time.
- **`downMany()`** stops several Compose projects in parallel; teardown uses it.

The names Docker sees come from [config/dockyard.php](../../../config/dockyard.php): the shared network (`network`, `dockyard` unless `DOCKYARD_NETWORK` says otherwise), the router's Compose project (`router_compose_project`) and its Caddy container (`containers.caddy`, `dockyard-caddy`). That file also sets the images and versions (`images`, `compose_images`, `addon_versions`), the search paths for `docker`, mkcert and Colima (`search_paths`) and for the editor (`editor_paths`), the folders where Mac apps are looked for (`application_paths`), the CLI path and the default settings; each one is explained in the document of its part.

The Compose project name `dockyard` belongs to the router only: using it for anything else would make a `--remove-orphans` delete its containers. That's why it is reserved (see [projects.md](projects.md)).

## Integration with the system

[`Host`](../../../app/Dockyard/Host/Host.php) gathers what depends on macOS:

- trusting the local CA with `security` and checking that macOS really trusts it (`security verify-cert`);
- installing the CLI in `/usr/local/bin`, with macOS's administrator dialog if the folder requires it;
- opening folders, the editor, the terminal, the database client and, at startup, the Docker engine app (`open -ga`);
- checking whether a port is taken and whether a domain resolves;
- reading and enabling the LaunchAgent that opens Dockyard at login (`launchctl`), which [`LoginItem`](../../../app/Dockyard/Host/LoginItem.php) writes.

The rest of the app talks to `Host` alone, which hands three parts to classes of their own: trust in the CA to [`Keychain`](../../../app/Dockyard/Host/Keychain.php), signals to processes (whether one is still alive, ending an operation with its group) to [`ProcessSignals`](../../../app/Dockyard/Host/ProcessSignals.php), and what needs administrator rights (the CLI and macOS packages) to [`PrivilegedInstaller`](../../../app/Dockyard/Host/PrivilegedInstaller.php).

[`Hardware`](../../../app/Dockyard/Host/Hardware.php) says how many cores, how much memory and free disk the Mac has and whether it has Rosetta, and [`Homebrew`](../../../app/Dockyard/Host/Homebrew.php) installs Homebrew and its formulae (Colima, mkcert…).

In tests, `Host` is always faked.

Dockyard is for macOS only, on Apple silicon with macOS 15 or later: `Host` has no branches for other systems.
