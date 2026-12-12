<?php

use App\Dockyard\Support\DisplayName;

test('a display name keeps letters, spaces and symbols', function () {
    expect(DisplayName::clean('  Tienda · Café "Ñandú"  '))->toBe('Tienda · Café "Ñandú"');
});

test('a display name has no line breaks, control characters or backslashes', function (string $name, string $clean) {
    expect(DisplayName::clean($name))->toBe($clean);
})->with([
    'trailing backslash' => ['shop\\', 'shop'],
    'line break' => ["shop\nservices:", 'shop services:'],
    'carriage return and tab' => ["shop\r\n\tapi", 'shop api'],
    'unicode line separator' => ["shop\u{2028}api", 'shop api'],
    'null byte' => ["shop\0api", 'shop api'],
    'invalid utf-8' => ["shop\xFF", 'shop?'],
    'only control characters' => ["\n\t\\", ''],
]);
