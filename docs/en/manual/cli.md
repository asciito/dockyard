# The `dockyard` command

How to install and use `dockyard`, the command that does from the terminal the same as the app: register [projects](../glossary.md#proyecto), start and stop them, get into their containers, manage [add-ons](../glossary.md#complemento) and change the settings. It is for anyone who prefers the terminal or wants to use Dockyard in their scripts.

The command and the app share their state: both read and write the [Dockyard home](../glossary.md#home-de-dockyard), so what you do in one shows in the other. It works with the app open or closed. Its output is always in English, whatever language you choose in the app.

## Installing the command

1. Open **Settings**. In the [“Environment”](settings.md#environment) card, find the “dockyard command” row.
2. Click “Install…”. Dockyard installs it in `/usr/local/bin/dockyard`.
3. If that folder isn't yours, macOS asks for the administrator password. macOS asks for it, not Dockyard.

Check that it works:

```bash
dockyard help
```

The command points to the app you installed it from. If you move the app, update it or install another copy, the “dockyard command” row warns you and offers “Reinstall…”. If the app is no longer where it was, the command fails with “The Dockyard app this command was installed from is no longer there”. In both cases, reinstall it from Settings. `dockyard doctor` warns about it too, without treating it as an error: Dockyard works without the command.

To remove it, see [Uninstalling](installation.md#uninstall).

## Which project it acts on

Most subcommands act on the project of the folder you are in. You don't need to be at its root: any subfolder works. If there are projects inside one another, the deepest one wins.

| Subcommands | Project |
|---|---|
| `link`, `check` | The current folder (with `link`, also the one you give) |
| `up`, `down`, `restart`, `rename`, `update`, `service`, `unlink`, `secure`, `unsecure`, `apply`, `cancel`, `autostart`, `snapshot` | The [slug](../glossary.md#slug) you give or, if you give none, the current folder's |
| `exec`, `artisan`, `shell`, `compose`, `ps`, `logs` | Only the current folder's: they don't accept a slug |
| `composer`, `node`, `npm`, `npx`, `tool` | The current folder, registered or not; inside a project, the project (see [Tools](#tools)) |
| `list`, `router`, `teardown`, `addon`, `db`, `volumes`, `ca`, `trust`, `untrust`, `config`, `doctor` | None |

Dockyard never looks up a project by the folder's name: a folder with the same name as a project that isn't that project's folder doesn't count. Outside a registered project, the subcommand fails and asks you for `dockyard link`.

**In a folder with a compose file that isn't registered**, `up`, `restart`, `exec`, `artisan`, `shell`, `compose`, `ps` and `logs` ask whether to register it with its compose file and, if you say yes, carry on. They only ask in an interactive terminal and without a slug. The other subcommands don't offer it.

### Several at once

`up`, `down`, `restart` and `apply` accept several slugs, and `addon up`, `addon down` and `addon restart`, several add-ons:

```bash
dockyard up shop blog             # starts both, from any folder
dockyard addon restart mysql redis
```

They go one after another, and each result comes under the name of what it is about. If one fails, the rest go on, and the command ends with code 1. A repeated name counts once. The other subcommands, and the other actions of `addon`, act on a single one: with extra names they fail without doing anything.

How it works inside: [architecture/cli.md](../architecture/cli.md).

## Subcommands

<!-- commands:start -->
| Command | What it does |
|---|---|
| `dockyard link {path?} --name= --service= --port= --https --no-https --force --all` | Registers the current folder, or the one you give, as a project; with `--all`, registers at once the subfolders that have a compose file of their own. |
| `dockyard check {path?} --name=` | Reviews the current folder as `link` would (stack, compose file and name) without registering anything. |
| `dockyard list --json` | Lists the registered projects and their status. |
| `dockyard up {slug?*}` | Starts the project, or [several](#several-at-once), and, if needed, the [router](../glossary.md#router). |
| `dockyard down {slug?*}` | Stops the project and deletes its containers; named volumes are kept. |
| `dockyard restart {slug?*}` | Stops the project and starts it again. |
| `dockyard rename {name} {slug?}` | Changes the project's name and, with it, its slug and its domain. |
| `dockyard update {slug?} --name= --service= --port=` | Changes the display name, the web service or its port, without touching the domain. |
| `dockyard service {action=list} {service?} {slug?} --web --host= --port= --vite --no-vite --publish= --unpublish= --json` | Starts, stops or restarts a single service of the project (`start`, `stop`, `restart`), or shows how Dockyard routes each one and changes it (`set`) or returns it to what the compose file says (`reset`), without touching your compose file. |
| `dockyard unlink {slug?} --keep-running --force` | Removes the project from Dockyard and stops it; its folder is not touched. |
| `dockyard secure {slug?} --off --regenerate` | Turns on HTTPS for the project, turns it off (`--off`) or issues it a new certificate (`--regenerate`). |
| `dockyard apply {slug?*}` | Validates the project's Caddy [custom directives](../glossary.md#directivas-personalizadas) and applies them only if Caddy accepts them. |
| `dockyard cancel {slug?} --addon=` | Cancels the [operation](../glossary.md#operacion) in progress of a project or an add-on; what it already did is not undone. |
| `dockyard autostart {slug?} --addon= --off` | Marks a project, or an add-on, to [start when Dockyard opens](../glossary.md#iniciar-al-abrir); `--off` unmarks it. |
| `dockyard snapshot {slug?} --all --stale` | Captures the site's [thumbnail](../glossary.md#miniatura), only if it answers. |
| `dockyard exec {cmd?*} --service= --user= --interactive --tty --detach --container-env= --workdir=` | Runs a command, or opens a shell, in a container of the current folder's project. |
| `dockyard artisan {args?*} --service= --user= --interactive --tty` | Runs `php artisan` in the web container of a Laravel project, at the project's root. |
| `dockyard compose {args?*}` | Runs any `docker compose` subcommand on the current folder's project, with the configuration Dockyard adds. |
| `dockyard router {action=status}` | Shows the router's status or starts it (`up`), stops it (`down`), reloads it (`reload`) or writes its configuration again (`sync`). |
| `dockyard addon {action=list} {addon?*} --name= --tag= --port= --start --purge --force --json` | Lists, shows, creates, starts, stops or restarts add-ons, resets their data or deletes them. |
| `dockyard db {action=list} {addon?} {database?} --user= --password --force --json` | Lists, creates or removes the [databases](add-ons.md#several-databases) of the MySQL, MariaDB and PostgreSQL add-ons. |
| `dockyard teardown` | Stops all projects, the add-ons and the router ([teardown](../glossary.md#teardown)). |
| `dockyard volumes {action=list} {volume?*} --all --force --json` | Lists the [leftover volumes](../glossary.md#volumen-sin-dueno) or deletes them with their data. |
| `dockyard ca {action=create} --no-trust --force` | Creates the [local CA](../glossary.md#ca-local) and asks macOS and Firefox to trust it; also `trust`, `untrust`, `rotate` and `remove`. |
| `dockyard config {action=list} {key?} {value?} --json` | Shows or changes the settings: `list`, `get <key>` or `set <key> <value>`. |
| `dockyard doctor --json` | Checks whether your Mac has what Dockyard needs, without changing anything. |
| `dockyard tool {tool?} {args?*}` | Runs a [tool](#tools) in a container that is removed when it ends, in the current folder: `composer`, `node`, `npm`, `npx` or one the project defines. Without a tool, lists them. |
| `dockyard share {action=start} {slug?} --service= --provider= --json` | [Shares on the internet](projects.md#share-on-the-internet) a running project through Cloudflare Tunnel or ngrok (`start`), stops sharing it (`stop`), shows its address (`status`) or saves the authtoken of your ngrok account (`login`). |
<!-- commands:end -->

Arguments go in braces: with `?`, optional; with `*`, it accepts several; with `=`, its default value. Options with `=` take a value (`--name=shop`).

`dockyard help` lists all subcommands. A subcommand's arguments and options, with their explanation, come out with `dockyard help <subcommand>` or `dockyard <subcommand> --help`. For `exec`, `artisan`, `compose` and the tools use `dockyard help <subcommand>`: whatever goes after those subcommands is passed to the container.

What each subcommand does in detail is on the page for its topic:

- Registering, name, services and ports: [projects](projects.md).
- HTTPS and the local CA: [HTTPS and domains](https-and-domains.md).
- Caddy directives (`apply`): [customization](customization.md#caddy-directives).
- Add-ons (`addon`): [add-ons](add-ons.md); their databases (`db`): [several databases](add-ons.md#several-databases).
- Leftover volumes (`volumes`): [data and backup](data-and-backup.md#leftover-volumes).
- Settings (`config`): [settings](settings.md).
- Checks (`doctor`): [first run](first-run.md#the-checks).

### Getting into the containers

```bash
dockyard shell             # a shell in the web service
dockyard shell db          # a shell in the db service
dockyard exec ls -la       # a command in the web service
dockyard exec -s db mysql  # a command in another service
dockyard exec -e A=1 env   # with an environment variable
dockyard artisan migrate   # php artisan migrate
dockyard logs -f           # the containers' logs, live
```

`exec` and `artisan` read their options before the command: `-s`/`--service` and `-u`/`--user`, and those of `docker exec`. Everything after it is passed to the container as is: `dockyard exec ls -la` passes `-la` to `ls`. From a subfolder of the project, `exec` and `shell` work in the matching folder of the container, if it is mounted there; `artisan`, always at the project's root. The container has to be running.

| Option | What it does | In |
|---|---|---|
| `-i`, `--interactive` | Keeps standard input open: the command reads what comes through a pipe. | `exec`, `artisan` |
| `-t`, `--tty` | Gives it a [terminal](../glossary.md#tty) (pseudo-TTY): colors and columns, without reading input. | `exec`, `artisan` |
| `-d`, `--detach` | Runs it in the background and returns at once. Doesn't combine with `-i` or `-t`. | `exec` |
| `-e`, `--env KEY=value` | An environment variable for the command; repeat it for several. | `exec` |
| `-w`, `--workdir folder` | The container folder it runs in, instead of the one matching the current folder. | `exec` |

Without `-i` or `-t`, `dockyard` decides on its own: in a terminal it behaves like `-it` (a shell or `tinker` work) and in a pipe or a script, like `-i`. With either of them, what you pass rules, as in `docker exec`. `-it` with input from a pipe fails: drop `-t`. In the table of subcommands, `-e` shows as `--container-env=`, its name in artisan.

### Tools

```bash
dockyard composer install     # composer install, without starting the project
dockyard npm ci               # npm ci
dockyard npx vite build       # npx vite build
dockyard node -v              # node -v
```

`composer`, `node`, `npm` and `npx` are [utility tools](../glossary.md#herramienta-de-utilidad): they run in a separate container that is removed when they end, as Laravel Sail does with Composer: they don't touch the project's containers or need it running. They work in any folder, also a fresh clone that isn't registered, to install the dependencies before the first `dockyard up`.

- **The folder.** It is mounted at `/app` in the container and the tool works in the folder you are in. Inside a registered project its root is mounted, even from a subfolder. What the tool writes is yours: it runs as your user.
- **The version.** Composer uses the PHP version `require.php` of `composer.json` asks for, or the one the packages of `composer.lock` need when it is newer; Node, `npm` and `npx`, the one in `.nvmrc`, `.node-version` or `engines.node` of `package.json` and, in a Laravel project with none, the one of its Laravel version. With nothing, the default one. The images are pinned, like those of the [generated compose file](../glossary.md#compose-generado).
- **What Composer's has.** It is Alpine, so it takes little disk: it has `sh`, `unzip` and `curl`, but not `bash`, `patch`, `make` or `git`. Packages are downloaded as zip files, so `composer install` doesn't need them, unless the project applies patches, clones a repository or calls a `bash` script. In that case, define your own `composer` as a [project tool](customization.md#project-tools), with an image that has them.
- **The network.** With the project running, the tool reaches its services by name and the [add-ons](add-ons.md) by their alias, so a Composer script that migrates the database works.
- **The cache.** Composer's and npm's downloads are kept in `~/.dockyard/cache/` from one run to the next.
- **What you see.** Before the tool's output, one line says what runs and where: `TOOL  composer install  (serversideup/php:8.4.28-cli-alpine)`. The first time, pulling the image (or building it, for a project tool) shows as in `dockyard up`: the last lines while it works, and a single one when it ends. In a pipe or a script only what the tool writes comes out.
- **No options of their own.** Everything after it goes to the tool (`dockyard node -e "…"`, `dockyard npm -i`) and the terminal is decided on its own, as in `exec` without `-i` or `-t`. `dockyard tool <tool> …` is the same, naming the tool.

**Project tools.** A project can define its own as Compose services with the `tools` profile, for example in its `compose.dockyard.yml` (how, in [Customization](customization.md#project-tools)). They run with `dockyard tool <service> …`, only inside that project, and if one is named like a catalog tool, it wins: a team can pin its own Composer in its repository. `dockyard tool` alone lists the project's and the catalog's.

## Aliases

| Subcommand | Alias |
|---|---|
| `link` | `register` |
| `unlink` | `forget` |
| `rename` | `mv` |
| `service` | `services` |
| `up` | `start` |
| `down` | `stop` |
| `snapshot` | `thumb` |
| `list` | `ls`, `status` |
| `addon` | `addons` |
| `db` | `databases` |
| `exec` | `x` |
| `artisan` | `art` |
| `compose` | `dc` |
| `help` | `-h`, `--help`, or just `dockyard` |

And these shortcuts, which aren't subcommands of their own:

| Shortcut | Same as |
|---|---|
| `dockyard unsecure` | `dockyard secure --off` |
| `dockyard trust`, `dockyard untrust` | `dockyard ca trust`, `dockyard ca untrust` |
| `dockyard shell [service]` (`sh`) | `dockyard exec` without a command: opens a shell in that service or in the web one |
| `dockyard composer`, `node`, `npm`, `npx` | `dockyard tool composer`, `tool node`, `tool npm`, `tool npx` |
| `dockyard ps`, `dockyard logs` | `dockyard compose ps`, `dockyard compose logs` |

The `dockyard addon` actions have their own too: `ls` (`list`), `add` (`create`), `start` (`up`), `stop` (`down`) and `rm` (`remove`). Those of `dockyard db` are `ls`, `add` and `rm`, those of `dockyard volumes`, `ls` and `rm`, `dockyard service` accepts `ls`, and `dockyard config` accepts `ls`.

## Anything that deletes asks first

These subcommands delete data that can't be recovered, so they tell you what will be lost and ask, with “no” as the default answer:

- `unlink` of a project with a [generated compose file](../glossary.md#compose-generado): it also deletes its volumes and images. With `--keep-running` it deletes nothing and doesn't ask.
- `addon reset` and `addon remove --purge`.
- `db remove`.
- `volumes remove`.
- `ca rotate` and `ca remove`.

If you answer no, they do nothing. `--force` doesn't ask. In a script, without an interactive terminal, they fail without doing anything unless you pass `--force`.

## With the app open

- **What you do in the terminal shows in the app right away**, and the other way round. Preferences fills in with what you change with `dockyard config`, unless you are editing the form.
- **One thing at a time.** If the app is working on a project, an add-on, the router, the certificate authority, the thumbnails or the leftover volumes (starting them, for example), or is stopping everything, a subcommand that changes them ends with “Dockyard is already working on…” and does nothing. Wait for it to finish; if it is a project or an add-on, you can also cancel it with `dockyard cancel` (`--addon=<name>`).
- **The command doesn't start Docker.** If Docker doesn't answer, `up` fails without launching anything. With the [Dockyard machine](../glossary.md#maquina-administrada), the error tells you it is stopped and that it starts when you open Dockyard. With the app closed and Docker running, the command works the same. The machine is only managed from the app (see [Docker](docker.md)).

## Output and `--json`

These subcommands accept `--json` for use in scripts:

| Subcommand | With `--json` |
|---|---|
| `list` | The projects and their status |
| `addon list`, `addon show` | The add-ons, or one's connection and credentials, with its administrator and its databases |
| `db` (`list`) | The databases and their users, without passwords |
| `service` (`list`) | The project's services, how they are routed and whether you stopped them |
| `volumes` (`list`) | The leftover volumes |
| `config list`, `config get` | The settings, or one of them |
| `doctor` | The checks and their result, the container definitions you edited and the services that run Node as `root` |

- **Only JSON on the output.** With `--json`, standard output carries only the JSON; warnings and errors go to standard error, so a script can read it as it is.
- **Exit code.** 0 if everything went well; 1 if it failed, with an `ERROR` message that says why. With [several names](#several-at-once), 1 if any of them failed. Options are checked before anything runs: an invalid combination (for example `secure --off --regenerate`, `link --all` with `--https` and `--no-https`, an out-of-range port or a command with nothing to change) fails at once, even while the app is working on the same thing, and without touching anything. An unknown action fails and lists the ones that exist. `doctor` exits with 1 if any check fails; warnings don't count. `exec`, `artisan` and `compose` exit with the code of the command they run.
- **Statuses.** `list` and `addon list` say `running`, `partial`, `stopped` or, if Docker doesn't answer, `unknown`. In the table, a note says how many services keep restarting and how many you stopped: `partial (1 restarting, 1 stopped by you)`.
- **Slow steps.** While Docker or Caddy work, an area shows what is happening and its last lines, and when it finishes it is summed up in one line. If something fails, everything it wrote is printed.
- **Colors.** Only in a terminal. `NO_COLOR` removes them and `FORCE_COLOR` forces them. Through a pipe, the text comes out without color codes.
- **Another data folder.** If you set `DOCKYARD_HOME` in the terminal, the command uses that folder instead of the app's (see [data and backup](data-and-backup.md)).
