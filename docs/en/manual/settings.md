# Settings

What is on the **Settings** screen, card by card and in the order they appear: what each option does, its default value and its `dockyard config` key, if it has one. At the end, which editors, terminals and database clients Dockyard can open. It is for anyone who wants to adjust Dockyard to their liking, from the app or from the terminal.

The settings are stored in `config.json`, inside the [Dockyard home](../glossary.md#home-de-dockyard) (see [data and backup](data-and-backup.md)). The app and the `dockyard` command share that file: what you change in one shows in the other right away.

## Environment

What Dockyard needs to route `*.localhost` to your containers. Each row is an [environment check](../glossary.md#comprobacion-de-entorno) with its status and, if something is missing, the button that fixes it. What each one checks and what to do if it fails is in [The checks](first-run.md#the-checks).

![Environment card with the system checks, the local certificate authority and the dockyard command.](../images/settings-environment.png)

1. **The checks.** One row per check, with its status.
2. **“Local certificate authority”.** With “Remove trust”, “Renew…” and “Delete…”; “Trust…” doesn't show because macOS already trusts it.
3. **“dockyard command”.** With “Install…” while it isn't installed.
4. **“Open the assistant”.** Opens the setup assistant again.

| Text in the interface | What it does |
|---|---|
| Check again | Runs all the checks again. |
| Update tools… | Updates with Homebrew the tools that Dockyard installed. It only appears if there is something to update. With the [Dockyard machine](../glossary.md#maquina-administrada), whatever runs on it stops and starts again. |
| Open the assistant | Opens the setup [assistant](../glossary.md#asistente) (see [first run](first-run.md)). |
| Router ports → Change ports | Takes you to the ports in [Preferences](#preferences). |
| Local certificate authority | “Create CA”, “Trust…”, “Remove trust”, “Renew…” and “Delete…” the [local CA](../glossary.md#ca-local) (see [HTTPS and domains](https-and-domains.md#the-local-ca-and-trust)). |
| dockyard command | “Install…” or “Reinstall…” the terminal command (see [CLI](cli.md#installing-the-command)). |
| Router ([Caddy](../glossary.md#caddy)) | Its status, with “Log”, “Reload”, “Stop” or “Start”. |
| Data folder | Where it is. “Show” opens it in Finder, with `config.json` selected. It warns you if it is in a folder that iCloud or another service syncs, or on a network volume. |

## Container runtime

Which Docker Dockyard uses: yours or its own [Colima](../glossary.md#colima) machine. The two modes, the machine's resources and its shared folders are explained in [Docker](docker.md); how the card looks with the machine in use, in [Start, stop and restart](docker.md#start-stop-and-restart).

| Text in the interface | `dockyard config` key | Default | Effect |
|---|---|---|---|
| Change… (Which Docker does Dockyard use?) | — | Use my Docker | “Use my Docker” or “Let Dockyard use its own”. Whatever runs in the Docker you leave stops, and the [add-ons](../glossary.md#complemento)' data doesn't move to the other one. |
| Dockyard machine | — | — | Only with the Dockyard machine: its status and the buttons to start, stop or restart it. If it exists but you don't use it, “Delete…”. |
| CPU, Memory (GB), Disk (GB) | — | The ones suggested for your Mac | The machine's resources, each between its minimum and its maximum (see [Resources](docker.md#resources)). |
| Shared folders | — | — | The folders of your Mac that the machine sees. “Add folder…” adds another one. |
| Apply… | — | — | Restarts the machine with the new values: the [projects](../glossary.md#proyecto), the add-ons and the router stop and start again. |

This card can only be changed from the app: the `dockyard` command doesn't manage the container runtime.

## Preferences

They are saved with “Save changes”.

![Preferences card with the router ports, the apps to open projects, the thumbnails and the launch and quit options.](../images/settings-general.png)

1. **“HTTP port” and “HTTPS port”.** The router's ports.
2. **The apps** (three boxes). “Editor”, “Terminal” and “Database client”.
3. **“Site thumbnails”.** How many minutes between captures of a site.
4. **The checkboxes.** “Open Dockyard at login”, “Start the router when Dockyard opens”, “Stop all when Dockyard quits”, “HTTPS by default” and “Expose on the local network”.

| Text in the interface | `dockyard config` key | Default | Effect |
|---|---|---|---|
| HTTP port | `http_port` | 80 | Port on which the [router](../glossary.md#router) serves the sites over HTTP. From 1 to 65535 and different from the HTTPS one. |
| HTTPS port | `https_port` | 443 | Port on which the router serves the sites over HTTPS. From 1 to 65535 and different from the HTTP one. |
| Editor | `editor` | The first one installed | Opens the project folder and the custom configuration files (see [Apps](#apps)). |
| Terminal | `terminal` | The first one installed | Opens the project folder (see [Apps](#apps)). |
| Database client | `database_client` | The first one installed | Opens the connection of the database add-ons (see [Apps](#apps)). |
| Site thumbnails | `thumbnail_interval` | 10 | How many minutes between captures of the [thumbnail](../glossary.md#miniatura) of a site that answers. From 0 to 1440; 0 turns them off. |
| Open Dockyard at login | — | Off | Dockyard opens when you log in, in the menu bar and without a window, and starts what you marked. It only works with the installed app. macOS stores it, not `config.json` (see [everyday use](everyday-use.md)). |
| Start the router when Dockyard opens | `start_router_on_launch` | On | Brings up Caddy when the app opens. |
| Stop all when Dockyard quits | `teardown_on_quit` | On | When you quit, it stops every project, add-on and the router. Off, they keep running with the app closed. Closing the window stops nothing (see [Closing and quitting](everyday-use.md#closing-and-quitting)). |
| HTTPS by default | `https_by_default` | On | New projects are registered with a local certificate. |
| Expose on the local network | `expose_to_network` | Off | Other devices on your network reach the sites through this Mac's IP. Off, the sites only answer on this Mac (see [HTTPS and domains](https-and-domains.md)). |

- **Changing a port or “Expose on the local network”** publishes all sites again in the background and, if the router is running, restarts it.
- **Editor, terminal and client.** Each list shows the app in use now, chosen or detected. When you save, that choice is fixed: if you later install another one, Dockyard keeps using the saved one.

## Appearance

![Appearance and Language cards.](../images/settings-appearance.png)

1. **“Appearance”.** “Light”, “Dark” or “System”.
2. **“Language”.** “Español”, “English” or “System” (see [Language](#language)).

| Text in the interface | `dockyard config` key | Default | Effect |
|---|---|---|---|
| Light, Dark or System | — | System | The color mode of the windows. With “System”, it follows macOS's. It applies right away, to the window and the menu bar, and is stored on this Mac, not in `config.json`. |

## Language

| Text in the interface | `dockyard config` key | Default | Effect |
|---|---|---|---|
| Español, English or System | `locale` (`es`, `en` or `auto`) | System (`auto`) | The interface language. With “System”, macOS's if it is Spanish or English; if not, Spanish. It is saved when you choose it and the window reloads in the new language. |

The `dockyard` command and the logs stay in English, whatever language you choose.

## Maintenance

| Text in the interface | What it does |
|---|---|
| Stop all projects and add-ons → Stop all | Stops every registered project and every add-on, and then the router. It asks first. It isn't available if Docker doesn't answer. It is the same as `dockyard teardown`. |
| Dockyard's log → Show | Opens in Finder the folder where the app writes down what fails unexpectedly (`laravel.log`). Useful when reporting a problem. |

## Leftover volumes

The data that add-ons and projects with a [generated compose file](../glossary.md#compose-generado) left in Docker when they were removed without deleting it. The table lists each [leftover volume](../glossary.md#volumen-sin-dueno) and who left it; “Delete…” deletes one and “Delete all…”, all of them. Both ask first. The table is updated when a deletion finishes; if you removed volumes from the terminal, “Check again” brings it up to date. When it makes sense to delete them, how to recover them and how the table looks, in [data and backup](data-and-backup.md#leftover-volumes).

## From the terminal

`dockyard config` shows and changes the same settings as the “`dockyard config` key” column:

```bash
dockyard config                         # all of them, with their value
dockyard config get http_port           # one
dockyard config set http_port 8080      # change it
dockyard config set editor zed
dockyard config set teardown_on_quit off
dockyard config list --json
```

- Yes-or-no settings accept `true` or `false`, `on` or `off`, `yes` or `no`, and `1` or `0`.
- Values are checked the same as in the app: a port out of range or an editor that isn't in the list is rejected and nothing is saved.
- `editor`, `terminal` and `database_client` show `(the first installed)` while you haven't chosen one. From the terminal you can't go back to that value once you have chosen.
- Changing a port or `expose_to_network` publishes the sites again, as in the app. If the router does not take the change, the setting stays saved but `dockyard config set` fails (exit code 1); if the app is working on the router, it fails without saving anything.
- What only the app changes isn't there: the container runtime, the machine, the assistant, the appearance and “Open Dockyard at login”.

## Apps

Dockyard opens three kinds of apps on your Mac: the editor, the terminal and the [database client](../glossary.md#cliente-de-base-de-datos). Each list is closed: you can only choose one of these.

| Kind | Apps, in order (value for `dockyard config`) |
|---|---|
| Editor | Visual Studio Code (`code`), Cursor (`cursor`), Windsurf (`windsurf`), Zed (`zed`), Sublime Text (`subl`), PhpStorm (`phpstorm`) |
| Terminal | iTerm2 (`iterm`), Ghostty (`ghostty`), Warp (`warp`), Terminal (`terminal`) |
| Database client | TablePlus (`tableplus`), Sequel Ace (`sequel-ace`), Postico 2 (`postico`) |

- **If you don't choose any**, the first one in the list that is installed wins. Dockyard looks for it in `~/Applications`, `/Applications`, `/Applications/Setapp`, `/Applications/Utilities` and `/System/Applications/Utilities`.
- **If none is installed**, it uses Visual Studio Code, Terminal and TablePlus.
- **If the chosen app isn't installed**, Dockyard tells you when it tries to open it and asks you to choose another one in Settings. With the database client, it also offers to download it from its official site.
- **The editor** opens with its command (`code`, `zed`…) if you have it installed; if not, with its app.
- **Each client opens some add-on types**: TablePlus, MySQL, MariaDB, PostgreSQL and Redis; Sequel Ace, MySQL and MariaDB; Postico 2, PostgreSQL (see [add-ons](add-ons.md#open-in-a-database-client)).
