<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Models\Project;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
});

test('rename gives the project a new slug, name and domain', function () {
    $linked = $this->linked('api', https: false);
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    file_put_contents($paths->thumbnail('api'), 'png');
    file_put_contents($paths->log('project.api'), 'started');

    $project = $dockyard->rename('api', 'Backend');

    expect([$project->id, $project->slug, $project->name])->toBe([$linked->id, 'backend', 'Backend']);
    expect($project->webService->name)->toBe('web');
    expect($dockyard->projects()->keys()->all())->toBe(['backend']);
    expect($paths->site('backend'))->toBeFile();
    expect(file_get_contents($paths->override('backend')))->toContain('- backend');
    expect(file_get_contents($paths->thumbnail('backend')))->toBe('png');
    expect($paths->site('api'))->not->toBeFile();
    expect($paths->override('api'))->not->toBeFile();
    expect($paths->thumbnail('api'))->not->toBeFile();
    expect($paths->log('project.api'))->not->toBeFile();
});

test('rename stops the running containers and keeps their compose project', function () {
    $this->fakeDocker(['api' => ['web' => 'running', 'db' => 'running']]);
    $this->linked('api');

    $project = app(Dockyard::class)->rename('api', 'Backend');

    $this->assertComposeRan('api', ['down', '--remove-orphans', '--timeout', '10'], files: []);
    expect($project->composeProjectName())->toBe('api');
});

test('rename of a stopped project stops nothing', function () {
    $this->fakeDocker();
    $this->linked('api');

    app(Dockyard::class)->rename('api', 'Backend');

    $this->assertComposeDidntRun('api', 'down');
});

test('a rename whose containers do not stop keeps the old entry', function () {
    $this->fakeDocker(['api' => ['web' => 'running']], ["*'down'*" => Process::result(errorOutput: 'cannot stop container', exitCode: 1)]);
    $this->linked('api');

    expect(fn () => app(Dockyard::class)->rename('api', 'Backend'))
        ->toThrow(DockyardException::class, 'cannot stop container');

    expect(Project::findBySlug('api'))->not->toBeNull();
    expect(Project::findBySlug('backend'))->toBeNull();
});

test('a renamed project keeps its compose project when it is linked again', function () {
    $project = $this->linked('api');
    app(Dockyard::class)->rename('api', 'Backend');

    $relinked = app(Dockyard::class)->link($project->path);

    expect($relinked->composeProjectName())->toBe('api');
});

test('renaming back to the first name leaves the slug as compose project', function () {
    $this->linked('api');
    app(Dockyard::class)->rename('api', 'Backend');

    $project = app(Dockyard::class)->rename('backend', 'API');

    expect($project->compose_project)->toBeNull();
    expect($project->composeProjectName())->toBe('api');
});

test('a new project with the old name of a renamed one gets another compose project', function () {
    $this->linked('api', https: false);
    app(Dockyard::class)->rename('api', 'Backend');

    $project = app(Dockyard::class)->link($this->projectFolder('other/api', ['compose.yaml' => $this->routableCompose(alias: 'api')]));

    expect($project->slug)->toBe('api');
    expect($project->composeProjectName())->toBe('api-1');
});

test('rename to a name with the same slug only changes the display name', function () {
    $this->linked('api');

    $project = app(Dockyard::class)->rename('api', 'API');

    expect([$project->slug, $project->name])->toBe(['api', 'API']);
});

test('rename refuses a name with nothing to make a domain from', function () {
    $this->linked('api');

    expect(fn () => app(Dockyard::class)->rename('api', "\n\\ "))
        ->toThrow(DockyardException::class, 'no letters or digits');
    expect(fn () => app(Dockyard::class)->rename('api', '¡!'))
        ->toThrow(DockyardException::class, 'no letters or digits');
});

