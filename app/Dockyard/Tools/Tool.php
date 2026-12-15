<?php

namespace App\Dockyard\Tools;

/**
 * A utility tool Dockyard runs in a container that is removed when it ends
 * (`dockyard composer`, `node`, `npm`, `npx`), as Laravel Sail does with
 * Composer: nothing of the project's own containers changes.
 */
enum Tool: string
{
    case Composer = 'composer';
    case Node = 'node';
    case Npm = 'npm';
    case Npx = 'npx';

    /**
     * The family of images it runs in, which also names its cache:
     * `php` (with Composer) or `node`.
     */
    public function family(): string
    {
        return $this === self::Composer ? 'php' : 'node';
    }

    /**
     * The command run in the container.
     */
    public function binary(): string
    {
        return $this->value;
    }

    /**
     * The tools, comma separated, for messages.
     */
    public static function names(): string
    {
        return implode(', ', array_column(self::cases(), 'value'));
    }
}
