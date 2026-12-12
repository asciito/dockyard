<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
    $this->linked('shop');
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    $this->fakeDocker(results: ["*'volume' 'ls'*" => Process::result($this->dockerVolumeLsOutput([
        'dockyard-addon-cache-data' => ['com.docker.compose.project' => 'dockyard-addon-cache', 'com.docker.compose.volume' => 'data'],
        'dockyard-addon-old-data' => ['com.docker.compose.project' => 'dockyard-addon-old', 'com.docker.compose.volume' => 'data'],
        'shop_node_modules' => ['com.docker.compose.project' => 'shop', 'dev.dockyard.generated' => 'true'],
        'blog_node_modules' => ['com.docker.compose.project' => 'blog', 'dev.dockyard.generated' => 'true'],
        'mine_data' => ['com.docker.compose.project' => 'mine'],
        '4f1e2d3c' => [],
    ]))]);
});

test('only the volumes of add-ons and generated projects that are gone are left over', function () {
    expect(app(Dockyard::class)->leftoverVolumes())->toBe([
        ['name' => 'blog_node_modules', 'kind' => 'project', 'owner' => 'blog'],
        ['name' => 'dockyard-addon-old-data', 'kind' => 'addon', 'owner' => 'old'],
    ]);
});

test('a volume that is not left over is never deleted', function (string $volume) {
    expect(fn () => app(Dockyard::class)->removeLeftoverVolumes(['blog_node_modules', $volume]))
        ->toThrow(DockyardException::class, "These are not volumes left over by Dockyard: {$volume}.");

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('rm', (array) $p->command, true));
})->with([
    'a registered add-on' => 'dockyard-addon-cache-data',
    'a registered project' => 'shop_node_modules',
    'the user\'s own' => 'mine_data',
]);

test('a volume a container still uses is reported and the rest are deleted', function () {
    $this->fakeDocker(results: [
        "*'volume' 'ls'*" => Process::result($this->dockerVolumeLsOutput(['blog_node_modules' => ['com.docker.compose.project' => 'blog', 'dev.dockyard.generated' => 'true'], 'dockyard-addon-old-data' => ['com.docker.compose.project' => 'dockyard-addon-old']])),
        "*'rm' 'blog_node_modules'*" => Process::result(errorOutput: 'volume is in use', exitCode: 1),
    ]);

    expect(fn () => app(Dockyard::class)->removeLeftoverVolumes(['blog_node_modules', 'dockyard-addon-old-data']))
        ->toThrow(DockyardException::class, 'Could not delete blog_node_modules.');

    Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, -3) === ['volume', 'rm', 'dockyard-addon-old-data']);
});

test('a label whose value has a comma does not make the user\'s volume a leftover', function (array $labels) {
    $this->fakeDocker(results: ["*'volume' 'ls'*" => function (PendingProcess $process) use ($labels) {
        $format = (string) end($process->command);

        if ($format === '{{.Name}}\t{{.Labels}}') {
            return Process::result('mine_data	'.implode(',', array_map(
                fn (string $key, string $value) => "{$key}={$value}", array_keys($labels), $labels,
            )));
        }

        return Process::result($this->dockerVolumeLsOutput(['mine_data' => $labels]));
    }]);

    expect(app(Dockyard::class)->leftoverVolumes())->toBe([]);

    expect(fn () => app(Dockyard::class)->removeLeftoverVolumes(['mine_data']))
        ->toThrow(DockyardException::class, 'These are not volumes left over by Dockyard: mine_data.');

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('rm', (array) $p->command, true));
})->with([
    'as an add-on' => [['com.docker.compose.project' => 'mine', 'com.example.note' => 'x,com.docker.compose.project=dockyard-addon-zzz']],
    'as a generated project' => [['com.docker.compose.project' => 'mine', 'com.example.note' => 'x,dev.dockyard.generated=true,com.docker.compose.project=gone']],
]);

test('a listing line that is not json or has no name is left out, not guessed', function () {
    $this->fakeDocker(results: ["*'volume' 'ls'*" => Process::result(implode("\n", [
        "orphan\tcom.docker.compose.project=dockyard-addon-zzz",
        json_encode(['ComposeProject' => 'dockyard-addon-zzz', 'Generated' => '']),
        json_encode(['Name' => '', 'ComposeProject' => 'dockyard-addon-zzz', 'Generated' => '']),
        $this->dockerVolumeLsOutput(['dockyard-addon-old-data' => ['com.docker.compose.project' => 'dockyard-addon-old']]),
    ]))]);

    expect(app(Dockyard::class)->leftoverVolumes())->toBe([
        ['name' => 'dockyard-addon-old-data', 'kind' => 'addon', 'owner' => 'old'],
    ]);
});
