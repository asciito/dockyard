<?php

namespace App\Http\Middleware;

use App\Desktop\Localization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every page and every Livewire update is shown in the chosen language, so a
 * change in Settings applies with the next request, without restarting.
 */
class ApplyLocale
{
    public function __construct(private readonly Localization $localization) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->localization->apply();

        return $next($request);
    }
}
