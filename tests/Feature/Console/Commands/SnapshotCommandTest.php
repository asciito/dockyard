<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

const SNAPSHOT_JPEG = "\xFF\xD8\xFF\xE0 a jpeg";

/**
 * What the snapshot script prints: one JSON line per site.
 *
 * @param  array<string, array{image?: string, error?: string}>  $captures  by site name
 */
function snapshotPrinted(array $captures): string
{
    return collect($captures)->map(fn (array $capture, string $name) => json_encode(['name' => $name, ...$capture])."\n")->implode('');
}

/**
 * The jobs the snapshot script was given, one per run.
 *
 * @return list<array{router: string, forwards: list<string>, sites: list<array{name: string, url: string, forwards: list<string>}>}>
 */
function snapshotJobs(): array
{
    $jobs = [];

    // assertDidntRun() passes every recorded process to the closure;
    // assertRan() stops at the first one it accepts.
    Process::assertDidntRun(function (PendingProcess $process) use (&$jobs) {
        $command = (array) $process->command;
        $script = array_search('/opt/snapshot/snapshot.mjs', $command, true);

        if ($script !== false) {
            $jobs[] = json_decode($command[$script + 1], true);
        }

        return false;
    });

    return $jobs;
}

beforeEach(function () {
    $this->fakeDocker(results: [
        "*'-T' 'snapshot'*" => Process::result(snapshotPrinted(['shop' => ['image' => base64_encode(SNAPSHOT_JPEG)]]), 'Captured http://shop.localhost (HTTP 200)'),
    ]);
});

test('snapshot captures nothing while the router answers for the app', function () {
    $this->linked('shop');
    Http::fake(['*' => Http::response('down', 502, ['X-Dockyard-Error' => '502'])]);

    $this->artisan('dockyard:snapshot', ['slug' => 'shop'])->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('snapshot', (array) $p->command, true));
});

test('snapshot captures through the router port while the app answers, even with an error page', function () {
    $this->linked('shop');
    app(Dockyard::class)->updateSettings(['http_port' => 8080]);
    Http::fake(['*' => Http::response('Whoops', 500)]);

    $this->artisan('dockyard:snapshot', ['slug' => 'shop'])->assertSuccessful();

    $this->assertComposeRan('dockyard', ['--profile', 'tools', 'build', 'snapshot']);
    expect(snapshotJobs())->toBe([[
        'router' => 'dockyard-caddy',
        'forwards' => ['8080:80', '443:443'],
        'sites' => [['name' => 'shop', 'url' => 'http://shop.localhost:8080', 'forwards' => []]],
    ]]);
});

test('snapshot saves the image the container prints, readable by the user only', function () {
    $this->linked('shop');
    Http::fake(['*' => Http::response('<h1>Shop</h1>')]);

    $this->artisan('dockyard:snapshot', ['slug' => 'shop'])->assertSuccessful();

    $thumbnail = app(Paths::class)->thumbnail('shop');
    expect(file_get_contents($thumbnail))->toBe(SNAPSHOT_JPEG);
    expect(fileperms($thumbnail) & 0777)->toBe(0600);
    expect(glob(dirname($thumbnail).'/*.tmp'))->toBe([]);
});

test('a capture that prints no jpeg keeps the old thumbnail', function (string $printed) {
    $this->linked('shop');
    Http::fake(['*' => Http::response('<h1>Shop</h1>')]);
    $thumbnail = app(Paths::class)->thumbnail('shop');
    file_put_contents($thumbnail, 'old');
    $this->fakeDocker(results: ["*'-T' 'snapshot'*" => Process::result($printed)]);

    $this->artisan('dockyard:snapshot', ['slug' => 'shop'])
        ->expectsOutputToContain('the capture did not return a JPEG image')
        ->assertFailed();

    expect(file_get_contents($thumbnail))->toBe('old');
})->with([
    'nothing' => '',
    'not json' => 'Error: page crashed',
    'not base64' => fn () => snapshotPrinted(['shop' => ['image' => 'not base64!']]),
    'another image' => fn () => snapshotPrinted(['shop' => ['image' => base64_encode("\x89PNG\r\n")]]),
]);

