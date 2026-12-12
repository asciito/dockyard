<?php

/*
 * A prop a component cannot render without, left out or given as null.
 */

use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

test('a component without a required prop fails with the prop it needs', function (string $template, string $message) {
    expect(fn () => Blade::render($template, ['missing' => null]))->toThrow(ViewException::class, $message);
})->with([
    'anonymous, left out' => ['<dock:fieldset>x</dock:fieldset>', 'A fieldset needs [legend]'],
    'anonymous, null' => ['<dock:fieldset :legend="$missing">x</dock:fieldset>', 'A fieldset needs [legend]'],
    'class, left out' => ['<dock:monogram color="#336791" initials="Pg" />', 'A monogram needs [label]'],
    'class, null' => ['<dock:tooltip :content="$missing"><button>x</button></dock:tooltip>', 'A tooltip needs [content]'],
    'operation failure' => ['<dock:operation-failure />', 'An operation failure needs [message]'],
]);

test('an operation failure with an empty message still renders', function () {
    expect(Blade::render('<dock:operation-failure message="" />'))->toContain('La última operación falló');
});
