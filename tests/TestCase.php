<?php

namespace Tests;

use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Runtime\DockerContext;
use App\Http\Middleware\RequireNativeProtection;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Process\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Mockery;
use Tests\Concerns\CreatesProjects;
use Tests\Concerns\FakesDocker;
use Tests\Concerns\InstallsCertificates;
use Tests\Concerns\InteractsWithNativeApp;
use Tests\Concerns\InteractsWithOperations;
use Tests\Concerns\InteractsWithRegistry;
use Tests\Concerns\LinksProjects;
use Tests\Concerns\SharesProjects;
use Tests\Concerns\SimulatesHost;

/**
 * Base for every test. Nothing a test does may reach the real machine: the
 * Dockyard home, the docker and colima binaries, the CLI path, the
 * Applications folder and the user's Docker configuration live in a
 * throwaway directory, the registry database is in memory and migrated, unfaked
 * processes and HTTP requests throw, and the host checks that touch the
 * network or system files are simulated.
 */
abstract class TestCase extends BaseTestCase
{
    use CreatesProjects;
    use FakesDocker;
    use InstallsCertificates;
    use InteractsWithNativeApp;
    use InteractsWithOperations;
    use InteractsWithRegistry;
    use LinksProjects;
    use SharesProjects;
    use SimulatesHost;

    protected string $home;

    /**
     * Docker binary the app is configured with. It does not exist, so nothing
     * can run it even if a process slipped past the fakes.
     */
    protected string $dockerBinary;

    /**
     * Homebrew prefix the app is configured with, in the throwaway directory.
     */
    public string $homebrewPrefix;

    /**
     * The user's home, in the throwaway directory.
     */
    public string $userHome;

    /**
     * Colima binary the app is configured with. It does not exist.
     */
    public string $colimaBinary;

    protected function setUp(): void
    {
        parent::setUp();

        // A mock of a method the class does not have fails instead of passing silently.
        Mockery::getConfiguration()->allowMockingNonExistentMethods(false);

        $root = sys_get_temp_dir().'/dockyard-tests-'.bin2hex(random_bytes(4));
        $this->home = $root.'/home';
        $this->userHome = $root.'/user';
        $this->homebrewPrefix = $root.'/homebrew';
        $this->colimaBinary = $root.'/bin/colima';
        $this->dockerBinary = $root.'/bin/docker';
        File::ensureDirectoryExists($root);

        config([
            'dockyard.home' => $this->home,
            'dockyard.docker_binary' => $this->dockerBinary,
            'dockyard.cli_path' => $root.'/bin/dockyard',
            'dockyard.machine.colima_binary' => $this->colimaBinary,
            'dockyard.mkcert_binary' => $root.'/bin/mkcert',
            'dockyard.homebrew.prefix' => $this->homebrewPrefix,
            'dockyard.tunnels' => ['search_paths' => [$this->homebrewPrefix.'/bin'], 'ngrok_config' => $root.'/user/ngrok.yml'],
            'dockyard.application_paths' => [$root.'/Applications'],
            'database.connections.dockyard.database' => ':memory:',
            // The setup assistant was completed: only its own tests start a fresh installation.
            'dockyard.defaults.onboarding_completed_at' => '2026-12-01T00:00:00+00:00',
        ]);

        $this->preventRealProcessesAndRequests();
        $this->simulateHost();
        $this->isolateDockerContext($this->userHome);
        $this->isolateLoginItem($root);
        $this->serveOutsideNativePhp();
        $this->withoutVite();

        app(DockyardDatabase::class)->ensureMigrated();
    }

    protected function tearDown(): void
    {
        $this->operationLocks = [];
        $this->dockerStatusLock = null;
        File::deleteDirectory(dirname($this->home));

        parent::tearDown();
    }

    /**
     * The user's Docker configuration is read from a throwaway home with no
     * DOCKER_* variables, never from the real ~/.docker: the machine
     * running the tests decides nothing.
     */
    private function isolateDockerContext(string $userHome): void
    {
        $this->app->singleton(DockerContext::class, fn () => new DockerContext($userHome, []));
    }

    /**
     * Stray processes only throw once a fake is registered, so an empty fake
     * is installed: every process a test expects must be faked explicitly.
     */
    private function preventRealProcessesAndRequests(): void
    {
        Process::preventStrayProcesses();
        Process::fake([]);
        Http::preventStrayRequests();
    }

    /**
     * Tests do not run under NativePHP, and RequireNativeProtection refuses
     * every request then. `nativephp-internal.running` is not turned on
     * instead, because it also picks other branches of the app (native
     * dialogs, the supervisor, the menu bar layout). NativePHP's own
     * protection stays in place: it lets requests through while that flag
     * is off.
     */
    private function serveOutsideNativePhp(): void
    {
        $this->withoutMiddleware(RequireNativeProtection::class);
    }

    /**
     * Refuse the next requests unless NativePHP serves the app, as outside
     * the tests.
     */
    protected function withNativeProtection(): static
    {
        return $this->withMiddleware(RequireNativeProtection::class);
    }

    /**
     * Drops the fakes registered so far, so the next `Process::fake()` starts
     * clean, and keeps unfaked processes blocked.
     */
    protected function resetProcessFakes(): void
    {
        Process::swap(new Factory);
        $this->preventRealProcessesAndRequests();
    }
}
