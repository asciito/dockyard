<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Tests\Support\SplitConsoleOutput;

beforeEach(function () {
    $this->fakeDocker();
});

test('set changes a setting as the preferences of the app do', function () {
    $this->artisan('dockyard:config', ['action' => 'set', 'key' => 'editor', 'value' => 'zed'])
        ->expectsOutputToContain('editor is now zed.')
        ->assertSuccessful();

    expect(app(Dockyard::class)->settings()['editor'])->toBe('zed');
});

test('a switch takes true or false', function (string $value, bool $saved) {
    $this->artisan('dockyard:config', ['action' => 'set', 'key' => 'teardown_on_quit', 'value' => $value])->assertSuccessful();

    expect(app(Dockyard::class)->settings()['teardown_on_quit'])->toBe($saved);
})->with([
    'false' => ['false', false],
    'off' => ['off', false],
    'yes' => ['yes', true],
]);

test('a value the setting does not take saves nothing', function (string $key, string $value, string $error) {
    $before = app(Dockyard::class)->settings();

    $this->artisan('dockyard:config', ['action' => 'set', 'key' => $key, 'value' => $value])
        ->expectsOutputToContain($error)
        ->assertFailed();

    expect(app(Dockyard::class)->settings())->toBe($before);
})->with([
    'a switch that is not one' => ['https_by_default', 'maybe', 'The https_by_default must be true or false.'],
    'a port out of range' => ['http_port', '70000', 'The http_port must be between 1 and 65535.'],
    'an interval that is a word' => ['thumbnail_interval', 'ten', 'The thumbnail_interval must be a whole number.'],
    'a port with letters after it' => ['http_port', '80abc', 'The http_port must be a whole number.'],
]);

test('the settings only the app changes are not here', function (string $key) {
    $this->artisan('dockyard:config', ['action' => 'set', 'key' => $key, 'value' => 'managed'])
        ->expectsOutputToContain('Unknown setting.')
        ->assertFailed();
})->with(['runtime', 'machine', 'onboarding_completed_at']);

test('get prints the value alone and list prints every setting', function () {
    app(Dockyard::class)->updateSettings(['thumbnail_interval' => 5]);

    $this->artisan('dockyard:config', ['action' => 'get', 'key' => 'thumbnail_interval'])
        ->expectsOutput('5')
        ->assertSuccessful();

    $this->artisan('dockyard:config', ['--json' => true])
        ->expectsOutputToContain('"thumbnail_interval": 5')
        ->doesntExpectOutputToContain('runtime')
        ->assertSuccessful();
});

test('config ls lists the settings', function () {
    $this->artisan('dockyard:config', ['action' => 'ls', '--json' => true])
        ->expectsOutputToContain('"thumbnail_interval"')
        ->assertSuccessful();
});

test('a new port rewrites the sites of a stopped router without starting it', function () {
    $this->fakeDocker();

    $this->artisan('dockyard:config', ['action' => 'set', 'key' => 'http_port', 'value' => '8080'])
        ->expectsOutputToContain('Router configuration synced.')
        ->assertSuccessful();

    expect(app(Dockyard::class)->settings()['http_port'])->toBe(8080);
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('up', (array) $p->command, true));
});

test('set fails when the router does not start with the new port', function () {
    $this->fakeDocker(
        containers: ['dockyard' => ['caddy' => 'running']],
        results: ["*'-p' 'dockyard'*'up'*" => Process::result(errorOutput: 'Bind for 0.0.0.0:8080 failed: port is already allocated', exitCode: 1)],
    );

    $this->artisan('dockyard:config', ['action' => 'set', 'key' => 'http_port', 'value' => '8080'])
        ->expectsOutputToContain('http_port is now 8080.')
        ->assertFailed();
});

test('a router setting is not changed while the app works on the router', function () {
    $this->startOperation(OperationKey::router());

    $this->artisan('dockyard:config', ['action' => 'set', 'key' => 'http_port', 'value' => '8080'])
        ->expectsOutputToContain('Dockyard is already working on the router. Try again when it finishes.')
        ->assertFailed();

    expect(app(Dockyard::class)->settings()['http_port'])->not->toBe(8080);
});

test('a value the router setting does not take is refused even while the app works on the router', function (string $key, string $value, string $error) {
    $this->startOperation(OperationKey::router());
    $before = app(Dockyard::class)->settings();

    $this->artisan('dockyard:config', ['action' => 'set', 'key' => $key, 'value' => $value])
        ->expectsOutputToContain($error)
        ->doesntExpectOutputToContain('Dockyard is already working on the router.')
        ->assertFailed();

    expect(app(Dockyard::class)->settings())->toBe($before);
})->with([
    'a port out of range' => ['http_port', '70000', 'The http_port must be between 1 and 65535.'],
    'a switch that is not one' => ['expose_to_network', 'maybe', 'The expose_to_network must be true or false.'],
    'the port of the other protocol' => ['http_port', '443', 'The http_port and the https_port must be different.'],
]);

test('a setting the router does not publish leaves it alone', function () {
    $this->artisan('dockyard:config', ['action' => 'set', 'key' => 'editor', 'value' => 'cursor'])
        ->doesntExpectOutputToContain('Router configuration synced.')
        ->assertSuccessful();
});

test('get with --json prints the value as json, tags and slashes as they are', function () {
    app(Dockyard::class)->updateSettings(['editor' => 'zed']);
    file_put_contents($this->home.'/config.json', json_encode(['editor' => '<info>/usr/bin/zed</info>']));
    $output = new SplitConsoleOutput;

    $exitCode = Artisan::call('dockyard:config', ['action' => 'get', 'key' => 'editor', '--json' => true], $output);

    expect($exitCode)->toBe(0)
        ->and($output->fetch())->toBe('"<info>/usr/bin/zed</info>"'.PHP_EOL);
});
