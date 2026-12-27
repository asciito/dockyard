# Testing

How Dockyard's suite is run, what deserves a test, where each one goes and how to write one without touching the machine of whoever runs it. It is for anyone who changes the code and has to leave the tests green, and for anyone adding a new test.

Setting up the environment is in [development.md](development.md).

## Principles

- The suite uses [Pest](../glossary.md#pest) 5 and runs **in parallel and in random order** (`phpunit.xml`).
- **A PHP warning or deprecation makes the test fail** (`failOnWarning` and `failOnDeprecation`), even if its assertions pass: that way you see the code a future PHP version will break.
- **No test starts real processes or makes network requests.** A process or request that isn't faked throws, and usually fails the test (an app-side `catch (Throwable)` could swallow it). No test touches Docker. The deliberate exceptions are in [The tests with real processes](#the-tests-with-real-processes).
- **Each test is independent:** its own temporary directory, its own in-memory database and nothing that depends on order.
- The change and its tests go in the same commit. A fix starts with a test that reproduces the bug.

## Commands

| Command | When |
|---|---|
| `composer test` | Before every commit and in CI: the whole suite, in parallel. |
| `composer test:tia` | While you work: only the tests affected by your changes. |
| `composer test:arch` | Only the [architecture rules](#architecture-rules). |
| `composer test:coverage` | The whole suite with a coverage report. |
| `composer analyse` | [Static analysis](#static-analysis). |
| `vendor/bin/pest --filter="nombre"` | A single test. |
| `vendor/bin/pest tests/Feature/Dockyard/LinkTest.php` | One file. |

The `composer` scripts clear the configuration cache first (`config:clear`), so a cached configuration doesn't sneak into the tests.

### PCOV

`composer test:tia` and `composer test:coverage` need the [PCOV](../glossary.md#pcov) extension, which `composer.json` requires in `require-dev`. Composer doesn't install extensions; [PIE](../glossary.md#pie), the official installer, does:

```bash
brew install pie     # once
composer pcov        # installs PCOV with PIE if it isn't loaded (composer setup already does this)
```

Without PCOV, `--tia` warns and runs the full suite.

### Impact analysis (`--tia`)

The first run records which files each test touches ([TIA](../glossary.md#tia)); the following ones only run the tests affected by what you changed and reuse the result of the rest. A formatting or comment change runs nothing. The state is kept in `~/.pest/tia/`, outside the repo.

Each machine records its own baseline the first time (about 35 seconds with the whole suite): it is not shared from CI. Pest doesn't record the graph of a partial run, and CI doesn't run the browser tests; running them there just to record it would cost macOS minutes on every merge.

- Use it for day-to-day work, never as the only check: before a commit, `composer test`.
- After a large change, `vendor/bin/pest --parallel --tia --fresh` records from scratch again.
- Pest follows the PHP that runs, not the files that are read. If a test reads a file that isn't PHP (a template from `stubs/` or `resources/router/`, the documentation…), add that dependency to `pest()->tia()->watch()` in `tests/Pest.php`, which already has today's.

## What deserves a test

A test stays if it can catch a defect that no other test catches. Before adding one, or removing one, ask what would break without it and go unnoticed.

**It stays** when:

- It guards something that deletes or stops: `down`, `unlink`, stopping everything, volumes, `--remove-orphans`, the reserved name `dockyard`.
- It guards security: hostile input, what the browser cannot change, what does not leave this Mac.
- It guards concurrency and recovery: locks, two processes at once, an operation that dies halfway.
- It fixes a contract: the CLI (arguments, output and exit code), the architecture rules, the translations, the documentation.
- It reproduces a bug that already happened.

**It goes** when:

- It restates the implementation: a table that writes again how a path is concatenated, or which Tailwind class each variant carries. It changes with the code and catches nothing.
- It tests the framework: that an Eloquent cast converts, that a relation returns its rows, that Livewire refuses to write a `#[Locked]` property. What the project decides is its own: a unique constraint, which properties are locked.
- It duplicates another layer. The test of the lowest layer stays, with all its cases, plus a single end-to-end case that proves the layers are connected.

**A slow test is rewritten before it is deleted.** It almost always walks through all of something it does not need to: a wait that advances 50 ms at a time up to its deadline, or a range of ports from the start. Make the clock jump past the deadline on the first faked sleep, or start next to the limit. `vendor/bin/pest --profile` lists the slowest ones.

For a `<dock:…>` component, check what it means (the element, the role, the ARIA attributes, the state), not the list of classes of each variant.

## Where each test goes

A test's folder mirrors the folder of the class it tests in `app/`, whatever the depth. Each file is about one thing and stays under about 250 lines; if it grows, it is split by behavior.

| Folder | What goes there |
|---|---|
| `tests/Unit` | Logic that doesn't need Laravel: the [slug](../glossary.md#slug), the JSON files, the settings, reading the compose file and the [override](../glossary.md#override), [stack](../glossary.md#stack) detection, the Caddyfile, the CLI script, the `<dock:…>` compiler, the design [tokens](../glossary.md#token-de-diseno) and the documentation links. **It doesn't boot the application:** if a test needs the container, a facade or `config()`, it belongs in `Feature`. |
| `tests/Feature/Dockyard` | The `Dockyard` [facade](../glossary.md#fachada), one file per behavior (`LinkTest`, `StartStopTest`, `SecureTest`, `TeardownTest`…), and a subfolder for each part of the domain (`Addons`, `Certificates`, `Cli`, `Database`, `Docker`, `Environment`, `Host`, `Operations`, `Projects`, `Router`, `Runtime`, `Support`). |
| `tests/Feature/Console/Commands` | One file per command or group of commands: exit code, message and [operation](../glossary.md#operacion) state. |
| `tests/Feature/Livewire` | One file per component, in the same folder as in `app/Livewire`. |
| `tests/Feature/Desktop` | [Supervisor](../glossary.md#supervisor), quitting, main window, listeners and booting the native app. [NativePHP](../glossary.md#nativephp)'s facades are faked with `shouldReceive` or `spy`. |
| `tests/Feature/Http`, `View`, `Dock`, `Models` | Routes and middleware, code highlighting, the `<dock:…>` component library and the registry models. |
| `tests/Browser` | Only what needs a real browser (see [Browser tests](#browser-tests)). |
| `tests/Screenshots` | The documentation screenshots; it belongs to no suite (see [Documentation screenshots](#documentation-screenshots)). |
| `tests/Concerns`, `tests/Support` | The traits with the `Tests\TestCase` helpers and the support classes; they aren't tests (see [Helpers](#helpers)). |
| `tests/Fixtures` | Expected files: the generated Caddyfiles (`caddy/`), the compose file of each add-on (`addons/`), the router's and the thumbnails Dockerfile (`router/`); and a test [local CA](../glossary.md#ca-local) and certificate (`certs/`, without private keys), a migration this code does not ship (`migrations/`) and the demo thumbnails of the screenshots (`thumbnails/`). |

`tests/Feature/Dockyard/HostileInputTest.php` gathers the hostile inputs (slugs that escape the home, names that break the Caddyfile or the YAML, paths with quotes). A new hostile input is added there.

## Writing a test

Names describe the behavior, not the method: `it('keeps the old project when the new name is invalid')`.

### What `Tests\TestCase` isolates

The tests in `tests/Feature` and `tests/Browser` extend `Tests\TestCase` (set in `tests/Pest.php`), which keeps the machine out of the test's reach:

- The [Dockyard home](../glossary.md#home-de-dockyard), the Docker, Colima and mkcert binaries, Homebrew, the Mac's applications folder and the CLI path point at a temporary directory of each test's own, which is deleted at the end. The binaries don't exist: nothing can run them even if a process escaped the fakes.
- The user's Docker configuration (`~/.docker`, its context) is read from a throwaway folder, without `DOCKER_*` variables, and the login [LaunchAgent](../glossary.md#launchagent) is written to a throwaway `~/Library/LaunchAgents`: the Mac running the tests decides nothing. The app runs outside an `.app`, so opening at login isn't available except with `simulatePackagedApp()`.
- The registry database (the `dockyard` connection, see [persistence.md](../architecture/persistence.md#the-registry-database)) is in memory and migrated at the start of each test: each test, and each parallel process, has its own. A test that needs the home's file removes the in-memory path (`config(['database.connections.dockyard.database' => null])`) and closes the connection with `DB::purge('dockyard')`, as `tests/Feature/Dockyard/Database/DockyardDatabaseTest.php` does.
- The registry models have [factories](../glossary.md#factory) in `database/factories`: `Project::factory()` (with `withWebService()` if the test needs the upstream; it also works with `make()`, without touching the database), `ProjectService::factory()->web()`, `Addon::factory()`. They don't use Faker, which isn't installed: unique values come from `Str::random()`, and a test that compares a value sets it itself.
- A process or HTTP request that isn't faked **throws** and usually fails the test. Processes are always faked with `fakeDocker()`, which answers any `docker` and `colima` command; any other program (`security`, mkcert, `brew`, `open`, the `sh` that launches an operation…) is named in its `results`. Requests, with `Http::fake([...])`. To start the fakes over within a test, `$this->resetProcessFakes()`.
- `Host` is faked: there are no DNS lookups, sockets or reads of system files, it counts as macOS and its input is a terminal, so commands ask. Change an answer with `$this->host->shouldReceive('portInUse')->andReturn(true)`; with `$this->host->shouldReceive('stdinIsTerminal')->andReturn(false)` a command runs with its input piped, as in a script.
- `RequireNativeProtection` is turned off, because the tests don't run under NativePHP. `$this->withNativeProtection()` turns it back on to test that the [panel](../glossary.md#panel) refuses to answer.
- [Vite](../glossary.md#vite) is turned off: views don't look for the built assets. The browser tests turn it on: `tests/Pest.php` calls `$this->withVite()` before each one.

`phpunit.xml` also sets `APP_ENV=testing`, `APP_DEBUG=true` (a test of how the app's user sees an error turns it off with `config(['app.debug' => false])`), the Laravel database in memory and some `DOCKYARD_*` paths that don't exist, in case something read the environment before the test's configuration.

### Helpers

All the `Tests\TestCase` helpers live in traits under `tests/Concerns`, grouped by what they simulate. `Tests\TestCase` uses them all; only `tests/Pest.php` defines global functions, and `tests/Support` holds support classes. The traits' `protected` methods are called with `$this->` from the test.

`Tests\TestCase` also exposes the paths it sets in each test: `$this->home` (the Dockyard home) and `$this->dockerBinary` are `protected`, and `$this->userHome`, `$this->homebrewPrefix` and `$this->colimaBinary` are `public`, so the closures of `with()` and the global helpers can read them. All of them are in the test's temporary directory.

**`FakesDocker`**: Docker and Colima as the test sees them.

| Helper | What it does |
|---|---|
| `fakeDocker(['shop' => ['web' => 'running']], results: [...])` | Resets the fakes and fakes Docker: `ps -a` returns those containers and every other `docker` and `colima` command, success. `results` adds answers by pattern, which come first; another program that isn't in `results` throws, and usually fails the test. |
| `dockerCommand("'ps' '-a'*")`, `colimaCommand()` | The pattern of those commands with those arguments (by default, any), for `results` or to check what ran. |
| `colimaMachine('Running', memory: 4)` | Answers for `results`: `colima list` shows the Dockyard machine in that state, with 4 CPUs, `memory` GB (4 by default) and a 100 GB disk (no state: there is no machine). |
| `fakeColimaAndDocker('Running')` | `fakeDocker()` with `colimaMachine($status, memory: 6)`, which fakes a 6 GB machine; the optional `$results` is added to those of `fakeDocker()`. |
| `assertColimaRan(['stop', 'dockyard'])`, `assertColimaDidntRun(['start'])` | Check that colima ran, or not, with those arguments right after its binary. |
| `isColimaRun($process, ['list'])` | The predicate behind `assertColimaRan()` and `assertColimaDidntRun()`: whether the process runs colima with those arguments right after its binary. |
| `assertMachineStartedWith(new Resources(6, 8, 150), [$folder])` | Checks that colima started the Dockyard machine with those resources and sharing those folders, writable. |
| `assertComposeRan('shop', ['up', '-d', '--remove-orphans'], files:, directory:)` | Checks that `docker compose -p shop … <args>` ran with exactly those arguments. |
| `assertComposeDidntRun('shop', 'up')` | The opposite, for the whole [Compose project](../glossary.md#proyecto-de-compose) or for a subcommand. |
| `assertCaddyReloaded(1)` | Checks how many times the router's Caddy was reloaded in place. |
| `publishDockerStatus([...], available: true)` | Publishes the Docker status as the supervisor does and keeps it current until the test ends. |
| `readDockerStatusAsTheWindows()` | Makes `Docker` read that status as it does in an app window. |

**`InteractsWithOperations`**: [operations](../architecture/operations.md) in progress, and those the test launches.

| Helper | What it does |
|---|---|
| `startOperation(OperationKey::project('shop'), OperationLabel::Starting)` | Leaves an operation in progress, with the test's own pid, its log begun and its lock held: what `Operations::dispatch()` leaves when its process takes the lock. The label is optional, and a third argument names the service or the database. |
| `endOperationProcess($key)` | Ends the process of an operation from `startOperation()` without it reporting, as if it had been killed. |
| `finishedOperation($key, false, new Message('…'), $warnings)` | An operation that started and finished with that result, and whose process has already exited. |
| `cancellableOperation($key)` | An operation in progress, like `startOperation()`, whose process ends once when it is cancelled. |
| `operationLaunches("4242\n")` | Answers for `results`: the process that launches each operation prints that pid and runs nothing (or answers what a closure returns). |
| `fakeMachineAndOperations(failing: [...])` | Colima with the machine stopped, and each operation launched ends at once, successfully unless it is in `failing`; returns the launched keys, in order. |
| `assertOperationLaunched($key, ['dockyard:up', '--', 'shop'])` and `assertOperationNotLaunched($key)` | Check that `Operations::dispatch()` launched that operation with exactly that artisan command (without `--operation`), or that it launched none with that key (no key: none at all). |
| `isOperationLaunch($process, $key, $command)` | The predicate behind those assertions, for `Process::assertRan()` with other conditions. |
| `isTeardown($process)` | Whether the process is the launch of the teardown operation. |

**`SimulatesHost`**: this Mac. `$this->host` is the faked `Host`.

| Helper | What it does |
|---|---|
| `$this->host->shouldReceive('portInUse')->andReturn(true)` | Changes an answer of `Host`, which by default makes no DNS queries, opens no sockets, reads no system files, counts as macOS 26 and reads from a terminal. |
| `setHostEnvironment(['HOME' => '/Users/jane'])` | The environment variables `Host` sees, for this test only. |
| `simulateMac(cores: 8, memory: 16, disk: 500, rosetta: true)` | The Mac `Hardware` sees: cores, memory and free disk in GB, and whether it has Rosetta. |
| `useDockyardMachine(new Resources(4, 4, 100))` | Leaves `config.json` as if the [Dockyard machine](../glossary.md#maquina-administrada) existed: [managed mode](../glossary.md#modos-del-entorno), with those resources and the user's home shared. |
| `installApplications('Visual Studio Code', 'Warp')` | Creates those apps (without `.app`) in the throwaway applications folder, for the editor, terminal and database client that are picked on their own. |
| `simulatePackagedApp()` | The app runs from `/Applications/Dockyard.app`, so launch at login is available; returns the LaunchAgents folder. |
| `simulateLaunchAtLogin()` | The app was opened by the login item. |

**`InteractsWithRegistry`**: the registry database and `config.json`.

| Helper | What it does |
|---|---|
| `registryDatabaseOnDisk()` | Moves the database from memory to its file in the Dockyard home, migrated, as the app and the CLI use it. |
| `registryBackup()` | A copy of the registry as `sqlite3 .backup` makes it, outside the Dockyard home; returns its path. |
| `unreadableRegistryDatabase()` | Puts a file that is not a database where the registry's goes. |
| `registryDatabaseFromNewerVersion()` | Leaves the database as a newer Dockyard would, with a migration this code does not ship. |
| `freshInstallation()` | Runs as a fresh installation, where the setup assistant was never completed. |

**`InstallsCertificates`**: certificates and the [local CA](../glossary.md#ca-local).

| Helper | What it does |
|---|---|
| `installCertificate('shop')` | Copies the test certificate from `tests/Fixtures/certs` as the project's, with a placeholder key. |
| `installCa()` | Gives Dockyard a fake local CA: certificate and key. |
| `certificateTools()` | Answers for `results`: mkcert and `security` (the macOS keychain) answer success. |
| `mkcertCommand()` | The pattern of the mkcert commands with those arguments (by default, any). |
| `cancelledTrustDialog()` | Answers for `results`: macOS doesn't trust the CA and the user cancels the dialog. |

**`LinksProjects`**: [projects](../glossary.md#proyecto) registered with `Dockyard::link()`.

| Helper | What it does |
|---|---|
| `linked('shop', compose:, files:, https:)` | Creates a project's folder with a routable compose file and registers it; returns the `Project`. |
| `linkedWithGeneratedCompose('docs')` | Registers a Vite folder with the compose file Dockyard generates for it, without HTTPS. |

**`InteractsWithNativeApp`**: the NativePHP app.

| Helper | What it does |
|---|---|
| `insideNativeApp()` | Runs as inside the NativePHP app, taking the branches that only exist there (native dialogs, the file picker). |
| `expectMainWindowOpened()` | Expects the main window to open once and returns the faked window. |

**`CreatesProjects`**, shared by `Unit` and `Feature` (it needs no framework):

| Helper | What it does |
|---|---|
| `projectFolder('shop', ['composer.json' => '…'])` | Creates a temporary folder with those files and returns its real path; it is deleted when the test ends. |
| `routableCompose('web', 80, alias: 'shop')` | A valid compose file that Dockyard knows how to route. |
| `mountedCompose()` | A compose file whose `web` [service](../glossary.md#servicio) mounts the project folder. |
| `viteProjectFolder()` | A Laravel project folder called `Shop`, with Vite and an `artisan` file. |

**`tests/Pest.php`**: global functions, for the UI components and the user's Docker. Any test can call them.

| Helper | What it does |
|---|---|
| `renderDock('<dock:button>Guardar</dock:button>', $data)` | Renders that template with Blade and parses it as the browser does; returns the `HTMLDocument`. |
| `inEnglish($messages)` | The English texts of a list of `Message`, as the CLI and the logs read them. |
| `settled($page)` | Takes the animations of a browser page to their end, without waiting for them, so contrast is measured on the final colours. |
| `userDockerContext($userHome, 'orbstack', 'unix:///Users/jane/.orbstack/run/docker.sock')` | A `~/.docker` with that context in use, pointing at that socket. |
| `userColima($userHome, 'default', $colimaYaml)` | A user Colima with that profile and that `colima.yaml`; returns the `unix://` of its socket. |
| `installHomebrew($prefix, ['colima'])` | Homebrew in that test prefix, with those formulae already in its Cellar. |
| `installDockerCli($binary)` | A docker CLI where Dockyard is configured to find it; it does nothing: the tests fake what it would answer. |

**`tests/Support/FileOpenCounter`**: `FileOpenCounter::during(fn () => …)` returns the paths of the files the code opens while it runs, outside the repository. It is used by `tests/Feature/Livewire/RenderCostTest.php`, which measures what each screen's polling costs (see [interface.md](../architecture/interface.md#how-much-a-render-costs)). `tests/Support/Markdown` is used by the documentation tests.

### The tests with real processes

Four tests run a real process, with `Symfony\Component\Process\Process`, which doesn't go through the `Process` facade and so isn't blocked by `Tests\TestCase`:

- `tests/Unit/Dockyard/Cli/CliScriptTest.php` runs with `sh` the `dockyard` script that `CliScript` generates, with a fake PHP that prints the arguments it receives. What it tests is the shell script itself (how it splits options and arguments, colour, errors), and that can only be checked by running it.
- The test "the privileged command writes the file with its mode and leaves nothing behind", in `tests/Feature/Dockyard/Host/HostTest.php`, runs with `sh` the command that `Host::installCli()` would hand to `osascript`, as the current user and on a temporary folder: only the administrator rights are missing. It checks that the file ends up with its contents and mode and that no temporary file is left.

- The test "the cli script keeps paths with quotes and spaces intact", in `tests/Feature/Dockyard/HostileInputTest.php`, runs with `sh` the generated `dockyard` script, with a fake `artisan`, in a folder whose name has quotes and spaces: it checks that the script keeps them intact.
- `tests/Unit/Githooks/CommitMsgTest.php` runs with `sh` the `.githooks/commit-msg` hook on a message written to a temporary folder, as git does before a commit. What it tests is the shell hook itself (which messages it accepts and which it rejects), and that can only be checked by running it.

All run in a temporary directory and touch neither Docker, the network nor the real home. A new test with a real process needs the same reason: what is being tested is the program itself, not how Dockyard calls it.

### Keeping parallel runs from breaking

1. A test doesn't share files, ports or a database with another.
2. A test doesn't depend on another having run before.
3. No `sleep` and no real clock: use `Sleep::fake()` and `$this->travel()`, and in the code `now()` instead of `time()`.
4. If you need a resource per process, use `ParallelTesting::token()`.

## Browser tests

`tests/Browser` uses Pest's browser plugin with Chromium:

- `Gallery/` opens the component [gallery](../glossary.md#galeria) (`/gallery`, only in the `local` and `testing` environments): it looks for accessibility problems in light and dark, with modals and toasts open, and tests the keyboard, the overlays and the sidebar.
- `Pages/` runs the same search over the real screens, with projects and add-ons in different states, and checks that focus moves to the `h1` when the view changes.
- The other files (`ProjectShowTest`, `AddonsTest`, `SettingsTest`…) test what can only be seen in a browser on each screen: focus, scrolling, the page address, timers or what Livewire mounts when the tab changes.

What only checks HTML or the state of a component goes in `tests/Feature/Livewire`, where it costs milliseconds. In parallel each process takes a whole file, so the longest one sets how long the suite takes: split the tests by topic into short files. Wait for the condition the test needs, with `eventually()` or a browser assertion, never for a fixed time.

Don't run the browser tests twice at once in the same copy of the repository: they share a file with the state of the Playwright server and collide.

They load the real styles and scripts, so they need the built assets and the browser:

```bash
npm run build                    # after changing the interface's CSS or JS
npx playwright install chromium  # once
```

They only run locally, with `composer test`: CI never runs them (`composer ci` excludes the `Browser` suite), so you have to pass them before pushing an interface change.

A new component or state is added to the gallery (`resources/views/livewire/gallery.blade.php` and one view per section in `resources/views/livewire/gallery/`) when it is built. If a test fails, Pest saves a screenshot in `tests/Browser/Screenshots`; `vendor/bin/pest tests/Browser --debug` opens the browser and stops at the failure.

## Documentation screenshots

The manual's screenshots come from the real screens, with the same browser plugin. They are in `tests/Screenshots`, a folder that belongs to no suite: neither `composer test`, nor `composer ci`, nor `--tia` runs it.

```bash
composer docs:screenshots                           # all of them, in Spanish and English
composer docs:screenshots -- --filter=settings      # only the matching ones
```

The script builds the interface and leaves each screenshot in `docs/imagenes/<name>.png` and its English pair in `docs/en/images/<name>.png`. Run it again after changing a screen that appears in the manual and review the result before committing.

How one is made:

- **Demo data.** `seedDemoData($locale)` (the `Tests\Support\Screenshots\DemoData` *trait*) registers three projects (`shop`, `blog` and `landing`) and three add-ons in different states, with the CA installed, desktop applications and thumbnails from `tests/Fixtures/thumbnails`. It sets the time and the language. The projects' folders live in `~/Code` of a throwaway home, so the screen shows `~/Code/shop`.
- **Size.** The main window is captured at 1240 × 800 and the menu bar panel at 300 × 460, in the light theme.
- **Callouts.** `Annotator::annotate()` draws on the page a box and a numbered circle for each point the text explains. The element is found by selector or by its visible text, written with `__()` so it works in both languages. If an element doesn't appear or falls outside the window, the screenshot fails. The image carries no text other than the numbers: the legend goes in the document, in a numbered list right below the image.
- **Determinism.** `Annotator::prepare()` waits for the page to settle and turns off animations, transitions and the text cursor, so that repeating a screenshot gives the same image.

`tests/Unit/Documentation/ImagesTest.php` checks that both languages have the same screenshots, that each one is shown on a page with its text alternative and its legend, and that none is over 300 KB.

Store the page in a variable before passing it to `Annotator`: if it is only a temporary value, it loses its connection to the browser and the test fails with “WebSocket client is not connected”.

## Architecture rules

`tests/Feature/ArchitectureTest.php` turns some of the project's rules into tests:

- No debugging or deprecated functions, nor functions that are easy to misuse, such as `exec()` or `eval()` (Pest's `php` and `security` *presets*).
- Only the Docker process (`DockerProcess`), `ManagedColima`, `ExternalDocker`, `Homebrew`, `Certificates`, `Operations`, `Host` (with `Keychain` and `PrivilegedInstaller`) and `Hardware` start external processes with the `Process` facade.
- The interface, the console and the desktop only reach projects, certificates, the router, Compose, Docker and the container runtime through `Dockyard`.
- `env()` is only read in `config/`, never in `app/`.
- Only the classes in `App\Dockyard\Docker` use `DockerProcess` and `ContainerListing`: they run `docker` and read its container listing.
- The domain (`App\Dockyard`) doesn't depend on the interface (`App\Livewire`), the console (`App\Console`), the desktop (`App\Desktop`), the controllers (`App\Http`), the views (`App\View`), the listeners (`App\Listeners`) or the events (`App\Events`).
- Livewire components, the desktop, controllers, `app/View` and listeners never call a `#[Slow]` method: they launch it as an operation.
- Livewire components take from the domain only `Dockyard`, `Operations`, `Host` and value objects: enums, exceptions, dates, models, classes declared `readonly` whose public properties hold values, and a few data classes the test names one by one. Every way of writing the name counts: `use`, `\App\Dockyard\…` or a string.
- Livewire components don't read `config('dockyard.…')`: they ask `Dockyard` (for example, `sharedNetwork()`).
- Every artisan command extends `DockyardCommand`.

If a change breaks one of these rules, what changes is the code, not the rule.

## Static analysis

`composer analyse` runs [Larastan](../glossary.md#larastan) at level 5 over `app`, `config`, `routes` and `tests` (`phpstan.neon`). The few errors still unfixed are in the baseline, `phpstan-baseline.neon`. A new error is fixed in the code: the baseline only shrinks.

## CI

`.github/workflows/ci.yml` runs on every `push` to `main`, on every *pull request* and by hand. It runs on macOS, Dockyard's only system, with PHP 8.5 (the one the app ships) and Node.js LTS, and runs `composer ci`:

1. `composer lint`
2. `composer analyse`
3. The full suite in parallel (never `--tia`), **without the browser tests** (`--exclude-testsuite=Browser`): it needs neither the built assets nor Chromium.

`composer ci` reproduces locally the same thing as CI. The repository is private until the app is complete.
