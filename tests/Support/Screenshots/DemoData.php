<?php

namespace Tests\Support\Screenshots;

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Settings;
use App\Dockyard\Support\Paths;
use App\Models\Addon;
use App\Models\Project;
use App\View\PathMask;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use ReflectionProperty;
use Tests\TestCase;

/**
 * The installation the documentation screenshots show: three projects and
 * three add-ons in different states, a trusted CA and the usual apps.
 *
 * - shop: Laravel with its own compose and HTTPS, running.
 * - blog: WordPress, stopped.
 * - landing: Vite with a compose Dockyard generated, running.
 * - Add-ons: PostgreSQL main-db and Mailpit mail running, Redis cache
 *   stopped.
 *
 * The project folders live in ~/Code of a throwaway home, so the screens
 * show `~/Code/shop` instead of a temporary path. Used by the test case of
 * tests/Screenshots.
 *
 * @mixin TestCase
 */
trait DemoData
{
    /** The moment every screenshot is taken at, so relative times read the same. */
    protected const DEMO_NOW = '2026-12-09 10:30:00';

    /**
     * Seed the demo installation, in $locale.
     */
    protected function seedDemoData(string $locale): void
    {
        $this->travelTo(self::DEMO_NOW);
        $this->withVite();
        Http::fake(['*' => Http::response('', 200)]);
        $this->fakeDocker(['dockyard' => ['caddy' => 'running']]);

        app(Settings::class)->update(['locale' => $locale]);
        app()->setLocale($locale);

        $this->installCa();
        $this->installApplications('Visual Studio Code', 'iTerm', 'TablePlus');

        $dockyard = app(Dockyard::class);

        $dockyard->link($this->demoFolder('shop', [
            'compose.yaml' => $this->routableCompose(alias: 'shop'),
            'composer.json' => '{"require":{"laravel/framework":"^12.0"}}',
            'artisan' => '',
        ]), https: true);
        $this->installCertificate('shop');

        $dockyard->link($this->demoFolder('blog', [
            'compose.yaml' => $this->routableCompose(alias: 'blog'),
            'wp-config.php' => '<?php',
        ]), https: false);

        $landing = $this->demoFolder('landing', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);
        $dockyard->link($landing, compose: $dockyard->draftCompose($landing, 'landing'), https: false);

        // A fixed password, or the connection screens would change on every capture.
        $dockyard->createAddon(AddonType::Postgres, 'main-db', ports: [], credentials: ['password' => 'demo-password']);
        $dockyard->createAddon(AddonType::Redis, 'cache', ports: [], credentials: ['password' => 'demo-password']);
        $dockyard->createAddon(AddonType::Mailpit, 'mail', ports: []);

        foreach (['shop', 'blog', 'landing'] as $slug) {
            $thumbnail = app(Paths::class)->thumbnail($slug);
            File::ensureDirectoryExists(dirname($thumbnail));
            File::copy(base_path("tests/Fixtures/thumbnails/{$slug}.jpg"), $thumbnail);
            touch($thumbnail, now()->getTimestamp());
        }

        $this->fakeDocker($this->demoContainers());
        app(Docker::class)->forgetCache();

        // What the supervisor would publish: the sites of the running projects answer.
        $reachable = ['reachable' => true, 'status' => 200, 'error' => null];
        $this->recordSiteChecks(['shop' => $reachable, 'landing' => $reachable]);
    }

    /**
     * The running containers of the demo installation, by Compose project
     * and service.
     *
     * @return array<string, array<string, string>>
     */
    protected function demoContainers(): array
    {
        $project = fn (string $slug) => Project::query()->where('slug', $slug)->firstOrFail()->composeProjectName();
        $addon = fn (string $key) => Addon::composeProjectNameFor($key);

        return [
            'dockyard' => ['caddy' => 'running'],
            $project('shop') => ['web' => 'running'],
            $project('landing') => ['app' => 'running'],
            $addon('main-db') => ['postgres' => 'running'],
            $addon('mail') => ['mailpit' => 'running'],
        ];
    }

    /**
     * A project folder in ~/Code of the demo home, with $files.
     *
     * @param  array<string, string>  $files
     */
    protected function demoFolder(string $name, array $files): string
    {
        $home = $this->demoHome();
        $path = "{$home}/Code/{$name}";

        foreach ($files as $file => $contents) {
            File::ensureDirectoryExists(dirname("{$path}/{$file}"));
            File::put("{$path}/{$file}", $contents);
        }

        return $path;
    }

    /**
     * The throwaway home the screens shorten to `~`, removed after the test.
     */
    protected function demoHome(): string
    {
        static $homes = [];

        $id = spl_object_id($this);

        if (! isset($homes[$id])) {
            $home = sys_get_temp_dir().'/dockyard-demo-'.bin2hex(random_bytes(4));
            File::ensureDirectoryExists($home);
            $homes[$id] = (string) realpath($home);

            (new ReflectionProperty(PathMask::class, 'home'))->setValue(null, $homes[$id]);

            $this->beforeApplicationDestroyed(function () use ($id, &$homes): void {
                File::deleteDirectory($homes[$id]);
                (new ReflectionProperty(PathMask::class, 'home'))->setValue(null, null);
                unset($homes[$id]);
            });
        }

        return $homes[$id];
    }
}
