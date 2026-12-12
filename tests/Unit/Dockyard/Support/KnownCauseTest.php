<?php

use App\Dockyard\Support\KnownCause;

test('a download that cannot reach its server is recognised as no connection', function (string $output) {
    expect(KnownCause::in($output))->toBe(KnownCause::Offline);
})->with([
    'docker pull, name lookup' => ['Error response from daemon: Get "https://registry-1.docker.io/v2/": dial tcp: lookup registry-1.docker.io on 192.168.5.3:53: no such host'],
    'compose pull, containerd' => [' web Error failed to resolve reference "docker.io/library/nginx:latest": failed to do request: Head "https://registry-1.docker.io/v2/library/nginx/manifests/latest": dial tcp: lookup registry-1.docker.io: Temporary failure in name resolution'],
    'dns server down' => ['dial tcp: lookup registry-1.docker.io on 10.0.2.3:53: server misbehaving'],
    'no route' => ['dial tcp 104.18.121.25:443: connect: network is unreachable'],
    'timeout dialling' => ['dial tcp 104.18.121.25:443: i/o timeout'],
    'tls' => ['Error response from daemon: Get "https://registry-1.docker.io/v2/": net/http: TLS handshake timeout'],
    'waiting for headers' => ['Get "https://registry-1.docker.io/v2/": net/http: request canceled while waiting for connection (Client.Timeout exceeded while awaiting headers)'],
    'curl' => ['curl: (6) Could not resolve host: github.com'],
]);

test('a failure that is not about the connection is not taken for one', function (string $output) {
    expect(KnownCause::in($output))->toBeNull();
})->with([
    'docker socket' => ['Cannot connect to the Docker daemon at unix:///var/run/docker.sock. Is the docker daemon running?'],
    'socket timeout' => ['dial unix /Users/me/.colima/default/docker.sock: i/o timeout'],
    'port in use' => ['Bind for 0.0.0.0:8080 failed: port is already allocated'],
    'refused' => ['dial tcp 127.0.0.1:5432: connect: connection refused'],
    'private image' => ['pull access denied for acme/private, repository does not exist or may require \'docker login\''],
    'missing tag' => ['manifest for nginx:nope not found: manifest unknown: manifest unknown'],
    'rate limit' => ['toomanyrequests: You have reached your pull rate limit.'],
]);
