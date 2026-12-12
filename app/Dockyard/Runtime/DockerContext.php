<?php

namespace App\Dockyard\Runtime;

/**
 * Where the user's docker CLI connects, read from its configuration files
 * without starting a process: DOCKER_HOST, else the context DOCKER_CONTEXT
 * or the config's `currentContext` names, else the default socket. From
 * the address Dockyard can tell which engine it is (a Colima's socket lives
 * in that Colima's folder).
 */
final class DockerContext
{
    public const DEFAULT_ENDPOINT = 'unix:///var/run/docker.sock';

    /**
     * @param  string  $userHome  the user's home folder
     * @param  array<string, string>  $environment  DOCKER_HOST, DOCKER_CONTEXT and DOCKER_CONFIG, when set
     */
    public function __construct(
        private readonly string $userHome,
        private readonly array $environment,
    ) {}

    /**
     * The address of the engine: `unix:///…/docker.sock`, `tcp://…`.
     */
    public function endpoint(): string
    {
        if (filled($this->environment['DOCKER_HOST'] ?? null)) {
            return $this->environment['DOCKER_HOST'];
        }

        $name = $this->current();

        if ($name === 'default') {
            return self::DEFAULT_ENDPOINT;
        }

        $meta = $this->read($this->configFolder().'/contexts/meta/'.hash('sha256', $name).'/meta.json');
        $host = $meta['Endpoints']['docker']['Host'] ?? null;

        return is_string($host) && $host !== '' ? $host : self::DEFAULT_ENDPOINT;
    }

    /**
     * The name of the context in use.
     */
    public function current(): string
    {
        if (filled($this->environment['DOCKER_CONTEXT'] ?? null)) {
            return $this->environment['DOCKER_CONTEXT'];
        }

        $current = $this->read($this->configFolder().'/config.json')['currentContext'] ?? null;

        return is_string($current) && $current !== '' ? $current : 'default';
    }

    /**
     * The folder of the Colima machine whose socket is the endpoint, or
     * null when the endpoint is not a Colima's (`<colima home>/<profile>/docker.sock`
     * next to that profile's colima.yaml).
     */
    public function colimaFolder(): ?string
    {
        if (! preg_match('#^unix://(/.+)/docker\.sock$#', $this->endpoint(), $match)) {
            return null;
        }

        return is_file($match[1].'/colima.yaml') ? $match[1] : null;
    }

    /**
     * The engine behind the endpoint, when Dockyard knows it: by the folder
     * of its socket, or else by the name its context has. A plain
     * /var/run/docker.sock can be any engine, so it is not known.
     */
    public function engine(): ?DockerEngine
    {
        if ($this->colimaFolder() !== null) {
            return DockerEngine::Colima;
        }

        $endpoint = $this->endpoint();

        return match (true) {
            str_contains($endpoint, '/.orbstack/') => DockerEngine::OrbStack,
            str_contains($endpoint, '/.rd/') => DockerEngine::RancherDesktop,
            str_ends_with($endpoint, '/.docker/run/docker.sock') => DockerEngine::DockerDesktop,
            default => match ($this->current()) {
                'orbstack' => DockerEngine::OrbStack,
                'rancher-desktop' => DockerEngine::RancherDesktop,
                'desktop-linux' => DockerEngine::DockerDesktop,
                default => null,
            },
        };
    }

    private function configFolder(): string
    {
        $configured = $this->environment['DOCKER_CONFIG'] ?? null;

        return filled($configured) ? rtrim($configured, '/') : $this->userHome.'/.docker';
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }
}
