<?php

use App\Desktop\Quit;
use App\Dockyard\Settings;
use App\Dockyard\Support\Paths;
use Native\Desktop\Facades\App;
use Native\Desktop\Facades\MenuBar;

beforeEach(function () {
    $this->fakeDocker();
});

test('quits at once when nothing is running', function () {
    App::shouldReceive('quit')->once();

    app(Quit::class)->request();

    expect(app(Quit::class)->pending())->toBeFalse();
});

test('quits at once when teardown on quit is off', function () {
    runShop();
    app(Settings::class)->update(['teardown_on_quit' => false]);
    App::shouldReceive('quit')->once();

    app(Quit::class)->request();

    expect(app(Quit::class)->pending())->toBeFalse();
});

test('asks the supervisor to stop everything before quitting', function () {
    runShop();
    App::shouldReceive('quit')->never();
    MenuBar::shouldReceive('label')->once()->with('Saliendo…');

    app(Quit::class)->request();

    expect(app(Quit::class)->pending())->toBeTrue();
});

test('a quit requested long ago no longer counts, and asking again asks the supervisor again', function () {
    runShop();
    MenuBar::shouldReceive('label')->twice()->with('Saliendo…');
    app(Quit::class)->request();

    $this->travel(Quit::EXPIRES_AFTER_SECONDS + 1)->seconds();
    expect(app(Quit::class)->pending())->toBeFalse();

    app(Quit::class)->request();
    expect(app(Quit::class)->pending())->toBeTrue();
});

test('a quit request without its time does not count', function () {
    app(Paths::class)->ensure();
    file_put_contents(app(Paths::class)->quitRequest(), '{}');

    expect(app(Quit::class)->pending())->toBeFalse();
});

function runShop(): void
{
    test()->linked('shop');
    test()->fakeDocker(containers: ['shop' => ['web' => 'running']]);
}
