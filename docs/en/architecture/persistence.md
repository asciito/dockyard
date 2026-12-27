# Persistence

What Dockyard stores, where, with which permissions and how it writes it. It is for whoever adds a piece of data or a state file, touches the registry database or its schema, wants to back up their installation or investigates a file that does not match what the app shows.

What the person using the app sees and can change is in the manual: [data and backup](../manual/data-and-backup.md).

## What goes where

All of Dockyard's state lives inside the [Dockyard home](../glossary.md#home-de-dockyard), `~/.dockyard`. The app, the CLI, the [operations](../glossary.md#operacion), the [supervisor](../glossary.md#supervisor) and the [watchdog](../glossary.md#watchdog) read and write the same thing, so everything works with the app open or closed. There are two kinds of state:

| Data | Where | Why there |
|---|---|---|
| [Projects](../glossary.md#proyecto), their [services](../glossary.md#servicio) and the [add-ons](../glossary.md#complemento) | The [registry database](../glossary.md#base-del-registro), `dockyard.sqlite` | They need queries, names that do not repeat and writes from several processes at once without stepping on each other. |
| Settings | `config.json` | They can be edited by hand and do not depend on the database to start. |
| State and logs of the operations | `state/` and `logs/` | Loose processes write them very often; a log grows line by line. |
| [Caddy](../glossary.md#caddy) sites, [overrides](../glossary.md#override), certificates, [generated](../glossary.md#compose-generado) and add-on compose files, customizations | Files | Docker and Caddy read them as files. |

The app also uses the SQLite database that [NativePHP](../glossary.md#nativephp) gives it, but only for Laravel's cache and sessions, which are framework state: nothing of the domain is there (see [Why its own database](#why-its-own-database-and-not-nativephps) and [Outside the home](#outside-the-home)).

## Where the home is

[`HomeDirectory`](../../../app/Dockyard/Support/HomeDirectory.php) is the only class that resolves it:

1. `DOCKYARD_HOME` (configuration `dockyard.home`), if it is defined. It must be an absolute path; if not, it fails.
2. If not, `<carpeta del usuario>/.dockyard`. The user's folder comes from `HOME` or, if the process does not have it (`artisan serve` removes it), from the system account, when `posix` is available.
3. Without either of the two, it fails. It never falls back to a shared folder such as `/tmp`: another user of the computer could create the home first and decide the registry, the overrides and the Caddy [sites](../glossary.md#sitio).

Every process sees the same home: the `dockyard` script exports the `DOCKYARD_HOME` the app had when it was installed, unless the terminal already defines another one (see [cli.md](cli.md#the-script)), and each operation receives `DOCKYARD_HOME` and `HOME` explicitly (see [operations.md](operations.md#how-it-is-launched)). The tests use a temporary home per test.

[`Paths`](../../../app/Dockyard/Support/Paths.php) names each file in the home, the database included: no other code builds those paths by hand. `Paths::ensure()` creates the folders that are missing.

## What is inside

```
~/.dockyard/
  dockyard.sqlite                the registry database: projects, their services, add-ons and their databases
  dockyard.sqlite-wal, -shm      SQLite creates them while there are open connections (WAL mode)
  dockyard.damaged-<date>.sqlite an unreadable database set aside when recovering the registry
  locks/                         locks shared by the app and the CLI (the database migration one)
  config.json                    settings
  app.key                        encryption key of this installation
  addons/<key>/compose.yml     an add-on's compose file, with its credentials
  state/<operation>.json         state of an operation (project.shop, router…)
  state/<operation>.lock         lock held by an operation's process while it runs
  state/_quit.json               quit marker from the menu bar
  state/_docker.json             what is running in Docker, according to the supervisor
  state/_docker.lock             lock held by the supervisor while that file is valid
  state/_sites.json              whether the sites of the running projects answer, according to the supervisor
  state/_last-running.json       the Compose projects that were running the last time Docker answered
  state/_setup-needed.json       the mandatory check that failed at launch: the assistant opens on it
  state/_watchdog.lock           lock held by the watchdog while it watches the app, with its PID
  state/_ca.lock                 lock of whoever creates the local CA, so the others wait
  state/_router-start.lock       lock of a project that starts the router, so the others wait
  state/_settings.lock           lock of whoever saves config.json, so the others wait
  state/_share.<slug>.json       how a project is shared on the internet, and at what address
  state/_share.<slug>.lock       lock held by the tunnel of a shared project while it runs, with its PID
  state/_stubs.json              the hash of each stub as Dockyard published it
  state/_stubs.lock              lock of whoever publishes the stubs, so the others wait
  state/_machine-stopped         the Dockyard machine was stopped on purpose
  logs/<operation>.log           log of an operation
  logs/watchdog.log              output of the watchdog
  router/
    compose.yml, Caddyfile       the router's stack
    snapshot.Dockerfile
    snapshot/                    package.json, lockfile and snapshot.mjs (from resources/router/snapshot): copied into the capture image
    errors/                      templates of the error pages
    sites/<slug>.caddy           a project's site
    sites/_addon.<key>.caddy   the site of an add-on's console
    sites/custom/<slug>.caddy    applied copy of the user's directives
    certs/<slug>.pem, <slug>-key.pem
    certs/ca/                    the local CA (mkcert's CAROOT)
    thumbnails/<slug>.jpg        thumbnails (and a .<slug>.lock per project)
  overrides/<slug>.yml           Dockyard's override
  custom/<slug>.yml              the user's override
  custom/<slug>.caddy            the user's Caddy directives
  custom/<slug>.ngrok.yml        the user's settings for the ngrok tunnel (and .cloudflared.yml)
  composes/<slug>.yml            generated compose file
  shares/<slug>/                 the gateway of a shared project, and the configuration and log of its tunnel
  ngrok.json                     the ngrok authtoken the user gave
  stubs/<area>/<name>.stub       the container definitions, for the user to edit
  shell/laravel.sh               shell profile for Laravel projects (from resources/shell)
  colima/                        COLIMA_HOME of the Dockyard machine (managed mode)
    _lima/                       its LIMA_HOME: the machine's disk and configuration
    dockyard/docker.sock         its Docker's socket
  docker/                        DOCKER_CONFIG of docker and Colima in managed mode
  homebrew.json                  the Homebrew formulas Dockyard installed
  cache/<family>/                the tools' cache (`php`: Composer; `node`: npm), between runs
  tmp/                           files that live only while one step runs
```

| File | Written by | How | Rebuilt? | Explained in |
|---|---|---|---|---|
| `dockyard.sqlite` | `DockyardDatabase::connect()` creates it the first time a process opens the connection; afterwards SQLite writes it, through Laravel | In SQLite transactions | No | [The registry database](#the-registry-database) |
| `locks/` | The file store of Laravel's cache, when taking the migration lock | One file per lock, with its owner inside | Yes, when taking the lock | [The migration lock](#the-migration-lock) |
| `config.json` | `Settings::update()`, from Settings and `dockyard config` | Atomic | No; if it is missing or damaged, the default values apply (the damaged one is kept as `config.json.damaged`, or `config.json.damaged-2` and on if there is one already) | [Settings](#settings) |
| `app.key` | `AppKey::load()`, the first time the app or the CLI starts without `APP_KEY` (always in the packaged app) | Temporary file and link: if two processes create it at once, the first wins and both use that one | Another is created if it is missing | [security.md](../manual/security.md) |
| `addons/<key>/compose.yml` | `AddonCompose::write()` | Atomic | Yes, from the database, with `sync` | [add-ons.md](add-ons.md) |
| `state/<operation>.json` | `Operations` and the operation's command | Atomic | Not needed | [operations.md](operations.md#the-state) |
| `state/<operation>.lock` | `FileLock`, when taking an operation's lock | The PID of the process that took it (`claim()`); empty when another took it, like `hold()`. The `flock` counts too | Not needed | [operations.md](operations.md#the-lock) |
| `state/_quit.json` | `Quit::request()` | Atomic | Not needed | [lifecycle.md](lifecycle.md#quitting) |
| `state/_docker.json` and `_docker.lock` | `SharedDockerStatus`, from the supervisor, only if it changes | Atomic; the lock, empty | Yes, when the app starts | [lifecycle.md](lifecycle.md#the-docker-state) |
| `state/_sites.json` | `SiteChecks`, from the supervisor, only if it changes | Atomic | Yes, within the next second | [lifecycle.md](lifecycle.md#the-sites) |
| `state/_last-running.json` | `SharedDockerStatus`, from the supervisor, only if it changes | Atomic; the list of the Compose projects with some container running | No: it is what the machine recovery uses | [lifecycle.md](lifecycle.md#the-docker-state) |
| `state/_setup-needed.json` | `Onboarding::needsAttention()`, at launch when a mandatory check fails; `clearPending()` deletes it | Atomic; `{"check": "<check>"}` | Yes, at the next launch if the check still fails | [first-run.md](../manual/first-run.md) |
| `state/_watchdog.lock` | `dockyard:watchdog`, while it watches the app | The PID of the app it watches. The `flock` counts too | Not needed | [lifecycle.md](lifecycle.md#the-watchdog) |
| `state/_ca.lock` | `Certificates`, while the CA is missing | Empty; only the `flock` counts | Not needed | [https.md](https.md#mkcert-on-the-machine) |
| `state/_router-start.lock` | `Router::ensureRunning()` | Empty; only the `flock` counts | Not needed | [router.md](router.md#starting-and-stopping) |
| `state/_settings.lock` | `Settings`, when saving | Empty; only the `flock` counts | Not needed | [Reading and writing at the same time](#reading-and-writing-at-the-same-time) |
| `state/_share.<slug>.json` and `.lock` | `ProjectSharing::share()`, once the tunnel is open | Atomic; the lock, the PID of the tunnel, which holds it until it ends | Not needed: share it again | [projects.md](projects.md#sharing-on-the-internet) |
| `state/_stubs.json` and `_stubs.lock` | `Stubs::publish()`, only if it changes | Atomic; the lock, empty | Yes, but a stub that differs from the app's then counts as edited | [The published stubs](#the-published-stubs) |
| `state/_machine-stopped` | `ManagedColima::stop()`; `start`, `create` and `delete` delete it | Empty | Not needed | [container-environment.md](container-environment.md#what-you-can-do-with-it) |
| `logs/*.log` | `Operations` and the shell's `>>` | Appending at the end | Not needed | [operations.md](operations.md#the-log) |
| `router/compose.yml`, `Caddyfile`, Dockerfiles, `snapshot/`, `errors/` | `Router::writeFiles()`, only those that change | Atomic, except the `Caddyfile`, in the same file | Yes, with `sync` or `router up` | [router.md](router.md) |
| `router/sites/*.caddy` | `CaddyConfig`, only if it changes | Atomic | Yes, from the database, with `sync` | [router.md](router.md#one-site-per-project) |
| `router/sites/custom/<slug>.caddy` | `CustomSite`, when applying | Atomic | Yes, with `dockyard apply` | [router.md](router.md#custom-directives) |
| `router/certs/` | The Mac's [mkcert](../glossary.md#mkcert) (it does not run in a container), launched by `Certificates` | With the permissions mkcert sets | The projects' ones, yes (`secure --regenerate`); the CA, no: a new one has to be trusted again | [https.md](https.md) |
| `router/thumbnails/<slug>.jpg` | `Router::snapshots()` | Atomic | Yes, with `snapshot` | [thumbnails.md](thumbnails.md#the-capture) |
| `overrides/<slug>.yml` | `Dockyard`, every time it publishes the project (registering, updating, starting, HTTPS) | Atomic | Yes, when starting the project | [compose.md](compose.md#the-dockyard-override) |
| `custom/<slug>.yml`, `custom/<slug>.caddy`, `custom/<slug>.ngrok.yml`, `custom/<slug>.cloudflared.yml` | The user, in their editor. Dockyard only creates them with a template if they are missing, moves them when renaming and deletes them when removing the project | — | No | [compose.md](compose.md#custom-override), [router.md](router.md#custom-directives) |
| `composes/<slug>.yml` | `Dockyard`, when registering a folder without a compose file and when saving from the Compose tab, after validating the YAML | Atomic | No: the user may have edited it | [compose.md](compose.md#generated-compose) |
| `shares/<slug>/` | `ShareGateway` and `Tunnel`, when sharing; deleted when it stops | Atomic, `0600` | Yes, by sharing again | [projects.md](projects.md#sharing-on-the-internet) |
| `ngrok.json` | `NgrokToken::save()`, from the Share dialog and `dockyard share login` | Atomic, `0600` | No: it is asked for again | [security.md](../manual/security.md#a-shared-project-is-public) |
| `stubs/` | `Stubs::publish()`, the missing ones and the ones that changed and the user did not edit; the user, in their editor | Atomic | The originals, yes; the edited ones, no | [The published stubs](#the-published-stubs) |
| `shell/laravel.sh` | `Dockyard`, only if it changes | In the same file, `0644` | Yes, when publishing a Laravel project | [compose.md](compose.md#the-dockyard-override) |
| `colima/` | Colima and Lima, launched by `ManagedColima` | They decide | No: the machine holds the containers, the images and the volumes; it is only deleted by deleting it | [container-environment.md](container-environment.md#managed-mode) |
| `docker/config.json` | `ManagedColima`, which only adds `cliPluginsExtraDirs`; Colima, its context | Atomic, Dockyard's part | Yes, when starting the machine | [container-environment.md](container-environment.md#managed-mode) |
| `homebrew.json` | `Homebrew`, after each `brew install`, also if it fails halfway | Atomic | No | — |
| `cache/<family>/` | Composer and npm, inside a tool's container, as the Mac's user | They decide | Yes: it is only a cache, downloaded again | [cli.md](cli.md#tools) |
| `tmp/` | `Homebrew`, the downloaded package while it installs; `Certificates`, the throwaway certificate with which mkcert creates the CA. Each deletes its own when done | The package, `0600`; all of it, in `0700` folders | Not needed | [security.md](../manual/security.md#administrator-permissions), [https.md](https.md#mkcert-on-the-machine) |

File names always come from a validated [slug](../glossary.md#slug) or key: an entry cannot point outside its folder. The models refuse to save to the database a slug or a key that is not valid or that is reserved (see [projects.md](projects.md#what-is-stored) and [add-ons.md](add-ons.md#an-instance)).

`sync` is `Dockyard::sync()`, launched by `dockyard router up`, `dockyard router sync` and Settings: it writes the router's files, reads each project's compose file again and saves its services, rewrites the sites and the add-ons' compose files, deletes ownerless sites and reloads Caddy (see [router.md](router.md)). The “Rebuilt?” column matters when [backing up](#how-it-is-backed-up): what says “No” is what has to be kept, except `colima/`.

### Settings

[`Settings`](../../../app/Dockyard/Settings.php) merges the default values (`config('dockyard.defaults')`) with those in `config.json`. Only the keys that exist by default count; an unknown key is ignored. `update()` validates each value, turns yes-or-no options into booleans and writes the whole file again. Preferences and `dockyard config` call it, and every process reads the same file. Each key, its default value and what it accepts are in the [manual](../manual/settings.md).

Two keys belong neither to Preferences nor to `dockyard config`: `runtime` (`external` by default, see [container-environment.md](container-environment.md#the-two-modes)) and `machine` (`null` until the machine is created; afterwards, `cpu`, `memory` and `disk` in GB and `mounts`). `update()` does not change them: only creating or deleting the machine does (`useMachine()`, `forgetMachine()`).

“Open Dockyard at login” is not in `config.json`: what counts is the LaunchAgent (see [Outside the home](#outside-the-home)).

## The registry database

Projects, their services and add-ons live in a SQLite database of their own, `~/.dockyard/dockyard.sqlite`. It starts empty on every new installation: nothing is imported from earlier versions.

[`DockyardDatabase`](../../../app/Dockyard/Database/DockyardDatabase.php) does two things, and only those: **it opens the connection** and **it keeps the schema up to date**. Everything else is done by Laravel, as with any other connection: Eloquent and query builder queries, transactions, events, query logging and reconnection. `DockyardDatabase`'s code does not run on every query.

### Why its own database and not NativePHP's

NativePHP already gives the app a SQLite database, but it chooses it. When the app runs inside [Electron](../glossary.md#electron), it forces Laravel's default connection to use its file: `database/nativephp.sqlite` in development and one inside the app's data folder in the packaged app. Outside Electron it does not intervene, and a normal `php artisan` uses the default database from `.env`, `database/database.sqlite`.

The CLI is exactly that: the `dockyard` script runs the app's PHP and `artisan` outside Electron (see [cli.md](cli.md#the-script)). With the default connection, the app and the CLI would see different databases. The `dockyard` connection does not depend on who opens it: its path comes from the Dockyard home, and every process sees the same home.

```mermaid
flowchart LR
    app["The app, inside Electron<br>(requests from the panel and the menu bar)"]
    cli["The dockyard CLI<br>(php artisan, outside Electron)"]
    nat[("NativePHP database<br>nativephp.sqlite or the app's data folder<br>cache and sessions")]
    def[("database/database.sqlite<br>CLI cache")]
    reg[("~/.dockyard/dockyard.sqlite<br>registry database")]
    app -. default connection .-> nat
    cli -. default connection .-> def
    app == dockyard connection ==> reg
    cli == dockyard connection ==> reg
```

The supervisor and the operations open the `dockyard` connection just like the app and the CLI. What they see on the default connection depends on whether they inherit NativePHP's environment; for the registry it makes no difference.

Even if the CLI could point to NativePHP's database (the script could export its path), using it for the registry would bring these problems:

| Problem | Why |
|---|---|
| **It shares a file with the cache and the sessions** | NativePHP writes there nonstop: on a computer in use, 4,539 rows of native events were counted in the cache. Those writes compete with the registry's. And the supervisor detects the registry's changes with `PRAGMA data_version`, which changes with any write to the file: every cache write would look like a registry change. |
| **The file is not ours** | NativePHP decides where it is and migrates it itself: when the packaged app starts if the version changed, and in development with `native:migrate`. In development it lives inside the repo. |
| **`DOCKYARD_HOME` would not move it** | A temporary home (in the tests, or when testing the real app) would stop isolating the registry. |
| **The registry would be separated from the rest of the state** | The sites, the overrides, the certificates and the generated compose files are in `~/.dockyard` and are named by each project's slug. With the database in the same home, everything is moved, backed up and deleted together. With the database in the app's data folder, deleting `~/.dockyard` would leave registered projects without their files. |
| **A different path on each system** | `~/.dockyard` is a fixed path; the app's data folder depends on the system and on the app's identifier. |

### The tables

Four tables, each with its Eloquent model in `app/Models`, which connects to the registry database with the `#[Connection('dockyard')]` attribute:

```mermaid
erDiagram
    projects ||--o{ project_services : has
    projects {
        string slug UK "identity: subdomain, alias and files"
        string name "visible name"
        string path UK "folder, normalized"
        string compose_source "project or generated"
        string compose_project "name for -p, if it is not the slug"
        json compose_model "last read of the compose file, with its fingerprint"
        boolean https
        json stack "language, framework and version"
        datetime stack_detected_at
    }
    project_services {
        integer project_id FK
        string name "compose service"
        boolean is_web "the one the domain points to"
        string host "extra subdomain"
        integer port "inside the container"
        boolean is_vite
        json published_ports "host ports freed or changed"
        string source "detected, label or user"
        boolean stopped_by_user "stopped by hand"
    }
    addons {
        string key UK "identifier in Docker and files"
        string name UK "alias on the network"
        string type
        string version
        json ports
        json credentials "in plain text"
    }
    addons ||--o{ addon_databases : has
    addon_databases {
        integer addon_id FK
        string name "database on the server"
        string username "who has the rights"
        string password "in plain text; null when it is the add-on's user"
    }
```

All four also carry `id`, `created_at` and `updated_at`.

| Table | Model | What it stores | What does not repeat | More detail |
|---|---|---|---|---|
| `projects` | [`Project`](../../../app/Models/Project.php) | A project: its identity, its folder, which compose file it runs with (`ComposeSource`), its [Compose project](../glossary.md#proyecto-de-compose) if it is not the slug, HTTPS, whether it starts when Dockyard opens (`start_on_launch`) and the detected [stack](../glossary.md#stack) with its time. | `slug` and `path` | [projects.md](projects.md#what-is-stored), [stack detection](projects.md#stack-detection) |
| `project_services` | [`ProjectService`](../../../app/Models/ProjectService.php) | What Dockyard knows about each service of the compose file: whether it is the web service and which port it listens on, an extra subdomain, whether it is Vite, the host ports it freed or changed and where that configuration comes from (`ServiceSource`: the user, the `dockyard.*` labels or detection, in that order of priority), and whether the user stopped it by hand. It is deleted with its project. | The name within a project; a single web service per project | [projects.md](projects.md#what-is-stored) |
| `addons` | [`Addon`](../../../app/Models/Addon.php) | An add-on: key, name on the network, type, version, ports, credentials in plain text and whether it starts when Dockyard opens (`start_on_launch`). | `key` and `name` | [add-ons.md](add-ons.md#an-instance) |
| `addon_databases` | [`AddonDatabase`](../../../app/Models/AddonDatabase.php) | A database Dockyard created inside an add-on, with its user and, if Dockyard created that too, its password in plain text. It is deleted with its add-on and when its data is reset. | The name within an add-on | [add-ons.md](add-ons.md#the-databases-of-an-add-on) |

What does not repeat is guaranteed by the database with unique indexes, so not even two processes at once can register the same project or create two add-ons with the same name. The single web service one is a [partial index](../glossary.md#indice-parcial) (`WHERE is_web = 1`), written in SQL because Laravel's schema builder does not have them. Two rules do not fit in an index and the code applies them: a name does not repeat between projects and add-ons, and the folder is stored normalized (with [`FolderPath`](../../../app/Dockyard/Support/FolderPath.php), see [projects.md](projects.md#finding-the-project-of-a-folder)).

The services are saved every time Dockyard publishes a project and on every `sync`, never overwriting the web row or the ones the user chose (see [projects.md](projects.md#what-is-stored)). The user changes them in the Services tab or with `dockyard service` (rows with source `user`).

**Queries go in the model**, without a repository layer on top of Eloquent: named methods (`Project::findBySlug()`, `findBySlugOrFail()`, `isRegistered()`, `allByName()`, `Addon::findByKey()`, `findByName()`) and [*scopes*](../glossary.md#scope) (`sortedByName`, `inFolder`, `containingFolder`). Saving a project and its web service goes in a transaction, which is committed before writing its files and reloading Caddy.

The models declare their [*casts*](../glossary.md#cast) in the `$casts` property and not in the `casts()` method: [Larastan](../glossary.md#larastan) only reads the property, and with the method it would see the JSON, date and enum columns as text.

### How the connection is opened

The connection is called `dockyard` (`DockyardDatabase::CONNECTION`) and its configuration is in [config/database.php](../../../config/database.php), without a path. [`AppServiceProvider`](../../../app/Providers/AppServiceProvider.php) registers with `DB::extend()` how it is opened: instead of creating it itself, Laravel calls `DockyardDatabase::connect()`.

```mermaid
sequenceDiagram
    participant C as Code<br>(a model, DB::connection)
    participant M as DatabaseManager<br>(Laravel)
    participant D as DockyardDatabase
    participant F as ConnectionFactory<br>(Laravel)
    C->>M: connection('dockyard')
    alt first time in this process
        M->>D: connect(configuration, 'dockyard')
        D->>D: no path in the configuration:<br>Paths::database(), in the Dockyard home
        D->>D: PrivateFile::create(): creates the empty<br>file in 0600 if it does not exist
        D->>F: make(configuration, 'dockyard')
        F-->>D: SQLite connection, with the configuration's<br>PRAGMAs applied
        D-->>M: the connection
    end
    M-->>C: the same connection for as long as the process lasts
```

- **It is resolved when opened, not at boot.** The path comes from the home in effect when something asks for the connection for the first time. That way it follows the home even if the tests change it after the app boots.
- **Once per process.** Each request of the app boots Laravel from scratch and opens its connection; the same for each CLI command and each operation. The supervisor keeps its own for as long as it lives. `connect()` is only gone through again after a `DB::purge('dockyard')` (the tests use it) or if Laravel reconnects.
- **The file is created first.** Laravel's SQLite connector fails if the file does not exist, and Laravel only creates it when `migrate` asks about it in a terminal, without private permissions. The database stores the add-ons' credentials in plain text, so it is born in `0600`.
- **Only that connection.** The default connection and the one NativePHP forces do not change.

### The configuration

| Key | Value | What for |
|---|---|---|
| `database` | empty | `connect()` sets the home's path when opening. The tests set `:memory:` (see [In the tests](#in-the-tests)). |
| `foreign_key_constraints` | `true` | SQLite ships with foreign keys off; with them, the database does not accept a service of a project that does not exist, and deleting a project deletes its services. |
| `journal_mode` | `wal` | [WAL](../glossary.md#wal) mode: readers do not wait for writers. SQLite creates `-wal` and `-shm` next to the database while there are open connections. |
| `synchronous` | `normal` | The recommended value with WAL: fewer waits for the disk. After a power cut the last committed transaction may be lost, but the database is not corrupted. |
| `busy_timeout` | `5000` | If another connection is writing, it waits up to 5 seconds instead of failing at once. |
| `transaction_mode` | `IMMEDIATE` | Each transaction asks for write permission when it begins: an [immediate transaction](../glossary.md#transaccion-inmediata). |

They are standard Laravel keys for SQLite: there is no in-house code that applies them.

### Several processes at once

There can be many connections open at once to the same file: each request of the app, each CLI command, each operation and the supervisor. SQLite lets all of them read at once, but **only one write**. No lock of our own is needed for that: the write permission is SQLite's, and it lasts as long as each transaction, milliseconds.

```mermaid
sequenceDiagram
    participant A as Process A<br>(an app request)
    participant S as dockyard.sqlite
    participant B as Process B<br>(a CLI command)
    A->>S: BEGIN IMMEDIATE<br>(takes the write permission)
    B->>S: SELECT …
    S-->>B: reads without waiting (WAL)
    B->>S: BEGIN IMMEDIATE
    Note over B,S: waits, up to 5 s (busy_timeout)
    A->>S: INSERT … and COMMIT
    S-->>B: write permission
    B->>S: UPDATE … and COMMIT
```

**Why immediate transactions.** With SQLite's default mode (`DEFERRED`), a transaction starts by reading and asks for the write permission with its first write. If two transactions read at once and then both want to write, SQLite makes one fail at once, without waiting for the `busy_timeout`: waiting would not help, because each one holds what the other needs. With `IMMEDIATE`, both ask for the permission when they begin and the second simply waits its turn.

If the wait exceeds 5 seconds, beginning the transaction fails with `database is locked`. Laravel throws it as `PDOException`, not as `QueryException`, because the `BEGIN` fails, not a query.

Two rules for whoever writes to the database:

- **Never a transaction open during a call to [Docker](overview.md#docker).** Save, commit and then act. A transaction waiting for Docker would hold the write permission for seconds, and the other processes would wait or fail.
- **Local disk.** WAL needs every process to share memory through `-shm`, and that does not work on a network volume. Settings warns if the home is in a network or synced folder (see [A home outside a local disk](#a-home-outside-a-local-disk)).

### How changes are seen

The app does not keep the registry in memory: each render reads it again (one query for projects and another for add-ons). What is needed is knowing **when** to repaint, because the change can come from another process: the CLI, an operation or another window.

The supervisor keeps a second connection to `dockyard.sqlite` open, separate from the one it uses to read and write, and asks it for [`PRAGMA data_version`](../glossary.md#data-version) on every check. That number changes when **another** connection commits a write, so the writes of every process count, including the supervisor's own. If it changes, it notifies the windows. There are no event tables or triggers: it is a query that reads no table. The details, with the rest of what it watches, in [lifecycle.md](lifecycle.md#window-synchronization).

That is why **writing only what changed** matters: each write to the database refreshes every window. Saving the services of a compose file that did not change writes nothing, and detecting the stack again only writes if a manifest really changed (see [projects.md](projects.md#stack-detection)).

### The schema and the migrations

The tables are created with Laravel [migrations](../glossary.md#migracion) in `database/migrations/dockyard/`, one per table, plus those that change data already stored: the one that forgets the compose readings stored whole (with each service's `environment`), so each project asks Compose again and only what Dockyard reads is stored, followed by a `VACUUM` outside a transaction so the file does not keep those bytes, and the one that drops the `compose_file` column, which nothing read. They go in their own folder because NativePHP and a normal `php artisan migrate` only read `database/migrations`: that way they never run them on another database or record them as done somewhere else.

**Why migrating is needed.** The database is born as an empty file, and someone has to create the tables: the first time something uses Dockyard on the computer and, afterwards, when a new version changes the schema. NativePHP does not do it: it only migrates its own database. And the CLI can run before the app has ever started, or after an update without opening the app. That is why each entry point calls `DockyardDatabase::ensureMigrated()`:

| Where | When | If it fails |
|---|---|---|
| [`NativeAppServiceProvider::boot()`](../../../app/Providers/NativeAppServiceProvider.php) | The first thing when the app starts, before opening the window (see [lifecycle.md](lifecycle.md#startup)), and only if the database can be read | It is written to the log and the startup goes on: the menu bar has to be able to quit and do the teardown. Whatever uses the database will fail. |
| [`DockyardCommand::execute()`](../../../app/Console/Commands/DockyardCommand.php) | Before each `dockyard:*` command: the CLI's and the operations' | The command shows the error and exits with an error code; if the app launched it (`--operation`), the operation is left as failed with that message. The supervisor and `dockyard:teardown` go on without the database (`needsRegistry()`): the app has to be able to quit and stop the router no matter what. |

The panel's requests do not migrate: when they arrive, the startup already did it. Before migrating, both entry points check that the database can be read (see [A database that cannot be read](#a-database-that-cannot-be-read)).

Since the `dockyard` script runs the app's `artisan`, the CLI brings the same migrations as the app. They only fall out of step if the script points to an old copy of the app (for example, after moving it without reinstalling the CLI) or if you go back to an earlier version.

```mermaid
flowchart TD
    A[ensureMigrated] --> B{Does the database have migrations<br>this code does not bring?}
    B -- Yes --> X[Error: this Dockyard is older<br>than its database]
    B -- No --> C{Is any still<br>to be run?}
    C -- No --> Z[Nothing to do]
    C -- Yes --> D{In-memory database?}
    D -- Yes, in the tests --> M1[migrate]
    D -- No --> L[Wait for the migration lock,<br>up to 30 s]
    L -- Does not arrive --> Y[Error: another process<br>is still updating the database]
    L -- Holds it --> E{Is anything still missing?<br>Another process may have migrated meanwhile}
    E -- No --> R[Release the lock]
    E -- Yes --> M2[migrate] --> R
```

**The check.** Laravel's `Migrator` does it, with no counter of our own: it compares the files in `database/migrations/dockyard/` (`getMigrationFiles()`) with the migrations that the database's own `migrations` table records as run (`getRan()`). They are two small queries and a read of the folder, so it can be done on every command. A run migration the code does not know means a newer Dockyard migrated it: the command refuses with “This copy of Dockyard is older than its database. Update Dockyard, or reinstall the `dockyard` command from Dockyard's settings.”

**Migrating** is `migrate --database=dockyard --path=database/migrations/dockyard --realpath --force`, Laravel's command. If it ends with an error, `ensureMigrated()` throws “Could not update the Dockyard database” with its output.

In practice migration happens at two moments: the first time a process opens an empty database and the first time after an update that brings new migrations.

**How the schema evolves.** Until the first published version, a schema change edits the original migrations instead of adding others, and whoever develops deletes their database: there are no installations to preserve. From the first published version on, each change is a new migration that is not edited afterwards, and it has to be applicable to a database with data:

- Adding a column: with a default value or nullable, because the existing rows do not have it.
- Changing or removing a column: in SQLite it may force rebuilding the table. Afterwards you have to check that its indexes are still there, also the partial one of the web service, which Laravel does not create (covered by the test “a project has one web service at most”).
- A piece of data that can be computed (the stack, the detected services) does not need migrating: it is enough to leave it empty and let Dockyard read it again.

An old Dockyard refuses to use a database that a newer one already migrated, so going back to an earlier version requires restoring a backup from before updating (see [How it is backed up](#how-it-is-backed-up)).

### The migration lock

SQLite and the transactions already protect the data. The lock prevents something else: two processes migrating at once and one failing. Without it, if the app and a `dockyard link` start right when a migration is missing, both decide to migrate. SQLite queues them, but the second had already decided what to run: when its turn comes, it creates again a table the first just created and fails with `table … already exists`. The database is fine, but the user sees an error on their first command.

With the lock, the second waits, checks again and goes on without an error:

```mermaid
sequenceDiagram
    participant A as The app (startup)
    participant L as Lock<br>(~/.dockyard/locks)
    participant S as dockyard.sqlite
    participant B as dockyard link
    A->>S: anything missing? Yes
    B->>S: anything missing? Yes
    A->>L: take
    L-->>A: granted
    B->>L: take
    Note over B,L: waits, up to 30 s
    A->>S: still missing? Yes: migrate
    A->>L: release
    L-->>B: granted
    B->>S: still missing? No
    B->>L: release
    Note over B: goes on with its command
```

**Where it lives.** It is an [atomic lock](../glossary.md#candado-atomico) of Laravel's cache (`FileStore::lock()`), with the key `registry-migration`, in a file store inside `~/.dockyard/locks/` (`DockyardDatabase::migrationLock()`). Laravel's other options do not work:

- **`Cache::lock()` or `migrate --isolated`** use the default cache store, which stores in the default database: NativePHP's in the app and `database/database.sqlite` in the CLI. Each one would see its own lock.
- **A `database` store on the `dockyard` connection** would keep the lock in the database itself, but it needs the `cache_locks` table, which does not exist until migrating. And the lock is precisely for migrating.

**How long it lasts.** Whoever waits, waits up to 30 seconds and then fails with “Another Dockyard process is still updating the database. Try again in a moment.” The lock expires after 60 seconds even if nobody releases it: if the process that was migrating dies halfway, the others can go on after that time. Migrating the registry's tables takes milliseconds.

**When it matters.** Only at those two moments when migration happens, and only if two processes start at once. Inside the app it does not happen: the startup migrates before launching the supervisor and the operations. An in-memory database takes no lock: nobody else can see it.

### In the tests

Each test has its registry database in memory (`:memory:`), migrated when it is prepared in `Tests\TestCase`: each test, and each parallel process, has its own and leaves nothing on disk. The tests of the database itself (the connection, `ensureMigrated()` with two processes, rejecting a newer schema) and those of `data_version` use the file of the test's temporary home: a second connection to `:memory:` would open another empty database. The migration tests use test migrations in `tests/Fixtures/migrations`. Each model has its [factory](../glossary.md#factory) in `database/factories`. How it is done: [guides/testing.md](../guides/testing.md#what-teststestcase-isolates).

## How it is backed up

Dockyard makes no copies on its own. Backing up an installation means keeping what cannot be rebuilt: what says “No” in the “Rebuilt?” column of [What is inside](#what-is-inside). The steps to back up and restore are in the manual: [Backing up](../manual/data-and-backup.md#backing-up) and [Restoring](../manual/data-and-backup.md#restoring).

**The database is not copied like any other file while something has it open.** In WAL mode, the last committed writes may still be in `dockyard.sqlite-wal` and not in `dockyard.sqlite`. Copying only the first loses those writes, and copying both while another process writes can give a pair that does not match. That is why the manual gives two ways: with the app open, `sqlite3`'s `.backup`, which makes a consistent copy even if other processes write; with everything closed, a copy of the folder, because when the last connection closes SQLite moves the WAL into the database and deletes `-wal` and `-shm`. For the same reason, a Time Machine copy or a synced folder copy made with the app open may miss the last writes.

The `sqlite3` that ships with macOS leaves an empty `-wal` and `-shm` on exit, even if nothing is left to move into the database: it is an option of Apple's build and does not affect the copy.

**In managed mode, copying the whole home includes `colima/`:** the Dockyard machine's disk, several GB, which changes while the machine is running. It is not rebuilt, but it is not backed up by copying it either: the manual excludes it, and if it is lost, the assistant creates the machine again.

**When restoring by hand**, the `-wal` and `-shm` of the database being replaced are deleted first, because SQLite would apply them over the copy, and afterwards `sync` rewrites the sites and the add-ons' compose files from the database. The overrides are rewritten when each project starts. With an unreadable database, the recovery screen does it on its own (see [A database that cannot be read](#a-database-that-cannot-be-read)).

A copy from an earlier Dockyard migrates itself when opened. One from a newer Dockyard is rejected (see [The schema and the migrations](#the-schema-and-the-migrations)). The add-ons' data is in Docker volumes, not in the home.

## A database that cannot be read

If `dockyard.sqlite` does not open or is damaged (a failing disk, a half-made copy, a file that is not a database), Dockyard does not carry on as if nothing happened: everything that reads the registry would fail without explaining why.

**How it is detected.** `DockyardDatabase::problem()` opens the database and runs `PRAGMA quick_check(1)`: a file that is not a database opens fine and only fails on the first query. It is checked by:

| Where | What happens with an unreadable database |
|---|---|
| The app's startup | It neither migrates nor starts the router (the router, when starting, rebuilds the sites from the database). It does launch the supervisor, so that the app can quit. |
| Each page of the window (middleware `EnsureRegistryIsReadable`) and the menu bar panel | The window goes to `/recovery`; the panel shows a line that points to it. |
| Each `dockyard:*` command | Fails with “Dockyard cannot read its database […]. Open the Dockyard app to restore a backup or start with an empty one.”. The supervisor and the teardown go on: the teardown stops the router and leaves a [warning](operations.md#warnings) that the projects and add-ons are still running, because without the database it does not know which ones they are. |

**The recovery screen** (`App\Livewire\RegistryRecovery`, pattern [“Recovering the registry database”](../design/patterns.md#recovering-the-registry-database)) offers two ways out; what the user sees, with its texts, is in the [manual](../manual/data-and-backup.md#recovering-the-registry). Both are done by [`Database\RegistryRecovery`](../../../app/Dockyard/Database/RegistryRecovery.php):

- **Restoring a backup.** It is copied inside the home and checked there, without touching the original: that it opens, that it passes the `quick_check`, that it has Dockyard's tables and that it does not bring migrations this code does not know. A copy that does not comply is rejected without changing anything.
- **Starting from scratch:** an empty database.

In both cases, the unreadable database and its `-wal`, `-shm` and `-journal` are set aside as `dockyard.damaged-<date>.sqlite`, never deleted: there may be something left to rescue. The date is in the computer's local time, which `Host::timezone()` reads from `TZ` or from `/etc/localtime`, because the app runs in UTC. Then the new database is migrated and `sync` runs, which rebuilds the sites and the add-ons' compose files. The recovery screen only replaces the database in the request (`Dockyard::restoreRegistryFile()` or `startRegistryFileOver()`) and launches `dockyard router sync` as an operation, which reports if it fails. The supervisor recognizes the new file by its inode and reconnects, so the windows keep learning about changes.

## A home outside a local disk

WAL needs every process to see the same shared memory (`-shm`), and that only works on a local disk. On a network volume, or in a folder a cloud service syncs, the database can get damaged or stay locked.

Settings warns about it; what the user sees and which services are recognized is in the [manual](../manual/data-and-backup.md#folder-in-icloud-or-on-a-network). How it is detected:

- **Network volume:** `Host::isOnNetworkVolume()` asks `df` and `mount`: a volume without the `local` flag is a network one.
- **Synced folder:** to the system they are local, so [`SyncedFolder`](../../../app/Dockyard/Support/SyncedFolder.php) recognizes them by the path: `~/Library/Mobile Documents/` (iCloud Drive), `~/Library/CloudStorage/` and, anywhere in the path, a folder with the name of a service. That is why it does not recognize a synced folder that keeps its usual paths.

## Permissions

The registry, the compose files, the overrides, the credentials and the logs often carry secrets, so the home belongs to the user alone:

- **Folders in `0700`**, created by `Paths::ensure()` and `PrivateFile`.
- **Files in `0600`.** All are written with [`PrivateFile::put()`](../../../app/Dockyard/Support/PrivateFile.php), which restricts the [`umask`](../glossary.md#umask) to `0077` only while it writes: the file is born with its final permission, without a moment in which another user could open it. A `umask` for the whole process would be inherited by the editor and the other programs Dockyard launches, and everything the user created from them would come out private.
- **A file that already exists keeps its permissions.** `PrivateFile::put()` only sets them when creating it.
- **The registry database** is born in `0600` with `PrivateFile::create()`, which creates an empty file with the same restricted `umask` and does not touch one that already exists. SQLite gives `-wal` and `-shm` the database's permissions.
- **The exception is `shell/laravel.sh` (`0644`):** the containers' users read it and it carries no secrets.
- **The certificates** are written by mkcert, which runs on the Mac and not in a container, with its own permissions; the `certs/` folder in `0700` protects them.
- **The `.lock` files of the operations and of the thumbnails** are created empty with `PrivateFile::create()` when taking the lock (`flock`).
- **The locks in `locks/`** are written by Laravel's cache with its normal permissions: they only keep an identifier of their owner, and the folder is `0700`.

## The published stubs

The definitions of the containers Dockyard uses are [stubs](../glossary.md#stub): `.stub` files in [stubs/](../../../stubs), with `{{ name }}` placeholders. [`Stubs`](../../../app/Dockyard/Support/Stubs.php) publishes them to `~/.dockyard/stubs` with the same folders and reads them: it uses the published one when it exists and the app's otherwise.

| Folder | What it defines | Who uses it |
|---|---|---|
| `addons/` | The compose file of each type of add-on | [`AddonCompose`](add-ons.md#its-compose-file) |
| `compose/` | The drafts for folders without a compose file | [`ComposeTemplate`](compose.md#generated-compose) |
| `router/` | The router's compose file and the Dockerfile of the thumbnails image | [`RouterStack`](router.md#the-stack) |

**When they are published.** When the app opens (`NativeAppServiceProvider::boot()`) and before each `dockyard:*` command (`DockyardCommand::execute()`), like the registry database: the CLI may run before the app, or after an update without opening it. With nothing to do, `Stubs::publish()` only reads the stubs, which are few and small. If something is missing or changed, it takes `state/_stubs.lock` and looks again, so two processes at once don't step on each other. If they can't be published, it is noted in the log and Dockyard goes on with its own.

**What is updated.** `state/_stubs.json` keeps the hash of each stub as it was published:

- a missing one is published, also when the user deleted it: that is how to go back to the original;
- one that still has that hash was not touched and is replaced by the new version's;
- any other was edited by the user and is never touched. Without the manifest, one that differs from the app's counts as edited. `dockyard doctor` lists the edited ones.

An edited stub keeps the image it had even when the new version changes it: the placeholders it used keep their meaning. That is why `RouterStack` still gives a value to `{{ playwright_image }}`, which is no longer in the thumbnails' Dockerfile.

**Filling in a stub.** `render()` replaces the placeholders in a single pass, so a value that looks like a placeholder stays as it is. The caller gives each value already safe for its place: in the add-ons, a whole YAML scalar, with quotes if it needs them. A stub that can't be read, lacks a required placeholder, has an unknown one or doesn't give a valid compose file throws a `DockyardException` with its path and how to go back to the original. It happens before anything is written. The YAML error quotes the stub, not the values, which may be passwords.

## Atomic writes

An [atomic write](../glossary.md#escritura-atomica) writes to a temporary file next to the destination (`<file>.<random>.tmp`) and renames it over it: whoever reads, be it the app, the CLI or the supervisor, sees the old file or the new one, never a half-written one. `PrivateFile::replace()` does it, and `JsonFile::write()` always uses it. The database does not need this: SQLite already makes each transaction atomic.

**Everything Dockyard generates is atomic:** the JSON files (settings, operations, quit marker), the thumbnails, the sites and the applied directives, the overrides, the generated and add-on compose files and the [router](../glossary.md#router)'s files. That way Caddy or Compose never read a half-written one. If the rename fails, `replace()` deletes the temporary file and throws an error. The new file is always `0600`.

Two files are written over the same file on purpose, with `PrivateFile::put()`: `router/Caddyfile` and `shell/laravel.sh`. A container mounts them one by one, and a container that mounts a single file keeps seeing the old one if it is replaced by another.

**A damaged JSON is set aside.** `JsonFile::read()` returns the default value if the file does not exist, also when another process deletes it while it is being read. If it exists but is not a JSON object or list, it does too, but first it renames it to `<file>.damaged` (`<file>.damaged-2` and on if one is set aside already; each name is claimed by creating it exclusively, so two processes setting aside at once never pick the same one), writes it to the log and leaves a warning in `Warnings`: a command shows it when finishing and stores it in its operation. That way the next save, for example of Settings, does not overwrite what it had, and the user can recover it. If every name up to `<file>.damaged-100` is taken, the file stays where it is and is only written to the log. `JsonFile::write()` fails before touching the file if the data cannot be encoded.

**Writing only if it changes.** The sites, the router's files and the shell profile are compared with what is already there before writing. That way they neither change the [fingerprint](../glossary.md#huella) the supervisor watches nor cause Caddy reloads for no reason.

## Reading and writing at the same time

In the database, SQLite orders the writes (see [Several processes at once](#several-processes-at-once)). A change saves only the columns that change, so the app and the CLI can touch different fields of the same project at the same time. If two processes register the same slug or the same folder, the database rejects the second and `link()` explains it; the same with two add-ons that take the same name.

With the files there is not as much care. The settings do have a lock: `Settings` reads `config.json`, changes its keys and writes it back holding `state/_settings.lock` (without the processes it launches inheriting it), so a Settings save and an operation that changes the mode at the same time do not undo each other's key. If the lock is still held after 2 seconds, its holder is stuck: the save goes ahead without it and logs a warning. Holding the lock, the save checks again that `http_port` and `https_port` are not the same port against what `config.json` holds then, in case another process saved the other port in the meantime. The other file locks are the thumbnails' (`flock` per project, see [thumbnails.md](thumbnails.md#the-capture)), the one for starting the router (see [router.md](router.md#starting-and-stopping)), the one for creating the local CA (see [https.md](https.md#mkcert-on-the-machine)), the one for creating `app.key` and the one for migrating the registry database (see [The migration lock](#the-migration-lock)).

Nothing is kept in memory between requests: each render reads the registry, the settings and the state of the operations again. Within a process, `Settings` keeps what it read while `config.json` is the same file (same inode, size and time): every save replaces it with a new one, so a long-lived process such as the supervisor sees what the others save. The logs are read from the end (see [operations.md](operations.md#the-log)).

## What is deleted and when

- **Removing a project** (`Dockyard::unlink()`) deletes its row and, with it, those of its services; in addition, its site, its [applied copy](../glossary.md#copia-aplicada) and its directives, its override, its [custom override](../glossary.md#override-personalizado), its generated compose file, its certificates, its thumbnail and its lock, and the state and log of its operations and of its thumbnail's; if it was shared, it stops being so. The same from the app as from the CLI: only the lock files of its operations are left in the home, which another process may hold (see [operations.md](operations.md#the-lock)). Docker volumes and images are only deleted if Dockyard generated its compose file (see [projects.md](projects.md#remove)).
- **Renaming** deletes what belongs to the old slug, also the state and log of its operations, and moves the custom override, the directives, the generated compose file and the thumbnail to the new one.
- **Deleting an add-on** deletes its row from the database, its compose file, its site and the state and log of its operation; its data volume only with “Delete the data too” (`--purge`).
- **An unreadable database** is never deleted: when recovering the registry it is set aside with the date in its name (see [A database that cannot be read](#a-database-that-cannot-be-read)). Nor is a damaged JSON, which is set aside as `<file>.damaged` without overwriting one set aside before.
- **Only `logs/watchdog.log` is trimmed.** Each operation rewrites its log when launched, so it does not grow; the watchdog's grows a little on each app startup, and is cut to its last lines (64 KiB) when the watchdog is launched.
- **The database is not compacted.** Deleted rows leave a gap that SQLite reuses in the following writes.

## Outside the home

Where each piece Dockyard leaves outside the home is, the [manual](../manual/data-and-backup.md#outside-the-folder) says. Here, who writes it:

| What | Who |
|---|---|
| Laravel's cache and sessions | Laravel, on the default connection, which is not that of the registry database (see [Why its own database](#why-its-own-database-and-not-nativephps)). The `dockyard` script makes the CLI use the same one as the app (see [cli.md](cli.md#the-script)). The only thing of Dockyard's that goes there is the marker that the main window is open (`MainWindow`), which only the app uses. |
| Laravel's log | Laravel, in the app's data folder; also the CLI's, which receives that folder from the script. With `native:run`, see [development](../guides/development.md). |
| Appearance and window size | The windows, in Electron's storage (see [interface.md](interface.md#appearance)) |
| Docker volumes, the `dockyard` network and the images Dockyard builds | Docker; in [managed mode](../glossary.md#modos-del-entorno), inside the Dockyard machine (`colima/`) |
| Trust in the CA | macOS (see [https.md](https.md#trusting-the-ca)) |
| The `dockyard` script | `Host::installCli()` (see [cli.md](cli.md#installing-it)) |
| The LaunchAgent that opens Dockyard at login | `LoginItem`; if it is disabled, `launchctl print-disabled` says so (see [lifecycle.md](lifecycle.md#opening-at-login)) |
