<?php

namespace App\View\Compilers;

/**
 * Translates the short form of the UI library tags, `<dock:card.header>`,
 * into Blade component tags, `<x-dock::card.header>`.
 *
 * It runs before Blade compiles anything, so Blade still handles slots,
 * attributes and `wire:*` as with any other component. Code that Blade
 * prints or runs as is (`@verbatim`, echoes, comments and PHP blocks) is
 * left untouched, so a `<dock:…>` inside a string stays text.
 */
class DockTagCompiler
{
    /**
     * Regions that are copied as they are, in the order Blade reads them.
     * `@php(...)` is the inline form and has no `@endphp`, so it is skipped.
     */
    private const PROTECTED_REGIONS = [
        '(?<!@)@verbatim.*?@endverbatim',
        '\{\{--.*?--\}\}',
        '\{!!.*?!!\}',
        '\{\{.*?\}\}',
        '(?<!@)@php(?!\s*\().*?@endphp',
        '<\?php.*?\?>',
    ];

    /**
     * An opening, closing or self-closing tag name: `<dock:name`, `</dock:name`.
     * The name ends where the attributes, `/` or `>` start.
     */
    private const TAG = '<(?<closing>\/?)dock:(?<name>[\w\-.]+)(?=[\s\/>])';

    public function compile(string $template): string
    {
        if (! str_contains($template, 'dock:')) {
            return $template;
        }

        $pattern = '/(?<protected>'.implode('|', self::PROTECTED_REGIONS).')|'.self::TAG.'/s';

        return preg_replace_callback($pattern, $this->replace(...), $template);
    }

    /**
     * @param  array<int|string, string>  $match
     */
    private function replace(array $match): string
    {
        if ($match['protected'] !== '') {
            return $match['protected'];
        }

        return '<'.$match['closing'].'x-dock::'.$match['name'];
    }
}
