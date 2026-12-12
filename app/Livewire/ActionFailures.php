<?php

namespace App\Livewire;

use App\View\Failure;
use App\View\Toast;
use Livewire\Component;
use Throwable;
use WeakMap;

use function Livewire\before;
use function Livewire\on;

/**
 * Turns an action of any component that fails into a toast in its window,
 * and lets the component render as usual, instead of Livewire's error
 * dialog. Failure says what the toast tells.
 *
 * Only actions the user started: a poll, a lazy load or a failing view are
 * left to the request (FailureRenderer and the window's script), which says
 * it once however often they fail. Validation and HTTP errors keep their
 * own handling, and while developing an unexpected error is thrown as it is.
 */
final class ActionFailures
{
    /**
     * Whether the call each component is running now is one whose failure
     * this toast tells (handles()).
     *
     * @var WeakMap<Component, bool>
     */
    private WeakMap $calls;

    /** @var WeakMap<Throwable, true> */
    private WeakMap $handled;

    public function __construct()
    {
        $this->calls = new WeakMap;
        $this->handled = new WeakMap;
    }

    /**
     * Whether a failure of $method is told by this toast: not when it is a
     * poll or a lazy load.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function handles(string $method, array $metadata): bool
    {
        return $method !== '__lazyLoad' && ($metadata['type'] ?? null) !== 'poll';
    }

    public function register(): void
    {
        before('call', function (mixed $component, string $method, mixed $params = null, mixed $context = null, mixed $returnEarly = null, mixed $metadata = []) {
            if (! $component instanceof Component) {
                return null;
            }

            $this->calls[$component] = self::handles($method, is_array($metadata) ? $metadata : []);

            return function () use ($component): void {
                unset($this->calls[$component]);
            };
        });

        on('exception', function (mixed $target, Throwable $e, callable $stopPropagation): void {
            // Livewire calls this while it handles an error: it must never throw.
            try {
                $this->handle($target, $e, $stopPropagation);
            } catch (Throwable) {
            }
        });
    }

    private function handle(mixed $target, Throwable $e, callable $stopPropagation): void
    {
        if (! $target instanceof Component) {
            return;
        }

        if (($this->calls[$target] ?? false) === false) {
            return;
        }

        if (isset($this->handled[$e])) {
            $stopPropagation();

            return;
        }

        if (Failure::passesThrough($e) || Failure::surfaces($e)) {
            return;
        }

        Failure::record($e);

        $toast = new Toast(Failure::of($e)->text, 'danger');
        $target->dispatch(Toast::EVENT, ...$toast->payload());

        $this->handled[$e] = true;
        $stopPropagation();
    }
}
