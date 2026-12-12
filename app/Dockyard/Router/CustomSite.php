<?php

namespace App\Dockyard\Router;

use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Projects\ProjectCompose;
use App\Dockyard\Projects\ProjectPublisher;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Dockyard\Support\ProgressWriter;
use App\Models\Project;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * The user's own Caddy directives for a project (custom/<slug>.caddy), the
 * twin of CustomOverride. Dockyard never rewrites the file once it exists.
 *
 * Caddy never reads it: it imports an applied copy in sites/custom/, which
 * is only installed once the whole configuration passed validation.
 */
final class CustomSite
{
    public function __construct(
        private readonly ProjectCompose $compose,
        private readonly ProjectPublisher $publisher,
        private readonly Router $router,
        private readonly Docker $docker,
        private readonly Paths $paths,
    ) {}

    /**
     * Create the file with a commented template when it is missing. It is
     * only imported once applied (validated).
     */
    public function ensure(Project $project): string
    {
        $file = $this->paths->customSite($project->slug);

        if (! is_file($file)) {
            $this->paths->ensure();
            PrivateFile::put($file, $this->template($project));
        }

        return $file;
    }

    /**
     * The user's directives as they wrote them, applied or not, or null when
     * the file does not exist.
     */
    public function contents(string $slug): ?string
    {
        $file = $this->paths->customSite($slug);

        return OptionalFile::read($file);
    }

    /**
     * Whether Caddy imports a validated copy of the directives. It can be
     * older than the user's file.
     */
    public function isApplied(string $slug): bool
    {
        return is_file($this->paths->appliedSite($slug));
    }

    /**
     * Whether the user's file differs from what Caddy imports. A missing file
     * and one with only comments count as empty on both sides.
     */
    public function hasPending(string $slug): bool
    {
        return $this->effective($this->contents($slug)) !== $this->effective(OptionalFile::read($this->paths->appliedSite($slug)));
    }

    /**
     * Apply the user's Caddy directives: validate the whole configuration,
     * with the directives in a staged copy of the sites, in a throwaway
     * container, and only then install them and reload Caddy. A rejected
     * change never reaches the sites Caddy reads, so another reload, or the
     * router starting meanwhile, keeps the version that works.
     */
    public function apply(string $slug, ?callable $output = null): Project
    {
        $project = Project::findBySlugOrFail($slug);
        $report = $this->compose->inspect($project);

        // The site is rewritten with or without its import, and it can only
        // be derived from a compose file that reads.
        if (! $this->publisher->canDescribeSite($report)) {
            throw new DockyardException('The compose file of :name cannot be read, so its site cannot be rewritten. Fix it and apply the directives again.', ['name' => $project->name]);
        }

        $source = $this->contents($slug);

        // Removing the import cannot break a configuration that was valid.
        if ($this->effective($source) === '') {
            @unlink($this->paths->appliedSite($slug));
            $this->publisher->writeSite($project, $report);
            ProgressWriter::to($output)->line('No custom directives left: the site no longer imports them.');
            $this->router->reloadQuietly();

            return $project;
        }

        if (! $this->docker->available()) {
            throw new DockyardException('Docker is not running, so the custom Caddy configuration cannot be validated.');
        }

        $directives = rtrim((string) $source)."\n";

        ProgressWriter::to($output)->line('Validating the Caddy configuration…');
        $this->validateStaged($project, $report, $directives, $output);

        $this->paths->ensure();
        PrivateFile::replace($this->paths->appliedSite($slug), $directives);
        $this->publisher->writeSite($project, $report);

        ProgressWriter::to($output)->line('Reloading Caddy…');
        $this->router->reload();

        return $project;
    }

    /**
     * Delete the user's directives and their applied copy.
     */
    public function forget(string $slug): void
    {
        @unlink($this->paths->customSite($slug));
        @unlink($this->paths->appliedSite($slug));
    }

    /**
     * Move the user's file and its applied copy when the folder is registered
     * under a new name.
     *
     * @throws DockyardException when a file cannot be moved
     */
    public function rename(string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }

        $this->paths->ensure();

        foreach ([[$this->paths->customSite($from), $this->paths->customSite($to)], [$this->paths->appliedSite($from), $this->paths->appliedSite($to)]] as [$source, $target]) {
            if (is_file($source) && ! @rename($source, $target)) {
                throw new DockyardException('The custom Caddy configuration could not be moved to :file.', ['file' => $target]);
            }
        }
    }

    /**
     * Validate the configuration as it would be with $directives applied:
     * the current sites, plus the project's site importing the directives,
     * copied to a throwaway folder that is deleted afterwards.
     *
     * @throws DockyardException when Caddy rejects it
     */
    private function validateStaged(Project $project, ComposeReport $report, string $directives, ?callable $output): void
    {
        $staged = $this->paths->stagedSites(bin2hex(random_bytes(6)));
        $files = [
            ...(glob($this->paths->siteFiles()) ?: []),
            ...(glob($this->paths->appliedSiteFiles()) ?: []),
        ];

        try {
            foreach ($files as $file) {
                PrivateFile::put($staged.'/'.Str::after($file, $this->paths->sites().'/'), (string) file_get_contents($file));
            }

            PrivateFile::put("{$staged}/{$project->slug}.caddy", $this->publisher->siteWithDirectives($project, $report));
            PrivateFile::put("{$staged}/custom/{$project->slug}.caddy", $directives);

            $this->router->validate($output, new Message('Caddy rejected the custom configuration of :name; the previous version stays active', ['name' => $project->name]), $staged);
        } finally {
            File::deleteDirectory($staged);
        }
    }

    /**
     * The directives of a file without comment lines and blank lines; empty
     * for a missing file or the untouched template.
     */
    private function effective(?string $contents): string
    {
        $lines = array_filter(
            array_map('rtrim', preg_split('/\R/', (string) $contents) ?: []),
            fn (string $line) => trim($line) !== '' && ! str_starts_with(ltrim($line), '#'),
        );

        return implode("\n", $lines);
    }

    private function template(Project $project): string
    {
        $name = CaddyConfig::sanitize($project->name);
        $container = $this->router->caddyContainer();

        return <<<CADDY
# Caddy directives for {$name}. Dockyard never rewrites this file.
# They are added to every site block of the project, before its reverse_proxy.
# Dockyard validates them before Caddy loads them: use “Apply” in the app,
# or `dockyard apply` in the project folder. A rejected change is not loaded
# and the last working version stays active.
#
# While this file only holds comments, nothing is imported. Examples:
#
# header X-Frame-Options DENY
# encode zstd gzip
# request_body {
# 	max_size 100MB
# }
# basic_auth {
# 	admin <hash from: docker exec {$container} caddy hash-password>
# }
# handle_path /api/* {
# 	reverse_proxy other-container:3000
# }

CADDY;
    }
}
