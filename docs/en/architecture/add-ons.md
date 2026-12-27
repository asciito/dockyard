# Add-ons

How [add-ons](../glossary.md#complemento) work: the databases, the cache, the [S3](../glossary.md#s3) storage and the mail catcher that Dockyard manages and that all [projects](../glossary.md#proyecto) share. It explains the catalog, how each instance is created and named, its network, its ports and its credentials. It is for whoever touches [app/Dockyard/Addons](../../../app/Dockyard/Addons) and for whoever wants to connect a project to one.

What people using the app see and can change is in the manual: [add-ons](../manual/add-ons.md).

## The catalog

[`AddonType`](../../../app/Dockyard/Addons/AddonType.php) describes each type: its image, its ports, which credentials it has and which variables an app needs to connect. How its container runs is in its [stub](../glossary.md#stub), in [stubs/addons](../../../stubs/addons). The ports, versions and credentials of each type are in the [manual's catalog](../manual/add-ons.md#the-catalog).

| Type | Image | Data |
|---|---|---|
| MySQL | `mysql` | `/var/lib/mysql` |
| MariaDB | `mariadb` | `/var/lib/mysql` |
| PostgreSQL | `postgres` (Alpine) | `/var/lib/postgresql/data` |
| Redis | `redis` (Alpine) | `/data` |
| RustFS | `rustfs/rustfs` | `/data` |
| Mailpit | `axllent/mailpit` | `/data` |

Particulars:

- **Redis** starts with `--appendonly yes` (it saves the data to disk) and `--requirepass` with its password.
- **RustFS** replaces MinIO, whose images can no longer be downloaded. It treats each folder in `/data` as a bucket, so its `entrypoint` creates the one for the configured bucket and then runs the image's. Its console only answers under `/rustfs/console/` (`AddonType::webPath()`).
- **Mailpit** stores emails in `/data/mailpit.db`. It has no authentication (see the [security model](../manual/security.md#mailpit-has-no-authentication)).

### Versions

Each type offers exact versions, one per series, in `config('dockyard.addon_versions')` (the patch version, not the series), so the image doesn't change on its own. The first is the default. Raising a version in the configuration doesn't move existing add-ons: the new one appears in the list to choose it.

Changing an add-on's version changes its image and applies on restart, keeping the volume. Each type's notice comes from `AddonType::versionHint()`. The list of versions and what switching from one to another means are in the [manual](../manual/add-ons.md#change-the-name-version-or-ports).

## An instance

Each created add-on is a row of the `addons` table of the [registry database](../glossary.md#base-del-registro), with its [`Addon`](../../../app/Models/Addon.php) model, and has two names:

- **The key** (`key`), fixed from creation. It names everything that belongs to it: the [Compose project](../glossary.md#proyecto-de-compose) `dockyard-addon-<key>`, the data volume `dockyard-addon-<key>-data`, its folder in `~/.dockyard/addons/` and its [operation key](../glossary.md#clave-de-operacion) (`addon:<key>`). The model isn't saved with a key that isn't a valid slug or that is reserved.
- **The name**, which can be changed. It is its [network alias](../glossary.md#alias-de-red) on the [shared network](../glossary.md#red-compartida) and its console's domain (`<name>.localhost`).

### Create

[`AddonLifecycle::create()`](../../../app/Dockyard/Addons/AddonLifecycle.php) (in the app, “Add add-on”; in the terminal, `dockyard addon create <type>`). [`AddonAllocator`](../../../app/Dockyard/Addons/AddonAllocator.php) chooses the name, the key and the free ports, and [`AddonRules`](../../../app/Dockyard/Addons/AddonRules.php) checks what the user gives:

1. **The name** is the one given or, if not, one based on the type. It is cleaned like a [slug](../glossary.md#slug) and compared with the reserved names, the add-ons and the projects: both are names on the same network (see [projects.md](projects.md#the-slug)). The rules are in the [manual](../manual/add-ons.md#create-an-add-on).
2. **The key** starts from the name, but it can't match another add-on or a volume or containers left by a deleted one. If it matches, `<name>-1`, `<name>-2`… is used. That way a new database never starts on top of old data with credentials it didn't create.
3. **The host ports**, one per container port: the one requested, if it is free, or the first free one from the container port up to 65535. To know whether nothing listens on it on the Mac, it is tried on `127.0.0.1` and on `[::1]`. Which ports are accepted is in the [manual](../manual/add-ons.md#create-an-add-on).
4. **Missing credentials** take default values (see the [manual](../manual/add-ons.md#credentials)).
5. It is saved in the database and its compose file is written. The database doesn't repeat key or name: if another process took the same name since the check, creation fails and asks to repeat it. From the terminal it doesn't start unless with `--start`; in the app, the “Start when added” checkbox comes checked.

For step 2 Docker has to be asked. If it doesn't respond, creation fails and asks to start it: it can't take a key as free without knowing which volumes there are, and with Docker down the add-on couldn't start either.

In the app, creation is a background [operation](operations.md#keys): the dialog first checks, inside the request, what doesn't need Docker (`Dockyard::assertCanCreateAddon()`: the name, the version and the port) and shows its error there; then it launches `dockyard:addon create`. Since the key isn't known until Docker answers, the operation goes by the name (`addon:<name>`), and while the add-on doesn't exist the page shows a provisional card (see [operations.md](operations.md#what-does-not-exist-yet)).

### Credential rules

`AddonRules` validates each field. What each one accepts is in the [manual](../manual/add-ons.md#credentials). Passwords don't accept `$` because Compose interprets it, nor spaces, quotes or backslashes because they break URLs and the shell. RustFS keys have a minimum length because, with fewer characters, RustFS doesn't start.

## Its compose file

[`AddonCompose::write()`](../../../app/Dockyard/Addons/AddonCompose.php) generates `~/.dockyard/addons/<key>/compose.yml` from the stub of its type every time the add-on is created, edited, started or synced. It is always overwritten: it is edited from the app, not by hand; what can be edited is the stub (see [The published stubs](persistence.md#the-published-stubs)). It has a single [service](../glossary.md#servicio):

- the image of the chosen version and `restart: "no"`, so nothing comes back after the [teardown](../glossary.md#teardown);
- the type's `entrypoint`, command and environment variables;
- the ports published **only on `127.0.0.1`**;
- the named data volume (`dockyard-addon-<key>-data`) in the type's data folder;
- the shared network with the add-on's name as alias.

The stub can do without `{{ image }}`, to use another image; the other placeholders are required, because without one of them the add-on would not be what the app says. With a stub that can't be used, no add-on of that type is created, edited, restarted or reset, and nothing is changed or stopped; `sync` skips its add-ons with a warning. Stopping and removing them doesn't use the stub.

The database and the compose file carry the credentials in plain text (Compose needs them that way, and encrypting them only in the database wouldn't protect anything), so both have `0600` permissions. What that means is in the [security model](../manual/security.md#add-on-credentials-are-visible).

## Connecting

[`AddonConnection`](../../../app/Dockyard/Addons/AddonConnection.php) gives the two ways of reaching the add-on that the panel's “Connection” section shows: `connection()` from other containers and `connectionFromMac()` from the Mac. Each one is a `ConnectionDetails` with the host, the port, the connection URL and the `.env` variables, which `dotenv()` gives already as lines of the file. `dockyard addon show` prints the same `ConnectionDetails` and those of the administrator and of each database. What the user sees (hosts, ports, the `.env` block and the clients that open each type) is in the manual: [Connect a project](../manual/add-ons.md#connect-a-project) and [Open in a database client](../manual/add-ons.md#open-in-a-database-client).

Any container connected to the `dockyard` network reaches it with `<name>:<port>`, whether it is registered in Dockyard or not. Of a registered project, the [override](../glossary.md#override) only connects the web service and the services with `dockyard.host` or `dockyard.vite` to that network (see [compose.md](compose.md#the-dockyard-override)); another service that needs the add-on (a queue, a *worker*) has to add it in the [custom override](../glossary.md#override-personalizado), along with `default` if it didn't declare networks, so it doesn't leave the project's network.

The variables of the `.env` block come from `AddonType::dotenv()`, with Laravel's names; the app highlights it locally, like all code. Which fields each type shows and which are hidden until asked for is decided by `AddonType::connectionFields()`, `AddonType::url()` and `AddonType::isSecret()`.

The [database client](../glossary.md#cliente-de-base-de-datos) button builds the connection URL from the Mac with the credentials (`AddonConnection::clientUrl()`) and `Dockyard::openInDatabaseClient()` opens it with `open -a <client>`; it returns `false` if the client isn't installed, and the app then offers its download page. Which types each client opens is said by `DatabaseClient::scheme()`: without a scheme for a type, there is no button.

### As the administrator and into each database

`connection()`, `connectionFromMac()`, `clientUrl()` and `Dockyard::openInDatabaseClient()` accept a [`DatabaseLogin`](../../../app/Dockyard/Addons/DatabaseLogin.php) (database, user and password) to get in as a user other than the add-on's. It comes from `AddonType::administrator()` (`root` in MySQL and MariaDB; in PostgreSQL, the add-on's user, which is a superuser) and `AddonDatabase::login()`. The panel's “Databases” section uses them for the connection of each database and to open the client (see [interface.md](interface.md)).

## The databases of an add-on

[`AddonDatabases`](../../../app/Dockyard/Addons/AddonDatabases.php) creates and removes databases inside an add-on, and [`DatabaseServer`](../../../app/Dockyard/Addons/DatabaseServer.php) runs each engine's SQL as the administrator, with the client of the image itself (`docker compose exec`). The add-on has to be running. The app asks for it as an [operation](operations.md) of the add-on (`OperationRequest::databaseCommand()`), which runs `dockyard db`: without standard input, the password of a new user is always generated. What the user sees is in the [manual](../manual/add-ons.md#several-databases).

| Step | MySQL and MariaDB | PostgreSQL |
|---|---|---|
| User, if it is new | `CREATE USER 'u'@'%' IDENTIFIED BY …` | `CREATE ROLE "u" LOGIN PASSWORD …` |
| Database | ``CREATE DATABASE `b` `` | `CREATE DATABASE "b" OWNER "u"` |
| Rights | ``GRANT ALL PRIVILEGES ON `b`.* TO 'u'@'%'`` | `REVOKE ALL ON DATABASE "b" FROM PUBLIC` |
| Remove | `DROP DATABASE`, and `DROP USER` or `REVOKE` | `DROP DATABASE … WITH (FORCE)` and `DROP ROLE` |

- **The names** go through `AddonRules` before anything runs and, even so, are written inside their engine's quotes. The `GRANT` escapes `_`, which MySQL and MariaDB read as a wildcard: without that, the rights on `my_shop` would also reach `my1shop`.
- **The passwords** go through standard input: the administrator's on the first line, which the container's shell hands to the client in an environment variable, and the user's inside the SQL. They are never an argument. Of an error only the line with the reason is kept, with the passwords covered, because MariaDB's client repeats the whole statement. PostgreSQL would write it to the container's log when it fails, so the session turns that off before creating the user.
- **It connects to `127.0.0.1`**, not to the socket: while the image prepares the data, the temporary server only listens on the socket, and a database created there could be lost. If it isn't listening yet, the error asks to try again.
- **If a step fails**, what that call created is undone, in reverse order, or the error says what remained. The row is saved last. A client that doesn't answer in 60 seconds counts as failed, and the error warns that it may have been done.
- **Removing can be repeated.** Everything is deleted with `IF EXISTS` and the row goes last, so a removal left halfway is finished by asking for it again. MySQL and MariaDB keep the rights on a deleted database, which is why they are taken back.

The `addon_databases` table keeps what Dockyard created. The initial database is not in it: `AddonDatabases::all()` adds it from the credentials. When the user is the add-on's, the row keeps no password and follows the add-on's. Resetting the data deletes the rows as soon as the volume is gone, even if it doesn't start again afterwards; deleting the add-on deletes them with it, also when its volume is kept; renaming it doesn't touch them.

Credentials changed after the data was created stop working inside. MySQL and MariaDB then reject the administrator, and the error says so. PostgreSQL accepts any password from `127.0.0.1`, so it only shows if the user changed.

## Web consoles

RustFS (console) and Mailpit (web) have a web interface, and the router serves it at `<name>.localhost`. Their [site](../glossary.md#sitio) is `~/.dockyard/router/sites/_addon.<key>.caddy` (`CaddyConfig::writeProxy()`): a `reverse_proxy` to `<name>:<web port>` that always answers over HTTP and, if the [local CA](../glossary.md#ca-local) exists, also over HTTPS with [on-demand certificates](../glossary.md#certificado-on-demand) (see [https.md](https.md#the-pieces)). If the site changes, [Caddy](../glossary.md#caddy) is reloaded.

`AddonConnection::webUrl()` gives the address the app opens: `https` if there is a CA, with the router's port if it isn't the standard one, and the console's path (`/rustfs/console/` in RustFS).

## Lifecycle

| Action | What it does |
|---|---|
| Start | Rewrites the compose file, creates the `dockyard` network if it is missing and runs `docker compose up -d --remove-orphans`. It doesn't need the router, except for the console. |
| Stop | `Docker::composeDown()`: `docker compose down --remove-orphans`, first deleting its container with its anonymous volumes (see [compose.md](compose.md#generated-compose)). |
| Restart | Stop and start. |
| Edit | Changes the name, the version, the ports or the credentials and rewrites the compose file. If it was running, the app restarts it (“Applying changes”). |
| Reset data | `down --volumes` and starts again with an empty volume. |
| Delete | `down`, deletes its site, its registry entry, its compose file and the state and log of its [operation](operations.md#the-state), and reloads Caddy if it had a console. The data volume is kept (`removeAddon()`) except with `--purge` (“Delete the data too” in the app), which uses `purgeAddon()`. If Docker can't stop it, it fails and the add-on stays as it was; with Docker off it is deleted anyway. |

Editing the credentials only rewrites the compose file: the image applies them when creating the data, so in a database with data they don't change inside (see the [manual](../manual/add-ons.md#credentials)).

In the app, starting, stopping, restarting, resetting data and deleting are background [operations](../glossary.md#operacion), with the key `addon:<key>`; they can be cancelled (see [operations.md](operations.md#cancelling)). Teardown also stops the add-ons (see [lifecycle.md](lifecycle.md#teardown)). `Dockyard::sync()` rewrites the compose file and the site of all of them (`AddonCompose::sync()`) and deletes the sites that no longer have an add-on.

In the CLI, whatever deletes data asks first (see the [manual](../manual/cli.md#anything-that-deletes-asks-first)).

**The data of a deleted add-on.** Without `--purge`, its volume stays in Docker, on purpose: the data can be recovered by creating an identical one. Those volumes are [leftover volumes](../glossary.md#volumen-sin-dueno): [`LeftoverVolumes`](../../../app/Dockyard/Docker/LeftoverVolumes.php) recognizes them by their Compose project label (`dockyard-addon-<key>`) when that key is no longer registered, and Settings (“Leftover volumes”) and `dockyard volumes` list them and delete them, like the `volumes` operation. They never list a volume they don't recognize.

## Where the code changes

[`Addons`](../../../app/Dockyard/Addons/Addons.php) is the entry point and only delegates: `AddonLifecycle` creates, edits, starts, stops and deletes; `AddonCompose` writes the compose file and the site and runs `docker compose`; `AddonAllocator` chooses names, keys and free ports; `AddonRules` says which values are accepted; `AddonConnection`, how to connect, and `AddonDatabases` creates and removes the databases inside. The `dockyard-addon-*` names and the site's come only from the `Addon` model, which also has the queries (`findByKey()`, `findByName()`, `allByName()`): there is no separate registry class. The interface and the commands don't use `Addons`: they reach add-ons through `Dockyard` (`createAddon()`, `addonStatus()`…, in the [`ManagesAddons`](../../../app/Dockyard/Concerns/ManagesAddons.php) trait).

An add-on counts in the projects' port clashes ([compose.md](compose.md#host-ports)): what moves is the project's port, never the add-on's.

The terminal commands (`dockyard addon …`) are in the [command table](cli.md#the-commands).
