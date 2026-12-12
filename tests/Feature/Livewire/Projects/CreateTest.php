<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\LinkPreview;
use App\Livewire\Projects\Create;
use App\Livewire\Projects\Index;
use App\View\Toast;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('adding a folder previews its slug, stack and compose before linking', function () {
    $path = $this->projectFolder('Blog Api', ['docker-compose.yml' => "services:\n  app:\n    image: php\n    ports: ['8080:80']\n", 'composer.json' => '{"require":{"laravel/framework":"^12"}}']);

    Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->assertViewHas('preview', fn (LinkPreview $preview) => $preview->slug === 'blog-api'
            && $preview->stack->framework === 'laravel'
            && $preview->report->isValid())
        ->assertSee('Esta carpeta ya tiene compose')
        ->assertSee('No lo modifica');

    expect(app(Dockyard::class)->project('blog-api'))->toBeNull();
});

test('a folder with its own compose asks before linking, then adds it in the background', function () {
    $path = $this->projectFolder('Blog Api', ['docker-compose.yml' => "services:\n  app:\n    image: php\n    ports: ['8080:80']\n"]);

    $component = Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->call('link')
        ->assertSet('confirmingCompose', true);

    $this->assertOperationNotLaunched();

    $component->call('link', true)
        ->assertSet('adding', false)
        ->assertNoRedirect()
        ->assertDispatched(Toast::EVENT, fn (string $event, array $toast) => $toast['text'] === 'Agregando blog-api…')
        ->assertDispatched(Index::CHANGED);

    $this->assertOperationLaunched(OperationKey::project('blog-api'), ['dockyard:link', '--no-interaction', '--', $path]);
    expect(app(Operations::class)->state(OperationKey::project('blog-api'))->label)->toBe(OperationLabel::Adding);
});

test('a folder that is already registered is linked again under its own slug without asking, as an update', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);
    app(Dockyard::class)->link($path);
    app(Dockyard::class)->update('shop', ['name' => 'Tienda']);

    Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->assertSee('Esta carpeta ya está registrada; se actualizará el registro.')
        ->assertDontSee('Esta carpeta ya tiene compose')
        ->call('link')
        ->assertSet('confirmingCompose', false);

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:link', '--no-interaction', '--', $path]);
    expect(app(Operations::class)->state(OperationKey::project('shop'))->label)->toBe(OperationLabel::UpdatingRegistration);
});

test('a folder with a name that dockyard uses is flagged on the name field and not linked', function (string $folder) {
    $path = $this->projectFolder($folder, ['compose.yaml' => $this->routableCompose()]);

    Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->assertHasErrors(['name'])
        ->assertSee('Ese nombre lo usa Dockyard. Elige otro nombre.')
        ->call('link')
        ->assertHasErrors(['name'])
        ->assertNoRedirect();

    expect(app(Dockyard::class)->projects())->toBeEmpty();
})->with(['the router' => 'dockyard', 'the add-on prefix' => 'dockyard-docs']);

test('a taken name is flagged on the name field as it is typed, before there is a folder', function (string $name, string $error) {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'db');

    Livewire::test(Create::class)
        ->call('open')
        ->set('name', $name)
        ->assertHasErrors(['name'])
        ->assertSee($error)
        ->set('name', 'shop')
        ->assertHasNoErrors();
})->with([
    'reserved' => ['dockyard-shop', 'Ese nombre lo usa Dockyard. Elige otro nombre.'],
    'an add-on' => ['db', 'Ese nombre lo usa un complemento. Elige otro nombre.'],
]);

test('a folder with a reserved name is linked under the name the user writes', function () {
    $path = $this->projectFolder('dockyard', ['compose.yaml' => $this->routableCompose()]);

    Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->set('name', 'yard')
        ->assertHasNoErrors()
        ->call('link', true);

    $this->assertOperationLaunched(OperationKey::project('yard'), ['dockyard:link', '--no-interaction', '--name=yard', '--', $path]);
});

