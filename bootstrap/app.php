<?php

use App\Console\ConfigCacheCommand;
use App\Desktop\BrowserPanel;
use App\Http\FailureRenderer;
use App\Http\Middleware\ApplyLocale;
use App\Http\Middleware\RequireNativeProtection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    // In place of Laravel's config:cache: Dockyard does not cache its configuration.
    ->withCommands([ConfigCacheCommand::class])
    ->withMiddleware(function (Middleware $middleware): void {
        // Every route, not only the web group: the panel answers only to the app's windows
        // (and, while developing, to a browser with the link of BrowserPanel).
        $middleware->prepend(RequireNativeProtection::class);
        $middleware->encryptCookies(except: [BrowserPanel::COOKIE]);
        $middleware->web(append: ApplyLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A request of the window that fails answers what the window shows in a toast.
        $exceptions->render(new FailureRenderer);
    })->create();