test('a capture that fails in the browser reports why and keeps the old thumbnail', function () {
    $this->linked('shop');
    Http::fake(['*' => Http::response('<h1>Shop</h1>')]);
    $thumbnail = app(Paths::class)->thumbnail('shop');
    file_put_contents($thumbnail, 'old');
    $this->fakeDocker(results: ["*'-T' 'snapshot'*" => Process::result(snapshotPrinted(['shop' => ['error' => 'page.goto: Timeout 20000ms exceeded.']]))]);

    $this->artisan('dockyard:snapshot', ['slug' => 'shop'])
        ->expectsOutputToContain('page.goto: Timeout 20000ms exceeded.')
        ->assertFailed();

    expect(file_get_contents($thumbnail))->toBe('old');
});

test('snapshot forwards the vite dev server of a laravel project', function () {
    $dockyard = app(Dockyard::class);
    $path = $this->projectFolder('shop', ['composer.json' => '{"require":{"laravel/framework":"^12.0"}}', 'vite.config.js' => '']);
    $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);
    Http::fake(['*' => Http::response('<h1>Shop</h1>')]);

    $this->artisan('dockyard:snapshot', ['slug' => 'shop'])->assertSuccessful();

    expect(snapshotJobs()[0]['sites'])->toBe([['name' => 'shop', 'url' => 'http://shop.localhost', 'forwards' => ['15173:shop-vite:15173']]]);
});

test('snapshot --all captures every due project in one browser run and saves the others when one fails', function () {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running'], 'blog' => ['web' => 'running'], 'docs' => ['web' => 'exited']],
        results: ["*'-T' 'snapshot'*" => Process::result(snapshotPrinted([
            'blog' => ['error' => 'net::ERR_CONNECTION_RESET'],
            'shop' => ['image' => base64_encode(SNAPSHOT_JPEG)],
        ]))],
    );
    $this->linked('shop');
    $this->linked('blog');
    $this->linked('docs');
    $paths = app(Paths::class);
    file_put_contents($paths->thumbnail('blog'), 'old');
    Http::fake(['*' => Http::response('<h1>Up</h1>')]);

    $this->artisan('dockyard:snapshot', ['--all' => true])
        ->expectsOutputToContain('docs: not running, skipped')
        ->expectsOutputToContain('shop: captured')
        ->expectsOutputToContain('blog: failed, net::ERR_CONNECTION_RESET')
        ->expectsOutputToContain('Some thumbnails could not be captured: blog.')
        ->assertFailed();

    expect(array_column(snapshotJobs()[0]['sites'], 'name'))->toEqualCanonicalizing(['shop', 'blog']);
    expect(snapshotJobs())->toHaveCount(1);
    expect(file_get_contents($paths->thumbnail('shop')))->toBe(SNAPSHOT_JPEG);
    expect(file_get_contents($paths->thumbnail('blog')))->toBe('old');
});

test('snapshot --all skips a project whose site does not answer and captures the others', function () {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running'], 'blog' => ['web' => 'running']],
        results: ["*'-T' 'snapshot'*" => Process::result(snapshotPrinted(['shop' => ['image' => base64_encode(SNAPSHOT_JPEG)]]))],
    );
    $this->linked('shop');
    $this->linked('blog');
    Http::fake([
        'blog.localhost*' => Http::response('down', 502, ['X-Dockyard-Error' => '502']),
        '*' => Http::response('<h1>Up</h1>'),
    ]);

    $this->artisan('dockyard:snapshot', ['--all' => true])
        ->expectsOutputToContain('blog: not reachable, skipped')
        ->expectsOutputToContain('shop: captured')
        ->assertSuccessful();

    expect(array_column(snapshotJobs()[0]['sites'], 'name'))->toBe(['shop']);
});

