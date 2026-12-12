<?php

/*
 * The form controls of the UI library: input, input.group, textarea, select,
 * switch, checkbox, radio.group and radio.
 */

use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

test('an input puts class on its root and every other attribute on the native input', function () {
    $document = renderDock('<dock:input wire:model="path" placeholder="/Users/tu/Code" readonly class="sm:max-w-72" />');

    $root = $document->querySelector('div');
    $input = $document->querySelector('input');

    expect($root->classList->contains('sm:max-w-72'))->toBeTrue()
        ->and($input->classList->contains('sm:max-w-72'))->toBeFalse()
        ->and($input->getAttribute('wire:model'))->toBe('path')
        ->and($input->getAttribute('placeholder'))->toBe('/Users/tu/Code')
        ->and($input->hasAttribute('readonly'))->toBeTrue()
        ->and($input->getAttribute('type'))->toBe('text');
});

test('an input size, type, icon and mono text change the field', function () {
    $input = renderDock('<dock:input type="search" size="sm" icon="magnifying-glass" mono />')->querySelector('input');
    $icon = renderDock('<dock:input icon="magnifying-glass" />')->querySelector('svg');

    expect($input->getAttribute('type'))->toBe('search')
        ->and($input->classList->contains('h-control-sm'))->toBeTrue()
        ->and($input->classList->contains('ps-9'))->toBeTrue()
        ->and($input->classList->contains('font-mono'))->toBeTrue()
        ->and($icon->getAttribute('aria-hidden'))->toBe('true');
});

test('an input with an unknown type or size fails', function (string $template, string $message) {
    expect(fn () => Blade::render($template))->toThrow(ViewException::class, $message);
})->with([
    'type' => ['<dock:input type="email" />', 'Unknown input type [email]'],
    'size' => ['<dock:input size="lg" />', 'Unknown size [lg]'],
]);

test('an input group describes its input with the fixed text around it', function () {
    $document = renderDock(<<<'BLADE'
        <dock:field label="Nombre" description="Por defecto, el nombre de la carpeta.">
            <dock:input.group>
                <dock:input.group.prefix>https://</dock:input.group.prefix>
                <dock:input wire:model="name" mono />
                <dock:input.group.suffix>.localhost</dock:input.group.suffix>
            </dock:input.group>
        </dock:field>
        BLADE);

    $input = $document->querySelector('input');
    [$affixes, $description] = explode(' ', $input->getAttribute('aria-describedby'));

    expect($document->getElementById($affixes)->textContent)->toBe('https:// .localhost')
        ->and($document->getElementById($affixes)->hasAttribute('hidden'))->toBeTrue()
        ->and($document->getElementById($description)->textContent)->toBe('Por defecto, el nombre de la carpeta.')
        ->and($input->classList->contains('focus-visible:outline-none'))->toBeTrue()
        ->and($input->classList->contains('h-control-md'))->toBeFalse();
});

test('an input group describes its input with affixes that hold an ampersand as written', function () {
    $document = renderDock(<<<'BLADE'
        <dock:input.group>
            <dock:input.group.prefix>{{ 'A & B' }}</dock:input.group.prefix>
            <dock:input wire:model="name" />
            <dock:input.group.suffix>{{ 'C & D' }}</dock:input.group.suffix>
        </dock:input.group>
        BLADE);

    $summary = $document->getElementById($document->querySelector('input')->getAttribute('aria-describedby'));

    expect($summary->textContent)->toBe('A & B C & D');
});

test('an input group takes the height of its input', function () {
    $group = renderDock('<dock:input.group><dock:input size="sm" /><dock:input.group.suffix>min</dock:input.group.suffix></dock:input.group>')
        ->querySelector('div');

    expect($group->classList->contains('h-control-sm'))->toBeTrue();
});

