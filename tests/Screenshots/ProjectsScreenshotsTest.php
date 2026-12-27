<?php

/*
 * Screenshots of the project screens for docs/manual/proyectos.md and its
 * English pair. Each capture is taken in Spanish (docs/imagenes) and English
 * (docs/en/images) on the demo installation of DemoData; the legend of
 * every numbered mark is written in the docs. Run with
 * `composer docs:screenshots`.
 */

use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Sharing\ShareProvider;
use App\Dockyard\Support\Paths;
use App\Models\Project;
use Illuminate\Support\Facades\File;
use Tests\Support\Screenshots\Annotator;

beforeEach(function () {
    // The Dockyard home where the installed app keeps it, under the demo home:
    // the paths the screens show mask as ~/.dockyard.
    $home = $this->demoHome();
    $this->setHostEnvironment(['HOME' => $home]);
    config(['dockyard.home' => "{$home}/.dockyard"]);
    $this->app->forgetInstance(Paths::class);
    $this->app->forgetInstance(DockyardDatabase::class);
    app(DockyardDatabase::class)->ensureMigrated();
});

it('captures the project list', function (string $locale) {
    $this->seedDemoData($locale);

    $page = visit(route('projects.index'))->resize(1240, 800);
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => 'nav'],
        ['n' => 2, 'text' => __('Add project'), 'within' => '#dock-main', 'badge' => 'top-right'],
        ['n' => 3, 'text' => 'shop.localhost', 'within' => '#dock-main'],
        ['n' => 4, 'selector' => '[wire\\:key="project-shop"] .mt-auto', 'badge' => 'top-right'],
        ['n' => 5, 'text' => 'Router', 'closest' => '.rounded-lg', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'projects-list', $locale);
})->with(['es', 'en']);

it('captures the dialog that adds a project', function (string $locale) {
    $this->seedDemoData($locale);

    $folder = $this->demoFolder('api', [
        'compose.yaml' => $this->routableCompose(),
        'composer.json' => '{"require":{"laravel/framework":"^12.0"}}',
        'artisan' => '',
    ]);

    $page = visit(route('projects.index'))->resize(1240, 800);
    $page->script("Livewire.getByName('projects.create')[0].call('open')");
    $page->script("Livewire.getByName('projects.create')[0].set('path', ".json_encode($folder).')');
    $page->assertSee('api.localhost');
    $page = Annotator::prepare($page);

    // The input shows the throwaway home; show the path as the placeholder writes it.
    $page->script("(() => { const input = document.querySelector('dialog[open] form input'); input.value = input.placeholder.replace(/[^/]+$/, 'api'); })()");

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => 'dialog[open] form > div:first-child'],
        ['n' => 2, 'selector' => 'dialog[open] section .flex-1'],
        ['n' => 3, 'text' => '→ web:80', 'within' => 'dialog[open]', 'badge' => 'bottom-left'],
        ['n' => 4, 'text' => 'api.localhost', 'within' => 'dialog[open]', 'badge' => 'top-left'],
        ['n' => 5, 'selector' => 'dialog[open] button[type="submit"]', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'projects-add', $locale);
})->with(['es', 'en']);

/*
 * Scroll the page so the element $selector sits $gap pixels below the
 * sticky header ($edge top) or above the bottom of the window ($edge bottom).
 */
$align = function (mixed $page, string $selector, string $edge = 'top', int $gap = 24): void {
    $page->script('(() => {
        const element = document.querySelector('.json_encode($selector).');
        const header = document.querySelector("[data-dock-page-header]");
        let scroller = element.parentElement;
        while (scroller && ! (scroller.scrollHeight > scroller.clientHeight && /(auto|scroll)/.test(getComputedStyle(scroller).overflowY))) {
            scroller = scroller.parentElement;
        }
        scroller ??= document.scrollingElement;
        const rect = element.getBoundingClientRect();
        scroller.scrollTop += '.json_encode($edge).' === "top"
            ? rect.top - header.getBoundingClientRect().bottom - '.$gap.'
            : rect.bottom - innerHeight + '.$gap.';
    })()');
};

