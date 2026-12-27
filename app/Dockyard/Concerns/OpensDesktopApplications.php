<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Addons\DatabaseLogin;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Host\DesktopApplication;
use App\Dockyard\Host\Editor;
use App\Dockyard\Host\Terminal;
use App\Models\Addon;

/**
 * Dockyard's API for the applications of the Mac it opens: the editor, the
 * terminal and the database client. Each one is the user's choice or, when
 * they chose none, the first of its list that is installed. Only Dockyard
 * uses it: it calls Dockyard's collaborators.
 */
trait OpensDesktopApplications
{
    public function editor(): Editor
    {
        return $this->settings->editor() ?? $this->firstInstalled(Editor::cases()) ?? Editor::DEFAULT;
    }

    public function terminalApp(): Terminal
    {
        return $this->settings->terminal() ?? $this->firstInstalled(Terminal::cases()) ?? Terminal::DEFAULT;
    }

    public function databaseClient(): DatabaseClient
    {
        return $this->settings->databaseClient() ?? $this->firstInstalled(DatabaseClient::cases()) ?? DatabaseClient::DEFAULT;
    }

    /**
     * Open $path (a folder or a file) in the editor.
     *
     * @throws DockyardException when the editor is not installed
     */
    public function openInEditor(string $path): void
    {
        $this->host->openInEditor($path, $this->editor());
    }

    /**
     * Open the terminal in the folder $path.
     *
     * @throws DockyardException when the terminal is not installed
     */
    public function openTerminal(string $path): void
    {
        $this->host->openTerminal($path, $this->terminalApp());
    }

    /**
     * Open the add-on in the database client, which connects right away.
     * False when the client did not open it: it is not installed. $login as
     * in ManagesAddons::addonConnection().
     *
     * @throws DockyardException when the client does not open add-ons of its type
     */
    public function openInDatabaseClient(Addon $addon, ?DatabaseLogin $login = null): bool
    {
        $client = $this->databaseClient();
        $url = $this->addons->clientUrl($addon, $client, $login)
            ?? throw new DockyardException(':client does not open :type add-ons.', ['client' => $client->label(), 'type' => $addon->type->label()]);

        return $this->host->openWith($client->application(), $url);
    }

    /**
     * @template TApplication of DesktopApplication
     *
     * @param  list<TApplication>  $applications
     * @return TApplication|null
     */
    private function firstInstalled(array $applications): ?DesktopApplication
    {
        foreach ($applications as $application) {
            if ($this->host->hasApplication($application->application())) {
                return $application;
            }
        }

        return null;
    }
}
