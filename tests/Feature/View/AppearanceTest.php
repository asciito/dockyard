<?php

use App\View\Appearance;
use Illuminate\Support\Facades\Blade;

test('the appearance script follows the stored choice, the system and the other windows', function () {
    $script = Blade::render('@dockAppearance');

    expect($script)->toStartWith('<script>')
        ->and($script)->toContain('"dockyard.appearance"')
        ->and($script)->toContain('prefers-color-scheme')
        ->and($script)->toContain("addEventListener('storage'")
        ->and($script)->toBe((string) Appearance::script());
});
