<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Support\Paths;
use Tests\Support\RacedFolders;

/*
 * The app, the supervisor and the CLI can all start at once and create the
 * same folders.
 */

test('a folder that appears while the home is being created is not an error', function () {
    RacedFolders::reset();
    stream_wrapper_register('raced', RacedFolders::class);

    try {
        (new Paths('raced://dockyard'))->ensure();
    } finally {
        stream_wrapper_unregister('raced');
    }

    expect(RacedFolders::$created)->toContain('raced://dockyard');
});

test('a folder that cannot be created still fails and says why', function () {
    $file = tempnam(sys_get_temp_dir(), 'dockyard-in-the-way');

    try {
        expect(fn () => (new Paths("{$file}/dockyard"))->ensure())
            ->toThrow(RuntimeException::class, "Cannot create the folder {$file}/dockyard: mkdir():");
    } finally {
        unlink($file);
    }
});

test('the folder of the app log tolerates the same race', function () {
    RacedFolders::reset();
    stream_wrapper_register('raced', RacedFolders::class);
    app()->useStoragePath('raced://storage');

    try {
        $folder = app(Dockyard::class)->appLogs();
    } finally {
        stream_wrapper_unregister('raced');
    }

    expect($folder)->toBe('raced://storage/logs');
});

test('a folder created by someone else is accepted by the shared helper', function () {
    RacedFolders::reset();
    stream_wrapper_register('raced', RacedFolders::class);

    try {
        Paths::createFolder('raced://throwaway', 0700);
    } finally {
        stream_wrapper_unregister('raced');
    }

    expect(RacedFolders::$created)->toContain('raced://throwaway');
});

test('every named path is the one callers used to build by hand', function (string $accessor, array $arguments, Closure $before) {
    $paths = app(Paths::class);

    expect($paths->{$accessor}(...$arguments))->toBe($before($paths));
})->with([
    'caddyfile' => ['caddyfile', [], fn (Paths $p) => $p->router().'/Caddyfile'],
    'snapshotDockerfile' => ['snapshotDockerfile', [], fn (Paths $p) => $p->router().'/snapshot.Dockerfile'],
    'routerSnapshot' => ['routerSnapshot', ['snapshot.mjs'], fn (Paths $p) => $p->router().'/snapshot/snapshot.mjs'],
    'siteFiles' => ['siteFiles', [], fn (Paths $p) => $p->sites().'/*.caddy'],
    'appliedSites' => ['appliedSites', [], fn (Paths $p) => $p->sites().'/custom'],
    'appliedSiteFiles' => ['appliedSiteFiles', [], fn (Paths $p) => $p->sites().'/custom/*.caddy'],
    'thumbnailFiles' => ['thumbnailFiles', [], fn (Paths $p) => $p->thumbnails().'/*.jpg'],
    'certificateFiles' => ['certificateFiles', [], fn (Paths $p) => $p->certs().'/*.pem'],
    'caCertificate' => ['caCertificate', [], fn (Paths $p) => $p->caRoot().'/rootCA.pem'],
    'caKey' => ['caKey', [], fn (Paths $p) => $p->caRoot().'/rootCA-key.pem'],
    'customFiles' => ['customFiles', [], fn (Paths $p) => $p->custom().'/*'],
    'generatedComposeFiles' => ['generatedComposeFiles', [], fn (Paths $p) => $p->composes().'/*.yml'],
    'stateFiles' => ['stateFiles', [], fn (Paths $p) => $p->state().'/*.json'],
    'machineSocket' => ['machineSocket', ['dockyard'], fn (Paths $p) => $p->colimaHome().'/dockyard/docker.sock'],
    'dockerConfigFile' => ['dockerConfigFile', [], fn (Paths $p) => $p->dockerConfig().'/config.json'],
    'config' => ['config', [], fn (Paths $p) => $p->home().'/config.json'],
]);
