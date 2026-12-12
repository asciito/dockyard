<?php

namespace App\View;

use Illuminate\Support\HtmlString;
use RuntimeException;

/**
 * The Dockyard logo inlined as a data URI (docs/diseno/fundamentos.md#logotipo),
 * so it needs no request.
 */
final class Logo
{
    /** The small logo in base64, read once per process. */
    private static ?string $smallBase64 = null;

    /**
     * The whale for small sizes, as decoration: it always goes next to the
     * name «Dockyard», which is what assistive technology reads.
     */
    public static function small(string $class = ''): HtmlString
    {
        if (self::$smallBase64 === null) {
            $png = file_get_contents(resource_path('images/logo-small.png'));

            if ($png === false) {
                throw new RuntimeException('The small logo is missing from resources/images.');
            }

            self::$smallBase64 = base64_encode($png);
        }

        return new HtmlString(sprintf(
            '<img src="data:image/png;base64,%s" alt="" aria-hidden="true" class="%s">',
            self::$smallBase64,
            e($class),
        ));
    }
}
