<?php

namespace App\Http\Middleware;

use App\Dockyard\Dockyard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every page of the main window reads the registry database. While it cannot
 * be read, they all lead to the recovery screen instead of an error page.
 */
class EnsureRegistryIsReadable
{
    public function __construct(private readonly Dockyard $dockyard) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->dockyard->registryProblem() !== null) {
            return redirect()->route('registry.recovery');
        }

        return $next($request);
    }
}
