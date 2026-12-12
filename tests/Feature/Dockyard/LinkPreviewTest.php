<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;

beforeEach(function () {
    $this->fakeDocker();
});

test('a preview shows what linking a folder would do without registering it', function () {
    $path = $this->projectFolder('Blog API', ['compose.yaml' => $this->routableCompose(alias: 'blog-api'), 'composer.json' => '{"require":{"laravel/framework":"^12"}}']);

    $preview = app(Dockyard::class)->preview($path);

    expect($preview->name)->toBe('Blog API')
        ->and($preview->slug)->toBe('blog-api')
        ->and($preview->domain())->toBe('blog-api.localhost')
        ->and($preview->stack?->framework)->toBe('laravel')
        ->and($preview->report?->suggestedService)->toBe('web')
        ->and($preview->generatesCompose)->toBeFalse()
        ->and($preview->needsComposeConfirmation())->toBeTrue()
        ->and($preview->relinks())->toBeFalse();

    expect(app(Dockyard::class)->projects())->toBeEmpty();
});

test('a folder without compose is previewed with one to generate', function () {
    $path = $this->projectFolder('landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);

    $preview = app(Dockyard::class)->preview($path);

    expect($preview->generatesCompose)->toBeTrue()
        ->and($preview->needsComposeConfirmation())->toBeFalse();
});

test('a registered folder is previewed as an update that asks nothing', function () {
    $project = $this->linked('shop');

    $preview = app(Dockyard::class)->preview($project->path);

    expect($preview->relinks())->toBeTrue()
        ->and($preview->needsComposeConfirmation())->toBeFalse()
        ->and($preview->conflict)->toBeNull();
});

test('a registered folder with a generated compose does not get another one', function () {
    $path = $this->projectFolder('landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);
    $dockyard->link($path, compose: $dockyard->draftCompose($path, 'landing'));

    $preview = $dockyard->preview($path);

    expect($preview->generatesCompose)->toBeFalse();
});

test('a name that would change the domain of a registered folder is flagged and the folder keeps its slug', function () {
    $project = $this->linked('shop');

    $preview = app(Dockyard::class)->preview($project->path, 'Tienda');

    expect($preview->changesRegisteredSlug)->toBeTrue()
        ->and($preview->slug)->toBe('shop');
});

test('a name another folder uses is previewed with that folder as the conflict', function () {
    $other = $this->linked('shop')->path;
    $path = $this->projectFolder('store', ['compose.yaml' => $this->routableCompose()]);

    $preview = app(Dockyard::class)->preview($path, 'shop');

    expect($preview->conflict)->toBe($other);
});

test('the name is checked before there is a folder', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'db');

    $reserved = app(Dockyard::class)->preview('', 'dockyard');
    $addon = app(Dockyard::class)->preview('', 'db');

    expect($reserved->reserved)->toBeTrue()
        ->and($reserved->folderExists())->toBeFalse()
        ->and($addon->takenByAddon)->toBeTrue()
        ->and($addon->stack)->toBeNull();
});

test('a name of 0 is kept instead of the folder name', function () {
    $path = $this->projectFolder('Blog API', ['compose.yaml' => $this->routableCompose(alias: 'blog-api')]);

    $preview = app(Dockyard::class)->preview($path, '0');

    expect($preview->name)->toBe('0')
        ->and($preview->slug)->toBe('0');
});
