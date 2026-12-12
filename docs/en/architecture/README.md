# Architecture

[Español](../../arquitectura/README.md)

How each part of Dockyard works inside, with diagrams where text is not enough. It is for whoever is going to change the code, or comes back to the project after a while and doesn't want to read all of it.

Each document describes **what the code does today**.

## Documents

Read them in this order: the overview introduces the pieces and the rest goes into each one.

| Document | What it explains |
|---|---|
| [overview.md](overview.md) | What Dockyard is, its pieces and how they talk to each other; the path of a request from the browser to the container; the layer over Docker and the integration with the system. |
| [projects.md](projects.md) | Registering a project (slug, reserved names, overwriting, renaming) and detecting its stack. |
| [router.md](router.md) | The router: Caddy, the sites, the error pages, validation and reloading. |
| [compose.md](compose.md) | How the project's compose file is read, the override, the generated compose file and the customizations. |
| [https.md](https.md) | The local CA, issuing certificates and the system's trust. |
| [dns.md](dns.md) | How `*.localhost` resolves without a DNS server. |
| [add-ons.md](add-ons.md) | The add-on catalog, their network and their credentials. |
| [thumbnails.md](thumbnails.md) | The probe that checks whether the site responds, and capturing thumbnails. |
| [operations.md](operations.md) | Background actions: how they are launched, their state and their logs. |
| [lifecycle.md](lifecycle.md) | Startup, automatic start and the launch layer, opening at login, the supervisor, window syncing, quitting and teardown. |
| [cli.md](cli.md) | The `dockyard` script and how it resolves the project from the current folder. Also the table of `dockyard:*` commands. |
| [interface.md](interface.md) | The Livewire components and live updates. |
| [persistence.md](persistence.md) | What goes in the database and what on disk, with which permissions; the registry database, why it is its own, how it is opened, shared between processes and how its schema evolves, and how it is backed up. |
| [container-environment.md](container-environment.md) | The user's Docker or Dockyard's Colima machine, its resources and shared folders, and how Docker is opened at startup. |

## What is not here

- What people using the app see and can change (defaults, limits, lists, interface texts, commands): the [manual](../manual/README.md). Each document here links to its manual page instead of repeating that data.
- How the interface looks and behaves: the [Design System](../design/README.md).
- How to work in the repo (installing, testing, formatting): the [guides](../guides/README.md). The security model: the [manual](../manual/security.md).
