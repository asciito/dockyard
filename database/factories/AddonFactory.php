<?php

namespace Database\Factories;

use App\Dockyard\Addons\AddonType;
use App\Models\Addon;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Redis add-ons on its default port, named like their key.
 *
 * @extends Factory<Addon>
 */
final class AddonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $key = 'redis-'.Str::lower(Str::random(6));

        return [
            'key' => $key,
            'name' => $key,
            'type' => AddonType::Redis,
            'version' => AddonType::Redis->versions()[0],
            'ports' => ['main' => 6379],
            'credentials' => ['password' => 'secret'],
        ];
    }
}
