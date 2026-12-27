<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Environment\CheckId;
use App\Dockyard\Environment\Onboarding;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Settings;
use App\Dockyard\Sharing\ShareProvider;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Livewire\Onboarding\Assistant;
use App\Models\Project;
use App\View\Toast;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->simulateMac();
    installDockerCli($this->dockerBinary);
    $this->freshInstallation();
});

/**
 * Docker answering with $cpus and $memory (GB) for its containers, and the
 * operations the assistant starts launching.
 */
function dockerAnswering(int $cpus = 8, int $memory = 8): void
{
    test()->fakeColimaAndDocker(results: [
        "*'info'*" => Process::result(json_encode(['NCPU' => $cpus, 'MemTotal' => $memory * 1024 ** 3])),
        ...test()->operationLaunches(),
    ]);
}

/**
 * The assistant past the welcome, on the Docker step with what it found.
 */
function onDockerStep(): Testable
{
    return Livewire::test(Assistant::class)->call('begin')->call('inspect');
}

describe('when it opens', function () {
    test('every section of the window leads to it on a fresh installation, even with projects', function (string $uri) {
        Project::factory()->create(['slug' => 'shop']);

        $this->get($uri)->assertRedirectToRoute('onboarding');
    })->with(['/', '/addons', '/settings']);

    test('the window opens its sections once it was completed', function () {
        app(Dockyard::class)->completeOnboarding();
        $this->fakeDocker();

        $this->get('/addons')->assertOk();
    });

    test('a mandatory check the launch found failing brings it back, on the install step', function () {
        app(Dockyard::class)->completeOnboarding();
        app(Onboarding::class)->needsAttention(CheckId::Docker);

        $this->get('/')->assertRedirectToRoute('onboarding');

        Livewire::test(Assistant::class)
            ->assertSet('step', 'install')
            ->assertSet('checking', 'install')
            ->assertSet('reopened', true);
    });

    test('opened again from settings it starts on the checks with the mode in use', function () {
        app(Dockyard::class)->completeOnboarding();
        $this->useDockyardMachine();

        Livewire::test(Assistant::class)
            ->assertSet('step', 'checks')
            ->assertSet('mode', 'managed');
    });

    test('from settings, to the dockyard machine without one, it starts on the docker step with it chosen', function () {
        app(Dockyard::class)->completeOnboarding();
        dockerAnswering();

        Livewire::withQueryParams(['mode' => 'managed'])->test(Assistant::class)
            ->assertSet('step', 'docker')
            ->assertSet('reopened', false)
            ->call('inspect')
            ->assertSet('mode', 'managed')
            ->call('chooseMode')
            ->assertSet('step', 'resources');
    });

    test('it starts with the welcome and checks nothing until asked', function () {
        $this->fakeDocker();

        Livewire::test(Assistant::class)
            ->assertSet('step', 'welcome')
            ->assertSee('Te damos la bienvenida a Dockyard')
            ->assertDontSee('Paso 1 de');

        Process::assertNothingRan();
    });
});

describe('choosing the docker', function () {
    test('with a docker that works it offers both and chooses yours, with its resources', function () {
        dockerAnswering();

        onDockerStep()
            ->assertSet('step', 'docker')
            ->assertSet('mode', 'external')
            ->assertSee('Usar mi Docker')
            ->assertSee('8 CPU y 8 GB.')
            ->assertSee('Que Dockyard use el suyo')
            ->assertSee('Paso 1 de 4');
    });

    test('with a docker that falls short it warns and recommends the dockyard machine', function () {
        dockerAnswering(cpus: 1, memory: 2);

        onDockerStep()
            ->assertSet('mode', 'external')
            ->assertSee('Tu Docker tiene 1 CPU y 2 GB de memoria: poco para un proyecto con su base de datos. La máquina de Dockyard puede tener más.');
    });

    test('with a docker that does not answer it offers both and chooses none', function () {
        $this->fakeColimaAndDocker(results: ["*'info'*" => Process::result(exitCode: 1)]);

        onDockerStep()
            ->assertSet('mode', '')
            ->assertSee('pero no responde')
            ->call('chooseMode')
            ->assertSet('step', 'docker');
    });

    test('without docker it only offers the dockyard machine', function () {
        unlink($this->dockerBinary);
        $this->fakeColimaAndDocker();

        onDockerStep()
            ->assertSet('mode', 'managed')
            ->assertDontSee('Usar mi Docker')
            ->set('mode', 'external')
            ->call('chooseMode')
            ->assertSet('step', 'docker');
    });

    test('on a mac too small for the machine it only offers yours and says why', function () {
        $this->simulateMac(cores: 1, memory: 8);
        dockerAnswering();

        onDockerStep()
            ->assertSet('mode', 'external')
            ->assertDontSee('Que Dockyard use el suyo')
            ->assertSee('Este Mac no puede usar la máquina de Dockyard');
    });

    test('choosing the dockyard machine next to your docker warns of the two engines', function () {
        dockerAnswering();

        onDockerStep()
            ->set('mode', 'managed')
            ->assertSee('Tendrás dos Docker a la vez');
    });
});

