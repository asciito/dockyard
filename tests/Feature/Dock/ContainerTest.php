<?php

/*
 * The containers of the UI library: card, clickable-card, callout, badge,
 * skeleton, detail-list and empty-state.
 */

use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

test('a card is a section named by the title of its header', function () {
    $document = renderDock(<<<'BLADE'
        <dock:card>
            <dock:card.header title="Contenedores" description="Proyecto de Compose: shop">
                <x-slot:actions>
                    <dock:button size="sm" wire:click="refresh">Actualizar</dock:button>
                </x-slot:actions>
            </dock:card.header>
            <dock:card.body>Contenido</dock:card.body>
        </dock:card>
        BLADE);

    $card = $document->querySelector('section');
    $title = $document->querySelector('h2');

    expect($title->textContent)->toBe('Contenedores')
        ->and($card->getAttribute('aria-labelledby'))->toBe($title->getAttribute('id'))
        ->and($card->querySelector('p')->textContent)->toBe('Proyecto de Compose: shop')
        ->and($card->querySelector('button')->textContent)->toContain('Actualizar');
});

test('a card without a header has no accessible name to point to', function () {
    $card = renderDock('<dock:card><dock:card.body>Contenido</dock:card.body></dock:card>')
        ->querySelector('section');

    expect($card->hasAttribute('aria-labelledby'))->toBeFalse();
});

test('a card whose header has no title has no accessible name to point to', function () {
    $card = renderDock(<<<'BLADE'
        <dock:card>
            <dock:card.header description="Sin título" />
            <dock:card.body>Contenido</dock:card.body>
        </dock:card>
        BLADE)->querySelector('section');

    expect($card->hasAttribute('aria-labelledby'))->toBeFalse();
});

test('nested cards are each named by their own header', function () {
    $document = renderDock(<<<'BLADE'
        <dock:card>
            <dock:card.header title="Exterior" />
            <dock:card.body>
                <dock:card>
                    <dock:card.header title="Interior" level="3" />
                </dock:card>
                <dock:card>
                    <dock:card.body>Sin cabecera</dock:card.body>
                </dock:card>
            </dock:card.body>
        </dock:card>
        BLADE);

    [$outer, $inner, $headless] = iterator_to_array($document->querySelectorAll('section'));

    expect($document->getElementById($outer->getAttribute('aria-labelledby'))->textContent)->toBe('Exterior')
        ->and($document->getElementById($inner->getAttribute('aria-labelledby'))->textContent)->toBe('Interior')
        ->and($headless->hasAttribute('aria-labelledby'))->toBeFalse();
});

test('a compact card gives its parts less padding', function () {
    $document = renderDock(<<<'BLADE'
        <dock:card density="compact">
            <dock:card.header title="Router" />
            <dock:card.body>Contenido</dock:card.body>
            <dock:card.footer><dock:button>Cerrar</dock:button></dock:card.footer>
        </dock:card>
        BLADE);

    $parts = iterator_to_array($document->querySelectorAll('section > div'));

    expect($parts[0]->classList->contains('px-5'))->toBeTrue()
        ->and($parts[1]->classList->contains('p-5'))->toBeTrue()
        ->and($parts[2]->classList->contains('px-5'))->toBeTrue()
        ->and($parts[2]->classList->contains('bg-surface-sunken'))->toBeTrue();
});

test('a flush card body keeps no side padding', function () {
    $body = renderDock('<dock:card><dock:card.body flush>Tabla</dock:card.body></dock:card>')
        ->querySelector('section > div');

    expect($body->className)->toBe('py-6');
});

test('a clickable card is a button with the focus ring when it runs an action', function () {
    $card = renderDock('<dock:clickable-card wire:click="open">MySQL</dock:clickable-card>')->querySelector('button');

    expect($card->getAttribute('type'))->toBe('button')
        ->and($card->getAttribute('wire:click'))->toBe('open')
        ->and($card->classList->contains('focus-visible:focus-ring'))->toBeTrue()
        ->and($card->classList->contains('hover:bg-hover'))->toBeTrue();
});

