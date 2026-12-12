<?php

use App\Desktop\FilePicker;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Livewire\RegistryRecovery;
use App\Models\Project;
use App\View\Toast;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
    $this->registryDatabaseOnDisk();
});

test('every section of the window leads to the recovery screen while the database cannot be read', function (string $uri) {
    $this->unreadableRegistryDatabase();

    $this->get($uri)->assertRedirectToRoute('registry.recovery');
})->with(['/', '/projects/shop', '/addons', '/settings']);

test('the recovery screen says what sqlite reports', function () {
    $this->unreadableRegistryDatabase();

    $this->get('/recovery')
        ->assertOk()
        ->assertSee('No se puede leer la base de Dockyard')
        ->assertSee('file is not a database');
});

test('the recovery screen goes back to the projects once the database can be read', function () {
    Livewire::test(RegistryRecovery::class)->assertRedirectToRoute('projects.index');
});

test('starting over goes back to the projects and says where the damaged database is', function () {
    $this->unreadableRegistryDatabase();

    Livewire::test(RegistryRecovery::class)
        ->set('confirmingStartOver', true)
        ->call('startOver')
        ->assertSet('confirmingStartOver', false)
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'success' && str_contains($params['text'], 'dockyard.damaged-'))
        ->assertRedirectToRoute('projects.index');

    expect(app(Dockyard::class)->registryProblem())->toBeNull();
});

test('after starting over, the sites are rewritten in the background', function () {
    $this->unreadableRegistryDatabase();

    Livewire::test(RegistryRecovery::class)->call('startOver');

    $this->assertOperationLaunched(OperationKey::router(), ['dockyard:router', 'sync']);
});

test('after restoring a copy, the sites are rewritten in the background', function () {
    $this->linked('shop');
    $copy = $this->registryBackup();
    $this->unreadableRegistryDatabase();
    filePickerChooses($copy);

    Livewire::test(RegistryRecovery::class)->call('restore');

    $this->assertOperationLaunched(OperationKey::router(), ['dockyard:router', 'sync']);
});

test('restoring opens the file picker and brings the copy back', function () {
    $this->linked('shop');
    $copy = $this->registryBackup();
    $this->unreadableRegistryDatabase();
    filePickerChooses($copy);

    Livewire::test(RegistryRecovery::class)
        ->call('restore')
        ->assertRedirectToRoute('projects.index');

    expect(Project::findBySlug('shop'))->not->toBeNull();
});

test('a copy that cannot be used keeps the recovery screen and says why', function () {
    $notes = dirname($this->home).'/notes.txt';
    file_put_contents($notes, str_repeat('notes ', 50));
    $this->unreadableRegistryDatabase();
    filePickerChooses($notes);

    Livewire::test(RegistryRecovery::class)
        ->call('restore')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'danger' && str_contains($params['text'], 'is not a database'))
        ->assertNoRedirect();
});

test('closing the file picker changes nothing', function () {
    $this->unreadableRegistryDatabase();
    filePickerChooses(null);

    Livewire::test(RegistryRecovery::class)
        ->call('restore')
        ->assertNotDispatched(Toast::EVENT)
        ->assertNoRedirect();

    expect(file_get_contents($this->home.'/dockyard.sqlite'))->toStartWith('not a database');
});

/**
 * Inside the app, the native file picker answers $path (null: cancelled).
 */
function filePickerChooses(?string $path): void
{
    test()->insideNativeApp();
    test()->mock(FilePicker::class)->shouldReceive('file')->andReturn($path);
}
