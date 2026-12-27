<?php

namespace App\Dockyard\Addons;

use SensitiveParameter;

/**
 * The credentials that open one database of an add-on: its own
 * (Addon::$credentials), its administrator's (AddonType::administrator()) or
 * those of a database Dockyard created in it (AddonDatabase::login()).
 */
final readonly class DatabaseLogin
{
    public function __construct(
        public string $database,
        public string $username,
        #[SensitiveParameter] public string $password,
    ) {}
}
