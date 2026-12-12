<?php

use App\Dockyard\Support\Paths;

beforeEach(function () {
    $this->fakeDocker();
});

test('a project without a capture has no thumbnail', function () {
    $this->linked('shop');

    $this->get(route('thumbnails.show', 'shop'))->assertNotFound();
});

test('an unknown project has no thumbnail', function () {
    $this->get(route('thumbnails.show', 'shop'))->assertNotFound();
});

test('the capture of a project is served as a jpeg', function () {
    $this->linked('shop');
    file_put_contents(app(Paths::class)->thumbnail('shop'), 'jpeg-bytes');

    $this->get(route('thumbnails.show', 'shop'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});
