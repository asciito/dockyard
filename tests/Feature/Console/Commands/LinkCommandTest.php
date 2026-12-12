<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Settings;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;

beforeEach(function () {
    $this->fakeDocker();
});

test('link generates a compose for a folder without one, without asking', function () {
    $path = $this->projectFolder('blog', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);

    $this->artisan('dockyard:link', ['path' => $path])
        ->expectsOutputToContain('No compose file found: generated one')
        ->assertSuccessful();

    expect(app(Dockyard::class)->isGenerated(app(Dockyard::class)->project('blog')))->toBeTrue()
        ->and($path.'/docker-compose.yml')->not->toBeFile();
});

test('link refuses a folder without compose that dockyard has no draft for', function () {
    $path = $this->projectFolder('docs', ['index.html' => '<h1>Docs</h1>']);

    $this->artisan('dockyard:link', ['path' => $path, '--no-interaction' => true])
        ->expectsOutputToContain('Dockyard only generates one for Laravel, WordPress and Vite projects')
        ->assertFailed();

    expect(app(Dockyard::class)->project('docs'))->toBeNull();
});

test('link registers a folder with its own compose file without asking when there is no terminal', function (string $slug, array $files) {
    $path = $this->projectFolder($slug, ['compose.yaml' => $this->routableCompose(), ...$files]);

    $this->artisan('dockyard:link', ['path' => $path, '--no-interaction' => true])->assertSuccessful();

    expect(app(Dockyard::class)->composeFile(app(Dockyard::class)->project($slug)))->toBe($path.'/compose.yaml');
})->with([
    'a folder dockyard has no draft for' => ['api', ['requirements.txt' => "django\n"]],
    'a folder with only its compose file' => ['shop', []],
]);

test('link prints the address the site answers on, with the router port and without a certificate yet', function () {
    app(Dockyard::class)->updateSettings(['http_port' => 8080]);
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:link', ['path' => $path, '--https' => true, '--no-interaction' => true])
        ->expectsOutputToContain('Registered shop → http://shop.localhost:8080')
        ->assertSuccessful();
});

test('link asks before using the compose file of the folder', function (string $answer, bool $registered) {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:link', ['path' => $path])
        ->expectsOutputToContain('This folder already has a compose file')
        ->expectsConfirmation('Register this project with its own compose file?', $answer)
        ->assertSuccessful();

    $project = app(Dockyard::class)->project('shop');
    expect($project !== null)->toBe($registered);
    $registered && expect(app(Dockyard::class)->composeFile($project))->toBe($path.'/compose.yaml');
})->with(['confirmed' => ['yes', true], 'declined' => ['no', false]]);

test('link registers a folder with its own compose file without asking when its input is piped', function () {
    $this->host->shouldReceive('stdinIsTerminal')->andReturn(false);
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:link', ['path' => $path])
        ->doesntExpectOutputToContain('This folder already has a compose file')
        ->assertSuccessful();

    expect(app(Dockyard::class)->composeFile(app(Dockyard::class)->project('shop')))->toBe($path.'/compose.yaml');
});

