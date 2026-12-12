<?php

namespace App\Dockyard\Host;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\PrivateFile;

/**
 * Opening Dockyard when the user logs in. NativePHP's openAtLogin() cannot
 * tell that the app was opened that way, so the login item is a LaunchAgent
 * of Dockyard's own: at login it opens the app with `open --env`, which
 * sets VARIABLE in the app's environment. Electron hands its environment
 * to the PHP that serves the app, so the app sees the variable and stays
 * in the menu bar without a window.
 *
 * macOS keeps the state, not config.json: the user can turn the item off
 * in System Settings, and isEnabled() asks each time. It only works with
 * the packaged app, whose bundle is what the agent opens.
 */
class LoginItem
{
    /** Set to 1 in the app's environment by the agent that opens it at login. */
    public const VARIABLE = 'DOCKYARD_LAUNCHED_AT_LOGIN';

    /**
     * @param  string  $launchAgents  the user's ~/Library/LaunchAgents
     * @param  string  $basePath  where the app runs from: inside the bundle once packaged
     * @param  bool  $launchedAtLogin  whether VARIABLE is set in this process's environment
     */
    public function __construct(
        private readonly Host $host,
        private readonly string $launchAgents,
        private readonly string $label,
        private readonly string $basePath,
        private readonly bool $launchedAtLogin = false,
    ) {}

    /**
     * Whether VARIABLE is set in this process's environment. Read with
     * getenv() each time, not through config(): the launcher sets it in
     * the environment of this process, and no config file has it.
     */
    public static function variableIsSet(): bool
    {
        return getenv(self::VARIABLE) === '1';
    }

    /**
     * Whether Dockyard can open at login: only the packaged app, not while
     * developing.
     */
    public function isSupported(): bool
    {
        return $this->bundle() !== null;
    }

    /**
     * Whether Dockyard opens at login: its agent is there and the user did
     * not turn it off in System Settings.
     */
    public function isEnabled(): bool
    {
        return is_file($this->plist()) && ! $this->host->isLaunchAgentDisabled($this->label);
    }

    /**
     * @throws DockyardException outside the packaged app
     */
    public function enable(): void
    {
        $bundle = $this->bundle() ?? throw new DockyardException('Dockyard opens at login only once it is installed.');

        PrivateFile::put($this->plist(), $this->agent($bundle));
        $this->host->enableLaunchAgent($this->label);
    }

    public function disable(): void
    {
        @unlink($this->plist());
    }

    /**
     * Whether this run of the app came from logging in. The variable stays
     * in the environment of the app and of every process it starts until
     * the app quits, so only the start of the app asks.
     */
    public function launchedAtLogin(): bool
    {
        return $this->launchedAtLogin;
    }

    private function plist(): string
    {
        return "{$this->launchAgents}/{$this->label}.plist";
    }

    /**
     * The app bundle (`/Applications/Dockyard.app`) the code runs from, or
     * null while developing.
     */
    private function bundle(): ?string
    {
        return preg_match('#^(.+?\.app)/Contents/#', $this->basePath, $match) ? $match[1] : null;
    }

    /**
     * The agent: at login, open the app with VARIABLE in its environment.
     */
    private function agent(string $bundle): string
    {
        $arguments = ['/usr/bin/open', '--env', self::VARIABLE.'=1', '-a', $bundle];
        $strings = implode('', array_map(fn (string $argument) => "\n        <string>".htmlspecialchars($argument, ENT_XML1).'</string>', $arguments));
        $label = htmlspecialchars($this->label, ENT_XML1);

        return <<<PLIST
            <?xml version="1.0" encoding="UTF-8"?>
            <!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
            <plist version="1.0">
            <dict>
                <key>Label</key>
                <string>{$label}</string>
                <key>ProgramArguments</key>
                <array>{$strings}
                </array>
                <key>RunAtLoad</key>
                <true/>
                <key>LimitLoadToSessionType</key>
                <string>Aqua</string>
            </dict>
            </plist>

            PLIST;
    }
}
