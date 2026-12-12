<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Support\Paths;
use App\Livewire\Projects\Show\Activity;
use App\View\Toast;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker();
});

test('the tab shows the log of the last operation', function () {
    $this->linked('shop');
    $this->startOperation(OperationKey::project('shop'));
    file_put_contents(app(Paths::class)->log('project.shop'), "Container shop-web-1 Started\n");

    Livewire::test(Activity::class, ['slug' => 'shop'])->assertSeeText('Container shop-web-1 Started');
});

test('a running operation can be cancelled', function () {
    $this->linked('shop');
    $key = OperationKey::project('shop');
    $this->cancellableOperation($key);

    Livewire::test(Activity::class, ['slug' => 'shop'])
        ->assertSee('Cancelar operación')
        ->assertSee('¿Cancelar la operación en curso de shop?')
        ->assertSee('Dejar que termine')
        ->set('confirmingCancel', true)
        ->call('cancelOperation')
        ->assertSet('confirmingCancel', false)
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'info' && $params['text'] === 'Se canceló Iniciando en shop')
        ->assertSee('Cancelada');
});

test('in the app the tab follows the log of a running operation at its pace', function (bool $app, bool $running, string $poll) {
    config(['nativephp-internal.running' => $app]);
    $this->linked('shop');

    if ($running) {
        $this->startOperation(OperationKey::project('shop'));
    }

    Livewire::test(Activity::class, ['slug' => 'shop', 'busy' => $running])
        ->assertViewHas('poll', $poll)
        ->assertSeeHtml("wire:key=\"activity-poll-{$poll}\"");
})->with([
    'app, idle' => [true, false, '30s'],
    'app, running' => [true, true, '1500ms'],
    'browser, idle' => [false, false, '6s'],
    'browser, running' => [false, true, '1500ms'],
]);
