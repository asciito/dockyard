<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Models\Project;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
});

test('unlink removes the registry entry, site and certificate', function () {
    $this->linked('api');
    $paths = app(Paths::class);
    file_put_contents($paths->certificate('api'), 'x');

    app(Dockyard::class)->unlink('api');

    expect(app(Dockyard::class)->project('api'))->toBeNull();
    expect($paths->site('api'))->not->toBeFile();
    expect($paths->certificate('api'))->not->toBeFile();
});

test('unlink stops the project but keeps its folder and volumes', function () {
    $path = $this->linked('api')->path;

    app(Dockyard::class)->unlink('api');

    expect($path)->toBeDirectory();
    $this->assertComposeRan('api', ['down', '--remove-orphans', '--timeout', '5'], files: []);
});

test('an unlink whose containers do not stop keeps the project', function () {
    $this->fakeDocker(results: ["*'down'*" => Process::result(errorOutput: 'cannot stop container', exitCode: 1)]);
    $this->linked('api');

    expect(fn () => app(Dockyard::class)->unlink('api'))
        ->toThrow(DockyardException::class, 'cannot stop container');

    expect(Project::findBySlug('api'))->not->toBeNull();
    expect(app(Paths::class)->site('api'))->toBeFile();
});

test('unlink removes the thumbnail and leaves nothing of the project in the home', function () {
    $this->linked('shop');
    $paths = app(Paths::class);
    $thumbnail = $paths->thumbnail('shop');
    file_put_contents($thumbnail, 'jpeg');
    $files = [
        $thumbnail,
        $paths->operation('project.shop'), $paths->log('project.shop'),
        $paths->operation('thumbnail.shop'), $paths->log('thumbnail.shop'),
        $paths->thumbnailLock('shop'),
    ];
    foreach ($files as $file) {
        file_put_contents($file, 'x');
    }

    app(Dockyard::class)->unlink('shop');

    foreach ($files as $file) {
        expect($file)->not->toBeFile();
    }
});
