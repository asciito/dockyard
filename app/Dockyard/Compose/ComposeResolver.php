<?php

namespace App\Dockyard\Compose;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Message;

/**
 * Asks Compose itself for a project's model (`docker compose config`):
 * its files merged in order, with `include`, `extends`, profiles and the
 * variables of the project's `.env` already resolved. It needs only the
 * docker CLI, not the engine. ComposeInspector reads the model the same
 * way it reads a compose file.
 */
final class ComposeResolver
{
    /** Seconds Compose has to resolve the model; it reads files only. */
    private const TIMEOUT = 30;

    public function __construct(private readonly Docker $docker) {}

    /**
     * Whether there is a docker CLI to ask.
     */
    public function isAvailable(): bool
    {
        return $this->docker->isInstalled();
    }

    /**
     * The resolved model of $files, run from $directory as the Compose
     * project $composeProject, as `docker compose up` would read them.
     *
     * @param  non-empty-list<string>  $files
     * @return array<array-key, mixed>
     *
     * @throws DockyardException when Compose cannot read the files (its error says why)
     */
    public function resolve(string $directory, string $composeProject, array $files): array
    {
        $result = $this->docker->compose($composeProject, $files, ['config', '--format', 'json'], $directory, timeout: self::TIMEOUT);

        if ($result->failed()) {
            throw DockyardException::commandFailed(new Message('Compose could not read the compose file'), $result);
        }

        $model = json_decode($result->output(), true);

        if (! is_array($model)) {
            throw new DockyardException('Compose returned a model Dockyard could not read.');
        }

        return $model;
    }
}
