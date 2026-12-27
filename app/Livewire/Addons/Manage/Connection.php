<?php

namespace App\Livewire\Addons\Manage;

use App\Dockyard\Addons\DatabaseLogin;
use App\Dockyard\Dockyard;
use App\Dockyard\Support\ConnectionDetails;
use App\Models\Addon;
use App\View\InlineCode;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

/**
 * The Connection section: how to reach the add-on from other containers or
 * from the Mac, the values to copy and its `.env`. Nothing here changes
 * while the panel is open but through the other sections, so it does not
 * poll: it is mounted again each time it is shown. The Databases section
 * mounts it for one database, with the credentials of its user.
 */
class Connection extends Section
{
    /** Connection details as seen from other containers (network) or from the Mac. */
    public string $context = 'network';

    /** The database to connect to, by name; null for the add-on's own credentials. */
    #[Locked]
    public ?string $database = null;

    public function render(Dockyard $dockyard): View
    {
        $addon = $this->addon();
        $login = $this->database === null ? null : $dockyard->addonDatabases($addon)->firstWhere('name', '===', $this->database)?->login();

        // The database was removed elsewhere: its dialog goes away with the next render of the section.
        if ($this->database !== null && $login === null) {
            return view('livewire.addons.manage.loading');
        }

        $connection = $this->context === 'mac' ? $dockyard->addonConnectionFromMac($addon, $login) : $dockyard->addonConnection($addon, $login);
        $network = $dockyard->sharedNetwork();

        return view('livewire.addons.manage.connection', [
            'connection' => $connection,
            'details' => $this->details($addon, $connection, $dockyard->addonWebUrl($addon), $login),
            'reach' => InlineCode::sentence('Any container on the :network network reaches it as :address. Dockyard projects are already on that network.', [
                'network' => $network,
                'address' => $connection->host.':'.$connection->port,
            ]),
            'joinSnippet' => $dockyard->networkJoinSnippet(),
        ]);
    }

    /**
     * The values to copy. Passwords and the URL, which carries one, stay
     * hidden until asked.
     *
     * @return list<array{label: string, value: string, secret: bool}>
     */
    private function details(Addon $addon, ConnectionDetails $connection, ?string $web, ?DatabaseLogin $login): array
    {
        $credentials = $login === null ? $addon->credentials : get_object_vars($login);
        $details = [
            ['label' => __('Host'), 'value' => $connection->host, 'secret' => false],
            ['label' => __($addon->type->portLabels()['main']), 'value' => (string) $connection->port, 'secret' => false],
        ];

        foreach ($addon->type->connectionFields() as $field => $label) {
            $details[] = ['label' => __($label), 'value' => (string) $credentials[$field], 'secret' => $addon->type->isSecret($field)];
        }

        if ($web !== null) {
            $details[] = ['label' => __($addon->type->portLabels()['web']), 'value' => $web, 'secret' => false];
        }

        if ($connection->url !== null) {
            $details[] = ['label' => __('Connection URL'), 'value' => $connection->url, 'secret' => true];
        }

        return $details;
    }
}
