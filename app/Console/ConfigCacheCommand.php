<?php

namespace App\Console;

use Illuminate\Console\Command;

/**
 * Dockyard does not cache its configuration: this command takes the place of
 * Laravel's `config:cache`, and with it the step of `optimize`, and clears the
 * cache instead.
 *
 * NativePHP runs `optimize` the first time each version of the packaged app
 * opens, and the cache it writes lands inside the app bundle, where the
 * installed CLI reads it too. That cache would hold the installation key,
 * readable by any user of the Mac; it would make the CLI
 * ignore a DOCKYARD_HOME set in the terminal; and it would keep the bundle's
 * paths after the app is moved, so the app would not find its views.
 */
class ConfigCacheCommand extends Command
{
    protected $signature = 'config:cache';

    protected $description = 'Clear the configuration cache: Dockyard reads its configuration on every run';

    public function handle(): int
    {
        $this->callSilently('config:clear');

        $this->components->info('Dockyard does not cache its configuration: the cache was cleared.');

        return self::SUCCESS;
    }
}
