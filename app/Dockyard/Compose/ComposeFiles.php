<?php

namespace App\Dockyard\Compose;

use Dotenv\Dotenv;
use Dotenv\Exception\ExceptionInterface as DotenvException;

/**
 * Finds a folder's own compose files and reads the variables of its `.env`,
 * as Compose does when it runs there with no `-f`. Dockyard passes the files
 * with `-f`, which makes Compose skip that search, so it has to repeat it.
 *
 * It also finds the project override (`compose.dockyard.yml`), which Compose
 * never loads on its own: Dockyard merges it on top of the project's compose
 * files, generated or not, so a folder can add or change services without
 * writing a whole compose file.
 */
final class ComposeFiles
{
    public const FILES = ['compose.yaml', 'compose.yml', 'docker-compose.yml', 'docker-compose.yaml'];

    /** Files Compose merges on top of the one it found, when there is no `COMPOSE_FILE`: the first that exists. */
    public const OVERRIDE_FILES = ['compose.override.yml', 'compose.override.yaml', 'docker-compose.override.yml', 'docker-compose.override.yaml'];

    /** The project override, merged on top of the project's compose files: the first that exists. */
    public const PROJECT_OVERRIDES = ['compose.dockyard.yaml', 'compose.dockyard.yml', 'docker-compose.dockyard.yml', 'docker-compose.dockyard.yaml'];

    /**
     * The folder's own compose file: the first of FILES that exists, in
     * Compose's own order.
     */
    public function locate(string $path): ?string
    {
        foreach (self::FILES as $file) {
            $candidate = rtrim($path, '/').'/'.$file;

            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * The folder's own compose files, in the order Compose merges them when
     * it runs there with no `-f`: the ones `COMPOSE_FILE` in its `.env`
     * lists, or else the one locate() finds and the first of
     * OVERRIDE_FILES that exists.
     *
     * @return list<string>
     */
    public function locateAll(string $path): array
    {
        return $this->composeFiles($path, $this->variables($path));
    }

    /**
     * locateAll() with the variables of the folder's `.env` already read.
     *
     * @param  array<string, string>  $variables
     * @return list<string>
     */
    public function composeFiles(string $path, array $variables): array
    {
        $path = rtrim($path, '/');
        $listed = $this->listedFiles($path, $variables);

        if ($listed !== []) {
            return $listed;
        }

        $file = $this->locate($path);

        if ($file === null) {
            return [];
        }

        foreach (self::OVERRIDE_FILES as $override) {
            if (is_file("{$path}/{$override}")) {
                return [$file, "{$path}/{$override}"];
            }
        }

        return [$file];
    }

    /**
     * The folder's project override: the first of PROJECT_OVERRIDES that
     * exists. It does not count as a compose file of the folder: a folder
     * with only this one still needs a generated compose.
     */
    public function projectOverride(string $path): ?string
    {
        foreach (self::PROJECT_OVERRIDES as $file) {
            $candidate = rtrim($path, '/').'/'.$file;

            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * $files followed by the project override of the folder $path, when it
     * has one and $files does not list it already (`COMPOSE_FILE` can). With
     * no $files there is nothing to merge it on: it stays empty.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public function withProjectOverride(string $path, array $files): array
    {
        $override = $this->projectOverride($path);

        if ($files === [] || $override === null || in_array($override, $files, true)) {
            return $files;
        }

        return [...$files, $override];
    }

    /**
     * Variables Compose interpolates in the file: the ones in the `.env` of
     * the project folder, which is the project directory Dockyard runs
     * Compose with. A file that cannot be parsed gives none.
     *
     * @return array<string, string>
     */
    public function variables(string $path): array
    {
        $file = rtrim($path, '/').'/.env';

        if (! is_file($file)) {
            return [];
        }

        try {
            $variables = Dotenv::parse((string) file_get_contents($file));
        } catch (DotenvException) {
            return [];
        }

        return array_map('strval', array_filter($variables, fn (?string $value) => $value !== null));
    }

    /**
     * The files `COMPOSE_FILE` in the folder's `.env` lists, relative to
     * it, split by `COMPOSE_PATH_SEPARATOR` (`:` by default). The ones that
     * do not exist are left out.
     *
     * @param  array<string, string>  $variables
     * @return list<string>
     */
    private function listedFiles(string $path, array $variables): array
    {
        $listed = trim($variables['COMPOSE_FILE'] ?? '');

        if ($listed === '') {
            return [];
        }

        $separator = ($variables['COMPOSE_PATH_SEPARATOR'] ?? '') ?: ':';
        $files = [];

        foreach (explode($separator, $listed) as $file) {
            $file = trim($file);

            if ($file === '') {
                continue;
            }

            $file = str_starts_with($file, '/') ? $file : "{$path}/{$file}";

            if (is_file($file)) {
                $files[] = $file;
            }
        }

        return array_values(array_unique($files));
    }
}
