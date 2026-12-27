# Code style

How Dockyard's code is written so it can be understood when read months later, and which tools check it. It is for anyone who writes or reviews a change.

The reference is Clean Code applied with judgment and the Zen of Python's idea of simplicity: **explicit is better than clever**.

## Readability

### Several clear lines over one dense line

No nested ternaries, assignments inside conditions or long collection chains that have to be deciphered.

```php
// Bad: you have to read it twice.
if ($p = $this->find($slug) ? $this->load($slug) : null) { ... }

// Good.
$project = $this->find($slug);

if ($project === null) {
    return;
}
```

A `match (true)` with one condition per line is a good way to replace a nested ternary.

### Optimizations are explained

A real optimization is kept. If it makes the code harder to read, it carries a comment saying why it exists; otherwise, the next person who sees it will remove it.

### Small methods with honest names

A method does one thing and its name says which. A method that writes to disk isn't named as if it only read, and one that can start a process doesn't look like a *getter*.

A line count (“about 150 per component”) is a guideline, not a rule: a file isn't split just to reach it. A long file is a problem when its size has no reason.

### No boolean parameters that change behavior

A `true` in a call tells the reader nothing. Use two methods or an enum:

```php
// Bad: what is true?
$report->render(true);

// Good
$report->renderAsJson();
```

Named arguments (`link($folder, https: true)`) help when the boolean is data, not a mode of operation.

### Types and PHPDoc

- Every parameter and every return value has its type.
- PHPDoc on classes and on methods that aren't obvious. Prefer a PHPDoc to a comment inside the method.
- Arrays carry their shape (`@return array{slug: string, port: int}`, `@param list<string> $files`). If the shape grows or travels between layers, turn it into an object.

### Comments explain why

The code already says what it does. A comment says what the code can't: why it is done this way and what would happen otherwise. It doesn't cite codes from an internal record (of what was agreed, of an audit or of a stage of the plan), which over time lead nowhere: if the reason matters, it is written in words or the `docs/` document that explains it is linked. A home-grown example, in `NativeAppServiceProvider::boot()`:

```php
// native:run copies the project's storage/ over the app's on every
// launch, compiled views included, and the copies get a fresh date:
// Blade would take a view compiled from an older source as current.
Artisan::call('view:clear');
```

## PHP and Laravel

