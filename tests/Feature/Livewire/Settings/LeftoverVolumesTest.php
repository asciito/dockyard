<?php

use App\Dockyard\Docker\Docker;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Livewire\Settings\LeftoverVolumes;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: [
        "*'volume' 'ls'*" => Process::result(
            $this->dockerVolumeLsOutput(['blog_node_modules' => ['com.docker.compose.project' => 'blog', 'dev.dockyard.generated' => 'true'], 'dockyard-addon-old-data' => ['com.docker.compose.project' => 'dockyard-addon-old']]),
        ),
        ...$this->operationLaunches(),
    ]);
});

test('the card lists the leftover volumes and who left them', function () {
    Livewire::withoutLazyLoading()->test(LeftoverVolumes::class)
        ->assertSee('blog_node_modules')
        ->assertSee('El proyecto blog')
        ->assertSee('El complemento old')
        ->assertSee('Eliminar todos…');
});

test('deleting one volume names it in the confirmation and runs in the background', function () {
    Livewire::withoutLazyLoading()->test(LeftoverVolumes::class)
        ->call('confirmRemove', 'blog_node_modules')
        ->assertSet('confirmingRemove', true)
        ->assertSee('¿Eliminar el volumen blog_node_modules?')
        ->call('remove')
        ->assertSet('confirmingRemove', false);

    $this->assertOperationLaunched(OperationKey::volumes(), ['dockyard:volumes', 'remove', '--', 'blog_node_modules']);
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('rm', (array) $p->command, true));
});

test('deleting all names every volume in the confirmation', function () {
    Livewire::withoutLazyLoading()->test(LeftoverVolumes::class)
        ->call('confirmRemove')
        ->assertSee('¿Eliminar 2 volúmenes?')
        ->assertSee('blog_node_modules, dockyard-addon-old-data');
});

test('a volume that is not left over cannot be confirmed', function () {
    Livewire::withoutLazyLoading()->test(LeftoverVolumes::class)
        ->call('confirmRemove', 'mine_data')
        ->assertSet('confirmingRemove', false)
        ->assertSet('removing', []);
});

test('without leftover volumes the card says so', function () {
    $this->fakeDocker(results: ["*'volume' 'ls'*" => Process::result('')]);

    Livewire::withoutLazyLoading()->test(LeftoverVolumes::class)->assertSee('No hay volúmenes sin dueño.');
});

test('a failed deletion offers its log', function () {
    $this->startOperation(OperationKey::volumes(), OperationLabel::DeletingVolumes);
    File::ensureDirectoryExists(app(Paths::class)->logs());
    File::put(app(Paths::class)->log(OperationKey::volumes()->fileName()), "removing shop_data\nvolume is in use\n");
    app(Operations::class)->finish(OperationKey::volumes(), false, new Message('Docker could not delete shop_data.'));

    Livewire::withoutLazyLoading()->test(LeftoverVolumes::class)
        ->assertSee(__('View log'))
        ->call('showOperationLog', 'volumes')
        ->assertSet('viewingOperationLog', true)
        ->assertSee('volume is in use');
});

test('the volumes being removed cannot be changed from the browser', function () {
    Livewire::withoutLazyLoading()->test(LeftoverVolumes::class)->set('removing', ['blog_node_modules']);
})->throws(CannotUpdateLockedPropertyException::class);

test('a poll does not ask docker for the volumes again', function () {
    $component = Livewire::withoutLazyLoading()->test(LeftoverVolumes::class);
    $this->fakeDocker(results: ["*'volume' 'ls'*" => Process::result('')]);

    $component->call('refreshState')->assertSee('blog_node_modules');

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('volume', (array) $p->command, true));
});

test('check again asks docker for the volumes', function () {
    $component = Livewire::withoutLazyLoading()->test(LeftoverVolumes::class);
    $this->fakeDocker(results: ["*'volume' 'ls'*" => Process::result('')]);

    $component->call('recheck')->assertSee('No hay volúmenes sin dueño.');
});

test('the volumes are listed again when a deletion ends', function () {
    $component = Livewire::withoutLazyLoading()->test(LeftoverVolumes::class);
    $this->fakeDocker(results: ["*'volume' 'ls'*" => Process::result('')]);
    $this->finishedOperation(OperationKey::volumes(), successful: true, label: OperationLabel::DeletingVolumes);

    $component->call('refreshState')->assertSee('No hay volúmenes sin dueño.');
});

test('the volumes are listed when docker starts answering', function () {
    installDockerCli($this->dockerBinary);
    $this->readDockerStatusAsTheWindows();
    $this->publishDockerStatus(available: false);
    $component = Livewire::withoutLazyLoading()->test(LeftoverVolumes::class)
        ->assertSee('Docker no responde, así que no se pueden listar los volúmenes.');

    $this->publishDockerStatus();

    // The next poll is a request of its own: Docker's answer is not remembered.
    app()->forgetInstance(Docker::class);
    app()->forgetScopedInstances();

    $component->call('refreshState')->assertSee('blog_node_modules');
});

test('the volumes it found cannot be changed from the browser', function () {
    Livewire::withoutLazyLoading()->test(LeftoverVolumes::class)->set('volumes', []);
})->throws(CannotUpdateLockedPropertyException::class);