test('a rejected rename keeps the old entry', function () {
    $this->linked('api');
    $this->linked('backend');

    expect(fn () => app(Dockyard::class)->rename('api', 'Backend'))
        ->toThrow(DockyardException::class, 'already used');

    expect(Project::findBySlug('api'))->not->toBeNull();
    expect(app(Paths::class)->site('api'))->toBeFile();
});

test('a rename that cannot be saved keeps the old entry and its customizations', function () {
    $path = $this->linked('api')->path;
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    file_put_contents($dockyard->editableOverride('api'), "services:\n  web:\n    environment:\n      A: '1'\n");
    // The other process saves "backend" after rename() checked that it was free.
    Project::updating(fn () => Project::withoutEvents(fn () => Project::factory()->create(['slug' => 'backend'])));

    expect(fn () => $dockyard->rename('api', 'backend'))
        ->toThrow(DockyardException::class, 'Another Dockyard process registered [backend]');

    expect(Project::findBySlug('api')?->path)->toBe($path);
    expect($paths->site('api'))->toBeFile();
    expect($paths->customOverride('api'))->toBeFile();
    expect($paths->customOverride('backend'))->not->toBeFile();
});

test('a rename whose custom override cannot be moved keeps the old entry and its files', function () {
    $this->linked('api', https: false);
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    file_put_contents($dockyard->editableOverride('api'), "services:\n  web:\n    environment:\n      A: '1'\n");
    mkdir($paths->customOverride('backend'), 0700, true);

    expect(fn () => $dockyard->rename('api', 'Backend'))
        ->toThrow(DockyardException::class, 'could not be moved');

    expect(Project::findBySlug('api')?->name)->toBe('api');
    expect(Project::findBySlug('backend'))->toBeNull();
    expect($paths->customOverride('api'))->toBeFile();
    expect($paths->site('api'))->toBeFile();
});

test('a rename whose custom site cannot be moved puts the custom override back', function () {
    $this->linked('api', https: false);
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    file_put_contents($dockyard->editableOverride('api'), "services:\n  web:\n    environment:\n      A: '1'\n");
    file_put_contents($dockyard->editableSite('api'), "encode gzip\n");
    file_put_contents($paths->thumbnail('api'), 'png');
    mkdir($paths->customSite('backend'), 0700, true);

    expect(fn () => $dockyard->rename('api', 'Backend'))
        ->toThrow(DockyardException::class, 'could not be moved');

    expect(Project::findBySlug('api'))->not->toBeNull();
    expect($paths->customOverride('api'))->toBeFile();
    expect($paths->customOverride('backend'))->not->toBeFile();
    expect($paths->customSite('api'))->toBeFile();
    expect(file_get_contents($paths->thumbnail('api')))->toBe('png');
});

test('a rename whose generated compose cannot be written keeps the old entry and its files', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    $dockyard->link($path, compose: $dockyard->draftCompose($path, 'landing'));
    file_put_contents($dockyard->editableOverride('landing'), "services:\n  app:\n    environment:\n      A: '1'\n");
    mkdir($paths->generatedCompose('docs'), 0700, true);

    expect(fn () => $dockyard->rename('landing', 'Docs'))
        ->toThrow(RuntimeException::class, 'Could not write');

    expect(Project::findBySlug('landing')?->name)->toBe('Landing');
    expect(Project::findBySlug('docs'))->toBeNull();
    expect($paths->generatedCompose('landing'))->toBeFile();
    expect($paths->customOverride('landing'))->toBeFile();
});

test('a renamed project inherits nothing left under its new name', function () {
    $this->linked('api', https: false);
    $paths = app(Paths::class);
    $paths->ensure();
    file_put_contents($paths->customOverride('backend'), "services:\n  web:\n    environment:\n      LEFT: '1'\n");
    file_put_contents($paths->thumbnail('backend'), 'old');

    app(Dockyard::class)->rename('api', 'Backend');

    expect($paths->customOverride('backend'))->not->toBeFile();
    expect($paths->thumbnail('backend'))->not->toBeFile();
});
