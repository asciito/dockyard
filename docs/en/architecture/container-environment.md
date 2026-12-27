# Container runtime

Which Docker Dockyard uses and how it gets it going: the user's or a [Colima](../glossary.md#colima) machine of its own, with its resources and its shared folders, and how Docker is opened when the app starts and it does not answer. It is for whoever touches [app/Dockyard/Runtime](../../../app/Dockyard/Runtime) or `dockyard:runtime`, and for whoever investigates why Dockyard does not see a Docker that does work in the terminal.

What the user sees and can change (the modes, the supported engines, the resources, the shared folders and how to change mode) is in the manual: [docker.md](../manual/docker.md).

## The two modes

The [container runtime](../glossary.md#entorno-de-contenedores) is the only thing in Dockyard that has two versions; since Dockyard only works on macOS, nothing else changes depending on the system. Both fulfill the [`ContainerRuntime`](../../../app/Dockyard/Runtime/ContainerRuntime.php) contract:

| | [External mode](../glossary.md#modos-del-entorno) | [Managed mode](../glossary.md#modos-del-entorno) |
|---|---|---|
| Which Docker it uses | The user's: Docker Desktop, OrbStack, Rancher Desktop or a Colima of their own. | The [Dockyard machine](../glossary.md#maquina-administrada): a Colima with the `dockyard` profile. |
| Class | [`ExternalDocker`](../../../app/Dockyard/Runtime/ExternalDocker.php) | [`ManagedColima`](../../../app/Dockyard/Runtime/ManagedColima.php) |
| What Dockyard does with it | Uses it. It does not install it, stop it or change its resources. It only opens it when the app starts, if there is something to start. | Creates it, starts it, stops it, restarts it and deletes it. |
| How `docker` reaches it | As the user's `docker` CLI finds it: their context, their `DOCKER_HOST`. | With `DOCKER_HOST` pointing to the machine's socket and Dockyard's `DOCKER_CONFIG`, without the user's `DOCKER_CONTEXT`. |
| What the user sees in their terminal | Dockyard's containers, next to their own. | Nothing of Dockyard's: not in `docker ps`, nor in `colima list`, nor in `docker context ls`. |

**Who decides the mode.** `config.json`, key `runtime`: `external` or `managed`. Without a choice it is `external`. Only `create` (switches to `managed`), `use` (the one requested) and `delete` (goes back to `external`) change it; the Settings form does not touch it. Dockyard never creates a machine on its own: the mode is chosen in the [first-run assistant](../glossary.md#asistente), which installs what is missing and creates the machine, and it is changed in Settings.

**Who asks for it.** [`Runtimes`](../../../app/Dockyard/Runtime/Runtimes.php) gives the runtime in use (`current()`) reading `config.json` every time, because creating or deleting the machine changes the mode with the supervisor running. [`Docker`](../../../app/Dockyard/Docker/Docker.php) asks it on every call for the variables of `dockerEnvironment()` and adds them to the environment it already filters (see [overview.md](overview.md#docker)). A variable set to `false` is removed from the environment the process inherits. That way it works the same in the app, in the operations and in the CLI.

```mermaid
flowchart LR
    D[Docker] -->|"dockerEnvironment()"| R[Runtimes::current]
    R -->|"runtime: external"| E[ExternalDocker]
    R -->|"runtime: managed"| M[ManagedColima]
    E --> U["The user's Docker<br>(their context)"]
    M --> S["~/.dockyard/colima/dockyard/docker.sock"]
```

## External mode

`ExternalDocker` manages nothing. What it knows about the user's Docker comes from their configuration, without launching processes, thanks to [`DockerContext`](../../../app/Dockyard/Runtime/DockerContext.php), which reads the user's `~/.docker/config.json` (or the one in their `DOCKER_CONFIG`), their `DOCKER_CONTEXT` and their `DOCKER_HOST`:

- **Whether it can be used** (`isUsable()`): it answers and has the Compose and Buildx plugins. Finding one never changes the saved mode.
- **How much it has** (`capacity()`): the cores and the memory it gives its containers, from `docker info`. The assistant will use it to propose a mode.
- **Which engine it is** (`DockerContext::engine()`): by the folder of the socket of the context in use (`~/.docker/run` is Docker Desktop, `~/.orbstack` OrbStack, `~/.rd` Rancher Desktop and the folder of a Colima profile, Colima) and, if not, by the context's name (`desktop-linux`, `orbstack`, `rancher-desktop`). A plain `/var/run/docker.sock` could belong to any of them: it is not recognized.
- **Which folders it shares** (`sharedFolders()`): it is only known for a Colima of the user's, from the `mounts` of its `colima.yaml` (with none, Colima mounts the home). Docker Desktop, OrbStack and Rancher Desktop keep theirs where Dockyard does not read it, so their answer is “unknown” and there is no warning.
- **Whether it reports the files that change on the Mac** (`reportsFileChanges()`): a Colima of the user's, only with `mountInotify: true` in its `colima.yaml`, which is off by default. The other engines are taken to do it. Without that notice, the [override](compose.md#the-dockyard-override) makes Vite look at the files (point 8). The Dockyard machine is created without `--mount-inotify`, so it doesn't report them either.

`isUsable()` and `capacity()` ask through a `Docker` of their own, always about the user's Docker and without the status the supervisor publishes: the shared `Docker` follows the mode in use, and in managed mode Dockyard's machine would answer.

## Managed mode

The Dockyard machine is a Colima with the `dockyard` profile and its state inside the [Dockyard home](../glossary.md#home-de-dockyard). Every call to `colima` carries:

| Variable | Value | Why |
|---|---|---|
| `COLIMA_HOME` | `~/.dockyard/colima` | It separates it from the user's Colimas. |
| `LIMA_HOME` | `~/.dockyard/colima/_lima` | Without it, `colima list` still sees the user's machines even if `COLIMA_HOME` changes. |
| `DOCKER_CONFIG` | `~/.dockyard/docker` | The context Colima adds does not reach the user's `~/.docker`. It carries `cliPluginsExtraDirs` with the folder where Homebrew puts Compose and Buildx, which `docker` does not look at on its own. |
| `DOCKER_HOST`, `DOCKER_CONTEXT` | Removed | The user's would point `docker` at another engine. |
| `PATH` | The search paths (`dockyard.search_paths`) and the system's | The app opened from the Finder does not have the shell's `PATH`, and Colima calls `limactl` and `docker` by name. |

The Colima binary is found by [`ColimaBinary`](../../../app/Dockyard/Runtime/ColimaBinary.php): `DOCKYARD_COLIMA_BINARY` (`dockyard.machine.colima_binary`) or the search paths, like `docker`.

### How it is created

`colima start dockyard` with these options, confirmed with `colima start --help` of Colima 0.10.3. They are passed on every start, also those that cannot change once the machine is created (the machine type and the mount type):

| Option | Value | Why |
|---|---|---|
| `--runtime` | `docker` | It is the only engine Dockyard uses. |
| `--arch` | `aarch64` | Dockyard only works on Apple silicon. |
| `--vm-type`, `--mount-type` | `vz`, `virtiofs` | Apple's virtualization and its mount, the fast ones. With macOS 15 they are always there. |
| `--vz-rosetta` | Only if macOS already has Rosetta (`Hardware::hasRosetta()`), and it is decided on every start | An Intel-only image runs at almost native speed with Rosetta; without it, Colima emulates it. Dockyard does not install Rosetta. |
| `--cpus`, `--memory`, `--disk` | The [resources](#resources) | Colima's defaults (2 CPUs and 2 GB) fall short for a project with its database. |
| `--mount <folder>:w` | The user's home and, if it is outside it, the Dockyard home (`DOCKYARD_HOME`) | With `--mount`, Colima stops mounting the home, so it goes in the list. Without the Dockyard home, the router would not see its own files. |
| `--activate=false`, `--ssh-config=false` | | By default, Colima makes itself Docker's active context and adds the machine to `~/.ssh/config`. Dockyard touches neither of the two. |

`docker` reaches the machine through its socket, `~/.dockyard/colima/dockyard/docker.sock`, which `ManagedColima::dockerEnvironment()` passes in `DOCKER_HOST`.

### What you can do with it

All actions go through the internal command `dockyard:runtime {action}` ([RuntimeCommand](../../../app/Console/Commands/RuntimeCommand.php)) and run as the `runtime` [operation](operations.md): one at a time, with its log, and they can be cancelled. In `Dockyard`, they are the methods of [ManagesRuntime](../../../app/Dockyard/Concerns/ManagesRuntime.php), marked as slow.

| Action | What it does |
|---|---|
| `status` (no action) | The mode, the shared folders and, in managed mode, the machine's state and resources (`colima list --json`). It only reads. |
| `create` | Checks the resources, creates the machine and starts it. Only then does it save `runtime: managed`, the resources and the folders in `config.json`. If Colima fails or does not finish in time, it saves nothing and deletes what it left halfway. It only goes ahead when Colima says there is no machine: if it does not answer (`colima list` fails or does not finish in time), the machine may exist with images, volumes and add-on databases, so it fails without starting or deleting anything, and the assistant's plan does not include creating it while Colima is installed with Homebrew. |
| `start` | Starts the machine with the values in `config.json`. Colima returns when its Docker answers. It fails if the machine was deleted outside Dockyard. |
| `stop` | First stops projects, [add-ons](../glossary.md#complemento) and [router](../glossary.md#router) (the [teardown](lifecycle.md#teardown)), then the machine, and leaves the `state/_machine-stopped` marker. |
| `restart` | `stop` and `start`. |
| `recover` | Starts the machine after a drop and starts again what was running (see [lifecycle.md](lifecycle.md#if-the-dockyard-machine-stops)). |
| `configure` | Changes the [resources](#resources) and the shared folders (`--mount`, one per folder; the fixed ones always go; without any `--mount` it keeps the ones it shares, so the app sends the fixed ones to leave only those). A folder that is not a full path or that has a `:`, or a new one that does not exist (one it already shares may be on an unplugged disk), is refused before the teardown: nothing stops. It notes what is running, does the teardown, stops the machine and starts it with the new values; only then does it save them. If it does not boot with them, or `colima start` does not finish in time, it starts it with the previous ones and fails saying whether it came back or was left stopped because it did not boot with them either; after a timeout, the failure includes it. In every case it removes the `state/_machine-stopped` marker. Whether it goes back or not, it starts again what it noted (`MachineRecovery::startAgain()`). |
| `use --mode=` | Changes mode: it does the teardown on the Docker being left, stops the machine when leaving it or starts it when going back to it, and only then saves the mode. Switching to a machine that does not exist is rejected: the assistant creates it. |
| `delete` | Deletes the machine with its containers, images and volumes, forgets its values and goes back to external mode. In external mode it deletes the one left created and unused. |

- **No subcommand in the CLI.** `dockyard runtime` is an unknown subcommand: the runtime is only managed from the app. No CLI subcommand starts Docker or the machine.
- **Quitting does not stop it:** the two ways of quitting do the usual teardown and do not call `stop`. What that means for the user, and how it is handled from Settings, is in [docker.md](../manual/docker.md#the-dockyard-machine).
- **Stopped on purpose.** The `stop` marker says it did not go down, so that the supervisor does not recover it; `start` and `create` delete it.

### Resources

The [`Resources`](../../../app/Dockyard/Runtime/Resources.php) value object keeps the CPU, the memory and the disk (in GB) and validates them; [`Hardware`](../../../app/Dockyard/Host/Hardware.php) says how much the Mac has (`sysctl` for the cores and the memory, `disk_free_space()` for the free disk of the Dockyard home's volume).

The proposed values, the minimums and the caps, and what happens on a Mac that falls short, are in [docker.md](../manual/docker.md#resources). `Resources::proposed()` computes the proposed ones, `Resources::assertEnough()` rejects a Mac that does not reach the minimums and the constructor rejects a disk smaller than the current one, because Colima does not allow shrinking it.

- **What is wanted and what there is.** What is wanted is in `config.json` (`machine.cpu`, `machine.memory`, `machine.disk`, `machine.mounts`) and `start` passes it to Colima on every start; what there is is read from `colima list`. On a machine already created they are changed with `configure`.
- **Fixed folders.** The user's home and, if it is outside it, Dockyard's are always shared (`ManagedColima::fixedFolders()`): `configure` adds them even if they are not requested, and Settings does not let you remove them.

### The build cache

Docker keeps what it downloads and the result of each build step so as not to repeat them, and on a machine with a 100 GB disk it lets that grow to about 74. In the Dockyard machine, the supervisor deletes what no build used in the last seven days: [`BuildCacheSchedule`](../../../app/Desktop/Supervision/BuildCacheSchedule.php) launches `docker buildx prune --builder default --force --filter until=168h` (`Dockyard::startCleaningBuildCache()`).

- **When.** Once a day and never sooner than ten minutes after the app opens, so as not to compete with what starts then. While Docker does not answer, it waits for it to come back.
- **Without blocking.** It is a separate process that the supervisor collects in a later *tick*. If it fails, it goes to the log and is tried the next day.
- **What is lost.** Nothing that is running: images and volumes are not touched. A project that isn't built for a week takes longer on its next build.
- **Only in managed mode.** In the user's Docker the cache is also that of their own builds and cannot be told apart, so Dockyard never cleans it. How to do it by hand is in the [manual](../manual/troubleshooting.md#docker-takes-a-lot-of-disk).

## Folders Docker does not see

A project outside the folders the engine shares would start with an empty folder inside the container. `Runtimes::sees()` compares the folder with `sharedFolders()`, with the paths normalized; if the runtime does not say what it shares, it returns that it does see it. What registering and starting do with a folder it does not see is in [docker.md](../manual/docker.md#shared-folders).

## Docker not answering

`Docker::ensureAvailable()` checks that Docker answers before starting a project, and its error depends on the mode (`notAnswering()`): in external mode, to start Docker Desktop, OrbStack or Colima; in managed mode, that the Dockyard machine is stopped and that it is started by opening the app. In the windows, the `docker-callout` notice says the same and, in managed mode, offers “Start”.

## Waking Docker when the app opens

When the app starts and Docker does not answer, the `launch` operation wakes it before starting anything (the full startup is in [lifecycle.md](lifecycle.md#automatic-startup)). `Runtimes::wake()`:

1. If Docker already answers, it does nothing.
2. Reports the step (`wakingMessage()`: “Opening Docker Desktop…”, “Starting the Dockyard machine…”) and calls `wake()` of the runtime in use.
3. Reports “Waiting for Docker…” and waits with `Docker::waitUntilAvailable()`, which asks every 2 seconds, at most `dockyard.launch.docker_timeout`. If it times out, it fails: “Docker did not answer within :minutes minutes.” (how long and how it looks, in [Everyday use](../manual/everyday-use.md#when-dockyard-opens)). With Colima, the user's or Dockyard's, `colima start` already returns when Docker answers, with its own limit.

What `wake()` does depending on the engine:

| Engine | How it is opened | Returns |
|---|---|---|
| Docker Desktop | `open -ga Docker` (`Host::openInBackground()`) | At once: Dockyard waits |
| OrbStack | `open -ga OrbStack` | At once |
| Rancher Desktop | `open -ga "Rancher Desktop"` | At once |
| A Colima of the user's | `colima start <perfil>`, with its `COLIMA_HOME` and without Dockyard's `LIMA_HOME` | When its Docker answers |
| One that is not recognized | Nothing: it only waits | — |
| The Dockyard machine | `ManagedColima::start()` | When its Docker answers |

The apps are opened with `open -ga` and not with their CLI (`docker desktop start`, `orb start`, `rdctl start`) because the app opened from the Finder does not have their CLI in the `PATH` and `open` returns at once; the time-limited wait is Dockyard's. If it could not be launched (the app is not there, the Colima binary is missing, the machine does not exist, the command fails), `wake()` fails at once, without waiting, with the reason.

Nothing else wakes Docker: not a button, not the CLI. The exception is the Dockyard machine stopping with the app open: the supervisor recovers it once per drop (see [lifecycle.md](lifecycle.md#if-the-dockyard-machine-stops)).

## How it is tested

Without launching real processes (see [testing.md](../guides/testing.md)):

- `TestCase` points Colima and mkcert to binaries that do not exist and reads the user's Docker configuration from a disposable folder, so the Mac running the tests decides nothing. `userDockerContext()` and `userColima()` (in `tests/Pest.php`) create the user's Docker context and Colima that a test needs.
- `simulateMac()` gives `Hardware` whatever Mac you want, and `useDockyardMachine()` leaves `config.json` as if the machine already existed.
- The tests in `tests/Feature/Dockyard/Runtime` cover Colima's options, the resources, the mode, changing the machine and the mode, the recovery and `wake()` with each engine.
