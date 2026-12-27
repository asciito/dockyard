<?php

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
