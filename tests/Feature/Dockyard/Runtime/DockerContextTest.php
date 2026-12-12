<?php

use App\Dockyard\Runtime\DockerContext;
use App\Dockyard\Runtime\DockerEngine;

test('the endpoint is the one of the context in use', function () {
    userDockerContext($this->userHome, 'orbstack', 'unix:///Users/jane/.orbstack/run/docker.sock');

    expect((new DockerContext($this->userHome, []))->endpoint())->toBe('unix:///Users/jane/.orbstack/run/docker.sock');
});

test('DOCKER_HOST and DOCKER_CONTEXT win over the config', function () {
    userDockerContext($this->userHome, 'orbstack', 'unix:///orbstack.sock');
    userDockerContext($this->userHome, 'colima', 'unix:///colima.sock');

    expect((new DockerContext($this->userHome, ['DOCKER_HOST' => 'tcp://10.0.0.2:2375']))->endpoint())->toBe('tcp://10.0.0.2:2375')
        ->and((new DockerContext($this->userHome, ['DOCKER_CONTEXT' => 'orbstack']))->endpoint())->toBe('unix:///orbstack.sock');
});

test('without a config the endpoint is the default socket', function () {
    expect((new DockerContext($this->userHome, []))->endpoint())->toBe(DockerContext::DEFAULT_ENDPOINT);
});

test('the engine is recognised by the socket of the context in use', function (string $context, string $endpoint, ?DockerEngine $engine) {
    userDockerContext($this->userHome, $context, str_replace('~', $this->userHome, $endpoint));

    expect(app(DockerContext::class)->engine())->toBe($engine);
})->with([
    'docker desktop' => ['desktop-linux', 'unix://~/.docker/run/docker.sock', DockerEngine::DockerDesktop],
    'orbstack' => ['orbstack', 'unix://~/.orbstack/run/docker.sock', DockerEngine::OrbStack],
    'rancher desktop' => ['rancher-desktop', 'unix://~/.rd/docker.sock', DockerEngine::RancherDesktop],
    'by the context name' => ['orbstack', 'unix:///var/run/docker.sock', DockerEngine::OrbStack],
    'unknown' => ['remote', 'tcp://10.0.0.2:2376', null],
]);
