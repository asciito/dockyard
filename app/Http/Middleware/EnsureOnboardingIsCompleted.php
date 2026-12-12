<?php

namespace App\Http\Middleware;

use App\Dockyard\Dockyard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until the setup assistant is completed, and while opening Dockyard found
 * a mandatory check failing, every section of the main window leads to the
 * assistant (patrones.md#asistente-de-primer-uso).
 */
class EnsureOnboardingIsCompleted
{
    public function __construct(private readonly Dockyard $dockyard) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->dockyard->onboardingNeeded()) {
            return redirect()->route('onboarding');
        }

        return $next($request);
    }
}
