# Docker

Which Docker Dockyard uses: yours or a machine of its own, which engines work, how the Dockyard machine is handled, with which resources and which folders it sees, and how to switch from one to the other. It is for people choosing in the [setup assistant](../glossary.md#asistente) and for people who want to change later.

## The two modes

The [container runtime](../glossary.md#entorno-de-contenedores) has two [modes](../glossary.md#modos-del-entorno). You choose it in the setup assistant and change it in Settings → “Container runtime”.

| | With your Docker (external mode) | With the Dockyard machine (managed mode) |
|---|---|---|
| In the interface | “Use my Docker” | “Let Dockyard use its own” |
| Which Docker it uses | The one you already have: Docker Desktop, OrbStack, Rancher Desktop or your Colima | The [Dockyard machine](../glossary.md#maquina-administrada): a [Colima](../glossary.md#colima) machine of its own, which only Dockyard uses |
| What Dockyard does with it | Uses it as it is. It doesn't install it, doesn't change its resources and doesn't stop it. When it opens, it opens it if there is something to start. | Installs it with Homebrew, creates the machine and starts it, stops it, changes its resources and deletes it |
| What you see in your terminal | Dockyard's containers next to yours, in `docker ps` | Nothing of Dockyard's: not in `docker ps`, not in `colima list`, not in `docker context ls` |
| Resources | Your engine's; they are changed in it | The ones you choose (see [Resources](#resources)) |

Without a choice, Dockyard uses your Docker. It never creates a machine on its own: only when you choose it in the setup assistant.

**Which one to choose.** If you already use Docker and it gives its containers at least 2 CPUs and 4 GB of memory, your Docker is the simplest. The Dockyard machine is useful if you don't have Docker, if yours falls short or if you prefer Dockyard's things not to mix with yours. Having both at once works, but each one takes its own memory and, if yours publishes ports 80 or 443, the [router](../glossary.md#router) can't use them.

## Supported engines

With your Docker, Dockyard works with any engine that answers the `docker` command and has the **Compose** (2.24.4 or later) and **Buildx** (0.17.0 or later) plugins. If either is missing, or older, the “Your Docker” check fails (see [The checks](first-run.md#the-checks)).

Dockyard recognizes these and knows how to open them on launch, if they don't answer and there is something to start:

| Engine | What Dockyard does when it opens | Knows which folders it shares |
|---|---|---|
| Docker Desktop | Opens the app | No |
| OrbStack | Opens the app | No |
| Rancher Desktop | Opens the app | No |
| Your Colima | Starts its profile with `colima start` | Yes |
| Another one (a `DOCKER_HOST` or a custom [Docker context](../glossary.md#contexto-de-docker)) | Nothing: it waits for it | No |

Dockyard uses the active Docker context, the same one `docker context ls` marks. What it does when it opens and what happens if Docker is slow: [When Dockyard opens](everyday-use.md#when-dockyard-opens).

## The Dockyard machine

A Colima machine with the `dockyard` profile and its state inside `~/.dockyard/colima`, separate from any Colima of yours. It needs Colima 0.9.0 or later, which the setup assistant installs.

### Create

Only the setup assistant creates it: you choose it in the [Docker step](first-run.md#docker), choose its resources and, after you confirm, Dockyard installs whatever is missing and creates it at the end. If you already use your Docker, move to it from Settings (see [Switch modes](#switch-modes)): with no machine created, Settings opens the setup assistant at those steps.

### Start, stop and restart

In Settings → “Container runtime”, the “Dockyard machine” row gives its state (“Running.”, “Stopped.”) and offers “Start”, or “Restart” and “Stop”.

![Container runtime card with the Dockyard machine running, its resources and its shared folders.](../images/settings-docker.png)

1. **Mode and state** (two boxes). The header says which Docker is used, with “Change…” and “Check again”; the “Dockyard machine” row gives its state.
2. **Resources.** “CPU”, “Memory (GB)” and “Disk (GB)”, with their range (see [Resources](#resources)).
3. **“Shared folders”.** `~` with “Always” and “Add folder…” (see [Shared folders](#shared-folders)).
4. **“Restart” and “Stop”.** Restart or stop the machine.

- **Stop** asks for confirmation: “The projects, the add-ons and the router stop, and then the machine. Opening Dockyard starts it again.”
- **Quitting Dockyard doesn't stop it.** When you quit, the containers stop, but the machine keeps running, so when you open Dockyard again Docker already answers. In exchange, its memory stays in use with the app closed. If you want to free it, “Stop” before quitting.
- **Opening Dockyard always starts it**, also after restarting the Mac or stopping it by hand.
- **If it stops on its own** with the app open, Dockyard starts it again once and starts again what was running. If it can't, see [The Dockyard machine doesn't start](troubleshooting.md#the-dockyard-machine-does-not-start).
- **The `dockyard` command never starts it.** With it stopped, for example, `dockyard up` fails and tells you to open Dockyard.

### Delete

It can only be deleted while using your Docker: first move to “Use my Docker” (see [Switch modes](#switch-modes)). The card then shows “Dockyard machine: It exists, but it is not used.” with “Delete…”. It asks for confirmation, because its containers, its images and its volumes are deleted, along with the data of the add-ons that lived in it. It can't be undone.

### From the terminal

The `dockyard` command's subcommands (`up`, `shell`, `logs`…) use the machine without you doing anything. If you want to see its containers with `docker`, point at its socket:

```bash
DOCKER_HOST=unix://$HOME/.dockyard/colima/dockyard/docker.sock docker ps
```

### Images for Intel

If macOS has Rosetta installed, the machine uses it for images that only exist for Intel, which run at nearly native speed. Without Rosetta, Colima emulates them, much more slowly. Dockyard doesn't install Rosetta; if you need it, install it and restart the machine from Settings:

```bash
softwareupdate --install-rosetta
```

## Resources

Only with the Dockyard machine: the cores, memory and disk it has. They are chosen in the setup assistant, before creating it, and changed in Settings → “Container runtime”. With your Docker, resources are changed in your engine; Dockyard only warns if it has fewer than 2 CPUs or 4 GB of memory.

![Resources step of the setup assistant: CPU, memory and disk of the Dockyard machine.](../images/onboarding-resources.png)

1. **“CPU”.** The machine's cores; below, your Mac's range.
2. **“Memory (GB)”.** The machine's memory.
3. **“Disk (GB)”.** The machine's disk; afterwards it can only grow.
4. **The memory warning.** It shows up when the memory goes over half of the Mac's.

| | Proposed | Minimum | Maximum |
|---|---|---|---|
| CPU | Half the Mac's cores, 2 at the least | 2 | The Mac's cores |
| Memory (GB) | 4, or the maximum if that is less | 2 | The Mac's memory minus 2 GB |
| Disk (GB) | 100, or the maximum if that is less | 20 or, on a machine already created, the one it already has | The free space on the disk where `~/.dockyard` is or, if larger, what the machine already has |

- **The Mac needs a minimum.** With fewer than 2 cores, 4 GB of memory or 20 GB of free disk, the setup assistant only offers “Use my Docker” and explains it: “This Mac cannot run the Dockyard machine: it needs at least 2 cores, 4 GB of memory and 20 GB of free disk. Use your own Docker instead.”
- **Each field gives its range** on your Mac (“Between 2 and 8.”). A value outside it marks the field with “Must be between 2 and 8.” and doesn't let you go on; one that isn't a whole number, with “Write a whole number.”.
- **Going on with what is proposed is fine.** You don't need to understand the fields to finish.
- **The disk only grows.** Colima doesn't let you shrink it: choose with your images and volumes in mind. To have a smaller one you have to delete the machine and create another.
- **More than half the Mac's memory** works, but warns: “More than half the memory of this Mac: macOS and your apps will have less while the machine runs.”

**Changing them.** In Settings → “Container runtime”, with the machine in use, change the fields and click “Apply…”, which is only enabled if something changed. It asks for confirmation, because the machine restarts with the new values: the projects, the add-ons and the router stop and start again. If the machine doesn't start with them (more memory than the Mac can give at that moment, for example), it goes back to the previous ones and says so.

## Shared folders

Containers only see the Mac folders the engine shares. A project outside them would start with its folder empty inside the container, so Dockyard:

- when **adding it**, warns and registers it anyway: “Docker cannot see <folder>: it is not among the folders its engine shares, so the containers would find it empty. Move the project into your home folder, or share that folder in the settings of the engine.”;
- when **starting it**, refuses with that same reason.

**With the Dockyard machine**, Settings → “Container runtime” → “Shared folders” lists them:

- Your home folder (`~`) is always shared and carries “Always”: it can't be removed.
- “Add folder…” shares another one, for example an external disk with projects. A folder already inside another one on the list isn't added (“<folder> is already shared.”). “Remove” stops sharing an added one.
- Changes are applied with “Apply…”, which restarts the machine, like the resources.

**With your Docker**, folders are shared in your engine's settings. Dockyard only knows which ones a Colima of yours shares (the ones in its configuration or, if it has none, your home folder). With Docker Desktop, OrbStack or Rancher Desktop it doesn't know, so it doesn't warn: if a project outside your home folder starts empty, share it in your engine.

## Switch modes

In Settings → “Container runtime”, “Change…” opens “Which Docker does Dockyard use?” with the two options. Choose the other one and click “Change”.

- **Before switching, it warns:** “Everything running in the Docker you leave stops. Containers and volumes do not move from one Docker to the other: your projects are created again in the new one, and the add-ons’ data starts empty.” If you want to keep an add-on's data, make a copy first (see [Backing up](data-and-backup.md#backing-up)).
- **What is registered stays.** Your projects and add-ons stay in Dockyard; when you start them, they are created in the new Docker.
- **To the Dockyard machine without having created it**, Settings opens the setup assistant at the Docker step to choose its resources and install whatever is missing.
- **To the machine, already created**, Dockyard starts it. **To your Docker**, it stops it and leaves it created, unused, until you delete it (see [Delete](#delete)).
- The mode only changes if everything finishes well. Meanwhile, the card shows the log of what it is doing.

The `dockyard` command doesn't switch modes or manage the machine: all of this is done from the app.

How it works inside: [container-environment.md](../architecture/container-environment.md).
