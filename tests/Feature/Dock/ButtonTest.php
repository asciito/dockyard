<?php

/*
 * The actions of the UI library: button, button.group and lifecycle-buttons.
 */

use Dom\Element;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

function renderButton(string $template, string $selector = 'button'): Element
{
    return renderDock($template)->querySelector($selector);
}

test('a button is a secondary native button of medium size by default', function () {
    $button = renderButton('<dock:button>Guardar</dock:button>');

    expect($button->getAttribute('type'))->toBe('button')
        ->and(trim($button->textContent))->toBe('Guardar')
        ->and($button->classList->contains('bg-surface'))->toBeTrue()
        ->and($button->classList->contains('h-control-md'))->toBeTrue()
        ->and($button->classList->contains('disabled:not-aria-busy:opacity-(--opacity-disabled)'))->toBeTrue()
        ->and($button->classList->contains('disabled:opacity-(--opacity-disabled)'))->toBeFalse();
});

test('a button variant sets its colours', function (string $variant, string $class) {
    $button = renderButton("<dock:button variant=\"{$variant}\">Acción</dock:button>");

    expect($button->classList->contains($class))->toBeTrue();
})->with([
    'primary' => ['primary', 'bg-accent'],
    'ghost' => ['ghost', 'not-disabled:hover:bg-hover'],
    'danger' => ['danger', 'bg-danger'],
    'danger-ghost' => ['danger-ghost', 'text-danger-ink'],
]);

test('a button size sets its height, type and radius', function (string $size, string $height, string $radius) {
    $button = renderButton("<dock:button size=\"{$size}\">Acción</dock:button>");

    expect($button->classList->contains($height))->toBeTrue()
        ->and($button->classList->contains($radius))->toBeTrue();
})->with([
    'xs' => ['xs', 'h-control-xs', 'rounded-md'],
    'sm' => ['sm', 'h-control-sm', 'rounded-lg'],
]);

test('a button with an address is a link that looks like a button', function () {
    $link = renderButton('<dock:button href="/settings" icon="cog-6-tooth">Ajustes</dock:button>', 'a');

    expect($link->getAttribute('href'))->toBe('/settings')
        ->and($link->hasAttribute('type'))->toBeFalse()
        ->and($link->querySelector('[data-icon="loading"]'))->toBeNull();
});

test('a square button is named by its label and shows it in a tooltip that screen readers skip', function () {
    $button = renderButton('<dock:button square icon="arrow-path" label="Reiniciar shop" size="sm" />');

    $bubble = $button->querySelector('[popover]');

    expect($button->getAttribute('aria-label'))->toBe('Reiniciar shop')
        ->and($button->classList->contains('size-control-sm'))->toBeTrue()
        ->and($button->querySelector('[data-icon="arrow-path"]')->getAttribute('aria-hidden'))->toBe('true')
        ->and($bubble->textContent)->toBe('Reiniciar shop')
        ->and($bubble->getAttribute('aria-hidden'))->toBe('true')
        ->and($bubble->hasAttribute('role'))->toBeFalse();
});

test('a square button without a label fails', function () {
    expect(fn () => Blade::render('<dock:button square icon="trash" />'))
        ->toThrow(ViewException::class, 'A square button needs a label');
});

test('a menu button is a small square menu item with the menu radius', function () {
    $button = renderButton('<dock:button variant="menu" square icon="stop" label="Detener shop" />');

    expect($button->classList->contains('size-control-xs'))->toBeTrue()
        ->and($button->classList->contains('rounded-sm'))->toBeTrue()
        ->and($button->getAttribute('role'))->toBe('menuitem')
        ->and($button->getAttribute('tabindex'))->toBe('-1')
        ->and($button->classList->contains('focus-visible:outline-on-accent'))->toBeTrue()
        ->and($button->classList->contains('focus-visible:focus-ring'))->toBeFalse();
});

test('an unknown button variant fails', function () {
    expect(fn () => Blade::render('<dock:button variant="link">Abrir</dock:button>'))
        ->toThrow(ViewException::class, 'Unknown button variant [link]');
});

test('a button places its icons before and after the text', function () {
    $button = renderButton('<dock:button icon="play" icon-trailing="chevron-right">Iniciar</dock:button>');

    $icons = array_map(
        fn (Element $icon): string => $icon->getAttribute('data-icon'),
        iterator_to_array($button->querySelectorAll('svg:not(.hidden)')),
    );

    expect($icons)->toBe(['play', 'chevron-right']);
});

test('a button that is loading is disabled, busy and shows the spinner in place of its icon', function () {
    $button = renderButton('<dock:button icon="play" :loading="true">Iniciar</dock:button>');

    expect($button->hasAttribute('disabled'))->toBeTrue()
        ->and($button->getAttribute('aria-busy'))->toBe('true')
        ->and($button->querySelector('[data-icon="loading"]')->classList->contains('hidden'))->toBeFalse()
        ->and($button->querySelector('[data-icon="play"]')->classList->contains('hidden'))->toBeTrue();
});

