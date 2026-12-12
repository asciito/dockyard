<?php

/*
 * The overlays of the UI library: modal, confirm-modal, tooltip and toast.
 */

use Dom\HTMLDocument;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use Livewire\Component;
use Livewire\Livewire;

test('a modal is a native dialog bound to its model and named by its title', function () {
    $document = renderDock(<<<'BLADE'
        <dock:modal wire:model="confirmingUnlink" title="¿Quitar shop?" description="La carpeta no se toca.">
            <p>Contenido</p>
        </dock:modal>
        BLADE);

    $dialog = $document->querySelector('dialog');

    expect($dialog->getAttribute('wire:model'))->toBe('confirmingUnlink')
        ->and($dialog->getAttribute('x-modelable'))->toBe('isOpen')
        ->and($dialog->hasAttribute('wire:ignore.self'))->toBeTrue()
        ->and($dialog->getAttribute('aria-labelledby'))->toBe('dock-modal-confirmingUnlink-title')
        ->and($dialog->getAttribute('aria-describedby'))->toBe('dock-modal-confirmingUnlink-description')
        ->and($document->getElementById('dock-modal-confirmingUnlink-title')->textContent)->toContain('¿Quitar shop?')
        ->and($document->getElementById('dock-modal-confirmingUnlink-description')->textContent)->toBe('La carpeta no se toca.')
        ->and($dialog->classList->contains('w-panel-sm'))->toBeTrue();

    $wide = renderDock('<dock:modal wire:model="changingMode" size="md" title="Modo">x</dock:modal>')->querySelector('dialog');

    expect($wide->classList->contains('w-panel-md'))->toBeTrue()
        ->and($wide->classList->contains('w-panel-sm'))->toBeFalse();
});

test('modals of two Livewire components that bind the same property get their own ids, which survive a render', function () {
    $component = new class extends Component
    {
        public bool $viewingOperationLog = false;

        public function render(): string
        {
            return <<<'BLADE'
                <div><dock:modal wire:model="viewingOperationLog" title="Registro">x</dock:modal></div>
                BLADE;
        }
    };

    $titleId = fn (string $html): string => HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, LIBXML_NOERROR)
        ->querySelector('dialog')->getAttribute('aria-labelledby');

    $first = Livewire::test($component::class);
    $second = Livewire::test($component::class);

    expect($titleId($first->html()))->not->toBe($titleId($second->html()))
        ->and($titleId($first->html()))->toBe($titleId($first->call('$refresh')->html()));
});

test('a modal keeps the id a view gives it', function () {
    $document = renderDock('<dock:modal id="log" wire:model="viewingOperationLog" title="Registro">x</dock:modal>');

    expect($document->querySelector('dialog')->getAttribute('id'))->toBe('log')
        ->and($document->querySelector('dialog')->getAttribute('aria-labelledby'))->toBe('log-title')
        ->and($document->getElementById('log-title')->textContent)->toContain('Registro');
});

test('a dismissible modal has a close button after its content', function () {
    $dialog = renderDock('<dock:modal wire:model="adding" title="Agregar"><input name="path" /></dock:modal>')
        ->querySelector('dialog');

    $close = $dialog->querySelector('[data-dock-modal-close]');

    expect($close->getAttribute('aria-label'))->toBe('Cerrar')
        ->and($close->getAttribute('x-on:click'))->toBe('close()')
        ->and($dialog->querySelector('input')->compareDocumentPosition($close) & 4)->toBe(4)
        ->and($dialog->getAttribute('x-data'))->toContain('dismissible: true');
});

test('a modal that cannot be dismissed has no close button', function () {
    $dialog = renderDock('<dock:modal wire:model="managing" variant="cover" title="Gestionar">Contenido</dock:modal>')
        ->querySelector('dialog');

    expect($dialog->querySelector('[data-dock-modal-close]'))->toBeNull()
        ->and($dialog->getAttribute('x-data'))->toContain('dismissible: false');
});

test('a flyout is a full-height side panel with a fixed header and the actions at the bottom', function () {
    $document = renderDock(<<<'BLADE'
        <dock:modal wire:model="adding" variant="flyout" title="Agregar proyecto">
            <x-slot:header><nav>Pestañas</nav></x-slot:header>
            <p>Formulario</p>
            <x-slot:footer><dock:button variant="primary">Registrar</dock:button></x-slot:footer>
        </dock:modal>
        BLADE);

    $dialog = $document->querySelector('dialog');

    expect($dialog->getAttribute('data-variant'))->toBe('flyout')
        ->and($dialog->querySelector('nav')->textContent)->toBe('Pestañas')
        ->and($dialog->querySelector('[data-dock-modal-body] p')->textContent)->toBe('Formulario')
        ->and($dialog->querySelector('[data-dock-modal-body] + div button')->textContent)->toContain('Registrar');
});

test('an unknown modal size or variant fails', function (string $attribute, string $value, string $message) {
    expect(fn () => Blade::render("<dock:modal {$attribute}=\"{$value}\">x</dock:modal>"))
        ->toThrow(ViewException::class, $message);
})->with([
    'size' => ['size', 'xl', 'Unknown modal size [xl]'],
    'variant' => ['variant', 'floating', 'Unknown modal variant [floating]'],
]);

