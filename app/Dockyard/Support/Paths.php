<?php

namespace App\Dockyard\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Filesystem layout of the Dockyard home directory. Folders are 0700 and
 * files 0600 (written with PrivateFile), except the shell profile, which
 * containers read as any user.
 *
 *   ~/.dockyard/
 *     config.json            user settings
 *     dockyard.sqlite        projects, their services and add-ons (see DockyardDatabase)
 *     locks/                 cache store of the locks shared by the app and the CLI
 *     app.key                encryption key of this installation (0600, see AppKey)
 *     router/                compose stack for Caddy (mkcert itself runs on the Mac)
 *       Caddyfile
 *       sites/<slug>.caddy   one site block per project
 *       sites/custom/<slug>.caddy
 *                            applied copy of the user's Caddy directives (validated)
 *       certs/<slug>.pem     per-project certificates
 *       certs/ca/            local certificate authority (CAROOT)
 *     overrides/<slug>.yml   compose override applied on top of the project's file
 *     custom/<slug>.yml      the user's own compose override, merged last
 *     custom/<slug>.caddy    the user's Caddy directives for the project's site
 *     custom/<slug>.{ngrok,cloudflared}.yml
 *                            the user's settings for the project's tunnels
 *     composes/<slug>.yml    compose file generated for projects without one
 *     stubs/<area>/<name>.stub
 *                            container definitions published for the user to edit (see Stubs)
 *     shell/laravel.sh       shell profile mounted in the containers of Laravel projects
 *     addons/<key>/compose.yml
 *                            compose file of a managed database/storage/mail instance
 *     logs/<operation>.log   output of a background operation
 *     state/<operation>.json state of a background operation, named by
 *                            OperationKey::fileName(): `project.<slug>`,
 *                            `addon.<key>`, `thumbnail.<slug>`, `router`…
 *     state/<operation>.lock held by the operation's process while it runs
 *     state/_quit.json       the user asked to quit; the supervisor stops everything first
 *     state/_docker.json     what Docker runs, published by the supervisor (see SharedDockerStatus)
 *     state/_docker.lock     held by the supervisor while that file is current
 *     state/_sites.json      whether the sites of running projects answer, checked by the supervisor (see SiteChecks)
 *     state/_watchdog.lock   held by the watchdog, with the app's process in it
 *     state/_router-start.lock held by a project starting the router, for the others to wait
 *     state/_ca.lock         held by whoever creates the local CA, for the others to wait
 *     state/_stubs.json      hash of each stub as Dockyard published it
 *     state/_stubs.lock      held by whoever publishes the stubs, for the others to wait
 *     state/_machine-stopped the user stopped the Dockyard machine on purpose
 *     state/_last-running.json the Compose projects running the last time Docker answered
 *     colima/                COLIMA_HOME of the Dockyard machine (profile `dockyard`)
 *       _lima/               its LIMA_HOME
 *       dockyard/docker.sock the socket docker talks to in managed mode
 *     state/_share.<slug>.json the project is shared on the internet, and where (see ProjectSharing)
 *     state/_share.<slug>.lock held by the tunnel of a shared project while it runs
 *     shares/<slug>/         gateway of a shared project and the configuration of its tunnel
 *     ngrok.json             the ngrok authtoken the user gave
 *     docker/                DOCKER_CONFIG of docker and Colima in managed mode
 *     homebrew.json          the Homebrew formulae Dockyard installed itself
 *     cache/<family>/        caches of the utility tools (Composer's, npm's), by image family
 *     tmp/                   files that live only while one step runs (see temporary())
 */
final class Paths
{
    public function __construct(private readonly string $home) {}

    public function home(): string
    {
        return $this->home;
    }

    public function config(): string
    {
        return $this->join($this->home(), 'config.json');
    }

    public function appKey(): string
    {
        return $this->join($this->home(), 'app.key');
    }

    public function database(): string
    {
        return $this->join($this->home(), 'dockyard.sqlite');
    }

    public function locks(): string
    {
        return $this->join($this->home(), 'locks');
    }

    public function router(): string
    {
        return $this->join($this->home(), 'router');
    }

    public function routerCompose(): string
    {
        return $this->join($this->router(), 'compose.yml');
    }

    /**
     * The main Caddyfile of the router.
     */
    public function caddyfile(): string
    {
        return $this->join($this->router(), 'Caddyfile');
    }

