<?php

use App\Dockyard\Support\HomeDirectory;

/*
 * One place finds the home, and it never falls back to a shared folder.
 */

test('the home comes from the environment first', function () {
    expect(HomeDirectory::choose('/Users/jane/', '/Users/other'))->toBe('/Users/jane');
});

test('without HOME the account home is used', function (mixed $environment) {
    expect(HomeDirectory::choose($environment, '/Users/jane'))->toBe('/Users/jane');
})->with([
    'missing' => null,
    'unset' => false,
    'empty' => '',
    'relative' => 'jane',
    'the root folder' => '/',
]);

test('without any home it fails instead of using a shared folder', function () {
    expect(fn () => HomeDirectory::choose(null, null))->toThrow(RuntimeException::class, "Could not find the user's home folder");
});

test('a leading tilde expands to the home', function () {
    $home = HomeDirectory::user();

    expect(HomeDirectory::expand('~'))->toBe($home);
    expect(HomeDirectory::expand('~/Code/shop'))->toBe($home.'/Code/shop');
    expect(HomeDirectory::expand('~jane/shop'))->toBe('~jane/shop');
    expect(HomeDirectory::expand('/srv/shop'))->toBe('/srv/shop');
});
