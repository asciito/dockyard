<?php

namespace Tests\Concerns;

use App\Dockyard\Dockyard;
use App\Dockyard\Host\Hardware;
use App\Dockyard\Host\Host;
use App\Dockyard\Host\Keychain;
use App\Dockyard\Host\LoginItem;
use App\Dockyard\Host\PrivilegedInstaller;
use App\Dockyard\Host\ProcessSignals;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Settings;
use App\Dockyard\Support\HomeDirectory;
use Illuminate\Support\Facades\File;
use Mockery\MockInterface;

/**
 * This Mac as the tests see it: host checks, hardware, installed applications,
 * the login item, the Dockyard machine and the environment variables.
 */
trait SimulatesHost
{
    /**
     * Partial mock of the host integration. Its defaults can be replaced per
     * test with `$this->host->shouldReceive(...)`.
     */
    protected Host&MockInterface $host;

    /**
     * Host checks that would query DNS, open sockets or read system files
     * return fixed answers (nothing listens, nothing is installed, macOS is
     * 26, the clock is in UTC, the environment names no language, the input
     * is a terminal). What Host passes on to Keychain, ProcessSignals and
     * PrivilegedInstaller reaches the real ones.
     */
    private function simulateHost(): void
    {
        $this->host = $this->partialMock(Host::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolves')->andReturn(true)->byDefault();
            $mock->shouldReceive('isCliInstalled')->andReturn(false)->byDefault();
            $mock->shouldReceive('portInUse')->andReturn(false)->byDefault();
            $mock->shouldReceive('listensOnIpv6Loopback')->andReturn(false)->byDefault();
            $mock->shouldReceive('acceptsConnections')->andReturn(false)->byDefault();
            $mock->shouldReceive('isOnNetworkVolume')->andReturn(false)->byDefault();
            $mock->shouldReceive('macOSVersion')->andReturn(26)->byDefault();
            $mock->shouldReceive('timezone')->andReturn('UTC')->byDefault();
            $mock->shouldReceive('locale')->andReturnNull()->byDefault();
            $mock->shouldReceive('stdinIsTerminal')->andReturn(true)->byDefault();
            $mock->shouldReceive('listenerOf')->andReturnNull()->byDefault();
            $mock->shouldReceive('processName')->andReturnNull()->byDefault();
            $mock->shouldReceive('isRunning')->andReturn(true)->byDefault();
            $mock->shouldReceive('isLaunchAgentDisabled')->andReturn(false)->byDefault();
            $mock->shouldReceive('enableLaunchAgent')->byDefault();
        });

        // partialMock() skips the constructor: give Host what it passes calls on to.
        $this->host->__construct(app(Keychain::class), app(ProcessSignals::class), app(PrivilegedInstaller::class));
    }

    /**
     * Install the Mac applications $names (bundle names, without `.app`) in
     * the throwaway Applications folder.
     */
    protected function installApplications(string ...$names): void
    {
        foreach ($names as $name) {
            File::ensureDirectoryExists(config('dockyard.application_paths')[0]."/{$name}.app");
        }
    }

    /**
     * Run as if the login item opened the app (LoginItem::VARIABLE set).
     */
    protected function simulateLaunchAtLogin(): void
    {
        $this->isolateLoginItem(dirname($this->home), launchedAtLogin: true);
    }

    /**
     * Run as the packaged app, from /Applications/Dockyard.app, so the login
     * item is supported. Returns the folder of the LaunchAgents.
     */
    protected function simulatePackagedApp(): string
    {
        $root = dirname($this->home);
        $this->isolateLoginItem($root, '/Applications/Dockyard.app/Contents/Resources/build/app');

        return $root.'/user/Library/LaunchAgents';
    }

    /**
     * The login item lives in a throwaway ~/Library/LaunchAgents, never in
     * the real one, and the app runs from a bundle only when a test says so
     * (simulatePackagedApp()).
     */
    private function isolateLoginItem(string $root, ?string $basePath = null, bool $launchedAtLogin = false): void
    {
        $this->app->singleton(LoginItem::class, fn ($app) => new LoginItem(
            host: $app->make(Host::class),
            launchAgents: $root.'/user/Library/LaunchAgents',
            label: config('nativephp.app_id').'.login',
            basePath: $basePath ?? base_path(),
            launchedAtLogin: $launchedAtLogin,
        ));
    }

    /**
     * This Mac, as Hardware reports it: $memory and $disk (free) in GB.
     */
    protected function simulateMac(int $cores = 8, int $memory = 16, int $disk = 500, bool $rosetta = true): Hardware&MockInterface
    {
        return $this->partialMock(Hardware::class, function (MockInterface $mock) use ($cores, $memory, $disk, $rosetta): void {
            $mock->allows('cores')->andReturn($cores);
            $mock->allows('memory')->andReturn($memory);
            $mock->allows('freeDisk')->andReturn($disk);
            $mock->allows('hasRosetta')->andReturn($rosetta);
        });
    }

    /**
     * Dockyard uses its own machine, created with $resources and sharing the
     * user's home.
     */
    protected function useDockyardMachine(?Resources $resources = null): void
    {
        app(Settings::class)->useMachine($resources ?? new Resources(4, 4, 100), [HomeDirectory::user()]);
    }

    /**
     * Set host environment variables for this test only.
     *
     * @param  array<string, string>  $variables
     */
    protected function setHostEnvironment(array $variables): void
    {
        foreach ($variables as $name => $value) {
            $original = getenv($name);
            putenv("{$name}={$value}");
            $this->beforeApplicationDestroyed(fn () => putenv($original === false ? $name : "{$name}={$original}"));
        }
    }
}
