/*
 * Livewire's requests that fail never open its error dialog: they end in a
 * toast and the window keeps working (docs/arquitectura/interfaz.md#avisos-y-errores).
 *
 * - The server answers a failure with JSON `{message}` (App\Http\FailureRenderer):
 *   that message is the toast. Any other failed answer gets a fixed sentence.
 * - A 404 means what the page shows is gone: the page loads again and shows it.
 * - No answer at all: a neutral notice, and «Dockyard is not responding» if
 *   there is still none after PATIENCE; either stays until Dockyard answers.
 *   When the app quits it stops answering just before its window closes, and
 *   that is not an error.
 * - A 419 never reloads: here it is almost always an error, not an expired session.
 *
 * Each toast has a key, so a poll that keeps failing shows it once. While
 * developing (data-dock-debug on the toast region) the dialog with the trace stays.
 */
const NOT_RESPONDING = 'not-responding';
const PATIENCE = 5000;

function region() {
    return document.querySelector('[data-dock-failed]');
}

function toast(text, key, variant = 'danger') {
    window.Livewire.dispatch('dock-toast', { variant, text, duration: 0, key });
}

function messageOf(body) {
    try {
        const message = JSON.parse(body)?.message;

        return typeof message === 'string' && message !== '' ? message : null;
    } catch {
        return null;
    }
}

/* What a window without an answer shows: nothing, the wait or the error. */
const silence = {
    timer: null,
    isLong: false,

    noticed() {
        const strings = region()?.dataset;

        if (!strings?.dockNotResponding) {
            return;
        }

        if (this.isLong) {
            toast(strings.dockNotResponding, NOT_RESPONDING);

            return;
        }

        if (this.timer !== null) {
            return;
        }

        toast(strings.dockWaiting, NOT_RESPONDING, 'info');
        this.timer = setTimeout(() => {
            this.isLong = true;
            this.noticed();
        }, PATIENCE);
    },

    broken() {
        clearTimeout(this.timer);
        this.timer = null;
        this.isLong = false;
        window.Livewire.dispatch('dock-toast-dismiss', { key: NOT_RESPONDING });
    },
};

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ onError, onFailure, onSuccess }) => {
        onSuccess(() => silence.broken());

        onError(({ response, body, preventDefault }) => {
            silence.broken();

            const strings = region()?.dataset ?? {};
            const message = messageOf(body);

            if (message === null && strings.dockDebug !== undefined) {
                return;
            }

            preventDefault();

            if (response.status === 404) {
                window.location.reload();

                return;
            }

            const text = message ?? strings.dockFailed;

            toast(text, text);
        });

        onFailure(() => silence.noticed());
    });
});
