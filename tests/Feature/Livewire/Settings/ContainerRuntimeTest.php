<?php

use App\Desktop\FilePicker;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Runtime\ManagedColima;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Settings;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Paths;
use App\Livewire\Settings\ContainerRuntime;
use App\View\PathMask;
use App\View\Toast;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->simulateMac();
});

/**
 * Colima reports the Dockyard machine in $status ('Running', 'Stopped'),
 * or none, and operations launch.
 */
function colimaReports(?string $status): void
{
    test()->fakeDocker(results: [...test()->colimaMachine($status), ...test()->operationLaunches()]);
}

test('with the user\'s docker the card says so and shows no machine', function () {
    $this->fakeDocker();

    Livewire::test(ContainerRuntime::class)
        ->assertSee('Dockyard usa tu Docker (Docker Desktop, OrbStack, Colima…) y no lo administra.')
        ->assertDontSee('Máquina de Dockyard')
        ->assertDontSee('Carpetas compartidas');

    Process::assertDidntRun(fn (PendingProcess $p) => str_ends_with((string) ((array) $p->command)[0], '/colima'));
});

test('with the dockyard machine the card shows its state and its resources, and does not offer to delete it while in use', function () {
    $this->useDockyardMachine();
    colimaReports('Running');

    Livewire::test(ContainerRuntime::class)
        ->assertSee('Dockyard usa su propia máquina de Colima.')
        ->assertSee('En ejecución.')
        ->assertSet('disk', 100)
        ->assertSee('Entre 100 y')
        ->assertSee('Reiniciar')
        ->assertSee('Detener')
        ->assertDontSee('Existe, pero no se usa.');
});

test('a machine stopped from dockyard says so and offers to start it', function () {
    $this->useDockyardMachine();
    colimaReports('Running');
    app(ManagedColima::class)->stop();
    colimaReports('Stopped');

    Livewire::test(ContainerRuntime::class)
        ->assertSee('Detenida desde Dockyard. Al abrir Dockyard se vuelve a iniciar.')
        ->assertSee('Iniciar');
});

test('a machine deleted outside dockyard is an error without actions', function () {
    $this->useDockyardMachine();
    colimaReports(null);

    Livewire::test(ContainerRuntime::class)
        ->assertSee('No existe: se eliminó fuera de Dockyard.')
        ->assertDontSee('Reiniciar');
});

test('the card shows the resources saved when colima does not answer', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: ["*'list'*" => Process::result(exitCode: 1)]);

    Livewire::test(ContainerRuntime::class)
        ->assertSee('Colima no respondió.')
        ->assertSet('disk', 100);
});

test('starting and restarting the machine run in the background', function (string $action) {
    $this->useDockyardMachine();
    colimaReports('Running');

    Livewire::test(ContainerRuntime::class)->call($action);

    $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', $action]);
    $this->assertColimaDidntRun(['start']);
    $this->assertColimaDidntRun(['stop']);
})->with([
    'start' => ['start'],
    'restart' => ['restart'],
]);

test('stopping the machine asks first', function () {
    $this->useDockyardMachine();
    colimaReports('Running');

    Livewire::test(ContainerRuntime::class)
        ->call('stop')
        ->assertSet('confirmingStop', true)
        ->assertSee('¿Detener la máquina de Dockyard?');

    $this->assertOperationNotLaunched(OperationKey::runtime());
});

test('confirming the stop runs it in the background', function () {
    $this->useDockyardMachine();
    colimaReports('Running');

    Livewire::test(ContainerRuntime::class)->call('stop')->call('stopConfirmed')->assertSet('confirmingStop', false);

    $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', 'stop']);
});

test('while an operation runs on the machine the card shows it and offers no actions', function (string $status) {
    $this->useDockyardMachine();
    colimaReports($status);
    $this->startOperation(OperationKey::runtime(), OperationLabel::StartingMachine);

    Livewire::test(ContainerRuntime::class)
        ->assertSee('Iniciando la máquina de Dockyard…')
        ->assertDontSeeHtml('wire:click="start"')
        ->assertDontSeeHtml('wire:click="restart"')
        ->assertDontSeeHtml('wire:click="stop"');
})->with(['Stopped', 'Running']);

