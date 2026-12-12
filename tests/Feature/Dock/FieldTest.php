<?php

/*
 * The fields of the UI library: field and its parts, and fieldset.
 */

use Dom\Node;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\ViewException;
use Livewire\Component;
use Livewire\Livewire;

/**
 * @param  array<string, string>  $messages
 */
function shareErrors(array $messages): void
{
    $bag = new MessageBag(array_map(fn (string $message): array => [$message], $messages));

    view()->share('errors', (new ViewErrorBag)->put('default', $bag));
}

test('a field labels its control and describes it, with no error when it has none', function () {
    $document = renderDock(<<<'BLADE'
        <dock:field label="Nombre" description="Se usa como subdominio." badge="Opcional">
            <dock:input wire:model="name" />
        </dock:field>
        BLADE);

    $input = $document->querySelector('input');
    $label = $document->querySelector('label');
    $description = $document->getElementById($input->getAttribute('aria-describedby'));

    expect($label->getAttribute('for'))->toBe($input->getAttribute('id'))
        ->and(trim($label->textContent))->toContain('Nombre')
        ->and(trim($label->textContent))->toContain('Opcional')
        ->and(trim($description->textContent))->toBe('Se usa como subdominio.')
        ->and($input->hasAttribute('aria-invalid'))->toBeFalse()
        ->and($document->querySelector('[data-icon="x-circle"]'))->toBeNull();
});

test('a field shows the error of its control and marks it invalid', function () {
    shareErrors(['name' => 'Usa solo letras, números y guiones.']);

    $document = renderDock('<dock:field label="Nombre"><dock:input wire:model.live="name" /></dock:field>');

    $input = $document->querySelector('input');
    $error = $document->getElementById($input->getAttribute('aria-describedby'));

    expect($input->getAttribute('aria-invalid'))->toBe('true')
        ->and(trim($error->textContent))->toBe('Usa solo letras, números y guiones.')
        ->and($error->querySelector('[data-icon="x-circle"]'))->not->toBeNull();
});

test('a field reads its error under its own name when given', function () {
    shareErrors(['ports.http' => 'El puerto está ocupado.']);

    $document = renderDock('<dock:field label="Puerto" name="ports.http"><dock:input wire:model="httpPort" /></dock:field>');

    expect($document->querySelector('input')->getAttribute('aria-invalid'))->toBe('true')
        ->and($document->querySelector('p')->textContent)->toContain('El puerto está ocupado.');
});

test('an inline field puts the control before its label', function () {
    $document = renderDock(<<<'BLADE'
        <dock:field label="Detener todo al salir" layout="inline">
            <dock:switch wire:model.live="teardownOnQuit" />
        </dock:field>
        BLADE);

    $switch = $document->querySelector('input');
    $label = $document->querySelector('label');

    expect($label->getAttribute('for'))->toBe($switch->getAttribute('id'))
        ->and($switch->compareDocumentPosition($label) & Node::DOCUMENT_POSITION_FOLLOWING)->toBeGreaterThan(0);
});

test('an unknown field layout fails', function () {
    expect(fn () => Blade::render('<dock:field label="Nombre" layout="grid"><dock:input /></dock:field>'))
        ->toThrow(ViewException::class, 'Unknown field layout [grid]');
});

test('the parts of a field also work on their own', function () {
    $document = renderDock(<<<'BLADE'
        <dock:label for="tld" badge="Opcional">Dominio</dock:label>
        <dock:description id="tld-help">localhost no necesita DNS.</dock:description>
        <dock:error message="Usa un dominio válido." />
        <dock:error />
        BLADE);

    expect($document->querySelector('label')->getAttribute('for'))->toBe('tld')
        ->and($document->getElementById('tld-help')->textContent)->toBe('localhost no necesita DNS.')
        ->and($document->querySelectorAll('[data-icon="x-circle"]')->length)->toBe(1);
});

test('a fieldset names its fields with a legend', function () {
    $document = renderDock('<dock:fieldset legend="Puertos"><dock:field label="HTTP"><dock:input /></dock:field></dock:fieldset>');

    expect(trim($document->querySelector('fieldset > legend')->textContent))->toBe('Puertos');
});

test('a field shows the validation errors of a Livewire form', function () {
    $form = new class extends Component
    {
        public string $name = 'Mi proyecto';

        public function save(): void
        {
            $this->validate(['name' => 'alpha_dash']);
        }

        public function render(): string
        {
            return <<<'BLADE'
                <form wire:submit="save">
                    <dock:field label="Nombre"><dock:input wire:model="name" /></dock:field>
                </form>
                BLADE;
        }
    };

    $html = Livewire::test($form)
        ->call('save')
        ->assertSeeHtml('aria-invalid="true"')
        ->html();

    expect($html)->toMatch('/aria-describedby="(dock-[^"]+-name-error)".*id="\1"/s');
});
