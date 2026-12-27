<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Sharing\Share;
use App\Dockyard\Sharing\ShareableService;
use App\Dockyard\Sharing\ShareProvider;
use App\Models\Project;
use SensitiveParameter;

/**
 * Dockyard's API for sharing a project on the internet. Only Dockyard uses
 * it: it calls Dockyard's collaborators.
 */
trait SharesProjects
{
    /**
     * The services of the project that can be shared, the web one first:
     * those a browser reaches.
     *
     * @return list<ShareableService>
     */
    public function shareableServices(Project $project): array
    {
        return $this->sharing->shareable($project);
    }

    /**
     * The services to share unless the user chooses others.
     *
     * @return list<string>
     */
    public function suggestedShare(Project $project): array
    {
        return $this->sharing->suggested($project);
    }

    /**
     * Refuse what share() would refuse, without asking Docker or starting
     * anything.
     *
     * @param  list<string>  $services
     *
     * @throws DockyardException when a service cannot be shared, or ngrok has no authtoken
     */
    public function assertCanShare(Project $project, ShareProvider $provider, array $services): void
    {
        $this->sharing->assertCanShare($project, $provider, $services);
    }

    /**
     * Share $services of a running project on the internet at one address,
     * which works until stopSharing() or the project stops.
     *
     * @param  list<string>  $services  the web service is shared anyway
     *
     * @throws DockyardException
     */
    #[Slow]
    public function share(string $slug, ShareProvider $provider, array $services, ?callable $output = null): Share
    {
        return $this->sharing->share($slug, $provider, $services, $output);
    }

    #[Slow]
    public function stopSharing(string $slug, ?callable $output = null): void
    {
        $this->sharing->stop($slug, $output);
    }

    /**
     * Close the tunnel an interrupted share() was opening.
     */
    #[Slow]
    public function abandonShare(string $slug): void
    {
        $this->sharing->abandon($slug);
    }

    /**
     * How the project is shared now, or null when it is not.
     */
    public function currentShare(Project $project): ?Share
    {
        return $this->sharing->current($project->slug);
    }

    /**
     * Who can open a tunnel: the providers whose program is on this Mac. The
     * setup assistant installs them.
     *
     * @return list<ShareProvider>
     */
    public function tunnels(): array
    {
        return $this->sharing->installed();
    }

    /**
     * Whether there is an ngrok authtoken for the project: one in its own
     * tunnel settings, one given to Dockyard, or ngrok's own.
     */
    public function hasNgrokToken(Project $project): bool
    {
        return $this->sharing->hasNgrokToken($project->slug);
    }

    /**
     * Where the user's tunnel settings of a project live.
     */
    public function customTunnelPath(string $slug, ShareProvider $provider): string
    {
        return $this->paths->customTunnel($slug, $provider->program());
    }

    /**
     * The user's tunnel settings of a project, created from a template when
     * missing, to open in their editor. They apply the next time it is shared.
     */
    public function editableTunnel(string $slug, ShareProvider $provider): string
    {
        return $this->customTunnel->ensure(Project::findBySlugOrFail($slug), $provider);
    }

    /**
     * Keep the authtoken of the user's ngrok account.
     *
     * @throws DockyardException when it does not look like one
     */
    public function saveNgrokToken(#[SensitiveParameter] string $token): void
    {
        $this->ngrokToken->save($token);
    }
}
