# Everyday use

What happens with Dockyard each day: when you open it, while it lives in the menu bar, when something you launched finishes and when you quit. For anyone who is past the [first run](first-run.md) and wants to know what the app does on its own and what stays running.

## When Dockyard opens

When it opens, Dockyard shows its window and puts its icon in the menu bar and in the Dock. If macOS opened it at login, it stays in the menu bar only (see [Opening at login](#opening-at-login)).

Then it starts, in the background and in this order:

1. **Docker.** If it doesn't answer, Dockyard opens your engine (Docker Desktop, OrbStack, Rancher Desktop, or `colima start` with your Colima) and waits for it for up to 2 minutes. An engine it doesn't recognize, such as a custom `DOCKER_HOST`, it doesn't open: it only waits for it. In [managed mode](../glossary.md#modos-del-entorno), it starts the [Dockyard machine](../glossary.md#maquina-administrada) if it was stopped.
2. **The [router](../glossary.md#router),** if “Start the router when Dockyard opens” is on in Settings → Preferences (it is by default; see [settings](settings.md)).
3. **The [add-ons](../glossary.md#complemento) marked** with [“Start when Dockyard opens”](../glossary.md#iniciar-al-abrir).
4. **The marked [projects](../glossary.md#proyecto),** last, because they usually need their database.

Each one starts as if you pressed its “Start” button: its card says “Starting…” and you can cancel it. The services [you stopped](projects.md#stop-a-single-service) stay stopped. One that fails doesn't stop the others.

If there is nothing to start (the router doesn't start on open, nothing is marked and you use your own Docker), Dockyard does none of this.

**Marking what starts.** Each project has “Start when Dockyard opens” in its Overview tab, and each add-on in its Settings section. It is off by default and is saved as soon as you change it. From the terminal:

```bash
dockyard autostart              # the project in the current folder
dockyard autostart --addon=mysql
dockyard autostart shop --off   # stops starting it
```

**Before starting anything,** Dockyard checks what can't be missing: the `docker` command with Compose and Buildx or, in managed mode, the machine's tools and that the machine exists. If something is missing, it starts nothing and opens the assistant at that check (see [The assistant appears when Dockyard opens](troubleshooting.md#the-assistant-appears-when-dockyard-opens)).

**If you open it again right after quitting,** it waits up to 2 minutes for everything to finish stopping before starting anything. If it does not finish, it starts nothing and fails: “Stopping everything did not end within 2 minutes.”

How it works inside: [architecture/lifecycle.md](../architecture/lifecycle.md#automatic-startup).

### The launch layer

While Docker doesn't answer, the [launch layer](../glossary.md#capa-de-arranque) covers the window with “Starting Dockyard” and the step it is on:

| Step | Text |
|---|---|
| Wait for the previous session to finish quitting | “Waiting for everything to stop…” |
| Open your engine | “Opening Docker Desktop…” (or OrbStack, Colima, Rancher Desktop) |
| Start the Dockyard machine | “Starting the Dockyard machine…” |
| Wait for Docker to answer | “Waiting for Docker…” |

![Launch layer over the window: “Starting Dockyard”, waiting for Docker.](../images/launch-layer.png)

1. **The current step.** Here, “Waiting for Docker…”.
2. **“Continue without Docker”.** Removes the layer and leaves the startup in the background.

It goes away on its own as soon as Docker answers; the router and what is marked keep starting underneath, each with its own state. Usually you don't see it: in managed mode the machine keeps running when you quit, so Docker already answers when you open the app again.

- **“View log”** expands what the startup is doing, including what Colima writes. It is in `~/.dockyard/logs/launch.log`.
- **“Continue without Docker”** removes the layer until you open the window again. The startup goes on in the background, and the views show the “Docker is not responding” notice until it answers.
- **If it fails,** the title changes to “Could not start Docker”, with the reason (for example, “Docker did not answer within 2 minutes.”) and “Retry”, which starts over. What to do: [Docker did not open or did not answer in time](troubleshooting.md#docker-did-not-open-or-did-not-answer-in-time).

It only appears on open: when you start or restart the machine from Settings, the progress shows in the Docker notice and in its log.

## The menu bar

Closing the window doesn't quit Dockyard: it stays in the menu bar. Clicking its icon opens a panel:

- **Header.** “Dockyard”, which opens the window, and on the right the state: “Router running”, “Router stopped”, “Docker is not responding” or the startup step.
- **Projects.** One row per project, with its state. Clicking the row opens its site in the browser. On hover, “Start” or “Stop” and “›” appear; “›” opens the project in the window.
- **Add-ons.** One row per add-on, with its type and its port. Clicking the row opens it in the window; its actions open its [web console](../glossary.md#consola-web) in the browser, if it has one, and start or stop it.
- **App-wide actions.** “Start the router” or “Stop the router”, and “Stop all”, which asks for confirmation with a system dialog.
- **Shortcuts.** “Add-ons…” and “Settings…” open the window at that section.
- **“Quit”.** On the right it says “stops all” if quitting is going to stop whatever is running (see [Closing and quitting](#closing-and-quitting)).

![Menu bar panel with the router state, the projects and the add-ons.](../images/menubar-panel.png)

1. **“Stop the router”.** Stops it; with the router stopped, it says “Start the router”.
2. **A project's quick actions.** They appear on hover: stop shop, and “›”, which opens its details in the window.
3. **“Dockyard”.** Opens the window; on the right, the state (“Router running”).
4. **“Quit”.** With “stops all”, because quitting will stop what is running.

While an [operation](../glossary.md#operacion) is in progress, its row says what it is doing (“· Starting…”) instead of showing its actions. Without Docker, the actions that need it disappear.

Right-clicking the icon opens a short menu: “Open Dockyard” and “Quit Dockyard”.

## When an operation finishes

Slow actions (starting, stopping, issuing a certificate, the router) run in the background: the app keeps responding in the meantime. When they finish, you find out like this:

- **With the window in front,** a short message in the corner: “Started shop.”, or “Could not start shop.” with the reason. Success messages go away on their own; error messages stay until you close them.
- **In the project view,** if it failed, “The last operation failed” with the reason and “View log”, until the next operation. If it worked but something is left to resolve (a [warning](../glossary.md#aviso), such as macOS not trusting the CA yet), “The last operation ended with a warning”.
- **With the window behind or closed,** a macOS notification:

  | Result | Title | Text |
  |---|---|---|
  | Finished fine | “Started shop” | — |
  | Finished with a warning | “Started shop, with a warning” | The warning |
  | Failed | “Could not start shop” | The reason |

  Clicking it opens the view where you see the result: the project's Activity tab, the add-on or Settings.

There is no notice for operations you launched from the terminal, those you cancelled, the automatic [thumbnail](../glossary.md#miniatura) captures, or removing a project or deleting an add-on when it goes well. The startup only notifies you if something failed: “Could not start everything when Dockyard opened”, which opens Projects when you click it.

Each operation's log is in the project's Activity tab, in the add-on's “Log” section and in `~/.dockyard/logs/`. It keeps only the last run.

How it works inside: [architecture/operations.md](../architecture/operations.md#when-it-finishes).

## Cancelling an operation

While an operation of a project or an add-on runs, the Activity card has “Cancel operation”: for a project, in its Activity tab; for an add-on, in its “Log” section. It asks for confirmation: “Cancel the running operation of shop?”. “Let it finish” closes the dialog without doing anything.

![shop's Activity tab while it starts, with the operation's live log.](../images/project-activity.png)

1. **The operation in progress.** What it is doing and since when (“Starting · 12 seconds ago”), with “In progress”.
2. **The live log.** “Log of shop”, with “Pause” and “Copy”.
3. **“Cancel operation”.** Asks for confirmation before cancelling.

From the terminal:

```bash
dockyard cancel                # the one for the project in the current folder
dockyard cancel shop
dockyard cancel --addon=mysql
```

What the operation already did is not undone: a project can be left with half of its containers running, and its state says so (“Partially running”). Start it again or stop it afterwards.

App-wide operations (the router, “Stop all”, quitting) can't be cancelled: stopping everything has to finish when you quit. Trusting the CA and installing the `dockyard` command wait on a macOS dialog that already has its own “Cancel”.

If an operation seems to never finish, see [An operation does not finish](troubleshooting.md#an-operation-does-not-finish).

How it works inside: [architecture/operations.md](../architecture/operations.md#cancelling).

## Opening at login

With “Open Dockyard at login” checked in Settings → Preferences, macOS opens Dockyard when you log in, without a window: it stays in the menu bar and starts what is marked, as in [When Dockyard opens](#when-dockyard-opens). It is unchecked by default and is saved with “Save changes”.

- The checkbox says what macOS says: if you remove Dockyard in System Settings → General → Login Items, it shows unchecked.
- It only works with the installed app. If you move it to another folder, uncheck the box and check it again.

If it doesn't open, see [Dockyard does not open at login](troubleshooting.md#dockyard-does-not-open-at-login).

## Closing and quitting

Closing the window stops nothing: Dockyard stays in the menu bar. Quitting does, unless you turn it off.

**Quitting from the menu bar** (“Quit” in the panel or “Quit Dockyard” in its menu) stops everything before closing the app:

1. The icon says “Quitting…” and the “Quit” row, “Stopping all and quitting…”. The windows show the progress.
2. When everything has stopped, the app closes.
3. If something fails, if stopping everything takes more than 3 minutes or if the app doesn't close afterwards, quitting is cancelled: Dockyard stays open and a “Dockyard is still open” notification says why. You can quit again.

If nothing is running, the app closes right away.

**⌘Q, quitting from the Dock, logging out or a crash** close the app right away. What was running is stopped afterwards, in the background, with the app already closed.

**What gets stopped.** The [teardown](../glossary.md#teardown) runs `docker compose down` on every registered project and add-on that has containers, and stops the router. It also cancels a startup that was still in progress.

- It deletes nothing: no volumes, no registry, none of your folders. When you start a project or an add-on again, it picks up where it was.
- What isn't Dockyard's (a `docker compose up` you ran yourself in another folder, other containers) is left alone.
- If Docker doesn't answer, it does nothing.
- **The Dockyard machine keeps running.** In managed mode the containers are stopped, but not the machine: that way, when you open the app again, Docker already answers. To stop it, go to Settings → “Container runtime” (see [Docker](docker.md)).

When you open Dockyard again, only the router and what is marked start; the rest, by hand.

**Stopping nothing when you quit.** Uncheck “Stop all when Dockyard quits” in Settings → Preferences. Then, whichever way you quit, your projects keep running with the app closed.

**Stopping everything without quitting.** “Stop all” in the menu bar panel or in Settings → “Maintenance”, and `dockyard teardown` in the terminal, do the same with the app open. In the app, they confirm first: “Stop all?”; the command doesn't ask.

How it works inside: [architecture/lifecycle.md](../architecture/lifecycle.md#quitting).