test('a textarea grows only vertically and has four rows by default', function () {
    $textarea = renderDock('<dock:textarea wire:model="draft" mono spellcheck="false" />')->querySelector('textarea');

    expect($textarea->getAttribute('rows'))->toBe('4')
        ->and($textarea->getAttribute('spellcheck'))->toBe('false')
        ->and($textarea->classList->contains('resize-y'))->toBeTrue()
        ->and($textarea->classList->contains('font-mono'))->toBeTrue();
});

test('a select is native, with an empty placeholder that cannot be chosen', function () {
    $document = renderDock(<<<'BLADE'
        <dock:field label="Servicio">
            <dock:select wire:model.live="service" placeholder="Elige un servicio">
                <option value="web">web</option>
            </dock:select>
        </dock:field>
        BLADE);

    $select = $document->querySelector('select');
    $placeholder = $select->querySelector('option');

    expect($document->querySelector('label')->getAttribute('for'))->toBe($select->getAttribute('id'))
        ->and($placeholder->getAttribute('value'))->toBe('')
        ->and($placeholder->hasAttribute('disabled'))->toBeTrue()
        ->and($select->querySelectorAll('option')->length)->toBe(2)
        ->and($document->querySelector('[data-icon="chevron-up-down"]'))->not->toBeNull();
});

test('a switch is a checkbox with the switch role', function () {
    $switch = renderDock('<dock:switch wire:model.live="httpsByDefault" disabled />')->querySelector('input');

    expect($switch->getAttribute('type'))->toBe('checkbox')
        ->and($switch->getAttribute('role'))->toBe('switch')
        ->and($switch->getAttribute('wire:model.live'))->toBe('httpsByDefault')
        ->and($switch->hasAttribute('disabled'))->toBeTrue();
});

test('a checkbox carries its mixed state for the script that sets it', function (string $template, string $state) {
    $checkbox = renderDock($template)->querySelector('input');

    expect($checkbox->getAttribute('type'))->toBe('checkbox')
        ->and($checkbox->getAttribute('data-dock-indeterminate'))->toBe($state);
})->with([
    'plain' => ['<dock:checkbox wire:model="all" />', 'false'],
    'mixed' => ['<dock:checkbox wire:model="all" indeterminate />', 'true'],
]);

test('a radio group is a fieldset whose radios share its name and binding', function () {
    $document = renderDock(<<<'BLADE'
        <dock:radio.group label="Apariencia" variant="segmented" wire:model.live="appearance" class="ms-auto">
            <dock:radio value="light" icon="sun" label="Claro" />
            <dock:radio value="dark" icon="moon" label="Oscuro" />
        </dock:radio.group>
        BLADE);

    $fieldset = $document->querySelector('fieldset');
    $radios = $document->querySelectorAll('input[type="radio"]');

    expect(trim($fieldset->querySelector('legend')->textContent))->toBe('Apariencia')
        ->and($fieldset->classList->contains('ms-auto'))->toBeTrue()
        ->and($fieldset->hasAttribute('wire:model.live'))->toBeFalse()
        ->and($radios->length)->toBe(2);

    foreach ($radios as $radio) {
        $name = $document->getElementById($radio->getAttribute('aria-labelledby'));

        expect($radio->getAttribute('name'))->toBe('appearance')
            ->and($radio->getAttribute('wire:model.live'))->toBe('appearance')
            ->and(trim($name->textContent))->toBeIn(['Claro', 'Oscuro']);
    }
});

test('checkboxes that share a binding each get their own id, from their value', function () {
    $document = renderDock(<<<'BLADE'
        <dock:field label="shop" layout="inline"><dock:checkbox wire:model.live="chosen" value="/Code/shop" /></dock:field>
        <dock:field label="blog" layout="inline"><dock:checkbox wire:model.live="chosen" value="/Code/blog" /></dock:field>
        <dock:field label="propio" layout="inline"><dock:checkbox wire:model.live="chosen" value="/Code/api" id="api" /></dock:field>
        BLADE);

    $checkboxes = iterator_to_array($document->querySelectorAll('input[type="checkbox"]'));
    $labels = iterator_to_array($document->querySelectorAll('label'));
    $ids = array_map(fn ($checkbox) => $checkbox->getAttribute('id'), $checkboxes);

    expect(array_unique($ids))->toHaveCount(3)
        ->and($ids[2])->toBe('api')
        ->and(array_map(fn ($label) => $label->getAttribute('for'), $labels))->toBe($ids);
});