test('a name that would change the domain of a registered folder is flagged on the name field', function () {
    $path = $this->linked('shop')->path;

    Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->set('name', 'tienda')
        ->assertHasErrors(['name'])
        ->assertSee('Esta carpeta ya está registrada como shop')
        ->assertViewHas('preview', null);
});

test('a folder without compose is added at once, without asking', function () {
    $path = $this->projectFolder('docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);

    Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->assertSee('compose generado por Dockyard')
        ->assertDontSee('Esta carpeta ya tiene compose')
        ->call('link')
        ->assertSet('confirmingCompose', false);

    $this->assertOperationLaunched(OperationKey::project('docs'), ['dockyard:link', '--no-interaction', '--', $path]);
});

test('a folder without compose that dockyard has no draft for cannot be added', function () {
    $path = $this->projectFolder('docs', ['index.html' => '<h1>Docs</h1>']);

    Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->assertSee('Esta carpeta necesita un compose')
        ->assertDontSee('compose generado por Dockyard')
        ->call('link')
        ->assertSet('adding', true)
        ->assertViewHas('blocked', true);

    $this->assertOperationNotLaunched(OperationKey::project('docs'));
});

test('browse uses native folder dialog inside the app', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);
    $this->insideNativeApp();
    Http::fake(['*dialog/open' => Http::response(['result' => [$path]])]);

    Livewire::test(Create::class)
        ->call('open')
        ->call('browse')
        ->assertSet('path', $path)
        ->assertNotDispatched(Toast::EVENT)
        ->assertViewHas('preview', fn (LinkPreview $preview) => $preview->slug === 'shop');
});

test('browse asks for a manual path outside the app', function () {
    config(['nativephp-internal.running' => false]);
    Http::fake();

    Livewire::test(Create::class)
        ->call('open')
        ->call('browse')
        ->assertSet('path', '')
        ->assertDispatched(Toast::EVENT);

    Http::assertNothingSent();
});

test('a path that is not absolute is refused on the path field, without reading the app folder', function (string $path) {
    Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->assertHasErrors(['path' => 'Escribe la ruta completa de la carpeta, desde /.'])
        ->assertViewHas('preview', null)
        ->call('link')
        ->assertHasErrors(['path'])
        ->assertSet('adding', true);

    $this->assertOperationNotLaunched();
})->with(['the current folder' => '.', 'a relative path' => 'app', 'a home path' => '~/Code/shop']);

test('sending the form without a folder asks for one', function () {
    Livewire::test(Create::class)
        ->call('open')
        ->call('link')
        ->assertHasErrors(['path' => 'Elige la carpeta del proyecto.']);

    $this->assertOperationNotLaunched();
});

test('a name that is too long is refused on the name field', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);

    Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->set('name', str_repeat('a', 256))
        ->assertHasErrors(['name' => 'Usa un nombre de 255 caracteres como máximo.'])
        ->call('link', true);

    $this->assertOperationNotLaunched();
});

test('the slug comes from the folder and the name on the server, not from the browser', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);

    Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->set('name', '  Tienda  ')
        ->call('link', true);

    $this->assertOperationLaunched(OperationKey::project('tienda'), ['dockyard:link', '--no-interaction', '--name=Tienda', '--', $path]);
});

test('overwriting only counts when the name is registered for another folder, and its checkbox has the label the errors ask to check', function () {
    $this->linked('shop');
    $path = $this->projectFolder('blog', ['compose.yaml' => $this->routableCompose()]);

    $component = Livewire::test(Create::class)
        ->call('open')
        ->set('path', $path)
        ->set('name', 'shop')
        ->call('link', true)
        ->assertHasErrors(['name'])
        ->assertSee('Marca «Sobrescribir»');

    expect($component->html())->toMatch('/for="dock-[A-Za-z0-9]+-overwrite">\s*Sobrescribir\s*</');

    $component->set('overwrite', true)->call('link', true);

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:link', '--no-interaction', '--name=shop', '--force', '--', $path]);

    $component->call('open')->set('path', $path)->set('overwrite', true)->call('link', true);

    $this->assertOperationLaunched(OperationKey::project('blog'), ['dockyard:link', '--no-interaction', '--', $path]);
});
