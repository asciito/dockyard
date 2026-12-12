<?php

namespace App\Dockyard;

/**
 * The language of the interface, as the `locale` setting stores it. Auto
 * follows the system; the CLI, the logs and the exceptions stay in English
 * whatever is chosen.
 */
enum Locale: string
{
    case Auto = 'auto';
    case Spanish = 'es';
    case English = 'en';

    public const DEFAULT = self::Auto;

    /**
     * The languages the interface is written in, without Auto.
     *
     * @return list<self>
     */
    private static function languages(): array
    {
        return [self::Spanish, self::English];
    }

    /**
     * The language a system locale such as `es-MX`, `en_US.UTF-8` or `es`
     * names, when the interface is written in it.
     */
    public static function fromSystem(?string $systemLocale): ?self
    {
        $language = strtolower(preg_split('/[-_.@]/', trim((string) $systemLocale))[0]);

        foreach (self::languages() as $locale) {
            if ($locale->value === $language) {
                return $locale;
            }
        }

        return null;
    }
}
