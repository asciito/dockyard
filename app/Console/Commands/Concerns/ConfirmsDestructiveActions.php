<?php

namespace App\Console\Commands\Concerns;

use App\Console\Summary;
use App\Dockyard\Exceptions\DockyardException;

use function Laravel\Prompts\confirm;

/**
 * For commands with a --force option that can delete data the user cannot
 * get back (volumes, images): they ask first, and say so when the user
 * says no (nothingWas()).
 */
trait ConfirmsDestructiveActions
{
    /**
     * Whether to go ahead. The user is asked unless --force was given or the
     * app spawned the command (`--operation=`): the app asked already.
     * Without a terminal there is nobody to ask, so the command refuses.
     *
     * @throws DockyardException when there is no terminal and no --force
     */
    protected function confirmDestructive(string $warning, string $question): bool
    {
        if ($this->option('force') || $this->launchedByTheApp()) {
            return true;
        }

        if (! $this->hasTerminal()) {
            throw new DockyardException(':warning Run it again with --force to go ahead.', ['warning' => $warning]);
        }

        $this->components->warn($warning);

        return confirm($question, default: false);
    }

    /**
     * What the command returns when the user said no: «Nothing was
     * deleted.», printed by DockyardCommand::perform().
     *
     * @param  string  $done  what would have happened: deleted, changed, removed
     */
    protected function nothingWas(string $done): Summary
    {
        return new Summary("Nothing was {$done}");
    }

    /**
     * Whether there is someone to ask (DockyardCommand::hasTerminal()).
     */
    abstract protected function hasTerminal(): bool;

    /**
     * Whether the app spawned the command (HoldsOperations::launchedByTheApp()).
     */
    abstract protected function launchedByTheApp(): bool;
}
