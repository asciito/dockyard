<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\LinkPreview;

/*
 * Importing a folder registers at once its subfolders that have their own
 * compose file (patrones.md#importar-una-carpeta).
 */

beforeEach(function () {
    $this->fakeDocker();
});

/**
 * Each subfolder found, with why it cannot be imported (null: it can).
 *
 * @return array<string, ?string>
 */
function importableIn(string $folder): array
{
    $found = [];

    foreach (app(Dockyard::class)->importable($folder) as $preview) {
        $found[basename($preview->path)] = $preview->importBlocker();
    }

    return $found;
}

test('the subfolders with a compose file are listed by name', function () {
    $compose = test()->routableCompose();
    $code = dirname($this->projectFolder('Code/shop', ['compose.yaml' => $compose]));
    $this->projectFolder('Code/Blog', ['docker-compose.yml' => $compose]);
    $this->projectFolder('Code/notes', ['index.html' => '<h1>Notes</h1>']);
    $this->projectFolder('Code/.cache', ['compose.yaml' => $compose]);

    expect(importableIn($code))->toBe(['Blog' => null, 'shop' => null]);
});

test('a subfolder that cannot be imported says why', function () {
    $compose = $this->routableCompose();
    $code = dirname($this->projectFolder('Code/blog', ['compose.yaml' => $compose]));
    app(Dockyard::class)->link("{$code}/blog", https: false);
    app(Dockyard::class)->link($this->projectFolder('Elsewhere/shop', ['compose.yaml' => $compose]), https: false);
    $this->projectFolder('Code/shop', ['compose.yaml' => $compose]);
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    $this->projectFolder('Code/cache', ['compose.yaml' => $compose]);
    $this->projectFolder('Code/wiki', ['compose.yaml' => "services: [\n"]);

    expect(importableIn($code))->toBe(['blog' => 'registered', 'cache' => 'name', 'shop' => 'name', 'wiki' => 'compose']);
});

test('two subfolders with the same slug cannot both be imported', function () {
    $compose = $this->routableCompose();
    $code = dirname($this->projectFolder('Code/My App', ['compose.yaml' => $compose]));
    $this->projectFolder('Code/my-app', ['compose.yaml' => $compose]);

    $previews = app(Dockyard::class)->importable($code);

    expect(array_map(fn (LinkPreview $preview) => $preview->importBlocker(), $previews))->toBe([null, 'name']);
});

test('a folder whose path has brackets lists its subfolders', function () {
    $compose = test()->routableCompose();
    $code = dirname($this->projectFolder('Code [old]/shop', ['compose.yaml' => $compose]));

    expect(importableIn($code))->toBe(['shop' => null]);
});

test('an empty path is not the working directory', function () {
    $dockyard = app(Dockyard::class);
    $working = dirname($this->projectFolder('Working/shop', ['compose.yaml' => $this->routableCompose()]));
    $previous = getcwd();
    chdir($working);

    try {
        $listed = $dockyard->importable('');
    } finally {
        chdir($previous);
    }

    expect($listed)->toBe([])
        ->and(fn () => $dockyard->link(''))->toThrow(DockyardException::class, 'does not exist')
        ->and(fn () => $dockyard->assertCanLink(''))->toThrow(DockyardException::class, 'does not exist');
});
