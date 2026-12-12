<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Slug;

test('a name becomes a lowercase dns label', function (string $name, string $slug) {
    expect(Slug::make($name))->toBe($slug);
})->with([
    'spaces and capitals' => ['My Shop', 'my-shop'],
    'underscores and dots' => ['my_shop.app', 'my-shop-app'],
    'accents' => ['Café Ñandú', 'cafe-nandu'],
    'symbols' => ['shop!#$%', 'shop'],
    'at sign' => ['me@shop', 'me-at-shop'],
    'surrounding hyphens' => ['--shop--', 'shop'],
]);

test('a slug is at most 63 characters and never ends with a hyphen', function () {
    $slug = Slug::make(str_repeat('a', 62).'-b-c');

    expect($slug)->toBe(str_repeat('a', 62));
});

test('a name with nothing usable is rejected as a user error', function () {
    expect(fn () => Slug::make('!!!'))->toThrow(DockyardException::class, 'Cannot build a valid project name from [!!!].');
});

test('only dns labels are valid slugs', function (string $value, bool $valid) {
    expect(Slug::isValid($value))->toBe($valid);
})->with([
    'a label' => ['my-shop', true],
    'a single character' => ['a', true],
    'capitals' => ['Shop', false],
    'a leading hyphen' => ['-shop', false],
    'a trailing hyphen' => ['shop-', false],
    'a path' => ['../shop', false],
    'a trailing line break' => ["shop\n", false],
    'too long' => [str_repeat('a', 64), false],
]);
