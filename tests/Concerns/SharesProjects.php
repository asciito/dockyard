<?php

namespace Tests\Concerns;

use App\Dockyard\Sharing\Share;
use App\Dockyard\Sharing\ShareProvider;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;
use App\Models\Project;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

/**
 * Projects shared on the internet, without a tunnel or a container: the
 * programs are faked, and the test holds the lock a real tunnel would.
 */
trait SharesProjects
{
    protected const CLOUDFLARED_LOG = <<<'LOG'
        INF Requesting new quick Tunnel on trycloudflare.com... https://api.trycloudflare.com/tunnel
        INF |  Your quick Tunnel has been created! Visit it at (it may take some time to be reachable):  |
        INF |  https://calm-river.trycloudflare.com                                                      |
        INF Registered tunnel connection connIndex=0
        LOG;

    protected const NGROK_LOG = <<<'LOG'
        {"lvl":"info","msg":"see https://dashboard.ngrok.com","url":"https://dashboard.ngrok.com/"}
        {"lvl":"info","msg":"started tunnel","name":"dockyard","url":"https://calm-river.ngrok-free.dev"}
        LOG;

    protected const NGROK_TOKEN = '2abcDEF123456789_test-authtoken';

    /** @var array<string, FileLock> */
    private array $tunnels = [];

    /**
     * The project `shop`, with a subdomain (admin), two Vite servers and a
     * database, besides its web service.
     */
    protected function shareableProject(): Project
    {
        return $this->linked('shop', <<<'YAML'
            services:
              web:
                image: nginx
                expose: ["80"]
                networks:
                  default: {}
                  dockyard:
                    aliases: [shop]
              admin:
                image: adminer
                expose: ["8080"]
                labels: { dockyard.host: admin }
              vite:
                image: node
                expose: ["5173"]
                labels: { dockyard.vite: "true" }
              storybook:
                image: node
                expose: ["6006"]
                labels: { dockyard.vite: "true" }
              db:
                image: postgres
            networks:
              dockyard:
                external: true
            YAML, https: false);
    }

    protected function installTunnel(ShareProvider $provider): void
    {
        File::ensureDirectoryExists($this->homebrewPrefix.'/bin');
        file_put_contents("{$this->homebrewPrefix}/bin/{$provider->program()}", "#!/bin/sh\nexit 1\n");
        chmod("{$this->homebrewPrefix}/bin/{$provider->program()}", 0755);
    }

    /**
     * Process fakes for a share: a gateway on port 49200 and a tunnel whose
     * program writes $log.
     *
     * @return array<string, mixed>
     */
    protected function sharePrograms(string $log = self::CLOUDFLARED_LOG): array
    {
        Http::fake(['http://127.0.0.1:49200/_dockyard-share' => Http::response(status: 204)]);

        return [
            $this->dockerCommand("*'port' 'gateway' '8080'") => Process::result("127.0.0.1:49200\n"),
            ...$this->operationLaunches(function (PendingProcess $process) use ($log) {
                file_put_contents($process->command[4], $log);

                return Process::result("4242\n");
            }),
        ];
    }

    /**
     * Leave the project $slug shared, as share() does: its state, and its
     * tunnel holding the lock.
     *
     * @param  list<string>  $hosts
     */
    protected function shared(string $slug = 'shop', array $hosts = []): Share
    {
        $paths = app(Paths::class);
        $share = new Share($slug, ShareProvider::Cloudflare, 'https://calm-river.trycloudflare.com', ['web', ...$hosts], $hosts);
        File::ensureDirectoryExists($paths->share($slug));
        File::ensureDirectoryExists(dirname($paths->shareState($slug)));
        JsonFile::write($paths->shareState($slug), $share->toArray());
        $this->tunnels[$slug] = FileLock::acquire($paths->shareLock($slug));
        $this->tunnels[$slug]->write('4242');

        return $share;
    }

    /**
     * Expect the tunnel of the project $slug to be ended once.
     */
    protected function expectTunnelEnds(string $slug = 'shop'): void
    {
        $this->host->shouldReceive('terminate')->once()->with(4242)->andReturnUsing(fn () => $this->endTunnel($slug));
    }

    /**
     * The tunnel of the project $slug ends on its own.
     */
    protected function endTunnel(string $slug = 'shop'): void
    {
        $this->tunnels[$slug]->release();
    }
}