test('a clickable card with an address is a link, and a flush one has no padding', function () {
    $card = renderDock('<dock:clickable-card href="/projects/shop" flush>Captura</dock:clickable-card>')->querySelector('a');

    expect($card->getAttribute('href'))->toBe('/projects/shop')
        ->and($card->classList->contains('bg-surface-sunken'))->toBeTrue()
        ->and($card->classList->contains('p-3'))->toBeFalse();
});

test('a callout says its kind with an icon and uses the colours of its variant', function (string $variant, string $icon, string $background) {
    $callout = renderDock("<dock:callout variant=\"{$variant}\" heading=\"Aviso\">Texto</dock:callout>")
        ->querySelector('div');

    expect($callout->querySelector('svg')->getAttribute('data-icon'))->toBe($icon)
        ->and($callout->classList->contains($background))->toBeTrue()
        ->and($callout->querySelector('p')->textContent)->toBe('Aviso');
})->with([
    'info' => ['info', 'information-circle', 'bg-info-soft'],
    'success' => ['success', 'check-circle', 'bg-success-soft'],
    'warning' => ['warning', 'exclamation-triangle', 'bg-warning-soft'],
    'danger' => ['danger', 'x-circle', 'bg-danger-soft'],
]);

test('a callout present on load has no role and one that appears is announced', function (?string $live, ?string $role) {
    $attribute = $live === null ? '' : "live=\"{$live}\"";
    $callout = renderDock("<dock:callout {$attribute}>Texto</dock:callout>")->querySelector('div');

    expect($callout->getAttribute('role'))->toBe($role);
})->with([
    'on load' => [null, null],
    'polite' => ['polite', 'status'],
    'assertive' => ['assertive', 'alert'],
]);

test('a callout shows its actions below the text', function () {
    $callout = renderDock(<<<'BLADE'
        <dock:callout variant="danger" heading="La última operación falló">
            No se pudo iniciar.
            <x-slot:actions>
                <dock:button size="sm">Ver registro</dock:button>
            </x-slot:actions>
        </dock:callout>
        BLADE)->querySelector('div');

    expect($callout->textContent)->toContain('No se pudo iniciar.')
        ->and($callout->querySelector('button')->textContent)->toContain('Ver registro');
});

test('an unknown callout variant fails', function () {
    expect(fn () => Blade::render('<dock:callout variant="error">Texto</dock:callout>'))
        ->toThrow(ViewException::class, 'Unknown callout variant [error]');
});

test('a badge is neutral and small by default', function () {
    $badge = renderDock('<dock:badge>Opcional</dock:badge>')->querySelector('span');

    expect(trim($badge->textContent))->toBe('Opcional')
        ->and($badge->classList->contains('bg-surface-sunken'))->toBeTrue()
        ->and($badge->classList->contains('h-5'))->toBeTrue();
});

test('a badge dot is decoration in the colour of its tone', function () {
    $badge = renderDock('<dock:badge tone="warning" size="md" dot>Parcial</dock:badge>')->querySelector('span');
    $dot = $badge->querySelector('span');

    expect($badge->classList->contains('bg-warning-soft'))->toBeTrue()
        ->and($badge->classList->contains('h-6'))->toBeTrue()
        ->and($dot->getAttribute('aria-hidden'))->toBe('true')
        ->and($dot->classList->contains('bg-warning'))->toBeTrue();
});

test('a badge can show the loading icon', function () {
    $badge = renderDock('<dock:badge tone="accent" icon="loading">Verificando sitio…</dock:badge>')
        ->querySelector('span');

    expect($badge->querySelector('svg')->getAttribute('data-icon'))->toBe('loading');
});

