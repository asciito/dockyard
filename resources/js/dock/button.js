/*
 * <dock:button> with loading="auto" (App\View\Components\Dock\Button).
 *
 * Livewire marks the element that started a request with `data-loading`: the
 * button itself for wire:click, its form for wire:submit. CSS shows the spinner
 * from that marker; this mirrors it into aria-busy, which CSS cannot set.
 */
function isLoading(button) {
    if (button.dataset.dockLoading === 'click') {
        return button.hasAttribute('data-loading');
    }

    return button.closest('[data-loading]') !== null;
}

function syncBusyButtons() {
    for (const button of document.querySelectorAll('[data-dock-loading]')) {
        if (isLoading(button)) {
            button.setAttribute('aria-busy', 'true');
        } else {
            button.removeAttribute('aria-busy');
        }
    }
}

new MutationObserver(syncBusyButtons).observe(document.documentElement, {
    subtree: true,
    attributeFilter: ['data-loading'],
});
