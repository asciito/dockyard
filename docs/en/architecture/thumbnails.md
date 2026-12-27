# Probe and thumbnails

How Dockyard knows whether a [project](../glossary.md#proyecto)'s site answers (the [probe](../glossary.md#sonda)) and how it captures its [thumbnail](../glossary.md#miniatura) with a browser inside a container. It is for whoever touches `Dockyard::probe()`, `Dockyard::snapshot()`, `Dockyard::snapshotMany()` or the `snapshot` [service](../glossary.md#servicio) of the [router](../glossary.md#router), and for whoever investigates why a thumbnail does not update or comes out without styles.

What the person using the app sees and can change is in the manual: [Thumbnails](../manual/projects.md#thumbnails) and [Settings](../manual/settings.md).

## The probe

`Dockyard::probe()` ([`SitePreview`](../../../app/Dockyard/Projects/SitePreview.php), like the thumbnails) requests the project's address (`Dockyard::url()`) from the Mac, through the router, just like the browser. It returns whether the site is reachable, the HTTP code and, if it is not reachable, the reason.

| Response | Reachable? |
|---|---|
| The connection fails (router off, nothing on the port…) | No |
| The router answers: it carries the `X-Dockyard-Error` header (502 with the container stopped, for example) | No |
| Any other, even a 404 or a 500 from the app | Yes: the app answered |

The router's errors carry that header precisely for this (see [router.md](router.md#error-pages)).

- **It does not verify TLS.** Trust in the [local CA](../glossary.md#ca-local) is checked separately, in Settings (see [https.md](https.md#trusting-the-ca)).
- **It does not follow redirects.** A redirect is already the app answering; following it would let a project make Dockyard request any address on the Mac or the network.
- **It waits briefly:** 2 seconds to connect and 5 in total.

### In the project view

The window does not probe: the probe is slow (up to 5 seconds) and the app serves one request at a time, so it would hold back every click. The supervisor checks the sites of the running projects and publishes the result in `state/_sites.json` (when and how often, in [lifecycle.md](lifecycle.md#the-sites)); `Dockyard::probe()` carries `#[Slow]`, so an architecture test stops Livewire from calling it.

The detail header (`Projects\Show`) shows that result in a badge ([`App\View\SiteBadge`](../../../app/View/SiteBadge.php)): reachable, reachable but with an app error, not responding, could not be checked or being checked (its texts, in the [manual](../manual/projects.md#the-project-view)).

- It is Blade, without a `wire:poll` of its own: it is painted again with the page when the file changes (the `StateChanged` event, see [lifecycle.md](lifecycle.md#window-synchronization)).
- Its tooltip says since when the result holds (with the day, when it is not today's) and how often it is checked again.
- It only appears with some container running: a stopped project has no badge. Running and with no result yet, it says “Checking site…”.
- It only reads: it does not capture thumbnails. Stale ones are launched by the supervisor (see [When it is captured](#when-it-is-captured)).

## When it is captured

The “Site thumbnails” setting (`thumbnail_interval`, in minutes; its range and default value, in the [manual](../manual/settings.md#preferences)) says when a thumbnail is stale. `Dockyard::thumbnailIsStale()` considers it stale if it does not exist or is older than the interval; with 0 it never is and there are no automatic captures.

| Who | When | What it launches |
|---|---|---|
| The [supervisor](../glossary.md#supervisor) | Every 60 seconds, if the interval is not 0 and some running project has its thumbnail due | The `thumbnails` [operation](../glossary.md#operacion): `dockyard:snapshot --all --stale` |
| “Capture now”, in the project view | By hand | The `thumbnail:<slug>` operation: `dockyard:snapshot -- <slug>`, which captures even if it is not stale |

An operation is not launched if another one with the same key is already running (see [operations.md](operations.md#keys)).

The supervisor does not ask Docker or the sites: with Docker hung, that would stall its loop, which publishes the state and carries out a quit. Nor does it launch anything if there is nothing to capture: an operation rewrites its state, and that would refresh every window for nothing. Every minute, `ThumbnailSchedule::tick()`:

1. does nothing if the interval is 0, if it launched the operation less than one interval ago (so a site that cannot be captured does not launch a capture every minute) or if the `thumbnails` operation is still running;
2. checks whether some project with running containers has a stale thumbnail. What runs it reads from the published status, with `Dockyard::publishedRunningComposeProjects()`, which counts none if Docker does not answer; the thumbnail, with `Dockyard::thumbnailIsStale()`, which only reads the registry and the files;
3. if one has, launches the operation, which decides which projects it captures.

`dockyard:snapshot --all` goes through the registered projects and skips, without failing, those whose thumbnail is not stale (with `--stale`), those without running containers and those that do not answer. The rest are captured by `Dockyard::snapshotMany()` in a single run of the browser. A failed capture does not stop the others: the ones that worked are saved and the operation fails naming the rest. With a specific project, it fails if the site does not answer.

## The capture

```mermaid
sequenceDiagram
    participant D as Dockyard (on the Mac)
    participant R as dockyard-caddy
    participant A as Web service
    participant S as snapshot container
    D->>R: probe: GET https://shop.localhost
    R->>A: reverse_proxy
    A-->>D: response without X-Dockyard-Error
    D->>D: flock on thumbnails/.shop.lock
    D->>D: docker image inspect: is the image up to date?
    opt Missing or its Dockerfile changed
        D->>S: compose build snapshot
    end
    D->>S: compose run --rm snapshot: the job as JSON (router, 80:80, 443:443, sites)
    Note over S: opens 80 and 443 on its loopback<br>and forwards them to the router
    loop Each site, with a clean context
        Note over S: opens its Vite forwards
        S->>R: Chromium opens https://shop.localhost
        R->>A: reverse_proxy
        A-->>S: the page and its resources
        S-->>D: one JSON line: the image in base64 or the error
    end
    D->>D: checks that each image is a JPEG and saves it to thumbnails/<slug>.jpg
```

1. **`Dockyard::snapshot()`** probes first and fails if the site does not answer. `snapshot --all` probes when choosing the projects and calls `Dockyard::snapshotMany()`, which does not probe again.
2. **`SitePreview::snapshotMany()`** takes a lock per project (`flock` on `~/.dockyard/router/thumbnails/.<slug>.lock`) without waiting. If a capture of that project is already running, it leaves it out: captures are not queued.
3. **`Router::snapshots()`** writes the router's files again. It builds the image only if it is missing or if what goes into it changed (see [router.md](router.md#the-snapshot-image)).
4. It runs `docker compose --profile tools run --rm -T snapshot node /opt/snapshot/snapshot.mjs '<trabajo>'`. The job is a JSON with the router's container, its forwards (`<puerto HTTP>:80` and `<puerto HTTPS>:443`) and, for each site, its name, its address and its Vite forwards. The limit is 2 minutes plus one per site.
5. [snapshot.mjs](../../../resources/router/snapshot/snapshot.mjs) opens the router's forwards and launches Chromium once. Each site goes in its own context, without cookies from the previous ones, with its Vite forwards open only while its capture lasts: two projects can use the same port. For each site it writes one JSON line to standard output, with the image in base64 or with the error. Its messages go to standard error, which ends up in the log.
6. Dockyard checks that each image is a JPEG and saves it with `PrivateFile::replace()` ([atomically](../glossary.md#escritura-atomica) and with `0600`) to `~/.dockyard/router/thumbnails/<slug>.jpg`. A site without an image keeps its previous thumbnail.

Measured on 2026-12-06 with four sites served by an nginx: one container per site took 5.3 s; a single run for all four, 2.9 s.

### Why the forwards

Chromium resolves any `*.localhost` to its own [loopback](../glossary.md#loopback), without asking the system (see [dns.md](dns.md#inside-the-containers)). Inside the container that is not the router. That is why the script opens, on the container's loopback, the HTTP and HTTPS ports the router uses on the Mac (80 and 443 unless they are changed in Settings) and forwards each connection to `dockyard-caddy` over the [shared network](../glossary.md#red-compartida). That way, every request of the page, including those for resources on other subdomains, goes through [Caddy](../glossary.md#caddy) just as in the user's browser.

**[Vite](../glossary.md#vite).** If the project has `dockyard.vite` services, `public/hot` points the resources to a published port (`localhost:5173`, or `https://shop.localhost:5173` with HTTPS). `ComposeOverride::viteForwards()` adds a forward for each port they publish (`5173:shop-vite:5173`), towards their alias on the shared network (see [compose.md](compose.md#the-dockyard-override)). Without it, the thumbnail would come out without styles.

### The browser

- A 1280×800 window at scale 1, light color scheme.
- It accepts any certificate: trust in the CA is not the capture's business.
- It waits for the `load` event (up to 20 seconds) and then for the network to go quiet (up to 5 more).
- JPEG with quality 80.

### The container

The router's `snapshot` service ([profile](../glossary.md#perfil-de-compose) `tools`, see [router.md](router.md#the-stack)):

- **Pinned, small image:** Node on Debian (`node` in `config('dockyard.images')`) and `playwright-core`, installed with `npm ci --ignore-scripts` from [resources/router/snapshot/package-lock.json](../../../resources/router/snapshot/package-lock.json): the lockfile's checksums are verified and no install script runs. It takes 960 MB; the [Playwright](../glossary.md#playwright) image used before, with three browsers, 3.65 GB.
- **Playwright installs the browser** (`playwright-core install --with-deps --only-shell chromium`): only the windowless Chromium of its version, with the libraries and fonts that version needs, the emoji and the Chinese, Japanese and Korean ones included. So the version is pinned in one place, the `package.json`, and raising it needs no review of a package list. Xvfb is taken out of that list: it only serves browsers with a window and takes 280 MB with Mesa. The browser comes from `cdn.playwright.dev` over HTTPS, without a checksum in the lockfile, and the libraries from Debian's repositories.
- **It is not Alpine:** Playwright publishes no Chromium for Alpine, and with the distribution's the image was bigger and had none of those fonts.
- **The script is copied into the image** with `0644` permissions, instead of being mounted: Dockyard's files are `0600` and the container's user could not read one mounted there where the Docker engine shares folders with their owner and permissions (Colima's `virtiofs`).
- **No privileges:** it runs as `pwuser`, without capabilities, with `no-new-privileges` and with a read-only file system except `/tmp` (in memory, where Chromium keeps its profile). A kernel setting of the container lets it listen on 80 and 443 without being root.
- **It mounts nothing writable**: that is why the image comes out through standard output and Dockyard saves it.

## Showing the thumbnail

The `thumbnails.show` route (`/thumbnails/<slug>`, [`ThumbnailController`](../../../app/Http/Controllers/ThumbnailController.php)) serves the JPEG with a long cache. The views add the file's date to the address, so a new capture changes the address and the old one is not shown. The project list and its detail view show it.

The thumbnail is deleted when the project is removed and when it is renamed.
