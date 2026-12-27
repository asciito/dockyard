# Router

How the [router](../glossary.md#router) works: the container stack, [Caddy](../glossary.md#caddy)'s configuration, one [site](../glossary.md#sitio) per [project](../glossary.md#proyecto), the error pages, reloading and the [custom directives](../glossary.md#directivas-personalizadas). It is for whoever touches [`Router`](../../../app/Dockyard/Router/Router.php), [`RouterStack`](../../../app/Dockyard/Router/RouterStack.php), [`ErrorPages`](../../../app/Dockyard/Router/ErrorPages.php) or [`CaddyConfig`](../../../app/Dockyard/Router/CaddyConfig.php), and for whoever is investigating why a domain doesn't respond.

What people using the app see and can change is in the manual: [Caddy directives](../manual/customization.md#caddy-directives) and [HTTPS and domains](../manual/https-and-domains.md).

Each project's certificates and the [local CA](../glossary.md#ca-local) are explained in [https.md](https.md); here only how Caddy uses them is covered.

## The stack

The router is the `dockyard` [Compose project](../glossary.md#proyecto-de-compose), with the compose file Dockyard generates in `~/.dockyard/router/compose.yml`. That name belongs to the router only: no project or [add-on](../glossary.md#complemento) can use it (see [projects.md](projects.md#the-slug)).

| [Service](../glossary.md#servicio) | When it runs | What it does |
|---|---|---|
| `caddy` (container `dockyard-caddy`) | Whenever the router is up | Receives requests on the HTTP and HTTPS ports from Settings and forwards them to each project over the [shared network](../glossary.md#red-compartida). |
| `snapshot` | On demand, with `run --rm` (`tools` [profile](../glossary.md#perfil-de-compose)) | Captures the [thumbnails](../glossary.md#miniatura) with [Playwright](../glossary.md#playwright) (see [thumbnails.md](thumbnails.md#the-container)). |

Details of the `caddy` service:

- **Ports.** The ones from Settings (`http_port` and `https_port`), published only on `127.0.0.1` and `[::1]`: nobody else on the local network reaches the projects. With `expose_to_network`, on all interfaces. Their default values are in [Settings](../manual/settings.md#preferences), and what exposing them means, in [From other computers](../manual/https-and-domains.md#from-other-computers). With [Colima](../glossary.md#colima), forwarding to the Mac only carries IPv4.
- **Mounts.** The `Caddyfile`, `sites/`, `errors/` and `certs/` read-only; Caddy's data in two volumes (`caddy_data`, `caddy_config`).
- **Pinned image** in `config('dockyard.images')`, like the `snapshot` one, so it doesn't change on its own.
- **`restart: "no"`**: Docker doesn't bring it back after the [teardown](../glossary.md#teardown).
- **It doesn't trust `X-Forwarded-*` headers** from anyone: the Caddyfile doesn't declare `trusted_proxies`.

`Router::writeFiles()` writes the stack's files again (the compose file, the `Caddyfile`, the `snapshot` Dockerfile, the capture script and the error templates) before every action, and only touches the ones that changed. `Router` starts, stops, reloads and validates; what it generates comes from `RouterStack` (the compose file and the Dockerfile, from the [stubs](persistence.md#the-published-stubs) in `stubs/router`, and the `snapshot` image), from `CaddyConfig` (the `Caddyfile`) and from `ErrorPages` (the error pages). Everything is generated before the first file is written: a stub that can't be used leaves the ones there were. A change in the compose stub reaches the container with the next `router up`, and one in the Dockerfile's, with the next capture.

### The snapshot image

`snapshot` doesn't use a published image: it is built from its Dockerfile (`dockyard/snapshot:local`). It is only built when needed, not on every use, because even with everything cached the build asks the registry about the base image. Before using it, `RouterStack::ensureSnapshotImage()` does the following:

1. Computes the hash of what goes into the image: its Dockerfile and the files it copies (the capture script and the `package.json` with its lockfile).
2. Reads the image's `dev.dockyard.inputs` label with `docker image inspect`, a local command that takes about 50 ms. The stack's compose file puts that label on every build (`build.labels`).
3. If the image is missing or its label is different, it builds it with `docker compose --profile tools build snapshot`, in a separate step so the progress reaches the log.
4. After a build that went well, it deletes the image it replaced: `docker image prune --force --filter label=dev.dockyard.inputs`. On a rebuild, the previous one is left without a name but stays on disk. Only those without a name that no container uses and that carry that label, which only Dockyard sets, go. If it can't be deleted, it is written to the log and the capture goes on.

The image keeps its own origin, so it is also rebuilt if someone deleted it, if another version of Dockyard built it or if Docker changed context. Compose is not allowed to build a missing image during `run`: with its default policy, it would first try to download it from Docker Hub by its name.

The base image doesn't stay as an image: BuildKit downloads it to its cache, which Dockyard only cleans in its own machine (see [container-environment.md](container-environment.md#the-build-cache)).

### Starting and stopping

- `Router::up()` writes the files, creates the `dockyard` network if it doesn't exist and runs `docker compose up -d --remove-orphans caddy`. `caddy` uses a published image, so there is nothing to build.
- `dockyard router up` (or `dockyard:router up`) also waits for a teardown in progress to finish (see [lifecycle.md](lifecycle.md#teardown)), so that reopening the app right after closing it doesn't end up without a router, and then syncs (below).
- Starting a project brings the router up if it isn't running (`Router::ensureRunning()`). Several projects started at once (the list's bulk actions) would each do it and collide: a lock (`state/_router-start.lock`) lets the first one start it, and the others wait and find it running. If after five minutes the lock is still taken and the router is not running, the project does not start it without the lock: it fails with “Another process is already working on this”.
- `Router::down()` stops the stack with `Docker::composeDown()` (`docker compose down`, without leaving anonymous volumes).

## The Caddyfile

`CaddyConfig::main()` generates `~/.dockyard/router/Caddyfile`. It has four parts:

1. **Global options.** The admin API only on `localhost:2019`, inside the container. `auto_https disable_redirects`: Caddy doesn't redirect to HTTPS on its own; each site decides.
2. **The CA**, only if it exists. Caddy uses mkcert's root as its `local` CA (also as the intermediate) and stores its data in `/data/ca-<fingerprint>`, one folder per CA. `skip_install_trust`: Caddy doesn't try to install the CA in the container.
3. **`import /etc/caddy/sites/*.caddy`**: one file per project and per add-on console.
4. **The [catch-all site](../glossary.md#sitio-comodin)** for any host without its own site: it answers 404 with the “project not registered” page. With the CA created, it also answers HTTPS on `localhost`, `*.localhost` and `*.*.localhost` with [on-demand certificates](../glossary.md#certificado-on-demand) signed by the local CA; it signs nothing for any other name.

Point 4 exists because Chromium forces HTTPS on `*.localhost`: without it, a project without forced HTTPS or a mistyped domain would give “connection refused” on 443 instead of a clear page.

## One site per project

`CaddyConfig::site()` generates `~/.dockyard/router/sites/<slug>.caddy` with a block for `<slug>.localhost` and `*.<slug>.localhost`, and one more for each [extra subdomain](../glossary.md#subdominio-extra) (`dockyard.host`, see [compose.md](compose.md#extra-subdomains)). An exact host wins over the wildcard.

| The project | HTTP | HTTPS |
|---|---|---|
| Without forced HTTPS | Answers | Answers with an on-demand certificate, if the CA exists |
| With HTTPS and its certificate issued | Redirects to HTTPS (`308`, which keeps what a form sends) | Answers with the project's certificate (`/certs/<slug>.pem`) |
| With HTTPS but no certificate yet | Treated as “without forced HTTPS” until it is issued | |

**The `tls` block is only written if the certificate exists**: a `tls` pointing to a file that doesn't exist invalidates Caddy's whole configuration, not just that site.

Every block does the same:

- stores the project's name and the [upstream](../glossary.md#upstream) in variables, for the error pages;
- imports the custom directives, if there is an [applied copy](../glossary.md#copia-aplicada) (below);
- `reverse_proxy <alias>:<port>` with `lb_try_duration 5s`: if the container is starting, Caddy retries for up to 5 seconds before giving an error. Without a configured upstream, it answers 502;
- `handle_errors` with the error page.

The add-ons' [web consoles](../glossary.md#consola-web) have a similar site, `_addon.<key>.caddy`, which answers over HTTP and, if the CA exists, also over HTTPS (see [add-ons.md](add-ons.md#web-consoles)).

Names that come from the user (the project's, its path) are cleaned before being written: they can't close a quote, open a Caddy placeholder or start a new line.

## Error pages

The templates are in [resources/router/errors](../../../resources/router/errors) and are copied to `~/.dockyard/router/errors`. Caddy fills them in with its template engine.

- `not-registered.html`: the host has no site. It explains how to register the project from the app or from the terminal. If the name is reserved, it says it can't be used and lists the reserved names instead of suggesting how to register it. Caddy can't ask Dockyard, so `ErrorPages` writes the list from `config/dockyard.php` (`reserved`) into the template when copying it.
- `error.html`: the error comes from the router, not the app. With 502, 503 or 504 it explains that the project isn't responding (for example, it is stopped) and shows the upstream.

The page points to the router's log, which is in Settings: “Log”, in its row, opens the last lines of Caddy's log live while the panel is open (`Dockyard::routerLogs()`, `docker logs --tail`). Caddy writes one JSON line per event; the app shows it as text, with the machine's time, the level, the origin, the message and the fields as `field=value` ([`CaddyLog`](../../../app/View/CaddyLog.php), format in [patterns.md](../design/patterns.md#container-logs)). `docker logs dockyard-caddy` still gives the JSON.

Only the errors Caddy produces are shown. If the app answers, even with its own error page, the response passes through untouched. To tell them apart, each router error carries the **`X-Dockyard-Error`** header with the code: that's how the [probe](../glossary.md#sonda) knows whether the app or the router answered (see [thumbnails.md](thumbnails.md#the-probe)).

## Reloading and syncing

`Router::reload()` applies the configuration with the router running:

1. Writes the stack's files again.
2. If the caller didn't change any site (`reload(sitesChanged: false)`) and the Caddyfile is the same, it does nothing more: Caddy already has that configuration, and that way it doesn't even cost the `docker ps` of the next step.
3. If the router isn't running, it does nothing more: Caddy will read the files when it starts.
4. If the CA changed (the Caddyfile's `storage` line changes), it **restarts** the container: a reload would keep serving the certificates Caddy has in memory, signed by the previous CA.
5. If not, it runs `caddy reload` inside the container. Caddy validates the new configuration before switching: if it rejects it, it keeps the previous one and Dockyard throws the error.

Registering, updating, starting or removing a project, creating the CA and `sync` write their part and reload “quietly” (`Router::reloadQuietly()`). Publishing a project (`ProjectPublisher::publish()`) and `sync` only reload if a site changed: the site writer says whether the file changed, and an add-on console already reloaded this way. The exception is a newly issued certificate: it keeps its files' names, so the site doesn't change, but Caddy keeps serving the old one until it reloads; that's why `secure` and starting a project that renewed its certificate always reload. If Caddy rejects the configuration, the change is already saved, so the action doesn't fail. Caddy keeps the previous configuration, the error is recorded in the app's log and becomes a [warning](operations.md#warnings): the CLI shows it at the end, the operation stores it and, in a window action, it appears in a `warning` toast.

A site doesn't stop working because its compose file can't be read for a moment (a half-saved YAML, a file that was moved): `ProjectPublisher::writeSite()` leaves the existing site untouched, like the override, and only writes it if the project doesn't have one yet. Before, it was rewritten “without an upstream” and the project gave 502 until the next fix.

`Dockyard::sync()` rebuilds everything from the registry: it writes the site of every project and every add-on again, deletes the sites that no longer have an owner and writes the stack's files (only once, inside the reload), and reloads only if any of that changed. It runs with `dockyard router up`, with `dockyard router sync` and from Settings (“Reload”, or when changing the ports or “Expose on the local network”; in that case the router is also recreated). If nothing changed, “Reload” doesn't touch Caddy either: it already serves that configuration. `dockyard router reload` always reloads.

## Custom directives

The user's directives go in `~/.dockyard/custom/<slug>.caddy`. Dockyard creates the file once with a commented template and never writes it again. How they are written and applied is in the [manual](../manual/customization.md#caddy-directives).

That file is the **source**. Caddy doesn't read it: it reads an **applied copy** in `sites/custom/<slug>.caddy`, and only a copy that passed validation. The site imports it before `reverse_proxy` in each of the project's blocks (not in the HTTPS redirect one), and only if it exists, just like `tls`.

Applying them is [`CustomSite::apply()`](../../../app/Dockyard/Router/CustomSite.php), a background [operation](../glossary.md#operacion):

```mermaid
sequenceDiagram
    participant D as Dockyard
    participant T as router/sites-#lt;id#gt;
    participant F as router/sites
    participant V as Throwaway Caddy
    participant R as dockyard-caddy
    alt The source has no directives
        D->>F: deletes the applied copy and rewrites the site without import
        D->>R: caddy reload
    else It has directives
        D->>T: copies sites/ and puts the source and the site that imports it there
        D->>V: docker run --rm caddy validate with the copy (same image, read-only)
        alt Caddy rejects it
            V-->>D: error
            D->>T: deletes the copy
            Note over F,R: sites/ didn't change: nothing loads the broken version
        else Caddy accepts it
            D->>F: installs the applied copy and the site
            D->>T: deletes the copy
            D->>R: caddy reload
        end
    end
```

What Caddy reads doesn't change until validation passes: a copy of `sites/` is validated (`Paths::stagedSites()`, inside the router folder so Docker mounts it) with the project's site already importing the directives, and the copy is deleted at the end. That way, another reload or a `router up` in those seconds never loads the broken version. Validation (`Router::validate()`) uses a throwaway Caddy container with the same pinned image, so it doesn't depend on the router running. It needs Docker.

Applying refuses while the project's compose file can't be read: the site is rewritten with or without its `import`, and without the compose file it isn't known which service it points to.

The app marks the file as **pending** when the source differs from the applied copy, not counting comments or blank lines. The untouched template counts as empty. The app's viewers show both files as plain text.

To change the Compose configuration instead of Caddy's, the equivalent is the [custom override](compose.md#custom-override).
