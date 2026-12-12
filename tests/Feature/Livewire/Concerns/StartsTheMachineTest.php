<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Support\Message;
use App\Livewire\Addons\Index as AddonsIndex;
use App\Livewire\Projects\Index as ProjectsIndex;
use App\Livewire\Settings\ContainerRuntime;
use App\Livewire\Settings\Environment;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

beforeEach(function () {
    $this->simulateMac();
});

test('the docker callout offers to start the dockyard machine', function (string $component) {
    $this->useDockyardMachine();
    $this->fakeDocker(results: ["*'version'*" => Process::result(exitCode: 1), "*'ps' '-a'*" => Process::result(exitCode: 1), ...$this->operationLaunches()]);

    Livewire::test($component)
        ->assertSee('La máquina de Dockyard no responde')
        ->call('startMachine');

    $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', 'start']);
})->with([
    'projects' => ProjectsIndex::class,
    'add-ons' => AddonsIndex::class,
]);

test('while dockyard starts the machine again after a drop the callout says so', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: ["*'version'*" => Process::result(exitCode: 1), "*'ps' '-a'*" => Process::result(exitCode: 1)]);
    $this->startOperation(OperationKey::runtime(), OperationLabel::RecoveringMachine);

    Livewire::test(ProjectsIndex::class)
        ->assertSee('La máquina de Dockyard se detuvo')
        ->assertSee('Dockyard la está iniciando de nuevo.');
});

test('a failed recovery says why, and trying again recovers', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: ["*'version'*" => Process::result(exitCode: 1), "*'ps' '-a'*" => Process::result(exitCode: 1), ...$this->operationLaunches()]);
    $this->finishedOperation(OperationKey::runtime(), false, new Message('vz: the virtual machine failed to boot'), label: OperationLabel::RecoveringMachine);

    Livewire::test(AddonsIndex::class)
        ->assertSee('vz: the virtual machine failed to boot')
        ->assertSee('Ver registro')
        ->call('startMachine');

    $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', 'recover']);
});

test('after a failed recovery, starting the machine from settings recovers', function (string $component, string $action) {
    $this->useDockyardMachine();
    $this->fakeColimaAndDocker('Stopped', $this->operationLaunches());
    $this->finishedOperation(OperationKey::runtime(), false, new Message('vz: the virtual machine failed to boot'), label: OperationLabel::RecoveringMachine);

    Livewire::test($component)->call($action);

    $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', 'recover']);
})->with([
    'environment' => [Environment::class, 'startMachine'],
    'container runtime' => [ContainerRuntime::class, 'start'],
]);

test('with the user\'s docker the callout says to start it', function () {
    $this->fakeDocker(results: ["*'version'*" => Process::result(exitCode: 1), "*'ps' '-a'*" => Process::result(exitCode: 1)]);

    Livewire::test(ProjectsIndex::class)
        ->assertSee('Docker no responde')
        ->assertDontSee('La máquina de Dockyard no responde');
});
