<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Sharing\NgrokToken;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Facades\File;

const AUTHTOKEN = '2abcDEF123456789_test-authtoken';

test('the authtoken is kept in a file only the user can read', function (string $typed) {
    app(NgrokToken::class)->save($typed);

    expect(app(NgrokToken::class)->read())->toBe(AUTHTOKEN)
        ->and(fileperms(app(Paths::class)->ngrokToken()) & 0777)->toBe(0600);
})->with([
    'the authtoken' => AUTHTOKEN,
    'the command ngrok offers to copy' => '  ngrok config add-authtoken '.AUTHTOKEN."\n",
]);

test('what is not an authtoken is refused and does not replace the saved one', function (string $typed) {
    app(NgrokToken::class)->save(AUTHTOKEN);

    expect(fn () => app(NgrokToken::class)->save($typed))->toThrow(DockyardException::class, 'That is not an ngrok authtoken')
        ->and(app(NgrokToken::class)->read())->toBe(AUTHTOKEN);
})->with(['empty' => '', 'too short' => 'abc', 'with quotes' => str_repeat('a', 20)."'\"\n"]);

test('without a saved authtoken the one of ngrok is used', function (string $config, ?string $expected) {
    File::ensureDirectoryExists(dirname(config('dockyard.tunnels.ngrok_config')));
    file_put_contents(config('dockyard.tunnels.ngrok_config'), $config);

    expect(app(NgrokToken::class)->read())->toBe($expected);
})->with([
    'version 3' => ["version: 3\nagent:\n  authtoken: from-ngrok\n", 'from-ngrok'],
    'version 2' => ["version: 2\nauthtoken: from-ngrok\n", 'from-ngrok'],
    'without one' => ["version: 3\n", null],
    'broken' => ["agent: [\n", null],
]);

test('there is no authtoken when neither Dockyard nor ngrok has one', function () {
    expect(app(NgrokToken::class)->read())->toBeNull();
});
