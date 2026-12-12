<?php

use App\View\Compilers\DockTagCompiler;

test('opening and closing tags become blade component tags', function () {
    $compiled = (new DockTagCompiler)->compile('<dock:card.header class="mt-4">Title</dock:card.header>');

    expect($compiled)->toBe('<x-dock::card.header class="mt-4">Title</x-dock::card.header>');
});

test('self-closing tags with attributes on several lines become blade component tags', function () {
    $template = <<<'BLADE'
        <dock:button
            variant="primary"
            wire:click="start"
            icon-trailing="play"
        />
        <dock:separator/>
        BLADE;

    $compiled = (new DockTagCompiler)->compile($template);

    expect($compiled)->toBe(<<<'BLADE'
        <x-dock::button
            variant="primary"
            wire:click="start"
            icon-trailing="play"
        />
        <x-dock::separator/>
        BLADE);
});

test('tags that blade prints or runs as they are stay untouched', function (string $template) {
    $compiled = (new DockTagCompiler)->compile($template);

    expect($compiled)->toBe($template);
})->with([
    'verbatim block' => "@verbatim\n<dock:text>Example</dock:text>\n@endverbatim",
    'escaped echo' => "{{ '<dock:text>' }}",
    'raw echo' => "{!! '<dock:text>' !!}",
    'blade comment' => '{{-- <dock:text> --}}',
    'php block' => "@php\n\$tag = '<dock:text>';\n@endphp",
    'php tag' => "<?php \$tag = '<dock:text>'; ?>",
]);

test('tags outside a protected region are still translated', function () {
    $compiled = (new DockTagCompiler)->compile("@php(\$tag = 'x')\n{{ \$tag }} <dock:text>{{ \$tag }}</dock:text>");

    expect($compiled)->toBe("@php(\$tag = 'x')\n{{ \$tag }} <x-dock::text>{{ \$tag }}</x-dock::text>");
});

test('other tags with a colon are not translated', function () {
    $template = '<x-slot:actions>Ok</x-slot:actions><docker:run /><x-dock::text />';

    expect((new DockTagCompiler)->compile($template))->toBe($template);
});
