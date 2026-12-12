/*
 * <dock:menubar.notice> (resources/views/dock/menubar/notice.blade.php).
 *
 * Shows the last danger or warning toast sent in the menu bar panel; the
 * newest replaces the last. It goes when closed or when the panel closes
 * (the window loses the focus). A toast with a key that is already shown is
 * not shown again, as in the toast stack.
 */
import { registerAlpineData } from './alpine';

const SHOWN = ['danger', 'warning'];

registerAlpineData('dockMenubarNotice', () => ({
    notice: null,
    stopListening: null,
    stopDismissing: null,
    closeOnBlur: null,

    init() {
        this.stopListening = window.Livewire.on('dock-toast', (toast) => this.show(toast));
        this.stopDismissing = window.Livewire.on('dock-toast-dismiss', ({ key }) => {
            if (this.notice?.key === key) {
                this.close();
            }
        });
        this.closeOnBlur = () => this.close();
        window.addEventListener('blur', this.closeOnBlur);
    },

    destroy() {
        this.stopListening?.();
        this.stopDismissing?.();
        window.removeEventListener('blur', this.closeOnBlur);
    },

    show({ variant = 'success', heading = null, text = '', key = null }) {
        if (!SHOWN.includes(variant) || (key !== null && this.notice?.key === key)) {
            return;
        }

        this.notice = { variant, heading, text, key };
    },

    close() {
        this.notice = null;
    },
}));
