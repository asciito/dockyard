<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Router\CustomSite;
use App\Dockyard\Router\Router;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->fakeDocker();
});

const CUSTOM_OVERRIDE = "services:\n  web:\n    environment:\n      FOO: bar\n    ports: !override []\n";

test('the custom override starts as a template that is not merged', function () {
    $path = $this->linked('api', https: false)->path;
    $paths = app(Paths::class);

    $custom = app(Dockyard::class)->editableOverride('api');
    app(Dockyard::class)->start('api');

    expect($custom)->toBe($paths->customOverride('api'));
    $this->assertComposeRan('api', ['up', '-d', '--remove-orphans'], files: [$path.'/compose.yaml', $paths->override('api')]);
});

test('a custom override with content is merged last when starting', function () {
    $path = $this->linked('api', https: false)->path;
    $paths = app(Paths::class);
    file_put_contents(app(Dockyard::class)->editableOverride('api'), CUSTOM_OVERRIDE);

    app(Dockyard::class)->start('api');

    $this->assertComposeRan('api', ['up', '-d', '--remove-orphans'], files: [$path.'/compose.yaml', $paths->override('api'), $paths->customOverride('api')]);
});

test('the custom override is never merged when stopping', function () {
    $this->linked('api', https: false);
    file_put_contents(app(Dockyard::class)->editableOverride('api'), CUSTOM_OVERRIDE);

    app(Dockyard::class)->stop('api');

    $this->assertComposeRan('api', ['down', '--remove-orphans', '--timeout', '10'], files: []);
});

test('an invalid custom override stops the project from starting with the yaml error', function () {
    $this->linked('api', https: false);
    file_put_contents(app(Dockyard::class)->editableOverride('api'), "services:\n  web: [unclosed\n");

    expect(fn () => app(Dockyard::class)->start('api'))->toThrow(DockyardException::class, 'custom Compose override of api');

    $this->assertComposeDidntRun('api', 'up');
});

test('custom caddy directives are validated on a copy of the sites before caddy can load them', function () {
    $paths = app(Paths::class);
    $validated = null;
    $this->fakeDocker(results: [
        "*'caddy' 'validate'*" => function (PendingProcess $process) use ($paths, &$validated) {
            $mount = collect($process->command)->first(fn (string $arg) => str_ends_with($arg, ':/etc/caddy/sites:ro'));
            $sites = Str::before($mount, ':/etc/caddy/sites:ro');
            $validated = [
                'sites' => $sites,
                'site' => file_get_contents("{$sites}/api.caddy"),
                'directives' => file_get_contents("{$sites}/custom/api.caddy"),
                'installed' => is_file($paths->appliedSite('api')),
            ];

            return Process::result();
        },
    ]);
    $this->linked('api', https: false);
    file_put_contents(app(Dockyard::class)->editableSite('api'), "header X-Custom \"1\"\n");

    app(Dockyard::class)->applyCustomSite('api');

    expect($validated['sites'])->not->toBe($paths->sites())->not->toBeDirectory();
    expect($validated['site'])->toContain('import /etc/caddy/sites/custom/api.caddy');
    expect($validated['directives'])->toBe("header X-Custom \"1\"\n");
    expect($validated['installed'])->toBeFalse();
    expect(file_get_contents($paths->appliedSite('api')))->toBe("header X-Custom \"1\"\n");
});

test('custom caddy directives are not applied while the compose file cannot be read', function () {
    $paths = app(Paths::class);
    $project = $this->linked('api', https: false);
    $site = file_get_contents($paths->site('api'));
    file_put_contents($project->path.'/compose.yaml', "services:\n  web: [unclosed\n");
    file_put_contents(app(Dockyard::class)->editableSite('api'), "header X-Custom \"1\"\n");

    expect(fn () => app(Dockyard::class)->applyCustomSite('api'))->toThrow(DockyardException::class, 'compose file of api cannot be read');

    expect($paths->appliedSite('api'))->not->toBeFile();
    expect(file_get_contents($paths->site('api')))->toBe($site);
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('validate', (array) $p->command, true));
});

