# AGENTS.md

Dockyard is a macOS desktop app (NativePHP, Laravel, Livewire) that serves Docker Compose projects at `https://<project>.localhost` through a Caddy router on ports 80 and 443, with locally trusted certificates and shared add-ons (databases, Redis, S3, mail). A `dockyard` command in the PATH does the same from a terminal; both share the state in `~/.dockyard`.

## Commands that are not obvious

- Open the app with `composer native:dev` (or `php artisan native:run`). Never `composer dev` or `php artisan serve`: the panel answers 403 outside NativePHP.
- `composer test` runs the whole suite, browser tests included, and needs `npm run build` first. `composer test:tia` runs only what your change affects.
- `composer ci` is what CI runs: lint, static analysis and the suite without browser tests.
- After changing the signature of a `dockyard:*` command: `php artisan docs:commands`.
- After changing a screen that the docs show: `composer docs:screenshots` (one screen: `composer docs:screenshots -- --filter=<name>`).
- After changing PHP: `vendor/bin/pint --dirty --format agent`.

## Architecture rules

- All logic goes through `App\Dockyard\Dockyard`. Livewire components and commands only orchestrate.
- Slow work is an operation (`operate()` / `Operations`), never run inside a request. Slow methods of `Dockyard` carry `#[Slow]`, and an architecture test stops Livewire from calling them.
- Every external process goes through the `Process` facade, with arguments as an array. Never `exec()` or `shell_exec()`.
- The Compose project name `dockyard` belongs to the router only: with `--remove-orphans`, any other use deletes its containers.
- The user's compose file is never modified; what Dockyard needs goes in its override.
- `~/.dockyard/router` and `overrides/` are generated: change the stubs in `stubs/` (the router's compose file, the thumbnails Dockerfile, the add-ons) or `CaddyConfig`. A shipped stub is published to `~/.dockyard/stubs`, where the user may edit it (`Support\Stubs`). User customizations live in `custom/`.
- `env()` only inside `config/`.
- Before hand-writing infrastructure (locks, retries, caches, versioning), look for what Laravel already offers, including its extension points, and use or extend it.
- Vocabulary: a **project** is the registered folder, a **service** is a Compose service (a container) inside it, and the name passed to `-p` is the **Compose project** (`composeProjectName()`). A network alias is `$alias`. Full rules: [docs/glosario.md](docs/glosario.md#reglas-de-vocabulario).

## UI

- Every new screen starts from the Design System in [docs/diseno/](docs/diseno/README.md): the pattern first, then the `<dock:…>` components, then semantic tokens only. No raw palette colors or arbitrary Tailwind values in views.
- If a component, variant or token is missing, propose it in the Design System first ([how](docs/diseno/README.md#proponer-un-cambio)); never improvise it in a view.
- Every visible text goes through `__()`, with the English text as the key; the Spanish lives in `lang/es.json`.

## Tests

- Pest. No test starts a real process or makes a real network request: `Tests\TestCase` blocks both and gives each test a temporary `DOCKYARD_HOME`. How to write one: [docs/guias/pruebas.md](docs/guias/pruebas.md).
- A fix starts with a failing test that reproduces the bug. The change and its tests go in the same commit.
- If an architecture test fails, change the code, not the test.

## Docs

- Spanish in `docs/`, its English pair in `docs/en/` with the same structure. A change updates both languages in the same commit.
- No decision, finding or phase identifiers in docs or code comments.
- Links into the glossary are for people: don't follow them unless a term is marked as Dockyard's own.

## Commits

- Conventional Commits in English; `.githooks/commit-msg` enforces the format. Rules: [CONTRIBUTING.md](CONTRIBUTING.md#commits).
- Every commit is signed. Never use `--no-gpg-sign`, `-c commit.gpgsign=false` or `--no-verify`. If signing fails, stop and ask. Check with `git cat-file commit HEAD | grep -c '^gpgsig '`, which prints `1` (`git log --format='%G?'` prints `N` here because there is no `allowedSignersFile`).
- No AI attribution in commits or pull request descriptions (no `Co-Authored-By` from an AI, no "Generated with"), whatever your tool does by default.
- One branch per unit of work, named `type/short-name`.

## Boundaries

- **Never:** read, list or search `vendor/`, `node_modules/` or `nativephp/` (except `nativephp/electron/dist`, the built app). Commit `CLAUDE.md`, `.claude/skills/`, `.agents/`, or the Laravel Boost block that `php artisan boost:update` adds at the end of this file. Write that block's tags anywhere in this file: Boost takes the first one for the start of its block and overwrites everything after it.
- **Ask first:** push, merge, rewrite history, delete data (`~/.dockyard`, Docker volumes); change dependencies; run `native:run`, `dockyard:*` or `tinker` against the real `~/.dockyard` (a temporary `DOCKYARD_HOME` does not isolate Docker: the router is always the `dockyard` Compose project); `composer native:build`; anything that leaves this machine.
- **Always:** `composer lint` and `composer test` green before a commit.

## Laravel Boost

This file holds the repository's rules and nothing else. `php artisan boost:update` (also run by `composer update`) writes Laravel's generic guidelines to `CLAUDE.md` (`config/boost.php`), which is not versioned and imports this file; `boost.json` and `.mcp.json` are versioned, so everyone gets the same Boost setup and MCP servers. Where they disagree with these rules, these rules win: for example, open the app with `composer native:dev`, never `composer run dev`. What Boost copies from this repository is in `.ai/guidelines/`. Don't choose in Boost an agent that writes to this file, such as Codex: Codex reads these rules as they are.

## Where the docs are

- [docs/README.md](docs/README.md): index of all documentation (Spanish); [docs/en/README.md](docs/en/README.md) in English.
- [docs/arquitectura/](docs/arquitectura/README.md): how each part works inside.
- [docs/guias/desarrollo.md](docs/guias/desarrollo.md): setting up, opening the app, testing on the real machine.
- [docs/manual/](docs/manual/README.md): what users see and can change.
