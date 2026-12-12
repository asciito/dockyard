<?php

use App\Dockyard\Environment\CheckId;
use App\Dockyard\Environment\Onboarding;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Livewire\LaunchLayer;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

/**
 * The launch in $state; Docker answers or not.
 */
function launchIn(OperationState $state, bool $dockerAnswers): void
{
    JsonFile::write(app(Paths::class)->operation('launch'), $state->toArray());

    test()->fakeDocker(results: [
        "*'version' '--format'*" => Process::result(exitCode: $dockerAnswers ? 0 : 1),
        ...test()->operationLaunches("4242\n"),
    ]);
}

test('it covers the window with the step while the launch gets docker ready', function () {
    test()->startOperation(OperationKey::launch(), OperationLabel::StartingDockyard);
    app(Operations::class)->step(OperationKey::launch(), new Message('Opening :engine…', ['engine' => 'OrbStack']));
    launchIn(app(Operations::class)->state(OperationKey::launch()), dockerAnswers: false);

    Livewire::test(LaunchLayer::class)
        ->assertSet('shown', true)
        ->assertSee('Iniciando Dockyard')
        ->assertSee('Abriendo OrbStack…')
        ->assertDontSee('Reintentar');
});

test('it does not show once docker answers, whatever the step says', function () {
    test()->startOperation(OperationKey::launch(), OperationLabel::StartingDockyard);
    app(Operations::class)->step(OperationKey::launch(), new Message('Waiting for Docker…'));
    launchIn(app(Operations::class)->state(OperationKey::launch()), dockerAnswers: true);

    Livewire::test(LaunchLayer::class)->assertSet('shown', false)->assertDontSee('Iniciando Dockyard');
});

test('it does not show once the launch is starting what is marked', function () {
    test()->startOperation(OperationKey::launch(), OperationLabel::StartingDockyard);
    launchIn(app(Operations::class)->state(OperationKey::launch()), dockerAnswers: false);

    Livewire::test(LaunchLayer::class)->assertSet('shown', false);
});

test('it does not show when the launch ended well, or there is none', function (OperationState $state) {
    launchIn($state, dockerAnswers: false);

    Livewire::test(LaunchLayer::class)->assertSet('shown', false);
})->with([
    'ended well' => fn () => OperationState::started(OperationLabel::StartingDockyard)->finished(true),
    'no launch' => fn () => new OperationState,
]);

test('a failed launch says why and runs again with retry', function () {
    launchIn(OperationState::started(OperationLabel::StartingDockyard)->finished(false, new Message('Docker did not answer within :minutes minutes.', ['minutes' => 2])), dockerAnswers: false);

    Livewire::test(LaunchLayer::class)
        ->assertSet('shown', true)
        ->assertSee('No se pudo iniciar Docker')
        ->assertSee('Docker no respondió en 2 minutos.')
        ->call('retry')
        ->assertSet('shown', true)
        ->assertSee('Esperando a Docker…')
        ->assertDontSee('Reintentar');

    $this->assertOperationLaunched(OperationKey::launch(), ['dockyard:launch']);
});

test('continuing without docker takes the layer away', function () {
    test()->startOperation(OperationKey::launch(), OperationLabel::StartingDockyard);
    app(Operations::class)->step(OperationKey::launch(), new Message('Waiting for Docker…'));
    launchIn(app(Operations::class)->state(OperationKey::launch()), dockerAnswers: false);

    Livewire::test(LaunchLayer::class)
        ->assertSet('shown', true)
        ->call('continueWithoutDocker')
        ->assertSet('shown', false);
});

test('the log of the launch shows on request', function () {
    test()->startOperation(OperationKey::launch(), OperationLabel::StartingDockyard);
    app(Operations::class)->step(OperationKey::launch(), new Message('Waiting for Docker…'));
    File::ensureDirectoryExists(dirname(app(Paths::class)->log('launch')));
    file_put_contents(app(Paths::class)->log('launch'), "Waiting for Docker…\n");
    launchIn(app(Operations::class)->state(OperationKey::launch()), dockerAnswers: false);

    Livewire::test(LaunchLayer::class)
        ->assertDontSeeHtml('<pre')
        ->set('showingLog', true)
        ->assertSeeHtml('<pre');
});

test('a launch that found a mandatory check failing does not cover the window: it opens the assistant', function () {
    app(Onboarding::class)->needsAttention(CheckId::Docker);
    launchIn((new OperationState)->finished(false, new Message('Dockyard lacks something it needs.')), dockerAnswers: false);

    Livewire::test(LaunchLayer::class)
        ->assertSet('shown', false)
        ->assertRedirectToRoute('onboarding');
});
