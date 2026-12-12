<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Slug;

beforeEach(function () {
    $this->fakeDocker();
});

test('names that dockyard uses itself are reserved', function (string $slug, bool $reserved) {
    expect(Slug::isReserved($slug))->toBe($reserved);
})->with([
    'the router project' => ['dockyard', true],
    'the domain' => ['localhost', true],
    'an add-on project' => ['dockyard-addon-db', true],
    'the name of an operation' => ['router', false],
    'a project' => ['shop', false],
    'a name that contains dockyard' => ['my-dockyard', false],
]);

test('every reserved name is a slug, so a project name can match it', function () {
    foreach (Slug::reservedNames() as $name) {
        expect(Slug::isValid($name))->toBeTrue("[{$name}] is not a slug");
    }
});

test('a name added to the configuration is reserved', function () {
    config(['dockyard.reserved.names' => [...config('dockyard.reserved.names'), 'admin']]);

    expect(Slug::isReserved('admin'))->toBeTrue();
});

test('the not registered page gets the reserved names written in', function () {
    config(['dockyard.reserved.names' => ['dockyard', 'admin']]);

    app(Dockyard::class)->sync();

    $page = file_get_contents(app(Paths::class)->errorPage('not-registered.html'));

    expect($page)
        ->toContain('{{- $reservedNames := list "dockyard" "admin" -}}')
        ->toContain('{{- $reservedPrefix := "dockyard-" -}}')
        ->not->toContain('__RESERVED_');
});
