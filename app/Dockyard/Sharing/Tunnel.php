<?php

namespace App\Dockyard\Sharing;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Host;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\BinaryFinder;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use Illuminate\Support\Sleep;
use SensitiveParameter;
use Symfony\Component\Yaml\Yaml;

/**
 * The program that gives a shared project its public address: cloudflared
 * or ngrok, on this Mac and in the background, so it outlives the command
 * that started it. Each one runs with a configuration file Dockyard writes,
 * which adds the user's settings for the project (CustomTunnel) but never
 * those of the program itself, and its address is read from its log.
 *
 * The program inherits the lock of the share (Paths::shareLock()) and keeps
 * it until it ends, so a free lock means there is no tunnel, however it
 * ended, and the PID in it is always the tunnel's.
 */
final class Tunnel
{
    private const CHECKS = 240;

    private const CHECK_MILLISECONDS = 250;

    /**
     * @param  list<string>  $searchPaths  where the programs are looked up
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly Operations $operations,
        private readonly Host $host,
        private readonly CustomTunnel $custom,
        private readonly array $searchPaths,
    ) {}

    public function isInstalled(ShareProvider $provider): bool
    {
        return $this->binary($provider) !== null;
    }

    /**
     * Open a tunnel to $port of this Mac for the project $slug, and return
     * its public address once it takes requests.
     *
     * @param  string|null  $token  the authtoken, for a provider that needs one
     *
     * @throws DockyardException when the program is missing, the user's settings are not valid, or it ends or gives no address in a minute
     */
    public function open(ShareProvider $provider, string $slug, int $port, #[SensitiveParameter] ?string $token = null): string
    {
        $binary = $this->binary($provider)
            ?? throw new DockyardException(':program is not installed.', ['program' => $provider->program()]);

        $config = $this->config($provider, $this->custom->settings($slug, $provider), $port, $token);

        PrivateFile::replace($this->paths->shareTunnel($slug), "# Managed by Dockyard. Changes are overwritten.\n".Yaml::dump($config, 10, 2));
        PrivateFile::replace($this->paths->shareLog($slug), '');

        $lock = FileLock::acquire($this->paths->shareLock($slug))
            ?? throw new DockyardException('Another tunnel already shares this project.');

        try {
            $pid = $this->operations->detach($this->paths->shareLog($slug), [$binary, ...$this->arguments($provider, $slug, $port)]);

            if ($pid === null) {
                throw new DockyardException('The background process could not be started.');
            }

            $lock->write((string) $pid);
        } catch (DockyardException $e) {
            $lock->release();

            throw $e;
        }

        $lock->handOver();

        return $this->waitForAddress($provider, $slug, $pid, $config['agent']['authtoken'] ?? null);
    }

    /**
     * Whether the tunnel of the project $slug is running.
     */
    public function isOpen(string $slug): bool
    {
        return FileLock::isHeld($this->paths->shareLock($slug));
    }

    /**
     * End the tunnel of the project $slug, if it runs.
     */
    public function close(string $slug): void
    {
        $pid = (int) FileLock::holder($this->paths->shareLock($slug));

        if ($pid > 1) {
            $this->host->terminate($pid);
        }
    }

    private function binary(ShareProvider $provider): ?string
    {
        return BinaryFinder::find($provider->program(), $this->searchPaths);
    }

    /**
     * @return list<string>
     */
    private function arguments(ShareProvider $provider, string $slug, int $port): array
    {
        $config = $this->paths->shareTunnel($slug);

        return match ($provider) {
            ShareProvider::Cloudflare => ['tunnel', '--config', $config, '--url', "http://127.0.0.1:{$port}"],
            ShareProvider::Ngrok => ['start', '--all', '--config', $config],
        };
    }

    /**
     * The configuration of the program: the user's settings, with what the
     * share depends on.
     *
     * @param  array<string, mixed>  $custom
     * @return array<string, mixed>
     */
    private function config(ShareProvider $provider, array $custom, int $port, #[SensitiveParameter] ?string $token): array
    {
        if ($provider === ShareProvider::Cloudflare) {
            return ['no-autoupdate' => true, ...$custom];
        }

        $endpoint = $custom['endpoints'][0] ?? [];

        return [
            ...$custom,
            'version' => 3,
            'agent' => [
                'authtoken' => (string) $token,
                'web_addr' => false,
                ...$custom['agent'] ?? [],
                'log' => 'stdout',
                'log_format' => 'json',
            ],
            'endpoints' => [[
                'name' => 'dockyard',
                ...$endpoint,
                'upstream' => [...$endpoint['upstream'] ?? [], 'url' => "http://127.0.0.1:{$port}"],
            ]],
        ];
    }

    /**
     * @throws DockyardException
     */
    private function waitForAddress(ShareProvider $provider, string $slug, int $pid, #[SensitiveParameter] ?string $token): string
    {
        for ($check = 0; $check < self::CHECKS; $check++) {
            // Asked before the log is read, so its last lines are not missed.
            $running = $this->host->isRunning($pid);
            $address = $this->address($provider, (string) OptionalFile::read($this->paths->shareLog($slug)));

            if (! $running) {
                break;
            }

            if ($address !== null) {
                return $address;
            }

            Sleep::for(self::CHECK_MILLISECONDS)->milliseconds();
        }

        $log = trim((string) OptionalFile::read($this->paths->shareLog($slug)));

        // ngrok repeats an authtoken it refuses.
        if ($token !== null) {
            $log = str_replace($token, '••••••••', $log);
        }

        $this->close($slug);

        throw DockyardException::commandFailed(':provider could not open the tunnel', $this->lastLines($log), ['provider' => $provider->label()]);
    }

    /**
     * The public address in the program's log, once it takes requests.
     */
    private function address(ShareProvider $provider, string $log): ?string
    {
        if ($provider === ShareProvider::Cloudflare) {
            // api.trycloudflare.com is who it asks for the address.
            $found = preg_match('#https://(?!api\.)[a-z0-9-]+\.trycloudflare\.com#', $log, $match) === 1;

            return $found && str_contains($log, 'Registered tunnel connection') ? $match[0] : null;
        }

        foreach (explode("\n", $log) as $line) {
            $url = json_decode($line, true)['url'] ?? null;

            // Its own pages (the dashboard, an error's) are not the tunnel.
            if (is_string($url) && preg_match('#^https://[A-Za-z0-9.-]+/?\z#', $url) === 1 && ! preg_match('#[/.]ngrok\.com/?\z#', $url)) {
                return rtrim($url, '/');
            }
        }

        return null;
    }

    private function lastLines(string $log): string
    {
        return implode("\n", array_slice(explode("\n", $log), -8));
    }
}