describe('the resources', function () {
    test('are only asked for with the dockyard machine, with the proposal for this mac', function () {
        dockerAnswering();

        onDockerStep()
            ->set('mode', 'managed')
            ->call('chooseMode')
            ->assertSet('step', 'resources')
            ->assertSet('cpus', 4)
            ->assertSet('memory', 4)
            ->assertSet('disk', 100)
            ->assertSee('Entre 2 y 14.')
            ->assertSee('Paso 2 de 5');
    });

    test('with your docker there are none: it goes on to sharing', function () {
        dockerAnswering();

        onDockerStep()
            ->call('chooseMode')
            ->assertSet('step', 'sharing')
            ->assertSet('checking', null);
    });

    test('a value out of its range marks its field and does not go on', function () {
        dockerAnswering();

        onDockerStep()
            ->set('mode', 'managed')
            ->call('chooseMode')
            ->set('memory', 64)
            ->call('chooseResources')
            ->assertHasErrors(['memory'])
            ->assertHasNoErrors(['cpus', 'disk'])
            ->assertSet('checking', null)
            ->assertSet('step', 'resources');
    });

    test('a mode it does not know takes it back to the docker step', function () {
        dockerAnswering();

        onDockerStep()->call('chooseMode')->call('chooseTunnels')->call('inspect')
            ->assertSet('step', 'install')
            ->set('mode', 'other')
            ->call('recheckInstall')
            ->call('inspect')
            ->assertSet('step', 'docker')
            ->assertSet('checking', null);
    });

    test('more than half the memory of this mac is warned about while typing', function () {
        dockerAnswering();

        onDockerStep()
            ->set('mode', 'managed')
            ->call('chooseMode')
            ->assertDontSee('Más de la mitad de la memoria')
            ->set('memory', 10)
            ->assertSee('Más de la mitad de la memoria');
    });
});

describe('sharing', function () {
    test('installs the tunnels chosen, after everything else', function (array $chosen, array $options, string $plan) {
        dockerAnswering();

        onDockerStep()->call('chooseMode')
            ->set('tunnels', $chosen)
            ->call('chooseTunnels')
            ->call('inspect')
            ->assertSet('step', 'install')
            ->assertSet('install.plan', fn (array $steps) => end($steps) === $plan)
            ->call('installMissing');

        $this->assertOperationLaunched(OperationKey::setup(), ['dockyard:setup', '--mode=external', ...$options]);
    })->with([
        'one' => [['ngrok'], ['--tunnel=ngrok'], 'Instalar con Homebrew: ngrok.'],
        'both' => [['ngrok', 'cloudflare'], ['--tunnel=cloudflare', '--tunnel=ngrok'], 'Instalar con Homebrew: cloudflared, ngrok.'],
        'one it does not know' => [['other'], [], 'Instalar con Homebrew: mkcert, nss.'],
    ]);

    test('a tunnel already on this mac is not installed again', function () {
        dockerAnswering();
        installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
        $this->installTunnel(ShareProvider::Cloudflare);

        onDockerStep()->call('chooseMode')
            ->assertSee('Ya está instalado.')
            ->set('tunnels', ['cloudflare'])
            ->call('chooseTunnels')
            ->call('inspect')
            ->assertSet('step', 'checks');
    });

    test('the card that shares a project opens the assistant on this step', function () {
        app(Dockyard::class)->completeOnboarding();
        dockerAnswering();
        installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);

        Livewire::withQueryParams(['step' => 'sharing'])->test(Assistant::class)
            ->assertSet('step', 'sharing')
            ->assertSet('reopened', true)
            ->set('tunnels', ['cloudflare'])
            ->call('chooseTunnels')
            ->call('inspect')
            ->assertSet('step', 'install')
            ->assertSee('Instalar con Homebrew: cloudflared.');
    });

    test('a mandatory check that fails goes before sharing', function () {
        app(Dockyard::class)->completeOnboarding();
        app(Onboarding::class)->needsAttention(CheckId::Docker);

        Livewire::withQueryParams(['step' => 'sharing'])->test(Assistant::class)->assertSet('step', 'install');
    });
});

