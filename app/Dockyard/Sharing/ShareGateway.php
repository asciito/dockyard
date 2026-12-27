<?php

namespace App\Dockyard\Sharing;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Dockyard\Support\Stubs;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Symfony\Component\Yaml\Yaml;

/**
 * The container between the tunnel of a shared project and the router: one
 * nginx per share (GatewayConfig), in a Compose project of its own, which
 * only this Mac reaches on a port Docker chooses.
 */
final class ShareGateway
{
    private const COMPOSE_PROJECT_PREFIX = 'dockyard-share-';

    private const CHECKS = 40;

    private const CHECK_MILLISECONDS = 250;

    public function __construct(
        private readonly Docker $docker,
        private readonly Stubs $stubs,
        private readonly Paths $paths,
        private readonly string $network,
        private readonly string $image,
    ) {}

    public static function composeProjectName(string $slug): string
    {
        return self::COMPOSE_PROJECT_PREFIX.$slug;
    }

    /**
     * Start the gateway of the project $slug with the nginx configuration
     * $config, and return the port of this Mac it answers on.
     *
     * @throws DockyardException when it does not start or does not answer
     */
    public function start(string $slug, string $config, ?callable $output = null): int
    {
        $values = array_map(fn (string $value) => Yaml::dump($value), [
            'compose_project' => self::composeProjectName($slug),
            'image' => $this->image,
            'network' => $this->network,
        ]);
        $compose = $this->stubs->renderCompose('share/gateway.stub', $values, required: ['compose_project', 'network']);

        PrivateFile::replace($this->paths->shareCompose($slug), "# Managed by Dockyard. Changes are overwritten.\n".$compose);
        // nginx reads it as root before it drops its rights, so it stays private.
        PrivateFile::replace($this->paths->shareGateway($slug), $config);

        $result = $this->compose($slug, ['up', '-d', '--quiet-pull', '--force-recreate', '--remove-orphans'], $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed('The gateway that shares the project could not be started', $result);
        }

        $published = $this->compose($slug, ['port', 'gateway', (string) GatewayConfig::PORT]);
        $port = (int) substr((string) strrchr(trim($published->output()), ':'), 1);

        if ($published->failed() || $port === 0 || ! $this->answers($port)) {
            throw DockyardException::commandFailed('The gateway that shares the project does not answer', $this->compose($slug, ['logs', '--no-color', '--tail', '20'])->output());
        }

        return $port;
    }

    /**
     * Remove the gateway of the project $slug, when it has one and Docker
     * answers. Returns whether nothing of it is left.
     */
    public function stop(string $slug, ?callable $output = null): bool
    {
        if (! is_file($this->paths->shareCompose($slug))) {
            return true;
        }

        return $this->docker->available()
            && $this->docker->composeDown(self::composeProjectName($slug), null, 2, output: $output)->successful();
    }

    /**
     * Whether nginx answers on $port: a configuration it refuses only shows
     * once its container ended.
     */
    private function answers(int $port): bool
    {
        for ($check = 0; $check < self::CHECKS; $check++) {
            try {
                if (Http::timeout(2)->get("http://127.0.0.1:{$port}".GatewayConfig::HEALTH)->successful()) {
                    return true;
                }
            } catch (ConnectionException) {
                // Not listening yet.
            }

            Sleep::for(self::CHECK_MILLISECONDS)->milliseconds();
        }

        return false;
    }

    /**
     * @param  list<string>  $args
     */
    private function compose(string $slug, array $args, ?callable $output = null): ProcessResult
    {
        return $this->docker->compose(self::composeProjectName($slug), $this->paths->shareCompose($slug), $args, output: $output);
    }
}