    /**
     * The Dockerfile of the image that takes the site snapshots.
     */
    public function snapshotDockerfile(): string
    {
        return $this->join($this->router(), 'snapshot.Dockerfile');
    }

    /**
     * A file of the snapshot tool, in the build context of its image.
     */
    public function routerSnapshot(string $name): string
    {
        return $this->join($this->router(), "snapshot/{$name}");
    }

    public function sites(): string
    {
        return $this->join($this->router(), 'sites');
    }

    /**
     * Glob that matches the site block of every project.
     */
    public function siteFiles(): string
    {
        return $this->join($this->sites(), '*.caddy');
    }

    /**
     * The folder with the applied copies of the users' Caddy directives.
     */
    public function appliedSites(): string
    {
        return $this->join($this->sites(), 'custom');
    }

    /**
     * Glob that matches the applied Caddy directives of every project.
     */
    public function appliedSiteFiles(): string
    {
        return $this->join($this->appliedSites(), '*.caddy');
    }

    /**
     * A throwaway copy of sites() where a change is validated before Caddy
     * can load it. Under the router folder, so Docker can mount it.
     */
    public function stagedSites(string $id): string
    {
        return $this->join($this->router(), 'sites-'.$id);
    }

    public function errors(): string
    {
        return $this->join($this->router(), 'errors');
    }

    /**
     * A page Caddy serves when a site cannot answer.
     */
    public function errorPage(string $name): string
    {
        return $this->join($this->errors(), $name);
    }

    public function thumbnails(): string
    {
        return $this->join($this->router(), 'thumbnails');
    }

    public function thumbnail(string $slug): string
    {
        return $this->join($this->thumbnails(), $slug.'.jpg');
    }

    /**
     * Glob that matches the thumbnail of every project.
     */
    public function thumbnailFiles(): string
    {
        return $this->join($this->thumbnails(), '*.jpg');
    }

    public function thumbnailLock(string $slug): string
    {
        return $this->join($this->thumbnails(), ".{$slug}.lock");
    }

    public function site(string $slug): string
    {
        return $this->join($this->sites(), $slug.'.caddy');
    }

    public function certs(): string
    {
        return $this->join($this->router(), 'certs');
    }

    public function certificate(string $slug): string
    {
        return $this->join($this->certs(), $slug.'.pem');
    }

    public function certificateKey(string $slug): string
    {
        return $this->join($this->certs(), $slug.'-key.pem');
    }

    /**
     * Glob that matches the certificate and the key of every project.
     */
    public function certificateFiles(): string
    {
        return $this->join($this->certs(), '*.pem');
    }

    public function caRoot(): string
    {
        return $this->join($this->certs(), 'ca');
    }

    /**
     * The certificate of the local certificate authority.
     */
    public function caCertificate(): string
    {
        return $this->join($this->caRoot(), 'rootCA.pem');
    }

    /**
     * The private key of the local certificate authority.
     */
    public function caKey(): string
    {
        return $this->join($this->caRoot(), 'rootCA-key.pem');
    }

    /**
     * The folder of the compose overrides Dockyard generates, one per project.
     */
    private function overrides(): string
    {
        return $this->join($this->home(), 'overrides');
    }

    public function override(string $slug): string
    {
        return $this->join($this->overrides(), $slug.'.yml');
    }

    public function custom(): string
    {
        return $this->join($this->home(), 'custom');
    }

    /**
     * Glob that matches everything the user keeps for any project.
     */
    public function customFiles(): string
    {
        return $this->join($this->custom(), '*');
    }

    public function customOverride(string $slug): string
    {
        return $this->join($this->custom(), $slug.'.yml');
    }

    public function customSite(string $slug): string
    {
        return $this->join($this->custom(), $slug.'.caddy');
    }

    /**
     * The user's settings for the tunnel $program (ngrok, cloudflared) of a project.
     */
    public function customTunnel(string $slug, string $program): string
    {
        return $this->join($this->custom(), "{$slug}.{$program}.yml");
    }

    /**
     * The copy of customSite() that Caddy imports, installed only after it
     * passed validation.
     */
    public function appliedSite(string $slug): string
    {
        return $this->join($this->appliedSites(), $slug.'.caddy');
    }

    public function composes(): string
    {
        return $this->join($this->home(), 'composes');
    }

