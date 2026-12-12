<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Livewire\Settings\Maintenance;
use App\View\PathMask;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('stopping everything asks first', function () {
    Livewire::test(Maintenance::class)
        ->assertSet('confirmingTeardown', false)
        ->assertSeeHtml('wire:click="$set(\'confirmingTeardown\', true)"')
        ->set('confirmingTeardown', true)
        ->assertSee('¿Detener todo?');
});

test('stopping everything runs in the background and closes its confirmation', function () {
    Livewire::test(Maintenance::class)
        ->set('confirmingTeardown', true)
        ->call('teardown')
        ->assertSet('confirmingTeardown', false);

    $this->assertOperationLaunched(OperationKey::teardown(), ['dockyard:teardown']);
});

test('finder opens the folder of the app log', function () {
    $this->fakeDocker(results: ["'open' *" => Process::result()]);
    Livewire::test(Maintenance::class)
        ->assertSee(__("Dockyard's log"))
        ->call('revealLogs');

    Process::assertRan(fn (PendingProcess $p) => is_array($p->command) && $p->command[0] === 'open' && end($p->command) === storage_path('logs'));
});

test('the app log is written inside the folder that is shown', function () {
    expect(dirname(config('logging.channels.single.path')))->toBe(app(Dockyard::class)->appLogs())
        ->and(dirname(config('logging.channels.daily.path')))->toBe(app(Dockyard::class)->appLogs());
});

test('a failed teardown is shown with its reason and offers its log', function () {
    $this->startOperation(OperationKey::teardown(), OperationLabel::StoppingEverything);
    File::ensureDirectoryExists(app(Paths::class)->logs());
    File::put(app(Paths::class)->log(OperationKey::teardown()->fileName()), "stopping shop\ncould not remove network\n");
    app(Operations::class)->finish(OperationKey::teardown(), false, new Message('Docker did not stop shop.'));

    Livewire::test(Maintenance::class)
        ->assertSee('Docker did not stop shop.')
        ->call('showOperationLog', 'teardown')
        ->assertSet('viewingOperationLog', true)
        ->assertSee('could not remove network');
});

test('the log shows the home folder as ~ and copies the real path', function () {
    PathMask::useHome('/Users/jane');
    $this->startOperation(OperationKey::teardown(), OperationLabel::StoppingEverything);
    File::ensureDirectoryExists(app(Paths::class)->logs());
    File::put(app(Paths::class)->log(OperationKey::teardown()->fileName()), "no compose in /Users/jane/Code/shop\n");
    app(Operations::class)->finish(OperationKey::teardown(), false, new Message('Docker did not stop shop.'));

    Livewire::test(Maintenance::class)
        ->call('showOperationLog', 'teardown')
        ->assertSee('no compose in ~/Code/shop')
        ->assertSeeHtml('data-unmasked="no compose in /Users/jane/Code/shop');
})->after(fn () => PathMask::useHome(null));
