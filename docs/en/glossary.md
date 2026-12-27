# Glossary

Dockyard's own terms and technical terms that are not in common use. A term marked as **own** belongs to Dockyard and does not exist outside this project. A new term goes in here in the same commit that uses it for the first time.

## Vocabulary rules

Three words that look alike and are not mixed up:

| Term | Meaning | In code |
|---|---|---|
| **Project** | The folder registered in Dockyard. | `Project`, `$project`, `projects.*`, `ProjectLocator` |
| **Service** | A Compose service inside the project (a container). | `$service`, `upstream_service`, `--service=`, `dockyard.service`, `services:` |
| **Compose project** | The name passed to `docker compose -p`. | Always with the prefix: `composeProjectName()`, `$composeProject` |

- “Service” never names the registered folder, not in the interface, not in the CLI, not in the code.
- A bare `$project` is always a Dockyard project. The name for `-p` carries the `compose` prefix; a network alias is `$alias`.
- The `name:` of a compose file is not a project: in code it is called `composeName`.
- In the interface, the Compose project is shown as “Name in Compose”.
- `ServiceProvider` and `config/services.php` are Laravel's and don't count.

## Dockyard's own terms

| Term | Definition |
|---|---|
| <a id="proyecto"></a>**Project** (own) | A folder registered in Dockyard, with its compose file. It is identified by its slug and opens at `https://<slug>.localhost`. |
| <a id="servicio"></a>**Service** (own in this sense) | A Compose service inside a project, that is, a container: `app`, `db`, `vite`… One of them is the **web service**, which the router points at. |
| <a id="proyecto-de-compose"></a>**Compose project** | The name Docker Compose uses to group containers, networks and volumes (`-p <name>`). It usually matches the slug. In code: `composeProjectName`. |
| <a id="servicio-web"></a>**Web service** (own) | The project's [service](#servicio) that receives `<slug>.localhost`. There is one per project; other services can have their own [subdomain](#subdominio-extra). |
| <a id="slug"></a>**Slug** (own in its rule) | The project's identifier: lowercase letters, digits and hyphens, at most 63 characters. It is at the same time the subdomain, the network alias and the name of generated files. |
| <a id="nombre-visible"></a>**Display name** (own) | The name of a project that the user sees. It can be changed without changing the slug. |
| <a id="router"></a>**Router** (own) | Dockyard's set of containers (Compose project `dockyard`): Caddy on ports 80/443 and the on-demand screenshots. |
| <a id="stack"></a>**Stack** (own in this sense) | A project's language and framework, with their versions, which Dockyard recognizes from its manifests (`composer.json`, `package.json`…). It only recognizes Laravel, WordPress and Vite; anything else is “unknown”. In code: `DetectedStack`. |
| <a id="compose-generado"></a>**Generated compose file** (own) | The compose file Dockyard creates for a Laravel, WordPress or Vite folder that doesn't have one, from its stack. It lives in `~/.dockyard/composes/<slug>.yml`, not in the folder, and the user edits it. |
| <a id="upstream"></a>**Upstream** | The destination the router forwards a request to: a service and a port of the project. |
| <a id="etiquetas-dockyard"></a>**`dockyard.*` labels** (own) | Compose labels (`labels`) with which the project's compose file tells Dockyard which is the web service (`dockyard.service`), its port (`dockyard.port`), an extra subdomain (`dockyard.host`) or a Vite server (`dockyard.vite`). |
| <a id="subdominio-extra"></a>**Extra subdomain** (own) | `<etiqueta>.<slug>.localhost`, which leads to another service of the project. It is requested with the `dockyard.host` label. |
| <a id="modelo-resuelto"></a>**Resolved model** | What `docker compose config` returns: the project's Compose files already merged, with the included ones, the active profiles and the `.env` variables applied. Dockyard stores it in `projects.compose_model` and only asks for it again when the files or the `.env` change. Without the Docker CLI, or if Compose fails, Dockyard reads the compose file on its own and the reading is **approximate**. In code, `ComposeResolver`. |
| <a id="override"></a>**Override** (own) | A Compose file that Dockyard generates and applies on top of the project's compose file (`-f`), to connect it to the shared network and free the router's ports without touching the original file. |
| <a id="override-del-proyecto"></a>**Project override** (own) | A `compose.dockyard.yml` file in the project folder that Dockyard merges on top of its compose file, the generated one or the folder's, to add or change services without writing the whole compose file. It goes in the repository and Dockyard reads it as part of the compose file. |
| <a id="override-personalizado"></a>**Custom override** (own) | An override the user writes (`custom/<slug>.yml`). It is applied last and wins in the merge. Dockyard never rewrites it. |
| <a id="sitio"></a>**Site** (own) | A project's Caddy configuration block (`sites/<slug>.caddy`). In the interface, “site” is what opens in the browser (see [content.md](design/content.md#vocabulary)). |
| <a id="sitio-comodin"></a>**Wildcard site** (own) | The site that answers any `*.localhost` without a site of its own, with the “Project not registered” page. |
| <a id="directivas-personalizadas"></a>**Custom directives** (own) | Caddy configuration the user adds to their site (`custom/<slug>.caddy`). They are validated before being applied. |
| <a id="copia-aplicada"></a>**Applied copy** (own) | The copy of the custom directives that Caddy actually reads (`sites/custom/<slug>.caddy`). It is only written if validation accepts them. |
| <a id="complemento"></a>**Add-on** (own) | An auxiliary service that Dockyard manages and the projects share: MySQL, MariaDB, PostgreSQL, Redis, RustFS, Mailpit. In Spanish, *complemento*. |
| <a id="consola-web"></a>**Web console** (own) | An add-on's web interface (RustFS, Mailpit), which the router serves at `<name>.localhost`. |
| <a id="cliente-de-base-de-datos"></a>**Database client** (own) | The Mac app in which Dockyard opens an add-on's connection: [TablePlus](#tableplus), Sequel Ace or Postico 2. It is chosen in Settings; if none is chosen, the first one installed from that list, in that order, is used. |
| <a id="volumen-sin-dueno"></a>**Leftover volume** (own) | A Docker volume that Dockyard created and whose owner is gone: the data of an add-on deleted without deleting them, or a named volume of a project with a generated compose file that was removed without stopping it (the override labels them `dev.dockyard.generated`). They are shown and deleted in Settings or with `dockyard volumes`. In code: `LeftoverVolumes`. |
| <a id="red-compartida"></a>**Shared network** (own) | The external Docker network `dockyard`, on which the router reaches each project by its alias. |
| <a id="operacion"></a>**Operation** (own) | A slow action (start, stop, issue a certificate…) that runs in the background as a separate process, with its state and its log. |
| <a id="clave-de-operacion"></a>**Operation key** (own) | An operation's identifier (`OperationKey`): its type and, if it acts on a project or an add-on, its subject (`project:shop`, `addon:mysql`, `thumbnail:shop`, `thumbnails`, `router`, `teardown`, `ca`, `cli`). Its state and log files are named `project.shop`, `router`…, so a project called `router` doesn't clash with the router's operation. |
| <a id="aviso"></a>**Warning** (own in this sense) | What an action leaves when it was done, but not entirely: the project started and macOS still doesn't trust the CA, or Caddy rejected the reload of a change already saved. It is not a failure: the CLI shows it in yellow, the operation stores it in `warning` and the app shows it in a toast or next to the project. In code: `Support\Warnings`. |
| <a id="supervisor"></a>**Supervisor** (own) | A child process of the app that every half second detects changes, refreshes the windows and runs the orderly quit. |
| <a id="watchdog"></a>**Watchdog** (own) | An independent process that waits for the app to close in order to launch the teardown: an abrupt quit or a crash doesn't notify the app's processes. |
| <a id="teardown"></a>**Teardown** (own) | Stopping all registered projects, the add-ons and the router. |
| <a id="huella"></a>**Fingerprint** (own) | A summary of the contents of `~/.dockyard` that the supervisor compares to know whether something changed. |
| <a id="sonda"></a>**Probe** (own) | A request Dockyard makes to the site through the router to know whether the app answers. In code: `probe()`. |
| <a id="miniatura"></a>**Thumbnail** (own) | A screenshot of the site taken with a browser inside a container. |
| <a id="herramienta-de-utilidad"></a>**Utility tool** (own) | A command `dockyard tool` runs in a container removed when it ends, without touching the project's containers: the catalog's (`composer`, `node`, `npm`, `npx`, in code `Tool`) or a service of the project with the `tools` profile (`ProjectTools`). |
| <a id="home-de-dockyard"></a>**Dockyard home** (own) | The `~/.dockyard` folder, where all the state lives. The interface calls it “Data folder”. It is changed with `DOCKYARD_HOME`. |
| <a id="stub"></a>**Stub** (own in this sense) | A `.stub` file with the definition of a container Dockyard uses (an add-on, the router, the thumbnails image or a compose draft) and `{{ name }}` placeholders it fills in. The app ships its own and publishes them to `~/.dockyard/stubs`, where they can be edited. |
| <a id="base-del-registro"></a>**Registry database** (own) | The SQLite database `~/.dockyard/dockyard.sqlite`, with its own connection (`dockyard`), which holds projects, services and add-ons. The app, the CLI and the operations share it. |
| <a id="panel"></a>**Panel** (own) | Dockyard's interface: the Laravel app that NativePHP serves on a `127.0.0.1` port and that its windows show. It only answers them. Not to be confused with the menu bar panel or the side panels. |
| <a id="modo-navegador"></a>**Browser mode** (own) | A development-only option (`DOCKYARD_BROWSER_PANEL`) that lets you open the panel in a browser, with a link that changes on every launch. |
| <a id="entorno-de-contenedores"></a>**Container runtime** (own) | The Docker that Dockyard uses: the user's (external mode, it doesn't manage it) or a Colima machine of its own, the `dockyard` profile (managed mode). In code, `ContainerRuntime`; see [container-environment.md](architecture/container-environment.md). |
| <a id="comprobacion-de-entorno"></a>**Environment check** (own) | Each verification that the setup assistant, Settings and `dockyard doctor` run: Docker, ports, CA, DNS… |
| <a id="asistente"></a>**Setup assistant** (own) | A screen that appears once per installation (`/setup`): it checks the environment, chooses the mode and, with the Dockyard machine, its resources, and installs with Homebrew whatever is missing, after asking for permission. It opens again if, when Dockyard opens, a required check fails. |
| <a id="modos-del-entorno"></a>**External mode** and **managed mode** (own) | Whose Docker Dockyard uses. In external mode it is the user's (Docker Desktop, OrbStack, their Colima…): Dockyard uses it and doesn't manage it. In managed mode it is a Colima machine that Dockyard creates, starts, stops and configures. It is stored in `config.json` (`runtime`); if none is chosen, external. |
| <a id="maquina-administrada"></a>**Managed machine** (own) | The Colima virtual machine that Dockyard creates for itself in managed mode, with the `dockyard` profile and its state inside `~/.dockyard`. The user's `docker` and `colima` commands don't see it. In code, `ManagedColima`. |
| <a id="capa-de-arranque"></a>**Launch layer** (own) | What covers the main window while Dockyard gets Docker running when it opens, with the current step. It goes away on its own when Docker answers. In code, `LaunchLayer`. |
| <a id="iniciar-al-abrir"></a>**Start when Dockyard opens** (own) | The mark on a project or an add-on that the `launch` operation starts every time the app opens. Column `start_on_launch`; `dockyard autostart` sets and clears it. |
| <a id="design-system"></a>**Design System** (own in its content) | Dockyard's set of design rules: tokens, components, patterns and accessibility. Its source of truth is in the Design System artifact in Claude. |
| <a id="token-de-diseno"></a>**Design token** | A named design value (a color, a spacing, a font size) used instead of the raw value. |
| <a id="galeria"></a>**Gallery** (own) | The `/gallery` page, only locally and in the tests, which shows each `<dock:…>` component in its states. The browser tests use it. |

