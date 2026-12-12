# Dockyard

[Español](../README.md)

Dockyard is a macOS desktop app that serves your Docker projects at `https://<project>.localhost`, with trusted HTTPS and without touching their `docker-compose.yml`. It is what Laravel Herd does with PHP, but with containers.

![Project list with three cards: blog stopped, landing and shop running.](images/projects-list.png)

## What it does

- **Local router.** [Caddy](glossary.md#caddy) listens on ports 80 and 443 and forwards each domain to its project's web container.
- **Trusted HTTPS.** A [local certificate authority](glossary.md#ca-local) issues one certificate per project, and macOS trusts it.
- **Your compose file stays intact.** Dockyard reads it and applies an [override](glossary.md#override) on top, with the shared network and the router's ports. If the folder has no compose file and is a Laravel, WordPress or Vite project, it generates one.
- **[Add-ons](manual/add-ons.md).** Databases, Redis, S3 storage and test mail, reachable by name from any container.
- **Your Docker or its own.** It uses the [Docker you already have](manual/docker.md) or a machine of its own, which your terminal doesn't see, with the resources you choose.
- **Setup assistant.** The first time, it checks the Mac, lets you choose which Docker to use and installs whatever is missing with Homebrew, after asking for your permission.
- **Menu bar and CLI.** Start and stop everything from the menu bar or with the `dockyard` command. When you quit, it stops what was running.

## Requirements

A Mac with Apple silicon and a recent version of macOS: the details are in [Requirements](manual/installation.md#requirements). The assistant installs the rest, only what is missing ([what it installs](manual/first-run.md)).

## Quick start

[Install the app](manual/installation.md), follow the assistant and install the `dockyard` command from **Settings**. Then, inside a project's folder:

```bash
dockyard link     # registers the folder as a project
dockyard up       # brings up its containers
dockyard secure   # turns on HTTPS
dockyard list     # lists the projects and their state
dockyard help     # all the subcommands
```

You can also do it all from the window: **Add project** and choose the folder.

## Documentation

- [Manual](manual/README.md): everything the app does and how to use it.
- [All the documentation](#dockyard-documentation): architecture, Design System, working guides and glossary.

## Contributing

Read [CONTRIBUTING.md](CONTRIBUTING.md); the development environment is in the [development guide](guides/development.md). To report a security flaw, follow [SECURITY.md](SECURITY.md).

## License

[MIT](../../LICENSE).

## Dockyard documentation

The entry point to all the documentation: the manual for people who use the app and, for people who change it, the architecture, the Design System and the working guides.

### Sections

| Section | What it is for |
|---|---|
| [manual/](manual/README.md) | How to use Dockyard: installing it, the first run, projects, HTTPS, add-ons, the CLI, the settings, customization, the data, everyday use, common problems and security. |
| [architecture/](architecture/README.md) | How each part works inside, with diagrams. |
| [design/](design/README.md) | The Design System: foundations, components, patterns, accessibility and content. Every new interface starts here. |
| [guides/](guides/README.md) | How work is done in the repository: setting up the environment, testing, code style, translations and packaging. |
| [glossary.md](glossary.md) | Dockyard's own terms and uncommon technical terms. |

### Where to start

1. If you are going to **use the app**, read the [manual](manual/README.md) in order: installation, first run and projects are enough to get started.
2. If you are going to **contribute**, read [CONTRIBUTING.md](CONTRIBUTING.md) and the [development guide](guides/development.md).
3. If you want to know **how a part works** inside, start with the [overview](architecture/overview.md).
4. If you are going to **touch the interface**, start with the [Design System](design/README.md).
5. If a term is unfamiliar, look it up in the [glossary](glossary.md).

### Who owns each fact

The **manual** owns what can be observed: behavior, defaults, limits, lists, interface texts and commands. The **architecture** owns the how: classes, files, locks, order and reasons. Each architecture document links to its manual page and doesn't repeat its values, limits or lists.

| Fact | Owner | The others only link |
|---|---|---|
| Mac and macOS requirements | [manual/installation.md](manual/installation.md#requirements) | README, development and packaging guides, SECURITY |
| What Homebrew installs in each mode | [manual/first-run.md](manual/first-run.md) | README, container environment, security |
| Supported engines and the machine's resources | [manual/docker.md](manual/docker.md) | README, development guide, container environment, patterns |
| Each setting: text, `dockyard config` key, default value and range | [manual/settings.md](manual/settings.md) | persistence, lifecycle |
| Editors, terminals and database clients | [manual/settings.md](manual/settings.md#apps) | add-ons, projects |
| Slug rule | [glossary](glossary.md#slug) | all |
| Reserved names and what removing a project deletes | [manual/projects.md](manual/projects.md) | projects architecture |
| `dockyard.*` labels, override and Caddy directives | [manual/customization.md](manual/customization.md) | compose, router, projects |
| User commands and their aliases | [manual/cli.md](manual/cli.md) | CLI architecture, README |
| Internal commands and how the script calls artisan | [architecture/cli.md](architecture/cli.md) | — |
| Full tree of `~/.dockyard` and who writes each thing | [architecture/persistence.md](architecture/persistence.md) | data and backup |
| Backup, restore and pieces outside the home | [manual/data-and-backup.md](manual/data-and-backup.md) | persistence, installation |
| Add-on catalog | [manual/add-ons.md](manual/add-ons.md) | add-ons architecture, README |
| Threat model and accepted risks | [manual/security.md](manual/security.md) | SECURITY, architecture |
| Branch and commit rules | [CONTRIBUTING.md](CONTRIBUTING.md#commits) | AGENTS.md, the commit hook |
| Signing, notarization, updater and release checklist | [guides/packaging.md](guides/packaging.md) | installation |

If a fact changes, it is changed in its owner; the other documents don't need to be touched.

### Rules for this folder

- Language: Spanish in `docs/` and its English pair in `docs/en/`, with translated file names and the same structure (headings, images, code blocks, diagrams and tables). A change updates both languages in the same commit; `tests/Unit/Documentation/ParityTest.php` has the map of pairs and checks the structure. Code, comments, the CLI and commit messages are in English.
- At most two levels of folders (`docs/<sección>/<archivo>.md`, and in English `docs/en/<section>/<file>.md`). Each section has a `README.md` that serves as its index.
- Each document starts with two or three lines that say what it explains and who it is for, and describes what the app does today.
- References to code are relative links to the file, and the text names the class or the method; no line numbers, which go stale with every change. Every relative link and every anchor must resolve: `tests/Unit/Documentation/LinksTest.php` checks it.
- Diagrams are written in Mermaid inside the Markdown, so they show in the repository without extra tools.
- A change in behavior updates the documentation in the same commit.
- Glossary terms are linked the first time they appear in each document. A new term is added to the glossary in the same commit that uses it.
- The `docs/` folder doesn't go into the packaged app.
