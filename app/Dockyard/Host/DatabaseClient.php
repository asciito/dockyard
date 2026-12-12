<?php

namespace App\Dockyard\Host;

use App\Dockyard\Addons\AddonType;

/**
 * Database clients Dockyard can open an add-on's connection in, with a
 * connection URL and `open -a`, as each one documents. The order is the
 * one detection follows.
 */
enum DatabaseClient: string implements DesktopApplication
{
    case TablePlus = 'tableplus';
    case SequelAce = 'sequel-ace';
    case Postico = 'postico';

    public const DEFAULT = self::TablePlus;

    public function application(): string
    {
        return match ($this) {
            self::TablePlus => 'TablePlus',
            self::SequelAce => 'Sequel Ace',
            self::Postico => 'Postico 2',
        };
    }

    public function label(): string
    {
        return $this->application();
    }

    /**
     * The scheme of the connection URL this client takes for add-ons of
     * $type, or null when it does not open them. TablePlus: docs.tableplus.com,
     * "Connections & Command Line"; Sequel Ace: sequel-ace.com, "Connect via URL";
     * Postico 2: eggerapps.at, "Connection URLs".
     */
    public function scheme(AddonType $type): ?string
    {
        return match ($this) {
            self::TablePlus => match ($type) {
                AddonType::MySql => 'mysql',
                AddonType::MariaDb => 'mariadb',
                AddonType::Postgres => 'postgresql',
                AddonType::Redis => 'redis',
                default => null,
            },
            self::SequelAce => match ($type) {
                AddonType::MySql, AddonType::MariaDb => 'mysql',
                default => null,
            },
            self::Postico => match ($type) {
                AddonType::Postgres => 'postgresql',
                default => null,
            },
        };
    }

    public function opens(AddonType $type): bool
    {
        return $this->scheme($type) !== null;
    }

    /**
     * The official site, offered when the client is not installed.
     */
    public function downloadUrl(): string
    {
        return match ($this) {
            self::TablePlus => 'https://tableplus.com',
            self::SequelAce => 'https://sequel-ace.com',
            self::Postico => 'https://eggerapps.at/postico2/',
        };
    }
}
