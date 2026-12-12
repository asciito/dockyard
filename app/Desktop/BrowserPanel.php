<?php

namespace App\Desktop;

/**
 * Opening the panel in a regular browser while developing. Only the app's
 * windows get NativePHP's cookie, so a browser needs its own way in: a link
 * with a token that changes on every launch, which RequireNativeProtection
 * trades for a cookie.
 *
 * It takes two locks to turn on: DOCKYARD_BROWSER_PANEL in the `.env` (every
 * DOCKYARD_* key is removed from the bundle) and the local environment
 * (Electron runs the build in production). It also needs NativePHP: the
 * token comes from the secret of the launch, and never reveals it.
 */
class BrowserPanel
{
    public const COOKIE = 'dockyard_browser_panel';

    public const QUERY = 'browser_panel';

    public function enabled(): bool
    {
        return app()->isLocal() && (bool) config('dockyard.browser_panel') && $this->token() !== null;
    }

    public function grants(mixed $token): bool
    {
        $expected = $this->token();

        return $expected !== null && $this->enabled() && is_string($token) && hash_equals($expected, $token);
    }

    /**
     * $url with the token of this launch, or null when the browser panel is
     * off.
     */
    public function entryUrl(string $url): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        $separator = str_contains($url, '?') ? '&' : '?';

        return $url.$separator.self::QUERY.'='.$this->token();
    }

    private function token(): ?string
    {
        $secret = config('nativephp-internal.secret');

        if (! config('nativephp-internal.running') || ! is_string($secret) || $secret === '') {
            return null;
        }

        return hash_hmac('sha256', 'dockyard-browser-panel', $secret);
    }
}
