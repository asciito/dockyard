<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\AppliesRouterChanges;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Settings;

/**
 * The user's settings from the terminal: the same ones as the preferences
 * of the app, saved in the same config.json, so an open window shows the
 * change. Those that only the app changes (the container runtime, the
 * machine, the setup assistant) are not here.
 */
class ConfigCommand extends DockyardCommand
{
    use AppliesRouterChanges;

    protected $signature = 'dockyard:config
        {action=list : list, get or set}
        {key? : The setting, with get and set}
        {value? : The new value, with set}
        {--json : Print JSON}';

    protected $description = 'Show or change the settings';

    public function handle(Dockyard $dockyard, Operations $operations): int
    {
        return $this->dispatchAction([
            'list|ls' => ['Settings listed', fn () => $this->list($dockyard)],
            'get' => ['Setting read', fn () => $this->get($dockyard)],
            'set' => ['Setting saved', fn () => $this->set($dockyard, $operations)],
        ]);
    }

    private function list(Dockyard $dockyard): void
    {
        $settings = $this->settings($dockyard);

        if ($this->wantsJson()) {
            $this->json($settings);

            return;
        }

        foreach ($settings as $key => $value) {
            $this->components->twoColumnDetail($key, $this->shown($value));
        }
    }

    private function get(Dockyard $dockyard): void
    {
        $key = $this->key($dockyard);
        $value = $this->settings($dockyard)[$key];

        if ($this->wantsJson()) {
            $this->json($value);

            return;
        }

        $this->line($this->shown($value));
    }

    /**
     * Save the setting. A changed port, or exposing the router, rewrites
     * every site and recreates the router when it runs, as the app does,
     * holding the router so the app does not work on it at the same time.
     * The value is checked before that, so a refused value says why even
     * while the app is busy with the router. The command fails when the
     * router does not take the change.
     */
    private function set(Dockyard $dockyard, Operations $operations): string
    {
        $key = $this->key($dockyard);
        $value = $this->argument('value');

        if ($value === null) {
            throw new DockyardException('Give the new value: dockyard config set :key <value>.', ['key' => $key]);
        }

        $values = $dockyard->checkSettings([$key => $this->parse($key, $value)]);
        $routerSetting = in_array($key, Settings::ROUTER_SETTINGS, true);

        if ($routerSetting) {
            $this->hold(OperationKey::router(), 'the router');
        }

        $before = $dockyard->settings();
        $after = $dockyard->updateSettings($values);
        $this->components->info("{$key} is now {$this->shown($after[$key])}.");

        if ($routerSetting && $before[$key] !== $after[$key]) {
            if ($dockyard->isRouterRunningNow()) {
                $this->startRouter($dockyard, $operations);
            } else {
                $this->showSync($dockyard->sync());
            }
        }

        return "{$key} saved";
    }

    /**
     * The settings this command shows and changes, by key.
     *
     * @return array<string, mixed>
     */
    private function settings(Dockyard $dockyard): array
    {
        return array_diff_key($dockyard->settings(), array_flip(Settings::APP_ONLY));
    }

    /**
     * The key argument, checked against the settings there are.
     */
    private function key(Dockyard $dockyard): string
    {
        $key = (string) $this->argument('key');
        $keys = array_keys($this->settings($dockyard));

        if (! in_array($key, $keys, true)) {
            throw new DockyardException('Unknown setting. Use one of: :keys.', ['keys' => implode(', ', $keys)]);
        }

        return $key;
    }

    /**
     * The value as the setting keeps it. A switch takes true or false (also
     * yes, no, on, off, 1 or 0); the rest are checked when they are saved.
     */
    private function parse(string $key, string $value): mixed
    {
        if (! in_array($key, Settings::SWITCHES, true)) {
            return $value;
        }

        $switch = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        if ($switch === null) {
            throw new DockyardException('The :setting must be true or false.', ['setting' => $key]);
        }

        return $switch;
    }

    private function shown(mixed $value): string
    {
        return match (true) {
            $value === null => '(the first installed)',
            is_bool($value) => $value ? 'true' : 'false',
            default => (string) $value,
        };
    }
}
