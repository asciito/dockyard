<?php

namespace App\Dockyard;

use App\Dockyard\Addons\Addons;
use App\Dockyard\Certificates\Certificates;
use App\Dockyard\Certificates\LocalCa;
use App\Dockyard\Compose\ComposeOverride;
use App\Dockyard\Compose\CustomOverride;
use App\Dockyard\Concerns\ConfiguresServices;
use App\Dockyard\Concerns\CustomizesProjects;
use App\Dockyard\Concerns\InspectsCompose;
use App\Dockyard\Concerns\ManagesAddons;
use App\Dockyard\Concerns\ManagesEnvironment;
use App\Dockyard\Concerns\ManagesRegistry;
use App\Dockyard\Concerns\ManagesRouter;
use App\Dockyard\Concerns\ManagesRuntime;
use App\Dockyard\Concerns\ManagesSettings;
use App\Dockyard\Concerns\OpensDesktopApplications;
use App\Dockyard\Concerns\PreviewsSites;
use App\Dockyard\Concerns\QueriesDocker;
use App\Dockyard\Concerns\RunsContainerCommands;
use App\Dockyard\Concerns\SharesProjects;
use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Database\RegistryRecovery;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Docker\LeftoverVolumes;
use App\Dockyard\Docker\SharedDockerStatus;
use App\Dockyard\Environment\DependencyInstaller;
use App\Dockyard\Environment\EnvironmentChecks;
use App\Dockyard\Environment\Onboarding;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Hardware;
use App\Dockyard\Host\Host;
use App\Dockyard\Host\LoginItem;
use App\Dockyard\Operations\Launch;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Projects\HostPorts;
use App\Dockyard\Projects\ProjectCompose;
use App\Dockyard\Projects\ProjectHttps;
use App\Dockyard\Projects\ProjectLinker;
use App\Dockyard\Projects\ProjectLocator;
use App\Dockyard\Projects\ProjectPublisher;
use App\Dockyard\Projects\ProjectRemover;
use App\Dockyard\Projects\ProjectRenamer;
use App\Dockyard\Projects\ProjectRunner;
use App\Dockyard\Projects\ProjectServices;
use App\Dockyard\Projects\ProjectTerminal;
use App\Dockyard\Projects\SiteChecks;
use App\Dockyard\Projects\SitePreview;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Router\CustomSite;
use App\Dockyard\Router\Router;
use App\Dockyard\Runtime\MachineRecovery;
use App\Dockyard\Runtime\RuntimeChanges;
use App\Dockyard\Runtime\Runtimes;
use App\Dockyard\Sharing\CustomTunnel;
use App\Dockyard\Sharing\NgrokToken;
use App\Dockyard\Sharing\ProjectSharing;
use App\Dockyard\Support\ContainerStatus;
use App\Dockyard\Support\DisplayName;
use App\Dockyard\Support\LinkPreview;
use App\Dockyard\Support\LocalDomain;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Slug;
use App\Dockyard\Support\Stubs;
use App\Dockyard\Support\SyncSummary;
use App\Dockyard\Support\Warnings;
use App\Dockyard\Tools\ToolRunner;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The single entry point to the domain, for the UI, the CLI and the
 * supervisor. The work and its orchestration live in collaborators; the
 * methods here and in its traits delegate to them, and the few that do
 * more are thin guards and compositions. This file covers registering projects, running them
 * and HTTPS; the rest of the API is grouped by area in the traits of
 * App\Dockyard\Concerns.
 *
 * Methods that change a project, and the assertCan…() checks that guard
 * them, take its slug; methods that only read about a project take the
 * Project.
 *
 * Methods that take an `$output` callback send it their progress, a piece
 * of text at a time (see ProgressWriter). Problems the user can act on are
 * thrown as DockyardException.
 */
class Dockyard
{
    use ConfiguresServices;
    use CustomizesProjects;
    use InspectsCompose;
    use ManagesAddons;
    use ManagesEnvironment;
    use ManagesRegistry;
    use ManagesRouter;
    use ManagesRuntime;
    use ManagesSettings;
    use OpensDesktopApplications;
    use PreviewsSites;
    use QueriesDocker;
    use RunsContainerCommands;
    use SharesProjects;

