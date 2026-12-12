<?php

use App\Dockyard\Certificates\Certificates;
use App\Dockyard\Cli\CliScript;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Livewire\Settings\ContainerRuntime;
use App\Livewire\Settings\Environment;
use App\View\PathMask;
use App\View\Toast;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: [...$this->certificateTools(), ...$this->operationLaunches()]);
});

test('the slow actions of the environment run in the background', function (string $action, OperationKey $key, array $command) {
    $this->installCa();

    Livewire::test(Environment::class)->call($action);

    $this->assertOperationLaunched($key, $command);
    Process::assertDidntRun(fn (PendingProcess $p) => array_intersect(['add-trusted-cert', 'remove-trusted-cert', 'osascript'], (array) $p->command) !== []);
})->with([
    'start the router' => ['routerUp', OperationKey::router(), ['dockyard:router', 'up']],
    'stop the router' => ['routerDown', OperationKey::router(), ['dockyard:router', 'down']],
    'reload caddy' => ['routerReload', OperationKey::router(), ['dockyard:router', 'sync']],
    'create the ca' => ['createCa', OperationKey::certificateAuthority(), ['dockyard:ca']],
    'trust the ca' => ['trustCa', OperationKey::certificateAuthority(), ['dockyard:ca', '--', 'trust']],
    'stop trusting the ca' => ['untrustCa', OperationKey::certificateAuthority(), ['dockyard:ca', '--', 'untrust']],
    'renew the ca' => ['rotateCa', OperationKey::certificateAuthority(), ['dockyard:ca', '--', 'rotate']],
    'delete the ca' => ['removeCa', OperationKey::certificateAuthority(), ['dockyard:ca', '--', 'remove']],
    'install the cli' => ['installCli', OperationKey::cli(), ['dockyard:install-cli']],
]);

test('a failed attempt to trust the ca is shown with its reason', function () {
    $this->finishedOperation(OperationKey::certificateAuthority(), false, new Message('Trusting the certificate authority was cancelled.'), label: OperationLabel::TrustingCertificateAuthority);

    Livewire::test(Environment::class)->assertSee('Se canceló la confianza en la autoridad certificadora.');
});

test('the dockyard command shows its installation while it runs', function () {
    $this->startOperation(OperationKey::cli(), OperationLabel::InstallingCli);

    Livewire::test(Environment::class)->assertSee('Instalando el comando dockyard…');
});

test('the data directory is on a local disk', function () {
    Livewire::test(Environment::class)->assertSee('En disco local');
});

test('a data directory on a network volume is a warning', function () {
    $this->host->shouldReceive('isOnNetworkVolume')->andReturn(true);

    Livewire::test(Environment::class)->assertSee('está en un volumen de red. La base de Dockyard puede dañarse ahí.');
});

test('polls keep the environment checks until they are asked to run again', function () {
    $this->host->shouldReceive('resolves')->andReturn(false, true);

    Livewire::test(Environment::class)
        ->assertSee('El sistema no resolvió dockyard-check.localhost')
        ->call('refreshState')
        ->assertSee('El sistema no resolvió dockyard-check.localhost')
        ->call('recheck')
        ->assertSee('El sistema resuelve *.localhost a 127.0.0.1');
});

test('the trust in the ca is checked again when an operation on it ends', function () {
    $this->installCa();
    $this->host->shouldReceive('isCaTrusted')->andReturn(false, true);
    $settings = Livewire::test(Environment::class)->assertSee('macOS aún no confía en ella');

    $this->finishedOperation(OperationKey::certificateAuthority(), true, label: OperationLabel::TrustingCertificateAuthority);

    $settings->call('refreshState')->assertSee('macOS confía en ella para tu usuario');
});

test('docker is checked again when it starts answering', function () {
    installDockerCli($this->dockerBinary);
    $this->readDockerStatusAsTheWindows();
    $this->publishDockerStatus(available: false);
    $this->fakeDocker(results: ["*'info'*" => Process::result(exitCode: 1)]);
    $settings = Livewire::test(Environment::class)->assertDontSee('Docker responde.');

    $this->publishDockerStatus();
    $this->fakeDocker(results: ["*'info'*" => Process::result(json_encode(['NCPU' => 8, 'MemTotal' => 8 * 1024 ** 3]))]);

    // The next poll is a request of its own: Docker's answer is not remembered.
    app()->forgetInstance(Docker::class);
    app()->forgetScopedInstances();

    $settings->call('refreshState')->assertSee('Docker responde.');
});

