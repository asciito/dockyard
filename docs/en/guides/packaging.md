# Packaging and publishing

How Dockyard's installable app is built, what is checked before accepting it and how a release is published. It is for whoever prepares a release; to open the app while you change it, see [development.md](development.md).

## What is built

| | |
|---|---|
| System | macOS on Apple silicon (arm64) only, with macOS 15 or later. NativePHP can't set the minimum version in the package, so the app checks the macOS version on launch and quits with a notice on an older one. |
| PHP | The one from [`coyotito-mx/php-bin`](https://github.com/coyotito-mx/php-bin), with `posix` and `pcntl`, which NativePHP's doesn't have (see [development.md](development.md#php-with-posix-and-pcntl)). `composer php:fetch` downloads the version pinned in `composer.json` and checks its SHA-256; [NativePHP](../glossary.md#nativephp) puts it in the package. Moving to a new version means changing the tag and the SHA-256 there. |
| Installers | A DMG and a zip, in `nativephp/electron/dist/`. The zip carries its `.blockmap` and is the one the updater uses; the DMG is for installing by hand. |
| Signing | **Not signed yet**: on another Mac, macOS says the app is damaged. See [Signing and notarization](#signing-and-notarization). |

## Building

```bash
composer native:build
```

Stop `npm run dev` or `composer native:dev` first: the build reinstalls `node_modules` and, with Vite running, changes its files underneath it. The command does, in order:

1. **`prebuild`** (`config/nativephp.php`): `composer php:fetch`, `npm ci --ignore-scripts` and `npm run build`, so the package never carries a stale interface.
2. **`native:build mac arm64`**: NativePHP copies the app without what `cleanup_exclude_files` excludes, installs Composer without the development dependencies, removes the `cleanup_env_keys` keys from the `.env` and builds with [Electron](../glossary.md#electron).
3. **`postbuild`**: `resources/dmg/build.sh` swaps electron-builder's DMG for Dockyard's ([next section](#the-dmg)).
4. **`composer bundle:check`**: checks what the package carries (next section) and reports the size of the DMG and the zip.

The built app ends up in `nativephp/electron/dist/mac-arm64/Dockyard.app`. It is the only part of `nativephp/` that is read, to check what the package carries.

## The DMG

NativePHP doesn't let you configure the DMG electron-builder makes, so the `postbuild` remakes it with [dmgbuild](https://github.com/dmgbuild/dmgbuild) from the built app: a 540×380 window with Dockyard's background, the app on the left and the Applications shortcut on the right. The zip doesn't change. Without `dmgbuild` in the `PATH`, the build fails and says how to install it.

It all lives in `resources/dmg/`, which doesn't go into the package:

- `background.svg`: the background. After changing it, export it to `background.png` (540×380) and `background@2x.png` (1080×760); `dmgbuild` joins the two for Retina screens.
- `settings.py`: the size of the window and where each icon goes. If you move an icon, move the background's arrow too.
- `build.sh`: deletes electron-builder's DMG and its `.blockmap`, which only serves the updater, and creates the new one with the same name.

The Finder writes the icon names in black in light mode and in white in dark mode: the band of the background under the icons has to contrast with both.

## What `bundle:check` checks

It fails, with the list of what is extra or missing, if:

- the app's root has something it doesn't need at runtime (it only allows `app`, `bootstrap`, `config`, `database`, `lang`, `public`, `resources`, `routes`, `stubs`, `storage`, `vendor`, `artisan`, `composer.json`, `composer.lock`, `LICENSE` and `.env`);
- inside an allowed folder there is something only development uses (`resources/css`, `resources/js`, `database/factories`, the component gallery and the `BundleCheck` and `CommandTable` classes), or a `.DS_Store` or `Thumbs.db` outside `vendor/`;
- `public/hot`, SQLite databases or files in `storage/` other than the placeholder ones are left;
- `public/build/manifest.json` is missing;
- `vendor/` has development dependencies;
- the `.env` carries sensitive keys (`APP_KEY`, `*_TOKEN`, `*_PASSWORD`…), `APP_ENV`, `APP_DEBUG` or `DOCKYARD_*`;
- the package's PHP isn't, byte for byte, the one in the `php:fetch` zip.

If it fails because of a new development file, that file is added to `cleanup_exclude_files`; if it is something the app needs, to the list in `App\Console\BundleCheck`. `tests/Feature/Console/BundleExcludesTest.php` requires every entry at the repo's root that git doesn't ignore, and every top-level path `.gitignore` ignores, to be in one of the two lists and only one.

## Signing and notarization

The app isn't signed yet. To sign it you need:

1. A **“Developer ID Application”** certificate in the login keychain. Only the holder of a paid Apple Developer Program account can create it: in Xcode, Settings → Accounts → the paid team (not the “Personal Team”) → Manage Certificates → **+**. `security find-identity -v -p codesigning` must show it as valid.
2. In the `.env`, which never goes into the package with these keys:

   ```dotenv
   NATIVEPHP_APPLE_ID=…
   NATIVEPHP_APPLE_ID_PASS=…   # an app-specific password from account.apple.com, not the account's
   NATIVEPHP_APPLE_TEAM_ID=…
   ```

With that, `composer native:build` signs the app and sends it for [notarization](../glossary.md#notarizacion). Without them, the build comes out unsigned and says so (“skipped macOS application code signing”, “skipping notarizing”). In CI, the same credentials will be repository secrets.

## Updates

The app looks for new versions in the GitHub releases (`asciito/dockyard`), with `v<version>` tags (`config/nativephp.php`, `updater`). From each release it reads the zip, its `.blockmap` and `latest-mac.yml`.

It is **off** until the app is signed: macOS only lets a signed app update itself, and turned on without a signature it would download each version only to fail installing it. When signing, it is turned on with `NATIVEPHP_UPDATER_ENABLED=true` in `.env.example` and in your `.env`: the package's `.env` comes from there (CI copies `.env.example`) and carries that key, which `cleanup_env_keys` doesn't remove, so it overrides the default of `updater.enabled` (`false`). With the updater on, the build also generates `latest-mac.yml`.

## Publishing a release

The repository is private until the app is complete, so for now the releases are too.

1. Bump the version in `NATIVEPHP_APP_VERSION`, in `.env.example` and in your `.env`. NativePHP only migrates its copy's database when the version changes.
2. Build locally, go through the [checklist](#release-checklist) on the app installed from the DMG and write down the size in [Sizes](#sizes).
3. Merge into `main` and create the tag there:

   ```bash
   git tag v0.3.0
   git push origin v0.3.0
   ```

4. The `release.yml` workflow checks that the tag matches `NATIVEPHP_APP_VERSION` in `.env.example`, builds on a macOS 15 runner, passes `bundle:check` and uploads the installers to a **draft release** for that tag (about 4 minutes). If the release already exists, it replaces its files.
5. Review the draft on GitHub and publish it by hand.

To try the CI build without publishing anything, run **Release** by hand from `main` (Actions → Release → Run workflow): it builds and keeps the installers for a day as a workflow artifact.

In a private repository, macOS minutes on GitHub Actions count ten times against the account's quota: run the workflows only when needed.

## Release checklist

It is run on the app installed from the package, not from the code.

1. The app opens and shows the setup assistant on a clean install.
2. A `curl` to the app's local port from a terminal returns 403.
3. The router starts; a project is registered, started and opens with trusted HTTPS.
4. The database is in `~/.dockyard/dockyard.sqlite` and the installed CLI sees the same projects as the window.
5. A background operation finishes and updates the window.
6. “Quit” from the menu bar stops everything before closing.
7. Closing abruptly (⌘Q) stops everything thanks to the watchdog.
8. Moving the app to another folder: the CLI warns that it has to be reinstalled.
9. `bundle:check` passes.
10. The app opens on another Mac without the “app is damaged” warning.
11. The native dialogs (choose folder, confirm, alerts) open in every flow that uses them, and keep working when left open for more than a minute: the app's requests have no time limit.
12. Installing the CLI from Settings asks for the administrator password and leaves `dockyard` in the PATH.
13. “Open Dockyard at login”: turning it on, logging out and logging back in opens Dockyard without a window, in the menu bar, and starts what is marked. With the app signed and notarized, the item appears in System Settings → Login Items and removing it there unchecks the box.
14. On a machine without Docker: the setup assistant installs the tools and creates the machine with the chosen resources, opening the app from the Finder, without a terminal's `PATH`. After restarting the machine, opening Dockyard starts the machine on its own.
15. On a Mac without Homebrew, the setup assistant installs it and macOS shows its permissions dialog.
16. With Docker Desktop or OrbStack closed, opening Dockyard opens them and starts the projects and add-ons marked to start on open.
17. Adding a project with its own compose file doesn't hang waiting for an answer in the background process, and the provisional card becomes the project's.
18. Adding a folder without a compose file that isn't Laravel, WordPress or Vite shows “This folder needs a compose file” and doesn't let you press “Add project”.
19. An operation started with the window in the background notifies when it finishes, and clicking the notification opens its view.
20. With the data folder inside iCloud Drive, Settings warns in “Data folder”.
21. Opening the signed app writes its caches to the package's `bootstrap/cache/` without breaking the signature, and the app opens even if the user can't write to `/Applications`.

Testing the teardown (items 6 and 7) stops the machine's real router: do it knowing that, or on a clean machine.

## Pending checks on the signed app

Versions 0.1.0, 0.2.0 and 0.3.0 were built unsigned, so the first signed version goes through the full list. Some items have never been checked on a packaged app:

- The ones that depend on the signature: 10, 13 and 21. Signing also turns on the updater (see [Updates](#updates)).
- The DMG: electron-builder's signing and notarization cover the app, which `build.sh` copies untouched into the DMG, but not the DMG `build.sh` creates. For the DMG to be signed and notarized too, `build.sh` will have to sign it, notarize it and staple the ticket (`xcrun stapler staple`). With the updater on, `latest-mac.yml` may carry the hash of electron-builder's DMG: check it and, if it does, update it.
- The ones that have only been checked in development or with the tests, or never: 11, 12 and 15 to 20. Item 16 was checked with Colima, not with Docker Desktop or OrbStack; item 18, with the Livewire tests and with `dockyard check` on real folders; item 20, only by the path, so as not to upload files to iCloud.

With `native:run`, NativePHP honors `NATIVEPHP_PHP_BINARY_PATH` and the app's PHP has `posix` and `pcntl`, but it hasn't been checked whether it extracts the zip again when it changes. With `native:build` it has: `bundle:check` fails if the package's PHP isn't the zip's.

## Sizes

In the 1024-based units that `bundle:check` reports.

| Version | Signed | DMG | Zip |
|---|---|---|---|
| 0.1.0 (build of 2026-12-08) | No | 155.3 MB | 153.8 MB |
| 0.2.0 (build of 2026-12-14, DMG from `dmgbuild`) | No | 154.4 MB | 153.8 MB |
| 0.3.0 (build of 2026-12-27) | No | 154.4 MB | 153.9 MB |
