# Troubleshooting

What to do when something doesn't work: Docker not answering, ports in use, certificates the browser doesn't trust, domains that don't open and [operations](../glossary.md#operacion) that don't finish.

Each case says what it looks like, why it happens and what to do, and links to the manual page that explains that part. If you also want to know how it works inside, the link to [architecture](../architecture/README.md) comes at the end.

## Where to look first

| What | Where |
|---|---|
| The state of the environment: Docker, Homebrew and the tools, the [Dockyard machine](../glossary.md#maquina-administrada), the ports, the [router](../glossary.md#router), the [local CA](../glossary.md#ca-local), the `.localhost` names, the `dockyard` command and the data folder | **Settings**, “Environment” card: the [environment checks](../glossary.md#comprobacion-de-entorno), each with what fails and what fixes it (see [The checks](first-run.md#the-checks)). From the terminal, `dockyard doctor`, which only reads. |
| What the last slow action of a [project](../glossary.md#proyecto) did (starting, stopping, issuing a certificate) | The project's **Activity** tab, or `~/.dockyard/logs/project.<slug>.log` (see [When an operation finishes](everyday-use.md#when-an-operation-finishes)). |
| What the project's containers say | The project's **Logs** tab, live while it is open, or `dockyard ps` and `dockyard logs` inside its folder (see [Subcommands](cli.md#subcommands)). |
| What the router ([Caddy](../glossary.md#caddy)) says | **Settings**, “Log” on the “Router (Caddy)” row: Caddy's log, live. From the terminal, `docker logs dockyard-caddy`. |
| The app's log | **Settings**, “Dockyard's log” in the “Maintenance” card, which opens its folder: `~/Library/Application Support/Dockyard/storage/logs/`. |

## Docker is not responding

**What it looks like.** “Docker is not responding” in the sidebar, in the menu bar and on the projects page, each project's page and the [add-ons](../glossary.md#complemento) page. In Settings, the “Docker running” row in red with the error.

**Why.** With the app open, Dockyard asks Docker every time something changes and at least once a minute, and waits at most 15 seconds for its answer. It fails if the engine isn't running, if the [Docker context](../glossary.md#contexto-de-docker) points to an engine that is off or if it can't find the `docker` command.

**What to do.**

1. Start your engine: open Docker Desktop, OrbStack or Rancher Desktop, or run `colima start`. The app checks again on its own, and when it opens it starts the engine itself if it has something to start (see [When Dockyard opens](everyday-use.md#when-dockyard-opens)).
2. If it still fails, check which context Docker uses: `docker context show` tells you, `docker context ls` lists the ones there are and `docker context use <name>` switches to the right one (with [Colima](../glossary.md#colima), `colima`).
3. If the error is “The docker CLI was not found”, the app didn't find the binary. It doesn't inherit your terminal's `PATH`: it looks in `/opt/homebrew/bin`, `/usr/local/bin`, `/usr/bin` and inside Docker Desktop and OrbStack. Install Docker in one of those places.

**In [managed mode](../glossary.md#modos-del-entorno)** the notice says “The Dockyard machine is not responding” and offers “Start”: the machine was stopped from Settings or when the Mac restarted. Press it or open Dockyard again, which always starts it. If it stopped on its own with the app open, Dockyard starts it again (see [The Dockyard machine does not start](#the-dockyard-machine-does-not-start)). The `dockyard` command never starts it: with the machine stopped, `dockyard up` fails and says so.

The modes and the supported engines are in [Docker](docker.md). How it works inside: [architecture/container-environment.md](../architecture/container-environment.md).

## Docker did not open or did not answer in time

**What it looks like.** When Dockyard opens, the [launch layer](../glossary.md#capa-de-arranque) covers the window with “Could not start Docker” and the reason: “Docker Desktop could not be opened. Open it yourself and Dockyard will go on.” (or OrbStack, Rancher Desktop…), “Docker did not answer within 2 minutes.” or Colima's error. With the window closed, a notification: “Could not start everything when Dockyard opened”.

**Why.** When it opens, if Docker doesn't answer, Dockyard opens your engine and waits for it for up to 2 minutes before starting the router and what is marked. It fails if the engine's app isn't installed or won't open, if `colima start` fails, or if the engine takes longer (the first time after an update, or with little free memory). An engine Dockyard doesn't recognize (a custom `DOCKER_HOST` or context) is not opened: it is only waited for.

**What to do.**

1. “View log” on the layer shows what happened, including what Colima wrote; it is in `~/.dockyard/logs/launch.log`.
2. Open your engine by hand and press “Retry”, or “Continue without Docker” to use the app in the meantime: the Docker notice stays until it answers.

**If something else failed** (“Could not start shop, mysql.”), Docker did answer: what didn't start has its own failure on its card and in its log. The others started anyway.

What Dockyard does when it opens: [When Dockyard opens](everyday-use.md#when-dockyard-opens); what the layer looks like while it waits, in [The launch layer](everyday-use.md#the-launch-layer). How it works inside: [architecture/lifecycle.md](../architecture/lifecycle.md#automatic-startup).

## The assistant appears when Dockyard opens

**What it looks like.** Dockyard opens the assistant at “Something is missing”, even though you already finished it.

**Why.** When it opens, before starting anything, Dockyard checks what can't be missing: with your Docker, the `docker` command with Compose and Buildx; with the Dockyard machine, its tools and that the machine exists. If something fails (you uninstalled Docker, you updated Homebrew and it removed a formula, you deleted the machine with `colima delete`, your Docker comes with an older Compose or Buildx than Dockyard needs), it starts nothing and opens the assistant at that check.

**What to do.** Follow the assistant: “Install…” installs what is missing, updates the tool that is too old and, with the Dockyard machine, creates it again. With your Docker, an old version is fixed by updating it or by switching to the Dockyard machine. If you'd rather fix it by hand, “Check again” picks it up.

What is checked and what Dockyard does if it fails: [The checks](first-run.md#the-checks).

## Could not install

**What it looks like.** The assistant, or the “Environment” card in Settings, says “Could not install” with the reason, under the installation log.

**Why.** Dockyard installs a fixed list of formulas with Homebrew and, if it is missing, Homebrew itself (see [Supply chain](security.md#supply-chain)). It fails without an internet connection, if you cancel the administrator password when installing Homebrew, if macOS doesn't trust its package or if `brew` fails (a half-updated Homebrew, permissions on its folder, disk space).

**What to do.**

1. Read the log: it is in the assistant and in `~/.dockyard/logs/setup.log`. The `brew` error usually says what is wrong.
2. “Retry” only does what is still missing: what was already installed is not repeated.
3. If `brew` is broken, try `brew doctor` in the terminal, fix it and check again.
4. What Dockyard installed can be updated later from Settings → “Environment” → “Update tools…”. It only updates what it installed itself.

What Dockyard installs depending on the mode: [First run](first-run.md).

## The Dockyard machine does not start

**What it looks like.** With the app open, the notice says “The Dockyard machine stopped” and, if it couldn't start it, “The Dockyard machine is not responding” with the reason, “Retry” and “View log”. In Settings, the “Dockyard machine” row in red.

**Why.** If the machine stops without you asking (the Mac ran out of memory, Colima failed), Dockyard starts it again once and starts the router and whatever was running again. If that fails, it doesn't try again until you press “Retry”. It usually fails for lack of free memory, or because the machine was deleted outside Dockyard.

**What to do.**

1. “View log” takes you to Settings, where the operation's log is (`~/.dockyard/logs/runtime.log`), with what Colima wrote.
2. Close apps that use a lot of memory and press “Retry”.
3. If it says the machine doesn't exist, open the assistant again (Settings → “Open the assistant”), which creates it again.

The machine and what you can do with it: [Docker](docker.md). How it works inside: [architecture/lifecycle.md](../architecture/lifecycle.md#if-the-dockyard-machine-stops).

## The machine does not accept the new resources

**What it looks like.** When you press “Apply…” in Settings → “Container runtime”, the operation fails with “Colima could not start the Dockyard machine with the new values, so it is back on the previous ones”.

**Why.** Applying restarts the machine: the projects, the add-ons and the router stop and start again. If it doesn't start with the new values (more memory than the Mac can give at that moment, for example), Dockyard goes back to the previous ones and the settings don't change. If it doesn't start with the previous ones either, the failure says “nor again with the previous ones, so it is stopped”.

**What to do.** Ask for less memory or close other apps and apply again. If the machine was left stopped, start it from Settings. A folder that cannot be shared (it is missing, or has a `:`) is refused with “The Dockyard machine cannot share…” before anything stops: remove it from the list and apply again. One that was already shared and is on an unplugged disk does not block the change. The disk can only grow: Colima doesn't let you shrink it. The ranges of each field: [Resources](docker.md#resources).

## A project on an external disk does not start

**What it looks like.** Starting the project fails with “Docker cannot see …: it is not among the folders its engine shares, so the containers would find it empty.”.

**Why.** Docker only sees the folders its engine shares. Your home folder and Dockyard's are always shared; an external disk is not.

**What to do.** Move the project to your home folder or share that folder: with the Dockyard machine, in Settings → “Container runtime” → “Add folder…”; with your Docker, in your engine's settings (see [Docker](docker.md)).

## Dockyard does not open at login

**What it looks like.** “Open Dockyard at login” is checked in Settings, but when you log in Dockyard doesn't appear in the menu bar. Or it opens with its window, as if you had opened it by hand.

**Why.** It is opened by a [LaunchAgent](../glossary.md#launchagent) of its own, `~/Library/LaunchAgents/mx.aydev.dockyard.login.plist`, which points to the app where it was when you checked the box. It doesn't open the app if you turned it off in System Settings → General → Login Items, if the app moved afterwards, or if macOS blocked it. It opens with the window if the file was edited by hand.

**What to do.**

1. Check in System Settings → General → Login Items that Dockyard is allowed.
2. Uncheck and check the box again in Dockyard's Settings: it rewrites the agent with the app's current path.
3. `launchctl print-disabled gui/$(id -u)` tells you whether macOS has it disabled (`disabled` or `true` next to its name).

How to turn it on: [Opening at login](everyday-use.md#opening-at-login).

## The router does not start

**What it looks like.** When you start the router or a project, the operation fails with “Could not start the router” followed by Docker's message (in the terminal, “The router could not be started”). Settings shows it under the “Router (Caddy)” row; if Caddy did start and then went down, “Log”, on that row, shows why.

**Why.** Almost always, another program is using port 80 or 443 on the computer: another web server (the nginx of Laravel Herd or Valet, Apache) or another container that publishes those ports. Docker's message usually talks about a port in use (`address already in use` or `port is already allocated`).

**What to do.**

1. Check who is listening on the port:

    ```bash
    sudo lsof -nP -iTCP:80 -sTCP:LISTEN
    sudo lsof -nP -iTCP:443 -sTCP:LISTEN
    docker ps --filter publish=80 --filter publish=443
    ```

2. Stop that program or that container and start the router again (Settings → “Start”, or `dockyard router up`).
3. If both have to coexist, change the router's ports in Settings → Preferences (“HTTP port” and “HTTPS port”; see [settings](settings.md)). The addresses will carry the port: `https://shop.localhost:8443`.

The ports that a registered project's compose file publishes don't count: Dockyard removes them when it brings it up. A compose file launched outside Dockyard, on the other hand, can take them.

How it works inside: [architecture/router.md](../architecture/router.md#the-stack).

## The browser warns about the certificate

**What it looks like.** “Your connection is not private” or similar when you open `https://<project>.localhost`.

Look at the “Local certificate authority” row in Settings → “Environment”:

| Settings says | What to do |
|---|---|
| “Not created yet. It is created with the first certificate.” | Turn on HTTPS in a project or press “Create CA”. Then, “Reload” on the router row (see below). |
| “Created, but macOS does not trust it yet.” | Press “Trust…” and accept the macOS password dialog. If you cancelled it before, the certificate was issued and only this step is left. |
| That macOS trusts it, and it still warns | See the causes below. |

Other causes:

- **Firefox** uses its own certificate store ([NSS](../glossary.md#nss)). “Trust…” also trusts the CA there if `certutil` is installed (Homebrew's `nss` formula); if not, the operation ends with a warning. Install it from Settings → “Environment”, press “Trust…” again and restart Firefox.
- **You just created the CA and the router didn't pick it up.** Creating it reloads the router. If Caddy rejected that reload, nothing that doesn't have its own certificate answers over HTTPS (projects without forced HTTPS, the add-ons' consoles, the [wildcard site](../glossary.md#sitio-comodin)): the warning shows in the terminal with `dockyard ca`, but Settings doesn't show it yet. Press “Reload” in Settings or run `dockyard router reload` to see the error.
- **Only the [Vite](../glossary.md#vite) assets fail**, with a TLS error and the page fine. Another server on the Mac listens on `[::1]` on the project's Vite port (an `npm run dev` outside Docker) and the browser talks to it. When the project starts, Dockyard warns about it with the port. Stop that server or change the Vite port in the compose file; generated compose files already use one from 15173 up (why: [architecture/dns.md](../architecture/dns.md#ipv4-and-ipv6)).
- **macOS doesn't accept the trust.** If it still doesn't trust it after “Trust…”, do it by hand: in Keychain Access, find “mkcert development CA” in the login [keychain](../glossary.md#llavero), open “Trust” and choose “Always Trust” for SSL.
- **You want to start from scratch, or the CA key may have leaked.** Renew the CA from Settings (“Renew…”) or with `dockyard ca rotate`, and restart the browser if it had the sites open.

How the CA is created, trusted, renewed and deleted: [The local CA and trust](https-and-domains.md#the-local-ca-and-trust). How it works inside: [architecture/https.md](../architecture/https.md#trusting-the-ca).

## A folder without a compose file cannot be added

**What it looks like.** The add dialog says “This folder needs a compose file” and doesn't let you press “Add project”; `dockyard link` and `dockyard check` fail with “This folder has no compose file, and Dockyard only generates one for Laravel, WordPress and Vite projects. Add a compose file to it.”.

**Why.** Dockyard only generates a compose file for Laravel, WordPress and Vite projects, and it doesn't recognize the folder as any of the three.

**What to do.** Add a `compose.yaml` to the folder and choose it again: Dockyard uses it as is. If it is a Laravel or Vite project, check that `composer.json` requires `laravel/framework` or that `package.json` has `vite` among its dependencies.

How to add a project: [Add a project](projects.md#add-a-project).

## The domain does not open what you expect

### “Project not registered”

**Why.** The router has no [site](../glossary.md#sitio) for that name.

**What to do.** Check the exact name with `dockyard list`: the domain is the [slug](../glossary.md#slug), which may not match the folder name. If the project is listed and it still doesn't open, `dockyard router sync` writes the sites again from the registry.

If the page says “Reserved name”, Dockyard uses that name and no project can have it: register the project with another one (`dockyard link --name=…`; see [projects](projects.md)).

### A Dockyard error page (502, 503 or 504)

**Why.** The router gets no answer from the project's web [service](../glossary.md#servicio). The page shows where it tried to go (the [upstream](../glossary.md#upstream)). If the error page is your app's, the router has nothing to do with it: the response goes through as is.

**What to do.**

1. Is the project started? `dockyard ps` in its folder. If it just started, the router retries for 5 seconds; wait and reload.
2. Does the app listen on the registered port? The service and the port are in the project's details; if the container listens on another one, change it there (see [projects](projects.md)).
3. Did you bring it up outside Dockyard? A `docker compose up` by hand doesn't apply Dockyard's [override](../glossary.md#override), so the service doesn't join the [shared network](../glossary.md#red-compartida) and the router doesn't find it. Use `dockyard up`, or `dockyard compose …` for any other subcommand: both apply the override.
4. Check `dockyard logs` in case the app fails on startup.

How it works inside: [architecture/router.md](../architecture/router.md#error-pages).

### `*.localhost` does not resolve

**What it looks like.** Settings marks the “.localhost names” row with a warning.

**Why.** macOS resolves any `*.localhost` to `127.0.0.1` on its own, without DNS. If it doesn't, something changed the system's resolution (a custom resolver or network profile). Dockyard doesn't touch it and doesn't need `/etc/hosts`.

The domains Dockyard uses: [HTTPS and domains](https-and-domains.md). How it works inside: [architecture/dns.md](../architecture/dns.md).

### A container cannot reach an add-on

**Why.** Only the services that Dockyard connects to the shared network reach the add-ons: the web service and the ones with `dockyard.host` or `dockyard.vite`. A queue or a *worker* doesn't.

**What to do.** Add the network to the service in the [custom override](../glossary.md#override-personalizado) (see [Custom override](customization.md#custom-override)). The host, the port and the credentials are in the add-on's panel or in `dockyard addon show <name>` (see [Connect a project](add-ons.md#connect-a-project)).

## npm or Composer has no permission

**Why.** `dockyard npm` and `dockyard composer` write as your user. If a container runs as `root` and looks at the same folder, as Vite does, npm fails with `EACCES` writing in `node_modules` and Composer with `touch(): Utime failed` or “Permission denied” in `vendor/`.

**What to do.** `dockyard doctor` says which services run like that.

- **Dockyard generated the compose file:** restart the project (`dockyard restart <name>`). When it starts, Dockyard runs Node as your user and gives you the `node_modules` volume, without deleting anything. If you changed the command of the Node service, give it a `user:` (see [The generated compose file](customization.md#the-generated-compose-file)).
- **The compose file is yours:** Dockyard doesn't change the user of your services. Add `user: "<uid>:<gid>"` and the variable `HOME: /tmp` to the one that runs as `root`, with what `id -u` and `id -g` give on your Mac. A `node_modules` volume that already exists still belongs to `root`: give it to your user with `docker run --rm -v <volume>:/v alpine chown -R <uid>:<gid> /v`.
- **You just deleted `vendor/` on the Mac:** the container can take a second to see it, and Composer says “does not exist and could not be created”. Run it again.

## Vite does not reload when you edit

**Why.** Colima doesn't tell the containers about the files you change on the Mac. Dockyard makes Vite look at them itself, in the compose files it generates and in the services of yours with the `dockyard.vite` label.

**What to do.**

- Restart the project (`dockyard restart <name>`), so Vite gets the change.
- If the compose file is yours, give the Vite service the `dockyard.vite: "true"` label, or add `CHOKIDAR_USEPOLLING: "1"` and `CHOKIDAR_INTERVAL: "300"` to its variables yourself.
- If your `vite.config` mentions `usePolling`, it decides: check that it turns it on.

To take less CPU, ignore `vendor/` (see [The generated compose file](customization.md#the-generated-compose-file)).

## Docker keeps volumes you no longer use

**Why.** Deleting an add-on without “Delete the data too” leaves its volume, on purpose, and removing a project with a generated compose file without stopping it leaves its volumes.

**What to do.** Delete them from Settings → “Leftover volumes” or with `dockyard volumes remove` (see [Leftover volumes](data-and-backup.md#leftover-volumes)). Only volumes that Dockyard knows are its own appear; the others are deleted with `docker volume rm`.

## Docker takes a lot of disk

**Why.** Docker keeps the images that are no longer used, for example those of an earlier version of Dockyard, and the cache of every build. Dockyard only deletes what it knows is its own: the previous thumbnails image when it builds the new one and, in [the Dockyard machine](docker.md#the-dockyard-machine), the build cache nobody used in a week. In your Docker it doesn't touch the cache, because it is also that of your other projects.

**What to do.** See what takes the space and delete what you don't use. The cache is made again on the next build, which will take longer:

```bash
docker system df                        # how much each thing takes
docker builder prune --filter until=168h  # the build cache unused for a week
docker image ls                         # the images; remove them with docker image rm
```

After updating to a version with smaller images, what is left over is Composer's images without `-alpine` (`serversideup/php:8.4.28-cli`, for example), and the base of the previous thumbnails image, which is in the build cache. If you use the Dockyard machine, put its [`DOCKER_HOST`](docker.md#from-the-terminal) before each command.

## An operation does not finish

**What it looks like.** A project or an add-on stays “in progress” and its buttons don't respond: while an operation is in progress, another one can't be launched on the same thing.

**Why.** The process is still working (a large image downloading, for example) or got stuck waiting for something. If it dies without notice, the app notices right away (after 15 seconds, if it died while starting) and marks it as failed with “The operation stopped unexpectedly. Check the log.”: an operation “in progress” has its process alive.

**What to do.**

1. Look at its log (the project's Activity tab, the add-on's “Log” section, or `~/.dockyard/logs/<operation>.log`, for example `project.shop.log`): if it moves, it is working.
2. If it doesn't move, cancel it (see [Cancelling an operation](everyday-use.md#cancelling-an-operation)). What it already did is not undone: launch the action again.

How it works inside: [architecture/operations.md](../architecture/operations.md).

## The `dockyard` command does not work

**What it looks like.** `dockyard: command not found`; the command says “The Dockyard app this command was installed from is no longer there”; or Settings, on the “dockyard command” row, says that the command points to a Dockyard that is no longer there, that it runs another copy of Dockyard or that it is from another version.

**What to do.** In Settings, “dockyard command” row, press “Install…” or “Reinstall…”. It installs it in `/usr/local/bin/dockyard` and asks for the administrator password. The command points to a specific installation of the app: if you move it, update it or switch copies, install it again. More in [Installing the command](cli.md#installing-the-command).

## The registry database gives an error

Projects, services and add-ons are in `~/.dockyard/dockyard.sqlite`, the [registry database](../glossary.md#base-del-registro). Four errors come from it (the terminal shows them in English, as here; the app, in its language):

| Message | Why | What to do |
|---|---|---|
| “Dockyard cannot read its database” | The file doesn't open or is damaged (a failing disk, a half-finished copy, a file that isn't a database). | Open the app: it shows a screen to restore a backup or start with an empty registry, and sets the damaged database aside without deleting it (see [Recovering the registry](data-and-backup.md#recovering-the-registry)). Meanwhile, the app can quit and stop the router, but not the projects or the add-ons: stop them with `docker compose down` if needed. |
| “This copy of Dockyard is older than its database” | The database was updated by a newer Dockyard than the one running the command. It happens if the `dockyard` command points to an old copy of the app or if you went back to an earlier version. | Update Dockyard or reinstall the command from Settings. To really go back to an earlier version you need a backup of the database from before the update (see [Restoring](data-and-backup.md#restoring)). |
| “Another Dockyard process is still updating the database” | Another process has been updating the database for more than 30 seconds, or died halfway. | Try again in a moment: the lock expires on its own after a minute. |
| `database is locked` | Another process kept the database busy writing for more than 5 seconds. It shouldn't happen; it is almost always a data folder on a network volume or in a synced folder. | Use a folder on a local disk (see [Folder in iCloud or on a network](data-and-backup.md#folder-in-icloud-or-on-a-network)). If it happens on a local disk, check the app's log ([Where to look first](#where-to-look-first)). |
