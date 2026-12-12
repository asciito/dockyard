<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsPortOption;
use App\Console\Summary;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Support\LinkPreview;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;

/**
 * Registers a folder as a project, or overwrites one with --force. A folder
 * without a compose file gets one generated when it is a Laravel, WordPress
 * or Vite project and is refused otherwise; one with its own compose asks
 * first, unless it is already registered or there is no terminal. It holds
 * the lock of the slug it will have, like Projects\Create.
 *
 * With --all, it registers the subfolders of the folder that have their
 * own compose file, as Projects\Import does: choosing them is the
 * confirmation of their compose files.
 */
class LinkCommand extends DockyardCommand
{
    use ReadsPortOption;

    protected $signature = 'dockyard:link
        {path? : Project folder (defaults to the current directory)}
        {--name= : Project name; its slug becomes the subdomain (defaults to the folder name)}
        {--service= : Compose service that receives web traffic}
        {--port= : Container port of that service}
        {--https : Enable HTTPS (default: the HTTPS setting)}
        {--no-https : Disable HTTPS}
        {--force : Overwrite a project with the same name registered for another folder}
        {--all : Register every subfolder of the folder that has its own compose file}';

    protected array $sharedParameters = ['cwd', 'operation'];

    protected $description = 'Register a folder as a Dockyard project (a Laravel, WordPress or Vite folder without a compose file gets one generated)';

    public function handle(Dockyard $dockyard, Paths $paths): int
    {
        if ($this->option('all')) {
            return $this->perform('Projects registered', fn () => $this->linkAll($dockyard));
        }

        return $this->perform('Project registered', function () use ($dockyard, $paths) {
            $https = $this->httpsOption();
            $port = $this->portOption();
            $path = $this->folderArgument();
            $compose = null;

            if (is_dir($path)) {
                $dockyard->assertCanLink($path, $this->option('name'), (bool) $this->option('force'));

                $preview = $dockyard->preview($path, $this->option('name'));

                if ($preview->needsCompose) {
                    throw DockyardException::noComposeDraft();
                }

                if ($preview->generatesCompose) {
                    $compose = $dockyard->draftCompose($preview->path, $preview->slug);
                } elseif ($preview->needsComposeConfirmation() && ! $this->confirmOwnCompose((string) $preview->report?->file)) {
                    return new Summary('Nothing was registered');
                }

                // After asking, so the app is not kept waiting while the user reads.
                $this->hold(OperationKey::project($preview->slug), $preview->name);
            }

            $project = $dockyard->link(
                path: $path,
                name: $this->option('name'),
                upstreamService: $this->option('service'),
                upstreamPort: $port,
                https: $https,
                force: (bool) $this->option('force'),
                compose: $compose,
            );

            $stack = $dockyard->stack($project);

            // Only now, once the project is registered with it.
            if ($compose !== null) {
                $this->components->info("No compose file found: generated one for {$stack->label()} in {$paths->composes()} (edit it from the app → Compose).");
            }

            $this->components->info("Registered {$project->name} → ".$dockyard->url($project));
            $this->components->twoColumnDetail('Stack', $stack->label().($stack->version ? " {$stack->version}" : ''));
            $this->components->twoColumnDetail('Upstream', "{$project->webService?->name}:{$project->webService?->port}");
            $this->components->twoColumnDetail('HTTPS', $project->https ? 'on (certificate issued when the project starts)' : 'off');

            return "{$project->name} registered";
        });
    }