    /**
     * Glob that matches the generated compose file of every project.
     */
    public function generatedComposeFiles(): string
    {
        return $this->join($this->composes(), '*.yml');
    }

    public function generatedCompose(string $slug): string
    {
        return $this->join($this->composes(), $slug.'.yml');
    }

    /**
     * The published stub $name, its path inside the app's stubs folder.
     */
    public function stub(string $name): string
    {
        return $this->join($this->home(), "stubs/{$name}");
    }

    public function shell(): string
    {
        return $this->join($this->home(), 'shell');
    }

    public function shellProfile(): string
    {
        return $this->join($this->shell(), 'laravel.sh');
    }

    public function addons(): string
    {
        return $this->join($this->home(), 'addons');
    }

    public function addonCompose(string $key): string
    {
        return $this->join($this->addons(), $key.'/compose.yml');
    }

    /**
     * What Dockyard writes to share a project: its gateway and its tunnel.
     */
    public function share(string $slug): string
    {
        return $this->join($this->home(), 'shares/'.$slug);
    }

    public function shareCompose(string $slug): string
    {
        return $this->join($this->share($slug), 'compose.yml');
    }

    /**
     * The nginx configuration of the gateway of a shared project.
     */
    public function shareGateway(string $slug): string
    {
        return $this->join($this->share($slug), 'gateway.conf');
    }

    /**
     * The configuration file the tunnel of a shared project runs with.
     */
    public function shareTunnel(string $slug): string
    {
        return $this->join($this->share($slug), 'tunnel.yml');
    }

    public function shareLog(string $slug): string
    {
        return $this->join($this->share($slug), 'tunnel.log');
    }

    public function shareState(string $slug): string
    {
        return $this->join($this->state(), "_share.{$slug}.json");
    }

    /**
     * Glob that matches the state of every shared project.
     */
    public function shareStateFiles(): string
    {
        return $this->join($this->state(), '_share.*.json');
    }

    /** Held by the tunnel of a shared project, with its PID in it. */
    public function shareLock(string $slug): string
    {
        return $this->join($this->state(), "_share.{$slug}.lock");
    }

    /**
     * The ngrok authtoken the user gave Dockyard.
     */
    public function ngrokToken(): string
    {
        return $this->join($this->home(), 'ngrok.json');
    }

    /**
     * The cache the utility tools of an image family (`php`, `node`) share
     * between runs: Composer's and npm's downloads.
     */
    public function toolCache(string $family): string
    {
        return $this->join($this->home(), 'cache/'.$family);
    }

    public function logs(): string
    {
        return $this->join($this->home(), 'logs');
    }

    public function log(string $name): string
    {
        return $this->join($this->logs(), $name.'.log');
    }

    public function state(): string
    {
        return $this->join($this->home(), 'state');
    }

    /**
     * Glob that matches the state file of every operation (and the
     * underscore files that sit next to them).
     */
    public function stateFiles(): string
    {
        return $this->join($this->state(), '*.json');
    }

    public function operation(string $name): string
    {
        return $this->join($this->state(), $name.'.json');
    }

    public function operationLock(string $name): string
    {
        return $this->join($this->state(), $name.'.lock');
    }

    /**
     * The underscore keeps it apart from operation files, which never start with one.
     */
    public function quitRequest(): string
    {
        return $this->join($this->state(), '_quit.json');
    }

    public function dockerStatus(): string
    {
        return $this->join($this->state(), '_docker.json');
    }

    public function dockerStatusLock(): string
    {
        return $this->join($this->state(), '_docker.lock');
    }

    public function siteChecks(): string
    {
        return $this->join($this->state(), '_sites.json');
    }

    /** Held by the watchdog while it watches the app's process, whose PID it holds. */
    public function watchdogLock(): string
    {
        return $this->join($this->state(), '_watchdog.lock');
    }

    /** Held while config.json is read and written back, for other writers to wait. */
    public function settingsLock(): string
    {
        return $this->join($this->state(), '_settings.lock');
    }

    /** Held while mkcert may create the local CA, for the others to wait. */
    public function caLock(): string
    {
        return $this->join($this->state(), '_ca.lock');
    }

    /** The hash of each stub as Dockyard published it. */
    public function stubsManifest(): string
    {
        return $this->join($this->state(), '_stubs.json');
    }

