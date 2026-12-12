<?php

use App\View\CaddyLog;

test('each event of caddy is a line of text, at the time of the computer', function () {
    $this->host->shouldReceive('timezone')->andReturn('America/Mexico_City');
    $event = json_encode(['level' => 'info', 'ts' => 1765216311.5, 'logger' => 'tls.obtain', 'msg' => 'certificate obtained successfully', 'identifier' => 'shop.localhost']);

    expect(app(CaddyLog::class)->format($event))
        ->toBe('[11:51:51] INFO   tls.obtain  certificate obtained successfully  identifier=shop.localhost');
});

test('of a request only the method, the host and the path are shown, and caddy\'s error ids are not', function () {
    $event = json_encode([
        'level' => 'error', 'ts' => 1765216323, 'logger' => 'http.log.error', 'msg' => 'dial tcp: connect: connection refused',
        'request' => ['remote_ip' => '172.18.0.1', 'proto' => 'HTTP/2.0', 'method' => 'GET', 'host' => 'shop.localhost', 'uri' => '/', 'headers' => ['Accept' => ['*/*']]],
        'duration' => 0.0012, 'status' => 502, 'err_id' => 'abc123', 'err_trace' => 'reverseproxy.statusError (reverseproxy.go:1373)',
    ]);

    expect(app(CaddyLog::class)->format($event))
        ->toBe('[17:52:03] ERROR  http.log.error  dial tcp: connect: connection refused  request="GET shop.localhost/" duration=0.0012 status=502');
});

test('values with spaces are quoted and nested ones are json on one line', function () {
    $event = json_encode(['level' => 'warn', 'ts' => 1765216311, 'msg' => 'stapling OCSP', 'error' => 'no OCSP server', 'identifiers' => ['shop.localhost', '*.shop.localhost'], 'cached' => false]);

    expect(app(CaddyLog::class)->format($event))
        ->toBe('[17:51:51] WARN   stapling OCSP  error="no OCSP server" identifiers=["shop.localhost","*.shop.localhost"] cached=false');
});

test('a line that is not an event of caddy stays as it is', function () {
    $log = "Caddy is starting\n".json_encode(['level' => 'info', 'msg' => 'serving initial configuration'])."\n{\"not\":\"an event\"}";

    expect(app(CaddyLog::class)->format($log))
        ->toBe("Caddy is starting\nINFO   serving initial configuration\n{\"not\":\"an event\"}");
});