    /**
     * Register the subfolders of the folder that have their own compose
     * file, the ones the user chooses in a terminal and all of them
     * without one. One that fails does not stop the others.
     *
     * @throws DockyardException when an option for a single project is given, or some could not be registered
     */
    private function linkAll(Dockyard $dockyard): string|Message
    {
        foreach (['name', 'service', 'port', 'force'] as $option) {
            if (! in_array($this->option($option), [null, false], true)) {
                throw new DockyardException('--all registers each folder with its own name and compose file: leave out --:option.', ['option' => $option]);
            }
        }

        $https = $this->httpsOption();
        $folder = $this->folderArgument();

        if (! is_dir($folder)) {
            throw DockyardException::missingFolder($folder);
        }

        $previews = $dockyard->importable($folder);
        $ready = array_values(array_filter($previews, fn (LinkPreview $preview) => $preview->importBlocker() === null));

        foreach ($previews as $preview) {
            if ($preview->importBlocker() !== null) {
                $this->components->twoColumnDetail(basename($preview->path), $this->blockerText($preview));
            }
        }

        if ($ready === []) {
            $this->components->info('No subfolder with a compose file can be registered.');

            return 'Nothing was registered';
        }

        $chosen = $this->chooseFolders($ready);
        $failed = [];

        foreach ($ready as $preview) {
            if (! in_array($preview->path, $chosen, true)) {
                continue;
            }

            try {
                $this->hold(OperationKey::project($preview->slug), $preview->name);
                $project = $dockyard->link(path: $preview->path, https: $https);
                $this->components->info("Registered {$project->name} → ".$dockyard->url($project));
            } catch (DockyardException $e) {
                $this->components->error(basename($preview->path).': '.$e->reason->english());
                $failed[] = basename($preview->path);
            }
        }

        if ($failed !== []) {
            throw new DockyardException('Could not register :folders.', ['folders' => implode(', ', $failed)]);
        }

        $count = count($chosen);

        return $count === 1
            ? new Message(':count project registered', ['count' => $count])
            : new Message(':count projects registered', ['count' => $count]);
    }

    /**
     * The folders to register: in a terminal the user chooses, with all of
     * them chosen at first; without one, all of them.
     *
     * @param  list<LinkPreview>  $ready
     * @return list<string>
     */
    private function chooseFolders(array $ready): array
    {
        $paths = array_map(fn (LinkPreview $preview) => $preview->path, $ready);

        if (! $this->hasTerminal()) {
            return $paths;
        }

        $options = [];

        foreach ($ready as $preview) {
            $options[$preview->path] = basename($preview->path).' → '.$preview->domain();
        }

        return array_values(array_map(strval(...), multiselect(
            'Which projects should Dockyard register?',
            options: $options,
            default: $paths,
            hint: 'Dockyard uses the compose file of each one as it is, without changing it.',
        )));
    }

    /**
     * Why a subfolder cannot be registered with the others.
     */
    private function blockerText(LinkPreview $preview): string
    {
        return match ($preview->importBlocker()) {
            'registered' => "already registered as {$preview->registered?->slug}",
            'name' => "another folder, an add-on or Dockyard uses {$preview->slug}: register it with `dockyard link --name=`",
            default => 'its compose file is not valid: run `dockyard check` in it',
        };
    }

    /**
     * The folder given, or the one the command ran in.
     */
    private function folderArgument(): string
    {
        return (string) ($this->argument('path') ?: $this->workingFolder());
    }

    /**
     * --https or --no-https, or null for the default; never both.
     *
     * @throws DockyardException when both are given
     */
    private function httpsOption(): ?bool
    {
        return match (true) {
            $this->option('https') && $this->option('no-https') => throw new DockyardException('Choose --https or --no-https, not both.'),
            $this->option('no-https') => false,
            $this->option('https') => true,
            default => null,
        };
    }

    /**
     * A folder with its own compose file is registered with it as it is; the
     * user is asked first, as the app does. Without a terminal it goes ahead.
     */
    private function confirmOwnCompose(string $file): bool
    {
        if (! $this->hasTerminal()) {
            return true;
        }

        $this->components->warn('This folder already has a compose file: Dockyard will use '.basename($file).' as it is, without generating one.');

        return confirm(
            'Register this project with its own compose file?',
            default: true,
            hint: 'Dockyard does not modify it: it adds an override with the shared network and frees the router ports.',
        );
    }
}
