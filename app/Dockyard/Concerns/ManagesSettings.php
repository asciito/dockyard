<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Locale;
use App\Dockyard\Settings;

/**
 * Dockyard's API for the user's settings. Only Dockyard uses it: it calls
 * Dockyard's collaborators.
 *
 * @phpstan-import-type SettingValues from Settings
 */
trait ManagesSettings
{
    /** @return SettingValues */
    public function settings(): array
    {
        return $this->settings->all();
    }

    /**
     * Whether quitting the app stops every project, the add-ons and the router.
     */
    public function teardownOnQuit(): bool
    {
        return $this->settings->teardownOnQuit();
    }

    /**
     * Minutes between thumbnail refreshes; 0 turns them off.
     */
    public function thumbnailInterval(): int
    {
        return $this->settings->thumbnailInterval();
    }

    /**
     * Save the given settings and return all of them.
     *
     * @param  array<string, mixed>  $values
     * @return SettingValues
     */
    public function updateSettings(array $values): array
    {
        return $this->settings->update($values);
    }

    /**
     * The given settings as updateSettings() would save them, without saving
     * anything.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     *
     * @throws DockyardException when a value is refused
     */
    public function checkSettings(array $values): array
    {
        return $this->settings->check($values);
    }

    /**
     * The language chosen for the interface (Auto follows the system).
     */
    public function locale(): Locale
    {
        return $this->settings->locale();
    }

    /**
     * Whether Dockyard can open at login: only the packaged app.
     */
    public function canOpenAtLogin(): bool
    {
        return $this->loginItem->isSupported();
    }

    /**
     * Whether Dockyard opens at login, as macOS says now: the user can turn
     * it off in System Settings.
     */
    public function opensAtLogin(): bool
    {
        return $this->loginItem->isEnabled();
    }

    /**
     * Open Dockyard at login, without a window, or stop doing it.
     *
     * @throws DockyardException outside the packaged app
     */
    public function openAtLogin(bool $enabled): void
    {
        $enabled ? $this->loginItem->enable() : $this->loginItem->disable();
    }

    /**
     * Whether this run of the app came from logging in (see LoginItem).
     */
    public function launchedAtLogin(): bool
    {
        return $this->loginItem->launchedAtLogin();
    }
}
