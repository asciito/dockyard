<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Certificates\Certificates;
use App\Dockyard\Compose\CustomOverride;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Router\CustomSite;
use App\Dockyard\Router\Router;
use App\Dockyard\Sharing\CustomTunnel;
use App\Dockyard\Sharing\ProjectSharing;
use App\Dockyard\Support\Paths;
use App\Models\Project;

/**
 * Removes projects: takes their containers down and deletes every file
 * Dockyard keeps for each one.
 */
final class ProjectRemover
{
    public function __construct(
        private readonly ProjectRunner $runner,
        private readonly CustomOverride $custom,
        private readonly CustomSite $customSite,
        private readonly CustomTunnel $customTunnel,
        private readonly CaddyConfig $caddy,
        private readonly Certificates $certificates,
        private readonly Router $router,
        private readonly Docker $docker,
        private readonly Paths $paths,
        private readonly Operations $operations,
        private readonly ProjectSharing $sharing,
    ) {}

    /**
     * Stop the project and remove every trace of it from Dockyard. The
     * project folder itself is never touched. The volumes and the image of a
     * project with its own compose are the user's; with a generated compose,
     * Dockyard owns them and removes them too.
     *
     * @throws DockyardException when Docker cannot stop the containers; then the project stays registered
     */
    public function unlink(string $slug): void
    {
        $project = Project::findBySlugOrFail($slug);

        $this->takeDown($project, timeout: 5, withVolumesAndImages: $project->hasGeneratedCompose());
        $this->forget($project);
        $this->router->reloadQuietly();
    }

    /**
     * Like unlink(), but the project's containers keep running.
     */
    public function unlinkWithoutStopping(string $slug): void
    {
        $this->forget(Project::findBySlugOrFail($slug));
        $this->router->reloadQuietly();
    }

    /**
     * Stop and remove the containers of $project (ProjectRunner::takeDown()).
     * With $withVolumesAndImages, its volumes and the images Compose built
     * for it go too (`--rmi local` spares images named in the compose, which
     * other projects may use). Nothing runs when Docker is down.
     *
     * @throws DockyardException when Docker cannot stop them
     */
    public function takeDown(Project $project, int $timeout, bool $withVolumesAndImages): void
    {
        if (! $this->docker->available()) {
            return;
        }

        $this->runner->takeDown($project, $timeout, $withVolumesAndImages ? ['--volumes', '--rmi', 'local'] : []);
    }

    /**
     * Stop sharing $slug and remove every file Dockyard keeps for it, the logs and results of its
     * operations included. With $keepOperation the project's operation
     * stays: a forced link that runs as that operation (the app's) would
     * otherwise lose its own result and warnings.
     */
    public function forgetFiles(string $slug, bool $keepOperation = false): void
    {
        $this->sharing->stop($slug);
        @unlink($this->paths->thumbnail($slug));
        @unlink($this->paths->thumbnailLock($slug));

        if (! $keepOperation) {
            $this->operations->forget(OperationKey::project($slug));
        }

        $this->operations->forget(OperationKey::thumbnail($slug));
        @unlink($this->paths->override($slug));
        @unlink($this->paths->generatedCompose($slug));
        $this->custom->forget($slug);
        $this->customSite->forget($slug);
        $this->customTunnel->forget($slug);
        $this->caddy->remove($slug);
        $this->certificates->delete($slug);
    }

    private function forget(Project $project): void
    {
        $this->forgetFiles($project->slug);
        $project->delete();
    }
}