test('applied caddy directives stay imported when the site is rewritten', function () {
    $this->linked('api', https: false);
    $paths = app(Paths::class);
    file_put_contents(app(Dockyard::class)->editableSite('api'), "header X-Custom \"1\"\n");

    app(Dockyard::class)->applyCustomSite('api');
    app(Dockyard::class)->update('api', ['upstream_port' => 9000]);

    expect(file_get_contents($paths->appliedSite('api')))->toBe("header X-Custom \"1\"\n");
    expect(file_get_contents($paths->site('api')))->toContain('import /etc/caddy/sites/custom/api.caddy')->toContain('reverse_proxy api:9000');
});

test('caddy directives are pending only until they are applied', function () {
    $project = $this->linked('api', https: false);
    $dockyard = app(Dockyard::class);
    $source = $dockyard->editableSite('api');
    expect($dockyard->customizations($project)['site']['pending'])->toBeFalse();

    file_put_contents($source, "header X-Custom \"1\"\n");
    expect($dockyard->customizations($project)['site']['pending'])->toBeTrue();

    $dockyard->applyCustomSite('api');
    expect($dockyard->customizations($project)['site']['pending'])->toBeFalse();
});

test('rejected caddy directives leave the working version in place', function () {
    $this->fakeDocker(results: [
        "*'caddy' 'validate'*" => Process::result(errorOutput: 'Error: unrecognized directive: heder', exitCode: 1),
    ]);
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    $this->linked('api', https: false);
    file_put_contents($paths->appliedSite('api'), "header X-Custom \"1\"\n");
    $dockyard->update('api', []);
    $site = file_get_contents($paths->site('api'));
    file_put_contents($dockyard->editableSite('api'), "heder X-Custom \"2\"\n");

    expect(fn () => $dockyard->applyCustomSite('api'))->toThrow(DockyardException::class, 'unrecognized directive: heder');

    expect(file_get_contents($paths->appliedSite('api')))->toBe("header X-Custom \"1\"\n");
    expect(file_get_contents($paths->site('api')))->toBe($site);
    expect($dockyard->customizations($dockyard->project('api'))['site']['pending'])->toBeTrue();
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('reload', (array) $p->command, true));
});

test('customizations follow a renamed project', function () {
    $this->linked('api', https: false);
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    file_put_contents($dockyard->editableOverride('api'), CUSTOM_OVERRIDE);
    file_put_contents($dockyard->editableSite('api'), "encode gzip\n");
    $dockyard->applyCustomSite('api');

    $dockyard->rename('api', 'Backend');

    expect(file_get_contents($paths->customOverride('backend')))->toBe(CUSTOM_OVERRIDE);
    expect(file_get_contents($paths->customSite('backend')))->toBe("encode gzip\n");
    expect(file_get_contents($paths->site('backend')))->toContain('import /etc/caddy/sites/custom/backend.caddy');
    expect($paths->customOverride('api'))->not->toBeFile();
    expect($paths->customSite('api'))->not->toBeFile();
    expect($paths->appliedSite('api'))->not->toBeFile();
});

test('customizations are removed on unlink', function () {
    $this->linked('api', https: false);
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    file_put_contents($dockyard->editableOverride('api'), CUSTOM_OVERRIDE);
    file_put_contents($dockyard->editableSite('api'), "encode gzip\n");
    $dockyard->applyCustomSite('api');

    $dockyard->unlink('api');

    expect($paths->customOverride('api'))->not->toBeFile();
    expect($paths->customSite('api'))->not->toBeFile();
    expect($paths->appliedSite('api'))->not->toBeFile();
});

test('the custom site template is in English and names the real router container', function () {
    config(['dockyard.containers.caddy' => 'my-router']);
    app()->forgetInstance(Router::class);
    app()->forgetInstance(CustomSite::class);
    $project = $this->linked('api', https: false);

    $contents = file_get_contents(app(CustomSite::class)->ensure($project));

    expect($contents)->toContain('use “Apply” in the app')
        ->toContain('docker exec my-router caddy hash-password')
        ->not->toContain('Aplicar')
        ->not->toContain('dockyard-caddy');
});

test('a custom site that cannot be moved to the new name fails', function () {
    $project = $this->linked('api', https: false);
    $paths = app(Paths::class);
    file_put_contents(app(Dockyard::class)->editableSite('api'), "encode gzip\n");
    mkdir($paths->customSite('backend'), 0700, true);

    expect(fn () => app(CustomSite::class)->rename('api', 'backend'))->toThrow(DockyardException::class);
    expect($paths->customSite('api'))->toBeFile();
});
