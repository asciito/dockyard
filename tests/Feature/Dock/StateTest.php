<?php

/*
 * The state components of the UI library: status, state-dot, check-row,
 * operation-failure and docker-callout.
 */

use App\View\PathMask;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

test('a status says the state in words, with the tone and dot of the state map', function (string $state, string $word) {
    $badge = renderDock("<dock:status state=\"{$state}\" />")->querySelector('span');

    expect(trim($badge->textContent))->toBe($word)
        ->and($badge->querySelector('span[aria-hidden="true"]'))->not->toBeNull();
})->with([
    'running' => ['running', 'En ejecución'],
    'partial' => ['partial', 'Parcial'],
    'stopped' => ['stopped', 'Detenido'],
    'unknown' => ['unknown', 'Docker no disponible'],
    'failed' => ['failed', 'Falló'],
]);

test('a running operation wins over the state of a status', function () {
    $badge = renderDock('<dock:status state="running" operation="Deteniendo" />')->querySelector('span');

    expect(trim($badge->textContent))->toBe('Deteniendo…')
        ->and($badge->querySelector('svg')->getAttribute('data-icon'))->toBe('loading');
});

test('an unknown state fails', function () {
    expect(fn () => Blade::render('<dock:status state="exited" />'))
        ->toThrow(ViewException::class, 'Unknown state [exited]');
});

test('a state dot is hidden next to the text that says the state', function () {
    $dot = renderDock('<dock:state-dot state="partial" />')->querySelector('span');

    expect($dot->getAttribute('aria-hidden'))->toBe('true')
        ->and($dot->hasAttribute('role'))->toBeFalse()
        ->and($dot->getAttribute('data-state'))->toBe('partial');
});

test('a state dot without text next to it is an image named by its label', function () {
    $dot = renderDock('<dock:state-dot state="running" size="sm" label="Router: en ejecución" />')->querySelector('span');

    expect($dot->getAttribute('role'))->toBe('img')
        ->and($dot->getAttribute('aria-label'))->toBe('Router: en ejecución')
        ->and($dot->hasAttribute('aria-hidden'))->toBeFalse();
});

test('a busy state dot beats, except with reduced motion', function () {
    $mark = renderDock('<dock:state-dot state="busy" />')->querySelector('.bg-busy');

    expect($mark->classList->contains('animate-state-beat'))->toBeTrue()
        ->and($mark->classList->contains('motion-reduce:animate-none'))->toBeTrue();
});

test('a pinging state dot sends waves only while running', function (string $state, bool $waves) {
    $dot = renderDock("<dock:state-dot state=\"{$state}\" ping />")->querySelector('span');

    expect($dot->querySelector('.animate-state-ping') !== null)->toBe($waves);
})->with([
    'running' => ['running', true],
    'stopped' => ['stopped', false],
]);

test('a check row names its result with the icon, since the title does not say it', function (string $state, string $icon, string $word) {
    $row = renderDock("<dock:check-row state=\"{$state}\" title=\"Docker\" />")->querySelector('div');
    $mark = $row->querySelector('svg');

    expect($mark->getAttribute('data-icon'))->toBe($icon)
        ->and($mark->getAttribute('role'))->toBe('img')
        ->and($mark->getAttribute('aria-label'))->toBe($word);
})->with([
    'ok' => ['ok', 'check-circle', 'Correcto'],
    'warning' => ['warning', 'exclamation-triangle', 'Aviso'],
    'error' => ['error', 'x-circle', 'Error'],
    'missing' => ['missing', 'x-circle', 'Falta'],
    'checking' => ['checking', 'loading', 'Comprobando'],
]);

test('a check row shows its title, description and actions', function () {
    $row = renderDock(<<<'BLADE'
        <dock:check-row state="warning" title="Autoridad certificadora local" description="Creada, pero macOS aún no confía en ella.">
            <dock:button size="sm" wire:click="trust">Confiar</dock:button>
        </dock:check-row>
        BLADE)->querySelector('div');

    $texts = array_map(fn ($paragraph) => $paragraph->textContent, iterator_to_array($row->querySelectorAll('p')));

    expect($texts)->toBe(['Autoridad certificadora local', 'Creada, pero macOS aún no confía en ella.'])
        ->and($row->querySelector('button')->textContent)->toContain('Confiar');
});

test('a check row without actions has no actions area', function () {
    $row = renderDock('<dock:check-row state="ok" title="Docker" />')->querySelector('div');

    expect($row->querySelectorAll('p'))->toHaveCount(1)
        ->and($row->querySelectorAll('button'))->toHaveCount(0);
});

test('an unknown check state fails', function () {
    expect(fn () => Blade::render('<dock:check-row state="pending" title="Docker" />'))
        ->toThrow(ViewException::class, 'Unknown check state [pending]');
});

test('an operation failure says whether it failed or warned, with the whole message', function (string $variant, string $heading) {
    $callout = renderDock(<<<BLADE
        <dock:operation-failure variant="{$variant}" message="Port 443 is taken.\nStop the other server." />
        BLADE)->querySelector('div');

    expect($callout->querySelector('p')->textContent)->toBe($heading)
        ->and($callout->textContent)->toContain("Port 443 is taken.\nStop the other server.");
})->with([
    'failed' => ['danger', 'La última operación falló'],
    'warned' => ['warning', 'La última operación terminó con un aviso'],
]);

test('an operation failure keeps its actions', function () {
    $callout = renderDock(<<<'BLADE'
        <dock:operation-failure message="No such container">
            <x-slot:actions>
                <dock:button size="sm" wire:click="$set('tab', 'activity')">Ver registro</dock:button>
            </x-slot:actions>
        </dock:operation-failure>
        BLADE)->querySelector('div');

    expect(trim($callout->querySelector('button')->textContent))->toBe('Ver registro');
});

test('a compact operation failure shows the start of the message and the rest in a tooltip', function () {
    $message = str_repeat('a', 70);
    $document = renderDock("<dock:operation-failure compact message=\"{$message}\" />");

    expect(trim($document->querySelector('p')->textContent))->toBe('Falló: '.str_repeat('a', 60).'...')
        ->and($document->querySelector('[role="tooltip"]')->textContent)->toContain($message);
});

test('an operation failure shows the home folder as ~', function () {
    PathMask::useHome('/Users/jane');

    $callout = renderDock('<dock:operation-failure message="No compose in /Users/jane/Code/shop" />');

    expect($callout->documentElement->textContent)->toContain('No compose in ~/Code/shop')
        ->and($callout->documentElement->textContent)->not->toContain('/Users/jane');
})->after(fn () => PathMask::useHome(null));

test('the docker callout says Docker does not answer and how to fix it', function () {
    $callout = renderDock('<dock:docker-callout />')->querySelector('div');

    expect($callout->querySelector('p')->textContent)->toBe('Docker no responde')
        ->and($callout->textContent)->toContain('Inicia Docker Desktop, OrbStack o Colima');
});
