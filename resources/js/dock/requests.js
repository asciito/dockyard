/*
 * Livewire's requests that fail never open its error dialog: they end in a
 * toast and the window keeps working (docs/arquitectura/interfaz.md#avisos-y-errores).
 *
 * - The server answers a failure with JSON `{message}` (App\Http\FailureRenderer):
 *   that message is the toast. Any other failed answer gets a fixed sentence.
 * - A 404 means what the page shows is gone: the page loads again and shows it.
 * - No answer at all: «Dockyard is not responding», kept until a request works.
 * - A 419 never reloads: here it is almost always an error, not an expired session.
 *
 * Each toast has a key, so a poll that keeps failing shows it once. While
 * developing (data-dock-debug on the toast region) the dialog with the trace stays.
 */
const NOT_RESPONDING = 'not-responding';

function region() {
    return document.querySelector('[data-dock-failed]');
}

function toast(text, key) {
    window.Livewire.dispatch('dock-toast', { variant: 'danger', text, duration: 0, key });
}

function messageOf(body) {
    try {
        const message = JSON.parse(body)?.message;

        return typeof message === 'string' && message !== '' ? message : null;
    } catch {
        return null;
    }
}

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ onError, onFailure, onSuccess }) => {
        onSuccess(() => {
            window.Livewire.dispatch('dock-toast-dismiss', { key: NOT_RESPONDING });
        });

        onError(({ response, body, preventDefault }) => {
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

        onFailure(() => {
            const text = region()?.dataset.dockNotResponding;

            if (text) {
                toast(text, NOT_RESPONDING);
            }
        });
    });
});
