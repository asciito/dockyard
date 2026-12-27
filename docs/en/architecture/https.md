# HTTPS: local CA, certificates and trust

How Dockyard gets `https://<slug>.localhost` to open without warnings: the [local CA](../glossary.md#ca-local), each [project](../glossary.md#proyecto)'s certificates and how macOS is asked to trust them. It is for whoever touches [`Certificates`](../../../app/Dockyard/Certificates/Certificates.php) or the trust part of [`Host`](../../../app/Dockyard/Host/Host.php), and for whoever is investigating why a browser warns about a certificate.

What people using the app see and can change is in the manual: [HTTPS and domains](../manual/https-and-domains.md).

How [Caddy](../glossary.md#caddy) uses the certificates (the `tls` block, the [on-demand certificates](../glossary.md#certificado-on-demand)) is in [router.md](router.md).

## The pieces

| Piece | Where it is | Who creates it |
|---|---|---|
| The local CA | `~/.dockyard/router/certs/ca/rootCA.pem` and `rootCA-key.pem` | [mkcert](../glossary.md#mkcert), the first time it is used |
| A project's certificate | `~/.dockyard/router/certs/<slug>.pem` and `<slug>-key.pem`, for `<slug>.localhost` and `*.<slug>.localhost` | mkcert, when starting or when enabling HTTPS |
| The *on-demand* certificates | In Caddy's data (`/data/ca-<…>` inside the container) | Caddy, with the local CA, when the first request arrives |
| Trust | The user's login [keychain](../glossary.md#llavero) | macOS, with the dialog Dockyard asks for |

The same CA signs everything, so trusting it once is enough:

| Name | Certificate it gets |
|---|---|
| `<slug>.localhost` of a project with HTTPS and its certificate issued | The project's, from mkcert |
| `<slug>.localhost` of a project without forced HTTPS | An *on-demand* one from Caddy, if the CA exists |
| `<name>.localhost` of an [add-on](../glossary.md#complemento)'s console | An *on-demand* one (see [add-ons.md](add-ons.md#web-consoles)) |
| Any other `*.localhost` | An *on-demand* one, with the “project not registered” page |

Without a CA everything is served over HTTP only: there can't be project certificates, because the first one creates the CA.

## mkcert on the machine

mkcert is the Mac's, installed with Homebrew; if it is missing, the [first-run wizard](../glossary.md#asistente) installs it, with `nss`. `Certificates` is the only class that launches it:

- **Where it looks for it.** In `DOCKYARD_MKCERT_BINARY` (`config('dockyard.mkcert_binary')`) or, if it isn't set, in the same folders as `docker` (`config('dockyard.search_paths')`). Without mkcert, it fails and says how to install it (`brew install mkcert nss`).
- **With which environment.** `CAROOT` points to `~/.dockyard/router/certs/ca`, so the CA and the certificates stay in the Dockyard home. Issuing doesn't touch any trust store: only `-install` and `-uninstall` do, and Dockyard only launches them for Firefox, with `TRUST_STORES=nss` (below). Any other `TRUST_STORES` in the environment is removed. The `PATH` carries the search folders, because the app opened from the Finder doesn't have the terminal's, and mkcert calls `certutil` by name.
- **It doesn't need Docker**: you can issue with Docker stopped.
- **The CA creates itself** with the first certificate. `Certificates::ensureCa()` creates it without issuing anything useful: it asks for a certificate for `dockyard.invalid` in a throwaway folder of `~/.dockyard/tmp/` and deletes it. While the CA is missing, whoever is about to create it takes a lock (`state/_ca.lock`, without the processes it launches inheriting it) and checks again whether it exists once it holds it: two projects turning HTTPS on at once do not create two roots, which would leave the first certificate signed by one that is gone. If after two and a half minutes the lock is still taken and the CA does not exist, it is not created without the lock: it fails with “Another process is already working on this”.

## Issuing a certificate

`Certificates::issue()` runs:

```
mkcert -cert-file ~/.dockyard/router/certs/<slug>.pem -key-file ~/.dockyard/router/certs/<slug>-key.pem <slug>.localhost *.<slug>.localhost
```

The wildcard covers the [extra subdomains](../glossary.md#subdominio-extra) of `dockyard.host` (see [compose.md](compose.md#extra-subdomains)).

| Action | What happens with the certificate |
|---|---|
| Register | Nothing: it is only stored whether the project forces HTTPS (see [projects.md](projects.md#https)). |
| Start (`Dockyard::start()`) | If the project has HTTPS, it is issued when it is missing, has expired or doesn't cover its domain (`Certificates::covers()`), before writing the site and bringing the containers up. If the project was already running, its Vite services are recreated after the `up -d`: they only read the certificate at startup and `up -d` doesn't touch one that is already running. |
| Enable HTTPS (`Dockyard::secure()`, `dockyard secure`) | It is always issued (even if it already exists) and only then is `https` stored; the [site](../glossary.md#sitio) and the [override](../glossary.md#override) are rewritten, also if issuing fails, so the site never points to a certificate that doesn't exist, and the web service, if it is Laravel, and the [Vite](../glossary.md#vite) services are recreated (see below). |
| Regenerate (`dockyard secure --regenerate`) | If the project has HTTPS, the same as when enabling it: mkcert writes over the certificate, so if it fails the previous one keeps being served. Without HTTPS, it is only deleted. |
| Disable (`Dockyard::unsecure()`, `dockyard secure --off`) | `https` is stored as off, the site and the override are rewritten, and the web service, if it is Laravel, and Vite are recreated. The certificate stays on disk, unused. |
| Remove the project | It is deleted. |

Vite is recreated (`up -d --no-deps --force-recreate`, `ViteServers::restart()`) only if its container is running: a stopped one gets the certificate when it starts. In a generated compose file, `dockyard-node-modules` is named too: `--no-deps` would leave it out, and it gives Vite the `node_modules` volume first ([override](compose.md#the-dockyard-override), point 7). If Docker fails to recreate it, it is a [warning](operations.md#warnings), not a failure: HTTPS is already stored and the next start fixes it.

The web service of a Laravel project gets `HTTPS=on` from the [override](compose.md#the-dockyard-override) (point 5) and only reads it when it is created, so `ProjectHttps` recreates it too if it is running, with `up -d --no-deps` and without `--force-recreate`: when a certificate is regenerated nothing changed for it, and Compose leaves it alone. A failure is a warning too.

After issuing, the site is written with its `tls` block and Caddy is reloaded (see [router.md](router.md#one-site-per-project)). The first certificate also creates the CA: the Caddyfile gains the CA's configuration and the reload becomes a Caddy restart (see [router.md](router.md#reloading-and-syncing)).

A project is only served over HTTPS with its certificate if it forces HTTPS **and** the certificate exists (`Dockyard::isSecured()`); `Dockyard::url()` gives the address with `https` only in that case. `Certificates::info()` reads the certificate with OpenSSL (domains, issuer, expiry) and the project view shows it.

In the app, enabling, regenerating and disabling are background [operations](../glossary.md#operacion) with the key `project:<slug>` (see [operations.md](operations.md#keys)).

## Trusting the CA

```mermaid
sequenceDiagram
    participant D as Dockyard
    participant M as mkcert (on the Mac)
    participant C as dockyard-caddy
    participant S as macOS (security)
    D->>M: shop.localhost and *.shop.localhost
    Note over M: creates the CA if it doesn't exist
    M-->>D: certs/shop.pem and shop-key.pem
    D->>D: writes the site with tls and the override
    D->>C: caddy reload (restart if the CA is new)
    D->>D: recreates the running web service (Laravel) and Vite services
    D->>S: verify-cert -p ssl
    alt macOS already trusts it
        S-->>D: yes: nothing is asked
    else It doesn't trust it
        D->>S: add-trusted-cert -r trustRoot -p ssl
        S->>S: macOS password dialog
        alt The user accepts
            D->>S: verify-cert -p ssl again
        else Cancels
            S-->>D: the operation ends successfully, with a warning
        end
    end
    D->>M: TRUST_STORES=nss mkcert -install (Firefox)
```

The diagram follows `secure()`. In `start()` and in `secure()` asking for trust is the last step, and only after issuing a certificate: `start()` asks for it after the `up -d`, so a start that fails doesn't ask, and neither does one that issued nothing. Cancelling the dialog, or macOS still not trusting it, undoes nothing: the project stays running or with HTTPS, and the operation ends successfully with a [warning](operations.md#warnings) (`LocalCa::askToTrust()`). The app shows it in the project view and in its row, with “Open Settings” to trust it from there.

`Dockyard::trustCa()` runs after issuing a certificate (`start()`, `secure()`) and with `dockyard:ca`. Without a CA it does nothing; if macOS already trusts it, it doesn't ask again, but it does handle Firefox's trust. With `dockyard ca`, cancelling is a failure: there, trusting is what was asked for.

- **How it is trusted.** `Host::trustCa()` runs `security add-trusted-cert -r trustRoot -p ssl -k ~/Library/Keychains/login.keychain-db rootCA.pem` **as the user**. macOS shows its own password dialog. Trust only applies to TLS servers (`-p ssl`), not to code or mail signing.
- **Why not as administrator or with `mkcert -install`.** With `osascript … with administrator privileges`, root adds the certificate to the keychain but macOS doesn't let it set the trust (“no user interaction was possible”). `mkcert -install` trusts in the system keychain with `sudo`, which can't ask for the password without a terminal; as root it hits the same problem.
- **How it is checked.** `Host::isCaTrusted()` asks macOS for the real evaluation (`security verify-cert -c rootCA.pem -p ssl -L -q`, without querying the network): it is trusted if the exit code is 0. The certificate being in a keychain isn't enough; without trust settings, browsers reject it.
- **If it doesn't work.** After adding it, it is checked again. If macOS still doesn't trust it, or the user cancels, the certificate stays issued and the message says how to continue; the manual steps are in the [manual](../manual/https-and-domains.md#the-local-ca-and-trust).
- **Firefox** uses its own store ([NSS](../glossary.md#nss)): trusting in macOS isn't enough for it. After macOS, `Certificates::trustInFirefox()` runs `mkcert -install` with `TRUST_STORES=nss`, which doesn't use `sudo` and trusts the CA in each of the user's Firefox profiles. Without Firefox it does nothing, and without `certutil` (from `nss`) mkcert only says how to install it. If it fails, it is a warning: macOS already trusts it.

## In Settings

The CA's row in Settings only shows its state: not created, trusted or not. The path of `rootCA.pem` and its uppercase SHA-1, as `security` writes it (`Dockyard::caPath()` and `Dockyard::caFingerprint()`), are printed by `dockyard ca` when creating and renewing it (`create` and `rotate`). Settings, the project view and `dockyard:ca` read the CA and the certificates through `Dockyard`, never from `Certificates`.

Each button in the row launches the `ca` operation with a `dockyard:ca` action. What each one does for the user is in the [manual](../manual/https-and-domains.md#the-local-ca-and-trust).

| Button | Launches | Inside |
|---|---|---|
| “Create CA” | `dockyard:ca` | `Dockyard::createCa()`, reloads the router and asks for trust (`--no-trust` skips it). |
| “Trust…” | `dockyard:ca -- trust` | `Host::trustCa()`, which waits for macOS's password dialog, and then Firefox's trust. |
| “Remove trust” | `dockyard:ca -- untrust` | `Host::untrustCa()`: `security remove-trusted-cert`, deletes the certificate from the login keychain by its SHA-1 (when it cannot be read, nothing is deleted) and removes it from Firefox (`mkcert -uninstall` with `TRUST_STORES=nss`). |
| “Renew…” | `dockyard:ca -- rotate` | See [Renewing or deleting the CA](#renewing-or-deleting-the-ca). |
| “Delete…” | `dockyard:ca -- remove` | See [Renewing or deleting the CA](#renewing-or-deleting-the-ca). |

They all share a key, so they don't run at the same time. macOS's dialog shows up just the same from the background process: `security` opens it, not the window.

Creating the CA ends by reloading the router (`reloadQuietly()`), so every name without its own certificate answers over HTTPS right away: projects without forced HTTPS, the add-ons' consoles and the [catch-all site](../glossary.md#sitio-comodin). With the router running, Caddy restarts, because its storage changes (see [router.md](router.md#reloading-and-syncing)); stopped, only its files are written, which it reads at startup. If Caddy rejects the reload, it is a warning: the CA is already created. The result of the `ca` operation, with its warning, appears in a toast in Settings or, with the window in the background, as a system notification (see [operations.md](operations.md#when-it-finishes)).

The CA only counts as created if both the certificate and the key are there (`Certificates::caExists()`, which delegates to `CaddyConfig::hasCa()`). With a `rootCA.pem` without a key, `dockyard ca` launches mkcert, which fails saying it is missing: Dockyard doesn't delete the orphaned certificate, which macOS may already trust.

These checks are done when entering Settings, with “Check again” and when a CA operation finishes, not on every refresh.

## Renewing or deleting the CA

If the CA's key is compromised, or simply to start from scratch, it can be replaced with a new one or deleted (`Dockyard::rotateCa()` and `removeCa()`, `#[Slow]`, which delegate to `LocalCa`). Both delete all the certificates the old one signed, so they are confirmed first: in the app with a `confirm-modal` and in the terminal with the `ConfirmsDestructiveActions` question (see the [manual](../manual/https-and-domains.md#renew-or-delete-the-ca)).

```mermaid
sequenceDiagram
    participant D as Dockyard
    participant S as macOS and Firefox
    participant M as mkcert
    participant C as Caddy (caddy_data)
    D->>S: removes trust in the current CA
    D->>D: deletes rootCA.pem, its key and certs/*.pem
    D->>M: creates the new CA
    loop each project with HTTPS
        D->>M: issues its certificate
    end
    D->>C: writes the sites and reloads (restart: the CA changed)
    D->>D: recreates the running Vite services
    D->>C: deletes /data/ca-* except the new CA's folder
    D->>S: trusts the new CA (password dialog)
```

- **Renewing** (`dockyard ca rotate`) follows the diagram. If issuing fails halfway, the sites are written anyway (`finally`): without its own certificate, Caddy signs with whatever CA there is. If macOS doesn't end up trusting the new one, it is a warning: the CA already changed and it can be trusted later from Settings or with `dockyard trust`.
- **Deleting** (`dockyard ca remove`) removes trust, deletes the CA with its certificates, writes the sites and makes Caddy clean up. Projects with HTTPS are served over HTTP until a new CA is created (`dockyard ca`, or “Create CA”), which issues their certificates again when they start.
- **What Caddy stored.** Caddy signs names without their own certificate with the local CA and stores those certificates in its `caddy_data` volume, in one folder per CA (`ca-` and the first 12 characters of the SHA-1 of `rootCA.pem`, `CaddyConfig::caStorage()`). That way, a new CA never reuses what the old one signed. `Router::forgetOldCaStorage()` deletes the other folders with a throwaway container from the router stack (`compose run --rm --no-deps`), whether the router is running or not; without the volume it does nothing. If it fails, it is a warning: the CA already changed.

## Known risks

The CA's key is in `~/.dockyard` and can sign a certificate trusted by this user for any domain. What that means and why it is accepted is in the [security model](../manual/security.md#the-ca-key-is-on-the-computer).
