<?php

namespace App\View;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Exceptions\InvalidComposeException;
use App\Dockyard\Support\Message;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * How the interface tells an error, wherever it shows (a toast, the answer
 * to a failed request): Dockyard's own failures in the language of the
 * interface and without what a command printed, and anything unexpected in
 * one sentence that points to the app's log, never with its own message
 * (docs/diseno/contenido.md#errores).
 */
final readonly class Failure
{
    private function __construct(
        public string $text,
        public bool $expected,
    ) {}

    public static function of(Throwable $e): self
    {
        return match (true) {
            $e instanceof InvalidComposeException => new self(PathMask::mask(implode(' ', array_map(fn (Message $error) => $error->localized(), $e->report->errors))), true),
            $e instanceof DockyardException => new self(PathMask::mask($e->reason->notice()), true),
            default => new self(self::unexpected(), false),
        };
    }

    /**
     * What an error Dockyard did not expect says.
     */
    private static function unexpected(): string
    {
        return __('Dockyard ran into a problem and could not finish. Try again; if it keeps happening, the details are in its log (Settings › Maintenance).');
    }

    /**
     * Whether $e should reach the developer as it is: while developing (debug
     * on), an error Dockyard did not expect shows its trace instead.
     */
    public static function surfaces(Throwable $e): bool
    {
        return config('app.debug') === true && ! $e instanceof DockyardException;
    }

    /**
     * Whether $e has a handling of its own that must not be replaced: the
     * errors of a form's fields, an HTTP error with its page, a response.
     */
    public static function passesThrough(Throwable $e): bool
    {
        return $e instanceof ValidationException
            || $e instanceof HttpExceptionInterface
            || $e instanceof HttpResponseException
            || $e instanceof AuthorizationException
            || $e instanceof AuthenticationException;
    }

    /**
     * Keep in the app's log what the interface leaves out: the error itself
     * when Dockyard did not expect it, and what a command printed otherwise.
     */
    public static function record(Throwable $e): void
    {
        if (! $e instanceof DockyardException) {
            report($e);

            return;
        }

        self::recordMessage($e->reason);
    }

    /**
     * Keep in the app's log what a command printed for $message, if anything.
     */
    public static function recordMessage(Message $message): void
    {
        if ($message->english() !== $message->summary()->english()) {
            Log::warning($message->english());
        }
    }
}