test('it shows the checks of the mode in use, and not those of the other', function () {
    $this->fakeDocker(results: ["'sysctl' *" => Process::result()]);
    $this->useDockyardMachine();

    Livewire::test(Environment::class)
        ->assertSee('Herramientas de la máquina de Dockyard')
        ->assertDontSee('Tu Docker');
});

test('a dockyard command of another app is offered to be reinstalled, saying why', function () {
    $this->fakeDocker();
    File::ensureDirectoryExists(dirname(config('dockyard.cli_path')));
    file_put_contents(config('dockyard.cli_path'), CliScript::render(PHP_BINARY, '/Volumes/Old/Dockyard.app/Contents/Resources/app/artisan', '/home', '/storage', '/app.sqlite'));

    Livewire::test(Environment::class)
        ->assertSee('apunta a un Dockyard que ya no está en /Volumes/Old/Dockyard.app')
        ->assertSee('Reinstalar…');
});

test('installing asks first with the plan, and then runs it in the background', function () {
    $this->fakeDocker(results: $this->operationLaunches());

    Livewire::test(Environment::class)
        ->assertSee('Instalar…')
        ->call('confirmInstall')
        ->assertSet('confirmingInstall', true)
        ->assertSee('Instalar con Homebrew: mkcert, nss.')
        ->call('installMissing')
        ->assertSet('confirmingInstall', false);

    $this->assertOperationLaunched(OperationKey::setup(), ['dockyard:setup', '--mode=external']);
});

test('while it installs it shows the log, and why it failed', function () {
    $this->startOperation(OperationKey::setup(), OperationLabel::InstallingTools);
    File::ensureDirectoryExists(dirname(app(Paths::class)->log('setup')));
    file_put_contents(app(Paths::class)->log('setup'), "==> Installing mkcert\n");

    Livewire::test(Environment::class)->assertSee('==> Installing mkcert');

    app(Operations::class)->finish(OperationKey::setup(), false, new Message('Homebrew could not install mkcert'));

    Livewire::test(Environment::class)->assertSee('Homebrew could not install mkcert');
});

test('a stopped machine can be started from its row', function () {
    $this->useDockyardMachine();
    $this->fakeColimaAndDocker('Stopped', $this->operationLaunches());

    Livewire::test(Environment::class)->assertSee('La máquina de Dockyard está detenida.')->call('startMachine');

    $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', 'start']);
});

test('a docker short of resources offers the dockyard machine, through the container runtime card', function () {
    $this->simulateMac();
    $this->fakeDocker(results: ["*'info'*" => Process::result(json_encode(['NCPU' => 1, 'MemTotal' => 2 * 1024 ** 3]))]);

    Livewire::test(Environment::class)->assertSee('Usar la máquina de Dockyard…');

    Livewire::test(ContainerRuntime::class)
        ->dispatch(ContainerRuntime::USE_DOCKYARD_MACHINE)
        ->assertSet('changingMode', true)
        ->assertSet('mode', 'managed');
});

test('updating the tools is only offered for what dockyard installed, and asks first', function () {
    $prefix = $this->homebrewPrefix;
    installHomebrew($prefix, ['mkcert', 'nss']);

    Livewire::test(Environment::class)->assertDontSee('Actualizar herramientas…');

    JsonFile::write(app(Paths::class)->homebrewFormulae(), ['formulae' => ['mkcert', 'nss']]);

    Livewire::test(Environment::class)
        ->assertSee('Actualizar herramientas…')
        ->assertSee('Homebrew actualiza mkcert, nss.')
        ->set('confirmingUpdate', true)
        ->call('updateTools')
        ->assertSet('confirmingUpdate', false);

    $this->assertOperationLaunched(OperationKey::setup(), ['dockyard:setup', '--upgrade']);
});

test('a tool older than dockyard needs is updated from its check, with the plan shown first', function () {
    $prefix = $this->homebrewPrefix;
    installHomebrew($prefix, ['nss']);
    File::ensureDirectoryExists("{$prefix}/Cellar/mkcert/1.4.3");

    Livewire::test(Environment::class)
        ->assertSee('Actualizar…')
        ->call('confirmInstall')
        ->assertSet('confirmingInstall', true)
        ->assertSee('Actualizar con Homebrew a la versión que necesita Dockyard: mkcert.');
});