test('link --all registers every subfolder without asking when its input is piped', function () {
    $this->host->shouldReceive('stdinIsTerminal')->andReturn(false);
    $code = dirname($this->projectFolder('Code/shop', ['compose.yaml' => $this->routableCompose()]));
    $this->projectFolder('Code/blog', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:link', ['path' => $code, '--all' => true])
        ->expectsOutputToContain('Registered blog')
        ->expectsOutputToContain('Registered shop')
        ->assertSuccessful();
});

test('link does not ask again for a folder that is already registered', function () {
    $path = $this->linked('shop')->path;

    $this->artisan('dockyard:link', ['path' => $path])
        ->doesntExpectOutputToContain('This folder already has a compose file')
        ->assertSuccessful();
});

test('link keeps the generated compose of a registered folder', function () {
    $path = $this->projectFolder('docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);
    $this->artisan('dockyard:link', ['path' => $path])->assertSuccessful();
    $compose = app(Dockyard::class)->composeFile(app(Dockyard::class)->project('docs'));
    file_put_contents($compose, file_get_contents($compose)."# edited\n");

    $this->artisan('dockyard:link', ['path' => $path])
        ->doesntExpectOutputToContain('No compose file found')
        ->assertSuccessful();

    expect(file_get_contents($compose))->toContain('# edited');
});

test('link refuses a reserved name before saying a compose was generated', function () {
    $path = $this->projectFolder('blog', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);

    $this->artisan('dockyard:link', ['path' => $path, '--name' => 'dockyard-blog'])
        ->expectsOutputToContain('is reserved by Dockyard')
        ->doesntExpectOutputToContain('No compose file found')
        ->assertFailed();

    expect(app(Dockyard::class)->projects())->toBeEmpty();
});

test('link refuses a reserved name before asking about the compose file of the folder', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:link', ['path' => $path, '--name' => 'dockyard'])
        ->expectsOutputToContain('is reserved by Dockyard')
        ->doesntExpectOutputToContain('This folder already has a compose file')
        ->assertFailed();
});

test('link refuses a port that is not a number', function (string $port) {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:link', ['path' => $path, '--port' => $port])
        ->expectsOutputToContain('The port must be between 1 and 65535.')
        ->assertFailed();

    expect(app(Dockyard::class)->project('shop'))->toBeNull();
})->with(['letters' => 'http', 'digits and letters' => '80abc', 'zero' => '0']);

test('link refuses --https together with --no-https', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:link', ['path' => $path, '--https' => true, '--no-https' => true])
        ->expectsOutputToContain('Choose --https or --no-https, not both.')
        ->assertFailed();

    expect(app(Dockyard::class)->project('shop'))->toBeNull();
});

test('link from the terminal does not register a project the app is working on', function () {
    $path = $this->projectFolder('blog', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);
    $this->startOperation(OperationKey::project('blog'), OperationLabel::Adding);

    $this->artisan('dockyard:link', ['path' => $path])
        ->expectsOutputToContain('Dockyard is already working on blog. Try again when it finishes.')
        ->assertFailed();

    expect(app(Dockyard::class)->project('blog'))->toBeNull();
});

test('link run by the app goes ahead under the lock of its operation', function () {
    $path = $this->projectFolder('blog', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);

    $this->artisan('dockyard:link', ['path' => $path, '--operation' => 'project:blog'])->assertSuccessful();

    expect(app(Dockyard::class)->project('blog'))->not->toBeNull();
});

test('link run by the app over a project with the same name keeps the result of its operation', function () {
    app(Dockyard::class)->link($this->projectFolder('old/blog', ['compose.yaml' => $this->routableCompose()]));
    $path = $this->projectFolder('blog', ['compose.yaml' => $this->routableCompose()]);
    app(Settings::class)->useMachine(new Resources(4, 4, 100), ['/Users/jane']);
    $this->fakeDocker(results: $this->operationLaunches("4242\n"));
    app(Operations::class)->dispatch(OperationKey::project('blog'), OperationLabel::Adding, ['dockyard:link', '--', $path]);

    $this->artisan('dockyard:link', ['path' => $path, '--force' => true, '--no-interaction' => true, '--operation' => 'project:blog'])->assertSuccessful();

    $state = app(Operations::class)->state(OperationKey::project('blog'));

    expect($state->successful)->toBeTrue()
        ->and($state->warnings)->not->toBeEmpty()
        ->and(app(Dockyard::class)->project('blog')->path)->toBe($path);
});

test('link from the terminal over a project with the same name does not inherit the result of its operation', function () {
    app(Dockyard::class)->link($this->projectFolder('old/blog', ['compose.yaml' => $this->routableCompose()]));
    $path = $this->projectFolder('blog', ['compose.yaml' => $this->routableCompose()]);
    $this->fakeDocker(results: $this->operationLaunches("4242\n"));
    app(Operations::class)->dispatch(OperationKey::project('blog'), OperationLabel::Starting, ['dockyard:start', 'blog']);
    app(Operations::class)->finish(OperationKey::project('blog'), false, warnings: [Message::raw('Port 5432 is busy')]);

    $this->artisan('dockyard:link', ['path' => $path, '--force' => true, '--no-interaction' => true])->assertSuccessful();

    expect(app(Operations::class)->state(OperationKey::project('blog'))->label)->toBeNull()
        ->and(app(Dockyard::class)->project('blog')->path)->toBe($path);
});

