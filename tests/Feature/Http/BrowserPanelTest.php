<?php

use App\Desktop\BrowserPanel;

/*
 * While developing, a browser opens the panel with the link of the launch.
 * The build never allows it.
 */

beforeEach(function () {
    $this->fakeDocker();
    $this->withNativeProtection();
    $this->app->detectEnvironment(fn () => 'local');
    $this->insideNativeApp();
    config([
        'dockyard.browser_panel' => true,
        'nativephp-internal.secret' => 'launch-secret',
    ]);

    $this->token = hash_hmac('sha256', 'dockyard-browser-panel', 'launch-secret');
});

test('the link of the launch lets a browser in', function () {
    $link = app(BrowserPanel::class)->entryUrl(url('/settings?tab=network'));

    $this->get($link)
        ->assertRedirect(url('/settings?tab=network'))
        ->assertPlainCookie(BrowserPanel::COOKIE, $this->token);

    $this->withUnencryptedCookie(BrowserPanel::COOKIE, $this->token)->get('/settings')->assertOk();
});

test('a link or cookie from another launch is refused', function () {
    $other = hash_hmac('sha256', 'dockyard-browser-panel', 'previous-launch');

    $this->get('/settings?'.BrowserPanel::QUERY.'='.$other)->assertForbidden();
    $this->withUnencryptedCookie(BrowserPanel::COOKIE, $other)->get('/settings')->assertForbidden();
});

test('the browser panel is off unless the env turns it on', function () {
    config(['dockyard.browser_panel' => false]);

    expect(app(BrowserPanel::class)->entryUrl(url('/')))->toBeNull();
    $this->get('/?'.BrowserPanel::QUERY.'='.$this->token)->assertForbidden();
    $this->withUnencryptedCookie(BrowserPanel::COOKIE, $this->token)->get('/')->assertForbidden();
});

test('outside the local environment the browser panel never opens', function () {
    $this->app->detectEnvironment(fn () => 'production');

    expect(app(BrowserPanel::class)->entryUrl(url('/')))->toBeNull();
    $this->get('/?'.BrowserPanel::QUERY.'='.$this->token)->assertForbidden();
    $this->withUnencryptedCookie(BrowserPanel::COOKIE, $this->token)->get('/')->assertForbidden();
});

test('the switch never reaches the bundle', function () {
    expect(config('nativephp.cleanup_env_keys'))->toContain('DOCKYARD_*');
});

test('the browser cookie does not open nativephp api', function () {
    $this->withUnencryptedCookie(BrowserPanel::COOKIE, $this->token)
        ->post('/_native/api/events')
        ->assertForbidden();
});

test('the browser cookie only works on a loopback host', function () {
    $this->withUnencryptedCookie(BrowserPanel::COOKIE, $this->token)
        ->get('http://evil.example/settings')
        ->assertForbidden();
});
