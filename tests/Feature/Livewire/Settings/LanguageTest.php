<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Locale;
use App\Livewire\Settings\Language;
use Livewire\Livewire;

test('choosing a language saves it and reloads the window in it', function () {
    Livewire::test(Language::class)
        ->assertSet('locale', 'auto')
        ->set('locale', 'en')
        ->assertDispatched(Language::RELOAD)
        ->assertNoRedirect();

    expect(app(Dockyard::class)->locale())->toBe(Locale::English);
});

test('a language off the list is not saved', function () {
    Livewire::test(Language::class)
        ->set('locale', 'fr')
        ->assertNotDispatched(Language::RELOAD);

    expect(app(Dockyard::class)->locale())->toBe(Locale::Auto);
});
