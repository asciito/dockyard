<?php

/*
 * Screenshots of the settings screen for the manual and its English pair.
 * Each capture is taken in Spanish (docs/imagenes) and English
 * (docs/en/images) on the demo installation of DemoData, on a Mac with 8
 * cores and 16 GB of memory whose home is the demo home: Homebrew has the
 * tools, Docker answers and the Dockyard home is ~/.dockyard. The legend of
 * every numbered mark is written in the docs. Run with
 * `composer docs:screenshots`.
 */

use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Host\Homebrew;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Settings;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Facades\Process;
use Tests\Support\Screenshots\Annotator;

beforeEach(function () {
    $home = $this->demoHome();
    $this->setHostEnvironment(['HOME' => $home]);
    // The app's log folder where the installed app keeps it, under the demo
    // home: every capture that reaches the maintenance card shows it.
    $this->app->useStoragePath("{$home}/Library/Application Support/Dockyard/storage");
    config([
        'dockyard.home' => "{$home}/.dockyard",
        'dockyard.cli_path' => '/usr/local/bin/dockyard',
    ]);
    // The command shows as missing, whatever this Mac has in that path.
    $this->host->shouldReceive('installedCliScript')->andReturnNull();
    $this->app->forgetInstance(Paths::class);
    $this->app->forgetInstance(DockyardDatabase::class);
    app(DockyardDatabase::class)->ensureMigrated();

    $this->simulateMac();
    installDockerCli($this->dockerBinary);
    installHomebrew($this->homebrewPrefix, [...Homebrew::MACHINE_FORMULAE, 'mkcert', 'nss']);

    $this->dockerAnswers = [
        "*'info'*" => Process::result(json_encode(['NCPU' => 8, 'MemTotal' => 8 * 1024 ** 3])),
        $this->colimaCommand("'list' '--json'*") => Process::result(''),
        ...$this->certificateTools(),
    ];
});

it('captures the preferences', function (string $locale) {
    $this->seedDemoData($locale);
    $this->fakeDocker($this->demoContainers(), $this->dockerAnswers);
    app(Docker::class)->forgetCache();

    $page = visit(route('settings'))->resize(1240, 800);
    $page->assertSee(__('Preferences'));
    Annotator::scrollTo($page, '#preferences');
    $page->script(<<<'JS'
        (() => {
            let scroller = document.querySelector('#preferences');
            while (scroller && ! /auto|scroll/.test(getComputedStyle(scroller).overflowY)) {
                scroller = scroller.parentElement;
            }
            (scroller ?? document.scrollingElement).scrollBy(0, 95);
        })()
        JS);
    $page = Annotator::prepare($page);

    $body = '#preferences section > div:nth-child(2)';

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => "{$body} > .grid:nth-child(1)", 'badge' => 'top-right'],
        ['n' => 2, 'selector' => "{$body} > .grid:nth-child(2) > :nth-child(1)", 'badge' => 'top-right'],
        ['n' => 2, 'selector' => "{$body} > .grid:nth-child(2) > :nth-child(2)", 'badge' => 'top-right'],
        ['n' => 2, 'selector' => "{$body} > .grid:nth-child(2) > :nth-child(3)", 'badge' => 'top-right'],
        ['n' => 3, 'selector' => "{$body} > .grid:nth-child(2) > :nth-child(4)", 'badge' => 'top-right'],
        ['n' => 4, 'selector' => "{$body} > .flex-col", 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'settings-general', $locale);
})->with(['es', 'en']);

it('captures the appearance and the language', function (string $locale) {
    $this->seedDemoData($locale);
    $this->fakeDocker($this->demoContainers(), $this->dockerAnswers);
    app(Docker::class)->forgetCache();

    $page = visit(route('settings'))->resize(1240, 800);
    Annotator::scrollTo($page, '#leftover-volumes');
    $page->assertSee(__('No volumes left over.'));
    Annotator::scrollTo($page, '[wire\\:name="settings.language"]');
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => 'fieldset', 'nth' => 0, 'badge' => 'top-right'],
        ['n' => 2, 'selector' => '[wire\\:name="settings.language"] fieldset', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'settings-appearance', $locale);
})->with(['es', 'en']);

