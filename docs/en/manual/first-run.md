# First run

What the [setup assistant](../glossary.md#asistente) that appears the first time you open Dockyard does, what it installs depending on the Docker you choose and what each check means. It is for people who have just [installed](installation.md) Dockyard and for people who want to know why a check shows up red or yellow.

## What the assistant does

The first time you open Dockyard, the window shows the “Set up Dockyard” assistant instead of your projects. In a few steps, it:

- checks which Docker the Mac has and lets you choose which one Dockyard uses;
- if you choose the Dockyard machine, lets you say which resources it is created with;
- shows you the exact list of what is missing and installs it with Homebrew when you accept;
- checks the rest: ports, `.localhost` names, the [local CA](../glossary.md#ca-local) and the `dockyard` command.

You don't have to open a terminal. Nothing is installed without your confirmation, and the administrator password, when needed, is asked for by macOS, not by Dockyard. Until you finish it, the window always leads to the assistant; the menu bar works as usual.

## Step by step

A step indicator at the side (or on top, in a narrow window) says where you are. Steps already done take you back to them, and going back doesn't undo anything.

### Welcome

“Welcome to Dockyard”. Click “Get started”: Dockyard checks the Mac (“Checking this Mac…”).

![Welcome screen of the setup assistant with the Get started button.](../images/onboarding-welcome.png)

1. **“Get started”.** Checks the Mac and moves to the first step.

### Docker

“Which Docker does Dockyard use?”. Two options, depending on what it found:

![Docker step of the assistant: “Which Docker does Dockyard use?” with its two options.](../images/onboarding-docker.png)

1. **Step indicator.** “Step 1 of 4”: Docker, Share, Install and Checks, with the state of each one.
2. **“Use my Docker”.** Chosen beforehand when your Docker answers; its description gives its CPUs and its memory.
3. **“Let Dockyard use its own”.** The Dockyard machine.
4. **“Continue”.** Moves to the next step with the chosen option.

- **“Use my Docker”**: Docker Desktop, OrbStack, Rancher Desktop or your Colima, as they are. Dockyard only installs mkcert.
- **“Let Dockyard use its own”**: a [Colima](../glossary.md#colima) machine of its own, which only Dockyard uses. It is installed with Homebrew.

| What it finds | What it offers |
|---|---|
| A Docker that answers and has Compose and Buildx | Both, with “Use my Docker” chosen. It gives its cores and its memory and, if it has fewer than 2 CPUs or 4 GB, warns that it falls short for a project with its database. |
| Docker, but it doesn't answer | Both, with neither chosen: start it and choose “Use my Docker”, or let Dockyard use its own. |
| No Docker | Only the Dockyard machine. |
| A Mac that doesn't reach the machine's minimum | Only “Use my Docker”, with the reason. |

If you have Docker and choose the Dockyard machine, the assistant warns: “You will have two Docker engines at once: each one takes its memory, and if yours uses ports 80 or 443, the router cannot use them.”

What each mode is, which engines work and how to switch modes later: [Docker](docker.md).

### Resources

Only with the Dockyard machine. “Resources of the machine”: CPU, memory and disk, with the proposed value already filled in and your Mac's range under each field. You can go on with what is proposed. The values, the limits and how to change them later are in [Resources](docker.md#resources).

### Share

“Will you share projects on the internet?”. Choose which tunnels Dockyard installs to [share a project](projects.md#share-on-the-internet): Cloudflare Tunnel, ngrok, both or neither. It is optional.

![Share step of the assistant: Cloudflare Tunnel and ngrok, to choose one, both or neither.](../images/onboarding-sharing.png)

1. **“Tunnels”.** One that is already on your Mac shows ticked, with “Already installed.”
2. **“Continue”.** Goes on to Install with what you chose. It also goes on with none ticked.

With one installed, Dockyard always shares with it; with both, you choose each time you share.

### Install

“Something is missing” lists, in red, what is needed and isn't there. If nothing is missing, the step stays as “Skipped” and the assistant moves on to the checks.

![Install step of the assistant: what is missing, with the Install… button.](../images/onboarding-install.png)

1. **What is missing.** What Dockyard will install; here, Homebrew, mkcert and the chosen tunnel.
2. **“Install…”.** Shows the plan and asks for confirmation before installing anything.
3. **“Change Docker”.** Goes back to the Docker step.

1. “Install…” opens “Install what is missing?” with what Dockyard will do, in order. For example:
   1. “Install Homebrew from its official package. macOS asks for an administrator password.”
   2. “Install with Homebrew: colima, docker, docker-compose, docker-buildx, mkcert, nss.”
   3. “Create the Dockyard machine with 4 CPUs, 4 GB of memory and 100 GB of disk, and start it.”
2. “Install” sets it going. The step changes to “Installing”, with the current step (“Step 2 of 3: …”) and the live log below. The tunnels go last: if one fails, the rest is already installed.
3. “Cancel installation” stops it after you confirm. What was already installed stays.
4. If something fails, the step says “Could not install” with the reason. “Retry” installs only what is still missing; “Back” returns to the list. What to look at: [Could not install](troubleshooting.md#could-not-install).

What Dockyard can't install for you, such as a Docker of yours without Compose, has “Check again” in its row: fix it and click it. “Change Docker” goes back to the Docker step.

### Checks

“Almost ready” lists all the checks that apply to your mode, including the ones that pass. Whatever stays yellow doesn't stop you from using Dockyard: you can fix it with each row's buttons (“Create CA”, “Trust…”, “Install…” for the `dockyard` command) or later, in Settings.

This screenshot is of the assistant opened again, with nothing to install: that is why the indicator marks Install as “Skipped”.

![Last step of the assistant, with the checks: all correct except the dockyard command.](../images/onboarding-checks.png)

1. **A check that passes.** “Local certificate authority”, in green.
2. **A warning with its fix.** “dockyard command”, in yellow, with “Install…”.
3. **“Finish”.** Closes the assistant.

“Finish” records that the assistant was completed, opens your projects and starts the [router](../glossary.md#router) and whatever you marked to start when Dockyard opens. The assistant doesn't come back on its own, unless something essential is missing when Dockyard opens (see [The checks](#the-checks)).

## What gets installed in each mode

Dockyard installs with Homebrew only what is missing, from a fixed list of [formulae](../glossary.md#formula-de-homebrew):

| Mode | What Dockyard installs |
|---|---|
| With your Docker | Homebrew, if it isn't there, and `mkcert` and `nss` for the certificates |
| With the Dockyard machine | Homebrew, if it isn't there, `colima`, `docker`, `docker-compose`, `docker-buildx`, `mkcert` and `nss`, and it creates the machine with the resources you choose |
| With either, if you choose them in the [Share](#share) step | `cloudflared`, `ngrok` or both |

- **Homebrew** is installed with the official package of its latest version. macOS installs it only if Apple notarized it, after asking for the administrator password.
- **[mkcert](../glossary.md#mkcert)** issues the certificates; **[nss](../glossary.md#nss)** makes Firefox trust the local CA.
- **With your Docker**, Dockyard doesn't install, update or reconfigure your Docker.
- **Minimum versions.** Dockyard needs Compose 2.24.4, Buildx 0.17.0, Colima 0.9.0 and mkcert 1.4.4 or later. If a formula on the list is older, the plan updates it, even if you installed it yourself, and says so before you accept: “Update with Homebrew, to the version Dockyard needs: …”. If it is your Docker that brings an old Compose or Buildx, Dockyard doesn't touch it: update it yourself or use the Dockyard machine.
- **Updating later.** Dockyard writes down in `~/.dockyard/homebrew.json` the formulae it installed itself. Settings → “Environment” → “Update tools…” updates only those; what you installed on your own doesn't change. With the Dockyard machine, updating Colima may restart it: whatever is running stops and starts again.

To remove it all, see [Uninstall](installation.md#uninstall).

## The checks

The [environment checks](../glossary.md#comprobacion-de-entorno) are the same in the assistant, in Settings → “Environment” and in `dockyard doctor`, in this order. Each one applies to one mode or to both ([environment modes](../glossary.md#modos-del-entorno)); the ones that don't apply are not shown.

| Check | Mode | What is expected | If it isn't met |
|---|---|---|---|
| Your Docker | Your Docker | The `docker` command, with Compose and Buildx at the minimum version | Fails. Install or update your Docker, or move to the Dockyard machine. |
| Resources of your Docker | Your Docker | At least 2 CPUs and 4 GB of memory for the containers | Warning, with the option to move to the Dockyard machine. It is known when Docker answers. |
| Homebrew | Both | Installed | Fails. Dockyard installs it with its official package; macOS asks for the password. |
| Tools of the Dockyard machine | Dockyard machine | `colima`, `docker`, `docker-compose` and `docker-buildx`, installed with Homebrew and up to date | Fails. Dockyard installs or updates them. |
| mkcert | Both | `mkcert` and `nss`, installed with Homebrew | Fails. Dockyard installs or updates them. |
| Dockyard machine | Dockyard machine | Created; gives its CPUs, memory and disk | Fails. Dockyard creates it with the chosen resources. |
| Docker running | Both | Your Docker answers, or the Dockyard machine is running | With your Docker, start it yourself. With the machine, Dockyard starts it or, if it doesn't exist, creates it. |
| Router ports | Both | 80 and 443 (or the ones you chose) free, or used by the router | Warning, with the program that holds each port and its PID. Use other ports in Settings → “Preferences” (“Change ports” in the “Environment” card). |
| .localhost names | Both | The system resolves `*.localhost` to `127.0.0.1`, without touching `/etc/hosts` | Warning. Dockyard can't fix it: see [`*.localhost` doesn't resolve](troubleshooting.md#localhost-does-not-resolve). |
| Local certificate authority | Both | Created and trusted by macOS | Warning. “Create CA” creates it; “Trust…” asks macOS to trust it, with its own dialog. See [The local CA and trust](https-and-domains.md#the-local-ca-and-trust). |
| dockyard command | Both | Installed in `/usr/local/bin/dockyard` and from this app | Warning. “Install…” installs it; “Reinstall…” replaces it if it is from another version or points to a moved app. See [Installing the command](cli.md#installing-the-command). |

**What stops you from going on.** The ones that fail (in red) are fixed in the Install step, and the assistant doesn't go on until they pass: your Docker, Homebrew, the tools, mkcert and the machine. “Docker running” is shown in the last step and doesn't stop you from finishing. Warnings (in yellow) never stop anything.

**When Dockyard opens**, before starting anything, the essential ones are repeated: with your Docker, “Your Docker”; with the Dockyard machine, its tools and that the machine exists. If any of them fails, Dockyard doesn't start anything and opens the assistant at that check, even if you had already finished it (see [The assistant appears when Dockyard opens](troubleshooting.md#the-assistant-appears-when-dockyard-opens)).

## Open the assistant again

Settings → “Environment” → “Open the assistant”. Opened again, it doesn't ask for the mode: it starts with whatever is missing and, if nothing is missing, goes straight to “Almost ready”. To install a tunnel, click “Share” in the step indicator. The mode is changed in Settings (see [Switch modes](docker.md#switch-modes)).

It also opens on its own in two cases: when something essential is missing when Dockyard opens, and when you move to the Dockyard machine from Settings without having created it (“Create the machine…” or “Change…”), to choose its resources and install whatever is needed.

## `dockyard doctor`

From the terminal, `dockyard doctor` runs the same checks, with the same states:

```bash
dockyard doctor
dockyard doctor --json
```

- It gives the mode, the state of the Dockyard machine if you use it and each check with its mark: `✓` passes, `!` warning, `✗` fails, `–` doesn't apply. Like the whole CLI, in English.
- **It only reads.** If something fails, it ends with “Dockyard lacks something it needs. Open Dockyard to fix it: Settings → Environment.”: installing and creating the machine is only done from the app.
- **Exit code:** 1 if any check fails; 0 if everything passes or there are only warnings. Useful in a script.
- `--json` gives the same in JSON: `mode`, `machine`, `ready`, the `checks` list, `edited_stubs` and `node_as_root`.
- If you edited any [container definition](customization.md#the-container-definitions), it says which ones: Dockyard doesn't update them.
- If a service of your projects runs Node as `root` in the project folder, it says which one: npm and Composer can [lack permission](troubleshooting.md#npm-or-composer-has-no-permission).

More CLI subcommands: [CLI](cli.md#subcommands).

How the check on opening and the machine's recovery work inside: [lifecycle.md](../architecture/lifecycle.md).
