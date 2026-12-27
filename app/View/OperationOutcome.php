<?php

namespace App\View;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Operations\OperationType;

/**
 * How an operation ended, as the interface tells it: the toast in the window
 * that launched it and the system notification when that window is not in
 * front (docs/diseno/patrones.md#operación-en-curso, points 4 to 6 and 9).
 *
 * $title is the phrase of the result («Se inició shop», «No se pudo iniciar
 * shop», «Se inició shop, con un aviso») and $detail, the reason of a
 * failure or the warning, with the home folder masked.
 */
final readonly class OperationOutcome
{
    private function __construct(
        public string $variant,
        public string $title,
        public ?string $detail = null,
    ) {}

    /**
     * The outcome of the operation, or null when there is none to tell: it
     * still runs, it was cancelled, or it forgot itself (a removed project
     * or add-on).
     */
    public static function of(OperationKey $key, OperationState $state, Dockyard $dockyard): ?self
    {
        if ($state->running || $state->successful === null || $state->label === null) {
            return null;
        }

        $title = $state->label->outcome($state->successful, $key, self::subject($key, $dockyard), $state->target);

        if ($state->warned()) {
            return new self('warning', __(':result, with a warning', ['result' => $title]), PathMask::mask((string) $state->warning()));
        }

        if ($state->failed()) {
            $hint = $state->failureHint();

            return new self('danger', $title, filled($hint) ? PathMask::mask($hint) : null);
        }

        return new self('success', $title);
    }

    /**
     * The outcome as a toast: the phrase alone or, with a detail, the phrase
     * as its heading.
     */
    public function toast(): Toast
    {
        return $this->detail === null
            ? new Toast($this->title, $this->variant)
            : new Toast($this->detail, $this->variant, $this->title);
    }

    /**
     * The name of what the operation acted on, as the app shows it.
     */
    private static function subject(OperationKey $key, Dockyard $dockyard): ?string
    {
        if ($key->subject === null) {
            return null;
        }

        return match ($key->type) {
            OperationType::Addon => $dockyard->addon($key->subject)?->name,
            default => $dockyard->project($key->subject)?->name,
        } ?? $key->subject;
    }
}
