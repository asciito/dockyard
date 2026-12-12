<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->fakeDocker();
});

test('probe prints whether each registered site answers, as JSON by slug', function () {
    $this->linked('shop');
    $this->linked('blog');
    Http::fake([
        'http://shop.localhost' => Http::response('<h1>Shop</h1>'),
        'http://blog.localhost' => Http::failedConnection('Connection refused'),
    ]);

    $exitCode = Artisan::call('dockyard:probe', ['slugs' => ['shop', 'blog', 'gone']]);

    expect($exitCode)->toBe(0)
        ->and(json_decode(Artisan::output(), true))->toBe([
            'blog' => [
                'reachable' => false,
                'status' => null,
                'error' => ['template' => 'The site did not answer: :reason', 'parameters' => ['reason' => 'Connection refused']],
            ],
            'shop' => ['reachable' => true, 'status' => 200, 'error' => null],
        ]);
});
