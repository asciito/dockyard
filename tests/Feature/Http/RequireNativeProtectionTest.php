<?php

use Illuminate\Http\Request;
use Native\Desktop\Http\Middleware\PreventRegularBrowserAccess;

/*
 * The panel answers only to the app's windows. NativePHP's protection comes
 * from bootstrap/app.php, as in the app: nothing here adds it, so these tests
 * fail if the app stops registering it.
 */

dataset('panel requests', [
    'the project list' => ['GET', '/'],
    'add-on credentials' => ['GET', '/addons?addon=db'],
    'a livewire update' => ['POST', 'livewire-update'],
    'a native event' => ['POST', '/_native/api/events'],
]);

beforeEach(function () {
    $this->fakeDocker();
    $this->withNativeProtection();
});

function panelUri(string $uri): string
{
    return $uri === 'livewire-update' ? route('default-livewire.update') : $uri;
}

test('without nativephp nothing is served', function (string $method, string $uri) {
    config(['nativephp-internal.running' => false]);

    $this->call($method, panelUri($uri))->assertForbidden();
})->with('panel requests');

test('under nativephp a request without the secret of the launch is refused', function (string $method, string $uri) {
    $this->insideNativeApp();
    config(['nativephp-internal.secret' => 'launch-secret']);

    $this->call($method, panelUri($uri))->assertForbidden();
})->with('panel requests');

test('under nativephp only the secret of the launch opens the panel', function () {
    $this->insideNativeApp();
    config(['nativephp-internal.secret' => 'launch-secret']);

    $this->withUnencryptedCookie('_php_native', 'previous-launch')->get('/settings')->assertForbidden();
    $this->withUnencryptedCookie('_php_native', 'launch-secret')->get('/settings')->assertOk();
});

test('under nativephp the secret also opens the panel as a header', function () {
    $this->insideNativeApp();
    config(['nativephp-internal.secret' => 'launch-secret']);

    $this->withHeader('X-NativePHP-Secret', 'previous-launch')->get('/settings')->assertForbidden();
    $this->withHeader('X-NativePHP-Secret', 'launch-secret')->get('/settings')->assertOk();
});

test('under nativephp the panel is refused without a secret of the launch, whatever nativephp lets through', function (?string $secret) {
    $this->insideNativeApp();
    config(['nativephp-internal.secret' => $secret]);
    $this->mock(PreventRegularBrowserAccess::class)
        ->shouldReceive('handle')
        ->andReturnUsing(fn (Request $request, Closure $next) => $next($request));

    $this->get('/settings')->assertForbidden();
    $this->withUnencryptedCookie('_php_native', '')->get('/settings')->assertForbidden();
    $this->withHeader('X-NativePHP-Secret', '')->get('/settings')->assertForbidden();
})->with([
    'no secret' => [null],
    'an empty secret' => [''],
]);
