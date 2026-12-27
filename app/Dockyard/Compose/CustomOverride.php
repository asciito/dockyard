<?php

namespace App\Dockyard\Compose;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\DisplayName;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Models\Project;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The user's own Compose override for a project (custom/<slug>.yml). It is
 * merged after the project's file and Dockyard's override, so it wins and can
 * use `!override` / `!reset`. Dockyard never rewrites it once it exists.
 *
 * A missing file, or one with only comments (the untouched template), is
 * inactive: it is not passed to Compose at all.
 */
final class CustomOverride
{
    public function __construct(private readonly Paths $paths) {}

    /**
     * Create the file with a commented template when it is missing.
     */
    public function ensure(Project $project): string
    {
        $file = $this->paths->customOverride($project->slug);

        if (! is_file($file)) {
            $this->paths->ensure();
            PrivateFile::put($file, $this->template($project));
        }

        return $file;
    }

    /**
     * The file to pass to Compose, when it holds a non-empty mapping.
     */
    public function activeFile(string $slug): ?string
    {
        try {
            $parsed = $this->parse($slug);
        } catch (ParseException) {
            return null;
        }

        $isNonEmptyMapping = is_array($parsed) && $parsed !== [];

        return $isNonEmptyMapping ? $this->paths->customOverride($slug) : null;
    }

    /**
     * The services the file changes, by name; none when it is not active.
     *
     * @return array<array-key, mixed>
     */
    public function services(string $slug): array
    {
        try {
            $parsed = $this->parse($slug);
        } catch (ParseException) {
            return [];
        }

        $services = is_array($parsed) ? ($parsed['services'] ?? null) : null;

        return is_array($services) ? $services : [];
    }

    /**
     * The YAML error of the file, or null when it parses (or does not exist).
     */
    public function error(string $slug): ?Message
    {
        try {
            $parsed = $this->parse($slug);
        } catch (ParseException $e) {
            return Message::raw($e->getMessage());
        }

        if ($parsed === null || is_array($parsed)) {
            return null;
        }

        return new Message('The custom override must be a YAML mapping (e.g. `services:`).');
    }

    /**
     * The parsed file: null when it does not exist or holds only comments.
     *
     * @throws ParseException when the file is not valid YAML
     */
    private function parse(string $slug): mixed
    {
        $contents = $this->contents($slug);

        if ($contents === null) {
            return null;
        }

        return Yaml::parse($contents, Yaml::PARSE_CUSTOM_TAGS);
    }

    /**
     * The user's override as they wrote it, or null when it does not exist.
     */
    public function contents(string $slug): ?string
    {
        $file = $this->paths->customOverride($slug);

        return OptionalFile::read($file);
    }

    /**
     * Delete the user's override.
     */
    public function forget(string $slug): void
    {
        @unlink($this->paths->customOverride($slug));
    }

    /**
     * Move the file when the folder is registered under a new name.
     *
     * @throws DockyardException when the file cannot be moved
     */
    public function rename(string $from, string $to): void
    {
        $source = $this->paths->customOverride($from);
        $target = $this->paths->customOverride($to);

        if ($from === $to || ! is_file($source)) {
            return;
        }

        $this->paths->ensure();

        if (! @rename($source, $target)) {
            throw new DockyardException('The custom override could not be moved to :file.', ['file' => $target]);
        }
    }

    private function template(Project $project): string
    {
        // Both go into comments: a line break in them would add live YAML.
        $name = DisplayName::clean($project->name);
        $web = DisplayName::clean($project->webService->name ?? 'web');

        return <<<YAML
# Your own Compose override for {$name}. Dockyard never rewrites this file.
# It is merged last, on top of the project's compose and Dockyard's override:
#   docker compose -f <project compose> [-f compose.dockyard.yml] -f overrides/{$project->slug}.yml -f custom/{$project->slug}.yml
#
# - Restart the project to apply changes.
# - Relative paths resolve from the project folder.
# - Ports 80/443 belong to the Dockyard router: do not publish them.
# - `!override` replaces a list or mapping instead of merging it; `!reset` removes it.
#
# While this file only holds comments, it is ignored. Example:
#
# services:
#   {$web}:
#     environment:
#       FOO: bar
#     volumes:
#       - ./storage/custom:/var/www/custom

YAML;
    }
}