it('captures the overview of a project', function (string $locale) use ($align) {
    $this->seedDemoData($locale);

    $page = visit(route('projects.show', 'shop'))->resize(1240, 800);
    $page = Annotator::prepare($page);
    $align($page, '[role="tabpanel"]:not([hidden]) .lg\\:grid-cols-3 > div:last-child > section:nth-of-type(2)');
    $page = settled($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => '[role="tablist"]'],
        ['n' => 2, 'selector' => '[data-dock-page-header] button[wire\\:click^="openSite"]:not([data-dock-button])'],
        ['n' => 3, 'selector' => '[data-dock-page-header] [role="group"]'],
        ['n' => 4, 'text' => 'HTTPS', 'within' => '[role="tabpanel"]:not([hidden])', 'closest' => 'section'],
        ['n' => 5, 'text' => __('Start when Dockyard opens'), 'within' => '[role="tabpanel"]:not([hidden])', 'closest' => 'section'],
    ]);

    Annotator::save($page, 'project-overview', $locale);
})->with(['es', 'en']);

it('captures the folder tools of a project', function (string $locale) use ($align) {
    $this->seedDemoData($locale);
    Project::query()->where('slug', 'shop')->update(['created_at' => now()->subWeeks(2)]);

    $page = visit(route('projects.show', 'shop'))->resize(1240, 800);
    $page = Annotator::prepare($page);
    $align($page, '[role="tabpanel"]:not([hidden]) .lg\\:grid-cols-3 > div:last-child > section:nth-of-type(4)');
    $page = settled($page);

    Annotator::annotate($page, [
        ['n' => 1, 'text' => __('Detected by'), 'within' => '[role="tabpanel"]:not([hidden])', 'closest' => 'dl'],
        ['n' => 2, 'text' => __('Editor'), 'within' => '[role="tabpanel"]:not([hidden])', 'closest' => '.flex-wrap'],
    ]);

    Annotator::save($page, 'project-overview-folder', $locale);
})->with(['es', 'en']);

it('captures the dialog that shares a project', function (string $locale) {
    $this->seedDemoData($locale);
    $this->installTunnel(ShareProvider::Cloudflare);
    $this->installTunnel(ShareProvider::Ngrok);

    $page = visit(route('projects.show', 'shop'))->resize(1240, 800);
    $page->click(__('Share…'));
    $page = settled(Annotator::prepare($page));

    Annotator::annotate($page, [
        ['n' => 1, 'text' => __('Services to share'), 'within' => 'dialog[open]', 'closest' => 'fieldset'],
        ['n' => 2, 'text' => 'Cloudflare Tunnel', 'within' => 'dialog[open]', 'closest' => 'fieldset'],
        ['n' => 3, 'text' => __('Open in the editor'), 'within' => 'dialog[open]', 'closest' => 'button'],
    ]);

    Annotator::save($page, 'project-share', $locale);
})->with(['es', 'en']);

it('captures the services of a project', function (string $locale) {
    $this->seedDemoData($locale);

    $shop = Project::query()->where('slug', 'shop')->firstOrFail();
    File::put("{$shop->path}/compose.yaml", <<<'YAML'
        services:
          web:
            image: nginx
            expose: ["80"]
            networks:
              default: {}
              dockyard:
                aliases: [shop]
          vite:
            image: node:22
            expose: ["5173"]
            labels:
              dockyard.host: vite
              dockyard.port: "5173"
              dockyard.vite: "true"
          db:
            image: postgres
        networks:
          dockyard:
            external: true
        YAML);
    app(Dockyard::class)->link($shop->path, https: true);
    $this->fakeDocker($this->demoContainers());
    app(Docker::class)->forgetCache();

    $page = visit(route('projects.show', ['slug' => 'shop', 'tab' => 'services']))->resize(1240, 800);
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => '[wire\\:key="service-web"]'],
        ['n' => 2, 'text' => 'vite.shop.localhost', 'within' => '[wire\\:key="service-vite"]'],
        ['n' => 3, 'text' => '5173', 'within' => '[wire\\:key="service-vite"]', 'badge' => 'top-right'],
        ['n' => 4, 'text' => 'Vite', 'within' => '[wire\\:key="service-vite"]', 'badge' => 'bottom-left'],
    ]);

    Annotator::save($page, 'project-services', $locale);
})->with(['es', 'en']);

