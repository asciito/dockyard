<?php

namespace App\Dockyard\Runtime;

/**
 * The engines of the user's Docker that Dockyard knows how to open when
 * it does not answer. Each is recognised by the address of
 * the Docker context in use (DockerContext::engine()).
 */
enum DockerEngine: string
{
    case DockerDesktop = 'Docker Desktop';
    case OrbStack = 'OrbStack';
    case RancherDesktop = 'Rancher Desktop';
    case Colima = 'Colima';

    /**
     * The app `open -ga` launches, or null for Colima, which is started
     * with its own command.
     */
    public function application(): ?string
    {
        return match ($this) {
            self::DockerDesktop => 'Docker',
            self::OrbStack => 'OrbStack',
            self::RancherDesktop => 'Rancher Desktop',
            self::Colima => null,
        };
    }
}
