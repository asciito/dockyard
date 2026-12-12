<?php

use App\Dockyard\Operations\OperationKey;
use App\Livewire\Projects\Import;
use App\Livewire\Projects\Index;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
    $this->code = dirname($this->projectFolder('Code/shop', ['compose.yaml' => $this->routableCompose()]));
    $this->projectFolder('Code/blog', ['compose.yaml' => $this->routableCompose()]);
});

test('choosing a folder lists its subfolders with a compose file, all chosen', function () {
    Livewire::test(Import::class)
        ->call('open')
        ->set('path', $this->code)
        ->assertSet('chosen', ["{$this->code}/blog", "{$this->code}/shop"])
        ->assertSeeText('Subcarpetas con compose · 2 de 2 elegidas')
        ->assertSeeText('shop.localhost')
        ->assertSeeText('Importar 2');
});

test('importing registers each chosen subfolder in the background', function () {
    Livewire::test(Import::class)
        ->call('open')
        ->set('path', $this->code)
        ->set('chosen', ["{$this->code}/shop"])
        ->call('import')
        ->assertSet('importing', false)
        ->assertDispatched(Index::CHANGED);

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:link', '--no-interaction', '--', "{$this->code}/shop"]);
    $this->assertOperationNotLaunched(OperationKey::project('blog'));
});

test('a chosen path that is not one of the subfolders is ignored', function () {
    $outside = $this->projectFolder('Elsewhere/api', ['compose.yaml' => $this->routableCompose()]);

    Livewire::test(Import::class)
        ->call('open')
        ->set('path', $this->code)
        ->set('chosen', [$outside])
        ->call('import')
        ->assertSet('importing', true);

    $this->assertOperationNotLaunched();
});

test('a folder without subfolders with a compose file says so', function () {
    Livewire::test(Import::class)
        ->call('open')
        ->set('path', $this->projectFolder('Empty'))
        ->assertSeeText('Ninguna subcarpeta tiene compose');
});

test('a folder that is not an absolute path or does not exist says why', function () {
    Livewire::test(Import::class)
        ->call('open')
        ->set('path', 'Code')
        ->assertHasErrors(['path'])
        ->assertSeeText('Escribe la ruta completa de la carpeta, desde /.')
        ->set('path', "{$this->code}/missing")
        ->assertHasErrors(['path'])
        ->assertSeeText('La carpeta no existe.');
});

test('importing without a folder asks for one', function () {
    Livewire::test(Import::class)
        ->call('open')
        ->call('import')
        ->assertHasErrors(['path'])
        ->assertSeeText('Elige la carpeta con tus proyectos.')
        ->assertSet('importing', true);

    $this->assertOperationNotLaunched();
});