it('captures the container runtime with the dockyard machine', function (string $locale) {
    $this->seedDemoData($locale);
    app(Settings::class)->useMachine(new Resources(4, 6, 100), [$this->demoHome()]);
    $this->fakeDocker($this->demoContainers(), [
        $this->colimaCommand("'list' '--json'*") => Process::result(json_encode([
            'name' => 'dockyard', 'status' => 'Running', 'cpus' => 4,
            'memory' => 6 * 1024 ** 3, 'disk' => 100 * 1024 ** 3,
        ])."\n"),
    ] + $this->dockerAnswers);
    app(Docker::class)->forgetCache();

    $page = visit(route('settings'))->resize(1240, 800);
    $page->assertSee(__('Shared folders'));
    Annotator::scrollTo($page, '[wire\\:name="settings.container-runtime"]');
    $page = Annotator::prepare($page);

    $card = '[wire\\:name="settings.container-runtime"]';

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => "{$card} section > div:first-child"],
        ['n' => 1, 'text' => __('Dockyard machine'), 'within' => $card, 'closest' => '.flex-1', 'badge' => 'bottom-left'],
        ['n' => 2, 'selector' => "{$card} .sm\\:grid-cols-3", 'badge' => 'top-right'],
        ['n' => 3, 'text' => __('Shared folders'), 'within' => $card, 'closest' => '.flex-col', 'badge' => 'top-right'],
        ['n' => 4, 'text' => __('Lifecycle'), 'within' => $card, 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'settings-docker', $locale);
})->with(['es', 'en']);

it('captures the environment checks', function (string $locale) {
    $this->seedDemoData($locale);
    $this->fakeDocker($this->demoContainers(), $this->dockerAnswers);
    app(Docker::class)->forgetCache();

    $page = visit(route('settings'))->resize(1240, 800);
    $page->assertSee(__('Local certificate authority'));
    Annotator::scrollTo($page, '[wire\\:name="settings.environment"]');
    $page = Annotator::prepare($page);

    $card = '[wire\\:name="settings.environment"]';

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => "{$card} section > div:nth-child(2)"],
        ['n' => 2, 'text' => __('Local certificate authority'), 'within' => $card, 'closest' => '.\\@container', 'badge' => 'top-right'],
        ['n' => 3, 'text' => __('dockyard command'), 'within' => $card, 'closest' => '.\\@container', 'badge' => 'top-right'],
        ['n' => 4, 'text' => __('Open the assistant'), 'within' => $card, 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'settings-environment', $locale);
})->with(['es', 'en']);

it('captures the maintenance and the leftover volumes', function (string $locale) {
    $this->seedDemoData($locale);
    $this->fakeDocker($this->demoContainers(), [
        "*'volume' 'ls'*" => Process::result($this->dockerVolumeLsOutput([
            'docs_node_modules' => ['com.docker.compose.project' => 'docs', 'dev.dockyard.generated' => 'true'],
            'dockyard-addon-search-data' => ['com.docker.compose.project' => 'dockyard-addon-search'],
        ])),
    ] + $this->dockerAnswers);
    app(Docker::class)->forgetCache();

    $page = visit(route('settings'))->resize(1240, 800);
    Annotator::scrollTo($page, '#leftover-volumes');
    $page->assertSee('docs_node_modules');
    Annotator::scrollTo($page, '#leftover-volumes');
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => '#leftover-volumes table'],
        ['n' => 2, 'text' => __('Delete…'), 'within' => '#leftover-volumes', 'badge' => 'top-right'],
        ['n' => 3, 'text' => __('Stop all'), 'within' => '[wire\\:name="settings.maintenance"]', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'settings-maintenance', $locale);
})->with(['es', 'en']);
