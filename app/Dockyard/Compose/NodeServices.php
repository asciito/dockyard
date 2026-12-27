<?php

namespace App\Dockyard\Compose;

/**
 * The Node services of a compose file and the user they run as. The Node
 * images start as root: a `node_modules` volume then belongs to root, so
 * `dockyard npm` cannot write in it, and in a shared folder a file that
 * root looks at first is root's for everyone for a moment, which stops a
 * `dockyard composer` that is writing it.
 *
 * runnableAsHost() are the ones Dockyard's override runs with the ids of
 * this Mac's user: only those of a generated compose file that still run a
 * command of its drafts, which is known to work without root. Any other
 * may need it (`apk add`, a global install), so it is left as it is, and
 * rootInFolder() finds it for `dockyard doctor`.
 */
final class NodeServices
{
    /**
     * The service of the override that gives the volume to this Mac's user
     * and ends, before the ones that use it start.
     */
    public const OWNER = 'dockyard-node-modules';

    /** The volume the drafts keep `node_modules` in. */
    public const VOLUME = 'node_modules';

    /** The Node images, whose default user is root. */
    private const IMAGE = '/^(?:docker\.io\/)?(?:library\/)?node(?:[:@]|$)/';

    /** The commands of the drafts (ComposeTemplate), also of earlier versions, which put a `--` for every package manager. */
    private const COMMAND = '/^(?:corepack enable && )?(?:npm|pnpm|yarn) install && (?:exec )?(?:npm run|pnpm run|yarn) dev(?:(?: --)? --host 0\.0\.0\.0 --port \d+)?$/';

    /** What a service needs to have as the draft left it. */
    private const DECISIVE = ['image', 'build', 'command', 'entrypoint', 'user'];

    /**
     * The services that can run with the ids of this Mac's user, with their
     * image and, when theirs only works as root, the command to run instead.
     *
     * @param  array<array-key, mixed>  $customized  the services of the user's custom override, which Compose merges after Dockyard's
     * @return array<string, array{image: string, command: list<string>|null}>
     */
    public static function runnableAsHost(ComposeReport $report, array $customized = []): array
    {
        $volume = $report->raw['volumes'][self::VOLUME] ?? null;

        if (is_array($volume) && ! empty($volume['external'])) {
            return [];
        }

        $services = [];

        foreach (self::asRoot($report, $customized) as $service => $definition) {
            $script = self::draftScript($definition['command'] ?? null);

            if ($script !== null && self::mountsVolume($definition)) {
                $services[$service] = ['image' => (string) $definition['image'], 'command' => self::commandWithoutRoot($script)];
            }
        }

        return $services;
    }

    /**
     * The services that run as root in the project folder, without the ones
     * of a profile: `up` does not start those, and a tool of the project
     * runs with the ids of this Mac's user (ProjectTools).
     *
     * @param  array<array-key, mixed>  $customized  as in runnableAsHost()
     * @return list<string>
     */
    public static function rootInFolder(ComposeReport $report, string $projectDirectory, array $customized = []): array
    {
        $services = array_filter(self::asRoot($report, $customized), fn (array $definition, string $service) => ! isset($definition['profiles'])
            && $report->mountsFolder($service, $projectDirectory), ARRAY_FILTER_USE_BOTH);

        return array_keys($services);
    }

    /**
     * Whether $command is one of the drafts': nothing in it is the user's.
     */
    public static function isDraftCommand(mixed $command): bool
    {
        return self::draftScript($command) !== null;
    }

    /**
     * The services with a Node image and its default user, unless the custom
     * override changes what decides it.
     *
     * @param  array<array-key, mixed>  $customized
     * @return array<string, array<array-key, mixed>>
     */
    private static function asRoot(ComposeReport $report, array $customized): array
    {
        $services = [];

        foreach ($report->serviceNames() as $service) {
            $definition = $report->raw['services'][$service] ?? null;
            $custom = $customized[$service] ?? [];

            if (! is_array($definition) || ! is_array($custom) || array_intersect(self::DECISIVE, array_keys($custom)) !== []) {
                continue;
            }

            if (isset($definition['build']) || isset($definition['user']) || isset($definition['entrypoint'])) {
                continue;
            }

            if (is_string($definition['image'] ?? null) && preg_match(self::IMAGE, $definition['image']) === 1) {
                $services[$service] = $definition;
            }
        }

        return $services;
    }

    /**
     * What `sh -c` runs in a command of the drafts, written as a string or
     * as the list Compose resolves it to; null for any other command.
     */
    private static function draftScript(mixed $command): ?string
    {
        $script = match (true) {
            is_string($command) && preg_match('/^sh -c "([^"]*)"$/', $command, $matches) === 1 => $matches[1],
            is_array($command) && array_slice($command, 0, 2) === ['sh', '-c'] && count($command) === 3 => $command[2],
            default => null,
        };

        return is_string($script) && preg_match(self::COMMAND, $script) === 1 ? $script : null;
    }

    /**
     * `corepack enable` writes next to itself, in a folder of root's: the
     * same command with its links in /tmp, or null when it does not use it.
     * `$$` is a `$` that Compose does not read as a variable of its own. The
     * `--` of an earlier draft goes: pnpm and Yarn 2 or later hand it over to
     * Vite, which then ignores its options and only listens on localhost.
     *
     * @return list<string>|null
     */
    private static function commandWithoutRoot(string $script): ?array
    {
        if (! str_starts_with($script, 'corepack enable && ')) {
            return null;
        }

        return ['sh', '-c', str_replace(
            ['corepack enable &&', ' -- --host'],
            ['corepack enable --install-directory /tmp && export PATH=/tmp:$$PATH &&', ' --host'],
            $script,
        )];
    }

    /**
     * Whether the service mounts the `node_modules` volume, in the short
     * syntax or the long one.
     *
     * @param  array<array-key, mixed>  $definition
     */
    private static function mountsVolume(array $definition): bool
    {
        foreach ((array) ($definition['volumes'] ?? []) as $volume) {
            $source = is_array($volume) ? ($volume['source'] ?? null) : explode(':', (string) $volume)[0];

            if ($source === self::VOLUME) {
                return true;
            }
        }

        return false;
    }
}