test('a confirm modal is an alert dialog that starts on cancel and follows its wire:model', function () {
    $dialog = renderDock(<<<'BLADE'
        <dock:confirm-modal wire:model="confirmingUnlink" title="¿Quitar shop de Dockyard?"
            description="La carpeta no se toca." confirm="Quitar" action="unlink('shop')" />
        BLADE)->querySelector('dialog');

    [$cancel, $confirm] = iterator_to_array($dialog->querySelectorAll('button:not([data-dock-modal-close])'));

    expect($dialog->getAttribute('role'))->toBe('alertdialog')
        ->and($dialog->getAttribute('wire:model'))->toBe('confirmingUnlink')
        ->and($dialog->hasAttribute('x-init'))->toBeFalse()
        ->and(trim($cancel->textContent))->toBe('Cancelar')
        ->and($cancel->hasAttribute('autofocus'))->toBeTrue()
        ->and(trim($confirm->textContent))->toBe('Quitar')
        ->and($confirm->getAttribute('wire:click'))->toBe("unlink('shop')")
        ->and($confirm->classList->contains('bg-danger'))->toBeTrue();
});

test('a confirm modal for an action that destroys nothing uses the primary button', function () {
    $confirm = renderDock('<dock:confirm-modal wire:model="x" title="¿Aplicar?" confirm="Aplicar" action="apply" variant="default" cancel="Ahora no" />')
        ->querySelectorAll('button:not([data-dock-modal-close])');

    expect(trim($confirm->item(0)->textContent))->toBe('Ahora no')
        ->and($confirm->item(1)->classList->contains('bg-accent'))->toBeTrue();
});

test('a confirm modal without an action fails', function () {
    expect(fn () => Blade::render('<dock:confirm-modal title="¿Quitar?" confirm="Quitar" />'))
        ->toThrow(ViewException::class, 'A confirm modal needs [action]');
});

test('a tooltip describes a trigger that takes focus', function () {
    $document = renderDock(<<<'BLADE'
        <dock:tooltip content="Abrir en el navegador" position="bottom">
            <a href="https://shop.localhost">shop.localhost</a>
        </dock:tooltip>
        BLADE);

    $tooltip = $document->querySelector('[role="tooltip"]');
    $wrapper = $tooltip->parentElement;

    expect($tooltip->textContent)->toBe('Abrir en el navegador')
        ->and($tooltip->getAttribute('popover'))->toBe('manual')
        ->and($tooltip->getAttribute('data-position'))->toBe('bottom')
        ->and($document->querySelector('a')->getAttribute('aria-describedby'))->toBe($tooltip->getAttribute('id'))
        ->and($wrapper->hasAttribute('tabindex'))->toBeFalse()
        ->and($wrapper->hasAttribute('aria-describedby'))->toBeFalse();
});

test('a tooltip makes its wrapper focusable when the trigger is not', function (string $trigger) {
    $document = renderDock("<dock:tooltip content=\"Respondió 200\">{$trigger}</dock:tooltip>");

    $tooltip = $document->querySelector('[role="tooltip"]');
    $wrapper = $tooltip->parentElement;

    expect($wrapper->getAttribute('tabindex'))->toBe('0')
        ->and($wrapper->getAttribute('aria-describedby'))->toBe($tooltip->getAttribute('id'));
})->with([
    'a badge' => ['<dock:badge tone="success">Sitio accesible</dock:badge>'],
    'a disabled button' => ['<button disabled>Iniciar</button>'],
    'a link without address' => ['<a>Ayuda</a>'],
    'plain text' => ['Sin conexión'],
]);

test('a tooltip keeps the description its trigger already had', function () {
    $button = renderDock(<<<'BLADE'
        <dock:tooltip content="Se reinicia el router">
            <!--[if BLOCK]><![endif]--><button type="button" aria-describedby="hint" x-on:click="a > b">Aplicar</button>
        </dock:tooltip>
        BLADE)->querySelector('button');

    $id = $button->parentElement->querySelector('[role="tooltip"]')->getAttribute('id');

    expect($button->getAttribute('aria-describedby'))->toBe("hint {$id}")
        ->and($button->getAttribute('x-on:click'))->toBe('a > b');
});

test('an unknown tooltip position fails', function () {
    expect(fn () => Blade::render('<dock:tooltip content="x" position="middle"><button>x</button></dock:tooltip>'))
        ->toThrow(ViewException::class, 'Unknown tooltip position [middle]');
});

test('the toast region is a named landmark with a polite and an assertive live region from the start', function () {
    $document = renderDock('<dock:toast />');

    $region = $document->querySelector('[data-dock-toasts]');

    expect($region->getAttribute('popover'))->toBe('manual')
        ->and($region->getAttribute('role'))->toBe('region')
        ->and($region->getAttribute('aria-label'))->toBe('Avisos')
        ->and($region->getAttribute('x-data'))->toBe('dockToasts')
        ->and($region->parentElement->getAttribute('x-persist'))->toBe('dock-toast')
        ->and($region->querySelector('[aria-live="polite"]'))->not->toBeNull()
        ->and($region->querySelector('[aria-live="assertive"]'))->not->toBeNull();
});
