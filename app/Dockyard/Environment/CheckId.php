<?php

namespace App\Dockyard\Environment;

use App\Dockyard\Support\Message;

/**
 * Each environment check, in the order the assistant, Settings and
 * `dockyard doctor` show them.
 */
enum CheckId: string
{
    /** The user's Docker: its CLI, with the Compose and Buildx plugins. */
    case Docker = 'docker';

    /** The CPUs and memory the user's Docker gives its containers. */
    case DockerResources = 'docker-resources';

    case Homebrew = 'homebrew';

    /** What the Dockyard machine needs from Homebrew: Colima, docker and its plugins. */
    case Tools = 'tools';

    /** mkcert and nss, which issue the certificates and make Firefox trust the CA. */
    case Mkcert = 'mkcert';

    /** Whether the Dockyard machine exists. */
    case Machine = 'machine';

    /** Whether the Docker in use answers: the Dockyard machine runs, or the user's Docker does. */
    case Running = 'running';

    /** The router's ports, 80 and 443 unless the user chose others. */
    case Ports = 'ports';

    /** Whether *.localhost resolves. */
    case Dns = 'dns';

    /** The local certificate authority, created and trusted by macOS. */
    case Ca = 'ca';

    /** The `dockyard` command, installed and from this installation. */
    case Cli = 'cli';

    public function title(): Message
    {
        return match ($this) {
            self::Docker => new Message('Your Docker'),
            self::DockerResources => new Message('Resources of your Docker'),
            self::Homebrew => new Message('Homebrew'),
            self::Tools => new Message('Tools of the Dockyard machine'),
            self::Mkcert => new Message('mkcert'),
            self::Machine => new Message('Dockyard machine'),
            self::Running => new Message('Docker running'),
            self::Ports => new Message('Router ports'),
            self::Dns => new Message('.localhost names'),
            self::Ca => new Message('Local certificate authority'),
            self::Cli => new Message('dockyard command'),
        };
    }
}
