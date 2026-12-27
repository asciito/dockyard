# Patterns

How the [components](components.md) combine to solve what repeats in Dockyard: the layout of the two windows, navigation, forms, confirmations, the empty, loading and error states, background [operations](../glossary.md#operacion), notifications and tables. The source of truth is the **Dockyard** Design System artifact in Claude ([link](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd)), section “Patterns”.

The sample texts follow the glossary's vocabulary ([project](../glossary.md#proyecto), [service](../glossary.md#servicio), [add-on](../glossary.md#complemento)); the writing rules are in [content.md](content.md).

## Main window

```
┌─────────────────────────────────────────────────────────────┐
│ ● ● ●                  shop · Dockyard                      │
├──────────────(‹)────────────────────────────────────────────┤
│ ◆ Dockyard    │ Projects › shop                             │
│ ▣ Projects    │ [SH] shop  ● Running   [Restart|…]          │
│ ◫ Add-ons     │      https://shop.localhost · Laravel 12    │
│ ⚙ Settings    │ Overview  Compose  Logs  Activity  Caddy    │
│               │ ─────────────────────────────────────────── │
│               │ content (cards)                             │
│ ┌───────────┐ │                                             │
│ │ ● Router  │ │                                    [toasts] │
│ └───────────┘ │                                             │
└───────────────┴─────────────────────────────────────────────┘
```

- `app-shell` with `sidebar` on the left and the view in `<main>`. The window opens at 1240×800 and is designed for the minimum, 960×640.
- Every view starts with a `page-header`: the only `h1`, its actions and, if it has them, its tabs. In a project's detail the header is fixed (`sticky`), with the `lg` monogram, the state and the site's reachability.
- The content goes in cards (`card`) with `space-6` between them. From `lg` up, the detail uses two columns: two thirds for the main content and one third for the [thumbnail](../glossary.md#miniatura) and the facts.
- The window has the system title bar, with the macOS buttons and the view's title (“shop · Dockyard”). macOS draws it and drags it: the page has no drag areas (`-webkit-app-region`), which [Electron](../glossary.md#electron) keeps where they were until the window lays out again, and they would swallow the clicks of what passes underneath.
- The sidebar collapses and opens with its floating button, a circle with a chevron that never scrolls away ([`sidebar`](components.md#sidebar)). From `lg` up it sits on the sidebar's edge and collapses it to its icons or expands it. Below `lg` the sidebar is hidden, the button stays in the top left corner of the window and opens it over the content, down to the bottom; open, the button sits on its edge and closes it.
- The [router](../glossary.md#router)'s state lives at the bottom of the sidebar: a card with an `lg` `state-dot` (with a brief ripple when it turns on), “Router” and its detail, and an icon button to start or stop it. Collapsed, only the dot with a tooltip.
- Closing the window stops nothing: Dockyard stays in the menu bar.

## Menu bar panel

```
┌ menu-width ───────────────────────┐
│ Dockyard           Router running │
│ ──────────────────────────────── │
│ PROJECTS                          │
│ ● shop                     ■  ›  │  ← highlighted row: accent background
│ ● blog · Starting…               │
│ ADD-ONS                           │
│ ● mysql · MySQL :3306         ↗ ■ │
│ ──────────────────────────────── │
│ Stop the router                   │
│ Stop all                          │
│ ──────────────────────────────── │
│ Add-ons…                          │
│ Settings…                         │
│ ──────────────────────────────── │
│ Quit                    stops all │
└───────────────────────────────────┘
```

- It is a menu, not a page: `menubar-shell` with compact density, no cards, no large titles and no [toasts](../glossary.md#toast).
- A failure or a warning of something launched from the panel shows in a [`menubar.notice`](components.md#menubar-shell-and-menubarrow) above the list, in place of the toast: one at a time, until it is closed or the panel closes. The panel grows to show it.
- Fixed order: header (opens the app, with the router's state on the right), projects, add-ons, global actions, shortcuts into the app and “Quit”. Sections separated by `menubar.separator`.
- Each project and add-on is a row with its `state-dot`. Clicking the row opens the site (project) or the add-on in the app. The row actions (start or stop, open the [web console](../glossary.md#consola-web), view details) appear when the row is highlighted and can always be reached with the keyboard.
- What keeps restarting says so in its row: “· 1 keeps restarting” on a project; on an add-on, “· Keeps restarting” in place of its type and port.
- An operation in progress replaces the actions: the row shows “· <operation>…” and the dot pulses.
- What opens the main window ends in “…” (“Settings…”), as in macOS.
- Without Docker, the actions that need it disappear and the header says “Docker is not responding”. While [startup](#startup) wakes Docker, it says its step (“Starting the Dockyard machine…”).
- If the registry database cannot be read, only the header, “Open Dockyard…” and “Quit” remain (see [recovering the registry database](#recovering-the-registry-database)).
- The list scrolls from 320 px of height; the panel grows with its content between 120 and 640 px.
- “Quit” shows on the right whether it will stop everything; while quitting, the row says “Stopping all and quitting…” and is disabled.

## Navigation

- **Sidebar** for the sections (Projects, Add-ons, Settings). The current item has `accent-soft` and `aria-current="page"`.
- **Breadcrumbs** only in second-level views (a project's detail), inside the `page-header`.
- **Tabs** for the parts of the same thing (Overview, Services, Compose, Logs, Activity, [Caddy](../glossary.md#caddy)). The active tab goes in the URL (`?tab=logs`) so that the back button and reloading respect it. A tab can carry an `sm` `state-dot` to warn without having to open it: a warning on Compose if the file has problems, a warning on Services if a configured service is no longer in the compose file or cannot join the shared network (a port clash does not turn it on: finding out reads the compose file of every project, and the `state-dot` is painted on every poll), a pulse on Activity if an operation is in progress.
- **Side panel** (`modal` `flyout`) to create or manage something without losing the list behind it: adding a project, adding or managing an add-on. If it has tabs inside, they go in the panel's fixed header, and switching tabs scrolls the content back to the top.
- When a project that is being viewed is removed (from the app, the CLI or the menu bar), the detail goes back to the list and says so with a toast.

## Forms and validation

- Every control goes in a `field` with its visible label. No placeholders as labels.
- Required fields are not marked; optional ones carry the “Optional” badge. In Dockyard almost everything is required.
- Technical values (paths, [slugs](../glossary.md#slug), ports, container names) go in an `input` with `mono`. Fixed parts are shown as a prefix or suffix of the `input.group` (`https://` … `.localhost`).
- **When it validates:** on submit. Fields that change others (choosing the folder, the [upstream](../glossary.md#upstream) service) validate on change (`wire:model.live`) to show the preview right away. No errors are shown while typing.
- **How an error is shown:** below its field, with an icon and text that says what to do (“Use only letters, numbers and hyphens”). If the error is not about a field (the compose file is not valid, the name already exists in another folder), a `danger` `callout` above the buttons, with the action that resolves it (“Overwrite”).
- **On submitting with errors:** focus goes to the first invalid field.
- **Buttons:** the main action is `primary` and goes on the right; “Cancel” is `ghost` and goes to its left. The submit button shows the loading state and the form cannot be submitted twice.
- **Settings saved on change** (switches, appearance, language): no save button; a toast confirms only if the change has effects that cannot be seen (restarting the router).
- **Language:** in Settings, a card like the Appearance one, with “Language” and “By default it follows the language of the system.” in the header and, in its actions, an `sm` `segmented` `radio.group`: “Español”, “English” and “System” (`computer-desktop`). Each language is named in itself and carries its `lang`. On change, Settings reloads entirely in the new language, sidebar included, without moving from where it was; the menu bar panel follows on its next refresh.
- **Preview:** before registering a project, what was detected (monogram, framework, service and port) is shown with `detail-list`; the user confirms or corrects it.
  - **Without a compose file** there is no warning or extra step: “Add project” generates one in `~/.dockyard/composes` and the framework line says “compose file generated by Dockyard”. It is reviewed afterwards in the Compose tab.
  - **Without a compose file and without a draft** (the folder is not Laravel, WordPress or Vite), a `danger` `callout` “This folder needs a compose file” says that Dockyard only generates one for those three and that one has to be added; the button is disabled.
  - **With its own compose file** in a folder that is not registered, a `warning` `callout` (“This folder already has a compose file”) says that Dockyard will use it as it is and what the override applies to it; the button stays enabled and, when clicked, it [confirms](#confirming-what-is-accepted-knowingly) before registering.
  - **On confirming**, the dialog closes and the project is added in the background ([Operation in progress](#operation-in-progress), point 10).

### Importing a folder

To register at once the projects in a folder (`~/Code`, for example): each subfolder with its own compose file is a project. Those without a compose file are added one by one with “Add project”, which generates theirs if they are Laravel, WordPress or Vite.

```
┌ modal flyout ─────────────────────────────────────────┐
│ Import folder                                         │
│ Register at once the subfolders that have a compose   │
│ file.                                                 │
│ Folder                                                │
│ [/Users/ana/Code                       ] [Browse…]    │
│                                                       │
│ Subfolders with a compose file · 2 of 3 chosen        │
│ [✓] blog                                              │
│     Laravel 12 · compose.yaml · blog.localhost        │
│ [✓] shop                                              │
│     Vite 6 · docker-compose.yml · shop.localhost      │
│ [ ] wiki   [Already registered]                       │
│     It is already the project wiki.                   │
│                                                       │
│ Dockyard will use the compose file of each one as it… │
│                             [Cancel] [Import 2]       │
└───────────────────────────────────────────────────────┘
```

- **Where:** “Import folder” (`icon="arrow-down-tray"`, no variant) in the actions of the Projects header, to the left of “Add project”.
- **Dialog:** `modal` `flyout` “Import folder”, with “Register at once the subfolders that have a compose file.”. The “Folder” `field` is the one from “Add project” (`mono` `input` and “Browse…”, with the same errors; sent empty: “Choose the folder with your projects.”), and the list is rebuilt when it changes, with “Looking for projects…” meanwhile.
- **List:** a `fieldset` “Subfolders with a compose file · <n> of <total> chosen” with an `inline` `field` and its `checkbox` per subfolder, in alphabetical order. Label, the folder's name; description, “<framework> · <compose file> · <domain>”. All the ones that can be imported start chosen.
- **Those that cannot be imported** have their checkbox disabled, the reason in the label's `badge` and what to do in the description: “Already registered” (“It is already the project <slug>.”), “Name in use” (“Another folder, an add-on or Dockyard uses <slug>. Add it with another name.”) and “Compose file not valid” (its first error).
- **No subfolders with a compose file:** `empty-state` “No subfolder has a compose file”, with “Add the folders without a compose file one by one with “Add project”: Dockyard generates theirs.”.
- **Footer:** above the buttons, `small` `muted` “Dockyard will use the compose file of each one as it is, without changing it.”: choosing them is the confirmation of their own compose file, so it is not asked again. “Cancel” (`ghost`) and “Import <n>” (`primary`), disabled if none is chosen.
- **On importing**, the dialog closes and each project is added in the background as its own operation, with its provisional card ([Operation in progress](#operation-in-progress), point 10).
- **CLI:** `dockyard link --all [folder]` (without a folder, the current one) lists the same and, in a terminal, lets you choose with all of them checked; without a terminal it registers all the ones that can be imported.

## Container runtime

Which Docker Dockyard uses ([runtime modes](../glossary.md#modos-del-entorno)) and, in managed mode, the [Dockyard machine](../glossary.md#maquina-administrada), with its resources and its shared folders. It is a Settings card, under “Environment”, built from components that already exist.

```
┌ card ──────────────────────────────────────────────────────┐
│ Container runtime                           [Change…]      │
│ Dockyard uses its own Colima machine.                      │
│────────────────────────────────────────────────────────────│
│ ✓ Dockyard machine                    [⟳ Restart][■ Stop]  │
│   Running.                                                 │
│────────────────────────────────────────────────────────────│
│ CPU            Memory (GB)         Disk (GB)               │
│ [ 4 ]          [ 4 ]               [ 100 ]                 │
│ Between 2      Between 2           Between 100             │
│ and 8.         and 14.             and 460.                │
│ Shared folders                                             │
│ ~                                       Always             │
│ /Volumes/Projects                       [Remove]           │
│ [+ Add folder…]                                            │
│                                                [Apply…]    │
└────────────────────────────────────────────────────────────┘
```

- **Header.** `card.header` “Container runtime”, with the mode's description: in external mode, “Dockyard uses your own Docker (Docker Desktop, OrbStack, Colima…) and does not manage it.”; in managed mode, “Dockyard uses its own Colima machine.”. In its actions, “Change…” ([changing the mode](#changing-the-mode)) and, in managed mode, “Check again”.
- **External mode:** the header and, if a Dockyard machine is still created, a `missing` `check-row` “Dockyard machine” (“It exists, but it is not used.”) with “Delete…” (`danger`, `sm`).
- **Managed mode:** a `check-row` “Dockyard machine” and, below it, its resources and its shared folders.
  - **States of the `check-row`:** `ok` “Running.”; `missing` “Stopped.” (“Stopped from Dockyard. Opening Dockyard starts it again.” if the user stopped it); `error` “It does not exist: it was deleted outside Dockyard.” or “Colima did not answer.”; `warning` with the label of the operation in progress (“Starting the Dockyard machine…”).
  - **Actions:** `sm` `lifecycle-buttons` with the machine's state (`running` or `stopped`): “Start”, or “Restart” and “Stop”. They are not painted while a machine operation runs, nor if it does not exist or Colima did not answer.
  - **“Stop” is confirmed** ([confirmation](#confirming-destructive-actions)): “Stop the Dockyard machine?”, “The projects, the add-ons and the router stop, and then the machine. Opening Dockyard starts it again.”, button “Stop”. “Start” and “Restart” are not confirmed.
  - **Resources:** the [machine resources](#machine-resources) block with the values it has (Colima gives them if it answers; if not, the saved ones). The disk's minimum is the one it already has.
  - **Shared folders:** a list, one folder per row in `code-inline` (the user's folder as `~`). The user's folder and Dockyard's data folder carry “Always” in `small` `muted` `text` instead of an action: they cannot be removed. The others carry “Remove” (`ghost`, `sm`, with the accessible name “Remove <folder>”). Below, “Add folder…” (`sm`, `plus`) opens the system's folder dialog; a folder that is already inside another one in the list is not added, and an `info` toast says so.
  - **Apply:** “Apply…” (`primary`, on the right) is only enabled when something changed. It is confirmed: “Apply the changes to the machine?”, “The machine restarts with the new values: the projects, the add-ons and the router stop and start again.”, button “Apply”. It runs as the machine operation, with its [`live-log`](components.md#live-log) below the card. If the machine does not start with the new values, it goes back to the previous ones and the failure says so.
  - **Failure:** `operation-failure` below the `check-row`, as in the “Environment” card.
- **What is shown comes from checks, not from the render:** the machine's state is asked from Colima when Settings opens, with “Check again” and when a machine operation ends.

### Changing the mode

“Change…” opens a `modal` with the same `cards` `radio.group` from [choosing the mode](#choosing-the-mode), with the current mode chosen, and “Cancel” and “Change” (`primary`, enabled when the other one is chosen).

- **To the Dockyard machine with no machine created:** it opens the assistant at the Docker step with that option chosen, which goes on with the resources and the installation.
- **In the other cases** it is confirmed in the same `modal`, with a `warning` `callout`: “Everything running in the Docker you leave stops. Containers and volumes do not move from one Docker to the other: your projects are created again in the new one, and the add-ons’ data starts empty.” It runs as the machine operation; the mode is only saved if it ends well.
- **Deleting the machine** (external mode with a machine created) is confirmed with a `danger` `confirm-modal`: “Delete the Dockyard machine?”, “Its containers, images and volumes are deleted, with the data of the add-ons that lived in it. This cannot be undone.”, button “Delete”.

### If the machine stops

With the app open and the Dockyard machine in use, if Docker stops responding without Dockyard having asked for it, the app starts it again on its own, once per outage: while the app is open, the machine keeps running.

- **While it starts it:** the views' [`docker-callout`](components.md#docker-callout) says “The Dockyard machine stopped” with “Dockyard is starting it again.” and the button in the loading state, “Starting…”. There is no [startup overlay](#startup): the window stays usable.
- **When it is back:** the warning disappears, and the router and what was running start again with their usual states.
- **If it cannot:** the warning says “The Dockyard machine is not responding” with the reason and two actions: “Retry” (`primary`) and “View log”, which leads to this Settings card, where the operation's log can be seen. Dockyard does not try again on its own until the user retries or Docker answers again.
- **Stopped on purpose** (“Stop” on this card): it does not start on its own; the warning offers “Start”.
- **With the user's Docker:** nothing changes; the warning asks them to start it.

## Start when Dockyard opens

Each project and each add-on can be marked so that Dockyard starts it when it opens. It is a setting saved on change, so it is a `switch` ([forms](#forms-and-validation)), off by default.

```
Project, Overview tab (right column, below HTTPS)
┌ card ──────────────────────────────────────┐
│ Start when Dockyard opens            [◯━]  │
│ It starts when Dockyard opens, after the   │
│ router and the marked add-ons.             │
└────────────────────────────────────────────┘

Add-on, Settings section (above the form)
Start when Dockyard opens                [◯━]
It starts when Dockyard opens, before the marked projects.
────────────────────────────────────────────
Name (host on the network) …
```

- **In the project:** a `card` with only its `card.header`: title “Start when Dockyard opens”, the description and the `switch` in its actions, like the HTTPS card. It goes right below it.
- **In the add-on:** a `field` `layout="inline"` with the `switch`, at the top of the section and separated from the form by a `separator`: the form is saved with its button and the `switch` is not.
- **No toast:** the `switch` already says how it ended up. If it could not be saved, a `danger` toast and the `switch` goes back to its value.
- **Always available:** it only writes the registry, without Docker or an operation; it is not disabled while an operation runs nor with Docker stopped.
- **Accessibility:** that of the `switch`; its name is the card's title or the `field`'s label.

### Open Dockyard at login

One more checkbox in Preferences, the first in the list of checkboxes, saved with its button like the others: “Open Dockyard at login”, with the description “It opens in the :tray, without a window, and starts what you marked.”.

- **It says what macOS says:** the state is kept by the system, not by Dockyard. If the user removes Dockyard in System Settings → Login Items, the checkbox shows unchecked the next time Preferences is painted.
- **Outside the installed app** (while developing), the checkbox is disabled and the description adds why: “Only works with the installed app, not while developing it.”.
- **If macOS rejects it** on saving, the Preferences `danger` toast says so and the checkbox goes back to what the system says.

## Startup

What the user sees while the startup operation (`launch`) gets Docker running when Dockyard opens. An overlay covers the whole main window and says the current step; it goes away on its own when Docker answers.

```
┌─────────────────────────────────────────────────────────────┐
│ ● ● ●                                                       │
│                                                             │
│                          ◌ (loading)                        │
│                     Starting Dockyard                       │
│               Starting the Dockyard machine…                │
│                                                             │
│         [Continue without Docker]   [View log]              │
│                                                             │
└─────────────────────────────────────────────────────────────┘

If it fails:
│                        ⚠ (exclamation-triangle)             │
│                   Could not start Docker                    │
│  ┌ callout danger ─────────────────────────────────────┐    │
│  │ The Dockyard machine does not exist: it was deleted │    │
│  │ outside Dockyard.                                   │    │
│  └─────────────────────────────────────────────────────┘    │
│     [Continue without Docker]  [View log]  [Retry]          │
```

- **Where:** over the whole content of the window, below the system title bar, with a `canvas` background: a `modal` `variant="cover"`, which never closes with Escape. The window still moves from the title bar. In the [menu bar panel](#menu-bar-panel) there is no overlay: the header says the step instead of “Docker is not responding”.
- **When it appears:** when the window opens, if `launch` is in one of its runtime steps (waiting for everything to finish stopping, waking Docker or waiting for it to answer) and Docker does not answer yet. **Docker rules, not the step:** if Docker already answers, it does not appear, even if the published step has fallen behind.
- **Content:** centered and `panel-sm` wide. The `loading` `outline` icon in `accent`, a `heading` “Starting Dockyard” and, below it, the current step in `muted` `text`:

  | Step | Text |
  |---|---|
  | Waiting for a teardown in progress | “Waiting for everything to stop…” |
  | Waking the Dockyard machine | “Starting the Dockyard machine…” |
  | Waking the user's Docker | “Opening Docker Desktop…” (or OrbStack, Colima, Rancher Desktop) |
  | Waiting for Docker | “Waiting for Docker…” |

- **Actions:** “Continue without Docker” (`ghost`) and “View log” (`default`, with `aria-expanded`), which unfolds inside the overlay the `launch` log in `code` log mode (`scroll-to-end`, `max-height` `sm`). There is no “Cancel”: startup goes on in the background even if the overlay is dismissed.
- **When it goes away:** when Docker answers. The router, the add-ons and the marked projects keep starting underneath, with their usual states.
- **If it fails:** the icon becomes `exclamation-triangle` in `danger`, the title “Could not start Docker” and the step a `danger` `callout` with the reason. “Retry” is added (`primary`, on the right), which runs `launch` again and goes back to the state above. If what is missing is something required, there is no overlay: the window opens the assistant at that check ([checking on open](#checking-on-open)).
- **“Continue without Docker”** dismisses the overlay until the window is opened again and leaves the usual [general error](#empty-loading-and-error-states) (`docker-callout`). Without that way out, a Docker that takes 2 minutes would leave the app unusable.
- **Only at startup:** it does not appear when clicking “Start” or “Restart” on the machine in Settings, nor when the app recovers the machine with the window in use ([if the machine stops](#if-the-machine-stops)); there the warning and the log remain.
- **Accessibility:** the overlay is a `role="dialog"` with `aria-modal="true"`, named by its title; what is underneath is `inert`, so focus does not escape. When it appears, focus goes to “Continue without Docker”; when it goes away, to the view's `h1`. The step is in a `polite` `status` region that exists from the moment the overlay is painted, and the failure in a `callout` with `live` (`assertive`: it blocks what the user wanted to do). The `loading` icon stops spinning with “Reduce motion”; the step's text says the same.

## First-run assistant

The screen that appears the first time Dockyard opens ([assistant](../glossary.md#asistente)): it checks the computer, lets you choose which Docker to use and with what resources, asks for permission and installs what is missing while showing what it does. The user does not open a terminal.

### Step-by-step assistant

```
┌──────────────────────────────────────────────────────────────────────┐
│ ● ● ●   Dockyard                                                     │
├──────────────────────────────────────────────────────────────────────┤
│                                                                      │
│   STEP 2 OF 5          Which Docker does Dockyard use?      (h1)     │
│   (✓) Docker           Dockyard found Docker on this Mac…   (muted)  │
│   ┌──────────────┐                                                   │
│   │(2) Resources │     [ step content ]                              │
│   └──────────────┘                                                   │
│   (3) Share                                                          │
│   (4) Install                                                        │
│   (5) Checks           [Back]                      [Continue]        │
└──────────────────────────────────────────────────────────────────────┘
```

- **Where:** a route of its own in the main window, with `app-shell` **without a sidebar**, like [recovering the registry database](#recovering-the-registry-database). While the assistant has not been completed, any route of the window leads to it; once completed, it goes back to Projects. The menu bar panel stays the same.
- **Progress:** a `sticky` [`stepper`](components.md#stepper) with the steps this user will see: it does not scroll away. The whole thing is centered in the window. From `lg` up, in a column the width of the sidebar (`sidebar-width`) next to the step, which is `panel-md`; below that, compact above it and with the same width, `panel-md`. The step's buttons (“Back”, “Continue”…) go in a fixed bar at the bottom of the window, on `canvas` with a `subtle` top border, aligned with the step's column: they do not scroll away. Completed steps lead back to them.
- **Step column:** `panel-md` wide, with `space-6` between blocks: the step's title as the only `h1` (`heading` `level` 1, `title` size) and its explanation in `muted` `text`, and its content below.
- **Actions** at the bottom, in a row: going back on the left (`ghost`), going on on the right (`primary`). Going on is disabled while an answer is missing. Going back never undoes anything: it only changes the step.
- **On changing step** focus goes to the new step's `h1`, as when changing view. What was already answered is kept when going back (3.3.7 in [accessibility](accessibility.md)).
- **Steps**, in order: Welcome, Docker, Resources (only with the Dockyard machine), Share, Install and Checks. The welcome has no `stepper`: it is an `empty-state` (`sparkles`, `h1`) centered in the window, horizontally and vertically, with “Get started”. If nothing is missing, Install stays in the `stepper` as “Skipped” and the assistant moves on to the checks.

| Step | Title | Explanation |
|---|---|---|
| Welcome | “Welcome to Dockyard” | “Dockyard checks that this Mac has what it needs and installs what is missing. You do not have to open a terminal.” Action: “Get started” |
| Docker | “Which Docker does Dockyard use?” | Depending on what it found (see [choosing the mode](#choosing-the-mode)). |
| Resources | “Resources of the machine” | “The machine does not exist yet: choose what it is created with. You can change them later in Settings.” |
| Share | “Will you share projects on the internet?” | “Choose what Dockyard installs to give a project a public address. It is optional, and you can come back to this step from Settings.” A `fieldset` “Tunnels” with a `checkbox` per tunnel; the one already installed, checked and disabled. |
| Install | “Something is missing” | “Dockyard can install it with Homebrew.” |
| Checks | “Almost ready” | “What is left does not stop you from using Dockyard: you can fix it now or later, in Settings.” Action: “Finish” |

- **Checking:** on clicking “Get started” and after installing, Dockyard checks the computer. Meanwhile, the step's content is a line with the `loading` icon and “Checking this Mac…” in a `status` region; the actions wait, disabled. Checking does not block the window: it runs in its own request.
- **Once per installation.** “Finish” saves that the assistant was completed, goes back to Projects and starts what Dockyard starts when it opens ([startup](#startup)). Settings opens it again with “Open the assistant”; reopened, with the mode already in use, it starts with what is missing (the Install step) and only goes to “Almost ready” if nothing is missing (the mode is changed in [container runtime](#container-runtime)).
- **Opened at a check.** If something required is missing when Dockyard opens ([checking on open](#checking-on-open)), the window opens the assistant directly at the Install step, with that check, even if it had already been completed.

### Choosing the mode

The Docker step. A `radio.group` `variant="cards"` with the legend “Docker that Dockyard uses” and two options:

```
┌ card ───────────────────────────────┐ ┌ card ───────────────────────────────┐
│ ▣ (computer-desktop) Use my Docker  │ │ ▣ (server-stack) Let Dockyard use   │
│ Docker Desktop, OrbStack or your    │ │ its own                             │
│ Colima, as it is. Dockyard only     │ │ A Colima machine of its own, that   │
│ installs mkcert.                    │ │ only Dockyard uses. It is installed │
│ 8 CPU and 8 GB.                     │ │ with Homebrew.                      │
└─────────────────────────────────────┘ └─────────────────────────────────────┘
```

| What it finds | Options | Chosen | Text below the title |
|---|---|---|---|
| A usable Docker | Both | “Use my Docker” | “Dockyard found Docker on this Mac. You can use it or let Dockyard have its own.” The description of “Use my Docker” ends with its cores and its memory (“8 CPU and 8 GB.”). |
| A Docker that falls short (fewer than 2 CPUs or 4 GB) | Both | “Use my Docker” | The same, and a `warning` `callout` below the options: the warning of the “Resources of your Docker” check, which recommends the Dockyard machine. |
| A `docker` that does not answer | Both | None | “There is Docker on this Mac, but it does not answer. Start it and choose “Use my Docker”, or let Dockyard use its own.” |
| No Docker | Only “Let Dockyard use its own” | That one | “There is no Docker on this Mac: Dockyard will use its own machine.” |
| A Mac below the machine's minimum | Only “Use my Docker” | That one | An `info` `callout` with the reason (“This Mac cannot run the Dockyard machine: it needs at least…”). |

- **Two engines.** If there is a Docker of the user's and the Dockyard machine is chosen, a `warning` `callout` says so before going on: “You will have two Docker engines at once: each one takes its memory, and if yours uses ports 80 or 443, the router cannot use them.”
- **Actions:** “Back” and “Continue”, disabled with no option chosen. With the Dockyard machine, “Continue” leads to the resources; with the user's Docker, to Share.

### Machine resources

The three values the Dockyard machine is created or reconfigured with. The same block in the assistant and in Settings; the limits always come from `Resources`, never from the view. The proposed values, the minimums and the caps are in the [manual](../manual/docker.md#resources); the numbers in the sketch are an example.

```
CPU                           Memory (GB)                   Disk (GB)
[ 4      ]                    [ 4      ]                    [ 100    ]
Between 2 and 8.              Between 2 and 14.             Between 20 and 460. Later
                                                            it can only grow.
┌ callout warning ─────────────────────────────────────────────────────────┐
│ More than half the memory of this Mac: macOS and your apps will have     │
│ less while the machine runs.                                             │
└──────────────────────────────────────────────────────────────────────────┘
```

- **Fields:** three `field` with `input type="number"`, in a row of three columns from `sm` up: “CPU”, “Memory (GB)” and “Disk (GB)”. They come with the proposed value (or, in Settings, the current one). Their `description` says this Mac's minimum and cap: “Between 2 and 8.”; the disk's adds “Later it can only grow.”. In Settings the disk's minimum is the one it already has.
- **Memory warning:** with more than half of the computer's memory, a `warning` `callout` below the fields, which appears while typing (`wire:model.live` with a delay).
- **Validating:** on going on (assistant) or on applying (Settings). A value out of its range marks its field with a short error, because the field already says what it is: “Must be between 2 and 14.”. It does not move on. The CLI, with no field next to it, gives the full sentence (“The memory (GB) of the Dockyard machine must be between 2 and 14 on this Mac.”). The fields do not prevent typing outside the range: the error explains it.
- **Continuing with what is proposed is valid:** nobody needs to understand the fields to finish.

### Asking permission before installing

Nothing is installed without the user first seeing what and with what. The Install step shows what is missing, and “Install…” opens the confirmation with the exact list.

```
Something is missing                         ┌ modal panel-md ──────────────────────────┐
✗ Homebrew                                   │ Install what is missing?                 │
  Dockyard installs its tools with           │ Dockyard will do this, in this order:    │
  Homebrew, which is not installed.          │ 1. Install Homebrew from its official    │
✗ Tools of the Dockyard machine              │    package. macOS asks for an            │
  Not installed with Homebrew: colima, …     │    administrator password.               │
                                             │ 2. Install with Homebrew: colima, …      │
[Change Docker]              [Install…]      │ 3. Create the Dockyard machine with 4    │
                                             │    CPUs, 4 GB of memory and 100 GB of    │
                                             │    disk, and start it.                   │
                                             │ The password, if needed, is asked for by │
                                             │ macOS, not by Dockyard.                  │
                                             │                      [Cancel] [Install]  │
                                             └──────────────────────────────────────────┘
```

- **What is missing:** a `check-row` for each required check that fails, with its explanation. Those that are not fixed by installing say so: the user's Docker without Compose or that does not answer offers “Check again” in its row.
- **The step's actions:** “Change Docker” (`ghost`, goes back to [choosing the mode](#choosing-the-mode)) and “Install…” (`primary`), which only appears if there is something Dockyard can install.
- **The confirmation:** a `modal` with the title “Install what is missing?”, “Dockyard will do this, in this order:” and an ordered list with the sentence of each step of the plan (`InstallStep`), and at the end of the text “The password, if needed, is asked for by macOS, not by Dockyard.”. Buttons “Cancel” and “Install” (`primary`). Cancel goes back to the step without touching anything.
- **Installing:** on accepting, the step becomes “Installing” with the current step (“Step 2 of 3: Install with Homebrew: colima, …”) in a `status` region and, below it, the [`live-log`](components.md#live-log) of the `setup` operation. “Cancel installation” (`ghost`) is confirmed: “Cancel the installation?”, “What was already installed stays. You can try again whenever you want.”, “Cancel installation” and “Let it finish”. Creating the machine is the last step.
- **If it fails:** title “Could not install”, the reason in `operation-failure` and the log below, with “Back” (`ghost`, to the Install step) and “Retry” (`primary`, installs again only what is still missing). If it was cancelled, the same with an `info` `callout` “The installation was cancelled”.
- **On ending well:** it checks again and moves on to the checks.
- **In Settings:** “Install…” on a check opens the same confirmation, with the plan of the mode in use, and the log is shown in the “Environment” card.

### Checks

The last step: every check that applies to the mode, in `check-row` with their actions, the same as in Settings ([environment](#environment)). Those that pass are listed too, with their `ok`. “Finish” completes the assistant even if some are still warning or failing, such as “Docker running”.

### Checking on open

When it opens, Dockyard checks what is required before starting anything. If something fails, startup does not wait for Docker: it fails right away and the window opens the assistant at the Install step, with that check. If the app opened without a window (at login), the failure's notification opens it there. The [startup overlay](#startup) does not appear in that case: the assistant already says what is missing and how to fix it.

## Environment

The “Environment” card in Settings: the [environment checks](../glossary.md#comprobacion-de-entorno), the same as the assistant and `dockyard doctor`, with what fixes each one.

- **Rows:** a `check-row` per check that applies to the mode in use, in `CheckId` order, plus the router and the data folder, which are not checks of the computer. State: `ok` if it passes, `warning` with a warning, `error` if it fails; those that do not apply are not shown.
- **Each row's actions,** depending on what Dockyard can do: “Install…” (Homebrew and formulae: the [confirmation](#asking-permission-before-installing)), “Update…” (`primary` with `arrow-path`, for a formula older than what Dockyard needs: the same confirmation, with the plan that updates it), “Start” (the stopped machine), “Create the machine…” (opens the assistant at its steps), “Use the Dockyard machine…” (opens the [changing the mode](#changing-the-mode) dialog with that option chosen: with no machine created, it leads to the assistant), “Change ports” (leads to Preferences), “Create CA”, “Trust…” and “Install…” for the `dockyard` command, or “Reinstall…” if the installed one is not this app's (it points to a moved app, to another copy or is from another version).
- **The local CA, when it exists:** besides “Trust…” or “Remove trust”, “Renew…” (`sm` `ghost`, icon `arrow-path`) and “Delete…” (`sm` `danger-ghost`, icon `trash`). Both are confirmed with a `danger` `confirm-modal`, because they delete the CA with every certificate it signed:
  - “Renew the certificate authority?”, “A new local CA replaces the current one: macOS and Firefox stop trusting it, and it is deleted with every certificate it signed. The projects with HTTPS get new certificates, and macOS asks for your password to trust the new CA.”, “Renew”.
  - “Delete the certificate authority?”, “macOS and Firefox stop trusting the local CA, and it is deleted with every certificate it signed. Projects with HTTPS are served over HTTP until you create a new one. This cannot be undone.”, “Delete”.
  - On confirming they run in the background, like the CA operation (“Renewing the certificate authority”), and the row says so meanwhile.
- **Header:** “Check again”, “Update tools…” and “Open the assistant”. “Update tools…” only shows up if Dockyard installed some formula; it updates only those with Homebrew and is confirmed: “Update Dockyard’s tools?”, “Homebrew updates :formulae. With the Dockyard machine, it may restart: what is running stops and starts again.”, “Update”.
- **While installing or updating:** the [`live-log`](components.md#live-log) of the `setup` operation below the rows, and the failure, if any, in `operation-failure`.
- **Router log:** with Docker answering, the router's row carries “Log” (`sm` `ghost`, icon `document-text`), which opens a `modal` `flyout` “Router log” with Caddy's live log, like the [container logs](#container-logs). It is only read while the panel is open. It is the log that the router's error page refers to.

## Leftover volumes

A Settings card, under Maintenance, with the [leftover volumes](../glossary.md#volumen-sin-dueno): the ones left in Docker by add-ons deleted without deleting their data and by projects with a generated compose file that were removed without stopping them.

- **Loads separately:** listing them asks Docker, so the card loads when it reaches the view, behind a `skeleton`. It asks again on “Check again” (`sm`, icon `arrow-path`, in the header), when a deletion finishes and when Docker starts or stops answering, not on every poll.
- **Table:** “Volume” (the name, `strong`, monospaced), “Left by” (“The add-on mysql”, “The project shop”) and, at the end, “Delete…” (`sm` `danger-ghost`, with the volume's name in its accessible name). With more than one, the header carries “Delete all…” (`sm` `danger-ghost`, icon `trash`).
- **Confirm with the name of each volume:** `danger` `confirm-modal`. One: “Delete the volume shop_node_modules?”, “It is deleted with all its data. This cannot be undone.”. Several: “Delete 3 volumes?”, “They are deleted with all their data: a, b, c. This cannot be undone.”. Button “Delete”.
- **On confirming** they are deleted in the background, as the [operation](#operation-in-progress) “Deleting the leftover volumes”; while it runs, the buttons are disabled, and a failure (a volume a container still uses) shows in `operation-failure` inside the card.
- **Empty:** “No volumes left over.”. **Without Docker:** “Docker is not answering, so the volumes cannot be listed.”.
- Only volumes Dockyard knows are its own are listed: the user's other volumes never appear.

## Databases of an add-on

The “Databases” section of the MySQL, MariaDB and PostgreSQL panel, between “Connection” and “Settings”. With it, the panel has four tabs; if they do not fit, they scroll sideways.

- **Table:** “Database” (`strong`, monospaced, with the `badge` “Initial” on the one the add-on comes with), “User” and the row's actions: `sm` `square` buttons with their accessible name and their `tooltip`, `key` (its connection), `table-cells` (open in the client) and `trash` (`danger-ghost`). The initial one has no `trash`.
- **Connection of a database:** a `modal` over the panel with the same content as the Connection section.
- **Create:** “Create database” (`sm`, icon `plus`) opens an `sm` `modal` with “Name” and “User” (optional; the add-on's is the `placeholder`). The error goes in its field. On accepting it closes and goes on as an [operation](#operation-in-progress).
- **Delete** is [confirmed](#confirming-destructive-actions) and says whether the user goes with it: “Delete the database blog?”, “It is deleted with all its data, and so is its user blog, which no other database uses. It cannot be undone.”.
- **Administrator:** below, after a `separator`, with its details hidden like the other passwords and “Open in TablePlus”. It goes here and not in Connection because it is for managing the server, not for connecting an app. In PostgreSQL just a sentence: it is the add-on's user.
- **When nothing can be changed** (stopped, with an operation in progress or without Docker), the buttons are disabled and a text under the header says why. The connection can always be seen.

## Confirming destructive actions

What is confirmed is what **cannot be undone** or **cuts off something running**: removing a project, deleting an add-on, resetting its data, deleting one of its databases, stopping all, stopping the Dockyard machine, applying changes to the machine, changing the mode, deleting the machine, renewing or deleting the local CA, deleting leftover volumes, cancelling an installation and updating the tools. What is reverted with a click is not confirmed (stopping a project, changing a setting).

```
┌ panel-sm ─────────────────────────────────┐
│ Delete mysql?                             │
│ The container and its volume are deleted  │
│ with all the data. This cannot be undone. │
│                                           │
│                      [Cancel] [Delete]    │
└───────────────────────────────────────────┘
```

- `confirm-modal` with `variant="danger"`.
- **Title:** the question with the verb and the name: “Delete mysql?”.
- **Description:** what is lost and what is not touched, in that order: “Its data is deleted. The project folder is not touched”.
- **Confirm button:** the same verb as the title (“Delete”), never “OK” or “Yes”.
- **Initial focus on “Cancel”.** Escape and clicking outside cancel.
- The action starts on confirming and goes on as an [operation in progress](#operation-in-progress); the modal closes right away, without waiting for it to finish.
- **In the menu bar panel**, which is a menu and does not host modals, the system dialog confirms, with the same question, the same description and the same verb on the button; “Cancel” is the default button and Escape cancels. That is how “Stop all” is confirmed from the menu bar.

Removing a project is confirmed with an option, like [confirmations with content](components.md#confirm-modal): the checkbox “Leave the containers running” (`dockyard unlink --keep-running`) removes the project from the registry without stopping it. The dialog's description says what is always deleted; the checkbox's, what happens if it is not checked (the containers are stopped and, with a generated compose file, its volumes are deleted).

### Confirming what is accepted knowingly

Some actions destroy nothing, but the user has to know what will happen before going on: opening an add-on's credentials in the database client, or registering a project with the compose file its folder already had. They use the same `confirm-modal` with `variant="default"` (`primary` button) and the same rules for title, button and focus. The description says what will happen and what is not touched: “Dockyard will use your `docker-compose.yml` as it is, without generating one. It does not change it”.

### Confirming with a value

Some actions need a value to be confirmed: changing a project's domain asks for its new name. The value is typed in the same dialog that confirms, so the user sees what changes while typing it.

```
┌ panel-sm ─────────────────────────────────┐
│ Change the domain of shop?                │
│ shop.localhost stops answering and the    │
│ certificate is issued again on start.     │
│ The folder and its compose file are kept. │
│                                           │
│ New name                                  │
│ [shop                                ]    │
│ It will be at shop.localhost              │
│                                           │
│               [Cancel] [Change domain]    │
└───────────────────────────────────────────┘
```

- It is built with `modal` (`role="alertdialog"`), like [confirmations with content](components.md#confirm-modal): the field in a `form` with `wire:submit`, and in the `footer` “Cancel” (`ghost`) and the action's button, with a `wire:click` to the same action so that it shows it is loading.
- **Variant:** `primary` button if nothing is lost for good (changing the domain can be undone by changing it again); `danger` if something is.
- **Title and button** follow the rules above: the question with the verb and the name; the button, the same verb.
- **Initial focus on the field**, not on “Cancel”: the user opened the dialog to type. Enter confirms, the same as the button.
- **The field's `description` says the result** while typing (“It will be at shop.localhost”).
- **An error leaves the dialog open** with what was typed and the message on the field. The dialog closes when the action succeeds.

## Empty, loading and error states

| State | When | How |
|---|---|---|
| **Empty** | A list with no items yet (projects, add-ons) | `empty-state` with an icon, a title that says what is missing, a description that says what to do and the main action. If the list is empty because of a filter, the text says so and offers to clear it. |
| **Empty inside a card** | A part with no data (no containers, empty log) | A line of `muted` `text` inside the card that says why and what to do: “There are no containers. Start the project to create them”. |
| **Loading the first time** | Data that takes time (thumbnail, site check) | A `skeleton` in the shape of what is coming, or a `badge` with `loading` and the text of what is being done (“Checking site…”). Never a blank screen. |
| **Refreshing** | A [poll](../glossary.md#sondeo-periodico) or a *push* brings new data | No indicator: the content changes in place without moving the rest. |
| **Error in one part** | Something in a card fails (the logs could not be read) | A `danger` `callout` inside the card, with what happened and “Retry”. While it fails, the part stops polling; “Retry” reads again. The rest of the view keeps working. If the part is a `badge` (the site check), a `neutral` `badge` says it could not be checked, with the reason in its `tooltip`, and it is tried again at the pace of the fallback poll. |
| **Unexpected failure** | An action or a request of the window fails without Dockyard expecting it | A `danger` toast with a fixed sentence that points to the app's log, never the error itself or the error dialog. If it is a poll, it warns once and does not repeat until it works again. If Dockyard does not answer, an `info` toast, “Waiting for Dockyard to answer…”; if nothing changes in 5 seconds, it turns into a `danger` one, “Dockyard is not responding”. It closes on its own when it comes back. This way, closing the app does not show an error. A page that cannot be shown shows the [error screen](#error-screen). |
| **General error** | Docker is not responding | A `warning` `callout` at the top of the view that says what is going on and how to fix it (“Start Docker Desktop, OrbStack or Colima”). In managed mode it says that the Dockyard machine is not responding and offers “Start” ([`docker-callout`](components.md#docker-callout)). The actions that need Docker disappear; the rest can be viewed. |
| **The last operation failed** | An operation ended with an error | See [operation in progress](#operation-in-progress). |
| **The last operation ended with a warning** | An operation worked, but there is something the user should know (it did not trust the CA) | See [operation in progress](#operation-in-progress). |
| **The registry database cannot be read** | `dockyard.sqlite` is damaged or is not a database | See [recovering the registry database](#recovering-the-registry-database). |

## Recovering the registry database

If the [registry database](../glossary.md#base-del-registro) cannot be read, no section works: they all read projects or add-ons. The window stops showing them and shows a single screen that says what is going on and offers the two ways out.

```
┌──────────────────────────────────────────────┐
│ ● ● ●   Dockyard                             │
├──────────────────────────────────────────────┤
│              ⛁ (circle-stack)                │
│    The Dockyard database cannot be read      │
│  Your projects and add-ons are in            │
│  ~/.dockyard/dockyard.sqlite and that file   │
│  is damaged or is not a database.            │
│                                              │
│  [Start over…]  [Restore a copy…]            │
│                                              │
│  ┌ callout danger ─────────────────────────┐ │
│  │ file is not a database                  │ │
│  └─────────────────────────────────────────┘ │
│  In both cases, the damaged database is kept │
│  next to the original with the date in its   │
│  name. Your folders, their containers and    │
│  the volumes are not touched.                │
└──────────────────────────────────────────────┘
```

- `app-shell` **without a sidebar**: navigating would be of no use. Any route of the window leads to this screen while the database cannot be read, and this screen goes back to Projects as soon as it can.
- `empty-state` with `level` 1 (it is the only `h1`), icon `circle-stack`, the title and a description that says where the database is. In its slot, the two actions: “Restore a copy…” (`primary`, opens the system's file picker) and “Start over…” (`default`).
- Below, a `danger` `callout` with SQLite's error as it is, selectable, and a line of `muted` `text` that says what is kept.
- **“Start over…”** is confirmed ([destructive actions](#confirming-destructive-actions)): “Start with an empty registry?”, “Dockyard forgets your projects and add-ons. The damaged database is kept next to the original; your folders, their containers and the volumes are not touched, but the containers still running are left out of Stop all”, button “Start over”.
- **“Restore a copy…”** is not confirmed: the damaged database is not deleted and the chosen copy is not modified. If the copy is no good (it is not a Dockyard database, it is damaged or it is from a newer version), a `danger` toast says so and the screen stays the same.
- When either one succeeds, the window goes back to Projects with a `success` toast that says where the damaged database ended up. The sites and the add-ons' compose files are rebuilt from the new database.
- In the [menu bar panel](#menu-bar-panel) only the header, with “The database cannot be read” on the right, “Open Dockyard…” and “Quit” remain.

## Error screen

If a page cannot be shown (it does not exist, it fails while it is read or it is opened outside the app), the window shows a Dockyard screen, never Laravel's error page.

```
┌──────────────────────────────────────────────┐
│ ● ● ●   Dockyard                             │
├──────────────────────────────────────────────┤
│           ⚠ (exclamation-triangle)           │
│       Dockyard could not show this page      │
│  Try again. If it keeps happening, the       │
│  details are in Dockyard's log, in           │
│  Settings › Maintenance.                     │
│                                              │
│        [Back to Projects]  [Try again]       │
└──────────────────────────────────────────────┘
```

- `app-shell` **without the sidebar**, like [recovering the registry database](#recovering-the-registry-database): the page can fail before it knows what to show in it.
- `empty-state` with `level` 1, the icon, the title and the description of the case; in its slot, the actions. They are plain links: the screen does not depend on Livewire, which may be what failed.
- It does not show the error or its code: that goes to the app's log.

| Case | Icon | Title | Description | Actions |
|---|---|---|---|---|
| Does not exist (404) | `magnifying-glass` | “This page does not exist” | “The project may have been removed, or the add-on deleted.” | “Back to Projects” (`primary`) |
| Failed (500 and others) | `exclamation-triangle` | “Dockyard could not show this page” | “Try again. If it keeps happening, the details are in Dockyard's log, in Settings › Maintenance.” | “Back to Projects” (`primary`) and “Try again” (`default`, reloads) |
| Outside the app (403) | `lock-closed` | “Dockyard only opens from its app” | “Open Dockyard from Applications or from its icon in the menu bar.” | None: any link would lead to the same screen |

## Operation in progress

The slow actions (start, stop, restart, HTTPS, router, stop all) run in the background. The interface never blocks meanwhile.

1. **On clicking**, the button shows the loading state only while the operation is being launched (a fraction of a second).
2. **While it runs**, the operation wins: `status` shows “<operation>…” in `accent` with the spinning icon, the `state-dot` pulses, the Activity tab carries a pulsing dot and the lifecycle actions of that project disappear (another one cannot be launched on top). In the containers table they stay in their row, disabled, and the icon of the button in progress spins. The rest of the app stays available.
3. **The operation's log** is shown in the Activity tab: while it runs, with [`live-log`](components.md#live-log), which follows the end; when it ends, with `code` in log mode (`scroll-to-end`).
4. **On ending well**, the state goes back to its badge and, if the user launched the operation from this window, a `success` toast confirms it (“Started shop”).
5. **On failing**, a `danger` toast warns and in the project's view a `danger` `callout` “The last operation failed” appears with the failure's sentence and, if Dockyard recognises the cause, what to do (“Check your connection and try again”), and the “View log” button (opens Activity). Docker's output does not show in the toast or the callout: only in the log. The callout stays until the next operation.
6. **On ending with a warning** (it worked, but something is left to resolve, such as trusting the CA), the state goes back to its badge as when ending well, a `warning` toast warns and in the project's view a `warning` `callout` “The last operation ended with a warning” appears with the warning and the “View log” button. If what is missing is resolved in another view and is still pending, a second action leads to it (“Open Settings” while macOS does not trust the CA). It stays until the next operation.
7. **App-wide operations** (router, stop all, quit) are shown in the sidebar, in the menu bar panel and in Settings at the same time, with the same text.
8. **Cancelling.** While an operation of a project or of an add-on runs, the header of its Activity card (in the project's Activity tab; in the add-on, in its “Log” section) carries “Cancel operation” (`button` `sm` `ghost`, icon `x-mark`) next to the “In progress” badge. It cuts off something running, so it is [confirmed](#confirming-destructive-actions) with a `danger` `confirm-modal`: “Cancel the running operation of shop?”, “Dockyard stops “Starting” wherever it is. What it already did stays as it is: there may be containers running or half created. Afterwards you can start or stop shop again.”, button “Cancel operation” and, to close without doing anything, “Let it finish” (not “Cancel”, which would be confused with the action). On cancelling:
   - an `info` toast confirms it (“Cancelled Starting on shop”) and the state goes back to its badge: if containers were left half done, the status map already says “Partially running”;
   - the Activity card says “Starting · cancelled 1 min ago”, with a `neutral` badge “Cancelled” where “In progress” was, and the log ends with the line with the time and `Cancelled`;
   - there is no `callout`: there is nothing left to resolve, and a cancelled operation did not “fail”.

   “Cancelled” is a result of the operation, not a state of the [status map](foundations.md#status-map). App-wide operations are not cancelled from the interface: stop all has to finish on quitting, and trusting the CA or installing the CLI wait on a system dialog that already has its own “Cancel”.

9. **With the window behind.** If the user launched the operation from the app and, when it ends, the main window is not in front (or is closed), a system notification gives the result. Those launched from the CLI, the cancelled ones and the automatic thumbnail captures do not notify; nor does removing a project or deleting an add-on when it succeeds, because there is nothing left to open. The title is the result's sentence ([content](content.md#system-notifications)) and the text, what to do or the warning, never a command's output:

   | Result | Title | Text |
   |---|---|---|
   | Ended well | “Started shop” | — |
   | Ended with a warning | “Started shop, with a warning” | The warning |
   | Failed | “Could not start shop” | What to do, if Dockyard recognises the cause; otherwise nothing |

   Clicking it opens the window where the result can be seen: the project's Activity tab, the add-on's panel or Settings (router, CA, `dockyard` command). With the window in front there is no notification: the result is already visible in it.

10. **What does not exist yet.** Adding a project or an add-on also runs in the background. The dialog first checks what does not need Docker (name, folder, compose file, “Overwrite”, the [confirmation of the project's own compose file](#confirming-what-is-accepted-knowingly)) and shows its errors in it, like any [form](#forms-and-validation). Once past that check, the dialog closes, an `info` toast says “Adding shop…” and the list shows a provisional card right away:

    ```
    ┌ card ─────────────────────────┐   ┌ card ─────────────────────────┐
    │ ┌───────────────────────────┐ │   │ ┌───────────────────────────┐ │
    │ │        [SH]               │ │   │ │        [SH]               │ │
    │ └───────────────────────────┘ │   │ └───────────────────────────┘ │
    │ shop          ◌ Adding…       │   │ shop             ✕ Failed     │
    │ shop.localhost                │   │ Could not add shop: port 8080 │
    │                               │   │ is already in use.            │
    │                               │   │   [View log] [Discard]        │
    └───────────────────────────────┘   └───────────────────────────────┘
    ```

    - **While it runs:** monogram, name, domain and `status` with the operation (“Adding…”). No actions and no link: there is no page to open yet.
    - **On ending well**, the card becomes the project's or the add-on's card, with its actions. It does not navigate to its page on its own: the user may already be on something else.
    - **On failing**, the card stays with `status` `failed` (“Failed”), the failure's sentence and, if the cause is recognised, what to do, in small text, and two `sm` actions: “View log” (opens a `modal` with the log in `code` log mode) and “Discard” (`ghost`, removes the card). There is no `callout`: there is no page to put it on.
    - “Start when added” for an add-on goes on in the same operation.

    What acts on something that already exists follows points 1 to 9 unchanged: “Analyze again” (“Updating the registration…”), saving a project's configuration (“Saving the configuration…”) and [changing its domain](#confirming-with-a-value) (“Changing the domain…”). On changing the domain, if the user is still on the page, it moves on its own to the new address with a `success` toast (“shop is now at shop.localhost”); if it fails, the last operation's `callout` shows on the page with the previous name.

Each change that arrives by polling is not announced to the reader; the result of what the user launched is (through the toast).

## Container logs

A project's Logs tab, the Logs section of an add-on's panel and the [router log](#environment) in Settings follow the output of their containers while they are open, with [`live-log`](components.md#live-log) in the `live` state.

- **What is shown:** the last 300 lines of `docker compose logs` (the limit: the oldest go away as new ones arrive), sorted by their time across all the containers, so what is new always ends up at the bottom. The card's description says so: “The last 300 lines of docker compose logs, live while this tab is open”.
- **How it arrives:** the component polls every 2 s, only while the log is visible, and each poll reads the last lines again with a short process that ends on its own. Switching tabs or closing the window leaves no `docker` process running.
- **Pause:** “Pause”, or scrolling up by hand, stops reading: the text stays still to read or copy it. “Follow”, or going back to the very bottom, reads again and jumps to the end.
- There is no “Refresh” button: the log is already up to date while it is being followed.
- **Loading:** the first read waits behind a `skeleton` the height of the log.
- **The router log is read as text, not as JSON.** Caddy writes one JSON line per event; the log shows each one as `[hora] NIVEL  origen  mensaje  campo=valor …`:

  ```
  [11:51:51] INFO   tls.obtain  certificate obtained successfully  identifier=shop.localhost
  [11:52:03] ERROR  http.log.error  dial tcp: connect: connection refused  request="GET shop.localhost/" status=502
  ```

  - The time, in the computer's time zone, as in an operation's log; the level in uppercase and aligned, with its level's color.
  - From the request, only the method, the host and the path. `err_id` and `err_trace` are not shown: they do not help to understand the error. A value with spaces goes in quotes; a nested one, as JSON on one line.
  - A line that is not JSON (a warning when the container starts) is shown as it is.
  - In the terminal, `docker logs dockyard-caddy` still gives Caddy's JSON.

## Notifications

| Channel | When | Examples |
|---|---|---|
| `toast` | The result of something the user just did in this window | “Started shop”, “Copied the .env”, “Could not trust the certificate authority” |
| `danger` `toast` | A failure of the app itself, even if the user did not launch it (a poll) | “Dockyard ran into a problem and could not finish”, “Dockyard is not responding” |
| `callout` | Something that stays true until it is resolved | Compose file with problems, Docker is not responding, the last operation failed |
| Native system notification | Something important when the window is not in front | Quitting failed and the app stays open; an operation the user launched ended ([Operation in progress](#operation-in-progress), point 9) |
| Nothing | Changes that arrive on their own (another process, the CLI) | The list updates in place |

- A toast says what happened in one sentence; if it failed, also what to do. Success ones go away on their own after 5 s; error ones stay until they are closed.
- The same warning is not repeated through two channels in the same window, except an operation's failure or warning (toast to find out, callout to resolve it).
- The paths in messages go through `PathMask` (the user's folder shows as `~`).
- A failure that repeats (a poll that fails every time) is told once: its toast carries a `key` and replaces the previous one instead of stacking.

## Tables and lists

- **Table** (`table`) when there are several columns to compare (containers with image, state and ports). **List of rows** (`check-row`, `detail-list`) when each row is one thing with its explanation.
- Tables go inside a card with `card.body flush`, aligned with the card's padding.
- The first column identifies the row (`variant="strong"`); the state goes with `state-dot` and its word; figures on the right with tabular numbers; row actions, at the end, with `ghost` `sm` buttons or icon buttons with their name.
- The project list uses cards with a thumbnail in a grid, not a table: it is the main view and each project is recognized by how it looks (see [Project list](#project-list)).
- No pagination: Dockyard's lists are short. If one grows (logs), its height is limited and it scrolls.

### Project list

```
┌ card ─────────────────────────┐  ┌ card ──────────────────────────┐
│ ┌───────────────────────────┐ │  │ ┌────────────────────────────┐ │
│ │ thumbnail 16/10           │ │  │ │        [SH] (no capture)   │ │
│ └───────────────────────────┘ │  │ └────────────────────────────┘ │
│ shop                ● Running │  │ blog               ○ Stopped   │
│ Laravel 12 · ~/Code/shop      │  │ Vite 6 · ~/Code/blog           │
│ Address     🔒 shop.localhost │  │ Address     🔓 blog.localhost  │
│ Containers              2/4   │  │ Containers                 —   │
│                     [↻] [■]   │  │                          [▶]   │
└───────────────────────────────┘  └────────────────────────────────┘
```

- A grid of `card` with `space-4` between cards. The columns depend on the content's width, not the window's (container query): one, two from 672 px (`@2xl`), three from 896 px (`@4xl`) and four from 1280 px (`@7xl`). That way the minimum window (960×640) already shows three.
- **At the top, the [thumbnail](../glossary.md#miniatura)** across the card's full width, in `aspect-thumbnail`, cropped from the top (`object-top`) and separated from the body by a `subtle` line. Without a capture, the stack's `lg` `monogram` centered on `surface-sunken`. Clicking it opens the detail.
- **Body:** the name (`heading`, a link to the detail) and, below it, the framework with its version and the folder (`small`, `muted`, on one line that is cut off); on the right, `status`. If the folder no longer exists, a `danger` `badge` “Folder not found”.
- **Facts** in a two-row `<dl>` like the add-ons' one: “Address”, with the padlock and the domain as a link that opens the site, and “Containers”, `2/4` (the running ones and the project's ones, “2 of 4 running” for screen readers; “—” if it has none), with the note “· 1 stopped by you” if the user stopped any by hand or “· 1 keeps restarting”. The card of an add-on only has the “Container” row to say “Keeps restarting”.
- If the last operation failed, `small` `danger` “Failed: …” cut off, with the full message in a `tooltip`. If it ended with a warning, the same in `warning`: “Warning: …”.
- **Actions** at the bottom, on the right: start, or restart and stop, with `ghost` `sm` icon buttons and their name (“Start shop”). While an operation is in progress they are not shown; the `status` says what is being done.

#### Bulk actions

Starting, restarting or stopping several projects at once, choosing them in the list.

```
[🔍 Search…] [All · 4|Running · 2|Stopped · 2]      [☑ Select all] 2 selected [▶ Start] [↻ Restart] [■ Stop]

┌ card ─────────────────────────┐
│ ┌ thumbnail ────────────────┐ │
│ └───────────────────────────┘ │
│ ☑ shop             ● Running  │
```

- **Choosing:** each card carries a `checkbox` before the name, with “Select shop” as its accessible name. Only with Docker answering: without it there is nothing to start.
- **Select all:** at the end of the toolbar, a `checkbox` labelled “Select all” chooses or clears all the projects that are visible; with only some chosen, it is indeterminate. What the search or the filter hides leaves the selection: nothing is ever acted on that cannot be seen.
- **Selection bar:** with something chosen, after “Select all”, the count in `small` (“2 selected”, announced with `aria-live="polite"`) and “Start” (icon `play`), “Restart” (`arrow-path`) and “Stop” (`stop`), `sm` buttons. Each one acts on the chosen projects it applies to, like the card's buttons: “Start”, on the stopped ones; “Restart” and “Stop”, on the rest. A button that applies to none is disabled, and those that already have an operation in progress are skipped.
- **On clicking:** each project is launched as its own [operation](#operation-in-progress), so each card says what is being done and warns when it ends. A single toast announces it (“Starting shop, blog…”) and the selection is cleared. If a terminal command holds one of them, its failure shows in a `danger` toast, as from the card. It is not confirmed: it is reverted with another click, as on the card.

## Project services

The “Services” tab of a project's detail, between “Overview” and “Compose”. It says what Dockyard does with each [service](../glossary.md#servicio) of the compose file and lets you change it without touching the file: what the user chooses wins over the [`dockyard.*` labels](../glossary.md#etiquetas-dockyard), and these over what Dockyard detects. It is built from components that already exist.

```
┌ card ──────────────────────────────────────────────────────────────┐
│ Services                                                           │
│ What you choose here wins over the dockyard.* labels of the comp…  │
│────────────────────────────────────────────────────────────────────│
│ Service   Address                  Port    Source                   │
│ app       shop.localhost             8080  [Yours]     [Configure]  │
│ vite      vite.shop.localhost        5173  [Label]     [Configure]  │
│           Vite                                                      │
│ db        —                             —  [Detected]  [Configure]  │
│ admin     ⚠ No longer in the compose file  [Yours]     [Forget]     │
└────────────────────────────────────────────────────────────────────┘
┌ card ──────────────────────────────────────────────────────────────┐
│ Host ports                                                         │
│ Two projects cannot publish the same port of this Mac at once.     │
│────────────────────────────────────────────────────────────────────│
│ ⚠ 3306 in db                         [Use 3307] [Stop publishing]  │
│   blog (db) also publishes it.                                     │
│ ✓ 6379 in redis → 6380                                [Undo]       │
│   Applied in the override; the compose file does not change.       │
└────────────────────────────────────────────────────────────────────┘
```

- **“Services” card.** `card.header` “Services” with “What you choose here wins over the `dockyard.*` labels of the compose file and over what Dockyard detects. The compose file is not touched.”. In the body (`flush`), a `table` “Services” with one row per service of the compose file, in its order:
  - **Service** (`strong`, `mono`).
  - **Address:** the project's domain on the web service, `<subdomain>.<domain>` on one with an [extra subdomain](../glossary.md#subdominio-extra), “—” on the others. A Vite server carries the `info` `badge` “Vite” below it.
  - **Port** (`align="end"`, `mono`): the container port the router reaches; “—” if it is not routed.
  - **Source:** `accent` `badge` “Yours” (the user chose it), `info` “Label” or `neutral` “Detected”.
  - **Action:** “Configure” (`ghost`, `sm`, accessible name “Configure <service>”), which opens its dialog.
  - **Services that are gone.** A service the user configured that disappeared from the compose file stays in the table, at the end, with a `warning` `badge` “No longer in the compose file” in Address and “Forget” (`ghost`, `sm`) as its action, which deletes its configuration without confirming: it changes nothing that is running. If it comes back to the compose file, it gets back what was chosen.
  - **A service with `network_mode`** cannot join the [shared network](../glossary.md#red-compartida): its address is “—”, the dialog says why and does not let it be chosen as the web service or be given a subdomain.
- **“Configure <service>” dialog.** `modal` `dialog`, with “Change how the router reaches this service. It is applied when you save, without touching the compose file.”:
  - An `inline` `field` with a `checkbox` “Web service”, description “The domain of the project (<domain>) points at this service.”. The current web service has it checked and it cannot be unchecked: it is changed by checking another one.
  - A `field` “Subdomain” with the “Optional” badge: a `mono` `input.group` with the suffix `.<domain>`. Disabled on the web service. Validated on saving: a single DNS label, not used by another service.
  - A `field` “Port” with a `mono` `input`, description “The container port the router reaches.”. It proposes the detected one.
  - An `inline` `field` with a `checkbox` “Vite server”, description “Dockyard gives it the certificate of the site and reaches it for the thumbnails.”.
  - **Footer:** on the left, if the source is “Yours”, “Back to the compose file” (`ghost`), which deletes the choice; on the right, “Cancel” (`ghost`) and “Save” (`primary`). Saving closes the dialog and runs in the background as the project's operation (“Saving the configuration…”, [Operation in progress](#operation-in-progress)): it rewrites the override and the site and reloads Caddy. If the project is running, the final toast reminds that the override's changes apply when it restarts.
- **“Host ports” card.** It only appears if some port the project publishes clashes with that of another registered project or of an add-on, or if there is already a saved choice. `card.header` “Host ports” with “Two projects cannot publish the same port of this Mac at once.”. A list of `check-row`:
  - **Clash:** `warning`, title “<port> in <service>”, description with who else publishes it (“blog (db) also publishes it.”). Actions: “Use <free>” (`sm`, the first port nobody uses from the next one up) and “Stop publishing” (`ghost`, `sm`). They are saved in the request, without confirming: they change nothing running.
  - **Saved choice:** `ok`, title “<port> in <service> → <new>” or “<port> in <service>: not published”, description “Applied in the override when the project starts; the compose file does not change.”. Action “Undo” (`ghost`, `sm`).
  - **On starting** with an unresolved clash against something that is running, the operation fails with a message that names the port and leads to this tab.
- **CLI.** The same is done with `dockyard service`: `list`, `set <service>` (`--web`, `--host=`, `--port=`, `--vite`, `--publish=<port>:<new>`, `--unpublish=<port>`) and `reset <service>`.

## Copying

What the user has to paste somewhere else (commands, `.env`, credentials, compose snippets) carries a copy button: in `code` (top bar), in `detail-row` (`copy`) or in `copy-field`. On copying, the button says “Copied” for 1.5 s and no toast is needed. The real value is always copied, even if it is shown masked with `~`.

A long value in a narrow column, such as the public address of a shared project, goes in a [`copy-field`](components.md#copy-field), which does not break it into several lines.
