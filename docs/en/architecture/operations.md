# Background operations

How Dockyard launches slow actions (starting a [project](../glossary.md#proyecto), issuing a certificate, stopping everything) without blocking the window, where it keeps their state and their log, how it knows whether they are still alive and how the interface reads them. It is for whoever adds a slow action or investigates an [operation](../glossary.md#operacion) that got stuck “in progress”.

What the person using the app sees and can change is in the manual: [everyday use](../manual/everyday-use.md).

## Why

A `docker compose up` can take minutes: it downloads images and builds. If it ran inside the [Livewire](../glossary.md#livewire) request, the window would stay frozen the whole time. That is why every slow action runs in a separate process, a `php artisan dockyard:…` detached from the app, and the interface only reads what that process leaves on disk. There are no Laravel queues: that is why `nativephp.queue_workers` is empty and the app starts no *worker*.

The pieces live in [app/Dockyard/Operations/](../../../app/Dockyard/Operations/):

| Piece | What it is |
|---|---|
| [`Operations`](../../../app/Dockyard/Operations/Operations.php) | Launches the processes, says whether they are still alive and is the only piece the rest uses: it keeps the state and the log with the next two pieces. |
| [`OperationStore`](../../../app/Dockyard/Operations/OperationStore.php) | Reads, writes and deletes the state files as they are, without checking whether the process is alive. It remembers the operations this process forgot, so as not to write their result back. |
| [`OperationLog`](../../../app/Dockyard/Operations/OperationLog.php) | Starts, extends, reads from the end and deletes each operation's log (see [The log](#the-log)). |
| [`OperationKey`](../../../app/Dockyard/Operations/OperationKey.php) and [`OperationType`](../../../app/Dockyard/Operations/OperationType.php) | The [key](../glossary.md#clave-de-operacion) of an operation: its type and, if it has one, its subject. |
| [`OperationLabel`](../../../app/Dockyard/Operations/OperationLabel.php) | The catalog of labels (“Starting”, “Issuing the certificate”…) and of the sentences with their outcome. |
| [`OperationState`](../../../app/Dockyard/Operations/OperationState.php) | What is known about an operation, read from its state file. |
| [`Slow`](../../../app/Dockyard/Operations/Slow.php) | The attribute that marks the `Dockyard` methods that can take minutes (see [The rule](#the-rule)). |

The commands are written by [`DockyardCommand`](../../../app/Console/Commands/DockyardCommand.php), the base of every `dockyard:*`.

## Keys

Every operation has a key. There can only be one operation running per key: a project is not started while it is stopping.

| Key | Command | Who launches it |
|---|---|---|
| `project:<slug>` | `dockyard:up`, `down`, `restart`, `resume`, `service`, `secure` (also with `--off` or `--regenerate`), `apply`, `update`, `rename`, `unlink` and `link`, with `-- <slug>` or `-- <folder>` | The project list (also several at once, with its [bulk actions](../design/patterns.md#bulk-actions): one operation per project), its detail view and the menu bar panel |
| `thumbnail:<slug>` | `dockyard:snapshot -- <slug>` | “Capture now”, in the project view (see [thumbnails.md](thumbnails.md#when-it-is-captured)) |
| `thumbnails` | `dockyard:snapshot --all --stale` | The [supervisor](../glossary.md#supervisor), only when some thumbnail is due |
| `addon:<key>` | `dockyard:addon -- up`, `down`, `restart`, `reset` or `remove <key>`; `dockyard:db [--user=] -- create` or `remove <key> <database>` | The [add-ons](../glossary.md#complemento) page and the menu bar panel |
| `addon:<name>` | `dockyard:addon --name= --tag= [--port=] [--start] -- create <type>` | “Add add-on” on the add-ons page. The add-on's key is not known until Docker answers, so the operation goes by its name |
| `router` | `dockyard:router up`, `down` or `sync` | Settings, the sidebar, the menu bar panel and the app's startup |
| `teardown` | `dockyard:teardown` | Settings, the menu bar panel, the supervisor and the [watchdog](../glossary.md#watchdog) (see [lifecycle.md](lifecycle.md#quitting)) |
| `ca` | `dockyard:ca`, `dockyard:ca -- trust`, `untrust`, `rotate` or `remove` | “Create CA”, “Trust…”, “Remove trust”, “Renew…” and “Delete…” in Settings (see [https.md](https.md#in-settings)) |
| `volumes` | `dockyard:volumes remove -- <volume>…` | “Delete…” and “Delete all…” in “Leftover volumes”, in Settings (see [add-ons.md](add-ons.md#lifecycle)) |
| `cli` | `dockyard:install-cli` | “Install” in Settings (see [cli.md](cli.md#installing-it)) |
| `runtime` | `dockyard:runtime start`, `stop`, `restart`, `recover`, `configure`, `use` or `delete` | The “Container runtime” card in Settings and the Docker notice in managed mode (see [container-environment.md](container-environment.md#what-you-can-do-with-it)) |
| `launch` | `dockyard:launch` | The app's startup and “Retry” in the launch layer. It in turn launches the `router`, `addon:<key>` and `project:<slug>` operations of what it starts (see [lifecycle.md](lifecycle.md#automatic-startup)) |

- **Type and subject.** `project`, `addon` and `thumbnail` carry a subject; the rest do not. The subject must be a [slug](../glossary.md#slug) and can be neither missing nor extra: `OperationKey` throws an exception before touching the disk, so a key is never a path.
- **The name of its files** (`fileName()`) replaces the colon with a dot: `project.shop`, `router`. That way a project called `router` does not clash with the router's operation.
- **Reading a key** from a text or a file name: `OperationKey::parse()`, `tryParse()` and `fromFileName()`. Whatever is not understood is ignored.

## Labels

`OperationLabel` is an enum with one English sentence per operation (“Starting”, “Issuing the certificate”…). That sentence is what is stored in the state and the key it is translated with when shown, through `lang/es.json`. `translated()` returns the translation. An operation on a single service of a project or a single database of an add-on also keeps its name (`target`), and `translated()` names it: “Stopping queue”, “Creating the database blog”.

`outcome()` gives the outcome sentence, with the subject: “Started shop”, “Could not start shop”, “Stopped queue of shop”. Without `target`, as in a state an earlier version wrote, it says “a service” or “a database”. The system notification uses it (see [When it finishes](#when-it-finishes)). The sentences are in [content.md](../design/content.md#system-notifications).

## How it is launched

```mermaid
sequenceDiagram
    participant V as Window (Livewire)
    participant O as Operations
    participant D as ~/.dockyard
    participant P as php artisan dockyard:up
    V->>O: operate(project:shop, Starting, ['dockyard:up', '--', 'shop'])
    O->>D: takes state/project.shop.lock for a moment
    O->>D: logs/project.shop.log with one line: [12:00:00] Starting
    O->>D: state/project.shop.json: running, label, started_at, notify
    O->>P: sh -c with set -m and nohup (detached)
    O->>D: releases the lock
    V-->>V: toast “Starting shop…”
    P->>D: claim(): takes the lock and saves its PID
    P->>D: its output is appended to the log
    P->>D: finish(): successful and message
    P->>D: on exit, the system releases the lock
```

1. **`InteractsWithDesktop::operate()`** ([app/Livewire/Concerns/InteractsWithDesktop.php](../../../app/Livewire/Concerns/InteractsWithDesktop.php)) calls `Operations::dispatch()` with `notify: true`, which says whether it launched the process. If it did, it shows a toast with the label and, if one is passed, the subject (“Adding shop…”), and tells `OperationOutcomes` so that it gives the outcome when it finishes (see [When it finishes](#when-it-finishes)). If it launched nothing because the operation was already running, it says nothing: the view already shows it. If a terminal command prevented it, it shows the failure that `dispatch()` wrote in a `danger` toast. Starting, stopping or restarting a project, an add-on or the router goes through `controlProject()`, `controlAddon()` and `controlRouter()`, which ask [`OperationRequest`](../../../app/Dockyard/Operations/OperationRequest.php) for the command: it is the only place that says which command runs each of those operations, and Dockyard's startup and the machine's recovery take it from there too. Starting, stopping or restarting a single service is an operation of its project: `serviceCommand()` gives its command, with the labels `StartingService`, `StoppingService` and `RestartingService`.
2. **`dispatch()`** takes the key's [lock](#the-lock) while it writes, so that two simultaneous launches do not start two processes. If it does not get it, it launches nothing: operations are not queued.
   - If the operation is already running, it leaves it as it is.
   - If the lock is held by a process that is not an operation (a command typed in the terminal), it writes the operation as failed with the `Operations::busy()` message, so that the interface says why nothing happened.
3. If it gets it, it rewrites the log with a single line (the time and the label; the previous run's log is lost), writes the running state and launches the process with **`detach()`**: `sh -c 'set -m; nohup "$@" >>"$log" 2>&1 </dev/null & echo $!'`.
   - `set -m` gives it its own [process group](../glossary.md#grupo-de-procesos). When quitting with ⌘Q the system sends the signal to the app's whole group, and the operation is not in it: that is why the [teardown](../glossary.md#teardown) the watchdog launches finishes even if the app has already closed. It is also what allows [cancelling](#cancelling) it along with everything it launched.
   - `nohup` and `</dev/null` detach it from the terminal and from the app's input.
   - The log is created beforehand with `PrivateFile` (`0600`); if the shell's `>>` created it, it would come out with the normal `umask`, readable by other users.
   - The process receives `DOCKYARD_HOME` and `HOME` explicitly, in addition to the app's environment: some servers, such as `artisan serve`, remove `HOME`, and without it it would not find the registry or the [Docker context](../glossary.md#contexto-de-docker).
   - If the shell returns no PID, the process did not start: `dispatch()` leaves the operation as failed ("The background process could not be started.") and returns `false`, as when it launches nothing.
4. **The `--operation=<key>` option** goes right after the command name. That way the arguments can end in `--`, and a value starting with a dash is read as an argument, not as an option.
5. **`DockyardCommand::execute()`**, on seeing `--operation`, takes the operation's lock with `Operations::claim()` (it waits up to 5 seconds for `dispatch()` to release it) and saves its PID in the state and in the lock's file. It holds it until it finishes. If another process holds it, the command ends there and leaves the operation as failed with `busy()` (`Operations::refuse()`), unless the state says running with a PID: that is the process that did take it, and the state is its own.
6. Then it brings the [registry database](../glossary.md#base-del-registro) up to date (see [persistence.md](persistence.md#the-schema-and-the-migrations)). If it cannot, the command ends and leaves the operation as failed with the reason.
7. **`DockyardCommand::perform()`** runs the work and reports the outcome with `Operations::finish()`: `successful`, a message (the one the work returns or, if it fails, the exception's) and the [warnings](#warnings) the domain left. It translates the expected errors (`DockyardException`, `InvalidComposeException`) into a clean message and lets Laravel log the unexpected ones.

The command's output goes to the log as is. `Docker` removes Compose's colors and animated progress outside a terminal (see [overview.md](overview.md#docker)), so the log is plain text.

### What stays in the request

What can be validated without touching Docker is checked inside the request, before launching anything, so that the error appears in the dialog that asked for it:

| Action | What it checks first |
|---|---|
| Adding a project | The folder and its compose file (`Dockyard::preview()`), and whether “Overwrite” or the project's own compose file has to be confirmed |
| “Change domain” | The new name (`Dockyard::assertCanRename()`) |
| Adding an add-on | The name, the version and the port (`Dockyard::assertCanCreateAddon()`) |
| Saving Overview (name, web service and port) | The form's rules |
| Saving a service (Services tab) | The port and the host chosen (`Dockyard::assertCanConfigureService()`) |

If the check fails, the dialog stays open with the error and nothing is launched. The command checks everything again when it runs: something may have changed in between.

Still inside the request are the actions that touch neither Docker nor wait for the user: saving Settings, saving the compose file or an add-on's changes (which, if needed, then launch their operation), opening a file in the editor and recovering the registry database.

### The rule

The `Dockyard` methods that can take minutes carry the `#[Slow]` attribute: Docker downloading or building, or a system dialog waiting for the user. An architecture test ([tests/Feature/ArchitectureTest.php](../../../tests/Feature/ArchitectureTest.php)) checks that no Livewire component, desktop class, controller, `app/View` class or listener calls them: the interface launches the command that does it as an operation.

## The state

`~/.dockyard/state/<file>.json`, written [atomically](../glossary.md#escritura-atomica) with `JsonFile`:

| Field | What it is |
|---|---|
| `running` | Whether it was written as running |
| `label` | The label, the English sentence from `OperationLabel` |
| `started_at`, `finished_at` | Dates in the exact `Y-m-d\TH:i:sP` format (for example `2026-12-10T10:44:44+00:00`), the one `toIso8601String()` writes; any other format reads as no date |
| `pid` | The process's PID, which `claim()` saves when it takes the lock |
| `notify` | Whether it was launched from the app and its outcome has to be announced (see [When it finishes](#when-it-finishes)) |
| `successful`, `message` | The outcome, when it finishes. The message is stored as an English template with its parameters (`Support\Message`), so the interface reads it in its language when showing it and the CLI, in English (see [translations](../guides/translations.md#domain-messages)) |
| `cancelled` | Whether it was cancelled; a cancelled one neither succeeded nor failed |
| `warnings` | The [warnings](#warnings) of an operation that succeeded, like the message: one template per warning |
| `target` | The service or the database it acts on, when it is a single one (`dispatch(target:)`) |
| `step` | The step it is at, as a template, while it runs; only `launch` uses it, which receives it when launched (`dispatch(step:)`) and changes it with `Operations::step()`; it is cleared when it finishes |

`OperationState::fromArray()` leaves out whatever it does not understand: a damaged file is read as if there were no operation.

```mermaid
stateDiagram-v2
    [*] --> Running: dispatch()
    [*] --> Failed: dispatch() with the lock held by the CLI
    [*] --> Failed: dispatch() unable to start the process
    Running --> Successful: finish(true)
    Running --> Failed: finish(false)
    Running --> Failed: the lock was released without a report
    Running --> Cancelled: cancel()
    Successful --> Running: dispatch()
    Failed --> Running: dispatch()
    Cancelled --> Running: dispatch()
    Successful --> [*]: forget()
    Failed --> [*]: forget()
    Cancelled --> [*]: forget()
```

### The lock

`~/.dockyard/state/<file>.lock` is a [file lock](../glossary.md#candado-de-archivo) (`FileLock`, with `flock`). The operation's process holds it while it runs, and the system releases it when it ends, however it ends. That is why it tells whether an operation is still alive better than a PID, which the system can later give to another process.

The lock is taken **non-inherited** (close-on-exec): the processes the operation launches, `docker compose` or a daemon, do not receive the open file, so none of them can keep the lock after the PHP process dies. `claim()` and `hold()` take it that way. `claim()` also writes the process's PID in the lock's file, and that PID can only be read while someone holds the lock; when another process takes the lock, the file starts empty.

- **`state()`** reads the state. If it says “running” and the lock is free, the process died without reporting: it returns the operation as failed (“The operation stopped unexpectedly. Check the log.”). **Reading never records a result**; a damaged state file is only set aside as `.damaged`.
- **At startup.** A freshly launched process does not have the lock yet. While the state has no PID and started less than 15 seconds ago (`STARTUP_SECONDS`), a free lock does not mean it died.
- **An orphaned “running” state** is written as failed by `hold()` when it takes the lock (the CLI), without waiting for anyone to read it; in `dispatch()` the new state replaces it right away.
- **`settleOrphans()`** writes as failed those that died without reporting, for example because the Mac restarted. `NativeAppServiceProvider` calls it when the app starts.
- **`hold()`** takes the lock to act on the subject without an operation: the CLI uses it (see [From the CLI](#from-the-cli)). It returns null if the operation is running or if another process holds it.
- **`claim()`** takes it for the process that runs the operation (see [How it is launched](#how-it-is-launched), step 5).

The lock needs no extensions; [cancelling](#cancelling) does: it sends the signals with `posix`. The PHP that ships with [NativePHP](../glossary.md#nativephp) does not have it, so the packaged app carries its own with `posix` and `pcntl` (see [packaging](../guides/packaging.md)).

### Other reads

- **`states()`** returns the state of every operation on disk, by key. The provisional cards use it (see [What does not exist yet](#what-does-not-exist-yet)), and so does the supervisor's notice.
- **`forget()`** deletes the state and the log. The lock file stays: another process may hold it, and if the file disappeared, a third one would create a new one and take a second lock on the same operation while the first still runs. The domain uses it when removing a project (its operations and those of its thumbnail), when changing its domain (those of the old slug), when overwriting one with `--force` (all of them; only those of its thumbnail when the registration runs as the operation of the same slug, the app's: forgetting it would take away its result and warnings) and when deleting an add-on, from the app or from the CLI: only its lock file is left in the home (see [persistence.md](persistence.md#what-is-deleted-and-when)). If the one forgetting is the operation itself (removing a project), `finish()` no longer writes: it does not recreate what it just deleted.
- **`wait()`** waits for an operation to finish, checking every half second. `dockyard:router up` and `launch` use it to wait for a running teardown (see [lifecycle.md](lifecycle.md#teardown)), and `launch` to wait for each operation it launches.

## Cancelling

An operation of a project or an add-on can be cancelled from the app (pattern [“Operation in progress”](../design/patterns.md#operation-in-progress), point 8) and with `dockyard:cancel {slug?} --addon=`. Where the button is and what the user sees is in the [manual](../manual/everyday-use.md#cancelling-an-operation).

`Operations::cancel()`:

1. Only acts if the operation is running, has a PID and its lock is held by that PID's process (the one `claim()` saved in the lock's file). That way it never touches a PID the system gave to another process, even if another process now holds the lock. Whoever takes the lock with `hold()` (`dispatch()` too) and finds a running operation whose process died records it as failed.
2. `Host::terminate()` sends `SIGTERM` to the operation's process group, with what it launched (`docker compose`, for example), and `SIGKILL` to the whole group if any process is still in it after 5 seconds, even when the one that leads it has already ended.
3. If the operation finished on its own just before, its outcome stays. If not, it writes it as cancelled and appends a last line to the log, “Cancelled”.

What the operation already did is not undone: a project can be left with half of its containers started.

## When it finishes

What the user is told, and where, is in the [manual](../manual/everyday-use.md#when-an-operation-finishes). Each view shows the outcome of its operations (see [How the interface sees it](#how-the-interface-sees-it)). The window that launched the operation also says it with a `success`, `danger` or `warning` toast (pattern [“Operation in progress”](../design/patterns.md#operation-in-progress), points 4 to 6):

- [`OperationOutcomes`](../../../app/Livewire/OperationOutcomes.php) is a component of the main window's layout, inside `@persist`: it stays alive when changing pages with `wire:navigate`. `operate()` sends it the `operation-started` event with the key, and it keeps it in `$watching`.
- On each supervisor notice (or on its polling, only while it is following some) it looks at the keys it follows: the one that is no longer running leaves the list and, if it has an outcome, shows its toast. When it receives a key it looks at it right away, in case the operation already finished before it arrived.
- Cancelled ones and those that forgot their state show nothing: the cancellation already gave its `info` toast, and what was removed no longer exists. The menu bar panel has no toasts (it is a menu), so what it launches is not followed.
- The text comes from [`App\View\OperationOutcome`](../../../app/View/OperationOutcome.php), the same one the system notification uses: the sentence from `outcome()` and, if it failed or finished with a warning, the reason or the warning.

If the operation was launched from the app (`notify`) and the main window is not in front, the supervisor also announces it with a system notification ([`OperationNotifier`](../../../app/Desktop/OperationNotifier.php), pattern [“Operation in progress”](../design/patterns.md#operation-in-progress), point 9):

- On each round, after looking at the [fingerprint](../glossary.md#huella), it goes through `states()` and announces the operations with `notify` that finished with an outcome after the supervisor started. Each run is announced once (by key and start time).
- It announces nothing if the window is in front: `MainWindow::isInFront()` knows it from the `WindowFocused` and `WindowBlurred` events, which `TrackMainWindowFocus` stores in the cache.
- The title and the text come from `OperationOutcome`, like those of the toast.
- Clicking the notification fires `OperationNotificationClicked`, and `OpenOperationResult` opens its view: the project's Activity, the project (a thumbnail), the add-ons with its own open, or Settings.

Those launched from the terminal write no state (see [From the CLI](#from-the-cli)), and cancelled ones and those that forgot their state (removing a project, changing its domain, deleting an add-on) have no outcome to announce. For `launch` only the failure is announced: if everything started, there is nothing to say.

## Warnings

An operation can succeed **with a [warning](../glossary.md#aviso)**: what was asked for is done, but something around it did not work. For example, the project started and the user cancelled the CA trust dialog, or Caddy rejected the reload of a change that was already saved.

[`Support\Warnings`](../../../app/Dockyard/Support/Warnings.php) collects them. It is a service scoped to the request or command (`scoped`), so a warning never carries over to the next one. The domain leaves there what must not make the action fail, and whoever launched it picks it up:

| Who | What it does with the warnings |
|---|---|
| `DockyardCommand::perform()` | Shows them in yellow when finishing and stores them in `warning` of the state if the command is an operation. |
| `InteractsWithDesktop::attempt()` | Shows each one in a `warning` toast instead of the success one (see [interface.md](interface.md#notices-and-errors)). |
| The project view and its row in the list | Show the `warning` of the last operation as they show a failure, in `warning` (pattern [“Operation in progress”](../design/patterns.md#operation-in-progress), point 6), with “Open Settings” while macOS does not trust the CA. |

Who leaves warnings today:

- `start()` and `secure()`, if macOS does not trust the CA after the dialog (see [https.md](https.md#trusting-the-ca));
- `start()`, if another process answers on `[::1]` on the port of a Vite service (see [dns.md](dns.md#ipv4-and-ipv6));
- `Router::reloadQuietly()`, if Caddy rejects the configuration (see [router.md](router.md#reloading-and-syncing));
- recreating the Vite services after issuing a certificate or changing HTTPS, if Docker fails;
- `link()` with a generated compose file, if Docker does not answer while looking for a free Compose project (see [projects.md](projects.md#the-compose-project));
- `JsonFile::read()`, when setting aside a damaged JSON (see [persistence.md](persistence.md#atomic-writes));
- recovering the registry database, if the sites and the add-ons' compose files cannot be rewritten afterwards;
- the teardown with an unreadable database, which stops the router but cannot know which projects and add-ons to stop (see [persistence.md](persistence.md#a-database-that-cannot-be-read)).

## The log

`~/.dockyard/logs/<file>.log`: the line with the time and the label, and then the command's output and errors. Each launch rewrites it, so it only keeps the last run.

`Operations::log()` returns the last lines (the interface asks for 200), which `OperationLog` reads. It reads the file backwards, 64 KB at a time, until it has them: a log of several megabytes (an image download, a build) costs the same as a short one on every poll. The **Activity** tab of a project's detail, each add-on's panel and the “View log” dialog of a provisional card show it with `<dock:code>`, along with the operation's label and date.

`logs/watchdog.log` also lives there, but it is not an operation: it is the output of the watchdog, which `detach()` launches without state (see [lifecycle.md](lifecycle.md#the-watchdog)).

## How the interface sees it

Each component reads the state of the operations that concern it on every render (`Operations::state()`) and, if one is running, shows its label and disables its buttons. It learns about changes in two ways:

- **By notice:** the state is in the fingerprint the supervisor watches, so a change reaches every window as `StateChanged` in less than a second (see [lifecycle.md](lifecycle.md#window-synchronization)). The logs are not in the fingerprint: a new line is seen with the next state change or with the [periodic polling](../glossary.md#sondeo-periodico).
- **By polling:** as a fallback, every few seconds (see [interface.md](interface.md#when-it-updates)).

A failure is told without the command's output, which stays in the log: `OperationState::failure()` gives the summary and, when Dockyard recognises the cause, what to do (`Message::notice()`); `failureHint()` gives what is added to a phrase that already says it failed (the outcome toast, the notification, the provisional card): the reason when it is Dockyard's own sentence, only what to do when it came from a command, or nothing. An error Dockyard did not expect is stored as “Dockyard ran into an unexpected problem”, with the error as its detail.

When an operation that moves what is shown finishes, the view follows it: after “Change domain”, `Projects\Show` goes to the new slug's address; after removing a project, it goes back to the list.

### What does not exist yet

Adding a project or an add-on launches the operation before what is being added exists. Meanwhile, the list shows a **provisional card** (pattern [“Operation in progress”](../design/patterns.md#operation-in-progress), point 10):

- `Projects\Index` and `Addons\Index` build it with `states()`, through [`ShowsPendingAdds`](../../../app/Livewire/Concerns/ShowsPendingAdds.php): the running or failed “Adding” operations whose subject is not yet in the registry. An add-on one is hidden as soon as one exists with that name or that key.
- While running, the card says “Adding…”.
- If it fails, it stays with the reason, “View log”, which opens its log, and “Discard”, which forgets the operation (`forget()`).
- If it succeeds, the project or the add-on already exists and the card gives way to its own.

## From the CLI

CLI commands run in the foreground, without `--operation`: they write neither state nor log, and their output goes to the terminal. The app does not see them as running operations; it sees their effects (the registry changing, the containers starting) through the same fingerprint and through `docker events`.

Every command that changes something takes the lock of its operations with `DockyardCommand::hold()` and holds it until it finishes or, with several targets (`up shop blog`), until it goes on to the next one:

| Command | Lock |
|---|---|
| `up`, `down`, `restart`, `resume`, `service` (except `list`), `secure`, `apply`, `update`, `unlink` | `project:<slug>` (`holdProject()`) |
| `link` | `project:<slug>` with the slug the project will have, the same one adding it in the app uses |
| `rename` | `project:<slug>` of the old slug and, if the domain changes, also that of the new one |
| `addon up`, `down`, `restart`, `reset`, `remove`; `db create`, `remove` | `addon:<key>` |
| `addon create` | `addon:<name>`: the key is not known until it is created, as in the app |
| `volumes remove` | `volumes` |
| `router up`, `down`, `reload`, `sync`; `config set` of a router setting | `router` |
| `ca` (all its actions) | `ca` |
| `teardown` | `teardown` |
| `dockyard:runtime`, except `status` | `runtime` |
| `snapshot <project>` | `thumbnail:<slug>` |
| `snapshot --all` | `thumbnails` |

- If the app has an operation running on the same thing, the command ends with “Dockyard is already working on shop. Try again when it finishes.” and does nothing.
- If it is the app that tries to launch an operation while the command runs, the operation ends up failed with `busy()`, and the view says so.
- Those launched by the app (`--operation`) already have that operation's lock (`claim()`) and do not take it again; the rest do. That is why `rename` launched from the app also takes the new slug's lock: that way nobody registers that domain while it is being moved. An operation has a single target: with several, the command does nothing and leaves it failed.
- Those that ask first (`link` with the project's own compose file, `unlink`, `addon reset`, `addon remove --purge`, `db remove`, `volumes remove`, `ca rotate` and `ca remove`) take the lock after the answer, so as not to leave the app waiting while the user reads.
