<?php

namespace App\View;

use Illuminate\Support\HtmlString;

/**
 * A translated sentence with some of its values set as inline code (a
 * network, a file, a flag). Every value is escaped here, so the view echoes
 * the result as it is, without `{!! !!}`.
 */
final class InlineCode
{
    /**
     * @param  array<string, string>  $code  The values shown as code, by placeholder.
     * @param  array<string, string>  $text  The other values, as plain text.
     */
    public static function sentence(string $key, array $code, array $text = [], string $class = 'font-mono'): HtmlString
    {
        $replace = array_map(fn (string $value) => '<code class="'.e($class).'">'.e($value).'</code>', $code)
            + array_map(fn (string $value) => e($value), $text);

        return new HtmlString(__($key, $replace));
    }
}
