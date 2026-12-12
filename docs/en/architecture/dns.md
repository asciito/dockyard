# DNS: how `*.localhost` resolves

Why Dockyard has no DNS server and doesn't touch the system's resolver configuration, which names it serves and what happens with those names inside the containers. It is for whoever touches [`LocalDomain`](../../../app/Dockyard/Support/LocalDomain.php) and for whoever is investigating why a domain doesn't open.

What people using the app see and can change is in the manual: [HTTPS and domains](../manual/https-and-domains.md).

## Only `.localhost`

Everything is served on `.localhost` and the [TLD](../glossary.md#tld) can't be changed. That domain is reserved for the machine itself: macOS and browsers resolve any `*.localhost` to the [loopback](../glossary.md#loopback) address on their own. That's why Dockyard doesn't need:

- a DNS server or a container that acts as one;
- resolver files (`/etc/resolver`) or entries in `/etc/hosts`;
- administrator permissions for any of this.

[`LocalDomain`](../../../app/Dockyard/Support/LocalDomain.php) gathers what depends on the domain:

- `LocalDomain::TLD` is `localhost`, and `LocalDomain::for()` builds the name: `shop` → `shop.localhost`.
- `LocalDomain::isUrl()` says whether an address is `http` or `https` on `localhost` or one of its subdomains, without a user or password. They are the only ones the app opens on its own (see the [security model](../manual/security.md#what-the-window-can-open)).

## The names

Which name leads to what is in the [manual](../manual/https-and-domains.md#the-localhost-domains). Inside, each name is a Caddy [site](../glossary.md#sitio):

- `<slug>.localhost` and its wildcard, the [project](../glossary.md#proyecto)'s site, which leads to the web [service](../glossary.md#servicio) except for the `dockyard.host` subdomains (see [compose.md](compose.md#extra-subdomains));
- `<name>.localhost`, the one for an [add-on](../glossary.md#complemento)'s [web console](../glossary.md#consola-web) (see [add-ons.md](add-ons.md#web-consoles));
- any other `*.localhost`, the [router](../glossary.md#router)'s [catch-all site](../glossary.md#sitio-comodin), with the “project not registered” page.

Projects and add-ons share the `<x>.localhost` names and the [shared network](../glossary.md#red-compartida)'s aliases, so a name can't belong to both at once (see [projects.md](projects.md#the-slug)).

If the router's ports aren't the default ones, the addresses carry the port: `Dockyard::url()` adds it.

## IPv4 and IPv6

Browsers may resolve `*.localhost` to `127.0.0.1` and to `::1`. The router publishes its ports on both addresses (see [router.md](router.md#the-stack)), so either one gets there. With [Colima](../glossary.md#colima) only IPv4 is forwarded to the Mac; if one address fails, the browser tries the other.

That only holds when nobody answers on the other address. The [Vite](../glossary.md#vite) port is published on `127.0.0.1` and, with Colima, the Mac's `[::1]` isn't opened even if it is published. If another process on the machine listens on `[::1]` with the same port (an `npm run dev` outside Docker, or Dockyard's own Vite with `composer native:dev`), the browser tries `::1` first, connects to that process and, with HTTPS, fails with a TLS error. Dockyard avoids it in three ways:

- `Host::portInUse()` tries `127.0.0.1` and `[::1]`, so the Vite port of a generated compose file, and the add-ons' ports, skip one taken on either;
- the Vite port of a generated compose file starts at 15173, far from the 5173 any Vite on the machine takes (see [compose.md](compose.md#generated-compose));
- after the `up -d`, `start()` leaves a [warning](operations.md#warnings), without failing, for each port that a `dockyard.vite` service publishes only on `127.0.0.1` and on whose `[::1]` something answers.

A port published on all addresses isn't checked: with Docker Desktop, what answers on `[::1]` would be Docker itself and the warning would always fire. With Colima, that case goes without a warning.

## Checking it

`Host::resolves()` checks that `dockyard-check.localhost` resolves to `127.0.0.1` (with `gethostbyname`, IPv4 only). It is the `CheckId::Dns` [environment check](../glossary.md#comprobacion-de-entorno), which Settings shows in the “.localhost names” row; if it doesn't resolve, it marks it with a warning.

Settings does it on entering and when pressing “Check again”, not on every refresh (see [interface.md](interface.md#how-much-a-render-costs)). The [first-run wizard](../glossary.md#asistente) shows it too.

## Inside the containers

From a container, `shop.localhost` doesn't reach the router: depending on the image, it either doesn't resolve or points to the container itself. Between containers, the shared network's [network aliases](../glossary.md#alias-de-red) are used: `shop` for the web service, `shop-<label>` for an [extra subdomain](../glossary.md#subdominio-extra) and the add-on's name for an add-on (see [compose.md](compose.md#the-dockyard-override)).

Dockyard takes this into account in two places:

- **[Vite](../glossary.md#vite)** gets `extra_hosts: <domain>:0.0.0.0` when the project has HTTPS: it listens on the host of `APP_URL`, and that way it listens on all interfaces (see [compose.md](compose.md#the-dockyard-override)).
- **[Thumbnail](../glossary.md#miniatura) capture**: Chromium resolves `*.localhost` to its own loopback, so the script forwards those ports to the router (see [thumbnails.md](thumbnails.md#the-capture)).

## Other computers on the network

With `expose_to_network`, the router listens on all interfaces, but another computer resolves `shop.localhost` to itself: it has to connect to the Mac's IP sending `shop.localhost` in the `Host` header, because Caddy chooses the site by that name. How to do it is in the [manual](../manual/https-and-domains.md#from-other-computers).
