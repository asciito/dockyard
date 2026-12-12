<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\KnownCause;
use App\Dockyard\Support\Message;

test('a message reads in english for the cli and in the language of the interface for the app', function () {
    $message = new Message('Project [:slug] is not registered.', ['slug' => 'shop']);

    expect($message->english())->toBe('Project [shop] is not registered.')
        ->and((string) $message)->toBe('Project [shop] is not registered.')
        ->and($message->localized())->toBe('El proyecto [shop] no está registrado.');
});

test('the messages among the parameters are read in the same language', function () {
    $message = new Message("The compose file can't be routed by Dockyard:\n:errors", ['errors' => [
        new Message('The compose file does not define any services.'),
        new Message('The `dockyard.port` label of `:service` must be a port between 1 and 65535.', ['service' => 'web']),
    ]]);

    expect($message->localized())->toBe(implode("\n", [
        'Dockyard no puede enrutar el archivo compose:',
        '- El archivo compose no define ningún servicio.',
        '- La etiqueta `dockyard.port` de `web` debe ser un puerto entre 1 y 65535.',
    ]));
});

test('what a command printed follows untranslated, or a full stop when it printed nothing', function () {
    $failed = DockyardException::commandFailed(':name could not be started', "  port is already allocated\n", ['name' => 'shop']);
    $silent = DockyardException::commandFailed(':name could not be started', '', ['name' => 'shop']);

    expect($failed->getMessage())->toBe("shop could not be started:\nport is already allocated")
        ->and($failed->localized())->toBe("No se pudo iniciar shop:\nport is already allocated")
        ->and($silent->localized())->toBe('No se pudo iniciar shop.');
});

test('a raw text is never translated', function () {
    expect(Message::raw('Project [:slug] is not registered.')->localized())->toBe('Project [:slug] is not registered.');
});

test('a stored message reads back the same', function () {
    $message = new Message('The certificate is ready, but browsers will warn until macOS trusts the local CA. :reason Retry from Settings → Trust, or run `dockyard ca`.', [
        'reason' => new Message('macOS did not trust the certificate authority: :error', ['error' => 'denied']),
    ], detail: 'output');
    $list = new Message("The compose file can't be routed by Dockyard:\n:errors", ['errors' => [new Message('The compose file does not define any services.')]]);

    expect(Message::fromArray($message->toArray()))->toEqual($message)
        ->and(Message::fromArray($list->toArray()))->toEqual($list)
        ->and(Message::fromArray('Port 8080 is already allocated.'))->toBeNull()
        ->and(Message::fromArray(['parameters' => []]))->toBeNull();
});

test('the summary of a message leaves out what a command printed, also in the messages among its parameters', function () {
    $failed = DockyardException::commandFailed(':name could not be started', 'port is already allocated', ['name' => 'shop'])->reason;
    $nested = new Message(':outcome :reason', ['outcome' => 'Failed.', 'reason' => $failed]);

    expect($failed->summary()->localized())->toBe('No se pudo iniciar shop.')
        ->and($nested->summary()->english())->toBe('Failed. shop could not be started.')
        ->and($failed->localized())->toBe("No se pudo iniciar shop:\nport is already allocated")
        ->and((new Message('Docker is not responding.'))->summary()->localized())->toBe((new Message('Docker is not responding.'))->localized());
});

test('a notice is the summary, with what to do when dockyard recognises the cause', function () {
    $offline = DockyardException::commandFailed(':name could not be started', 'Error response from daemon: Get "https://registry-1.docker.io/v2/": dial tcp: lookup registry-1.docker.io: no such host', ['name' => 'shop'])->reason;
    $unknown = DockyardException::commandFailed(':name could not be started', 'port is already allocated', ['name' => 'shop'])->reason;

    expect($offline->notice())->toBe('No se pudo iniciar shop. No hay conexión a internet o el servidor no respondió. Revisa tu conexión e inténtalo de nuevo.')
        ->and($unknown->notice())->toBe('No se pudo iniciar shop.')
        ->and($offline->cause())->toBe(KnownCause::Offline)
        ->and((new Message(':reason', ['reason' => $offline]))->cause())->toBe(KnownCause::Offline);
});
