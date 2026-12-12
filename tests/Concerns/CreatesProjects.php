<?php

namespace Tests\Concerns;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\After;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Project folders on disk for tests that read or register them. It needs no
 * framework, so unit tests use it too: every folder lives in a throwaway
 * directory that is removed after the test.
 */
trait CreatesProjects
{
    private ?string $projectFoldersRoot = null;

    /**
     * Create a project folder with $files in it and return its real path
     * (on macOS the temporary directory is behind a symlink, and Dockyard
     * stores real paths).
     *
     * @param  array<string, string>  $files
     */
    protected function projectFolder(string $name, array $files = []): string
    {
        $path = $this->projectFoldersRoot().'/'.$name;

        foreach ($files as $file => $contents) {
            $this->ensureDirectory(dirname($path.'/'.$file));
            file_put_contents($path.'/'.$file, $contents);
        }

        $this->ensureDirectory($path);

        return $path;
    }

    /**
     * A compose file Dockyard can route: an nginx `web` service on the shared
     * network, and a `db` service that is not.
     */
    protected function routableCompose(string $service = 'web', int $port = 80, string $alias = ''): string
    {
        $aliases = $alias !== '' ? "\n        aliases: [{$alias}]" : '';

        return <<<YAML
services:
  {$service}:
    image: nginx
    expose: ["{$port}"]
    networks:
      default: {}
      dockyard:{$aliases}
  db:
    image: postgres
networks:
  dockyard:
    external: true
YAML;
    }

    /**
     * The routable compose with the project folder mounted in `web` at
     * /var/www/html, as Laravel images do.
     */
    protected function mountedCompose(): string
    {
        return str_replace('    image: nginx', "    image: nginx\n    volumes:\n      - ./:/var/www/html", $this->routableCompose());
    }

    /** A Laravel project folder called Shop, with Vite and an artisan file. */
    protected function viteProjectFolder(): string
    {
        return $this->projectFolder('Shop', ['composer.json' => '{"require":{"laravel/framework":"^12.0"}}', 'artisan' => '', 'vite.config.js' => '']);
    }

    #[After]
    protected function removeProjectFolders(): void
    {
        if ($this->projectFoldersRoot === null) {
            return;
        }

        $this->deleteDirectory($this->projectFoldersRoot);
        $this->projectFoldersRoot = null;
    }

    private function projectFoldersRoot(): string
    {
        if ($this->projectFoldersRoot === null) {
            $root = sys_get_temp_dir().'/dockyard-projects-'.bin2hex(random_bytes(4));
            $this->ensureDirectory($root);
            $this->projectFoldersRoot = (string) realpath($root);
        }

        return $this->projectFoldersRoot;
    }

    private function ensureDirectory(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }

    private function deleteDirectory(string $path): void
    {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var SplFileInfo $entry */
        foreach ($entries as $entry) {
            if ($entry->isDir() && ! $entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }

        rmdir($path);
    }
}
