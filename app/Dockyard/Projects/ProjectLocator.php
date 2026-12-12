<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Exceptions\DockyardException;
use App\Models\Project;

/**
 * Finds the project a folder belongs to, so the CLI works on the project of
 * the directory it runs in. Folders are compared normalized (see FolderPath).
 */
final class ProjectLocator
{
    /**
     * The project registered at the folder $path exactly.
     */
    public function at(string $path): ?Project
    {
        return Project::query()->inFolder($path)->first();
    }

    /**
     * The registered project whose folder is $path or one of its parents
     * (the deepest one when projects are nested).
     */
    public function containing(string $path): ?Project
    {
        return Project::query()->containingFolder($path)->first();
    }

    /**
     * The project named by $slug or, without one, the one whose folder
     * contains $cwd. A folder that merely shares a project's name does not
     * count.
     *
     * @throws DockyardException when there is no such project
     */
    public function resolve(?string $slug, ?string $cwd = null): Project
    {
        if ($slug !== null && $slug !== '') {
            return Project::findBySlugOrFail($slug);
        }

        $project = $cwd !== null && $cwd !== '' ? $this->containing($cwd) : null;

        return $project ?? throw new DockyardException('No project is registered for the current directory. Run `dockyard link` first.');
    }
}
