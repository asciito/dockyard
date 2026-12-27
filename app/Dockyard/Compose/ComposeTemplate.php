<?php

namespace App\Dockyard\Compose;

use App\Dockyard\Detection\DetectedStack;
use App\Dockyard\Detection\Framework;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\PinnedImages;
use App\Dockyard\Support\Stubs;

/**
 * Draft compose files for projects that do not have one, rendered from the
 * stubs of stubs/compose, after the header.stub they all share, based on
 * the detected stack: only Laravel, WordPress and Vite have one. The draft
 * is saved under ~/.dockyard/composes, where the user adjusts it; the
 * project folder is never written to.
 *
 * @phpstan-type Draft array{stub: string, values: array<string, string|int>}
 */
final class ComposeTemplate
{
    /** The frameworks that have a draft. */
    private const FRAMEWORKS = [Framework::Laravel, Framework::WordPress, Framework::Vite];

    private const VITE_CONFIGS = ['js', 'ts', 'mjs', 'mts', 'cjs', 'cts'];

    /**
     * Host port of the first generated Vite dev server, away from Vite's own
     * 5173: an `npm run dev` on this Mac that starts after the project binds
     * 5173 on [::1] without seeing it taken on 127.0.0.1, and the browser
     * would load the project's assets from it.
     */
    public const VITE_PORT = 15173;

    /**
     * @param  array{php: array<string, string>, wordpress: string, node: array<string, string>}  $images  pinned images by series, the first one the default (config dockyard.compose_images)
     * @param  array<int|string, string>  $laravelNode  the Node series of each major version of Laravel (config dockyard.laravel_node)
     * @param  string  $network  the shared network, declared in every draft so a service can join it to reach the add-ons, as the queue worker and the scheduler of a Laravel project do
     */
    public function __construct(
        private readonly Stubs $stubs,
        private readonly array $images,
        private readonly array $laravelNode = [],
        private readonly string $network = 'dockyard',
    ) {}

    /**
     * Whether there is a draft for the stack: Laravel, WordPress or Vite.
     */
    public function supports(DetectedStack $stack): bool
    {
        return in_array($stack->knownFramework(), self::FRAMEWORKS, true);
    }

    /**
     * @param  int  $vitePort  Host port for the Vite dev server of Laravel projects that use Vite.
     *
     * @throws DockyardException when there is no draft for the stack (see supports()), or its stub cannot be used
     */
    public function render(DetectedStack $stack, string $path, int $vitePort = self::VITE_PORT): string
    {
        $draft = match ($stack->knownFramework()) {
            Framework::Laravel, Framework::WordPress => $this->php($stack, $path, $vitePort),
            Framework::Vite => $this->vite($stack, $path),
            default => throw DockyardException::noComposeDraft(),
        };

        $values = array_map(strval(...), $draft['values'] + ['label' => $stack->label()]);

        return $this->stubs->render('compose/header.stub', $values).$this->stubs->renderCompose("compose/{$draft['stub']}.stub", $values);
    }

    /** @return Draft */
    private function php(DetectedStack $stack, string $path, int $vitePort): array
    {
        if ($stack->knownFramework() === Framework::WordPress) {
            return ['stub' => 'wordpress', 'values' => ['image' => $this->images['wordpress'], 'network' => $this->network]];
        }

        $webroot = is_dir("{$path}/public") ? 'public' : '';

        $values = [
            'php_image' => $this->image('php', $stack->runtimeVersion),
            'webroot' => rtrim('/var/www/html/'.$webroot, '/'),
            'queue_command' => $this->usesHorizon($path) ? 'php artisan horizon' : 'php artisan queue:listen',
            'network' => $this->network,
        ];

        if (! $this->usesVite($path)) {
            return ['stub' => 'php', 'values' => $values];
        }

        $packageManager = $this->packageManager($path);
        $viteCommand = "sh -c \"{$packageManager['install']} && exec {$packageManager['dev']}\"";

        return ['stub' => 'laravel', 'values' => $values + [
            'node_image' => $this->image('node', $stack->nodeVersion ?? $this->laravelNode($stack->version)),
            'vite_port' => $vitePort,
            'vite_command' => $this->quote($viteCommand),
        ]];
    }

    /**
     * Whether the project requires laravel/horizon: its queue worker then
     * runs Horizon, which starts the workers itself.
     */
    private function usesHorizon(string $path): bool
    {
        $composer = json_decode((string) @file_get_contents("{$path}/composer.json"), true);

        return is_array($composer) && isset($composer['require']['laravel/horizon']);
    }

    /**
     * Whether the folder has a `vite.config.*` file: its generated compose
     * then gets a Vite service.
     */
    public function usesVite(string $path): bool
    {
        return collect(self::VITE_CONFIGS)->contains(fn (string $extension) => is_file("{$path}/vite.config.{$extension}"));
    }

    /**
     * Whether the `vite.config.*` of the folder says how Vite looks for
     * changes (`usePolling`).
     */
    public function setsPolling(string $path): bool
    {
        return collect(self::VITE_CONFIGS)->contains(fn (string $extension) => str_contains((string) @file_get_contents("{$path}/vite.config.{$extension}"), 'usePolling'));
    }

    /** @return Draft */
    private function vite(DetectedStack $stack, string $path): array
    {
        $port = $stack->defaultPort ?? 5173;
        $packageManager = $this->packageManager($path);
        $command = "sh -c \"{$packageManager['install']} && {$packageManager['dev']}{$packageManager['separator']} --host 0.0.0.0 --port {$port}\"";

        return ['stub' => 'vite', 'values' => [
            'image' => $this->image('node', $stack->nodeVersion),
            'port' => $port,
            'command' => $this->quote($command),
            'network' => $this->network,
        ]];
    }

    /**
     * The Node series of the version of Laravel $laravel: its row, or the
     * newest row for a Laravel newer than all of them. Null when the version
     * is unknown or older than every row.
     */
    private function laravelNode(?string $laravel): ?string
    {
        return PinnedImages::laravelNode($this->laravelNode, $laravel);
    }

    /**
     * The install and dev commands of the project's package manager, and
     * what goes between the latter and the options for the script: npm needs
     * a `--`, which pnpm and Yarn 2 or later would hand over to the script.
     *
     * @return array{install: string, dev: string, separator: string}
     */
    private function packageManager(string $path): array
    {
        return match (true) {
            is_file("{$path}/pnpm-lock.yaml") => ['install' => 'corepack enable && pnpm install', 'dev' => 'pnpm run dev', 'separator' => ''],
            is_file("{$path}/yarn.lock") => ['install' => 'corepack enable && yarn install', 'dev' => 'yarn dev', 'separator' => ''],
            default => ['install' => 'npm install', 'dev' => 'npm run dev', 'separator' => ' --'],
        };
    }

    /**
     * The image of $language for the $version its project asks for: the
     * one of that series when it is listed (`22.11.0` and `v22` are in the
     * series 22, `ruby-3.3.6` in 3.3) and the first one otherwise.
     */
    private function image(string $language, ?string $version): string
    {
        /** @var array<string, string> $images */
        $images = $this->images[$language];

        return PinnedImages::pick($images, $version);
    }

    /** A JSON string is a valid double-quoted YAML scalar. */
    private function quote(string $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
