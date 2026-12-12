<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Support\Paths;
use App\Livewire\Projects\Show\Compose;
use App\View\PathMask;
use App\View\Toast;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('the tab says the project compose is used as it is', function () {
    $this->linked('shop');

    Livewire::test(Compose::class, ['slug' => 'shop'])
        ->assertSee('compose.yaml del proyecto, sin modificar.')
        ->assertDontSee('Compose generado');
});

test('the custom override opens in the editor', function () {
    $this->linked('shop');
    $editor = app(Dockyard::class)->editor()->value;
    $this->fakeDocker(results: ["'{$editor}' *" => Process::result()]);

    Livewire::test(Compose::class, ['slug' => 'shop'])
        ->assertSee('Override personalizado')
        ->assertSee('Sin crear')
        ->call('editOverride')
        ->assertSee('Sin cambios');

    Process::assertRan(fn (PendingProcess $p) => $p->command === [$editor, app(Paths::class)->customOverride('shop')]);
});

test('a generated compose is shown and editable', function () {
    $path = $this->projectFolder('docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);
    app(Dockyard::class)->link($path, compose: app(Dockyard::class)->draftCompose($path, 'docs'));

    Livewire::test(Compose::class, ['slug' => 'docs'])
        ->assertSee('Compose generado')
        ->assertSet('compose', fn (string $yaml) => str_contains($yaml, 'image: node:'));
});

test('the tab says a generated compose has the project override on top', function () {
    $path = $this->projectFolder('docs', [
        'package.json' => '{"devDependencies":{"vite":"^6"}}',
        'compose.dockyard.yml' => "services:\n  search:\n    image: getmeili/meilisearch\n",
    ]);
    app(Dockyard::class)->link($path, compose: app(Dockyard::class)->draftCompose($path, 'docs'));

    Livewire::test(Compose::class, ['slug' => 'docs'])
        ->assertSee('Generado por Dockyard, con el compose.dockyard.yml de tu carpeta encima.');
});

test('updating the registration runs in the background', function () {
    $project = $this->linked('shop');

    Livewire::test(Compose::class, ['slug' => 'shop'])->call('relink');

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:link', '--no-interaction', '--', $project->path]);
});

test('saving a generated compose keeps it and updates the registration in the background', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);
    $draft = $dockyard->draftCompose($path, 'landing');
    $project = $dockyard->link($path, compose: $draft);
    $edited = str_replace('dockyard.port: "5173"', 'dockyard.port: "4000"', $draft);

    Livewire::test(Compose::class, ['slug' => 'landing'])
        ->set('compose', $edited)
        ->call('saveCompose');

    expect(file_get_contents(app(Paths::class)->generatedCompose('landing')))->toBe(rtrim($edited)."\n");
    $this->assertOperationLaunched(OperationKey::project('landing'), ['dockyard:link', '--no-interaction', '--service=app', '--port=4000', '--', $project->path]);
});

test('saving a rejected compose keeps the one the project had and launches nothing', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);
    $draft = $dockyard->draftCompose($path, 'landing');
    $dockyard->link($path, compose: $draft);
    $kept = file_get_contents(app(Paths::class)->generatedCompose('landing'));

    Livewire::test(Compose::class, ['slug' => 'landing'])
        ->set('compose', str_replace('dockyard.port: "5173"', 'dockyard.port: "99999"', $draft))
        ->call('saveCompose')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'danger');

    expect(file_get_contents(app(Paths::class)->generatedCompose('landing')))->toBe($kept);
    $this->assertOperationNotLaunched();
});

test('saving while the project has an operation running writes nothing and says why', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);
    $draft = $dockyard->draftCompose($path, 'landing');
    $dockyard->link($path, compose: $draft);
    $kept = file_get_contents(app(Paths::class)->generatedCompose('landing'));
    $this->startOperation(OperationKey::project('landing'));

    Livewire::test(Compose::class, ['slug' => 'landing'])
        ->set('compose', str_replace('dockyard.port: "5173"', 'dockyard.port: "4000"', $draft))
        ->call('saveCompose')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'warning'
            && $params['text'] === 'El proyecto tiene una operación en curso; guarda el compose cuando termine.');

    expect(file_get_contents(app(Paths::class)->generatedCompose('landing')))->toBe($kept);
    $this->assertOperationNotLaunched();
});

test('a domain error shows in the language of the interface', function () {
    $this->linked('shop');

    Livewire::test(Compose::class, ['slug' => 'shop'])
        ->set('compose', "services: {}\n")
        ->call('saveCompose')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'danger'
            && $params['text'] === 'Aquí solo se editan los archivos compose que genera Dockyard; edita el de tu proyecto en su carpeta.');
});

test('the tab names the files of this installation', function () {
    $path = $this->projectFolder('docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);
    app(Dockyard::class)->link($path, compose: app(Dockyard::class)->draftCompose($path, 'docs'));
    $paths = app(Paths::class);
    PathMask::useHome(dirname($paths->home()));
    $dockyardHome = '~/'.basename($paths->home());

    Livewire::test(Compose::class, ['slug' => 'docs'])
        ->assertSee("{$dockyardHome}/custom/docs.yml")
        ->assertSee("{$dockyardHome}/composes/docs.yml")
        ->assertDontSee('~/.dockyard');
})->after(fn () => PathMask::useHome(null));
