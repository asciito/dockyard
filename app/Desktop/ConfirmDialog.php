<?php

namespace App\Desktop;

use Native\Desktop\Facades\Alert;

/**
 * The system's dialog that confirms a destructive action, where no window
 * can hold a confirm-modal: the menu bar panel is a menu
 * (docs/diseno/patrones.md#confirmación-de-acciones-destructivas). Behind a
 * class of its own so the tests can answer for the user: NativePHP's Alert
 * is built with a static call.
 */
class ConfirmDialog
{
    /**
     * Whether the user confirmed. «Cancelar» is the default button, as the
     * initial focus of a confirm-modal, and Escape picks it too.
     */
    public function confirm(string $question, string $description, string $action): bool
    {
        $choice = Alert::new()
            ->type('warning')
            ->detail($description)
            ->buttons([$action, __('Cancel')])
            ->defaultId(1)
            ->cancelId(1)
            ->show($question);

        return $choice === 0;
    }
}
