<?php

use App\Desktop\Supervision\SiteCheckSchedule;
use App\Dockyard\Dockyard;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

/**
 * Process results, for fakeDocker(), of `dockyard:probe`: it prints what
 * $printed holds when it runs, by slug, each site answering as `true`
 * (reachable, 200) or not as `false` (the connection failed).
 *
 * @param  ArrayObject<string, bool>  $printed
 */
function siteProbes(ArrayObject $printed): array
{
    return test()->siteProbeResults(fn () => collect($printed->getArrayCopy())->map(fn (bool $answers) => $answers
        ? ['reachable' => true, 'status' => 200, 'error' => null]
        : ['reachable' => false, 'status' => null, 'error' => ['template' => 'The site did not answer: :reason', 'parameters' => ['reason' => 'attempt '.uniqid()]]])->all());
}

function isSiteProbe(PendingProcess $process): bool
{
    return in_array('dockyard:probe', (array) $process->command, true);
}

/**
 * Whether $process is `dockyard:probe` for exactly the sites of $slugs.
 *
 * @param  list<string>  $slugs
 */
function isSiteProbeOf(PendingProcess $process, array $slugs): bool
{
    $command = (array) $process->command;
    $position = array_search('dockyard:probe', $command, true);

    return $position !== false && array_slice($command, $position + 1) === ['--', ...$slugs];
}

/**
 * Tick the schedule twice: one tick starts the batch, the next collects it.
 */
function checkSites(SiteCheckSchedule $schedule): void
{
    $schedule->tick(publishing: true);
    $schedule->tick(publishing: true);
}

beforeEach(function () {
    $this->freezeTime();
    $this->printed = new ArrayObject(['shop' => true]);
    $this->fakeDocker(results: siteProbes($this->printed));
    $this->project = $this->linked('shop');
    $this->publishDockerStatus(['shop' => ['web' => 'running']]);
    Http::fake();
});

test('checks the site of a project as soon as it runs and publishes the result, without requesting it', function () {
    $schedule = app(SiteCheckSchedule::class);

    checkSites($schedule);

    Process::assertRanTimes(fn (PendingProcess $process) => isSiteProbeOf($process, ['shop']), 1);
    expect(app(Dockyard::class)->siteCheck($this->project))->toMatchArray(['reachable' => true, 'status' => 200, 'failed' => false]);
    Http::assertNothingSent();
});

test('checks a site that answers every 30 seconds', function () {
    $schedule = app(SiteCheckSchedule::class);
    checkSites($schedule);

    $this->travel(29)->seconds();
    checkSites($schedule);
    Process::assertRanTimes(isSiteProbe(...), 1);

    $this->travel(1)->seconds();
    checkSites($schedule);
    Process::assertRanTimes(isSiteProbe(...), 2);
});

test('checks a site that does not answer every 5 seconds, and every 30 once it has not answered for two minutes', function () {
    $this->printed['shop'] = false;
    $schedule = app(SiteCheckSchedule::class);
    checkSites($schedule);

    $this->travel(4)->seconds();
    checkSites($schedule);
    Process::assertRanTimes(isSiteProbe(...), 1);

    $this->travel(1)->seconds();
    checkSites($schedule);
    Process::assertRanTimes(isSiteProbe(...), 2);

    for ($elapsed = 10; $elapsed <= 115; $elapsed += 5) {
        $this->travel(5)->seconds();
        checkSites($schedule);
    }
    Process::assertRanTimes(isSiteProbe(...), 24);

    $this->travel(5)->seconds();
    checkSites($schedule);
    Process::assertRanTimes(isSiteProbe(...), 24);

    $this->travel(25)->seconds();
    checkSites($schedule);
    Process::assertRanTimes(isSiteProbe(...), 25);
});

test('one batch at a time, and one that runs past its deadline counts as not checked', function () {
    $this->fakeDocker(results: ["*'dockyard:probe'*" => Process::describe()->iterations(1000)]);
    $schedule = app(SiteCheckSchedule::class);
    checkSites($schedule);

    $this->travel(9)->seconds();
    checkSites($schedule);
    Process::assertRanTimes(isSiteProbe(...), 1);
    expect(app(Dockyard::class)->siteCheck($this->project))->toBeNull();

    $this->travel(1)->seconds();
    $schedule->tick(publishing: true);

    expect(app(Dockyard::class)->siteCheck($this->project))->toMatchArray(['reachable' => false, 'failed' => true]);
});

test('a probe that fails counts as not checked', function () {
    $this->fakeDocker(results: ["*'dockyard:probe'*" => Process::result(errorOutput: 'Dockyard cannot read its database', exitCode: 1)]);

    checkSites(app(SiteCheckSchedule::class));

    expect(app(Dockyard::class)->siteCheck($this->project))->toMatchArray(['reachable' => false, 'failed' => true]);
});

test('the same result with another error text writes nothing', function () {
    $this->printed['shop'] = false;
    $schedule = app(SiteCheckSchedule::class);
    checkSites($schedule);
    $before = file_get_contents(app(Paths::class)->siteChecks());

    $this->travel(5)->seconds();
    checkSites($schedule);

    Process::assertRanTimes(isSiteProbe(...), 2);
    expect(file_get_contents(app(Paths::class)->siteChecks()))->toBe($before);
});

test('the check of a project that stops is deleted, and so is every check while Docker does not answer', function (Closure $arrange) {
    $schedule = app(SiteCheckSchedule::class);
    checkSites($schedule);

    $arrange();
    $this->travel(30)->seconds();
    checkSites($schedule);

    Process::assertRanTimes(isSiteProbe(...), 1);
    expect(app(Dockyard::class)->siteCheck($this->project))->toBeNull();
})->with([
    'the project stopped' => fn () => test()->publishDockerStatus(['shop' => ['web' => 'exited']]),
    'Docker does not answer' => fn () => test()->publishDockerStatus(available: false),
]);

test('a project that starts again is checked at once', function () {
    $schedule = app(SiteCheckSchedule::class);
    checkSites($schedule);
    $this->publishDockerStatus(['shop' => ['web' => 'exited']]);
    $this->travel(1)->seconds();
    checkSites($schedule);

    $this->publishDockerStatus(['shop' => ['web' => 'running']]);
    $this->travel(1)->seconds();
    checkSites($schedule);

    Process::assertRanTimes(isSiteProbe(...), 2);
});

test('a supervisor that does not publish the Docker status checks nothing', function () {
    app(SiteCheckSchedule::class)->tick(publishing: false);

    Process::assertDidntRun(isSiteProbe(...));
});
