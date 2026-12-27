<?php

namespace Database\Factories;

use App\Dockyard\Addons\AddonType;
use App\Models\Addon;
use App\Models\AddonDatabase;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A database for the user of its add-on, a MySQL of its own unless the test
 * gives one with for().
 *
 * @extends Factory<AddonDatabase>
 */
final class AddonDatabaseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'addon_id' => Addon::factory()->state([
                'type' => AddonType::MySql,
                'credentials' => ['database' => 'dockyard', 'username' => 'dockyard', 'password' => 'secret', 'root_password' => 'root-secret'],
            ]),
            'name' => 'database_'.Str::lower(Str::random(6)),
            'username' => 'dockyard',
        ];
    }

    /**
     * A database whose user Dockyard created.
     */
    public function withUser(string $username, string $password = 'user-secret'): static
    {
        return $this->state(['username' => $username, 'password' => $password]);
    }
}
