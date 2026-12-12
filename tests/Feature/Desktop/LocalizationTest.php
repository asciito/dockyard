<?php

use App\Desktop\Localization;
use App\Dockyard\Settings;
use Native\Desktop\Facades\App;

beforeEach(function () {
    config(['app.locale' => 'es']);
});

test('the chosen language wins over the system one', function () {
    App::shouldReceive('getSystemLocale')->andReturn('es-MX');
    app(Localization::class)->rememberSystemLocale();
    app(Settings::class)->update(['locale' => 'en']);

    app(Localization::class)->apply();

    expect(app()->getLocale())->toBe('en');
});

test('with auto the interface follows the language the system names', function (string $systemLocale, string $expected) {
    App::shouldReceive('getSystemLocale')->andReturn($systemLocale);
    app(Localization::class)->rememberSystemLocale();

    expect(app(Localization::class)->current())->toBe($expected);
})->with([
    'English with a region' => ['en-US', 'en'],
    'Spanish with a region' => ['es-MX', 'es'],
    'a language the interface is not written in' => ['fr-FR', 'es'],
]);

test('without an answer from the app the environment names the language', function () {
    App::shouldReceive('getSystemLocale')->andThrow(new RuntimeException('The app is not running.'));
    $this->host->shouldReceive('locale')->andReturn('en_GB.UTF-8');

    app(Localization::class)->rememberSystemLocale();

    expect(app(Localization::class)->current())->toBe('en');
});

test('with no language named anywhere the interface is in the default language', function () {
    expect(app(Localization::class)->current())->toBe('es');
});
