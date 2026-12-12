# Dockyard manual

[Español](../../manual/README.md)

How to use Dockyard, from installation to everyday use: what you see in the app, what you can change and what to do when something fails. It is for people who use the app; to learn how it works inside, see the [architecture](../architecture/README.md).

## Pages

Read them in this order; the first three are enough to serve your first project.

| Page | What it explains |
|---|---|
| [installation.md](installation.md) | Requirements, downloading and installing, opening an unsigned app, updating and uninstalling. |
| [first-run.md](first-run.md) | The setup assistant, what it installs in each mode and the Mac's checks. |
| [projects.md](projects.md) | Adding, importing, starting and removing projects; their domain, their web service, subdomains and clashing ports. |
| [docker.md](docker.md) | Your Docker or the Dockyard machine: supported engines, resources, shared folders and switching modes. |
| [https-and-domains.md](https-and-domains.md) | The `.localhost` domains, HTTPS per project, the local CA, other computers on the network and other ports. |
| [add-ons.md](add-ons.md) | Databases, Redis, S3 storage and mail for your projects: creating them, connecting them and their credentials. |
| [cli.md](cli.md) | The `dockyard` command: installing it, its subcommands and its aliases. |
| [settings.md](settings.md) | Each setting, its default value and its key in `dockyard config`, and the apps Dockyard opens. |
| [customization.md](customization.md) | The custom override, Caddy directives and the `dockyard.*` labels. |
| [data-and-backup.md](data-and-backup.md) | Where Dockyard keeps its data, how to back it up and restore it, and leftover volumes. |
| [everyday-use.md](everyday-use.md) | When Dockyard opens, the menu bar, notifications, opening at login, closing and quitting. |
| [troubleshooting.md](troubleshooting.md) | What to do when Docker, the router, a certificate, a domain or an operation fails. |
| [security.md](security.md) | What Dockyard protects, from whom, and which risks it accepts by design. |

If a term is unfamiliar, look it up in the [glossary](../glossary.md).