test('a skeleton is hidden from assistive technology and stands still with reduced motion', function () {
    $skeleton = renderDock('<dock:skeleton class="w-full" />')->querySelector('div');

    expect($skeleton->getAttribute('aria-hidden'))->toBe('true')
        ->and($skeleton->classList->contains('w-full'))->toBeTrue()
        ->and($skeleton->querySelector('.animate-skeleton')->classList->contains('motion-reduce:hidden'))->toBeTrue();
});

test('a detail list is a description list of its rows', function () {
    $document = renderDock(<<<'BLADE'
        <dock:detail-list>
            <dock:detail-row label="Carpeta" mono>~/Code/shop</dock:detail-row>
            <dock:detail-row label="Puerto">8080</dock:detail-row>
        </dock:detail-list>
        BLADE);

    $terms = array_map(fn ($term) => $term->textContent, iterator_to_array($document->querySelectorAll('dl dt')));

    expect($terms)->toBe(['Carpeta', 'Puerto'])
        ->and($document->querySelector('dd span')->classList->contains('font-mono'))->toBeTrue()
        ->and($document->querySelector('dd button'))->toBeNull();
});

test('a detail list in two columns puts each key above its value and lets a lone last pair take the row', function () {
    $document = renderDock(<<<'BLADE'
        <dock:detail-list columns="2" class="mt-4">
            <dock:detail-row label="Host" mono>mysql</dock:detail-row>
            <dock:detail-row label="Puerto" mono>3306</dock:detail-row>
            <dock:detail-row label="Usuario" mono>dockyard</dock:detail-row>
        </dock:detail-list>
        BLADE);

    $list = $document->querySelector('dl');
    $row = $list->querySelector('div');

    expect($list->parentElement->classList->contains('@container'))->toBeTrue()
        ->and($list->parentElement->classList->contains('mt-4'))->toBeTrue()
        ->and($list->classList->contains('@min-[400px]:grid-cols-2'))->toBeTrue()
        ->and($list->classList->contains('@min-[400px]:*:last:odd:col-span-2'))->toBeTrue()
        ->and($row->classList->contains('flex-col'))->toBeTrue()
        ->and($row->classList->contains('@min-[640px]:flex-row'))->toBeFalse()
        ->and($list->querySelectorAll('dt')->length)->toBe(3);
});

test('a detail list refuses an unknown number of columns', function () {
    renderDock('<dock:detail-list columns="3" />');
})->throws(ViewException::class, 'Unknown detail list columns [3]. Use 1 or 2.');

test('a detail row with copy has a named button and announces the copy', function () {
    $row = renderDock('<dock:detail-row label="Carpeta" copy="/Users/ana/Code/it\'s">~/Code/it\'s</dock:detail-row>')
        ->querySelector('dd');

    $button = $row->querySelector('button');

    expect($button->getAttribute('aria-label'))->toBe('Copiar Carpeta')
        ->and($button->getAttribute('x-on:click'))->toContain("copy('\\/Users\\/ana\\/Code\\/it\\u0027s')")
        ->and($row->querySelector('[aria-live="polite"]'))->not->toBeNull();
});

test('an empty state has a heading, a description and its action', function () {
    $document = renderDock(<<<'BLADE'
        <dock:empty-state icon="squares-2x2" title="Aún no hay proyectos" description="Agrega una carpeta con su docker-compose.yml.">
            <dock:button variant="primary" icon="plus">Agregar proyecto</dock:button>
        </dock:empty-state>
        BLADE);

    expect($document->querySelector('h2')->textContent)->toBe('Aún no hay proyectos')
        ->and($document->querySelector('p')->textContent)->toBe('Agrega una carpeta con su docker-compose.yml.')
        ->and($document->querySelector('svg[data-icon="squares-2x2"]')->classList->contains('size-icon-md'))->toBeTrue()
        ->and($document->querySelector('button')->textContent)->toContain('Agregar proyecto');
});

test('an empty state heading follows the level of the view', function () {
    $document = renderDock('<dock:empty-state title="Sin complementos" level="3" />');

    expect($document->querySelector('h3')->textContent)->toBe('Sin complementos');
});
