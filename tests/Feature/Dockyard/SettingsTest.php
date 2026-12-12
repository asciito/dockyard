<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Host\Editor;
use App\Dockyard\Host\Terminal;
use App\Dockyard\Locale;
use App\Dockyard\Settings;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->paths = new Paths($this->projectFolder('home'));
    $this->settings = new Settings($this->paths, ['http_port' => 80, 'https_port' => 443, 'thumbnail_interval' => 10, 'teardown_on_quit' => true]);
});

test('settings start from the defaults', function () {
    expect($this->settings->all())->toBe(['http_port' => 80, 'https_port' => 443, 'thumbnail_interval' => 10, 'teardown_on_quit' => true]);
});

test('updated settings are stored and read back', function () {
    $this->settings->update(['http_port' => '8080', 'teardown_on_quit' => 0]);

    expect($this->settings->httpPort())->toBe(8080);
    expect($this->settings->teardownOnQuit())->toBeFalse();
    expect(json_decode(file_get_contents($this->paths->config()), true)['http_port'])->toBe(8080);
});

test('each setting is read with its type', function () {
    $settings = new Settings($this->paths, [
        'http_port' => 80,
        'https_port' => 443,
        'start_router_on_launch' => true,
        'teardown_on_quit' => true,
        'https_by_default' => false,
        'expose_to_network' => false,
        'editor' => 'code',
        'thumbnail_interval' => 10,
    ]);
    file_put_contents($this->paths->config(), json_encode(['https_port' => '8443', 'expose_to_network' => 1, 'thumbnail_interval' => '0']));

    expect($settings->httpPort())->toBe(80)
        ->and($settings->httpsPort())->toBe(8443)
        ->and($settings->startRouterOnLaunch())->toBeTrue()
        ->and($settings->teardownOnQuit())->toBeTrue()
        ->and($settings->httpsByDefault())->toBeFalse()
        ->and($settings->exposeToNetwork())->toBeTrue()
        ->and($settings->editor())->toBe(Editor::VisualStudioCode)
        ->and($settings->thumbnailInterval())->toBe(0);
});

test('unknown settings are ignored', function () {
    file_put_contents($this->paths->config(), json_encode(['editor' => 'vim']));

    $this->settings->update(['shell' => 'zsh']);

    expect($this->settings->all())->not->toHaveKeys(['shell', 'editor']);
});

test('invalid settings are rejected as user errors and nothing is stored', function (array $values, string $message) {
    expect(fn () => $this->settings->update($values))->toThrow(DockyardException::class, $message);

    expect($this->paths->config())->not->toBeFile();
})->with([
    'a port of zero' => [['http_port' => 0], 'The http_port must be between 1 and 65535.'],
    'a port too high' => [['http_port' => 70000], 'The http_port must be between 1 and 65535.'],
    'a negative interval' => [['thumbnail_interval' => -1], 'The thumbnail_interval must be between 0 and 1440 minutes.'],
    'an interval over a day' => [['thumbnail_interval' => 1441], 'The thumbnail_interval must be between 0 and 1440 minutes.'],
]);

test('a number setting that is not a whole number is rejected and nothing is stored', function (string $setting, mixed $value) {
    expect(fn () => $this->settings->update([$setting => $value]))->toThrow(DockyardException::class, "The {$setting} must be a whole number.");

    expect($this->paths->config())->not->toBeFile();
})->with([
    'a word' => ['thumbnail_interval', 'ten'],
    'digits followed by letters' => ['http_port', '80abc'],
    'a decimal' => ['https_port', '8.5'],
    'a float' => ['thumbnail_interval', 8.5],
    'nothing' => ['thumbnail_interval', ''],
    'spaces around the digits' => ['http_port', ' 8080 '],
    'a plus sign' => ['http_port', '+8080'],
    'null' => ['thumbnail_interval', null],
    'a switch value' => ['http_port', true],
]);

test('a whole number given as text is saved as an integer', function () {
    $this->settings->update(['thumbnail_interval' => '0', 'https_port' => '08443']);

    expect($this->settings->all())->toMatchArray(['thumbnail_interval' => 0, 'https_port' => 8443]);
});

test('http and https cannot share a port', function () {
    $settings = new Settings($this->paths, ['http_port' => 80, 'https_port' => 443]);

    expect(fn () => $settings->update(['http_port' => '443']))->toThrow(DockyardException::class, 'The http_port and the https_port must be different.');

    expect($settings->httpPort())->toBe(80);
});