describe('the resources and the shared folders', function () {
    test('«Apply…» is only offered once something changed', function () {
        $this->useDockyardMachine();
        colimaReports('Running');

        Livewire::test(ContainerRuntime::class)
            ->assertSeeHtml('wire:click="confirmApply" disabled')
            ->set('cpus', 6)
            ->assertDontSeeHtml('wire:click="confirmApply" disabled');
    });

    test('a value out of its range, or a smaller disk, marks its field and asks nothing', function () {
        $this->useDockyardMachine();
        colimaReports('Running');

        Livewire::test(ContainerRuntime::class)
            ->set('memory', 64)
            ->set('disk', 80)
            ->call('confirmApply')
            ->assertHasErrors(['memory', 'disk'])
            ->assertHasNoErrors('cpus')
            ->assertSet('confirmingApply', false);
    });

    test('applying asks first and then changes the machine in the background, with the folders', function () {
        $this->useDockyardMachine();
        colimaReports('Running');
        $this->insideNativeApp();
        $this->mock(FilePicker::class)->expects('folder')->andReturn('/Volumes/Projects/');

        Livewire::test(ContainerRuntime::class)
            ->set('cpus', 6)
            ->call('addFolder')
            ->assertSee('/Volumes/Projects')
            ->call('confirmApply')
            ->assertSet('confirmingApply', true)
            ->call('apply');

        $fixed = array_map(fn (string $folder) => '--mount='.$folder, app(ManagedColima::class)->fixedFolders());
        $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', 'configure', '--cpus=6', '--memory=4', '--disk=100', ...$fixed, '--mount=/Volumes/Projects']);
    });

    test('applying without the folders it shared says so, with the fixed ones', function () {
        app(Settings::class)->useMachine(new Resources(4, 4, 100), [HomeDirectory::user(), '/Volumes/Projects']);
        colimaReports('Running');
        $this->insideNativeApp();

        Livewire::test(ContainerRuntime::class)
            ->assertSet('folders', ['/Volumes/Projects'])
            ->call('removeFolder', 0)
            ->call('confirmApply')
            ->call('apply');

        $fixed = array_map(fn (string $folder) => '--mount='.$folder, app(ManagedColima::class)->fixedFolders());
        $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', 'configure', '--cpus=4', '--memory=4', '--disk=100', ...$fixed]);
    });

    test('the shared folders change only through the picker and their remove buttons', function () {
        $this->useDockyardMachine();
        colimaReports('Running');

        Livewire::test(ContainerRuntime::class)->set('folders', ['/etc']);
    })->throws(CannotUpdateLockedPropertyException::class);

    test('the fixed folders are always there and a folder inside a shared one is not added', function () {
        $this->useDockyardMachine();
        colimaReports('Running');
        $this->insideNativeApp();
        $this->mock(FilePicker::class)->expects('folder')->andReturn(HomeDirectory::user().'/Code');

        Livewire::test(ContainerRuntime::class)
            ->assertSee('Siempre')
            ->assertDontSee('Quitar')
            ->call('addFolder')
            ->assertSet('folders', [])
            ->assertDispatched(Toast::EVENT);
    });
});

describe('changing the mode', function () {
    test('to the dockyard machine without one opens the assistant with it chosen', function () {
        $this->fakeDocker();

        Livewire::test(ContainerRuntime::class)
            ->call('openModeChange')
            ->assertSet('mode', 'external')
            ->set('mode', 'managed')
            ->call('changeMode')
            ->assertRedirectToRoute('onboarding', ['mode' => 'managed']);
    });

    test('in the other cases it warns and changes it in the background', function () {
        $this->useDockyardMachine();
        colimaReports('Running');

        Livewire::test(ContainerRuntime::class)
            ->call('openModeChange')
            ->set('mode', 'external')
            ->assertSee('Los contenedores y los volúmenes no pasan de un Docker a otro')
            ->call('changeMode')
            ->assertSet('changingMode', false);

        $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', 'use', '--mode=external']);
    });
});

describe('a dockyard machine left created', function () {
    test('with your docker can be deleted, after asking', function () {
        $this->useDockyardMachine();
        app(Settings::class)->useRuntime(RuntimeMode::External);
        $this->fakeDocker(results: $this->operationLaunches());

        Livewire::test(ContainerRuntime::class)
            ->assertSee('Existe, pero no se usa.')
            ->set('confirmingDelete', true)
            ->call('deleteMachine');

        $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', 'delete']);
    });
});

test('the machine log shows the home folder as ~ and copies the real path', function () {
    PathMask::useHome('/Users/jane');
    $this->useDockyardMachine();
    colimaReports('Stopped');
    $this->startOperation(OperationKey::runtime(), OperationLabel::StartingMachine);
    File::ensureDirectoryExists(app(Paths::class)->logs());
    File::put(app(Paths::class)->log(OperationKey::runtime()->fileName()), "mounting /Users/jane/Code\n");

    Livewire::test(ContainerRuntime::class)
        ->assertSee('mounting ~/Code')
        ->assertSeeHtml('data-unmasked="mounting /Users/jane/Code');
})->after(fn () => PathMask::useHome(null));
