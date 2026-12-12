<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Support\Paths;
use App\Livewire\Projects\Show\Caddy;
use App\View\PathMask;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker();
});

test('the tab shows the generated caddy site', function () {
    $this->linked('shop');

    Livewire::test(Caddy::class, ['slug' => 'shop'])->assertSeeText('reverse_proxy shop:80');
});

test('the custom caddy directives open in the editor', function () {
    $this->linked('shop');
    $editor = app(Dockyard::class)->editor()->value;
    $this->fakeDocker(results: ["'{$editor}' *" => Process::result()]);

    Livewire::test(Caddy::class, ['slug' => 'shop'])
        ->call('editSite')
        ->assertSee('Sin directivas');

    Process::assertRan(fn (PendingProcess $p) => $p->command === [$editor, app(Paths::class)->customSite('shop')]);
});

test('pending caddy directives are applied in the background', function () {
    $this->linked('shop');
    $editor = app(Dockyard::class)->editor()->value;
    $this->fakeDocker(results: ["'{$editor}' *" => Process::result(), ...$this->operationLaunches()]);
    $component = Livewire::test(Caddy::class, ['slug' => 'shop'])->call('editSite');
    file_put_contents(app(Paths::class)->customSite('shop'), "encode gzip\n");

    $component->call('refreshState')
        ->assertSee('Cambios sin aplicar')
        ->call('applySite');

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:apply', '--', 'shop']);
});

test('the tab names the folders of this installation', function () {
    $this->linked('shop');
    $paths = app(Paths::class);
    PathMask::useHome(dirname($paths->home()));
    $dockyardHome = '~/'.basename($paths->home());

    Livewire::test(Caddy::class, ['slug' => 'shop'])
        ->assertSee("{$dockyardHome}/router/sites")
        ->assertSee("{$dockyardHome}/custom/shop.caddy")
        ->assertDontSee('~/.dockyard');
})->after(fn () => PathMask::useHome(null));
