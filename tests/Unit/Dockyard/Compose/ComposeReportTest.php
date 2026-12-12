<?php

use App\Dockyard\Compose\BindMount;
use App\Dockyard\Compose\ComposeReport;

function reportWithVolumes(array $volumes): ComposeReport
{
    return new ComposeReport(
        file: '/work/shop/compose.yaml',
        errors: [],
        warnings: [],
        services: [],
        suggestedService: 'web',
        suggestedPort: 80,
        raw: ['services' => ['web' => ['volumes' => $volumes]]],
    );
}

test('bind mounts are the folders of this Mac a service mounts', function () {
    $path = $this->projectFolder('shop', ['storage/.gitignore' => '*']);
    $shared = $this->projectFolder('shared');
    $report = reportWithVolumes([
        './:/var/www/html',
        '../shared:/shared:ro',
        '/var/log/app:/logs',
        ['type' => 'bind', 'source' => './storage', 'target' => '/var/www/html/storage'],
        'logs:/var/log',
        ['type' => 'volume', 'source' => 'data', 'target' => '/data'],
        '/anonymous',
    ]);

    $mounts = $report->bindMounts('web', $path);

    expect($mounts)->toEqual([
        new BindMount($path, '/var/www/html'),
        new BindMount($shared, '/shared'),
        new BindMount('/var/log/app', '/logs'),
        new BindMount("{$path}/storage", '/var/www/html/storage'),
    ]);
});

test('a service without volumes has no bind mounts', function () {
    expect(reportWithVolumes([])->bindMounts('web', '/work/shop'))->toBe([]);
    expect(reportWithVolumes([])->bindMounts('db', '/work/shop'))->toBe([]);
});

test('a bind mount maps the folders it contains into the container', function (string $path, ?string $inContainer) {
    $mount = new BindMount('/work/shop', '/var/www/html/');

    $mapped = $mount->contains($path) ? $mount->containerPath($path) : null;

    expect($mapped)->toBe($inContainer);
})->with([
    'the mounted folder' => ['/work/shop', '/var/www/html'],
    'a subfolder' => ['/work/shop/app/Models', '/var/www/html/app/Models'],
    'a sibling that shares the prefix' => ['/work/shop-old', null],
    'the parent folder' => ['/work', null],
]);

test('a folder mounted at the root maps to the root', function () {
    $mount = new BindMount('/work/shop', '/');

    expect($mount->containerPath('/work/shop'))->toBe('/');
    expect($mount->containerPath('/work/shop/app'))->toBe('/app');
});

test('the port of a service is its label, else a common web port it listens on, else its first port', function (array $ports, ?int $labelPort, ?int $expected) {
    $report = new ComposeReport(
        file: '/work/shop/compose.yaml',
        errors: [],
        warnings: [],
        services: ['web' => ['image' => null, 'ports' => $ports, 'mappings' => [], 'networks' => [], 'label_port' => $labelPort, 'label_service' => false, 'label_host' => null, 'label_vite' => false, 'network_mode' => null]],
        suggestedService: 'web',
        suggestedPort: null,
    );

    expect($report->declaredPort('web'))->toBe($expected);
})->with([
    'the label wins over the ports' => [[80, 5173], 9000, 9000],
    'a common web port wins over the first one' => [[5173, 80], null, 80],
    'only an uncommon port' => [[5173], null, 5173],
    'no ports' => [[], null, null],
]);

test('a service the file does not have has no declared port', function () {
    expect(reportWithVolumes([])->declaredPort('missing'))->toBeNull();
});
