/*
 * Registers an Alpine component of the UI library. Livewire brings Alpine
 * and starts it when the page has loaded, after these modules ran; the
 * listener covers a page where Alpine is not there yet.
 */
export function registerAlpineData(name, factory) {
    if (window.Alpine) {
        window.Alpine.data(name, factory);

        return;
    }

    document.addEventListener('alpine:init', () => window.Alpine.data(name, factory));
}