    public function __construct(
        private readonly Settings $settings,
        private readonly ProjectLocator $locator,
        private readonly ComposeOverride $override,
        private readonly CustomOverride $custom,
        private readonly CaddyConfig $caddy,
        private readonly Router $router,
        private readonly Docker $docker,
        private readonly SharedDockerStatus $dockerStatus,
        private readonly LeftoverVolumes $leftoverVolumes,
        private readonly Addons $addons,
        private readonly ProjectLinker $linker,
        private readonly ProjectRenamer $renamer,
        private readonly ProjectRemover $remover,
        private readonly ProjectCompose $projectCompose,
        private readonly ProjectPublisher $publisher,
        private readonly ProjectServices $services,
        private readonly HostPorts $hostPorts,
        private readonly ProjectHttps $https,
        private readonly LocalCa $ca,
        private readonly Certificates $certificates,
        private readonly ProjectRunner $runner,
        private readonly ProjectTerminal $terminal,
        private readonly ToolRunner $tools,
        private readonly SitePreview $preview,
        private readonly SiteChecks $siteChecks,
        private readonly CustomSite $customSite,
        private readonly CustomTunnel $customTunnel,
        private readonly DockyardDatabase $database,
        private readonly RegistryRecovery $recovery,
        private readonly Host $host,
        private readonly Hardware $hardware,
        private readonly Runtimes $runtimes,
        private readonly MachineRecovery $machineRecovery,
        private readonly RuntimeChanges $runtimeChanges,
        private readonly EnvironmentChecks $checks,
        private readonly DependencyInstaller $installer,
        private readonly Onboarding $onboarding,
        private readonly Stubs $stubs,
        private readonly Launch $launch,
        private readonly LoginItem $loginItem,
        private readonly ProjectSharing $sharing,
        private readonly NgrokToken $ngrokToken,
        private readonly Paths $paths,
        private readonly Warnings $warnings,
    ) {}

    /**
     * The problems left along the way that did not stop what was asked (see
     * Warnings), which are then forgotten.
     *
     * @return list<Message>
     */
    public function pullWarnings(): array
    {
        return $this->warnings->pull();
    }

    /**
     * Every registered project, by name and keyed by slug.
     *
     * @return Collection<string, Project>
     */
    public function projects(): Collection
    {
        return Project::allByName();
    }

    /**
     * The registered project $slug, or null.
     */
    public function project(string $slug): ?Project
    {
        return Project::findBySlug($slug);
    }

    /**
     * The registered project $slug.
     *
     * @throws DockyardException when there is none
     */
    public function projectOrFail(string $slug): Project
    {
        return Project::findBySlugOrFail($slug);
    }

    /**
     * The registered project whose folder is $path or contains it.
     */
    public function projectContaining(string $path): ?Project
    {
        return $this->locator->containing($path);
    }

    /**
     * The project named by $slug, or else the one registered for the folder $cwd.
     */
    public function resolveProject(?string $slug, ?string $cwd = null): Project
    {
        return $this->locator->resolve($slug, $cwd);
    }

    public function isRegistered(string $slug): bool
    {
        return Project::isRegistered($slug);
    }

    /**
     * Register (or re-register) the project in $path. The slug comes from the
     * folder name unless $name is given. Registering a slug that already
     * exists overwrites it when the folder is the same, or when $force is set:
     * then the other folder's project is stopped and removed first.
     *
     * The project's compose file is never modified. A folder without one can
     * be registered with $compose (e.g. an edited draftCompose()), which is
     * kept under ~/.dockyard/composes.
     */
    #[Slow]
    public function link(
        string $path,
        ?string $name = null,
        ?string $upstreamService = null,
        ?int $upstreamPort = null,
        ?bool $https = null,
        bool $force = false,
        ?string $compose = null,
    ): Project {
        return $this->linker->link($path, $name, $upstreamService, $upstreamPort, $https, $force, $compose);
    }

    /**
     * What registering the folder in $path under $name would do, without
     * writing anything (see LinkPreview).
     *
     * @throws DockyardException when the name has no usable characters
     */
    public function preview(string $path, ?string $name = null): LinkPreview
    {
        return $this->linker->preview($path, $name);
    }

    /**
     * What registering each subfolder of $folder that has its own compose
     * file would do, for importing them at once.
     *
     * @return list<LinkPreview>
     */
    public function importable(string $folder): array
    {
        return $this->linker->importable($folder);
    }

    /**
     * Refuse the name link() would give the folder, before anything is asked
     * or generated for it.
     */
    public function assertCanLink(string $path, ?string $name = null, bool $force = false): void
    {
        $this->linker->assertCanLink($path, $name, $force);
    }

