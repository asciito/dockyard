# Security model

What Dockyard protects, who it defends against and which risks it knowingly accepts. For anyone who uses the app and wants to know what it exposes on their Mac and on their network, and what they can do to reduce it. To report a flaw, see the end.

## Starting point

Dockyard is a local development tool. It handles sensitive parts of the computer:

- a [local CA](../glossary.md#ca-local) that the system trusts;
- a [router](../glossary.md#router) ([Caddy](../glossary.md#caddy)) on ports 80 and 443;
- Docker, which runs the compose files you register;
- two steps with the administrator password: installing the `dockyard` command and installing Homebrew, if it is missing;
- the credentials of the [add-ons](../glossary.md#complemento).

### What it trusts

| It trusts | Why |
|---|---|
| You and the processes that run under your account | They can already do everything Dockyard does. Dockyard doesn't try to defend against them, except to keep them from **gaining** more than they have: administrator permissions or getting out of Dockyard's folders. |
| The compose file of each [project](../glossary.md#proyecto) you register | Registering a project and starting it means running its code with Docker. A compose file can mount any of your folders. Dockyard doesn't review it for security: you decide what you register. |
| Your [custom override](../glossary.md#override-personalizado) and your [custom directives](../glossary.md#directivas-personalizadas) | You write them. The directives are validated so they don't break the router, not to filter them. |
| Docker, [Colima](../glossary.md#colima) and the images Dockyard uses | They are the foundation. Their versions are pinned so they don't change without a new version of Dockyard (see [Supply chain](#supply-chain)). |

### Who it defends against

| Who | What they could try |
|---|---|
| Another computer on the same network (a café's Wi-Fi, an office) | Reaching your apps in development, Mailpit or the RustFS console. |
| A web page open in your browser | Talking to Dockyard's [panel](../glossary.md#panel) on `127.0.0.1` (also with *DNS rebinding*) to read credentials or register a compose file of its own. |
| Another user of the same Mac | Reading `~/.dockyard` (compose files, logs, credentials) or planting files that Dockyard reads later. |
| A container of a project | Breaking out to the computer: stealing Dockyard's secrets, making it open a file or an address, or crashing the app with a hostile compose file. |
| A tampered state file | A file in `~/.dockyard` with values that escape its folders, inject configuration or reach a command with administrator permissions. |
| Whoever publishes a tampered image or binary | Changing what runs without anyone noticing. |

## Defenses

### The network

- The router listens on ports 80 and 443 only on `127.0.0.1` and `[::1]`: nobody else on your network reaches it. The “Expose on the local network” setting opens it to all interfaces and is off by default (see [settings](settings.md)). With Colima, the port opens on all interfaces, but Colima itself rejects connections that don't come from the Mac itself ([loopback](../glossary.md#loopback)).
- The add-ons and the [Vite](../glossary.md#vite) [service](../glossary.md#servicio) of [generated compose files](../glossary.md#compose-generado) publish their ports only on `127.0.0.1`.
- Caddy doesn't trust anyone's `X-Forwarded-*` headers.
- Caddy's admin API doesn't leave its container.

### The panel

The panel is the app you see in Dockyard's windows. It listens on a `127.0.0.1` port and only answers those windows:

- Every request has to carry a cookie with a secret that changes on every launch and that only the app's windows receive. Without it, it answers 403. If something serves the app outside [NativePHP](../glossary.md#nativephp), it also answers 403.
- A page using *DNS rebinding* doesn't have that cookie: the browser only sends it to `localhost`.
- The panel's addresses only accept names with lowercase letters, digits and hyphens, and a view doesn't let the browser change the project it shows.

**Opening the panel in a browser** is only possible when developing Dockyard, and only if it is turned on on purpose (see [development](../guides/development.md)). The app you install can't: it always starts in production and without debugging, and its bundle carries no variable that turns it on. A packaging check fails if it does.

### What the window can open

- The window's actions receive a project or add-on name, never an address: the address is built in the app. On its own, Dockyard only opens `http` or `https` addresses of `localhost` and `*.localhost`, and the download pages of the database clients and the one of the ngrok authtoken, which are fixed `https` addresses; and the public address of a shared project, which it reads from its own state.
- The editor, the terminal and the database client come from a closed list (see [Apps](settings.md#apps)). A value outside the list falls back to the default.
- The values that reach the page's JavaScript are always escaped, so that a name or a compose file can't inject code.
- The code the app shows highlighted (compose files, configuration) is colored on your Mac with [Phiki](../glossary.md#phiki): nothing leaves the computer.

### The state in `~/.dockyard`

- The folders are `0700` and the files `0600`: only your user reads them. Each file is created with that permission already, with no moment in which another user could open it. The exception is `shell/laravel.sh` (`0644`): the users of the containers read it and it carries no secrets.
- If Dockyard can't find your home folder, it fails. It never uses a shared folder like `/tmp` instead, where another user could create it first.
- Everything it reads is validated:
  - a record with an invalid or reserved name, or one that doesn't match its file, is ignored;
  - the names of [operations](../glossary.md#operacion) are validated before being used as a file name;
  - what you type and reaches a command goes where it can't be read as an option.
- The names Dockyard uses are reserved (see [projects](projects.md)): a project can't take the router's [Compose project](../glossary.md#proyecto-de-compose) or an add-on's.
- A project's [display name](../glossary.md#nombre-visible) is cleaned when you register it and when you edit it: no control characters and no `\`. That way it doesn't break the router's configuration or Compose's.
- The app's encryption key is specific to each installation: it is created the first time you open the app, in `~/.dockyard/app.key` (`0600`), and it doesn't ship in the bundle. Nor does it end up there later: Dockyard doesn't cache its configuration, because that cache would end up inside the bundle, readable by any user of the Mac.

### Docker and the projects

- Docker receives only a closed list of environment variables (`PATH`, `HOME`, `USER`, `DOCKER_*`, `COMPOSE_*`, `BUILDKIT_*`, `BUILDX_*`, `LC_*` and a few more). No Dockyard secret reaches a compose file, even if the compose file asks for it by name.
- Your project's compose file is never modified: Dockyard adds its own [override](../glossary.md#override).
- A compose file's ports are only read between 1 and 65535: a huge range doesn't exhaust the app's memory.
- The [probe](../glossary.md#sonda) that checks whether your site answers doesn't follow redirects: an app can't use it to make Dockyard request other addresses.
- The container that captures [thumbnails](../glossary.md#miniatura) runs unprivileged, without capabilities, read-only and without mounting anything from the Mac. It hands over the image through its output and the app writes it.
- No Dockyard container mounts the Docker socket.

### Certificates

- Caddy only signs [*on-demand*](../glossary.md#certificado-on-demand) certificates for `localhost`, `*.localhost` and `*.*.localhost`. A name like `google.com` gets nothing.
- Everything is served on `.localhost`: there is no [TLD](../glossary.md#tld) to choose and no DNS server, so nothing can hijack the resolution of a real domain.
- Trust in the CA is limited to TLS, and macOS requests it **as your user**, with its own dialog.
- Vite receives only its site's certificate and key, never the CA.

### Administrator permissions

- **Installing the `dockyard` command** asks for the administrator password. The script's content travels inside the privileged command itself, and it is the administrator who writes it to a temporary file of its own: no process of your user can change it while the password dialog is open.
- **Installing Homebrew,** if it is missing, downloads the `Homebrew.pkg` package of its latest release published on GitHub and compares it with the SHA-256 sum that GitHub gives; if GitHub gives none, it neither downloads nor installs it. It keeps it in `~/.dockyard/tmp/`, which only your user can read, and not in the system's temporary folder. Then, with your password, it checks that Apple [notarized](../glossary.md#notarizacion) it and installs it. The administrator first copies it to a temporary file of its own, so the file that gets installed is the one that was checked.
- No external process is launched with text concatenated into a shell. Where one is needed (the privileged command, the background operations), every value is escaped.

### Supply chain

- **The app is not signed or [notarized](../glossary.md#notarizacion) yet.** macOS can't check that the DMG is the one its author published or that Apple reviewed it, which is why you remove the [quarantine](../glossary.md#cuarentena) by hand ([Open an unsigned app](installation.md#open-an-unsigned-app)). Download it only from the repository's releases on GitHub. Once it is signed and notarized, macOS will do that check.
- The images Dockyard uses have an exact version in `config/dockyard.php`: the router's (Caddy and the base of the thumbnails image), one per series of each add-on, those of the generated compose files and those of the [tools](cli.md#tools).
- **What Dockyard installs comes from a fixed list:** `colima`, `docker`, `docker-compose`, `docker-buildx`, `mkcert` and `nss`, from Homebrew. No text of yours or of a project reaches `brew`. It is only installed after you confirm the plan, which lists it, in the assistant or in Settings, and only the app does it: the `dockyard` command installs nothing. `brew` runs as your user.
- **Updating only touches its own.** Dockyard remembers which formulas it installed (`~/.dockyard/homebrew.json`), and “Update tools…” only updates those: what you installed yourself doesn't change. The only exception is a formula older than what Dockyard needs: its check fails and the plan, which you confirm, names it with “Update with Homebrew, to the version Dockyard needs: …”.
- [mkcert](../glossary.md#mkcert) isn't downloaded: it is your Mac's, installed with Homebrew. Issuing a certificate doesn't touch any trust store; only trusting the CA for Firefox does, and only Firefox's.
- The thumbnails container installs its dependencies from a file of pinned versions and without running their install scripts.
- Pinning is by version, not by *digest*, so it can be updated with a new version of Dockyard.

## What is left by design

These are known and accepted risks. They are documented so that nobody discovers them by surprise.

### The shared network is flat

All the containers connected to the `dockyard` [shared network](../glossary.md#red-compartida) see each other: each project's web service, the add-ons and the router. A container of one project can connect to another project's database if it knows its credentials, and to another project's web service without going through the router. That is what lets projects share add-ons. If a project isn't trustworthy, don't register it while there is sensitive data in the add-ons.

### A shared project is public

While you [share a project](projects.md#share-on-the-internet), anyone with its address enters it, with no password from Dockyard, and sees what it shows in development mode: error pages with code and variables. The traffic goes through Cloudflare or ngrok, which see it decrypted. The gateway only lets through the site, the subdomains you chose and Vite's own paths; it refuses the ones that read files outside the project (`/@fs/`). It doesn't open the panel, the add-ons or other projects.

The ngrok authtoken is kept in `~/.dockyard/ngrok.json` and, while you share, in the tunnel's configuration, both with `0600` permissions.

### Mailpit has no authentication

Neither its SMTP nor its web interface asks for a password. Any container on the shared network, and any process on the Mac, can read the emails it captured. With “Expose on the local network” on, anyone on your network also reaches its interface through the router. Don't send emails with real data to Mailpit.

### Add-on credentials are visible

- They are stored in plain text in the [registry database](../glossary.md#base-del-registro), `dockyard.sqlite` (`0600`), and in each add-on's compose file, `addons/<name>/compose.yml` (`0600`). They aren't encrypted: Compose needs them in plain text in that compose file, so encrypting them in the database wouldn't protect anything more.
- The databases and RustFS receive them as environment variables, and Redis as an argument. Whoever can use Docker sees them with `docker inspect`.
- Opening an add-on in the database client passes macOS an address with the password: it is visible in the process list (`ps`) while it opens.
- The passwords of the users you create for the [databases](add-ons.md#several-databases) of an add-on are stored the same way, in plain text in the registry database. When they are created they travel through standard input, not as arguments nor in the operation's log.

They are development credentials, random for each add-on and published only on `127.0.0.1`.

### The CA key is on the computer

- `~/.dockyard/router/certs/ca/rootCA-key.pem` can be read by your user's processes. With it, anyone can sign a certificate that your Mac trusts **for any domain**: mkcert's CA can't be limited to `.localhost`.
- The Caddy container mounts it read-only, because it signs the *on-demand* certificates with it.
- If you think the key leaked, renew the CA or delete it (see [The local CA and trust](https-and-domains.md#the-local-ca-and-trust)): macOS and Firefox stop trusting it and it is deleted along with all the certificates it signed.

### Docker means a lot of power

Whoever can use Docker can mount in a container any folder that Docker shares with its virtual machine. Dockyard doesn't change this: it only uses the Docker you already have, or the machine it creates for you.

### NativePHP limitations

- NativePHP, the framework the app is built on, keeps the launch secret in a cookie that the page's JavaScript can read. With that secret you can also talk to its API. It can't be changed without modifying NativePHP; that's why the defenses against injected code in [What the window can open](#what-the-window-can-open) matter.
- That secret isn't written to disk: since Dockyard doesn't cache its configuration, another user of the Mac can't read it inside the app's bundle.

## What you can do

- Leave “Expose on the local network” off except when you need to test from another device, especially on public networks.
- Only register projects you trust: starting them means running their code.
- Don't put real data in the add-ons or send real emails to Mailpit.
- Keep backups of `~/.dockyard` where only you can read them: they carry credentials in plain text (see [Backing up](data-and-backup.md#backing-up)).
- If you stop using Dockyard, remove the trust in the CA (see [Uninstall](installation.md#uninstall)).

## How to report a flaw

Through the private channel described in [SECURITY.md](../SECURITY.md): the “Report a vulnerability” button in the repository's Security tab. Don't open a public issue.