it('captures the compose tab of a project', function (string $locale) use ($align) {
    $this->seedDemoData($locale);
    File::ensureDirectoryExists(app(Paths::class)->custom());
    File::put(app(Paths::class)->customOverride('shop'), <<<'YAML'
        services:
          web:
            environment:
              APP_DEBUG: "true"
        YAML);

    $page = visit(route('projects.show', ['slug' => 'shop', 'tab' => 'compose']))->resize(1240, 800);
    $page = Annotator::prepare($page);
    $align($page, '[role="tabpanel"]:not([hidden]) section', gap: 4);
    $page = settled($page);

    Annotator::annotate($page, [
        ['n' => 1, 'text' => '~/Code/shop/compose.yaml', 'within' => '[role="tabpanel"]:not([hidden])', 'badge' => 'top-right'],
        ['n' => 2, 'text' => __('Custom override'), 'within' => '[role="tabpanel"]:not([hidden]) section:nth-of-type(3)', 'closest' => 'header, section > div'],
        ['n' => 3, 'selector' => '[role="tabpanel"]:not([hidden]) section:first-of-type > div:nth-child(2)', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'project-compose', $locale);
})->with(['es', 'en']);

it('captures the activity of a project', function (string $locale) {
    $this->seedDemoData($locale);
    $this->startOperation(OperationKey::project('shop'), OperationLabel::Starting);
    File::ensureDirectoryExists(app(Paths::class)->logs());
    File::put(app(Paths::class)->log(OperationKey::project('shop')->fileName()), implode("\n", [
        '[10:30:00] Starting',
        ' db Pulling',
        ' db Pulled',
        ' Network shop_default  Creating',
        ' Network shop_default  Created',
        ' Container shop-db-1  Creating',
        ' Container shop-web-1  Creating',
        ' Container shop-db-1  Created',
        ' Container shop-web-1  Created',
        ' Container shop-db-1  Starting',
        ' Container shop-db-1  Started',
        ' Container shop-web-1  Starting',
    ])."\n");
    $this->travel(12)->seconds();

    $page = visit(route('projects.show', ['slug' => 'shop', 'tab' => 'activity']))->resize(1240, 800);
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'text' => __('Activity'), 'within' => '[role="tabpanel"]:not([hidden])', 'closest' => 'header, section > div'],
        ['n' => 2, 'selector' => '[role="tabpanel"]:not([hidden]) [data-dock-live-log]'],
        ['n' => 3, 'text' => __('Cancel operation'), 'within' => '[role="tabpanel"]:not([hidden])', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'project-activity', $locale);
})->with(['es', 'en']);

it('captures the Caddy tab of a project', function (string $locale) use ($align) {
    $this->seedDemoData($locale);
    File::ensureDirectoryExists(app(Paths::class)->custom());
    File::put(app(Paths::class)->customSite('shop'), "encode zstd gzip\n");

    $page = visit(route('projects.show', ['slug' => 'shop', 'tab' => 'routing']))->resize(1240, 800);
    $page = Annotator::prepare($page);
    $align($page, '[role="tabpanel"]:not([hidden]) section:nth-of-type(2)', 'bottom', gap: 8);
    $page = settled($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => '[role="tabpanel"]:not([hidden]) section:first-of-type code .line', 'nth' => 8],
        ['n' => 2, 'selector' => '[role="tabpanel"]:not([hidden]) section:nth-of-type(2) code'],
        ['n' => 3, 'text' => __('Apply'), 'within' => '[role="tabpanel"]:not([hidden])', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'project-routing', $locale);
})->with(['es', 'en']);