    /**
     * Update user-editable attributes of a registered project and publish
     * it again. Only the keys given change; a name with nothing left once
     * cleaned keeps the current one. The upstream service must be one of the
     * compose file's services.
     *
     * @param  array{name?: string, upstream_service?: ?string, upstream_port?: ?int}  $attributes
     *
     * @throws DockyardException when the service or the port is not valid
     */
    #[Slow]
    public function update(string $slug, array $attributes): Project
    {
        return $this->linker->update($slug, $attributes);
    }

    /**
     * Give the project another name, and with it another slug and domain.
     * The only way a registered folder changes its slug: link() keeps it.
     * Its containers, if any, are stopped first.
     *
     * @throws DockyardException when the name is empty, reserved, used by another project, by an add-on or as the network alias of another project's service, when an alias of its services under the new name is already on the shared network, or when the containers do not stop
     */
    #[Slow]
    public function rename(string $slug, string $name): Project
    {
        return $this->renamer->rename($slug, $name);
    }

    /**
     * Refuse the name rename() would give the project, without stopping or
     * asking Docker anything, and return the slug it would get.
     *
     * @throws DockyardException when the name is empty, reserved, used by another project, by an add-on or as the network alias of another project's service, or an alias of its services under the new name is already on the shared network
     */
    public function assertCanRename(string $slug, string $name): string
    {
        return $this->renamer->assertCanRename($slug, $name);
    }

    /**
     * The local domain of the project or add-on named $slug.
     */
    public function localDomain(string $slug): string
    {
        return LocalDomain::for($slug);
    }

    /**
     * The local domain a project would get under the display name $name.
     *
     * @throws DockyardException when no project name can be built from $name
     */
    public function domainForName(string $name): string
    {
        return $this->localDomain(Slug::make(DisplayName::clean($name)));
    }

    /**
     * Stop the project and remove every trace of it from Dockyard. The
     * project folder itself is never touched.
     *
     * @throws DockyardException when Docker cannot stop the containers; then the project stays registered
     */
    #[Slow]
    public function unlink(string $slug): void
    {
        $this->remover->unlink($slug);
    }

    /**
     * Like unlink(), but the project's containers keep running.
     */
    #[Slow]
    public function unlinkWithoutStopping(string $slug): void
    {
        $this->remover->unlinkWithoutStopping($slug);
    }

    /**
     * Mark the project to start when Dockyard opens, or unmark it. It only
     * writes the registry, so it is not slow.
     */
    public function startOnLaunch(string $slug, bool $enabled = true): Project
    {
        return $this->linker->startOnLaunch($slug, $enabled);
    }

    /**
     * Start the project's containers. It first refuses a compose file or a
     * custom override that is not valid, starts the router if it is down,
     * issues the certificate when HTTPS has none that covers the domain, and
     * writes the site and the override again. After issuing one, it asks
     * macOS to trust the local CA last; a refusal is left in Warnings.
     * The services the user had stopped by hand start too.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function start(string $slug, ?callable $output = null): Project
    {
        return $this->runner->start($slug, $output);
    }

    /**
     * start() when no one asked for this project now: Dockyard opened, or
     * its machine started again. The services the user stopped by hand stay
     * stopped.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function resume(string $slug, ?callable $output = null): Project
    {
        return $this->runner->resume($slug, $output);
    }

    /**
     * Stop the project's containers and remove them with their anonymous
     * volumes (`docker compose down`). Its named volumes stay.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function stop(string $slug, ?callable $output = null): Project
    {
        return $this->runner->stop($slug, $output);
    }

    /**
     * stop() and then start(), so changes to the compose files take effect.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function restart(string $slug, ?callable $output = null): Project
    {
        return $this->runner->restart($slug, $output);
    }

    /**
     * Whether the project runs, leaving out the services the user stopped by
     * hand (see ContainerStatus); unknown when Docker does not answer.
     */
    public function status(Project $project): ContainerStatus
    {
        return $this->runner->status($project);
    }

    /**
     * Stop every registered project and the router. They are brought down
     * in parallel so this fits in the few seconds the app has while quitting.
     * A launch still running is cancelled first, also when Docker does not
     * answer: it would start everything again once Docker did.
     *
     * @return array<string, bool>
     */
    #[Slow]
    public function teardown(?callable $output = null): array
    {
        $this->launch->cancel();

        return $this->runner->teardown($output);
    }

    /**
     * What the app asks, and explains, before teardown().
     *
     * @return array{question: Message, description: Message}
     */
    public function teardownConfirmation(): array
    {
        return [
            'question' => new Message('Stop all?'),
            'description' => new Message('All projects, the add-ons and the router stop. Nothing is deleted: their folders and their data stay as they are.'),
        ];
    }

