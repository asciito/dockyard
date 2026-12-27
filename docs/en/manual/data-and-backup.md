# Data and backup

Where Dockyard keeps your things, what it leaves outside its folder, and how to back it up and restore it. It is for anyone who wants to keep a copy of their installation, take it to another Mac or recover from a damaged database.

## The data folder

Everything Dockyard knows about your [projects](../glossary.md#proyecto) and [add-ons](../glossary.md#complemento) lives in one folder: the [Dockyard home](../glossary.md#home-de-dockyard), `~/.dockyard`. The app and the `dockyard` command read and write the same one, so what you change in one the other sees, with the app open or closed.

Broadly, inside there is:

| What | Where |
|---|---|
| The projects, their [services](../glossary.md#servicio) and the add-ons, with their credentials | `dockyard.sqlite`, the [registry database](../glossary.md#base-del-registro) |
| The settings | `config.json` |
| The [generated compose files](../glossary.md#compose-generado) | `composes/` |
| Your customizations: each project's [custom override](../glossary.md#override-personalizado), [Caddy directives](../glossary.md#directivas-personalizadas) and [tunnel settings](customization.md#tunnel-settings) | `custom/` |
| The [container definitions](customization.md#the-container-definitions), which you can edit | `stubs/` |
| The [local CA](../glossary.md#ca-local) and the certificates | `router/certs/` |
| What Dockyard generates for the [router](../glossary.md#router), the overrides and the add-ons | `router/`, `overrides/`, `addons/` |
| The state and the log of each [operation](../glossary.md#operacion) | `state/` and `logs/` |
| In [managed mode](../glossary.md#modos-del-entorno), the [Dockyard machine](../glossary.md#maquina-administrada): its disk, with the images, the containers and the volumes | `colima/` |
| The Homebrew formulas Dockyard installed | `homebrew.json` |
| Files that live only while one step runs: the Homebrew package being installed or the throwaway certificate the CA is created with | `tmp/` |

The folder and what it holds are yours alone (`0700` the folders, `0600` the files): they carry credentials in plain text. What Dockyard generates (`router/`, `overrides/`) is overwritten; your things go in `custom/` (see [customization](customization.md)).

How it works inside, with the full tree and who writes each file: [architecture/persistence.md](../architecture/persistence.md#what-is-inside).

### Using another folder

Dockyard uses another folder if the `DOCKYARD_HOME` variable is in the environment it is opened with. It has to be an absolute path:

```bash
open --env DOCKYARD_HOME=/Volumes/Datos/dockyard -a Dockyard
```

- It only applies that one time: opened from the Finder, the Dock or at login, Dockyard uses `~/.dockyard`.
- The `dockyard` command uses the folder the app had when you installed it. If you change folders, install it again from Settings (see [the dockyard command](cli.md#installing-the-command)). A `DOCKYARD_HOME` set in the terminal wins over that one.
- A new folder starts empty: the assistant shows up again and, in managed mode, it doesn't see the other folder's machine.

## Outside the folder

Some pieces aren't in `~/.dockyard`. You don't need to back them up, but it helps to know they exist, for example when [uninstalling](installation.md#uninstall):

| What | Where |
|---|---|
| The app's cache and sessions, its log (`storage/logs/`), the appearance and the window size | `~/Library/Application Support/Dockyard` |
| The [LaunchAgent](../glossary.md#launchagent) that opens Dockyard at login, if you turned it on | `~/Library/LaunchAgents/mx.aydev.dockyard.login.plist` |
| The `dockyard` command | `/usr/local/bin/dockyard` |
| The trust in the local CA | The login [keychain](../glossary.md#llavero) and, if you use Firefox, its certificate store |
| The Docker volumes: the add-ons' data (`dockyard-addon-<key>-data`), your projects' data and the certificates Caddy keeps (`dockyard_caddy_data`) | Your Docker. In managed mode, inside the Dockyard machine (`~/.dockyard/colima/`) |
| The `dockyard` network and the images Dockyard builds | Your Docker, or the Dockyard machine |
| The tools Dockyard installed (`colima`, `docker`, `mkcert`…) | Homebrew. The list is in `~/.dockyard/homebrew.json` |

Your project folders are never inside `~/.dockyard`: Dockyard only stores their path.

## Backing up

Dockyard doesn't make copies on its own. What you need to keep is what can't be rebuilt:

- the registry database, `dockyard.sqlite`;
- the settings, `config.json`;
- the generated compose files, `composes/`;
- your customizations, `custom/`, and `stubs/` if you edited any definition;
- the local CA, `router/certs/ca/`.

The rest (the router's sites, the overrides, the add-ons' compose files, the logs) Dockyard writes again from the database, and `cache/` is the [tools](cli.md#tools)' cache, downloaded again. The simplest thing is to copy the whole folder, except `colima/` and `cache/`.

**Don't copy the database like any other file with the app open.** The latest writes may still be in `dockyard.sqlite-wal` and not in `dockyard.sqlite` (the database uses [WAL](../glossary.md#wal)). A halfway copy of the two may not match. There are two safe ways.

**With the app open,** ask `sqlite3`, which comes with macOS, for the copy of the database, and copy the rest separately:

```bash
mkdir -m 700 -p ~/Backups/dockyard
rsync -a --exclude colima --exclude cache --exclude 'dockyard.sqlite*' ~/.dockyard/ ~/Backups/dockyard/
sqlite3 ~/.dockyard/dockyard.sqlite ".backup '$HOME/Respaldos/dockyard/dockyard.sqlite'"
```

**With everything closed,** quit Dockyard from the menu bar, wait for it to close and check that no `dockyard` command is still running. When it closes, the database takes in the pending writes and copying the folder is enough:

```bash
rsync -a --exclude colima --exclude cache ~/.dockyard/ ~/Backups/dockyard/
```

Keep in mind:

- **Time Machine and synced folders** copy on their own, also with the app open, and can miss the latest writes. For a reliable copy, use one of the two ways above.
- **The backup carries credentials in plain text.** Keep it where only you can read it.
- **`colima/` isn't backed up this way.** It is the Dockyard machine's disk, several GB, and it changes while it is running. If it is lost, the assistant creates the machine again.
- **The add-ons' data isn't in the folder,** but in Docker volumes. Back it up with each engine's tool, for example `mysqldump` or `pg_dump`, with the host, port and credentials that `dockyard addon show <name>` gives (see [add-ons](add-ons.md#connect-a-project)).

How it works inside: [architecture/persistence.md](../architecture/persistence.md#how-it-is-backed-up).

## Restoring

If the database can't be read, the app offers to restore a copy itself (see [Recovering the registry](#recovering-the-registry)). If it can be read, or you want to go back to a full backup, do it by hand:

1. Quit Dockyard from the menu bar and wait for it to close. Check that no `dockyard` command is still running.
2. Delete `dockyard.sqlite-wal` and `dockyard.sqlite-shm`, if they exist: they belong to the database you are about to replace, and SQLite would apply them on top of the copy.
3. Put the backup in place and leave the database readable only by you:

    ```bash
    rm -f ~/.dockyard/dockyard.sqlite-wal ~/.dockyard/dockyard.sqlite-shm
    rsync -a ~/Backups/dockyard/ ~/.dockyard/
    chmod 600 ~/.dockyard/dockyard.sqlite
    ```

4. Open Dockyard and run `dockyard router sync`: it rewrites the router's sites and the add-ons' compose files from the database. Each project's overrides are rewritten when it starts.

A copy from an earlier Dockyard updates itself when it is opened. One from a newer Dockyard isn't used: update Dockyard first.

**On another Mac,** also:

- your project folders have to be at the same paths;
- trust the CA again from Settings (“Trust…”): the trust lives in each Mac's keychain, not in the folder (see [The local CA and trust](https-and-domains.md#the-local-ca-and-trust));
- in managed mode, the assistant creates the machine again;
- the add-ons' data comes back from your dumps.

## Recovering the registry

If `dockyard.sqlite` can't be read (a failing disk, a halfway copy, a file that isn't a database), the window only shows one screen: “The Dockyard database cannot be read”, with the SQLite error below. Meanwhile:

- The menu bar panel says “The database cannot be read” and only offers “Open Dockyard…” and “Quit”.
- The `dockyard` commands fail with “Dockyard cannot read its database”.
- Quitting stops the router, but not the projects or the add-ons: without the database, Dockyard doesn't know which they are. If needed, stop them with `docker compose down`.

The screen offers two ways out:

- **“Restore a copy…”** opens the file picker so you can choose a backup of `dockyard.sqlite`. Dockyard checks the copy before using it and doesn't modify it. If it doesn't work, it says so and changes nothing: “The copy is damaged: …”, “The file is not a Dockyard database.” or “The copy comes from a newer Dockyard. Update Dockyard to restore it.”.
- **“Start over…”** creates an empty registry, after you confirm “Start with an empty registry?”. Dockyard forgets your projects and add-ons. Your folders, their containers and the volumes aren't touched, but the containers that are still running are left out of “Stop all”, and the add-ons' volumes become [leftover volumes](#leftover-volumes).

In both cases, the damaged database isn't deleted: it is kept next to the original as `dockyard.damaged-<date>.sqlite`, in case there is something left to rescue. When it finishes, the window goes back to Projects, says where the damaged database ended up, and Dockyard rebuilds the sites and the add-ons' compose files.

How it works inside: [architecture/persistence.md](../architecture/persistence.md#a-database-that-cannot-be-read).

## Folder in iCloud or on a network

The registry database needs a local disk: on a network volume, or in a folder that a cloud service syncs, it can get damaged or locked.

Settings watches for this in the “Data folder” row of the “Environment” card:

- “On a local disk: ~/.dockyard.” if everything is fine.
- A warning if the folder is on a network volume: “… is on a network volume. The Dockyard database can be damaged there.”.
- A warning if iCloud Drive, Dropbox, OneDrive, Google Drive, Box or pCloud syncs it: “… is in a folder that iCloud Drive syncs. The Dockyard database can be damaged there.”.

The iCloud Desktop and Documents folders aren't recognized, because they keep their usual paths: don't put the data folder there.

`~/.dockyard` is in your user folder, which isn't synced, so the warning only shows if you use [another folder](#using-another-folder). To get rid of it, open Dockyard without `DOCKYARD_HOME` or with a folder on a local disk.

How it works inside: [architecture/persistence.md](../architecture/persistence.md#a-home-outside-a-local-disk).

## Leftover volumes

A [leftover volume](../glossary.md#volumen-sin-dueno) is one that Dockyard created and whose owner is gone:

- the data volume of an add-on you deleted without “Delete the data too”;
- the volumes of a project with a generated compose file that you removed without stopping it (“Leave the containers running”);
- the add-ons' volumes, after “Start over” in the [registry recovery](#recovering-the-registry).

Dockyard leaves them on purpose: they may have data you want to recover. They take up space until you delete them.

**In the app:** Settings → “Leftover volumes”. The table gives each volume's name and who left it (“The add-on mysql”, “The project shop”). “Delete…” deletes one and “Delete all…”, all of them; both ask for confirmation and can't be undone. If a container still uses the volume, the deletion fails and the card says so.

![Maintenance and Leftover volumes cards, with two volumes left by a project and an add-on.](../images/settings-maintenance.png)

1. **The “Leftover volumes” table.** “Volume” and who left it (“Left by”).
2. **“Delete…”.** Deletes that row's volume; “Delete all…”, in the header, deletes them all.
3. **“Stop all”.** In “Maintenance”, stops all projects, the add-ons and the router (see [Settings](settings.md#maintenance)).

**In the terminal:**

```bash
dockyard volumes                          # lists them
dockyard volumes remove shop_node_modules # deletes one, after asking
dockyard volumes remove --all             # deletes all of them
```

`--force` deletes without asking.

Only volumes that Dockyard knows are its own appear. The other volumes in your Docker are never offered: delete them with `docker volume rm`.
