<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Compose\CustomOverride;
use App\Dockyard\Detection\ProjectDetector;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Exceptions\InvalidComposeException;
use App\Dockyard\Router\CustomSite;
use App\Dockyard\Sharing\CustomTunnel;
use App\Dockyard\Support\DisplayName;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Slug;
use App\Models\Project;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * Gives registered projects another name, and with it another slug and
 * domain, moving every file Dockyard keeps for each one.
 */
final class ProjectRenamer
{
    public function __construct(
        private readonly ProjectLinker $linker,
        private readonly ProjectRemover $remover,
        private readonly ProjectDetector $detector,
        private readonly ProjectCompose $compose,
        private readonly ProjectPublisher $publisher,
        private readonly ProjectServices $services,
        private readonly CustomOverride $custom,
        private readonly CustomSite $customSite,
        private readonly CustomTunnel $customTunnel,
        private readonly Docker $docker,
        private readonly Paths $paths,
    ) {}

    /**
     * Give the project another name, and with it another slug and domain.
     * Everything is checked before the entry changes; then its generated
     * compose, its customizations and its thumbnail move to the new slug;
     * when one cannot be moved, the project gets its old entry and files back.
     * The project keeps its Compose project, so its containers and volumes
     * stay with it; containers that exist are stopped first, because their
     * network alias is still the old slug. The certificate is issued again,
     * for the new domain, the next time the project starts or HTTPS is
     * turned on.
     *
     * @throws DockyardException when the name is empty, reserved, used by another project, by an add-on or as the network alias of another project's service, when an alias of its services under the new name is already on the shared network, or when the containers do not stop
     */
    public function rename(string $slug, string $name): Project
    {
        $project = Project::findBySlugOrFail($slug);
        $newSlug = $this->newSlug($project, $name);
        $name = DisplayName::clean($name);

        if ($newSlug === $project->slug) {
            return $this->linker->update($slug, ['name' => $name]);
        }

        $compose = $project->hasGeneratedCompose() ? $this->generatedContents($slug) : null;
        $stack = $project->rememberedStack() ?? $this->detector->detect($project->path);
        $report = $this->linker->inspect($project->path, $newSlug, $project->composeProjectName(), $stack, $compose);

        if (! $report->isValid()) {
            throw new InvalidComposeException($report);
        }

        $composeProject = $project->composeProjectName();

        if ($this->hasContainers($composeProject)) {
            $this->remover->takeDown($project, timeout: 10, withVolumesAndImages: false);
        }

        $before = $project->only(['name', 'slug', 'compose_project']);

        $project->fill([
            'name' => $name,
            'slug' => $newSlug,
            'compose_project' => $composeProject === $newSlug ? null : $composeProject,
        ]);

        try {
            $project->save();
        } catch (UniqueConstraintViolationException) {
            throw new DockyardException('Another Dockyard process registered [:slug] at the same time. Try again.', ['slug' => $newSlug]);
        }

        try {
            // Only now is the new slug this project's: what is left under it
            // belongs to no one and must not be inherited.
            $this->remover->forgetFiles($newSlug);

            if ($compose !== null) {
                $this->compose->writeGenerated($newSlug, $compose);
            }

            $this->moveFiles($slug, $newSlug);
        } catch (Throwable $e) {
            $this->undoRename($project, $before, $newSlug);

            throw $e;
        }

        $this->remover->forgetFiles($slug);
        $this->publisher->publish($project, $report);

        return $project;
    }

    /**
     * Refuse the name rename() would give the project, before anything is
     * stopped or asked of Docker, and return the slug it would get.
     *
     * @throws DockyardException when the name is empty, reserved, used by another project, by an add-on or as the network alias of another project's service, or an alias of its services under the new name is already on the shared network
     */
    public function assertCanRename(string $slug, string $name): string
    {
        return $this->newSlug(Project::findBySlugOrFail($slug), $name);
    }

    /**
     * assertCanRename() for $project, already found.
     *
     * @throws DockyardException
     */
    private function newSlug(Project $project, string $name): string
    {
        try {
            $newSlug = Slug::make(DisplayName::clean($name));
        } catch (DockyardException) {
            throw new DockyardException('The new name has no letters or digits to make a domain from.');
        }

        if ($newSlug !== $project->slug) {
            $this->linker->assertNameAvailable($newSlug, $project->path, Project::findBySlug($newSlug), force: false);
            $this->services->assertAliasesAvailable($this->services->aliases($project, $newSlug), except: $project);
        }

        return $newSlug;
    }

    /**
     * The contents of the compose Dockyard generated for $slug, or null when
     * the file is missing.
     */
    private function generatedContents(string $slug): ?string
    {
        $file = $this->paths->generatedCompose($slug);

        return OptionalFile::read($file);
    }

    /**
     * Move what a renamed project keeps from slug $from to $to, once its new
     * entry is saved.
     *
     * @throws DockyardException when a customization cannot be moved
     */
    private function moveFiles(string $from, string $to): void
    {
        $this->custom->rename($from, $to);
        $this->customSite->rename($from, $to);
        $this->customTunnel->rename($from, $to);

        if (is_file($this->paths->thumbnail($from))) {
            @rename($this->paths->thumbnail($from), $this->paths->thumbnail($to));
        }
    }

    /**
     * Give a rename that failed while moving files back its old entry, and
     * move back what had already moved: the old files were not removed yet,
     * so the project is as it was, only stopped. Each step is tried even when
     * an earlier one fails, so as much as possible comes back.
     *
     * @param  array{name: string, slug: string, compose_project: ?string}  $before
     */
    private function undoRename(Project $project, array $before, string $newSlug): void
    {
        $steps = [
            fn () => $this->custom->rename($newSlug, $before['slug']),
            fn () => $this->customSite->rename($newSlug, $before['slug']),
            fn () => $this->customTunnel->rename($newSlug, $before['slug']),
            fn () => is_file($this->paths->thumbnail($newSlug)) && @rename($this->paths->thumbnail($newSlug), $this->paths->thumbnail($before['slug'])),
            fn () => @unlink($this->paths->generatedCompose($newSlug)),
            fn () => $project->fill($before)->save(),
        ];

        foreach ($steps as $step) {
            try {
                $step();
            } catch (DockyardException|QueryException) {
                continue;
            }
        }
    }

    /**
     * Whether Docker has containers, in any state, of $composeProject. With
     * Docker down there are none to stop.
     */
    private function hasContainers(string $composeProject): bool
    {
        return array_key_exists($composeProject, $this->docker->freshContainersByComposeProject());
    }
}
