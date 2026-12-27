<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Settings;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Warnings;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
});

test('sync writes the main caddyfile that imports every site', function () {
    app(Dockyard::class)->sync();

    expect(file_get_contents(app(Paths::class)->caddyfile()))->toContain('import /etc/caddy/sites/*.caddy');
});

test('sync installs the error pages and mounts them in caddy', function () {
    app(Dockyard::class)->sync();

    $paths = app(Paths::class);
    expect($paths->errorPage('not-registered.html'))->toBeFile();
    expect($paths->errorPage('error.html'))->toBeFile();
    expect(file_get_contents($paths->routerCompose()))->toContain('./errors:/etc/caddy/errors:ro');
});

test('the error pages are written in the language of the interface', function (string $locale, string $lang, string $title, string $answer) {
    app(Settings::class)->update(['locale' => $locale]);

    app(Dockyard::class)->sync();

    $paths = app(Paths::class);
    expect(file_get_contents($paths->errorPage('not-registered.html')))
        ->toContain("<html lang=\"{$lang}\">")
        ->toContain($title)
        ->not->toContain('[[')
        ->and(file_get_contents($paths->errorPage('error.html')))
        ->toContain($answer)
        ->toContain('<code>{{$upstream}}</code>')
        ->not->toContain('[[');
})->with([
    'spanish' => ['es', 'es', '404 · Proyecto no registrado', '<h1>{{$project}} no está respondiendo</h1>'],
    'english' => ['en', 'en', '404 · Project not registered', '<h1>{{$project}} is not answering</h1>'],
]);

test('a compose file that cannot be read leaves the site as it was', function () {
    $paths = app(Paths::class);
    $project = $this->linked('api', https: false);
    file_put_contents($project->path.'/compose.yaml', "services:\n  web: [unclosed\n");

    app(Dockyard::class)->sync();

    expect(file_get_contents($paths->site('api')))->toContain('reverse_proxy api:80')->not->toContain('No upstream is configured');
});

test('a reload caddy rejects is left as a warning', function () {
    $this->fakeDocker(
        containers: ['dockyard' => ['caddy' => 'running']],
        results: ["*'caddy' 'reload'*" => Process::result(errorOutput: 'Error: adapting config using caddyfile', exitCode: 1)],
    );

    app(Dockyard::class)->sync();

    expect(inEnglish(app(Warnings::class)->pull()))->toBe(["Caddy rejected the new configuration:\nError: adapting config using caddyfile"]);
});

test('sync leaves caddy alone when nothing changed', function () {
    $this->linked('api', https: false);
    app(Dockyard::class)->sync();
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']]);

    app(Dockyard::class)->sync();

    $this->assertCaddyReloaded(0);
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('ps', (array) $p->command, true));
});

test('sync reloads caddy when a site is gone', function () {
    $this->linked('api', https: false);
    app(Dockyard::class)->sync();
    file_put_contents(app(Paths::class)->site('old'), "# Managed by Dockyard. Project: old\n");
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']]);

    app(Dockyard::class)->sync();

    expect(app(Paths::class)->site('old'))->not->toBeFile();
    $this->assertCaddyReloaded(1);
});

// PHP turns the key "2024" of an array into an integer.
test('a sync keeps the site of a project with a numeric name', function () {
    $this->linked('2024');

    app(Dockyard::class)->sync();

    expect(app(Paths::class)->site('2024'))->toBeFile();
});
