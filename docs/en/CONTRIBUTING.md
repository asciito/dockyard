# How to contribute

[Español](../../CONTRIBUTING.md)

Thanks for wanting to help. This page gathers the rules for proposing a change and links to the guides, which have the details.

## Setting up the environment

Follow [docs/en/guides/development.md](guides/development.md): requirements, `composer setup`, how to open the app while you change it and what to watch out for when testing on your machine. `composer setup` also turns on the hook that checks commit messages; if you cloned earlier, turn it on with `composer hooks`.

## Branches

Each unit of work goes in its own branch, which starts from `main` and is named `type/short-name`, with the same type as its commits: `fix/compose-env-ports`, `docs/product-manual`. A branch already merged into `main` is deleted.

## Before opening a change

```bash
composer format   # applies Pint, ESLint and Prettier
composer lint     # checks the formatting without changing anything
composer analyse  # static analysis (Larastan)
composer test     # the whole suite, in parallel, with the browser tests
composer ci       # the same as CI: lint, analyse and the suite without the browser tests
```

`composer test` needs the built interface (`npm run build`). Every change carries its tests, in the same commit, and a bug fix starts with a test that reproduces it. How they are written and where each one goes: [docs/en/guides/testing.md](guides/testing.md). The readability rules and where each thing goes in the code: [docs/en/guides/code-style.md](guides/code-style.md).

## Interface

Every new interface starts from the [Design System](design/README.md): patterns, `<dock:…>` components and semantic tokens only. If you are missing a component, a variant or a token, don't solve it in the view: propose it with the [Propose a change](design/README.md#propose-a-change) flow. A *pull request* that changes `docs/diseno/` (and `resources/css/tokens.css`, if it touches a token) is merged once the approved change is in the Design System artifact in Claude.

No visible text is written directly in a view: it goes through `__()`, with the key in English. How it is translated: [docs/en/guides/translations.md](guides/translations.md).

## Documentation

The documentation is in Spanish in `docs/` and in English in `docs/en/`, with the same structure. A change that touches it updates both languages in the same commit. A new term, Dockyard's own or uncommon, goes into the [glossary](glossary.md) in the commit that uses it for the first time.

## Commits

[Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/), in English:

```
type(scope): subject in the imperative, lowercase and with no final period

Optional body: why it is done, in a few lines and in plain language.
```

| Rule | Detail |
|---|---|
| Subject | At most 72 characters. It says what changes for whoever uses or maintains the app. |
| Body | Only if the subject isn't enough. At most 5 lines of 72 columns. It explains why, doesn't repeat the diff, and can be understood without knowing the code. |
| Content | The change and its tests go together; there are no separate “add tests” commits. |
| Signature | Every commit is signed (GPG or SSH). If signing fails, don't skip it: fix it before going on. |
| Attribution | None. No `Co-Authored-By` from an AI and no “Generated with …” lines, not in the *pull request* description either. |
| Language | English. |
| Emojis | No. |

**Types:** `feat`, `fix`, `refactor`, `perf`, `test`, `docs`, `style`, `build`, `ci`, `chore`.

**Scopes:** `compose`, `router`, `certs`, `dns`, `addons`, `cli`, `ui`, `design`, `desktop`, `docker`, `ops`, `db`, `platform`, `i18n`, `security`, `thumbnails`. The scope is optional; it is left out when the change cuts across areas.

Examples:

```
fix(compose): keep database ports that use env defaults

Ports like ${FORWARD_DB_PORT:-3306}:3306 were read as the range
0-3306, so Dockyard removed them as if they clashed with the router.
```

```
refactor(ui): split the project page into tab components
```

The `.githooks/commit-msg` hook rejects messages that don't follow the format or that carry AI attribution. Messages git writes (merges, *revert*, `fixup!`) pass unchecked.

## If something doesn't work

The manual's [troubleshooting](manual/troubleshooting.md) covers Docker, ports and certificates; the usual problems while developing are in [development.md](guides/development.md#problems-while-developing). To report a security issue, follow [SECURITY.md](SECURITY.md); don't open it as a public *issue*.