test('the router log is on the page only while its panel is open', function () {
    Livewire::test(Environment::class)
        ->assertDontSeeHtml('wire:name="container-logs"')
        ->set('showingRouterLog', true)
        ->assertSee('Registro del router')
        ->assertSeeHtml('wire:name="container-logs"');
});

test('renewing or deleting the ca is offered once it exists, and asks first', function () {
    Livewire::test(Environment::class)->assertDontSee('Renovar…');

    $this->installCa();

    Livewire::test(Environment::class)
        ->assertSee('Renovar…')
        ->assertSeeHtml('wire:click="$set(\'confirmingRotateCa\', true)"')
        ->set('confirmingRotateCa', true)
        ->assertSee('¿Renovar la autoridad certificadora?')
        ->call('rotateCa')
        ->assertSet('confirmingRotateCa', false)
        ->set('confirmingRemoveCa', true)
        ->assertSee('¿Eliminar la autoridad certificadora?')
        ->call('removeCa')
        ->assertSet('confirmingRemoveCa', false);
});

test('a failure of the environment offers the log of its operation', function (OperationKey $key, OperationLabel $label) {
    $this->startOperation($key, $label);
    File::ensureDirectoryExists(app(Paths::class)->logs());
    File::put(app(Paths::class)->log($key->fileName()), "pulling caddy\ndial tcp: lookup registry-1.docker.io: no such host\n");
    app(Operations::class)->finish($key, false, new Message(':name could not be started', ['name' => 'caddy'], 'dial tcp: lookup registry-1.docker.io: no such host'));

    Livewire::test(Environment::class)
        ->assertSee(__('View log'))
        ->assertDontSee('no such host')
        ->call('showOperationLog', $key->value())
        ->assertSet('viewingOperationLog', true)
        ->assertSee('no such host');
})->with([
    'the router' => [fn () => OperationKey::router(), OperationLabel::StartingRouter],
    'the ca' => [fn () => OperationKey::certificateAuthority(), OperationLabel::TrustingCertificateAuthority],
    'the cli' => [fn () => OperationKey::cli(), OperationLabel::InstallingCli],
]);

test('the view log button of a failed check carries the id of its row', function (OperationKey $key, OperationLabel $label) {
    $this->startOperation($key, $label);
    app(Operations::class)->finish($key, false, new Message(':name could not be started', ['name' => 'caddy']));

    Livewire::test(Environment::class)
        ->assertSeeHtml('wire:click="showOperationLog(\''.$key->value().'\')"');
})->with([
    'the ca' => [fn () => OperationKey::certificateAuthority(), OperationLabel::TrustingCertificateAuthority],
    'the cli' => [fn () => OperationKey::cli(), OperationLabel::InstallingCli],
]);

test('only the log of an operation the card shows can be opened', function () {
    Livewire::test(Environment::class)
        ->call('showOperationLog', 'project:shop')
        ->assertSet('viewingOperationLog', false);
});

test('the log open cannot be changed from the browser', function () {
    Livewire::test(Environment::class)->set('operationLogKey', 'project:shop');
})->throws(CannotUpdateLockedPropertyException::class);

test('the open log cannot be asked for as an action', function () {
    Livewire::test(Environment::class)->call('operationLog');
})->throws(MethodNotFoundException::class);

test('a component notifies with a toast event', function () {
    $this->fakeDocker();
    $this->mock(Certificates::class)->shouldIgnoreMissing()->shouldReceive('caExists')->andReturnFalse();

    Livewire::test(Environment::class)
        ->call('trustCa')
        ->assertDispatched(Toast::EVENT, variant: 'danger', heading: null, text: 'Primero crea la autoridad certificadora.', duration: 0);
});

test('the setup log shows the home folder as ~ and copies the real path', function () {
    PathMask::useHome('/Users/jane');
    $this->startOperation(OperationKey::setup(), OperationLabel::InstallingTools);
    File::ensureDirectoryExists(dirname(app(Paths::class)->log('setup')));
    file_put_contents(app(Paths::class)->log('setup'), "==> Linking /Users/jane/bin/mkcert\n");

    Livewire::test(Environment::class)
        ->assertSee('==> Linking ~/bin/mkcert')
        ->assertSeeHtml('data-unmasked="==&gt; Linking /Users/jane/bin/mkcert');
})->after(fn () => PathMask::useHome(null));