describe('installing', function () {
    test('lists what is missing and the plan, and installs nothing without confirmation', function () {
        dockerAnswering();

        $assistant = onDockerStep()->call('chooseMode')->call('chooseTunnels')->call('inspect')
            ->assertSet('step', 'install')
            ->assertSee('Falta algo')
            ->assertSee('Instalar Homebrew con su paquete oficial.')
            ->assertSee('Instalar con Homebrew: mkcert, nss.');

        Process::assertDidntRun(fn (PendingProcess $p) => in_array('dockyard:setup', (array) $p->command, true));

        $assistant->set('confirmingInstall', true)->call('installMissing')
            ->assertSet('installing', true)
            ->assertSet('confirmingInstall', false);

        $this->assertOperationLaunched(OperationKey::setup(), ['dockyard:setup', '--mode=external']);
    });

    test('with the dockyard machine passes the chosen resources', function () {
        dockerAnswering();
        installHomebrew($this->homebrewPrefix, ['colima', 'docker', 'docker-compose', 'docker-buildx', 'mkcert', 'nss']);

        onDockerStep()
            ->set('mode', 'managed')
            ->call('chooseMode')
            ->set('cpus', 6)
            ->call('chooseResources')
            ->call('chooseTunnels')
            ->call('inspect')
            ->assertSee('Crear la máquina de Dockyard con 6 CPU, 4 GB de memoria y 100 GB de disco, e iniciarla.')
            ->call('installMissing');

        $this->assertOperationLaunched(OperationKey::setup(), ['dockyard:setup', '--mode=managed', '--cpus=6', '--memory=4', '--disk=100']);
    });

    test('resources changed after their step are checked again, back on it', function () {
        dockerAnswering();
        installHomebrew($this->homebrewPrefix, ['colima', 'docker', 'docker-compose', 'docker-buildx', 'mkcert', 'nss']);

        onDockerStep()
            ->set('mode', 'managed')
            ->call('chooseMode')
            ->call('chooseResources')
            ->call('chooseTunnels')
            ->call('inspect')
            ->assertSet('step', 'install')
            ->set('memory', 64)
            ->call('installMissing')
            ->assertSet('installing', false)
            ->assertSet('step', 'resources')
            ->assertHasErrors(['memory']);

        Process::assertDidntRun(fn (PendingProcess $p) => in_array('dockyard:setup', (array) $p->command, true));
    });

    test('a mode the docker step did not offer takes it back there', function () {
        $this->simulateMac(disk: 10);
        dockerAnswering();

        $assistant = onDockerStep()
            ->call('chooseMode')
            ->call('chooseTunnels')
            ->call('inspect')
            ->assertSet('step', 'install');

        $this->simulateMac();
        app()->forgetInstance(Dockyard::class);

        $assistant->set('mode', 'managed')
            ->set('cpus', 4)
            ->set('memory', 4)
            ->set('disk', 100)
            ->call('installMissing')
            ->assertSet('installing', false)
            ->assertSet('step', 'docker');

        Process::assertDidntRun(fn (PendingProcess $p) => in_array('dockyard:setup', (array) $p->command, true));
    });

    test('shows the step it is on and its log while it runs, also in a window opened meanwhile, and can be cancelled', function () {
        $key = OperationKey::setup();
        $this->cancellableOperation($key, OperationLabel::InstallingTools);
        app(Operations::class)->step($key, new Message('Step :current of :total: :step', ['current' => 1, 'total' => 2, 'step' => new Message('Install with Homebrew: :formulae.', ['formulae' => 'mkcert'])]));
        file_put_contents(app(Paths::class)->log('setup'), "==> Installing mkcert\n");

        Livewire::test(Assistant::class)
            ->assertSee('Instalando')
            ->assertSee('Paso 1 de 2: Instalar con Homebrew: mkcert.')
            ->assertSee('==> Installing mkcert')
            ->set('confirmingCancel', true)
            ->call('cancelInstall')
            ->assertSee('Se canceló la instalación');

        expect(app(Operations::class)->state($key)->cancelled)->toBeTrue();
    });

    test('says why it failed and retries only what is still missing', function () {
        dockerAnswering();
        $assistant = onDockerStep()->call('chooseMode')->call('chooseTunnels')->call('inspect')->call('installMissing');
        app(Operations::class)->finish(OperationKey::setup(), false, new Message('Homebrew could not install mkcert'));
        installHomebrew($this->homebrewPrefix);

        $assistant->call('refreshState')
            ->assertSee('No se pudo instalar')
            ->assertSee('Homebrew could not install mkcert')
            ->call('retryInstall')
            ->assertSet('installing', true);

        $this->assertOperationLaunched(OperationKey::setup(), ['dockyard:setup', '--mode=external']);
        expect(app(Operations::class)->running(OperationKey::setup()))->toBeTrue();
    });

    test('once it ends well it checks again and goes on to the checks', function () {
        dockerAnswering();
        $assistant = onDockerStep()->call('chooseMode')->call('chooseTunnels')->call('inspect')->call('installMissing');
        installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
        app(Operations::class)->finish(OperationKey::setup(), true);

        $assistant->call('refreshState')
            ->assertSet('checking', 'install')
            ->call('inspect')
            ->assertSet('step', 'checks')
            ->assertSet('installSkipped', false);
    });

    test('with nothing missing it skips the step and the stepper says so', function () {
        dockerAnswering();
        installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);

        onDockerStep()->call('chooseMode')->call('chooseTunnels')->call('inspect')
            ->assertSet('step', 'checks')
            ->assertSet('installSkipped', true)
            ->assertSee('Omitido')
            ->assertSee('Paso 4 de 4');
    });
});