test('only an application from its list is stored', function (string $setting, string $value, Closure $read, object $chosen, string $message) {
    $settings = new Settings($this->paths, [$setting => null]);

    expect($read($settings))->toBeNull();

    $settings->update([$setting => $value]);

    expect($read($settings))->toBe($chosen);
    expect(fn () => $settings->update([$setting => 'rm']))->toThrow(DockyardException::class, $message);
    expect($read($settings))->toBe($chosen);
})->with([
    'the editor' => ['editor', 'zed', fn (Settings $s) => $s->editor(), Editor::Zed, 'The editor must be one of: code, cursor, windsurf, zed, subl, phpstorm.'],
    'the terminal' => ['terminal', 'ghostty', fn (Settings $s) => $s->terminal(), Terminal::Ghostty, 'The terminal must be one of: iterm, ghostty, warp, terminal.'],
    'the database client' => ['database_client', 'postico', fn (Settings $s) => $s->databaseClient(), DatabaseClient::Postico, 'The database_client must be one of: tableplus, sequel-ace, postico.'],
]);

test('a stored editor off the list counts as not chosen', function () {
    file_put_contents($this->paths->config(), json_encode(['editor' => '/tmp/x.command']));
    $settings = new Settings($this->paths, ['editor' => null]);

    expect($settings->editor())->toBeNull();
});

test('only a language of the interface is stored', function () {
    $settings = new Settings($this->paths, ['locale' => 'auto']);

    $settings->update(['locale' => 'en']);

    expect($settings->locale())->toBe(Locale::English);
    expect(fn () => $settings->update(['locale' => 'fr']))
        ->toThrow(DockyardException::class, 'The locale must be one of: auto, es, en.');
    expect($settings->locale())->toBe(Locale::English);
});

test('a stored language off the list follows the system', function () {
    file_put_contents($this->paths->config(), json_encode(['locale' => 'fr']));
    $settings = new Settings($this->paths, ['locale' => 'auto']);

    expect($settings->locale())->toBe(Locale::Auto);
});

test('a save waits for another writer instead of undoing what it wrote', function () {
    $this->settings->update(['http_port' => 8080]);

    // Another process (an operation) is in the middle of its own save: it
    // has read the settings and holds the lock until it writes them back.
    $read = JsonFile::read($this->paths->config());
    $other = FileLock::acquire($this->paths->settingsLock());
    $finishOtherSave = function () use (&$other, $read): void {
        if ($other !== null) {
            JsonFile::write($this->paths->config(), [...$read, 'thumbnail_interval' => 30]);
            $other->release();
            $other = null;
        }
    };
    Sleep::fake();
    Sleep::whenFakingSleep($finishOtherSave);

    $this->settings->update(['teardown_on_quit' => false]);
    $finishOtherSave();

    expect(JsonFile::read($this->paths->config()))->toMatchArray(['http_port' => 8080, 'thumbnail_interval' => 30, 'teardown_on_quit' => false]);
});

test('a save still happens when the lock is never let go', function () {
    $other = FileLock::acquire($this->paths->settingsLock());
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);

    $log = Log::spy();

    $this->settings->update(['http_port' => 8080]);

    expect(JsonFile::read($this->paths->config()))->toMatchArray(['http_port' => 8080]);
    $log->shouldHaveReceived('warning')->once()->with('Saving the settings without their lock: another save has held it for too long.', ['lock' => $this->paths->settingsLock()]);
    $other->release();
});

test('a save that waited for the lock still keeps http and https apart', function () {
    $this->settings->update(['thumbnail_interval' => 15]);

    // Another process checked its new https_port against the http_port it
    // read and holds the lock until it saves it.
    $read = JsonFile::read($this->paths->config());
    $other = FileLock::acquire($this->paths->settingsLock());
    $finishOtherSave = function () use (&$other, $read): void {
        if ($other !== null) {
            JsonFile::write($this->paths->config(), [...$read, 'https_port' => 8080]);
            $other->release();
            $other = null;
        }
    };
    Sleep::fake();
    Sleep::whenFakingSleep($finishOtherSave);

    expect(fn () => $this->settings->update(['http_port' => 8080]))
        ->toThrow(DockyardException::class, 'The http_port and the https_port must be different.');

    expect(JsonFile::read($this->paths->config()))->toMatchArray(['http_port' => 80, 'https_port' => 8080]);
});

test('a long-lived instance sees what another process saved', function () {
    expect($this->settings->httpPort())->toBe(80);

    (new Settings($this->paths, ['http_port' => 80, 'https_port' => 443]))->update(['http_port' => 8080]);

    expect($this->settings->httpPort())->toBe(8080);
});
