<?php

namespace App\Dockyard\Compose;

use App\Dockyard\Detection\DetectedStack;
use App\Dockyard\Detection\Framework;
use App\Dockyard\Exceptions\DockyardException;

/**
 * Draft compose files for projects that do not have one, rendered from the
 * stubs in stubs/compose, after the header.stub they all share, based on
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
        private readonly string $stubs,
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
     * @throws DockyardException when there is no draft for the stack (see supports())
     */
    public function render(DetectedStack $stack, string $path, int $vitePort = self::VITE_PORT): string
    {
        $draft = match ($stack->knownFramework()) {
            Framework::Laravel, Framework::WordPress => $this->php($stack, $path, $vitePort),
            Framework::Vite => $this->vite($stack, $path),
            default => throw DockyardException::noComposeDraft(),
        };

        $values = $draft['values'] + ['label' => $stack->label()];
        $contents = (string) file_get_contents("{$this->stubs}/header.stub").(string) file_get_contents("{$this->stubs}/{$draft['stub']}.stub");

        foreach ($values as $key => $value) {
            $contents = str_replace("{{ {$key} }}", (string) $value, $contents);
        }

        return $contents;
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

    /** @return Draft */
    private function vite(DetectedStack $stack, string $path): array
    {
        $port = $stack->defaultPort ?? 5173;
        $packageManager = $this->packageManager($path);
        $command = "sh -c \"{$packageManager['install']} && {$packageManager['dev']} -- --host 0.0.0.0 --port {$port}\"";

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
        if ($laravel === null || $this->laravelNode === [] || ! preg_match('/^v?(\d+)/', $laravel, $matches)) {
            return null;
        }

        $major = (int) $matches[1];
        $newest = max(array_map(intval(...), array_keys($this->laravelNode)));

        return $this->laravelNode[$major] ?? ($major > $newest ? $this->laravelNode[$newest] : null);
    }

    /**
     * The install and dev commands of the project's package manager.
     *
     * @return array{install: string, dev: string}
     */
    private function packageManager(string $path): array
    {
        return match (true) {
            is_file("{$path}/pnpm-lock.yaml") => ['install' => 'corepack enable && pnpm install', 'dev' => 'pnpm run dev'],
            is_file("{$path}/yarn.lock") => ['install' => 'corepack enable && yarn install', 'dev' => 'yarn dev'],
            default => ['install' => 'npm install', 'dev' => 'npm run dev'],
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
        $version = ltrim((string) preg_replace('/^[a-z]+-/', '', (string) $version), 'v');

        foreach ($images as $series => $image) {
            if ($version === (string) $series || str_starts_with($version, "{$series}.")) {
                return $image;
            }
        }

        return reset($images);
    }

    /** A JSON string is a valid double-quoted YAML scalar. */
    private function quote(string $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
