# Installation

Which Mac you need, how to install Dockyard, how to open it while the app is not signed, how to move to a new version and how to remove it completely. It is for people who are going to use Dockyard for the first time or want to leave the Mac as it was.

## Requirements

- **A Mac with Apple silicon** (M1 or later). Dockyard doesn't work on an Intel Mac: the installer is arm64 only.
- **macOS 15 or later.** On an earlier macOS, Dockyard says “Dockyard needs macOS 15 or later” and “Update macOS in System Settings → General → Software Update, then open Dockyard again.”, and quits without doing anything else.
- **Docker, if you already have it, or nothing.** Dockyard uses your Docker or creates a machine of its own; which engines work and what the Dockyard machine asks of the Mac is in [Docker](docker.md).
- **An internet connection and your administrator password** the first time: the [setup assistant](../glossary.md#asistente) downloads whatever is missing with Homebrew, and macOS asks for the password to install Homebrew, if you don't have it, and the `dockyard` command. What gets installed in each case is in [First run](first-run.md#what-gets-installed-in-each-mode).

You don't need to install anything beforehand: not Homebrew, not Docker, not [mkcert](../glossary.md#mkcert).

## Download and install

1. Download the [DMG](../glossary.md#dmg) of the latest version from the [repository's releases page](https://github.com/asciito/dockyard/releases). It is named `Dockyard-<version>-arm64.dmg`; for example, `Dockyard-0.1.0-arm64.dmg`.
2. Open it and drag **Dockyard** to the **Applications** folder.
3. Remove the quarantine mark, as explained in [Open an unsigned app](#open-an-unsigned-app). While the app is not signed, macOS won't open it without this step.
4. Open Dockyard from Applications. The first time, the setup assistant opens: follow [First run](first-run.md).

Leave the app in Applications. The `dockyard` command and the option to open Dockyard at login point to the app where it is; if you move it later, you have to install the command again (see [Update](#update)).

## Open an unsigned app

Dockyard 0.1.0 is not yet signed with an Apple developer certificate and hasn't gone through [notarization](../glossary.md#notarizacion). macOS puts the [quarantine](../glossary.md#cuarentena) mark on everything you download, and [Gatekeeper](../glossary.md#gatekeeper) checks apps with that mark when you open them. With an unsigned app, the warning says the app “is damaged and can’t be opened” and offers to move it to the Trash. The app is not damaged: that is what macOS says about an app it can't verify.

In earlier versions of macOS, Control-click → **Open** let you open it anyway. macOS 15 removed that shortcut. What works is removing the quarantine mark from the app, from the Terminal:

```bash
xattr -dr com.apple.quarantine /Applications/Dockyard.app
```

- `xattr` changes a file's extended attributes. `-d com.apple.quarantine` deletes the quarantine attribute and `-r` does it for everything inside the app.
- It only affects Dockyard: Gatekeeper keeps checking everything else. But it no longer checks Dockyard, so do this only with a DMG downloaded from the repository's releases page.
- You have to repeat it with every new version: the new copy arrives with its own mark.

This section will go away when the app is signed and notarized: macOS will then open it the first time, like any other.

## Update

Dockyard doesn't look for new versions yet: the updater is off until the app is signed, because macOS only lets a signed app update itself. To move to a new version, replace the app by hand:

1. Quit Dockyard with **Quit** in the menu bar, which first stops what is running (see [Closing and quitting](everyday-use.md#closing-and-quitting)).
2. Download the new DMG and drag **Dockyard** to **Applications**. When macOS asks, choose **Replace**.
3. Remove the quarantine mark again with the command in [Open an unsigned app](#open-an-unsigned-app).
4. Open Dockyard.

**Your data stays.** Projects, [add-ons](../glossary.md#complemento) and settings live in `~/.dockyard`, not inside the app. The [registry database](../glossary.md#base-del-registro) brings itself up to date the first time the new version uses it, whether it is the app or the `dockyard` command.

**The `dockyard` command.** If the installed command no longer matches the new version's, Settings → “Environment”, “dockyard command” row, says “The command in /usr/local/bin/dockyard is from another version of Dockyard. Reinstall it to bring it up to date.” and offers “Reinstall…”. `dockyard doctor` warns about the same. If you moved or renamed the app, the command fails with “The Dockyard app this command was installed from is no longer there.”: reinstall it all the same. How to install it: [CLI](cli.md#installing-the-command).

**Don't go back to an earlier version.** Once the new version has brought the registry database up to date, an older copy doesn't know how to use it: the `dockyard` command refuses with “This copy of Dockyard is older than its database.”.

## Uninstall

Dockyard leaves pieces outside the app: the `~/.dockyard` folder, the trust in its [local CA](../glossary.md#ca-local), the `dockyard` command, the [login item](../glossary.md#elemento-de-inicio), what it created in Docker and the [Homebrew formulae](../glossary.md#formula-de-homebrew) it installed. To leave the Mac as it was, follow this order: the first three things are done from the app itself, and the list of formulae is inside `~/.dockyard`.

If you think you'll come back, first save a copy of your data: [Backing up](data-and-backup.md#backing-up).

### 1. From Dockyard, before quitting

1. **Stop it from opening at login.** In Settings → “Preferences”, uncheck “Open Dockyard at login” and click “Save changes”. This deletes the [LaunchAgent](../glossary.md#launchagent) that opens it.
2. **Remove the trust in the CA.** In Settings → “Environment”, “Local certificate authority” row, click “Delete…” and confirm. macOS and Firefox stop trusting it, and it is deleted along with the certificates it signed. More in [The local CA and trust](https-and-domains.md#the-local-ca-and-trust).
3. **Delete the Dockyard machine**, if you use it ([managed mode](../glossary.md#modos-del-entorno)). Quitting Dockyard doesn't stop it, so deleting its folder is not enough. In Settings → “Container runtime”:
   1. “Change…”, choose “Use my Docker” and click “Change”. You don't need to have another Docker.
   2. The card shows “Dockyard machine: It exists, but it is not used.”. Click “Delete…” and confirm. Its containers, images and volumes are deleted, along with the add-ons' data.

### 2. Quit

Click **Quit** in the menu bar. It stops the projects, the add-ons and the [router](../glossary.md#router) before closing the app (see [Closing and quitting](everyday-use.md#closing-and-quitting)).

### 3. What is left in your Docker

Only if you used your own Docker (external mode). With the Dockyard machine, all of this was deleted along with it.

When quitting, with “Stop all when Dockyard quits” on (it comes that way), Dockyard removes the containers, but leaves the volumes with data and the [shared network](../glossary.md#red-compartida). Delete them if you don't want them:

```bash
docker volume rm dockyard_caddy_data dockyard_caddy_config   # what the router stored: certificates and configuration
docker volume ls --filter name=dockyard-addon-   # each add-on's data
docker volume rm dockyard-addon-<key>-data     # one per add-on: deletes its database
docker network rm dockyard
```

Your projects' volumes carry each project's name (`docker volume ls` lists them). The images Dockyard downloaded or built are shown with `docker image ls` and removed with `docker image rm`.

### 4. The Homebrew formulae

Dockyard writes down in `~/.dockyard/homebrew.json` the formulae it installed itself, and only those. Look at them before deleting the folder:

```bash
cat ~/.dockyard/homebrew.json
brew uninstall <formulae>
```

Remove only the ones you don't use for something else: `docker` or `mkcert`, for example, can be useful to you without Dockyard. Dockyard doesn't write down whether it installed Homebrew; if you want to remove it too, follow Homebrew's instructions.

### 5. The `dockyard` command

```bash
sudo rm /usr/local/bin/dockyard
```

### 6. The app

Drag `Dockyard` from Applications to the Trash.

### 7. The data folders

```bash
rm -rf ~/.dockyard
rm -rf ~/Library/Application\ Support/Dockyard
```

- `~/.dockyard` is the [Dockyard home](../glossary.md#home-de-dockyard): the registry database, the CA with its key, the certificates, the logs and, if you created it, the Dockyard machine.
- `~/Library/Application Support/Dockyard` is the app's data folder: the cache, the app log, and the window's appearance and size.

If in step 1 you couldn't uncheck opening at login, also delete its LaunchAgent:

```bash
rm ~/Library/LaunchAgents/mx.aydev.dockyard.login.plist
```

And if you couldn't delete the CA from the app, open Keychain Access, search for “mkcert” in the login keychain and delete that certificate.

What Dockyard keeps in each place, inside: [persistence.md](../architecture/persistence.md#outside-the-home).
