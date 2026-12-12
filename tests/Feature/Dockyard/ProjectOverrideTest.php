<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;

/*
 * A folder's compose.dockyard.yml is merged on top of the compose the
 * project runs with, the generated one or its own, so it can add or change
 * services without writing a whole compose file.
 */

beforeEach(function () {
    $this->fakeDocker();
});

/** A project override that adds a routed service and removes the scheduler of the Laravel draft. */
const SEARCH_OVERRIDE = <<<'YAML'
services:
  scheduler: !reset null
  search:
    image: getmeili/meilisearch
    expose: ["7700"]
    networks: [default, dockyard]
    labels:
      dockyard.host: search
YAML;

/** A Laravel folder with only a project override. */
function laravelFolderWithOverride(string $override = SEARCH_OVERRIDE): string
{
    return test()->projectFolder('Shop', [
        'composer.json' => '{"require":{"laravel/framework":"^12.0"}}',
        'compose.dockyard.yml' => $override,
    ]);
}

test('a folder with only a project override is linked with a generated compose under it', function () {
    $path = laravelFolderWithOverride();
    $dockyard = app(Dockyard::class);

    expect($dockyard->preview($path)->generatesCompose)->toBeTrue();

    $project = $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);

    expect($dockyard->isGenerated($project))->toBeTrue()
        ->and($dockyard->projectComposeFiles($project))->toBe([app(Paths::class)->generatedCompose('shop'), "{$path}/compose.dockyard.yml"])
        ->and($project->services()->orderBy('name')->pluck('name')->all())->toBe(['app', 'queue', 'search']);
});

test('a service of the project override is routed like any other', function () {
    $path = laravelFolderWithOverride();
    $dockyard = app(Dockyard::class);

    $project = $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);

    expect($dockyard->inspect($project)->routes)->toBe(['search' => ['service' => 'search', 'port' => 7700]])
        ->and((string) file_get_contents(app(Paths::class)->override('shop')))->toContain('shop-search');
});

test('a generated project starts with the project override between its compose and the dockyard override', function () {
    $path = laravelFolderWithOverride();
    $dockyard = app(Dockyard::class);
    $project = $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);

    $dockyard->start('shop');

    $this->assertComposeRan($project->composeProjectName(), ['up', '-d', '--remove-orphans'], files: [
        app(Paths::class)->generatedCompose('shop'),
        "{$path}/compose.dockyard.yml",
        app(Paths::class)->override('shop'),
    ], directory: $path);
});

test('a project with its own compose starts with the project override on top of it', function () {
    $path = $this->projectFolder('shop', [
        'compose.yaml' => $this->routableCompose(alias: 'shop'),
        'compose.dockyard.yml' => "services:\n  search:\n    image: getmeili/meilisearch\n",
    ]);
    $dockyard = app(Dockyard::class);
    $project = $dockyard->link($path, https: false);

    $dockyard->start('shop');

    expect($dockyard->isGenerated($project))->toBeFalse();
    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans'], files: [
        "{$path}/compose.yaml",
        "{$path}/compose.dockyard.yml",
        app(Paths::class)->override('shop'),
    ], directory: $path);
});

test('saving a generated compose reads it with the project override on top', function () {
    $path = laravelFolderWithOverride("services:\n  app:\n    labels:\n      dockyard.port: \"9000\"\n");
    $dockyard = app(Dockyard::class);
    $draft = $dockyard->draftCompose($path, 'shop');
    $dockyard->link($path, compose: $draft, https: false);

    $dockyard->saveCompose('shop', $draft);

    expect($dockyard->project('shop')->webService->port)->toBe(9000);
});

test('a project override that is not valid yaml stops the registration and names the file', function () {
    $path = laravelFolderWithOverride("services: [unclosed\n");
    $dockyard = app(Dockyard::class);

    expect(fn () => $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop')))
        ->toThrow(DockyardException::class, 'In compose.dockyard.yml: The compose file is not valid YAML');

    expect($dockyard->project('shop'))->toBeNull();
});