- Always braces, also in a one-line `if`.
- Constructor property promotion (`public function __construct(private readonly Docker $docker) {}`); no empty constructors.
- Enum cases in TitleCase (`AddonType::Postgres`).
- Dependency injection instead of creating objects by hand or asking for them with `app()`. Not all the code follows this today: there are still `app()` calls in `NativeAppServiceProvider` and in some Livewire components.
- `config()` instead of `env()` outside `config/` (an [architecture test](testing.md#architecture-rules) checks it).
- Named routes and `route()` to link to them.
- Eloquent models with their *casts* (in the `$casts` property, which is the one Larastan reads) and queries as *scopes* or named methods on the model, with no repositories on top (see [persistence.md](../architecture/persistence.md#the-tables)).
- New Laravel files are created with `php artisan make:…`, and a plain class with `php artisan make:class`.

## Where each thing goes

- **All logic goes through [`App\Dockyard\Dockyard`](../../../app/Dockyard/Dockyard.php)** (the [facade](../glossary.md#fachada)). [Livewire](../glossary.md#livewire) components and commands only orchestrate: they validate the input, call the facade and show the result.
- **Slow actions don't run in the request:** they are launched as [operations](../glossary.md#operacion) with `operate()` and `Operations` (see [operations.md](../architecture/operations.md)).
- **Every external process goes through the `Process` facade**, so it can be faked in the tests. Never `exec()`, `shell_exec()` or the like.
- **The user's compose file is never modified:** what Dockyard needs goes in its [override](../glossary.md#override).
- **The `dockyard` [Compose project](../glossary.md#proyecto-de-compose) belongs to the [router](../glossary.md#router) only.** With `--remove-orphans`, any other use would delete its containers.
- **Generated files aren't edited by hand:** the [stubs](../glossary.md#stub) in `stubs/` (the router's compose file, the thumbnails Dockerfile and the add-ons) or `CaddyConfig` are changed. User customizations go in `custom/`.

The first and the third are partly guarded by the [architecture rules](testing.md#architecture-rules).

## Names and language

- **Vocabulary:** [project](../glossary.md#proyecto), [service](../glossary.md#servicio) and Compose project aren't mixed up. A bare `$project` is always a Dockyard project; the name for `-p` carries the prefix (`composeProjectName()`, `$composeProject`); a [network alias](../glossary.md#alias-de-red) is `$alias`. The full rules are in the [glossary](../glossary.md#vocabulary-rules).
- **Language:** the interface, in Spanish and English (the key is the English text; the Spanish lives in `lang/es.json`). The code, comments, exceptions, the CLI and commit messages, in English. The documentation, in Spanish in `docs/` and in English in `docs/en/`, with the same structure.
- **Descriptive names:** `isCaTrusted()`, not `ca()`.

## Interface

Every new interface starts from the [Design System](../design/README.md):

- First the pattern ([patterns.md](../design/patterns.md)), then the `<dock:…>` components ([components.md](../design/components.md)).
- Only semantic [tokens](../glossary.md#token-de-diseno) ([foundations.md](../design/foundations.md)): `bg-surface`, `text-muted`, `gap-2`. No raw palette colors (`zinc-500`) or arbitrary values (`p-[13px]`).
- `class` on a component only places it (margins, width, position); it doesn't change its look.
- Texts follow [content.md](../design/content.md) and the view meets [accessibility.md](../design/accessibility.md).

If a component, a variant or a token is missing, it isn't solved in the view: it is proposed with the [Propose a change](../design/README.md#propose-a-change) flow.

## Security

Rules that keep the [security model](../manual/security.md). A change that breaks one is explained in its *pull request* before it is written.

- Every external process goes through `Process` with arguments in an array. Never `exec()` or `shell_exec()`.
- What is read from `~/.dockyard` is validated before using it as a path, argument or configuration.
- State files are written with `PrivateFile` or `JsonFile`, never with a direct `file_put_contents`.
- Nothing that publishes a port does so outside `127.0.0.1`, except the router with the explicit setting.
- A new image or binary carries an exact version in `config/dockyard.php`, or a SHA-256 checksum if it is downloaded.
- A command with administrator privileges reads nothing from a file the user can change.
- A new formula goes into `Homebrew::FORMULAE`, not into an argument that comes from outside.
- Values that go into JavaScript go through `Js::from()` or `@js()`.

## Tools

| Tool | What it formats | Configuration |
|---|---|---|
| [Pint](https://laravel.com/docs/pint) | PHP | `pint.json`: the `laravel` *preset*, with no extra rules. |
| [ESLint](https://eslint.org/) | JS | `eslint.config.js`: the recommended rules; browser globals in `resources/js` and Node globals in `resources/router/*.mjs` and `*.config.js`. |
| [Prettier](https://prettier.io/) | JS, CSS, HTML and Blade | `.prettierrc.json`: indent of 4, single quotes, 120 columns, with `prettier-plugin-blade` and `prettier-plugin-tailwindcss` (sorts the Tailwind classes). |
| [EditorConfig](https://editorconfig.org/) | Everything, in the editor | `.editorconfig`: UTF-8, LF, 4-space indent; 2 in YAML, except the compose files, which use 4. |

| Command | What it does |
|---|---|
| `composer lint` | Checks without changing anything: `pint --test`, `eslint .` and `prettier --check` over `resources/` and the `*.config.js` files. CI runs it. |
| `composer format` | Applies the formatting: `pint`, `eslint --fix` and `prettier --write`. |
| `vendor/bin/pint --dirty` | Pint only on the changed PHP files. Agents use it with `--format agent`. |

Two exceptions to Prettier:

- `.prettierignore` leaves out `resources/router/errors/`: they are [Caddy](../glossary.md#caddy) templates (Go), not HTML, and Prettier would rewrite their placeholders.
- `{{-- prettier-ignore --}}` before an element that shows text as is (with `whitespace-pre-line`), so Prettier doesn't change its spaces or line breaks. There are examples in `settings.blade.php`.
