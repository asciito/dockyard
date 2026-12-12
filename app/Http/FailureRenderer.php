<?php

namespace App\Http;

use App\View\Failure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * The answer to a request of the window that failed (an action, a poll, a
 * lazy load): a JSON message the window shows in a toast, in place of
 * Laravel's error page in Livewire's error dialog. Failure says what it
 * tells. HTTP errors keep their own answer, and while developing an
 * unexpected error keeps the page with its trace.
 */
final class FailureRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->hasHeader('X-Livewire') || Failure::passesThrough($e) || Failure::surfaces($e)) {
            return null;
        }

        return new JsonResponse(['message' => Failure::of($e)->text], 500);
    }
}
