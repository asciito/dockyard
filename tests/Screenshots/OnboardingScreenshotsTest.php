<?php

/*
 * Screenshots of the setup assistant for docs/manual/primer-uso.md and its
 * English pair. Each capture is taken in Spanish (docs/imagenes) and
 * English (docs/en/images) on the demo installation of DemoData, on a Mac
 * with 8 cores and 16 GB of memory whose own Docker answers; the legend of
 * every numbered mark is written in the docs. Run with
 * `composer docs:screenshots`.
 */

use App\Dockyard\Dockyard;
use Illuminate\Support\Facades\Process;
use Tests\Support\Screenshots\Annotator;

beforeEach(function () {
    $this->simulateMac();
    installDockerCli($this->dockerBinary);

    $this->dockerAnswers = [
        "*'info'*" => Process::result(json_encode(['NCPU' => 8, 'MemTotal' => 8 * 1024 ** 3])),
        $this->colimaCommand("'list' '--json'*") => Process::result(''),
        ...$this->certificateTools(),
    ];
});

it('captures the welcome of the setup assistant', function (string $locale) {
    $this->seedDemoData($locale);
    $this->freshInstallation();

    $page = visit(route('onboarding'))->resize(1240, 800);
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'text' => __('Get started'), 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'onboarding-welcome', $locale);
})->with(['es', 'en']);

it('captures the docker step of the setup assistant', function (string $locale) {
    $this->seedDemoData($locale);
    $this->freshInstallation();
    $this->fakeDocker($this->demoContainers(), $this->dockerAnswers);

    $page = visit(route('onboarding'))->resize(1240, 800);
    $page->click(__('Get started'))->assertSee(__('Let Dockyard use its own'));
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => 'nav', 'badge' => 'top-right'],
        ['n' => 2, 'text' => __('Use my Docker'), 'closest' => 'label'],
        ['n' => 3, 'text' => __('Let Dockyard use its own'), 'closest' => 'label', 'badge' => 'top-right'],
        ['n' => 4, 'text' => __('Continue'), 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'onboarding-docker', $locale);
})->with(['es', 'en']);

it('captures the resources step of the setup assistant', function (string $locale) {
    $this->seedDemoData($locale);
    $this->freshInstallation();
    $this->fakeDocker($this->demoContainers(), $this->dockerAnswers);

    $page = visit(route('onboarding'))->resize(1240, 800);
    $page->click(__('Get started'))->assertSee(__('Let Dockyard use its own'));
    $page->click(__('Let Dockyard use its own'))->click(__('Continue'))->assertSee(__('Memory (GB)'));
    $page->fill('.sm\\:grid-cols-3 > :nth-child(2) input', '10')->assertSee(__('More than half the memory of this Mac: macOS and your apps will have less while the machine runs.'));
    $page->hover('#dock-main h1');
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'text' => __('CPU'), 'closest' => '.row-span-2'],
        ['n' => 2, 'text' => __('Memory (GB)'), 'closest' => '.row-span-2'],
        ['n' => 3, 'text' => __('Disk (GB)'), 'closest' => '.row-span-2'],
        ['n' => 4, 'selector' => '.bg-warning-soft'],
    ]);

    Annotator::save($page, 'onboarding-resources', $locale);
})->with(['es', 'en']);

it('captures the sharing step of the setup assistant', function (string $locale) {
    $this->seedDemoData($locale);
    $this->freshInstallation();
    $this->fakeDocker($this->demoContainers(), $this->dockerAnswers);

    $page = visit(route('onboarding'))->resize(1240, 800);
    $page->click(__('Get started'))->assertSee(__('Let Dockyard use its own'));
    $page->click(__('Continue'))->assertSee(__('Tunnels'));
    $page->hover('#dock-main h1');
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => 'fieldset'],
        ['n' => 2, 'text' => __('Continue'), 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'onboarding-sharing', $locale);
})->with(['es', 'en']);

it('captures the install step of the setup assistant', function (string $locale) {
    $this->seedDemoData($locale);
    $this->freshInstallation();
    $this->fakeDocker($this->demoContainers(), $this->dockerAnswers);

    $page = visit(route('onboarding'))->resize(1240, 800);
    $page->click(__('Get started'))->assertSee(__('Let Dockyard use its own'));
    $page->click(__('Continue'))->assertSee(__('Tunnels'));
    $page->click('ngrok')->click(__('Continue'))->assertSee(__('Something is missing'));
    $page->hover('#dock-main h1');
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => 'section'],
        ['n' => 2, 'text' => __('Install…'), 'badge' => 'top-right'],
        ['n' => 3, 'text' => __('Change Docker')],
    ]);

    Annotator::save($page, 'onboarding-install', $locale);
})->with(['es', 'en']);

it('captures the checks of the setup assistant', function (string $locale) {
    config(['dockyard.cli_path' => '/usr/local/bin/dockyard']);
    // The command shows as missing, whatever this Mac has in that path.
    $this->host->shouldReceive('installedCliScript')->andReturnNull();
    $this->seedDemoData($locale);
    app(Dockyard::class)->completeOnboarding();
    installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
    $this->fakeDocker($this->demoContainers(), $this->dockerAnswers);

    $page = visit(route('onboarding'))->resize(1240, 800);
    $page->assertSee(__('Almost ready'))->assertSee(__('dockyard command'));
    $page->script('window.scrollTo(0, document.documentElement.scrollHeight)');
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'text' => __('Local certificate authority'), 'closest' => '.\\@container'],
        ['n' => 2, 'text' => __('dockyard command'), 'closest' => '.\\@container', 'badge' => 'bottom-left'],
        ['n' => 3, 'text' => __('Finish'), 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'onboarding-checks', $locale);
})->with(['es', 'en']);
