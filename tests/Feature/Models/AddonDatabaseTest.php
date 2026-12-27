<?php

use App\Models\Addon;
use App\Models\AddonDatabase;
use Illuminate\Database\UniqueConstraintViolationException;

test('a database name is not repeated in its add-on, and can be in another', function () {
    $addon = Addon::factory()->create();
    AddonDatabase::factory()->for($addon)->create(['name' => 'shop']);
    AddonDatabase::factory()->create(['name' => 'shop']);

    expect(fn () => AddonDatabase::factory()->for($addon)->create(['name' => 'shop']))
        ->toThrow(UniqueConstraintViolationException::class);
});
