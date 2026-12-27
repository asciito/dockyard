# `dockyard` CLI

How the terminal's `dockyard` command works: what the installed script is, how it translates each subcommand into an artisan command and how it knows which [project](../glossary.md#proyecto) to act on from the current folder. It is for whoever touches [CliScript](../../../app/Dockyard/Cli/CliScript.php) or the commands in [app/Console/Commands](../../../app/Console/Commands), and for whoever does not understand why `dockyard` does not find a project.

What the person using the app sees and can change is in the manual: [the `dockyard` command](../manual/cli.md).

The user subcommands are in the [manual](../manual/cli.md#subcommands); here, [the internal commands](#the-commands) and how the script calls artisan.

## The commands

The artisan commands that the `dockyard` script does not run: only the app launches them. Those it does run, with their arguments and options, are in the [manual](../manual/cli.md#subcommands)'s table.

<!-- commands:start -->
| Command | What it does |
|---|---|
| `dockyard:supervise --tick=500` | Internal: NativePHP child process that synchronizes the windows and carries out quitting from the menu bar; at startup it launches the *watchdog* (`dockyard:watchdog`); `--tick` is the milliseconds between checks |
| `dockyard:install-cli --path= --print` | Installs the `dockyard` script (by default in `/usr/local/bin`) |
| `dockyard:runtime {action=status} --cpus= --memory= --disk= --mount= --mode=` | Internal: no subcommand in the `dockyard` script; the app launches it as the `runtime` operation. `status` (no action) gives the container runtime's mode, the shared folders and, in managed mode, the state and resources of the Dockyard machine; `create` creates it (with the resources proposed for the computer if none are given), starts it and switches to using it; `start`, `stop` (first stops projects, add-ons and router), `restart`, `recover` (starts it after a drop and starts again what was running), `configure` (restarts it with other resources and shared folders, `--mount` per folder, without any it keeps the ones it shares; if it does not boot, goes back to the previous ones), `use --mode=` (switches mode, first stopping what runs on the Docker being left) and `delete` (with its containers, images and volumes; goes back to the user's Docker) |
| `dockyard:watchdog {pid} --tick=1000` | Internal: the *watchdog* that `dockyard:supervise` launches as a separate process. It watches the app's process (not its port, which an open native dialog leaves unanswered) and, when it ends without going through quitting from the menu bar (⌘Q, a crash), does the teardown; `--tick` is the milliseconds between checks |
| `dockyard:launch` | Internal: no subcommand in the `dockyard` script; the app launches it as the `launch` operation when it opens. Waits for a running teardown, wakes Docker and waits for it (`dockyard.launch.docker_timeout`), starts the router if it starts on open and launches the marked add-ons and then the marked projects, each as its own operation; fails if Docker does not answer or if something marked did not start |
| `dockyard:setup --mode= --cpus= --memory= --disk= --tunnel= --upgrade` | Internal: no subcommand in the `dockyard` script; the first-run assistant launches it as the `setup` operation. Installs with Homebrew what the computer lacks for the given mode (`external` or `managed`): Homebrew if missing, the fixed list of formulas and, in managed mode, at the end creates the machine with the given resources (the proposed ones for those missing) or starts it if it is stopped. With `--tunnel=cloudflare` or `--tunnel=ngrok` it also installs, last, that tunnel for sharing projects. It can be repeated: it only does what is still missing. With `--upgrade`, instead of installing, it updates only the formulas Dockyard installed; if Colima is among them and the Dockyard machine is running, it stops it first, with what runs on it, and starts it again afterwards |
| `dockyard:probe {slugs?*}` | Internal: the supervisor launches it as a child process to check at once whether the sites of the running projects answer, without waiting for them itself (see [lifecycle.md](lifecycle.md#the-sites)); it prints the result of each site as JSON, by slug |
| `dockyard:resume {slug?}` | Internal: no subcommand in the `dockyard` script; `launch` and the machine's recovery launch it as the `project:<slug>` operation. Starts the project like `dockyard:up`, without the services the user stopped by hand (see [projects.md](projects.md#stopping-a-single-service)) |
<!-- commands:end -->

The first column of both tables is generated from the signatures with `php artisan docs:commands` (see [below](#inside-the-commands)) and is not edited by hand; “What it does” is, and a new command shows up with its English description until its own is written. A test fails if any table does not match the signatures.

With `{slug?}` or `{slug?*}` omitted, the project is resolved from the current directory (`--cwd`, which the CLI passes automatically). The table omits two internal options: `--cwd=` and `--operation=<key>`, with which a command launched in the background reports its outcome.

## The script

`dockyard` is an `sh` script generated by `CliScript::render()`. It is not a separate program: each subcommand ends in a `php artisan dockyard:…` of the app itself, with its PHP and its `artisan`. That is why the CLI works with the app open or closed and sees the same state: both read and write the [Dockyard home](../glossary.md#home-de-dockyard) (see [persistence.md](persistence.md)).

The script carries these values, fixed when it is installed:

| Variable | Value | Why |
|---|---|---|
| `PHP_BIN` | The app's `PHP_BINARY` | The packaged app ships its own PHP, which is not in the `PATH`. |
| `ARTISAN` | `base_path('artisan')` | The app's `artisan`, inside the bundle. |
| `DOCKYARD_HOME` | The home the app uses, unless the terminal already has one defined and not empty | So that the CLI sees the same state even if the app uses a home other than the default one. The terminal's wins so that the CLI can be pointed at another home without reinstalling it, as when testing with a temporary one. |
| `LARAVEL_STORAGE_PATH` | The app's `storage_path()` | In the packaged app, NativePHP gives its processes a data folder (`~/Library/Application Support/Dockyard`), but not the CLI. Without it the CLI would write its log inside the bundle. |
| `DB_CONNECTION` and `DB_DATABASE` | `sqlite` and the file of the app's default connection | The app's Laravel database (cache and sessions, not the registry): the CLI shares the cache with it, where the app keeps the system language. |

These last three are always set, even if the terminal has others: a `DB_DATABASE` exported for another project must not reach Dockyard. For the same reason, before calling `artisan` the script unsets `APP_ENV`, `APP_DEBUG`, `CACHE_STORE`, `APP_NAME`, `CACHE_PREFIX`, `DB_CACHE_CONNECTION`, `DB_CACHE_TABLE`, `APP_LOCALE`, `LOG_CHANNEL` and `LOG_LEVEL`, so they take the same value as in the app and not that of a terminal set up for another project: the one in the app's `.env` or, if it has none, the default in `config/`. In the repository, the `.env` sets `APP_ENV` and `APP_DEBUG`; in the packaged app it does not, so they stay `production` and `false`, the same values NativePHP gives the app. An `APP_ENV`, the `.env` that is loaded; `APP_NAME`, `CACHE_PREFIX` or the `DB_CACHE_*`, the cache the CLI shares with the app (the CLI would not see what the app stores); `APP_LOCALE`, the fallback language, and the `LOG_*`, where and how much is logged. All go between escaped single quotes: a path with spaces or quotes does not break the script. If the app moves, the paths stop being valid and the CLI must be reinstalled from Settings: before any subcommand, the script checks that its PHP and its `artisan` are still there and, if not, exits with 1 and says so (“The Dockyard app this command was installed from is no longer there…”).

`run()` uses `exec`: the PHP process replaces the script's, so the exit code of `dockyard` is the command's.

Since each subcommand boots the app's Laravel, each one goes through [`DockyardCommand`](../../../app/Console/Commands/DockyardCommand.php), which brings the [registry database](../glossary.md#base-del-registro) up to date before running it. The CLI can be the first thing to use Dockyard on the computer, or run after an update without opening the app, and in both cases it creates or updates the tables itself. If it cannot, the subcommand fails with the reason. The details, in [persistence.md](persistence.md#the-schema-and-the-migrations).

### Installing it

The “dockyard command” row in Settings and `dockyard:install-cli` call `Host::installCli()` with the script and the path `config('dockyard.cli_path')`, or `DOCKYARD_CLI_PATH`. It does not go in `/usr/bin` because SIP protects it on macOS. Where it ends up and when it asks for a password is in the [manual](../manual/cli.md#installing-the-command).

- If the folder and the file can be written, it writes it directly with `0755` permissions.
- If not, it uses `osascript … with administrator privileges`, which shows the macOS password dialog. The content travels inside the privileged command itself (in base64) and root writes it to a temporary file next to the destination before moving it: there is no intermediate file another process of the user could change while the dialog is open (see the [security model](../manual/security.md)).

`dockyard:install-cli --print` shows the script without installing it.

### Knowing whether it is up to date

The “dockyard command” check (the one in the assistant, Settings and `dockyard doctor`) generates the script of the app running it and compares it with the installed one (`Host::isCliInstalled()`). If they do not match, [`InstalledCli`](../../../app/Dockyard/Cli/InstalledCli.php) reads the installed one's `PHP_BIN` and `ARTISAN` to say why, and the row offers “Reinstall…” (`CheckFix::ReinstallCli`):

| What is installed | What it says |
|---|---|
| It is not a Dockyard script (it lacks those variables) | That there is something else at that path and that reinstalling replaces it |
| Its PHP or its `artisan` no longer exist | That it points to a Dockyard that is no longer where it was (the `.app` that contained it): it was moved or deleted, and the command fails |
| Its `artisan` is that of another copy of Dockyard | Which copy it runs (its `.app`, or the `artisan` folder outside a bundle, in development) |
| Its `artisan` is this app's | That it is from another version: the app was updated and the template changed |

It is a warning, not a failure: Dockyard works without the CLI, so `dockyard doctor` still exits with 0. When the app moves, `doctor` does not even get to run from the installed command; the script itself warns about it.

## Subcommands

Each subcommand of the script and the artisan command it runs. Their aliases are in the [manual](../manual/cli.md#aliases) and the project each one acts on, in [Which project it acts on](../manual/cli.md#which-project-it-acts-on).

| Subcommand | Runs |
|---|---|
| `link` | `dockyard:link --cwd="$PWD" …` |
| `check` | `dockyard:check "$PWD" …` |
| `unlink`, `rename`, `update`, `service`, `up`, `down`, `restart`, `secure`, `apply`, `cancel`, `autostart`, `snapshot` | `dockyard:<subcommand> --cwd="$PWD" …` |
| `unsecure` | `dockyard:secure --cwd="$PWD" --off …` |
| `exec`, `artisan` | `dockyard:exec` or `dockyard:artisan --cwd="$PWD" --service= --user= [--interactive] [--tty] [--detach] [--container-env=…] [--workdir=] -- …` |
| `shell [service]` | `dockyard:exec --cwd="$PWD" --service=<service>` |
| `compose`, `ps`, `logs` | `dockyard:compose --cwd="$PWD" -- …` (`ps` and `logs` add their subcommand) |
| `composer`, `node`, `npm`, `npx`, `tool [tool]` | `dockyard:tool --cwd="$PWD" -- [tool] …` |
| `list`, `router`, `teardown`, `addon`, `db`, `volumes`, `ca`, `config`, `doctor` | `dockyard:<subcommand> …` |
| `trust`, `untrust` | `dockyard:ca trust …` or `dockyard:ca untrust …` |
| `help` or nothing | The script's help |

An unknown subcommand exits with an error and points to `dockyard help`. `dockyard:install-cli`, `dockyard:supervise`, `dockyard:watchdog`, `dockyard:probe`, `dockyard:runtime`, `dockyard:launch` and `dockyard:setup` have no subcommand in the script. That is why they are in the [table on this page](#the-commands) and not in the manual's: `docs:commands` splits the `dockyard:*` according to whether the script runs them or not.

**The CLI does not manage the container runtime.** `dockyard:runtime`, which creates, starts, stops and deletes the [Dockyard machine](../glossary.md#maquina-administrada), is only launched by the app, as an operation (see [container-environment.md](container-environment.md#what-you-can-do-with-it)). No subcommand starts Docker: if it does not answer, `up` fails without launching anything and, in [managed mode](../glossary.md#modos-del-entorno), the error says that the machine is stopped and that it is started by opening Dockyard. With the app closed and the machine running, the CLI works the same.

**`autostart` only writes the registry.** It marks a project, or an add-on with `--addon=`, so that the app starts it when it opens; `--off` unmarks it. It starts nothing and does not take an operation's lock (see [lifecycle.md](lifecycle.md#automatic-startup)).

**`exec` and `artisan` read their options before the command:** `-s`/`--service` and `-u`/`--user`, and those of `docker exec`: `-i`/`--interactive`, `-t`/`--tty` (also together, `-it` or `-ti`), `-d`/`--detach`, `-e`/`--env` and `-w`/`--workdir`; those with a value, separate or with `=`. The script stops looking for options at the first argument that is not one, or after `--`, so `dockyard exec ls -la` passes `-la` to `ls` and not to the script. `-e` becomes `--container-env=`, because `--env` is a global artisan option (Laravel's environment). `artisan` has no `-d`, `-e` or `-w`: artisan rejects them as unknown options.

**`link` and the compose file** (same as the app): a folder without a compose file is registered with a [generated](../glossary.md#compose-generado) one, without asking. A folder with its own compose file that is not registered warns and asks with Laravel Prompts' `confirm` before registering it; without a terminal (with `--no-interaction` or with its input piped, as in a script) it registers it without asking. `DockyardCommand::hasTerminal()` decides it, and the commands that ask before deleting data use it too: without a terminal, they fail unless given `--force`. A folder already registered does not ask and keeps the compose file Dockyard generated for it.

**An unregistered folder.** Which subcommands offer to register it, and when, is in the [manual](../manual/cli.md#which-project-it-acts-on). `DockyardCommand::offersToLink()` decides it. The question is a `confirm` that doubles as the confirmation of the compose file, and the subcommand continues with the project already registered. It only looks at the current folder, not the ones above, and it is not done in a command launched by the app. The subcommands that stop or remove something do not offer it: it makes no sense with something that is not registered.

**`link --all [folder]`** registers at once the subfolders with their own compose file, like “Import folder” in the app ([patterns.md](../design/patterns.md#importing-a-folder)). It lists those that cannot be registered with the reason (already registered, name in use or invalid compose file) and, in a terminal, lets you choose with Laravel Prompts' `multiselect`, with all of them checked; choosing them is the confirmation of their compose file. Without a terminal it registers them all. Each one takes its lock and is registered as with `link`; if any fails, it continues with the rest and ends with an error naming them. It does not accept `--name`, `--service`, `--port` or `--force`, which are for a single project.

**`dockyard:setup` belongs to the app.** The [first-run assistant](../glossary.md#asistente) and Settings launch it as the `setup` operation to install with Homebrew what is missing, and with `--upgrade` to update the formulas Dockyard installed (see [security.md](../manual/security.md#supply-chain)). `dockyard setup` is an unknown subcommand.

**`doctor` only reads**. It shows the mode, the machine's state in managed mode and the same [environment checks](../glossary.md#comprobacion-de-entorno) as the first-run assistant and Settings, each with its explanation. It exits with code 1 if any check is left failed (`Check::blocks()`, that is, `CheckStatus::Failed`), and points to opening Dockyard to repair it; warnings do not change the code. `--json` gives the same in JSON. Then it lists the [stubs](persistence.md#the-published-stubs) the user edited, only when there are any; they are not a check, so the assistant and Settings don't show them. It does the same with the services that run Node as `root` in their project's folder and that the [override](compose.md#the-dockyard-override) leaves like that, because the compose file is the user's or they changed the command (`Dockyard::projectsWithNodeAsRoot()`, `node_as_root` in JSON): while they run, `dockyard npm` and `dockyard composer` can lack permission. It reads the compose files again without keeping the reading and, if the registry database can't be read, it lists none. It does not install, start or write anything.

**`config` is Preferences from the terminal.** Which settings it shows and which values it accepts is in the [manual](../manual/settings.md#from-the-terminal). `set` changes them with the same rules as the app (`Settings::update()`). Changing a port or exposing the router publishes the sites again as in the app: `router up` if the router is running, `router sync` if not. The window reflects it at once: Preferences is filled in again with the supervisor's notice, unless the user is editing the form.

**`ca` and `trust`.** `dockyard ca` creates the local CA and asks to trust it; `trust` and `untrust` change only the trust; `rotate` and `remove` replace it or delete it with all its certificates, and ask first (see [https.md](https.md#renewing-or-deleting-the-ca)).

**`addon show <name>`** prints the same `ConnectionDetails` as the add-on's panel and, in a database, the administrator and the databases created inside (see [add-ons.md](add-ons.md#connecting)). It is the only subcommand that prints the add-ons' passwords. What it shows is in the [manual](../manual/add-ons.md#from-the-terminal).

**`db`** lists, creates and removes the databases of an add-on (see [add-ons.md](add-ons.md#the-databases-of-an-add-on)). A password of your own is not given as an option, because it would stay in the process list and in the shell's history: `--password` asks for it in the terminal, and launched by the app, without a terminal, it fails.

**`volumes`** lists and deletes the [leftover volumes](../glossary.md#volumen-sin-dueno) (see the [manual](../manual/data-and-backup.md#leftover-volumes)). It only deletes volumes from that list: never one Dockyard does not recognize as its own (see [add-ons.md](add-ons.md#lifecycle) and [compose.md](compose.md)).

**`check` reviews the same as `link`.** It uses the same preview as adding in the app (`Dockyard::preview()`): it fails if the folder does not exist, if the compose file cannot be routed (with the same `dockyard link` suggestion as the rest of the commands when there is no compose file) and, with a valid compose file, with the `link` message if the name is reserved, used by another folder or an add-on, or would change the domain of an already registered folder. **`list` and `addon list` show `unknown`** when Docker does not answer, instead of `stopped`.

**What deletes data asks first.** Which subcommands ask and how to skip the question is in the [manual](../manual/cli.md#anything-that-deletes-asks-first). The question is a Laravel Prompts `confirm`. Without an interactive terminal and without `--force` they fail without doing anything: there is nobody to ask. Launched by the app (`--operation`) they do not ask, because the app already confirmed it in its dialog (`ConfirmsDestructiveActions`).

**With the app at the same time.** Every subcommand that changes a project or an add-on (`link`, `rename`, `update`, `service` except `list`, `unlink`, `up`, `down`, `restart`, `secure`, `unsecure`, `apply`, and `addon` and `db` except `list`) takes the same lock as the app's operations on the same thing: if the app is working on it, the subcommand ends with an error and does nothing. What the user sees is in the [manual](../manual/cli.md#with-the-app-open); the lock, in [operations.md](operations.md#from-the-cli).

**Colors.** The help, the script's own errors and the states of `list`, `addon list` and `router status` come out in color in a terminal, like the rest of artisan's output: in the help, as in artisan's, the titles and groups in yellow and the subcommands in green; a script error (an unknown subcommand, `-s` without a value) with the same red `ERROR` label as the commands, on standard error; the states with the colors of the [status map](../design/foundations.md#status-map) (`running` green, `partial` yellow, `stopped` and `unknown` gray; in `router status`, Docker's states: `running` green, `restarting` and `paused` yellow, `dead` red and the rest gray). The script decides with `colors()`: only if the output is a terminal, `NO_COLOR` is not defined and `TERM` is not `dumb`, or always with `FORCE_COLOR`. Artisan decides its own on its own, with the same variables. What the user sees is in the [manual](../manual/cli.md#output-and---json).

**Slow steps are shown in an area that redraws itself.** What Docker, Caddy or Playwright write while they work (`up`, `down`, `restart`, `service start`, `stop` and `restart`, `secure`, `apply`, `snapshot`, `router up` and `down`, `ca`, `teardown`, `volumes remove`, `addon` except `list`, `show` and `create` without `--start`, and `tool` while it pulls or builds the image) does not pile up in the terminal (see the [manual](../manual/cli.md#output-and---json)). The area shows the last five lines, trimmed to the terminal's width, and when it finishes it collapses to one line that stays, after which the command states its outcome. Every command that succeeds says what it did, even if there is nothing to show. `router sync` also says what it covered: how many projects and add-ons, in which language it wrote the error pages and what Caddy did (reloaded, there were no changes, the router is off and will load it on start, or rejected the configuration and keeps the previous one). If the step fails, everything it wrote before the error is printed, so as not to lose the reason. The area is a Symfony Console section ([`LiveTail`](../../../app/Console/LiveTail.php)) and `DockyardCommand::streaming()` opens it, which every slow call goes through. Only in a terminal: through a pipe, with `NO_COLOR`, with `-v` or launched by the app (`--operation`, whose output is the operation's log) each line is written as it arrives.

**The help has the shape of `php artisan list`** (how to ask for it, in the [manual](../manual/cli.md#subcommands)). `dockyard help` shows the usage, the `-h, --help` option and the subcommands in six groups (projects, containers, tools, router and add-ons, certificates and settings, and this Mac), one per line, with their aliases in brackets and their description. That list is written by hand in `CliScript`: it groups subcommands and aliases that are not commands (`unsecure`, `shell`, `ps`), and changing it makes Settings see the installed CLI as out of date. The arguments and options of each subcommand do not go in it but in `dockyard help <subcommand>` and `dockyard <subcommand> --help`, which show the artisan help of the command behind it (`dockyard help logs` is that of `dockyard:compose`): it comes from the signature, so it never falls behind, and it names the artisan command (`dockyard:unlink`) and also the internal options, which their description marks as `Internal`.

## How the project is resolved

Which project each subcommand takes, seen from the terminal, is in the [manual](../manual/cli.md#which-project-it-acts-on). Here, how it is decided.

```mermaid
flowchart TD
    A[dockyard subcommand] --> B{Which subcommand?}
    B -- "link, check" --> P["Uses the given folder or $PWD<br>as the one being registered or reviewed"]
    B -- "list, router, teardown, addon, db" --> N[Needs no project]
    B -- "composer, node, npm, npx, tool" --> T["The current folder; inside a registered<br>project, it mounts its root"]
    B -- "up, down, secure, unlink…" --> S{Was a slug given?}
    S -- Yes --> F{Is it registered?}
    F -- Yes --> OK[That project]
    F -- No --> E1["Error: Project [slug]<br>is not registered"]
    S -- No --> C
    B -- "exec, artisan, shell,<br>compose, ps, logs" --> C{"Is $PWD the folder of a registered<br>project, or inside it?"}
    C -- Yes --> D[The deepest project<br>that contains it]
    C -- No --> E2["Error: no project<br>for this folder:<br>run dockyard link"]
```

- **With a slug**, `ProjectLocator::resolve()` looks up that project and fails if it is not registered.
- **Without a slug**, `ProjectLocator::containing()` looks for the registered project whose folder is the current one or one of its parent folders. If there are nested projects, the deepest wins. Paths are compared normalized: with symbolic links resolved and, on macOS, with the case they have on disk.
- **Never by name.** A folder that is merely named like a project does not count, and `exec`, `artisan`, `shell`, `compose`, `ps` and `logs` do not even accept a slug: they only act inside a registered folder (`DockyardCommand::projectAtCwd()`). That way, a command that gets into a container cannot land on the wrong project because of a similar name.
- **The tools need no project.** `composer`, `node`, `npm`, `npx` and `tool` use `ProjectLocator::containing()` only to know what to mount and whether the project defines tools: the root of the project that contains the folder or, if there is none, the folder itself. They don't offer to register it.

The script always passes `$PWD` in `--cwd`, right after the command's name and before what the user typed: a `--` of theirs cannot turn it into an argument. Without `--cwd` (a `php artisan dockyard:up` by hand), the commands use the process's folder. The registry is explained in [projects.md](projects.md#finding-the-project-of-a-folder).

## Getting into the containers

`exec`, `artisan`, `shell`, `compose`, `ps` and `logs` are not [operations](../glossary.md#operacion): they run in the foreground, attached to the terminal.

### `exec` and `shell`

`Dockyard::exec()` (done by [`ProjectTerminal`](../../../app/Dockyard/Projects/ProjectTerminal.php), like `artisan` and `compose`):

1. **Picks the [service](../glossary.md#servicio):** the one from `--service`, otherwise the registered [upstream](../glossary.md#upstream), otherwise the one the compose file suggests. It fails if it does not exist in the compose file (and says which ones there are) or if its container is not running (and suggests `dockyard up`).
2. **Translates the folder.** From a subfolder of the project, it looks for the service's deepest [bind mount](../glossary.md#bind-mount) that contains it (`ComposeReport::bindMounts()`) and runs the command in the equivalent folder of the container (`--workdir`); a `-w` given wins over it. The compose file's relative paths are read from the project folder and `~` is expanded; named volumes do not count. If no mount contains it, the command runs in the container's default folder.
3. **Runs** `docker compose -p … -f … exec [terminal flags] [--env …] [--user] [--workdir] <service> <comando>`, with the same `-f` files as `up`, [override](../glossary.md#override) included (see [compose.md](compose.md#which-files-are-passed-to-compose)).

Without a command (`dockyard shell`, or a bare `dockyard exec`) it opens a shell: `bash --rcfile /etc/profile.d/dockyard.sh` if the container has `bash` and the profile is mounted (Laravel projects, see [compose.md](compose.md#the-dockyard-override)); if not, plain `bash`; and without `bash`, `sh` with `ENV` pointing to the profile. It is not a login shell: Debian's `/etc/profile` would reset the image's `PATH`.

### `artisan`

`Dockyard::artisan()` fails if the registered folder has no `artisan` file. If it has one, it runs `php artisan …` with `exec`, always in the project's root folder inside the container, even when called from a subfolder.

### `compose`, `ps` and `logs`

`Dockyard::composeCommand()` runs any `docker compose` subcommand (`ps` if none is given) on the project's [Compose project](../glossary.md#proyecto-de-compose), with its `-f` files and `--project-directory`. `ps` and `logs` are shortcuts.

### Tools

`composer`, `node`, `npm` and `npx` (and `tool <tool>`) call `Dockyard::tool()`, which hands it to [`ToolRunner`](../../../app/Dockyard/Tools/ToolRunner.php). It is not `docker compose exec`: it is a separate `docker run --rm`, which doesn't touch the project's containers or need them running, and works in any folder. It is not an operation either and takes no lock.

```
docker run --rm [-i] [-t] --user <uid>:<gid>
  --volume <root>:/app [--volume <project>_node_modules:/app/node_modules]
  --workdir /app/<subfolder>
  --volume ~/.dockyard/cache/<family>:/cache --env HOME=/cache --env COMPOSER_HOME=/cache/composer --env npm_config_cache=/cache/npm
  [--network <shared network>] [--network <project>_default]
  <image> <tool> <arguments>
```

- **Tools.** The [`Tool`](../../../app/Dockyard/Tools/Tool.php) enum: `composer` runs in the `php` family; `node`, `npm` and `npx`, in the `node` one.
- **Image.** `composer`, in the `-cli-alpine` variant (177 MB; Debian's, 821 MB) of the PHP images of `config('dockyard.tool_images.php')`, of the series `require.php` and the packages of `composer.lock` ask for (`ProjectDetector::phpVersion()`); the Node ones, in those of `config('dockyard.compose_images.node')`, of the series of `ProjectDetector::nodeVersion()` or, in a Laravel without one, the `laravel_node` one. Without a version, the first in the list. The choice is the same as the generated compose file's (`PinnedImages`, see [compose.md](compose.md)).
- **Root.** The one of the registered project that contains the folder, or the folder. `--workdir` keeps the subfolder.
- **User.** The user's `uid:gid` (`posix`), so what the tool writes is theirs; without the extension, the image's.
- **`node_modules`.** In a project with a [generated compose file](../glossary.md#compose-generado), `node_modules` lives in the `<Compose project>_node_modules` volume, with Linux binaries (see [compose.md](compose.md)). If that volume exists, the Node tools mount it over the folder's: what they install is what Vite sees, and no Linux binaries land in the Mac's folder.
- **Network.** The shared network, if it exists, to reach the add-ons by their alias; and the Compose project's `default` network, if the project runs and it exists, to reach its services. It never creates networks.
- **Cache.** One folder per family in the Dockyard home (`Paths::toolCache()`), created the first time. It goes in the home because the Dockyard machine always shares it, and not in a named volume because a new one belongs to `root` and the tool doesn't run as `root`.
- **Terminal.** The tools have no options of their own: `-i`, `-e` or `--version` are the tool's. The mode is always the detected one (`Attached` or `Piped`), with the flags of `TerminalMode::runFlags()`.
- **Failures.** If the folder doesn't exist or Docker doesn't answer (`Docker::ensureAvailable()`), it fails without launching anything. An unknown tool fails with the list of those there are.
- **The image, first.** If the image isn't in Docker (`Docker::imageExists()`), it is pulled first with `docker pull`, as a step of its own shown in the redrawn region, like `up`. That way the pull's progress doesn't mix with the tool's output.
- **What runs.** Right before launching it, `dockyard tool` writes one line with the command and where it runs (the image, or the service and the project): `TOOL  composer install  (serversideup/php:8.4.28-cli-alpine)`. It goes to the error output and only in a terminal, so in a pipe or a script only the tool's output comes out.

**Project tools.** Inside a registered project, [`ProjectTools`](../../../app/Dockyard/Tools/ProjectTools.php) asks Compose for the services with the `tools` profile (`docker compose --profile tools config --format json`, with the same `-f` files as `up`, [project override](../glossary.md#override-del-proyecto) and custom one included). If the name is one of them, it wins over the catalog's and runs with:

```
docker compose -p … -f … --progress quiet --profile tools run --rm [terminal flags] [--user <uid>:<gid>] <service> <arguments>
```

- **User.** The service's `user:` if it has one; otherwise the Mac's.
- **Terminal flags.** The same as `exec` (`TerminalMode::composeFlags()`): `compose run` takes `-T` and `--interactive=false` like `compose exec`.
- **No detection.** The image, the mounts and the working folder are the service's.
- **The image, first.** If it isn't in Docker (the service's or, if it builds one, `<Compose project>-<service>`), `compose build` or `compose pull` prepares it first, in the region redrawn like `up`. With the image ready, `run` carries `--progress quiet`: Compose's "Container … Created" adds nothing.
- **The line before** shows what `compose run` decides: the service's `entrypoint` followed by the arguments or, without arguments, by its `command`. If the service defines neither, it shows the image's `CMD` (`Docker::imageCommand()`), such as `wp shell` in `wordpress:cli`. The image's own `entrypoint` isn't shown: it is usually a wrapper script (`docker-entrypoint.sh`) that doesn't say what runs.
- **If Compose can't read the files**, `dockyard tool` warns (`Warnings`, on the error output so it doesn't mix with the tool's) and goes on with the catalog.
- **`dockyard tool` without a name** lists the project's, then the catalog's the project doesn't redefine.
- Outside a project Compose isn't asked: there is only the catalog.

### With a terminal and without one

[`TerminalMode`](../../../app/Dockyard/Support/TerminalMode.php) says whether the command reads standard input and whether it has a [terminal](../glossary.md#tty) (pseudo-TTY), the same as `-i` and `-t` in `docker exec`. `DockyardCommand::terminalMode()` picks it from the command's `--interactive`, `--tty` and `--detach` options; with none of them, `Attached` when standard input and output are terminals and `Piped` otherwise. `compose` has none of those options and always decides that way.

| Mode | Asked for with | Process | `docker compose exec` | Compose colors |
|---|---|---|---|---|
| `Attached` | `-it`, or nothing in a terminal | `Process::tty()`: the command takes the terminal | No flags, with `TERM=xterm-256color` (if the computer's terminal has `TERM`) and the computer's `COLORTERM` | Yes: `Docker::terminalEnv()` does not set `COMPOSE_ANSI=never` or `COMPOSE_PROGRESS=plain` |
| `Piped` | `-i`, or nothing in a pipe or a script | It is given standard input and the output is forwarded line by line | `-T` | No: `Docker::env()` sets them |
| `TtyOnly` | `-t` | `Process::tty()` if the output is a terminal; otherwise the output is forwarded, without input | `--interactive=false` (Compose accepts it although its help does not list it), with `TERM` and `COLORTERM` | Yes |
| `Detached` | `-d` | No input; Compose returns once the command is launched | `-d` | No |

Two combinations fail before anything is launched, with a message of their own: `-d` together with `-i` or `-t`, and `-it` when standard input is not a terminal (what Docker calls "the input device is not a TTY").

`TERM` is set to `xterm-256color` because images rarely know the computer's terminal (for example, `xterm-ghostty`), but they all know that one.

## Inside the commands

Every `dockyard:*` command inherits from [`DockyardCommand`](../../../app/Console/Commands/DockyardCommand.php) (an architecture test requires it). Before `handle()`, the base takes the operation's lock if the app launched the command (`--operation=`) and brings the registry database up to date. Then it offers what is common: the project (`project()`, `holdProject()`, `projectAtCwd()`), the lock of what the command changes (`hold()`), the add-on by key or name (`findAddon()`) and the terminal mode.

- **A command receives what it uses as `handle()` parameters** (`Dockyard`, `Operations`, `Host`…), and its private methods receive it from it. The base only resolves what its own steps need. The classes in `app/Desktop` follow the same criterion with their constructor: `MainWindow` is a service that is injected, like `Quit`.
- **Everything goes through `perform()`**, also `check` and `list`: the work goes in a function, and any exception ends in an error message and code 1, never in a stack trace. A failure that is not a `DockyardException` is also written to the log (`showFailure()`). If the command is an operation, `perform()` also reports the outcome. What the work returns is its summary: a `Summary` (such as "Nothing was deleted" when the user says no) is printed by `perform()` as the last line; a string or a `Message` only goes into the outcome, because the command already told it in its own words.
- **The slow action over a project or an add-on is written once, in `changeHeld()`:** it takes it with its lock, does the work in the region that redraws itself (`streaming()`) and returns the summary `perform()` expects. The command only gives the status text (`Starting :name`), the work and how it tells the result. `up`, `down`, `restart` and `apply` run it with `performOnProject()`, over each of the command's projects; `addon up`, `down` and `restart`, from their action.
- **With several targets, `performOnEach()` runs `perform()` once for each**, in order: it writes the target's name first, releases its lock before going on to the next one (`releaseHeldLocks()`), goes on even if one fails and returns the worst exit code. With a single one it does not write the name. Its caller drops the repeated ones: `slugs()` the equal ones; `addon`, also the key and the name of the same add-on. With `--operation=` it refuses more than one, because the app follows a single operation, and leaves it failed.
- **With `--json`, the output is JSON only.** Each command prints it with the base class's `json()`, and nothing else; the base class's warnings and errors (`perform()`, `showFailure()`, the busy lock and the unreadable registry) then go to standard error (`wantsJson()`).
- **`exec`, `artisan` and `compose` inherit from [`PassthroughCommand`](../../../app/Console/Commands/PassthroughCommand.php):** they look up the current folder's project, launch the process in the terminal and end with its exit code. Only if Dockyard cannot launch it do they fail with their own message, the same one `perform()` would give. `tool` does the same without inheriting from it, because it needs no project.
- **Commands with an action pick it with `dispatchAction()`** (`router`, `addon`, `db`, `ca`, `config`, `service`, `volumes` and `runtime`): each action, with its aliases (`list|ls`), gives the label and the work for `perform()` and, if it takes several targets, their list too (`addon up`, `down` and `restart`); the other actions of `addon` refuse extra names. An unknown action fails with the list of valid ones, taken from those same keys. Without an action, `router` and `runtime` show the status, `ca` creates the CA and the rest list.
- **Options are checked before doing anything:** a port (`--port` of `link`, `update`, `service set` and `addon create`) must be a number between 1 and 65535, and `link` rejects `--https` together with `--no-https`.
- **Every argument and every option has a description** in its signature, including the internal ones (`--cwd`, `--operation`), so `--help` explains them; a test checks it in every command.
- **Shared parameters are declared once, in the base:** a command does not write `{slug?}`, `{slug?*}` (`slugs` in `$sharedParameters`: several projects), `--cwd=` or `--operation=` in its signature but names them in `$sharedParameters`, and `DockyardCommand` adds them after its own, with the same description in all of them.
- **The base is split into three traits in `app/Console/Commands/Concerns`:** `HoldsOperations` (the operation's lock, `hold()` and the outcome reported to the app), `ResolvesProjects` (the project and the add-on it acts on) and `WritesOutput` (errors, `--json`, state colors and `streaming()`). `DockyardCommand` keeps the shared parameters and the steps: `execute()`, `perform()`, `performOnEach()`, `performOnProject()`, `changeHeld()` and `dispatchAction()`.
- **Every command carries a class PHPDoc** that says what it does and what is not visible in its signature (which lock it takes, when it asks, what it does not undo).
- **The command tables are generated from the signatures.** `php artisan docs:commands` (`App\Console\CommandTable`, in `routes/console.php`; it does not exist in the packaged app) splits the `dockyard:*`: those the `dockyard` script runs go to the [manual](../manual/cli.md#subcommands)'s table, written as they are typed (`dockyard up`), and the rest to the one on [this page](#the-commands). In each one it rewrites the first column of each row with the command, its arguments and its options, without the internal ones, and keeps “What it does”, which is written by hand. A new command comes in with its English description until its own is written, and one that no longer exists goes out. `docs:commands --check` fails if any table does not match the signatures, and a test runs it (`CommandTableTest`).
