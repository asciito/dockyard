# Security policy

[Español](../../SECURITY.md)

## Supported versions

Only the latest published version and the `main` branch get fixes. The first one, 0.1.0, hasn't been published yet: until then, only `main`. If you use an older one, first check that the issue is still there in the latest.

## How to report an issue

Use the **“Report a vulnerability”** button in the repository's **Security** tab on GitHub. The report stays private between you and whoever maintains the project.

**Don't open a public issue** or publish the issue until there is a fix.

Include, if you can:

- which version or commit you use, and the macOS version (Dockyard only works on macOS; see the [requirements](manual/installation.md#requirements));
- the steps to reproduce it;
- what someone who exploits it achieves (reading files, running commands, gaining privileges…).

## What happens next

- We answer as soon as possible to confirm we received the report.
- If the issue is confirmed, we prepare the fix and publish a security advisory that credits you, unless you prefer to stay anonymous.

## What is in scope

Dockyard handles sensitive parts of the machine, so we are especially interested in issues in:

- the local certificate authority and the certificates it issues;
- the steps that ask for administrator privileges;
- the router (Caddy) and the ports it publishes;
- the `dockyard` CLI and the commands it runs;
- the add-ons' credentials and the files in `~/.dockyard`.

Issues in Docker images or in the user's projects are not Dockyard's.

What Dockyard protects and which risks it accepts by design (the network shared between projects, Mailpit without a password, the add-ons' credentials visible with `docker inspect`) is in the [security model](manual/security.md). What that guide gives as accepted is not an issue, unless it can be taken further than it describes.
