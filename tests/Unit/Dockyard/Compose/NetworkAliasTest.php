<?php

use App\Dockyard\Compose\NetworkAlias;

test('an alias that fits in a dns label is kept as it is', function () {
    expect(NetworkAlias::of('shop', 'mail'))->toBe('shop-mail');
    expect(NetworkAlias::of(str_repeat('a', 58), 'mail'))->toBe(str_repeat('a', 58).'-mail');
});

test('a longer alias is cut to a dns label that still tells services apart', function () {
    $slug = str_repeat('a', 60);

    $mail = NetworkAlias::of($slug, 'mail');

    expect($mail)->toMatch('/^a{54}-[0-9a-f]{8}$/');
    expect(NetworkAlias::of($slug, 'mail'))->toBe($mail);
    expect(NetworkAlias::of($slug, 'mailer'))->not->toBe($mail);
});

test('the cut alias never ends the kept part with a hyphen', function () {
    expect(NetworkAlias::of(str_repeat('a', 53).'-bbbbbbbbbb', 'mail'))->toMatch('/^a{53}-[0-9a-f]{8}$/');
});
