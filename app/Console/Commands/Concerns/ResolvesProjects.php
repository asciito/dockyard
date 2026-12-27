<?php

namespace App\Console\Commands\Concerns;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Slug;
use App\Models\Addon;
use App\Models\Project;

use function Laravel\Prompts\confirm;

/**
 * What a `dockyard:*` command (DockyardCommand) acts on: the project given
 * as `{slug?}` or the one in the folder it ran in, which a terminal may
 * offer to register first, and an add-on by key or name.
 */
trait ResolvesProjects
{
    /**
     * The slugs the command was given, each one once: none or one with
     * `{slug?}`, any number with `{slug?*}`.
     *
     * @return list<string>
     */
    protected function slugs(): array
    {
        return array_values(array_unique((array) $this->argumentIfDefined('slug')));
    }

    /**
     * The project named by $slug, else the one the command was given, else
     * the one registered for the folder the command ran in.
     */
    protected function project(?string $slug = null): Project
    {
        $slug ??= $this->slugs()[0] ?? null;

        try {
            return $this->laravel->make(Dockyard::class)->resolveProject($slug, $this->workingFolder());
        } catch (DockyardException $e) {
            return ($slug ? null : $this->linkWorkingFolder()) ?? throw $e;
        }
    }

    /**
     * The registered project that contains the working directory. Never by
     * slug or folder name: commands that reach into containers only act on
     * folders registered with Dockyard.
     */
    protected function projectAtCwd(): Project
    {
        $cwd = $this->workingFolder();

        return ($cwd !== null ? $this->laravel->make(Dockyard::class)->projectContaining($cwd) : null)
            ?? $this->linkWorkingFolder()
            ?? throw new DockyardException('This folder is not a Dockyard project. Run `dockyard link` first.');
    }

    /**
     * Whether, in a terminal, the command offers to register the folder it
     * ran in when it has a compose file but is not a project yet (a project
     * just cloned): `dockyard up` there registers it first.
     */
    protected function offersToLink(): bool
    {
        return false;
    }

    /**
     * Register the folder the command ran in, if the command offers to
     * (offersToLink()), the folder has its own compose file and the user
     * agrees. Asking is the confirmation of the compose file, so
     * `dockyard:link` does not ask again. Null when it is not registered:
     * there is no terminal, the folder has no compose file, or the user
     * said no.
     *
     * @throws DockyardException when registering it fails
     */
    private function linkWorkingFolder(): ?Project
    {
        $cwd = (string) $this->workingFolder();
        $dockyard = $this->laravel->make(Dockyard::class);

        if (! $this->offersToLink() || ! $this->hasTerminal() || $this->launchedByTheApp() || ! is_dir($cwd)) {
            return null;
        }

        try {
            $preview = $dockyard->preview($cwd);
        } catch (DockyardException) {
            return null;
        }

        if ($preview->report?->file === null || $preview->relinks()) {
            return null;
        }

        $this->components->warn('This folder is not a Dockyard project yet.');

        $register = confirm(
            'Register it as '.$preview->domain().' with its compose file?',
            default: true,
            hint: 'Dockyard uses '.basename($preview->report->file).' as it is, without changing it.',
        );

        if (! $register) {
            return null;
        }

        if ($this->call('dockyard:link', ['path' => $cwd, '--no-interaction' => true]) !== self::SUCCESS) {
            throw new DockyardException('The folder could not be registered.');
        }

        return $dockyard->projectContaining($cwd);
    }

    /**
     * The add-on with this key or this name.
     *
     * @throws DockyardException when there is none
     */
    protected function findAddon(string $name): Addon
    {
        return $this->addonCalled($name)
            ?? throw new DockyardException('No add-on is named [:name]. See `dockyard addon list`.', ['name' => $name]);
    }

    /**
     * The add-on with this key or this name, or null when there is none.
     */
    protected function addonCalled(string $name): ?Addon
    {
        $dockyard = $this->laravel->make(Dockyard::class);

        return Slug::isValid($name) ? ($dockyard->addon($name) ?? $dockyard->addonNamed($name)) : null;
    }

    /**
     * The folder the command ran in: the one the `dockyard` script passes
     * (`--cwd=`), else the process's own. Null when neither is known.
     */
    protected function workingFolder(): ?string
    {
        $given = $this->optionIfDefined('cwd');

        return is_string($given) && $given !== '' ? $given : (getcwd() ?: null);
    }

    /**
     * Whether there is someone to ask (DockyardCommand::hasTerminal()).
     */
    abstract protected function hasTerminal(): bool;

    /**
     * Whether the app spawned the command (HoldsOperations::launchedByTheApp()).
     */
    abstract protected function launchedByTheApp(): bool;

    /**
     * The option $name, or null (DockyardCommand::optionIfDefined()).
     */
    abstract private function optionIfDefined(string $name): mixed;

    /**
     * The argument $name, or null (DockyardCommand::argumentIfDefined()).
     */
    abstract private function argumentIfDefined(string $name): mixed;
}
