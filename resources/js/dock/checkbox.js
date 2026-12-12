/*
 * <dock:checkbox indeterminate> (resources/views/dock/checkbox.blade.php).
 *
 * The mixed state of a checkbox only exists as a property set from JavaScript.
 * The component writes data-dock-indeterminate; this mirrors it into the
 * property when the page loads, when Livewire changes the attribute and when
 * a checkbox is added later (a morph, a modal).
 */
const selector = '[data-dock-indeterminate]';

function sync(checkbox) {
    checkbox.indeterminate = checkbox.dataset.dockIndeterminate === 'true';
}

function syncWithin(element) {
    if (element.matches(selector)) {
        sync(element);
    }

    element.querySelectorAll(selector).forEach(sync);
}

syncWithin(document.documentElement);

new MutationObserver((records) => {
    for (const record of records) {
        if (record.type === 'attributes') {
            sync(record.target);

            continue;
        }

        for (const node of record.addedNodes) {
            if (node instanceof Element) {
                syncWithin(node);
            }
        }
    }
}).observe(document.documentElement, {
    subtree: true,
    childList: true,
    attributeFilter: ['data-dock-indeterminate'],
});
