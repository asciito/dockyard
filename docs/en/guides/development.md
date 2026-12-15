# Development

How to set up your machine to work on Dockyard, how to open the app while you change it and which commands are used every day. It is for first-time contributors and for anyone coming back to the project after a while.

How to test is in [testing.md](testing.md); code formatting, in [code-style.md](code-style.md); and if something fails while developing, in [Problems while developing](#problems-while-developing). Problems with the app itself are in the manual's [troubleshooting](../manual/troubleshooting.md).

## Requirements

| Tool | What for |
|---|---|
| PHP 8.5 or later, with `openssl`, `pcntl`, `posix`, `pdo_sqlite`, `sockets` and `zip` | The app, the CLI and the tests. `php -m` lists the loaded extensions. The code uses `pcntl` and `posix` without checking whether they are there, because the packaged app ships a PHP that has them (see [PHP with `posix` and `pcntl`](#php-with-posix-and-pcntl)). |
| Composer 2 | The PHP dependencies. |
| [PIE](../glossary.md#pie) (`brew install pie`) | Installing [PCOV](../glossary.md#pcov), which `--tia` and coverage need. Development only. |
| Node.js with npm | Building the interface with [Vite](../glossary.md#vite) and running [Electron](../glossary.md#electron), which [NativePHP](../glossary.md#nativephp) needs for `native:run`. CI uses the LTS version. |
| Docker with Compose and Buildx: Docker Desktop, OrbStack, Rancher Desktop or [Colima](../glossary.md#colima) | The [router](../glossary.md#router), the [projects](../glossary.md#proyecto) and the [add-ons](../glossary.md#complemento), in [external mode](../glossary.md#modos-del-entorno), the default one: Dockyard uses whatever Docker it finds. |
| For [managed mode](../glossary.md#modos-del-entorno): `brew install colima docker docker-compose docker-buildx` | The [Dockyard machine](../glossary.md#maquina-administrada). Only if you are going to test it: the [setup assistant](../glossary.md#asistente) creates it, and also installs these formulae if they are missing. Colima is looked up like `docker`; if it is somewhere else, `DOCKYARD_COLIMA_BINARY`. |
| [dmgbuild](https://github.com/dmgbuild/dmgbuild) (`brew install pipx`, then `pipx install dmgbuild`) | Making the app's DMG with its background, at the end of `composer native:build`. Only for building the app. |
| [mkcert](../glossary.md#mkcert) and `nss` (`brew install mkcert nss`) | Creating the [local CA](../glossary.md#ca-local), issuing the certificates and making Firefox trust the CA. It is looked up like `docker`; if it is somewhere else, `DOCKYARD_MKCERT_BINARY`. |

Dockyard is macOS only: it is developed, tested and packaged on a Mac that meets the [app's requirements](../manual/installation.md#requirements), and CI runs on macOS.

The app does not inherit your shell's `PATH`: it looks for the `docker` binary in `/opt/homebrew/bin`, `/usr/local/bin`, `/usr/bin` and inside Docker Desktop and OrbStack (`config/dockyard.php`). If it is somewhere else, set it in `DOCKYARD_DOCKER_BINARY` in the `.env`.

## Installation

```bash
git clone <repository-url> dockyard
cd dockyard
composer setup
php artisan native:install   # if it asks whether to overwrite NativeAppServiceProvider: NO
```

`composer setup` does, in this order:

1. Installs PCOV with PIE if it is not loaded (`composer pcov`). Without PIE, it stops and tells you how to install it.
2. `composer install`.
3. Turns on the hook that checks commit messages (`composer hooks`).
4. Downloads the PHP the desktop app uses (`composer php:fetch`, see [PHP with `posix` and `pcntl`](#php-with-posix-and-pcntl)).
5. Copies `.env.example` to `.env` if it does not exist and generates `APP_KEY`.
6. Migrates the Laravel database, which only holds the cache and the sessions (see [persistence.md](../architecture/persistence.md#outside-the-home)).
7. `npm install --ignore-scripts` and `npm run build`.

`native:install` installs what NativePHP needs to open the app. When it asks whether to overwrite `NativeAppServiceProvider`, the answer is **no**: that file belongs to Dockyard (window, menu bar, [supervisor](../glossary.md#supervisor)) and would be replaced by NativePHP's sample one.

### PHP with `posix` and `pcntl`

The app relies on `posix` and `pcntl`, and the PHP that NativePHP ships does not have them: with it, the [supervisor](../glossary.md#supervisor) does not start. That is why `native:run` and `native:build` use a PHP of their own, the one published by [`coyotito-mx/php-bin`](https://github.com/coyotito-mx/php-bin) with NativePHP's extensions plus those two, for macOS arm64 only.

`composer php:fetch` downloads it from the version pinned in `composer.json`, checks its SHA-256 and leaves it in `bin/mac/arm64/php-8.5.zip` (`bin/` is ignored by git and left out of the packaged app). `composer setup` runs it, and so does the `prebuild` in `config/nativephp.php`, before every build. If the SHA-256 does not match, it fails and does not replace the one that was there.

NativePHP finds it with `NATIVEPHP_PHP_BINARY_PATH=./`, which `.env.example` already has: it joins that value to the project root and appends `bin/mac/arm64/php-X.Y.zip`, so an absolute path does not work. NativePHP does not download binaries of its own; it only reads that folder.

Every month `php-bin` publishes, as the GitHub release `desktop-php-<version>`, the latest PHP 8.5 available, with its SHA-256 in the notes. Moving to a new one means changing the URL tag and the SHA-256 in the `php:fetch` script, running it and testing the app.

The [browser tests](testing.md#browser-tests) also need Chromium, once: `npx playwright install chromium`.

All of Dockyard's keys in the `.env` are optional; their defaults are in `config/dockyard.php` and `.env.example` lists them commented out.

## Opening the app

| Command | What it does |
|---|---|
| `php artisan native:run` | Opens the desktop app with the built interface (`npm run build`). |
| `composer native:dev` | Opens the app and Vite together: CSS and JS changes show up without building again. |
| `npm run dev` | Vite only, if the app is already open. |

`php artisan serve` **does not work** for Dockyard: the [panel](../glossary.md#panel) answers 403 to anything not served by NativePHP (see the [security model](../manual/security.md#the-panel)).

### The `storage/` copy

On every launch, `native:run` copies the repo's `storage/` over the development app's (`~/Library/Application Support/dockyard-dev/storage/`), ignoring NativePHP's `cleanup_exclude_files`. That has three effects:

- **Compiled views.** The copies get a fresh date, so Blade would take a view compiled from an older version of the code as current (including the ones the parallel tests compile). That is why the app deletes the compiled views on launch, in `NativeAppServiceProvider::boot()` (see [lifecycle.md](../architecture/lifecycle.md)).
- **Logs.** The repo's logs replace the app's: what the app wrote in the previous session is lost when you open it again. If you need a log, copy it before restarting.
- **The rest of `storage/`** (sessions, file cache) also goes into the app.

This does not happen in the packaged app: the package's `storage/` only carries placeholder files, and the logs in the data folder survive between launches.

### Where the development app writes

| What | Where |
|---|---|
| Dockyard's state (registry, [sites](../glossary.md#sitio), certificates, [operation](../glossary.md#operacion) logs) | The [Dockyard home](../glossary.md#home-de-dockyard), `~/.dockyard`: the **real** one, the same one the CLI uses. |
| The Laravel database (cache and sessions) | The repo's `database/nativephp.sqlite`. A plain `php artisan` uses `database/database.sqlite`. |
| The Laravel log | `~/Library/Application Support/dockyard-dev/storage/logs/` |
| Each operation's log | `~/.dockyard/logs/<operation>.log`, such as `project.shop.log` (see [operations.md](../architecture/operations.md#the-log)) |

### Opening the panel in a browser

With `DOCKYARD_BROWSER_PANEL=true` in the `.env` (and `APP_ENV=local`, the value in `.env.example`), the app writes to its Laravel log, on every launch, a line `Open the panel in a browser: <enlace>`. The link carries a token that changes on every launch; opening it lets you use the panel in that browser. While it is on, anyone with the link gets into the panel, so turn it off when you are done. The packaged app never allows it (see the [security model](../manual/security.md#the-panel)).

### The setup assistant

The app shows it until it has been completed in the home it uses (`onboarding_completed_at` in `config.json`). With a new home (`DOCKYARD_HOME` pointing at an empty folder) it appears when you open the app; in your usual one, Settings → “Environment” → “Open the assistant” reopens it at the checks. It really installs with Homebrew, so on your Mac it will only do what you are missing. `php artisan dockyard:doctor` says the same as its checks without changing anything.

## Testing in the real app

The development app and the `php artisan dockyard:*` commands run from the repo work on your real machine:

- They use the real `~/.dockyard`: they register, start and stop your projects. So does `php artisan tinker`: calling a method that writes files from there (`Router::writeFiles()`) rewrites the real router with the branch's code. To see what something generates, use a test, which has its own home, or prefix `DOCKYARD_HOME=<carpeta temporal>`.
- `DOCKYARD_HOME=<folder>` separates the state, **but not Docker**. The router is always the `dockyard` [Compose project](../glossary.md#proyecto-de-compose), and the containers, networks and volumes are the same. A test with a temporary home can stop or recreate the real router: before one that might quit the app or run the teardown, check `docker ps` and that the temporary home has no `router/compose.yml`. If the real router goes down, `php artisan dockyard:router up` with your usual home brings it back.
- When you quit from the menu bar, or with ⌘Q, the app runs the [teardown](../glossary.md#teardown) of everything: projects, add-ons and router. If you don't want that while developing, turn off “Stop all when Dockyard quits” in Settings.
- When it opens, the app starts the router and whatever is marked “Start when Dockyard opens” and, if Docker does not answer, **opens your Docker engine** (see [lifecycle.md](../architecture/lifecycle.md#automatic-startup)). Unmark what you don't want to start on its own (`dockyard autostart --off`).
- `dockyard:runtime create` creates a real Colima machine, with whatever memory and disk you give it, and switches Dockyard to managed mode until you remove it with `dockyard:runtime delete`, which deletes its containers, images and volumes along with it. Its state lives inside the Dockyard home: a temporary `DOCKYARD_HOME` does not see the real home's machine, and would create another one.
- “Open Dockyard at login” is disabled with `native:run`: it only works with the installed app.

A change that touches the interface or the system processes is checked in the real app, and the *pull request* says what was tested.

## Everyday commands

| Command | What it does | More in |
|---|---|---|
| `composer test` | The whole suite, in parallel. Before every commit. | [testing.md](testing.md) |
| `composer test:tia` | Only the tests affected by your changes. While you work. | [testing.md](testing.md#impact-analysis---tia) |
| `composer analyse` | Static analysis with [Larastan](../glossary.md#larastan). | [testing.md](testing.md#static-analysis) |
| `composer lint` | Checks the formatting of PHP, JS, CSS and Blade without changing anything. | [code-style.md](code-style.md#tools) |
| `composer ci` | What CI runs: `lint`, `analyse` and the suite without the browser tests. | [testing.md](testing.md#ci) |
| `composer format` | Applies that formatting. | [code-style.md](code-style.md#tools) |
| `npm run build` | Builds the interface. Needed after changing CSS or JS if you don't use Vite, and for the browser tests. | |
| `composer hooks` | Turns on the commit hook, if you cloned without `composer setup`. | [Commits](#commits) |
| `composer php:fetch` | Downloads and checks the desktop app's PHP, after changing its version in `composer.json`. | [PHP with `posix` and `pcntl`](#php-with-posix-and-pcntl) |
| `composer native:build` | Builds the desktop app, for macOS on Apple silicon only; it ends up in `nativephp/electron/dist`. First, the `prebuild` deletes the repo's `.DS_Store` files, downloads the PHP (`php:fetch`), reinstalls `node_modules` from the lockfile (`npm ci --ignore-scripts`) and builds the interface; NativePHP installs Composer in the app's copy without the development dependencies, and the repo's `vendor/` does not change. If `npm run dev` is running, stop it first. Then the `postbuild` remakes the DMG with `dmgbuild` ([packaging.md](packaging.md#the-dmg)). When it finishes it runs `bundle:check`. | |
| `composer bundle:check` | Checks that the last build only carries what the app needs (no documentation, tests, development tools, leftovers from the machine or secrets in the `.env`) and that its PHP is the one from `php:fetch`; if it passes, it reports the size of the installers. A local untracked file at the repo root also makes it fail: delete it or move it out of the folder before the build. | [packaging.md](packaging.md#what-bundlecheck-checks) |
| `php artisan dockyard:*` | The domain commands, the same ones the `dockyard` CLI wraps. | The table in [cli.md](../architecture/cli.md#the-commands) |
| `php artisan docs:commands` | Regenerates the command tables of the manual and the architecture (`cli.md`) from the signatures, after adding or changing a command or an option. | [cli.md](../architecture/cli.md#inside-the-commands) |
| `composer docs:screenshots` | Regenerates the manual's screenshots, in Spanish and English, after changing a screen that appears in it. | [testing.md](testing.md#documentation-screenshots) |

## Problems while developing

### A view fails after switching branch or code

**What it looks like.** A Blade error that doesn't match the code, such as `Undefined variable` for a variable that no longer exists.

**Why.** A view compiled from an older version passes as current. `native:run` copies the repo's `storage/` on every launch, compiled views included, with a fresh date. The app deletes the compiled views on launch, so it shouldn't happen there; it can happen in a `php artisan` run from the repo.

**What to do.** `php artisan view:clear`, and restart the app if it was open. More in [development.md](#the-storage-copy).

### The app's log is empty or old

**Why.** On launch, `native:run` replaces the app's logs with the repo's.

**What to do.** Copy the log before restarting the app. See [development.md](#the-storage-copy).

### The panel answers 403

**Why.** You opened it outside [NativePHP](../glossary.md#nativephp): with `artisan serve` or a browser without the [browser mode](../glossary.md#modo-navegador) link. The [panel](../glossary.md#panel) only answers the app's windows (see the [security model](../manual/security.md#the-panel)).

**What to do.** Open the app with `php artisan native:run` or `composer native:dev`. To use it in a browser, turn on `DOCKYARD_BROWSER_PANEL` and open the link from the log (see [development.md](#opening-the-panel-in-a-browser)).

### “Unable to locate file in Vite manifest”

**Why.** The built interface is missing, or it was built before that file was added.

**What to do.** `npm run build`, or open the app with `composer native:dev` so that [Vite](../glossary.md#vite) serves it hot.

### A test fails because of a process or request that isn't faked

**Why.** `Tests\TestCase` blocks every process and every HTTP request the test has not faked: that is what stops a test from touching Docker or the network.

**What to do.** Fake that process with `fakeDocker()` and its helpers (`certificateTools()`, `operationLaunches()`, `dockerCommand()`, `colimaCommand()`, `mkcertCommand()`) or that request with `Http::fake()`. See [testing.md](testing.md#what-teststestcase-isolates).

### `composer setup` stops asking for PIE

**Why.** The first thing it does is install [PCOV](../glossary.md#pcov), and that needs [PIE](../glossary.md#pie).

**What to do.** `brew install pie` and run `composer setup` again.

### The browser tests fail for no apparent reason

**Why.** They load the built assets and Chromium: if either is missing or the assets predate the change, they fail.

**What to do.** `npm run build` and, once, `npx playwright install chromium`. [Pest](../glossary.md#pest) leaves a screenshot of the failure in `tests/Browser/Screenshots`. See [testing.md](testing.md#browser-tests).

## Commits

The branch and commit rules are in [CONTRIBUTING.md](../CONTRIBUTING.md#commits). The `.githooks/commit-msg` hook checks them when you commit; `composer setup` turns it on, and if you cloned earlier, `composer hooks`.

## AI agents

The repository's rules for AI agents are in [AGENTS.md](../../../AGENTS.md), which is versioned. What [Laravel Boost](https://laravel.com/docs/boost) generates (the ecosystem guidelines, the skills and the MCP server) is not versioned: each clone generates it once, choosing its agent:

```bash
php artisan boost:install
```

- `boost.json` and `.mcp.json` are versioned: everyone gets the same Boost setup and the same MCP servers. `CLAUDE.md`, `.claude/skills/` and `.agents/` are generated from them and are in `.gitignore`. `composer update` brings them up to date with `boost:update`.
- `AGENTS.md` only holds the repository's rules. Boost writes its guidelines to `CLAUDE.md` (set by `config/boost.php`) and copies `.ai/guidelines/dockyard.md` into its block, which imports `AGENTS.md` and says its rules win over Boost's guidelines.
- The MCP server for NativePHP's documentation (`nativephp-docs`) is in `.mcp.json`.
- Don't choose in Boost an agent that writes to `AGENTS.md`, such as Codex: Codex already reads the rules in `AGENTS.md` as they are. If a Boost block reaches `AGENTS.md`, it is not versioned; and never write its tags in the text of `AGENTS.md`: Boost takes the first one for the start of its block and overwrites everything after it (a test checks it).
