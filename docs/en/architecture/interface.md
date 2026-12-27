# Interface

How the interface is built inside: which [Livewire](../glossary.md#livewire) pages and components there are, how they learn about changes, how they talk to the system and who can open them. It is for whoever adds a screen or an action, or investigates why a window does not update.

How each piece looks and behaves (colors, components, patterns, accessibility) is in the [Design System](../design/README.md); here only the code is explained.

What the person using the app sees and can change is in the manual: [user manual](../manual/README.md).

## Pieces

Livewire 4 with class components in [app/Livewire](../../../app/Livewire), Tailwind v4 and the in-house `<dock:…>` component library (inside, `<x-dock::…>`), without Flux or any other third-party library. Each page is a component with its route in [routes/web.php](../../../routes/web.php) and its view in `resources/views/livewire`:

| Route | Component | What it shows |
|---|---|---|
| `/` (`projects.index`) | `Projects\Index` | The list of [projects](../glossary.md#proyecto): one card per project and per each one being added, with a search box (`?q=`) and a status filter (`?filter=`; an unknown one shows all). Adding is a separate component (see below). |
| `/projects/{slug}` (`projects.show`) | `Projects\Show` | A project's detail: header, notices of the last operation and tabs (the active one goes in the address, `?tab=`): Overview, Compose, Container logs, Activity and [Caddy](../glossary.md#caddy). Each tab is a separate component (see below). |
| `/addons` (`addons.index`) | `Addons\Index` | The [add-ons](../glossary.md#complemento): one card per add-on and per each one being added, or the catalog if there are none. Adding, each one's side panel (`?addon=`, `?panel=`) and opening it in the database client are separate components (see below). |
| `/settings` (`settings`) | `Settings` | Settings: the environment, the preferences, the appearance and the maintenance. The page keeps no state and does not poll; each part, except the appearance, is a separate component (see below). |
| `/menubar` (`menubar`) | `MenuBar\Panel` | The panel that opens from the menu bar icon. |
| `/recovery` (`registry.recovery`) | `RegistryRecovery` | The screen to recover a registry database that cannot be read: restore a backup or start from scratch (see [persistence.md](persistence.md#a-database-that-cannot-be-read)). It has no sidebar. |
| `/gallery` (`gallery`) | `Gallery` | Every `<dock:…>` component in all its states. It only exists locally and in the tests. |
| `/thumbnails/{slug}` | `ThumbnailController` | A project's [thumbnail](../glossary.md#miniatura) (see [thumbnails.md](thumbnails.md#showing-the-thumbnail)). |

Inside the pages there are more components:

- **The tabs of a project's detail**: `Projects\Show\Overview` (Overview), `Show\Services` (Services: how Dockyard routes each service and where that comes from, with a dialog to change it without touching the compose file), `Show\Compose`, `Show\Activity` and `Show\Caddy`, plus `ContainerLogs` in Container logs. They inherit from `Projects\Show\Tab`, which carries the locked slug, reads the project once per request and polls on its own. The page mounts only the visible tab; the others show a `skeleton` until they are chosen and their component arrives. The page passes them `busy` (`#[Reactive]`): if the project has a running operation, the actions that would launch another disappear in every tab. A tab that launches an operation sends `project-operation-started` and the header shows it at once. The Overview form is mounted again when what it edits changes (name, web service or port), also from another window or the CLI. “Change domain…” belongs to the page: Overview opens its dialog with `$parent.openRename()`. Removing the project belongs to Overview and cancelling the operation, to Activity. The buttons of each service, in the containers table, belong to Overview too: the service name comes from the browser, so it launches the operation only if that service has a row in the table.
- **Adding projects**: `Projects\Create`, the dialog that opens with the `add-project` event: choose a folder, preview what is detected and register. If the folder has no compose file, one is generated when registering; if it has its own, it warns and asks for confirmation. Everything it decides (the slug, whether the folder is already registered, whether the name clashes with another) it computes again on the server from the folder and the name, with `Dockyard::preview()`; the preview neither travels to the browser nor comes back from it. The folder must be an absolute path (a relative one would be read from the app's folder) and the name, 255 characters at most. When it launches the registration it sends `project-changed` and the list shows the provisional card at once.
- **The Add-ons pieces**: `Addons\Create`, the add dialog, which opens with the `add-addon` event (with the type chosen in the catalog); `Addons\Manage`, the side panel, which the page mounts only for the add-on in `?addon=` and removes when it closes (`addon-panel-closed`); and `Addons\OpenInClient`, which asks for confirmation and opens the connection in the database client chosen in Settings from the card or from the panel (event `open-in-client`), with native dialogs inside the app. The event carries the add-on's key and, if needed, the name of a database or `administrator: true`, never credentials: the component looks them up in the registry when it asks and again when it opens, and a name that is not in it opens nothing. The panel carries the header (status, lifecycle, the database client, console, delete), the confirmation to cancel the operation and the Log section; its Connection, Databases (only in MySQL, MariaDB and PostgreSQL) and Settings sections are `Manage\Connection`, `Manage\Databases` and `Manage\Settings`, which inherit from `Addons\Manage\Section` (the locked key, reactive `busy`) and are mounted only when visible, like the detail tabs. Whoever changes an add-on or launches an operation on it sends `addon-changed`, and the page and the panel show it at once. Connection does not poll: nothing of what it shows changes with the panel open except from Settings, and it is mounted again when chosen. Databases reuses it in a dialog for the connection of each database (`database`, locked). The passwords are only in the HTML the view paints, never in a public property or in the snapshot.

- **`RouterStatus`**, in the sidebar of every page: whether Docker answers, whether the router is running and a button to start or stop it.
- **The site badge**, in the detail header: whether the site answers, by the last [probe](../glossary.md#sonda) the supervisor published (see [thumbnails.md](thumbnails.md#in-the-project-view)). It is not a component: `Projects\Show` paints it with [`App\View\SiteBadge`](../../../app/View/SiteBadge.php), without requesting the site.
- **The parts of Settings**: `Settings\Environment`, the environment checks (Docker, [router](../glossary.md#router), CA, DNS, data directory and CLI) with the actions of each one; `Settings\ContainerRuntime`, the [container runtime](../glossary.md#entorno-de-contenedores) and, in managed mode, the Dockyard machine with its resources, “Start”, “Restart” and “Stop” (which confirms); `Settings\Preferences`, the form, which does not poll, so nothing repaints it while typing; and `Settings\Maintenance`, “Stop all” with its confirmation. The appearance is stored in the browser and the page itself paints it. If saving the preferences launches an operation (the ports or the network exposure change), `Preferences` sends `router-operation-started` and Environment shows it at once in the router row.
- **`ContainerLogs`**, in a project's logs tab and in an add-on's panel: the latest logs of its containers. `docker compose logs` can take up to 30 seconds, so it is `#[Lazy]` (it loads when its tab is shown) and `#[Isolate]`: the page and its polling never wait for it. If it cannot read them, “Retry” (`follow()`) reads them again.

Each component carries a PHPDoc that says what it shows and what it is in charge of, and its actions that are not obvious, their own.

### Rules for a component

What has to be kept when adding a screen or an action:

- **One responsibility per component.** A large page is split into pieces that are mounted only when visible, on a common base when they share something (`Projects\Show\Tab`, `Addons\Manage\Section`). Size is not the rule: the rule is that anyone can pick it up.
- **Views decide nothing.** They receive the data already prepared (labels, tones, which buttons go) and, outside the `dock` library, carry no `@php`, `match`, nested ternaries in attributes or `{!! !!}` (`tests/Feature/ViewsTest.php` checks it). A sentence with code in it is built by the component with `App\View\InlineCode`, which escapes each value, and the buttons that depend on the state arrive as `App\View\ActionButton`. What repeats is a `<dock:…>` component (for example `lifecycle-buttons`, `operation-failure` and `docker-callout`), defined first in the [Design System](../design/components.md).
- **Nothing that comes back from the browser decides.** The public properties that identify something (`slug`, `addon`) carry `#[Locked]`; the user's inputs are validated in the component before reaching the domain, and what is computed from them (the add preview, for example) is computed again on every request instead of being kept in the component. An unknown value in the address (`?tab=`, `?panel=`, `?filter=`) falls back to the default one.
- **Non-trivial Alpine goes in `resources/js/dock`**, as named `Alpine.data()` (`dockCopy`, `dockCode`, `dockTabGroup`…); only one-line states stay in the view, such as showing a password.

With an unreadable registry database, the `EnsureRegistryIsReadable` middleware sends any other page to `/recovery`, and the menu bar panel says so in one line.

**All logic goes through the [facade](../glossary.md#fachada).** Components read and act through `App\Dockyard\Dockyard`, without touching its collaborators. Outside it they only use `Operations` and `Host` (opening a URL or Finder); the editor, the terminal, the database client, the CA, the certificates, the container runtime and opening at login go through the facade. Slow actions are launched as [operations](../glossary.md#operacion) (see [operations.md](operations.md)).

### Layouts and `<dock:…>` components

- `layouts/app.blade.php`: `<dock:app-shell>` with the collapsible sidebar (Projects, Add-ons, Settings and `RouterStatus`), the notices region and `OperationOutcomes`, which shows the outcome of each operation launched from the window. The latter goes inside `@persist`: it stays up when changing pages. Links use `wire:navigate`: changing pages does not reload the window, and focus goes to the new view's `h1`.
- `layouts/menubar.blade.php`: the one for the menu bar panel. Inside the app its background is transparent, so that the macOS menu effect shows (`vibrancy('menu')`, set by `NativeAppServiceProvider`); in a browser, solid.
- Anonymous components are in `resources/views/dock` and class ones in `App\View\Components\Dock`; `DockServiceProvider` registers them and translates `<dock:x>` into `<x-dock::x>`. Their API, in [components.md](../design/components.md).
- Colors come only from the [tokens](../glossary.md#token-de-diseno) in `resources/css/tokens.css`.

## When it updates

A window shows state that changes outside it: other windows, the CLI, the operations and Docker itself. There are three mechanisms, from the fastest to the fallback.

### On the supervisor's notice

Every component that uses the `InteractsWithDesktop` *trait* listens to `native:App\Events\StateChanged` (`refreshState()`, empty) and renders again when it arrives. The [supervisor](../glossary.md#supervisor) broadcasts it to every window in less than a second after a change (see [lifecycle.md](lifecycle.md#window-synchronization)).

Several components do something more on each request, whether it comes from the notice, the polling or an action (`hydrate()`):

- `Projects\Show` goes back to the list if the project is no longer registered (it was removed from another window or from the CLI), and its tabs stop being painted (`Projects\Show\Tab`).
- `Projects\Show` goes to the new slug when “Change domain” finishes (see [operations.md](operations.md#how-the-interface-sees-it)).
- `Addons\Manage` closes the panel if the add-on no longer exists, and its sections (`Addons\Manage\Section`) stop being painted.
- `Projects\Index` drops from the selection the projects that left the screen (stopped, removed or Docker stopped answering).
- `Settings\Environment`, `Settings\ContainerRuntime` and `Settings\LeftoverVolumes` check again what they show when Docker starts or stops answering, or when an operation that changes it ended.
- `LaunchLayer` follows the state of the launch, and `Onboarding\Assistant` catches up with the operations that ended since the last request.
- `OperationOutcomes` announces the operations that ended since the last request.

The notice only exists inside the app: in a browser nothing arrives.

### By periodic polling

As a fallback, each component renders again with `wire:poll` ([periodic polling](../glossary.md#sondeo-periodico)). Inside the app, the supervisor's notices bring every change, so polling only covers one that gets lost: every 30 seconds. The exception is the log of a running operation, because the supervisor does not watch the logs: while it is visible, the screen polls at its working pace. In a browser no notice arrives and polling is all there is. `InteractsWithDesktop::pollInterval()` decides it.

| Component | In the app | In the app, with the log of a running operation visible | In a browser: normal / with work in progress |
|---|---|---|---|
| `Projects\Index` | 30 s | 2 s (the log of a project being added) | 8 s / 2 s |
| `Projects\Show` and its Overview, Services, Compose and Caddy tabs | 30 s | — | 6 s / 1.5 s |
| `Projects\Show\Activity` | 30 s | 1.5 s | 6 s / 1.5 s |
| `Addons\Index` | 30 s | 2 s (the log of one being added) | 8 s / 2 s |
| `Addons\Manage` and its Databases and Settings sections | 30 s | 2 s (the panel, in its Log section) | 8 s / 2 s |
| `Settings\Environment` and `Settings\Maintenance` | 30 s | — | 15 s / 2 s |
| `MenuBar\Panel` | 30 s | — | 10 s / 2 s (also while quitting) |
| `RouterStatus` | 30 s | — | 5 s |
| `ContainerLogs` (the logs of a project, an add-on or the router) | 2 s while visible and not paused (`wire:poll.visible`) | — | same |

`ContainerLogs` does not change inside the app: the containers' logs are not in the supervisor's fingerprint. Each poll reads the last lines again (`ContainerLogs::LINES`; how many, in the [manual](../manual/projects.md#the-project-view)) with `docker compose logs --tail` (or `docker logs --tail` for the router), a process that ends on its own. Compose reads every container at once and writes what arrives first, so each read puts them in another order: `ComposeLogs::inTimeOrder()` sorts the lines by their time (the errors of Compose, which have none, stay at the end) and lines up the bar after the longest container name, because Compose pads each line differently, so the log does not jump between containers on every poll; there is no `logs -f` that could be left hanging when changing tabs or closing the window. When paused (the user scrolled up in the `live-log`), the poll neither reads again nor renders. It is loaded lazily (`#[Lazy]`) and isolated (`#[Isolate]`), so as not to delay the tab or add to the requests of other components.

`wire:poll` keeps the interval it started with: if the attribute changes, the previous interval keeps running alongside the new one, so a screen that goes from 8 to 2 seconds never goes back to 8. A `wire:key` on the component's root element is not enough either. That is why whoever changes pace polls from its own hidden element, with one `wire:key` per interval: when it changes, Livewire creates it again and the previous interval disappears with it. This was checked in a browser, with Pest's browser plugin. `RouterStatus` polls from its root: its interval depends only on whether it is the app, which does not change.

### When the panel gets focus

The menu bar panel renders again every time its window gets focus (`x-on:focus.window="$wire.$refresh()"`), that is, every time it opens.

### How much a render costs

Each render reads the files it needs. With several windows open and the polling, that adds up, and more so if each render asked Docker: a `docker version` and a `docker ps` per screen, which with a hung Docker would leave the window waiting until PHP's limit (a 500 error after 30 seconds).

That is why the windows do not ask Docker: whether it answers and what is running come from `state/_docker.json`, which the supervisor publishes (see [lifecycle.md](lifecycle.md#the-docker-state)). If the file is stale (the app closed, the supervisor dead), a single `docker ps` answers both for the request.

`tests/Feature/Livewire/RenderCostTest.php` measures what one poll of each screen does (`refreshState`, like a new request) with two projects (one with HTTPS and a finished operation), two add-ons, the CA and `config.json`, and Docker with the router, one project and one add-on running, published by the supervisor. Current measurement:

| Screen | Processes | Files opened | Database queries | System checks | HTTP requests |
|---|---|---|---|---|---|
| Projects | 0 | 4 | 3 | 0 | 0 |
| A project's detail: the header | 0 | 7 | 4 | 0 | 0 |
| Detail: Overview tab | 0 | 5 | 4 | 0 | 0 |
| Detail: Services tab | 0 | 4 | 7 | 0 | 0 |
| Detail: Compose tab | 0 | 3 | 3 | 0 | 0 |
| Detail: Activity tab | 0 | 2 | 1 | 0 | 0 |
| Detail: Caddy tab | 0 | 3 | 1 | 0 | 0 |
| Add-ons | 0 | 3 | 1 | 0 | 0 |
| An add-on's panel: the header and Log | 0 | 2 | 1 | 0 | 0 |
| Panel: Connection section | 0 | 0 | 1 | 0 | 0 |
| Panel: Databases section | 0 | 2 | 2 | 0 | 0 |
| Panel: Settings section | 0 | 2 | 1 | 0 | 0 |
| Settings: Environment | 0 | 2 | 0 | 0 | 0 |
| Settings: Container runtime | 0 | 1 | 0 | 0 | 0 |
| Settings: Maintenance | 0 | 2 | 0 | 0 | 0 |
| Settings: Leftover volumes | 0 | 2 | 0 | 0 | 0 |
| Menu bar panel | 0 | 4 | 5 | 0 | 0 |
| Router status (sidebar) | 0 | 2 | 0 | 0 | 0 |
| Launch layer, after a successful startup | 0 | 1 | 0 | 0 | 0 |

- **A project's state** costs one query on each screen that shows it: the services the user stopped by hand. The lists make it once for every project.
- **Files opened:** reading the Docker state opens two (`_docker.lock` to know whether it is valid and `_docker.json`), instead of launching two processes. Every opening of a file of the home or of a project counts, also the second one of the same file; `config.json` is opened once per request, because `Settings` keeps what it read while the file does not change. It does not count listings with `glob()` or the SQLite database.
- **System checks:** the calls to `Host` that in the app query DNS, open a socket or read system files; in the tests they are simulated.
- **Database queries:** the test polls one minute after registering the projects, as in the app. In the same second, `ProjectDetector::changedSince()` would consider the files changed and detect the stack again, with two extra `update`s.
- **Environment, in Settings,** checks the environment (Docker, trust in the CA, DNS, the `dockyard` command and where the home is) on entering, on clicking “Check again” and when something it depends on changes: Docker starts or stops answering, or an operation of the CA or of the command finishes. What it found is kept in the component (`$environment`, locked); a poll only repaints it. If Docker did not answer when it checked, it does not ask Docker about the router: the “Router (Caddy)” row stays at “Missing”, without buttons. Container runtime asks Colima about the machine on entering, on clicking “Check again” and when a machine operation finishes, like Environment; a poll only reads `config.json` (the mode): the resources and the folders are kept in the component with the rest of what it found. Maintenance reads the Docker state to know whether “Stop all” can be clicked; the two parts add up to 4 files per notice, and Preferences does not poll. Leftover volumes asks Docker for the volumes on entering, on clicking “Check again”, when a deletion finishes and when Docker starts or stops answering; what it found is kept in the component (`$volumes`, locked), and a poll only reads the Docker state and the state of the `volumes` operation.
- **The detail** adds up the header and the visible tab: with Overview, 13 files and 8 queries per notice. The header also reads the check of the sites (`_sites.json`, and `_docker.lock` again to know whether it is valid). Each read of the compose file also reads the services' settings (`project_services`), to apply what the user chose: one more query per component. With the Docker CLI, instead of reading the compose file, the fingerprint of its files and of the `.env` is computed and the stored [resolved model](../glossary.md#modelo-resuelto) is used: the same files, without processes while they do not change. Each tab is a component that is only mounted when visible; the header and the tab each read the project on their own.
- **Add-ons** makes a single query: adding is a separate component. Adding and the database client dialog read nothing while they are closed; the page and the panel read which client was chosen when they mount, not on every poll. With the panel open, the panel and its visible section are added: with Connection, 5 files and 3 queries per notice.
- **Projects** has adding in a separate component, which reads nothing while it is closed.
- **The launch layer** is in the window's layout and polls every 5 seconds on every page. Normally it only reads the state of `launch`; only while that startup is preparing Docker, or if it failed, does it also read the Docker state to decide whether it covers the window (see [lifecycle.md](lifecycle.md#the-launch-layer)).
- A screen shown inside another adds its cost: Projects, the detail, Add-ons and Settings carry the router status in the sidebar and the launch layer.

The test compares each poll with this table and checks separately that, with the state stale, Projects launches only `docker ps`: a change that moves a figure updates it in both places.

What the table does not measure was measured on 2026-12-06, with a copy of a real home (one project, the router running and thumbnails disabled) and `DOCKYARD_DOCKER_BINARY` pointing to a fake `docker` that records each call:

| Measurement | Result |
|---|---|
| Supervisor CPU at rest, 5 minutes with Docker running (not counting its children) | 0.81 s (0.27 %) |
| Loading Projects, the detail, Add-ons and the menu bar with Docker stopped | 0.02 to 0.10 s, with the notice and without processes (up to 0.15 s and one `docker ps` with the state stale) |
| The same with Docker hung | 0.02 to 0.3 s, with the notice and without processes |
| Entering Settings, Docker stopped / hung | 0.06 s / 0.06 s |

- **CPU:** a single measurement, with `ps` at the beginning and at the end. The fingerprint does not read again the files that did not change: with 10 projects, each check reads none and takes 0.40 ms.
- **Screens:** the measurement is the request time with `curl`, against `php -S` as NativePHP serves the windows and with the supervisor publishing.
- **Settings** is the only screen that asks Docker (on entering and on checking again), and it does not do so if the state says Docker does not answer.

## Notices and errors

`InteractsWithDesktop` gives each component:

- **`notify($texto, $variante)`**: shows a notice (*[toast](../glossary.md#toast)*) in the window. It dispatches the `dock-toast` event ([`App\View\Toast`](../../../app/View/Toast.php)) that the layout's `<dock:toast />` region picks up. Variants: `success`, `warning`, `danger` and `info`. `danger` ones stay until they are closed; the rest go away after 5 seconds.
- **`attempt($callback, $éxito)`**: runs an action and turns errors into a `danger` notice instead of an error page. The text comes from [`App\View\Failure`](../../../app/View/Failure.php): an invalid compose file shows its errors; a `DockyardException`, its summary in the interface's language without the command's output, with what to do when the cause is recognised (`notice()`, see [translations](../guides/translations.md#domain-messages)); any other error, one sentence that points to the app's log, never its own message. What the notice leaves out (the unexpected error, the command's output) is written to Laravel's log. With `app.debug` on, an unexpected error is thrown as it is, to see its trace. The [warnings](operations.md#warnings) the domain left come out each in a `warning` toast, instead of the success one: the action was done, but not everything took effect.
- **`operate($clave, $etiqueta, $comando)`**: launches an operation and shows an `info` notice with the label; when it finishes, `OperationOutcomes` shows its outcome (see [operations.md](operations.md#when-it-finishes)). If it launches nothing because it was already running, it does not notify; it returns whether it launched it.
- **`toast($toast)`**: shows an already built `App\View\Toast`, such as an operation's outcome.

An action that fails outside `attempt()` doesn't open Livewire's error dialog either: [`App\Livewire\ActionFailures`](../../../app/Livewire/ActionFailures.php) listens to Livewire's `exception` event, shows the same `danger` notice as `attempt()` and lets the component render as usual. It only covers the actions the user started: a poll, a lazy load or a view that fails go on to the request's response. Validation and HTTP errors keep their handling, and with `app.debug` on an unexpected error is thrown as it is.

An operation's failure never shows the command's output: the notice says what happened and carries “View log”. In Settings and on the provisional cards of Projects and Add-ons, [`ShowsOperationLogs`](../../../app/Livewire/Concerns/ShowsOperationLogs.php) opens that log in a dialog, with the home folder as `~`; each component lists the operations it shows and any other key is ignored.

A request that still fails (a view, a poll, a lazy load) doesn't answer with Laravel's error page: [`App\Http\FailureRenderer`](../../../app/Http/FailureRenderer.php), registered in `bootstrap/app.php`, answers Livewire's requests (the `X-Livewire` header) with a JSON `{"message": …}` holding `Failure`'s text and status 500. HTTP errors keep their response, and with `app.debug` on the page with the trace stays.

In the window, [`resources/js/dock/requests.js`](../../../resources/js/dock/requests.js) intercepts Livewire's requests (`Livewire.interceptRequest`) and never lets its error dialog open: the JSON's `message` shows in a `danger` toast; any other failed answer, a fixed sentence; a 404 reloads the page to show the error screen; with no answer, an `info` toast, “Waiting for Dockyard to answer…”, which turns into a `danger` one, “Dockyard is not responding”, if there is still none after 5 seconds, and which closes as soon as Dockyard answers. The wait is there for ⌘Q: the app's server ends just before the window, and closing is not an error. A 419 does not reload: here it is almost always an error, not an expired session. Each toast carries a key, so a poll that keeps failing warns only once. With `app.debug` on (`data-dock-debug` on the toast region) the dialog with the trace stays.

`ContainerLogs`, which polls on its own, shows its own failure in place, without going through the request: it catches the error while reading and shows a `danger` `callout` “The logs could not be read” with “Retry” and no `wire:poll`. The error goes to the app's log and, with `app.debug` on, is thrown as it is. The site badge has no failure of its own: when the check itself fails, the supervisor publishes it and the badge says “Could not check the site” (`neutral`).

The menu bar panel has no toast region (it is narrower than one): [`menubar.notice`](../../../resources/views/dock/menubar/notice.blade.php), which `menubar-shell` places outside its `role="menu"`, shows the `danger` and `warning` toasts sent in the panel, one at a time, until it is closed or the panel loses the focus. It carries the sentences of `requests.js`, so a request that fails in the panel ends there too; the wait, which is `info`, is not shown in it.

A page that cannot be shown displays the [error screen](../design/patterns.md#error-screen) from `resources/views/errors/`: `404`, `403`, `4xx` and `5xx`, built on `errors/page`; `4xx` and `5xx` show the same, `errors/unexpected`. Laravel looks for the exact code's view first and ships its own for 401, 402, 419, 429, 500 and 503, so those codes have a file of their own that includes `4xx` or `5xx`. They are static, with plain links and no `wire:*`, because Livewire may be what failed.

## Talking to the system

The actions that leave the window (opening the browser, Finder, the editor, a terminal, the folder picker) use [NativePHP](../glossary.md#nativephp)'s *facades* (`Shell`, `Dialog`) inside the app, and `Host` outside it. `runningInNativeApp()` decides it with `nativephp-internal.running`. Outside the app, the folder picker does not exist: adding asks you to type the path.

**Opening addresses**, so that neither a page nor a project can make the app open whatever they want:

- Public actions receive a [slug](../glossary.md#slug) or an id (`openSite($slug)`, `openAddonConsole($id)`) and the address is built on the server. The browser never sends an address.
- `openUrl()` is protected and only opens `http` or `https` of `localhost` or `*.localhost` (`LocalDomain::isUrl()`).
- `openWebsite()` only opens fixed `https` addresses from the code (the database client download).
- The editor, the terminal and the database client come from a closed list (`Editor`, `Terminal` and `DatabaseClient`, in `App\Dockyard\Host`); a value outside it counts as not chosen, and then the first installed app on the list applies.
- The arguments of `wire:click` go with `{{ Js::from(…) }}` in `<dock:…>` components and with `@js(…)` in plain HTML, never interpolated by hand inside a JavaScript expression.

**Paths.** Everything shown goes through `App\View\PathMask::mask()`, which replaces the user's folder with `~`: paths, code in the viewers, operation messages and notices. The values acted on (Finder, editor, forms) and the copy button keep the real path.

## The menu bar panel

`MenuBar\Panel` is one more page, in a small window that the menu bar icon opens (see [lifecycle.md](lifecycle.md#startup)):

- It shows the router, the projects and the add-ons with a button to start or stop each one, “Stop all” and “Quit”.
- “Stop all” is confirmed with the system dialog ([`Desktop\ConfirmDialog`](../../../app/Desktop/ConfirmDialog.php)), with the same question and description as the Settings modal (those of `Dockyard::teardownConfirmation()`): the panel is a menu and does not host modals.
- Its window follows the content's height: the `<dock:menubar-shell>` component measures the panel and calls `fit($alto)`, which adjusts it with `MenuBar::resize()` between 120 and 640 pixels high and 300 wide.
- Opening a project, an add-on or a section opens (or focuses) the main window on that page and hides the panel.

## Appearance

Light, dark or following the system. [`App\View\Appearance`](../../../app/View/Appearance.php) stores the choice in the browser's local storage (`dockyard.appearance`), which all the app's windows share. `@dockAppearance`, in the head of each layout, sets the `.dark` class before painting, so there is no flicker when opening a window. `app.css` ties Tailwind's `dark:` variant to that class (`@custom-variant dark`), instead of the system preference.

## Only the app's windows

The panel controls Docker and shows credentials, so it only answers the app's windows. `bootstrap/app.php` puts [`RequireNativeProtection`](../../../app/Http/Middleware/RequireNativeProtection.php) in front of every route:

- **Without NativePHP** (`artisan serve`, any PHP server) it answers 403 to everything. It also answers 403 when there is no startup secret, whatever NativePHP's own middleware would decide.
- **With NativePHP** it runs NativePHP's `PreventRegularBrowserAccess`, which requires the `_php_native` cookie with the startup secret that [Electron](../glossary.md#electron) gives its windows. NativePHP 2.5 tries to register that middleware itself, but adds it to a kernel that does not serve requests; that is why this middleware calls it.
- **In development**, with `DOCKYARD_BROWSER_PANEL=true` and `APP_ENV=local`, `native:run` writes to the log a link with a token that changes on every startup ([`App\Desktop\BrowserPanel`](../../../app/Desktop/BrowserPanel.php)). Opening it in a browser exchanges the token for a cookie and lets you use the [panel](../glossary.md#panel) there. The packaged app never allows it: the bundle does not carry the `.env`'s `DOCKYARD_*` keys and runs in production.

In a browser the supervisor's notices do not arrive and native dialogs do not work: the panel updates only by polling.

In the tests, `Tests\TestCase` disables the middleware (the tests do not run under NativePHP); `withNativeProtection()` enables it again.
