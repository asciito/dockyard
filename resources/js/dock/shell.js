/*
 * <dock:app-shell> and <dock:sidebar> (resources/views/dock/app-shell.blade.php).
 *
 * Below lg the sidebar is a drawer: its floating buttons open and close it
 * through `sidebarOpen`; x-trap keeps the focus inside and makes the rest
 * inert, closing gives the focus back to the button that opens it, and it
 * closes when the window grows to lg. From lg a collapsible sidebar folds to its icons: the choice is
 * stored, and mirrored on <html> as `data-dock-sidebar-collapsed`, which the
 * head of the page also sets before the first paint.
 *
 * Moving to another view without reloading (wire:navigate) moves the focus
 * to the h1 of the new view, as a page load would start a screen reader on
 * it. Livewire also sends livewire:navigated when the page first loads: that
 * one leaves the focus alone.
 *
 * A component can ask the whole window to reload where it was (changing the
 * language, App\Livewire\Settings\Language::RELOAD): the scroll is kept in
 * the session storage and put back when the page loads again.
 */
import { registerAlpineData } from './alpine';

const WIDE = window.matchMedia('(min-width: 64rem)');
const RELOAD = 'dock-reload';
const SCROLL_KEY = 'dockyard.reload.scroll';

let firstPageLoaded = false;

document.addEventListener('livewire:navigated', () => {
    if (!firstPageLoaded) {
        firstPageLoaded = true;
        restoreScroll();

        return;
    }

    document.querySelector('[data-dock-page-title]')?.focus({ preventScroll: true });
});

function reloadKeepingScroll() {
    window.sessionStorage.setItem(SCROLL_KEY, String(window.scrollY));
    window.location.reload();
}

function restoreScroll() {
    const scroll = window.sessionStorage.getItem(SCROLL_KEY);

    if (scroll === null) {
        return;
    }

    window.sessionStorage.removeItem(SCROLL_KEY);
    window.scrollTo({ top: Number(scroll), behavior: 'instant' });
}

registerAlpineData('dockShell', function () {
    return {
        sidebarOpen: false,
        sidebarCollapsed: this.$persist(false).as('dockyard.sidebar.collapsed'),
        closeWhenWide: null,
        stopListening: null,

        init() {
            this.stopListening = window.Livewire.on(RELOAD, reloadKeepingScroll);

            markCollapsed(this.sidebarCollapsed);
            this.$watch('sidebarCollapsed', (collapsed) => markCollapsed(collapsed));

            this.closeWhenWide = (event) => {
                if (event.matches) {
                    this.sidebarOpen = false;
                }
            };
            WIDE.addEventListener('change', this.closeWhenWide);
        },

        destroy() {
            this.stopListening?.();
            WIDE.removeEventListener('change', this.closeWhenWide);
        },

        // The button that opens the drawer is hidden while it is open, so x-trap cannot give it the
        // focus back: it takes it once it shows again.
        closeSidebar() {
            this.sidebarOpen = false;
            this.$nextTick(() => focusOnceShown('[data-dock-sidebar-open-button]'));
        },

        // x-trap may give the focus to the opening button before it hides, and the drawer is still
        // hidden in the first frame of its transition: the closing one takes it once it shows.
        openSidebar() {
            this.sidebarOpen = true;
            this.$nextTick(() => focusOnceShown('[data-dock-sidebar-close-button]'));
        },

        // The button that was pressed hides: the focus moves to the one that takes its place.
        collapseSidebar() {
            this.sidebarCollapsed = true;
            this.$nextTick(() => focusOnceShown('[data-dock-sidebar-expand]'));
        },

        expandSidebar() {
            this.sidebarCollapsed = false;
            this.$nextTick(() => focusOnceShown('[data-dock-sidebar-collapse]'));
        },
    };
});

// focus() does nothing on an element that is still hidden, as the drawer is when its visibility
// transition starts: it tries again each frame, for up to half a second (longer than the transition).
function focusOnceShown(selector, framesLeft = 30) {
    const element = document.querySelector(selector);
    element?.focus();

    if (element && document.activeElement !== element && framesLeft > 0) {
        requestAnimationFrame(() => focusOnceShown(selector, framesLeft - 1));
    }
}

function markCollapsed(collapsed) {
    document.documentElement.toggleAttribute('data-dock-sidebar-collapsed', collapsed);
}