    /**
     * Whether teardown() has anything to stop: a registered project or add-on
     * with containers, or the router.
     */
    public function hasAnythingToTearDown(): bool
    {
        return $this->runner->hasAnythingToTearDown();
    }

    /**
     * Rewrite every site file (e.g. after the published ports changed) and
     * the router's own files, its error pages included, and reload Caddy
     * when one of them changed.
     */
    #[Slow]
    public function sync(): SyncSummary
    {
        return $this->publisher->sync();
    }

    /**
     * Turn HTTPS on: issue the certificate, serve the site over https,
     * recreate the project's web service and Vite servers, when they run, so
     * they use it too, and, last, ask macOS to trust the local CA if it does not
     * yet; a refusal is left in Warnings.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function secure(string $slug, ?callable $output = null): Project
    {
        return $this->https->secure($slug, $output);
    }

    /**
     * Turn HTTPS off: the site is served over http and the project's web
     * service and Vite servers are recreated without TLS. The certificate stays, for when
     * HTTPS is turned on again.
     */
    #[Slow]
    public function unsecure(string $slug): Project
    {
        return $this->https->unsecure($slug);
    }

    /**
     * Issue a new certificate over the old one with secure(), when the
     * project uses HTTPS: if issuing fails, the old one keeps being served.
     * Without HTTPS, the certificate is only deleted.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function regenerateCertificate(string $slug, ?callable $output = null): Project
    {
        return $this->https->regenerateCertificate($slug, $output);
    }

    /**
     * Create the local CA, when it does not exist yet, and load it into the
     * router: from then on Caddy answers on HTTPS for every name without a
     * certificate of its own. A stopped router reads it when it starts. A
     * router that fails to load it is left in Warnings.
     *
     * @throws DockyardException when mkcert cannot create it
     */
    #[Slow]
    public function createCa(?callable $output = null): void
    {
        $this->ca->create($output);
    }

    /**
     * Ask macOS to trust the local CA, when it is not trusted yet. It waits
     * for the user to answer the system's password dialog.
     *
     * @throws DockyardException when there is no CA, or macOS does not trust it, e.g. the user cancels the dialog
     */
    #[Slow]
    public function trustCa(?callable $output = null): void
    {
        $this->ca->trust($output);
    }

    /**
     * Stop trusting the local CA: take it out of macOS's trust settings and
     * the login keychain. It waits for the system's password dialog.
     */
    #[Slow]
    public function untrustCa(): void
    {
        $this->ca->untrust();
    }

    /**
     * Replace the local CA with a new one: the old one stops being trusted
     * and is deleted, with every certificate it signed; the projects with
     * HTTPS get new certificates, and macOS is asked to trust the new CA.
     *
     * @throws DockyardException when mkcert cannot create the CA or issue a certificate
     */
    #[Slow]
    public function rotateCa(?callable $output = null): void
    {
        $this->ca->rotate($output);
    }

    /**
     * Delete the local CA, with every certificate it signed, after taking it
     * out of macOS's and Firefox's trust. Sites with HTTPS fall back to HTTP.
     */
    #[Slow]
    public function removeCa(?callable $output = null): void
    {
        $this->ca->remove($output);
    }

    /**
     * Whether there is a local CA that macOS does not trust yet.
     */
    public function caNeedsTrust(): bool
    {
        return $this->ca->needsTrust();
    }

    /**
     * Whether the local CA exists, certificate and key.
     */
    public function caExists(): bool
    {
        return $this->ca->exists();
    }

    /**
     * Where the certificate of the local CA is, whether it exists or not.
     */
    public function caPath(): string
    {
        return $this->ca->path();
    }

    /**
     * The SHA-1 fingerprint of the local CA, as macOS shows it, or null
     * before it exists.
     */
    public function caFingerprint(): ?string
    {
        return $this->ca->fingerprint();
    }

    /**
     * What the project's certificate covers and until when, or null when it
     * is missing or cannot be read.
     *
     * @return array{domains: list<string>, expires_at: ?CarbonImmutable, issuer: ?string, expired: bool}|null
     */
    public function certificate(Project $project): ?array
    {
        return $this->certificates->info($project->slug);
    }

    /**
     * Whether the site is served over HTTPS: the project wants it and its
     * certificate was issued.
     */
    public function isSecured(Project $project): bool
    {
        return $this->publisher->isSecured($project);
    }
}