test('snapshot --all leaves out a project whose capture is already under way', function () {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running'], 'blog' => ['web' => 'running']],
        results: ["*'-T' 'snapshot'*" => Process::result(snapshotPrinted(['shop' => ['image' => base64_encode(SNAPSHOT_JPEG)]]))],
    );
    $this->linked('shop');
    $this->linked('blog');
    Http::fake(['*' => Http::response('<h1>Up</h1>')]);
    $busy = FileLock::acquire(app(Paths::class)->thumbnailLock('blog'));

    $this->artisan('dockyard:snapshot', ['--all' => true])
        ->expectsOutputToContain('A thumbnail of blog is already being captured.')
        ->expectsOutputToContain('shop: captured')
        ->assertSuccessful();

    expect(array_column(snapshotJobs()[0]['sites'], 'name'))->toBe(['shop']);
    $busy->release();
});

test('snapshot --all --stale captures only the projects whose thumbnail is old or missing', function () {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running'], 'blog' => ['web' => 'running'], 'docs' => ['web' => 'running']],
        results: ["*'-T' 'snapshot'*" => Process::result(snapshotPrinted(['docs' => ['image' => base64_encode(SNAPSHOT_JPEG)], 'blog' => ['image' => base64_encode(SNAPSHOT_JPEG)]]))],
    );
    $this->linked('shop');
    $this->linked('blog');
    $this->linked('docs');
    $paths = app(Paths::class);
    file_put_contents($paths->thumbnail('shop'), 'fresh');
    file_put_contents($paths->thumbnail('blog'), 'old');
    touch($paths->thumbnail('blog'), now()->subHour()->getTimestamp());
    Http::fake(['*' => Http::response('<h1>Up</h1>')]);

    $this->artisan('dockyard:snapshot', ['--all' => true, '--stale' => true, '--operation' => 'thumbnails'])->assertSuccessful();

    expect(array_column(snapshotJobs()[0]['sites'], 'name'))->toEqualCanonicalizing(['blog', 'docs'])
        ->and(file_get_contents($paths->thumbnail('shop')))->toBe('fresh')
        ->and(file_get_contents($paths->thumbnail('blog')))->toBe(SNAPSHOT_JPEG);
});

test('snapshot --all without --stale captures the fresh ones too', function () {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running']],
        results: ["*'-T' 'snapshot'*" => Process::result(snapshotPrinted(['shop' => ['image' => base64_encode(SNAPSHOT_JPEG)]]))],
    );
    $this->linked('shop');
    file_put_contents(app(Paths::class)->thumbnail('shop'), 'fresh');
    Http::fake(['*' => Http::response('<h1>Up</h1>')]);

    $this->artisan('dockyard:snapshot', ['--all' => true])->assertSuccessful();

    expect(array_column(snapshotJobs()[0]['sites'], 'name'))->toBe(['shop']);
});

test('snapshot --stale of one project says its thumbnail is up to date and captures nothing', function () {
    $this->linked('shop');
    file_put_contents(app(Paths::class)->thumbnail('shop'), 'fresh');

    $this->artisan('dockyard:snapshot', ['slug' => 'shop', '--stale' => true])
        ->expectsOutputToContain('The thumbnail of shop is up to date.')
        ->assertSuccessful();

    expect(snapshotJobs())->toBe([])
        ->and(file_get_contents(app(Paths::class)->thumbnail('shop')))->toBe('fresh');
});

test('snapshot captures nothing while the app captures that thumbnail', function () {
    $this->linked('shop');
    Http::fake(['*' => Http::response('<h1>Shop</h1>')]);
    $this->startOperation(OperationKey::thumbnail('shop'));

    $this->artisan('dockyard:snapshot', ['slug' => 'shop'])
        ->expectsOutputToContain('Dockyard is already working on the thumbnail of shop. Try again when it finishes.')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('snapshot', (array) $p->command, true));
});

test('snapshot --all captures nothing while the app updates the thumbnails', function () {
    $this->linked('shop');
    Http::fake(['*' => Http::response('<h1>Shop</h1>')]);
    $this->startOperation(OperationKey::thumbnails());

    $this->artisan('dockyard:snapshot', ['--all' => true])
        ->expectsOutputToContain('Dockyard is already working on the thumbnails. Try again when it finishes.')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('snapshot', (array) $p->command, true));
});
