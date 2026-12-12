<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\LoginItem;

test('outside the packaged app it is not supported and cannot be enabled', function () {
    $item = app(LoginItem::class);

    expect($item->isSupported())->toBeFalse()
        ->and(fn () => $item->enable())->toThrow(DockyardException::class, 'only once it is installed');
});

test('enabling writes a launch agent that opens the app with the variable set', function () {
    $agents = $this->simulatePackagedApp();
    $this->host->shouldReceive('enableLaunchAgent')->once()->with('mx.aydev.dockyard.login');

    app(LoginItem::class)->enable();

    $plist = file_get_contents("{$agents}/mx.aydev.dockyard.login.plist");
    expect($plist)
        ->toContain('<string>mx.aydev.dockyard.login</string>')
        ->toContain("<string>/usr/bin/open</string>\n        <string>--env</string>\n        <string>DOCKYARD_LAUNCHED_AT_LOGIN=1</string>\n        <string>-a</string>\n        <string>/Applications/Dockyard.app</string>")
        ->toContain('<key>RunAtLoad</key>')
        ->and(app(LoginItem::class)->isEnabled())->toBeTrue();
});

test('it says what macOS keeps: off when the user turned it off in system settings', function () {
    $this->simulatePackagedApp();
    app(LoginItem::class)->enable();
    $this->host->shouldReceive('isLaunchAgentDisabled')->with('mx.aydev.dockyard.login')->andReturnTrue();

    expect(app(LoginItem::class)->isEnabled())->toBeFalse();
});

test('disabling removes the agent', function () {
    $agents = $this->simulatePackagedApp();
    app(LoginItem::class)->enable();

    app(LoginItem::class)->disable();

    expect("{$agents}/mx.aydev.dockyard.login.plist")->not->toBeFile()
        ->and(app(LoginItem::class)->isEnabled())->toBeFalse();
});

test('the launch came from logging in only with the variable set to 1', function (string|false $value, bool $expected) {
    putenv($value === false ? LoginItem::VARIABLE : LoginItem::VARIABLE.'='.$value);

    try {
        expect(LoginItem::variableIsSet())->toBe($expected);
    } finally {
        putenv(LoginItem::VARIABLE);
    }
})->with([
    'set by the agent' => ['1', true],
    'something else' => ['0', false],
    'not set' => [false, false],
]);
