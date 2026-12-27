# Add-ons

Which [add-ons](../glossary.md#complemento) Dockyard offers (databases, cache, [S3](../glossary.md#s3) storage and a mail catcher), how you create them and how you connect your [projects](../glossary.md#proyecto) to them. It is for anyone who uses the app or the `dockyard` command.

Each add-on is a container of its own, with its credentials, its port and its data. They are all on the `dockyard` [shared network](../glossary.md#red-compartida), so any project reaches them by name. You can have several of the same type. The **Add-ons** page shows each one in its card:

![List of add-ons: cache (Redis, stopped), mail (Mailpit) and main-db (PostgreSQL) running.](../images/addons-list.png)

1. **“Add add-on”.** Opens the dialog to create one (see [Create an add-on](#create-an-add-on)).
2. **The status.** Here, “Running”.
3. **Restart and stop.** A stopped add-on shows the button to start it.
4. **“TablePlus”.** Opens the connection in your database client (see [Open in a database client](#open-in-a-database-client)).

## The catalog

| Type | What for | Versions (the first one is the default) | Ports | Credentials |
|---|---|---|---|---|
| MySQL (`mysql`) | Relational database | 8.4.13, 9.7.4, 8.0.46 | 3306 | Database, user, password and root password |
| MariaDB (`mariadb`) | MySQL-compatible database | 11.8.10, 10.11.20 | 3306 | Database, user, password and root password |
| PostgreSQL (`postgres`) | Advanced relational database | 17.12, 16.16, 15.20 | 5432 | Database, user and password |
| Redis (`redis`) | Cache, queues and sessions | 7.4.12, 8.12.0 | 6379 | Password |
| RustFS (S3) (`rustfs`) | S3-compatible storage | 1.0.7 | 9000 (S3 API) and 9001 (console) | Access key, secret key and bucket |
| Mailpit (`mailpit`) | Catches the emails your apps send | v1.34.1 | 1025 (SMTP) and 8025 (web) | None |

In parentheses is the type as you write it in the terminal. The ports are the container's; on your Mac, each add-on publishes its own (see [From your Mac](#from-your-mac)).

- **Redis** keeps its data on disk and asks for a password.
- **RustFS** creates the configured bucket when it starts.
- **Mailpit** has no password: anyone who reaches its web interface sees the emails (see [security](security.md#mailpit-has-no-authentication)).

How it works inside: [architecture/add-ons.md](../architecture/add-ons.md).

## Create an add-on

In the app, **Add-ons → Add add-on**. If you don't have any yet, the page shows the catalog: click a type to open the dialog with it already chosen.

![Add add-on dialog with the type, the name, the version and the port.](../images/addons-create.png)

1. **“Type”.** MySQL, MariaDB, PostgreSQL, Redis, RustFS (S3) or Mailpit.
2. **“Name”.** Optional; it is its host on the network.
3. **“Version”.** One from the type's list.
4. **“Port on your Mac”.** Where the programs on your Mac reach it. RustFS and Mailpit, which publish two ports, say which one it is: “Port on your Mac (S3 API)”, “Port on your Mac (SMTP)”.

| Field | What you enter |
|---|---|
| Type | One from the catalog. |
| Name (optional) | Its host on the network. Without a name it takes the type's (`mysql`) or, if that one is taken, `mysql-1`, `mysql-2`… |
| Version | One from the list. |
| Port on your Mac | The main port on `127.0.0.1`. It suggests the first free one starting from the container's (3306, 3307…). |
| Start when added | Checked by default: it starts the add-on as soon as it is created. |

The name follows the [slug](../glossary.md#slug) rule and can't match another add-on or a project: both are names on the same network. It can't be a reserved name either (see [projects](projects.md)). The port can't be one of the [router](../glossary.md#router)'s, nor another add-on's, nor one where something on your Mac is already listening.

Creating it is a background [operation](../glossary.md#operacion). While it runs, the page shows a placeholder card; if it fails, the card says why and offers “View log” and “Discard”.

Docker has to be running: Dockyard checks that the new add-on won't start on top of the data of one you deleted. Even if you reuse the name of a deleted add-on whose volume is still in Docker, the new one uses a volume of its own and starts empty.

In the terminal:

```bash
dockyard addon create mysql                          # default name, version and port
dockyard addon create postgres --name=pg --tag=16.16 --port=5433 --start
```

From the terminal it doesn't start unless you pass `--start`. `--tag` accepts any tag of the image, not just the ones in the list. `--port` sets only the main port; the RustFS console's and the Mailpit web's are chosen automatically.

## Credentials

When you create it, Dockyard fills in the credentials: `dockyard` as the database, user and bucket, and random passwords of 24 letters and digits. You change them in the add-on's **Settings** tab.

| Field | Accepts |
|---|---|
| Database | Letters, digits and `_`, up to 64 |
| User | Letters, digits, `.`, `-` and `_`, up to 64 |
| Bucket | 3 to 63 lowercase letters, digits, `.` or `-` |
| Passwords | Up to 128 characters, no spaces, quotes, `$` or backslashes |

RustFS also asks for at least 3 characters in the access key and 8 in the secret key.

**Changing the credentials of a database that has data doesn't change them inside.** MySQL, MariaDB and PostgreSQL create the user and the password only when they start with empty data. If it already has data, use “Reset data” (it deletes everything) or change them with SQL.

The credentials are stored in plain text on your Mac (see [security](security.md#add-on-credentials-are-visible)).

## Connect a project

Click the add-on's name or “Connection” on its card. The **Connection** tab has two views: “From containers” and “From your Mac”. Each one shows the host, the port, the credentials, the web console if there is one, and the connection URL, each value with its button to copy it. Passwords and the URL stay hidden until you click the eye. The MySQL and MariaDB root password doesn't show here, because it isn't for connecting an app: it is in [**Databases**](#the-administrator).

Below it is the `.env` block, ready to paste, with Laravel's variable names.

![Connection panel of main-db with the From containers and From your Mac tabs, the connection details and the .env block.](../images/addon-connection.png)

1. **“From containers” and “From your Mac”.** Switch between the two ways of connecting.
2. **The `.env` block.** With “Copy” to take it whole.
3. **The connection details.** “Host”, “Port”, “Database”, “User”, “Password” and “Connection URL”, each with its button to copy it.
4. **“TablePlus”.** In the panel header, opens the connection in your database client.

### From containers

The host is the add-on's name and the port is the container's. For example, a MySQL named `mysql`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=dockyard
DB_USERNAME=dockyard
DB_PASSWORD=the-add-on-password
```

Any container on the `dockyard` network gets there this way, whether or not it belongs to a registered project. For a registered project, Dockyard connects to that network the web service and the ones that have a subdomain or are a Vite server. Any other service that needs the add-on (a queue, a worker) has to join the network in the [custom override](../glossary.md#override-personalizado) (see [customization](customization.md#custom-override)).

For a project that isn't registered in Dockyard, the view gives you what you have to add to its compose file:

```yaml
services:
  app:
    networks: [default, dockyard]

networks:
  dockyard:
    external: true
```

### From your Mac

For a [database client](../glossary.md#cliente-de-base-de-datos), `artisan` outside Docker or any program on your Mac. The host is `127.0.0.1` and the port is the published one (the one you see on the card). Add-ons only listen on `127.0.0.1`: other computers on your network can't reach them.

### Variables in the block

| Type | Variables |
|---|---|
| MySQL, MariaDB, PostgreSQL | `DB_CONNECTION` (`mysql`, `mariadb` or `pgsql`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |
| Redis | `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD` |
| RustFS | `FILESYSTEM_DISK=s3`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION=us-east-1`, `AWS_BUCKET`, `AWS_ENDPOINT` and `AWS_USE_PATH_STYLE_ENDPOINT=true` |
| Mailpit | `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT` |

RustFS and Mailpit have no connection URL.

### From the terminal

```bash
dockyard addon show mysql          # credentials, console and connection from the containers and from the Mac
dockyard addon show mysql --json   # the same, as JSON
dockyard addon list                # all of them, with their version, their ports and their status
```

`addon show` gives the same as the Connection tab: both ways of connecting, each with its host, its port, its URL and its `.env` block. In a database it also gives how to get in as the administrator and into each of its [databases](#several-databases), with the user, the password and both URLs.

### The administrator

The administrator has every right on every database of the add-on. In MySQL and MariaDB it is `root`, with its own password. In PostgreSQL it is the add-on's user (`dockyard`), which the image creates as a superuser. Use it to manage the server, not to connect an app.

It is at the bottom of the **Databases** tab: in MySQL and MariaDB, with its password and its URL from your Mac, hidden until you click the eye, and a button that opens your [database client](#open-in-a-database-client) as `root`. The password is changed in **Settings**, with the limit of all the [credentials](#credentials). In the terminal it shows with `dockyard addon show`.

## Several databases

A MySQL, MariaDB or PostgreSQL add-on starts with one database. You can create more inside, one per project for example, without another container. They are in the add-on's **Databases** tab. Creating and deleting need it running; seeing the credentials doesn't.

![Databases of the mysql add-on: the initial one, blog and shop with their users, and the administrator root with its password hidden.](../images/addon-databases.png)

1. **“Create database”.** Asks for the name and the user. Left empty, the user is the add-on's; a new one gets a generated password.
2. **Each database.** With its user. “Initial” is the one the add-on comes with.
3. **Its actions.** The key shows its connection, with the same content as the **Connection** tab; the table opens it in your database client, and the trash can deletes it with its data, after asking.
4. **[The administrator](#the-administrator).** With the button that opens your client with its credentials.

In the terminal:

```bash
dockyard db create mysql shop               # the database shop, for the add-on's user
dockyard db create mysql blog --user=blog   # the database blog, for the user blog
dockyard db list mysql                      # the databases and their users; without a name, everyone's
dockyard db remove mysql blog               # deletes the database with its data; asks first
dockyard addon show mysql                   # the password and the URLs of each one
```

- **The user** gets every right on that database and on no other. If you don't give one (`--user` in the terminal) it is the add-on's, which keeps its password. If it is new, Dockyard creates it with a random password; with `--password` it asks you for one in the terminal, without showing it; in the app it is always generated. If Dockyard already created it for another database, it only adds the rights and keeps its password.
- **The names** follow the rules of the [credentials](#credentials), with the limit of each engine: 64 characters for a database and 32 for a user in MySQL, 64 for both in MariaDB and 63 in PostgreSQL.
- **Nothing is overwritten.** If the database already exists, or the user exists and Dockyard didn't create it, it fails without changing anything. If a step fails halfway, it undoes what it did or says what remained.
- **Removing a database** also deletes its user if Dockyard created it and no other database uses it. The question says whether the user goes with it. PostgreSQL first disconnects whoever is inside. The database the add-on starts with isn't removed this way: it goes with the data of the whole add-on. The ones you created with SQL don't appear in the list and can't be removed from Dockyard.
- **If you changed the credentials** in Settings after the data was created, the server keeps the first ones and Dockyard can't get in as the administrator: creating or removing fails and says so. Put the first ones back or reset the data.

## Web consoles

RustFS and Mailpit have a [web console](../glossary.md#consola-web) at `<name>.localhost`: RustFS's is at `/rustfs/console/`. With the add-on running, open it with “Open” on the card or with “Console” or “Web” in the panel. It goes over HTTPS if the [local CA](../glossary.md#ca-local) exists (see [HTTPS and domains](https-and-domains.md#the-local-ca-and-trust)); if not, over HTTP.

The console goes through the router: the add-on works without it, but its console doesn't.

## Open in a database client

The cards and the panel of the databases have a button with the name of your client. You click it, confirm, and the client opens already connected from your Mac, with the add-on's credentials. In the **Databases** tab you can open each database with its user or, in MySQL and MariaDB, get in [as the administrator](#the-administrator). It only works with the add-on running.

| Client | Opens |
|---|---|
| [TablePlus](../glossary.md#tableplus) | MySQL, MariaDB, PostgreSQL and Redis |
| Sequel Ace | MySQL and MariaDB |
| Postico 2 | PostgreSQL |

If your client doesn't open that type, the button doesn't appear. If it isn't installed, Dockyard offers to download it from its official site. Which client is used, and which one wins if you don't choose any, is in [Settings](settings.md#apps).

## Start and stop

Each card and the panel have the buttons to start, stop and restart. Each action runs in the background and its output stays in the **Log** tab, under “Activity”, next to the container's log. From there you can cancel an action in progress.

- **[Start when Dockyard opens](../glossary.md#iniciar-al-abrir)**, in the Settings tab, makes the add-on start when the app opens, before the marked projects (see [everyday use](everyday-use.md#when-dockyard-opens)).
- When you quit Dockyard with “Stop all when Dockyard quits” on, the add-ons stop with everything else (see [everyday use](everyday-use.md#closing-and-quitting)).
- Stopping an add-on deletes its container, but not its data.
- If its container fails and Docker starts it again every time, the add-on is “Partially running” and says “Keeps restarting”. The **Log** tab shows why it fails, and you can stop it while you fix it.

In the terminal:

```bash
dockyard addon up mysql          # or start
dockyard addon down mysql        # or stop
dockyard addon restart mysql
dockyard addon up mysql redis    # several, also with down and restart
dockyard autostart --addon=mysql        # start it when Dockyard opens
dockyard autostart --addon=mysql --off  # stop doing so
```

## Change the name, version or ports

In the add-on's **Settings** tab you change the name (its host on the network), the version, the ports and the credentials. If it is running, the button is “Save and restart”: Dockyard restarts it to apply the changes.

![Settings of the main-db add-on: port, start when Dockyard opens and delete.](../images/addon-settings.png)

1. **“Port on your Mac”.** The port published on `127.0.0.1`.
2. **“Start when Dockyard opens”.** Starts it when the app opens, before the marked projects.
3. **“Delete”.** In the panel header (see [Reset the data and delete](#reset-the-data-and-delete)).

- **The name** changes its host on the network and the domain of its console. Update the `.env` of the projects that use it.
- **The version** changes the image and keeps the data, with a warning depending on the type: PostgreSQL doesn't open data from another major version (reset the data, or export and import); in MySQL and MariaDB, upgrading updates the data with no way back, and downgrading may keep it from starting. In Redis, RustFS and Mailpit the data works across versions.
- **The ports** follow the same rules as when creating it.

## Reset the data and delete

**Reset data**, at the bottom of the Settings tab, deletes the add-on's volume with everything in it, including the [databases](#several-databases) you created inside and their users, and starts it again empty, with the credentials it has in Dockyard. It asks first. It can't be undone.

**Delete**, in the panel, stops it and deletes its container, its port and its configuration. The projects that use it can no longer reach it, and Dockyard forgets its credentials, those of its databases included. The dialog has the “Delete the data too” checkbox:

- **Unchecked**, the volume stays in Docker. It becomes a [leftover volume](../glossary.md#volumen-sin-dueno): you see it and delete it in Settings (see [data and backup](data-and-backup.md#leftover-volumes)).
- **Checked**, the volume is deleted with everything in it.

If Docker can't stop it, nothing is deleted and the add-on stays as it was. With Docker off, it is deleted anyway.

In the terminal:

```bash
dockyard addon reset mysql            # asks first
dockyard addon remove mysql           # or rm; keeps the volume
dockyard addon remove mysql --purge   # also deletes the data; asks first
```

`--force` doesn't ask (see [CLI](cli.md#anything-that-deletes-asks-first)).

## Limitations

- **They can't be edited from the terminal.** The name, the version, the ports and the credentials are only changed in the app. `dockyard addon` creates, starts, stops, restarts, resets the data and deletes, and `dockyard db` creates and removes [databases](#several-databases).
- **Only on your Mac.** The ports are published on `127.0.0.1`. “Expose on the local network” doesn't reach them: it only affects the sites.
- **Dockyard writes their configuration.** They don't accept a custom override or the engine's own configuration files (`my.cnf`, `postgresql.conf`…). Whatever you change by hand in their compose file is lost.
- **Credentials don't change inside a database with data** (see [Credentials](#credentials)).
- **In a port clash, the project moves.** If a project publishes the same port as an add-on, Dockyard suggests moving the project's, never the add-on's (see [projects](projects.md)).
- **When you switch container runtimes, the data doesn't travel.** The add-ons are created again, empty, in the new Docker (see [Docker](docker.md)).
