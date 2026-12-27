<?php

use App\Dockyard\Compose\ComposeFallbackReader;
use App\Dockyard\Compose\ComposeInspector;
use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Compose\ComposeTemplate;
use App\Dockyard\Compose\NodeServices;
use App\Dockyard\Detection\ProjectDetector;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Stubs;

/**
 * A compose file as the drafts leave it, with one Node service: $changes
 * replace its keys, and a null one takes it out.
 *
 * @param  array<string, mixed>  $changes
 * @param  array<string, mixed>|null  $volume
 */
function nodeReport(array $changes = [], ?array $volume = null): ComposeReport
{
    $service = array_filter([
        'image' => 'node:24.23.0-alpine',
        'command' => 'sh -c "npm install && exec npm run dev"',
        'volumes' => ['.:/app', 'node_modules:/app/node_modules'],
        ...$changes,
    ], fn (mixed $value) => $value !== null);

    return (new ComposeInspector('dockyard'))->inspectModel('/shop', '/composes/shop.yml', ['services' => ['vite' => $service], 'volumes' => ['node_modules' => $volume]]);
}

/**
 * The table of Node images with only $series. A function because PHP turns
 * a numeric series written as a literal key into an integer.
 *
 * @return array<string, string>
 */
function nodeImage(string $series): array
{
    return [$series => "node:{$series}.0.0-alpine"];
}

test('the node service of every draft can run as the user of this Mac', function (array $files, string $service, ?string $command) {
    $path = $this->projectFolder('shop', $files);
    $templates = new ComposeTemplate(new Stubs(new Paths('/no-dockyard-home'), dirname(__DIR__, 4).'/stubs'), [
        'php' => ['8.4' => 'php:1.0.0'],
        'wordpress' => 'wp:1.0.0',
        'node' => nodeImage('22'),
    ]);
    $draft = (new ComposeFallbackReader)->readContents($templates->render((new ProjectDetector)->detect($path), $path));

    $services = NodeServices::runnableAsHost((new ComposeInspector('dockyard'))->inspectModel($path, 'shop.yml', $draft));

    expect($services)->toBe([$service => ['image' => 'node:22.0.0-alpine', 'command' => $command === null ? null : ['sh', '-c', $command]]]);
})->with([
    'laravel with npm' => [['composer.json' => '{"require":{"laravel/framework":"^12"}}', 'vite.config.js' => ''], 'vite', null],
    'laravel with pnpm' => [['composer.json' => '{"require":{"laravel/framework":"^12"}}', 'vite.config.js' => '', 'pnpm-lock.yaml' => ''], 'vite', 'corepack enable --install-directory /tmp && export PATH=/tmp:$$PATH && pnpm install && exec pnpm run dev'],
    'laravel with yarn' => [['composer.json' => '{"require":{"laravel/framework":"^12"}}', 'vite.config.js' => '', 'yarn.lock' => ''], 'vite', 'corepack enable --install-directory /tmp && export PATH=/tmp:$$PATH && yarn install && exec yarn dev'],
    'vite with npm' => [['package.json' => '{"devDependencies":{"vite":"^6"}}'], 'app', null],
    'vite with pnpm' => [['package.json' => '{"devDependencies":{"vite":"^6"}}', 'pnpm-lock.yaml' => ''], 'app', 'corepack enable --install-directory /tmp && export PATH=/tmp:$$PATH && pnpm install && pnpm run dev --host 0.0.0.0 --port 5173'],
    'vite with yarn' => [['package.json' => '{"devDependencies":{"vite":"^6"}}', 'yarn.lock' => ''], 'app', 'corepack enable --install-directory /tmp && export PATH=/tmp:$$PATH && yarn install && yarn dev --host 0.0.0.0 --port 5173'],
]);

test('a draft of an earlier version, whose vite ignored its options, gets them', function (string $dev) {
    $services = NodeServices::runnableAsHost(nodeReport(['command' => "sh -c \"corepack enable && {$dev} -- --host 0.0.0.0 --port 5173\""]));

    expect($services['vite']['command'][2])->toEndWith("{$dev} --host 0.0.0.0 --port 5173");
})->with(['pnpm install && pnpm run dev', 'yarn install && yarn dev']);

test('a draft is recognized as compose resolves it', function () {
    $report = nodeReport([
        'command' => ['sh', '-c', 'npm install && exec npm run dev'],
        'entrypoint' => null,
        'volumes' => [['type' => 'bind', 'source' => '/shop', 'target' => '/app'], ['type' => 'volume', 'source' => 'node_modules', 'target' => '/app/node_modules']],
    ]);

    expect(NodeServices::runnableAsHost($report))->toHaveKey('vite');
});

test('a service that may need root, or already has a user, is left as it is', function (array $changes) {
    expect(NodeServices::runnableAsHost(nodeReport()))->toHaveKey('vite')
        ->and(NodeServices::runnableAsHost(nodeReport($changes)))->toBe([]);
})->with([
    'a command that installs programs' => [['command' => 'sh -c "apk add git && npm install && exec npm run dev"']],
    'a global install' => [['command' => ['sh', '-c', 'npm install -g vite && npm install && exec npm run dev']]],
    'the command of the image' => [['command' => null]],
    'its own user' => [['user' => 'node']],
    'its own entrypoint' => [['entrypoint' => ['/start.sh']]],
    'an image it builds' => [['image' => null, 'build' => ['context' => '.']]],
    'another image' => [['image' => 'shop/node:24']],
    'no volume for node_modules' => [['volumes' => ['.:/app']]],
]);

test('a volume that belongs to someone else is left as it is', function () {
    expect(NodeServices::runnableAsHost(nodeReport(volume: ['external' => true])))->toBe([]);
});

test('the user\'s custom override decides when it changes what the service runs', function (mixed $custom, bool $runs) {
    expect(NodeServices::runnableAsHost(nodeReport(), ['vite' => $custom]) !== [])->toBe($runs);
})->with([
    'its command' => [['command' => 'sh -c "apk add git && npm run dev"'], false],
    'its user' => [['user' => 'root'], false],
    'its image' => [['image' => 'shop/node'], false],
    'something else' => [['environment' => ['FOO' => 'bar']], true],
]);
