<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Projects\SiteChecks;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;

beforeEach(function () {
    $this->fakeDocker();
});

test('a site check is current only while the supervisor holds the Docker status lock', function () {
    $project = $this->linked('shop');
    app(SiteChecks::class)->record(['shop' => ['reachable' => true, 'status' => 200, 'error' => null]]);
    expect(app(Dockyard::class)->siteCheck($project))->toBeNull();

    $this->publishDockerStatus(['shop' => ['web' => 'running']]);

    expect(app(Dockyard::class)->siteCheck($project))->toMatchArray(['reachable' => true, 'status' => 200, 'failed' => false]);
});

test('the same result with another error text leaves the file as it was', function () {
    $this->freezeTime();
    $this->recordSiteChecks(['shop' => ['reachable' => false, 'status' => null, 'error' => new Message('The site did not answer: :reason', ['reason' => 'timeout after 2001 ms'])]]);
    $before = file_get_contents(app(Paths::class)->siteChecks());
    $this->travel(5)->seconds();

    $wrote = app(SiteChecks::class)->record(['shop' => ['reachable' => false, 'status' => null, 'error' => new Message('The site did not answer: :reason', ['reason' => 'timeout after 2004 ms'])]]);

    expect($wrote)->toBeFalse()
        ->and(file_get_contents(app(Paths::class)->siteChecks()))->toBe($before);
});

test('a result that changes says since when it holds', function () {
    $this->freezeTime();
    $project = $this->linked('shop');
    $this->recordSiteChecks(['shop' => ['reachable' => true, 'status' => 200, 'error' => null]]);
    $this->travel(30)->seconds();

    $this->recordSiteChecks(['shop' => ['reachable' => true, 'status' => 500, 'error' => null]]);

    expect(app(Dockyard::class)->siteCheck($project))->toMatchArray(['status' => 500, 'since' => now()->getTimestamp()]);
});

test('a site that printed nothing usable counts as not checked', function () {
    $this->freezeTime();
    $shop = $this->linked('shop');
    $blog = $this->linked('blog');
    $this->publishDockerStatus();

    app(Dockyard::class)->publishSiteChecks(['shop', 'blog'], json_encode(['shop' => ['reachable' => true, 'status' => 200, 'error' => null]]));

    expect(app(Dockyard::class)->siteCheck($shop))->toBe(['reachable' => true, 'status' => 200, 'error' => null, 'failed' => false, 'since' => now()->getTimestamp()])
        ->and(app(Dockyard::class)->siteCheck($blog))->toMatchArray(['reachable' => false, 'failed' => true]);
});

test('the checks of the sites left out are forgotten', function () {
    $shop = $this->linked('shop');
    $blog = $this->linked('blog');
    $this->recordSiteChecks(['shop' => ['reachable' => true, 'status' => 200, 'error' => null]], failed: ['blog']);

    app(Dockyard::class)->keepOnlySiteChecks(['shop']);

    expect(app(Dockyard::class)->siteCheck($shop))->not->toBeNull()
        ->and(app(Dockyard::class)->siteCheck($blog))->toBeNull();
});

test('a site is checked again sooner while it does not answer, until it has not answered for two minutes', function () {
    $this->freezeTime();
    $project = $this->linked('shop');
    $dockyard = app(Dockyard::class);
    expect($dockyard->siteCheckInterval(null))->toBe(0);

    $this->recordSiteChecks(['shop' => ['reachable' => true, 'status' => 200, 'error' => null]]);
    expect($dockyard->siteCheckInterval($dockyard->siteCheck($project)))->toBe(30);

    $this->recordSiteChecks([], failed: ['shop']);
    $this->travel(119)->seconds();
    expect($dockyard->siteCheckInterval($dockyard->siteCheck($project)))->toBe(5);

    $this->travel(1)->seconds();
    expect($dockyard->siteCheckInterval($dockyard->siteCheck($project)))->toBe(30);
});