test('a radio group bound with x-model names its radios after the binding, so their ids survive a render', function () {
    $template = <<<'BLADE'
        <dock:radio.group label="Modo" x-model="mode">
            <dock:radio value="a b" label="A" />
            <dock:radio value="a-b" label="B" />
        </dock:radio.group>
        BLADE;

    $radios = iterator_to_array(renderDock($template)->querySelectorAll('input[type="radio"]'));
    $again = iterator_to_array(renderDock($template)->querySelectorAll('input[type="radio"]'));

    expect($radios[0]->getAttribute('name'))->toBe('mode')
        ->and($radios[0]->getAttribute('id'))->not->toBe($radios[1]->getAttribute('id'))
        ->and($again[0]->getAttribute('id'))->toBe($radios[0]->getAttribute('id'));
});

test('a radio keeps the id a view gives it, and its label follows', function () {
    $document = renderDock(<<<'BLADE'
        <dock:radio.group label="Modo" wire:model.live="mode">
            <dock:radio value="a" label="A" id="mine" />
        </dock:radio.group>
        BLADE);

    $radio = $document->querySelector('input[type="radio"]');

    expect($radio->getAttribute('id'))->toBe('mine')
        ->and($radio->getAttribute('aria-labelledby'))->toBe('mine-label')
        ->and($document->getElementById('mine-label')?->textContent)->toBe('A');
});

test('a radio named in another language says so to the screen reader', function (string $variant) {
    $document = renderDock(<<<BLADE
        <dock:radio.group label="Idioma" variant="{$variant}" wire:model.live="locale">
            <dock:radio value="en" label="English" lang="en" />
            <dock:radio value="auto" label="Sistema" />
        </dock:radio.group>
        BLADE);

    [$english, $system] = iterator_to_array($document->querySelectorAll('input[type="radio"]'));

    expect($document->getElementById($english->getAttribute('aria-labelledby'))->getAttribute('lang'))->toBe('en')
        ->and($document->getElementById($system->getAttribute('aria-labelledby'))->hasAttribute('lang'))->toBeFalse()
        ->and($english->hasAttribute('lang'))->toBeFalse();
})->with(['default', 'segmented', 'cards']);

test('a radio group variant sets the look of its options', function (string $variant, string $legend, string $options) {
    $document = renderDock(<<<BLADE
        <dock:radio.group label="Tipo" variant="{$variant}" wire:model="type">
            <dock:radio value="mysql" label="MySQL" description="Base de datos relacional." />
        </dock:radio.group>
        BLADE);

    $description = $document->getElementById($document->querySelector('input')->getAttribute('aria-describedby'));

    expect($document->querySelector('legend')->classList->contains($legend))->toBeTrue()
        ->and($document->querySelector('fieldset > div')->classList->contains($options))->toBeTrue()
        ->and(trim($description->textContent))->toBe('Base de datos relacional.');
})->with([
    'default' => ['default', 'text-heading', 'flex-col'],
    'cards' => ['cards', 'text-heading', 'sm:grid-cols-2'],
]);

test('a radio group with an unknown variant or size fails', function (string $template, string $message) {
    expect(fn () => Blade::render($template))->toThrow(ViewException::class, $message);
})->with([
    'variant' => ['<dock:radio.group label="Tipo" variant="tabs"></dock:radio.group>', 'Unknown radio group variant [tabs]'],
    'size' => ['<dock:radio.group label="Tipo" size="xs"></dock:radio.group>', 'Unknown radio group size [xs]'],
]);

test('a radio outside a radio group fails', function () {
    expect(fn () => Blade::render('<dock:radio value="a" label="A" />'))
        ->toThrow(ViewException::class, 'A radio goes inside a radio.group');
});
