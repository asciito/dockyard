# Projects

How to bring a [project](../glossary.md#proyecto) into Dockyard and leave it answering at `https://<project>.localhost`: adding it, choosing which [service](../glossary.md#servicio) gets the domain, giving others a subdomain, solving clashing ports, starting it and removing it. It is for people who use the app. None of this modifies the compose file in your folder.

## Add a project

A project is a folder. Dockyard registers it with a name, from which its domain comes, and serves it through the [router](../glossary.md#router). Registered projects are shown in **Projects**, each one on its card:

![Project list with three cards: blog stopped, landing and shop running.](../images/projects-list.png)

1. **Navigation.** “Projects”, “Add-ons” and “Settings”.
2. **“Add project”.** Opens the dialog to register a folder.
3. **The domain.** `shop.localhost`; the closed padlock means HTTPS.
4. **Card actions.** Restart and stop the project, or start it if it is stopped.
5. **Router state.** At the foot of the sidebar, with the button to stop or start it.

**From the app:** in **Projects**, click “Add project” and choose the folder with “Browse…” or type its full path. While you choose, the dialog shows what Dockyard found: the framework and its version, the compose file it will use, the domain and the service that will get it. The “Name” field is optional; by default, the folder's name. The dialog doesn't ask about HTTPS: it is turned on afterwards, in the project, and new projects get it according to “HTTPS by default” in [Settings](settings.md#preferences).

![Add project dialog with the chosen folder and what Dockyard detects in it.](../images/projects-add.png)

1. **“Project folder”.** The path, typed or chosen with “Browse…”.
2. **What was detected.** The framework and its version, the language and the compose file it will use.
3. **Web service.** The service and the port that get the domain (`→ web:80`).
4. **The domain.** Where the project will answer (`api.localhost`).
5. **“Add project”.** Registers the project.

When you click “Add project”, the project is registered in the background and appears in the list with a provisional card. If it fails, the card says so: “View log” shows the output and “Discard” removes it.

**From the terminal:** inside the folder, `dockyard link`.

```bash
cd ~/Code/shop
dockyard link                      # shop.localhost
dockyard link --name="My shop"   # my-shop.localhost
```

`dockyard check` runs the same checks without registering anything. And in a freshly cloned project that has a compose file, `dockyard up` asks whether to register it before starting it. The other options of `dockyard link` are in [the dockyard command](cli.md#subcommands).

### With its compose file or a generated one

- **If the folder has a compose file**, Dockyard uses it as it is. It also reads what Compose would load on its own: `compose.override.yml` and the `COMPOSE_FILE` variable from the `.env`. The first time it asks first (“Add … with its compose file?”) and doesn't modify it: it applies its [override](../glossary.md#override) on top, which connects it to Dockyard's [shared network](../glossary.md#red-compartida) and frees the router's ports.
- **If it has no compose file**, Dockyard generates one when it recognizes the project as Laravel, WordPress or Vite, with the image for the version it asks for (`composer.json`, `.nvmrc`…). It is a [generated compose file](../glossary.md#compose-generado): it lives in `~/.dockyard/composes`, not in your folder, and is edited in the Compose tab. What each one brings up is in [Customization](customization.md).
- **To add or change services without writing the whole compose file**, put a `compose.dockyard.yml` in the folder: it is the [project override](../glossary.md#override-del-proyecto), and Dockyard merges it on top of the compose file, the generated one or yours. A Laravel, WordPress or Vite folder with only that file is added with a generated compose file. See [Customization](customization.md#project-override).
- **Any other folder without a compose file is rejected.** The dialog shows “This folder needs a compose file” and doesn't let you click “Add project”; `dockyard link` fails with the same reason. Add a compose file to the folder and choose it again.

Dockyard recognizes the [stack](../glossary.md#stack) by its files, without running anything, and tries it in this order:

| Stack | Recognized by |
|---|---|
| Laravel | `laravel/framework` in `composer.json` (Statamic counts too) |
| WordPress | `johnpbloch/wordpress` or `roots/wordpress` in `composer.json`, or `wp-config.php`, `wp-config-sample.php` or `wp-content/` |
| Vite | `vite` in the dependencies of `package.json`, with Vue, React, Svelte or nothing |

The first one wins: a Laravel project that uses Vite comes out as Laravel. The project view says which files gave it away, in “Detected by”.

How it works inside: [architecture/projects.md](../architecture/projects.md) and [architecture/compose.md](../architecture/compose.md).

## Import a folder

To register at once several projects that live together (`~/Code`), click “Import folder” in **Projects** and choose the folder. Dockyard looks at its subfolders, one level only, and lists the ones that have a compose file of their own, all checked. Uncheck the ones you don't want and click “Import” (the button says how many). Choosing them is the confirmation of their compose file: it doesn't ask one by one.

A subfolder comes out unchecked, with the reason, if it is already registered (“Already registered”), if its name is used by another folder, an add-on or Dockyard (“Name in use”) or if its compose file is not valid (“Compose file not valid”). Folders without a compose file don't appear: add them one by one with “Add project”, which generates one for them.

In the terminal:

```bash
dockyard link --all ~/Code
```

It asks which ones to register, with all of them checked, and goes on with the rest if one fails.

## Name and domain

The project's name gives its [slug](../glossary.md#slug), and the slug is its domain: “My Shop_v2” answers at `my-shop-v2.localhost`. What you type in the interface is the [display name](../glossary.md#nombre-visible); the slug comes from it.

**Reserved names.** No project can be called `dockyard` or `localhost`, or start with `dockyard-`: they belong to the router and the [add-ons](../glossary.md#complemento). Nor can it be called like an add-on that already exists, because they share names on the network. The dialog says so in the “Name” field (“Dockyard uses that name. Choose another name.” or “An add-on uses that name. Choose another name.”) and doesn't let you add it.

**A name that already belongs to another folder.** The dialog warns and offers “Overwrite”; in the terminal, `--force`. Overwriting removes the previous project as if you removed it yourself (see [Remove a project](#remove-a-project)): its containers stop and, if its compose file was generated, its volumes are deleted. The new one inherits nothing from it.

**Adding the same folder again** updates its registration and keeps its domain, its web service, its port and its HTTPS. A name that would change the domain is rejected: that is what “Change domain” is for.

### Change the display name

In the Overview tab, “Routing” card, change “Display name” and click “Save”. The domain doesn't change. In the terminal, `dockyard update --name="New shop"`.

### Change the domain

In the Overview tab, “Domain” card, click “Change domain…” and type the new name; the dialog shows which domain it will end up at. In the terminal, `dockyard rename "New shop"` inside the folder.

- The previous domain stops answering.
- If the project is running, it stops and doesn't start again on its own: start it and it will answer at the new domain.
- With HTTPS, the certificate for the new domain is issued on start.
- The folder, its compose file and its volumes are not touched: the project keeps its data. Your customizations (the [custom override](../glossary.md#override-personalizado) and the [custom directives](../glossary.md#directivas-personalizadas)) move to the new name. The thumbnail is deleted and captured again when the site answers.

## The project view

Click a project in the list to open its view. The header shows its state, whether the site answers while it is running (“Site reachable”, “The app answers 500”, “Not responding”; Dockyard checks it in the background, and the tooltip says since when), its address and the buttons to start it (or restart it), stop it and open it in the browser (“Open”). If Docker isn't responding, the start and stop buttons disappear (“Open” stays) and, below the header, the “Docker is not responding” notice says how to fix it; if Dockyard uses its own machine, it says “The Dockyard machine is not responding” and offers “Start” (see [Docker is not responding](troubleshooting.md#docker-is-not-responding)). Below, six tabs:

| Tab | What it has |
|---|---|
| **Overview** | The containers, their state and the buttons to start, restart or stop each service; “Routing”, with the display name, the web service and the container port; “Preview”, with the thumbnail; [“Share on the internet”](#share-on-the-internet); HTTPS and its certificate; “Start when Dockyard opens”; “Project”, with the compose file, which files gave it away and when it was added, and buttons to open the folder in Finder, in the editor or in the terminal; “Domain” and “Remove project”. |
| **Services** | Each service of the compose file, with its address, its port and who decided each thing (“Source”), and “Configure” to change it. If there are port clashes, the “Host ports” card. |
| **Compose** | The validation of the compose file, Dockyard's override, your custom override and, if it is generated, the compose file to edit it. |
| **Logs** | The last 300 lines of the containers, live while the tab is open. |
| **Activity** | The output of the project's last [operation](../glossary.md#operacion) (start, stop, issue certificates…) and “Cancel operation” while it runs. |
| **Caddy** | The site configuration Dockyard generates for [Caddy](../glossary.md#caddy), the router's server, and your directives, with “Apply”. |

A dot next to Services or Compose warns that something needs attention.

![Overview tab of the shop project, with its domain, the buttons to restart or stop it and the HTTPS and Start when Dockyard opens cards.](../images/project-overview.png)

1. **Tabs.** “Overview”, “Services”, “Compose”, “Logs”, “Activity” and “Caddy”.
2. **The domain.** The padlock means HTTPS; clicking it opens the site.
3. **“Restart” and “Stop”.** A stopped project shows “Start”.
4. **“HTTPS”.** The switch, “Issuer”, “Expires”, the certificate's domains and “Regenerate certificate” (see [HTTPS on each project](https-and-domains.md#https-on-each-project)).
5. **“Start when Dockyard opens”.** See [Start when Dockyard opens](#start-when-dockyard-opens).

Further down, the “Project” card says where the project comes from and opens its folder:

![Project card of shop: the compose file, how it was detected and the buttons to open the folder.](../images/project-overview-folder.png)

1. **“Compose”, “Detected by” and “Added”.** The compose file it uses, which files gave its stack away and when it was added.
2. **“Finder”, “Editor” and “Terminal”.** Open the project's folder in those apps (see [Applications](settings.md#apps)).

HTTPS and the certificate are explained in [HTTPS and domains](https-and-domains.md); the custom override and the directives, in [Customization](customization.md).

## Start and stop

- **Start** (“Start”, or `dockyard up`) brings up the router if it isn't running, issues the certificate if the project has HTTPS and lacks one, and creates the containers.
- **Stop** (“Stop”, or `dockyard down`) stops the containers and deletes them. Named volumes stay, so the database is still there when you start again.
- **Restart** (“Restart”, or `dockyard restart`) does both.

All of this runs in the background: the card and the header say “Starting…” or “Stopping…” and the Activity tab shows the output. In the list you can check several projects and use “Start”, “Restart” or “Stop” for all of them at once.

### Stop a single service

In the Overview tab, each row of the “Containers” table has the buttons of its service: restart and stop if it is running, start if it is stopped. While an operation of the project runs you cannot click them, and the icon of the one you clicked spins until it ends. If Docker does not respond, they are not shown. A project you stopped as a whole has no containers and no rows: start it with “Start”, in the header.

In the terminal, inside the folder:

```bash
dockyard service stop queue      # stops only queue
dockyard service start queue     # starts it, with the services it depends on
dockyard service restart queue   # creates its container again
```

The project stays “Running”, with a note next to it: “1 stopped by you”; in the containers table, the service says “Stopped by you”. What depends on it keeps running, and if it is the web service, the domain stops answering and the header doesn't count it as a failure. Dockyard remembers it: when you open the app again or the machine is recovered, it stays stopped. Starting or restarting the whole project starts it again.

A service that stops some other way, with `docker stop` or because it failed, leaves the project “Partially running”.

If a container fails and Docker starts it again every time, the project is also “Partially running”, with the note “1 keeps restarting”, and in the table the service says “Keeps restarting”. Its logs say why it fails. You can stop it from its row while you fix it.

### Start when Dockyard opens

The “[Start when Dockyard opens](../glossary.md#iniciar-al-abrir)” switch, in the Overview tab, starts the project every time you open the app, after the router and the marked add-ons. In the terminal, `dockyard autostart` turns it on and `dockyard autostart --off` turns it off. What happens when the app opens is in [Everyday use](everyday-use.md#when-dockyard-opens).

## Which service gets the domain

Dockyard chooses the web service on its own: the one named like a web server (`web`, `app`, `nginx`…) or the first one that declares a port. See which one it chose in the **Services** tab: the “Address” column says where each one answers and “Source”, who decided it (“Yours”, “Label” or “Detected”).

![Services tab of shop, with the web service, a Vite server on its own subdomain and the database.](../images/project-services.png)

1. **The web service.** `web` gets `shop.localhost` on port 80; Dockyard chose it (“Detected”).
2. **An extra subdomain.** `vite.shop.localhost`; its “Source” is “Label” because it comes from the [`dockyard.*` labels](customization.md#dockyard-labels).
3. **“Port”.** The container's port the router reaches, not a port published on the Mac.
4. **The “Vite” badge.** The service is a Vite server.

To change it:

1. In **Services**, click “Configure” on the service you want.
2. Check “Web service” and review the port: it is the container's, not the host's.
3. Click “Save”. Dockyard publishes the project again in the background; if it is running, restart it so the change reaches its containers.

There is only one web service: choosing another takes the domain away from the previous one. In the terminal, inside the folder: `dockyard service set app --web --port=8080`. `dockyard service` lists how each service is set up.

## Give another service a subdomain

An admin panel, a [Vite](../glossary.md#vite) server or a mail tool can have their own address, an [extra subdomain](../glossary.md#subdominio-extra): `admin.<project>.localhost`.

1. In **Services**, “Configure” on that service.
2. Type the subdomain (`admin`) and, if needed, the container's port. It must be a single word of letters, digits and hyphens that no other service uses.
3. If it is a Vite server, check “Vite server”: it gets the site's certificate to serve over HTTPS and the thumbnail comes out with its styles.

In the terminal: `dockyard service set panel --host=admin`.

Any other subdomain of the project (`lo-que-sea.<project>.localhost`) leads to the web service.

A service with `network_mode` can't get a domain or a subdomain: it doesn't join Dockyard's network, so the router can't reach it. The dialog says so when you configure it.

## Undo a choice

What you choose in the app wins over everything else. “Back to the compose file”, in the service's dialog, forgets it and lets the compose file decide again. In the terminal, `dockyard service reset <service>`.

If a service you configured disappears from the compose file, Dockyard keeps what you chose in case it comes back and marks it with “No longer in the compose file”; “Forget” deletes it.

To write these choices down in the compose file, so the whole team has them when cloning, there are the [`dockyard.*` labels](customization.md#dockyard-labels).

## Share on the internet

Gives the project a public address where all of it works: the site, its Vite styles and scripts with hot reload, and the services with a subdomain, all at the same address. Databases, Redis or queues are not shared, and don't need to be: the services reach them inside Docker.

![Dialog that shares the shop project: the services to share and who opens the tunnel.](../images/project-share.png)

1. **“Services to share”.** The web service always; the others, the ones you tick. One address has room for a single Vite server.
2. **“Tunnel”.** Who gives the public address (see the table). It only shows with both installed; with one, that one is used.
3. **“Open in the editor”.** This project's [tunnel settings](customization.md#tunnel-settings), if you need any.

With the project running, click “Share…” in the “Share on the internet” card of the **Overview** tab. Once the tunnel is open, the card shows the address to copy or open, and “Stop sharing”.

In the terminal, from the project's folder:

```bash
dockyard share                 # asks which services and which tunnel
dockyard share --service=web --service=vite --provider=ngrok
dockyard share status          # the address
dockyard share stop
dockyard share login           # saves the ngrok authtoken
```

| | Cloudflare Tunnel | ngrok |
|---|---|---|
| Account | Not needed | Yes; it asks for its authtoken the first time |
| Address | A new one each time | A new one each time, or the fixed one of your account that you set in the [tunnel settings](customization.md#tunnel-settings) |
| Limits of the free plan | 200 requests at once, no Server-Sent Events | 1 GB and 20,000 requests a month, and a warning page on the first visit |

Which tunnels are on your Mac is decided in the [Share](first-run.md#share) step of the assistant, which installs them with Homebrew. Without any, the card offers “Choose a tunnel…”, which opens it. If you already use ngrok on this Mac, it takes the authtoken from ngrok's configuration, without changing it.

**Anyone with the address can enter**, and the project runs in development mode: it shows its errors in detail. Stop sharing it when you finish. It also stops being shared when you stop it, remove it, change its domain or its HTTPS, and with the teardown; restarting it keeps it shared. If you change its services or ports, share it again.

What doesn't reach the public address:

- A subdomain the app uses and no service has in Dockyard, such as `app.shop.localhost` in an app with several domains of its own.
- The files the app links in an add-on's console or S3.
- A service the page calls by its host port (`localhost:8080`): [give it a subdomain](#give-another-service-a-subdomain).

## Two projects with the same port

Two projects that publish the same host port (for example, MySQL on 3306) can't run at the same time. Dockyard detects it among the registered projects and the add-ons:

1. In **Services**, the “Host ports” card appears with each clash and who else publishes the port.
2. “Use 3307” publishes the service on the first free port; “Stop publishing” removes it, if you don't need to reach it from the host. The project's other containers keep reaching it by its name.
3. The change is applied when the project starts. Your compose file doesn't change: Dockyard's override applies it. “Undo” goes back to the compose file's port.

In the terminal: `dockyard service set db --publish=3306:3307` or `--unpublish=3306`. A port the compose file publishes inside a range (`8000-8005:8000-8005`) or one of the router's can't be moved, nor moved onto a port of the router or one the project already publishes. If you try to start a project while another running one publishes the same port, the start fails and tells you the command that solves it.

Remember to change the port also wherever you use it from the host: the database client or the `.env` of an app that runs outside Docker.

## Thumbnails

Each project's card in the list and the “Preview” of the Overview tab show a [thumbnail](../glossary.md#miniatura) of the site: a screenshot of how it looks in the browser. While there is none, the card shows the framework's initials.

- Only a site that answers is captured: with the containers running and the app answering, even if with an error of its own.
- It renews itself while the site answers. How often is set by the “Site thumbnails” setting; with 0 there are no automatic captures (see [Settings](settings.md)).
- “Capture now”, the camera button in “Preview”, captures on the spot. In the terminal, `dockyard snapshot` (or `dockyard thumb`).
- If a capture fails, the reason appears under the preview and the previous one is kept.
- The capture is made with a browser inside a container: the first time Docker has to prepare its image and it takes longer.

How it works inside: [architecture/thumbnails.md](../architecture/thumbnails.md).

## Remove a project

In the Overview tab, “Remove project” card, click “Remove from Dockyard” and confirm. In the terminal, `dockyard unlink` (or `dockyard forget`) inside the folder.

**What is deleted:** the project's registration, its site in the router, its override, its certificate, its thumbnail, your customizations (the custom override and the Caddy directives) and the history of its operations. Nothing of it is left in Dockyard: a new project with the same name starts clean.

**What is not touched:** your folder, with its code and its compose file.

**The containers and the data** depend on who wrote the compose file:

| The project uses | When removing it |
|---|---|
| Its own compose file | The containers stop. Its volumes and its images are yours and stay: if you add the folder again, the project keeps its data. |
| A generated compose file | The containers stop and its volumes, the images it built and the generated compose file are deleted. In the terminal it asks first (`--force` skips it). |

The “Leave the containers running” checkbox (in the terminal, `--keep-running`) removes the project without stopping anything. If its compose file was generated, its volumes stay in Docker as [leftover volumes](../glossary.md#volumen-sin-dueno): Settings and `dockyard volumes` list them so you can delete them (see [Leftover volumes](data-and-backup.md#leftover-volumes)).

If Docker can't stop the containers, removing the project fails with its error and the project stays registered, with everything of its own. With Docker off there is nothing to stop and the project is removed all the same.

## Limits

- **Only `.localhost`.** Each project answers at `<name>.localhost` and at its services' subdomains. There are no arbitrary domain aliases (`shop.test`, a second domain for the same project) and `.localhost` can't be changed (see [HTTPS and domains](https-and-domains.md)).
- **One web service per project.** The others are reached by subdomain.
- **Generated compose file only for Laravel, WordPress and Vite.** Any other project needs its own compose file.
- **Importing looks at a single level** of subfolders, and only the ones that have a compose file.
- **Port clashes are detected among projects and add-ons.** A port held by another program on the Mac is only seen on start, in Docker's error.
- **What you put in the custom override is not reflected in the app:** the web service, the ports and what the tabs show come from the project's compose file.

## If something doesn't answer

- **The domain opens the wrong page:** check in **Services** which service is the web one and its port.
- **“Approximate reading” in the Compose tab:** Compose couldn't read your compose file (usually a variable from the `.env` is missing) and Dockyard read it on its own. Fix the error it shows and it reads it again on its own; “Analyze again” forces it.
- The rest (Docker not answering, certificates, domains that don't open) is in [troubleshooting](troubleshooting.md).
