<?php

namespace App\Http\Middleware;

use App\Desktop\BrowserPanel;
use Closure;
use Illuminate\Http\Request;
use Native\Desktop\Http\Middleware\PreventRegularBrowserAccess;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The panel only answers to the app's windows. Electron gives them a cookie
 * with the secret of the launch, and NativePHP's PreventRegularBrowserAccess
 * asks for it. NativePHP means to register that middleware itself, but it
 * adds it to a kernel instance that never serves a request, so this one
 * runs it.
 *
 * That middleware lets everything through when NativePHP does not serve the
 * app (`artisan serve`, a plain PHP server). Then anything on the machine
 * could read add-on credentials or start projects, so nothing is served.
 * Nor is anything served without a secret of the launch, whatever that
 * middleware decides.
 *
 * While developing, a browser may come in with the link of BrowserPanel.
 */
class RequireNativeProtection
{
    /**
     * @var list<string>
     */
    private const LOOPBACK_HOSTS = ['127.0.0.1', 'localhost'];

    public function __construct(
        private readonly BrowserPanel $browser,
        private readonly PreventRegularBrowserAccess $nativeProtection,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('nativephp-internal.running'), Response::HTTP_FORBIDDEN);
        abort_unless(filled(config('nativephp-internal.secret')), Response::HTTP_FORBIDDEN);

        if ($this->fromBrowser($request)) {
            if ($request->query->has(BrowserPanel::QUERY)) {
                return $this->enter($request);
            }

            if ($this->browser->grants($request->cookies->get(BrowserPanel::COOKIE))) {
                return $next($request);
            }
        }

        return $this->nativeProtection->handle($request, $next);
    }

    /**
     * Whether the browser panel applies: it is on, the request is for a
     * loopback host, and it is not for NativePHP's own API.
     */
    private function fromBrowser(Request $request): bool
    {
        return $this->browser->enabled()
            && ! $request->is('_native/*')
            && in_array($request->getHost(), self::LOOPBACK_HOSTS, true);
    }

    /**
     * Trade the token of the link for the cookie, and go to the same URL
     * without it.
     */
    private function enter(Request $request): Response
    {
        $token = $request->query(BrowserPanel::QUERY);

        abort_unless($this->browser->grants($token), Response::HTTP_FORBIDDEN);

        $query = $request->query();
        unset($query[BrowserPanel::QUERY]);

        $url = $request->url().($query === [] ? '' : '?'.http_build_query($query));

        // A session cookie: every launch has a new token anyway.
        $cookie = Cookie::create(BrowserPanel::COOKIE, (string) $token)
            ->withHttpOnly()
            ->withSameSite(Cookie::SAMESITE_STRICT);

        return redirect($url)->withCookie($cookie);
    }
}
