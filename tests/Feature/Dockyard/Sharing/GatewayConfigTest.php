<?php

use App\Dockyard\Sharing\GatewayConfig;
use App\Dockyard\Sharing\ViteServer;

test('without vite nothing goes to a dev server', function () {
    $config = (new GatewayConfig)->render('dockyard-caddy', 'https://shop.localhost');

    expect($config)->toContain('"https://dockyard-caddy:443"', 'proxy_redirect https://shop.localhost https://$http_host;')
        ->not->toContain('vite;');
});

test('the gateway reaches the router as this mac does', function (string $siteUrl, string $upstream, string $authority) {
    $config = (new GatewayConfig)->render('dockyard-caddy', $siteUrl);

    expect($config)->toContain("site \"{$upstream}\";", "site \"{$authority}\";");
})->with([
    'https' => ['https://shop.localhost', 'https://dockyard-caddy:443', 'shop.localhost'],
    'http' => ['http://shop.localhost', 'http://dockyard-caddy:80', 'shop.localhost'],
    'another port' => ['https://shop.localhost:8443', 'https://dockyard-caddy:443', 'shop.localhost:8443'],
]);

test('vite serves its own paths, never a php file or one outside the project', function () {
    $config = (new GatewayConfig)->render('dockyard-caddy', 'https://shop.localhost', vite: new ViteServer('https://shop-vite:5173', ['shop.localhost:5173'], 'resources'));

    expect($config)->toMatch('#location \^~ /@fs/ \{\s+return 403;#')
        ->toMatch('#map \$uri \$share_path \{\s+default app;\s+"~\\\\\.php\$" app;#')
        ->toContain('sub_filter "https://shop.localhost:5173" "https://$http_host";');
});

test('a shared subdomain answers under its own path', function () {
    $config = (new GatewayConfig)->render('dockyard-caddy', 'https://shop.localhost', ['admin']);

    expect($config)->toContain(
        'location ^~ /_dockyard/admin/',
        'host-admin "admin.shop.localhost";',
        'sub_filter "https://admin.shop.localhost" "https://$http_host/_dockyard/admin";',
        'sub_filter "href=\"/" "href=\"/_dockyard/admin/";',
    );
});

test('the socket subdomain gets the websockets of echo', function () {
    $config = (new GatewayConfig)->render('dockyard-caddy', 'https://shop.localhost', ['admin', 'ws'], socketHost: 'ws');

    expect($config)->toContain(':pusher:[^:]*:[^:]*:socket$" host-ws;', 'sub_filter "\"ws.shop.localhost\"" "\"$host\"";');
});

test('an address inside a livewire snapshot stays as it is', function () {
    $escaped = 'sub_filter "https:\/\/shop.localhost"';

    expect((new GatewayConfig)->render('dockyard-caddy', 'https://shop.localhost'))->toContain($escaped)
        ->and((new GatewayConfig)->render('dockyard-caddy', 'https://shop.localhost', livewire: true))->not->toContain($escaped);
});

test('what goes through the tunnel is compressed, but never a stream', function () {
    $config = (new GatewayConfig)->render('dockyard-caddy', 'https://shop.localhost');

    expect($config)->toMatch('#gzip on;.+gzip_proxied any;.+gzip_types [^;]*text/javascript#s')
        ->not->toContain('text/event-stream');
});

test('a browser keeps a file only while the gateway changes the same in it', function () {
    $mark = function (array $hosts): string {
        $config = (new GatewayConfig)->render('dockyard-caddy', 'https://shop.localhost', $hosts);

        // The mark put on the answer is the one taken off the next request.
        preg_match_all('#"(?:W/|~\^\(\?:W/\)\?)\\\\"([0-9a-f]{8})-#', $config, $marks);
        expect($marks[1])->toHaveCount(2)->and(array_unique($marks[1]))->toHaveCount(1);

        return $marks[1][0];
    };

    expect($mark([]))->toBe($mark([]))->not->toBe($mark(['admin']));
});
