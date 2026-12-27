# HTTPS and domains

Which addresses Dockyard gives your projects, how to reach them from the Mac, from the containers and from other computers, and how it gets `https://<project>.localhost` to open without warnings. It is for people who use the app and want to understand or change how their sites are served.

## The `.localhost` domains

Everything is served under `.localhost`, a [TLD](../glossary.md#tld) reserved for the computer itself: macOS and browsers resolve any `*.localhost` to the [loopback](../glossary.md#loopback) address on their own. That is why Dockyard needs no DNS server, no changes to `/etc/hosts` or `/etc/resolver`, and no administrator permissions for the domains. The TLD can't be changed: there is no `.test` or `.local`.

| Address | Where it leads |
|---|---|
| `<project>.localhost` | The [project](../glossary.md#proyecto)'s web [service](../glossary.md#servicio). |
| `<subdominio>.<project>.localhost` | The service you gave that subdomain to (an [extra subdomain](../glossary.md#subdominio-extra)). |
| Any other `*.<project>.localhost` | Also the web service. |
| `<name>.localhost` | An [add-on](../glossary.md#complemento)'s [web console](../glossary.md#consola-web), if it has one (see [Add-ons](add-ons.md)). |
| Any other `*.localhost` | The [router](../glossary.md#router)'s “Project not registered” page, which explains how to register it. |

A project and an add-on can't have the same name, because they share these names. For the same reason, a project can't be called `<other project>-<subdomain>` when that other project has that subdomain, nor `<other project>-<service>` when that service is its Vite server: that is the service's name on the [shared network](../glossary.md#red-compartida). A subdomain or a Vite server that would give a service one of those names while another project or an add-on uses it is refused too. A project's name and domain, and how to change them, are in [Projects](projects.md). The site the router generates for each project is shown in its Caddy tab (see [Caddy directives](customization.md#caddy-directives)).

Settings checks that the Mac resolves `*.localhost` in the “Environment” card, “.localhost names” row. If it warns, see [troubleshooting](troubleshooting.md).

How it works inside: [architecture/dns.md](../architecture/dns.md).

## From inside the containers

Inside a container, `shop.localhost` doesn't lead to the router: depending on the image, it doesn't resolve or it points to the container itself. Between containers, use the [network aliases](../glossary.md#alias-de-red) of Dockyard's network:

| To reach | Use |
|---|---|
| The web service of `shop` | `shop`, with the container's port |
| Its service with the `admin` subdomain | `shop-admin` |
| An add-on | Its name (see [Add-ons](add-ons.md#connect-a-project)) |

These connections go straight to the container, without going through the router: over HTTP and to the container's port, not to 80 or 443.

## From other computers

Out of the box, the router only listens on the Mac itself: nobody else on your network reaches your projects. The “Expose on the local network” setting (`expose_to_network`, in the “Preferences” card of [Settings](settings.md)) makes it listen on all interfaces. When you save it, Dockyard recreates the router if it is running.

The other computer resolves `shop.localhost` to itself, so it has to connect to your Mac's IP saying which project it is going to. With `curl`, for example:

```bash
curl --resolve shop.localhost:80:192.168.1.20 http://shop.localhost
curl -k --resolve shop.localhost:443:192.168.1.20 https://shop.localhost
```

The other computer doesn't trust your local CA, so over HTTPS it will warn about the certificate (hence the `-k`). While the setting is on, anyone on your network can reach your projects: read the [security model](security.md) before turning it on in a network you don't control.

## HTTPS on each project

Each project has its HTTPS switch in the Overview tab. New projects are registered with it on or off according to the “HTTPS by default” setting (see [Settings](settings.md)); in the terminal, `dockyard link --https` or `--no-https` decide when adding it.

**When you turn it on** (the switch, or `dockyard secure`), Dockyard issues a certificate for `<project>.localhost` and `*.<project>.localhost`, which also covers its subdomains. From then on, `http://` redirects to `https://`. The card shows the issuer, when it expires and the domains it covers.

- If the certificate doesn't exist yet, the project is served over HTTP until it is issued (“The certificate will be issued when the project starts. Meanwhile it is served over HTTP.”). “Issue now” doesn't wait for it to start.
- When the project starts, the certificate is issued again if it is missing, expired or doesn't cover its domain.
- “Regenerate certificate” (`dockyard secure --regenerate`) issues a new one even if the current one works.
- Services marked as a [Vite](../glossary.md#vite) server get the site's certificate and restart if they were running, to serve over HTTPS.
- In a Laravel project, the web service is created again too if it was running: that way it knows the site has HTTPS and writes its links and forms with `https://`, without setting up `trustProxies`. If nginx and PHP-FPM are in separate services, set it up in the project.

**When you turn it off** (the switch, or `dockyard unsecure`), it stops redirecting to HTTPS. The certificate stays on disk, unused.

A project without forced HTTPS also answers over `https://`, with an [*on-demand* certificate](../glossary.md#certificado-on-demand) signed by the same local CA, as soon as the CA exists. The same goes for the add-ons' consoles and for the “Project not registered” page.

If macOS doesn't trust the CA yet, the project ends up running or with HTTPS all the same: the operation ends with a [warning](../glossary.md#aviso) and an “Open Settings” button to trust it from there.

How it works inside: [architecture/https.md](../architecture/https.md).

## The local CA and trust

All certificates are signed by a single [local CA](../glossary.md#ca-local), created on your Mac with [mkcert](../glossary.md#mkcert) and kept in your data folder. Trusting it once is enough for every site to open without warnings.

**Creating it.** It is created on its own with the first certificate. You can also create it beforehand: in Settings, “Environment” card, “Local certificate authority” row, click “Create CA”; in the terminal, `dockyard ca`. While it doesn't exist, everything is served over HTTP only.

**Trusting it.** After creating it, Dockyard asks macOS to trust it and macOS shows its own password dialog: macOS asks for it, not Dockyard. The trust is stored in your login [keychain](../glossary.md#llavero), only for your user and only for TLS servers: it isn't valid for signing code or mail. If you cancel the dialog, browsers will warn until you trust it from Settings (“Trust…”) or with `dockyard trust`. Restart the browser if it had the sites open.

**Firefox** uses its own certificate store ([NSS](../glossary.md#nss)), so trusting it in macOS isn't enough for it. After macOS, Dockyard trusts the CA in each Firefox profile of your user. It needs the `certutil` tool from Homebrew's `nss` package; without Firefox it does nothing.

The “Local certificate authority” row in [Settings](settings.md#environment) says where it stands:

| State | What to do |
|---|---|
| “Not created yet. It is created with the first certificate.” | Nothing, or “Create CA”. |
| “Created, but macOS does not trust it yet: browsers will show warnings.” | “Trust…”, or `dockyard trust`. |
| “macOS trusts it for your user (login keychain). Firefox uses its own store.” | Nothing. |

If macOS still doesn't trust it after the dialog, do it by hand: open Keychain Access, search for “mkcert development CA” and set “When using this certificate” to “Always Trust”.

**Removing the trust.** “Remove trust” in Settings (or `dockyard untrust`) removes the CA from the login keychain and from Firefox. The CA and the certificates stay on disk; browsers will warn again.

The CA's key lives on your Mac and could sign a certificate for any domain; what that means is in the [security model](security.md#the-ca-key-is-on-the-computer). When you uninstall Dockyard, remove the trust in it (see [Installation](installation.md#uninstall)).

## Renew or delete the CA

If you think the CA's key has been compromised, or you want to start from scratch, the same row in Settings has:

- **“Renew…”** (`dockyard ca rotate`): a new CA replaces the current one. macOS and Firefox stop trusting the previous one, which is deleted along with all the certificates it signed; projects with HTTPS get new certificates, and macOS asks for your password to trust the new one.
- **“Delete…”** (`dockyard ca remove`): macOS and Firefox stop trusting the CA, and it is deleted along with all its certificates. Projects with HTTPS are served over HTTP until you create a new one; when you start them afterwards, they get certificates from the new one. It can't be undone.

Both ask for confirmation. In the terminal, `--force` skips it; without a terminal and without `--force`, they fail without changing anything.

## Other ports

The router listens on ports 80 (HTTP) and 443 (HTTPS). If another program on the Mac already uses them (another web server, another development tool), Settings says so in the “Router ports” row, with the program that holds them, and the router won't be able to start.

You can close that program or move the router to other ports: “HTTP port” and “HTTPS port” in the “Preferences” card of [Settings](settings.md), or `dockyard config set http_port 8080` and `dockyard config set https_port 8443`. The two must be different.

- When you save, Dockyard writes the sites again and, if the router is running, recreates it.
- Addresses carry the port: `https://shop.localhost:8443`. The app and the `dockyard` command already show them that way.
- If a project publishes the router's ports on the Mac, Dockyard removes that publication when it starts it, without touching its compose file. The Compose tab shows it as “Freed ports on …”.
