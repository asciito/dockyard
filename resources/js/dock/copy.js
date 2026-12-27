/*
 * The copy button of <dock:code>, <dock:detail-row> and <dock:copy-field>.
 *
 * `copy(text)` puts the text on the clipboard; once it is there, `copied`
 * stays true for 1.5 s, so the button can say «Copiado». A copy the browser
 * refuses leaves `copied` false: the button never claims a copy that did not
 * happen.
 */
import { registerAlpineData } from './alpine';

const COPIED_FOR_MS = 1500;

registerAlpineData('dockCopy', () => {
    let resetTimer = null;

    return {
        copied: false,

        async copy(text) {
            try {
                await navigator.clipboard.writeText(text);
            } catch {
                return;
            }

            this.copied = true;
            clearTimeout(resetTimer);
            resetTimer = setTimeout(() => (this.copied = false), COPIED_FOR_MS);
        },

        destroy() {
            clearTimeout(resetTimer);
        },
    };
});
