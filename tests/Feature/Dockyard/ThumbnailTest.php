<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Support\Paths;

beforeEach(function () {
    $this->fakeDocker();
});

test('a project without a thumbnail is stale', function () {
    $project = $this->linked('shop');

    expect(app(Dockyard::class)->thumbnailIsStale($project))->toBeTrue();
});

test('a fresh thumbnail is not stale', function () {
    $project = $this->linked('shop');
    file_put_contents(app(Paths::class)->thumbnail('shop'), 'jpeg');

    expect(app(Dockyard::class)->thumbnailIsStale($project))->toBeFalse();
});

test('a thumbnail goes stale once the interval passes', function () {
    $project = $this->linked('shop');
    app(Dockyard::class)->updateSettings(['thumbnail_interval' => 10]);
    file_put_contents(app(Paths::class)->thumbnail('shop'), 'jpeg');

    $this->travel(11)->minutes();

    expect(app(Dockyard::class)->thumbnailIsStale($project))->toBeTrue();
});

test('thumbnails never go stale when the interval is zero', function () {
    $project = $this->linked('shop');
    app(Dockyard::class)->updateSettings(['thumbnail_interval' => 0]);

    expect(app(Dockyard::class)->thumbnailIsStale($project))->toBeFalse();
});