    /** Held while the stubs are published, for the others to wait. */
    public function stubsLock(): string
    {
        return $this->join($this->state(), '_stubs.lock');
    }

    /** Held while a project starts the router, for the others to wait. */
    public function routerStartLock(): string
    {
        return $this->join($this->state(), '_router-start.lock');
    }

    /**
     * Left by a launch that found a mandatory check failing:
     * the window opens the setup assistant on it until it passes.
     */
    public function setupNeeded(): string
    {
        return $this->join($this->state(), '_setup-needed.json');
    }

    /**
     * The Compose projects with a running container the last time Docker
     * answered, kept by SharedDockerStatus: what to start again once the
     * Dockyard machine is back.
     */
    public function lastRunning(): string
    {
        return $this->join($this->state(), '_last-running.json');
    }

    /**
     * Left by stopping the Dockyard machine from Dockyard, so a stopped
     * machine is not taken for one that failed.
     */
    public function machineStopped(): string
    {
        return $this->join($this->state(), '_machine-stopped');
    }

    /**
     * COLIMA_HOME of the Dockyard machine: kept apart from any Colima of the
     * user's.
     */
    public function colimaHome(): string
    {
        return $this->join($this->home(), 'colima');
    }

    /**
     * The Docker socket of a Colima machine of the Dockyard COLIMA_HOME.
     */
    public function machineSocket(string $profile): string
    {
        return $this->join($this->colimaHome(), $profile.'/docker.sock');
    }

    /**
     * LIMA_HOME of the Dockyard machine. Without it Colima keeps seeing the
     * user's machines, whatever COLIMA_HOME says.
     */
    public function limaHome(): string
    {
        return $this->join($this->colimaHome(), '_lima');
    }

    /**
     * DOCKER_CONFIG in managed mode, so docker and Colima leave the user's
     * ~/.docker as it is.
     */
    public function dockerConfig(): string
    {
        return $this->join($this->home(), 'docker');
    }

    /**
     * The docker config file of managed mode.
     */
    public function dockerConfigFile(): string
    {
        return $this->join($this->dockerConfig(), 'config.json');
    }

    /**
     * The Homebrew formulae Dockyard installed, so it tells them from the
     * user's own.
     */
    public function homebrewFormulae(): string
    {
        return $this->join($this->home(), 'homebrew.json');
    }

    /**
     * Files that live only while one step runs. Inside the home, unlike the
     * system's temporary folder, no other user can read them or put one
     * there first.
     */
    public function temporary(): string
    {
        return $this->join($this->home(), 'tmp');
    }

    /**
     * The downloaded Homebrew package, while the installer has it.
     */
    public function homebrewPackage(string $id): string
    {
        return $this->join($this->temporary(), "homebrew-{$id}.pkg");
    }

    /**
     * The folder of the throwaway certificate with which mkcert creates the
     * local CA.
     */
    public function caBootstrap(string $id): string
    {
        return $this->join($this->temporary(), "mkcert-{$id}");
    }

    /**
     * Create the folders of the Dockyard home, readable by the user only.
     */
    public function ensure(): void
    {
        $folders = [
            $this->home(),
            $this->router(),
            $this->sites(),
            $this->appliedSites(),
            $this->errors(),
            $this->thumbnails(),
            $this->certs(),
            $this->caRoot(),
            $this->overrides(),
            $this->custom(),
            $this->composes(),
            $this->shell(),
            $this->addons(),
            $this->logs(),
            $this->state(),
            $this->locks(),
        ];

        foreach ($folders as $folder) {
            self::createFolder($folder, 0700);
        }
    }

    /**
     * Create a folder and its parents. Another process (the app, the
     * supervisor, the CLI) may create it between the check and the mkdir, so
     * a folder that exists afterwards is not an error.
     *
     * @throws RuntimeException when the folder cannot be created
     */
    public static function createFolder(string $folder, int $mode = 0755): void
    {
        if (is_dir($folder)) {
            return;
        }

        error_clear_last();

        if (! File::makeDirectory($folder, $mode, true, true) && ! is_dir($folder)) {
            $reason = error_get_last()['message'] ?? 'unknown error';

            throw new RuntimeException("Cannot create the folder {$folder}: {$reason}");
        }
    }

    private function join(string $base, string $append): string
    {
        return $append === '' ? $base : $base.'/'.ltrim($append, '/');
    }
}