test('link --all registers every subfolder with a compose file without a terminal', function () {
    $code = dirname($this->projectFolder('Code/shop', ['compose.yaml' => $this->routableCompose()]));
    $this->projectFolder('Code/blog', ['compose.yaml' => $this->routableCompose()]);
    $this->projectFolder('Code/notes', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);

    $this->artisan('dockyard:link', ['path' => $code, '--all' => true, '--no-interaction' => true])
        ->expectsOutputToContain('Registered blog')
        ->expectsOutputToContain('Registered shop')
        ->assertSuccessful();

    expect(app(Dockyard::class)->project('notes'))->toBeNull();
});

test('link --all lets the user choose in a terminal', function () {
    $code = dirname($this->projectFolder('Code/shop', ['compose.yaml' => $this->routableCompose()]));
    $this->projectFolder('Code/blog', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:link', ['path' => $code, '--all' => true])
        ->expectsChoice('Which projects should Dockyard register?', ["{$code}/shop"], [
            "{$code}/blog" => 'blog → blog.localhost',
            "{$code}/shop" => 'shop → shop.localhost',
        ])
        ->assertSuccessful();

    expect(app(Dockyard::class)->project('shop'))->not->toBeNull()
        ->and(app(Dockyard::class)->project('blog'))->toBeNull();
});

test('link --all refuses the options of a single project', function () {
    $this->artisan('dockyard:link', ['path' => $this->projectFolder('Code'), '--all' => true, '--name' => 'shop'])
        ->expectsOutputToContain('leave out --name')
        ->assertFailed();
});

test('link --all refuses --https together with --no-https once, before registering anything', function () {
    $code = dirname($this->projectFolder('Code/shop', ['compose.yaml' => $this->routableCompose()]));
    $this->projectFolder('Code/blog', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:link', ['path' => $code, '--all' => true, '--https' => true, '--no-https' => true, '--no-interaction' => true])
        ->expectsOutputToContain('Choose --https or --no-https, not both.')
        ->doesntExpectOutputToContain('Could not register')
        ->assertFailed();

    expect(app(Dockyard::class)->project('shop'))->toBeNull()
        ->and(app(Dockyard::class)->project('blog'))->toBeNull();
});

test('link --all refuses a zero port like any other option of a single project', function () {
    $code = dirname($this->projectFolder('Code/shop', ['compose.yaml' => $this->routableCompose()]));

    $this->artisan('dockyard:link', ['path' => $code, '--all' => true, '--port' => '0', '--no-interaction' => true])
        ->expectsOutputToContain('leave out --port')
        ->assertFailed();

    expect(app(Dockyard::class)->project('shop'))->toBeNull();
});

test('link --all names the folder that does not exist, as link does', function () {
    $missing = $this->projectFolder('Code').'/nope';

    $this->artisan('dockyard:link', ['path' => $missing, '--all' => true])
        ->expectsOutputToContain("The folder [{$missing}] does not exist.")
        ->assertFailed();
});

test('link --all counts the projects it registered', function () {
    $code = dirname($this->projectFolder('Code/shop', ['compose.yaml' => $this->routableCompose()]));

    $this->artisan('dockyard:link', ['path' => $code, '--all' => true, '--no-interaction' => true, '--operation' => 'project:shop'])->assertSuccessful();

    expect(app(Operations::class)->state(OperationKey::project('shop'))->message?->english())->toBe('1 project registered');
});

test('link says where it keeps the compose it generated', function () {
    $path = $this->projectFolder('blog', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);

    $this->artisan('dockyard:link', ['path' => $path])
        ->expectsOutputToContain('in '.app(Paths::class)->composes())
        ->assertSuccessful();
});

test('registering a folder docker cannot see warns, and registers it anyway', function () {
    app(Settings::class)->useMachine(new Resources(4, 4, 100), ['/Users/jane']);
    $this->fakeDocker();

    $this->artisan('dockyard:link', ['path' => $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]), '--no-interaction' => true])
        ->expectsOutputToContain('it is not among the folders its engine shares')
        ->assertSuccessful();

    expect(app(Dockyard::class)->isRegistered('shop'))->toBeTrue();
});
