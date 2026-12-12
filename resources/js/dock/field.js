/*
 * <dock:field> (App\View\Components\Dock\Field).
 *
 * After a form is sent with errors, focus goes to its first invalid field
 * (docs/diseno/patrones.md#formularios-y-validacion). The fields mark
 * themselves with aria-invalid; this waits for Livewire to finish morphing
 * the response of the form's component and moves the focus there. The
 * first request of that component takes the form, so a request that fails
 * does not leave it waiting for a later one.
 */
let submittedForm = null;

function sendsWithLivewire(form) {
    return [...form.attributes].some((attribute) => attribute.name.startsWith('wire:submit'));
}

document.addEventListener(
    'submit',
    (event) => {
        if (event.target instanceof HTMLFormElement && sendsWithLivewire(event.target)) {
            submittedForm = event.target;
        }
    },
    { capture: true },
);

function focusFirstInvalidField(livewire) {
    livewire.interceptMessage(({ message, onSuccess }) => {
        const form = submittedForm;

        if (form === null || !message.component.el.contains(form)) {
            return;
        }

        submittedForm = null;
        onSuccess(({ onMorphed }) => {
            onMorphed(() => form.querySelector('[aria-invalid="true"]')?.focus());
        });
    });
}

if (window.Livewire) {
    focusFirstInvalidField(window.Livewire);
} else {
    document.addEventListener('livewire:init', () => focusFirstInvalidField(window.Livewire));
}
