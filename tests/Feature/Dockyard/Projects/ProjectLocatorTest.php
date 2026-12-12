<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Projects\ProjectLocator;
use App\Models\Project;

/*
 * The CLI works on the project of the folder it runs in (the same folder
 * written another way is still that project).
 */

test('a project is found by its folder with a trailing slash', function () {
    $path = $this->projectFolder('shop');
    Project::factory()->create(['slug' => 'shop', 'path' => $path]);

    expect(app(ProjectLocator::class)->at($path.'/')?->slug)->toBe('shop');
});

test('a project is found by its folder written in another case where the disk ignores case', function () {
    $path = $this->projectFolder('Shop');
    Project::factory()->create(['slug' => 'shop', 'path' => $path]);

    expect(app(ProjectLocator::class)->at(dirname($path).'/SHOP')?->slug)->toBe('shop');
})->skip(fn () => ! is_dir(strtoupper(sys_get_temp_dir())), 'the temporary folder is on a disk that tells case apart');

test('the deepest registered folder contains a path', function () {
    $outer = $this->projectFolder('monorepo');
    $inner = $this->projectFolder('monorepo/apps/shop/src');
    Project::factory()->create(['slug' => 'monorepo', 'path' => $outer]);
    Project::factory()->create(['slug' => 'shop', 'path' => dirname($inner)]);
    $locator = app(ProjectLocator::class);

    expect($locator->containing($inner)?->slug)->toBe('shop');
    expect($locator->containing($outer.'/docs')?->slug)->toBe('monorepo');
});

test('a folder that only starts like a registered one is not contained in it', function () {
    Project::factory()->create(['slug' => 'shop', 'path' => $this->projectFolder('shop')]);

    expect(app(ProjectLocator::class)->containing($this->projectFolder('shop-admin')))->toBeNull();
});

test('resolving without a slug needs a registered folder', function () {
    expect(fn () => app(ProjectLocator::class)->resolve(null, $this->projectFolder('elsewhere')))
        ->toThrow(DockyardException::class, 'No project is registered for the current directory.');
});

test('resolving with a slug ignores the folder', function () {
    Project::factory()->create(['slug' => 'shop']);
    Project::factory()->create(['slug' => 'blog', 'path' => $this->projectFolder('blog')]);

    expect(app(ProjectLocator::class)->resolve('shop', $this->projectFolder('blog'))->slug)->toBe('shop');
});

test('resolving a slug of 0 finds that project instead of the folder one', function () {
    Project::factory()->create(['slug' => '0']);
    Project::factory()->create(['slug' => 'blog', 'path' => $this->projectFolder('blog')]);

    expect(app(ProjectLocator::class)->resolve('0', $this->projectFolder('blog'))->slug)->toBe('0');
});
