<?php

use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Detection\DetectedStack;
use App\Dockyard\Projects\Upstream;

function upstreamService(array $ports, ?int $labelPort = null): array
{
    return ['image' => null, 'ports' => $ports, 'mappings' => [], 'networks' => [], 'label_port' => $labelPort, 'label_service' => false, 'label_host' => null, 'label_vite' => false, 'network_mode' => null];
}

test('a given service that is not the suggested one is routed to its dockyard.port label', function () {
    $report = new ComposeReport(
        file: '/work/shop/compose.yaml',
        errors: [],
        warnings: [],
        services: ['web' => upstreamService([80]), 'admin' => upstreamService([9000, 9001], labelPort: 9001)],
        suggestedService: 'web',
        suggestedPort: 80,
    );

    $upstream = Upstream::resolve($report, new DetectedStack('php', 'PHP', defaultPort: 8000), null, 'admin', null);

    expect($upstream->service)->toBe('admin');
    expect($upstream->port)->toBe(9001);
});