test('a button without an icon covers its text with the spinner, an icon one keeps its text visible', function (string $template, Closure $expectations) {
    $expectations(renderButton($template));
})->with([
    'without an icon, loading: keeps its width, the spinner covers its text' => [
        '<dock:button variant="primary" :loading="true">Guardar</dock:button>',
        function (Element $button) {
            $spinner = $button->querySelector('[data-icon="loading"]');
            $text = $button->querySelector('span');

            expect($button->classList->contains('relative'))->toBeTrue()
                ->and($spinner->classList->contains('absolute'))->toBeTrue()
                ->and($text->textContent)->toBe('Guardar')
                ->and($text->className)->toBe('opacity-0');
        },
    ],
    'without an icon, with an action: hides its text only while its own action runs' => [
        '<dock:button wire:click="save">Guardar</dock:button>',
        fn (Element $button) => expect($button->querySelector('span')->className)->toBe('group-data-loading/button:opacity-0'),
    ],
    'with an icon, loading: keeps its text visible' => [
        '<dock:button icon="play" :loading="true">Iniciar</dock:button>',
        fn (Element $button) => expect($button->querySelector('span'))->toBeNull()
            ->and($button->classList->contains('relative'))->toBeFalse()
            ->and($button->querySelector('[data-icon="loading"]')->classList->contains('absolute'))->toBeFalse(),
    ],
]);

test('a button with wire:click loads while its own action runs', function () {
    $button = renderButton('<dock:button icon="stop" wire:click="stop(\'shop\')">Detener</dock:button>');

    expect($button->getAttribute('data-dock-loading'))->toBe('click')
        ->and($button->getAttribute('wire:loading.attr'))->toBe('disabled')
        ->and($button->getAttribute('wire:target'))->toBe("stop('shop')")
        ->and($button->hasAttribute('disabled'))->toBeFalse()
        ->and($button->querySelector('[data-icon="loading"]')->classList->contains('group-data-loading/button:block'))->toBeTrue()
        ->and($button->querySelector('[data-icon="stop"]')->classList->contains('group-data-loading/button:hidden'))->toBeTrue();
});

// Blade escapes bound and echoed attribute values before the component sees them; the target must not be escaped twice.
test('a button whose wire:click comes from a variable targets the same action', function () {
    $button = renderDock('<dock:button :wire:click="$action">Detener</dock:button>', ['action' => "stop('shop')"])->querySelector('button');

    expect($button->getAttribute('wire:click'))->toBe("stop('shop')")
        ->and($button->getAttribute('wire:target'))->toBe("stop('shop')");
});

test('a button keeps the wire:target the view gives it', function () {
    $button = renderButton('<dock:button wire:click.prevent="save" wire:target="save, form">Guardar</dock:button>');

    expect($button->getAttribute('wire:target'))->toBe('save, form');
});

test('a submit button keeps its type and loads while its form is being sent', function () {
    $button = renderButton('<dock:button type="submit">Guardar</dock:button>');

    expect($button->getAttribute('type'))->toBe('submit')
        ->and($button->getAttribute('data-dock-loading'))->toBe('submit')
        ->and($button->hasAttribute('wire:loading.attr'))->toBeFalse()
        ->and($button->querySelector('[data-icon="loading"]')->classList->contains('in-data-loading:block'))->toBeTrue();
});

test('a button without an action or with loading off never shows the spinner', function (string $template) {
    $button = renderButton($template);

    expect($button->querySelector('[data-icon="loading"]'))->toBeNull()
        ->and($button->hasAttribute('data-dock-loading'))->toBeFalse();
})->with([
    'no action' => ['<dock:button x-on:click="open = true">Abrir</dock:button>'],
    'loading off' => ['<dock:button wire:click="refresh" :loading="false">Actualizar</dock:button>'],
]);

test('a button group is a labelled group', function () {
    $group = renderButton(<<<'BLADE'
        <dock:button.group label="Ciclo de vida">
            <dock:button icon="arrow-path" wire:click="restart">Reiniciar</dock:button>
            <dock:button icon="stop" wire:click="stop">Detener</dock:button>
        </dock:button.group>
        BLADE, '[role="group"]');

    expect($group->getAttribute('aria-label'))->toBe('Ciclo de vida')
        ->and($group->querySelectorAll('button'))->toHaveCount(2);
});

test('a button group without a label fails', function () {
    expect(fn () => Blade::render('<dock:button.group><dock:button>Uno</dock:button></dock:button.group>'))
        ->toThrow(ViewException::class, 'A button group needs [label]');
});

/**
 * The text or accessible name and the Livewire call of each button.
 *
 * @return list<array{string, string}>
 */
function lifecycleButtons(string $template): array
{
    $document = renderDock($template);

    return array_map(
        fn (Element $button) => [$button->getAttribute('aria-label') ?? trim($button->textContent), $button->getAttribute('wire:click')],
        iterator_to_array($document->querySelectorAll('button')),
    );
}

test('lifecycle buttons offer to start what is stopped and to restart or stop the rest', function (string $state, array $buttons) {
    expect(lifecycleButtons("<dock:lifecycle-buttons state=\"{$state}\" />"))->toBe($buttons);
})->with([
    'stopped' => ['stopped', [['Iniciar', 'start']]],
    'running' => ['running', [['Reiniciar', 'restart'], ['Detener', 'stop']]],
    'partial' => ['partial', [['Reiniciar', 'restart'], ['Detener', 'stop']]],
]);

test('restart and stop go together in the lifecycle group', function () {
    $group = renderButton('<dock:lifecycle-buttons state="running" />', '[role="group"]');

    expect($group->getAttribute('aria-label'))->toBe('Ciclo de vida');
});

test('compact lifecycle buttons are icons named after what they act on, called with its target', function () {
    expect(lifecycleButtons('<dock:lifecycle-buttons state="running" compact name="shop" target="shop" />'))->toBe([
        ['Reiniciar shop', "restart('shop')"],
        ['Detener shop', "stop('shop')"],
    ]);
});

test('compact lifecycle buttons without a name fail', function () {
    expect(fn () => Blade::render('<dock:lifecycle-buttons state="stopped" compact />'))
        ->toThrow(ViewException::class, 'Compact lifecycle buttons need [name]');
});
