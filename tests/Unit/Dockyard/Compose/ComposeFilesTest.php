<?php

use App\Dockyard\Compose\ComposeFiles;

test('the project override goes on top of the compose files of the folder', function () {
    $path = $this->projectFolder('shop', [
        'compose.yaml' => "services: {}\n",
        'compose.override.yml' => "services: {}\n",
        'compose.dockyard.yml' => "services: {}\n",
    ]);
    $files = new ComposeFiles;

    expect($files->withProjectOverride($path, $files->locateAll($path)))
        ->toBe(["{$path}/compose.yaml", "{$path}/compose.override.yml", "{$path}/compose.dockyard.yml"]);
});

test('the project override is the first of its names that exists', function () {
    $path = $this->projectFolder('shop', [
        'docker-compose.dockyard.yml' => "services: {}\n",
        'compose.dockyard.yaml' => "services: {}\n",
    ]);

    expect((new ComposeFiles)->projectOverride($path))->toBe("{$path}/compose.dockyard.yaml");
});

test('a folder with only the project override has no compose file of its own', function () {
    $path = $this->projectFolder('shop', ['compose.dockyard.yml' => "services: {}\n"]);
    $files = new ComposeFiles;

    expect($files->locate($path))->toBeNull()
        ->and($files->withProjectOverride($path, $files->locateAll($path)))->toBe([]);
});

test('a project override that COMPOSE_FILE lists is not passed twice', function () {
    $path = $this->projectFolder('shop', [
        'compose.yaml' => "services: {}\n",
        'compose.dockyard.yml' => "services: {}\n",
        '.env' => "COMPOSE_FILE=compose.dockyard.yml:compose.yaml\n",
    ]);
    $files = new ComposeFiles;

    expect($files->withProjectOverride($path, $files->locateAll($path)))
        ->toBe(["{$path}/compose.dockyard.yml", "{$path}/compose.yaml"]);
});
