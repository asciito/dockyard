<?php

namespace App\Dockyard\Support;

/**
 * Every project and add-on console is served under `.localhost`: macOS
 * and browsers resolve it to the loopback address on their own, so
 * Dockyard needs no DNS server and no resolver file.
 */
final class LocalDomain
{
    public const TLD = 'localhost';

    /**
     * The domain for a slug or add-on name: `shop` → `shop.localhost`.
     */
    public static function for(string $label): string
    {
        return $label.'.'.self::TLD;
    }

    /**
     * Whether $url is an http or https address on a Dockyard domain
     * (`localhost` or a subdomain of it), the only pages the app opens on its
     * own. Credentials and unusual characters in the host
     * are refused, so a crafted value cannot point the browser elsewhere.
     */
    public static function isUrl(string $url): bool
    {
        $parts = parse_url($url);

        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        return preg_match('/^[a-z0-9.-]+$/', $host) === 1
            && ($host === self::TLD || str_ends_with($host, '.'.self::TLD));
    }
}