## Technical terms

| Term | Definition | Reference |
|---|---|---|
| <a id="alias-de-red"></a>**Network alias** | An extra name by which the other containers on a Docker network find a container. | [Docker](https://docs.docker.com/reference/compose-file/services/#aliases) |
| <a id="bind-mount"></a>**Bind mount** | Mounting a folder or file from the machine inside a container. | [Docker](https://docs.docker.com/engine/storage/bind-mounts/) |
| <a id="bucket"></a>**Bucket** | A container of objects in [S3](#s3) storage, similar to a top-level folder. | [AWS](https://docs.aws.amazon.com/AmazonS3/latest/userguide/UsingBucket.html) |
| <a id="caddy"></a>**Caddy** | The web server and reverse proxy the router uses. | [caddyserver.com](https://caddyserver.com/docs/) |
| <a id="ca-local"></a>**Local CA** | A certificate authority created on the machine to sign development certificates. The system must trust it. | [mkcert](https://github.com/FiloSottile/mkcert) |
| <a id="candado-atomico"></a>**Atomic lock** | A mark that only one process can hold at a time; the others wait for it to be released or to expire. Laravel provides them through its cache (`Cache::lock()`). | [Laravel](https://laravel.com/docs/cache#atomic-locks) |
| <a id="candado-de-archivo"></a>**File lock** | A lock on a file (`flock`) that only one process holds at a time. Unlike an [atomic lock](#candado-atomico), it doesn't expire: the system releases it when the process ends, however it ends. Dockyard uses it to know whether an operation is still alive and whether the Docker status the supervisor publishes is valid. | [PHP](https://www.php.net/manual/en/function.flock.php) |
| <a id="cast"></a>***Cast*** | A conversion an Eloquent model applies to a column when reading and saving it: from JSON to array, from text to date or to a PHP enum. | [Laravel](https://laravel.com/docs/eloquent-mutators#attribute-casting) |
| <a id="certificado-on-demand"></a>***On-demand* certificate** | A certificate that Caddy issues at the moment the first request for a domain arrives. | [Caddy](https://caddyserver.com/docs/automatic-https#on-demand-tls) |
| <a id="colima"></a>**Colima** | A container runtime for macOS and Linux that runs Docker inside a lightweight virtual machine. | [Colima](https://github.com/abiosoft/colima) |
| <a id="contexto-de-docker"></a>**Docker context** | The `docker` client configuration that says which engine it connects to (Docker Desktop, OrbStack, Colima…). `docker context use` switches between them. | [Docker](https://docs.docker.com/engine/manage-resources/contexts/) |
| <a id="conventional-commits"></a>**Conventional Commits** | The `type(scope): subject` commit message format. | [conventionalcommits.org](https://www.conventionalcommits.org/en/v1.0.0/) |
| <a id="cuarentena"></a>**Quarantine** | A mark macOS puts on what is downloaded from the internet (the `com.apple.quarantine` attribute). The first time something in quarantine is opened, [Gatekeeper](#gatekeeper) checks it. | [Apple](https://support.apple.com/guide/security/sec5599b66df/web) |
| <a id="data-version"></a>**`data_version`** | A number that SQLite gives each connection with `PRAGMA data_version` and that changes when another connection, from any process, commits a write to the database. The connection's own writes don't change it. | [SQLite](https://www.sqlite.org/pragma.html#pragma_data_version) |
| <a id="digest"></a>**Digest** | A cryptographic identifier of a Docker image (`sha256:…`) that pins its exact contents. A version tag can change image; a *digest* can't. | [Docker](https://docs.docker.com/reference/cli/docker/image/pull/#pull-an-image-by-digest-immutable-identifier) |
| <a id="dmg"></a>**DMG** | A macOS disk image. It opens with a double click and mounts a volume from which the app is dragged to Applications. | [Wikipedia](https://en.wikipedia.org/wiki/Apple_Disk_Image) |
| <a id="dns-rebinding"></a>***DNS rebinding*** | An attack in which a website makes its domain resolve to `127.0.0.1` so the browser talks to services on the machine itself as if they belonged to that website. | [Wikipedia](https://en.wikipedia.org/wiki/DNS_rebinding) |
| <a id="dto"></a>**DTO** | An object that only carries data between layers, with no logic. | [Wikipedia](https://en.wikipedia.org/wiki/Data_transfer_object) |
| <a id="electron"></a>**Electron** | The technology NativePHP uses to show the app as a desktop application. | [electronjs.org](https://www.electronjs.org/docs/latest/) |
| <a id="elemento-de-inicio"></a>**Login item** | What the system opens on its own when the user logs in. On macOS it is shown in System Settings → Login Items. Dockyard opens this way with a [LaunchAgent](#launchagent) of its own. | [Apple](https://support.apple.com/guide/mac-help/mtusr003/mac) |
| <a id="escritura-atomica"></a>**Atomic write** | Writing to a temporary file next to the destination and renaming it over it, so that nobody ever reads a half-written file. | [Wikipedia](https://en.wikipedia.org/wiki/Atomicity_(database_systems)) |
| <a id="fachada"></a>**Facade** | A class that offers a simple entry point to a set of classes. Here, `App\Dockyard\Dockyard`. Not to be confused with Laravel's *facades*. | [Refactoring Guru](https://refactoring.guru/design-patterns/facade) |
| <a id="factory"></a>***Factory*** | A Laravel class that creates models with valid default values for the tests; each test changes only what matters to it. | [Laravel](https://laravel.com/docs/eloquent-factories) |
| <a id="formula-de-homebrew"></a>**Homebrew formula** | A package Homebrew knows how to install from source or a binary: `colima`, `docker`, `mkcert`… `brew list --formula` says which ones are installed. | [Homebrew](https://docs.brew.sh/Formula-Cookbook) |
| <a id="gatekeeper"></a>**Gatekeeper** | The part of macOS that, before opening a downloaded app, checks that it is signed by an identified developer and [notarized](#notarizacion) by Apple. If it isn't, it doesn't open it. | [Apple](https://support.apple.com/guide/security/sec5599b66df/web) |
| <a id="grupo-de-procesos"></a>**Process group** | A set of processes that receive the system's signals together. Operations go in one of their own (`set -m`) to survive the app closing. | [Wikipedia](https://en.wikipedia.org/wiki/Process_group) |
| <a id="homebrew"></a>**Homebrew** | The macOS package manager. Dockyard uses it to install its tools, each as a [formula](#formula-de-homebrew). | [brew.sh](https://brew.sh/) |
| <a id="indice-parcial"></a>**Partial index** | A database index that only includes the rows that meet a condition. If it is unique, it prevents repeating a value only among those rows. | [SQLite](https://sqlite.org/partialindex.html) |
| <a id="launchagent"></a>**LaunchAgent** | A `.plist` file in `~/Library/LaunchAgents` that tells `launchd`, the macOS process manager, what to launch in the user's session; with `RunAtLoad`, at login. `launchctl` turns it on and off. | [Apple](https://developer.apple.com/library/archive/documentation/MacOSX/Conceptual/BPSystemStartup/Chapters/CreatingLaunchdJobs.html) |
| <a id="larastan"></a>**Larastan** | An extension of PHPStan, the PHP static analyzer, that knows Laravel's classes and facades. It finds type errors without running the code. | [GitHub](https://github.com/larastan/larastan) |
| <a id="livewire"></a>**Livewire** | A Laravel framework for reactive interfaces written in PHP. | [livewire.laravel.com](https://livewire.laravel.com/docs) |
| <a id="llavero"></a>**Keychain** | The macOS store for certificates and passwords. Dockyard adds the local CA to the user's login keychain, trusted for TLS only. | [Apple](https://support.apple.com/guide/keychain-access/welcome/mac) |
| <a id="loopback"></a>**Loopback** | The address that points to the machine itself: `127.0.0.1` in IPv4 and `::1` in IPv6. Every `*.localhost` resolves to it. | [RFC 6761](https://www.rfc-editor.org/rfc/rfc6761#section-6.3) |
| <a id="migracion"></a>**Migration** | A Laravel file that creates or changes a database's tables. Laravel records the ones it has already run in that database's `migrations` table. | [Laravel](https://laravel.com/docs/migrations) |
| <a id="mkcert"></a>**mkcert** | A tool that creates the local CA and issues certificates. Dockyard uses the machine's, installed with Homebrew, and with it makes Firefox trust the CA. | [mkcert](https://github.com/FiloSottile/mkcert) |
| <a id="nativephp"></a>**NativePHP** | A package that packages a Laravel app as a desktop application. | [nativephp.com](https://nativephp.com/docs/desktop/2) |
| <a id="notarizacion"></a>**Notarization** | An automatic Apple review that an app signed with a “Developer ID Application” certificate goes through before being distributed outside the App Store. Without signing and notarization, macOS says on another Mac that the app is damaged and doesn't open it, and doesn't let it update itself. | [Apple](https://developer.apple.com/documentation/security/notarizing-macos-software-before-distribution) |
| <a id="nss"></a>**NSS** | Firefox's own certificate store, separate from macOS's. mkcert trusts the CA there too if `nss` is installed. | [Mozilla](https://firefox-source-docs.mozilla.org/security/nss/index.html) |
| <a id="pcov"></a>**PCOV** | A PHP extension that measures which lines each test runs. Coverage and Pest's impact analysis use it. | [GitHub](https://github.com/krakjoe/pcov) |
| <a id="perfil-de-compose"></a>**Compose profile** | A label that lets a service start only when that profile is requested. | [Docker](https://docs.docker.com/compose/how-tos/profiles/) |
| <a id="pest"></a>**Pest** | A testing framework for PHP built on top of PHPUnit. | [pestphp.com](https://pestphp.com/docs) |
| <a id="phiki"></a>**Phiki** | A PHP syntax highlighter that uses VS Code's grammars. | [phiki.dev](https://phiki.dev/) |
| <a id="pie"></a>**PIE** | The official PHP extension installer, which replaces PECL. | [GitHub](https://github.com/php/pie) |
| <a id="playwright"></a>**Playwright** | A library for controlling a browser from code. Dockyard uses it with Chromium to capture the thumbnails. | [playwright.dev](https://playwright.dev/docs/intro) |
| <a id="rosetta"></a>**Rosetta** | Apple's layer that runs programs made for Intel on Apple silicon. The Dockyard machine uses it, if macOS has it, with images that only exist for Intel. | [Apple](https://support.apple.com/102527) |
| <a id="s3"></a>**S3** | Amazon's file storage API, which other servers imitate. Files are stored in *buckets*. The RustFS add-on implements it. | [AWS](https://docs.aws.amazon.com/AmazonS3/latest/userguide/Welcome.html) |
| <a id="sondeo-periodico"></a>**Polling** | Asking the server for the data again every so often. In Livewire, `wire:poll`. Not to be confused with the probe. | [Livewire](https://livewire.laravel.com/docs/4.x/wire-poll) |
| <a id="scope"></a>***Scope*** | A named query of an Eloquent model, chained like any other condition: `Project::query()->inFolder($path)`. It is declared with the `#[Scope]` attribute. | [Laravel](https://laravel.com/docs/eloquent#local-scopes) |
| <a id="tableplus"></a>**TablePlus** | A graphical database client. It is the default [database client](#cliente-de-base-de-datos) when no other is installed. | [tableplus.com](https://tableplus.com/) |
| <a id="tia"></a>**TIA** (*Test Impact Analysis*) | A Pest feature that runs only the tests affected by the files that changed and reuses the result of the rest. | [Pest](https://pestphp.com/docs/tia) |
| <a id="tld"></a>**TLD** | The last part of a domain. Dockyard always uses `localhost` (`shop.localhost`); it can't be changed. | [Wikipedia](https://en.wikipedia.org/wiki/Top-level_domain) |
| <a id="toast"></a>**Toast** | A brief notice that appears in a corner of the window and goes away on its own. | [Wikipedia](https://en.wikipedia.org/wiki/Pop-up_notification) |
| <a id="transaccion-inmediata"></a>**Immediate transaction** | An SQLite transaction that asks for write permission when it begins (`BEGIN IMMEDIATE`), instead of with its first write. It keeps two transactions that have already read from clashing when they want to write. | [SQLite](https://www.sqlite.org/lang_transaction.html) |
| <a id="tty"></a>**TTY** (terminal) | An interactive terminal. A command knows whether its input and output are a terminal or a pipe, and changes its behavior (colors, prompts). | [Wikipedia](https://en.wikipedia.org/wiki/Tty_(Unix)) |
| <a id="umask"></a>**umask** | A permission mask that the system removes from every file a process creates. | [Wikipedia](https://en.wikipedia.org/wiki/Umask) |
| <a id="value-object"></a>**Value object** | A small, immutable object that represents a value with its rules (a port, an operation key). | [Martin Fowler](https://martinfowler.com/bliki/ValueObject.html) |
| <a id="vite"></a>**Vite** | A development server and bundler for JS and CSS. `public/hot` tells Laravel where it is listening. | [vite.dev](https://vite.dev/guide/) |
| <a id="volumen"></a>**Volume** | Named storage that Docker keeps apart from the containers, so it survives deleting them. The data of databases and add-ons lives there. | [Docker](https://docs.docker.com/engine/storage/volumes/) |
| <a id="wal"></a>**WAL** | An SQLite mode that allows reading while another process writes. | [SQLite](https://www.sqlite.org/wal.html) |
| <a id="wcag"></a>**WCAG** | Accessibility guidelines for web content. The target here is level AA. | [W3C](https://www.w3.org/WAI/standards-guidelines/wcag/) |
