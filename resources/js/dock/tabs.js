/*
 * <dock:tab.group> (App\View\Components\Dock\Tab\Group).
 *
 * `selectedTab` is bound to the group's wire:model or x-model through
 * x-modelable. The group wraps a whole view, so every name here starts
 * with "tab" to stay clear of the view's own Alpine variables. When the
 * binding names no tab, the first one shows. The tabs follow the WAI-ARIA
 * pattern with automatic activation: the arrow keys, Home and End move the
 * focus to another tab and select it.
 *
 * In a flyout the tabs sit in its fixed header and the panels in its body,
 * which scrolls: a new tab, chosen or set by Livewire, starts at the top.
 *
 * The tab names come from a data attribute, watched for changes, not from
 * x-data: tabs can appear with a re-render (a flyout that only has them
 * while open), and a changed x-data makes Alpine build the state again with
 * no tab selected, which x-modelable would then send to Livewire as null.
 */
import { registerAlpineData } from './alpine';

function nextTab(tabs, index, key) {
    switch (key) {
        case 'ArrowRight':
            return tabs[(index + 1) % tabs.length];
        case 'ArrowLeft':
            return tabs[(index - 1 + tabs.length) % tabs.length];
        case 'Home':
            return tabs[0];
        case 'End':
            return tabs[tabs.length - 1];
        default:
            return null;
    }
}

registerAlpineData('dockTabGroup', () => ({
    selectedTab: null,
    tabNames: [],
    tabNamesObserver: null,

    init() {
        this.readTabNames();
        this.tabNamesObserver = new MutationObserver(() => this.readTabNames());
        this.tabNamesObserver.observe(this.$root, { attributes: true, attributeFilter: ['data-dock-tab-names'] });
        this.$watch('selectedTab', () => this.scrollPanelsToTop());
    },

    destroy() {
        this.tabNamesObserver?.disconnect();
    },

    readTabNames() {
        this.tabNames = JSON.parse(this.$root.dataset.dockTabNames ?? '[]');
    },

    get currentTab() {
        if (this.tabNames.includes(this.selectedTab)) {
            return this.selectedTab;
        }

        return this.tabNames[0] ?? null;
    },

    isTabSelected(name) {
        return this.currentTab === name;
    },

    selectTab(name) {
        this.selectedTab = name;
    },

    scrollPanelsToTop() {
        const panel = this.$root.querySelector('[role="tabpanel"]');

        panel?.closest('[data-dock-modal-body]')?.scrollTo({ top: 0 });
    },

    moveTabFocus(event) {
        const tabs = [...event.currentTarget.querySelectorAll('[role="tab"]:not([disabled])')];
        const index = tabs.indexOf(event.target);

        if (index === -1) {
            return;
        }

        const tab = nextTab(tabs, index, event.key);

        if (tab === null) {
            return;
        }

        event.preventDefault();
        tab.focus();
        // The focus alone does not scroll to a tab that is already half in view.
        tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        this.selectTab(tab.dataset.dockTab);
    },
}));
