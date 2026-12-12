<?php

use App\Dockyard\Compose\PortMapping;

test('an entry publishes the host ports Compose would bind', function (mixed $entry, array $variables, array $published, array $targets) {
    $mapping = PortMapping::parse($entry, $variables);

    expect($mapping->published)->toBe($published)
        ->and($mapping->targets)->toBe($targets);
})->with([
    'host and container' => ['8080:80', [], [8080], [80]],
    'container only' => ['80', [], [], [80]],
    'number' => [80, [], [], [80]],
    'ip address and protocol' => ['127.0.0.1:8080:80/tcp', [], [8080], [80]],
    'ipv6 address' => ['[::1]:8080:80', [], [8080], [80]],
    'ip address and random host port' => ['127.0.0.1::80', [], [], [80]],
    'host range' => ['8000-8001:80', [], [8000, 8001], [80]],
    'ranges on both sides' => ['6000-6001:6000-6001', [], [6000, 6001], [6000, 6001]],
    'default with a colon' => ['${FORWARD_DB_PORT:-3306}:3306', [], [3306], [3306]],
    'default on both sides' => ['${VITE_PORT:-5173}:${VITE_PORT:-5173}', [], [5173], [5173]],
    'variable from .env' => ['${APP_PORT}:80', ['APP_PORT' => '80'], [80], [80]],
    '.env over the default' => ['${APP_PORT:-80}:80', ['APP_PORT' => '8080'], [8080], [80]],
    'plain variable' => ['$APP_PORT:80', ['APP_PORT' => '8080'], [8080], [80]],
    'unset variable is empty' => ['${APP_PORT}:80', [], [], [80]],
    'empty value with colon default' => ['${APP_PORT:-80}:80', ['APP_PORT' => ''], [80], [80]],
    'empty value without colon keeps it' => ['${APP_PORT-80}:80', ['APP_PORT' => ''], [], [80]],
    'alternative value when set' => ['${BIND:+127.0.0.1:}8080:80', ['BIND' => '1'], [8080], [80]],
    'nested default' => ['${VITE_PORT:-${APP_PORT:-5173}}:5173', [], [5173], [5173]],
    'value that looks like a variable' => ['${APP_PORT}:80', ['APP_PORT' => '${APP_PORT}'], [], [80]],
    'long syntax' => [['target' => 80, 'published' => '8080'], [], [8080], [80]],
    'long syntax with a variable' => [['target' => 80, 'published' => '${APP_PORT:-8081}'], [], [8081], [80]],
    'long syntax without host port' => [['target' => 80], [], [], [80]],
    'host port too high' => ['99999:82', [], [], [82]],
    'backwards range' => ['9000-8000:81', [], [], [81]],
    'range past the last port' => ['1-4000000000:80', [], [], [80]],
    'not a port' => [null, [], [], []],
]);

test('an entry keeps the host address it publishes on', function (mixed $entry, array $variables, ?string $hostIp) {
    expect(PortMapping::parse($entry, $variables)->hostIp)->toBe($hostIp);
})->with([
    'every address' => ['8080:80', [], null],
    'container only' => ['80', [], null],
    'ipv4 loopback' => ['127.0.0.1:5173:5173', [], '127.0.0.1'],
    'ipv4 loopback and random host port' => ['127.0.0.1::80', [], '127.0.0.1'],
    'ipv6 loopback without brackets' => ['[::1]:8080:80', [], '::1'],
    'address from a variable' => ['${BIND:-127.0.0.1}:8080:80', [], '127.0.0.1'],
    'long syntax' => [['target' => 80, 'published' => '8080', 'host_ip' => '127.0.0.1'], [], '127.0.0.1'],
    'long syntax without address' => [['target' => 80, 'published' => '8080'], [], null],
]);