describe('the checks', function () {
    test('check once more after the CA or the command ends, even in the same second, and then stop', function (OperationKey $key) {
        $this->freezeSecond();
        dockerAnswering();
        installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
        $assistant = onDockerStep()->call('chooseMode')->call('chooseTunnels')->call('inspect')->call('inspect')
            ->assertSet('step', 'checks')
            ->assertSet('checking', null);

        app(Operations::class)->finish($key, true);

        $assistant->call('refreshState')
            ->assertSet('checking', 'checks')
            ->call('inspect')
            ->assertSet('checking', null)
            ->call('refreshState')
            ->assertSet('checking', null);
    })->with([
        'the CA' => fn () => OperationKey::certificateAuthority(),
        'the command' => fn () => OperationKey::cli(),
    ]);

    test('trusting the CA asks to create it first when there is none', function () {
        dockerAnswering();
        installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);

        onDockerStep()->call('chooseMode')->call('chooseTunnels')->call('inspect')->call('inspect')
            ->assertSet('step', 'checks')
            ->call('trustCa')
            ->assertDispatched(Toast::EVENT, variant: 'danger', text: 'Primero crea la autoridad certificadora.');

        expect(app(Operations::class)->state(OperationKey::certificateAuthority())->label)->toBeNull();
    });
});

describe('the stepper', function () {
    test('goes back to a step done, and only to one before', function () {
        dockerAnswering();

        onDockerStep()
            ->set('mode', 'managed')
            ->call('chooseMode')
            ->call('revisit', 'checks')
            ->assertSet('step', 'resources')
            ->call('revisit', 'docker')
            ->assertSet('step', 'docker')
            ->assertSet('mode', 'managed')
            ->assertDispatched(Assistant::STEP_CHANGED);
    });
});

describe('finishing', function () {
    test('saves that it was completed, starts the launch and goes to the projects', function () {
        dockerAnswering();
        installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
        app(Settings::class)->update(['start_router_on_launch' => true]);

        onDockerStep()->call('chooseMode')->call('chooseTunnels')->call('inspect')->call('inspect')
            ->assertSee('Casi listo')
            ->call('finish')
            ->assertRedirectToRoute('projects.index');

        expect(app(Dockyard::class)->onboardingCompleted())->toBeTrue()
            ->and(app(Operations::class)->state(OperationKey::launch())->label)->toBe(OperationLabel::StartingDockyard);
    });

    test('only the last step finishes', function () {
        dockerAnswering();

        onDockerStep()->call('finish')->assertNoRedirect();

        expect(app(Dockyard::class)->onboardingCompleted())->toBeFalse();
    });

    test('finishing clears a check the launch left', function () {
        app(Dockyard::class)->completeOnboarding();
        app(Onboarding::class)->needsAttention(CheckId::Docker);
        dockerAnswering();
        installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
        $assistant = Livewire::test(Assistant::class)->call('inspect')->call('inspect')->assertSet('step', 'checks');
        app(Onboarding::class)->needsAttention(CheckId::Docker);

        $assistant->call('finish');

        expect(app(Dockyard::class)->pendingCheck())->toBeNull()
            ->and(app(Dockyard::class)->onboardingNeeded())->toBeFalse();
    });
});
