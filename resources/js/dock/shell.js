/*
 * <dock:app-shell> and <dock:sidebar> (resources/views/dock/app-shell.blade.php).
 *
 * Below lg the sidebar is a drawer: the window bar's button toggles
 * `sidebarOpen`, which shows it; x-trap keeps the
 * focus inside and makes the rest inert, and it closes when the window grows
 * to lg. From lg a collapsible sidebar folds to its icons: the choice is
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

        closeSidebar() {
            this.sidebarOpen = false;
        },

        toggleSidebar() {
            this.sidebarOpen = !this.sidebarOpen;
        },

        // The button that was pressed hides: the focus moves to the one that takes its place.
        collapseSidebar() {
            this.sidebarCollapsed = true;
            this.$nextTick(() => document.querySelector('[data-dock-sidebar-expand]')?.focus());
        },

        expandSidebar() {
            this.sidebarCollapsed = false;
            this.$nextTick(() => document.querySelector('[data-dock-sidebar-collapse]')?.focus());
        },
    };
});

function markCollapsed(collapsed) {
    document.documentElement.toggleAttribute('data-dock-sidebar-collapsed', collapsed);
}
