# Customization

How to adjust what Dockyard does with a [project](../glossary.md#proyecto) beyond the app's buttons: the labels in your compose file, your own Compose override, your Caddy directives and the compose file Dockyard generates. It is for anyone who needs something the interface doesn't cover, or wants the configuration written down for the whole team.

| You want to change | Where |
|---|---|
| Which service gets the domain, subdomains, Vite servers, shared with the team | [`dockyard.*` labels](#dockyard-labels), in your compose file |
| Extra services or changing the template's, shared with the team | [Project override](#project-override), `compose.dockyard.yml` in your folder |
| Variables, volumes or extra services, only on your Mac | [Custom override](#custom-override), `~/.dockyard/custom/<slug>.yml` |
| Headers, compression, authentication, routes of the site | [Caddy directives](#caddy-directives), `~/.dockyard/custom/<slug>.caddy` |
| An address of your own, a password or other options of the tunnel when sharing the project | [Tunnel settings](#tunnel-settings), `~/.dockyard/custom/<slug>.ngrok.yml` or `<slug>.cloudflared.yml` |
| The compose file of a project that didn't have one | [The generated compose file](#the-generated-compose-file), in the Compose tab |
| The image or the configuration of the add-ons, the router or the thumbnails, in all of Dockyard | [The container definitions](#the-container-definitions), in `~/.dockyard/stubs` |

The most common things (web service, subdomains, ports) are done without touching files, from the Services tab: see [Projects](projects.md).

## `dockyard.*` labels

The [`dockyard.*` labels](../glossary.md#etiquetas-dockyard) are Compose labels (`labels:`) that tell Dockyard how to route a [service](../glossary.md#servicio). They aren't required: without them Dockyard guesses, and everything can be chosen in the app. They are for writing the configuration down in the compose file, so anyone who clones the project has it.

| Label | What it does |
|---|---|
| `dockyard.service: "true"` | This is the web service: it gets `<project>.localhost`. |
| `dockyard.port: "8000"` | The service's port inside the container, from 1 to 65535. |
| `dockyard.host: vite` | Gives it its own [subdomain](../glossary.md#subdominio-extra): `vite.<project>.localhost`. A single word of letters, digits and hyphens. |
| `dockyard.vite: "true"` | The service is a [Vite](../glossary.md#vite) development server: it gets the site's certificate and the [thumbnail](../glossary.md#miniatura) reaches it, so it comes out with its styles. |

```yaml
services:
  app:
    labels:
      dockyard.service: "true"   # gets the domain
      dockyard.port: "8080"      # container port
  vite:
    labels:
      dockyard.host: vite        # vite.<project>.localhost
      dockyard.vite: "true"      # Vite server
```

**Who wins.** What you choose in the app (or with `dockyard service set`) wins over the labels, and the labels over what Dockyard detects. In the Services tab, the “Source” column says which one rules each service: “Yours”, “Label” or “Detected”. The labels of a service you configured in the app are ignored until you click “Back to the compose file”.

**When they are read.** `dockyard.service` and `dockyard.port` decide the web service when the project is registered; in one already registered, change it in the Services tab. Subdomains and Vite servers are read again every time the project starts.

**If something is wrong**, the Compose tab says so:

- A `dockyard.port` outside 1–65535 is an error: the project can't be registered or started.
- A service name with characters other than letters, digits, dots, underscores or hyphens, or that starts with `-`, is an error: the project can't be registered or started.
- A `dockyard.host` that is invalid, repeated or on a service without a port is a recommendation: that subdomain isn't routed. If two services ask for the same one, only the first is routed.
- If Dockyard doesn't know the web service's port, it recommends setting `dockyard.port` or choosing it in the app.

How it works inside: [architecture/compose.md](../architecture/compose.md).

## Project override

The [project override](../glossary.md#override-del-proyecto) is a `compose.dockyard.yml` in the project folder that Dockyard merges on top of its compose file: the generated one or yours. It is for adding a service that doesn't exist as an [add-on](../glossary.md#complemento) (Meilisearch, Soketi…) or changing one of the template's without writing the whole compose file. It goes in your repository, so the whole team has it.

```yaml
services:
  # A new service, on the project network and the shared one.
  meilisearch:
    image: getmeili/meilisearch:v1.12
    volumes:
      - meili:/meili_data
    networks:
      - default    # sees app, queue…
      - dockyard   # sees the add-ons
    labels:
      dockyard.host: search   # search.<project>.localhost
  # Changes a service of the template.
  app:
    environment:
      SCOUT_DRIVER: meilisearch
      MEILISEARCH_HOST: http://meilisearch:7700
  # Removes one.
  scheduler: !reset null

volumes:
  meili:
```

What you should know:

- **It works with any compose file.** If the folder has no compose file, it is applied on top of the one Dockyard generates; if it has one, on top of it. A Laravel, WordPress or Vite folder with only this file is added with a generated compose file.
- **It is merged like any Compose file:** maps are joined key by key, lists are added together and single values are replaced. `!override` replaces a list or a map, and `!reset` removes it: `scheduler: !reset null` removes the service, and `build: !reset null` with an `image:` changes the image the template built.
- **The network.** A new service already sees the project's services by their name (`app`, `queue`…). To reach the add-ons, join it to `dockyard` and `default`, as in the example: without `default` it stops seeing the project's services. Generated compose files already declare the `dockyard` network; with your own compose file, declare it there with `name: dockyard` and `external: true`.
- **Dockyard reads it.** Its services show up in the Services tab, can get a subdomain with `dockyard.host` and get the [router](../glossary.md#router)'s ports freed, like those of the compose file (except those with the `tools` profile, which are [tools](#project-tools)).
- **Restart the project** to apply it. If the YAML isn't valid, the project isn't registered or started, and the error names the file.
- **With a generated compose file, its volumes belong to Dockyard:** they are deleted when the project is removed, like those of the generated compose file.
- Relative paths start from the project folder.
- The names `compose.dockyard.yaml`, `docker-compose.dockyard.yml` and `docker-compose.dockyard.yaml` work too; the first that exists is used.

### Project tools

A service with the `tools` profile is a [utility tool](../glossary.md#herramienta-de-utilidad) of the project: `dockyard up` doesn't start it, and `dockyard tool <service>` runs it in a container that is removed when it ends.

```yaml
services:
  pint:
    image: serversideup/php:8.4.28-cli
    profiles: ["tools"]
    volumes:
      - ./:/app
    working_dir: /app
    entrypoint: ["vendor/bin/pint"]
```

```bash
dockyard tool pint --test    # vendor/bin/pint --test
dockyard tool                # the project's and the catalog's
```

- **The name is the service's.** If it matches a catalog tool (`composer`, `node`, `npm`, `npx`), the project's wins.
- **The `tools` profile is Dockyard's.** Every service with that profile is treated as a tool: don't use it for anything else. And don't turn it on by default (`COMPOSE_PROFILES=tools` in the project's `.env`): `dockyard up` would then start the tools as services.
- **Where.** In the project's compose file, in `compose.dockyard.yml` to share it with the team, or in your [custom override](#custom-override) if it is only yours.
- **You define it:** the image (with an exact version), the mounts and the working folder. Unlike the catalog's, Dockyard doesn't detect versions or mount the folder for you.
- **The user.** It runs as your user, unless the service has `user:`.
- **The network.** It sees the project's services by name; for the add-ons, join it to `dockyard` and `default`, like any service.
- **It doesn't show in the Services tab** or get a domain: it doesn't start with the project.
- If the compose file isn't valid, `dockyard tool` warns and offers only the catalog.

How it works inside: [architecture/compose.md](../architecture/compose.md#project-override) and [architecture/cli.md](../architecture/cli.md#tools).

## Custom override

The [custom override](../glossary.md#override-personalizado) is a Compose file of yours that Dockyard applies on top of everything else. It is for what you don't want to put in the project's compose file: a variable just for your Mac, an extra volume, one more service.

It lives in `~/.dockyard/custom/<slug>.yml`. To create it, in the Compose tab, “Custom override” card, click “Open in the editor”: Dockyard creates it the first time with a commented template and opens it in your editor. After that it never writes it again.

![Compose tab of shop: the validation, the override Dockyard generates and the custom override.](../images/project-compose.png)

1. **Where the compose file comes from.** Here, `~/Code/shop/compose.yaml`.
2. **“Custom override”.** Its status (“Active”) and “Open in the editor”.
3. **The validation.** “Compose file”, “Shared network dockyard” and “Custom override”, each with its status.

```yaml
services:
  app:
    environment:
      MAIL_HOST: mailpit
    volumes:
      - ./storage/custom:/var/www/custom
```

Compose merges the files in this order, and the last one wins:

1. The project's compose file, with its own overrides (or the generated compose file).
2. The project override, if the folder has one.
3. Dockyard's [override](../glossary.md#override).
4. Your custom override.

What you should know:

- **Restart the project** to apply it.
- **It only counts if it has content.** While it only has comments, like the template, it is ignored. The card says so with its badge: “Not created”, “No changes”, “Active” or “YAML error”.
- **If the YAML isn't valid, the project doesn't start**, and the validation in the Compose tab shows the error. Stopping the project still works, even if it is broken.
- Relative paths start from the project folder.
- You can use `!override` to replace a list or a map instead of adding to it, and `!reset` to remove it.
- Don't publish the [router](../glossary.md#router)'s ports (80 and 443, or the ones you set in Settings).
- Dockyard doesn't read it: the web service, the ports and what the tabs show come from the project's compose file, not from here. If you need it to read it, use the [project override](#project-override).
- It follows the project if you change its domain, and is deleted when you remove the project.

## Caddy directives

The [custom directives](../glossary.md#directivas-personalizadas) change how [Caddy](../glossary.md#caddy), the router's server, serves the project's site: headers, compression, limits, authentication, routes to another container.

They live in `~/.dockyard/custom/<slug>.caddy`. To create them, in the Caddy tab, “Custom configuration” card, click “Open in the editor”: Dockyard creates the file the first time with a commented template and examples. After that it never writes it again.

```caddyfile
header X-Frame-Options DENY
encode zstd gzip
request_body {
	max_size 100MB
}
basic_auth {
	admin <hash from: docker exec dockyard-caddy caddy hash-password>
}
```

They are added to each block of the site (the project's domain and its subdomains), before Caddy passes the request to the container.

**Applying them.** Saving the file doesn't change anything yet: the card switches to “Unapplied changes”. Click “Apply” in the Caddy tab, or run `dockyard apply` in the project folder. Dockyard validates them with Caddy before loading them:

- If Caddy accepts them, it loads them and the card switches to “Applied”.
- If it rejects them, the Activity tab shows the error and the last version that worked stays active. The site doesn't go down.

![Caddy tab of shop: the site Dockyard generates and some directives of your own waiting to be applied.](../images/project-routing.png)

1. **The site Dockyard generates.** In “Caddy configuration”; the `reverse_proxy` line takes the requests to the container.
2. **Your directives.** The content of “Custom configuration”.
3. **“Apply”.** It can be clicked while the card says “Unapplied changes”.

What you should know:

- Validating needs Docker. “Apply” can only be clicked when there are unapplied changes and Docker answers.
- They aren't applied while the project's compose file can't be read.
- Comments and blank lines don't count as changes. A file with only comments adds nothing (“No directives”).
- They follow the project if you change its domain, and are deleted when you remove the project.

To change the containers' configuration instead of the site's, use the [custom override](#custom-override).

How it works inside: [architecture/router.md](../architecture/router.md).

## The generated compose file

If you add a Laravel, WordPress or Vite folder without a compose file, Dockyard generates one: the [generated compose file](../glossary.md#compose-generado). It lives in `~/.dockyard/composes/<slug>.yml` and runs with the project folder as its directory, so relative paths point to your project. Your folder isn't touched.

| Project | What it brings up |
|---|---|
| Laravel | PHP with nginx (`serversideup/php`, on Alpine), with `public/` as the root and the `intl`, `gd` and `imagick` extensions. Also a `queue` service, which runs the queued jobs (Horizon if the project uses it), and a `scheduler` service, which runs the scheduled tasks. If it has `vite.config.*`, also a `vite` service with Node. |
| WordPress | The official WordPress image with Apache. Its variables point to a `mysql` [add-on](../glossary.md#complemento) with example credentials: create a MySQL or MariaDB add-on and copy its credentials there (see [Add-ons](add-ons.md#connect-a-project)). |
| Vite | Node with the project's package manager (npm, pnpm or yarn), which installs the dependencies and runs `dev`. |

- **Images for the project's version.** The PHP or Node image is the one for the series the project asks for (`require.php` in `composer.json`, or the one the packages of `composer.lock` need when it is newer; `.nvmrc`, `.node-version` or `engines.node`), if it is one that still gets fixes. If it doesn't ask for one, or asks for an older one, it gets the default; change it by hand if needed. In a Laravel project with Vite, a `vite` service that doesn't ask for a Node version gets the one for its version of Laravel: Node 24 for Laravel 13 and Node 22 for earlier ones.
- **`node_modules` lives in a volume**, not in your folder: Linux binaries don't work on macOS. It survives stopping the project, so not everything is reinstalled on every start.
- **Node runs as your user**, not as `root`, so `dockyard npm` and `dockyard composer` can write while the project runs. Dockyard does it from its override as long as you don't change the service's `command`. If you change it, it runs as `root`: add `user: "<uid>:<gid>"` to it with what `id -u` and `id -g` give on your Mac, unless your command needs `root`.
- **Hot reload with Colima.** Colima doesn't tell the containers what you edit on the Mac, so Dockyard makes Vite look at the files every 300 ms (`CHOKIDAR_USEPOLLING` and `CHOKIDAR_INTERVAL`), which takes CPU: half a core in a new Laravel project, almost all of it for `vendor/`. Add `'**/vendor/**'` to `server.watch.ignored` in your `vite.config` and it goes down to 1%. It doesn't when your `vite.config` already says `usePolling`, when you set one of those variables in the generated compose file or when your Colima has `mountInotify: true`. For another interval, set both variables in the service.
- **Vite in Laravel** publishes its port only on the Mac, on the first free one from 15173, so that several projects with Vite can live together. With HTTPS, it serves at `https://<project>.localhost:<port>` with the site's certificate.
- **More PHP extensions:** add them to the `RUN install-php-extensions` line of the compose file and rebuild with `dockyard compose up -d --build`. Programs are installed with `apk add --no-cache`, on the `bash` line.
- **If you need Debian** (a program that isn't in Alpine, or a binary made for glibc), take out `-alpine` from the `FROM` line and the `apk` line, and rebuild. It takes more than twice the disk. The compose files Dockyard generated before stay on Debian: to make them smaller, do the opposite change.
- **The labels are already set:** the web service with `dockyard.service` and `dockyard.port`, and the Vite one with `dockyard.vite`.

**Editing it.** In the Compose tab, “Generated compose file” card, edit the text and click “Save compose file” (“Discard changes” leaves it as it was). Dockyard checks that it is valid YAML, registers the project again with the service and port its labels mark, and asks you to restart it to apply it. Only generated compose files are edited from the app; a folder's is edited in the folder.

**Its data belongs to Dockyard.** When you remove a project with a generated compose file, its volumes are deleted too (see [Remove a project](projects.md#remove-a-project)). Adding the folder again keeps the generated compose file, with whatever you changed in it.

## Tunnel settings

What a project needs from ngrok or Cloudflare Tunnel when you [share it on the internet](projects.md#share-on-the-internet), without changing it for the others. It is optional: without these files, sharing works the same.

Each tunnel has its own per project: `~/.dockyard/custom/<slug>.ngrok.yml` and `~/.dockyard/custom/<slug>.cloudflared.yml`. To create it, in the “Share…” dialog, with the tunnel chosen, click “Open in the editor”: Dockyard creates it the first time with a commented template. After that it never writes it again. You can also create it yourself.

The ngrok one uses the format of its [configuration file](https://ngrok.com/docs/agent/config/v3). For example, an address of your account and a password to enter:

```yaml
endpoints:
  - url: https://example.ngrok.app
    traffic_policy:
      on_http_request:
        - actions:
            - type: basic-auth
              config:
                credentials:
                  - "user:password"
```

Which options you can use depends on your ngrok plan. With `agent.authtoken`, the project uses another account.

The Cloudflare one takes the options of `cloudflared tunnel` without the dashes, such as `protocol: http2` for a network that blocks QUIC.

- **They apply when sharing.** If the project is already shared, stop sharing it and share it again.
- **What Dockyard decides can't be changed:** the endpoint's name, where it leads and ngrok's log; and in Cloudflare, `url` and `loglevel`. If the file tries to or isn't valid, Dockyard says so and shares nothing.
- **A single endpoint per project.** All its services go out through that address.
- **Cloudflare, without a domain of your own.** Dockyard only opens quick tunnels, without an account: `tunnel`, `hostname` and `ingress` are not allowed. For an address of your own, use ngrok.

## The container definitions

You don't need to touch them to use Dockyard. They are the [stubs](../glossary.md#stub) it creates its containers from, in `~/.dockyard/stubs`, in case you want to change what an image has or how a service runs:

| Files | What they define | Your change applies |
|---|---|---|
| `addons/<type>.stub` | The compose file of the [add-ons](add-ons.md) of that type | When you restart the add-on |
| `router/compose.stub` | The router's compose file | With `dockyard router up`, or when you open Dockyard again |
| `router/snapshot.Dockerfile.stub` | The image that takes the thumbnails | On the next thumbnail, which builds the image first |
| `compose/*.stub` | The drafts for folders without a compose file | In the projects you register afterwards; [the ones you have](#the-generated-compose-file) don't change |

- **The placeholders.** Dockyard fills in what goes between braces, like `{{ password }}`. In the add-ons and the router's compose file they all have to stay, except the image ones (`{{ image }}`, `{{ caddy_image }}`): replace them with another image if you want. Don't put quotes around a placeholder that has none: its value already brings them if it needs them.
- **Updates.** A new version of Dockyard updates the ones you haven't touched and respects the ones you edited, which no longer get its changes: they also keep the image they had, even when the new one is smaller. `dockyard doctor` says which ones they are.
- **Going back to the original.** Delete the file: Dockyard uses its own and puts it back there.
- **If something is wrong** (a missing placeholder, YAML that isn't valid), what uses that file doesn't start and the error says which one it is. What was already running stays the same.

## What you don't edit by hand

Dockyard writes these files again every time it needs them, so any change by hand is lost:

| Files | What they are |
|---|---|
| `~/.dockyard/router/` | The router's configuration: its compose file, the `Caddyfile`, one site per project in `sites/`, the certificates in `certs/`, the error pages and the thumbnails. |
| `~/.dockyard/overrides/` | Dockyard's override for each project, which connects it to the [shared network](../glossary.md#red-compartida) and frees the router's ports. |

You can read them: the Compose tab shows the override (“Dockyard override”) and the Caddy tab, the site (“Caddy configuration”). To change something, use what is on this page: your files in `~/.dockyard/custom/`, the generated compose file and the stubs you edit are the only ones Dockyard never overwrites. What else is in the data folder is in [Data and backup](data-and-backup.md).
