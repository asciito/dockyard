<?php

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Crypt;

/*
 * The bundle carries no APP_KEY; the app and the CLI use the key of this
 * installation.
 */

test('without an app key the app uses the one of this installation', function () {
    config(['app.key' => null]);

    (new AppServiceProvider($this->app))->register();
    $this->app->forgetInstance('encrypter');

    expect(config('app.key'))->toBe(trim((string) file_get_contents($this->home.'/app.key')));
    expect(Crypt::decryptString(Crypt::encryptString('secret')))->toBe('secret');
});

test('every process of the installation reads the same key', function () {
    config(['app.key' => null]);
    (new AppServiceProvider($this->app))->register();
    $first = config('app.key');

    config(['app.key' => null]);
    (new AppServiceProvider($this->app))->register();

    expect(config('app.key'))->toBe($first);
});

test('an app key from the env is kept', function () {
    $key = config('app.key');

    (new AppServiceProvider($this->app))->register();

    expect(config('app.key'))->toBe($key);
    expect($this->home.'/app.key')->not->toBeFile();
});

test('key:generate can write the first key of a new env file', function () {
    $argv = $_SERVER['argv'];
    $_SERVER['argv'] = ['artisan', 'key:generate'];
    config(['app.key' => null]);

    try {
        (new AppServiceProvider($this->app))->register();
    } finally {
        $_SERVER['argv'] = $argv;
    }

    expect(config('app.key'))->toBeNull();
    expect($this->home.'/app.key')->not->toBeFile();
});

test('the app key never reaches the bundle', function () {
    expect(config('nativephp.cleanup_env_keys'))->toContain('APP_KEY', 'APP_PREVIOUS_KEYS');
});
