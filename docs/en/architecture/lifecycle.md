# App lifecycle

What happens from the moment Dockyard opens until it closes: the startup, the [supervisor](../glossary.md#supervisor) that keeps the windows up to date, the two ways of quitting and the [teardown](../glossary.md#teardown). It is for whoever touches `NativeAppServiceProvider`, `App\Desktop` or `dockyard:supervise`, and for whoever investigates why something keeps running after closing the app.

What the person using the app sees and can change is in the manual: [everyday use](../manual/everyday-use.md).

## Startup

`NativeAppServiceProvider::boot()` ([app/Providers/NativeAppServiceProvider.php](../../../app/Providers/NativeAppServiceProvider.php)) runs once, when [NativePHP](../glossary.md#nativephp) finishes starting [Electron](../glossary.md#electron):

Before anything else it **deletes a quit marker** left over from a previous session (`state/_quit.json`, see [Quitting](#quitting)): if the app died in the middle of quitting, the new supervisor must not close it nor the windows show it, even if something later in the startup fails. Then it sets the interface language and **checks that the Mac has macOS 15 or later** ([`MinimumMacOS`](../../../app/Desktop/MinimumMacOS.php)), the app's minimum version. NativePHP cannot set the package's minimum version and Electron opens from macOS 13 on, so, with an earlier macOS, a system dialog says which version it needs and the app closes without doing any of what follows. The version comes from `sw_vers` (`Host::macOSVersion()`); if it does not answer, the startup goes on.

1. **Brings the [registry database](../glossary.md#base-del-registro) up to date** (`DockyardDatabase::ensureMigrated()`), before the window asks for any page: the first time it creates its tables and, after an update, it runs the new [migrations](../glossary.md#migracion). If it fails, it writes it to the log and the startup goes on, so that the menu bar can quit and do the teardown (see [persistence.md](persistence.md#the-schema-and-the-migrations)). Before that it checks that the database can be read (`DockyardDatabase::problem()`); if not, it does not migrate it and the window opens on the recovery screen (see [persistence.md](persistence.md#a-database-that-cannot-be-read)).
2. **Deletes the compiled views** (`view:clear`). `native:run` copies the repo's `storage/` over the app's on every startup, with a new date, and Blade would consider a view compiled from an earlier version current.
3. **Creates the app menu** and **opens the main window** (`MainWindow::open(force: true)`), unless the app was opened at login: then it stays in the menu bar, without a window (see [Opening at login](#opening-at-login)).
4. **The [panel](../glossary.md#panel) in the browser.** In development, if enabled, it writes to the log the link to open the panel in a browser (see [interface.md](interface.md#only-the-apps-windows)).
5. **Creates the menu bar icon**, which opens the panel (`/menubar`, component `MenuBar\Panel`) and has a context menu with “Open Dockyard” and “Quit Dockyard”. The app keeps its icon in the Dock.
6. **Marks as failed the operations** whose process died with the previous session (`Operations::settleOrphans()`).
7. **Starts the supervisor**: `ChildProcess::artisan('dockyard:supervise')`, persistent (NativePHP starts it again if it goes down) and with `handlesOwnShutdown: true`. It does not wait for NativePHP to stop it: it ends on its own when the app stops answering (see [The supervisor](#the-supervisor)).
8. **Launches the automatic startup**, the `launch` [operation](../glossary.md#operacion) (`dockyard:launch`), if the database can be read, the [first-run assistant](../glossary.md#asistente) was completed and there is something to start (see [Automatic startup](#automatic-startup)). If not, it forgets the outcome of a `launch` from another session, so that the [launch layer](#the-launch-layer) does not show its failure; not while another process still holds its lock.

### The main window

**The first-run assistant.** While the assistant has not been completed (`onboarding_completed_at` in `config.json`) or the last `launch` left a mandatory check pending, the `EnsureOnboardingIsCompleted` middleware sends every section of the window to `/setup` ([`Onboarding\Assistant`](../../../app/Livewire/Onboarding/Assistant.php), pattern [“Step-by-step assistant”](../design/patterns.md#first-run-assistant)). Its state is kept by [`Onboarding`](../../../app/Dockyard/Environment/Onboarding.php). When it is finished, it records that it was completed, launches `launch` if there is something to start and goes back to Projects.

[`MainWindow`](../../../app/Desktop/MainWindow.php) opens the `main` window (1240×800, minimum 960×640, hidden title bar, remembers its position and size) or, if it is already open, focuses it and, if given an address, takes it there. It knows whether it is open from a marker in Laravel's cache, which the `ForgetClosedMainWindow` listener deletes when the `WindowClosed` event arrives. If the previous session ended abruptly, the open marker (and the focused one) is still there and “Open Dockyard” would only focus a window that does not exist; that is why the first thing `boot()` does is delete both.

**Closing the window does not close the app.** Dockyard stays in the menu bar, like Herd; “Open Dockyard” (the context menu or the panel) opens it again.

## Automatic startup

`launch` ([`Launch`](../../../app/Dockyard/Operations/Launch.php), launched by [LaunchCommand](../../../app/Console/Commands/LaunchCommand.php)) gets going what the app needs when it opens: Docker, the router and what is marked to start on open. It is an operation like the others: it has its log (`logs/launch.log`), it shows as running and it can be cancelled.

**When it is launched** (`Launch::isNeeded()`): if the router starts on open (`start_router_on_launch`), if there is any [project](../glossary.md#proyecto) or [add-on](../glossary.md#complemento) marked with [“Start when Dockyard opens”](../glossary.md#iniciar-al-abrir), or in managed mode, which always starts the machine. Without any of that, in external mode it is not launched.

```mermaid
flowchart TD
    B[NativeAppServiceProvider::boot] --> Q{"Readable database and<br>something to start?"}
    Q -->|No| N[Nothing is launched]
    Q -->|Yes| C{"Do the mandatory checks pass?"}
    C -->|No| CF["Fails: the window opens<br>the assistant at that check"]
    C -->|Yes| T{Teardown running?}
    T -->|Yes| TW[Waits for it, with a limit]
    T -->|No| D
    TW -->|Times out| F
    TW --> D{Does Docker answer?}
    D -->|No| W["Runtimes::wake():<br>opens it and waits for it, with a limit"]
    W -->|"Could not be opened or times out"| F[Fails: starts nothing]
    W -->|Answers| R
    D -->|Yes| R[Router, if it starts on open]
    R --> A[Marked add-ons]
    A --> P[Marked projects]
    P --> X{Did any fail?}
    X -->|Yes| F2["Fails and names them:<br>“Could not start shop, mysql.”"]
    X -->|No| OK[Finishes successfully]
```

1. **Checks the mandatory items** (`EnvironmentChecks::mandatory()`): in external mode, the Docker binary with Compose and Buildx; in managed mode, the machine's tools and that the machine exists. Compose, Buildx, Colima and mkcert, in addition, at their minimum version (`EnvironmentChecks::MINIMUM_VERSIONS`; which ones, in the [manual](../manual/first-run.md#what-gets-installed-in-each-mode)): Compose, for the override's `!override` and `!reset` tags; Buildx, the one Compose builds with; Colima, for `delete --data`. A formula's version is read from the Homebrew folder and that of a plugin of your Docker, from its `version`; one that cannot be read does not block. These are the [environment checks](../glossary.md#comprobacion-de-entorno) that do not wait for any slow process. If one fails, `launch` fails at once without starting anything and leaves that check pending: the window opens the assistant at the Install step, even if it had already been completed, and with the app windowless the system notification opens it there. If they pass, it clears a check left pending from another time.
2. **Waits for a running teardown** (the one from ⌘Q right before opening again), with a limit (see [Teardown](#teardown)). If the limit passes before it ends, it fails without starting anything: “Stopping everything did not end within :minutes minutes.”
3. **Makes Docker answer.** If it does not answer, it opens it according to the runtime in use and waits for it, at most `dockyard.launch.docker_timeout` (how long, in [Everyday use](../manual/everyday-use.md#when-dockyard-opens)); how each engine is opened is in [container-environment.md](container-environment.md#waking-docker-when-the-app-opens). If it could not be opened or does not answer in time, it fails without starting anything.
4. **Starts, in groups and in order:** the router (`router` operation, “Starting the router”), the marked add-ons and, last, the marked projects, because a project usually needs its database. Each one is its own operation, the same one its “Start” button launches, except that a project leaves the services the user stopped by hand stopped (`dockyard:resume`, see [projects.md](projects.md#stopping-a-single-service)): its card says “Starting…”, it can be cancelled, and what already had a running operation is not launched twice. Those in a group are launched at the same time and `launch` waits for all of them to finish before the next group.
5. **One that fails does not stop the others.** At the end, `launch` fails naming what was not started.

**Its steps.** While it prepares Docker, `launch` publishes the step in its operation's state. It is born already with the first one (`Launch::firstStep()`), written when it is launched, so that a window painted before its process starts already shows the layer. Then it changes it (`step`) and clears it when Docker answers. What each step says is in the [manual](../manual/everyday-use.md#the-launch-layer). The launch layer and the header of the menu bar panel read it, without launching processes.

**The system notification.** For `launch` only the failure is announced, and only if the window is not in front (see [operations.md](operations.md#when-it-finishes)). Clicking it opens the projects.

### The launch layer

[`LaunchLayer`](../../../app/Livewire/LaunchLayer.php) (pattern [“Startup”](../design/patterns.md#startup)) is a `modal` `variant="cover"` of the main window's layout, kept across pages with `@persist`:

- **It covers the window** when `launch` is preparing Docker (running and with a step) or failed, and Docker does not answer. What decides is Docker: if it answers, the layer does not appear, which is the normal case because quitting does not stop the Dockyard machine. It goes away on its own when Docker answers; the router and the marked items keep starting underneath, with their usual states.
- **It shows** the step of `launch`, or its reason if it failed, and its log. Its buttons and what each one does are in the [manual](../manual/everyday-use.md#the-launch-layer): retrying launches `launch` again, and continuing without Docker leaves the usual `docker-callout` notice while the startup continues in the background.
- It learns about changes through the supervisor's notice and, as a fallback, polls every 5 seconds.

### Opening at login

How it behaves for the user is in the [manual](../manual/everyday-use.md#opening-at-login). The “Open Dockyard at login” checkbox in Preferences uses [`LoginItem`](../../../app/Dockyard/Host/LoginItem.php), through `Dockyard` (`canOpenAtLogin()`, `opensAtLogin()`, `openAtLogin()`). NativePHP knows how to enable the system's [login item](../glossary.md#elemento-de-inicio), but not how to tell whether the app was opened that way, and without knowing it, it cannot open without a window. That is why Dockyard uses its own [LaunchAgent](../glossary.md#launchagent), which also does not require a signed app:

- **Enabling it** writes `~/Library/LaunchAgents/<app_id>.login.plist`, with `RunAtLoad` and only for the graphical session (`LimitLoadToSessionType: Aqua`), and enables it with `launchctl enable`. At login, the agent opens the app with `open --env DOCKYARD_LAUNCHED_AT_LOGIN=1 -a <app>`, which puts the variable in the app's environment. **Disabling it** deletes the file.
- **What the checkbox says:** the file exists and `launchctl print-disabled` does not report it as disabled, which is what System Settings → Login Items does when turning it off.
- **At startup,** `Dockyard::launchedAtLogin()` looks at the variable: with it, the app came from login and does not open the window. It arrives because Electron passes its environment to the PHP that serves the app (checked in NativePHP's code). It is read with `getenv()` when `LoginItem` is created, never with `config()`: the launcher sets it in the process's environment and no config file has it. It remains in the environment of the app and of what it launches until it closes: only the startup asks for it.
- **Only in the installed app.** Outside a `.app` (with `native:run`), `isSupported()` is false and the checkbox is disabled and says so: the agent would open the app by its path, which does not exist in development.

## The supervisor

`dockyard:supervise` ([SuperviseCommand](../../../app/Console/Commands/SuperviseCommand.php)) is a child process of the app that lives as long as it does. Each *tick* (500 ms; `--tick` changes it) calls `Supervisor::tick()` ([app/Desktop/Supervisor.php](../../../app/Desktop/Supervisor.php)), which hands the work to the classes in [app/Desktop/Supervision/](../../../app/Desktop/Supervision) and does seven things:

1. **Publishes what is running in Docker** to `state/_docker.json` (below), so that the windows do not have to ask it.
2. **Starts the Dockyard machine again** when it stops without Dockyard having asked (see [If the Dockyard machine stops](#if-the-dockyard-machine-stops)), except while quitting.
3. **Checks whether the sites answer** for the running projects and publishes it to `state/_sites.json` (see [The sites](#the-sites)).
4. **Broadcasts the changes** to the windows (below) and, after each change, **announces the operations that finished** with a system notification if the window is not in front (see [operations.md](operations.md#when-it-finishes)).
5. **Launches the capture of stale [thumbnails](../glossary.md#miniatura)**: every 60 seconds it looks whether any is due and only then launches the operation (see [thumbnails.md](thumbnails.md#when-it-is-captured)).
6. **Cleans the build cache of the Dockyard machine**, once a day (see [container-environment.md](container-environment.md#the-build-cache)).
7. **Carries out a quit requested from the menu bar** (see [Quitting](#quitting)).

A *tick* that fails is reported and the next one runs anyway: an error does not bring the supervisor down. However the loop ends, the supervisor lets go of what it holds (`Supervisor::stop()`) before it exits.

When it starts it also launches the [watchdog](#the-watchdog).

**When it ends.** At startup it looks for the process listening on the NativePHP API port (`nativephp-internal.api_url`), which is the app's (`Host::listenerOf()`, with `lsof`). Every 2 seconds it checks that this process is still alive (`Host::isRunning()`, with `posix_kill`); when it is not, it leaves the loop. It is not enough for the port to answer: while a native dialog is open, the app does not serve the port and is still alive. If it does not find it, it looks again in the following checks, up to five times in all: the app may not listen yet when the supervisor starts. If the process is not known (without `lsof`), it cannot tell and goes on until it is terminated. It also ends cleanly with SIGTERM, SIGINT or SIGHUP, which it traps with `pcntl`, an extension that the app's own PHP includes.

### Window synchronization

What Dockyard shows can change from anywhere: another window, the CLI, a background operation or Docker itself. [`ChangeWatcher`](../../../app/Desktop/ChangeWatcher.php) detects it in two ways:

- **Registry database.** It keeps its own connection to `dockyard.sqlite` open and asks it for [`PRAGMA data_version`](../glossary.md#data-version), which changes when another connection commits a write: projects, services and add-ons saved by any process, including the supervisor itself, which writes with another connection. If the database cannot be read, it does not count as a change and the connection is opened again on the next check. If the file is replaced (when recovering the registry), appears or goes away, it notices because its inode changes and counts it as a change even when the new one cannot be read; it closes its connection and also the one the supervisor reads and writes with, so both open on the new file. It does not create a missing file: that is left to the app or the CLI.
- **Files.** It computes a [fingerprint](../glossary.md#huella) (xxh3) of `config.json`, the CA and every file in `state/`, `custom/`, `composes/`, the certificates, the sites and their applied directives. It compares the content, not the date: rewriting an identical file is not a change. So as not to read them all twice a second, a file whose date and size did not change keeps the hash of its last read; only the one that changed is read. Since the date counts whole seconds, a file written in the same second it was read is read again until that second passes: it could change again without either the date or the size moving. Thumbnails are compared only by date and size. The logs, the [overrides](../glossary.md#override) and the `Caddyfile` are not included.

What changes in Docker comes in through the files: the Docker state the supervisor publishes (below) is in `state/`, so the fingerprint sees it. The supervisor publishes it, like the result of the [sites](#the-sites), before comparing the fingerprint, and the change is broadcast in the same *tick*.

```mermaid
sequenceDiagram
    participant C as CLI / operation / Docker
    participant D as dockyard.sqlite
    participant H as ~/.dockyard
    participant S as Supervisor (every 500 ms)
    participant N as NativePHP
    participant V as Windows and panel
    C->>D: saves the shop project (commit)
    C->>H: writes router/sites/shop.caddy
    S->>D: PRAGMA data_version
    D-->>S: changed
    S->>H: did the fingerprint change?
    S->>N: event(new StateChanged)
    N->>V: native:App\Events\StateChanged
    V->>V: each component renders again
```

On a change, the supervisor fires `App\Events\StateChanged` (`ShouldBroadcastNow`, channel `nativephp`). There is no *broadcasting* server (`BROADCAST_CONNECTION=null`): NativePHP forwards the event to every window on its own, and each component that uses `InteractsWithDesktop` listens to it as `native:App\Events\StateChanged` and renders again (see [interface.md](interface.md#when-it-updates)). At most one event goes out per second; the changes that arrive in the meantime are merged into the next one. If sending fails, the change stays pending and goes out again once that second passes.

The first check takes the baseline and notifies every window once: a window that opened before the supervisor would have missed what changed in between (the `launch` the app just launched). Changes count from the second one on.

### The Docker state

[`DockerStatusPublisher`](../../../app/Desktop/DockerStatusPublisher.php) keeps `state/_docker.json` up to date ([`SharedDockerStatus`](../../../app/Dockyard/Docker/SharedDockerStatus.php)): whether Docker answers and the containers of each [Compose project](../glossary.md#proyecto-de-compose), with the same fields `docker ps` gives. The underscore separates it from the operations' files, like `_quit.json`.

- **When it lists.** It keeps a `docker events` open, filtered to container events (create, start, die, destroy, pause, unpause, rename), and lists again with `docker ps` at startup, with each event, when `docker events` ends (Docker went down) and when it reconnects, which it tries every 10 seconds. It also lists once a minute: the uptime (“Up 3 minutes”) and the state of the *healthchecks* change without an event. The `docker events` process keeps everything it prints and Laravel does not allow emptying it, so after 64 KB it replaces it with another one and lists again to cover what happened between the two.
- **While a container is recreated.** Compose first creates the new one, with the id of the old one before its name (`<id>_shop-web-1`), and gives it its own name once the old one has ended, which can take 10 seconds or more. Meanwhile both belong to the same service; the new one is left out until the old one is gone, so the service does not show twice and the project does not look “Partial”.
- **Without blocking.** `docker ps` runs in the background and the supervisor collects it in the following *ticks*. If it takes more than 15 seconds, it terminates it and counts it as a failure: a hung Docker does not delay the supervisor's other tasks. If Docker was answering, a single failure (usual when the Mac wakes up) is not enough: it lists again after 10 seconds and only publishes that Docker does not answer if that one fails too. That way a passing hiccup neither shows the warning nor starts the machine recovery.
- **Only if it changes.** It compares with what the file already says and does not rewrite it if it is the same: every write refreshes every window.
- **When it is valid.** The supervisor holds the [lock](../glossary.md#candado-de-archivo) `state/_docker.lock` while it publishes. The system releases it when the process ends, however it ends, so with the app closed or the supervisor dead the file is stale and whoever reads it asks Docker. If there are two supervisors, only the one holding the lock publishes.

**What was running.** Every time Docker answers, it also saves in `state/_last-running.json` the Compose projects with some container running or that keeps restarting (`SharedDockerStatus::lastRunning()`). The machine recovery uses it.

### If the Dockyard machine stops

In managed mode, when the published state goes from “answers” to “does not answer” without Dockyard having asked for it, the supervisor requests a recovery (pattern [“If the machine stops”](../design/patterns.md#if-the-machine-stops)). [`MachineRecovery`](../../../app/Dockyard/Runtime/MachineRecovery.php) decides whether it is a drop (`isDrop()`): the machine was not stopped from Dockyard (the `state/_machine-stopped` marker that `stop` leaves is not there) and no operation that stops or starts it on its own is running (`runtime`, `teardown`, `launch` or `setup`), nor a quit.

- **One attempt per drop.** It launches the `runtime` operation with the internal `recover` action (“Starting the Dockyard machine again”): it starts the machine and then, each as its own operation and in the order of `launch`, the router and the add-ons and projects that were running according to `_last-running.json` (`MachineRecovery::startAgain()`). The services the user stopped by hand stay stopped.
- **If it fails,** the views' `docker-callout` notice gives the reason with “Retry” and “View log”. There are no more automatic attempts until the user retries or Docker answers again.
- **In external mode** there is no recovery: the notice asks the user to start their Docker.

`startAgain()` is also used by changing the machine's resources and updating the tools, which restart it (see [container-environment.md](container-environment.md)).

**Who reads it.** Only the windows: in an HTTP request, `Docker` receives `SharedDockerStatus` and `available()` and `containersByComposeProject()` come from the file while it is valid. If it is stale, a `docker ps` answers both and the answer is kept for the request. `freshContainersByComposeProject()` and `containersByComposeProjectOrFail()` always ask Docker, also in the windows. The CLI and the [operations](operations.md) do not read it: the CLI can be used with the app closed, and what an operation decides cannot wait for the supervisor to catch up.

### The sites

[`SiteCheckSchedule`](../../../app/Desktop/Supervision/SiteCheckSchedule.php) checks whether the sites of the running projects answer and publishes it to `state/_sites.json` ([`SiteChecks`](../../../app/Dockyard/Projects/SiteChecks.php)), so that no window has to request a site: the app serves one request at a time, and a site that takes long to answer would hold up every click.

- **Which ones.** The projects with some container running, or that keeps restarting, according to the published Docker state. One that just started is checked within the next second. The result of a project that stops or is removed is deleted, and that of all of them while Docker does not answer.
- **How often.** Every 30 seconds while the site answers and every 5 while it does not. After two minutes in a row without answering it goes back to 30 seconds, so as not to start a PHP every few seconds while the app stays open in the menu bar.
- **Without blocking.** It launches a child process, `dockyard:probe <slugs>` (`Operations::startArtisan()`), that requests every due site at once (`SitePreview::probeMany()`, with the same rules as a single check) and prints the result as JSON. The supervisor collects it in the following *ticks*, like the Docker listing. Only one batch runs at a time; if it takes more than 10 seconds, it terminates it and its sites count as “could not be checked”.
- **Only if it changes.** The file is written again only when the result of a site changes (whether it answers, the status code, whether it could be checked), not when only the error text changes, which is different on every attempt. Each entry keeps since when that result holds (`since`), not the time of the last check: that way the windows do not all refresh every 30 seconds.
- **When it is valid.** Like `_docker.json`, only while the supervisor holds `state/_docker.lock`, and only the supervisor that holds it checks. On startup, the file left by the previous session is narrowed on the first look to the running projects.

## Quitting

There are two paths, and both end in the teardown unless the `teardown_on_quit` setting is disabled.

```mermaid
sequenceDiagram
    actor U as User
    participant A as App (Electron + PHP)
    participant S as Supervisor
    participant W as Watchdog
    participant T as teardown operation
    rect rgba(128, 128, 128, 0.1)
    Note over U,T: Quitting from the menu bar
    U->>A: “Quit” in the panel or “Quit Dockyard”
    A->>A: Quit::request(): writes state/_quit.json, “Quitting…”
    S->>S: sees the marker
    S->>T: dispatch('teardown')
    Note over A: the windows show the progress
    T-->>S: successful
    S->>A: App::quit()
    A-->>W: the app's process ends
    Note over W: there is a quit marker: does nothing
    end
    rect rgba(128, 128, 128, 0.1)
    Note over U,T: ⌘Q, the Dock, logging out or a crash
    U->>A: ⌘Q
    A-->>A: closes at once
    A-->>W: the app's process ends
    W->>T: dispatch('teardown')
    Note over T: runs with the app already closed
    end
```

### From the menu bar

The “Quit” button of the panel and “Quit Dockyard” in the context menu (event `QuitClicked`, listener `RequestQuit`) call [`Quit::request()`](../../../app/Desktop/Quit.php):

- If `teardown_on_quit` is disabled, or there is nothing to stop (`Dockyard::hasAnythingToTearDown()`: Docker does not answer, or there are no registered [projects](../glossary.md#proyecto) or add-ons with containers and the router is stopped), the app quits at once.
- If not, it writes the quit marker `state/_quit.json` and puts “Quitting…” next to the menu bar icon. While the marker exists, the menu bar panel and the router status in the sidebar show it and disable their buttons. The marker keeps when it was requested (`requested_at`) and expires after five minutes (`Quit::EXPIRES_AFTER_SECONDS`), longer than the supervisor waits for the teardown and for the app to quit: a marker left by a supervisor that died no longer counts, and quitting again writes it again. A marker without its time does not count.

The supervisor sees the marker on its next *tick* and:

1. launches the `teardown` operation, which the windows show as running;
2. when it succeeds, calls `App::quit()`;
3. if the teardown fails, runs past its deadline or the app does not close in time after asking (`MenuBarQuit::TEARDOWN_TIMEOUT_SECONDS` and `EXIT_TIMEOUT_SECONDS`), **cancels the quit**: it deletes the marker, removes “Quitting…” and notifies it. The app stays open. What the user sees is in the [manual](../manual/everyday-use.md#closing-and-quitting).

### ⌘Q, the Dock, logging out or a crash

These close the app at once: there is no time to stop anything before, and a crash warns no process of the app. The [watchdog](../glossary.md#watchdog) solves it.

### The watchdog

`Supervisor::guard()` ([AppWatchdog](../../../app/Desktop/Supervision/AppWatchdog.php)) launches, when the supervisor starts, a detached process with `Operations::detach()` (its own [process group](../glossary.md#grupo-de-procesos), so it survives the app closing; log in `logs/watchdog.log`, which is cut to its last 64 KiB when it is launched, `AppWatchdog::LOG_BYTES`). It is the `dockyard:watchdog <pid>` command ([WatchdogCommand](../../../app/Console/Commands/WatchdogCommand.php)), which:

1. waits for the app's process to end, the one listening on the API port, checking it with `Host::isRunning()` every second (`--tick` changes it);
2. calls `Supervisor::shutdown()`.

It watches the process, never the port: a native dialog open for about a minute and a half is enough for the port to stop accepting connections with the app alive. If the process is not known (without `lsof`), the supervisor does not launch a watchdog and says so in its output; if a later lookup finds it, it launches it then.

There is a single watchdog per app. While it watches it holds the [lock](../glossary.md#candado-de-archivo) `state/_watchdog.lock` with the app's PID in it. `guard()` launches no other one if it already launched it or if the lock says someone already watches that process (a supervisor that NativePHP started again), and a watchdog that finds the lock taken for the same process leaves without doing anything.

`Supervisor::shutdown()` launches the `teardown` operation in the background, unless the quit marker exists (quitting from the menu bar already stopped everything, or is doing it) or `teardown_on_quit` is disabled. The teardown runs with the app already closed.

Outside the app (without `nativephp-internal.running`) there is no process to watch: the supervisor does not launch a watchdog either.

## Teardown

`Dockyard::teardown()` ([app/Dockyard/Dockyard.php](../../../app/Dockyard/Dockyard.php)):

1. Cancels a running `launch` (`Launch::cancel()`), also with Docker not answering: it is a separate operation and survives the app closing, so, if it kept waiting for Docker, it would start the router and the marked items right after the teardown. The operations it already launched are not cancelled: what they start is stopped by the following steps.
2. If Docker does not answer, it does nothing more.
3. Gathers the [Compose projects](../glossary.md#proyecto-de-compose) of the **registered** projects and add-ons that have containers, in any state. A Compose project Dockyard does not know is never touched.
4. Stops them in parallel with `Docker::downMany()` (the steps of `composeDown()`: a single list of containers by label and, each step for all of them at once, one process per project, `docker stop --timeout 5`, `docker rm --force --volumes` and `compose down --remove-orphans`), so that it fits in the little time there is when quitting and no anonymous volumes are left (see [compose.md](compose.md#generated-compose)). If a project's process runs past its timeout, that project counts as not stopped and the others, and the router, are still stopped.
5. Stops the router (`router down`).

With an unreadable registry database, `dockyard:teardown` runs anyway, but it cannot know which projects and add-ons belong to Dockyard: it stops only the router and leaves a [warning](operations.md#warnings) that the others are still running. The supervisor also runs without the database, so “Quit” in the menu bar and the watchdog keep working.

`dockyard:teardown` reports on each Compose project and fails if any did not stop. It does not delete volumes or records: when a project or an add-on is started again, it picks up where it was. When the app opens, `launch` starts the router and what is marked with “Start when Dockyard opens” again; the rest is started by hand.

**Reopening right after quitting.** If the app is opened again while the ⌘Q teardown is still running, the startup would stop what it starts right after starting it. That is why `launch`, and also `dockyard:router up`, wait for a running `teardown` operation to finish (`TEARDOWN_WAIT_SECONDS`; how long, in [Everyday use](../manual/everyday-use.md#when-dockyard-opens)).

**The Dockyard machine keeps running.** In [managed mode](../glossary.md#modos-del-entorno), the teardown stops the containers but not the machine, so as not to wait for it to boot every time: when the app opens again, Docker already answers. It is stopped by hand (see the [manual](../manual/docker.md#start-stop-and-restart) and [container-environment.md](container-environment.md#what-you-can-do-with-it)). What stops when quitting, as the user sees it, is in [Closing and quitting](../manual/everyday-use.md#closing-and-quitting).

## Settings involved

Their default values are in the [manual](../manual/settings.md#preferences).

| Setting | Effect |
|---|---|
| `start_router_on_launch` | `launch` starts the router when the app opens. |
| “Start when Dockyard opens” of each project and add-on (`start_on_launch`, in the [registry database](../glossary.md#base-del-registro)) | `launch` starts it when the app opens. |
| “Open Dockyard at login” (the LaunchAgent, not `config.json`) | macOS opens the app at login, without a window. |
| `teardown_on_quit` | Stops everything when quitting, by either of the two paths. Disabled, the projects keep running with the app closed. |
| `thumbnail_interval` | With 0, the supervisor launches no captures. |
