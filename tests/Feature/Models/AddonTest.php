<?php

use App\Dockyard\Addons\AddonType;
use App\Models\Addon;
use Illuminate\Database\UniqueConstraintViolationException;

test('two add-ons cannot share a key', function () {
    Addon::factory()->create(['key' => 'cache']);

    expect(fn () => Addon::factory()->create(['key' => 'cache']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('two add-ons cannot share a name', function () {
    Addon::factory()->create(['name' => 'cache']);

    expect(fn () => Addon::factory()->create(['name' => 'cache']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('an add-on reads back its type, ports and credentials', function () {
    $addon = Addon::factory()->create([
        'type' => AddonType::RustFs,
        'ports' => ['main' => 9000, 'web' => 9001],
        'credentials' => ['username' => 'dockyard', 'password' => 'secret', 'bucket' => 'media'],
    ])->fresh();

    expect($addon->type)->toBe(AddonType::RustFs)
        ->and($addon->ports)->toBe(['main' => 9000, 'web' => 9001])
        ->and($addon->credentials)->toBe(['username' => 'dockyard', 'password' => 'secret', 'bucket' => 'media']);
});
