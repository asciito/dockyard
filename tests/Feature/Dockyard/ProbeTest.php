<?php

use App\Dockyard\Dockyard;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->fakeDocker();
});

test('probe reports a rendering site as reachable', function () {
    $project = $this->linked('shop');
    Http::fake(['http://shop.localhost' => Http::response('<h1>Shop</h1>')]);

    expect(app(Dockyard::class)->probe($project))->toBe(['reachable' => true, 'status' => 200, 'error' => null]);
});

test('probe tells app answers from router errors and connection failures', function (Closure $response, array $probe) {
    $project = $this->linked('shop');
    Http::fake(['*' => $response()]);

    $result = app(Dockyard::class)->probe($project);

    expect([...$result, 'error' => $result['error']?->english()])->toBe($probe);
})->with([
    'an app error page is reachable' => [
        fn () => Http::response('Whoops, the app failed', 500),
        ['reachable' => true, 'status' => 500, 'error' => null],
    ],
    'a router error is not' => [
        fn () => Http::response('Dockyard: shop is not running.', 502, ['X-Dockyard-Error' => '502']),
        ['reachable' => false, 'status' => 502, 'error' => 'The Dockyard router answered 502: the app did not respond.'],
    ],
    'a refused connection is not' => [
        fn () => Http::failedConnection('Connection refused'),
        ['reachable' => false, 'status' => null, 'error' => 'The site did not answer: Connection refused'],
    ],
]);

test('url includes the router port when it is not the default', function () {
    $project = $this->linked('shop');
    app(Dockyard::class)->updateSettings(['http_port' => 8080]);

    expect(app(Dockyard::class)->url($project))->toBe('http://shop.localhost:8080');
});

test('probe goes through the router port', function () {
    $project = $this->linked('shop');
    app(Dockyard::class)->updateSettings(['http_port' => 8080]);
    Http::fake();

    app(Dockyard::class)->probe($project);

    Http::assertSent(fn (Request $request) => $request->url() === 'http://shop.localhost:8080');
});

test('probe does not follow a redirect the app answers with', function () {
    $project = $this->linked('shop');
    Http::fake([
        'http://shop.localhost' => Http::response('', 302, ['Location' => 'http://10.0.0.1/admin']),
        '*' => Http::response('admin panel'),
    ]);

    expect(app(Dockyard::class)->probe($project))->toBe(['reachable' => true, 'status' => 302, 'error' => null]);

    Http::assertSentCount(1);
});

test('probeMany asks every site at once and reports each as probe does', function () {
    $shop = $this->linked('shop');
    $blog = $this->linked('blog');
    $docs = $this->linked('docs');
    Http::fake([
        'http://shop.localhost' => Http::response('<h1>Shop</h1>'),
        'http://blog.localhost' => Http::response('Dockyard: blog is not running.', 502, ['X-Dockyard-Error' => '502']),
        'http://docs.localhost' => Http::failedConnection('Connection refused'),
    ]);

    $probes = collect(app(Dockyard::class)->probeMany([$shop, $blog, $docs]))
        ->map(fn (array $probe) => [...$probe, 'error' => $probe['error']?->english()])
        ->all();

    expect($probes)->toBe([
        'shop' => ['reachable' => true, 'status' => 200, 'error' => null],
        'blog' => ['reachable' => false, 'status' => 502, 'error' => 'The Dockyard router answered 502: the app did not respond.'],
        'docs' => ['reachable' => false, 'status' => null, 'error' => 'The site did not answer: Connection refused'],
    ]);
});

test('probeMany does not follow a redirect the app answers with', function () {
    $project = $this->linked('shop');
    Http::fake([
        'http://shop.localhost' => Http::response('', 302, ['Location' => 'http://10.0.0.1/admin']),
        '*' => Http::response('admin panel'),
    ]);

    expect(app(Dockyard::class)->probeMany([$project]))->toBe(['shop' => ['reachable' => true, 'status' => 302, 'error' => null]]);

    Http::assertSentCount(1);
});

test('probeMany sends nothing without projects', function () {
    Http::fake();

    expect(app(Dockyard::class)->probeMany([]))->toBe([]);

    Http::assertNothingSent();
});
