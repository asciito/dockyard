<?php

namespace App\View\Components\Dock;

use Illuminate\Contracts\Support\Htmlable;

/**
 * The plain text of a slot, for where it must be read without its markup:
 * an input group's affixes, a collapsed sidebar item's name.
 */
final class SlotText
{
    public static function of(Htmlable|string $slot): string
    {
        $html = $slot instanceof Htmlable ? $slot->toHtml() : $slot;

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));
    }
}
