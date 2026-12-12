<?php

use App\Dockyard\Operations\OperationKey;

test('a key reads back from its value', function (OperationKey $key, string $value, string $fileName) {
    expect($key->value())->toBe($value)
        ->and((string) $key)->toBe($value)
        ->and($key->fileName())->toBe($fileName)
        ->and(OperationKey::parse($value))->toEqual($key)
        ->and(OperationKey::fromFileName($fileName))->toEqual($key);
})->with([
    'a project' => [fn () => OperationKey::project('shop'), 'project:shop', 'project.shop'],
    'an add-on' => [fn () => OperationKey::addon('mysql'), 'addon:mysql', 'addon.mysql'],
    'a thumbnail' => [fn () => OperationKey::thumbnail('shop'), 'thumbnail:shop', 'thumbnail.shop'],
    'the router' => [fn () => OperationKey::router(), 'router', 'router'],
    'the teardown' => [fn () => OperationKey::teardown(), 'teardown', 'teardown'],
    'every thumbnail' => [fn () => OperationKey::thumbnails(), 'thumbnails', 'thumbnails'],
    'the certificate authority' => [fn () => OperationKey::certificateAuthority(), 'ca', 'ca'],
    'the dockyard command' => [fn () => OperationKey::cli(), 'cli', 'cli'],
]);

test('a project named like an operation does not share its files', function () {
    expect(OperationKey::project('router')->fileName())->not->toBe(OperationKey::router()->fileName())
        ->and(OperationKey::project('teardown')->fileName())->not->toBe(OperationKey::teardown()->fileName());
});

test('a file name that is not of a key reads as no key', function (string $name) {
    expect(OperationKey::fromFileName($name))->toBeNull();
})->with([
    'the quit request' => '_quit',
    'an unknown type' => 'deploy.shop',
    'a project without a slug' => 'project',
    'a subject with a dot' => 'project.shop.web',
]);

test('a value that is not a key is rejected', function (string $value) {
    expect(fn () => OperationKey::parse($value))->toThrow(InvalidArgumentException::class, "[{$value}] is not a valid operation key.")
        ->and(OperationKey::tryParse($value))->toBeNull();
})->with([
    'an unknown type' => 'deploy:shop',
    'a bare slug' => 'shop',
    'a project without a slug' => 'project',
    'an empty subject' => 'project:',
    'the router with a subject' => 'router:shop',
    'a subject that is a path' => 'project:../x',
    'a subject with a separator' => 'project:shop:web',
    'a subject with a dot' => 'project:shop.web',
    'an uppercase subject' => 'project:Shop',
    'a subject with a trailing line break' => "project:shop\n",
    'nothing' => '',
]);
