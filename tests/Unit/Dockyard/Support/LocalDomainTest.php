<?php

use App\Dockyard\Support\LocalDomain;

test('a slug gets its localhost domain', function () {
    expect(LocalDomain::for('shop'))->toBe('shop.localhost');
});

test('only http and https addresses on a dockyard domain are dockyard urls', function (string $url, bool $valid) {
    expect(LocalDomain::isUrl($url))->toBe($valid);
})->with([
    'a site' => ['https://shop.localhost', true],
    'a site on another port' => ['http://shop.localhost:8080', true],
    'a subdomain' => ['https://api.shop.localhost/path?x=1', true],
    'localhost itself' => ['http://localhost', true],
    'capitals' => ['HTTPS://Shop.Localhost', true],
    'a file' => ['file:///Users/jane/x.command', false],
    'javascript' => ['javascript:alert(1)', false],
    'a custom scheme' => ['vscode://file/etc/passwd', false],
    'another host' => ['https://example.com', false],
    'a lookalike host' => ['https://shop.localhost.example.com', false],
    'a host ending like localhost' => ['https://evillocalhost', false],
    'credentials' => ['https://user@shop.localhost', false],
    'a backslash' => ['https://example.com\\.localhost', false],
    'no host' => ['https:///shop.localhost', false],
]);
